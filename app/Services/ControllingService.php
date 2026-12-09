<?php

namespace App\Services;

use App\Models\Santri;
use App\Models\HariLibur;
use App\Models\IzinSantri;
use App\Models\ControllingPeriode;
use App\Models\ControllingJadwal;
use App\Models\ControllingAbsensi;
use App\Models\ControllingSesi;
use App\Services\WaService;
use Carbon\Carbon;

/**
 * Jalur KARTU/BARCODE Smart Controlling + auto-alpha warisan.
 *
 * Model waktunya sudah BERGANTI (K2, 7 Des 2026). Dulu:
 *   • [jam_mulai .. jam_selesai]           → HADIR
 *   • (jam_selesai .. +ambang]             → TELAT
 *   • setelahnya                           → ditutup, sisanya ALPHA otomatis
 *
 * Sekarang window dibuka & ditutup PETUGAS, jadi:
 *   • kartu hanya berlaku pada sesi yang berstatus `berjalan`;
 *   • TELAT diukur dari `sesi.dibuka_pada + ambang`, bukan dari `jam_mulai`;
 *   • tidak ada lagi alpha otomatis — "tidak ada yang mengabsen" berarti
 *     kegiatannya tidak tercatat, bukan semua santri alpha.
 *
 * Jam jadwal tetap dipakai, tetapi sebagai PAGAR kapan sesi boleh dibuka
 * (ControllingSesiService::batasJam), bukan sebagai penentu status.
 *
 * Kartu belum dicetak, jadi jalur ini praktis dorman (CONTROLLING_DEVICE_TOKEN
 * kosong). Ia tetap dirawat agar ketika kartu hidup, ia menulis ke SESI yang
 * sama dengan form petugas — bukan menjadi sumber kebenaran kedua.
 */
class ControllingService
{
    public function __construct(
        private AbsensiRamahAnak $absensi,
        private WaService $wa,
        private ControllingPesertaService $peserta,
    ) {}

    /** Pesan WA kehadiran kegiatan untuk wali santri. */
    private function pesanControlling($santri, string $status, string $namaKeg, string $tgl, ?string $jam): string
    {
        return WaTemplate::controlling($santri->nama_lengkap, $status, $namaKeg, $tgl, $jam);
    }

    /**
     * Proses 1 scan barcode — kini MENYUSUP KE SESI, bukan jalur kedua (T7).
     *
     * Dulu scan menentukan sendiri hadir/telat dari jam jadwal dan menulis baris
     * absensi tanpa sesi. Akibatnya dua sumber kebenaran: barisnya tidak muncul
     * di papan sesi, tidak ikut dihitung kelengkapan, dan "telat" diukur dari
     * jam jadwal — padahal jamaah yang mulai terlambat tidak membuat seluruh
     * santri telat.
     *
     * Sekarang kartu hanya bisa dipakai pada sesi yang BENAR-BENAR DIBUKA
     * petugas, mengubah baris roster yang sudah ada, dan patokan telatnya
     * `dibuka_pada + ambang`. Keduanya — kartu dan form — menulis ke tempat
     * yang sama, jadi petugas boleh memakai mana saja dalam satu sesi.
     *
     * Lempar DomainException bila gagal (controller petakan ke HTTP).
     */
    public function scan(string $nip, ?int $kegiatanId, ?string $petugas): array
    {
        $santri = Santri::where('is_aktif', true)->where('nip', $nip)->first();
        if (!$santri) {
            throw new \DomainException('Santri tidak ditemukan / tidak aktif.', 404);
        }

        $now   = TimezoneHelper::now();
        $today = $now->toDateString();

        // Periode TIDAK diperiksa di sini: sesi menyimpan periode_id-nya sendiri,
        // dan sesi yang berjalan tidak mungkin ada tanpa periode. Memeriksanya
        // ulang hanya menambah satu pesan kesalahan yang tidak pernah benar.
        //
        // Sesi yang sedang BERJALAN hari ini — itulah satu-satunya tempat kartu
        // boleh menulis. Window tidak lagi dihitung dari jam jadwal (K2): yang
        // menentukan adalah petugas sudah membuka atau belum.
        $sesiList = ControllingSesi::with(['jadwal.kegiatan'])
            ->whereDate('tanggal', $today)
            ->where('status', 'berjalan')
            ->when($kegiatanId, fn($q) => $q->where('kegiatan_id', $kegiatanId))
            ->get()
            ->filter(fn($se) => $se->jadwal && $se->jadwal->is_aktif);

        if ($sesiList->isEmpty()) {
            throw new \DomainException(
                'Belum ada sesi kegiatan yang dibuka petugas saat ini (atau semuanya sudah ditutup).', 422);
        }

        // Hanya sesi yang menjadikan santri ini PESERTA (T1) — satu pintu roster
        // yang sama dengan form petugas. Santri putra yang menempel kartunya saat
        // subuh memilih sesi subuh PUTRA walau sesi putri juga sedang terbuka,
        // dan yang bukan peserta ditolak, bukan dicatat di asrama sebelah.
        $kandidat = $sesiList->filter(
            fn($se) => $se->kegiatan && $this->peserta->cocok($santri, $se->kegiatan)
        );

        if ($kandidat->isEmpty()) {
            throw new \DomainException(
                "{$santri->nama_lengkap} bukan peserta sesi yang sedang dibuka saat ini.", 422);
        }

        // Beberapa sesi terbuka sekaligus → yang PALING BARU dibuka adalah yang
        // sedang berlangsung; sesi sebelumnya biasanya tertinggal belum ditutup.
        $sesi   = $kandidat->sortByDesc(fn($se) => $se->dibuka_pada?->timestamp ?? 0)->first();
        $jadwal = $sesi->jadwal;
        $uji    = (bool) $sesi->is_uji;   // dari SESINYA, bukan periode: sesi menyimpan stempelnya sendiri

        // Roster beku: yang tidak ada di sesi ini bukan pesertanya.
        $abs = ControllingAbsensi::where('sesi_id', $sesi->id)->where('santri_id', $santri->id)->first();
        if (!$abs) {
            throw new \DomainException("{$santri->nama_lengkap} tidak ada di daftar peserta sesi ini.", 404);
        }

        // Sudah ditandai hadir/telat → idempotent, jangan timpa.
        if (in_array($abs->status, ['hadir', 'telat'], true)) {
            return $this->hasil($santri, $jadwal, $abs->status, $abs->jam_scan, true);
        }

        // TELAT diukur dari `dibuka_pada`, bukan `jam_mulai`: jamaah yang mulai
        // terlambat tidak membuat semua orang telat.
        $ambang  = (int) $jadwal->ambang_telat_menit;
        $patokan = ($sesi->dibuka_pada ?: $now)->copy()->addMinutes($ambang);
        $status  = $now->lte($patokan) ? 'hadir' : 'telat';
        $jamScan = $now->format('H:i:s');

        $abs->update([
            'status'   => $status,
            'jam_scan' => $jamScan,
            'petugas'  => $petugas,
            'sumber'   => 'barcode',
        ]);

        // Telat → kirim ke RamahAnak (kode dari config). Hadir tidak dikirim.
        if ($status === 'telat' && !$uji && !$abs->dikirim_outbox) {
            $terkirim = $this->absensi->kirim(
                $santri->nip, 'telat', $today,
                $jadwal->kegiatan?->nama ?? 'Kegiatan',
                $now->format('H:i'), $petugas ?: 'sistem-controlling', 'CTRL'
            );
            if ($terkirim) $abs->update(['dikirim_outbox' => true]);
        }

        // Notifikasi WA wali (hadir/telat) — idempotent per baris absensi.
        if (!$uji) {
            $this->wa->enqueue('controlling', $santri,
                $this->pesanControlling($santri, $status, $jadwal->kegiatan?->nama ?? 'Kegiatan', $today, $jamScan),
                'WA-CTRL-' . $abs->id);
        }

        return $this->hasil($santri, $jadwal, $status, $jamScan, false);
    }

    private function hasil($santri, $jadwal, string $status, $jamScan, bool $sudah): array
    {
        return [
            'sudah_absen' => $sudah,
            'santri'      => ['id' => $santri->id, 'nip' => $santri->nip, 'nama' => $santri->nama_lengkap],
            'kegiatan'    => $jadwal->kegiatan?->nama ?? '—',
            'status'      => $status,
            'jam_scan'    => is_string($jamScan) ? substr($jamScan, 0, 5) : $jamScan,
        ];
    }

    /**
     * Tandai ALPHA PESERTA yang tak hadir pada kegiatan yang window-nya sudah
     * TUTUP (jam_selesai + ambang). Lewati hari libur. Alpha juga dikirim ke RamahAnak.
     * Return jumlah baris alpha dibuat.
     *
     * DIPENSIUNKAN (T0) — tidak lagi terjadwal dan hanya jalan dengan
     * `controlling:auto-alpha --paksa`; penggantinya `controlling:tutup-sesi`
     * (T2). Pesertanya tetap diperbaiki agar jalur paksa itu bukan jebakan:
     * sejak T1 ia menagih peserta kegiatan, bukan seluruh santri aktif.
     */
    public function autoAlpha(?string $tanggal = null): int
    {
        $periode = ControllingPeriode::aktif();
        if (!$periode) return 0;

        $uji  = (bool) $periode->is_uji;   // lihat catatan karantina di scan()
        $tgl  = $tanggal ?: TimezoneHelper::today()->toDateString();
        $hari = TimezoneHelper::namaHariDB(Carbon::parse($tgl));

        // T5: hanya libur yang MEMULANGKAN SANTRI yang membatalkan kegiatan.
        // Sebelumnya baris libur aktif apa pun cukup — termasuk libur nasional
        // dan libur yang maksudnya untuk gaji/tendik — padahal santri tetap di
        // pesantren dan tetap sholat jamaah, sehingga absensi kegiatan hilang
        // tanpa jejak di setiap tanggal merah.
        if (HariLibur::liburSantriPada($tgl)) return 0;

        $now = TimezoneHelper::now();
        $jadwalList = ControllingJadwal::with('kegiatan')
            ->where('periode_id', $periode->id)->where('hari', $hari)->where('is_aktif', true)
            ->berlakuPada($tgl)                       // T4: masa berlaku jadwal
            ->get()
            ->filter(function ($j) use ($now, $tgl) {
                // window + masa tenggang sudah tutup (telat sudah tidak mungkin).
                $close = Carbon::parse("$tgl {$j->jam_selesai}", TimezoneHelper::TZ)
                    ->addMinutes((int) $j->ambang_telat_menit);
                return $now->gt($close);
            });

        // Santri yang IZIN (disetujui) mencakup tanggal ini — termasuk izin pulang
        // Smart Health. Mereka DIKECUALIKAN dari Alpha → tercatat 'izin', tanpa WA.
        $izinIds = IzinSantri::where('status', 'disetujui')
            ->whereDate('tanggal_mulai', '<=', $tgl)
            ->where(fn($q) => $q->whereNull('tanggal_selesai')->orWhereDate('tanggal_selesai', '>=', $tgl))
            ->pluck('santri_id')->unique()->flip();

        $dibuat = 0;

        foreach ($jadwalList as $j) {
            // PESERTA, bukan "semua santri aktif" (T1). Jadwal tanpa master
            // kegiatan dilewati: tanpa kegiatan, lingkup & sasarannya tidak
            // dapat ditentukan — dan menebaknya berarti mengalpha orang yang salah.
            if (!$j->kegiatan) continue;
            $peserta = $this->peserta->peserta($j->kegiatan, $tgl);

            $sudah = ControllingAbsensi::where('jadwal_id', $j->id)->whereDate('tanggal', $tgl)
                ->pluck('santri_id')->all();
            $namaKeg = $j->kegiatan?->nama ?? 'Kegiatan';

            foreach ($peserta->whereNotIn('id', $sudah) as $s) {
                // Sedang izin → tandai 'izin' (dimaafkan), tidak kirim WA/RamahAnak.
                if ($izinIds->has($s->id)) {
                    ControllingAbsensi::create([
                        'periode_id'  => $periode->id,
                        'jadwal_id'   => $j->id,
                        'kegiatan_id' => $j->kegiatan_id,
                        'santri_id'   => $s->id,
                        'tanggal'     => $tgl,
                        'status'      => 'izin',
                        'jam_scan'    => null,
                        'keterangan'  => 'Auto: sedang izin (disetujui).',
                        'is_uji'      => $uji,
                    ]);
                    continue;
                }

                $abs = ControllingAbsensi::create([
                    'periode_id'  => $periode->id,
                    'jadwal_id'   => $j->id,
                    'kegiatan_id' => $j->kegiatan_id,
                    'santri_id'   => $s->id,
                    'tanggal'     => $tgl,
                    'status'      => 'alpha',
                    'jam_scan'    => null,
                    'keterangan'  => 'Auto: tidak scan sampai window tutup.',
                    'is_uji'      => $uji,
                ]);
                $dibuat++;

                // Alpha → kirim ke RamahAnak (kode dari config; bisa dimatikan via .env).
                if ($s->nip && !$uji) {
                    $terkirim = $this->absensi->kirim(
                        $s->nip, 'alpha', $tgl, $namaKeg, null, 'sistem-controlling', 'CTRL'
                    );
                    if ($terkirim) $abs->update(['dikirim_outbox' => true]);
                }

                // Notifikasi WA wali (alfa).
                if (!$uji) {
                    $this->wa->enqueue('controlling', $s,
                        $this->pesanControlling($s, 'alpha', $namaKeg, $tgl, null),
                        'WA-CTRL-' . $abs->id);
                }
            }
        }
        return $dibuat;
    }
}
