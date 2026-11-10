<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Models\NotifikasiSantri;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lonceng notifikasi wali santri.
 *
 * Kembaran NotifikasiApiController (staf), tapi berkunci pada santri_id
 * karena wali bukan user. Pola yang sama dipakai lonceng admin: layar
 * menjaring berkala, jumlah belum terbaca dipisah supaya pengambilannya
 * murah.
 */
class NotifikasiController extends Controller
{
    /** GET /notifikasi — daftar + jumlah belum terbaca. */
    public function index(Request $request): JsonResponse
    {
        $s = $request->user();

        $rows = NotifikasiSantri::where('santri_id', $s->id)
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn($n) => [
                'id'      => $n->id,
                'judul'   => $n->judul,
                'pesan'   => $n->pesan,
                'tipe'    => $n->tipe,
                'dibaca'  => (bool) $n->sudah_dibaca,
                'data'    => $n->data,
                'waktu'   => $n->created_at?->locale('id')->isoFormat('D MMM YYYY, HH:mm'),
                // "2 jam lalu" lebih mudah dicerna daripada cap waktu saat
                // notifikasinya baru; tanggal penuh tetap dikirim untuk yang lama.
                'relatif' => $n->created_at?->locale('id')->diffForHumans(),
            ]);

        return response()->json(['success' => true, 'data' => [
            'rows'          => $rows,
            'belum_dibaca'  => NotifikasiSantri::where('santri_id', $s->id)->belumDibaca()->count(),
        ]]);
    }

    /** GET /notifikasi/jumlah — hanya angka, untuk penjaringan lonceng. */
    public function jumlah(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => [
            'belum_dibaca' => NotifikasiSantri::where('santri_id', $request->user()->id)
                ->belumDibaca()->count(),
        ]]);
    }

    /** POST /notifikasi/{notifikasi}/baca */
    public function baca(Request $request, NotifikasiSantri $notifikasi): JsonResponse
    {
        // Penjaga kepemilikan: pengikatan rute hanya memuat baris, tidak
        // memeriksa pemiliknya.
        if ($notifikasi->santri_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Bukan notifikasi Anda.'], 403);
        }

        if (!$notifikasi->sudah_dibaca) {
            $notifikasi->update(['sudah_dibaca' => true, 'dibaca_pada' => now()]);
        }

        return response()->json(['success' => true]);
    }

    /** POST /notifikasi/baca-semua */
    public function bacaSemua(Request $request): JsonResponse
    {
        $n = NotifikasiSantri::where('santri_id', $request->user()->id)->belumDibaca()
            ->update(['sudah_dibaca' => true, 'dibaca_pada' => now()]);

        return response()->json(['success' => true, 'data' => ['ditandai' => $n]]);
    }
}
