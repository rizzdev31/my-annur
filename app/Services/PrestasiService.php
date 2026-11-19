<?php

namespace App\Services;

use App\Models\Prestasi;
use App\Models\PrestasiFoto;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Gerbang tunggal Prestasi Santri.
 *
 * ── Kenapa semuanya lewat sini ──────────────────────────────────────────
 * Menyimpan satu prestasi menyentuh empat hal sekaligus: baris prestasi,
 * daftar santrinya, berkas foto/sertifikat, dan pemberitahuan ke wali.
 * Ada DUA pintu yang melakukannya — layar admin dan PWA guru. Kalau
 * alurnya tersebar, cukup satu pintu lupa mengirim notifikasi dan wali
 * tidak pernah tahu anaknya juara, sementara di layar admin semuanya
 * terlihat baik-baik saja.
 *
 * ── Perorangan vs tim ───────────────────────────────────────────────────
 * Tidak dibedakan. Satu prestasi menampung 1..N santri; perorangan hanyalah
 * tim beranggota satu. Fotonya pun satu kali unggah untuk semua anggota.
 */
class PrestasiService
{
    public const KATEGORI = ['akademik', 'tahfidz', 'olahraga', 'seni', 'keagamaan', 'bahasa', 'lainnya'];
    public const TINGKAT  = ['pesantren', 'kecamatan', 'kabupaten', 'provinsi', 'nasional', 'internasional'];
    public const PERINGKAT = [
        'juara_1', 'juara_2', 'juara_3',
        'harapan_1', 'harapan_2', 'harapan_3',
        'finalis', 'peserta', 'penghargaan',
    ];

    public const LABEL_KATEGORI = [
        'akademik' => 'Akademik', 'tahfidz' => "Qur'an & Tahfidz", 'olahraga' => 'Olahraga',
        'seni' => 'Seni & Budaya', 'keagamaan' => 'Keagamaan', 'bahasa' => 'Bahasa',
        'lainnya' => 'Lainnya',
    ];
    public const LABEL_TINGKAT = [
        'pesantren' => 'Pesantren', 'kecamatan' => 'Kecamatan', 'kabupaten' => 'Kabupaten/Kota',
        'provinsi' => 'Provinsi', 'nasional' => 'Nasional', 'internasional' => 'Internasional',
    ];
    public const LABEL_PERINGKAT = [
        'juara_1' => 'Juara 1', 'juara_2' => 'Juara 2', 'juara_3' => 'Juara 3',
        'harapan_1' => 'Harapan 1', 'harapan_2' => 'Harapan 2', 'harapan_3' => 'Harapan 3',
        'finalis' => 'Finalis', 'peserta' => 'Peserta', 'penghargaan' => 'Penghargaan',
    ];

    /**
     * Bobot untuk mengurutkan "prestasi terbaik".
     *
     * Dipakai menentukan prestasi mana yang ditonjolkan di beranda wali.
     * Angkanya tidak pernah ditampilkan — ia hanya alat urut, bukan nilai
     * yang bisa dibandingkan antar santri.
     */
    public const BOBOT_TINGKAT = [
        'internasional' => 6, 'nasional' => 5, 'provinsi' => 4,
        'kabupaten' => 3, 'kecamatan' => 2, 'pesantren' => 1,
    ];
    public const BOBOT_PERINGKAT = [
        'juara_1' => 9, 'juara_2' => 8, 'juara_3' => 7,
        'harapan_1' => 6, 'harapan_2' => 5, 'harapan_3' => 4,
        'finalis' => 3, 'penghargaan' => 2, 'peserta' => 1,
    ];

    public const MAKS_FOTO = 6;

    // ═════════════════════════════════════════════════════════════════════
    // Hak
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Siapa boleh mencatat prestasi.
     *
     * Superadmin, admin ber-hak modul, dan guru mana pun yang punya baris
     * tenaga pendidik. Guru sengaja TIDAK dibatasi pada kelas/ekskul yang
     * diampunya: lomba sering diantar guru yang kebetulan bertugas hari
     * itu, dan pembatasan seperti itu hanya akan membuat prestasi tidak
     * tercatat sama sekali. Jejak siapa yang mencatat tetap disimpan.
     */
    public static function bolehMencatat(?User $u): bool
    {
        if (!$u) return false;

        return $u->isSuperAdmin()
            || $u->bolehModul('se_prestasi')
            || (bool) $u->tenagaPendidik;
    }

    /** Hanya pencatatnya sendiri, admin, atau superadmin yang boleh menyunting. */
    public static function bolehMengubah(Prestasi $p, ?User $u): bool
    {
        if (!$u) return false;

        return $u->isSuperAdmin()
            || $u->bolehModul('se_prestasi')
            || ($p->dicatat_oleh !== null && $p->dicatat_oleh === $u->id);
    }

    // ═════════════════════════════════════════════════════════════════════
    // Simpan
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Buat atau perbarui satu prestasi beserta santri, foto, dan sertifikatnya.
     *
     * @param array $d       kolom prestasi
     * @param array $santri  [santri_id => peran|null] atau daftar id
     * @param array $berkas  ['foto' => UploadedFile[], 'sertifikat' => UploadedFile|null,
     *                        'hapus_foto' => [id foto]]
     *
     * Pemberitahuan ke wali dikirim HANYA untuk santri yang baru masuk ke
     * prestasi ini. Menyunting judul atau menambah foto tidak boleh
     * mendering ulang di HP wali yang sudah diberi tahu kemarin.
     */
    public static function simpan(
        ?Prestasi $prestasi, array $d, array $santri, array $berkas = [], ?User $oleh = null
    ): array {
        $baru = $prestasi === null;

        return DB::transaction(function () use ($prestasi, $d, $santri, $berkas, $oleh, $baru) {
            if ($baru) {
                $d['dicatat_oleh'] = $oleh?->id;
                $d['sumber'] = $oleh && !$oleh->isSuperAdmin() && !$oleh->bolehModul('se_prestasi')
                    ? 'guru' : 'admin';
                $prestasi = Prestasi::create($d);
            } else {
                $prestasi->update($d);
            }

            // ── santri ──
            $sebelum = $prestasi->santri()->pluck('santri.id')->all();
            $pasangan = self::normalkanSantri($santri);
            $prestasi->santri()->sync($pasangan);
            $ditambah = array_values(array_diff(array_keys($pasangan), $sebelum));

            // ── sertifikat ──
            if (!empty($berkas['sertifikat']) && $berkas['sertifikat'] instanceof UploadedFile) {
                if ($prestasi->sertifikat) Storage::disk('public')->delete($prestasi->sertifikat);
                $f = $berkas['sertifikat'];
                $prestasi->update([
                    'sertifikat'      => $f->store('prestasi-sertifikat', 'public'),
                    'sertifikat_nama' => $f->getClientOriginalName(),
                ]);
            }

            // ── foto ──
            foreach (($berkas['hapus_foto'] ?? []) as $id) {
                $foto = $prestasi->foto()->whereKey($id)->first();
                if ($foto) {
                    Storage::disk('public')->delete($foto->path);
                    $foto->delete();
                }
            }
            self::tambahFoto($prestasi, $berkas['foto'] ?? []);

            $notif = self::beriTahuWali($prestasi->refresh(), $ditambah);

            return ['prestasi' => $prestasi, 'santri_baru' => count($ditambah), 'notifikasi' => $notif];
        });
    }

    /**
     * Terima dua bentuk masukan: daftar id polos, atau peta id => peran.
     * Layar admin mengirim peta (ada kolom peran); PWA guru mengirim daftar
     * polos karena di HP mengisi peran per anggota tidak praktis.
     */
    private static function normalkanSantri(array $santri): array
    {
        $out = [];
        foreach ($santri as $k => $v) {
            if (is_array($v)) {
                $id = (int) ($v['santri_id'] ?? $k);
                $out[$id] = ['peran' => $v['peran'] ?? null];
            } elseif (is_int($k) && (is_string($v) || $v === null) && !is_numeric($v)) {
                $out[(int) $k] = ['peran' => $v];
            } else {
                $out[(int) $v] = ['peran' => null];
            }
        }
        unset($out[0]);

        return $out;
    }

    private static function tambahFoto(Prestasi $p, array $file): int
    {
        $sisa = self::MAKS_FOTO - $p->foto()->count();
        if ($sisa <= 0) return 0;

        $urut = (int) $p->foto()->max('urutan');
        $n = 0;

        foreach ($file as $f) {
            if ($n >= $sisa || !$f instanceof UploadedFile) continue;
            PrestasiFoto::create([
                'prestasi_id' => $p->id,
                'path'        => self::simpanGambar($f),
                'urutan'      => ++$urut,
            ]);
            $n++;
        }

        return $n;
    }

    /**
     * Simpan foto TERKOMPRES: lebar maksimum 1280px, JPEG q82.
     *
     * Foto lomba datang langsung dari kamera HP — 4 sampai 8 MB per berkas.
     * Tanpa dikompres, satu prestasi tim bisa menelan 40 MB dan wali yang
     * membukanya lewat data seluler menunggu lama untuk gambar yang pada
     * akhirnya tampil selebar 350px. Bila GD tidak sanggup, berkasnya
     * disimpan apa adanya daripada gagal sama sekali.
     */
    private static function simpanGambar(UploadedFile $file): string
    {
        $src = $file->getRealPath();
        $info = @getimagesize($src);
        $img = match ($info['mime'] ?? null) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($src) : false,
            'image/png'  => function_exists('imagecreatefrompng')  ? @imagecreatefrompng($src)  : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
            default      => false,
        };

        if (!$img) {
            return $file->store('prestasi', 'public');
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $maxW = 1280;
        $nw = $w > $maxW ? $maxW : $w;
        $nh = (int) round($h * $nw / $w);

        $out = imagecreatetruecolor($nw, $nh);
        $putih = imagecolorallocate($out, 255, 255, 255);
        imagefilledrectangle($out, 0, 0, $nw, $nh, $putih);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);

        Storage::disk('public')->makeDirectory('prestasi');
        $path = 'prestasi/' . Str::random(40) . '.jpg';
        imagejpeg($out, Storage::disk('public')->path($path), 82);
        imagedestroy($out);

        return $path;
    }

    /** Hapus prestasi beserta seluruh berkasnya. */
    public static function hapus(Prestasi $p): void
    {
        foreach ($p->foto as $f) Storage::disk('public')->delete($f->path);
        if ($p->sertifikat) Storage::disk('public')->delete($p->sertifikat);
        $p->delete();   // pivot & foto ikut lewat cascade
    }

    // ═════════════════════════════════════════════════════════════════════
    // Pemberitahuan
    // ═════════════════════════════════════════════════════════════════════

    private static function beriTahuWali(Prestasi $p, array $santriIds): int
    {
        if (!$santriIds) return 0;

        $pesan = trim(sprintf('%s · %s%s',
            $p->labelPeringkat(),
            $p->labelTingkat(),
            $p->penyelenggara ? ' · ' . $p->penyelenggara : ''));

        $n = 0;
        foreach ($santriIds as $id) {
            NotifikasiService::keSantri(
                $id, 'Prestasi baru: ' . $p->judul, $pesan, 'prestasi',
                ['prestasi_id' => $p->id],
            );
            $n++;
        }

        return $n;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Baca
    // ═════════════════════════════════════════════════════════════════════

    /** Bentuk satu prestasi untuk ditampilkan — sama untuk admin, guru, wali. */
    public static function bentuk(Prestasi $p, ?int $untukSantri = null): array
    {
        return [
            'id'            => $p->id,
            'judul'         => $p->judul,
            'deskripsi'     => $p->deskripsi,
            'kategori'      => $p->kategori,
            'kategori_label'=> $p->labelKategori(),
            'tingkat'       => $p->tingkat,
            'tingkat_label' => $p->labelTingkat(),
            'peringkat'     => $p->peringkat,
            'peringkat_label' => $p->labelPeringkat(),
            'penyelenggara' => $p->penyelenggara,
            'tempat'        => $p->tempat,
            'tanggal'       => $p->tanggal?->toDateString(),
            'tanggal_teks'  => $p->tanggal?->locale('id')->isoFormat('D MMMM YYYY'),
            'sertifikat_url'=> $p->sertifikatUrl(),
            'sertifikat_nama' => $p->sertifikat_nama,
            'foto'          => $p->foto->map(fn ($f) => ['id' => $f->id, 'url' => $f->url()])->values(),
            'tim'           => $p->santri->count() > 1,
            'santri'        => $p->santri->map(fn ($s) => [
                'id'    => $s->id,
                'nama'  => $s->nama_lengkap,
                'nisn'  => $s->nip,
                'peran' => $s->pivot->peran,
                // Supaya PWA bisa menegaskan "ananda" di antara anggota tim.
                'ini_dia' => $untukSantri !== null && $s->id === $untukSantri,
            ])->values(),
            'sumber'        => $p->sumber,
            'dicatat_oleh'  => $p->pencatat?->name,
        ];
    }

    /**
     * Ringkasan untuk beranda wali.
     *
     * Menyertakan satu prestasi untuk DITONJOLKAN, bukan hanya angka.
     * Beranda yang cuma menampilkan "1 prestasi" tidak memberi alasan untuk
     * diketuk; yang ditunggu wali adalah melihat anaknya memegang piala.
     *
     * Yang dipilih prestasi TERBAIK (tingkat lalu peringkat), bukan yang
     * terbaru — juara provinsi tahun lalu lebih layak dipajang daripada
     * partisipasi minggu kemarin.
     */
    public static function rekapSantri(int $santriId): array
    {
        $daftar = Prestasi::milikSantri($santriId)->with('foto')->get();

        $perTingkat = [];
        foreach (self::TINGKAT as $t) {
            $j = $daftar->where('tingkat', $t)->count();
            if ($j > 0) $perTingkat[$t] = $j;
        }

        $sorot = self::tertinggi($daftar);

        return [
            'total'       => $daftar->count(),
            'juara'       => $daftar->whereIn('peringkat', ['juara_1', 'juara_2', 'juara_3'])->count(),
            'per_tingkat' => $perTingkat,
            'tertinggi'   => $sorot?->id,
            'sorot'       => $sorot ? [
                'id'              => $sorot->id,
                'judul'           => $sorot->judul,
                'peringkat'       => $sorot->peringkat,
                'peringkat_label' => $sorot->labelPeringkat(),
                'tingkat_label'   => $sorot->labelTingkat(),
                'tanggal_teks'    => $sorot->tanggal?->locale('id')->isoFormat('D MMM YYYY'),
                'foto'            => $sorot->foto->first()?->url(),
            ] : null,
        ];
    }

    /** Prestasi "terbaik" — dipakai menonjolkan satu kartu di beranda. */
    public static function tertinggi($daftar): ?Prestasi
    {
        return collect($daftar)->sortByDesc(fn ($p) =>
            (self::BOBOT_TINGKAT[$p->tingkat] ?? 0) * 10
            + (self::BOBOT_PERINGKAT[$p->peringkat] ?? 0)
        )->first();
    }
}
