<?php

namespace App\Console\Commands;

use App\Models\SettingLokasiAbsensi;
use App\Models\TenagaPendidik;
use App\Services\LokasiAbsensiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cari HP yang mengirim koordinat BEKU (posisi cache, bukan hasil GPS).
 *
 * Latar: satu guru selama dua bulan mengirim koordinat yang identik sampai 8
 * angka desimal, 15 kali, meleset 734 m dari pesantren — sementara guru lain
 * selalu mendapat koordinat baru di tiap absen (n absen = n koordinat unik).
 * Dia tetap bisa absen karena kebetulan di-assign ke lokasi radius 1000 m.
 * Tidak ada laporan yang bisa menampakkan itu; ketemunya setelah dibandingkan
 * manual. Perintah ini menutup kebutaan tersebut.
 *
 * Koordinat yang berulang persis berarti salah satu dari:
 *   - mode lokasi HP "hemat baterai" (posisi jaringan, bisa membeku), atau
 *   - aplikasi lokasi palsu (mock location).
 * Yang pertama kerusakan, yang kedua kecurangan. Perintah ini TIDAK menuduh —
 * ia hanya menunjukkan siapa yang perlu ditanya, lengkap dengan buktinya.
 */
class AbsensiLokasiBeku extends Command
{
    protected $signature = 'absensi:lokasi-beku
        {--hari=60 : Rentang hari ke belakang yang diperiksa}
        {--min=3 : Berapa kali koordinat harus berulang sebelum diperiksa}
        {--semua : Tampilkan juga ulangan yang wajar, bukan hanya yang beku}
        {--guru= : Batasi ke satu tenaga_pendidik_id}';

    /**
     * Ambang "beku": satu koordinat menguasai sebagian besar absen.
     *
     * Mengandalkan jumlah ulangan saja memberi peringatan palsu — dua guru
     * dengan 43/46 dan 51/59 koordinat unik ikut terpanggil hanya karena
     * kebetulan berdiri di titik yang sama beberapa kali, 22–29 m dari
     * pesantren. Itu GPS yang sehat. Yang tidak sehat adalah 2 koordinat
     * dari 16 absen. Alat yang mengada-ada akan diabaikan orang, jadi yang
     * wajar disembunyikan di balik --semua.
     */
    private const DOMINASI_BEKU = 0.40;

    protected $description = 'Deteksi HP yang mengirim koordinat absen beku / akurasi rendah';

    public function handle(): int
    {
        $hari = max(1, (int) $this->option('hari'));
        $min  = max(2, (int) $this->option('min'));
        $sejak = now()->subDays($hari)->toDateString();

        $this->info("Memeriksa absen sejak {$sejak} (ulangan >= {$min}x)");
        $this->newLine();

        $q = DB::table('absensi_harian')
            ->select('tenaga_pendidik_id', 'lat_masuk', 'lng_masuk', 'akurasi_masuk', 'tanggal')
            ->whereNotNull('lat_masuk')
            ->where('tanggal', '>=', $sejak);

        if ($this->option('guru')) {
            $q->where('tenaga_pendidik_id', (int) $this->option('guru'));
        }

        $perGuru = $q->get()->groupBy('tenaga_pendidik_id');

        if ($perGuru->isEmpty()) {
            $this->warn('Tidak ada absen berkoordinat pada rentang itu.');
            return self::SUCCESS;
        }

        $svc    = app(LokasiAbsensiService::class);
        $hitung = new \ReflectionMethod($svc, 'hitungJarak');
        $hitung->setAccessible(true);
        $lokasi = SettingLokasiAbsensi::aktif()->where('tipe', 'koordinat')->get();

        $temuan = [];

        foreach ($perGuru as $tpId => $baris) {
            // Kelompokkan per koordinat APA ADANYA (string) — justru kesamaan
            // persis itulah sinyalnya, jadi jangan dibulatkan lebih dulu.
            $kelompok = $baris->groupBy(fn ($b) => $b->lat_masuk . ',' . $b->lng_masuk);
            $terbanyak = $kelompok->sortByDesc(fn ($g) => $g->count())->first();
            $ulang = $terbanyak->count();

            if ($ulang < $min) continue;

            $jarak = $this->jarakTerdekat(
                $hitung, $svc, $lokasi,
                (float) $terbanyak->first()->lat_masuk,
                (float) $terbanyak->first()->lng_masuk
            );

            $dominasi = $ulang / max(1, $baris->count());

            $temuan[] = [
                'nama'   => TenagaPendidik::with('user:id,name')->find($tpId)?->user?->name ?? "tp {$tpId}",
                'tp'     => $tpId,
                'absen'  => $baris->count(),
                'unik'   => $kelompok->count(),
                'ulang'  => $ulang,
                'dominasi' => $dominasi,
                'beku'   => $dominasi >= self::DOMINASI_BEKU,
                'koord'  => $terbanyak->first()->lat_masuk . ', ' . $terbanyak->first()->lng_masuk,
                'jarak'  => $jarak === null ? '-' : round($jarak) . ' m',
                'akurasi' => $this->ringkasAkurasi($baris),
                'rentang' => $baris->min('tanggal') . ' s/d ' . $baris->max('tanggal'),
            ];
        }

        $wajar = array_values(array_filter($temuan, fn ($t) => !$t['beku']));
        $beku  = array_values(array_filter($temuan, fn ($t) => $t['beku']));

        if (!$this->option('semua')) {
            $temuan = $beku;
        }

        if (!$temuan) {
            $this->info('Bersih: tidak ada koordinat yang membeku.');
            $this->line('  (GPS asli selalu bergeser beberapa meter — n absen ≈ n koordinat unik.)');
            if ($wajar) {
                $this->newLine();
                $this->line(count($wajar) . ' guru punya ulangan kecil yang masih wajar'
                    . ' (berdiri di titik yang sama beberapa kali). Lihat dengan --semua.');
            }
            return self::SUCCESS;
        }

        usort($temuan, fn ($a, $b) => $b['dominasi'] <=> $a['dominasi']);

        $this->table(
            ['', 'tp', 'guru', 'absen', 'koord unik', 'ulangan', 'jarak titik itu', 'akurasi', 'rentang'],
            array_map(fn ($t) => [
                $t['beku'] ? 'BEKU' : 'wajar',
                $t['tp'], \Illuminate\Support\Str::limit($t['nama'], 28),
                $t['absen'], $t['unik'], $t['ulang'] . 'x', $t['jarak'], $t['akurasi'], $t['rentang'],
            ], $temuan)
        );

        foreach ($temuan as $t) {
            $this->newLine();
            $persen = round($t['dominasi'] * 100);
            if ($t['beku']) {
                $this->warn("» BEKU — {$t['nama']} (tp {$t['tp']})");
            } else {
                $this->line("» wajar — {$t['nama']} (tp {$t['tp']})");
            }
            $this->line("  koordinat berulang : {$t['koord']}  →  {$t['ulang']}x, {$t['jarak']} dari lokasi terdekat");
            $this->line("  {$t['absen']} absen menghasilkan {$t['unik']} koordinat berbeda"
                . " ({$persen}% absen dari satu titik yang sama persis).");
        }

        if ($wajar && !$this->option('semua')) {
            $this->newLine();
            $this->line(count($wajar) . ' guru lain punya ulangan kecil yang masih wajar —'
                . ' disembunyikan. Lihat dengan --semua.');
        }

        if (!$beku) return self::SUCCESS;

        $this->newLine();
        $this->line('Yang BEKU berarti HP-nya mengirim posisi cache, bukan hasil GPS.');
        $this->line('Yang perlu dicek di HP guru:');
        $this->line('  1. Setelan Lokasi → Akurasi Lokasi: NYALAKAN (jangan mode hemat baterai/hanya jaringan)');
        $this->line('  2. Setelan baterai untuk browser → jangan dibatasi');
        $this->line('  3. Pastikan tidak ada aplikasi lokasi palsu / mock location aktif');
        $this->newLine();
        $this->line('Koordinat beku BUKAN bukti kecurangan — setelan lokasi yang rusak');
        $this->line('memberi pola yang sama persis. Tanya gurunya sebelum menyimpulkan.');

        return self::SUCCESS;
    }

    private function jarakTerdekat($hitung, $svc, $lokasi, float $lat, float $lng): ?float
    {
        $min = null;
        foreach ($lokasi as $s) {
            if (!$s->latitude || !$s->longitude) continue;
            $j = $hitung->invoke($svc, $lat, $lng, (float) $s->latitude, (float) $s->longitude);
            if ($min === null || $j < $min) $min = $j;
        }
        return $min;
    }

    /** Akurasi hanya terekam sejak kolomnya ada — absen lama kosong, dan itu wajar. */
    private function ringkasAkurasi($baris): string
    {
        $ada = $baris->filter(fn ($b) => $b->akurasi_masuk !== null);
        if ($ada->isEmpty()) return 'belum direkam';
        return '±' . round($ada->avg('akurasi_masuk')) . ' m rata2';
    }
}
