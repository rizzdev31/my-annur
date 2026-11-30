<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\JenisPotongan;
use App\Models\PotonganGuru;
use App\Models\TenagaPendidik;
use App\Services\PotonganGuruService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Potongan gaji MURNI per-guru (terpisah dari absensi/mengajar).
 * Item (jenis_potongan) dikelola admin; nominal diisi per guru.
 */
class PotonganController extends Controller
{
    public function index()
    {
        // Total potongan aktif per guru (untuk daftar).
        $total = PotonganGuru::where('is_aktif', true)
            ->whereHas('jenis', fn ($q) => $q->where('is_aktif', true))
            ->select('tenaga_pendidik_id', DB::raw('SUM(nominal) as total'))
            ->groupBy('tenaga_pendidik_id')->pluck('total', 'tenaga_pendidik_id');

        // Daftarnya TIDAK boleh hanya guru aktif. Potongan tetap dipotong selama
        // barisnya aktif, apa pun status kepegawaiannya: Widiyanti (cuti_sakit)
        // dipotong Rp 300.000 di slip September DAN Oktober sementara namanya
        // tidak pernah muncul di layar ini, jadi nominalnya tak bisa diubah atau
        // dihentikan. Siapa pun yang masih punya potongan aktif wajib terlihat.
        $masihDipotong = $total->keys()->map(fn ($id) => (int) $id)->all();

        $guru = TenagaPendidik::with(['user:id,name,foto', 'jabatan:id,nama_jabatan'])
            ->where(fn ($q) => $q->whereIn('id', TenagaPendidik::aktif()->select('id'))
                ->orWhereIn('id', $masihDipotong))
            ->get()->map(fn ($g) => [
                'id'      => $g->id,
                'nama'    => $g->user?->name ?? ('Guru #' . $g->id),
                'foto'    => $g->user?->foto ? asset('storage/' . $g->user->foto) : null,
                'jabatan' => $g->jabatan?->nama_jabatan ?? '-',
                'total'   => (float) ($total[$g->id] ?? 0),
                // Ditandai supaya admin tahu kenapa nama ini ada di sini.
                'aktif'   => (bool) $g->is_aktif,
                'status'  => $g->is_aktif ? null
                    : ucfirst(str_replace('_', ' ', (string) ($g->status_kepegawaian ?? 'nonaktif'))),
            ])->sortBy('nama')->values();

        return Inertia::render('Admin/SmartPayroll/Potongan/Index', [
            'jenis' => JenisPotongan::urut()->get()->map(fn ($j) => $this->formatJenis($j)),
            'guru'  => $guru,
        ]);
    }

    /** GET potongan/guru/{guru} — nominal guru per item (untuk form). */
    public function guru(TenagaPendidik $tenagaPendidik): JsonResponse
    {
        $nominal = PotonganGuru::where('tenaga_pendidik_id', $tenagaPendidik->id)
            ->whereNotNull('jenis_potongan_id')
            ->pluck('nominal', 'jenis_potongan_id');

        $items = JenisPotongan::aktif()->urut()->get()->map(fn ($j) => [
            'jenis_id' => $j->id,
            'nama'     => $j->nama,
            'kategori' => $j->kategori,
            'nominal'  => (float) ($nominal[$j->id] ?? 0),
        ]);

        $svc = app(PotonganGuruService::class);
        $khusus = PotonganGuru::where('tenaga_pendidik_id', $tenagaPendidik->id)
            ->whereNull('jenis_potongan_id')
            ->orderBy('id')->get()
            ->map(fn ($p) => $svc->ringkas($p))->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'guru'   => ['id' => $tenagaPendidik->id, 'nama' => $tenagaPendidik->user?->name],
                'items'  => $items,
                'khusus' => $khusus,
            ],
        ]);
    }

    /**
     * POST potongan/guru/{guru}/khusus — potongan milik guru ini saja.
     *
     * Dipisah dari simpanGuru(): yang itu menyimpan GRID jenis umum dan
     * menghapus baris bernominal 0. Potongan khusus punya nama, batas
     * tagihan, dan catatan sendiri — memaksanya masuk grid yang sama hanya
     * akan membuat keduanya saling menghapus.
     */
    public function storeKhusus(Request $request, TenagaPendidik $tenagaPendidik): JsonResponse
    {
        $d = $request->validate([
            'nama'          => 'required|string|max:120',
            'nominal'       => 'required|numeric|min:1|max:99999999',
            'total_tagihan' => 'nullable|numeric|min:0|max:999999999',
            'mulai_tanggal' => 'nullable|date',
            'catatan'       => 'nullable|string|max:255',
        ], [], ['nama' => 'nama potongan', 'nominal' => 'potongan per bulan']);

        if (!empty($d['total_tagihan']) && $d['total_tagihan'] < $d['nominal']) {
            return response()->json([
                'success' => false,
                'message' => 'Total tagihan tidak boleh lebih kecil daripada potongan sebulan.',
            ], 422);
        }

        $p = PotonganGuru::create([
            'tenaga_pendidik_id' => $tenagaPendidik->id,
            'jenis_potongan_id'  => null,
            'nama'               => trim($d['nama']),
            'nominal'            => $d['nominal'],
            'total_tagihan'      => $d['total_tagihan'] ?: null,
            // Bawaan HARI INI, bukan null. Null berarti "berlaku sejak kapan
            // pun", dan karena tidak ada periode yang terkunci di sistem ini,
            // itu membuat potongan baru bisa mengubah slip lama yang sudah
            // terbit begitu periodenya dihitung ulang.
            'mulai_tanggal'      => $d['mulai_tanggal'] ?? now()->toDateString(),
            'catatan'            => $d['catatan'] ?? null,
            'is_aktif'           => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Potongan khusus ditambahkan.',
            'data'    => app(PotonganGuruService::class)->ringkas($p),
        ]);
    }

    /** PUT potongan/khusus/{potongan} — ubah nominal/batas/catatan. */
    public function updateKhusus(Request $request, PotonganGuru $potongan): JsonResponse
    {
        if (! $potongan->is_khusus) {
            return response()->json(['success' => false, 'message' => 'Baris ini bukan potongan khusus.'], 422);
        }

        $d = $request->validate([
            'nama'          => 'required|string|max:120',
            'nominal'       => 'required|numeric|min:1|max:99999999',
            'total_tagihan' => 'nullable|numeric|min:0|max:999999999',
            'mulai_tanggal' => 'nullable|date',
            'catatan'       => 'nullable|string|max:255',
            'is_aktif'      => 'nullable|boolean',
        ]);

        $svc      = app(PotonganGuruService::class);
        $terbayar = $svc->terbayar($potongan);

        // Batas tidak boleh turun di bawah yang SUDAH dipotong: angka itu ada
        // di slip yang sudah terbit, dan menurunkannya membuat sisa menjadi
        // negatif — guru terlihat kelebihan bayar atas utang yang tidak ada.
        if (!empty($d['total_tagihan']) && $d['total_tagihan'] < $terbayar) {
            return response()->json([
                'success' => false,
                'message' => 'Total tagihan tidak boleh di bawah yang sudah dipotong (Rp '
                    . number_format($terbayar, 0, ',', '.') . ').',
            ], 422);
        }

        $potongan->update([
            'nama'          => trim($d['nama']),
            'nominal'       => $d['nominal'],
            'total_tagihan' => $d['total_tagihan'] ?: null,
            'mulai_tanggal' => $d['mulai_tanggal'] ?? $potongan->mulai_tanggal,
            'catatan'       => $d['catatan'] ?? null,
            'is_aktif'      => $d['is_aktif'] ?? $potongan->is_aktif,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Potongan khusus diperbarui.',
            'data'    => $svc->ringkas($potongan->fresh()),
        ]);
    }

    /**
     * DELETE potongan/khusus/{potongan} — hapus.
     *
     * Yang sudah pernah dipotong TIDAK dihapus, hanya dinonaktifkan: baris
     * slip yang terbit menunjuk ke id ini, dan membuangnya membuat riwayat
     * "sudah terbayar" hilang sehingga sisa tagihan melonjak kembali.
     */
    public function destroyKhusus(PotonganGuru $potongan): JsonResponse
    {
        if (! $potongan->is_khusus) {
            return response()->json(['success' => false, 'message' => 'Baris ini bukan potongan khusus.'], 422);
        }

        $terbayar = app(PotonganGuruService::class)->terbayar($potongan);

        if ($terbayar > 0) {
            $potongan->update(['is_aktif' => false]);

            return response()->json([
                'success' => true,
                'message' => 'Potongan dihentikan (tidak dihapus) karena sudah pernah dipotong Rp '
                    . number_format($terbayar, 0, ',', '.') . ' — riwayatnya dijaga untuk slip yang sudah terbit.',
            ]);
        }

        $potongan->delete();

        return response()->json(['success' => true, 'message' => 'Potongan khusus dihapus.']);
    }

    /** POST potongan/guru/{guru} — simpan nominal per item (upsert). */
    public function simpanGuru(Request $request, TenagaPendidik $tenagaPendidik): JsonResponse
    {
        $data = $request->validate([
            'items'            => 'required|array',
            'items.*.jenis_id' => 'required|exists:jenis_potongan,id',
            'items.*.nominal'  => 'nullable|numeric|min:0|max:99999999',
        ]);

        foreach ($data['items'] as $it) {
            $nominal = (float) ($it['nominal'] ?? 0);
            if ($nominal > 0) {
                PotonganGuru::updateOrCreate(
                    ['tenaga_pendidik_id' => $tenagaPendidik->id, 'jenis_potongan_id' => $it['jenis_id']],
                    ['nominal' => $nominal, 'is_aktif' => true]
                );
            } else {
                // 0/kosong → hapus (guru tak kena potongan itu).
                PotonganGuru::where('tenaga_pendidik_id', $tenagaPendidik->id)
                    ->where('jenis_potongan_id', $it['jenis_id'])->delete();
            }
        }

        $total = PotonganGuru::where('tenaga_pendidik_id', $tenagaPendidik->id)->where('is_aktif', true)->sum('nominal');
        return response()->json(['success' => true, 'message' => 'Potongan tersimpan.', 'data' => ['total' => (float) $total]]);
    }

    // ── Kelola Jenis Potongan (item) ────────────────────────────────────────
    public function storeJenis(Request $request): JsonResponse
    {
        $data = $this->validateJenis($request);
        $jenis = JenisPotongan::create($data);
        return response()->json(['success' => true, 'message' => 'Jenis potongan ditambah.', 'data' => $this->formatJenis($jenis)]);
    }

    public function updateJenis(Request $request, JenisPotongan $jenisPotongan): JsonResponse
    {
        $jenisPotongan->update($this->validateJenis($request));
        return response()->json(['success' => true, 'message' => 'Jenis potongan diperbarui.', 'data' => $this->formatJenis($jenisPotongan)]);
    }

    public function toggleJenis(JenisPotongan $jenisPotongan): JsonResponse
    {
        $jenisPotongan->update(['is_aktif' => !$jenisPotongan->is_aktif]);
        return response()->json(['success' => true, 'data' => ['is_aktif' => $jenisPotongan->is_aktif]]);
    }

    public function destroyJenis(JenisPotongan $jenisPotongan): JsonResponse
    {
        $jenisPotongan->delete();   // cascade hapus potongan_guru terkait
        return response()->json(['success' => true, 'message' => 'Jenis potongan dihapus.']);
    }

    private function validateJenis(Request $request): array
    {
        return $request->validate([
            'nama'           => 'required|string|max:100',
            'kategori'       => 'required|in:wajib,simpanan,pinjaman,lainnya',
            'tampil_di_slip' => 'boolean',
            'urutan'         => 'nullable|integer|min:0|max:999',
            'is_aktif'       => 'boolean',
        ]);
    }

    private function formatJenis(JenisPotongan $j): array
    {
        return [
            'id'             => $j->id,
            'nama'           => $j->nama,
            'kategori'       => $j->kategori,
            'kategori_label' => $j->kategori_label,
            'tampil_di_slip' => $j->tampil_di_slip,
            'urutan'         => $j->urutan,
            'is_aktif'       => $j->is_aktif,
        ];
    }
}
