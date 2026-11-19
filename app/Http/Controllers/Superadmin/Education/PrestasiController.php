<?php

namespace App\Http\Controllers\Superadmin\Education;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Prestasi;
use App\Models\Santri;
use App\Services\PrestasiService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Prestasi Santri — layar admin (Smart Education).
 *
 * Seluruh keputusan dipegang PrestasiService, pintu yang sama dengan PWA
 * guru. Controller ini hanya memvalidasi masukan dan menyusun tampilan.
 */
class PrestasiController extends Controller
{
    public function index(Request $request)
    {
        $q = Prestasi::with(['santri:id,nama_lengkap,nip', 'foto', 'pencatat:id,name']);

        if ($cari = trim((string) $request->input('cari'))) {
            $q->where(function ($w) use ($cari) {
                $w->where('judul', 'like', "%{$cari}%")
                  ->orWhere('penyelenggara', 'like', "%{$cari}%")
                  ->orWhereHas('santri', fn ($s) => $s->where('nama_lengkap', 'like', "%{$cari}%"));
            });
        }
        foreach (['kategori', 'tingkat', 'peringkat'] as $kolom) {
            if ($nilai = $request->input($kolom)) $q->where($kolom, $nilai);
        }

        $daftar = $q->terurut()->get();

        return Inertia::render('Admin/SmartEducation/Prestasi/Index', [
            'prestasi' => $daftar->map(fn ($p) => PrestasiService::bentuk($p)),
            'filter'   => $request->only(['cari', 'kategori', 'tingkat', 'peringkat']),
            'ringkas'  => [
                'total'      => $daftar->count(),
                'juara'      => $daftar->whereIn('peringkat', ['juara_1', 'juara_2', 'juara_3'])->count(),
                'nasional'   => $daftar->whereIn('tingkat', ['nasional', 'internasional'])->count(),
                // Berapa santri yang TERSENTUH, bukan berapa baris prestasi —
                // satu prestasi tim menyentuh banyak santri sekaligus.
                'santri'     => $daftar->flatMap(fn ($p) => $p->santri->pluck('id'))->unique()->count(),
            ],
            'opsi' => [
                'kategori'  => PrestasiService::LABEL_KATEGORI,
                'tingkat'   => PrestasiService::LABEL_TINGKAT,
                'peringkat' => PrestasiService::LABEL_PERINGKAT,
                'maks_foto' => PrestasiService::MAKS_FOTO,
            ],
            'opsiSantri' => Santri::where('is_aktif', true)->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap', 'nip'])
                ->map(fn ($x) => ['id' => $x->id, 'nama' => $x->nama_lengkap, 'nisn' => $x->nip]),
            'opsiKelas' => Kelas::where('is_aktif', true)->where('jenis', 'sekolah')
                ->orderByRaw('CAST(tingkat AS UNSIGNED)')->orderBy('nama')
                ->get(['id', 'nama']),
        ]);
    }

    public function store(Request $request)
    {
        $d = $this->aturan($request);

        $h = PrestasiService::simpan(null, $this->kolom($d), $this->santri($request),
            $this->berkas($request), $request->user());

        return back()->with('success', sprintf(
            'Prestasi tersimpan untuk %d santri. %d pemberitahuan terkirim ke wali.',
            $h['santri_baru'], $h['notifikasi']));
    }

    public function update(Request $request, Prestasi $prestasi)
    {
        if (!PrestasiService::bolehMengubah($prestasi, $request->user())) {
            return back()->with('error', 'Anda tidak berhak menyunting prestasi ini.');
        }

        $d = $this->aturan($request);
        $h = PrestasiService::simpan($prestasi, $this->kolom($d), $this->santri($request),
            $this->berkas($request), $request->user());

        $pesan = 'Prestasi diperbarui.';
        if ($h['santri_baru'] > 0) {
            $pesan .= " {$h['santri_baru']} santri baru ditambahkan, walinya diberi tahu.";
        }

        return back()->with('success', $pesan);
    }

    public function destroy(Request $request, Prestasi $prestasi)
    {
        if (!PrestasiService::bolehMengubah($prestasi, $request->user())) {
            return back()->with('error', 'Anda tidak berhak menghapus prestasi ini.');
        }

        PrestasiService::hapus($prestasi);

        return back()->with('success', 'Prestasi dihapus beserta foto dan sertifikatnya.');
    }

    // ── pembantu ─────────────────────────────────────────────────────────

    private function aturan(Request $request): array
    {
        return $request->validate([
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
            'peran'         => 'array',

            'foto'          => 'array|max:' . PrestasiService::MAKS_FOTO,
            'foto.*'        => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'sertifikat'    => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
            'hapus_foto'    => 'array',
            'hapus_foto.*'  => 'integer',
        ], [
            'santri.required' => 'Pilih minimal satu santri penerima prestasi.',
        ]);
    }

    private function kolom(array $d): array
    {
        return collect($d)->only([
            'judul', 'deskripsi', 'kategori', 'tingkat', 'peringkat',
            'penyelenggara', 'tempat', 'tanggal',
        ])->all();
    }

    /** Gabungkan daftar santri dengan peran masing-masing (kalau diisi). */
    private function santri(Request $request): array
    {
        $peran = $request->input('peran', []);

        $out = [];
        foreach ($request->input('santri', []) as $id) {
            $out[(int) $id] = ['santri_id' => (int) $id, 'peran' => $peran[$id] ?? null];
        }

        return $out;
    }

    private function berkas(Request $request): array
    {
        return [
            'foto'       => $request->file('foto', []),
            'sertifikat' => $request->file('sertifikat'),
            'hapus_foto' => $request->input('hapus_foto', []),
        ];
    }
}
