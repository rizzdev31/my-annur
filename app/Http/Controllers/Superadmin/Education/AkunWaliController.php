<?php

namespace App\Http\Controllers\Superadmin\Education;

use App\Http\Controllers\Controller;
use App\Models\KodeAktivasiSantri;
use App\Models\Kelas;
use App\Models\Santri;
use App\Services\AkunWaliService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Akun Wali Santri — penerbitan kode aktivasi & reset.
 *
 * Kodenya dikembalikan ke layar TEPAT SEKALI, saat diterbitkan. Setelah itu
 * tidak ada seorang pun — termasuk superadmin — yang bisa membacanya lagi,
 * karena yang tersimpan hanya hash-nya. Kalau slipnya hilang, yang benar
 * adalah menerbitkan kode baru; penerbitan baru otomatis mencabut yang lama
 * supaya tidak ada dua kertas hidup untuk satu santri.
 */
class AkunWaliController extends Controller
{
    public function index(Request $request)
    {
        $q = Santri::where('is_aktif', true)->with('kelas:id,nama,jenis');

        if ($cari = trim((string) $request->input('cari'))) {
            $q->where(fn ($w) => $w->where('nama_lengkap', 'like', "%{$cari}%")
                                   ->orWhere('nip', 'like', "%{$cari}%"));
        }
        if ($kelasId = $request->input('kelas')) {
            $q->whereHas('kelas', fn ($k) => $k->where('kelas.id', $kelasId)
                                               ->where('kelas_santri.is_aktif', true));
        }

        $santri = $q->orderBy('nama_lengkap')->get();

        // Satu query untuk seluruh daftar, bukan satu per santri: layar ini
        // menampilkan 168 baris dan pemeriksaan per baris akan menjadi 168
        // kueri setiap kali halaman dibuka.
        $kode = KodeAktivasiSantri::whereIn('santri_id', $santri->pluck('id'))
            ->with('penerbit:id,name')
            ->orderByDesc('id')->get()->groupBy('santri_id');

        $baris = $santri->map(function ($s) use ($kode) {
            $k = $kode->get($s->id)?->first();
            $kelas = $s->kelas->firstWhere('jenis', 'sekolah') ?? $s->kelas->first();

            return [
                'id'     => $s->id,
                'nama'   => $s->nama_lengkap,
                'nisn'   => $s->nip,
                'kelas'  => $kelas?->nama,
                'aktif'  => AkunWaliService::sudahAktif($s),
                'kode'   => $k ? [
                    'tipe'      => $k->tipe,
                    'keadaan'   => $k->keadaan(),
                    'petunjuk'  => $k->berlaku() ? $k->petunjuk : null,
                    'sampai'    => $k->berlaku()
                        ? $k->berlaku_sampai->locale('id')->isoFormat('D MMM YYYY') : null,
                    'oleh'      => $k->penerbit?->name,
                    'dipakai'   => $k->dipakai_pada?->locale('id')->isoFormat('D MMM YYYY HH:mm'),
                ] : null,
            ];
        });

        return Inertia::render('Admin/SmartEducation/AkunWali/Index', [
            'santri'  => $baris,
            'filter'  => $request->only(['cari', 'kelas']),
            'ringkas' => [
                'total'      => $baris->count(),
                'aktif'      => $baris->where('aktif', true)->count(),
                'belum'      => $baris->where('aktif', false)->count(),
                'kode_hidup' => $baris->filter(fn ($b) => ($b['kode']['keadaan'] ?? null) === 'berlaku')->count(),
            ],
            'opsiKelas'   => Kelas::where('is_aktif', true)->where('jenis', 'sekolah')
                ->orderByRaw('CAST(tingkat AS UNSIGNED)')->orderBy('nama')->get(['id', 'nama']),
            'hariBerlaku' => AkunWaliService::HARI_BERLAKU,
        ]);
    }

    /**
     * Terbitkan kode. Jawabannya memuat kodenya APA ADANYA — satu-satunya
     * kesempatan membacanya — jadi layar harus menampilkannya segera dan
     * admin menyerahkannya langsung ke wali.
     */
    public function terbitkan(Request $request, Santri $santri)
    {
        $d = $request->validate([
            'tipe' => 'required|in:' . implode(',', AkunWaliService::TIPE),
        ]);

        try {
            $h = AkunWaliService::terbitkanKode($santri, $d['tipe'], $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with([
            'success'   => 'Kode diterbitkan. Catat atau cetak sekarang — kode ini tidak bisa dilihat lagi.',
            'kodeBaru'  => [
                'santri_id' => $santri->id,
                'nama'      => $santri->nama_lengkap,
                'nisn'      => $santri->nip,
                'tipe'      => $d['tipe'],
                'kode'      => $h['kode'],
                'sampai'    => $h['baris']->berlaku_sampai->locale('id')->isoFormat('D MMMM YYYY'),
            ],
        ]);
    }

    /**
     * Terbitkan sekaligus untuk banyak santri (mis. satu kelas menjelang
     * pertemuan wali). Yang sudah aktif dilewati, tidak dianggap galat —
     * admin memilih satu kelas, bukan menyeleksi satu per satu.
     */
    public function terbitkanMassal(Request $request)
    {
        $d = $request->validate([
            'santri'   => 'required|array|min:1|max:300',
            'santri.*' => 'integer|exists:santri,id',
        ]);

        $hasil = [];
        $dilewati = 0;

        foreach (Santri::whereIn('id', $d['santri'])->orderBy('nama_lengkap')->get() as $s) {
            try {
                $h = AkunWaliService::terbitkanKode($s, AkunWaliService::AKTIVASI, $request->user());
                $hasil[] = [
                    'nama'   => $s->nama_lengkap,
                    'nisn'   => $s->nip,
                    'kode'   => $h['kode'],
                    'sampai' => $h['baris']->berlaku_sampai->locale('id')->isoFormat('D MMMM YYYY'),
                ];
            } catch (\DomainException $e) {
                $dilewati++;   // sudah aktif
            }
        }

        return back()->with([
            'success'      => sprintf('%d kode diterbitkan%s. Cetak sekarang — kode tidak bisa dilihat lagi.',
                count($hasil), $dilewati ? ", {$dilewati} dilewati karena sudah aktif" : ''),
            'kodeMassal'   => $hasil,
        ]);
    }

    /** Cabut kode yang masih berlaku — slip hilang atau salah orang. */
    public function cabut(Santri $santri)
    {
        $n = AkunWaliService::cabut($santri);

        return back()->with('success', $n
            ? 'Kode dicabut. Slip lama tidak bisa dipakai lagi.'
            : 'Tidak ada kode berlaku untuk dicabut.');
    }

    /**
     * Nonaktifkan akun wali: hapus password dan cabut seluruh sesinya.
     *
     * Password dihapus lewat query builder, BUKAN lewat model: kolom ini
     * memakai cast `hashed`, dan menyetelnya null lewat model justru
     * menyimpan hash dari string kosong — akunnya tetap terbaca "aktif".
     */
    public function nonaktifkan(Santri $santri)
    {
        \Illuminate\Support\Facades\DB::table('santri')
            ->where('id', $santri->id)->update(['password' => null]);
        $santri->tokens()->delete();
        AkunWaliService::cabut($santri);

        return back()->with('success',
            'Akun wali dinonaktifkan. Terbitkan kode aktivasi baru bila ingin dibuka kembali.');
    }
}
