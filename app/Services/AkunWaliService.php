<?php

namespace App\Services;

use App\Models\KodeAktivasiSantri;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Gerbang tunggal akun wali santri: penerbitan kode, aktivasi, dan reset.
 *
 * ── Yang diperbaiki ─────────────────────────────────────────────────────
 * Aktivasi lama memakai NISN + tanggal lahir. NISN tercetak di mana-mana,
 * tanggal lahir diketahui teman sekelas, ruang tebakannya ~2.500, dan
 * pintunya tidak punya pembatasan laju. Terburuk: ia menimpa password tanpa
 * memeriksa apakah akun sudah aktif — tebakan yang berhasil MEREBUT akun
 * wali yang sedang berjalan, tanpa wali aslinya tahu.
 *
 * Sekarang kuncinya adalah kode yang DITERBITKAN admin: acak 40 bit, sekali
 * pakai, berbatas waktu, bisa dicabut, dan tersimpan hanya sebagai hash.
 *
 * ── Aturan yang dijaga di sini, bukan di controller ──────────────────────
 *  - Akun yang SUDAH aktif tidak bisa diaktifkan ulang. Menggantinya butuh
 *    kode bertipe `reset` yang juga diterbitkan admin.
 *  - Menerbitkan kode baru MENCABUT kode lama yang masih berlaku, supaya
 *    tidak ada dua slip hidup untuk satu santri.
 *  - Kode yang terpakai langsung ditutup beserta jejak IP pemakainya.
 */
class AkunWaliService
{
    public const AKTIVASI = 'aktivasi';
    public const RESET    = 'reset';
    public const TIPE     = [self::AKTIVASI, self::RESET];

    /** Berapa lama kode berlaku sejak diterbitkan. */
    public const HARI_BERLAKU = 14;

    /**
     * Abjad kode: tanpa 0/O, 1/I/L, 5/S, 8/B.
     *
     * Kodenya dibacakan lewat telepon dan disalin tangan dari slip, jadi
     * huruf yang bentuknya kembar hanya melahirkan "sudah saya masukkan tapi
     * katanya salah" — keluhan yang mahal karena hanya admin yang bisa
     * menerbitkan ulang.
     */
    private const ABJAD = 'ACDEFGHJKMNPQRTUVWXYZ2346789';
    private const PANJANG = 8;

    // ═════════════════════════════════════════════════════════════════════
    // Penerbitan (sisi admin)
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Terbitkan kode baru untuk satu santri.
     *
     * Kodenya dikembalikan APA ADANYA tepat satu kali di sini — hanya untuk
     * ditampilkan/dicetak admin saat itu juga. Setelah keluar dari fungsi
     * ini, tidak ada jalan membacanya lagi.
     *
     * @return array{kode:string, baris:KodeAktivasiSantri}
     */
    public static function terbitkanKode(Santri $santri, string $tipe, ?User $oleh = null): array
    {
        $tipe = in_array($tipe, self::TIPE, true) ? $tipe : self::AKTIVASI;

        if ($tipe === self::AKTIVASI && self::sudahAktif($santri)) {
            throw new \DomainException(
                'Akun wali santri ini sudah aktif. Gunakan kode reset bila walinya lupa password.');
        }
        if ($tipe === self::RESET && !self::sudahAktif($santri)) {
            throw new \DomainException(
                'Akun ini belum pernah diaktifkan. Terbitkan kode aktivasi, bukan reset.');
        }

        $kode = self::acak();

        $baris = DB::transaction(function () use ($santri, $tipe, $kode, $oleh) {
            // Satu santri, satu kode hidup. Slip lama otomatis mati supaya
            // tidak ada dua kertas beredar yang sama-sama bisa dipakai.
            KodeAktivasiSantri::where('santri_id', $santri->id)
                ->berlaku()
                ->update(['dicabut_pada' => now()]);

            return KodeAktivasiSantri::create([
                'santri_id'        => $santri->id,
                'tipe'             => $tipe,
                'kode_hash'        => Hash::make($kode),
                'petunjuk'         => substr($kode, 0, 4),
                'berlaku_sampai'   => now()->addDays(self::HARI_BERLAKU),
                'diterbitkan_oleh' => $oleh?->id,
            ]);
        });

        return ['kode' => self::berjarak($kode), 'baris' => $baris];
    }

    /** Cabut kode yang masih berlaku (slip hilang / salah orang). */
    public static function cabut(Santri $santri): int
    {
        return KodeAktivasiSantri::where('santri_id', $santri->id)
            ->berlaku()->update(['dicabut_pada' => now()]);
    }

    public static function sudahAktif(Santri $santri): bool
    {
        return !empty($santri->password);
    }

    /** Keadaan akun untuk layar admin — tanpa pernah membuka kodenya. */
    public static function keadaan(Santri $santri): array
    {
        $kode = KodeAktivasiSantri::where('santri_id', $santri->id)
            ->orderByDesc('id')->first();

        return [
            'aktif'          => self::sudahAktif($santri),
            'kode_tipe'      => $kode?->tipe,
            'kode_keadaan'   => $kode?->keadaan(),
            'kode_petunjuk'  => $kode && $kode->berlaku() ? $kode->petunjuk : null,
            'kode_berlaku_sampai' => $kode && $kode->berlaku()
                ? $kode->berlaku_sampai->locale('id')->isoFormat('D MMM YYYY')
                : null,
            'kode_diterbitkan_oleh' => $kode?->penerbit?->name,
            'terakhir_dipakai' => $kode?->dipakai_pada?->locale('id')->isoFormat('D MMM YYYY HH:mm'),
        ];
    }

    // ═════════════════════════════════════════════════════════════════════
    // Pemakaian (sisi wali)
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Tukarkan kode menjadi password baru.
     *
     * Pesan galatnya sengaja SERAGAM untuk semua sebab (NISN tidak ada, kode
     * salah, kode kedaluwarsa, tipe tidak cocok). Membedakannya akan
     * memberi tahu penebak bahwa NISN-nya sudah benar dan tinggal kodenya —
     * persis petunjuk yang tidak boleh diberikan.
     *
     * @return Santri santri yang berhasil diaktifkan
     * @throws \DomainException bila kode tidak bisa dipakai
     */
    public static function pakaiKode(string $nisn, string $kode, string $passwordBaru, ?string $ip = null): Santri
    {
        $gagal = new \DomainException('NISN atau kode aktivasi tidak cocok, atau kodenya sudah tidak berlaku.');

        $santri = Santri::where('is_aktif', true)->where('nip', trim($nisn))->first();
        if (!$santri) throw $gagal;

        $bersih = self::rapikan($kode);

        // Dicari di antara kode yang masih berlaku milik santri INI saja.
        // Jumlahnya paling banyak satu, jadi tidak ada beban pencarian.
        $baris = KodeAktivasiSantri::where('santri_id', $santri->id)->berlaku()
            ->orderByDesc('id')->get()
            ->first(fn ($k) => Hash::check($bersih, $k->kode_hash));

        if (!$baris) throw $gagal;

        // Pagar terakhir: kode aktivasi tidak boleh menyentuh akun yang sudah
        // aktif, sekalipun kodenya sah. Inilah yang dulu tidak ada.
        if ($baris->tipe === self::AKTIVASI && self::sudahAktif($santri)) {
            throw new \DomainException(
                'Akun ini sudah aktif. Minta kode reset kepada admin bila lupa password.');
        }

        DB::transaction(function () use ($santri, $baris, $passwordBaru, $ip) {
            $santri->password = $passwordBaru;   // cast 'hashed'
            $santri->save();

            $baris->update(['dipakai_pada' => now(), 'dipakai_dari_ip' => $ip]);

            // Reset password memutus sesi lama: kalau walinya minta reset
            // karena curiga akunnya dipakai orang lain, token lama harus ikut
            // mati — kalau tidak, resetnya tidak mengusir siapa pun.
            if ($baris->tipe === self::RESET) {
                $santri->tokens()->delete();
            }
        });

        return $santri->refresh();
    }

    // ═════════════════════════════════════════════════════════════════════
    // Bentuk kode
    // ═════════════════════════════════════════════════════════════════════

    private static function acak(): string
    {
        $n = strlen(self::ABJAD) - 1;
        $kode = '';
        for ($i = 0; $i < self::PANJANG; $i++) {
            $kode .= self::ABJAD[random_int(0, $n)];
        }

        return $kode;
    }

    /** "ACDE2346" → "ACDE-2346", supaya mudah dibaca dan disalin. */
    public static function berjarak(string $kode): string
    {
        return substr($kode, 0, 4) . '-' . substr($kode, 4);
    }

    /** Terima apa pun yang diketik wali: spasi, strip, huruf kecil. */
    public static function rapikan(string $kode): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kode));
    }
}
