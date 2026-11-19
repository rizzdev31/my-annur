<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\TenagaPendidik;
use App\Services\AgendaSantriService;
use App\Services\SasaranSantriService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Agenda Santri — layar admin.
 *
 * Seluruh keputusan (siapa terundang, apa arti satu pemindaian, kapan izin
 * terbit, siapa boleh memindai) dipegang AgendaSantriService. Controller ini
 * hanya memvalidasi masukan dan menyusun tampilan — supaya pintu PWA guru
 * yang memindai hal yang sama tidak pernah berperilaku berbeda.
 */
class AgendaController extends Controller
{
    public function index(Request $request)
    {
        $daftar = Agenda::with(['sasaran', 'petugas.tenagaPendidik.user:id,name'])
            ->terurut()->get()
            ->map(fn ($a) => $this->bentuk($a));

        return Inertia::render('Admin/Kesiswaan/Agenda/Index', [
            'agenda'     => $daftar,
            'opsiKelas'  => Kelas::where('is_aktif', true)
                ->orderBy('jenis')->orderByRaw('CAST(tingkat AS UNSIGNED)')->orderBy('nama')
                ->get(['id', 'nama', 'jenis', 'tingkat']),
            'opsiSantri' => Santri::where('is_aktif', true)->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap', 'nip'])
                ->map(fn ($x) => ['id' => $x->id, 'nama' => $x->nama_lengkap, 'nisn' => $x->nip]),
            'opsiPetugas' => TenagaPendidik::whereHas('user')->with('user:id,name')
                ->where('is_aktif', true)->get()
                ->map(fn ($t) => ['id' => $t->id, 'nama' => $t->user?->name ?? $t->nama ?? '—'])
                ->sortBy('nama')->values(),
        ]);
    }

    /** Layar satu agenda: rekap + daftar peserta + panel pemindai. */
    public function show(Agenda $agenda)
    {
        $peserta = $agenda->peserta()->with('santri:id,nama_lengkap,nip')
            ->get()
            ->map(fn ($p) => [
                'id'        => $p->id,
                'santri'    => $p->santri?->nama_lengkap ?? '—',
                'nisn'      => $p->santri?->nip,
                'status'    => $p->status,
                'hadir'     => $p->waktu_hadir?->format('H:i'),
                'jemput'    => $p->waktu_jemput?->format('H:i'),
                'kembali'   => $p->waktu_kembali?->format('H:i'),
                'terlambat' => $p->terlambat_menit,
                'telat_teks'=> $p->terlambat() ? AgendaSantriService::sebutDurasi((int) $p->terlambat_menit) : null,
                'penjemput' => $p->penjemput_nama,
                'hubungan'  => $p->penjemput_hubungan,
                'catatan'   => $p->catatan,
            ])
            // Yang perlu perhatian lebih dulu: belum kembali, lalu belum datang.
            ->sortBy(fn ($p) => match ($p['status']) {
                AgendaSantriService::DIJEMPUT => 0,
                AgendaSantriService::DIUNDANG => 1,
                AgendaSantriService::TIDAK_HADIR => 2,
                default => 3,
            })->values();

        return Inertia::render('Admin/Kesiswaan/Agenda/Show', [
            'agenda'  => $this->bentuk($agenda),
            'peserta' => $peserta,
            'rekap'   => AgendaSantriService::rekap($agenda),
        ]);
    }

    public function store(Request $request)
    {
        $d = $this->aturan($request);

        $agenda = Agenda::create($this->kolom($d, $request) + ['dibuat_oleh' => $request->user()->id]);

        AgendaSantriService::simpanSasaran($agenda, $this->sasaran($request));
        $this->simpanPetugas($agenda, $request);

        return redirect()->route('admin.agenda.show', $agenda)
            ->with('success', 'Agenda dibuat sebagai draf. Periksa sasarannya, lalu terbitkan.');
    }

    public function update(Request $request, Agenda $agenda)
    {
        $d = $this->aturan($request);

        $agenda->update($this->kolom($d, $request));
        AgendaSantriService::simpanSasaran($agenda, $this->sasaran($request));
        $this->simpanPetugas($agenda, $request);

        return back()->with('success', 'Agenda diperbarui.');
    }

    public function terbitkan(Agenda $agenda)
    {
        try {
            $h = AgendaSantriService::terbitkan($agenda);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', sprintf(
            'Agenda terbit. %d peserta baru diundang (total %d), %d pemberitahuan terkirim ke wali.',
            $h['peserta_baru'], $h['total_peserta'], $h['notifikasi']));
    }

    public function tutup(Agenda $agenda)
    {
        $h = AgendaSantriService::tutup($agenda);

        $pesan = "Agenda ditutup. {$h['ditandai_tidak_hadir']} peserta ditandai tidak hadir.";
        if ($h['belum_kembali'] > 0) {
            // Diberitahukan terang-terangan: santri yang belum kembali adalah
            // hal yang harus ditindak, bukan angka yang lewat begitu saja.
            $pesan .= " PERHATIAN: {$h['belum_kembali']} santri tercatat dijemput tetapi belum dikembalikan.";
        }

        return back()->with('success', $pesan);
    }

    public function bukaLagi(Agenda $agenda)
    {
        AgendaSantriService::bukaLagi($agenda);

        return back()->with('success', 'Agenda dibuka kembali — pemindaian bisa dilanjutkan.');
    }

    /** Pemindaian dari layar admin (kamera atau ketik manual). */
    public function pindai(Request $request, Agenda $agenda)
    {
        $d = $request->validate([
            'kode'               => 'required|string|max:120',
            'penjemput_nama'     => 'nullable|string|max:100',
            'penjemput_hubungan' => 'nullable|string|max:40',
            'catatan'            => 'nullable|string|max:255',
        ]);

        if (!AgendaSantriService::bolehMemindai($agenda, $request->user())) {
            return response()->json(['ok' => false, 'pesan' => 'Anda tidak berhak memindai agenda ini.',
                                     'kode' => 'TIDAK_BERHAK'], 403);
        }

        $hasil = AgendaSantriService::pindai($agenda, $d['kode'], $request->user(), $d);

        return response()->json([
            'ok'      => $hasil['ok'],
            'pesan'   => $hasil['pesan'],
            'kode'    => $hasil['kode'],
            'peserta' => $hasil['peserta'] ? [
                'santri'  => $hasil['peserta']->santri?->nama_lengkap,
                'nisn'    => $hasil['peserta']->santri?->nip,
                'status'  => $hasil['peserta']->status,
                'jemput'  => $hasil['peserta']->waktu_jemput?->format('H:i'),
                'kembali' => $hasil['peserta']->waktu_kembali?->format('H:i'),
                'telat'   => $hasil['peserta']->terlambat_menit,
            ] : null,
            'rekap' => AgendaSantriService::rekap($agenda->refresh()),
        ]);
    }

    public function destroy(Agenda $agenda)
    {
        // Agenda yang sudah dipindai menyimpan jejak kehadiran orang; ia
        // dibatalkan, bukan dihapus.
        if ($agenda->peserta()->whereIn('status', [AgendaSantriService::HADIR,
                AgendaSantriService::DIJEMPUT, AgendaSantriService::KEMBALI])->exists()) {
            $agenda->update(['status' => AgendaSantriService::BATAL]);

            return redirect()->route('admin.agenda.index')
                ->with('success', 'Agenda dibatalkan. Jejak kehadiran yang sudah tercatat tetap disimpan.');
        }

        $agenda->delete();

        return redirect()->route('admin.agenda.index')->with('success', 'Agenda dihapus.');
    }

    // ── pembantu ─────────────────────────────────────────────────────────

    private function aturan(Request $request): array
    {
        return $request->validate([
            'judul'         => 'required|string|max:150',
            'jenis'         => 'required|in:undangan,penjengukan',
            'deskripsi'     => 'nullable|string|max:2000',
            'lokasi'        => 'nullable|string|max:150',
            'tanggal'       => 'required|date',
            'jam_mulai'     => 'nullable|date_format:H:i,H:i:s',
            'jam_selesai'   => 'nullable|date_format:H:i,H:i:s',
            'batas_kembali' => 'nullable|date_format:H:i,H:i:s',
            'wajib_kembali' => 'boolean',

            'sasaran_semua'     => 'boolean',
            'sasaran_santri'    => 'array',
            'sasaran_santri.*'  => 'integer|exists:santri,id',
            'sasaran_kelas'     => 'array',
            'sasaran_kelas.*'   => 'integer|exists:kelas,id',
            'sasaran_jenjang'   => 'array',
            'sasaran_jenjang.*' => 'in:smp,ma',

            'petugas'   => 'array',
            'petugas.*' => 'integer|exists:tenaga_pendidik,id',
        ]);
    }

    private function kolom(array $d, Request $request): array
    {
        $penjengukan = $d['jenis'] === AgendaSantriService::PENJENGUKAN;

        return [
            'judul'       => $d['judul'],
            'jenis'       => $d['jenis'],
            'deskripsi'   => $d['deskripsi'] ?? null,
            'lokasi'      => $d['lokasi'] ?? null,
            'tanggal'     => $d['tanggal'],
            'jam_mulai'   => $d['jam_mulai'] ?? null,
            'jam_selesai' => $d['jam_selesai'] ?? null,
            // Dikosongkan untuk undangan supaya tidak ada batas kembali yang
            // menggantung pada agenda yang memang tidak mengenal kembali.
            'batas_kembali' => $penjengukan ? ($d['batas_kembali'] ?? null) : null,
            'wajib_kembali' => $penjengukan ? $request->boolean('wajib_kembali') : false,
        ];
    }

    private function sasaran(Request $request): array
    {
        return [
            'semua'   => $request->boolean('sasaran_semua'),
            'santri'  => $request->input('sasaran_santri', []),
            'kelas'   => $request->input('sasaran_kelas', []),
            'jenjang' => $request->input('sasaran_jenjang', []),
        ];
    }

    private function simpanPetugas(Agenda $agenda, Request $request): void
    {
        $agenda->petugas()->delete();
        foreach (array_unique($request->input('petugas', [])) as $id) {
            $agenda->petugas()->create(['tenaga_pendidik_id' => (int) $id]);
        }
    }

    private function bentuk(Agenda $a): array
    {
        $s = $a->sasaran;

        return [
            'id'          => $a->id,
            'judul'       => $a->judul,
            'jenis'       => $a->jenis,
            'deskripsi'   => $a->deskripsi,
            'lokasi'      => $a->lokasi,
            'tanggal'     => $a->tanggal?->toDateString(),
            'tanggal_teks'=> $a->tanggal?->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'jam_mulai'   => $a->jam_mulai ? substr($a->jam_mulai, 0, 5) : null,
            'jam_selesai' => $a->jam_selesai ? substr($a->jam_selesai, 0, 5) : null,
            'batas_kembali' => $a->batas_kembali ? substr($a->batas_kembali, 0, 5) : null,
            'wajib_kembali' => (bool) $a->wajib_kembali,
            'status'      => $a->status,
            'terbit_pada' => $a->terbit_pada?->format('d M Y H:i'),
            'ditutup_pada'=> $a->ditutup_pada?->format('d M Y H:i'),
            'sasaran'     => [
                'semua'   => $s->contains('tipe', 'semua'),
                'santri'  => $s->where('tipe', 'santri')->pluck('santri_id')->values(),
                'kelas'   => $s->where('tipe', 'kelas')->pluck('kelas_id')->values(),
                'jenjang' => $s->where('tipe', 'jenjang')->pluck('jenjang')->values(),
            ],
            'petugas'     => $a->petugas->pluck('tenaga_pendidik_id')->values(),
            'petugas_nama'=> $a->petugas->map(fn ($p) => $p->tenagaPendidik?->user?->name)->filter()->values(),
            // Jumlah sasaran dihitung dari ATURAN selama masih draf, dan dari
            // baris peserta setelah terbit — keduanya bisa berbeda bila ada
            // santri yang pindah kelas setelah agenda diterbitkan.
            'jumlah_sasaran' => $a->status === AgendaSantriService::DRAF
                ? AgendaSantriService::pratinjauSasaran($a)
                : $a->peserta()->count(),
            'rekap' => $a->status === AgendaSantriService::DRAF ? null : AgendaSantriService::rekap($a),
        ];
    }
}
