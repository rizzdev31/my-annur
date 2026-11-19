<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tanda terima: wali sudah membuka pengumuman ini, dan kapan.
 *
 * Yang dicatat waktu baca PERTAMA, bukan yang terakhir — pertanyaan yang
 * dijawabnya adalah "kapan informasinya sampai", bukan "kapan terakhir
 * dilihat". Dipakai layar admin untuk tahu tagihan mana yang belum sampai.
 */
class PengumumanDibaca extends Model
{
    protected $table = 'pengumuman_dibaca';

    protected $fillable = ['pengumuman_id', 'santri_id', 'dibaca_pada'];

    protected function casts(): array
    {
        return ['dibaca_pada' => 'datetime'];
    }

    public function pengumuman() { return $this->belongsTo(Pengumuman::class); }
    public function santri()     { return $this->belongsTo(Santri::class); }
}
