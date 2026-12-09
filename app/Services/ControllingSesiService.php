<?php

namespace App\Services;

use App\Models\ControllingAbsensi;
use App\Models\ControllingJadwal;
use App\Models\ControllingPeriode;
use App\Models\ControllingPetugas;
use App\Models\ControllingSesi;
use App\Models\HariLibur;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Buka / tandai / tutup satu kali kegiatan — SATU SUMBER untuk semua pintu
 * (form petugas, papan admin, perintah penutup terjadwal).
 *
 * Tiga aturan yang tidak boleh dilanggar siapa pun, dan sebab itu dikurung di
 * satu berkas:
 *
 * 1. ALPHA HANYA LAHIR DARI TINDAKAN MANUSIA YANG SADAR (K6). Sesi yang
 *    windownya lewat tanpa pernah dibuka menjadi `tidak_terlaksana` dengan
 *    NOL baris absensi — bukan 168 alpha. Alpha hanya ada bila petugas
 *    menandainya, atau bila admin menutup paksa (dan itu berjejak).
 *
 * 2. ROSTER DIBEKUKAN SAAT SESI DIBUKA. Barisnya ditulis 'belum' di situ,
 *    sehingga tiap ketukan petugas hanya mengubah status (simpan bertahap:
 *    WiFi asrama mati di ketukan ke-70 tidak menghapus 69 sebelumnya) dan
 *    hitungan kelengkapan punya penyebut yang tetap.
 *
 * 3. PESERTA SELALU DARI ControllingPesertaService. Tidak ada query roster
 *    kedua di berkas ini maupun di pemanggilnya.
 *
 * Yang DENGAN SENGAJA tidak dilakukan di sini: mengirim WA ke wali dan
 * menitipkan baris ke RamahAnak. Penundaan integrasi (K7, 8 Des 2026) berlaku
 * sampai penerimanya siap, dan form yang menandai 88 santri sekaligus bukan
 * tempat untuk membangunkan 88 kiriman. Pelepasannya tahap tersendiri.
 */
class ControllingSesiService
{
    public function __construct(
        private ControllingPesertaService $peserta,
        private KehadiranSantriService $kehadiran,
    ) {}

    // ══════════════════════════════════════════════════════════════════════
    // Pagar waktu
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Batas jam satu jadwal pada satu tanggal.
     *
     * Window absen memang dibuka-ditutup manusia (K2), tetapi jam jadwal tidak
     * jadi hiasan: ia berubah peran menjadi PAGAR. Subuh tidak boleh dibuka
     * jam 10 pagi, dan sesi yang ditinggal terbuka tidak boleh bisa diisi
     * tengah malam.
     *
     * @return array{buka_dari: Carbon, mulai: Carbon, selesai: Carbon, tutup_sampai: Carbon}
     */
    public function batasJam(ControllingJadwal $jadwal, string $tanggal): array
    {
        $k       = $jadwal->kegiatan;
        $toleran = (int) ($k?->toleransi_buka_menit ?? 30);
        $batas   = (int) ($k?->batas_tutup_menit ?? 60);

        $mulai   = Carbon::parse("{$tanggal} {$jadwal->jam_mulai}", TimezoneHelper::TZ);
        $selesai = Carbon::parse("{$tanggal} {$jadwal->jam_selesai}", TimezoneHelper::TZ);

        return [
            'buka_dari'    => $mulai->copy()->subMinutes($toleran),
            'mulai'        => $mulai,
            'selesai'      => $selesai,
            'tutup_sampai' => $selesai->copy()->addMinutes($batas),
        ];
    }

    /** 'belum_waktunya' | 'boleh_dibuka' | 'lewat' — dilihat dari jam sekarang. */
    public function fase(ControllingJadwal $jadwal, string $tanggal, ?Carbon $now = null): string
    {
        $now = $now ?: TimezoneHelper::now();
        $b   = $this->batasJam($jadwal, $tanggal);

        if ($now->lt($b['buka_dari']))    return 'belum_waktunya';
        if ($now->gt($b['tutup_sampai'])) return 'lewat';

        return 'boleh_dibuka';
    }

    /**
     * Libur yang membuat santri TIDAK ADA di pesantren — satu gerbang untuk
     * seluruh jalur sesi (T5).
     *
     * Bukan `HariLibur::isLibur()`. Libur nasional tidak memulangkan santri:
     * mereka tetap sholat jamaah dan tetap diabsen. Dulu auto-alpha melewatkan
     * hari bila ada baris libur aktif apa pun, sehingga setiap tanggal merah
     * absensi kegiatan hilang tanpa jejak.
     */
    public function liburSantri(string $tanggal): ?HariLibur
    {
        return HariLibur::liburSantriPada($tanggal);
    }

    // ══════════════════════════════════════════════════════════════════════
    // Papan sesi
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Jadwal + keadaan sesinya pada satu tanggal, disaring lingkup.
     *
     * Dipakai form petugas DAN papan admin. Satu bentuk data untuk keduanya,
     * supaya "apa yang dilihat petugas" dan "apa yang dinilai admin" tidak
     * pernah berbeda.
     */
    public function papan(array $lingkup, string $tanggal): array
    {
        $periode = ControllingPeriode::untukTanggal($tanggal);
        if (!$periode) return [];

        // Santri pulang → tidak ada kegiatan untuk dibuka, dan tidak ada sesi
        // yang layak dicatat sebagai "tidak terlaksana".
        if ($this->liburSantri($tanggal)) return [];

        $hari = TimezoneHelper::namaHariDB(TimezoneHelper::parse($tanggal));
        $now  = TimezoneHelper::now();

        $jadwalList = ControllingJadwal::with('kegiatan')
            ->where('periode_id', $periode->id)
            ->where('hari', $hari)
            ->where('is_aktif', true)
            ->berlakuPada($tanggal)
            ->whereHas('kegiatan', fn($q) => $q->where('is_aktif', true)->whereIn('lingkup', $lingkup))
            ->orderBy('jam_mulai')
            ->get();

        $sesiList = ControllingSesi::whereIn('jadwal_id', $jadwalList->pluck('id'))
            ->whereDate('tanggal', $tanggal)->get()->keyBy('jadwal_id');

        // Satu query untuk semua hitungan, bukan satu per sesi.
        $hitung = ControllingAbsensi::whereIn('sesi_id', $sesiList->pluck('id'))
            ->selectRaw('sesi_id, status, COUNT(*) c')->groupBy('sesi_id', 'status')
            ->get()->groupBy('sesi_id');

        return $jadwalList->map(function ($j) use ($sesiList, $hitung, $tanggal, $now) {
            $sesi  = $sesiList->get($j->id);
            $batas = $this->batasJam($j, $tanggal);
            $fase  = $this->fase($j, $tanggal, $now);

            $per = collect($hitung->get($sesi?->id) ?? [])->pluck('c', 'status');
            $belum   = (int) ($per['belum'] ?? 0);
            $total   = (int) $per->sum();
            $ditandai = $total - $belum;

            return [
                'jadwal_id'   => $j->id,
                'kegiatan_id' => $j->kegiatan_id,
                'kegiatan'    => $j->kegiatan?->nama ?? '—',
                'lingkup'     => $j->kegiatan?->lingkup ?? 'semua',
                'tempat'      => $j->kegiatan?->tempat,
                'jam_mulai'   => substr((string) $j->jam_mulai, 0, 5),
                'jam_selesai' => substr((string) $j->jam_selesai, 0, 5),
                'buka_dari'   => $batas['buka_dari']->format('H:i'),
                'tutup_sampai'=> $batas['tutup_sampai']->format('H:i'),
                'fase'        => $fase,

                'sesi_id'     => $sesi?->id,
                // Jadwal tanpa sesi yang windownya sudah lewat BELUM berstatus
                // tidak_terlaksana di DB (yang menuliskannya `controlling:tutup-sesi`),
                // tapi di layar ia harus sudah terbaca apa adanya.
                'status'      => $sesi?->status ?? ($fase === 'lewat' ? 'tidak_terlaksana' : 'terjadwal'),
                'tercatat'    => (bool) $sesi,
                'tidak_lengkap' => (bool) $sesi?->tidak_lengkap,
                'is_uji'      => (bool) $sesi?->is_uji,
                'alasan_ditiadakan' => $sesi?->alasan_ditiadakan,
                'dibuka_pada' => $sesi?->dibuka_pada?->format('H:i'),
                'ditutup_pada'=> $sesi?->ditutup_pada?->format('H:i'),
                'ditutup_oleh'=> $sesi?->ditutup_oleh,
                'petugas'     => $sesi?->petugas?->nama,
                'dibuka_oleh' => $sesi?->dibuka_oleh,

                'jumlah_peserta' => $sesi?->jumlah_peserta
                    ?? ($j->kegiatan ? $this->peserta->jumlah($j->kegiatan, $tanggal) : 0),
                'ditandai'    => $ditandai,
                'belum'       => $belum,
                'rincian'     => [
                    'hadir' => (int) ($per['hadir'] ?? 0), 'telat' => (int) ($per['telat'] ?? 0),
                    'izin'  => (int) ($per['izin'] ?? 0),  'sakit' => (int) ($per['sakit'] ?? 0),
                    'alpha' => (int) ($per['alpha'] ?? 0),
                ],
                // Sesi berstatus 'terjadwal' dihitung BELUM dibuka: barisnya
                // ada, tetapi tak seorang pun pernah menyentuhnya.
                'boleh_dibuka' => (!$sesi || $sesi->status === 'terjadwal') && $fase === 'boleh_dibuka',
            ];
        })->values()->all();
    }

    // ══════════════════════════════════════════════════════════════════════
    // Buka
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Buka sesi & bekukan rosternya.
     *
     * $petugas null berarti dibuka ADMIN: pagar jam & pagar tanggal dilepas
     * (admin memang yang membetulkan hari lampau), tetapi jejaknya tetap
     * tertulis di `ditutup_oleh`/`dibuka_oleh_petugas_id`.
     */
    public function buka(
        ControllingJadwal $jadwal,
        string $tanggal,
        ?ControllingPetugas $petugas,
        ?string $olehAdmin = null,
    ): ControllingSesi {
        $kegiatan = $jadwal->kegiatan;

        if (!$jadwal->is_aktif || !$kegiatan || !$kegiatan->is_aktif) {
            throw new \DomainException('Jadwal/kegiatan ini sudah tidak aktif.', 422);
        }
        if ($petugas && !$petugas->bolehLingkup($kegiatan->lingkup)) {
            throw new \DomainException('Kegiatan ini bukan lingkup Anda.', 403);
        }
        if ($libur = $this->liburSantri($tanggal)) {
            throw new \DomainException("Tanggal ini libur santri ({$libur->nama}) — santri tidak di pesantren.", 422);
        }
        if (!$jadwal->berlakuPadaTanggal($tanggal)) {
            throw new \DomainException('Jadwal ini tidak berlaku pada tanggal tersebut.', 422);
        }
        if ($petugas) {
            $hariIni = TimezoneHelper::today()->toDateString();
            if ($tanggal !== $hariIni) {
                throw new \DomainException('Petugas hanya dapat membuka sesi hari ini. Tanggal lampau lewat admin.', 422);
            }
            $fase = $this->fase($jadwal, $tanggal);
            if ($fase !== 'boleh_dibuka') {
                $b = $this->batasJam($jadwal, $tanggal);
                throw new \DomainException($fase === 'belum_waktunya'
                    ? "Belum waktunya. Sesi {$kegiatan->nama} dapat dibuka mulai {$b['buka_dari']->format('H:i')}."
                    : "Sudah lewat batas. Sesi {$kegiatan->nama} hanya dapat dibuka sampai {$b['tutup_sampai']->format('H:i')}.",
                    422);
            }
        }

        $ada = ControllingSesi::where('jadwal_id', $jadwal->id)->whereDate('tanggal', $tanggal)->first();
        if ($ada) {
            // Membuka yang sedang berjalan bukan kesalahan — petugas menutup
            // aplikasi lalu kembali. Yang sudah final beda cerita.
            if ($ada->sedangBerjalan()) return $ada;

            // 'terjadwal' berarti barisnya ada tapi belum pernah dibuka: ia
            // dibuka di sini, bukan ditolak sebagai "sudah final".
            if ($ada->status === 'terjadwal') {
                return DB::transaction(function () use ($ada, $petugas, $olehAdmin) {
                    $ada->update([
                        'status'      => 'berjalan',
                        'dibuka_pada' => TimezoneHelper::now(),
                        'dibuka_oleh_petugas_id' => $petugas?->id,
                        'dibuka_oleh' => $olehAdmin ?: ($petugas ? "petugas:{$petugas->nama}" : 'sistem'),
                    ]);
                    $ada->update(['jumlah_peserta' => $this->tulisRoster($ada->refresh())]);
                    $petugas?->update(['terakhir_dipakai' => TimezoneHelper::now()]);

                    return $ada->refresh();
                });
            }

            throw new \DomainException(
                "Sesi ini sudah {$ada->labelStatus()}. Minta admin membukanya ulang bila perlu diperbaiki.", 422);
        }

        $periode = ControllingPeriode::untukTanggal($tanggal);
        if (!$periode) {
            throw new \DomainException('Belum ada periode controlling untuk tanggal ini.', 422);
        }

        return DB::transaction(function () use ($jadwal, $kegiatan, $tanggal, $petugas, $olehAdmin, $periode) {
            $sesi = ControllingSesi::create([
                'periode_id'  => $periode->id,
                'jadwal_id'   => $jadwal->id,
                'kegiatan_id' => $kegiatan->id,
                'tanggal'     => $tanggal,
                'lingkup'     => $kegiatan->lingkup,
                'status'      => 'berjalan',
                'dibuka_pada' => TimezoneHelper::now(),
                'dibuka_oleh_petugas_id' => $petugas?->id,
                'dibuka_oleh' => $olehAdmin ?: ($petugas ? "petugas:{$petugas->nama}" : 'sistem'),
                'is_uji'      => (bool) $periode->is_uji,
            ]);

            $jumlah = $this->tulisRoster($sesi);
            $sesi->update(['jumlah_peserta' => $jumlah]);

            $petugas?->update(['terakhir_dipakai' => TimezoneHelper::now()]);

            return $sesi->refresh();
        });
    }

    /**
     * Tulis baris peserta sesi — 'belum' untuk semuanya, KECUALI yang sudah
     * punya fakta tercatat.
     *
     * Satu-satunya pengecualian atas K4 (form default kosong): izin yang sudah
     * DISETUJUI dan sakit yang sedang berjalan di Smart Health. Itu bukan
     * dugaan sistem, itu catatan yang sudah ada — persis perlakuan roster
     * absensi pembelajaran. Petugas tetap boleh mengubahnya.
     *
     * Nilai awal 'belum', bukan 'hadir' seperti KehadiranSantriService::baris():
     * di pembelajaran guru melihat kelasnya sekaligus, di asrama 88 santri
     * tidak pernah dilihat sekaligus — jadi tidak ada yang boleh dianggap
     * hadir sebelum ada yang menekan.
     */
    private function tulisRoster(ControllingSesi $sesi): int
    {
        $kegiatan = $sesi->kegiatan;
        $tanggal  = $sesi->tanggal->toDateString();

        $ids = $this->peserta->ids($kegiatan, $tanggal);
        if (!$ids) return 0;

        $konteks = $this->kehadiran->konteks($ids, $tanggal);
        $now     = TimezoneHelper::now();

        $baris = [];
        foreach ($ids as $id) {
            $izin  = $konteks['izin']->get($id);
            $sakit = $konteks['sakit']->has($id);

            $baris[] = [
                'periode_id'  => $sesi->periode_id,
                'jadwal_id'   => $sesi->jadwal_id,
                'sesi_id'     => $sesi->id,
                'kegiatan_id' => $sesi->kegiatan_id,
                'santri_id'   => $id,
                'tanggal'     => $tanggal,
                'status'      => $sakit ? 'sakit' : ($izin ? 'izin' : 'belum'),
                'jam_scan'    => null,
                'sumber'      => $sakit || $izin ? 'auto' : 'form',
                'keterangan'  => $sakit ? 'Sakit berjalan (Smart Health).'
                                        : ($izin ? 'Izin disetujui (Perizinan Santri).' : null),
                'is_uji'      => (bool) $sesi->is_uji,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        // insertOrIgnore, bukan upsert: bila baris untuk (jadwal, santri,
        // tanggal) sudah ada — mis. sisa jalur barcode — status yang sudah
        // tercatat TIDAK boleh ditimpa jadi 'belum'.
        ControllingAbsensi::insertOrIgnore($baris);

        return count($ids);
    }

    // ══════════════════════════════════════════════════════════════════════
    // Roster satu sesi (bahan form petugas)
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Isi form absen satu sesi.
     *
     * Dikelompokkan per kelas karena 88 nama dalam satu daftar tidak terbaca di
     * HP, dan lencana izin/sakit dibawa apa adanya supaya petugas tahu kenapa
     * baris itu sudah terisi — bukan mengira sistem menebak kehadiran.
     */
    public function roster(ControllingSesi $sesi): array
    {
        $rows = ControllingAbsensi::where('sesi_id', $sesi->id)
            ->with(['santri' => fn($q) => $q->with([
                'kelas' => fn($k) => $k->wherePivot('is_aktif', true)->reguler(),
            ])])
            ->get();

        $peserta = $rows->map(function ($a) {
            $kelas = $a->santri?->kelas->first()?->nama;

            return [
                'santri_id' => $a->santri_id,
                'nama'      => $a->santri?->nama_lengkap ?? '—',
                'nip'       => $a->santri?->nip ?? '',
                'kelas'     => $kelas ?: 'Tanpa kelas',
                'status'    => $a->status,
                'jam'       => $a->jam_scan ? substr($a->jam_scan, 0, 5) : null,
                // Lencana: baris yang sudah terisi SEBELUM petugas menyentuhnya.
                'terkunci_fakta' => $a->sumber === 'auto',
                'keterangan'     => $a->keterangan,
            ];
        })->sortBy([['kelas', 'asc'], ['nama', 'asc']])->values()->all();

        $per = $rows->countBy('status');

        return [
            'peserta' => $peserta,
            'ringkas' => [
                'total'    => $rows->count(),
                'belum'    => (int) ($per['belum'] ?? 0),
                'ditandai' => $rows->count() - (int) ($per['belum'] ?? 0),
                'hadir'    => (int) ($per['hadir'] ?? 0),
                'telat'    => (int) ($per['telat'] ?? 0),
                'izin'     => (int) ($per['izin'] ?? 0),
                'sakit'    => (int) ($per['sakit'] ?? 0),
                'alpha'    => (int) ($per['alpha'] ?? 0),
            ],
        ];
    }

    /** Bentuk sesi untuk layar — satu bentuk, dipakai form petugas & papan admin. */
    public function bentukSesi(ControllingSesi $sesi): array
    {
        $jadwal = $sesi->jadwal;
        $batas  = $jadwal ? $this->batasJam($jadwal, $sesi->tanggal->toDateString()) : null;

        return [
            'id'            => $sesi->id,
            'tanggal'       => $sesi->tanggal->toDateString(),
            'kegiatan'      => $sesi->kegiatan?->nama ?? '—',
            'tempat'        => $sesi->kegiatan?->tempat,
            'lingkup'       => $sesi->lingkup,
            'status'        => $sesi->status,
            'status_label'  => $sesi->labelStatus(),
            'berjalan'      => $sesi->sedangBerjalan(),
            'tidak_lengkap' => (bool) $sesi->tidak_lengkap,
            'jam_mulai'     => $jadwal ? substr((string) $jadwal->jam_mulai, 0, 5) : null,
            'jam_selesai'   => $jadwal ? substr((string) $jadwal->jam_selesai, 0, 5) : null,
            'tutup_sampai'  => $batas ? $batas['tutup_sampai']->format('H:i') : null,
            'dibuka_pada'   => $sesi->dibuka_pada?->format('H:i'),
            'ditutup_pada'  => $sesi->ditutup_pada?->format('H:i'),
            'is_uji'        => (bool) $sesi->is_uji,
        ];
    }

    // ══════════════════════════════════════════════════════════════════════
    // Tandai
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Ubah status satu peserta. Inilah "simpan bertahap": satu ketukan = satu
     * baris, tidak ada kiriman borongan yang bisa hilang separuh jalan.
     */
    public function tandai(
        ControllingSesi $sesi,
        int $santriId,
        string $status,
        ?ControllingPetugas $petugas,
        ?string $olehAdmin = null,
    ): ControllingAbsensi {
        if (!in_array($status, ControllingAbsensi::PILIHAN_PETUGAS, true)) {
            throw new \DomainException('Status tidak dikenali.', 422);
        }
        if ($petugas) {
            if (!$petugas->bolehLingkup($sesi->lingkup)) {
                throw new \DomainException('Sesi ini bukan lingkup Anda.', 403);
            }
            if (!$sesi->sedangBerjalan()) {
                throw new \DomainException("Sesi sudah {$sesi->labelStatus()} — tidak bisa diubah lagi.", 422);
            }
        }

        // Roster beku: yang tidak ada di sesi ini bukan pesertanya, walau
        // formnya mengirimkan id-nya (layar basi, atau santri pindah lingkup
        // setelah sesi dibuka).
        $baris = ControllingAbsensi::where('sesi_id', $sesi->id)->where('santri_id', $santriId)->first();
        if (!$baris) {
            throw new \DomainException('Santri ini bukan peserta sesi ini.', 404);
        }

        $baris->update([
            'status'   => $status,
            'jam_scan' => in_array($status, ['hadir', 'telat'], true)
                ? TimezoneHelper::now()->format('H:i:s') : null,
            'sumber'   => $olehAdmin ? 'koreksi' : 'form',
            'ditandai_oleh_petugas_id' => $petugas?->id,
            'petugas'  => $olehAdmin ?: ($petugas ? "petugas:{$petugas->nama}" : null),
        ]);

        $petugas?->update(['terakhir_dipakai' => TimezoneHelper::now()]);

        return $baris;
    }

    /**
     * "Tandai sisanya HADIR" — penutup yang DISENGAJA, bukan nilai awal.
     *
     * Beda itu yang menjaga K4 tetap utuh sekaligus membuat 790 ketukan sehari
     * tidak membuat form ini ditinggalkan: petugas menandai dulu yang
     * izin/sakit/telat/alpha (biasanya sedikit), lalu satu ketukan untuk sisanya
     * — dengan jumlahnya diperlihatkan sebelum ia menekan.
     */
    public function tandaiSisanya(
        ControllingSesi $sesi,
        string $status,
        ?ControllingPetugas $petugas,
        ?string $olehAdmin = null,
    ): int {
        if (!in_array($status, ControllingAbsensi::PILIHAN_PETUGAS, true)) {
            throw new \DomainException('Status tidak dikenali.', 422);
        }
        if ($petugas && !$sesi->sedangBerjalan()) {
            throw new \DomainException("Sesi sudah {$sesi->labelStatus()} — tidak bisa diubah lagi.", 422);
        }
        if ($petugas && !$petugas->bolehLingkup($sesi->lingkup)) {
            throw new \DomainException('Sesi ini bukan lingkup Anda.', 403);
        }

        return ControllingAbsensi::where('sesi_id', $sesi->id)->where('status', 'belum')->update([
            'status'     => $status,
            'jam_scan'   => in_array($status, ['hadir', 'telat'], true)
                ? TimezoneHelper::now()->format('H:i:s') : null,
            'sumber'     => $olehAdmin ? 'koreksi' : 'form',
            'ditandai_oleh_petugas_id' => $petugas?->id,
            'petugas'    => $olehAdmin ?: ($petugas ? "petugas:{$petugas->nama}" : null),
            'keterangan' => 'Ditandai bersama sebagai penutup sesi.',
            'updated_at' => TimezoneHelper::now(),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════
    // Tutup / tiadakan / buka ulang
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Tutup sesi.
     *
     * $paksaAlpha HANYA untuk admin: sisa 'belum' menjadi alpha, dan itu
     * sebabnya ia berjejak di `ditutup_oleh`. Petugas yang menutup dengan sisa
     * 'belum' TIDAK melahirkan alpha — sesinya ditandai `tidak_lengkap`, dan
     * yang terbaca adalah kelalaian pencatatan, bukan ketidakhadiran santri.
     */
    public function tutup(ControllingSesi $sesi, string $oleh, bool $paksaAlpha = false): ControllingSesi
    {
        if ($sesi->terkunci()) {
            throw new \DomainException("Sesi sudah {$sesi->labelStatus()}.", 422);
        }

        return DB::transaction(function () use ($sesi, $oleh, $paksaAlpha) {
            $belum = ControllingAbsensi::where('sesi_id', $sesi->id)->where('status', 'belum');

            if ($paksaAlpha) {
                $belum->update([
                    'status'     => 'alpha',
                    'sumber'     => 'koreksi',
                    'keterangan' => "Tutup paksa: tidak ditandai sampai sesi ditutup ({$oleh}).",
                    'updated_at' => TimezoneHelper::now(),
                ]);
                $sisa = 0;
            } else {
                $sisa = (clone $belum)->count();
            }

            $sesi->update([
                'status'        => 'selesai',
                'ditutup_pada'  => TimezoneHelper::now(),
                'ditutup_oleh'  => $oleh,
                'tidak_lengkap' => $sisa > 0,
            ]);

            return $sesi->refresh();
        });
    }

    /**
     * Nyatakan kegiatan tidak berjalan (mis. jamnya bergeser karena kegiatan
     * lain). Harus ada alasannya, dan tidak melahirkan satu baris absensi pun.
     */
    public function tiadakan(
        ControllingJadwal $jadwal,
        string $tanggal,
        string $alasan,
        string $oleh,
    ): ControllingSesi {
        $sesi = ControllingSesi::where('jadwal_id', $jadwal->id)->whereDate('tanggal', $tanggal)->first();

        if ($sesi) {
            $sudah = ControllingAbsensi::where('sesi_id', $sesi->id)
                ->whereIn('status', ControllingAbsensi::DINILAI)->count();
            if ($sudah > 0) {
                throw new \DomainException(
                    "Sudah ada {$sudah} santri yang ditandai di sesi ini — tutup sesinya, jangan ditiadakan.", 422);
            }
        }

        $periode = ControllingPeriode::untukTanggal($tanggal);
        if (!$periode) {
            throw new \DomainException('Belum ada periode controlling untuk tanggal ini.', 422);
        }

        return DB::transaction(function () use ($sesi, $jadwal, $tanggal, $alasan, $oleh, $periode) {
            $sesi ??= new ControllingSesi([
                'periode_id'  => $periode->id,
                'jadwal_id'   => $jadwal->id,
                'kegiatan_id' => $jadwal->kegiatan_id,
                'tanggal'     => $tanggal,
                'lingkup'     => $jadwal->kegiatan?->lingkup ?? 'semua',
                'is_uji'      => (bool) $periode->is_uji,
            ]);

            $sesi->fill([
                'status'            => 'ditiadakan',
                'alasan_ditiadakan' => $alasan,
                'ditutup_pada'      => TimezoneHelper::now(),
                'ditutup_oleh'      => $oleh,
                'tidak_lengkap'     => false,
                'jumlah_peserta'    => 0,
            ])->save();

            // Roster 'belum' yang sempat lahir ikut dibuang: sesi yang
            // ditiadakan harus benar-benar nol baris, bukan nol yang dihitung.
            ControllingAbsensi::where('sesi_id', $sesi->id)->delete();

            return $sesi->refresh();
        });
    }

    /** Buka ulang sesi yang sudah final (admin). Roster yang ada dipertahankan. */
    public function bukaUlang(ControllingSesi $sesi, string $oleh): ControllingSesi
    {
        if ($sesi->sedangBerjalan()) return $sesi;

        return DB::transaction(function () use ($sesi, $oleh) {
            $sesi->update([
                'status'            => 'berjalan',
                'ditutup_pada'      => null,
                'ditutup_oleh'      => "dibuka ulang oleh {$oleh}",
                'tidak_lengkap'     => false,
                'alasan_ditiadakan' => null,
                'dibuka_pada'       => $sesi->dibuka_pada ?: TimezoneHelper::now(),
            ]);

            // Sesi yang tidak_terlaksana/ditiadakan belum punya roster.
            if (!ControllingAbsensi::where('sesi_id', $sesi->id)->exists()) {
                $sesi->update(['jumlah_peserta' => $this->tulisRoster($sesi)]);
            }

            return $sesi->refresh();
        });
    }

    // ══════════════════════════════════════════════════════════════════════
    // Penutup terjadwal
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Rapikan sesi satu tanggal yang batas waktunya sudah lewat.
     *
     * Pengganti `controlling:auto-alpha`, dan daya ledaknya nol: yang ditulis
     * hanyalah KEADAAN SESI, tidak pernah baris absensi santri.
     *   • berjalan & lewat batas → selesai (tidak_lengkap bila masih ada 'belum')
     *   • belum pernah dibuka    → tidak_terlaksana, 0 baris absensi
     *
     * @return array{ditutup: int, tidak_terlaksana: int, diperiksa: int}
     */
    public function tutupKedaluwarsa(?string $tanggal = null): array
    {
        $tgl     = $tanggal ?: TimezoneHelper::today()->toDateString();
        $periode = ControllingPeriode::untukTanggal($tgl);
        if (!$periode) return ['ditutup' => 0, 'tidak_terlaksana' => 0, 'diperiksa' => 0];

        // Hari santri pulang: TIDAK menandai apa pun. Menuliskan
        // `tidak_terlaksana` di hari libur berarti menyalahkan pengurus atas
        // kegiatan yang memang tidak ada.
        if ($this->liburSantri($tgl)) {
            return ['ditutup' => 0, 'tidak_terlaksana' => 0, 'diperiksa' => 0, 'libur' => true];
        }

        $hari = TimezoneHelper::namaHariDB(TimezoneHelper::parse($tgl));
        $now  = TimezoneHelper::now();

        $jadwalList = ControllingJadwal::with('kegiatan')
            ->where('periode_id', $periode->id)->where('hari', $hari)->where('is_aktif', true)
            ->berlakuPada($tgl)
            ->whereHas('kegiatan', fn($q) => $q->where('is_aktif', true))
            ->get()
            ->filter(fn($j) => $now->gt($this->batasJam($j, $tgl)['tutup_sampai']));

        $sesiList = ControllingSesi::whereIn('jadwal_id', $jadwalList->pluck('id'))
            ->whereDate('tanggal', $tgl)->get()->keyBy('jadwal_id');

        $ditutup = 0;
        $tidak   = 0;

        foreach ($jadwalList as $j) {
            $sesi = $sesiList->get($j->id);

            if ($sesi) {
                if ($sesi->status === 'berjalan') {
                    $this->tutup($sesi, 'sistem (batas waktu)');
                    $ditutup++;
                } elseif ($sesi->status === 'terjadwal') {
                    $sesi->update(['status' => 'tidak_terlaksana', 'ditutup_oleh' => 'sistem (batas waktu)']);
                    $tidak++;
                }
                continue;
            }

            // Tidak pernah dibuka. Ini DINYATAKAN, bukan didiamkan — angka
            // inilah ukuran kedisiplinan pengurus di papan admin.
            ControllingSesi::create([
                'periode_id'     => $periode->id,
                'jadwal_id'      => $j->id,
                'kegiatan_id'    => $j->kegiatan_id,
                'tanggal'        => $tgl,
                'lingkup'        => $j->kegiatan?->lingkup ?? 'semua',
                'status'         => 'tidak_terlaksana',
                'ditutup_pada'   => $now,
                'ditutup_oleh'   => 'sistem (tidak pernah dibuka)',
                'jumlah_peserta' => $j->kegiatan ? $this->peserta->jumlah($j->kegiatan, $tgl) : 0,
                'is_uji'         => (bool) $periode->is_uji,
            ]);
            $tidak++;
        }

        return ['ditutup' => $ditutup, 'tidak_terlaksana' => $tidak, 'diperiksa' => $jadwalList->count()];
    }
}
