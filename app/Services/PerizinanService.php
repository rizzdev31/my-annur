<?php

namespace App\Services;

use App\Models\IzinSantri;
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

        $this->periksaTanggal($mulai, $selesai, $pengajuTipe);

        if ($pengajuTipe === 'santri') {
            $menunggu = IzinSantri::where('santri_id', $santri->id)->pending()->count();
            if ($menunggu >= self::PENDING_MAKS) {
                throw new DomainException(
                    'Masih ada ' . $menunggu . ' pengajuan yang belum diputuskan petugas. '
                    . 'Tunggu keputusannya dulu sebelum mengajukan lagi.'
                );
            }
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
            'jenis'           => $d['jenis'],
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

    // ═══════════════════════════════════════════════════════════════════════
    // PAGAR
    // ═══════════════════════════════════════════════════════════════════════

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
