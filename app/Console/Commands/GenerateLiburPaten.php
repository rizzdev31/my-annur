<?php

namespace App\Console\Commands;

use App\Models\LiburTendik;
use App\Models\TenagaPendidik;
use App\Services\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Jaga agar LIBUR PATEN guru asrama tidak pernah lapse.
 *
 * Generator libur rutin di layar admin bersifat MANUAL per bulan: admin memilih
 * guru, bulan, dan harinya. Akibatnya libur yang seharusnya "pasti" berhenti
 * begitu tidak ada yang menjalankannya — terukur 1 Nov 2026 baris terakhirnya
 * 30 Okt, sehingga November kosong dan Jumat 6 Nov keempat guru berlibur paten
 * akan dianggap masuk lalu dialfa.
 *
 * Command ini mengisi ke DEPAN, idempoten, dan sengaja konservatif:
 *   • hanya guru yang `hari_libur_paten`-nya terisi,
 *   • hanya tanggal yang BELUM punya baris libur apa pun (jadi tukar/pindah
 *     yang dibuat admin tidak ditimpa, dan libur pengajuan tidak diganggu),
 *   • tidak pernah menyentuh masa lalu — libur yang tidak tercatat pada bulan
 *     yang sudah lewat adalah fakta sejarah, bukan untuk ditambal belakangan
 *     karena gaji dan kinerja bulan itu sudah dihitung dari angka lama.
 */
class GenerateLiburPaten extends Command
{
    protected $signature = 'libur:paten-generate
        {--pekan=8 : Berapa pekan ke depan yang dijaga terisi}
        {--simulasi : Tampilkan rencananya tanpa menulis}';

    protected $description = 'Terbitkan libur paten guru asrama untuk beberapa pekan ke depan';

    public function handle(): int
    {
        $pekan    = max(1, (int) $this->option('pekan'));
        $simulasi = (bool) $this->option('simulasi');

        $hariIni = TimezoneHelper::today()->startOfDay();
        $sampai  = $hariIni->copy()->addWeeks($pekan);

        // Pagar yang sama dengan pengajuan: libur asrama berlaku mulai periode
        // November 2026 dan tidak ke belakang, supaya slip gaji periode
        // sebelumnya tidak pernah tersentuh. Command ini sendiri sudah tidak
        // menyentuh masa lalu, tapi batas ini menjaga bila kelak dijalankan
        // dengan tanggal mundur.
        $batas = \App\Models\SettingJenisPengajuan::where('kode', 'LIBUR_ASRAMA')
            ->value('berlaku_mulai');
        if ($batas) {
            $batas = \Carbon\Carbon::parse($batas)->startOfDay();
            if ($hariIni->lt($batas)) $hariIni = $batas->copy();
        }

        // ── Cabut dulu yang sudah tidak cocok ────────────────────────────
        // Perintah ini dulu hanya MENAMBAH. Begitu hari paten seorang guru
        // diubah atau dikosongkan, baris masa depan yang terlanjur terbit
        // tetap hidup — dan gurunya terus "libur" pada hari lamanya sampai
        // baris itu habis sendiri berbulan-bulan kemudian.
        //
        // Terjadi beneran: 2 Okt 2026 empat guru asrama digenerate libur
        // Jumat sampai Januari 2027. Tiga di antaranya kemudian beralih ke
        // mode pengajuan (hari_libur_paten dikosongkan), tetapi baris
        // Jumatnya tidak ikut dicabut — pada 20 Nov mereka masih tercatat
        // libur, padahal libur Daffa semestinya Kamis dari jam kerjanya.
        $dicabut = $this->cabutYangTakCocok($hariIni, $simulasi);

        $guru = TenagaPendidik::aktif()
            ->whereNotNull('hari_libur_paten')
            ->with('user')
            ->get();

        if ($guru->isEmpty()) {
            $this->info('Tidak ada guru berlibur paten.');

            return self::SUCCESS;
        }

        $this->info(sprintf('%s: %d guru · %s s/d %s',
            $simulasi ? 'SIMULASI' : 'Menerbitkan', $guru->count(),
            $hariIni->toDateString(), $sampai->toDateString()));

        $dibuat = 0;
        $dilewati = 0;

        foreach ($guru as $g) {
            $hari = (int) $g->hari_libur_paten;
            $tgl  = $hariIni->copy();

            // Maju ke kemunculan pertama hari itu (termasuk hari ini).
            while ($tgl->dayOfWeekIso !== $hari) $tgl->addDay();

            $milikDia = [];
            while ($tgl->lte($sampai)) {
                if (LiburTendik::isLibur($g->id, $tgl->toDateString())) {
                    $dilewati++;
                } else {
                    if (! $simulasi) {
                        LiburTendik::create([
                            'tenaga_pendidik_id' => $g->id,
                            'tanggal'            => $tgl->toDateString(),
                            'tipe'               => 'rutin',
                            'alasan'             => 'Libur paten pekanan',
                        ]);
                    }
                    $milikDia[] = $tgl->toDateString();
                    $dibuat++;
                }
                $tgl->addWeek();
            }

            $this->line(sprintf('  %-30s %s: %s',
                mb_strimwidth($g->user->name ?? ('Guru #' . $g->id), 0, 28, '..'),
                Carbon::now()->startOfWeek()->addDays($hari - 1)->locale('id')->isoFormat('dddd'),
                $milikDia ? implode(', ', $milikDia) : '(sudah lengkap)'));
        }

        $this->info(sprintf('%s %d baris, %d tanggal dilewati (sudah libur), %d baris basi %s.',
            $simulasi ? 'Akan dibuat' : 'Dibuat', $dibuat, $dilewati, $dicabut,
            $simulasi ? 'akan dicabut' : 'dicabut'));

        return self::SUCCESS;
    }

    /**
     * Cabut libur rutin MASA DEPAN yang tidak lagi sesuai setelan guru.
     *
     * Yang dicabut hanya baris bertipe `rutin` — baris itu memang milik
     * perintah ini. Libur hasil PENGAJUAN guru (tipe `pekanan`) tidak pernah
     * disentuh: itu keputusan orang, bukan keluaran generator.
     *
     * Masa lalu juga tidak disentuh sama sekali. Libur yang sudah lewat
     * sudah ikut terhitung di absensi, kinerja, dan kemungkinan slip gaji;
     * mencabutnya surut berarti mengubah angka yang sudah diterima orang.
     * Hari ini pun dibiarkan: guru yang pagi ini tidak datang karena
     * aplikasinya bilang libur tidak boleh mendadak jadi alpa.
     */
    private function cabutYangTakCocok(Carbon $hariIni, bool $simulasi): int
    {
        $mulai = $hariIni->copy()->addDay()->toDateString();   // besok, bukan hari ini

        $baris = LiburTendik::where('tipe', 'rutin')
            ->whereDate('tanggal', '>=', $mulai)
            ->with('tenagaPendidik')
            ->get();

        $buang = $baris->filter(function ($l) {
            $g = $l->tenagaPendidik;

            // Gurunya hilang/nonaktif, atau tidak lagi berlibur paten.
            if (! $g || ! $g->is_aktif || ! $g->hari_libur_paten) return true;

            // Harinya bergeser dari setelan sekarang.
            return Carbon::parse($l->tanggal)->dayOfWeekIso !== (int) $g->hari_libur_paten;
        });

        if ($buang->isEmpty()) return 0;

        foreach ($buang->groupBy('tenaga_pendidik_id') as $tpId => $milik) {
            $nama = $milik->first()->tenagaPendidik?->user?->name ?? ('Guru #' . $tpId);
            $this->line(sprintf('  cabut %-28s %d baris (%s s/d %s)',
                mb_strimwidth($nama, 0, 26, '..'), $milik->count(),
                $milik->min('tanggal'), $milik->max('tanggal')));
        }

        if (! $simulasi) {
            LiburTendik::whereIn('id', $buang->pluck('id'))->delete();
        }

        return $buang->count();
    }
}
