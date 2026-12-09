<?php

namespace App\Console\Commands;

use App\Models\OutboxLaporan;
use Illuminate\Console\Command;

/**
 * Tahan antrean RamahAnak: `pending` → `ditahan`.
 *
 * Untuk dijalankan sekali saat integrasinya dipending, atas baris yang sudah
 * menumpuk SEBELUM status `ditahan` ada. Keadaan yang memicunya (8 Des 2026):
 * 3.087 baris `pending` tertimbun sejak 31 Agu sementara RamahAnak belum siap
 * menerima, dan `ramahanak:flush` memproses `pending,failed` tanpa batas umur.
 *
 * Bawaannya PRATINJAU. Tidak ada yang berubah sampai `--eksekusi` diberikan —
 * pola yang sama dengan `controlling:bersihkan-uji`, karena perintah yang
 * langsung bekerja adalah perintah yang cepat atau lambat dijalankan dengan
 * tanda hubung yang salah.
 *
 * `sent` dan `duplicate` tidak pernah tersentuh: yang sudah sampai tidak boleh
 * ditarik kembali menjadi antrean.
 *
 *   php artisan ramahanak:tahan                          # pratinjau semua
 *   php artisan ramahanak:tahan --jenis=absensi          # pratinjau satu jenis
 *   php artisan ramahanak:tahan --eksekusi
 */
class RamahAnakTahan extends Command
{
    protected $signature = 'ramahanak:tahan
        {--jenis= : Batasi ke satu jenis (absensi|guru_sync|santri_sync|pelanggaran|apresiasi|konselor)}
        {--sampai= : Hanya baris dibuat <= YYYY-MM-DD}
        {--termasuk-gagal : Ikut menahan baris `failed`}
        {--eksekusi : Benar-benar ubah (tanpa ini hanya pratinjau)}';

    protected $description = 'Tahan antrean RamahAnak (pending → ditahan) supaya tidak terkirim serentak';

    public function handle(): int
    {
        $status = $this->option('termasuk-gagal') ? ['pending', 'failed'] : ['pending'];

        $q = OutboxLaporan::whereIn('status', $status)
            ->when($this->option('jenis'), fn ($x) => $x->where('jenis', $this->option('jenis')))
            ->when($this->option('sampai'), fn ($x) => $x->whereDate('created_at', '<=', $this->option('sampai')));

        $total = (clone $q)->count();
        if ($total === 0) {
            $this->info('Tidak ada baris yang perlu ditahan.');
            return self::SUCCESS;
        }

        $this->line('Baris yang akan DITAHAN (tidak akan terkirim sampai dilepas):');
        foreach ((clone $q)->selectRaw('jenis, status, COUNT(*) n, MIN(DATE(created_at)) t1, MAX(DATE(created_at)) t2')
            ->groupBy('jenis', 'status')->orderByDesc('n')->get() as $r) {
            $this->line(sprintf('  %-13s %-8s %6d baris  (%s → %s)', $r->jenis, $r->status, $r->n, $r->t1, $r->t2));
        }
        $this->line(sprintf('  %s', str_repeat('─', 52)));
        $this->line(sprintf('  TOTAL %40d baris', $total));

        if (!$this->option('eksekusi')) {
            $this->line('');
            $this->warn('PRATINJAU — tidak ada yang diubah. Ulangi dengan --eksekusi.');
            return self::SUCCESS;
        }

        // Penyaring diulang persis saat menulis: yang tidak muncul di pratinjau
        // tidak boleh ikut berubah.
        $n = $q->update(['status' => 'ditahan']);
        $this->info("{$n} baris ditahan. Melepasnya nanti: php artisan ramahanak:lepas");

        return self::SUCCESS;
    }
}
