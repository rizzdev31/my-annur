<?php

namespace App\Services;

use App\Models\AbsensiMengajar;
use App\Models\JadwalMengajar;
use App\Models\Kelas;
use App\Models\LiburPembelajaran;
use App\Models\PeriodePenggajian;
use App\Models\SettingVakasi;
use App\Models\TahunAjaran;
use App\Models\TenagaPendidik;
use App\Models\Ujian;
use App\Models\UjianSesi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * UJIAN SEKOLAH — satu pintu untuk paket ujian, sesinya, dan penjaganya.
 *
 * Aturan pokok yang menjaga semuanya tetap sinkron:
 *
 *  1. SESI UJIAN = JADWAL SEHARI. Saat penjaga ditunjuk, dibuatkan baris
 *     `jadwal_mengajar` dengan guru = penjaga, mapel = mata ujian, dan masa
 *     berlaku hanya tanggal itu. Dengan begitu absensi, roster santri, laporan,
 *     papan piket, kinerja, dan INVAL ikut bekerja tanpa jalur baru.
 *
 *  2. PEMBELAJARAN REGULER DIMATIKAN lewat LiburPembelajaran — bukan di sini —
 *     dengan `isi_absensi_santri = false`. Tanpa itu santri akan punya DUA
 *     catatan kehadiran pada hari yang sama (auto-hadir dari libur + roster
 *     ujian) dan persentase bulanannya terhitung ganda.
 *
 *  3. JADWAL UJIAN TIDAK BOLEH IKUT DILIBURKAN. `LiburMengajarService` sudah
 *     menyaring `bukanUjian()`; jangan dilepas, karena sesi ujian justru
 *     PENGGANTI pembelajaran yang diliburkan.
 *
 *  4. VAKASI PER SESI, bukan per JP. Sesi ujian dikecualikan dari vakasi
 *     mengajar per-JP (PayrollCalculationService), dan bila di-inval, yang
 *     dibayar adalah penggantinya dengan nominal penjaga yang sama.
 */
class UjianService
{
    /** Tipe setting vakasi untuk penjaga ujian. */
    public const TIPE_VAKASI = 'jaga_ujian';

    // ══════════════════════════════════════════════════════════════════════
    // Paket
    // ══════════════════════════════════════════════════════════════════════

    public function buat(array $d, ?int $userId = null): Ujian
    {
        return DB::transaction(function () use ($d, $userId) {
            $ujian = Ujian::create([
                'nama'            => $d['nama'],
                'tanggal_mulai'   => $d['tanggal_mulai'],
                'tanggal_selesai' => $d['tanggal_selesai'] ?? null,
                'keterangan'      => $d['keterangan'] ?? null,
                'is_aktif'        => true,
                'dibuat_oleh'     => $userId,
            ]);

            return $ujian;
        });
    }

    /**
     * Ubah paket yang sudah berjalan — terutama RENTANG TANGGALNYA.
     *
     * Rentang tanggal bukan sekadar label: ia pagar bagi `tambahSesi()`, dan
     * ia yang menentukan hari-hari mana pembelajaran reguler dimatikan. Jadi
     * mengubahnya harus menyeret dua hal sekaligus, kalau tidak sistemnya
     * berselisih dengan dirinya sendiri:
     *
     *  • Sesi yang sudah ada tidak boleh jatuh DI LUAR rentang baru. Sesi
     *    seperti itu tetap punya jadwal, absensi, dan vakasi, tapi paketnya
     *    tidak lagi mengakuinya — dan tidak ada layar yang menampilkannya
     *    sebagai masalah. Ditolak di sini, dengan menyebut tanggalnya, bukan
     *    dihapus diam-diam.
     *
     *  • Libur Pembelajaran bentukan paket ini ikut digeser dan diisi ulang.
     *    Tanpa itu, hari yang baru masuk rentang masih menagih guru mengajar,
     *    dan hari yang keluar tetap diliburkan padahal tidak ada ujian.
     *
     * @return array{libur_disinkron:bool,hari:int}
     */
    public function ubah(Ujian $ujian, array $d): array
    {
        if ($ujian->is_dibatalkan) {
            throw new \DomainException('Paket ini sudah dibatalkan — tidak dapat diubah lagi.');
        }

        $mulai   = Carbon::parse($d['tanggal_mulai'])->startOfDay();
        $selesai = Carbon::parse($d['tanggal_selesai'] ?? $d['tanggal_mulai'])->startOfDay();

        if ($selesai->lt($mulai)) {
            throw new \DomainException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $diLuar = $ujian->sesi()
            ->where(fn ($q) => $q->whereDate('tanggal', '<', $mulai->toDateString())
                ->orWhereDate('tanggal', '>', $selesai->toDateString()))
            ->orderBy('tanggal')->get();

        if ($diLuar->isNotEmpty()) {
            $tgl = $diLuar->pluck('tanggal')->map(fn ($t) => $t->format('d M'))->unique()->take(5);
            throw new \DomainException(
                $diLuar->count() . ' sesi akan berada di luar rentang baru (' . $tgl->implode(', ')
                . ($diLuar->pluck('tanggal')->unique()->count() > 5 ? ', …' : '')
                . '). Hapus atau pindahkan sesi itu dulu, baru ubah tanggalnya.');
        }

        // Dibaca lewat kueri, bukan `$ujian->liburPembelajaran`: bila paketnya
        // baru saja disinkronkan dalam request yang sama, relasinya sudah
        // ter-cache sebagai null dan pematian pembelajaran diam-diam dilewati.
        $libur     = $ujian->liburPembelajaran()->first();
        $adaLibur  = $libur && ! $libur->is_dibatalkan;
        $tglGeser  = ! $ujian->tanggal_mulai->isSameDay($mulai)
                  || ! $ujian->tanggal_akhir->isSameDay($selesai);
        $bersihkan = $adaLibur && $tglGeser;

        // Menggeser rentang berarti membongkar tanda libur hari-hari LAMA lalu
        // memasangnya ulang pada rentang BARU. Hari lama yang periodenya sudah
        // terkunci tidak boleh ikut dibongkar: absensi di sana sudah masuk slip
        // gaji yang terbit, dan memulihkannya mengubah angka yang sudah dibayar
        // tanpa jejak.
        if ($bersihkan) {
            $terkunci = [];
            for ($t = $ujian->tanggal_mulai->copy(); $t->lte($ujian->tanggal_akhir); $t->addDay()) {
                if ($this->periodeTerkunci($t->toDateString())) $terkunci[] = $t->format('d M Y');
            }
            if ($terkunci) {
                throw new \DomainException(
                    'Rentang lama menyentuh periode penggajian yang sudah terkunci ('
                    . implode(', ', array_slice($terkunci, 0, 3))
                    . (count($terkunci) > 3 ? ', …' : '')
                    . '). Nama dan keterangan masih bisa diubah, tapi tanggalnya tidak — '
                    . 'membongkar tanda libur di sana akan mengubah slip yang sudah terbit.');
            }
        }

        // Ditangkap SEBELUM update: Eloquent menyegarkan `original` begitu
        // baris tersimpan, jadi getOriginal() setelahnya mengembalikan nilai
        // yang baru — pembersihan akan mulai dari tanggal yang keliru.
        $mulaiLama = $ujian->tanggal_mulai->copy();

        $ujian->update([
            'nama'            => $d['nama'],
            'tanggal_mulai'   => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'keterangan'      => $d['keterangan'] ?? null,
        ]);

        // Dibersihkan dari tanggal mulai LAMA, bukan dibatalkan: `dariTanggal`
        // membuat batalkanPembelajaran memulihkan absensinya tanpa mematikan
        // kegiatannya, sehingga sinkron berikutnya tinggal mengisi ulang pada
        // rentang baru. Ini juga menangani hari yang KELUAR dari rentang —
        // isiPembelajaran hanya mengisi ke depan, ia tidak pernah mencabut.
        if ($bersihkan) {
            app(LiburMengajarService::class)->batalkanPembelajaran(
                $libur, 'Rentang paket ujian diubah', null,
                $mulaiLama->min($mulai)->toDateString(),
            );
        }

        // Di luar transaksi: isiPembelajaran() menulis jurnal & roster untuk
        // tiap hari dalam rentang — pekerjaan panjang yang tak perlu menahan
        // kunci baris paket.
        if ($adaLibur) {
            $this->sinkronLiburPembelajaran($ujian->fresh());
        }

        return [
            'libur_disinkron' => $adaLibur,
            'dibersihkan'     => $bersihkan,
            'hari'            => $mulai->diffInDays($selesai) + 1,
        ];
    }

    /**
     * Matikan pembelajaran reguler untuk kelas-kelas yang berujian.
     *
     * Rosternya SENGAJA tidak diisi (`isi_absensi_santri = false`): kehadiran
     * hari itu dicatat oleh sesi ujian, sehingga tidak ada catatan ganda.
     */
    public function sinkronLiburPembelajaran(Ujian $ujian): ?LiburPembelajaran
    {
        $kelasIds = $this->kelasBerujian($ujian);
        if ($kelasIds->isEmpty()) return null;

        $libur = $ujian->liburPembelajaran;
        $atribut = [
            'nama'               => 'Ujian: ' . $ujian->nama,
            'tanggal'            => $ujian->tanggal_mulai->toDateString(),
            'tanggal_selesai'    => $ujian->tanggal_akhir->toDateString(),
            'cakupan'            => 'kelas',
            'jenis_kelas'        => null,
            'jam_mulai'          => null,
            'jam_selesai'        => null,
            'materi_jurnal'      => 'Ujian: ' . $ujian->nama,
            'hitung_jp'          => true,
            // Kehadiran santri dicatat lewat sesi ujian — jangan dobel.
            'isi_absensi_santri' => false,
            'status_santri'      => 'hadir',
            'keterangan'         => 'Dibuat otomatis oleh paket ujian.',
            'is_aktif'           => true,
            'dibuat_oleh'        => $ujian->dibuat_oleh,
        ];

        if ($libur && !$libur->is_dibatalkan) {
            $libur->update($atribut);
        } else {
            $libur = LiburPembelajaran::create($atribut);
            $ujian->update(['libur_pembelajaran_id' => $libur->id]);
        }

        $libur->kelas()->sync($kelasIds->all());
        LiburMengajarService::lupakanPeta();

        app(LiburMengajarService::class)->isiPembelajaran($libur->fresh());

        return $libur->fresh();
    }

    /**
     * Kelas mana saja yang sedang berujian.
     *
     * Dua sumber, dan urutannya penting. Sejak ujian berbasis RUANG,
     * `ujian_sesi.kelas_id` memang KOSONG — satu ruang berisi campuran
     * beberapa kelas. Membacanya dari sana menghasilkan koleksi berisi satu
     * nilai null: tidak kosong, jadi pemeriksaan `isEmpty()` lolos, lalu
     * `sync([null])` menambal pivot dengan kelas yang tidak ada. Akibatnya
     * "Matikan Pembelajaran" tampak berhasil padahal tidak ada satu kelas pun
     * yang diliburkan — guru tetap ditagih mengajar di hari ujian.
     *
     * Kelas peserta yang sebenarnya ada di `ujian_peserta.kelas_id` (dicatat
     * saat penyebaran). Sesi berkelas tetap dibaca sebagai cadangan untuk
     * paket pola lama.
     */
    private function kelasBerujian(Ujian $ujian): Collection
    {
        $dariPeserta = $ujian->peserta()->whereNotNull('kelas_id')
            ->distinct()->pluck('kelas_id');

        $dariSesi = $ujian->sesi()->whereNotNull('kelas_id')
            ->distinct()->pluck('kelas_id');

        return $dariPeserta->merge($dariSesi)->unique()->values();
    }

    /** Batalkan paket: hapus jadwal & absensi bentukannya, lalu pulihkan pembelajaran. */
    public function batalkan(Ujian $ujian, ?string $alasan = null, ?int $userId = null): array
    {
        $hasil = ['sesi' => 0, 'jadwal' => 0, 'absensi' => 0, 'terbayar' => 0];

        DB::transaction(function () use ($ujian, $alasan, $userId, &$hasil) {
            foreach ($ujian->sesi as $sesi) {
                // Sesi yang vakasinya sudah dibayar tidak dibongkar — slipnya sudah terbit.
                if ($sesi->vakasi_dibayar) { $hasil['terbayar']++; continue; }

                $hasil['absensi'] += $this->hapusJadwalSesi($sesi);
                $hasil['sesi']++;
            }

            $ujian->update([
                'is_aktif'          => false,
                'dibatalkan_pada'   => now(),
                'alasan_pembatalan' => $alasan,
                'dibatalkan_oleh'   => $userId,
            ]);

            if ($ujian->liburPembelajaran && !$ujian->liburPembelajaran->is_dibatalkan) {
                app(LiburMengajarService::class)->batalkanPembelajaran(
                    $ujian->liburPembelajaran, 'Paket ujian dibatalkan', $userId
                );
            }
        });

        LiburMengajarService::lupakanPeta();
        return $hasil;
    }

    // ══════════════════════════════════════════════════════════════════════
    // Sesi
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Tambah satu sesi ujian.
     *
     * @throws \DomainException bila tanggalnya di luar paket, periodenya terkunci,
     *         atau kelasnya sudah punya sesi pada jam yang beririsan.
     */
    public function tambahSesi(Ujian $ujian, array $d): UjianSesi
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();

        if (!in_array($tanggal, $ujian->tanggalCakupan(), true)) {
            throw new \DomainException('Tanggal sesi harus berada dalam rentang paket ujian.');
        }
        if ($this->periodeTerkunci($tanggal)) {
            throw new \DomainException('Periode penggajian tanggal itu sudah terkunci atau slipnya sudah terbit.');
        }
        if (\App\Models\HariLibur::isLibur($tanggal)) {
            throw new \DomainException('Tanggal itu hari libur penuh — sesi ujian tidak akan pernah berjalan.');
        }

        $jamMulai   = $this->jam($d['jam_mulai']);
        $jamSelesai = $this->jam($d['jam_selesai']);
        if ($jamSelesai <= $jamMulai) {
            throw new \DomainException('Jam selesai harus setelah jam mulai.');
        }

        // Satuan sesi adalah RUANG. Kelas tetap diterima untuk pola lama
        // (satu kelas utuh satu sesi), tapi ruang yang diutamakan: satu ruang
        // berisi campuran beberapa kelas, dan kelas_id-nya memang kosong.
        $ruanganId = isset($d['ujian_ruangan_id']) ? (int) $d['ujian_ruangan_id'] : null;
        $kelasId   = isset($d['kelas_id']) && $d['kelas_id'] ? (int) $d['kelas_id'] : null;

        if (!$ruanganId && !$kelasId) {
            throw new \DomainException('Sesi harus menyebut ruang ujian atau kelas.');
        }

        if ($ruanganId) {
            $ruang = \App\Models\UjianRuangan::find($ruanganId);
            if (!$ruang || $ruang->ujian_id !== $ujian->id) {
                throw new \DomainException('Ruang itu bukan milik paket ujian ini.');
            }
            if ($bentrok = $this->sesiRuangBentrok($ruanganId, $tanggal, $jamMulai, $jamSelesai)) {
                throw new \DomainException(
                    "Ruang {$ruang->nama} sudah dipakai sesi {$bentrok->jamLabel()} pada tanggal itu.");
            }
        } elseif ($bentrok = $this->sesiKelasBentrok($ujian, $kelasId, $tanggal, $jamMulai, $jamSelesai)) {
            throw new \DomainException("Kelas ini sudah punya sesi ujian {$bentrok->jamLabel()} pada tanggal itu.");
        }

        $menit = (int) round((strtotime("1970-01-01 {$jamSelesai}") - strtotime("1970-01-01 {$jamMulai}")) / 60);

        $sesi = UjianSesi::create([
            'ujian_id'          => $ujian->id,
            'tanggal'           => $tanggal,
            'jam_mulai'         => $jamMulai,
            'jam_selesai'       => $jamSelesai,
            'ujian_ruangan_id'  => $ruanganId,
            'kelas_id'          => $kelasId,
            'mata_pelajaran_id' => (int) $d['mata_pelajaran_id'],
            'ruangan'           => $d['ruangan'] ?? ($ruanganId ? \App\Models\UjianRuangan::find($ruanganId)?->nama : null),
            // JP hanya catatan; vakasi penjaga tetap per sesi.
            'jumlah_jp'         => max(1, (int) round($menit / 45)),
            'catatan'           => $d['catatan'] ?? null,
        ]);

        if (!empty($d['penjaga_id'])) {
            $this->tunjukPenjaga($sesi, (int) $d['penjaga_id']);
        }

        return $sesi->fresh();
    }

    /**
     * Susun banyak sesi sekaligus: setiap slot jam × setiap kelas × setiap tanggal.
     * Bentrok & tanggal terkunci dilewati dan dilaporkan, bukan menggagalkan semuanya.
     *
     * @param array $slot  [['tanggal'=>, 'jam_mulai'=>, 'jam_selesai'=>, 'mata_pelajaran_id'=>], ...]
     * @param int[] $kelasIds
     */
    public function generate(Ujian $ujian, array $slot, array $kelasIds): array
    {
        return $this->generateSesi($ujian, $slot, ['kelas' => $kelasIds]);
    }

    /**
     * Susun banyak sesi sekaligus: tiap slot jam × tiap SASARAN.
     *
     * Sasarannya bisa ruang (`['ruangan' => [id,...]]`) atau kelas
     * (`['kelas' => [id,...]]`). Ruang adalah pola yang dipakai sekarang:
     * satu slot jam menghasilkan satu sesi per ruang, dan tiap ruang sudah
     * berisi campuran santri hasil penyebaran.
     *
     * Bentrok dan tanggal terkunci DILEWATI dan dilaporkan, bukan
     * menggagalkan seluruh penyusunan — panitia biasanya menyusun ulang
     * berkali-kali, dan satu tabrakan tidak boleh membuang sisanya.
     */
    public function generateSesi(Ujian $ujian, array $slot, array $sasaran): array
    {
        $hasil = ['dibuat' => 0, 'dilewati' => 0, 'alasan' => []];

        $pakaiRuang = !empty($sasaran['ruangan']);
        $daftar = $pakaiRuang ? $sasaran['ruangan'] : ($sasaran['kelas'] ?? []);

        foreach ($slot as $s) {
            foreach ($daftar as $id) {
                $kunci = $pakaiRuang ? ['ujian_ruangan_id' => $id] : ['kelas_id' => $id];
                try {
                    $this->tambahSesi($ujian, $s + $kunci);
                    $hasil['dibuat']++;
                } catch (\DomainException $e) {
                    $hasil['dilewati']++;
                    $nama = $pakaiRuang
                        ? (\App\Models\UjianRuangan::find($id)?->nama ?? "ruang #{$id}")
                        : (Kelas::find($id)?->nama ?? "kelas #{$id}");
                    $hasil['alasan'][] = "{$s['tanggal']} {$nama}: " . $e->getMessage();
                }
            }
        }

        return $hasil;
    }

    /** Hapus satu sesi beserta jadwal & absensi bentukannya. */
    public function hapusSesi(UjianSesi $sesi): void
    {
        if ($sesi->vakasi_dibayar) {
            throw new \DomainException('Sesi ini vakasinya sudah dibayar — tidak dapat dihapus.');
        }

        DB::transaction(function () use ($sesi) {
            $this->hapusJadwalSesi($sesi);
            $sesi->delete();
        });
        LiburMengajarService::lupakanPeta();
    }

    // ══════════════════════════════════════════════════════════════════════
    // Penjaga
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Tunjuk/ganti penjaga. Inilah yang membuat (atau memperbarui) jadwal sehari
     * sesi ini — tanpa penjaga, tidak ada jadwal, sehingga tidak ada yang ditagih
     * absensinya.
     *
     * @throws \DomainException bila penjaga berhalangan (lihat alasanTakBolehJaga).
     */
    public function tunjukPenjaga(UjianSesi $sesi, int $penjagaId): UjianSesi
    {
        if ($alasan = $this->alasanTakBolehJaga($sesi, $penjagaId)) {
            throw new \DomainException($alasan);
        }

        return DB::transaction(function () use ($sesi, $penjagaId) {
            $lamaJadwal = $sesi->jadwal;

            // Penjaga diganti sementara sesinya SUDAH diabsen → absensinya ikut
            // tidak sah, jadi dibersihkan agar tidak menempel pada orang yang salah.
            if ($lamaJadwal && (int) $sesi->penjaga_id !== $penjagaId) {
                AbsensiMengajar::where('jadwal_mengajar_id', $lamaJadwal->id)->delete();
            }

            $penjagaLama = $sesi->penjaga_id;
            $nominal = $sesi->vakasi_dibayar ? $sesi->nominal_vakasi : $this->nominalVakasi($penjagaId);

            $sesi->update([
                'penjaga_id'     => $penjagaId,
                // Snapshot nominal: tarif boleh berubah tanpa mengubah slip terbit.
                'nominal_vakasi' => $nominal,
            ]);

            // Pivot penjaga: yang utama dicatat juga di sana supaya seluruh
            // penjaga satu sesi bisa dibaca dari satu tempat.
            if ($penjagaLama && $penjagaLama !== $penjagaId) {
                \App\Models\UjianSesiPenjaga::where('ujian_sesi_id', $sesi->id)
                    ->where('tenaga_pendidik_id', $penjagaLama)->where('is_utama', true)->delete();
                $this->hapusJadwalPenjaga($sesi, $penjagaLama);
            }

            \App\Models\UjianSesiPenjaga::updateOrCreate(
                ['ujian_sesi_id' => $sesi->id, 'tenaga_pendidik_id' => $penjagaId],
                ['is_utama' => true, 'nominal_vakasi' => $nominal],
            );

            $this->pastikanJadwal($sesi->fresh(), $penjagaId, true);
            LiburMengajarService::lupakanPeta();

            return $sesi->fresh();
        });
    }

    /**
     * Tambahkan penjaga PENDAMPING pada sesi yang sudah punya penjaga utama.
     *
     * Pendamping mendapat jadwalnya sendiri — jadi absensi mengajar, JP, dan
     * vakasinya terhitung seperti penjaga utama — tetapi jadwalnya TIDAK
     * membawa daftar santri. Kalau dibawa, satu santri akan terabsen dua kali
     * untuk ruang yang sama.
     */
    public function tambahPendamping(UjianSesi $sesi, int $tpId): \App\Models\UjianSesiPenjaga
    {
        if (!$sesi->penjaga_id) {
            throw new \DomainException('Tunjuk penjaga utamanya dulu sebelum menambah pendamping.');
        }
        if ((int) $sesi->penjaga_id === $tpId) {
            throw new \DomainException('Guru ini sudah menjadi penjaga utama sesi tersebut.');
        }
        if ($alasan = $this->alasanTakBolehJaga($sesi, $tpId)) {
            throw new \DomainException($alasan);
        }

        // Menambah ulang guru yang sama hanya menyegarkan barisnya
        // (updateOrCreate) — kecuali vakasinya sudah dibayar. Menyegarkan
        // nominal yang sudah masuk slip akan membuat slip dan tabelnya
        // berselisih tanpa jejak, dan selisih itu baru ketahuan saat ada
        // yang menghitung ulang berbulan-bulan kemudian.
        $sudah = \App\Models\UjianSesiPenjaga::where('ujian_sesi_id', $sesi->id)
            ->where('tenaga_pendidik_id', $tpId)->first();
        if ($sudah?->vakasi_dibayar) {
            throw new \DomainException(
                'Guru ini sudah terdaftar sebagai pendamping sesi tersebut dan vakasinya sudah dibayar.');
        }

        return DB::transaction(function () use ($sesi, $tpId) {
            $baris = \App\Models\UjianSesiPenjaga::updateOrCreate(
                ['ujian_sesi_id' => $sesi->id, 'tenaga_pendidik_id' => $tpId],
                ['is_utama' => false, 'nominal_vakasi' => $this->nominalVakasi($tpId)],
            );

            $this->pastikanJadwal($sesi, $tpId, false);
            LiburMengajarService::lupakanPeta();

            return $baris;
        });
    }

    /** Lepas satu pendamping (penjaga utama dilepas lewat lepasPenjaga). */
    public function lepasPendamping(UjianSesi $sesi, int $tpId): void
    {
        $baris = \App\Models\UjianSesiPenjaga::where('ujian_sesi_id', $sesi->id)
            ->where('tenaga_pendidik_id', $tpId)->first();

        if (!$baris) return;
        if ($baris->is_utama) {
            throw new \DomainException('Itu penjaga utama — lepaskan lewat tombol lepas penjaga.');
        }
        if ($baris->vakasi_dibayar) {
            throw new \DomainException('Vakasi pendamping ini sudah dibayar, tidak dapat dilepas.');
        }

        DB::transaction(function () use ($sesi, $tpId, $baris) {
            $this->hapusJadwalPenjaga($sesi, $tpId);
            $baris->delete();
        });
        LiburMengajarService::lupakanPeta();
    }

    /** Hapus jadwal (dan absensinya) milik SATU penjaga pada sesi ini. */
    private function hapusJadwalPenjaga(UjianSesi $sesi, int $tpId): int
    {
        $jadwal = JadwalMengajar::where('ujian_sesi_id', $sesi->id)
            ->where('tenaga_pendidik_id', $tpId)->get();

        $n = 0;
        foreach ($jadwal as $j) {
            $n += AbsensiMengajar::where('jadwal_mengajar_id', $j->id)->delete();
            $j->delete();
        }

        return $n;
    }

    /** Lepas penjaga (sesi kembali "belum ada penjaga") beserta jadwalnya. */
    public function lepasPenjaga(UjianSesi $sesi): UjianSesi
    {
        if ($sesi->vakasi_dibayar) {
            throw new \DomainException('Sesi ini vakasinya sudah dibayar — penjaganya tidak dapat dilepas.');
        }

        DB::transaction(function () use ($sesi) {
            $this->hapusJadwalSesi($sesi);
            $sesi->update(['penjaga_id' => null, 'nominal_vakasi' => 0]);
        });
        LiburMengajarService::lupakanPeta();

        return $sesi->fresh();
    }

    /**
     * Mengapa tendik ini tidak boleh menjaga sesi tsb (null = boleh).
     *
     * Pemeriksaannya LINTAS DUA DUNIA: jadwal pembelajaran reguler yang masih
     * berjalan DAN sesi ujian lain. Pembelajaran yang sudah diliburkan tidak
     * dihitung bentrok — justru guru itulah kandidat terbaik pada hari ujian.
     */
    public function alasanTakBolehJaga(UjianSesi $sesi, int $tpId): ?string
    {
        $tp = TenagaPendidik::find($tpId);
        if (!$tp || !$tp->is_aktif) return 'Tenaga pendidik tidak aktif.';

        $tanggal = $sesi->tanggal->toDateString();

        // 1. Izin resmi yang mencakup JAM sesi ujian ini. Izin berbasis jam
        //    (sementara / datang terlambat) tidak menggugurkan penjagaan di luar
        //    jamnya — guru itu justru hadir dan tersedia.
        $izin = app(PenggantiMengajarService::class)->izinUntukSesi(
            $tpId, $tanggal, (string) $sesi->jam_mulai, (string) $sesi->jam_selesai
        );
        if ($izin) {
            return 'Sedang izin (' . ($izin->jenisPengajuan?->nama ?? 'izin') . ')'
                . ($izin->isBerbasisJam() ? ' pada jam sesi itu.' : ' pada tanggal itu.');
        }

        // 2. Sesi ujian lain yang beririsan jam.
        $ujianLain = UjianSesi::where('penjaga_id', $tpId)
            ->whereDate('tanggal', $tanggal)
            ->where('id', '!=', $sesi->id)
            ->where('jam_mulai', '<', $sesi->jam_selesai)
            ->where('jam_selesai', '>', $sesi->jam_mulai)
            ->with('kelas:id,nama')->first();
        if ($ujianLain) {
            return 'Sudah menjaga ' . ($ujianLain->kelas?->nama ?? 'kelas lain')
                . ' pada ' . $ujianLain->jamLabel() . '.';
        }

        // 3. Jadwal pembelajaran reguler yang MASIH BERJALAN pada jam itu.
        $diliburkan = app(LiburMengajarService::class)->petaPembelajaran($tanggal);
        $bentrok = JadwalMengajar::with(['mataPelajaran:id,nama', 'kelasRel:id,nama'])
            ->where('tenaga_pendidik_id', $tpId)
            ->where('hari', TimezoneHelper::namaHariDB($sesi->tanggal))
            ->where('is_aktif', true)
            ->berlakuPada($tanggal)
            ->bukanUjian()
            ->where('jam_mulai', '<', $sesi->jam_selesai)
            ->where('jam_selesai', '>', $sesi->jam_mulai)
            ->get()
            ->reject(fn ($j) => isset($diliburkan[$j->id]))
            ->first();
        if ($bentrok) {
            return 'Masih ada pembelajaran ' . ($bentrok->mataPelajaran?->nama ?? '')
                . ' ' . ($bentrok->kelasRel?->nama ?? '') . ' pada jam itu.';
        }

        return null;
    }

    /**
     * Kandidat penjaga untuk satu sesi — SEMUA tendik aktif, masing-masing dengan
     * alasan bila tidak bisa, supaya admin melihat gambaran utuh (bukan daftar
     * yang menyusut tanpa penjelasan) sekaligus beban jaga masing-masing.
     */
    public function calonPenjaga(UjianSesi $sesi): Collection
    {
        $tanggal = $sesi->tanggal->toDateString();

        $beban = UjianSesi::whereDate('tanggal', $tanggal)->whereNotNull('penjaga_id')
            ->selectRaw('penjaga_id, COUNT(*) n')->groupBy('penjaga_id')->pluck('n', 'penjaga_id');
        $bebanPaket = UjianSesi::where('ujian_id', $sesi->ujian_id)->whereNotNull('penjaga_id')
            ->selectRaw('penjaga_id, COUNT(*) n')->groupBy('penjaga_id')->pluck('n', 'penjaga_id');

        return TenagaPendidik::where('is_aktif', true)->with('user:id,name')->get()
            ->map(function ($tp) use ($sesi, $beban, $bebanPaket) {
                $alasan = $this->alasanTakBolehJaga($sesi, $tp->id);
                return [
                    'id'           => $tp->id,
                    'nama'         => $tp->user?->name ?? '—',
                    'boleh'        => $alasan === null,
                    'alasan'       => $alasan,
                    'jaga_hari_ini'=> (int) ($beban[$tp->id] ?? 0),
                    'jaga_paket'   => (int) ($bebanPaket[$tp->id] ?? 0),
                ];
            })
            ->sortBy([['boleh', 'desc'], ['jaga_paket', 'asc'], ['nama', 'asc']])
            ->values();
    }

    /**
     * Sebar penjaga otomatis & merata ke sesi yang belum berpenjaga.
     * Yang bebannya paling sedikit dapat lebih dulu; sesi yang tak punya kandidat
     * dilewati dan dilaporkan.
     */
    public function sebarPenjaga(Ujian $ujian): array
    {
        $hasil = ['ditunjuk' => 0, 'gagal' => 0, 'alasan' => []];

        foreach ($ujian->sesi()->belumBerpenjaga()->get() as $sesi) {
            $calon = $this->calonPenjaga($sesi)->firstWhere('boleh', true);
            if (!$calon) {
                $hasil['gagal']++;
                $hasil['alasan'][] = $sesi->tanggal->toDateString() . ' ' . $sesi->jamLabel()
                    . ' ' . ($sesi->kelas?->nama ?? '—') . ': tidak ada guru yang bebas.';
                continue;
            }
            try {
                $this->tunjukPenjaga($sesi, (int) $calon['id']);
                $hasil['ditunjuk']++;
            } catch (\DomainException $e) {
                $hasil['gagal']++;
                $hasil['alasan'][] = $sesi->tanggal->toDateString() . ': ' . $e->getMessage();
            }
        }

        return $hasil;
    }

    // ══════════════════════════════════════════════════════════════════════
    // Inval penjaga (oleh admin)
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Penjaga berhalangan → alihkan sesi ini ke guru lain.
     *
     * Memakai mekanisme inval yang sudah ada (`digantikan_oleh` pada absensi
     * mengajar), sehingga: penjaga asli menjadi netral di kinerja, penggantinya
     * yang dinilai, dan VAKASI ikut pindah ke pengganti dengan nominal penjaga
     * yang sama (lihat UjianSesi::penjagaAktual()).
     *
     * Berbeda dengan inval mengajar biasa, di sini TIDAK disyaratkan adanya izin
     * resmi: keputusan Bapak 8 Okt 2026 menyerahkan inval ujian sepenuhnya ke
     * admin — penjaga bisa berhalangan mendadak tanpa pernah mengajukan izin.
     * Alasannya wajib dicatat sebagai gantinya.
     *
     * @throws \DomainException
     */
    public function invalPenjaga(UjianSesi $sesi, int $penggantiId, ?string $alasan = null): AbsensiMengajar
    {
        if (!$sesi->penjaga_id) {
            throw new \DomainException('Sesi ini belum punya penjaga — tunjuk penjaga dulu, bukan inval.');
        }
        if ($penggantiId === (int) $sesi->penjaga_id) {
            throw new \DomainException('Pengganti harus guru lain, bukan penjaga yang sama.');
        }
        $jadwal = $sesi->jadwal;
        if (!$jadwal) {
            throw new \DomainException('Jadwal sesi ini belum terbentuk.');
        }
        if ($sesi->vakasi_dibayar) {
            throw new \DomainException('Vakasi sesi ini sudah dibayar — tidak dapat dialihkan lagi.');
        }
        // Penggantinya harus benar-benar bebas: aturannya sama dengan daftar
        // kandidat, supaya pilihan yang tampil tidak pernah ditolak di sini.
        if ($tolak = $this->alasanTakBolehJaga($sesi, $penggantiId)) {
            throw new \DomainException($tolak);
        }

        $tanggal = $sesi->tanggal->toDateString();
        $ada = $sesi->absensi();

        // Sesi yang sudah benar-benar dijaga tidak boleh dialihkan — vakasinya
        // sudah menjadi hak orang yang menjaganya.
        if ($ada && in_array($ada->status, ['terlaksana', 'hadir'], true)) {
            throw new \DomainException('Sesi ini sudah diabsen penjaganya — tidak dapat dialihkan.');
        }
        if ($ada && $ada->status === 'pengganti' && (int) $ada->jp_terlaksana > 0) {
            throw new \DomainException('Pengganti sebelumnya sudah menjaga sesi ini.');
        }

        return DB::transaction(function () use ($sesi, $jadwal, $penggantiId, $tanggal, $alasan) {
            return AbsensiMengajar::updateOrCreate(
                ['jadwal_mengajar_id' => $jadwal->id, 'tanggal' => $tanggal],
                [
                    'tenaga_pendidik_id' => $sesi->penjaga_id,   // jejak penjaga asli
                    'digantikan_oleh'    => $penggantiId,        // yang menjaga & dibayar
                    'status'             => 'pengganti',
                    'jp_terlaksana'      => 0,                   // belum dijaga → belum dibayar
                    // Tanpa syarat izin, alasan inilah satu-satunya jejak keputusan admin.
                    'keterangan'         => 'Inval penjaga ujian'
                        . ($alasan ? ' — ' . $alasan : ''),
                ]
            );
        });
    }

    /** Batalkan inval: sesi kembali menjadi tanggung jawab penjaga yang ditunjuk. */
    public function batalkanInval(UjianSesi $sesi): void
    {
        $am = $sesi->absensi();
        if (!$am || !$am->digantikan_oleh) {
            throw new \DomainException('Sesi ini tidak sedang di-inval.');
        }
        if ($am->status === 'pengganti' && (int) $am->jp_terlaksana > 0) {
            throw new \DomainException('Pengganti sudah menjaga sesi ini — pembatalan akan menghapus bukti jaganya.');
        }

        app(KoreksiPembelajaranService::class)->lepaskanJejakAbsensi($am->id);
        $am->delete();   // kembali ke keadaan "belum ada catatan"; roster ikut terhapus
    }

    // ══════════════════════════════════════════════════════════════════════
    // Pembantu
    // ══════════════════════════════════════════════════════════════════════

    /** Buat/perbarui jadwal sehari milik sesi ini. */
    /**
     * Pastikan ada baris jadwal untuk SATU penjaga pada sesi ini.
     *
     * Dulu satu sesi = satu jadwal. Sejak satu ruang boleh dijaga lebih dari
     * satu guru, jadwalnya satu PER PENJAGA — supaya tiap penjaga punya
     * absensi mengajar, JP, dan vakasinya sendiri.
     *
     * Hanya jadwal `$bawaRoster` yang memuat daftar santri. Kalau semua
     * membawanya, satu santri akan terabsen sekali oleh tiap penjaga di ruang
     * yang sama.
     *
     * `kelas_id` sengaja dibiarkan null untuk sesi berbasis ruang: ruangnya
     * campuran, dan memaksakan satu kelas ke sana akan membuat laporan
     * kehadiran mengarang kelas yang tidak sesuai.
     */
    private function pastikanJadwal(UjianSesi $sesi, ?int $tpId = null, bool $bawaRoster = true): JadwalMengajar
    {
        $tpId ??= (int) $sesi->penjaga_id;

        $kelas = $sesi->kelas_id ? Kelas::find($sesi->kelas_id) : null;
        $ruang = $sesi->ujian_ruangan_id ? \App\Models\UjianRuangan::find($sesi->ujian_ruangan_id) : null;
        $ta    = TahunAjaran::where('is_aktif', true)->first()
            ?? TahunAjaran::orderByDesc('id')->first();
        $tanggal = $sesi->tanggal->toDateString();

        return JadwalMengajar::updateOrCreate(
            ['ujian_sesi_id' => $sesi->id, 'tenaga_pendidik_id' => $tpId],
            [
                'tahun_ajaran_id'    => $ta?->id,
                'mata_pelajaran_id'  => $sesi->mata_pelajaran_id,
                'kelas_id'           => $sesi->kelas_id,
                // Label yang dibaca manusia: nama ruang bila berbasis ruang.
                'kelas'              => $ruang?->nama ?? $kelas?->nama ?? '—',
                'hari'               => TimezoneHelper::namaHariDB($sesi->tanggal),
                'jam_mulai'          => $sesi->jam_mulai,
                'jam_selesai'        => $sesi->jam_selesai,
                'jumlah_jp'          => $sesi->jumlah_jp,
                'ruangan'            => $ruang?->nama ?? $sesi->ruangan,
                'is_aktif'           => true,
                'ujian_bawa_roster'  => $bawaRoster,
                // Hanya berlaku pada tanggalnya — inilah yang mencegah sesi ujian
                // muncul lagi setiap pekan di hari yang sama.
                'berlaku_mulai'      => $tanggal,
                'berlaku_selesai'    => $tanggal,
            ]
        );
    }

    /** Hapus jadwal sesi + absensinya. Return jumlah absensi yang terhapus. */
    private function hapusJadwalSesi(UjianSesi $sesi): int
    {
        // SELURUH jadwal sesi, bukan hanya milik penjaga utama: sejak satu
        // ruang boleh dijaga berdua, jadwal pendamping akan tertinggal yatim
        // bila yang dibuang cuma satu.
        $jadwal = $sesi->semuaJadwal()->get();
        if ($jadwal->isEmpty()) return 0;

        $idAbsensi = AbsensiMengajar::whereIn('jadwal_mengajar_id', $jadwal->pluck('id'))->pluck('id');
        $n = $idAbsensi->count();
        // Log koreksi ber-FK tanpa cascade — rujukannya dilepas dulu.
        app(KoreksiPembelajaranService::class)->lepaskanJejakAbsensi($idAbsensi->all());
        AbsensiMengajar::whereIn('id', $idAbsensi)->delete();  // roster ikut (cascade)
        JadwalMengajar::whereIn('id', $jadwal->pluck('id'))->delete();

        return $n;
    }

    /** Nominal vakasi jaga ujian yang berlaku untuk tendik tsb. */
    /**
     * Keadaan tarif vakasi jaga ujian.
     *
     * Perlu terlihat SEBELUM orang menunjuk penjaga, karena nominalnya
     * dibekukan saat penunjukan — bukan saat gaji dihitung. Kalau tarifnya
     * belum ada ketika penugasan dibuat, sesi itu terkunci di Rp 0 selamanya;
     * mengatur tarif belakangan tidak memperbaiki sesi yang sudah terlanjur
     * ditunjuk. Tanpa peringatan, kegagalannya senyap: semuanya tampak
     * berjalan dan baru ketahuan di slip gaji akhir bulan.
     *
     * @return array{siap:bool,umum:?float,khusus:int}
     */
    public function keadaanVakasi(): array
    {
        $aktif = SettingVakasi::where('tipe_aktivitas', self::TIPE_VAKASI)
            ->where('is_aktif', true)->get();

        $umum = $aktif->firstWhere('berlaku_untuk_semua', true);

        return [
            'siap'   => $aktif->isNotEmpty(),
            'umum'   => $umum ? (float) $umum->nominal : null,
            'khusus' => $aktif->where('berlaku_untuk_semua', false)->count(),
        ];
    }

    public function nominalVakasi(int $tpId): float
    {
        $tp = TenagaPendidik::find($tpId);
        if (!$tp) return 0.0;

        $setting = SettingVakasi::where('tipe_aktivitas', self::TIPE_VAKASI)
            ->where('is_aktif', true)->get()
            ->first(function ($v) use ($tp) {
                if ($v->berlaku_untuk_semua) return true;
                if ($v->lingkup === 'per_individu') {
                    return in_array($tp->id, (array) $v->tenaga_pendidik_ids, true);
                }
                if ($v->lingkup === 'per_jabatan') {
                    return in_array($tp->jabatan_id, (array) $v->jabatan_ids, true);
                }
                return false;
            });

        return (float) ($setting->nominal ?? 0);
    }

    /**
     * Sesi lain yang memakai ruang yang sama dan jamnya beririsan.
     *
     * Dicari lintas PAKET ujian, bukan hanya dalam paket ini: ruang fisik
     * yang sama tidak bisa dipakai ujian SMP dan MA sekaligus, sekalipun
     * keduanya disusun sebagai paket terpisah.
     */
    private function sesiRuangBentrok(int $ruanganId, string $tanggal, string $jamMulai, string $jamSelesai): ?UjianSesi
    {
        return UjianSesi::where('ujian_ruangan_id', $ruanganId)
            ->whereDate('tanggal', $tanggal)
            ->where('jam_mulai', '<', $jamSelesai)
            ->where('jam_selesai', '>', $jamMulai)
            ->first();
    }

    private function sesiKelasBentrok(Ujian $ujian, int $kelasId, string $tanggal, string $jamMulai, string $jamSelesai): ?UjianSesi
    {
        return UjianSesi::where('kelas_id', $kelasId)
            ->whereDate('tanggal', $tanggal)
            ->where('jam_mulai', '<', $jamSelesai)
            ->where('jam_selesai', '>', $jamMulai)
            ->first();
    }

    private function periodeTerkunci(string $tanggal): bool
    {
        $periode = PeriodePenggajian::untukTanggal($tanggal);
        if (!$periode) return false;

        return $periode->dikunci_pada !== null || $periode->penggajian()->exists();
    }

    private function jam(string $jam): string
    {
        return strlen($jam) === 5 ? $jam . ':00' : $jam;
    }
}
