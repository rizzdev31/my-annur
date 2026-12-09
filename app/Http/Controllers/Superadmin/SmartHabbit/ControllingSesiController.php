<?php

namespace App\Http\Controllers\Superadmin\SmartHabbit;

use App\Http\Controllers\Controller;
use App\Models\ControllingJadwal;
use App\Models\ControllingSesi;
use App\Services\ControllingSesiService;
use App\Services\TimezoneHelper;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * PAPAN SESI KEGIATAN (admin).
 *
 * Gunanya bukan mengabsen — itu pekerjaan petugas di asrama — melainkan
 * melihat apa yang TIDAK terjadi: sesi yang tidak pernah dibuka
 * (`tidak_terlaksana`) dan sesi yang ditutup separuh jalan (`tidak_lengkap`).
 * Kedua angka itu ukuran kedisiplinan pengurus, dan di sini ia dibaca sebagai
 * itu — bukan diubah menjadi alpha atas nama santri.
 *
 * Admin punya tiga wewenang yang tidak dimiliki petugas, dan ketiganya
 * berjejak: membuka sesi tanggal lampau, menutup paksa (sisanya menjadi alpha
 * atas nama admin), dan menyatakan kegiatan ditiadakan dengan alasan.
 */
class ControllingSesiController extends Controller
{
    public function __construct(private ControllingSesiService $sesi) {}

    private function nama(): string
    {
        return 'admin:' . (auth()->user()->name ?? 'admin');
    }

    public function index(Request $request)
    {
        $tanggal = $request->tanggal ?: TimezoneHelper::today()->toDateString();
        $lingkup = in_array($request->lingkup, ['putra', 'putri'], true) ? $request->lingkup : null;

        $papan = $this->sesi->papan(
            $lingkup ? [$lingkup, 'semua'] : ['putra', 'putri', 'semua'],
            $tanggal,
        );

        $hitung = collect($papan);

        $libur = $this->sesi->liburSantri($tanggal);

        return Inertia::render('Admin/SmartHabbit/Controlling/Sesi', [
            'libur'        => $libur ? ['nama' => $libur->nama, 'sumber' => $libur->sumber_label] : null,
            'tanggal'      => $tanggal,
            'tanggalLabel' => TimezoneHelper::parse($tanggal)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'lingkup'      => $lingkup,
            'hariIni'      => TimezoneHelper::today()->toDateString(),
            'papan'        => $papan,
            'ringkasan'    => [
                'jadwal'           => $hitung->count(),
                'berjalan'         => $hitung->where('status', 'berjalan')->count(),
                'selesai'          => $hitung->where('status', 'selesai')->count(),
                'tidak_lengkap'    => $hitung->where('tidak_lengkap', true)->count(),
                'tidak_terlaksana' => $hitung->where('status', 'tidak_terlaksana')->count(),
                'ditiadakan'       => $hitung->where('status', 'ditiadakan')->count(),
            ],
        ]);
    }

    /** Detail satu sesi: siapa ditandai apa, dan oleh siapa. */
    public function detail(ControllingSesi $sesi)
    {
        $sesi->load(['jadwal', 'kegiatan', 'petugas']);

        return Inertia::render('Admin/SmartHabbit/Controlling/SesiDetail', [
            'sesi'    => $this->sesi->bentukSesi($sesi) + [
                'petugas'      => $sesi->petugas?->nama,
                'dibuka_oleh'  => $sesi->dibuka_oleh,
                'ditutup_oleh' => $sesi->ditutup_oleh,
                'alasan_ditiadakan' => $sesi->alasan_ditiadakan,
            ],
        ] + $this->sesi->roster($sesi));
    }

    /** Admin membuka sesi (termasuk tanggal lampau) — pagar jam dilepas, jejak tetap. */
    public function buka(Request $request)
    {
        $d = $request->validate([
            'jadwal_id' => 'required|integer|exists:controlling_jadwal,id',
            'tanggal'   => 'required|date',
        ]);

        try {
            $sesi = $this->sesi->buka(
                ControllingJadwal::with('kegiatan')->findOrFail($d['jadwal_id']),
                $d['tanggal'], null, $this->nama());
        } catch (\DomainException $e) {
            return back()->withErrors(['sesi' => $e->getMessage()]);
        }

        return back()->with('success',
            "Sesi {$sesi->kegiatan?->nama} dibuka ({$sesi->jumlah_peserta} peserta). Petugas dapat mulai mengabsen.");
    }

    public function tutup(Request $request, ControllingSesi $sesi)
    {
        $paksa = $request->boolean('paksa');

        try {
            $sesi = $this->sesi->tutup($sesi, $this->nama(), $paksa);
        } catch (\DomainException $e) {
            return back()->withErrors(['sesi' => $e->getMessage()]);
        }

        return back()->with('success', $paksa
            ? 'Sesi ditutup paksa — peserta yang tidak ditandai dicatat ALPHA atas nama Anda.'
            : ('Sesi ditutup' . ($sesi->tidak_lengkap ? ' dan ditandai tidak lengkap.' : '.')));
    }

    public function bukaUlang(ControllingSesi $sesi)
    {
        $this->sesi->bukaUlang($sesi, $this->nama());

        return back()->with('success', 'Sesi dibuka ulang — petugas dapat memperbaiki tandanya.');
    }

    public function tiadakan(Request $request)
    {
        $d = $request->validate([
            'jadwal_id' => 'required|integer|exists:controlling_jadwal,id',
            'tanggal'   => 'required|date',
            'alasan'    => 'required|string|max:255',
        ]);

        try {
            $this->sesi->tiadakan(
                ControllingJadwal::with('kegiatan')->findOrFail($d['jadwal_id']),
                $d['tanggal'], $d['alasan'], $this->nama());
        } catch (\DomainException $e) {
            return back()->withErrors(['sesi' => $e->getMessage()]);
        }

        return back()->with('success', 'Kegiatan dinyatakan ditiadakan — tidak ada santri yang dinilai.');
    }

    /** Koreksi satu baris oleh admin (sesi yang sudah ditutup pun boleh). */
    public function tandai(Request $request, ControllingSesi $sesi)
    {
        $d = $request->validate([
            'santri_id' => 'required|integer',
            'status'    => 'required|string',
        ]);

        try {
            $this->sesi->tandai($sesi, (int) $d['santri_id'], $d['status'], null, $this->nama());
        } catch (\DomainException $e) {
            return back()->withErrors(['sesi' => $e->getMessage()]);
        }

        return back()->with('success', 'Status diperbarui.');
    }
}
