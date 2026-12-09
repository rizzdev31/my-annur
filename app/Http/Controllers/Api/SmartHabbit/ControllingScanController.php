<?php

namespace App\Http\Controllers\Api\SmartHabbit;

use App\Http\Controllers\Controller;
use App\Models\ControllingAbsensi;
use App\Models\ControllingPeriode;
use App\Models\ControllingSesi;
use App\Services\ControllingService;
use App\Services\TimezoneHelper;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * Endpoint scan Smart Controlling — DEVICE-AGNOSTIC (web kiosk / ESP32-CAM).
 * Proteksi via middleware device.token (header X-Device-Token). Bukan auth user.
 */
class ControllingScanController extends Controller
{
    /**
     * GET /controlling/aktif — sesi yang SEDANG DIBUKA petugas (untuk UI kiosk).
     *
     * Bukan lagi "window jam yang kebetulan sedang berjalan" (T7). Sejak window
     * dibuka-ditutup manusia, satu-satunya tempat kartu boleh menulis adalah
     * sesi berstatus `berjalan` — jadi itu juga yang ditampilkan, lengkap
     * dengan kemajuannya supaya petugas kiosk tahu berapa yang belum.
     */
    public function aktif(): JsonResponse
    {
        $now   = TimezoneHelper::now();
        $today = $now->toDateString();

        $sesi = ControllingSesi::with(['jadwal', 'kegiatan'])
            ->whereDate('tanggal', $today)->where('status', 'berjalan')
            ->get();

        $hitung = ControllingAbsensi::whereIn('sesi_id', $sesi->pluck('id'))
            ->selectRaw('sesi_id, SUM(status = \'belum\') belum, COUNT(*) total')
            ->groupBy('sesi_id')->get()->keyBy('sesi_id');

        $data = $sesi->map(function ($se) use ($now, $hitung) {
            $ambang = (int) ($se->jadwal->ambang_telat_menit ?? 0);
            // Patokan telat: dibuka_pada + ambang (bukan jam_mulai) — jamaah
            // yang mulai terlambat tidak membuat semua orang telat.
            $batasHadir = ($se->dibuka_pada ?: $now)->copy()->addMinutes($ambang);
            $h = $hitung->get($se->id);

            return [
                'sesi_id'     => $se->id,
                'jadwal_id'   => $se->jadwal_id,
                'kegiatan_id' => $se->kegiatan_id,
                'nama'        => $se->kegiatan?->nama ?? '—',
                'jenis'       => $se->kegiatan?->jenis,
                'lingkup'     => $se->lingkup,
                'tempat'      => $se->kegiatan?->tempat,
                'jam_mulai'   => substr((string) $se->jadwal?->jam_mulai, 0, 5),
                'jam_selesai' => substr((string) $se->jadwal?->jam_selesai, 0, 5),
                'dibuka_pada' => $se->dibuka_pada?->format('H:i'),
                'fase'        => $now->lte($batasHadir) ? 'hadir' : 'telat',
                'batas_hadir' => $batasHadir->format('H:i'),
                'ambang_menit'=> $ambang,
                'belum'       => (int) ($h->belum ?? 0),
                'total'       => (int) ($h->total ?? 0),
                'is_uji'      => (bool) $se->is_uji,
            ];
        })->values();

        return response()->json(['success' => true, 'data' => [
            'periode'  => ControllingPeriode::untukTanggal($today)?->nama,
            'tanggal'  => $today,
            'kegiatan' => $data,
        ]]);
    }

    /** POST /controlling/scan — { nip, kegiatan_id?, petugas? } — device kiosk/ESP32. */
    public function scan(Request $request): JsonResponse
    {
        $request->validate([
            'nip'         => 'required|string|max:50',
            'kegiatan_id' => 'nullable|integer',
            'petugas'     => 'nullable|string|max:100',
        ]);

        return $this->proses(
            trim($request->nip),
            $request->kegiatan_id ? (int) $request->kegiatan_id : null,
            $request->petugas ?: 'device-scan'
        );
    }

    /**
     * POST /smart-habbit/controlling/scan — fallback via HP guru (auth Bearer).
     * Petugas diturunkan dari user login (anti-spoof), bukan dari body.
     */
    public function scanGuru(Request $request): JsonResponse
    {
        $request->validate([
            'nip'         => 'required|string|max:50',
            'kegiatan_id' => 'nullable|integer',
        ]);

        $tp   = $request->user()->tenagaPendidik;
        $nama = $request->user()->name ?? 'Guru';
        $petugas = $tp ? "{$nama} (NBM {$tp->nbm})" : $nama;

        return $this->proses(
            trim($request->nip),
            $request->kegiatan_id ? (int) $request->kegiatan_id : null,
            $petugas
        );
    }

    /** Jalankan scan via service + bentuk respons seragam. */
    private function proses(string $nip, ?int $kegiatanId, string $petugas): JsonResponse
    {
        try {
            $hasil = app(ControllingService::class)->scan($nip, $kegiatanId, $petugas);
        } catch (\DomainException $e) {
            $code = in_array($e->getCode(), [404, 422], true) ? $e->getCode() : 422;
            return response()->json(['success' => false, 'message' => $e->getMessage()], $code);
        }

        $label = ['hadir' => 'HADIR', 'telat' => 'TELAT', 'izin' => 'IZIN',
                  'sakit' => 'SAKIT', 'alpha' => 'ALPHA'][$hasil['status']] ?? $hasil['status'];
        $msg = $hasil['sudah_absen']
            ? "{$hasil['santri']['nama']} sudah absen ({$label}) untuk {$hasil['kegiatan']}."
            : "{$hasil['santri']['nama']} — {$label} · {$hasil['kegiatan']}.";

        return response()->json(['success' => true, 'message' => $msg, 'data' => $hasil]);
    }
}
