<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prestasi;
use App\Models\Santri;
use App\Services\PrestasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Prestasi Santri — pintu PWA guru.
 *
 * Gunanya satu: mencatat prestasi SAAT ITU JUGA, di lokasi lomba, selagi
 * fotonya masih ada di galeri HP. Prestasi yang ditunda pencatatannya
 * sampai kembali ke kantor sering tidak pernah tercatat sama sekali.
 *
 * Menyimpannya lewat PrestasiService — pintu yang sama dengan layar admin —
 * jadi foto tetap dikompres, wali tetap diberi tahu, dan prestasi tim tetap
 * satu baris untuk semua anggotanya.
 */
class PrestasiApiController extends Controller
{
    /** GET /api/v1/prestasi — daftar untuk guru (yang dicatatnya sendiri dulu). */
    public function index(Request $request): JsonResponse
    {
        $u = $request->user();

        $daftar = Prestasi::with(['santri:id,nama_lengkap,nip', 'foto', 'pencatat:id,name'])
            ->terurut()->limit(60)->get();

        return response()->json([
            'success' => true,
            'data'    => $daftar->map(fn ($p) => PrestasiService::bentuk($p))->all(),
            // Dipisah supaya guru bisa cepat menemukan catatannya sendiri
            // untuk disunting, tanpa menyaring daftar panjang di HP.
            'milik_saya' => $daftar->where('dicatat_oleh', $u->id)
                ->map(fn ($p) => $p->id)->values()->all(),
        ]);
    }

    /** GET /api/v1/prestasi/opsi — bahan formulir. */
    public function opsi(Request $request): JsonResponse
    {
        return response()->json([
            'success'   => true,
            'kategori'  => PrestasiService::LABEL_KATEGORI,
            'tingkat'   => PrestasiService::LABEL_TINGKAT,
            'peringkat' => PrestasiService::LABEL_PERINGKAT,
            'maks_foto' => PrestasiService::MAKS_FOTO,
            'santri'    => Santri::where('is_aktif', true)->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap', 'nip'])
                ->map(fn ($x) => ['id' => $x->id, 'nama' => $x->nama_lengkap, 'nisn' => $x->nip]),
        ]);
    }

    /** POST /api/v1/prestasi */
    public function store(Request $request): JsonResponse
    {
        if (!PrestasiService::bolehMencatat($request->user())) {
            return response()->json(['success' => false, 'message' => 'Anda tidak berhak mencatat prestasi.'], 403);
        }

        $d = $request->validate([
            'judul'         => 'required|string|max:180',
            'deskripsi'     => 'nullable|string|max:3000',
            'kategori'      => 'required|in:' . implode(',', PrestasiService::KATEGORI),
            'tingkat'       => 'required|in:' . implode(',', PrestasiService::TINGKAT),
            'peringkat'     => 'required|in:' . implode(',', PrestasiService::PERINGKAT),
            'penyelenggara' => 'nullable|string|max:150',
            'tempat'        => 'nullable|string|max:150',
            'tanggal'       => 'required|date',
            'santri'        => 'required|array|min:1',
            'santri.*'      => 'integer|exists:santri,id',
            'foto'          => 'array|max:' . PrestasiService::MAKS_FOTO,
            'foto.*'        => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'sertifikat'    => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
        ], [
            'santri.required' => 'Pilih minimal satu santri penerima prestasi.',
        ]);

        $h = PrestasiService::simpan(
            null,
            collect($d)->only(['judul', 'deskripsi', 'kategori', 'tingkat', 'peringkat',
                               'penyelenggara', 'tempat', 'tanggal'])->all(),
            $d['santri'],
            ['foto' => $request->file('foto', []), 'sertifikat' => $request->file('sertifikat')],
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => sprintf('Prestasi tersimpan untuk %d santri. %d wali diberi tahu.',
                $h['santri_baru'], $h['notifikasi']),
            'data'    => PrestasiService::bentuk($h['prestasi']->fresh(['santri', 'foto', 'pencatat'])),
        ]);
    }

    /** DELETE /api/v1/prestasi/{prestasi} — hanya pencatatnya atau admin. */
    public function destroy(Request $request, Prestasi $prestasi): JsonResponse
    {
        if (!PrestasiService::bolehMengubah($prestasi, $request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya pencatatnya atau admin yang boleh menghapus prestasi ini.',
            ], 403);
        }

        PrestasiService::hapus($prestasi);

        return response()->json(['success' => true, 'message' => 'Prestasi dihapus.']);
    }
}
