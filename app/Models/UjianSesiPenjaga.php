<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Penugasan satu guru menjaga satu sesi ujian.
 *
 * Satu sesi boleh dijaga lebih dari satu guru. Yang `is_utama` adalah
 * pemegang daftar santri: hanya jadwalnya yang membawa roster, supaya satu
 * santri tidak diabsen dua kali ketika ruangnya dijaga dua orang. Penjaga
 * tambahan tetap punya jadwal sendiri sehingga absensi mengajar, JP, dan
 * vakasinya ikut terhitung.
 *
 * Nominal vakasi di-snapshot saat ditunjuk — tarif boleh berubah tanpa
 * menggeser slip yang sudah terbit.
 */
class UjianSesiPenjaga extends Model
{
    protected $table = 'ujian_sesi_penjaga';

    protected $fillable = [
        'ujian_sesi_id', 'tenaga_pendidik_id', 'is_utama',
        'nominal_vakasi', 'vakasi_dibayar', 'dibayar_periode_id',
    ];

    protected function casts(): array
    {
        return [
            'is_utama'       => 'boolean',
            'nominal_vakasi' => 'float',
            'vakasi_dibayar' => 'boolean',
        ];
    }

    public function sesi()           { return $this->belongsTo(UjianSesi::class, 'ujian_sesi_id'); }
    public function tenagaPendidik() { return $this->belongsTo(TenagaPendidik::class); }
}
