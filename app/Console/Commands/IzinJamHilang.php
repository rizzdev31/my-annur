<?php

namespace App\Console\Commands;

use App\Models\AbsensiHarian;
use App\Models\AbsensiMengajar;
use App\Models\PengajuanIzin;
use App\Models\PeriodePenggajian;
use App\Services\IzinSementaraService;
use App\Services\TimezoneHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Izin BERBASIS JAM yang jamnya kosong — temukan, dan isi oleh manusia.
 *
 * Latar: jenis IZIN_SEMENTARA & DATANG_TERLAMBAT sempat `is_aktif=1`, sehingga
 * bisa dipilih dari form izin umum yang TIDAK punya kolom jam. Hasilnya baris
 * bertanda berbasis-jam dengan `jam_mulai`/`jam_selesai` NULL (28 baris,
 * Sep–Des 2026). Tanpa jam, `PengajuanIzin::mencakupSesi()` tidak bisa
 * mempersempit dampaknya dan jatuh ke "sehari penuh" — default yang aman, tapi
 * tidak benar.
 *
 * Sumbernya sudah ditutup di `PengajuanIzinService::validasiBuat()`. Yang
 * tersisa adalah baris lama. Jamnya TIDAK TERSIMPAN DI MANA PUN dan tidak bisa
 * disimpulkan dari data: jam check-in hanya menunjukkan ia hadir, bukan kapan ia
 * pergi. Karena itu perintah ini SENGAJA tidak menebak — ia menampilkan bukti
 * yang ada dan menyediakan satu pintu agar admin (yang tahu faktanya) mengisi
 * jam sebenarnya.
 *
 * Pagar: periode penggajian yang sudah dikunci / slipnya terbit DITOLAK. Mengisi
 * jam mengubah cakupan izin, dan itu menggerakkan kinerja — tidak boleh terjadi
 * diam-diam pada periode yang sudah dibayarkan. Bila memang harus, buka
 * periodenya dulu dari layar Kinerja (super_admin), lalu jalankan ulang.
 *
 * Perintah ini TIDAK menyentuh baris absensi_mengajar. Setelah jam terisi, sesi
 * yang jadi tidak selaras dilaporkan agar dibereskan lewat Koreksi Pembelajaran
 * yang sudah punya jejak & pagarnya sendiri.
 */
class IzinJamHilang extends Command
{
    protected $signature = 'izin:jam-hilang
        {--set= : ID pengajuan izin yang mau diisi jamnya}
        {--mulai= : Jam mulai (H:i). Untuk DATANG_TERLAMBAT ini batas jam datang}
        {--selesai= : Jam selesai (H:i). Hanya untuk IZIN_SEMENTARA}
        {--simulasi : Tampilkan dampaknya, jangan simpan}';

    protected $description = 'Daftar izin berbasis jam yang jamnya kosong, dan isi jam sebenarnya (per baris)';

    public function handle(): int
    {
        return $this->option('set') ? $this->isi((int) $this->option('set')) : $this->daftar();
    }

    // ── Daftar ────────────────────────────────────────────────────────────────

    private function daftar(): int
    {
        $rows = $this->kueri()->get();

        if ($rows->isEmpty()) {
            $this->info('Tidak ada izin berbasis jam tanpa jam. Bersih.');

            return self::SUCCESS;
        }

        $baris = $rows->map(function (PengajuanIzin $i) {
            $tgl  = $i->tanggal_mulai->toDateString();
            $sesi = $this->sesiHariItu($i);

            return [
                $i->id,
                $tgl,
                mb_substr($i->tenagaPendidik?->user?->name ?? '—', 0, 24),
                $i->is_datang_terlambat ? 'datang terlambat' : 'sementara',
                $this->statusPeriode($tgl),
                $this->jamMasuk($i) ?? '—',
                $sesi->isEmpty() ? '—' : $sesi->map(fn ($a) => substr((string) $a->jadwalMengajar->jam_mulai, 0, 5)
                    . ':' . $a->status)->implode(' '),
            ];
        });

        $this->table(['id', 'tanggal', 'guru', 'jenis', 'periode', 'masuk', 'sesi hari itu'], $baris);

        $terkunci = $rows->filter(fn ($i) => $this->terkunci($i->tanggal_mulai->toDateString()))->count();
        $this->newLine();
        $this->line("Total {$rows->count()} baris — {$terkunci} di periode TERKUNCI (ditolak perintah ini).");
        $this->line('Semua diperlakukan sebagai izin SEHARI PENUH selama jamnya kosong.');
        $this->newLine();
        $this->line('Isi jam sebenarnya (jangan menebak — tanya guru/admin yang tahu):');
        $this->line('  php artisan izin:jam-hilang --set=<id> --mulai=10:00 --selesai=12:00 --simulasi');

        return self::SUCCESS;
    }

    // ── Isi jam satu baris ────────────────────────────────────────────────────

    private function isi(int $id): int
    {
        $simulasi = (bool) $this->option('simulasi');

        $izin = PengajuanIzin::with('jenisPengajuan', 'tenagaPendidik.user:id,name')->find($id);
        if (!$izin) {
            $this->error("Pengajuan izin #{$id} tidak ditemukan.");

            return self::FAILURE;
        }
        if (!$izin->isBerbasisJam()) {
            $this->error("Izin #{$id} bukan izin berbasis jam — tidak punya jam untuk diisi.");

            return self::FAILURE;
        }
        if ($izin->jam_mulai !== null) {
            $this->error("Izin #{$id} sudah punya jam ("
                . substr((string) $izin->jam_mulai, 0, 5) . '–'
                . substr((string) $izin->jam_selesai, 0, 5) . '). Tidak ditimpa dari sini.');

            return self::FAILURE;
        }

        $tgl = $izin->tanggal_mulai->toDateString();
        if ($this->terkunci($tgl)) {
            $this->error("Periode penggajian {$tgl} sudah dikunci atau slipnya terbit.");
            $this->line('  Mengisi jam mengubah cakupan izin → menggerakkan kinerja periode yang sudah dibayarkan.');
            $this->line('  Bila memang harus: buka periodenya dari layar Kinerja (super_admin), lalu ulangi.');

            return self::FAILURE;
        }

        $mulai = $this->jamNormal($this->option('mulai'));
        if ($mulai === null) {
            $this->error('--mulai wajib, format H:i (mis. 10:00).');

            return self::FAILURE;
        }

        $selesai = null;
        if ($izin->is_sementara) {
            $selesai = $this->jamNormal($this->option('selesai'));
            if ($selesai === null) {
                $this->error('--selesai wajib untuk izin sementara, format H:i.');

                return self::FAILURE;
            }
            if (!app(IzinSementaraService::class)->windowValid($mulai, $selesai)) {
                $this->error('Jam selesai harus lebih besar dari jam mulai.');

                return self::FAILURE;
            }
        } elseif ($this->option('selesai')) {
            $this->warn('--selesai diabaikan: izin datang terlambat hanya punya batas jam datang.');
        }

        // Dampak: sesi mana yang BERUBAH cakupannya bila jam ini dipakai.
        $this->newLine();
        $this->line('Izin #' . $izin->id . ' — ' . ($izin->tenagaPendidik?->user?->name ?? '—')
            . ' — ' . $tgl . ' — ' . ($izin->jenisPengajuan?->nama ?? '—'));
        $this->line('  alasan: ' . $izin->alasan);
        $this->line('  jam diisi: ' . substr($mulai, 0, 5) . ($selesai ? '–' . substr($selesai, 0, 5) : ' (batas datang)'));
        $this->newLine();

        $contoh = (clone $izin)->forceFill(['jam_mulai' => $mulai, 'jam_selesai' => $selesai]);
        $perluKoreksi = [];
        $sesi = $this->sesiHariItu($izin);

        if ($sesi->isEmpty()) {
            $this->line('  Tidak ada catatan sesi mengajar hari itu — tidak ada dampak.');
        } else {
            $rows = [];
            foreach ($sesi as $a) {
                $j = $a->jadwalMengajar;
                $tercakup = $contoh->mencakupSesi((string) $j->jam_mulai, (string) $j->jam_selesai);
                $netral   = in_array($a->status, ['izin', 'pengganti'], true);
                // Tidak selaras = sesi dinetralkan/dialihkan padahal izinnya tak mencakup.
                $catatan = $netral && !$tercakup
                    ? 'TIDAK SELARAS — dinetralkan padahal di luar jam izin'
                    : ($tercakup ? 'tercakup izin' : 'di luar izin, wajar');
                if ($netral && !$tercakup) {
                    $perluKoreksi[] = $a;
                }
                $rows[] = [
                    substr((string) $j->jam_mulai, 0, 5) . '–' . substr((string) $j->jam_selesai, 0, 5),
                    $a->status,
                    (int) $a->jp_terlaksana,
                    $a->digantikanOleh?->user?->name ?? '—',
                    $a->jam_selesai_aktual ? 'sudah diisi pengganti' : '—',
                    $catatan,
                ];
            }
            $this->table(['sesi', 'status', 'jp', 'pengganti', 'pengisian', 'penilaian'], $rows);
        }

        if ($perluKoreksi) {
            $this->warn('  ' . count($perluKoreksi) . ' sesi jadi tidak selaras. Perintah ini TIDAK mengubahnya.');
            $this->line('  Bereskan lewat Koreksi Pembelajaran (ada jejak & pagarnya). Perhatikan:');
            foreach ($perluKoreksi as $a) {
                $sudah = $a->jam_selesai_aktual !== null;
                $this->line('   - sesi ' . substr((string) $a->jadwalMengajar->jam_mulai, 0, 5)
                    . ($sudah
                        ? ' → penggantinya SUDAH mengajar & dibayar. Jangan dibatalkan sepihak.'
                        : ' → pengganti belum mengisi, aman dibatalkan.'));
            }
        }

        if ($simulasi) {
            $this->newLine();
            $this->info('SIMULASI — tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        if (!$this->confirm('Simpan jam ini ke izin #' . $izin->id . '?', false)) {
            $this->line('Dibatalkan.');

            return self::SUCCESS;
        }

        $jejak = 'Jam diisi belakangan (' . substr($mulai, 0, 5)
            . ($selesai ? '–' . substr($selesai, 0, 5) : '')
            . ') pada ' . TimezoneHelper::now()->format('d/m/Y H:i')
            . ' — izin ini dulu tersimpan tanpa jam lewat form izin umum.';

        $izin->update([
            'jam_mulai'     => $mulai,
            'jam_selesai'   => $selesai,
            'catatan_admin' => trim(($izin->catatan_admin ? $izin->catatan_admin . ' | ' : '') . $jejak),
        ]);

        Log::info('izin:jam-hilang mengisi jam', [
            'izin_id' => $izin->id, 'tanggal' => $tgl,
            'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
        ]);

        $this->info('Tersimpan. Jejaknya ditulis di catatan admin izin tersebut.');

        return self::SUCCESS;
    }

    // ── Pembantu ──────────────────────────────────────────────────────────────

    private function kueri()
    {
        return PengajuanIzin::whereNull('jam_mulai')
            ->where(fn ($q) => $q->where('is_sementara', true)->orWhere('is_datang_terlambat', true))
            ->with('jenisPengajuan', 'tenagaPendidik.user:id,name')
            ->orderBy('tanggal_mulai');
    }

    private function sesiHariItu(PengajuanIzin $izin)
    {
        return AbsensiMengajar::with('jadwalMengajar', 'digantikanOleh.user:id,name')
            ->where('tenaga_pendidik_id', $izin->tenaga_pendidik_id)
            ->whereDate('tanggal', $izin->tanggal_mulai->toDateString())
            ->get()
            ->filter(fn ($a) => $a->jadwalMengajar !== null)
            ->sortBy(fn ($a) => (string) $a->jadwalMengajar->jam_mulai)
            ->values();
    }

    private function jamMasuk(PengajuanIzin $izin): ?string
    {
        $ah = AbsensiHarian::where('tenaga_pendidik_id', $izin->tenaga_pendidik_id)
            ->whereDate('tanggal', $izin->tanggal_mulai->toDateString())->first();

        return $ah?->jam_masuk ? substr((string) $ah->jam_masuk, 0, 5) : null;
    }

    private function terkunci(string $tanggal): bool
    {
        $p = PeriodePenggajian::untukTanggal($tanggal);

        return $p && ($p->dikunci_pada !== null || $p->penggajian()->exists());
    }

    private function statusPeriode(string $tanggal): string
    {
        $p = PeriodePenggajian::untukTanggal($tanggal);
        if (!$p) return 'tanpa periode';

        return $this->terkunci($tanggal) ? 'TERKUNCI' : 'terbuka';
    }

    private function jamNormal(?string $jam): ?string
    {
        if ($jam === null || $jam === '') return null;
        if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $jam)) return null;
        $p = explode(':', $jam);

        return sprintf('%02d:%02d:%02d', (int) $p[0], (int) $p[1], (int) ($p[2] ?? 0));
    }
}
