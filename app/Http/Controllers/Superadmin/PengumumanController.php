<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Pengumuman;
use App\Models\Santri;
use App\Services\NotifikasiService;
use App\Services\PengumumanSantriService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * Kelola Pengumuman — superadmin only (fail-safe via middleware 'akses',
 * route tak dipetakan ke modul RBAC).
 *
 * Dua catatan lama yang sudah TIDAK berlaku, ditinggalkan di sini supaya
 * tidak dihidupkan kembali tanpa sengaja:
 *  - "Hanya SATU pengumuman aktif pada satu waktu" — gugur 26 Sep 2026,
 *    beberapa boleh aktif bersamaan.
 *  - "Pop-up aplikasi Flutter" — pembacanya kini aplikasi/PWA guru DAN
 *    PWA wali santri, dan siapa melihat apa ditentukan kolom `sasaran`
 *    lewat PengumumanSantriService.
 */
class PengumumanController extends Controller
{
    public function index()
    {
        $list = Pengumuman::with('penerima')->orderByDesc('aktif')->terurut()->get()
            ->map(fn($p) => [
                'id'         => $p->id,
                'judul'      => $p->judul,
                'tipe'       => $p->tipe ?? 'gambar',
                'gambar_url' => $p->gambar_url,
                'file_url'   => $p->file_url,
                'nama_file'  => $p->nama_file,
                'isi'        => $p->isi,
                'link_url'   => $p->link_url,
                'aktif'      => $p->aktif,
                'urutan'     => $p->urutan,
                'sumber_tipe'=> $p->sumber_tipe,
                'sumber_id'  => $p->sumber_id,
                'updated_at' => $p->updated_at?->format('d M Y H:i'),
                'sasaran'    => $p->sasaran ?? PengumumanSantriService::UMUM,
                'penerima'   => [
                    'santri'  => $p->penerima->where('tipe', 'santri')->pluck('santri_id')->values(),
                    'kelas'   => $p->penerima->where('tipe', 'kelas')->pluck('kelas_id')->values(),
                    'jenjang' => $p->penerima->where('tipe', 'jenjang')->pluck('jenjang')->values(),
                ],
                // Keterbacaan hanya dihitung untuk pengumuman yang memang punya
                // sasaran santri — menghitungnya untuk pengumuman guru berarti
                // query sia-sia tiap layar dibuka.
                'statistik'  => in_array($p->sasaran, PengumumanSantriService::UNTUK_SANTRI, true)
                    ? PengumumanSantriService::statistik($p)
                    : null,
            ]);

        return Inertia::render('Admin/Pengaturan/Pengumuman/Index', [
            'pengumuman' => $list,
            // Bahan pemilih sasaran. 167 santri & 9 kelas — cukup kecil untuk
            // dikirim sekali daripada menambah endpoint pencarian tersendiri.
            'opsiKelas'  => Kelas::where('is_aktif', true)
                ->orderBy('jenis')->orderByRaw('CAST(tingkat AS UNSIGNED)')->orderBy('nama')
                ->get(['id', 'nama', 'jenis', 'tingkat'])
                ->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama, 'jenis' => $k->jenis, 'tingkat' => $k->tingkat]),
            'opsiSantri' => Santri::where('is_aktif', true)->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap', 'nip'])
                ->map(fn ($x) => ['id' => $x->id, 'nama' => $x->nama_lengkap, 'nisn' => $x->nip]),
        ]);
    }

    public function store(Request $request)
    {
        // Pengumuman kini boleh berupa pamflet GAMBAR atau berkas PDF (mis. notulensi
        // rapat), dan boleh AKTIF bersamaan dengan pengumuman lain — dulu mengaktifkan
        // satu berarti menonaktifkan semua yang lain.
        $d = $request->validate([
            'judul'    => 'nullable|string|max:150',
            'tipe'     => 'required|in:gambar,pdf',
            'gambar'   => 'required_if:tipe,gambar|nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'file'     => 'required_if:tipe,pdf|nullable|file|mimes:pdf|max:8192',
            'isi'      => 'nullable|string|max:1000',
            'link_url' => 'nullable|url|max:255',
            'aktif'    => 'boolean',
            'urutan'   => 'nullable|integer|min:0|max:999',
            'sasaran'  => 'nullable|in:umum,guru,santri,khusus',
            'penerima_santri'   => 'array',
            'penerima_santri.*' => 'integer|exists:santri,id',
            'penerima_kelas'    => 'array',
            'penerima_kelas.*'  => 'integer|exists:kelas,id',
            'penerima_jenjang'  => 'array',
            'penerima_jenjang.*'=> 'in:smp,ma',
        ]);

        $pengumuman = Pengumuman::create([
            'judul'     => $d['judul'] ?? null,
            'tipe'      => $d['tipe'],
            'gambar'    => $request->hasFile('gambar') ? $this->simpanGambar($request->file('gambar')) : null,
            'file'      => $request->hasFile('file') ? $request->file('file')->store('pengumuman-berkas', 'public') : null,
            'nama_file' => $request->hasFile('file') ? $request->file('file')->getClientOriginalName() : null,
            'isi'       => $d['isi'] ?? null,
            'link_url'  => $d['link_url'] ?? null,
            'aktif'     => $request->boolean('aktif'),
            'urutan'    => (int) ($d['urutan'] ?? 0),
            'sasaran'   => $d['sasaran'] ?? PengumumanSantriService::UMUM,
        ]);

        return $this->simpanSasaran($pengumuman, $request, 'Pengumuman berhasil dibuat.');
    }

    public function update(Request $request, Pengumuman $pengumuman)
    {
        $d = $request->validate([
            'judul'    => 'nullable|string|max:150',
            'tipe'     => 'nullable|in:gambar,pdf',
            'gambar'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'file'     => 'nullable|file|mimes:pdf|max:8192',
            'isi'      => 'nullable|string|max:1000',
            'link_url' => 'nullable|url|max:255',
            'aktif'    => 'boolean',
            'urutan'   => 'nullable|integer|min:0|max:999',
            'sasaran'  => 'nullable|in:umum,guru,santri,khusus',
            'penerima_santri'   => 'array',
            'penerima_santri.*' => 'integer|exists:santri,id',
            'penerima_kelas'    => 'array',
            'penerima_kelas.*'  => 'integer|exists:kelas,id',
            'penerima_jenjang'  => 'array',
            'penerima_jenjang.*'=> 'in:smp,ma',
        ]);

        $update = [
            'judul'    => $d['judul'] ?? null,
            'tipe'     => $d['tipe'] ?? $pengumuman->tipe ?? 'gambar',
            'isi'      => $d['isi'] ?? null,
            'link_url' => $d['link_url'] ?? null,
            'aktif'    => $request->boolean('aktif'),
            'urutan'   => (int) ($d['urutan'] ?? $pengumuman->urutan ?? 0),
            'sasaran'  => $d['sasaran'] ?? $pengumuman->sasaran ?? PengumumanSantriService::UMUM,
        ];

        if ($request->hasFile('gambar')) {
            if ($pengumuman->gambar) Storage::disk('public')->delete($pengumuman->gambar);
            $update['gambar'] = $this->simpanGambar($request->file('gambar'));
        }
        if ($request->hasFile('file')) {
            if ($pengumuman->file) Storage::disk('public')->delete($pengumuman->file);
            $update['file']      = $request->file('file')->store('pengumuman-berkas', 'public');
            $update['nama_file'] = $request->file('file')->getClientOriginalName();
        }

        $pengumuman->update($update);

        return $this->simpanSasaran($pengumuman, $request, 'Pengumuman diperbarui.');
    }

    /**
     * Simpan daftar penerima lalu beri tahu wali bila perlu.
     *
     * Pemberitahuan dikirim SEKALI saja, dijaga kolom `diberitahukan_pada`.
     * Tanpa penjaga itu setiap penyuntingan kecil — memperbaiki satu salah
     * ketik pada tagihan — akan mendering ulang di HP puluhan wali.
     */
    private function simpanSasaran(Pengumuman $pengumuman, Request $request, string $pesan)
    {
        PengumumanSantriService::simpanPenerima($pengumuman, [
            'santri'  => $request->input('penerima_santri', []),
            'kelas'   => $request->input('penerima_kelas', []),
            'jenjang' => $request->input('penerima_jenjang', []),
        ]);

        $pengumuman->refresh();
        $terkirim = $this->beriTahuWali($pengumuman);

        if ($terkirim > 0) {
            $pesan .= " Pemberitahuan terkirim ke {$terkirim} wali santri.";
        } elseif ($pengumuman->khusus() && $pengumuman->aktif
                  && count(PengumumanSantriService::idSantriSasaran($pengumuman)) === 0) {
            // Diberitahukan terang-terangan: pengumuman khusus tanpa penerima
            // tidak terkirim ke siapa pun, dan diamnya mudah disalahartikan
            // sebagai "sudah beres".
            $pesan .= ' Perhatian: belum ada penerima yang dipilih, jadi pengumuman ini belum terlihat siapa pun.';
        }

        return back()->with('success', $pesan);
    }

    /**
     * Kirim notifikasi lonceng ke wali santri yang disasar.
     *
     * Hanya untuk pengumuman khusus yang AKTIF dan belum pernah
     * diberitahukan. Pengumuman umum sengaja tidak mendering: ia memang
     * tempelan papan pengumuman, bukan pesan untuk ananda.
     */
    private function beriTahuWali(Pengumuman $pengumuman): int
    {
        if (!$pengumuman->khusus() || !$pengumuman->aktif || $pengumuman->diberitahukan_pada) {
            return 0;
        }

        $ids = PengumumanSantriService::idSantriSasaran($pengumuman);
        if (!$ids) return 0;

        $judul = $pengumuman->judul ?: 'Pengumuman untuk ananda';
        $pesan = \Illuminate\Support\Str::limit(strip_tags((string) $pengumuman->isi), 140)
            ?: 'Ada pengumuman baru dari pesantren. Ketuk untuk membuka.';

        foreach ($ids as $santriId) {
            NotifikasiService::keSantri(
                $santriId, $judul, $pesan, 'pengumuman',
                ['pengumuman_id' => $pengumuman->id],
            );
        }

        $pengumuman->update(['diberitahukan_pada' => now()]);

        return count($ids);
    }

    /** Aktif/nonaktifkan cepat. Beberapa pengumuman boleh aktif bersamaan. */
    public function toggle(Pengumuman $pengumuman)
    {
        $baru = !$pengumuman->aktif;
        $pengumuman->update(['aktif' => $baru]);

        $jumlahAktif = Pengumuman::aktif()->count();

        // Pengumuman khusus boleh dibuat dulu dalam keadaan nonaktif lalu
        // diterbitkan dari sini; tanpa panggilan ini wali tidak pernah
        // diberi tahu karena saat dibuat ia memang belum aktif.
        $terkirim = $baru ? $this->beriTahuWali($pengumuman->refresh()) : 0;

        $pesan = $baru
            ? "Pengumuman diaktifkan — kini ada {$jumlahAktif} pengumuman aktif."
            : 'Pengumuman dinonaktifkan.';
        if ($terkirim > 0) {
            $pesan .= " Pemberitahuan terkirim ke {$terkirim} wali santri.";
        }

        return back()->with('success', $pesan);
    }

    public function destroy(Pengumuman $pengumuman)
    {
        if ($pengumuman->gambar) Storage::disk('public')->delete($pengumuman->gambar);
        if ($pengumuman->file) Storage::disk('public')->delete($pengumuman->file);
        // Lepas tautan dari kegiatan agar notulensinya bisa diganti/dipublikasikan lagi.
        \App\Models\AbsensiKegiatan::where('pengumuman_id', $pengumuman->id)->update(['pengumuman_id' => null]);
        $pengumuman->delete();

        return back()->with('success', 'Pengumuman dihapus.');
    }

    /**
     * Simpan gambar pamflet TERKOMPRES (GD): resize maks lebar 1080px + JPEG q80.
     * Ini menekan ukuran dari beberapa MB → ratusan KB, agar terkirim penuh
     * meski server dev (php artisan serve) single-thread di Windows. Bila GD gagal,
     * fallback simpan apa adanya.
     *
     * @return string path relatif di disk 'public'
     */
    private function simpanGambar(\Illuminate\Http\UploadedFile $file): string
    {
        $src = $file->getRealPath();
        $info = @getimagesize($src);
        // function_exists: cegah fatal "Call to undefined function" bila GD di
        // server tak mendukung format tertentu (mis. WebP tanpa --with-webp).
        // Bila tak didukung → biarkan fallback simpan apa adanya di bawah.
        $img  = match ($info['mime'] ?? null) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($src) : false,
            'image/png'  => function_exists('imagecreatefrompng')  ? @imagecreatefrompng($src)  : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
            default      => false,
        };

        // Fallback bila GD tak bisa memproses.
        if (!$img) {
            return $file->store('pengumuman', 'public');
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $maxW = 1080;
        $nw = $w > $maxW ? $maxW : $w;
        $nh = (int) round($h * $nw / $w);

        // Kanvas putih (meratakan transparansi PNG saat dikonversi ke JPEG).
        $out = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($out, 255, 255, 255);
        imagefilledrectangle($out, 0, 0, $nw, $nh, $white);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);

        Storage::disk('public')->makeDirectory('pengumuman');
        $path = 'pengumuman/' . \Illuminate\Support\Str::random(40) . '.jpg';
        imagejpeg($out, Storage::disk('public')->path($path), 80);
        imagedestroy($out);

        return $path;
    }
}
