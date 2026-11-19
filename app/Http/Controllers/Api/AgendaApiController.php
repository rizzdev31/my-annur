<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Services\AgendaSantriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agenda Santri — pintu PWA guru.
 *
 * Guru yang DITUGASKAN pada sebuah agenda memindai kehadiran wali dari HP.
 * Berguna justru di tempat yang tidak ada komputernya: gerbang saat
 * penjengukan, pintu aula saat wisuda.
 *
 * Seluruh keputusan dipegang AgendaSantriService — pintu ini dan layar admin
 * memanggil `pindai()` yang sama persis, sehingga mustahil keduanya
 * berperilaku berbeda terhadap QR yang sama. Yang berbeda hanya siapa yang
 * boleh masuk, dan itu pun diputuskan `bolehMemindai()`, bukan di sini.
 */
class AgendaApiController extends Controller
{
    /** GET /api/agenda — agenda yang boleh dipindai guru ini. */
    public function index(Request $request): JsonResponse
    {
        $u = $request->user();
        $tp = $u->tenagaPendidik;

        $q = Agenda::query()->with('petugas')->whereIn('status', [
            AgendaSantriService::TERBIT, AgendaSantriService::SELESAI,
        ]);

        // Superadmin/admin berhak modul melihat semuanya; guru biasa hanya
        // agenda tempat ia ditugaskan. Disaring di query, bukan setelah
        // diambil — daftar agenda bisa panjang setelah beberapa semester.
        if (!$u->isSuperAdmin() && !$u->bolehModul('agenda_santri')) {
            if (!$tp) {
                return response()->json(['success' => true, 'data' => [], 'total' => 0]);
            }
            $q->whereHas('petugas', fn ($p) => $p->where('tenaga_pendidik_id', $tp->id));
        }

        $daftar = $q->terurut()->limit(50)->get()->map(fn ($a) => [
            'id'            => $a->id,
            'judul'         => $a->judul,
            'jenis'         => $a->jenis,
            'penjengukan'   => $a->penjengukan(),
            'lokasi'        => $a->lokasi,
            'tanggal'       => $a->tanggal?->toDateString(),
            'tanggal_teks'  => $a->tanggal?->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'jam_mulai'     => $a->jam_mulai ? substr($a->jam_mulai, 0, 5) : null,
            'jam_selesai'   => $a->jam_selesai ? substr($a->jam_selesai, 0, 5) : null,
            'batas_kembali' => $a->batas_kembali ? substr($a->batas_kembali, 0, 5) : null,
            'status'        => $a->status,
            'bisa_pindai'   => $a->terbit(),
            'rekap'         => AgendaSantriService::rekap($a),
        ]);

        return response()->json([
            'success' => true,
            'data'    => $daftar->all(),
            'total'   => $daftar->count(),
        ]);
    }

    /** POST /api/agenda/{agenda}/pindai */
    public function pindai(Request $request, Agenda $agenda): JsonResponse
    {
        $d = $request->validate([
            'kode'               => 'required|string|max:120',
            'penjemput_nama'     => 'nullable|string|max:100',
            'penjemput_hubungan' => 'nullable|string|max:40',
            'catatan'            => 'nullable|string|max:255',
        ]);

        if (!AgendaSantriService::bolehMemindai($agenda, $request->user())) {
            return response()->json([
                'ok'    => false,
                'pesan' => 'Anda tidak ditugaskan pada agenda ini.',
                'kode'  => 'TIDAK_BERHAK',
            ], 403);
        }

        $h = AgendaSantriService::pindai($agenda, $d['kode'], $request->user(), $d);

        return response()->json([
            'ok'      => $h['ok'],
            'pesan'   => $h['pesan'],
            'kode'    => $h['kode'],
            'peserta' => $h['peserta'] ? [
                'santri'  => $h['peserta']->santri?->nama_lengkap,
                'nisn'    => $h['peserta']->santri?->nip,
                'status'  => $h['peserta']->status,
                'jemput'  => $h['peserta']->waktu_jemput?->format('H:i'),
                'kembali' => $h['peserta']->waktu_kembali?->format('H:i'),
                'telat'   => $h['peserta']->terlambat_menit,
            ] : null,
            'rekap' => AgendaSantriService::rekap($agenda->refresh()),
        ]);
    }
}
