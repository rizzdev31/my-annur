<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kode sekali-pakai untuk mengaktifkan atau menyetel ulang akun wali.
 *
 * Kodenya tidak pernah disimpan apa adanya — hanya hash-nya. Admin yang
 * menerbitkan melihatnya SEKALI di layar; setelah itu tidak ada seorang pun,
 * termasuk superadmin, yang bisa membacanya kembali. Kalau slipnya hilang,
 * yang benar adalah menerbitkan kode baru, bukan mengintip yang lama.
 */
class KodeAktivasiSantri extends Model
{
    protected $table = 'kode_aktivasi_santri';

    protected $fillable = [
        'santri_id', 'tipe', 'kode_hash', 'petunjuk',
        'berlaku_sampai', 'dipakai_pada', 'dipakai_dari_ip',
        'dicabut_pada', 'diterbitkan_oleh',
    ];

    protected function casts(): array
    {
        return [
            'berlaku_sampai' => 'datetime',
            'dipakai_pada'   => 'datetime',
            'dicabut_pada'   => 'datetime',
        ];
    }

    public function santri()    { return $this->belongsTo(Santri::class); }
    public function penerbit()  { return $this->belongsTo(User::class, 'diterbitkan_oleh'); }

    /** Masih bisa dipakai: belum terpakai, belum dicabut, belum kedaluwarsa. */
    public function berlaku(): bool
    {
        return $this->dipakai_pada === null
            && $this->dicabut_pada === null
            && $this->berlaku_sampai->isFuture();
    }

    public function scopeBerlaku($q)
    {
        return $q->whereNull('dipakai_pada')
                 ->whereNull('dicabut_pada')
                 ->where('berlaku_sampai', '>', now());
    }

    /** Keterangan singkat keadaan kode, untuk layar admin. */
    public function keadaan(): string
    {
        if ($this->dipakai_pada) return 'terpakai';
        if ($this->dicabut_pada) return 'dicabut';

        return $this->berlaku_sampai->isFuture() ? 'berlaku' : 'kedaluwarsa';
    }
}
