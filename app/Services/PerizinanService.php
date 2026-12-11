<?php

namespace App\Services;

use App\Models\IzinSantri;
use App\Models\JenisIzinSantri;
use App\Models\PetugasPeran;
use App\Models\Santri;
use App\Models\TenagaPendidik;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Gerbang tunggal perizinan santri.
 *
 * Sebelum ini aturannya tersebar: pengajuan + persetujuan ditulis langsung
 * di PerizinanApiController, sementara SmartHealthService membuat izin sakit
 * sendiri. Begitu wali ikut mengajukan dari PWA, jalurnya jadi tiga — dan
 * tiap aturan baru (tumpang tindih tanggal, notifikasi, WA) harus dipasang
 * berulang di tiap tempat. Satu yang terlupa berarti izin ganda atau
 * keputusan yang tidak pernah sampai ke wali.
 *
 * Semua penulisan izin santri harus lewat kelas ini.
 *
 * Yang TIDAK diubah: izin berstatus 'disetujui' tetap dibaca
 * KehadiranSantriService dan ControllingService untuk menandai roster
 * otomatis. Service ini hanya mengatur siapa boleh menulis apa.
 */
class PerizinanService
{
    /** Peran petugas yang berwenang memutuskan. */
    public const PERAN_PETUGAS = 'perizinan';

    /**
     * Batas mundur pengajuan wali.
     *
     * Wali sering baru melapor setelah anaknya sakit sehari-dua, jadi
     * mundur harus boleh. Tapi tidak bebas: izin yang mundur jauh akan
     * menimpa absensi yang sudah dilaporkan dan dinilai.
     */
    public const MUNDUR_MAKS_HARI = 3;

    /** Batas maju: cukup untuk acara keluarga, tidak cukup untuk salah ketik tahun. */
    public const MAJU_MAKS_HARI = 90;

    /** Satu izin paling lama sebulan; lebih dari itu urusan administrasi, bukan izin. */
    public const DURASI_MAKS_HARI = 30;

    /** Pengajuan menunggu yang belum diputuskan, per santri. Pagar anti-banjir. */
    public const PENDING_MAKS = 3;

    /**
     * Pagar khusus pintu darurat ("Izin Lainnya").
     *
     * Pagar di atas tidak boleh berlaku untuknya: wali yang sedang punya
     * tiga pengajuan menunggu justru kehilangan satu-satunya jalan untuk
     * melaporkan keadaan mendadak — persis kebalikan dari gunanya. Jadi
     * pintu darurat dihitung sendiri, dan cukup satu yang menunggu.
     */
    public const PENDING_LAINNYA_MAKS = 1;

    /**
     * Ajukan izin.
     *
     * @param  array  $d  santri_id, jenis, alasan, tanggal_mulai, tanggal_selesai, lampiran?
     * @param  string $pengajuTipe  'santri' (wali lewat PWA) | 'guru'
     * @param  int|null $diajukanOleh  id tenaga_pendidik — HANYA untuk pengaju guru.
     *         Kolomnya ber-relasi ke tenaga_pendidik, jadi untuk pengajuan
     *         wali ia wajib null; mengisinya dengan santri_id akan membuat
     *         nama guru acak muncul sebagai pengaju di layar admin.
     */
    public function ajukan(array $d, string $pengajuTipe, ?int $diajukanOleh = null): IzinSantri
    {
        $santri = Santri::findOrFail($d['santri_id']);
        $mulai  = Carbon::parse($d['tanggal_mulai'])->startOfDay();
        $selesai = Carbon::parse($d['tanggal_selesai'])->startOfDay();

        // Jenis izin menentukan hampir semua batas di bawah ini. Pengajuan
        // tanpa jenis masih diterima supaya app guru versi lama dan Smart
        // Health tidak mati mendadak — tapi pengajuan tanpa jenis juga tidak
        // memakai kuota apa pun, jadi jalur wali mewajibkannya di controller.
        $jenis = $this->jenis($d['jenis_izin_santri_id'] ?? null, $pengajuTipe);

        $this->periksaTanggal($mulai, $selesai, $pengajuTipe);

        // Petugas Perizinan boleh melampaui kuota di tempat, dengan alasan
        // tertulis. Tanpa ini petugas yang sedang ditelepon wali dalam
        // keadaan darurat menemui jalan buntu di aplikasinya, dan jalan
        // keluar satu-satunya kembali jadi memilih jenis yang salah.
        $lampauiKuota = (bool) ($d['di_luar_kuota'] ?? false);
        if ($lampauiKuota) {
            if ($pengajuTipe === 'santri') {
                throw new DomainException('Pengecualian kuota hanya bisa diberikan Petugas Perizinan.');
            }
            if (blank($d['kuota_catatan'] ?? null)) {
                throw new DomainException('Alasan pengecualian kuota wajib diisi.');
            }
        }

        if ($jenis) {
            $this->periksaAturanJenis($jenis, $mulai, $selesai, $pengajuTipe, $d, $lampauiKuota);
            if (!$lampauiKuota) {
                $this->periksaKuota($jenis, $santri, $mulai, $selesai);
            }
        }

        if ($pengajuTipe === 'santri') {
            $this->periksaMenunggu($santri, $jenis);
        }

        if ($bentrok = $this->cariBentrok($santri->id, $mulai, $selesai)) {
            throw new DomainException(
                'Tanggal ini sudah tercakup izin lain (' . $bentrok->jenis_label . ' '
                . $bentrok->tanggal_mulai->format('d/m/Y') . '–'
                . $bentrok->tanggal_selesai->format('d/m/Y') . ', status '
                . $bentrok->status . '). Batalkan yang itu dulu bila ingin menggantinya.'
            );
        }

        $izin = DB::transaction(fn() => IzinSantri::create([
            'santri_id'       => $santri->id,
            // Kolom lama tetap diisi: ia dibaca roster absensi santri, WA,
            // dan laporan kehadiran. Bila jenis dipilih, sifatnya yang
            // menentukan — bukan tebakan pengaju.
            'jenis'           => $jenis?->sifat ?? ($d['jenis'] ?? 'syari'),
            'jenis_izin_santri_id' => $jenis?->id,
            'di_luar_kuota'   => $lampauiKuota,
            'kuota_catatan'   => $lampauiKuota ? $d['kuota_catatan'] : null,
            'kuota_dilepas_oleh' => $lampauiKuota ? ($d['kuota_dilepas_oleh'] ?? null) : null,
            'alasan'          => $d['alasan'],
            'tanggal_mulai'   => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'lampiran'        => $d['lampiran'] ?? null,
            'status'          => 'diajukan',
            'pengaju_tipe'    => $pengajuTipe,
            'diajukan_oleh'   => $pengajuTipe === 'guru' ? $diajukanOleh : null,
            'sumber'          => $d['sumber'] ?? ($pengajuTipe === 'santri' ? 'pwa-wali' : null),
        ]));

        // Petugas harus tahu ada yang menunggu; tanpa ini pengajuan wali cuma
        // mengendap sampai ada orang yang kebetulan membuka layarnya.
        if ($pengajuTipe === 'santri') {
            $this->beriTahuPetugas($izin, $santri);
        }

        return $izin;
    }

    /** Setujui. Hanya petugas perizinan, hanya izin yang masih 'diajukan'. */
    public function setujui(IzinSantri $izin, TenagaPendidik $petugas, ?string $catatan = null): IzinSantri
    {
        $this->pastikanPetugas($petugas);
        $this->pastikanBelumDiputuskan($izin);

        $izin->update([
            'status'          => 'disetujui',
            'disetujui_oleh'  => $petugas->id,
            'catatan_petugas' => $catatan,
            'diputuskan_pada' => now(),
        ]);

        $this->beriTahuWali($izin, true, $catatan);
        $this->kirimWa($izin);

        return $izin->refresh();
    }

    /** Tolak. Alasan wajib — wali berhak tahu kenapa, bukan cuma "ditolak". */
    public function tolak(IzinSantri $izin, TenagaPendidik $petugas, string $alasan): IzinSantri
    {
        $this->pastikanPetugas($petugas);
        $this->pastikanBelumDiputuskan($izin);

        if (trim($alasan) === '') {
            throw new DomainException('Alasan penolakan wajib diisi.');
        }

        $izin->update([
            'status'          => 'ditolak',
            'disetujui_oleh'  => $petugas->id,
            'catatan_petugas' => $alasan,
            'diputuskan_pada' => now(),
        ]);

        $this->beriTahuWali($izin, false, $alasan);

        return $izin->refresh();
    }

    /**
     * Batalkan pengajuan sendiri (wali).
     *
     * Hanya yang belum diputuskan: izin yang sudah disetujui mungkin sudah
     * dipakai menandai roster absensi, jadi menariknya kembali diam-diam
     * akan mengubah laporan kehadiran yang sudah dibaca orang.
     */
    public function batalkanOlehWali(IzinSantri $izin, Santri $santri): IzinSantri
    {
        if ($izin->santri_id !== $santri->id) {
            throw new DomainException('Pengajuan ini bukan milik Anda.');
        }
        if ($izin->status !== 'diajukan') {
            throw new DomainException(
                $izin->status === 'disetujui'
                    ? 'Izin sudah disetujui dan dipakai pada rekap kehadiran. Hubungi petugas bila perlu dibatalkan.'
                    : 'Pengajuan ini sudah diproses, tidak bisa dibatalkan.'
            );
        }

        $izin->update(['status' => 'dibatalkan', 'diputuskan_pada' => now()]);

        return $izin->refresh();
    }

    /**
     * Lepaskan satu izin dari hitungan kuota.
     *
     * Kuota "izin pulang 3 kali" pasti akan bertemu keadaan darurat yang
     * keempat. Tanpa klep ini, satu-satunya jalan keluar bagi petugas
     * adalah menyuruh wali memilih jenis lain yang tak berkuota — yang
     * merusak data persis pada kejadian yang paling penting dicatat benar.
     * Jadi pengecualiannya dibuat terbuka: ada yang menandatangani, ada
     * alasannya tertulis.
     */
    public function lepasKuota(IzinSantri $izin, int $userId, string $catatan): IzinSantri
    {
        if (trim($catatan) === '') {
            throw new DomainException('Alasan pengecualian kuota wajib diisi.');
        }
        if (!$izin->jenis_izin_santri_id) {
            throw new DomainException('Izin ini tidak berjenis, jadi tidak memakai kuota apa pun.');
        }

        $izin->update([
            'di_luar_kuota'      => true,
            'kuota_catatan'      => $catatan,
            'kuota_dilepas_oleh' => $userId,
        ]);

        return $izin->refresh();
    }

    /** Kembalikan izin ke hitungan kuota (membatalkan pengecualian). */
    public function kembalikanKuota(IzinSantri $izin): IzinSantri
    {
        $izin->update([
            'di_luar_kuota'      => false,
            'kuota_catatan'      => null,
            'kuota_dilepas_oleh' => null,
        ]);

        return $izin->refresh();
    }

    /**
     * Daftar jenis izin + sisa kuota santri ini, untuk layar pengaju.
     *
     * Dihitung di server dan dikirim utuh supaya layar bisa mematikan
     * pilihan yang sudah habis BESERTA alasannya. Membiarkan wali mengisi
     * formulir penuh lalu ditolak adalah cara tercepat membuat orang
     * berhenti memakai aplikasinya.
     */
    public function ringkasanJenis(Santri $santri, string $pengajuTipe = 'santri'): array
    {
        $q = JenisIzinSantri::query()->terurut();
        $pengajuTipe === 'santri' ? $q->untukWali() : $q->untukGuru();

        return $q->get()->map(function (JenisIzinSantri $j) use ($santri) {
            $berkuota = $j->berkuota();
            $terpakai = $berkuota ? $this->terpakaiKuota($j, $santri->id) : 0;
            $sisa     = $berkuota ? max(0, $j->maks_per_periode - $terpakai) : null;

            return [
                'id'          => $j->id,
                'kode'        => $j->kode,
                'nama'        => $j->nama,
                'deskripsi'   => $j->deskripsi,
                'sifat'       => $j->sifat,
                'is_lainnya'  => $j->is_lainnya,

                'berkuota'    => $berkuota,
                'satuan'      => $j->satuan_kuota,          // pengajuan | hari
                'maks'        => $j->maks_per_periode,
                'terpakai'    => $terpakai,
                'sisa'        => $sisa,
                'habis'       => $berkuota && $sisa <= 0,
                'label_kuota' => $j->labelKuota(),
                'periode'     => $j->labelPeriode(),

                'maks_hari'          => $j->maks_hari_per_izin,
                'min_hari_sebelumnya'=> $j->min_hari_sebelumnya,
                'butuh_lampiran'     => $j->butuh_lampiran,
                'keterangan_lampiran'=> $j->keterangan_lampiran,
            ];
        })->all();
    }

    // ═══════════════════════════════════════════════════════════════════════
    // PAGAR
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Pagar anti-banjir pengajuan wali.
     *
     * Pintu darurat dihitung terpisah dari sisanya. Tanpa pemisahan itu,
     * tiga pengajuan izin pulang yang menunggu akan memblokir laporan
     * keadaan mendadak — yang justru paling tidak bisa menunggu.
     */
    private function periksaMenunggu(Santri $santri, ?JenisIzinSantri $jenis): void
    {
        if ($jenis?->is_lainnya) {
            // Dihitung lintas SEMUA jenis bertanda darurat, bukan hanya yang
            // ini: kalau superadmin menandai dua jenis sebagai pintu darurat,
            // menghitung per-jenis akan melipatgandakan jatahnya — dan layar
            // wali (yang memang menghitung lintas jenis) jadi berbeda
            // pendapat dengan server.
            $menunggu = IzinSantri::where('santri_id', $santri->id)->pending()
                ->whereHas('jenisIzin', fn($q) => $q->where('is_lainnya', true))->count();

            if ($menunggu >= self::PENDING_LAINNYA_MAKS) {
                throw new DomainException(
                    'Sudah ada pengajuan ' . $jenis->nama . ' yang belum diputuskan petugas. '
                    . 'Untuk keadaan yang betul-betul mendesak, hubungi Petugas Perizinan langsung.'
                );
            }

            return;
        }

        $menunggu = IzinSantri::where('santri_id', $santri->id)->pending()->count();
        if ($menunggu >= self::PENDING_MAKS) {
            throw new DomainException(
                'Masih ada ' . $menunggu . ' pengajuan yang belum diputuskan petugas. '
                . 'Tunggu keputusannya dulu sebelum mengajukan lagi — '
                . 'kecuali untuk keadaan mendadak, yang bisa diajukan lewat "Izin Lainnya".'
            );
        }
    }

    /** Ambil jenis yang dipilih, pastikan aktif dan boleh dipakai pengaju ini. */
    private function jenis(?int $id, string $pengajuTipe): ?JenisIzinSantri
    {
        if (!$id) return null;

        $j = JenisIzinSantri::find($id);
        if (!$j || !$j->is_aktif) {
            throw new DomainException('Jenis izin itu sudah tidak dipakai. Muat ulang halaman dan pilih lagi.');
        }
        if ($pengajuTipe === 'santri' && !$j->boleh_wali) {
            throw new DomainException('Jenis izin "' . $j->nama . '" tidak bisa diajukan wali — hubungi petugas.');
        }
        if ($pengajuTipe !== 'santri' && !$j->boleh_guru) {
            throw new DomainException('Jenis izin "' . $j->nama . '" tidak bisa diajukan dari aplikasi guru.');
        }

        return $j;
    }

    /**
     * Batas-batas yang menempel pada jenis: durasi, H-berapa, lampiran.
     *
     * `$lampaui` adalah pengecualian yang ditandatangani Petugas Perizinan.
     * Ia melepas batas DURASI juga, bukan hanya kuota: tanpa itu petugas
     * yang menghadapi darurat lima hari pada jenis bermaksimal tiga hari
     * menemui jalan buntu, dan jalan keluarnya kembali jadi memilih jenis
     * yang salah — hal yang justru ingin dicegah seluruh fitur ini.
     */
    private function periksaAturanJenis(
        JenisIzinSantri $j, Carbon $mulai, Carbon $selesai, string $pengajuTipe,
        array $d, bool $lampaui = false
    ): void {
        $hari = $mulai->diffInDays($selesai) + 1;

        if (!$lampaui && $j->maks_hari_per_izin && $hari > $j->maks_hari_per_izin) {
            throw new DomainException(
                $j->nama . ' paling lama ' . $j->maks_hari_per_izin . ' hari sekali ajukan; '
                . 'yang Anda isi ' . $hari . ' hari. Perpanjangan diajukan terpisah.'
            );
        }

        // Petugas sedang merapikan data atau mencatat laporan susulan —
        // batas H-berapa dan wajib-lampiran adalah aturan untuk wali.
        if ($pengajuTipe !== 'santri') return;

        if ($j->min_hari_sebelumnya > 0) {
            $batas = Carbon::today()->addDays($j->min_hari_sebelumnya);
            if ($mulai->lt($batas)) {
                throw new DomainException(
                    $j->nama . ' harus diajukan paling lambat H-' . $j->min_hari_sebelumnya
                    . ' (mulai ' . $batas->locale('id')->isoFormat('D MMM YYYY') . ' ke atas). '
                    . 'Untuk keperluan mendadak, pilih "Izin Lainnya" atau hubungi petugas.'
                );
            }
        }

        if ($j->butuh_lampiran && blank($d['lampiran'] ?? null)) {
            throw new DomainException(
                $j->nama . ' wajib dilampiri bukti'
                . ($j->keterangan_lampiran ? ' (' . $j->keterangan_lampiran . ')' : '') . '.'
            );
        }
    }

    /**
     * Pagar kuota.
     *
     * Yang dihitung hanya izin BERJENIS SAMA, masih hidup (diajukan /
     * disetujui / selesai), tidak dilepas dari kuota, dan tanggalnya di
     * dalam periode. Tiga akibatnya disengaja:
     *
     *   - izin yang ditolak atau dibatalkan wali tidak menghukum siapa pun;
     *   - pengajuan yang masih menunggu sudah memotong kuota, supaya wali
     *     tidak bisa mengirim enam sekaligus lalu menunggu semua lolos;
     *   - 48 izin lama (semuanya tanpa jenis) tidak terhitung — inilah
     *     "terhitung dari ketika fitur ini berjalan".
     */
    private function periksaKuota(JenisIzinSantri $j, Santri $santri, Carbon $mulai, Carbon $selesai): void
    {
        if (!$j->berkuota()) return;

        // Izin bertanggal sebelum titik nol tidak masuk hitungan, jadi juga
        // tidak boleh ditolak karena hitungan itu.
        $awal = $j->awalPeriode();
        if ($mulai->lt($awal)) return;

        $terpakai = $this->terpakaiKuota($j, $santri->id);
        $tambah   = $j->satuan_kuota === 'hari' ? $mulai->diffInDays($selesai) + 1 : 1;
        $sisa     = $j->maks_per_periode - $terpakai;
        $satuan   = $j->satuan_kuota === 'hari' ? 'hari' : 'kali';

        if ($tambah > $sisa) {
            throw new DomainException(
                $sisa <= 0
                    ? 'Kuota ' . $j->nama . ' untuk ' . $santri->nama_lengkap . ' sudah habis — '
                        . 'terpakai ' . $terpakai . ' dari ' . $j->maks_per_periode . ' ' . $satuan . ' '
                        . $j->labelPeriode() . '. Bila ini keadaan darurat, hubungi Petugas Perizinan: '
                        . 'mereka bisa memberi izin di luar kuota.'
                    : 'Sisa kuota ' . $j->nama . ' tinggal ' . $sisa . ' ' . $satuan
                        . ' ' . $j->labelPeriode() . ', sedangkan pengajuan ini memakai ' . $tambah . ' ' . $satuan . '.'
            );
        }
    }

    /** Kuota yang sudah terpakai santri ini pada satu jenis. */
    private function terpakaiKuota(JenisIzinSantri $j, int $santriId, ?int $kecuali = null): int
    {
        $awal = $j->awalPeriode();

        $q = IzinSantri::where('santri_id', $santriId)
            ->where('jenis_izin_santri_id', $j->id)
            ->hidup()
            ->where('di_luar_kuota', false)
            ->where('tanggal_mulai', '>=', $awal->toDateString())
            ->when($kecuali, fn($x) => $x->where('id', '!=', $kecuali));

        if ($j->satuan_kuota !== 'hari') {
            return $q->count();
        }

        return (int) $q->get(['tanggal_mulai', 'tanggal_selesai'])
            ->sum(fn($i) => $i->tanggal_mulai->diffInDays($i->tanggal_selesai) + 1);
    }


    private function periksaTanggal(Carbon $mulai, Carbon $selesai, string $pengajuTipe): void
    {
        if ($selesai->lt($mulai)) {
            throw new DomainException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        // +1 karena sehari penuh dihitung satu hari, bukan nol.
        $durasi = $mulai->diffInDays($selesai) + 1;
        if ($durasi > self::DURASI_MAKS_HARI) {
            throw new DomainException(
                'Izin ' . $durasi . ' hari terlalu panjang (maksimal ' . self::DURASI_MAKS_HARI
                . ' hari). Periksa kembali tanggalnya.'
            );
        }

        // Guru petugas boleh memundurkan lebih jauh (mis. merapikan data lama);
        // batas ini untuk pengajuan wali.
        if ($pengajuTipe !== 'santri') {
            return;
        }

        $hariIni = Carbon::today();
        if ($mulai->lt($hariIni->copy()->subDays(self::MUNDUR_MAKS_HARI))) {
            throw new DomainException(
                'Tanggal mulai sudah lewat lebih dari ' . self::MUNDUR_MAKS_HARI
                . ' hari. Untuk izin yang sudah lama berlalu, hubungi petugas perizinan.'
            );
        }
        if ($mulai->gt($hariIni->copy()->addDays(self::MAJU_MAKS_HARI))) {
            throw new DomainException('Tanggal mulai terlalu jauh ke depan — periksa kembali tanggalnya.');
        }
    }

    /**
     * Izin lain yang tanggalnya bertumpang dengan rentang ini.
     *
     * Hanya yang 'diajukan' dan 'disetujui' dihitung: yang ditolak,
     * dibatalkan, atau selesai tidak menghalangi pengajuan baru.
     */
    private function cariBentrok(int $santriId, Carbon $mulai, Carbon $selesai, ?int $kecuali = null): ?IzinSantri
    {
        return IzinSantri::where('santri_id', $santriId)
            ->whereIn('status', ['diajukan', 'disetujui'])
            ->when($kecuali, fn($q) => $q->where('id', '!=', $kecuali))
            ->where('tanggal_mulai', '<=', $selesai->toDateString())
            ->where('tanggal_selesai', '>=', $mulai->toDateString())
            ->first();
    }

    private function pastikanPetugas(TenagaPendidik $tp): void
    {
        if (!$tp->isPetugas(self::PERAN_PETUGAS)) {
            throw new DomainException('Anda bukan Petugas Perizinan.');
        }
    }

    private function pastikanBelumDiputuskan(IzinSantri $izin): void
    {
        if ($izin->status !== 'diajukan') {
            throw new DomainException('Izin ini sudah diproses (' . $izin->status . ').');
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // KABAR
    // ═══════════════════════════════════════════════════════════════════════

    private function beriTahuPetugas(IzinSantri $izin, Santri $santri): void
    {
        $userIds = TenagaPendidik::whereIn('id', PetugasPeran::where('peran', self::PERAN_PETUGAS)
                ->where('is_aktif', true)->pluck('tenaga_pendidik_id'))
            ->pluck('user_id')->filter()->all();

        $rentang = $izin->tanggal_mulai->format('d/m/Y')
            . ($izin->tanggal_mulai->eq($izin->tanggal_selesai) ? '' : ' s/d ' . $izin->tanggal_selesai->format('d/m/Y'));

        foreach ($userIds as $uid) {
            NotifikasiService::kirim(
                $uid,
                'Pengajuan Izin dari Wali Santri',
                $santri->nama_lengkap . ' — ' . $izin->jenis_label . ', ' . $izin->alasan . ' (' . $rentang . ')',
                'izin',
                ['type' => 'izin', 'izin_id' => $izin->id, 'route' => '/perizinan'],
                'izin.santri.diajukan',
                'tinggi',
            );
        }
    }

    private function beriTahuWali(IzinSantri $izin, bool $disetujui, ?string $catatan): void
    {
        $rentang = $izin->tanggal_mulai->format('d/m/Y')
            . ($izin->tanggal_mulai->eq($izin->tanggal_selesai) ? '' : ' s/d ' . $izin->tanggal_selesai->format('d/m/Y'));

        $pesan = $disetujui
            ? 'Izin ' . $izin->jenis_label . ' (' . $izin->alasan . ') untuk ' . $rentang . ' DISETUJUI petugas.'
            : 'Izin ' . $izin->jenis_label . ' (' . $izin->alasan . ') untuk ' . $rentang . ' DITOLAK.';

        if (filled($catatan)) {
            $pesan .= ' Catatan petugas: ' . $catatan;
        }

        NotifikasiService::keSantri(
            $izin->santri_id,
            $disetujui ? 'Izin Disetujui' : 'Izin Ditolak',
            $pesan,
            'izin',
            ['izin_id' => $izin->id, 'status' => $izin->status, 'route' => '/izin'],
            'izin.santri.diputuskan',
        );
    }

    /**
     * WA ke wali saat disetujui.
     *
     * Dipertahankan apa adanya dari alur lama supaya kuota dan templatnya
     * tidak berubah. Penolakan sengaja tidak mengirim WA: kabarnya sudah
     * sampai lewat lonceng di aplikasi, dan jatah WA terbatas.
     */
    private function kirimWa(IzinSantri $izin): void
    {
        $s = $izin->santri;
        if (!$s) return;

        app(WaService::class)->enqueue(
            'izin', $s,
            WaTemplate::izin(
                $s->nama_lengkap, $izin->jenis_label, $izin->alasan,
                $izin->tanggal_mulai->toDateString(), $izin->tanggal_selesai->toDateString()
            ),
            'WA-IZIN-' . $izin->id,
        );
    }
}
