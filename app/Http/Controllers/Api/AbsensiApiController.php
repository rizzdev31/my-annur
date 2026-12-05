<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsensiHarian;
use App\Models\SettingJamKerja;
use App\Services\AbsensiKalkulasiService;
use App\Services\TimezoneHelper;
use App\Services\LokasiAbsensiService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AbsensiApiController extends Controller
{
    public function __construct(
        private readonly LokasiAbsensiService $lokasiService
    ) {}

    // ══════════════════════════════════════════════════════════════════════════
    // STATUS ABSENSI HARI INI
    // ══════════════════════════════════════════════════════════════════════════

    public function hariIni(Request $request): JsonResponse
    {
        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json([
                'success' => false,
                'message' => 'Data tenaga pendidik tidak ditemukan.',
            ], 404);
        }

        // Tanggal & waktu acuan (WIB). device_date dari Flutter untuk konsistensi TZ.
        $today = TimezoneHelper::tanggalDariRequest($request->device_date);
        $now   = TimezoneHelper::now();

        // Setting jam kerja per individu tendik (fallback default).
        $jamKerja = $tp->jamKerjaAktif();

        // Tanggal KERJA efektif (overnight-aware): bila shift lintas-hari kemarin masih
        // berjalan & shift hari ini belum buka → pakai tanggal kemarin (mis. dini hari).
        $kerjaDate = $this->resolveTanggalKerja($tp, $jamKerja, $today, $now);
        $namaHari  = TimezoneHelper::namaHariDB($kerjaDate);

        // Record absensi untuk tanggal kerja efektif.
        $absensi = AbsensiHarian::where('tenaga_pendidik_id', $tp->id)
            ->whereDate('tanggal', $kerjaDate)->first();

        $jadwal = $jamKerja ? TimezoneHelper::getJadwalHariIni($jamKerja, $kerjaDate) : null;

        // ── Waktu absolut (mendukung lintas hari) ───────────────────────────
        $checkinOpenDt = null; $jamPulangDt = null;
        $bisaCheckInMulai = null; $bisaCheckoutMulai = null; $jamPulangJadwal = null;
        if ($jadwal && isset($jadwal['jam_masuk'], $jadwal['jam_pulang'])) {
            $masukDt       = Carbon::parse($kerjaDate->toDateString() . ' ' . $jadwal['jam_masuk'], TimezoneHelper::TZ);
            $checkinOpenDt = $masukDt->copy()->subMinutes(30);
            $jamPulangDt   = Carbon::parse($kerjaDate->toDateString() . ' ' . $jadwal['jam_pulang'], TimezoneHelper::TZ);
            if ($jadwal['lintas_hari'] ?? false) $jamPulangDt->addDay();

            $bisaCheckInMulai  = $checkinOpenDt->format('H:i');
            $bisaCheckoutMulai = $jamPulangDt->format('H:i');
            $jamPulangJadwal   = substr((string) $jadwal['jam_pulang'], 0, 5);
        }

        // ── Izin/cuti & libur (acuan tanggal kerja) ─────────────────────────
        $izinAktif   = $this->deteksiIzinAktif($tp->id, $kerjaDate->toDateString());
        $isDinasLuar = $izinAktif && $izinAktif['status_absensi'] === 'dinas_luar';

        $hariLiburAktif = \App\Models\HariLibur::where('is_aktif', true)
            ->whereNull('dibatalkan_pada')
            ->where('tanggal', '<=', $kerjaDate->toDateString())
            ->where(fn($q) =>
                $q->whereNull('tanggal_selesai')
                  ->orWhere('tanggal_selesai', '>=', $kerjaDate->toDateString())
            )
            ->select('id', 'nama', 'sumber', 'tipe')
            ->first();
        $liburMingguan = $jamKerja && $jamKerja->isHariLibur($namaHari);
        // Dibebaskan absen harian → tombol absen tertutup setiap hari; klien lama
        // membacanya lewat hari_libur, klien baru lewat wajib_absen_harian.
        $bebasAbsenHarian = !$tp->wajibAbsenHarian();

        // Libur individu (guru asrama) kini BENAR-BENAR libur: tombol absennya
        // tertutup, sama seperti hari libur pesantren. Sebelum 1 Nov 2026 ia
        // hanya info dan check-in tetap dibuka — "opsional" itu membingungkan
        // pada libur pekanan yang diajukan sendiri: guru melihat hari liburnya
        // tapi aplikasinya masih meminta absen, dan yang absen lalu terhitung
        // hadir di hari yang bukan hari kerja.
        $liburIndividu = \App\Models\LiburTendik::isLibur($tp->id, $kerjaDate->toDateString());
        $isLibur       = $hariLiburAktif !== null || $liburMingguan || $bebasAbsenHarian
            || $liburIndividu;

        $sudahCheckin  = $absensi?->jam_masuk  !== null;
        $sudahCheckout = $absensi?->jam_pulang !== null;

        // ── Eligibility dihitung SERVER (otoritatif & overnight-aware) ──────
        // Flutter cukup memakai boleh_checkin/boleh_checkout ini (tanpa hitung ulang).
        $bolehCheckin = false; $menitMenungguCheckin = 0;
        $bolehCheckout = false; $menitMenungguCheckout = 0;

        if ($isDinasLuar) {
            $bolehCheckin  = !$sudahCheckin;
            $bolehCheckout = $sudahCheckin && !$sudahCheckout;
            $bisaCheckInMulai = null; $bisaCheckoutMulai = null;
        } elseif (!$isLibur && $izinAktif === null) {
            // Check-in: dari window buka s/d jam pulang (telat tetap boleh).
            if (!$sudahCheckin) {
                if (!$checkinOpenDt) {
                    $bolehCheckin = true; // tak ada setting → bebas
                } elseif ($now->gte($checkinOpenDt) && $jamPulangDt && $now->lte($jamPulangDt)) {
                    $bolehCheckin = true;
                } elseif ($now->lt($checkinOpenDt)) {
                    $menitMenungguCheckin = (int) ceil($now->diffInMinutes($checkinOpenDt, false));
                }
            }
            // Check-out: setelah check-in, mulai jam pulang.
            if ($sudahCheckin && !$sudahCheckout) {
                if (!$jamPulangDt || $now->gte($jamPulangDt)) {
                    $bolehCheckout = true;
                } else {
                    $menitMenungguCheckout = (int) ceil($now->diffInMinutes($jamPulangDt, false));
                }
            }
        }

        // Shift kemarin yang masih berjalan (tanggal kerja ≠ tanggal kalender).
        $overnightCarry = $kerjaDate->toDateString() !== $today->toDateString();

        return response()->json([
            'success' => true,
            'data'    => [
                // tanggal = TANGGAL KERJA efektif (bisa = kemarin saat shift malam berjalan)
                'tanggal'        => $kerjaDate->toDateString(),
                'hari'           => ucfirst($kerjaDate->locale('id')->isoFormat('dddd')),
                'jadwal_masuk'   => $isDinasLuar ? null : (isset($jadwal['jam_masuk'])  ? substr((string)$jadwal['jam_masuk'], 0, 5)  : null),
                'jadwal_pulang'  => $isDinasLuar ? null : (isset($jadwal['jam_pulang']) ? substr((string)$jadwal['jam_pulang'], 0, 5) : null),
                'toleransi'      => $jadwal['toleransi']  ?? 15,
                // Window check-in: 30 menit sebelum jadwal masuk (null = bebas)
                'bisa_checkin_mulai'  => $bisaCheckInMulai,
                'absensi'        => $absensi ? $this->formatAbsensi($absensi) : null,
                'sudah_checkin'       => $sudahCheckin,
                'sudah_checkout'      => $sudahCheckout,
                // ── Eligibility OTORITATIF dari server (overnight-aware) ──────
                'boleh_checkin'           => $bolehCheckin,
                'boleh_checkout'          => $bolehCheckout,
                'menit_menunggu_checkin'  => $menitMenungguCheckin,
                'menit_menunggu_checkout' => $menitMenungguCheckout,
                // true = shift malam dari kemarin masih berjalan (waktunya check out pagi ini)
                'overnight_carry'     => $overnightCarry,
                // Checkout: tepat jam pulang (null = bebas)
                'bisa_checkout_mulai' => $bisaCheckoutMulai,
                'jam_pulang_jadwal'   => $isDinasLuar ? null : $jamPulangJadwal,
                // INFO IZIN/CUTI AKTIF — untuk Flutter menampilkan banner
                'izin_aktif'     => $izinAktif ?? ['ada' => false],
                // INFO HARI LIBUR — untuk Flutter menampilkan banner & disable tombol
                // Prioritas: libur nasional/pesantren (HariLibur) → libur mingguan (jam kerja).
                // Dibebaskan absen harian — kehadiran dinilai dari absensi tiap sesi.
                'wajib_absen_harian' => !$bebasAbsenHarian,
                'hari_libur'     => $bebasAbsenHarian ? [
                    'ada'     => true,
                    'nama'    => 'Tidak wajib absen harian',
                    'sumber'  => 'bebas_absen_harian',
                    'opsional'=> false,
                    'catatan' => 'Kehadiran Anda dicatat dari absensi tiap sesi mengajar.',
                ] : ($hariLiburAktif ? [
                    'ada'     => true,
                    'nama'    => $hariLiburAktif->nama,
                    'sumber'  => $hariLiburAktif->sumber,
                    'opsional'=> false,
                ] : ($liburMingguan ? [
                    'ada'     => true,
                    'nama'    => 'Libur Mingguan',
                    'sumber'  => 'jam_kerja',
                    'opsional'=> false,
                ] : ($liburIndividu ? [
                    'ada'     => true,
                    'nama'    => 'Libur (jadwal Anda)',
                    'sumber'  => 'libur_individu',
                    // Tidak lagi opsional: harinya bukan hari kerja.
                    'opsional'=> false,
                ] : ['ada' => false]))),
            ],
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // CHECK IN
    // ══════════════════════════════════════════════════════════════════════════

    public function checkIn(Request $request): JsonResponse
    {
        $request->validate([
            'latitude'   => 'nullable|numeric',
            'longitude'  => 'nullable|numeric',
            // Radius keyakinan fix GPS dari peramban (coords.accuracy), meter.
            // Dibatasi atas supaya angka ngawur tidak masuk basis data; nullable
            // karena absen lewat WiFi memang tak punya fix GPS.
            'akurasi'    => 'nullable|numeric|min:0|max:100000',
            'wifi_ssid'  => 'nullable|string|max:100',
            'wifi_bssid' => 'nullable|string|max:100',
            'foto'       => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
            'device_date'=> 'nullable|date_format:Y-m-d',
        ]);

        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json([
                'success' => false,
                'message' => 'Data tenaga pendidik tidak ditemukan.',
            ], 404);
        }

        // Dibebaskan absen harian (mis. pembina ekstrakurikuler) → tak ada check-in
        // harian sama sekali; kehadirannya dinilai dari absensi tiap sesi mengajar.
        if (!$tp->wajibAbsenHarian()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak wajib absen harian. Cukup isi absensi & jurnal pada tiap sesi mengajar.',
                'code'    => 'TIDAK_WAJIB_ABSEN_HARIAN',
            ], 422);
        }

        // Gunakan device_date dari Flutter agar konsisten dengan hariIni() — handle timezone WIB.
        // Lalu sesuaikan ke TANGGAL KERJA efektif (shift lintas-hari yang dimulai kemarin).
        $today    = TimezoneHelper::tanggalDariRequest($request->device_date);
        $jamKerja = $tp->jamKerjaAktif();
        $today    = $this->resolveTanggalKerja($tp, $jamKerja, $today, TimezoneHelper::now());

        // Cek sudah check in belum
        $existing = AbsensiHarian::where('tenaga_pendidik_id', $tp->id)
            ->whereDate('tanggal', $today)
            ->first();

        if ($existing && $existing->jam_masuk) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah check in hari ini pukul '
                    . Carbon::parse($existing->jam_masuk)->format('H:i') . '.',
                'data'    => $this->formatAbsensi($existing),
            ], 422);
        }

        $jamSekarang = TimezoneHelper::now();

        // ── Deteksi izin/cuti aktif ──────────────────────────────────────────
        // Priority: dinas_luar → bypass lokasi & window; izin lain → bypass lokasi saja
        $izinAktif   = $this->deteksiIzinAktif($tp->id, $today->toDateString());
        $isDinasLuar = $izinAktif && $izinAktif['status_absensi'] === 'dinas_luar';

        // ── Cek hari libur aktif (kecuali dinas luar) ───────────────────────
        if (!$isDinasLuar && \App\Models\HariLibur::isLibur($today->toDateString())) {
            return response()->json([
                'success' => false,
                'message' => 'Hari ini adalah hari libur. Check in tidak diperlukan.',
                'code'    => 'HARI_LIBUR',
            ], 422);
        }

        // ── Izin / Sakit / Cuti aktif (NON-dinas) → tidak perlu & tidak boleh check in ──
        // Absensi sudah otomatis tercatat saat pengajuan izin disetujui
        // (PengajuanIzinService::generateAbsensi men-set status izin/sakit).
        // Diblokir agar status izin tidak tertimpa menjadi hadir/terlambat.
        // Dinas luar DIKECUALIKAN — wajib tetap check in (di bawah).
        if ($izinAktif && !$isDinasLuar) {
            return response()->json([
                'success' => false,
                'message' => "Anda sedang {$izinAktif['jenis']}. Absensi hari ini sudah "
                    . "tercatat otomatis — tidak perlu check in.",
                'code'    => 'IZIN_AKTIF',
                'data'    => [
                    'jenis'          => $izinAktif['jenis'],
                    'status_absensi' => $izinAktif['status_absensi'],
                ],
            ], 422);
        }

        if ($isDinasLuar) {
            // ── Dinas Luar: bypass lokasi + window, status langsung dinas_luar ─
            $status         = 'dinas_luar';
            $menitTerlambat = 0;
            $validasi = [
                'valid'             => true,
                'tipe_validasi'     => 'valid_dinas_luar',
                'setting_lokasi_id' => null,
                'jarak_meter'       => null,
                'nama_wifi'         => null,
                'bssid_wifi'        => null,
                'pesan'             => "Izin dinas luar aktif: {$izinAktif['jenis']}.",
            ];
            \Log::info('[CHECKIN] Dinas luar aktif — bypass lokasi & window', [
                'tp_id' => $tp->id, 'izin' => $izinAktif['jenis'],
            ]);
        } else {
            // ── Normal flow: lokasi WAJIB untuk CHECK-IN ─────────────────────
            // Kebijakan: check-in harus di dalam area yang diizinkan. Selalu
            // validasi (walau koordinat kosong → ditolak) agar GPS yang ditolak
            // tidak bisa dipakai menembus geofence. Izin (cuti/sakit) & dinas
            // luar sudah dikembalikan valid oleh validasi() (valid_izin/dinas).
            // (Check-out tetap fleksibel — pakai alur alasan pulang di checkOut.)
            $validasi = $this->lokasiService->validasi($tp->id, [
                'latitude'   => $request->latitude,
                'longitude'  => $request->longitude,
                'akurasi'    => $request->akurasi,
                'wifi_ssid'  => $request->wifi_ssid,
                'wifi_bssid' => $request->wifi_bssid,
                'status'     => 'hadir',
                'tanggal'    => $today->toDateString(),
            ]);

            if (!$validasi['valid']) {
                $tanpaKoordinat = $request->latitude === null && $request->wifi_bssid === null;
                return response()->json([
                    'success' => false,
                    'message' => $tanpaKoordinat
                        ? 'Aktifkan izin lokasi (GPS) untuk check-in. Lokasi wajib saat masuk.'
                        : ($validasi['pesan'] ?? 'Lokasi tidak valid untuk check-in.'),
                    'code'    => 'LOKASI_WAJIB_CHECKIN',
                    'data'    => [
                        'tipe_validasi' => $validasi['tipe_validasi'],
                        'jarak_meter'   => $validasi['jarak_meter'],
                    ],
                ], 422);
            }

            // ── Hitung status hadir/terlambat ────────────────────────────────
            $hasil          = AbsensiKalkulasiService::hitungStatus(
                $jamSekarang->format('H:i:s'),
                $today->toDateString(),
                $tp
            );
            $status         = $hasil['status'];
            // Clamp ≥ 0 — cegah menit terlambat negatif (mis. check-in lebih awal).
            $menitTerlambat = max(0, (int) $hasil['menit_terlambat']);
            $jadwal         = $hasil['jadwal'];

            // ── Validasi window check-in ──────────────────────────────────────
            // Aturan:
            //   - Terlalu awal   : > 30 menit SEBELUM jam masuk → TOLAK
            //   - Tepat waktu    : dalam toleransi → hadir
            //   - Terlambat      : melewati toleransi → terlambat (tetap boleh)
            //   - Lewat jam kerja: setelah jam pulang → TOLAK
            if ($jadwal && isset($jadwal['jam_masuk'])) {
                $jamMasukJadwal   = Carbon::parse(
                    $today->toDateString() . ' ' . $jadwal['jam_masuk']
                )->setTimezone(TimezoneHelper::TZ);
                $batasAwalCheckin = $jamMasukJadwal->copy()->subMinutes(30);

                // Terlalu awal
                if ($jamSekarang->lt($batasAwalCheckin)) {
                    $menitLagi = (int) $jamSekarang->diffInMinutes($batasAwalCheckin);
                    return response()->json([
                        'success'            => false,
                        'message'            => 'Check in terlalu awal. Bisa check in mulai '
                            . $batasAwalCheckin->format('H:i')
                            . ' (' . $menitLagi . ' menit lagi).',
                        'code'               => 'TOO_EARLY_CHECKIN',
                        'bisa_checkin_mulai' => $batasAwalCheckin->format('H:i'),
                        'jam_masuk_jadwal'   => $jamMasukJadwal->format('H:i'),
                        'toleransi_menit'    => $jadwal['toleransi'] ?? 15,
                        'sisa_menit'         => $menitLagi,
                    ], 422);
                }

                // Sudah lewat jam pulang
                if (isset($jadwal['jam_pulang'])) {
                    $jamPulangJadwal = Carbon::parse(
                        $today->toDateString() . ' ' . $jadwal['jam_pulang']
                    )->setTimezone(TimezoneHelper::TZ);

                    // Shift LINTAS-HARI (mis. asrama 15:15 → 07:00): jam pulang jatuh
                    // di hari berikutnya. Tanpa +1 hari, check-in sore (15:15) dianggap
                    // "sudah lewat jam pulang 07:00" → ditolak keliru. Selaras dgn
                    // AbsensiWindowService::statusAbsen yang juga addDay() saat lintas-hari.
                    if ($jadwal['lintas_hari'] ?? false) {
                        $jamPulangJadwal->addDay();
                    }

                    if ($jamSekarang->gt($jamPulangJadwal)) {
                        return response()->json([
                            'success'           => false,
                            'message'           => 'Jam kerja telah berakhir pukul '
                                . $jamPulangJadwal->format('H:i')
                                . '. Check in tidak dapat dilakukan. Hubungi admin untuk koreksi.',
                            'code'              => 'TOO_LATE_CHECKIN',
                            'jam_pulang_jadwal' => $jamPulangJadwal->format('H:i'),
                        ], 422);
                    }
                }

                \Log::info('[CHECKIN] jam='.$jamSekarang->format('H:i')
                    .' jadwal='.$jamMasukJadwal->format('H:i')
                    .' batasAwal='.$batasAwalCheckin->format('H:i')
                    .' toleransi='.($jadwal['toleransi'] ?? 15).'mnt'
                    .' status='.$status);
            }
        }

        // Upload foto selfie jika ada
        $fotoPath = null;
        if ($request->hasFile('foto') && $request->file('foto')->isValid()) {
            $fotoPath = $request->file('foto')
                ->store("foto-absensi/{$tp->id}", 'public');
        }

        // Simpan ke absensi_harian
        $absensi = AbsensiHarian::updateOrCreate(
            [
                'tenaga_pendidik_id' => $tp->id,
                'tanggal'            => $today->toDateString(),
            ],
            [
                'jam_masuk'          => $jamSekarang->format('H:i:s'),
                'foto_masuk'         => $fotoPath,
                'lat_masuk'          => $request->latitude,
                'lng_masuk'          => $request->longitude,
                'akurasi_masuk'      => $request->akurasi,
                'status'             => $status,
                'menit_terlambat'    => $menitTerlambat,
                'validasi_lokasi'    => $validasi['tipe_validasi'] ?? 'tidak_diperiksa',
                'nama_wifi'          => $validasi['nama_wifi']         ?? null,
                'bssid_wifi'         => $validasi['bssid_wifi']        ?? null,
                'jarak_meter'        => $validasi['jarak_meter']       ?? null,
                'setting_lokasi_id'  => $validasi['setting_lokasi_id'] ?? null,
            ]
        );

        $labelTerlambat = AbsensiKalkulasiService::labelTerlambat($menitTerlambat);
        $pesan = $status === 'terlambat'
            ? "Check in berhasil. Terlambat {$labelTerlambat}."
            : 'Check in berhasil. Tepat waktu! Jam masuk: '.$jamSekarang->format('H:i').'.';

        return response()->json([
            'success' => true,
            'message' => $pesan,
            'data'    => $this->formatAbsensi($absensi->fresh()),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // CHECK OUT
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Resolusi record absensi yang relevan untuk check-out / status:
     *  - record HARI INI (apa pun shift-nya), ATAU
     *  - bila tak ada record hari ini → record KEMARIN yang masih terbuka (sudah masuk,
     *    belum pulang) DAN shift kemarin bersifat lintas hari (overnight) → dipakai untuk
     *    check-out pagi berikutnya.
     *
     * @return array{0: ?AbsensiHarian, 1: Carbon, 2: bool}  [record, tanggalShift, overnightCarry]
     */
    /** "2 jam 15 menit" / "45 menit" — dipakai pesan & keterangan check out. */
    private function formatDurasi(int $menit): string
    {
        $j = intdiv($menit, 60);
        $m = $menit % 60;

        return $j > 0 ? "{$j} jam {$m} menit" : "{$m} menit";
    }

    private function resolveAbsensiAktif($tp, Carbon $today, ?SettingJamKerja $jamKerja): array
    {
        $today = $today->copy()->startOfDay();

        $rec = AbsensiHarian::where('tenaga_pendidik_id', $tp->id)
            ->whereDate('tanggal', $today)->first();

        // Record hari ini dipakai HANYA bila benar-benar sudah check-in. Baris
        // tanpa jam_masuk (mis. auto-alfa atau izin yang dimaterialisasi) bukan
        // shift berjalan; bila dipakai, guru shift malam yang belum check out
        // akan ditolak "belum check in" dan kehilangan jalan pulang.
        if ($rec && $rec->jam_masuk) return [$rec, $today, false];

        // Tidak ada shift berjalan hari ini → cek shift lintas-hari kemarin.
        // Sengaja TIDAK menyaring jam_pulang: record yang sudah ditutup pun
        // dikembalikan, supaya percobaan check out kedua dijawab "sudah check
        // out pukul sekian" — bukan "belum check in" yang membingungkan.
        $yesterday = $today->copy()->subDay();
        $yRec = AbsensiHarian::where('tenaga_pendidik_id', $tp->id)
            ->whereDate('tanggal', $yesterday)
            ->whereNotNull('jam_masuk')->first();

        if ($yRec && $jamKerja) {
            $yJadwal = $jamKerja->getJamUntukHari(TimezoneHelper::namaHariDB($yesterday));
            if ($yJadwal && ($yJadwal['lintas_hari'] ?? false)) {
                return [$yRec, $yesterday, true]; // shift malam (berjalan atau baru ditutup)
            }
        }

        // Tidak ada shift malam yang terbuka → kembalikan record hari ini apa
        // adanya (bisa null, atau baris alfa/izin) agar pesan errornya tetap tepat.
        return [$rec, $today, false];
    }

    /**
     * Tanggal kerja efektif (mendukung shift lintas hari).
     * Jika BELUM ada record hari ini, shift KEMARIN bersifat lintas-hari & masih
     * berjalan (now di antara [jam_masuk−30m kemarin, jam_pulang+1hari]), DAN shift
     * hari ini belum buka window → tanggal kerja = KEMARIN (mis. dini hari 01:17 saat
     * shift 15:15→07:00 yang dimulai kemarin masih berlangsung).
     */
    private function resolveTanggalKerja($tp, ?SettingJamKerja $jamKerja, Carbon $today, Carbon $now): Carbon
    {
        // Delegasi ke sumber tunggal (dipakai bersama Beranda) agar tak drift.
        return \App\Services\AbsensiWindowService::resolveTanggalKerja($tp, $jamKerja, $today, $now);
    }

    public function checkOut(Request $request): JsonResponse
    {
        $request->validate([
            'latitude'      => 'nullable|numeric',
            'longitude'     => 'nullable|numeric',
            'akurasi'       => 'nullable|numeric|min:0|max:100000',
            'wifi_ssid'     => 'nullable|string|max:100',
            'wifi_bssid'    => 'nullable|string|max:100',
            'foto'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
            'device_date'   => 'nullable|date_format:Y-m-d',
            'alasan_pulang' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json([
                'success' => false,
                'message' => 'Data tenaga pendidik tidak ditemukan.',
            ], 404);
        }

        $today    = TimezoneHelper::tanggalDariRequest($request->device_date);
        $jamKerja = $tp->jamKerjaAktif();

        // ── Izin/Sakit/Cuti aktif (NON-dinas) → tidak perlu check out ──────────
        // Absensi sudah final (status izin). Dinas luar dikecualikan (wajib check out).
        $izinCO = $this->deteksiIzinAktif($tp->id, $today->toDateString());
        if ($izinCO && $izinCO['status_absensi'] !== 'dinas_luar') {
            return response()->json([
                'success' => false,
                'message' => "Anda sedang {$izinCO['jenis']}. Absensi sudah tercatat otomatis "
                    . "— tidak perlu check out.",
                'code'    => 'IZIN_AKTIF',
            ], 422);
        }

        // Record hari ini, ATAU shift lintas-hari kemarin yang masih terbuka (overnight).
        // $shiftDate = tanggal mulai shift (dipakai untuk validasi jam pulang & durasi).
        [$absensi, $shiftDate, $overnightCarry] = $this->resolveAbsensiAktif($tp, $today, $jamKerja);

        // Wajib sudah check in
        if (!$absensi || !$absensi->jam_masuk) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum melakukan check in hari ini.',
                'code'    => 'NOT_CHECKED_IN',
            ], 422);
        }

        // Cegah double check out
        if ($absensi->jam_pulang) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah check out pukul '
                    . Carbon::parse($absensi->jam_pulang)->format('H:i') . '.',
                'code'    => 'ALREADY_CHECKED_OUT',
                'data'    => $this->formatAbsensi($absensi),
            ], 422);
        }

        // ── Validasi waktu checkout (berbasis tanggal shift, bukan tanggal kalender) ──
        $jamSekarang = TimezoneHelper::now();

        // Resolusi jam pulang — multi-layer robust fallback
        $jamPulangStr = null;
        $isLintas     = false;
        $toleransiMenit = 0; // toleransi menit setelah jam pulang (boleh checkout)

        if ($jamKerja) {
            // Layer 1: jadwal per hari berdasarkan tanggal MULAI shift
            $namaHari = TimezoneHelper::namaHariDB($shiftDate);
            $jadwal   = $jamKerja->getJamUntukHari($namaHari);

            if ($jadwal && isset($jadwal['jam_pulang'])) {
                $jamPulangStr   = $jadwal['jam_pulang'];
                $isLintas       = $jadwal['lintas_hari'] ?? false;
                $toleransiMenit = $jadwal['toleransi']   ?? 15;
            }

            // Layer 2: jam global dari model (jika per-hari kosong)
            if (!$jamPulangStr && $jamKerja->jam_pulang) {
                $jamPulangStr   = $jamKerja->jam_pulang;
                $toleransiMenit = $jamKerja->toleransi_terlambat ?? 15;
            }

            // Layer 3: dari AbsensiKalkulasiService sebagai terakhir
            if (!$jamPulangStr) {
                $hasilKalkulasi = AbsensiKalkulasiService::hitungStatus(
                    $jamSekarang->format('H:i:s'),
                    $shiftDate->toDateString(),
                    $tp
                );
                if (isset($hasilKalkulasi['jadwal']['jam_pulang'])) {
                    $jamPulangStr = $hasilKalkulasi['jadwal']['jam_pulang'];
                }
            }
        }

        \Log::info('[CHECKOUT] namaHari='.TimezoneHelper::namaHariDB($today)
            .' jamPulangStr='.$jamPulangStr
            .' jam='.$jamSekarang->format('H:i')
            .' gunakan_per_hari='.($jamKerja?->gunakan_jadwal_per_hari ? 'true':'false'));

        // Validasi: checkout hanya boleh saat atau setelah jam pulang
        $jadwalPulangDt = null;   // dipakai lagi saat mencatat keterlambatan pulang
        if ($jamPulangStr) {
            $jamPulangJadwal = Carbon::parse(
                $shiftDate->toDateString() . ' ' . $jamPulangStr
            )->setTimezone(TimezoneHelper::TZ);

            if ($isLintas) $jamPulangJadwal->addDay();
            $jadwalPulangDt = $jamPulangJadwal->copy();

            // Checkout boleh dilakukan tepat pada jam pulang (tidak ada toleransi sebelum jam pulang)
            if ($jamSekarang->lt($jamPulangJadwal)) {
                $selisihMenit = (int) $jamSekarang->diffInMinutes($jamPulangJadwal);
                $j = (int) floor($selisihMenit / 60);
                $m = $selisihMenit % 60;
                $pesanWaktu = $j > 0 ? "{$j} jam {$m} menit" : "{$selisihMenit} menit";

                return response()->json([
                    'success'             => false,
                    'message'             => 'Belum saatnya check out. Jam pulang '
                        . $jamPulangJadwal->format('H:i')
                        . '. Sisa ' . $pesanWaktu . ' lagi.',
                    'code'                => 'TOO_EARLY',
                    'jam_pulang_jadwal'   => $jamPulangJadwal->format('H:i'),
                    'bisa_checkout_mulai' => $jamPulangJadwal->format('H:i'),
                    'sisa_menit'          => $selisihMenit,
                ], 422);
            }
        } else {
            // Tidak ada setting jam kerja — log dan izinkan checkout
            \Log::warning('[CHECKOUT] Tidak ada setting jam kerja aktif, checkout diizinkan.');
        }

        // ── Validasi lokasi CHECK-OUT (longgar, dengan penanda + alasan wajib) ──
        // Antisipasi lupa/di-luar-lokasi saat pulang. Check-IN tetap ketat; check-out
        // boleh di luar lokasi TAPI wajib alasan & ditandai agar auditable.
        $isDinasLuarCheckout = $izinCO && $izinCO['status_absensi'] === 'dinas_luar';
        $pulangLuarLokasi = false;
        $jarakPulang      = null;
        $alasanPulang     = null;

        $adaLokasiData = $request->latitude !== null || $request->longitude !== null
            || $request->wifi_ssid !== null || $request->wifi_bssid !== null;

        if (!$isDinasLuarCheckout && $adaLokasiData) {
            $valPulang = $this->lokasiService->validasi($tp->id, [
                'latitude'   => $request->latitude,
                'longitude'  => $request->longitude,
                'akurasi'    => $request->akurasi,
                'wifi_ssid'  => $request->wifi_ssid,
                'wifi_bssid' => $request->wifi_bssid,
                'status'     => 'hadir',
                'tanggal'    => $shiftDate->toDateString(),
            ]);

            // Fix GPS yang terlalu kasar BUKAN bukti guru di luar area — buktinya
            // cuma tidak bisa bicara. Menandai 'pulang_luar_lokasi' di sini akan
            // menuduh guru yang HP-nya rusak setelannya, dan menuntut dia menulis
            // alasan pulang atas tuduhan yang tak terbukti. Jadi: rekam saja
            // akurasinya (kolom akurasi_pulang) dan jangan simpulkan apa pun.
            if (($valPulang['tipe_validasi'] ?? null) === 'akurasi_rendah') {
                $valPulang = null;
            }

            if ($valPulang !== null && !($valPulang['valid'] ?? false)) {
                $izinkanLuar = \App\Models\SettingLokasiAbsensi::aktif()
                    ->where('izinkan_checkout_luar_lokasi', true)->exists();

                if (!$izinkanLuar) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Check out harus dilakukan di lokasi. ' . ($valPulang['pesan'] ?? ''),
                        'code'    => 'HARUS_DI_LOKASI',
                        'data'    => ['jarak_meter' => $valPulang['jarak_meter'] ?? null],
                    ], 422);
                }

                $alasanPulang = trim((string) $request->alasan_pulang);
                if ($alasanPulang === '') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Anda di luar lokasi pesantren. Wajib mengisi alasan untuk check out.',
                        'code'    => 'BUTUH_ALASAN_PULANG',
                        'data'    => ['jarak_meter' => $valPulang['jarak_meter'] ?? null],
                    ], 422);
                }

                $pulangLuarLokasi = true;
                $jarakPulang      = $valPulang['jarak_meter'] ?? null;
            }
        }

        // Upload foto pulang
        $fotoPulangPath = null;
        if ($request->hasFile('foto') && $request->file('foto')->isValid()) {
            $fotoPulangPath = $request->file('foto')
                ->store("foto-absensi/{$tp->id}", 'public');
        }

        $jamPulang = TimezoneHelper::now(); // WIB, bukan UTC

        // Pulang jauh setelah jadwal (mis. guru asrama baru sempat check out
        // beberapa jam setelah 07:00) tetap dicatat apa adanya, TAPI diberi
        // keterangan agar riwayat tidak terbaca seolah ia bekerja selama itu.
        $telatPulangMenit = $jadwalPulangDt && $jamPulang->gt($jadwalPulangDt)
            ? (int) $jadwalPulangDt->diffInMinutes($jamPulang)
            : 0;

        $ubah = [
            'jam_pulang'         => $jamPulang->format('H:i:s'),
            'foto_pulang'        => $fotoPulangPath,
            'lat_pulang'         => $request->latitude,
            'lng_pulang'         => $request->longitude,
            'akurasi_pulang'     => $request->akurasi,
            'pulang_luar_lokasi' => $pulangLuarLokasi,
            'alasan_pulang'      => $pulangLuarLokasi ? $alasanPulang : null,
            'jarak_pulang_meter' => $jarakPulang,
        ];

        // Ambang 30 menit: molor sebentar saat serah terima itu wajar, tidak
        // perlu dicatat. Yang perlu terlihat admin adalah selisih yang mencolok.
        if ($telatPulangMenit > 30) {
            $ubah['keterangan'] = trim(($absensi->keterangan ? $absensi->keterangan . ' | ' : '')
                . 'Check out ' . $this->formatDurasi($telatPulangMenit)
                . ' setelah jadwal pulang (' . $jadwalPulangDt->format('H:i') . ').');
        }

        $absensi->update($ubah);

        // Durasi = rentang check-in → check-out. Bila pulangnya jauh lewat jadwal,
        // sebutkan juga durasi sesuai jadwal supaya angkanya tidak menyesatkan.
        $masuk      = Carbon::parse($shiftDate->toDateString() . ' ' . $absensi->jam_masuk, TimezoneHelper::TZ);
        $totalMenit = (int) $masuk->diffInMinutes($jamPulang);

        $pesan = 'Check out berhasil. Durasi kerja: ' . $this->formatDurasi($totalMenit) . '.';
        if ($telatPulangMenit > 30) {
            $sesuaiJadwal = (int) $masuk->diffInMinutes($jadwalPulangDt);
            $pesan = 'Check out tercatat pukul ' . $jamPulang->format('H:i')
                . ' — ' . $this->formatDurasi($telatPulangMenit) . ' setelah jadwal pulang '
                . $jadwalPulangDt->format('H:i') . '. Durasi sesuai jadwal: '
                . $this->formatDurasi($sesuaiJadwal) . '.';
        }

        return response()->json([
            'success'            => true,
            'message'            => $pesan,
            'telat_pulang_menit' => $telatPulangMenit,
            'data'               => $this->formatAbsensi($absensi->fresh()),
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // RIWAYAT & REKAP
    // ══════════════════════════════════════════════════════════════════════════

    public function riwayat(Request $request): JsonResponse
    {
        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Tidak ditemukan.'], 404);
        }

        $bulan = (int) ($request->bulan ?? Carbon::now()->month);
        $tahun = (int) ($request->tahun ?? Carbon::now()->year);
        $limit = min((int) ($request->limit ?? 31), 60);

        $list = AbsensiHarian::where('tenaga_pendidik_id', $tp->id)
            ->whereMonth('tanggal', $bulan)
            ->whereYear('tanggal', $tahun)
            ->orderByDesc('tanggal')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $list->map(fn($a) => $this->formatAbsensi($a))->values(),
        ]);
    }

    public function rekap(Request $request, int $bulan, int $tahun): JsonResponse
    {
        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Tidak ditemukan.'], 404);
        }

        $mulai   = Carbon::create($tahun, $bulan, 1)->startOfMonth()->setTimezone(TimezoneHelper::TZ);
        $selesai = $mulai->copy()->endOfMonth();

        $list = AbsensiHarian::where('tenaga_pendidik_id', $tp->id)
            ->whereMonth('tanggal', $bulan)
            ->whereYear('tanggal', $tahun)
            ->orderBy('tanggal')
            ->get();

        // Hitung hari kerja efektif (kurangi hari libur nasional/pesantren)
        $hariLiburCount = \App\Models\HariLibur::aktif()
            ->where('tanggal', '<=', $selesai)
            ->where(fn($q) => $q->whereNull('tanggal_selesai')
                ->orWhere('tanggal_selesai', '>=', $mulai))
            ->count();
        // Estimasi hari kerja: total hari - weekend - hari libur
        $totalHariKerja = max(0, $mulai->diffInWeekdays($selesai) + 1 - $hariLiburCount);

        $hadir          = $list->whereIn('status', ['hadir', 'terlambat', 'dinas_luar'])->count();
        $terlambat      = $list->where('status', 'terlambat')->count();
        $izin           = $list->whereIn('status', ['izin', 'izin_sakit'])->count();
        $sakit          = $list->where('status', 'sakit')->count();
        $alfa           = $list->where('status', 'alfa')->count();
        $dinasLuar      = $list->where('status', 'dinas_luar')->count();
        $totalMenitTerlambat = (int) $list->sum('menit_terlambat');

        // Persen kehadiran
        $persenHadir = $totalHariKerja > 0
            ? round($hadir / $totalHariKerja * 100, 1)
            : 0;

        // Total keterlambatan
        $jamTerlambat   = (int) floor($totalMenitTerlambat / 60);
        $menitSisa      = $totalMenitTerlambat % 60;
        $labelTerlambat = $jamTerlambat > 0
            ? "{$jamTerlambat} jam {$menitSisa} menit"
            : "{$totalMenitTerlambat} menit";

        // Dampak pada kinerja (estimasi skor absensi)
        // Basis: hadir=100, terlambat=75, izin=60, sakit=70, alfa=0
        $nilaiTotal = ($hadir    * 100)
                    + ($terlambat * 75)
                    + ($izin      * 60)
                    + ($sakit     * 70)
                    + ($dinasLuar * 100)
                    + ($alfa      * 0);
        $skorAbsensi = $totalHariKerja > 0
            ? min(100, round($nilaiTotal / ($totalHariKerja * 100) * 100, 1))
            : 100;

        return response()->json([
            'success' => true,
            'data'    => [
                'bulan'                  => $bulan,
                'tahun'                  => $tahun,
                'total_hari_kerja'       => $totalHariKerja,
                'total_hadir'            => $hadir,
                'total_terlambat'        => $terlambat,
                'total_izin'             => $izin,
                'total_sakit'            => $sakit,
                'total_alfa'             => $alfa,
                'total_dinas_luar'       => $dinasLuar,
                'total_menit_terlambat'  => $totalMenitTerlambat,
                'label_terlambat'        => $labelTerlambat,
                'persen_hadir'           => $persenHadir,
                'skor_absensi'           => $skorAbsensi,
                // Detail per hari (untuk chart riwayat)
                'detail_harian'          => $list->map(fn($a) => [
                    'tanggal'          => $a->tanggal?->toDateString(),
                    'status'           => $a->status,
                    'jam_masuk'        => $a->jam_masuk,
                    'jam_pulang'       => $a->jam_pulang,
                    'menit_terlambat'  => $a->menit_terlambat ?? 0,
                ])->values(),
            ],
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // ABSENSI MENGAJAR — stub (next phase)
    // ══════════════════════════════════════════════════════════════════════════

    // ══════════════════════════════════════════════════════════════════════════
    // ABSENSI MENGAJAR
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * GET /absensi/mengajar/hari-ini
     * Jadwal mengajar hari ini + status absen masing-masing.
     */
    public function jadwalMengajarHariIni(Request $request): JsonResponse
    {
        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Data tenaga pendidik tidak ditemukan.'], 404);
        }

        $today    = TimezoneHelper::tanggalDariRequest($request->device_date);
        $namaHari = TimezoneHelper::namaHariDB($today);
        $sekarang = TimezoneHelper::now();

        // ── 1. Cek konteks hari ini ───────────────────────────────────────────
        // A. Hari libur aktif?
        $hariLibur = \App\Models\HariLibur::where('is_aktif', true)
            ->whereNull('dibatalkan_pada')
            ->where('tanggal', '<=', $today->toDateString())
            ->where(fn($q) =>
                $q->whereNull('tanggal_selesai')
                  ->orWhere('tanggal_selesai', '>=', $today->toDateString())
            )
            ->first();
        $isHariLibur = $hariLibur !== null;

        // A2. Libur PEMBELAJARAN (kegiatan) — hanya sebagian sesi, jadi dipetakan
        // per jadwal. Guru tetap masuk kerja; yang diliburkan pembelajarannya.
        $liburPbm = app(\App\Services\LiburMengajarService::class)
            ->petaPembelajaran($today->toDateString());

        // B. Izin disetujui hari ini — SEMUA, lalu dicocokkan PER SESI.
        // Izin berbasis jam (sementara / datang terlambat) tidak boleh dibaca
        // sebagai izin sehari penuh: sesi di luar jam izin tetap kewajiban guru,
        // jadi tombol absennya harus tetap muncul dan sesinya tidak ditawarkan
        // ke inval. Pencocokan jam ada di PengajuanIzin::mencakupSesi().
        $izinHariIni = \App\Models\PengajuanIzin::where('tenaga_pendidik_id', $tp->id)
            ->where('status', 'disetujui')
            ->where('tanggal_mulai', '<=', $today->toDateString())
            ->where('tanggal_selesai', '>=', $today->toDateString())
            ->with('jenisPengajuan')
            ->get();
        $izinSesi = fn (?string $jm, ?string $js) => $izinHariIni
            ->first(fn ($i) => $i->mencakupSesi($jm, $js));
        // Ada izin hari ini (jam apa pun) — hanya untuk memutuskan apakah daftar
        // tahfidz/tahsin perlu ditampilkan di halaman ini.
        $adaIzinHariIni = $izinHariIni->isNotEmpty();

        // ── 2. Ambil jadwal hari ini ─────────────────────────────────────────
        $jadwalList = \App\Models\JadwalMengajar::with(['mataPelajaran', 'tahunAjaran', 'ujianSesi.ujian:id,nama', 'ujianSesi.kelas:id,nama'])
            ->where('tenaga_pendidik_id', $tp->id)
            ->where('hari', $namaHari)
            ->where('is_aktif', true)
            ->whereHas('tahunAjaran', fn($q) => $q->where('is_aktif', true))
            ->berlakuPada($today->toDateString())
            ->berlakuPada($today->toDateString())
            // Tahfidz & Tahsin punya alur sendiri (halaman terpisah) — kecualikan di sini.
            ->whereHas('mataPelajaran', fn($q) => $q->where('tipe', 'reguler')->orWhereNull('tipe'))
            ->orderBy('jam_mulai')
            ->get();

        // ── 3. Auto-mark otomatis per jadwal yang sudah melewati jam selesai ─
        // Prioritas:
        //   a) Hari libur  → 'libur', jp_full (gaji tetap)
        //   b) Izin guru   → 'izin', jp_full (gaji tetap, asumsikan konfirmasi tugas)
        //   c) Tanpa alasan → 'tidak_terlaksana', jp=0 (tidak ada gaji JP)
        foreach ($jadwalList as $jdwl) {
            $jamSelesaiC = Carbon::parse(
                $today->toDateString().' '.$jdwl->jam_selesai, TimezoneHelper::TZ
            );

            // Sesi yang diliburkan kegiatan sudah/akan dicatat LiburMengajarService
            // (saat kegiatan dibuat, atau oleh command harian) — jangan ditulis di sini.
            if (isset($liburPbm[$jdwl->id])) continue;

            if ($isHariLibur) {
                // Hari libur: SEMUA jadwal langsung di-mark 'libur' (tidak perlu tunggu jam selesai)
                \App\Models\AbsensiMengajar::firstOrCreate(
                    [
                        'jadwal_mengajar_id' => $jdwl->id,
                        'tenaga_pendidik_id' => $tp->id,
                        'tanggal'            => $today->toDateString(),
                    ],
                    [
                        'jp_terlaksana'  => $jdwl->jumlah_jp, // JP tetap diberikan saat libur
                        'status'         => 'libur',
                        'sudah_buka_jurnal' => false,
                        'keterangan'     => 'Libur '.ucfirst($hariLibur->sumber ?: $hariLibur->tipe ?: 'pesantren').': '.($hariLibur->nama ?? 'Libur'),
                    ]
                );
            }
        }

        // Sesi yang lewat batas (jam selesai + tenggang) dicatat lewat aturan tunggal
        // SesiMengajarService — jalur yang sama dengan scheduler, sehingga hasilnya
        // tidak bergantung pada apakah guru kebetulan membuka halaman ini.
        if (!$isHariLibur) {
            app(\App\Services\SesiMengajarService::class)
                ->tandaiLewatBatas($today->toDateString(), $tp->id, $sekarang);
        }

        // ── 4. Load absensi setelah auto-mark ────────────────────────────────
        $absensiAda = \App\Models\AbsensiMengajar::whereDate('tanggal', $today)
            ->where('tenaga_pendidik_id', $tp->id)
            ->with('digantikanOleh.user:id,name')
            ->get()
            ->keyBy('jadwal_mengajar_id');

        $sudahAbsenIds = $absensiAda->keys()->toArray();

        // ── 5. Map jadwal → response ──────────────────────────────────────────
        $data = $jadwalList->map(function ($jadwal)
            use ($absensiAda, $today, $sekarang, $jadwalList, $sudahAbsenIds,
                 $isHariLibur, $hariLibur, $izinSesi, $liburPbm)
        {
            $absensi  = $absensiAda->get($jadwal->id);
            $durMenit = $jadwal->jumlah_jp * 45;

            // Izin yang mencakup JAM sesi ini (bukan sekadar tanggalnya).
            $izinAktif   = $izinSesi((string) $jadwal->jam_mulai, (string) $jadwal->jam_selesai);
            $isIzinGuru  = $izinAktif !== null;
            // Dinas luar = guru sedang di luar/bertugas. Sejak 23 Sep 2026 ia tetap
            // boleh mengambil alih sesinya sendiri; penandanya hanya mengubah teks.
            $isDinasLuar = $isIzinGuru && $izinAktif->getStatusAbsensi() === 'dinas_luar';

            // Libur sesi ini = libur sehari penuh ATAU pembelajarannya diganti kegiatan.
            // Semua gerbang aksi di bawah memakai ini, bukan $isHariLibur, supaya
            // kelas yang diliburkan kegiatan tidak bisa diabsen seperti biasa.
            $lpSesi      = $liburPbm[$jadwal->id] ?? null;
            $isLiburSesi = $isHariLibur || $lpSesi !== null;

            $jamMulai   = Carbon::parse($today->toDateString().' '.$jadwal->jam_mulai, TimezoneHelper::TZ);
            $jamSelesai = Carbon::parse($today->toDateString().' '.$jadwal->jam_selesai, TimezoneHelper::TZ);

            // Jendela absen: 15 menit sebelum mulai s/d jam_selesai + tenggang jurnal.
            // Batas atas HARUS sama dengan cutoff JP, kalau tidak tombol absen sudah
            // hilang padahal guru masih berhak JP penuh.
            $dalamWindow = $sekarang->between(
                $jamMulai->copy()->subMinutes(15),
                \App\Services\KebijakanMengajar::batasAbsen($jamSelesai)
            );

            $jadwalLebihAwal = $jadwalList->filter(fn($j) => $j->jam_mulai < $jadwal->jam_mulai);
            $semuaLebihAwalSudahAbsen = $jadwalLebihAwal->every(
                fn($j) => in_array($j->id, $sudahAbsenIds)
            );

            // boleh_absen: hanya untuk kondisi normal (bukan libur, bukan izin)
            $bolehAbsen = !$isLiburSesi && !$isIzinGuru
                && $dalamWindow && $semuaLebihAwalSudahAbsen && $absensi === null;

            // boleh_konfirmasi_izin: saat guru punya izin resmi & jadwal belum dikonfirmasi
            // (berlaku selama jam mengajar belum selesai, atau sudah selesai tapi record masih izin-auto)
            $bolehKonfirmasiIzin = $isIzinGuru && $absensi === null
                && $semuaLebihAwalSudahAbsen && !$isLiburSesi;

            // Sesi BELUM benar-benar diajar (belum ada absen, atau baru tanda izin,
            // atau pengganti ditunjuk tapi belum mengajar) → masih boleh diatur.
            $sesiBelumDiajar = $absensi === null
                || $absensi->status === 'izin'
                || ($absensi->status === 'pengganti'
                    && (int) $absensi->jp_terlaksana === 0
                    && is_null($absensi->jam_selesai_aktual));

            // Saat izin (jenis apa pun, TERMASUK dinas luar): boleh tunjuk/ganti pengganti
            // agar kelas tak kosong — selama sesi belum benar-benar diajar.
            $bolehTunjukPengganti = $isIzinGuru && !$isLiburSesi && $sesiBelumDiajar;

            // Override "ajar sendiri" meski izin — berlaku untuk SEMUA jenis izin,
            // termasuk dinas luar (keputusan 23 Sep 2026: dinas kerap selesai sebelum
            // jam mengajar, dan tanpa ini JP-nya hangus percuma — 14 sesi / 28 JP).
            // Penjaganya tetap: dalam jam pelajaran & sesi belum benar-benar diajar,
            // ditambah foto + jurnal + absensi santri seperti absen biasa.
            $bolehOverrideIzin = $isIzinGuru && !$isLiburSesi
                && $dalamWindow && $sesiBelumDiajar;

            // Pesan blokir untuk kondisi normal
            $pesanBlokir = null;
            if (!$isLiburSesi && !$isIzinGuru && $absensi === null && !$bolehAbsen) {
                if (!$semuaLebihAwalSudahAbsen) {
                    $belum = $jadwalLebihAwal->filter(fn($j) => !in_array($j->id, $sudahAbsenIds))->first();
                    $pesanBlokir = 'Selesaikan absensi '.($belum?->mataPelajaran?->nama ?? 'jadwal sebelumnya')
                        .' ('.$belum?->jam_mulai.') terlebih dahulu.';
                } elseif (!$dalamWindow) {
                    $pesanBlokir = $sekarang->lt($jamMulai->copy()->subMinutes(15))
                        ? 'Belum waktunya. Absen mulai pukul '.$jamMulai->copy()->subMinutes(15)->format('H:i').'.'
                        : 'Batas absen sudah lewat (pukul '
                            .\App\Services\KebijakanMengajar::batasAbsen($jamSelesai)->format('H:i').').';
                }
            }

            return [
                'jadwal_id'      => $jadwal->id,
                'mata_pelajaran' => $jadwal->mataPelajaran?->nama ?? '—',
                'tipe'           => $jadwal->mataPelajaran?->tipe ?? 'reguler', // reguler|tahfidz|tahsin
                'kelas'          => $jadwal->kelas,
                'ruangan'        => $jadwal->ruangan ?? '—',
                'jam_mulai'      => $jadwal->jam_mulai,
                'jam_selesai'    => $jadwal->jam_selesai,
                // Batas akhir absen agar JP tetap penuh (jam_selesai + tenggang).
                'batas_absen'    => \App\Services\KebijakanMengajar::batasAbsen($jamSelesai)->format('H:i'),
                'jumlah_jp'      => $jadwal->jumlah_jp,
                'durasi_menit'   => $durMenit,

                // ── Flags konteks hari ini ───────────────────────────────────
                'is_hari_libur'  => $isLiburSesi,
                'nama_libur'     => $isHariLibur
                    ? ($hariLibur->nama ?? 'Hari Libur')
                    : $lpSesi?->nama,
                // Pembelajaran diganti kegiatan: guru tetap masuk, sesinya tidak diabsen.
                'libur_kegiatan' => $lpSesi !== null,

                // ── Sesi UJIAN (tugas jaga, bukan mengajar) ──────────────────
                'is_ujian'       => $jadwal->ujian_sesi_id !== null,
                'nama_ujian'     => $jadwal->ujianSesi?->ujian?->nama,
                'ruangan_ujian'  => $jadwal->ujianSesi?->ruangan,
                'is_izin_guru'   => $isIzinGuru,
                'info_izin'      => $isIzinGuru ? ($izinAktif->jenisPengajuan?->nama ?? 'Izin') : null,

                // ── Aksi yang diizinkan ──────────────────────────────────────
                'boleh_absen'          => $bolehAbsen,
                'boleh_konfirmasi_izin'=> $bolehKonfirmasiIzin,
                'boleh_tunjuk_pengganti'=> $bolehTunjukPengganti,
                'boleh_override_izin'  => $bolehOverrideIzin,
                'is_dinas_luar'        => $isDinasLuar,
                'pesan_blokir'         => $pesanBlokir,

                // ── Status absensi ────────────────────────────────────────────
                'sudah_absen'       => $absensi !== null,
                'absensi_id'        => $absensi?->id,
                'status'            => $absensi?->status,
                'jp_terlaksana'     => $absensi?->jp_terlaksana,
                'jam_mulai_aktual'  => $absensi?->jam_mulai_aktual
                    ? Carbon::parse($absensi->jam_mulai_aktual)->format('H:i') : null,
                'materi'            => $absensi?->materi,
                'keterangan'        => $absensi?->keterangan,
                'foto_url'          => $absensi?->foto_mengajar
                    ? asset('storage/'.$absensi->foto_mengajar) : null,
                'sudah_buka_jurnal' => $absensi?->sudah_buka_jurnal ?? false,

                // ── Info pengganti (saat guru asli menunjuk) ─────────────────
                'digantikan_oleh' => $absensi?->digantikan_oleh,
                'pengganti_nama'  => $absensi?->digantikanOleh?->user?->name,
            ];
        });

        // Saat izin, sesi TAHFIDZ & TAHSIN ikut ditampilkan — HANYA untuk menunjuk
        // pengganti. Absen, konfirmasi izin, dan "ajar sendiri" tetap lewat menu
        // Tahfidz/Tahsin, jadi semua aksi itu dimatikan di sini.
        if ($adaIzinHariIni && !$isHariLibur) {
            $lain = \App\Models\JadwalMengajar::with(['mataPelajaran', 'kelasRel'])
                ->where('tenaga_pendidik_id', $tp->id)->where('hari', $namaHari)->where('is_aktif', true)
                ->whereHas('tahunAjaran', fn($q) => $q->where('is_aktif', true))
                ->berlakuPada($today->toDateString())
                ->whereHas('mataPelajaran', fn($q) => $q->whereIn('tipe', ['tahfidz', 'tahsin']))
                ->orderBy('jam_mulai')->get()
                // Hanya sesi yang jamnya benar-benar tercakup izin. Sesi Quran di
                // luar jam izin tetap diajar gurunya sendiri lewat menu
                // Tahfidz/Tahsin, jadi tidak perlu — dan tidak boleh — muncul di
                // sini sebagai kelas yang butuh pengganti.
                ->filter(fn($j) => $izinSesi((string) $j->jam_mulai, (string) $j->jam_selesai) !== null)
                ->values();

            $data = $data->concat($lain->map(function ($jadwal) use ($absensiAda, $today, $sekarang, $izinSesi) {
                $absensi   = $absensiAda->get($jadwal->id);
                $izinAktif = $izinSesi((string) $jadwal->jam_mulai, (string) $jadwal->jam_selesai);
                $mulai     = Carbon::parse($today->toDateString().' '.$jadwal->jam_mulai, TimezoneHelper::TZ);
                $selesai   = Carbon::parse($today->toDateString().' '.$jadwal->jam_selesai, TimezoneHelper::TZ);
                $belumDiajar = $absensi === null || $absensi->status === 'izin'
                    || ($absensi->status === 'pengganti' && is_null($absensi->jam_selesai_aktual));
                $tipe = $jadwal->mataPelajaran?->tipe;
                // Ambil alih sesi sendiri tetap dikerjakan di menu Tahfidz/Tahsin
                // (butuh roster + setoran), tapi dari sini guru DIANTAR ke sana.
                // Sebelumnya tombolnya hanya 'false' tanpa penjelasan, sehingga
                // guru yang izinnya selesai lebih cepat tidak menemukan jalannya.
                $bolehAmbilAlihDiMenu = $belumDiajar && $sekarang->betweenIncluded($mulai, $selesai);

                return [
                    'jadwal_id'      => $jadwal->id,
                    'mata_pelajaran' => $jadwal->mataPelajaran?->nama ?? '—',
                    'tipe'           => $tipe,
                    'kelas'          => $jadwal->kelasRel?->nama ?? $jadwal->kelas,
                    'ruangan'        => $jadwal->ruangan ?? '—',
                    'jam_mulai'      => $jadwal->jam_mulai,
                    'jam_selesai'    => $jadwal->jam_selesai,
                    'batas_absen'    => substr((string) $jadwal->jam_selesai, 0, 5),
                    'jumlah_jp'      => $jadwal->jumlah_jp,
                    'durasi_menit'   => $jadwal->jumlah_jp * 45,
                    'is_hari_libur'  => false,
                    'nama_libur'     => null,
                    'is_izin_guru'   => true,
                    'info_izin'      => $izinAktif->jenisPengajuan?->nama ?? 'Izin',
                    'boleh_absen'           => false,
                    'boleh_konfirmasi_izin' => false,
                    // Inval hanya bisa mengisi di jam mengajar → penunjukan ditutup saat jam selesai.
                    'boleh_tunjuk_pengganti'=> $belumDiajar && $sekarang->lte($selesai),
                    // Override dijalankan di menu Tahfidz/Tahsin, bukan di sini.
                    'boleh_override_izin'   => false,
                    'ambil_alih_di_menu'    => $bolehAmbilAlihDiMenu,
                    'is_dinas_luar'         => $izinAktif?->getStatusAbsensi() === 'dinas_luar',
                    'pesan_blokir'   => $sekarang->gt($selesai)
                        ? 'Jam kelas sudah berakhir — pengganti tidak bisa ditunjuk lagi.'
                        : 'Kelas ' . $tipe . ' — tunjuk pengganti di sini.',
                    'sudah_absen'       => $absensi !== null,
                    'absensi_id'        => $absensi?->id,
                    'status'            => $absensi?->status,
                    'jp_terlaksana'     => $absensi?->jp_terlaksana,
                    'jam_mulai_aktual'  => null,
                    'materi'            => $absensi?->materi,
                    'keterangan'        => $absensi?->keterangan,
                    'foto_url'          => null,
                    'sudah_buka_jurnal' => (bool) ($absensi?->sudah_buka_jurnal ?? false),
                    'digantikan_oleh'   => $absensi?->digantikan_oleh,
                    'pengganti_nama'    => $absensi?->digantikanOleh?->user?->name,
                ];
            }))->sortBy('jam_mulai')->values();
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'tanggal'       => $today->toDateString(),
                'hari'          => $today->locale('id')->isoFormat('dddd'),
                'is_hari_libur' => $isHariLibur,
                'nama_libur'    => $hariLibur?->nama,
                // Ringkasan hari: ada izin hari ini (jam apa pun). Pengaruhnya
                // per sesi ada di masing-masing baris 'is_izin_guru'.
                'is_izin_guru'  => $adaIzinHariIni,
                'info_izin'     => $izinHariIni->first()?->jenisPengajuan?->nama
                    ?? ($adaIzinHariIni ? 'Izin' : null),
                'izin_berbasis_jam' => $izinHariIni->contains(fn ($i) => $i->isBerbasisJam()),
                'jadwal'        => $data->values(),
                'total'         => $data->count(),
                'sudah_absen'   => $data->where('sudah_absen', true)->count(),
            ],
        ]);
    }

    /**
     * POST /absensi/mengajar/konfirmasi-izin
     * Guru yang sedang izin/cuti mengkonfirmasi tugas pengganti.
     *
     * Syarat:
     *  - Guru punya pengajuan izin disetujui hari ini
     *  - Jadwal belum dikonfirmasi (sudah_absen = false)
     *  - Tidak perlu foto & jurnal — hanya keterangan tugas yang diberikan
     *  - JP tetap diberikan penuh (guru izin resmi)
     */
    public function konfirmasiIzin(Request $request): JsonResponse
    {
        $request->validate([
            'jadwal_mengajar_id' => 'required|exists:jadwal_mengajar,id',
            'keterangan'         => 'required|string|min:5|max:500',
        ]);

        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return response()->json(['success' => false, 'message' => 'Data tidak ditemukan.'], 404);

        $today  = TimezoneHelper::today();
        $jadwal = \App\Models\JadwalMengajar::with('mataPelajaran')->findOrFail($request->jadwal_mengajar_id);

        if ($jadwal->tenaga_pendidik_id !== $tp->id) {
            return response()->json(['success' => false, 'message' => 'Jadwal ini bukan milik Anda.'], 403);
        }

        // Validasi hari
        $namaHari = TimezoneHelper::namaHariDB($today);
        if (strtolower($jadwal->hari) !== $namaHari) {
            return response()->json([
                'success' => false, 'message' => 'Jadwal ini tidak berlangsung hari ini.',
                'code' => 'WRONG_DAY',
            ], 422);
        }

        // Validasi harus punya izin disetujui yang mencakup JAM sesi ini.
        // Izin berbasis jam tidak boleh dipakai menandai sesi di luar jamnya:
        // pada jam itu guru sudah hadir, jadi sesinya tetap wajib diabsen.
        $svcPengganti = app(\App\Services\PenggantiMengajarService::class);
        $izinAktif = $svcPengganti->izinUntukSesi(
            $tp->id, $today->toDateString(), (string) $jadwal->jam_mulai, (string) $jadwal->jam_selesai
        );

        if (!$izinAktif) {
            $lain = $svcPengganti->izinUntukSesi($tp->id, $today->toDateString());

            return response()->json([
                'success' => false,
                'message' => $lain
                    ? 'Izin Anda (' . ($lain->jenisPengajuan?->nama ?? 'izin') . ') tidak mencakup jam sesi ini ('
                        . substr((string) $jadwal->jam_mulai, 0, 5) . '–' . substr((string) $jadwal->jam_selesai, 0, 5)
                        . '). Sesi ini tetap perlu Anda absen seperti biasa.'
                    : 'Anda tidak memiliki pengajuan izin yang disetujui untuk hari ini.',
                'code'    => 'TIDAK_ADA_IZIN',
            ], 422);
        }

        // Cek sudah dikonfirmasi sebelumnya
        $existing = \App\Models\AbsensiMengajar::where('jadwal_mengajar_id', $jadwal->id)
            ->whereDate('tanggal', $today)
            ->first();

        if ($existing && $existing->status !== 'izin') {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal ini sudah tercatat dengan status "'.$existing->status.'". Tidak perlu konfirmasi izin.',
                'code'    => 'ALREADY_RECORDED',
            ], 422);
        }

        // Buat/update tanda izin TANPA pengganti → JP hangus (kebijakan baru).
        $absensi = \App\Models\AbsensiMengajar::updateOrCreate(
            [
                'jadwal_mengajar_id' => $jadwal->id,
                'tenaga_pendidik_id' => $tp->id,
                'tanggal'            => $today->toDateString(),
            ],
            [
                'jp_terlaksana'     => 0, // izin tanpa pengganti → JP tidak dibayar
                'status'            => 'izin',
                'materi'            => null,
                'keterangan'        => 'Izin tanpa pengganti ('
                    .($izinAktif->jenisPengajuan?->nama ?? 'Izin').') — '
                    .$request->keterangan,
                'sudah_buka_jurnal' => false,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Ditandai izin. JP tidak dibayar. Tunjuk pengganti bila ingin JP dialihkan ke guru lain.',
            'data'    => [
                'absensi_id'    => $absensi->id,
                'status'        => $absensi->status,
                'jp_terlaksana' => $absensi->jp_terlaksana,
                'keterangan'    => $absensi->keterangan,
            ],
        ]);
    }

    // ════════════════════════════════════════════════════════════════════════
    // GURU PENGGANTI (saat izin) — tunjuk, lihat tugas, absen pengganti
    // ════════════════════════════════════════════════════════════════════════

    /** GET /absensi/mengajar/pengganti-opsi — daftar guru calon pengganti. */
    public function penggantiOpsi(Request $request): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return response()->json(['success' => false, 'message' => 'Data tidak ditemukan.'], 404);

        // Dengan jadwal → hanya guru yang benar-benar kosong di jam itu (tidak izin,
        // tidak mengajar, tidak sedang menginval kelas lain). Tanpa filter ini
        // daftar berisi semua guru dan penolakan baru muncul setelah dipilih —
        // untuk tahfidz/tahsin, seluruh sesama pengampu pasti bentrok.
        if ($request->filled('jadwal_mengajar_id')) {
            $jadwal = \App\Models\JadwalMengajar::find((int) $request->jadwal_mengajar_id);
            if ($jadwal && $jadwal->tenaga_pendidik_id === $tp->id) {
                $tgl = $request->filled('tanggal') ? Carbon::parse($request->tanggal) : TimezoneHelper::today();
                $svc = new \App\Services\PenggantiMengajarService();

                // `data` = calon yang jamnya kosong (bawaan). `merangkap` = guru yang
                // harus memegang 2 kelas sekaligus — ditampilkan hanya bila penunjuk
                // membuka tautannya sendiri, agar merangkap tidak jadi kebiasaan.
                return response()->json([
                    'success'   => true,
                    'data'      => $svc->calonPengganti($jadwal, $tgl, $tp->id),
                    'merangkap' => $svc->calonMerangkap($jadwal, $tgl, $tp->id),
                ]);
            }
        }

        $guru = \App\Models\TenagaPendidik::aktif()->where('id', '!=', $tp->id)
            ->with('user:id,name')->get()
            ->map(fn($g) => ['id' => $g->id, 'nama' => $g->user?->name ?? '—'])->values();
        return response()->json(['success' => true, 'data' => $guru]);
    }

    /** POST /absensi/mengajar/tunjuk-pengganti — guru izin menunjuk pengganti. */
    public function tunjukPengganti(Request $request): JsonResponse
    {
        $request->validate([
            'jadwal_mengajar_id' => 'required|exists:jadwal_mengajar,id',
            'pengganti_id'       => 'required|exists:tenaga_pendidik,id',
            'tanggal'            => 'nullable|date',
            'keterangan'         => 'nullable|string|max:500',
        ]);
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return response()->json(['success' => false, 'message' => 'Data tidak ditemukan.'], 404);

        try {
            $tgl = $request->filled('tanggal') ? Carbon::parse($request->tanggal) : null;
            $absensi = (new \App\Services\PenggantiMengajarService())->tunjukPengganti(
                (int) $request->jadwal_mengajar_id, $tp->id, (int) $request->pengganti_id, $tgl, $request->keterangan
            );
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'PENGGANTI'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengganti ditunjuk. JP akan dibayarkan ke pengganti setelah ia absen mengajar.',
            'data'    => ['absensi_id' => $absensi->id, 'status' => $absensi->status],
        ]);
    }

    /** GET /absensi/mengajar/pengganti-saya — kelas pengganti untuk guru ini hari ini. */
    public function penggantiSaya(Request $request): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return response()->json(['success' => false, 'message' => 'Data tidak ditemukan.'], 404);

        $today    = TimezoneHelper::tanggalDariRequest($request->device_date);
        $sekarang = TimezoneHelper::now();

        $svc  = new \App\Services\PenggantiMengajarService();
        $list = $svc->penggantiSaya($tp->id, $today)
            ->map(function ($a) use ($today, $sekarang) {
                $j       = $a->jadwalMengajar;
                $tglSesi = $a->tanggal?->toDateString();
                $hariIni = $tglSesi === $today->toDateString();
                $tipe    = $j?->mataPelajaran?->tipe ?? 'reguler';

                // Inval hanya bisa mengisi SELAMA jam mengajar (keputusan 17 Sep 2026).
                $mulai   = $j ? Carbon::parse($tglSesi.' '.$j->jam_mulai, TimezoneHelper::TZ) : null;
                $selesai = $j ? Carbon::parse($tglSesi.' '.$j->jam_selesai, TimezoneHelper::TZ) : null;
                $dalamJam   = $hariIni && $mulai && $sekarang->betweenIncluded($mulai, $selesai);
                $belumMulai = !$hariIni || ($mulai && $sekarang->lt($mulai));

                return [
                    'absensi_id'     => $a->id,
                    'jadwal_id'      => $a->jadwal_mengajar_id,
                    'tipe'           => $tipe, // reguler|tahfidz|tahsin
                    'mata_pelajaran' => $j?->mataPelajaran?->nama ?? '—',
                    'kelas'          => $j?->kelasRel?->nama ?? $j?->kelas ?? '—',
                    'jam_mulai'      => $j?->jam_mulai,
                    'jam_selesai'    => $j?->jam_selesai,
                    'jumlah_jp'      => $j?->jumlah_jp ?? 0,
                    'guru_asli'      => $a->tenagaPendidik?->user?->name ?? '—',
                    'keterangan'     => $a->keterangan,
                    'tanggal'        => $tglSesi,
                    'is_hari_ini'    => $hariIni,
                    'status'         => $a->status, // pengganti | tidak_terlaksana
                    'sudah_diajar'   => $a->status === 'pengganti' && !is_null($a->jam_selesai_aktual),
                    // Sesi yang terlanjur diisi dengan alur lama (tanpa roster) masih
                    // bisa dilengkapi selama jam kelas.
                    'roster_terisi'  => \App\Models\AbsensiSantri::where('absensi_mengajar_id', $a->id)->exists(),
                    'kelas_id'       => $j?->kelas_id,
                    'jp_terlaksana'  => (int) $a->jp_terlaksana,
                    'dalam_jam'      => $dalamJam,
                    'belum_mulai'    => $belumMulai,
                    'boleh_isi'      => $a->status === 'pengganti' && is_null($a->jam_selesai_aktual) && $dalamJam,
                    // Tahfidz & tahsin dikerjakan di menunya masing-masing (roster, setoran, penilaian).
                    'route'          => $tipe === 'reguler' ? null : "/{$tipe}/{$a->jadwal_mengajar_id}",
                ];
            })->values();

        return response()->json(['success' => true, 'data' => [
            'tanggal' => $today->toDateString(),
            'kelas'   => $list,
            'total'   => $list->count(),
        ]]);
    }

    /** POST /absensi/mengajar/absen-pengganti — pengganti absen + bukti (JP penuh). */
    public function absenPengganti(Request $request): JsonResponse
    {
        // Multipart mengirim boolean sebagai string ("true"/"false") yang ditolak aturan
        // `boolean`. Normalisasi dulu ke boolean asli agar validasi lolos apa pun encoding klien.
        if ($request->has('sudah_buka_jurnal')) {
            $request->merge(['sudah_buka_jurnal' => $request->boolean('sudah_buka_jurnal')]);
        }

        $request->validate([
            'absensi_mengajar_id' => 'required|exists:absensi_mengajar,id',
            'foto'                => 'required|image|mimes:jpeg,jpg,png|max:3072',
            'materi'              => 'nullable|string|max:500',
            'keterangan'          => 'nullable|string|max:300',
            'sudah_buka_jurnal'   => 'required|boolean',
            'absensi_json'        => 'nullable|string', // [{santri_id,status}] (multipart-safe)
        ]);
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return response()->json(['success' => false, 'message' => 'Data tidak ditemukan.'], 404);

        // Tahfidz & tahsin diisi di menunya sendiri (roster + setoran/penilaian).
        $am = \App\Models\AbsensiMengajar::with('jadwalMengajar.mataPelajaran')->find($request->absensi_mengajar_id);
        $tipeKelas = $am?->jadwalMengajar?->mataPelajaran?->tipe;
        if (in_array($tipeKelas, ['tahfidz', 'tahsin'], true)) {
            return response()->json(['success' => false,
                'message' => 'Kelas inval ' . $tipeKelas . ' diisi lewat menu ' . ucfirst($tipeKelas) . '.',
                'code' => 'TIPE_KELAS'], 422);
        }

        // Decode kehadiran santri (opsional) — disaring agar hanya status valid.
        // Izin & sakit ikut diterima, sama dengan pengampu (dulu hanya H/T/A).
        $santri = [];
        if ($request->filled('absensi_json')) {
            $decoded = json_decode($request->absensi_json, true);
            if (is_array($decoded)) {
                foreach ($decoded as $row) {
                    if (!isset($row['santri_id'], $row['status'])) continue;
                    if (!in_array($row['status'], \App\Services\KehadiranSantriService::STATUS, true)) continue;
                    $santri[] = ['santri_id' => (int) $row['santri_id'], 'status' => $row['status']];
                }
            }
        }
        // Hanya santri kelas sesi ini — roster tidak boleh memuat santri kelas lain.
        if ($santri && $am?->jadwalMengajar?->kelas_id) {
            $anggota = \Illuminate\Support\Facades\DB::table('kelas_santri')
                ->where('kelas_id', $am->jadwalMengajar->kelas_id)->where('is_aktif', true)
                ->pluck('santri_id')->flip();
            $santri = array_values(array_filter($santri, fn ($r) => $anggota->has($r['santri_id'])));
        }

        // Tolak di luar jam / tanpa absensi santri SEBELUM menyimpan foto, agar
        // tidak menumpuk berkas yatim.
        if ($am && (int) $am->digantikan_oleh === $tp->id && $am->status === 'pengganti') {
            $svcInval = new \App\Services\PenggantiMengajarService();
            try {
                $svcInval->pastikanJamInval($am);
            } catch (\DomainException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'DILUAR_JAM'], 422);
            }
            try {
                $svcInval->pastikanRosterInval($am, $santri);
            } catch (\DomainException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'ROSTER_WAJIB'], 422);
            }
        }

        $fotoPath = $request->file('foto')->store('absensi-mengajar', 'public');

        try {
            $absensi = (new \App\Services\PenggantiMengajarService())->absenPengganti(
                (int) $request->absensi_mengajar_id, $tp->id, $fotoPath,
                $request->materi, $request->keterangan, $request->boolean('sudah_buka_jurnal'),
                $santri, $request->user()->name
            );
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'PENGGANTI'], 422);
        }

        $jpDapat = (int) $absensi->jp_terlaksana;

        return response()->json([
            'success' => true,
            'message' => "Absen inval & kehadiran santri tersimpan. {$jpDapat} JP masuk ke Anda.",
            'jp_terlaksana' => $jpDapat,
            'data'    => ['absensi_id' => $absensi->id, 'jp_terlaksana' => $jpDapat],
        ]);
    }

    /** POST /absensi/mengajar/batal-pengganti — guru asli batalkan penunjukan pengganti. */
    public function batalPengganti(Request $request): JsonResponse
    {
        $request->validate(['absensi_mengajar_id' => 'required|exists:absensi_mengajar,id']);
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return response()->json(['success' => false, 'message' => 'Data tidak ditemukan.'], 404);

        try {
            $absensi = (new \App\Services\PenggantiMengajarService())->batalkanPengganti(
                (int) $request->absensi_mengajar_id, $tp->id
            );
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'PENGGANTI'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Penunjukan pengganti dibatalkan. Sesi kembali ke status izin (JP tidak dibayar).',
            'data'    => ['absensi_id' => $absensi->id, 'status' => $absensi->status],
        ]);
    }

    /**
     * POST /absensi/mengajar/absen
     * Submit absensi mengajar (satu kali per jadwal per hari).
     * 
     * Body: jadwal_mengajar_id, foto (file), materi, sudah_buka_jurnal (bool)
     */
    public function absenMengajar(Request $request): JsonResponse
    {
        $request->validate([
            'jadwal_mengajar_id' => 'required|exists:jadwal_mengajar,id',
            'foto'               => 'required|image|mimes:jpeg,jpg,png|max:3072',
            'materi'             => 'nullable|string|max:500',
            'keterangan'         => 'nullable|string|max:300',
            'override_izin'      => 'nullable|boolean',
        ]);

        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Data tenaga pendidik tidak ditemukan.'], 404);
        }

        $today  = TimezoneHelper::today();
        $jadwal = \App\Models\JadwalMengajar::with('mataPelajaran')
            ->findOrFail($request->jadwal_mengajar_id);

        // Validasi jadwal milik guru ini
        if ($jadwal->tenaga_pendidik_id !== $tp->id) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal ini bukan milik Anda.',
            ], 403);
        }

        // Validasi jadwal hari ini
        $namaHari = TimezoneHelper::namaHariDB($today);
        if (strtolower($jadwal->hari) !== $namaHari) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal ini tidak berlangsung hari ini.',
                'code'    => 'WRONG_DAY',
            ], 422);
        }

        // Tahfidz & tahsin punya alur absen sendiri (roster + setoran/penilaian).
        // Kini sesi keduanya bisa tampil di halaman ini saat guru izin, jadi pintu
        // ini wajib menolak — jangan sampai tercatat tanpa absensi santri.
        if (in_array($jadwal->mataPelajaran?->tipe, ['tahfidz', 'tahsin'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Absen kelas ' . $jadwal->mataPelajaran->tipe . ' lewat menu '
                    . ucfirst($jadwal->mataPelajaran->tipe) . '.',
                'code'    => 'TIPE_KELAS',
            ], 422);
        }

        // Override izin: guru sedang izin (non-dinas) tapi memilih mengajar sendiri
        // (mis. izin selesai lebih cepat). Sesi dicatat 'terlaksana' oleh guru;
        // STATUS HARIAN tetap izin. Vakasi tetap 0 (mengajar sendiri = gaji pokok).
        $override = $request->boolean('override_izin');

        // Cek sudah absen
        $isiSusulan = false;   // true = mengisi baris yang sudah ditandai sistem
        $existing = \App\Models\AbsensiMengajar::where('jadwal_mengajar_id', $jadwal->id)
            ->whereDate('tanggal', $today)
            ->first();

        if ($existing) {
            // Saat override: record 'izin' (auto) atau 'pengganti' yang BELUM diajar
            // boleh ditimpa — pengganti yang menggantung otomatis dibatalkan.
            $penggantiMenggantung = $existing->status === 'pengganti'
                && (int) $existing->jp_terlaksana === 0
                && is_null($existing->jam_selesai_aktual);
            if ($override && ($existing->status === 'izin' || $penggantiMenggantung)) {
                // Penggantinya dikabari supaya tidak terlanjur datang ke kelas.
                (new \App\Services\PenggantiMengajarService())
                    ->ambilAlihSesi($existing, $user->name ?? 'Guru');
                $existing = null;
            } else {
                // Dibedakan: baris yang DITANDAI SISTEM (scheduler menandai
                // tidak_terlaksana pada jam_selesai+15) vs yang memang pernah
                // diabsen orang. Keduanya dulu memakai pesan yang sama —
                // "Anda sudah melakukan absen" — padahal pada kasus pertama
                // gurunya belum pernah menyentuhnya.
                $ditandaiSistem = $existing->status === 'tidak_terlaksana'
                    && blank($existing->materi)
                    && blank($existing->foto_mengajar);

                // Tetap dicatat walau kini diizinkan: angkanya yang
                // memberi tahu seberapa sering ini terjadi, di slot mana.
                \App\Models\LogAbsenDitolak::catat(
                    $tp->id, $jadwal->id,
                    $ditandaiSistem ? 'sudah_ditandai' : 'sudah_absen',
                    (string) $jadwal->jam_mulai, (string) $jadwal->jam_selesai,
                    (int) Carbon::parse($today->toDateString().' '.$jadwal->jam_selesai, TimezoneHelper::TZ)
                        ->diffInMinutes(TimezoneHelper::now(), false),
                );

                // Ditandai sistem → BUKAN penolakan. Guru boleh mengisi
                // susulan di baris yang sama: materi dan absensi santri
                // tersimpan, tapi status `tidak_terlaksana` dan JP 0
                // DIPERTAHANKAN. Mengajar tetap tercatat, vakasi tetap
                // hangus — tanpa ini jalur "terlambat tapi tetap dicatat"
                // yang sudah ada di bawah tidak pernah bisa tercapai,
                // karena baris sistem selalu lebih dulu ada.
                if ($ditandaiSistem) {
                    $isiSusulan = true;
                } else {
                    return response()->json([
                        'success' => false,
                        'message' => 'Anda sudah melakukan absen mengajar untuk jadwal ini hari ini.',
                        'code'    => 'ALREADY_ABSEN',
                        'data'    => $this->formatAbsensiMengajar($existing, $jadwal),
                    ], 422);
                }
            }
        }

        // ── Validasi urutan JP — jadwal lebih awal wajib diabsen dulu ──────────
        // Ambil semua jadwal aktif guru hari ini dengan jam_mulai < jadwal ini
        $jadwalLebihAwal = \App\Models\JadwalMengajar::with('mataPelajaran')
            ->where('tenaga_pendidik_id', $tp->id)
            ->where('hari', $namaHari)
            ->where('is_aktif', true)
            ->whereHas('tahunAjaran', fn($q) => $q->where('is_aktif', true))
            // KONSISTEN dgn jadwalMengajarHariIni: Tahfidz & Tahsin punya alur absen
            // sendiri (modul Education), JANGAN dijadikan syarat urutan di sini —
            // kalau tidak, absen reguler bisa deadlock oleh sesi tahfidz yang tak tampil.
            ->whereHas('mataPelajaran', fn($q) => $q->where('tipe', 'reguler')->orWhereNull('tipe'))
            ->where('jam_mulai', '<', $jadwal->jam_mulai)
            ->orderBy('jam_mulai')
            ->get();

        // Saat override izin, LEWATI syarat urutan JP — sesi lain kemungkinan masih
        // berstatus izin (belum "diabsen") sehingga akan men-deadlock override.
        if (!$override) {
            foreach ($jadwalLebihAwal as $jadwalSebelum) {
                $sudahAbsenSebelum = \App\Models\AbsensiMengajar::where('jadwal_mengajar_id', $jadwalSebelum->id)
                    ->whereDate('tanggal', $today)
                    ->exists();

                if (!$sudahAbsenSebelum) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Selesaikan absensi "'
                            .($jadwalSebelum->mataPelajaran?->nama ?? 'Jadwal')
                            .'" (pukul '.$jadwalSebelum->jam_mulai
                            .') terlebih dahulu sebelum absen jadwal ini.',
                        'code'    => 'JP_ORDER_REQUIRED',
                        'jadwal_sebelum' => [
                            'id'            => $jadwalSebelum->id,
                            'mata_pelajaran'=> $jadwalSebelum->mataPelajaran?->nama ?? '—',
                            'jam_mulai'     => $jadwalSebelum->jam_mulai,
                        ],
                    ], 422);
                }
            }
        }

        // ── Validasi window waktu mengajar ────────────────────────────────────────
        // Guru hanya bisa absen mulai 15 menit sebelum jam_mulai s.d. jam_selesai.
        // Di luar window ini, absensi TIDAK diproses.
        $sekarang    = TimezoneHelper::now();
        $jamMulaiC   = Carbon::parse($today->toDateString().' '.$jadwal->jam_mulai, TimezoneHelper::TZ);
        $jamSelesaiC = Carbon::parse($today->toDateString().' '.$jadwal->jam_selesai, TimezoneHelper::TZ);
        $batasAwal   = $jamMulaiC->copy()->subMinutes(15);

        if ($sekarang->lt($batasAwal)) {
            $menitLagi = (int) $sekarang->diffInMinutes($batasAwal);

            \App\Models\LogAbsenDitolak::catat(
                $tp->id, $jadwal->id, 'terlalu_awal',
                (string) $jadwal->jam_mulai, (string) $jadwal->jam_selesai,
                -$menitLagi, $sekarang,
            );

            return response()->json([
                'success'     => false,
                'message'     => 'Belum waktunya absen. Absensi dibuka pukul '
                    .$batasAwal->format('H:i').' ('.$menitLagi.' menit lagi).',
                'code'        => 'TOO_EARLY',
                'batas_awal'  => $batasAwal->format('H:i'),
                'sisa_menit'  => $menitLagi,
            ], 422);
        }

        // Lewat jam_selesai + TENGGANG → sesi tetap dibuat sebagai "tidak hadir"
        // (vakasi hangus), agar absensi santri tetap bisa diisi. Tenggang memberi
        // ruang memotret bukti & mengisi materi setelah bel.
        $batasAbsen = \App\Services\KebijakanMengajar::batasAbsen($jamSelesaiC);
        $telat  = $sekarang->gt($batasAbsen);
        $status = $telat ? 'tidak_terlaksana' : 'terlaksana';
        $jp     = $telat ? 0 : $jadwal->jumlah_jp;

        // Upload foto mengajar
        $fotoPath = $request->file('foto')->store("foto-mengajar/{$tp->id}", 'public');

        if ($isiSusulan) {
            // `status` dan `jp_terlaksana` SENGAJA tidak ikut diperbarui:
            // keduanya sudah `tidak_terlaksana`/0 dari penandaan sistem, dan
            // menyentuhnya berarti mengubah angka yang dibaca kinerja serta
            // penggajian. Yang ditambahkan hanya bukti pengajarannya.
            $existing->update([
                'jam_mulai_aktual'  => $sekarang->format('H:i:s'),
                'materi'            => $request->materi,
                'keterangan'        => $request->keterangan,
                'foto_mengajar'     => $fotoPath,
                'sudah_buka_jurnal' => true,
            ]);
            $absensi = $existing->fresh();
        } else {
            $absensi = \App\Models\AbsensiMengajar::create([
                'jadwal_mengajar_id' => $jadwal->id,
                'tenaga_pendidik_id' => $tp->id,
                'tanggal'            => $today->toDateString(),
                'jam_mulai_aktual'   => $sekarang->format('H:i:s'), // reuse $sekarang WIB
                'jp_terlaksana'      => $jp,
                'status'             => $status,
                'materi'             => $request->materi,
                'keterangan'         => $request->keterangan,
                'foto_mengajar'      => $fotoPath,
                'sudah_buka_jurnal'  => true,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => $isiSusulan
                ? "Sesi ini sudah ditandai TIDAK TERLAKSANA oleh sistem karena lewat batas pengisian ({$batasAbsen->format('H:i')}). Materi dan foto Anda TERSIMPAN dan absensi santri dapat diisi, tetapi JP/vakasi tidak diberikan. Hubungi admin bila sesi ini seharusnya dihitung penuh."
                : ($telat
                    ? "Sudah lewat jam selesai ({$jamSelesaiC->format('H:i')}) → ditandai TIDAK HADIR, vakasi tidak diberikan. Absensi santri tetap dapat diisi."
                    : "Absen mengajar berhasil! {$jadwal->mataPelajaran?->nama} — {$jadwal->jumlah_jp} JP."),
            'telat'   => $telat,
            'data'    => $this->formatAbsensiMengajar($absensi->load('jadwalMengajar.mataPelajaran'), $jadwal),
        ]);
    }

    /**
     * GET /absensi/mengajar/riwayat
     */
    public function riwayatMengajar(Request $request): JsonResponse
    {
        $user = $request->user();
        $tp   = $user->tenagaPendidik;

        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Tidak ditemukan.'], 404);
        }

        $bulan = (int) ($request->bulan ?? now()->month);
        $tahun = (int) ($request->tahun ?? now()->year);

        $list = \App\Models\AbsensiMengajar::with('jadwalMengajar.mataPelajaran')
            ->where('tenaga_pendidik_id', $tp->id)
            ->whereMonth('tanggal', $bulan)
            ->whereYear('tanggal', $tahun)
            ->orderByDesc('tanggal')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'bulan'       => $bulan,
                'tahun'       => $tahun,
                'riwayat'     => $list->map(fn($a) => $this->formatAbsensiMengajar(
                    $a, $a->jadwalMengajar
                ))->values(),
                'total_jp'    => (int) $list->sum('jp_terlaksana'),
                'total_sesi'  => $list->count(),
            ],
        ]);
    }

    /**
     * mulaiMengajar — alias ke absenMengajar untuk backward compat
     */
    public function mulaiMengajar(Request $request): JsonResponse
    {
        return $this->absenMengajar($request);
    }

    public function selesaiMengajar(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Absensi mengajar sudah selesai dicatat saat mulai.']);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // SMART EDUCATION — ABSENSI SANTRI (Jurnal Mengajar Sekolah)
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * GET /absensi/mengajar/{jadwalId}/santri
     * Daftar santri pada kelas jadwal ini + status absensi yang sudah terisi
     * (jika guru sudah absen mengajar hari ini). Default status = 'hadir'.
     */
    public function santriKelasJadwal(Request $request, $jadwalId): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Data tenaga pendidik tidak ditemukan.'], 404);
        }

        $jadwal = \App\Models\JadwalMengajar::with(['mataPelajaran', 'kelasRel'])->findOrFail($jadwalId);

        // Boleh diakses pemilik jadwal ATAU guru pengganti yang ditunjuk untuk sesi hari ini.
        $isOwner = $jadwal->tenaga_pendidik_id === $tp->id;
        $isPengganti = !$isOwner && \App\Models\AbsensiMengajar::where('jadwal_mengajar_id', $jadwal->id)
            ->whereDate('tanggal', TimezoneHelper::today())
            ->where('status', 'pengganti')->where('digantikan_oleh', $tp->id)->exists();
        // Guru piket boleh membuka roster sesi KEGIATAN hari ini: pada hari
        // kegiatan pendampingnya kerap bukan guru jadwal, dan dialah yang tahu
        // siapa yang benar-benar ikut.
        $isPiketKegiatan = !$isOwner && !$isPengganti
            && \App\Models\PiketJadwal::whereDate('tanggal', TimezoneHelper::today())
                ->where('tenaga_pendidik_id', $tp->id)->exists()
            && \App\Models\AbsensiMengajar::where('jadwal_mengajar_id', $jadwal->id)
                ->whereDate('tanggal', TimezoneHelper::today())
                ->where('status', 'libur')->whereNotNull('libur_pembelajaran_id')->exists();

        if (!$isOwner && !$isPengganti && !$isPiketKegiatan) {
            return response()->json(['success' => false, 'message' => 'Jadwal ini bukan milik Anda.'], 403);
        }

        if (!$jadwal->kelas_id) {
            return response()->json([
                'success' => false,
                'message' => 'Kelas untuk jadwal ini belum tersinkron. Hubungi admin untuk melengkapi data kelas.',
                'code'    => 'KELAS_BELUM_SINKRON',
            ], 422);
        }

        $today = TimezoneHelper::today();

        // Record absen mengajar hari ini (kepala sesi) — bisa belum ada.
        $absensi = \App\Models\AbsensiMengajar::where('jadwal_mengajar_id', $jadwal->id)
            ->whereDate('tanggal', $today)->first();

        $terisi = $absensi
            ? \App\Models\AbsensiSantri::where('absensi_mengajar_id', $absensi->id)
                ->pluck('status', 'santri_id')
            : collect();

        // Sesi ujian berbasis RUANG mengambil daftarnya dari penempatan
        // peserta, bukan dari keanggotaan kelas: satu ruang berisi campuran
        // beberapa kelas, dan kelas_id jadwalnya bahkan kosong. Keputusan itu
        // dipusatkan di UjianRuanganService::santriJadwal() supaya pembaca
        // roster tidak perlu tahu apa-apa soal ujian.
        $santri = app(\App\Services\UjianRuanganService::class)->santriJadwal($jadwal)
            ?? \App\Models\Santri::aktif()
                ->anggotaKelas($jadwal->kelas_id)
                ->orderBy('nama_lengkap')->get();

        $santriIds = $santri->pluck('id');

        // Izin (Perizinan Santri) & sakit (Smart Health) → status awal absensi.
        // Aturannya dipusatkan agar roster reguler, tahfidz, dan tahsin tidak
        // pernah berbeda perlakuan.
        $kh      = app(\App\Services\KehadiranSantriService::class);
        $konteks = $kh->konteks($santriIds, $today instanceof \Carbon\Carbon ? $today->toDateString() : (string) $today);

        $santri = $santri->map(fn($s) => array_merge([
            'santri_id' => $s->id,
            'nip'       => $s->nip,
            'nama'      => $s->nama_lengkap,
        ], $kh->baris($s->id, $konteks, $terisi[$s->id] ?? null)))->values();

        // Sesi kegiatan (libur pembelajaran): rosternya ditulis sistem semua hadir,
        // jadi boleh dikoreksi berkali-kali oleh yang mendampingi di lapangan —
        // bukan sekali-kunci seperti absensi santri biasa.
        $libur   = app(\App\Services\LiburMengajarService::class);
        $koreksi = app(\App\Services\KoreksiPembelajaranService::class);
        $kegiatan = $absensi && $absensi->status === 'libur' && $absensi->libur_pembelajaran_id
            ? $absensi->liburPembelajaran : null;
        $alasanKoreksi = $kegiatan ? $libur->alasanTakBolehKoreksi($absensi, $tp) : null;

        // Siapa terakhir mengoreksi tiap santri — supaya koreksi bisa dipertanggungjawabkan.
        $pengoreksi = $kegiatan
            ? \App\Models\AbsensiSantri::where('absensi_mengajar_id', $absensi->id)
                ->whereNotNull('dikoreksi_oleh')->with('dikoreksiOleh:id,name')
                ->get()->keyBy('santri_id')
            : collect();

        if ($pengoreksi->isNotEmpty()) {
            $santri = $santri->map(function ($row) use ($pengoreksi) {
                $k = $pengoreksi->get($row['santri_id']);
                $row['dikoreksi_oleh'] = $k?->dikoreksiOleh?->name;
                return $row;
            })->values();
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'jadwal_id'           => $jadwal->id,
                'kelas'               => $jadwal->kelasRel?->nama ?? $jadwal->kelas,
                'mata_pelajaran'      => $jadwal->mataPelajaran?->nama ?? '—',
                'absensi_mengajar_id' => $absensi?->id, // null jika guru belum absen mengajar
                'sudah_isi_santri'    => $terisi->isNotEmpty(),
                'total_santri'        => $santri->count(),
                'santri'              => $santri,

                // ── Sesi kegiatan ────────────────────────────────────────────
                'libur_kegiatan'  => $kegiatan !== null,
                'nama_kegiatan'   => $kegiatan?->nama,
                'boleh_koreksi'   => $kegiatan !== null && $alasanKoreksi === null,
                'alasan_koreksi'  => $alasanKoreksi,

                // ── Jendela koreksi absensi santri oleh guru ─────────────────
                // Banyak guru lupa mengisi atau salah tekan. Roster boleh
                // diperbaiki selama sesinya masih dalam jendela JP; setelah itu
                // terkunci dan hanya admin yang bisa.
                'boleh_edit'      => $absensi !== null && $kegiatan === null
                    && $koreksi->alasanGuruTakBolehEdit($absensi, $tp) === null,
                'alasan_edit'     => $absensi !== null && $kegiatan === null
                    ? $koreksi->alasanGuruTakBolehEdit($absensi, $tp) : null,
                'batas_edit'      => $absensi !== null
                    ? $koreksi->batasEdit($absensi)?->format('H:i') : null,
            ],
        ]);
    }

    /**
     * POST /absensi/mengajar/koreksi-absensi
     * Guru memperbaiki absensi santri (dan materi) sesinya sendiri — HANYA
     * selama sesinya masih dalam jendela JP (jam_selesai + tenggang).
     *
     * Berlaku untuk semua jenis kelas: sekolah, pesantren, tahfidz, dan tahsin.
     * Semuanya menyimpan absensi di tabel yang sama, jadi aturannya pun satu.
     * Setelah jendela tutup, roster terkunci dan hanya admin yang bisa — itulah
     * batas "terkontrol"-nya.
     */
    public function koreksiAbsensiGuru(Request $request): JsonResponse
    {
        $request->validate([
            'absensi_mengajar_id' => 'required|exists:absensi_mengajar,id',
            'absensi'             => 'required|array|min:1',
            'absensi.*.santri_id' => 'required|integer|exists:santri,id',
            'absensi.*.status'    => 'required|in:hadir,telat,izin,sakit,alpha',
            'materi'              => 'nullable|string|max:500',
        ]);

        $tp = $request->user()->tenagaPendidik;
        $am = \App\Models\AbsensiMengajar::with(['jadwalMengajar.mataPelajaran', 'liburPembelajaran'])
            ->findOrFail($request->absensi_mengajar_id);

        $svc = app(\App\Services\KoreksiPembelajaranService::class);
        if ($alasan = $svc->alasanGuruTakBolehEdit($am, $tp)) {
            return response()->json([
                'success' => false, 'message' => $alasan, 'code' => 'DILUAR_JENDELA',
                'data' => ['batas_edit' => $svc->batasEdit($am)?->format('H:i')],
            ], 403);
        }

        $h = $svc->tulisRoster($am, $request->absensi, (int) $request->user()->id);

        // Materi ikut boleh diperbaiki: lupa mengisi jurnal sama lazimnya dengan
        // salah menandai kehadiran.
        if ($request->filled('materi')) {
            $am->update(['materi' => $request->materi]);
        }

        // Wali hanya dikabari untuk santri yang statusnya BERUBAH.
        $svc->kabariWali($am, $h['berubah']);

        $rekap = \App\Models\AbsensiSantri::where('absensi_mengajar_id', $am->id)
            ->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        $n = $h['diubah'] + $h['ditambah'];

        return response()->json([
            'success' => true,
            'message' => $n === 0 ? 'Tidak ada perubahan.'
                : "Absensi diperbarui: {$n} santri. Batas koreksi pukul "
                    . $svc->batasEdit($am)?->format('H:i') . '.',
            'data'    => [
                'diubah' => $h['diubah'], 'ditambah' => $h['ditambah'], 'tetap' => $h['tetap'],
                'rekap'  => $rekap, 'batas_edit' => $svc->batasEdit($am)?->format('H:i'),
            ],
        ]);
    }

    /**
     * POST /absensi/mengajar/koreksi-kegiatan
     * Koreksi roster sesi KEGIATAN (libur pembelajaran) oleh guru pendamping.
     *
     * Dipisah dari absen-santri biasa karena aturannya berbeda:
     *   - absen santri biasa  : sekali simpan lalu TERKUNCI (integritas KBM);
     *   - roster kegiatan     : ditulis sistem semua hadir, lalu boleh dibetulkan
     *                           berulang selama periode gajinya belum terkunci.
     *
     * WA ke wali hanya dikirim untuk baris yang BERUBAH — baris 'hadir' buatan
     * sistem tidak pernah mengirim apa pun (satu hari kegiatan bisa ratusan pesan).
     */
    public function koreksiRosterKegiatan(Request $request): JsonResponse
    {
        $request->validate([
            'absensi_mengajar_id' => 'required|exists:absensi_mengajar,id',
            'absensi'             => 'required|array|min:1',
            'absensi.*.santri_id' => 'required|integer|exists:santri,id',
            'absensi.*.status'    => 'required|in:hadir,telat,izin,sakit,alpha',
        ]);

        $tp = $request->user()->tenagaPendidik;
        $am = \App\Models\AbsensiMengajar::with(['jadwalMengajar.mataPelajaran', 'liburPembelajaran'])
            ->findOrFail($request->absensi_mengajar_id);

        $libur  = app(\App\Services\LiburMengajarService::class);
        $alasan = $libur->alasanTakBolehKoreksi($am, $tp);
        if ($alasan !== null) {
            return response()->json(['success' => false, 'message' => $alasan], 403);
        }

        $hasil = $libur->koreksiRoster($am, $request->absensi, (int) $request->user()->id);

        // Hanya perubahan yang dikabarkan ke wali; aturan anti-ganda ada di service.
        if ($hasil['berubah']->isNotEmpty()) {
            $tgl = $am->tanggal instanceof \Carbon\Carbon
                ? $am->tanggal->toDateString() : (string) $am->tanggal;
            app(\App\Services\KehadiranSantriService::class)->kirimWa(
                $hasil['berubah'],
                $am->liburPembelajaran?->nama ?? 'Kegiatan',
                $tgl
            );
        }

        $rekap = \App\Models\AbsensiSantri::where('absensi_mengajar_id', $am->id)
            ->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return response()->json([
            'success' => true,
            'message' => $hasil['diubah'] + $hasil['ditambah'] === 0
                ? 'Tidak ada perubahan.'
                : 'Koreksi tersimpan: ' . ($hasil['diubah'] + $hasil['ditambah']) . ' santri diperbarui.',
            'data'    => [
                'diubah'   => $hasil['diubah'],
                'ditambah' => $hasil['ditambah'],
                'tetap'    => $hasil['tetap'],
                'rekap'    => $rekap,
            ],
        ]);
    }

    /**
     * POST /absensi/mengajar/absen-santri
     * Simpan absensi santri untuk satu sesi mengajar (absensi_mengajar_id) +
     * opsi memperbarui materi/jurnal. Idempoten (updateOrCreate per santri).
     */
    public function absenSantri(Request $request): JsonResponse
    {
        $request->validate([
            'absensi_mengajar_id'  => 'required|exists:absensi_mengajar,id',
            'absensi'              => 'required|array|min:1',
            'absensi.*.santri_id'  => 'required|integer|exists:santri,id',
            'absensi.*.status'     => 'required|in:hadir,telat,izin,sakit,alpha',
            'materi'               => 'nullable|string|max:500',
        ]);

        $tp = $request->user()->tenagaPendidik;
        if (!$tp) {
            return response()->json(['success' => false, 'message' => 'Data tenaga pendidik tidak ditemukan.'], 404);
        }

        $absensi = \App\Models\AbsensiMengajar::with('jadwalMengajar.mataPelajaran')->findOrFail($request->absensi_mengajar_id);

        // Guru inval boleh mengabsen santri sesi yang ia gantikan. Dulu pintu ini
        // hanya menerima guru asli, sehingga SELURUH sesi inval tidak pernah punya
        // absensi santri (September 2026: 24 sesi diajar pengganti, 0 ber-roster).
        $pengganti = new \App\Services\PenggantiMengajarService();
        $sebagaiInval = $pengganti->milikInval($absensi, $tp->id);
        if ($absensi->tenaga_pendidik_id !== $tp->id && !$sebagaiInval) {
            return response()->json(['success' => false, 'message' => 'Sesi mengajar ini bukan milik Anda.'], 403);
        }
        // Guru asli tidak boleh mendahului inval — roster hanya bisa disimpan sekali.
        if (!$sebagaiInval && $absensi->status === 'pengganti') {
            return response()->json(['success' => false,
                'message' => 'Sesi ini sedang diinval — absensi santri diisi oleh guru pengganti.'], 422);
        }
        if ($sebagaiInval) {
            if (!$pengganti->sudahDiisiInval($absensi)) {
                return response()->json(['success' => false,
                    'message' => 'Isi absen pengganti (foto & jurnal) dulu, baru absensi santri.'], 422);
            }
            try {
                $pengganti->pastikanJamInval($absensi);
            } catch (\DomainException $e) {
                return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'DILUAR_JAM'], 422);
            }
        }

        // Kunci: absensi santri hanya boleh disimpan SEKALI. Setelah tersimpan,
        // tidak dapat diperbarui lagi (final) demi integritas data kehadiran.
        if (\App\Models\AbsensiSantri::where('absensi_mengajar_id', $absensi->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Absensi santri sesi ini sudah dikunci dan tidak dapat diubah lagi.',
                'code'    => 'ABSENSI_TERKUNCI',
            ], 422);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $absensi) {
            foreach ($request->absensi as $row) {
                \App\Models\AbsensiSantri::create([
                    'absensi_mengajar_id' => $absensi->id,
                    'santri_id'           => $row['santri_id'],
                    'status'              => $row['status'],
                ]);
            }
            if ($request->filled('materi')) {
                $absensi->update(['materi' => $request->materi]);
            }
        });

        // Fase A — kirim santri "telat" ke RamahAnak (batch, idempotent). Aman bila gagal.
        app(\App\Services\EducationTelatSync::class)->pushSesi(
            $absensi,
            $absensi->jadwalMengajar?->mataPelajaran?->nama ?? 'KBM',
            "{$request->user()->name} (NBM {$tp->nbm})",
        );

        // Notifikasi WA wali per santri (aturan anti-ganda ada di service).
        $tglAjr = $absensi->tanggal instanceof \Carbon\Carbon
            ? $absensi->tanggal->toDateString() : (string) $absensi->tanggal;
        app(\App\Services\KehadiranSantriService::class)->kirimWa(
            \App\Models\AbsensiSantri::where('absensi_mengajar_id', $absensi->id)->get(),
            $absensi->jadwalMengajar?->mataPelajaran?->nama ?? 'KBM',
            $tglAjr
        );

        $rekap = \App\Models\AbsensiSantri::where('absensi_mengajar_id', $absensi->id)
            ->selectRaw('status, COUNT(*) as jml')->groupBy('status')->pluck('jml', 'status');

        return response()->json([
            'success' => true,
            'message' => 'Absensi santri tersimpan.',
            'data'    => [
                'absensi_mengajar_id' => $absensi->id,
                'hadir' => (int) ($rekap['hadir'] ?? 0),
                'telat' => (int) ($rekap['telat'] ?? 0),
                'izin'  => (int) ($rekap['izin'] ?? 0),
                'sakit' => (int) ($rekap['sakit'] ?? 0),
                'alpha' => (int) ($rekap['alpha'] ?? 0),
                'total' => (int) $rekap->sum(),
            ],
        ]);
    }

    private function formatAbsensiMengajar(\App\Models\AbsensiMengajar $a, $jadwal): array
    {
        return [
            'id'               => $a->id,
            'jadwal_id'        => $a->jadwal_mengajar_id,
            'tanggal'          => $a->tanggal?->toDateString(),
            'mata_pelajaran'   => $jadwal?->mataPelajaran?->nama ?? '—',
            'kelas'            => $jadwal?->kelas ?? '—',
            'jam_mulai'        => $jadwal?->jam_mulai,
            'jam_selesai'      => $jadwal?->jam_selesai,
            'jumlah_jp'        => $jadwal?->jumlah_jp,
            'jam_mulai_aktual' => $a->jam_mulai_aktual
                ? Carbon::parse($a->jam_mulai_aktual)->format('H:i') : null,
            'jp_terlaksana'    => $a->jp_terlaksana,
            'status'           => $a->status,
            'materi'           => $a->materi,
            'foto_url'         => $a->foto_mengajar
                ? asset('storage/'.$a->foto_mengajar) : null,
            'sudah_buka_jurnal'=> $a->sudah_buka_jurnal ?? false,
        ];
    }

    // ══════════════════════════════════════════════════════════════════════════
    // HELPER
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Deteksi izin/cuti yang sudah disetujui dan aktif pada tanggal tertentu.
     * Return array info izin, atau null jika tidak ada.
     *
     * status_absensi: 'dinas_luar' | 'sakit' | 'izin' (dari PengajuanIzin::getStatusAbsensi())
     */
    private function deteksiIzinAktif(int $tpId, string $tanggal): ?array
    {
        $izin = \App\Models\PengajuanIzin::where('tenaga_pendidik_id', $tpId)
            ->where('status', 'disetujui')
            ->where('is_sementara', false)   // izin sementara TIDAK memengaruhi absen harian/check-in
            ->where('is_datang_terlambat', false)   // datang terlambat: guru tetap hadir/check-in normal
            ->where('tanggal_mulai', '<=', $tanggal)
            ->where('tanggal_selesai', '>=', $tanggal)
            ->with('jenisPengajuan')
            ->first();

        if (!$izin) return null;

        return [
            'ada'            => true,
            'jenis'          => $izin->jenisPengajuan?->nama ?? 'Izin',
            'kategori'       => $izin->jenisPengajuan?->kategori ?? 'izin',
            'status_absensi' => $izin->getStatusAbsensi(),
            'tanggal_mulai'  => $izin->tanggal_mulai?->toDateString(),
            'tanggal_selesai'=> $izin->tanggal_selesai?->toDateString(),
        ];
    }

    private function formatAbsensi(AbsensiHarian $a): array
    {
        $menit          = (int) ($a->menit_terlambat ?? 0);
        $jam            = (int) floor($menit / 60);
        $menitSisa      = $menit % 60;
        $labelTerlambat = $menit === 0
            ? 'Tepat waktu'
            : ($jam > 0 ? "{$jam} jam {$menitSisa} menit" : "{$menit} menit");

        // Hitung durasi kerja jika sudah checkout
        $durasiMenit = null;
        $durasiLabel = null;
        if ($a->jam_masuk && $a->jam_pulang) {
            $masuk       = Carbon::parse($a->tanggal?->toDateString() . ' ' . $a->jam_masuk);
            $pulang      = Carbon::parse($a->tanggal?->toDateString() . ' ' . $a->jam_pulang);
            $durasiMenit = (int) $masuk->diffInMinutes($pulang);
            $dJam        = (int) floor($durasiMenit / 60);
            $dMenit      = $durasiMenit % 60;
            $durasiLabel = "{$dJam} jam {$dMenit} menit";
        }

        return [
            'id'               => $a->id,
            'tanggal'          => $a->tanggal?->toDateString(),
            'jam_masuk'        => $a->jam_masuk
                ? Carbon::parse($a->jam_masuk)->format('H:i') : null,
            'jam_pulang'       => $a->jam_pulang
                ? Carbon::parse($a->jam_pulang)->format('H:i') : null,
            'status'           => $a->status,
            'menit_terlambat'  => $menit,
            'label_terlambat'  => $labelTerlambat,
            'durasi_menit'     => $durasiMenit,
            'durasi_label'     => $durasiLabel,
            'keterangan'       => $a->keterangan,
            'is_koreksi'       => $a->is_koreksi ?? false,
            // Foto
            'foto_masuk_url'   => $a->foto_masuk
                ? asset('storage/' . $a->foto_masuk)  : null,
            'foto_pulang_url'  => $a->foto_pulang
                ? asset('storage/' . $a->foto_pulang) : null,
            // Koordinat
            'lat_masuk'        => $a->lat_masuk,
            'lng_masuk'        => $a->lng_masuk,
            'akurasi_masuk'    => $a->akurasi_masuk,
            'akurasi_pulang'   => $a->akurasi_pulang,
            'lat_pulang'       => $a->lat_pulang,
            'lng_pulang'       => $a->lng_pulang,
            // Checkout luar lokasi (penanda + alasan, untuk audit/monitoring)
            'pulang_luar_lokasi' => (bool) ($a->pulang_luar_lokasi ?? false),
            'alasan_pulang'      => $a->alasan_pulang,
            'jarak_pulang_meter' => $a->jarak_pulang_meter,
            // Validasi lokasi
            'validasi_lokasi'  => $a->validasi_lokasi,
            'jarak_meter'      => $a->jarak_meter,
            'nama_wifi'        => $a->nama_wifi,
        ];
    }
}