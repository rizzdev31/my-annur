<?php

namespace App\Http\Controllers\Superadmin\Education;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Ujian;
use App\Models\UjianSesi;
use App\Models\UjianRuangan;
use App\Models\UjianPeserta;
use App\Services\UjianService;
use App\Services\UjianRuanganService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * UJIAN SEKOLAH (admin). Seluruh aturan ada di UjianService — controller ini
 * hanya memvalidasi masukan dan menyusun pesan.
 *
 * Inval penjaga sengaja HANYA dari sini (keputusan 8 Okt 2026): guru tidak
 * mencari penggantinya sendiri untuk tugas jaga, panitia yang mengatur.
 */
class UjianController extends Controller
{
    public function index(Request $request)
    {
        $tahun = (int) ($request->tahun ?: now()->year);

        $daftar = Ujian::with(['sesi.kelas:id,nama', 'sesi.mataPelajaran:id,nama',
                'sesi.penjaga.user:id,name', 'sesi.jadwal:id,ujian_sesi_id',
                'sesi.penjagaSesi.tenagaPendidik.user:id,name',
                'ruangan', 'dibuatOleh:id,name'])
            ->whereYear('tanggal_mulai', $tahun)
            ->orderByDesc('tanggal_mulai')->get()
            ->map(fn ($u) => $this->paketPayload($u));

        return Inertia::render('Admin/SmartEducation/Ujian/Index', [
            'ujian'      => $daftar,
            'tahun'      => $tahun,
            'opsiKelasRuang' => app(UjianRuanganService::class)->opsiKelas(),
            // Tarif vakasi jaga ujian dibekukan saat penjaga ditunjuk, jadi
            // keadaannya harus terlihat sebelum orang mulai menunjuk.
            'vakasiJaga' => app(UjianService::class)->keadaanVakasi(),
            'kelasOpsi'  => Kelas::aktif()->reguler()->orderBy('nama')
                ->get(['id', 'nama', 'jenis'])
                ->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama, 'jenis' => $k->jenis]),
            'mapelOpsi'  => MataPelajaran::aktif()
                ->where(fn ($q) => $q->where('tipe', 'reguler')->orWhereNull('tipe'))
                ->orderBy('nama')->get(['id', 'nama', 'kode']),
            'summary'    => [
                'paket'          => $daftar->count(),
                'sesi'           => $daftar->sum(fn ($u) => count($u['sesi'])),
                'belum_penjaga'  => $daftar->sum(fn ($u) => $u['belum_penjaga']),
                'belum_diabsen'  => $daftar->sum(fn ($u) => $u['belum_diabsen']),
            ],
        ]);
    }

    private function paketPayload(Ujian $u): array
    {
        $sesi = $u->sesi->map(function (UjianSesi $s) {
            $am = $s->absensi();
            return [
                'id'          => $s->id,
                'tanggal'     => $s->tanggal->toDateString(),
                'tanggal_label' => $s->tanggal->locale('id')->isoFormat('ddd, D MMM'),
                'jam'         => $s->jamLabel(),
                'jam_mulai'   => substr((string) $s->jam_mulai, 0, 5),
                'jam_selesai' => substr((string) $s->jam_selesai, 0, 5),
                'kelas'       => $s->kelas?->nama ?? '—',
                'kelas_id'    => $s->kelas_id,
                'mapel'       => $s->mataPelajaran?->nama ?? '—',
                'ruangan'     => $s->ruangan,
                'jumlah_jp'   => $s->jumlah_jp,
                'penjaga'     => $s->penjaga?->user?->name,
                'penjaga_id'  => $s->penjaga_id,
                'nominal_vakasi' => (float) $s->nominal_vakasi,
                'vakasi_dibayar' => $s->vakasi_dibayar,
                // Keadaan sesi: belum berpenjaga → belum diabsen → dijaga / di-inval
                'status'      => $this->statusSesi($s, $am),
                'inval_oleh'  => $am?->digantikanOleh?->user?->name,
                // Penjaga pendamping — satu ruang boleh dijaga lebih dari
                // satu guru. Yang utama tidak ikut di sini; ia sudah tampil
                // sebagai `penjaga`.
                'pendamping'  => $s->penjagaSesi->where('is_utama', false)->map(fn ($p) => [
                    'id'      => $p->tenaga_pendidik_id,
                    'nama'    => $p->tenagaPendidik?->user?->name ?? '—',
                    'nominal' => (float) $p->nominal_vakasi,
                    'dibayar' => (bool) $p->vakasi_dibayar,
                ])->values(),
                'sudah_dijaga'=> $s->sudahDijaga(),
                'catatan'     => $s->catatan,
            ];
        })->values();

        return [
            'id'              => $u->id,
            'nama'            => $u->nama,
            'tanggal_mulai'   => $u->tanggal_mulai->toDateString(),
            'tanggal_selesai' => $u->tanggal_akhir->toDateString(),
            'rentang'         => $u->durasi_hari > 1
                ? $u->tanggal_mulai->locale('id')->isoFormat('D MMM') . ' – ' . $u->tanggal_akhir->locale('id')->isoFormat('D MMM YYYY')
                : $u->tanggal_mulai->locale('id')->isoFormat('D MMMM YYYY'),
            'durasi_hari'     => $u->durasi_hari,
            'keterangan'      => $u->keterangan,
            'is_aktif'        => $u->is_aktif,
            'is_dibatalkan'   => $u->is_dibatalkan,
            'alasan_pembatalan' => $u->alasan_pembatalan,
            'libur_aktif'     => $u->liburPembelajaran && !$u->liburPembelajaran->is_dibatalkan,
            'dibuat_oleh'     => $u->dibuatOleh?->name,
            'sesi'            => $sesi,
            // Ruangan + ringkasan penempatan. Satuan ujian sekarang RUANG,
            // jadi layar perlu tahu daya tampung dan berapa yang sudah duduk
            // sebelum panitia menyusun jadwal sesi.
            'ruangan'         => app(UjianRuanganService::class)->ringkas($u),
            'belum_penjaga'   => $sesi->whereNull('penjaga_id')->count(),
            'belum_diabsen'   => $sesi->where('sudah_dijaga', false)->whereNotNull('penjaga_id')->count(),
            'tanggal_cakupan' => $u->tanggalCakupan(),
        ];
    }

    private function statusSesi(UjianSesi $s, $am): string
    {
        if (!$s->penjaga_id)            return 'belum_penjaga';
        if ($am && $am->digantikan_oleh) return $s->sudahDijaga() ? 'dijaga_inval' : 'inval';
        if ($s->sudahDijaga())           return 'dijaga';
        if ($am && $am->status === 'tidak_terlaksana') return 'tidak_dijaga';

        return 'ditugaskan';
    }

    // ══════════════════════════════════════════════════════════════════════
    // Paket
    // ══════════════════════════════════════════════════════════════════════

    public function store(Request $request)
    {
        $d = $request->validate([
            'nama'            => 'required|string|max:150',
            'tanggal_mulai'   => 'required|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'keterangan'      => 'nullable|string|max:500',
        ]);

        $ujian = app(UjianService::class)->buat($d, Auth::id());

        return back()->with('success', "Paket ujian \"{$ujian->nama}\" dibuat. "
            . 'Susun jadwal sesinya, lalu tunjuk penjaganya.');
    }

    /** Ubah paket yang sedang berjalan — terutama rentang tanggalnya. */
    public function update(Request $request, Ujian $ujian)
    {
        $d = $request->validate([
            'nama'            => 'required|string|max:120',
            'tanggal_mulai'   => 'required|date',
            'tanggal_selesai' => 'nullable|date',
            'keterangan'      => 'nullable|string|max:255',
        ]);

        try {
            $h = app(UjianService::class)->ubah($ujian, $d);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $pesan = "Paket \"{$d['nama']}\" diperbarui — {$h['hari']} hari.";
        if ($h['libur_disinkron']) {
            $pesan .= $h['dibersihkan']
                ? ' Tanda libur pembelajaran dipasang ulang mengikuti rentang baru:'
                    . ' hari yang keluar dikembalikan ke pembelajaran biasa, hari yang masuk ikut diliburkan.'
                : ' Cakupan libur pembelajaran disegarkan.';
        }

        return back()->with('success', $pesan);
    }

    public function batalkan(Request $request, Ujian $ujian)
    {
        $d = $request->validate(['alasan' => 'nullable|string|max:255']);

        $h = app(UjianService::class)->batalkan($ujian, $d['alasan'] ?? null, Auth::id());

        $pesan = "Paket \"{$ujian->nama}\" dibatalkan: {$h['sesi']} sesi dibersihkan";
        if ($h['absensi']) $pesan .= ", {$h['absensi']} absensi dihapus";
        if ($h['terbayar']) $pesan .= ". {$h['terbayar']} sesi dipertahankan karena vakasinya sudah dibayar";

        return back()->with('success', $pesan . '. Pembelajaran reguler dipulihkan.');
    }

    /** Matikan pembelajaran reguler kelas-kelas yang berujian (atau perbarui cakupannya). */
    public function sinkronLibur(Ujian $ujian)
    {
        $libur = app(UjianService::class)->sinkronLiburPembelajaran($ujian);
        if (!$libur) {
            return back()->with('error', 'Belum ada sesi ujian — tidak ada kelas yang perlu diliburkan.');
        }

        return back()->with('success', 'Pembelajaran reguler kelas peserta ujian dimatikan. '
            . 'Absensi santri hari itu dicatat lewat sesi ujian, bukan lewat libur, '
            . 'supaya kehadirannya tidak terhitung dua kali.');
    }

    // ══════════════════════════════════════════════════════════════════════
    // Sesi
    // ══════════════════════════════════════════════════════════════════════

    public function storeSesi(Request $request, Ujian $ujian)
    {
        // Satuan sesi boleh RUANG (pola baru) atau KELAS (pola lama) — salah
        // satu wajib ada. Sebelumnya `kelas_id` required, sehingga sesi
        // berbasis ruang sama sekali tidak bisa dibuat dari layar ini
        // meskipun layanannya sudah mendukung.
        $d = $request->validate([
            'tanggal'           => 'required|date',
            'jam_mulai'         => 'required|date_format:H:i,H:i:s',
            'jam_selesai'       => 'required|date_format:H:i,H:i:s',
            'ujian_ruangan_id'  => 'nullable|required_without:kelas_id|integer|exists:ujian_ruangan,id',
            'kelas_id'          => 'nullable|required_without:ujian_ruangan_id|integer|exists:kelas,id',
            'mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'ruangan'           => 'nullable|string|max:50',
            'penjaga_id'        => 'nullable|exists:tenaga_pendidik,id',
            'catatan'           => 'nullable|string|max:255',
        ], [
            'ujian_ruangan_id.required_without' => 'Pilih ruang ujian atau kelasnya.',
            'kelas_id.required_without'         => 'Pilih ruang ujian atau kelasnya.',
        ]);

        try {
            app(UjianService::class)->tambahSesi($ujian, $d);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Sesi ujian ditambahkan.');
    }

    /** Susun banyak sesi sekaligus: slot jam × kelas × tanggal. */
    public function generateSesi(Request $request, Ujian $ujian)
    {
        $d = $request->validate([
            // Sasarannya ruang ATAU kelas — sama seperti sesi satuan.
            'ruangan_ids'            => 'nullable|required_without:kelas_ids|array|min:1',
            'ruangan_ids.*'          => 'integer|exists:ujian_ruangan,id',
            'kelas_ids'              => 'nullable|required_without:ruangan_ids|array|min:1',
            'kelas_ids.*'            => 'integer|exists:kelas,id',
            'slot'                   => 'required|array|min:1',
            'slot.*.tanggal'         => 'required|date',
            'slot.*.jam_mulai'       => 'required|date_format:H:i,H:i:s',
            'slot.*.jam_selesai'     => 'required|date_format:H:i,H:i:s',
            'slot.*.mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'slot.*.ruangan'         => 'nullable|string|max:50',
        ], [
            'ruangan_ids.required_without' => 'Pilih ruang ujian atau kelasnya.',
            'kelas_ids.required_without'   => 'Pilih ruang ujian atau kelasnya.',
        ]);

        $h = app(UjianService::class)->generateSesi($ujian, $d['slot'], ! empty($d['ruangan_ids'])
            ? ['ruangan' => $d['ruangan_ids']]
            : ['kelas' => $d['kelas_ids']]);

        $pesan = "{$h['dibuat']} sesi dibuat";
        if ($h['dilewati']) {
            $pesan .= ", {$h['dilewati']} dilewati: " . implode(' · ', array_slice($h['alasan'], 0, 4))
                . (count($h['alasan']) > 4 ? ' …' : '');
        }

        return back()->with($h['dibuat'] ? 'success' : 'error', $pesan . '.');
    }

    public function destroySesi(UjianSesi $ujianSesi)
    {
        try {
            app(UjianService::class)->hapusSesi($ujianSesi);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Sesi ujian dihapus beserta jadwal & absensinya.');
    }

    // ══════════════════════════════════════════════════════════════════════
    // Penjaga
    // ══════════════════════════════════════════════════════════════════════

    /** Kandidat penjaga + alasan bila tidak bisa (JSON). */
    // ═══════════════════════════════════════════════════════════════════
    // Ruangan & penempatan peserta
    // ═══════════════════════════════════════════════════════════════════

    public function storeRuangan(Request $request, Ujian $ujian)
    {
        $d = $request->validate([
            'nama'      => 'required|string|max:60',
            'kapasitas' => 'nullable|integer|min:1|max:200',
            'lokasi'    => 'nullable|string|max:100',
            'urutan'    => 'nullable|integer|min:0|max:999',
        ]);

        app(UjianRuanganService::class)->simpanRuangan($ujian, $d);

        return back()->with('success', "Ruang {$d['nama']} ditambahkan.");
    }

    /** Buat "Ruang 1".."Ruang N" sekaligus — mengetik sepuluh ruang itu kerja sia-sia. */
    public function ruanganMassal(Request $request, Ujian $ujian)
    {
        $d = $request->validate([
            'jumlah'    => 'required|integer|min:1|max:50',
            'kapasitas' => 'required|integer|min:1|max:200',
            'awalan'    => 'nullable|string|max:20',
        ]);

        $n = app(UjianRuanganService::class)
            ->buatRuanganMassal($ujian, $d['jumlah'], $d['kapasitas'], $d['awalan'] ?: 'Ruang');

        return back()->with('success', "{$n} ruang dibuat.");
    }

    public function destroyRuangan(UjianRuangan $ujianRuangan)
    {
        try {
            app(UjianRuanganService::class)->hapusRuangan($ujianRuangan);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Ruang dihapus.');
    }

    /**
     * Sebar santri kelas terpilih ke seluruh ruang.
     *
     * Selalu menulis ulang penempatan paket ini — menambal sebagian
     * menghasilkan denah separuh lama separuh baru dengan nomor kursi yang
     * bentrok, lebih buruk daripada mengacak dan mencetak ulang.
     */
    public function sebarPeserta(Request $request, Ujian $ujian)
    {
        $d = $request->validate([
            'kelas'    => 'required|array|min:1',
            'kelas.*'  => 'integer|exists:kelas,id',
            'pola'     => 'nullable|in:selang_kelas,acak,urut_nama',
            // Centang nama. Dikirim hanya bila panitia memang menyaring;
            // tanpa kunci ini seluruh anggota kelas terpilih ikut disebar.
            'santri'   => 'nullable|array',
            'santri.*' => 'integer|exists:santri,id',
        ]);

        try {
            $h = app(UjianRuanganService::class)->sebarPeserta(
                $ujian,
                $d['kelas'],
                $d['pola'] ?? 'selang_kelas',
                $d['santri'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $pesan = sprintf('%d santri ditempatkan ke %d ruang.', $h['ditempatkan'], $h['ruangan']);
        if ($h['tak_tertampung'] > 0) {
            // Diberitahukan terang-terangan: santri yang tidak kebagian kursi
            // tidak akan muncul di daftar hadir mana pun, dan diamnya mudah
            // dikira sudah beres.
            $pesan .= sprintf(' PERHATIAN: %d santri TIDAK tertampung — tambah ruang atau besarkan kapasitas,'
                . ' lalu sebar ulang.', $h['tak_tertampung']);
        }

        return back()->with('success', $pesan);
    }

    /**
     * Daftar nama untuk layar centang. JSON, bukan prop halaman: ratusan nama
     * tidak perlu ikut di setiap muat ulang daftar paket.
     */
    public function calonPeserta(Request $request, Ujian $ujian): JsonResponse
    {
        $d = $request->validate([
            'kelas'   => 'required|array|min:1',
            'kelas.*' => 'integer|exists:kelas,id',
        ]);

        return response()->json([
            'data' => app(UjianRuanganService::class)->daftarSantri($ujian, $d['kelas']),
        ]);
    }

    /** Tempatkan nama-nama yang dicentang ke satu ruang (tanpa mengacak ulang). */
    public function tempatkanRuang(Request $request, UjianRuangan $ujianRuangan)
    {
        $d = $request->validate([
            'santri'   => 'required|array|min:1',
            'santri.*' => 'integer|exists:santri,id',
        ]);

        try {
            $h = app(UjianRuanganService::class)->tempatkanKeRuang($ujianRuangan, $d['santri']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $pesan = sprintf('%s kini berisi %d santri.', $ujianRuangan->nama, $h['terisi']);
        if ($h['dipindah'] > 0) {
            $pesan .= sprintf(' %d di antaranya dipindahkan dari ruang lain.', $h['dipindah']);
        }
        if ($h['ditolak'] > 0) {
            // Disebut terang-terangan: santri yang tidak kebagian kursi tidak
            // akan muncul di daftar hadir mana pun, dan diamnya mudah dikira
            // sudah beres.
            $pesan .= sprintf(' PERHATIAN: %d nama TIDAK tertampung karena ruang penuh'
                . ' — besarkan kapasitasnya atau pakai ruang lain.', $h['ditolak']);
        }

        return back()->with($h['ditolak'] > 0 ? 'warning' : 'success', $pesan);
    }

    /** Ubah nama/kapasitas/lokasi satu ruang. */
    public function updateRuangan(Request $request, UjianRuangan $ujianRuangan)
    {
        $d = $request->validate([
            'nama'      => 'required|string|max:50',
            'kapasitas' => 'required|integer|min:1|max:200',
            'lokasi'    => 'nullable|string|max:100',
        ]);

        try {
            app(UjianRuanganService::class)
                ->simpanRuangan($ujianRuangan->ujian, $d, $ujianRuangan);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Ruang diperbarui.');
    }

    /** Keluarkan satu santri dari ruangnya (batal ikut / salah tempat). */
    public function keluarkanPeserta(UjianPeserta $ujianPeserta)
    {
        $nama = $ujianPeserta->santri?->nama_lengkap ?? 'Santri';
        app(UjianRuanganService::class)->keluarkanPeserta($ujianPeserta);

        return back()->with('success', $nama . ' dikeluarkan dari ruang. Nomor kursi dirapikan.');
    }

    public function pindahPeserta(Request $request, UjianPeserta $ujianPeserta)
    {
        $d = $request->validate(['ujian_ruangan_id' => 'required|integer|exists:ujian_ruangan,id']);

        try {
            app(UjianRuanganService::class)
                ->pindahPeserta($ujianPeserta, UjianRuangan::findOrFail($d['ujian_ruangan_id']));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Peserta dipindahkan.');
    }

    /** Denah tempat duduk satu ruang — untuk dicetak dan ditempel di pintu. */
    public function denah(UjianRuangan $ujianRuangan)
    {
        $ujianRuangan->load(['ujian:id,nama,tanggal_mulai,tanggal_selesai']);

        return Inertia::render('Admin/SmartEducation/Ujian/Denah', [
            'ruangan' => [
                'id'        => $ujianRuangan->id,
                'nama'      => $ujianRuangan->nama,
                'lokasi'    => $ujianRuangan->lokasi,
                'kapasitas' => $ujianRuangan->kapasitas,
                'ujian'     => $ujianRuangan->ujian?->nama,
            ],
            'peserta' => $ujianRuangan->peserta()->with(['santri:id,nama_lengkap,nip', 'kelas:id,nama'])
                ->get()->map(fn ($p) => [
                    'id'    => $p->id,
                    'kursi' => $p->nomor_kursi,
                    'nama'  => $p->santri?->nama_lengkap ?? '—',
                    'nisn'  => $p->santri?->nip,
                    'kelas' => $p->kelas?->nama ?? '—',
                ]),

            // Ruang lain di paket yang sama, berikut sisa kursinya — supaya
            // memindahkan seseorang tidak perlu membuka tab lain untuk tahu
            // ke mana ia masih muat.
            'ruangLain' => UjianRuangan::where('ujian_id', $ujianRuangan->ujian_id)
                ->whereKeyNot($ujianRuangan->id)->withCount('peserta')->terurut()->get()
                ->map(fn ($r) => [
                    'id'    => $r->id,
                    'nama'  => $r->nama,
                    'sisa'  => max(0, (int) $r->kapasitas - (int) $r->peserta_count),
                    'label' => $r->nama . ' — sisa ' . max(0, (int) $r->kapasitas - (int) $r->peserta_count) . ' kursi',
                ])->values(),
            'sesi' => $ujianRuangan->sesi()->with('mataPelajaran:id,nama')
                ->orderBy('tanggal')->orderBy('jam_mulai')->get()
                ->map(fn ($x) => [
                    'tanggal' => $x->tanggal?->locale('id')->isoFormat('ddd, D MMM'),
                    'jam'     => $x->jamLabel(),
                    'mapel'   => $x->mataPelajaran?->nama ?? '—',
                ]),
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // Penjaga pendamping
    // ═══════════════════════════════════════════════════════════════════

    public function tambahPendamping(Request $request, UjianSesi $ujianSesi)
    {
        $d = $request->validate(['tenaga_pendidik_id' => 'required|integer|exists:tenaga_pendidik,id']);

        try {
            app(UjianService::class)->tambahPendamping($ujianSesi, (int) $d['tenaga_pendidik_id']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penjaga pendamping ditambahkan.');
    }

    public function lepasPendamping(Request $request, UjianSesi $ujianSesi)
    {
        $d = $request->validate(['tenaga_pendidik_id' => 'required|integer']);

        try {
            app(UjianService::class)->lepasPendamping($ujianSesi, (int) $d['tenaga_pendidik_id']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pendamping dilepas.');
    }

    public function calonPenjaga(UjianSesi $ujianSesi): JsonResponse
    {
        return response()->json(['success' => true, 'data' => [
            'sesi' => [
                'tanggal' => $ujianSesi->tanggal->toDateString(),
                'jam'     => $ujianSesi->jamLabel(),
                'kelas'   => $ujianSesi->kelas?->nama,
                'mapel'   => $ujianSesi->mataPelajaran?->nama,
                'penjaga_id' => $ujianSesi->penjaga_id,
            ],
            'calon' => app(UjianService::class)->calonPenjaga($ujianSesi),
        ]]);
    }

    public function tunjukPenjaga(Request $request, UjianSesi $ujianSesi)
    {
        $d = $request->validate(['penjaga_id' => 'required|exists:tenaga_pendidik,id']);

        try {
            $sesi = app(UjianService::class)->tunjukPenjaga($ujianSesi, (int) $d['penjaga_id']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penjaga ditetapkan: ' . ($sesi->penjaga?->user?->name ?? '—')
            . '. Sesi ujian kini muncul di aplikasi guru untuk diabsen.');
    }

    public function lepasPenjaga(UjianSesi $ujianSesi)
    {
        try {
            app(UjianService::class)->lepasPenjaga($ujianSesi);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penjaga dilepas — sesi ini kembali tanpa penjaga.');
    }

    /** Sebar penjaga otomatis & merata ke sesi yang belum berpenjaga. */
    public function sebarPenjaga(Ujian $ujian)
    {
        $h = app(UjianService::class)->sebarPenjaga($ujian);

        $pesan = "{$h['ditunjuk']} sesi mendapat penjaga";
        if ($h['gagal']) {
            $pesan .= ", {$h['gagal']} gagal: " . implode(' · ', array_slice($h['alasan'], 0, 3))
                . (count($h['alasan']) > 3 ? ' …' : '');
        }

        return back()->with($h['ditunjuk'] ? 'success' : 'error', $pesan . '.');
    }

    // ══════════════════════════════════════════════════════════════════════
    // Inval penjaga
    // ══════════════════════════════════════════════════════════════════════

    public function inval(Request $request, UjianSesi $ujianSesi)
    {
        $d = $request->validate([
            'pengganti_id' => 'required|exists:tenaga_pendidik,id',
            'alasan'       => 'nullable|string|max:255',
        ]);

        try {
            app(UjianService::class)->invalPenjaga($ujianSesi, (int) $d['pengganti_id'], $d['alasan'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $nama = \App\Models\TenagaPendidik::find($d['pengganti_id'])?->user?->name ?? 'Guru pengganti';

        return back()->with('success', "Sesi dialihkan ke {$nama}. "
            . 'Vakasi jaga ujian ikut pindah ke pengganti setelah ia mengabsen.');
    }

    public function batalInval(UjianSesi $ujianSesi)
    {
        try {
            app(UjianService::class)->batalkanInval($ujianSesi);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Inval dibatalkan — sesi kembali menjadi tugas penjaga yang ditunjuk.');
    }
}
