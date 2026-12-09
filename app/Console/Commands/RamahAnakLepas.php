<?php

namespace App\Console\Commands;

use App\Jobs\KirimLaporanJob;
use App\Models\OutboxLaporan;
use Illuminate\Console\Command;

/**
 * Lepas antrean yang ditahan: `ditahan` → `pending`, lalu dikirim.
 *
 * Inilah satu-satunya jalan keluar dari status `ditahan` — disengaja. Selama
 * RamahAnak dipending, `ramahanak:flush` tidak akan pernah menyentuhnya, dan
 * `--status=ditahan` ditolak di sana supaya pelepasan tidak bisa terjadi
 * sebagai efek samping dari perintah yang kelihatan tidak berbahaya.
 *
 * Bawaannya PRATINJAU, dan `--batas` ada supaya pelepasannya bisa BERTAHAP:
 * saat RamahAnak baru siap menerima, melepas 3.000 laporan sekaligus adalah
 * cara tercepat membuatnya tidak siap lagi. Lepas seratus, lihat hasilnya,
 * baru lanjut.
 *
 *   php artisan ramahanak:lepas                              # pratinjau semua
 *   php artisan ramahanak:lepas --jenis=absensi --batas=100  # pratinjau 100
 *   php artisan ramahanak:lepas --jenis=absensi --batas=100 --eksekusi
 */
class RamahAnakLepas extends Command
{
    protected $signature = 'ramahanak:lepas
        {--jenis= : Batasi ke satu jenis (absensi|guru_sync|santri_sync|pelanggaran|apresiasi|konselor)}
        {--dari= : Hanya baris dibuat >= YYYY-MM-DD}
        {--batas= : Lepas paling banyak N baris (sangat disarankan)}
        {--eksekusi : Benar-benar lepas (tanpa ini hanya pratinjau)}';

    protected $description = 'Lepas antrean RamahAnak yang ditahan (ditahan → pending) secara bertahap';

    public function handle(): int
    {
        if (!config('ramahanak.enabled')) {
            $this->error('RAMAHANAK_ENABLED=false — melepas sekarang hanya memindahkan');
            $this->error('tumpukannya ke `pending`, dan tumpukan itulah yang kita hindari.');
            $this->line('');
            $this->line('Nyalakan RAMAHANAK_ENABLED dulu setelah RamahAnak siap menerima,');
            $this->line('pastikan queue worker berjalan, baru lepas bertahap dengan --batas.');

            return self::FAILURE;
        }

        $q = OutboxLaporan::where('status', 'ditahan')
            ->when($this->option('jenis'), fn ($x) => $x->where('jenis', $this->option('jenis')))
            ->when($this->option('dari'), fn ($x) => $x->whereDate('created_at', '>=', $this->option('dari')))
            ->orderBy('id');

        if ($batas = (int) $this->option('batas')) {
            $q->limit($batas);
        }

        $ids = (clone $q)->pluck('id');
        if ($ids->isEmpty()) {
            $this->info('Tidak ada baris ditahan yang cocok.');
            return self::SUCCESS;
        }

        $this->line("Akan dilepas & dikirim: {$ids->count()} baris.");
        $sisa = OutboxLaporan::where('status', 'ditahan')->count() - $ids->count();
        $this->line("Sisa yang masih ditahan setelah ini: {$sisa} baris.");

        if (!$this->option('eksekusi')) {
            $this->line('');
            $this->warn('PRATINJAU — tidak ada yang dikirim. Ulangi dengan --eksekusi.');
            return self::SUCCESS;
        }

        // Status diubah dulu untuk SELURUH kumpulan, baru job-nya dilepas satu
        // per satu. Kalau dibalik, job yang berjalan cepat bisa menyentuh baris
        // yang statusnya belum berubah.
        OutboxLaporan::whereIn('id', $ids)->update(['status' => 'pending', 'error' => null]);
        foreach ($ids as $id) {
            KirimLaporanJob::dispatch($id);
        }

        $this->info("{$ids->count()} baris dilepas ke antrean kirim.");

        return self::SUCCESS;
    }
}
