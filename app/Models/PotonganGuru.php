<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PotonganGuru extends Model
{
    protected $table = 'potongan_guru';

    /**
     * `nama`, `total_tagihan`, dan `catatan` WAJIB ada di sini. Eloquent
     * membuang kolom yang tidak terdaftar tanpa bunyi, dan jebakan itu sudah
     * memakan proyek ini beberapa kali — potongan khusus akan tersimpan tanpa
     * nama dan tanpa batas tagihan, lalu memotong selamanya.
     */
    protected $fillable = [
        'jenis_potongan_id', 'nama', 'tenaga_pendidik_id',
        'nominal', 'total_tagihan', 'mulai_tanggal', 'catatan', 'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'nominal'       => 'float',
            'total_tagihan' => 'float',
            'mulai_tanggal' => 'date',
            'is_aktif'      => 'boolean',
        ];
    }

    /** Potongan milik satu guru saja — di luar daftar jenis yang umum. */
    public function getIsKhususAttribute(): bool
    {
        return $this->jenis_potongan_id === null;
    }

    public function jenis()
    {
        return $this->belongsTo(JenisPotongan::class, 'jenis_potongan_id');
    }

    public function tenagaPendidik()
    {
        return $this->belongsTo(TenagaPendidik::class);
    }
}
