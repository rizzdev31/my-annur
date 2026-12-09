<?php

namespace App\Services;

use App\Models\Santri;
use App\Models\HariLibur;
use App\Models\IzinSantri;
use App\Models\ControllingPeriode;
use App\Models\ControllingJadwal;
use App\Models\ControllingAbsensi;
use App\Services\WaService;
use Carbon\Carbon;

/**
 * Inti Smart Controlling: scan absensi (hadir/telat/alpha) + auto-Alpha.
 *
 * Model waktu (disepakati untuk konteks asrama):
 *   • [jam_mulai .. jam_selesai]           → HADIR
 *   • (jam_selesai .. jam_selesai+ambang]  → TELAT  (ambang = "telat > menit" jadi patokan tutup)
 *   • setelah jam_selesai+ambang           → DITUTUP → yang belum scan = ALPHA (auto)
 * Ambang sekaligus jadi BATAS antara jadwal satu dan berikutnya.
 * Telat & Alpha dikirim ke RamahAnak via AbsensiRamahAnak (kode dari config, fleksibel).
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

    /** Proses 1 scan barcode. Lempar DomainException bila gagal (controller petakan ke HTTP). */
    public function scan(string $nip, ?int $kegiatanId, ?string $petugas): array
    {
        $santri = Santri::where('is_aktif', true)->where('nip', $nip)->first();
        if (!$santri) {
            throw new \DomainException('Santri tidak ditemukan / tidak aktif.', 404);
        }

        $periode = ControllingPeriode::aktif();
        if (!$periode) {
            throw new \DomainException('Belum ada periode controlling yang aktif.', 422);
        }

        // Karantina pengujian: periode yang ditandai uji TIDAK pernah mengirim
        // apa pun ke luar sistem (WA wali, RamahAnak) dan tidak terbaca laporan.
        // Gerbangnya di sini — di hulu — bukan di FONNTE_ENABLED/RAMAHANAK_ENABLED,
        // karena data uji tidak layak dicatat sebagai antrean sama sekali.
        //
        // Ini BUKAN yang menahan pengiriman saat integrasinya dipending (K7,
        // 8 Des 2026). Penundaan itu urusan statusnya sendiri: selama
        // ramahanak/fonnte `enabled=false`, barisnya lahir `ditahan` dan
        // melepasnya butuh `ramahanak:lepas`. Dipisah karena dua hal yang
        // berbeda: `is_uji` soal data yang tidak sungguhan, `ditahan` soal
        // penerima yang belum siap — dan periode sungguhan tetap harus tertahan.
        $uji = (bool) $periode->is_uji;

        $now   = TimezoneHelper::now();
        $today = $now->toDateString();
        $hari  = TimezoneHelper::namaHariDB($now);

        $jadwalList = ControllingJadwal::with('kegiatan')
            ->where('periode_id', $periode->id)->where('hari', $hari)->where('is_aktif', true)
            ->berlakuPada($today)                     // T4: masa berlaku jadwal
            ->when($kegiatanId, fn($q) => $q->where('kegiatan_id', $kegiatanId))
            ->get();

        // Kandidat: window absen masih terbuka → [jam_mulai .. jam_selesai + ambang].
        $kandidat = $jadwalList->map(function ($j) use ($now, $today) {
            $start = Carbon::parse("$today {$j->jam_mulai}", TimezoneHelper::TZ);
            $end   = Carbon::parse("$today {$j->jam_selesai}", TimezoneHelper::TZ);
            $close = $end->copy()->addMinutes((int) $j->ambang_telat_menit);
            return ['j' => $j, 'start' => $start, 'end' => $end, 'close' => $close];
        })->filter(fn($c) => $now->betweenIncluded($c['start'], $c['close']));

        if ($kandidat->isEmpty()) {
            throw new \DomainException('Tidak ada kegiatan absen yang aktif saat ini (window sudah tutup).', 422);
        }

        // Hanya kegiatan yang menjadikan santri ini PESERTA (T1). Satu pintu
        // roster, sama dengan yang dipakai form petugas & penutup sesi.
        //
        // Dua hal sekaligus: (a) santri putra yang menempel kartunya saat subuh
        // memilih kegiatan subuh PUTRA walau kegiatan putri juga sedang terbuka,
        // dan (b) santri yang bukan peserta ditolak, bukan dicatat diam-diam di
        // kegiatan asrama sebelah.
        $kandidat = $kandidat->filter(
            fn ($c) => $c['j']->kegiatan && $this->peserta->cocok($santri, $c['j']->kegiatan)
        );

        if ($kandidat->isEmpty()) {
            throw new \DomainException(
                "{$santri->nama_lengkap} bukan peserta kegiatan yang sedang dibuka saat ini.", 422);
        }

        // Prioritas: kegiatan yang MASIH dalam window utama (hadir) menang atas masa-tenggang
        // jadwal sebelumnya. Bila beberapa cocok, ambil yang jam_mulai paling baru.
        $pilih = $kandidat->sortByDesc(fn($c) => [$now->lte($c['end']) ? 1 : 0, $c['start']->timestamp])->first();
        $jadwal = $pilih['j'];

        // Sudah absen (hadir/telat) → idempotent, jangan timpa.
        $ada = ControllingAbsensi::where('jadwal_id', $jadwal->id)
            ->where('santri_id', $santri->id)->whereDate('tanggal', $today)->first();
        if ($ada && in_array($ada->status, ['hadir', 'telat'], true)) {
            return $this->hasil($santri, $jadwal, $ada->status, $ada->jam_scan, true);
        }

        // Status: HADIR bila masih dalam window utama, TELAT bila sudah di masa tenggang.
        $status  = $now->lte($pilih['end']) ? 'hadir' : 'telat';
        $jamScan = $now->format('H:i:s');

        $abs = ControllingAbsensi::updateOrCreate(
            ['jadwal_id' => $jadwal->id, 'santri_id' => $santri->id, 'tanggal' => $today],
            [
                'periode_id'  => $periode->id,
                'kegiatan_id' => $jadwal->kegiatan_id,
                'status'      => $status,
                'jam_scan'    => $jamScan,
                'petugas'     => $petugas,
                'is_uji'      => $uji,
            ]
        );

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
