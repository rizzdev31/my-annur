<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notifikasi yang ditujukan ke santri/wali.
 *
 * Kembaran `Notifikasi` (yang berkunci ke users) untuk pembaca yang bukan
 * user. Semua penulisan HARUS lewat NotifikasiService::keSantri() supaya
 * tetap satu gerbang, sama seperti notifikasi staf.
 */
class NotifikasiSantri extends Model
{
    protected $table = 'notifikasi_santri';

    protected $fillable = [
        'santri_id', 'judul', 'pesan', 'tipe', 'event_kode', 'data',
        'sudah_dibaca', 'dibaca_pada',
    ];

    protected function casts(): array
    {
        return [
            'data'         => 'array',
            'sudah_dibaca' => 'boolean',
            'dibaca_pada'  => 'datetime',
        ];
    }

    public function santri()
    {
        return $this->belongsTo(Santri::class);
    }

    public function scopeBelumDibaca($q)
    {
        return $q->where('sudah_dibaca', false);
    }
}
