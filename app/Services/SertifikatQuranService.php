<?php

namespace App\Services;

use App\Models\TugasTasmi;
use App\Models\TugasTasnif;

/**
 * Satu-satunya penyusun data sertifikat Qur'an (tasmi' & tasnif).
 *
 * ── Kenapa ada ──────────────────────────────────────────────────────────
 * Sertifikatnya digambar satu komponen bersama (resources/js/Shared/
 * SertifikatQuran.vue) yang dipakai admin, PWA guru, dan PWA santri. Tapi
 * DATANYA dulu disusun di EMPAT tempat terpisah dengan tangan, dan keempatnya
 * sudah menyimpang — terukur 17 Nov 2026 dengan merekam keluaran asli
 * masing-masing:
 *
 *   santri tasmi'   : tanpa ambang, masukan, masukan_oleh
 *   santri tasnif   : tanpa ambang, masukan, masukan_oleh, rubrik_ada
 *   guru   tasnif   : tanpa rubrik_ada
 *   admin           : lengkap  ← dipakai sebagai acuan
 *
 * Akibatnya nyata, bukan sekadar rapi-rapian: komponennya memakai
 * `data.rubrik_ada !== false` untuk memutuskan menggambar tabel rubrik atau
 * ringkasan "Nilai akhir". Karena `rubrik_ada` HILANG (bukan false) di jalur
 * tasnif guru & santri, tasnif yang belum punya nilai rubrik menggambar tabel
 * berisi empat baris kosong, sementara admin menggambar ringkasannya dengan
 * benar. Satu berkas yang sama, tiga hasil berbeda.
 *
 * Wali juga tidak pernah melihat masukan pimpinan dan ambang kelulusan,
 * padahal keduanya tercetak di sertifikat yang dipegang guru dan admin.
 *
 * ── Aturannya ───────────────────────────────────────────────────────────
 * Semua pemanggil WAJIB lewat sini. Kalau ada ruas baru di sertifikat,
 * tambahkan di `payload()` — bukan di controller — supaya ketiga layar
 * berubah bersama.
 *
 * Yang TIDAK diurus di sini: siapa boleh melihat. Kepemilikan santri,
 * keberadaan tenaga pendidik, dan hak admin tetap diperiksa controller
 * masing-masing, karena aturannya memang berbeda per pintu.
 */
class SertifikatQuranService
{
    public const LEMBAGA = 'Pondok Pesantren An Nur Sidoarjo';
    public const ALAMAT  = 'Jalan KH Ahmad Dahlan, Penatarsewu, Tanggulangin, Sidoarjo, Jawa Timur';

    /** Relasi yang WAJIB ikut termuat; kalau kurang, namanya jatuh ke '—'. */
    public const RELASI = [
        'santri:id,nama_lengkap,nip',
        'penguji.user:id,name',
        'pengampu.user:id,name',
        'masukanOleh:id,name',
    ];

    public static function normalJenis(?string $jenis): string
    {
        return $jenis === 'tasnif' ? 'tasnif' : 'tasmi';
    }

    /** Muat satu tugas lengkap dengan relasinya. */
    public static function muat(string $jenis, int|string $id): TugasTasmi|TugasTasnif
    {
        return self::normalJenis($jenis) === 'tasnif'
            ? TugasTasnif::with(self::RELASI)->findOrFail($id)
            : TugasTasmi::with(self::RELASI)->findOrFail($id);
    }

    /**
     * Sertifikat hanya untuk hasil yang SUDAH dinilai dan LULUS.
     * Satu aturan, supaya tidak ada pintu yang lebih longgar dari pintu lain.
     */
    public static function siap(TugasTasmi|TugasTasnif $t): bool
    {
        return $t->status === 'selesai' && (bool) $t->lulus;
    }

    /** Ambang kelulusan yang tercetak di sertifikat. */
    public static function ambang(string $jenis): float
    {
        return self::normalJenis($jenis) === 'tasnif'
            ? (float) TasnifService::NILAI_LULUS
            : (float) TahfidzService::NILAI_LULUS_TASMI;
    }

    public static function predikat(float $n): string
    {
        return $n >= 9.5 ? 'Mumtaz (Istimewa)'
            : ($n >= 9 ? 'Jayyid Jiddan (Sangat Baik)'
            : ($n >= 8 ? 'Jayyid (Baik)' : 'Maqbul'));
    }

    /**
     * Empat komponen penilaian. URUTANNYA sengaja berbeda antara tasmi' dan
     * tasnif — itu urutan yang sudah dipakai di sertifikat tercetak, jangan
     * diseragamkan.
     */
    public static function rubrik(TugasTasmi|TugasTasnif $t, string $jenis): array
    {
        return self::normalJenis($jenis) === 'tasnif'
            ? [
                ['label' => 'Pemahaman Materi', 'nilai' => $t->nilai_pemahaman_materi],
                ['label' => 'Kelancaran',       'nilai' => $t->nilai_kelancaran],
                ['label' => 'Fashohah',         'nilai' => $t->nilai_fashohah],
                ['label' => 'Makhorijul Huruf', 'nilai' => $t->nilai_makhorijul_huruf],
            ]
            : [
                ['label' => 'Kelancaran',       'nilai' => $t->nilai_kelancaran],
                ['label' => 'Makhorijul Huruf', 'nilai' => $t->nilai_makhorijul_huruf],
                ['label' => 'Tajwid',           'nilai' => $t->nilai_tajwid],
                ['label' => 'Fashohah',         'nilai' => $t->nilai_fashohah],
            ];
    }

    /**
     * Bentuk data sertifikat — bentuk yang DIBACA SertifikatQuran.vue.
     *
     * `rubrik_ada` selalu dikirim, tidak pernah dibiarkan hilang: komponennya
     * membedakan false (gambar ringkasan) dari tidak-ada (gambar tabel), dan
     * ruas yang hilang itulah yang dulu membuat tasnif tanpa nilai tampil
     * sebagai tabel kosong.
     */
    public static function payload(TugasTasmi|TugasTasnif $t, string $jenis): array
    {
        $jenis = self::normalJenis($jenis);
        $nilai = (float) $t->nilai;
        $tgl   = $t->updated_at ?? now();

        $data = [
            'nomor' => $jenis === 'tasnif'
                ? sprintf('%03d/TASNIF-L%d/AN-NUR/%s', $t->id, $t->level, $tgl->format('Y'))
                : sprintf('%03d/TASMI-%d/AN-NUR/%s', $t->id, $t->juz, $tgl->format('Y')),
            'santri'   => ['nama' => $t->santri?->nama_lengkap ?? '—', 'nip' => $t->santri?->nip],
            'nilai'    => $nilai,
            'predikat' => self::predikat($nilai),
            'rubrik'   => self::rubrik($t, $jenis),
            // Penanda cabang tampilan — lihat catatan di docblock.
            'rubrik_ada' => $t->nilai_kelancaran !== null,
            'penguji'  => $t->penguji?->user?->name ?? '—',
            'pengampu' => $t->pengampu?->user?->name ?? '—',
            'catatan'  => $t->catatan,
            // Masukan pimpinan tampil di HALAMAN NILAI, terpisah dari catatan
            // penguji supaya jelas siapa yang berbicara.
            'masukan'      => $t->masukan_pimpinan,
            'masukan_oleh' => $t->masukanOleh?->name,
            'ambang'   => self::ambang($jenis),
            'tanggal'  => $tgl->locale('id')->isoFormat('D MMMM YYYY'),
            'lembaga'  => self::LEMBAGA,
            'program'  => $jenis === 'tasnif' ? "Tahsinul Qur'an" : "Tahfizhul Qur'an",
            'alamat'   => self::ALAMAT,
        ];

        if ($jenis === 'tasnif') {
            $data['level']       = $t->level;
            $data['level_label'] = TahsinService::levelLabel((int) $t->level);
        } else {
            $data['juz'] = $t->juz;
        }

        return $data;
    }
}
