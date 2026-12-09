<?php

namespace App\Console\Commands;

use App\Services\ControllingSesiService;
use App\Services\TimezoneHelper;
use Illuminate\Console\Command;

/**
 * Pengganti `controlling:auto-alpha` (T2).
 *
 * Perbedaannya bukan soal rapi-rapi, melainkan soal apa yang ditulis:
 * perintah lama menulis ALPHA untuk seluruh santri aktif pada setiap kegiatan
 * yang windownya tutup (±1.500 baris/hari untuk 9 kegiatan, langsung terbaca
 * wali). Perintah ini tidak pernah menulis satu baris absensi pun — ia hanya
 * menutup sesi yang ditinggal terbuka dan menyatakan sesi yang tidak pernah
 * dibuka sebagai `tidak_terlaksana`.
 *
 * Akibatnya yang terbaca di papan admin adalah kelalaian PENCATATAN, bukan
 * ketidakhadiran santri — dan alpha tetap hanya lahir dari tindakan manusia:
 * petugas menandainya, atau admin menutup paksa dengan jejak namanya.
 */
class ControllingTutupSesi extends Command
{
    protected $signature = 'controlling:tutup-sesi
        {--date= : Tanggal YYYY-MM-DD (default hari ini)}
        {--kemarin : Ikut merapikan tanggal sebelumnya (untuk sesi larut malam)}';

    protected $description = 'Tutup sesi kegiatan santri yang lewat batas & tandai yang tidak terlaksana';

    public function handle(ControllingSesiService $sesi): int
    {
        $tanggal = $this->option('date') ?: TimezoneHelper::today()->toDateString();

        $daftar = [$tanggal];
        if ($this->option('kemarin')) {
            $daftar[] = TimezoneHelper::parse($tanggal)->subDay()->toDateString();
        }

        foreach ($daftar as $tgl) {
            $h = $sesi->tutupKedaluwarsa($tgl);
            $this->info("{$tgl}: {$h['diperiksa']} jadwal lewat batas → "
                . "{$h['ditutup']} sesi ditutup, {$h['tidak_terlaksana']} tidak terlaksana.");
        }

        return self::SUCCESS;
    }
}
