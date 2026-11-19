<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Models\Prestasi;
use App\Services\PrestasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Prestasi Santri — pintu wali.
 *
 * Read-only. Yang dikirim hanya prestasi yang santrinya memang tercatat
 * sebagai penerima; prestasi tim ikut tampil utuh beserta nama anggota
 * lainnya, dengan penanda `ini_dia` pada ananda sendiri — supaya wali
 * langsung melihat anaknya di antara nama-nama satu tim.
 */
class PrestasiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $santri = $request->user();

        $daftar = Prestasi::milikSantri($santri->id)
            ->with(['santri:id,nama_lengkap,nip', 'foto', 'pencatat:id,name'])
            ->terurut()
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $daftar->map(fn ($p) => PrestasiService::bentuk($p, $santri->id))->all(),
            'rekap'   => PrestasiService::rekapSantri($santri->id),
        ]);
    }
}
