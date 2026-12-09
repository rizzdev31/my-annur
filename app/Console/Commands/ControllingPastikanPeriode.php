<?php

namespace App\Console\Commands;

use App\Models\ControllingJadwal;
use App\Models\ControllingPeriode;
use App\Services\TimezoneHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;

/**
 * Pastikan selalu ada periode controlling untuk bulan berjalan — dan untuk
 * bulan berikutnya, sebelum tanggal 1 datang.
 *
 * `ControllingPeriode::aktif()` memilih periode per bulan kalender dengan
 * fallback `is_aktif`. Tanpa penjaga ini, periode akan lapse diam-diam:
 * jadwalnya ikut hilang bersama periodenya, tidak ada sesi yang terbuat, dan
 * tidak ada pesan kesalahan apa pun — persis yang pernah terjadi pada libur
 * paten guru asrama yang berhenti di November dan baru ketahuan setelahnya.
 *
 * Periode baru menyalin SELURUH jadwal periode terakhir (polanya
 * `periode:pastikan-berikutnya` & `satpam:roster-generate`), karena kegiatan
 * asrama berulang setiap bulan dengan jadwal yang sama.
 *
 * Sifat `is_uji` IKUT TERSALIN, dan diberitakan nyaring. Dua kekeliruan yang
 * mungkin, dan yang ini yang lebih ringan: periode uji yang tersalin menjadi
 * uji berarti datanya tidak terbaca wali (masih bisa dibetulkan), sedangkan
 * periode uji yang tersalin menjadi SUNGGUHAN berarti latihan petugas langsung
 * mengalir ke laporan wali.
 */
class ControllingPastikanPeriode extends Command
{
    protected $signature = 'controlling:pastikan-periode
        {--tanggal= : Anggap hari ini tanggal tertentu (untuk pengujian)}
        {--bulan-depan : Sekalian siapkan periode bulan berikutnya}
        {--simulasi : Tampilkan rencana tanpa menyimpan}';

    protected $description = 'Buat periode Smart Controlling bulan berjalan/berikutnya bila belum ada';

    public function handle(): int
    {
        $hariIni = TimezoneHelper::parse($this->option('tanggal') ?: TimezoneHelper::today()->toDateString());

        $target = [[(int) $hariIni->format('n'), (int) $hariIni->format('Y')]];
        if ($this->option('bulan-depan')) {
            $depan = $hariIni->copy()->addMonthNoOverflow();
            $target[] = [(int) $depan->format('n'), (int) $depan->format('Y')];
        }

        $dibuat = 0;

        foreach ($target as [$bulan, $tahun]) {
            $nama = self::NAMA_BULAN[$bulan] . ' ' . $tahun;

            if (ControllingPeriode::where('bulan', $bulan)->where('tahun', $tahun)->exists()) {
                $this->line("Periode {$nama} sudah ada.");
                continue;
            }

            $acuan = ControllingPeriode::orderByDesc('tahun')->orderByDesc('bulan')->first();
            if (!$acuan) {
                $this->warn("Belum ada satu periode pun sebagai acuan. Buat periode pertama "
                    . 'dari halaman Setting Smart Controlling (sekalian tandai uji coba bila masih diuji).');
                return self::FAILURE;
            }

            $jumlahJadwal = ControllingJadwal::where('periode_id', $acuan->id)->count();
            $this->line("Membuat periode {$nama} dari salinan {$acuan->nama} ({$jumlahJadwal} jadwal)"
                . ($acuan->is_uji ? ' — MODE UJI ikut tersalin' : '') . '.');

            if ($this->option('simulasi')) continue;

            DB::transaction(function () use ($acuan, $bulan, $tahun, $nama) {
                $baru = ControllingPeriode::create([
                    'nama'     => $nama,
                    'bulan'    => $bulan,
                    'tahun'    => $tahun,
                    'is_aktif' => false,
                    'is_uji'   => (bool) $acuan->is_uji,
                ]);

                foreach (ControllingJadwal::where('periode_id', $acuan->id)->get() as $r) {
                    ControllingJadwal::create([
                        'periode_id'         => $baru->id,
                        'kegiatan_id'        => $r->kegiatan_id,
                        'hari'               => $r->hari,
                        'jam_mulai'          => $r->jam_mulai,
                        'jam_selesai'        => $r->jam_selesai,
                        'ambang_telat_menit' => $r->ambang_telat_menit,
                        // Masa berlaku tidak disalin — rentang tanggal bulan lalu
                        // akan membuat jadwalnya tidak pernah berlaku. Sama dengan
                        // alasan di ControllingSettingController::salinJadwal().
                        'berlaku_dari'       => null,
                        'berlaku_sampai'     => null,
                        'is_aktif'           => $r->is_aktif,
                    ]);
                }
            });

            $dibuat++;

            if ($acuan->is_uji) {
                $this->warn("PERIKSA: {$nama} lahir sebagai periode UJI COBA karena acuannya uji. "
                    . 'Bila bulan ini sudah sungguhan, matikan tanda ujinya dari halaman Setting.');
            }
        }

        $this->info($this->option('simulasi') ? 'Simulasi selesai.' : "{$dibuat} periode dibuat.");

        return self::SUCCESS;
    }

    private const NAMA_BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
}
