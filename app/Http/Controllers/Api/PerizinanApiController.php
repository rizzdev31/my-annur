<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Santri;
use App\Models\IzinSantri;
use App\Services\PerizinanService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * API Perizinan Santri untuk GURU PETUGAS (Flutter).
 * Hanya guru yang ditunjuk (petugas 'perizinan') yang boleh mengakses.
 * Sementara guru mengajukan atas nama santri (akun santri menyusul).
 */
class PerizinanApiController extends Controller
{
    /** Pastikan user petugas perizinan; kembalikan tenaga_pendidik atau null+response. */
    private function petugas(Request $request)
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp || !$tp->isPetugas('perizinan')) return null;
        return $tp;
    }

    private function tolakAkses(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Anda bukan Petugas Perizinan.'], 403);
    }

    /** GET /perizinan/status — apakah user petugas perizinan. */
    public function status(Request $request): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        return response()->json(['success' => true, 'data' => [
            'is_petugas' => (bool) ($tp && $tp->isPetugas('perizinan')),
        ]]);
    }

    /** GET /perizinan/santri?q= — cari santri (untuk memilih pemohon). Semua guru boleh (untuk lapor). */
    public function santri(Request $request): JsonResponse
    {
        if (!$request->user()->tenagaPendidik) return $this->tolakAkses();
        $q = trim((string) $request->q);
        $data = Santri::aktif()
            ->when($q !== '', fn($x) => $x->where(fn($w) =>
                $w->where('nama_lengkap', 'like', "%{$q}%")->orWhere('nip', 'like', "%{$q}%")))
            ->orderBy('nama_lengkap')->limit(30)->get(['id', 'nip', 'nama_lengkap'])
            ->map(fn($s) => ['id' => $s->id, 'nip' => $s->nip, 'nama' => $s->nama_lengkap]);
        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * GET /perizinan — daftar izin.
     * Petugas: semua izin (untuk verifikasi). Guru lain: HANYA izin yang ia laporkan
     * sendiri (untuk melacak status laporannya).
     */
    public function daftar(Request $request): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return $this->tolakAkses();

        $q = IzinSantri::with(['santri:id,nama_lengkap', 'diajukanOleh.user:id,name'])->orderByDesc('id');
        if (!$tp->isPetugas('perizinan')) {
            $q->where('diajukan_oleh', $tp->id); // guru biasa: hanya laporannya sendiri
        }
        $list = $q->limit(100)->get()->map(fn($i) => $this->map($i));
        return response()->json(['success' => true, 'data' => $list]);
    }

    /**
     * GET /perizinan/jenis — jenis izin yang boleh dipakai guru + sisa kuota
     * santri bersangkutan.
     *
     * Kuota baru punya arti setelah santrinya diketahui, jadi `santri_id`
     * opsional: tanpa dia daftar jenis dikirim apa adanya (untuk mengisi
     * pilihan), dengan dia sisanya ikut.
     */
    public function jenis(Request $request): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return $this->tolakAkses();

        $request->validate(['santri_id' => 'nullable|exists:santri,id']);

        $svc = app(PerizinanService::class);

        if ($request->filled('santri_id')) {
            $santri = \App\Models\Santri::findOrFail($request->santri_id);
            $daftar = $svc->ringkasanJenis($santri, 'guru');
        } else {
            $daftar = collect(\App\Models\JenisIzinSantri::untukGuru()->terurut()->get())
                ->map(fn($j) => [
                    'id' => $j->id, 'kode' => $j->kode, 'nama' => $j->nama,
                    'deskripsi' => $j->deskripsi, 'sifat' => $j->sifat,
                    'is_lainnya' => $j->is_lainnya,
                    'berkuota' => $j->berkuota(), 'satuan' => $j->satuan_kuota,
                    'maks' => $j->maks_per_periode, 'terpakai' => null, 'sisa' => null,
                    'habis' => false, 'label_kuota' => $j->labelKuota(),
                    'periode' => $j->labelPeriode(),
                    'maks_hari' => $j->maks_hari_per_izin,
                    'min_hari_sebelumnya' => $j->min_hari_sebelumnya,
                    'butuh_lampiran' => $j->butuh_lampiran,
                    'keterangan_lampiran' => $j->keterangan_lampiran,
                ])->all();
        }

        return response()->json(['success' => true, 'data' => [
            'jenis' => $daftar,
            // Hanya petugas yang boleh melampaui kuota; layar memakai ini
            // untuk memutuskan menampilkan sakelarnya atau tidak.
            'boleh_lampaui_kuota' => $tp->isPetugas('perizinan'),
        ]]);
    }

    /** POST /perizinan — LAPOR/ajukan izin atas nama santri. Boleh SEMUA guru (fungsi pelaporan);
     * persetujuan tetap oleh Petugas Perizinan. */
    public function ajukan(Request $request): JsonResponse
    {
        $tp = $request->user()->tenagaPendidik;
        if (!$tp) return $this->tolakAkses();

        $d = $request->validate([
            'santri_id'       => 'required|exists:santri,id',
            // Jenis dari Setting Perizinan. Masih boleh kosong: app guru
            // versi lama hanya mengirim `jenis` syari/non_syari, dan
            // memaksakannya sekarang akan mematikan pelaporan izin di
            // ponsel yang belum diperbarui. Pengajuan tanpa jenis tidak
            // memakai kuota — petugas bisa melengkapinya dari admin.
            'jenis_izin_santri_id' => [
                'nullable', 'integer',
                \Illuminate\Validation\Rule::exists('jenis_izin_santri', 'id')
                    ->where('is_aktif', true)->where('boleh_guru', true),
            ],
            'jenis'           => 'required_without:jenis_izin_santri_id|in:syari,non_syari',
            'alasan'          => 'required|string|max:255',
            'tanggal_mulai'   => 'required|date_format:Y-m-d',
            'tanggal_selesai' => 'required|date_format:Y-m-d|after_or_equal:tanggal_mulai',
            // Klep kuota di lapangan. Diperiksa lagi di service, dan hanya
            // diteruskan bila pengirimnya benar Petugas Perizinan — guru
            // biasa yang mengirim ruas ini diabaikan, bukan ditolak, supaya
            // pelaporannya tidak gagal karena ruas yang bukan haknya.
            'di_luar_kuota'   => 'nullable|boolean',
            'kuota_catatan'   => 'nullable|string|max:255',
        ]);

        $petugas = $tp->isPetugas('perizinan');
        $d['di_luar_kuota'] = $petugas && (bool) ($d['di_luar_kuota'] ?? false);
        $d['kuota_dilepas_oleh'] = $d['di_luar_kuota'] ? $request->user()->id : null;

        try {
            $izin = app(PerizinanService::class)->ajukan($d, 'guru', $tp->id);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $izin->di_luar_kuota
                ? 'Izin diajukan di luar kuota. Menunggu persetujuan petugas.'
                : 'Izin diajukan. Menunggu persetujuan petugas.',
            'data'    => ['id' => $izin->id, 'status' => $izin->status],
        ], 201);
    }

    /** POST /perizinan/{izin}/setujui — setujui + WA ke wali. */
    public function setujui(Request $request, IzinSantri $izin): JsonResponse
    {
        $tp = $this->petugas($request);
        if (!$tp) return $this->tolakAkses();

        // Keputusan, WA, dan notifikasi wali semuanya di service: dulu WA
        // dikirim di sini sehingga jalur lain yang menyetujui izin tidak
        // pernah mengabari siapa pun.
        try {
            app(PerizinanService::class)->setujui($izin, $tp, $request->catatan);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Izin disetujui & wali diberi tahu.']);
    }

    /** POST /perizinan/{izin}/tolak — tolak dengan alasan. */
    public function tolak(Request $request, IzinSantri $izin): JsonResponse
    {
        $tp = $this->petugas($request);
        if (!$tp) return $this->tolakAkses();
        $request->validate(['alasan' => 'required|string|max:255']);

        try {
            app(PerizinanService::class)->tolak($izin, $tp, (string) $request->alasan);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Izin ditolak.']);
    }

    private function map(IzinSantri $i): array
    {
        return [
            'id'          => $i->id,
            'santri'      => $i->santri?->nama_lengkap ?? '—',
            'jenis'       => $i->jenis,
            'jenis_label' => $i->jenis_label,
            'alasan'      => $i->alasan,
            'tanggal_mulai'   => $i->tanggal_mulai?->toDateString(),
            'tanggal_selesai' => $i->tanggal_selesai?->toDateString(),
            'status'      => $i->status,
            'diajukan'    => $i->diajukanOleh?->user?->name,
            'catatan'     => $i->catatan_petugas,
        ];
    }
}
