<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Models\IzinSantri;
use App\Services\PerizinanService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Perizinan dari sisi WALI SANTRI (PWA).
 *
 * Pintu pengajuan izin milik wali. Keputusannya tetap di tangan Petugas
 * Perizinan; di sini wali hanya boleh mengajukan, melihat, dan membatalkan
 * pengajuannya sendiri yang belum diputuskan.
 *
 * Seluruh aturan (tumpang tindih tanggal, batas mundur/maju, kuota
 * pengajuan menunggu, notifikasi) ada di PerizinanService — controller ini
 * hanya memeriksa bentuk masukan dan menerjemahkan galat jadi pesan.
 */
class PerizinanController extends Controller
{
    /** GET /izin — riwayat pengajuan santri ini. */
    public function index(Request $request): JsonResponse
    {
        $s = $request->user();

        $rows = IzinSantri::where('santri_id', $s->id)
            ->with(['disetujuiOleh.user:id,name', 'jenisIzin'])
            ->orderByDesc('id')->limit(100)->get()
            ->map(fn($i) => $this->petakan($i));

        return response()->json(['success' => true, 'data' => [
            'rows' => $rows,
            // Daftar izin yang boleh dipilih + sisa kuota masing-masing.
            // Wali tidak lagi mengarang jenis izinnya sendiri.
            'jenis' => app(PerizinanService::class)->ringkasanJenis($s, 'santri'),
            // Dipakai layar untuk menonaktifkan tombol ajukan beserta
            // alasannya, bukan membiarkan wali mengisi formulir lalu ditolak.
            'kuota' => [
                'menunggu' => $rows->where('status', 'diajukan')->count(),
                'maks'     => PerizinanService::PENDING_MAKS,
                // Pintu darurat punya pagarnya sendiri: wali dengan 3
                // pengajuan menunggu tetap boleh melaporkan keadaan
                // mendadak, jadi tombol ajukan tidak boleh mati total.
                'lainnya_menunggu' => IzinSantri::where('santri_id', $s->id)->pending()
                    ->whereHas('jenisIzin', fn($q) => $q->where('is_lainnya', true))->count(),
                'lainnya_maks'     => PerizinanService::PENDING_LAINNYA_MAKS,
            ],
            'batas' => [
                'mundur_hari' => PerizinanService::MUNDUR_MAKS_HARI,
                'maju_hari'   => PerizinanService::MAJU_MAKS_HARI,
                'durasi_hari' => PerizinanService::DURASI_MAKS_HARI,
            ],
        ]]);
    }

    /** POST /izin — ajukan izin baru. */
    public function store(Request $request): JsonResponse
    {
        $s = $request->user();

        $d = $request->validate([
            // Hanya jenis yang disetel superadmin dan dibuka untuk wali.
            // `exists` dengan dua syarat, bukan sekadar id yang ada:
            // jenis yang dinonaktifkan tengah hari tidak boleh lolos hanya
            // karena layar wali masih menyimpan daftar yang lama.
            'jenis_izin_santri_id' => [
                'required', 'integer',
                Rule::exists('jenis_izin_santri', 'id')
                    ->where('is_aktif', true)->where('boleh_wali', true),
            ],
            'alasan'          => 'required|string|min:5|max:255',
            'tanggal_mulai'   => 'required|date_format:Y-m-d',
            'tanggal_selesai' => 'required|date_format:Y-m-d|after_or_equal:tanggal_mulai',
            // Surat dokter / bukti. Dibatasi jenis gambar dan PDF saja.
            'lampiran'        => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ], [
            'jenis_izin_santri_id.required' => 'Pilih dulu jenis izinnya.',
            'jenis_izin_santri_id.exists'   => 'Jenis izin itu sudah tidak tersedia. Muat ulang halaman.',
            'alasan.required'        => 'Alasan izin wajib diisi.',
            'alasan.min'             => 'Alasan terlalu singkat — tuliskan keterangan yang jelas.',
            'tanggal_mulai.required' => 'Tanggal mulai wajib dipilih.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'lampiran.mimes'         => 'Lampiran harus berupa gambar (JPG/PNG/WEBP) atau PDF.',
            'lampiran.max'           => 'Lampiran maksimal 4 MB.',
        ]);

        // Berkas disimpan DULU, tapi dihapus kembali bila service menolak —
        // kalau tidak, tiap pengajuan yang gagal meninggalkan sampah.
        $lampiran = null;
        if ($request->hasFile('lampiran')) {
            $lampiran = $request->file('lampiran')->store('izin-lampiran', 'public');
        }

        try {
            $izin = app(PerizinanService::class)->ajukan([
                'santri_id'       => $s->id,
                'jenis_izin_santri_id' => $d['jenis_izin_santri_id'],
                'alasan'          => $d['alasan'],
                'tanggal_mulai'   => $d['tanggal_mulai'],
                'tanggal_selesai' => $d['tanggal_selesai'],
                'lampiran'        => $lampiran,
            ], 'santri');
        } catch (DomainException $e) {
            if ($lampiran) Storage::disk('public')->delete($lampiran);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan terkirim. Petugas perizinan sudah diberi tahu.',
            'data'    => $this->petakan($izin),
        ], 201);
    }

    /** POST /izin/{izin}/batal — tarik kembali pengajuan yang belum diputuskan. */
    public function batal(Request $request, IzinSantri $izin): JsonResponse
    {
        try {
            $izin = app(PerizinanService::class)->batalkanOlehWali($izin, $request->user());
        } catch (DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan dibatalkan.',
            'data'    => $this->petakan($izin),
        ]);
    }

    private function petakan(IzinSantri $i): array
    {
        $mulai = $i->tanggal_mulai;
        $selesai = $i->tanggal_selesai;

        return [
            'id'          => $i->id,
            'jenis'       => $i->jenis,
            'jenis_label' => $i->jenis_label,
            'jenis_nama'  => $i->jenisIzin?->nama,
            'sifat_label' => $i->sifat_label,
            'di_luar_kuota' => (bool) $i->di_luar_kuota,
            'alasan'      => $i->alasan,
            'tanggal_mulai'   => $mulai?->toDateString(),
            'tanggal_selesai' => $selesai?->toDateString(),
            // Satu kalimat tanggal supaya layar tidak perlu merakit sendiri;
            // izin sehari tidak ditulis "1/1 s/d 1/1".
            'rentang'     => $mulai
                ? $mulai->locale('id')->isoFormat('D MMM YYYY')
                    . ($selesai && !$mulai->eq($selesai) ? ' – ' . $selesai->locale('id')->isoFormat('D MMM YYYY') : '')
                : null,
            'hari'        => $mulai && $selesai ? $mulai->diffInDays($selesai) + 1 : null,
            'status'      => $i->status,
            'catatan'     => $i->catatan_petugas,
            'petugas'     => $i->disetujuiOleh?->user?->name,
            'diputuskan'  => $i->diputuskan_pada?->locale('id')->isoFormat('D MMM YYYY, HH:mm'),
            'diajukan'    => $i->created_at?->locale('id')->isoFormat('D MMM YYYY, HH:mm'),
            'oleh_wali'   => $i->pengaju_tipe === 'santri',
            'lampiran'    => $i->lampiran ? asset('storage/' . $i->lampiran) : null,
            // Wali hanya boleh menarik yang belum diputuskan.
            'bisa_batal'  => $i->status === 'diajukan',
        ];
    }
}
