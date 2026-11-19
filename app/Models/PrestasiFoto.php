<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu foto dokumentasi prestasi.
 *
 * Diunggah SEKALI untuk seluruh anggota tim — bukan per santri. Foto
 * penyerahan piala yang sama tidak perlu disimpan lima kali hanya karena
 * timnya beranggota lima orang.
 */
class PrestasiFoto extends Model
{
    protected $table = 'prestasi_foto';

    protected $fillable = ['prestasi_id', 'path', 'urutan'];

    public function prestasi() { return $this->belongsTo(Prestasi::class); }

    public function url(): string
    {
        return url('storage/' . $this->path);
    }
}
