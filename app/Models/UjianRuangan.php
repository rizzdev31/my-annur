<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu ruang ujian dalam sebuah paket ujian.
 *
 * Ruang inilah satuan ujian yang sebenarnya, bukan kelas. Isinya boleh
 * campuran santri dari beberapa kelas — justru itu tujuannya, supaya santri
 * tidak duduk bersebelahan dengan teman sekelasnya.
 */
class UjianRuangan extends Model
{
    protected $table = 'ujian_ruangan';

    protected $fillable = ['ujian_id', 'nama', 'kapasitas', 'lokasi', 'urutan'];

    protected function casts(): array
    {
        return ['kapasitas' => 'integer', 'urutan' => 'integer'];
    }

    public function ujian()   { return $this->belongsTo(Ujian::class); }
    public function sesi()    { return $this->hasMany(UjianSesi::class, 'ujian_ruangan_id'); }
    public function peserta()
    {
        return $this->hasMany(UjianPeserta::class, 'ujian_ruangan_id')->orderBy('nomor_kursi');
    }

    public function terisi(): int
    {
        return $this->peserta()->count();
    }

    public function sisaKursi(): int
    {
        return max(0, (int) $this->kapasitas - $this->terisi());
    }

    public function scopeTerurut($q)
    {
        return $q->orderBy('urutan')->orderBy('nama');
    }
}
