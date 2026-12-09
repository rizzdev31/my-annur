<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Petugas absen kegiatan santri — BUKAN akun, melainkan kunci perangkat (K5).
 *
 * Satu baris = satu HP/tablet yang dipercaya untuk satu lingkup. Tidak ada
 * nama pengguna, tidak ada kata sandi, tidak ada baris baru di tabel `santri`
 * atau `users` — dua pilihan yang sudah ditimbang dan ditolak:
 *   • akun di `santri` ikut terhitung di `Santri::where('is_aktif',true)` di
 *     banyak tempat (jumlah santri jadi 170, masuk roster & sinkron RamahAnak);
 *   • akun `User` ditolak login PWA karena rolenya bukan `tenaga_pendidik`,
 *     dan "guru palsu" itu akan masuk penggajian & kinerja.
 *
 * Kuncinya hanya pernah terlihat SEKALI, saat diterbitkan. Yang tersimpan
 * hanya sha256-nya, jadi kunci yang hilang tidak bisa dibacakan lagi — ia
 * diterbitkan ulang (dan yang lama otomatis mati).
 */
class ControllingPetugas extends Model
{
    protected $table = 'controlling_petugas';

    protected $fillable = ['nama', 'lingkup', 'token_hash', 'keterangan', 'is_aktif', 'terakhir_dipakai'];

    protected $casts = [
        'is_aktif'         => 'boolean',
        'terakhir_dipakai' => 'datetime',
    ];

    protected $hidden = ['token_hash'];

    public static function hash(string $kunci): string
    {
        return hash('sha256', $kunci);
    }

    /** Kunci acak baru; nilai kembaliannya WAJIB ditampilkan saat itu juga. */
    public static function kunciBaru(): string
    {
        return Str::random(40);
    }

    /**
     * Petugas pemilik kunci — atau null.
     *
     * Tidak membedakan "kunci salah" dari "petugas dinonaktifkan": keduanya
     * sama-sama tidak boleh membuka sesi, dan menjelaskan bedanya di layar
     * hanya memberi petunjuk kepada yang mencoba-coba.
     */
    public static function dariKunci(?string $kunci): ?self
    {
        $kunci = trim((string) $kunci);
        if (strlen($kunci) < 20) {
            return null;
        }

        return static::where('token_hash', self::hash($kunci))->where('is_aktif', true)->first();
    }

    public function scopeAktif($q) { return $q->where('is_aktif', true); }

    /** Lingkup 'semua' boleh menyentuh kegiatan putra & putri. */
    public function bolehLingkup(string $lingkupKegiatan): bool
    {
        return $this->lingkup === 'semua'
            || $lingkupKegiatan === 'semua'
            || $this->lingkup === $lingkupKegiatan;
    }

    /** Lingkup kegiatan yang boleh dilihat petugas ini. */
    public function lingkupTerlihat(): array
    {
        return $this->lingkup === 'semua'
            ? ['putra', 'putri', 'semua']
            : [$this->lingkup, 'semua'];
    }

    public function labelLingkup(): string
    {
        return ['putra' => 'Putra', 'putri' => 'Putri', 'semua' => 'Putra & Putri'][$this->lingkup] ?? '—';
    }

    public function sesi() { return $this->hasMany(ControllingSesi::class, 'dibuka_oleh_petugas_id'); }
}
