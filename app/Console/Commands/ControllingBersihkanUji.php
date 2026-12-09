<?php

namespace App\Console\Commands;

use App\Models\ControllingAbsensi;
use App\Models\ControllingJadwal;
use App\Models\ControllingPeriode;
use App\Models\ControllingSesi;
use App\Models\LogAktivitas;
use App\Models\OutboxLaporan;
use App\Models\WaOutbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Buang data hasil UJI COBA absensi kegiatan santri dari data utama.
 *
 * Bawaannya PRATINJAU — tidak menghapus apa pun sampai `--eksekusi` diberikan.
 * Itu disengaja: perintah penghapus yang langsung menghapus adalah perintah yang
 * cepat atau lambat dijalankan dengan tanda hubung yang salah.
 *
 * Yang dihapus HANYA baris bertanda `is_uji = true`. Baris sungguhan tidak pernah
 * tersentuh — penyaringnya `scopeUji()`, dan ada pemeriksaan ulang sebelum hapus.
 *
 * Contoh:
 *   php artisan controlling:bersihkan-uji                      # pratinjau semua
 *   php artisan controlling:bersihkan-uji --periode=3          # pratinjau 1 periode
 *   php artisan controlling:bersihkan-uji --periode=3 --eksekusi
 *   php artisan controlling:bersihkan-uji --periode=3 --eksekusi --hapus-periode
 */
class ControllingBersihkanUji extends Command
{
    protected $signature = 'controlling:bersihkan-uji
        {--periode= : Batasi ke satu ID periode (default: semua periode uji)}
        {--sampai= : Hanya baris dengan tanggal <= YYYY-MM-DD}
        {--eksekusi : Benar-benar hapus (tanpa ini hanya pratinjau)}
        {--hapus-periode : Sekalian hapus periode uji beserta jadwalnya}';

    protected $description = 'Pratinjau / hapus data uji coba absensi kegiatan santri (is_uji)';

    public function handle(): int
    {
        $periodeId = $this->option('periode') ? (int) $this->option('periode') : null;
        $sampai    = $this->option('sampai') ?: null;

        if ($sampai && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $this->error("--sampai harus berformat YYYY-MM-DD, diberikan: {$sampai}");
            return self::FAILURE;
        }

        if ($periodeId && !ControllingPeriode::whereKey($periodeId)->exists()) {
            $this->error("Periode #{$periodeId} tidak ada.");
            return self::FAILURE;
        }

        $q = fn() => ControllingAbsensi::uji()
            ->when($periodeId, fn($x) => $x->where('periode_id', $periodeId))
            ->when($sampai,    fn($x) => $x->whereDate('tanggal', '<=', $sampai));

        // Sesi uji dihitung & dibuang terpisah dari absensinya: sesi yang
        // tidak terlaksana / ditiadakan memang TIDAK punya baris absensi, jadi
        // membersihkan absensi saja akan meninggalkan papan sesi penuh latihan.
        $sq = fn() => ControllingSesi::uji()
            ->when($periodeId, fn($x) => $x->where('periode_id', $periodeId))
            ->when($sampai,    fn($x) => $x->whereDate('tanggal', '<=', $sampai));

        $total     = $q()->count();
        $totalSesi = $sq()->count();

        $this->line('');
        $this->line('<options=bold>Data uji coba absensi kegiatan santri</>');
        $this->line('Lingkup : ' . ($periodeId ? "periode #{$periodeId}" : 'semua periode')
            . ($sampai ? " · tanggal s.d. {$sampai}" : ''));

        if ($total === 0 && $totalSesi === 0) {
            $this->info('Tidak ada baris uji coba pada lingkup ini. Tidak ada yang perlu dibersihkan.');
            return self::SUCCESS;
        }

        // ── Pratinjau ────────────────────────────────────────────────────────
        $perStatus = $q()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $perPeriode = $q()->selectRaw('periode_id, COUNT(*) c, MIN(tanggal) dari, MAX(tanggal) sampai')
            ->groupBy('periode_id')->get();
        $namaPeriode = ControllingPeriode::whereIn('id', $perPeriode->pluck('periode_id'))->pluck('nama', 'id');

        $this->line('');
        $this->table(
            ['Periode', 'Baris', 'Tanggal pertama', 'Tanggal terakhir'],
            $perPeriode->map(fn($r) => [
                ($namaPeriode[$r->periode_id] ?? '—') . " (#{$r->periode_id})",
                number_format($r->c, 0, ',', '.'), $r->dari, $r->sampai,
            ])->all()
        );

        $this->line('Per status : ' . $perStatus->map(fn($c, $s) => "{$s}={$c}")->implode(' · '));
        $this->line('Santri terdampak : ' . $q()->distinct()->count('santri_id'));

        if ($totalSesi > 0) {
            $perSesi = $sq()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
            $this->line("Sesi kegiatan uji : {$totalSesi} (" . $perSesi->map(fn($c, $s) => "{$s}={$c}")->implode(' · ') . ')');
        }

        // Baris uji yang sempat terkirim ke luar adalah tanda gerbang karantina
        // bocor — harus kelihatan, bukan ikut terhapus tanpa suara.
        $terkirim = $q()->where('dikirim_outbox', true)->count();
        if ($terkirim > 0) {
            $this->line('');
            $this->error("PERINGATAN: {$terkirim} baris uji bertanda sudah terkirim ke RamahAnak.");
            $this->warn('Gerbang karantina seharusnya mencegah ini. Periksa ControllingService sebelum lanjut.');
        }

        $ctrlOutbox = OutboxLaporan::where('ref_id', 'like', 'CTRL-%')->count();
        if ($ctrlOutbox > 0) {
            $this->warn("Catatan: ada {$ctrlOutbox} baris outbox RamahAnak ber-prefix CTRL-. "
                . 'Perintah ini TIDAK menghapusnya (tidak bisa dipastikan mana yang berasal dari uji) — periksa manual.');
        }

        if (!$this->option('eksekusi')) {
            $this->line('');
            $this->info("PRATINJAU — tidak ada yang dihapus. {$total} baris absensi"
                . ($totalSesi ? " & {$totalSesi} sesi" : '')
                . ' akan dihapus bila dijalankan dengan --eksekusi.');
            if ($this->option('hapus-periode')) {
                $this->line('--hapus-periode juga akan menghapus periode uji di atas beserta jadwalnya.');
            }
            return self::SUCCESS;
        }

        // ── Eksekusi ─────────────────────────────────────────────────────────
        if ($this->input->isInteractive()
            && !$this->confirm("Hapus {$total} baris absensi & {$totalSesi} sesi uji coba di atas? Tindakan ini tidak bisa dibatalkan.", false)) {
            $this->line('Dibatalkan.');
            return self::SUCCESS;
        }

        // Pemeriksaan ulang: jangan sampai saringan uji hilang di tengah jalan.
        $bukanUji = $q()->where('is_uji', false)->count();
        if ($bukanUji > 0) {
            $this->error('Batal: saringan data uji tidak konsisten. Tidak ada yang dihapus.');
            return self::FAILURE;
        }

        $waTerhapus = 0;
        $periodeTerhapus = 0;
        $sesiTerhapus = 0;

        DB::transaction(function () use ($q, $sq, $periodeId, $sampai, &$waTerhapus, &$periodeTerhapus, &$sesiTerhapus) {
            // WA susulan milik baris uji dibuang berdasarkan ref_id yang persis
            // (WA-CTRL-{id}), bukan pola — supaya tidak ada WA sungguhan ikut.
            $q()->select('id')->chunkById(500, function ($rows) use (&$waTerhapus) {
                $refs = $rows->map(fn($r) => 'WA-CTRL-' . $r->id)->all();
                $waTerhapus += WaOutbox::whereIn('ref_id', $refs)->delete();
            });

            $q()->delete();
            $sesiTerhapus = $sq()->delete();

            if ($this->option('hapus-periode')) {
                $periode = ControllingPeriode::where('is_uji', true)
                    ->when($periodeId, fn($x) => $x->whereKey($periodeId))->get();
                foreach ($periode as $p) {
                    // Masih ada absensi sungguhan di periode ini? Jangan sentuh.
                    if (ControllingAbsensi::where('periode_id', $p->id)->exists()) {
                        $this->warn("Periode {$p->nama} (#{$p->id}) masih punya absensi — periode tidak dihapus.");
                        continue;
                    }
                    ControllingJadwal::where('periode_id', $p->id)->delete();
                    $p->delete();
                    $periodeTerhapus++;
                }
            }
        });

        LogAktivitas::create([
            'user_id'    => auth()->id(),
            'aksi'       => 'bersihkan_data_uji_controlling',
            'model_type' => ControllingAbsensi::class,
            'data_baru'  => [
                'baris_absensi'    => $total,
                'sesi'             => $sesiTerhapus,
                'wa_outbox'        => $waTerhapus,
                'periode_dihapus'  => $periodeTerhapus,
                'periode_id'       => $periodeId,
                'sampai'           => $sampai,
            ],
            'keterangan' => "Membersihkan {$total} baris uji coba absensi kegiatan santri.",
        ]);

        $this->line('');
        $this->info("Selesai: {$total} baris absensi uji dihapus"
            . ($sesiTerhapus ? ", {$sesiTerhapus} sesi uji dihapus" : '')
            . ($waTerhapus ? ", {$waTerhapus} baris WA outbox dihapus" : '')
            . ($periodeTerhapus ? ", {$periodeTerhapus} periode uji dihapus" : '') . '.');

        return self::SUCCESS;
    }
}
