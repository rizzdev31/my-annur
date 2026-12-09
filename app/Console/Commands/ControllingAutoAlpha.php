<?php

namespace App\Console\Commands;

use App\Services\ControllingService;
use Illuminate\Console\Command;

/**
 * DIPENSIUNKAN (T0, 7 Des 2026) — sudah dilepas dari penjadwalan di
 * routes/console.php, dan hanya jalan bila dipaksa dengan `--paksa`.
 *
 * Perintah ini menulis ALPHA untuk SEMUA santri aktif (168) pada setiap kegiatan
 * yang window-nya tutup, tanpa konsep peserta. Sejak window absen dibuka-tutup
 * petugas, "tidak ada yang mengabsen" berarti kegiatannya tidak tercatat —
 * bukan berarti seluruh santri alpha. Penggantinya `controlling:tutup-sesi` (T2).
 *
 * Pagar `--paksa` ada supaya tidak ada yang menjalankannya "sekadar mencoba" dan
 * menumpahkan ribuan baris alpha ke laporan wali.
 */
class ControllingAutoAlpha extends Command
{
    protected $signature = 'controlling:auto-alpha
        {--date= : Tanggal YYYY-MM-DD (default hari ini)}
        {--paksa : Wajib. Tanpa ini perintah menolak jalan}';

    protected $description = '[DIPENSIUNKAN] Auto-Alpha Smart Controlling — pakai controlling:tutup-sesi (T2)';

    public function handle(ControllingService $svc): int
    {
        if (!$this->option('paksa')) {
            $this->error('Perintah ini DIPENSIUNKAN dan tidak boleh dijalankan begitu saja.');
            $this->line('');
            $this->line('Ia menulis ALPHA untuk seluruh santri aktif pada tiap kegiatan yang');
            $this->line('window-nya tutup — tanpa melihat siapa peserta kegiatan itu, dan tanpa');
            $this->line('peduli apakah kegiatannya benar-benar berjalan.');
            $this->line('');
            $this->line('Alpha hanya boleh lahir dari tindakan manusia yang sadar:');
            $this->line('  • petugas menandai di form absen, atau');
            $this->line('  • admin menutup paksa sesi yang belum lengkap.');
            $this->line('');
            $this->line('Baca docs/BRAINSTORM-Absensi-Kegiatan-Santri.md §3. Bila Anda benar-benar');
            $this->line('tahu akibatnya, ulangi dengan --paksa.');

            return self::FAILURE;
        }

        $this->warn('Menjalankan perintah yang sudah dipensiunkan (--paksa).');
        $n = $svc->autoAlpha($this->option('date'));
        $this->info("Auto-Alpha selesai: {$n} baris alpha dibuat.");

        return self::SUCCESS;
    }
}
