<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Penanda versi build yang SEDANG dijalankan peramban.
 *
 * Gunanya satu: ketika ada laporan "di live belum berubah", penanda di sidebar
 * langsung menjawab build mana yang sedang berjalan di layar orang itu — tanpa
 * perlu membuka server. Penyebab tersering bukan deploy yang gagal, melainkan
 * tab SPA yang dibiarkan terbuka sejak sebelum deploy: navigasi Inertia tidak
 * mengunduh ulang app.js, jadi kode lama bisa hidup berjam-jam di satu tab.
 *
 * Nilainya di-cache per-request (bukan per-aplikasi) supaya tetap jujur ketika
 * aset dibangun ulang saat proses PHP masih hidup.
 */
final class VersiBuild
{
    private static ?array $info = null;

    /** @return array{versi:string,waktu:?string,sumber:string} */
    public static function info(): array
    {
        if (self::$info !== null) {
            return self::$info;
        }

        [$versi, $sumber] = self::resolve();

        return self::$info = [
            'versi'  => $versi,
            'waktu'  => self::waktuAset(),
            'sumber' => $sumber,
        ];
    }

    /**
     * @return array{0:string,1:string} [versi, sumber]
     */
    private static function resolve(): array
    {
        // 1. Build arg dari Docker. Satu-satunya yang benar di produksi:
        //    .git TIDAK ikut ke dalam image (lihat .dockerignore), jadi di
        //    container tidak ada repo yang bisa dibaca.
        $arg = trim((string) config('app.build'));
        if ($arg !== '') {
            return [substr($arg, 0, 12), 'commit'];
        }

        // 2. Repo kerja (pengembangan lokal). Dibaca sebagai berkas biasa,
        //    tanpa memanggil `git` — supaya tidak ada proses yang dijalankan
        //    pada setiap request.
        if ($sha = self::shaDariGit()) {
            return [substr($sha, 0, 7), 'commit'];
        }

        // 3. Jalan terakhir: sidik jari manifest aset. Selalu ada setelah
        //    build dan berubah setiap kali aset dibangun ulang — cukup untuk
        //    membedakan satu build dari build lainnya.
        $manifest = public_path('build/manifest.json');
        if (is_file($manifest)) {
            return [substr(hash_file('xxh128', $manifest), 0, 7), 'aset'];
        }

        return ['dev', 'tidak diketahui'];
    }

    private static function shaDariGit(): ?string
    {
        $dir = base_path('.git');
        if (!is_dir($dir)) {
            return null;
        }

        $head = @file_get_contents($dir . '/HEAD');
        if ($head === false) {
            return null;
        }
        $head = trim($head);

        // HEAD terlepas (detached): isinya langsung sha.
        if (preg_match('/^[0-9a-f]{40}$/', $head)) {
            return $head;
        }

        if (!preg_match('#^ref:\s*(\S+)$#', $head, $m)) {
            return null;
        }

        $ref = $dir . '/' . $m[1];
        if (is_file($ref)) {
            return trim((string) file_get_contents($ref));
        }

        // Ref sudah dipadatkan ke packed-refs (repo yang pernah di-gc).
        $packed = $dir . '/packed-refs';
        if (!is_file($packed)) {
            return null;
        }

        foreach (file($packed, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $baris) {
            if (str_ends_with($baris, ' ' . $m[1])) {
                return explode(' ', $baris, 2)[0];
            }
        }

        return null;
    }

    /**
     * Waktu aset dibangun = mtime manifest Vite. Docker COPY mempertahankan
     * mtime dari stage pembangun, jadi di produksi angka ini adalah detik
     * ketika `npm run build` selesai — bukan waktu container dinyalakan.
     */
    private static function waktuAset(): ?string
    {
        $manifest = public_path('build/manifest.json');
        if (!is_file($manifest)) {
            return null;
        }

        return Carbon::createFromTimestamp(filemtime($manifest))
            ->timezone(config('app.timezone'))
            ->format('d M, H:i');
    }
}
