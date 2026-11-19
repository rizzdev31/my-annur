<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu sasaran dari sebuah pengumuman khusus.
 *
 * Satu baris = satu sasaran, dan satu pengumuman boleh punya campuran
 * ketiganya (mis. "kelas VII A + jenjang MA + tiga santri tertentu").
 * Siapa yang akhirnya terjangkau dihitung PengumumanSantriService —
 * jangan pernah dihitung ulang di tempat lain.
 */
class PengumumanPenerima extends Model
{
    protected $table = 'pengumuman_penerima';

    protected $fillable = ['pengumuman_id', 'tipe', 'santri_id', 'kelas_id', 'jenjang'];

    public function pengumuman() { return $this->belongsTo(Pengumuman::class); }
    public function santri()     { return $this->belongsTo(Santri::class); }
    public function kelas()      { return $this->belongsTo(Kelas::class); }
}
