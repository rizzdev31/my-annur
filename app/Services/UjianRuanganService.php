<?php

namespace App\Services;

use App\Models\Kelas;
use App\Models\Santri;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Models\UjianRuangan;
use Illuminate\Support\Facades\DB;

/**
 * Ruangan ujian dan penyebaran santri ke dalamnya.
 *
 * ── Kenapa berbasis ruang, bukan kelas ──────────────────────────────────
 * Rancangan awal menjadikan kelas sebagai satuan sesi, dan `ruangan` hanya
 * label teks. Pola ujian yang paling lazim tidak bisa diungkapkan dengan itu:
 * satu ruang berisi campuran santri dari beberapa kelas, diselang-seling
 * supaya tidak duduk bersebelahan dengan teman sekelasnya.
 *
 * ── Cara menyebarnya ────────────────────────────────────────────────────
 * Bukan acak murni. Acak murni kerap menaruh empat anak sekelas berurutan,
 * yang justru menghilangkan alasan mencampur. Yang dipakai: santri
 * dikelompokkan per kelas, tiap kelompok diacak, lalu diambil BERGILIRAN
 * satu per satu dari kelompok terbesar ke terkecil. Hasilnya kursi 1, 2, 3
 * hampir selalu berasal dari kelas berbeda, dan kelas besar tidak menumpuk
 * di ruang terakhir.
 */
class UjianRuanganService
{
    /** Kapasitas bawaan satu ruang bila admin tidak menentukan. */
    public const KAPASITAS_BAWAAN = 20;

    // ═════════════════════════════════════════════════════════════════════
    // Ruangan
    // ═════════════════════════════════════════════════════════════════════

    public function simpanRuangan(Ujian $ujian, array $d, ?UjianRuangan $ruangan = null): UjianRuangan
    {
        $data = [
            'ujian_id'  => $ujian->id,
            'nama'      => trim($d['nama']),
            'kapasitas' => max(1, (int) ($d['kapasitas'] ?? self::KAPASITAS_BAWAAN)),
            'lokasi'    => $d['lokasi'] ?? null,
            'urutan'    => (int) ($d['urutan'] ?? 0),
        ];

        // Nama ruang dipakai manusia untuk mencocokkan denah di pintu dengan
        // daftar di layar; dua "Ruang 3" dalam satu paket membuat pencocokan
        // itu mustahil.
        $kembar = UjianRuangan::where('ujian_id', $ujian->id)
            ->where('nama', $data['nama'])
            ->when($ruangan, fn ($q) => $q->whereKeyNot($ruangan->id))
            ->exists();
        if ($kembar) {
            throw new \DomainException("Sudah ada ruang bernama \"{$data['nama']}\" di paket ujian ini.");
        }

        if ($ruangan) {
            // Kapasitas tidak boleh turun di bawah jumlah yang sudah duduk.
            // Kalau dibiarkan, ruang itu "kelebihan muatan" tanpa ada yang
            // dikeluarkan — angkanya merah di layar tapi santrinya tetap
            // terdaftar, dan tidak ada yang tahu siapa yang mestinya pindah.
            $terisi = $ruangan->peserta()->count();
            if ($data['kapasitas'] < $terisi) {
                throw new \DomainException(
                    "Kapasitas tidak bisa diturunkan ke {$data['kapasitas']}: sudah ada {$terisi} santri "
                    . "di {$ruangan->nama}. Pindahkan dulu yang kelebihan.");
            }

            $ruangan->update($data);

            return $ruangan->refresh();
        }

        return UjianRuangan::create($data);
    }

    /**
     * Buat beberapa ruang sekaligus: "Ruang 1".."Ruang N".
     *
     * Dipakai saat menyiapkan ujian dari nol — mengetik sepuluh ruang satu
     * per satu adalah pekerjaan yang tidak perlu ada.
     */
    public function buatRuanganMassal(Ujian $ujian, int $jumlah, int $kapasitas, string $awalan = 'Ruang'): int
    {
        $jumlah = max(1, min(50, $jumlah));
        $mulai  = (int) UjianRuangan::where('ujian_id', $ujian->id)->count();
        $dibuat = 0;

        for ($i = 1; $i <= $jumlah; $i++) {
            $nama = sprintf('%s %d', $awalan, $mulai + $i);
            if (UjianRuangan::where('ujian_id', $ujian->id)->where('nama', $nama)->exists()) {
                continue;
            }
            UjianRuangan::create([
                'ujian_id'  => $ujian->id,
                'nama'      => $nama,
                'kapasitas' => max(1, $kapasitas),
                'urutan'    => $mulai + $i,
            ]);
            $dibuat++;
        }

        return $dibuat;
    }

    /**
     * Hapus ruang. Ditolak bila sudah dipakai sesi — menghapusnya akan
     * menyeret sesi beserta jadwal dan absensinya lewat cascade.
     */
    public function hapusRuangan(UjianRuangan $ruangan): void
    {
        if ($ruangan->sesi()->exists()) {
            throw new \DomainException(
                'Ruang ini sudah dipakai pada jadwal sesi ujian. Hapus sesinya dulu.');
        }

        $ruangan->peserta()->delete();
        $ruangan->delete();
    }

    // ═════════════════════════════════════════════════════════════════════
    // Penyebaran peserta
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Sebar santri dari kelas terpilih ke seluruh ruang paket ujian ini.
     *
     * @param array $kelasIds kelas yang ikut ujian
     * @param string $pola    'selang_kelas' (bergiliran antar kelas) | 'acak' | 'urut_nama'
     * @param int[]|null $santriIds bila diisi, HANYA santri ini yang disebar —
     *        sisanya tidak ditempatkan di mana pun. Dipakai saat panitia
     *        mencentang nama satu per satu (mis. santri yang ujiannya
     *        disusulkan, atau yang sedang sakit, dikeluarkan dari sebaran).
     *        Null berarti seluruh anggota kelas terpilih.
     *
     * Penyebaran selalu MENULIS ULANG seluruh penempatan paket ini. Menambal
     * sebagian terdengar lebih sopan, tetapi menghasilkan denah yang separuh
     * lama separuh baru dan nomor kursi yang bentrok — lebih buruk daripada
     * mengacak ulang dan mencetak ulang denahnya.
     *
     * @return array{ditempatkan:int, ruangan:int, tak_tertampung:int, per_ruangan:array}
     */
    public function sebarPeserta(
        Ujian $ujian,
        array $kelasIds,
        string $pola = 'selang_kelas',
        ?array $santriIds = null,
    ): array {
        $ruangan = $ujian->ruangan()->get();
        if ($ruangan->isEmpty()) {
            throw new \DomainException('Belum ada ruang pada paket ujian ini. Buat ruangnya dulu.');
        }

        $kelasIds = array_values(array_filter($kelasIds));
        if (!$kelasIds) {
            throw new \DomainException('Pilih minimal satu kelas yang mengikuti ujian.');
        }

        $urutan = $this->susunUrutan($kelasIds, $pola, $santriIds);
        if (!$urutan) {
            throw new \DomainException($santriIds === null
                ? 'Tidak ada santri aktif pada kelas yang dipilih.'
                : 'Tidak ada satu pun nama tercentang yang masih aktif di kelas terpilih.');
        }

        $dayaTampung = (int) $ruangan->sum('kapasitas');

        $hasil = DB::transaction(function () use ($ujian, $ruangan, $urutan) {
            UjianPeserta::where('ujian_id', $ujian->id)->delete();

            $baris = [];
            $perRuangan = [];
            $now = now();
            $i = 0;

            // Jatah per ruang DIRATAKAN, bukan diisi berurutan sampai penuh.
            // Pengisian berurutan menghasilkan ruang terakhir berisi sisa:
            // terukur 121 santri di 7 ruang berkapasitas 20 menjadi
            // 20-20-20-20-20-20-1. Ruang ujian berisi satu orang itu janggal
            // dan boros pengawas. Yang ini membaginya 18-18-17-17-17-17-17.
            $jatah = $this->ratakan($ruangan->pluck('kapasitas')->all(), count($urutan));

            foreach ($ruangan as $idx => $r) {
                $kursi = 1;
                $batas = $jatah[$idx] ?? 0;
                while ($kursi <= $batas && $i < count($urutan)) {
                    $s = $urutan[$i];
                    $baris[] = [
                        'ujian_id'         => $ujian->id,
                        'ujian_ruangan_id' => $r->id,
                        'santri_id'        => $s['id'],
                        'kelas_id'         => $s['kelas_id'],
                        'nomor_kursi'      => $kursi,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ];
                    $kursi++;
                    $i++;
                }
                $perRuangan[$r->nama] = $kursi - 1;
            }

            foreach (array_chunk($baris, 300) as $bagian) {
                DB::table('ujian_peserta')->insert($bagian);
            }

            return ['ditempatkan' => count($baris), 'per_ruangan' => $perRuangan];
        });

        return $hasil + [
            'ruangan'        => $ruangan->count(),
            'daya_tampung'   => $dayaTampung,
            'tak_tertampung' => max(0, count($urutan) - $hasil['ditempatkan']),
        ];
    }

    /**
     * Bagi $jumlah orang ke sederet ruang seimbang, tanpa melewati kapasitas.
     *
     * Tiap ruang mengambil porsi dari sisa yang dibagi sisa ruang, dibulatkan
     * ke atas, lalu dipotong kapasitasnya. Ruang yang kapasitasnya kecil
     * otomatis menyerahkan kelebihannya ke ruang berikutnya.
     */
    private function ratakan(array $kapasitas, int $jumlah): array
    {
        $n = count($kapasitas);
        $jatah = [];
        $sisa = $jumlah;

        foreach ($kapasitas as $idx => $kap) {
            $ruangSisa = $n - $idx;
            $porsi = $ruangSisa > 0 ? (int) ceil($sisa / $ruangSisa) : 0;
            $ambil = max(0, min((int) $kap, $porsi, $sisa));
            $jatah[$idx] = $ambil;
            $sisa -= $ambil;
        }

        return $jatah;
    }

    /**
     * Susun urutan santri sesuai pola.
     *
     * 'selang_kelas' mengambil bergiliran dari tiap kelas sehingga kursi
     * berdampingan hampir selalu beda kelas. Kelompok diurutkan dari yang
     * TERBANYAK supaya kelas besar habis merata, bukan menumpuk di ekor.
     */
    private function susunUrutan(array $kelasIds, string $pola, ?array $santriIds = null): array
    {
        $perKelas = [];

        // Saringan nama dibuat sekali di luar perulangan. Dipakai sebagai
        // kunci array, bukan in_array(), supaya mencentang 500 nama tidak
        // berubah menjadi pencarian kuadratik.
        $pilih = $santriIds === null ? null : array_flip(array_map('intval', $santriIds));

        foreach ($kelasIds as $kelasId) {
            // anggotaKelas(): hanya keanggotaan yang masih berjalan. Tanpa itu
            // santri yang pernah pindah kelas ikut terbawa dari kelas lamanya.
            $daftar = Santri::where('is_aktif', true)
                ->anggotaKelas((int) $kelasId)
                ->orderBy('nama_lengkap')
                ->get(['santri.id', 'santri.nama_lengkap'])
                // Centang nama disaring DI SINI, bukan di pemanggil: dengan
                // begitu nama yang tercentang tapi sudah tidak aktif atau
                // sudah pindah kelas tetap gugur — pencentangnya tidak bisa
                // menyelundupkan santri ke dalam sebaran.
                ->filter(fn ($s) => $pilih === null || isset($pilih[(int) $s->id]))
                ->map(fn ($s) => ['id' => $s->id, 'kelas_id' => (int) $kelasId])
                ->values()->all();

            if ($daftar) $perKelas[] = $daftar;
        }

        if (!$perKelas) return [];

        if ($pola === 'urut_nama') {
            return array_merge(...$perKelas);
        }

        if ($pola === 'acak') {
            $semua = array_merge(...$perKelas);
            shuffle($semua);

            return $semua;
        }

        // selang_kelas: acak di dalam kelas, lalu ambil bergiliran.
        foreach ($perKelas as &$g) shuffle($g);
        unset($g);
        usort($perKelas, fn ($a, $b) => count($b) <=> count($a));

        $out = [];
        $terbesar = max(array_map('count', $perKelas));
        for ($i = 0; $i < $terbesar; $i++) {
            foreach ($perKelas as $g) {
                if (isset($g[$i])) $out[] = $g[$i];
            }
        }

        return $out;
    }

    /**
     * Daftar santri kelas terpilih untuk layar centang-nama.
     *
     * Dikembalikan apa adanya — yang sudah punya kursi pun ikut, ditandai
     * `ruang`-nya. Menyembunyikan yang sudah ditempatkan terasa rapi, tapi
     * membuat panitia tidak bisa melihat bahwa seseorang sudah masuk ruang
     * lain, lalu mencentangnya lagi tanpa sadar ia dipindahkan.
     *
     * @param int[] $kelasIds
     * @return array<int,array{id:int,nama:string,nisn:?string,kelas:string,kelas_id:int,ruang:?string}>
     */
    public function daftarSantri(Ujian $ujian, array $kelasIds): array
    {
        $kelasIds = array_values(array_filter(array_map('intval', $kelasIds)));
        if (!$kelasIds) return [];

        $sudah = UjianPeserta::where('ujian_id', $ujian->id)
            ->with('ruangan:id,nama')->get()
            ->mapWithKeys(fn ($p) => [(int) $p->santri_id => $p->ruangan?->nama]);

        $out = [];
        foreach (Kelas::whereIn('id', $kelasIds)->orderByRaw('CAST(tingkat AS UNSIGNED)')
                     ->orderBy('nama')->get(['id', 'nama']) as $k) {
            foreach (Santri::where('is_aktif', true)->anggotaKelas($k->id)
                         ->orderBy('nama_lengkap')->get(['santri.id', 'santri.nama_lengkap', 'santri.nip']) as $s) {
                $out[] = [
                    'id'       => (int) $s->id,
                    'nama'     => $s->nama_lengkap,
                    'nisn'     => $s->nip,
                    'kelas'    => $k->nama,
                    'kelas_id' => (int) $k->id,
                    'ruang'    => $sudah[(int) $s->id] ?? null,
                ];
            }
        }

        return $out;
    }

    /**
     * Tempatkan santri yang dicentang ke SATU ruang tertentu.
     *
     * Berbeda dari sebarPeserta: tidak menulis ulang paket, hanya menambah
     * ke ruang ini. Santri yang sudah duduk di ruang lain dicabut dulu dari
     * sana — satu santri satu kursi, selalu; kalau tidak, ia akan muncul di
     * dua daftar hadir dan dihitung dua kali.
     *
     * Nomor kursi ruang tujuan disusun ulang rapat dari 1 supaya tidak
     * berlubang setelah pencabutan.
     *
     * @param int[] $santriIds
     * @return array{ditambah:int,dipindah:int,terisi:int,ditolak:int}
     */
    public function tempatkanKeRuang(UjianRuangan $ruangan, array $santriIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $santriIds))));
        if (!$ids) {
            throw new \DomainException('Belum ada nama yang dicentang.');
        }

        // Hanya santri aktif. Nama yang dicentang lalu dinonaktifkan di tab
        // lain tidak boleh ikut mendapat kursi.
        $sah = Santri::where('is_aktif', true)->whereIn('id', $ids)->pluck('id')->all();
        if (!$sah) {
            throw new \DomainException('Tidak ada santri aktif di antara nama yang dicentang.');
        }

        return DB::transaction(function () use ($ruangan, $sah) {
            $lama = UjianPeserta::where('ujian_id', $ruangan->ujian_id)
                ->whereIn('santri_id', $sah)->get();

            $dipindah = $lama->where('ujian_ruangan_id', '!=', $ruangan->id)->count();
            $sudahDiSini = $lama->where('ujian_ruangan_id', $ruangan->id)->count();

            // Ruang yang ditinggalkan dicatat SEBELUM pencabutan, supaya
            // nomor kursinya ikut dirapatkan. Tanpa ini denah ruang asal
            // berlubang — terukur tersisa "4,5" setelah tiga orang pindah.
            $asal = $lama->pluck('ujian_ruangan_id')->unique()
                ->reject(fn ($id) => (int) $id === (int) $ruangan->id)->values();

            UjianPeserta::where('ujian_id', $ruangan->ujian_id)
                ->whereIn('santri_id', $sah)->delete();

            $terpakai = UjianPeserta::where('ujian_ruangan_id', $ruangan->id)->count();
            $muat     = max(0, (int) $ruangan->kapasitas - $terpakai);
            $diterima = array_slice($sah, 0, $muat);

            // Kelas aktif dicatat agar denah & laporan tetap bisa menyebut
            // asal kelasnya walau santri kelak pindah kelas.
            $kelas = DB::table('kelas_santri')->whereIn('santri_id', $diterima)
                ->where('is_aktif', true)->pluck('kelas_id', 'santri_id');

            $now = now();
            $baris = [];
            foreach ($diterima as $id) {
                $baris[] = [
                    'ujian_id'         => $ruangan->ujian_id,
                    'ujian_ruangan_id' => $ruangan->id,
                    'santri_id'        => $id,
                    'kelas_id'         => $kelas[$id] ?? null,
                    'nomor_kursi'      => 0,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ];
            }
            if ($baris) DB::table('ujian_peserta')->insert($baris);

            $this->rapikanKursi($ruangan);
            foreach (UjianRuangan::whereIn('id', $asal)->get() as $r) {
                $this->rapikanKursi($r);
            }

            return [
                'ditambah' => count($diterima) - $sudahDiSini,
                'dipindah' => $dipindah,
                'terisi'   => UjianPeserta::where('ujian_ruangan_id', $ruangan->id)->count(),
                'ditolak'  => count($sah) - count($diterima),
            ];
        });
    }

    /** Susun ulang nomor kursi satu ruang, rapat dari 1, urut nama. */
    private function rapikanKursi(UjianRuangan $ruangan): void
    {
        $daftar = UjianPeserta::where('ujian_ruangan_id', $ruangan->id)
            ->join('santri', 'santri.id', '=', 'ujian_peserta.santri_id')
            ->orderBy('santri.nama_lengkap')
            ->pluck('ujian_peserta.id');

        foreach ($daftar as $i => $id) {
            UjianPeserta::where('id', $id)->update(['nomor_kursi' => $i + 1]);
        }
    }

    /** Pindahkan satu santri ke ruang lain (koreksi manual setelah diacak). */
    public function pindahPeserta(UjianPeserta $peserta, UjianRuangan $tujuan): UjianPeserta
    {
        if ($tujuan->ujian_id !== $peserta->ujian_id) {
            throw new \DomainException('Ruang tujuan bukan milik paket ujian yang sama.');
        }
        if ((int) $peserta->ujian_ruangan_id === (int) $tujuan->id) {
            throw new \DomainException("Santri ini memang sudah di {$tujuan->nama}.");
        }
        if ($tujuan->sisaKursi() <= 0) {
            throw new \DomainException("Ruang {$tujuan->nama} sudah penuh.");
        }

        $asalId = (int) $peserta->ujian_ruangan_id;

        return DB::transaction(function () use ($peserta, $tujuan, $asalId) {
            $peserta->update(['ujian_ruangan_id' => $tujuan->id, 'nomor_kursi' => 0]);

            // Kedua ruang dirapikan: tujuan supaya kursinya urut nama, asal
            // supaya tidak berlubang. Versi lama hanya menempel di nomor
            // terakhir ruang tujuan dan meninggalkan celah di ruang asal —
            // denah yang melompat dari 7 ke 9 membuat pengawas menghitung
            // ulang kepala, dan itu persis yang ingin dihindari denah.
            $this->rapikanKursi($tujuan);
            if ($asal = UjianRuangan::find($asalId)) {
                $this->rapikanKursi($asal);
            }

            return $peserta->refresh();
        });
    }

    /**
     * Keluarkan satu santri dari ruangnya.
     *
     * Dipakai saat seseorang batal ikut (sakit, menyusul, pindah sekolah).
     * Barisnya dihapus, bukan ditandai: `ujian_peserta` adalah daftar SIAPA
     * YANG DUDUK DI MANA, dan santri tanpa kursi memang tidak punya tempat
     * di situ. Ia tetap muncul di layar centang dan bisa dimasukkan lagi.
     */
    public function keluarkanPeserta(UjianPeserta $peserta): void
    {
        $ruangan = $peserta->ruangan;

        DB::transaction(function () use ($peserta, $ruangan) {
            $peserta->delete();
            if ($ruangan) $this->rapikanKursi($ruangan);
        });
    }

    /**
     * Daftar santri untuk sebuah jadwal, SADAR UJIAN.
     *
     * Jadwal biasa mengambil daftarnya dari keanggotaan kelas. Jadwal sesi
     * ujian berbasis ruang tidak bisa: ruangnya berisi campuran beberapa
     * kelas, dan `jadwal_mengajar.kelas_id` bahkan kosong. Fungsi ini satu-
     * satunya tempat perbedaan itu diputuskan, supaya pemanggilnya tidak
     * perlu tahu apa-apa soal ujian.
     *
     * Mengembalikan null bila jadwal ini bukan sesi ujian berbasis ruang —
     * pemanggil lalu memakai jalur kelas seperti biasa.
     */
    public function santriJadwal(\App\Models\JadwalMengajar $jadwal): ?\Illuminate\Support\Collection
    {
        if (!$jadwal->ujian_sesi_id) return null;

        $sesi = \App\Models\UjianSesi::find($jadwal->ujian_sesi_id);
        if (!$sesi || !$sesi->ujian_ruangan_id) return null;

        // Penjaga tambahan TIDAK membawa roster: satu ruang dijaga dua orang
        // tidak boleh menghasilkan dua set absensi untuk santri yang sama.
        if (! $jadwal->ujian_bawa_roster) return collect();

        return UjianPeserta::where('ujian_ruangan_id', $sesi->ujian_ruangan_id)
            ->with('santri:id,nama_lengkap,nip')
            ->orderBy('nomor_kursi')
            ->get()
            ->map(fn ($p) => $p->santri)
            ->filter()
            ->values();
    }

    /** Ringkasan untuk layar admin. */
    public function ringkas(Ujian $ujian): array
    {
        $ruangan = $ujian->ruangan()->withCount('peserta')->get();

        return [
            'ruangan'      => $ruangan->count(),
            'daya_tampung' => (int) $ruangan->sum('kapasitas'),
            'ditempatkan'  => (int) $ruangan->sum('peserta_count'),
            'kelas_terlibat' => UjianPeserta::where('ujian_id', $ujian->id)
                ->distinct()->count('kelas_id'),
            'per_ruangan'  => $ruangan->map(fn ($r) => [
                'id'        => $r->id,
                'nama'      => $r->nama,
                'kapasitas' => $r->kapasitas,
                'terisi'    => $r->peserta_count,
                'lokasi'    => $r->lokasi,
            ])->values()->all(),
        ];
    }

    /** Kelas sekolah yang bisa dipilih, berikut jumlah santri aktifnya. */
    public function opsiKelas(): array
    {
        return Kelas::where('is_aktif', true)->where('jenis', 'sekolah')
            ->orderByRaw('CAST(tingkat AS UNSIGNED)')->orderBy('nama')
            ->get(['id', 'nama', 'tingkat'])
            ->map(fn ($k) => [
                'id'      => $k->id,
                'nama'    => $k->nama,
                'tingkat' => (int) $k->tingkat,
                'jenjang' => (int) $k->tingkat >= SasaranSantriService::TINGKAT_MA ? 'MA' : 'SMP',
                'santri'  => Santri::where('is_aktif', true)->anggotaKelas($k->id)->count(),
            ])->all();
    }
}
