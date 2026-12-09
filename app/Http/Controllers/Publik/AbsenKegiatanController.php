<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\ControllingJadwal;
use App\Models\ControllingPetugas;
use App\Models\ControllingSesi;
use App\Services\ControllingSesiService;
use App\Services\TimezoneHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * FORM ABSEN KEGIATAN SANTRI — dibuka petugas santri di HP asrama.
 *
 * Tanpa login: yang menjaganya kunci perangkat per lingkup
 * (VerifyPetugasKegiatan + ControllingPetugas). Semua keputusan — boleh buka
 * atau tidak, boleh menandai atau tidak, alpha atau tidak — ada di
 * ControllingSesiService; controller ini hanya pintu dan penerjemah pesan.
 *
 * Penyimpanan BERTAHAP: satu ketukan = satu permintaan kecil. Bukan karena
 * lebih elegan, tapi karena WiFi asrama mati di ketukan ke-70 tidak boleh
 * menghapus 69 ketukan sebelumnya.
 */
class AbsenKegiatanController extends Controller
{
    public function __construct(private ControllingSesiService $sesi) {}

    private function petugas(Request $request): ControllingPetugas
    {
        return $request->attributes->get('petugas');
    }

    /** Sesi kegiatan hari ini untuk lingkup petugas. */
    public function papan(Request $request)
    {
        $petugas = $this->petugas($request);
        $tanggal = TimezoneHelper::today()->toDateString();

        $libur = $this->sesi->liburSantri($tanggal);

        return Inertia::render('Publik/AbsenKegiatan/Papan', [
            // Hari santri pulang: daftarnya memang kosong, dan petugas harus
            // tahu SEBABNYA — bukan menyangka aplikasinya rusak.
            'libur'   => $libur ? ['nama' => $libur->nama] : null,
            'petugas' => [
                'nama'    => $petugas->nama,
                'lingkup' => $petugas->lingkup,
                'label'   => $petugas->labelLingkup(),
            ],
            'tanggal'      => $tanggal,
            'tanggalLabel' => TimezoneHelper::parse($tanggal)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'sesi'         => $this->sesi->papan($petugas->lingkupTerlihat(), $tanggal),
        ]);
    }

    /** Buka sesi → lanjut ke formnya. */
    public function buka(Request $request): JsonResponse
    {
        $request->validate(['jadwal_id' => 'required|integer|exists:controlling_jadwal,id']);

        $jadwal  = ControllingJadwal::with('kegiatan')->findOrFail($request->integer('jadwal_id'));
        $petugas = $this->petugas($request);

        try {
            $sesi = $this->sesi->buka($jadwal, TimezoneHelper::today()->toDateString(), $petugas);
        } catch (\DomainException $e) {
            return $this->gagal($e);
        }

        return response()->json(['success' => true, 'sesi_id' => $sesi->id]);
    }

    /** Form absen satu sesi. */
    public function form(Request $request, ControllingSesi $sesi)
    {
        $petugas = $this->petugas($request);
        abort_unless($petugas->bolehLingkup($sesi->lingkup), 403);

        $sesi->load(['jadwal', 'kegiatan']);

        return Inertia::render('Publik/AbsenKegiatan/Form', [
            'petugas' => ['nama' => $petugas->nama, 'label' => $petugas->labelLingkup()],
            'sesi'    => $this->sesi->bentukSesi($sesi),
        ] + $this->sesi->roster($sesi));
    }

    /** Satu ketukan: ubah status satu peserta. */
    public function tandai(Request $request, ControllingSesi $sesi): JsonResponse
    {
        $d = $request->validate([
            'santri_id' => 'required|integer',
            'status'    => 'required|string',
        ]);

        try {
            $baris = $this->sesi->tandai(
                $sesi, (int) $d['santri_id'], $d['status'], $this->petugas($request));
        } catch (\DomainException $e) {
            return $this->gagal($e);
        }

        return response()->json([
            'success' => true,
            'status'  => $baris->status,
            'jam'     => $baris->jam_scan ? substr($baris->jam_scan, 0, 5) : null,
            'ringkas' => $this->sesi->roster($sesi->refresh())['ringkas'],
        ]);
    }

    /** "Tandai sisanya" — penutup yang disengaja, dengan jumlah yang sudah dilihat petugas. */
    public function sisanya(Request $request, ControllingSesi $sesi): JsonResponse
    {
        $d = $request->validate(['status' => 'required|string']);

        try {
            $n = $this->sesi->tandaiSisanya($sesi, $d['status'], $this->petugas($request));
        } catch (\DomainException $e) {
            return $this->gagal($e);
        }

        return response()->json([
            'success' => true,
            'jumlah'  => $n,
            'roster'  => $this->sesi->roster($sesi->refresh()),
        ]);
    }

    /**
     * Tutup sesi. Petugas TIDAK pernah melahirkan alpha dari sini: sisa yang
     * belum ditandai membuat sesinya `tidak_lengkap`, dan itu catatan tentang
     * pencatatannya — bukan tentang santrinya.
     */
    public function tutup(Request $request, ControllingSesi $sesi): JsonResponse
    {
        $petugas = $this->petugas($request);
        abort_unless($petugas->bolehLingkup($sesi->lingkup), 403);

        try {
            $sesi = $this->sesi->tutup($sesi, "petugas:{$petugas->nama}");
        } catch (\DomainException $e) {
            return $this->gagal($e);
        }

        return response()->json([
            'success'       => true,
            'tidak_lengkap' => (bool) $sesi->tidak_lengkap,
            'pesan'         => $sesi->tidak_lengkap
                ? 'Sesi ditutup, tetapi masih ada peserta yang belum ditandai — tercatat sebagai tidak lengkap.'
                : 'Sesi ditutup. Terima kasih.',
        ]);
    }

    private function gagal(\DomainException $e): JsonResponse
    {
        $kode = in_array($e->getCode(), [403, 404, 422], true) ? $e->getCode() : 422;

        return response()->json(['success' => false, 'message' => $e->getMessage()], $kode);
    }
}
