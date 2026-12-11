<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Models\Santri;
use App\Services\AkunWaliService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Auth Portal Santri/Wali (monitoring read-only).
 * Utama: NISN + PASSWORD (login harian, tanpa OTP berulang).
 * Aktivasi/atur password: via tanggal lahir (sederhana) atau OTP WhatsApp (reset).
 * Token Sanctum tokenable=Santri, ability 'santri:read'.
 */
class AuthController extends Controller
{
    /**
     * Normalisasi ruas pengenal: `nisn` adalah nama resminya sekarang, `nis`
     * tetap diterima sebagai alias. Tanpa alias, halaman login yang sudah
     * telanjur terbuka di tab wali akan gagal begitu versi baru diterapkan.
     */
    private function ambilNisn(Request $request): string
    {
        return trim((string) ($request->input('nisn') ?? $request->input('nis') ?? ''));
    }

    private function cariSantri(string $nis)
    {
        return Santri::where('is_aktif', true)->where('nip', trim($nis))->first();
    }

    private function samarkan(?string $wa): string
    {
        $wa = preg_replace('/\D/', '', (string) $wa);
        if (strlen($wa) < 4) return '••••';
        return substr($wa, 0, 3) . str_repeat('•', max(2, strlen($wa) - 5)) . substr($wa, -2);
    }

    private function buatToken(Santri $s): string
    {
        return $s->createToken('santri-portal', ['santri:read'])->plainTextToken;
    }

    /**
     * Satu-satunya tempat bentuk profil santri disusun.
     *
     * Dipakai /auth/me DAN /beranda. Sebelumnya keduanya menyusun sendiri-
     * sendiri dengan ruas yang berbeda, dan akibatnya nyata: membuka halaman
     * Akun langsung lewat URL hanya memberi separuh ruas, dan lencana
     * jenjangnya jatuh ke nilai bawaan 'SMP' untuk santri MA — fakta yang
     * salah di layar. Satu bentuk, satu kebenaran.
     */
    public static function profil(Santri $s): array
    {
        // Satu kueri untuk SEMUA kelas aktif, lalu dipilih di PHP. Dulu dua
        // panggilan ->first() berurutan, jadi dua kueri untuk satu jawaban.
        $aktif = $s->kelasAktif()->get(['kelas.id', 'kelas.nama', 'kelas.jenis', 'kelas.tingkat']);

        // Kelas yang ditampilkan ke wali = kelas SEKOLAH yang masih berjalan
        // (bukan baris riwayat pertama, dan bukan kelas tahfidz/tahsin).
        $kelas = $aktif->firstWhere('jenis', 'sekolah') ?? $aktif->first();

        /*
         * Program Qur'an diturunkan dari JENIS KELAS Qur'an yang berjalan,
         * bukan dari kolom santri.program_quran.
         *
         * Kolomnya kosong untuk 152 dari 168 santri aktif — 90% — jadi ruas
         * ini nyaris selalu jatuh ke penggantinya, dan penggantinya adalah
         * tahsin_label: "Level 0" untuk 103 santri yang tahsin_level-nya 0.
         * Akibatnya kartu identitas memasang "Level 0" di tempat yang
         * seharusnya menyebut Tahfidz atau Tahsin, dan baris "Program
         * Qur'an" di halaman Akun hilang sama sekali untuk 152 santri.
         *
         * Jenis kelas menutupi SEMUANYA: 134 tahfidz + 34 tahsin = 168, nol
         * santri tanpa kelas Qur'an aktif, dan nol santri dengan dua kelas
         * Qur'an sekaligus — tahfidz dan tahsin berbagi satu slot. Dari 16
         * kolom yang memang terisi, 16-nya sama dengan jenis kelasnya, jadi
         * kolom itu tidak membawa satu pun informasi tambahan.
         */
        $quran = $aktif->first(fn ($k) => in_array($k->jenis, ['tahfidz', 'tahsin'], true));

        // Jenjang tidak punya kolom sendiri — diturunkan dari tingkat kelas.
        $tingkat = (int) ($kelas->tingkat ?? 0);
        $jenjang = $tingkat >= 10 ? 'ma' : 'smp';
        // ?? 1 tidak menolong di sini: kolomnya berisi 0, bukan NULL, untuk
        // 103 santri aktif — dan 0 bukan tingkat, melainkan "belum pernah
        // berjenjang tahsin".
        $level   = (int) ($s->tahsin_level ?? 0);

        return [
            'id' => $s->id, 'nisn' => $s->nip, 'nama' => $s->nama_lengkap,
            'panggilan' => $s->nama_panggilan, 'foto' => $s->foto ? url('storage/' . $s->foto) : null,
            'kelas' => $kelas?->nama,
            'program' => $quran ? ucfirst($quran->jenis) : null,
            'tahsin_level' => $level,
            /*
             * NULL, bukan "Level 0", saat santri tidak berjenjang tahsin.
             *
             * levelLabel(0) mengembalikan "Level 0" — tingkat yang tidak ada —
             * dan nilainya truthy, jadi halaman Akun lolos saringan
             * `.filter(r => r.nilai)` dan memasang baris "Level tahsin:
             * Level 0" untuk 103 santri. Itu terbaca sebagai fakta padahal
             * artinya ruasnya tidak berlaku.
             *
             * Yang punya tingkat sungguhan tetap ditampilkan, termasuk 31
             * santri tahfidz yang menyimpan tingkat tahsin lamanya — riwayat
             * itu nyata, dan "Persiapan Tahfidz" (level 6) memang statusnya.
             */
            'tahsin_label'  => $level > 0 ? \App\Services\TahsinService::levelLabel($level) : null,
            'tempat_lahir'  => $s->tempat_lahir,
            'tanggal_lahir' => $s->tanggal_lahir
                ? \Carbon\Carbon::parse($s->tanggal_lahir)->locale('id')->isoFormat('D MMMM YYYY')
                : null,
            'tingkat' => $tingkat ?: null,
            'jenjang' => $jenjang,
            'sekolah' => $jenjang === 'ma' ? 'MA eMAS An Nur' : 'SMPM 9 Tanggulangin',
        ];
    }

    /** POST /auth/login — {nisn, password} → token (login harian). */
    public function login(Request $request): JsonResponse
    {
        $request->validate(['nisn' => 'required_without:nis|nullable|string|max:50',
                            'nis'  => 'required_without:nisn|nullable|string|max:50',
                            'password' => 'required|string']);

        $key = 'santri-login:' . $request->ip() . ':' . $this->ambilNisn($request);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['success' => false, 'message' => 'Terlalu banyak percobaan. Coba lagi nanti.'], 429);
        }

        $s = $this->cariSantri($this->ambilNisn($request));
        if (!$s || !$s->password) {
            RateLimiter::hit($key, 300);
            $msg = ($s && !$s->password)
                ? 'Akun belum diaktivasi. Aktivasi dulu untuk membuat password.'
                : 'NISN atau password salah.';
            return response()->json(['success' => false, 'message' => $msg, 'code' => ($s && !$s->password) ? 'BELUM_AKTIVASI' : 'INVALID'], 422);
        }
        if (!Hash::check($request->password, $s->password)) {
            RateLimiter::hit($key, 300);
            return response()->json(['success' => false, 'message' => 'NISN atau password salah.'], 422);
        }

        RateLimiter::clear($key);
        return response()->json(['success' => true, 'message' => 'Berhasil masuk.', 'data' => ['token' => $this->buatToken($s), 'santri' => $this->profil($s)]]);
    }

    /**
     * POST /auth/aktivasi — tukarkan KODE dari admin menjadi password.
     *
     * Menggantikan jalur lama NISN + TANGGAL LAHIR, yang punya tiga
     * kelemahan saling menguatkan: NISN tercetak di kartu santri dan daftar
     * kelas, tanggal lahir diketahui teman sekelas dengan ruang tebakan
     * hanya ~2.500, dan pintu ini dulu TIDAK punya pembatasan laju sama
     * sekali. Terburuk, ia menimpa password tanpa memeriksa apakah akun
     * sudah aktif — tebakan yang berhasil merebut akun wali yang sedang
     * berjalan, diam-diam.
     *
     * Rute `reset-password` memakai metode yang sama: yang membedakan
     * aktivasi dari reset adalah TIPE KODE-nya, bukan pintunya, sehingga
     * tidak ada dua alur yang bisa menyimpang aturannya.
     */
    public function aktivasi(Request $request): JsonResponse
    {
        $request->validate([
            'nisn'     => 'required_without:nis|nullable|string|max:50',
            'nis'      => 'required_without:nisn|nullable|string|max:50',
            'kode'     => 'required|string|max:20',
            'password' => 'required|string|min:6|max:100',
        ], [
            'kode.required' => 'Masukkan kode aktivasi dari admin pesantren.',
        ]);

        $nisn = $this->ambilNisn($request);

        // DUA pembatas, dan yang kedua bukan hiasan.
        //
        // Aplikasi ini memakai trustProxies('*') supaya Caddy bisa meneruskan
        // IP asli — konsekuensinya `$request->ip()` berasal dari header
        // X-Forwarded-For, yang bisa diputar sendiri oleh penyerang. Pembatas
        // per-IP saja berarti pembatas yang bisa dilewati hanya dengan
        // mengganti satu baris header; terukur sendiri saat menguji pintu ini.
        //
        // Pembatas kedua dikunci pada NISN saja. Ia tidak bisa diputar, karena
        // penyerang memang harus menyerang NISN tertentu.
        $keyIp   = 'aktivasi:' . $request->ip() . ':' . $nisn;
        $keyNisn = 'aktivasi-nisn:' . $nisn;

        if (RateLimiter::tooManyAttempts($keyIp, 5) || RateLimiter::tooManyAttempts($keyNisn, 15)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan. Coba lagi dalam beberapa menit.',
            ], 429);
        }

        try {
            $s = AkunWaliService::pakaiKode($nisn, $request->kode, $request->password, $request->ip());
        } catch (\DomainException $e) {
            RateLimiter::hit($keyIp, 600);
            RateLimiter::hit($keyNisn, 3600);   // 15 percobaan per jam per NISN

            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        RateLimiter::clear($keyIp);
        RateLimiter::clear($keyNisn);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil dibuat. Silakan masuk.',
            'data'    => ['token' => $this->buatToken($s), 'santri' => $this->profil($s)],
        ]);
    }

    /** POST /auth/logout */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['success' => true, 'message' => 'Keluar.']);
    }
}
