<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\TenagaPendidik;
use App\Models\PetugasPeran;
use App\Models\IzinSantri;
use App\Models\JenisIzinSantri;
use App\Services\PerizinanService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * Admin Perizinan Santri: menunjuk Petugas Perizinan (delegasi) + monitor izin.
 * Persetujuan izin dilakukan petugas via aplikasi guru (Flutter).
 */
class PerizinanController extends Controller
{
    private const PERAN = 'perizinan';

    public function index(Request $request)
    {
        $statusFilter = $request->status ?: 'all';

        $petugasIds = PetugasPeran::where('peran', self::PERAN)->where('is_aktif', true)
            ->pluck('tenaga_pendidik_id')->all();

        $guru = TenagaPendidik::aktif()->with('user:id,name')->get()
            ->map(fn($g) => [
                'id'         => $g->id,
                'nama'       => $g->user?->name ?? '—',
                'is_petugas' => in_array($g->id, $petugasIds, true),
            ])->filter(fn($g) => $g['nama'] !== '—')->sortBy('nama')->values();

        $izin = IzinSantri::with(['santri:id,nama_lengkap', 'diajukanOleh.user:id,name', 'disetujuiOleh.user:id,name', 'jenisIzin'])
            ->when($statusFilter !== 'all', fn($q) => $q->where('status', $statusFilter))
            ->orderByDesc('id')->limit(200)->get()
            ->map(fn($i) => [
                'id'        => $i->id,
                'santri'      => $i->santri?->nama_lengkap ?? '—',
                'jenis'       => $i->jenis,           // syari | non_syari
                'jenis_label' => $i->jenis_label,
                // Izin lama (48 baris sebelum Setting Perizinan ada) tidak
                // berjenis. Ditulis apa adanya, bukan dipetakan ke jenis
                // baru: kuotanya memang tidak berlaku untuk mereka.
                'jenis_nama'  => $i->jenisIzin?->nama,
                'sifat_label' => $i->sifat_label,
                'di_luar_kuota' => (bool) $i->di_luar_kuota,
                'kuota_catatan' => $i->kuota_catatan,
                'alasan'      => $i->alasan,
                'tanggal'   => $i->tanggal_mulai?->toDateString() . ' s/d ' . $i->tanggal_selesai?->toDateString(),
                'status'    => $i->status,
                // Pengajuan dari PWA wali tidak punya relasi guru —
                // kolomnya akan kosong kalau hanya diambil dari relasi itu.
                'diajukan'  => $i->pengaju_tipe === 'santri'
                    ? 'Wali santri'
                    : $i->diajukanOleh?->user?->name,
                'oleh_wali' => $i->pengaju_tipe === 'santri',
                'lampiran'  => $i->lampiran ? asset('storage/' . $i->lampiran) : null,
                'petugas'   => $i->disetujuiOleh?->user?->name,
                'catatan'   => $i->catatan_petugas,
            ]);

        return Inertia::render('Admin/Perizinan/Index', [
            'guru'         => $guru,
            'izin'         => $izin,
            'jenis'        => JenisIzinSantri::withCount('izin')->terurut()->get()->map(fn($j) => [
                'id' => $j->id, 'nama' => $j->nama, 'kode' => $j->kode,
                'deskripsi' => $j->deskripsi, 'sifat' => $j->sifat,
                'maks_per_periode' => $j->maks_per_periode,
                'satuan_kuota' => $j->satuan_kuota,
                'basis_kuota'  => $j->basis_kuota,
                'berlaku_mulai'=> $j->berlaku_mulai?->toDateString(),
                'maks_hari_per_izin' => $j->maks_hari_per_izin,
                'min_hari_sebelumnya'=> $j->min_hari_sebelumnya,
                'butuh_lampiran' => $j->butuh_lampiran,
                'keterangan_lampiran' => $j->keterangan_lampiran,
                'boleh_wali' => $j->boleh_wali,
                'boleh_guru' => $j->boleh_guru,
                'is_lainnya' => $j->is_lainnya,
                'urutan'     => $j->urutan,
                'is_aktif'   => $j->is_aktif,
                'label_kuota'=> $j->labelKuota(),
                // Seberapa sering dipakai — supaya superadmin tahu jenis
                // mana yang mati dan "Izin Lainnya" mana yang sebenarnya
                // layak diangkat jadi jenis sendiri. withCount, bukan
                // ->count() per baris: yang kedua satu query per jenis.
                'dipakai'    => $j->izin_count,
            ]),
            'filterStatus' => $statusFilter,
            'ringkasan'    => [
                'petugas'  => count($petugasIds),
                'diajukan' => IzinSantri::where('status', 'diajukan')->count(),
                'disetujui'=> IzinSantri::where('status', 'disetujui')->count(),
            ],
        ]);
    }

    /** Simpan daftar Petugas Perizinan (aktifkan yang dipilih, nonaktifkan sisanya). */
    public function simpanPetugas(Request $request)
    {
        $data = $request->validate([
            'petugas_ids'   => 'present|array',
            'petugas_ids.*' => 'integer|exists:tenaga_pendidik,id',
        ]);
        $ids = $data['petugas_ids'];

        // Aktifkan/insert yang dipilih.
        foreach ($ids as $tpId) {
            PetugasPeran::updateOrCreate(
                ['tenaga_pendidik_id' => $tpId, 'peran' => self::PERAN],
                ['is_aktif' => true, 'ditunjuk_oleh' => Auth::id()]
            );
        }
        // Nonaktifkan yang tidak dipilih lagi.
        PetugasPeran::where('peran', self::PERAN)
            ->when($ids, fn($q) => $q->whereNotIn('tenaga_pendidik_id', $ids))
            ->update(['is_aktif' => false]);

        return back()->with('success', 'Petugas Perizinan diperbarui.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // SETTING JENIS IZIN — kebijakan izin santri sebagai data
    // ═══════════════════════════════════════════════════════════════════

    public function simpanJenis(Request $request, ?JenisIzinSantri $jenis = null)
    {
        $d = $this->aturanJenis($request, $jenis);

        if ($jenis?->exists) {
            $jenis->update($d);
            $pesan = 'Jenis izin "' . $jenis->nama . '" diperbarui.';
        } else {
            $jenis = JenisIzinSantri::create($d);
            $pesan = 'Jenis izin "' . $jenis->nama . '" ditambahkan.';
        }

        return back()->with('success', $pesan);
    }

    /**
     * Nonaktifkan, bukan hapus.
     *
     * Izin yang sudah terbit menunjuk ke barisnya; menghapusnya membuat
     * riwayat izin kehilangan namanya dan rekap kuota berubah diam-diam.
     * Yang dinonaktifkan hilang dari pilihan wali, riwayatnya tetap utuh.
     */
    public function hapusJenis(JenisIzinSantri $jenis)
    {
        $jenis->update(['is_aktif' => false]);

        return back()->with('success', 'Jenis izin "' . $jenis->nama . '" dinonaktifkan. Riwayat izinnya tetap tersimpan.');
    }

    /** Beri / tarik pengecualian kuota pada satu izin. */
    public function kuota(Request $request, IzinSantri $izin)
    {
        $d = $request->validate([
            'di_luar_kuota' => 'required|boolean',
            'catatan'       => 'required_if:di_luar_kuota,1|nullable|string|max:255',
        ], [
            'catatan.required_if' => 'Tuliskan alasan mengapa izin ini dikecualikan dari kuota.',
        ]);

        try {
            $d['di_luar_kuota']
                ? app(PerizinanService::class)->lepasKuota($izin, (int) Auth::id(), (string) $d['catatan'])
                : app(PerizinanService::class)->kembalikanKuota($izin);
        } catch (DomainException $e) {
            return back()->withErrors(['kuota' => $e->getMessage()]);
        }

        return back()->with('success', $d['di_luar_kuota']
            ? 'Izin ini dikecualikan dari kuota.'
            : 'Izin ini dihitung kembali dalam kuota.');
    }

    private function aturanJenis(Request $request, ?JenisIzinSantri $jenis): array
    {
        return $request->validate([
            'nama'  => 'required|string|max:100',
            'kode'  => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_]+$/',
                        Rule::unique('jenis_izin_santri', 'kode')->ignore($jenis?->id)],
            'deskripsi' => 'nullable|string|max:255',
            'sifat' => 'required|in:syari,non_syari',

            // Kosong = tanpa batas. Tidak semua izin pantas dibatasi:
            // kematian keluarga dan rujukan dokter tidak punya kuota.
            'maks_per_periode' => 'nullable|integer|min:1|max:365',
            'satuan_kuota'     => 'required|in:pengajuan,hari',
            'basis_kuota'      => 'required|in:sejak_berlaku,tahun_ajaran,semester,bulan',
            // Titik nol hitungan. Memundurkannya akan menarik izin lama ke
            // dalam kuota — itu pilihan superadmin, tapi harus sadar.
            'berlaku_mulai'    => 'required|date_format:Y-m-d',

            'maks_hari_per_izin'  => 'nullable|integer|min:1|max:365',
            'min_hari_sebelumnya' => 'required|integer|min:0|max:90',
            'butuh_lampiran'      => 'required|boolean',
            'keterangan_lampiran' => 'nullable|string|max:150',

            'boleh_wali' => 'required|boolean',
            'boleh_guru' => 'required|boolean',
            'is_lainnya' => 'required|boolean',
            'urutan'     => 'required|integer|min:0|max:999',
            'is_aktif'   => 'required|boolean',
        ], [
            'kode.regex' => 'Kode hanya boleh huruf kapital, angka, dan garis bawah (contoh: IZIN_PULANG).',
            'kode.unique'=> 'Kode itu sudah dipakai jenis izin lain.',
        ]);
    }
}
