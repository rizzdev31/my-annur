<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControllingJadwal extends Model
{
    protected $table = 'controlling_jadwal';

    protected $fillable = [
        'periode_id', 'kegiatan_id', 'hari', 'jam_mulai', 'jam_selesai',
        'ambang_telat_menit', 'is_aktif', 'berlaku_dari', 'berlaku_sampai',
    ];

    protected $casts = [
        'is_aktif' => 'boolean', 'ambang_telat_menit' => 'integer',
        'berlaku_dari' => 'date', 'berlaku_sampai' => 'date',
    ];

    /**
     * Jadwal yang BERLAKU pada satu tanggal.
     *
     * WAJIB dipakai setiap pembaca jadwal (form petugas, papan sesi, penutup
     * terjadwal, jalur scan). Tanpa ini, jadwal Ramadhan ikut terbaca di bulan
     * biasa dan jadwal lama ikut terbaca di masa Ramadhan — keduanya melahirkan
     * sesi yang tidak pernah ada.
     *
     * Batas kosong berarti "tak berbatas", bukan "tidak berlaku": jadwal biasa
     * tidak perlu diisi tanggal apa pun.
     */
    public function scopeBerlakuPada($query, string $tanggal)
    {
        return $query
            ->where(fn($q) => $q->whereNull('berlaku_dari')->orWhereDate('berlaku_dari', '<=', $tanggal))
            ->where(fn($q) => $q->whereNull('berlaku_sampai')->orWhereDate('berlaku_sampai', '>=', $tanggal));
    }

    /** Arah kebalikan scopeBerlakuPada() untuk satu baris; keduanya wajib sepakat. */
    public function berlakuPadaTanggal(string $tanggal): bool
    {
        $t = \App\Services\TimezoneHelper::parse($tanggal)->startOfDay();

        return (!$this->berlaku_dari   || $this->berlaku_dari->startOfDay()->lte($t))
            && (!$this->berlaku_sampai || $this->berlaku_sampai->startOfDay()->gte($t));
    }

    public function periode()  { return $this->belongsTo(ControllingPeriode::class, 'periode_id'); }
    public function kegiatan() { return $this->belongsTo(ControllingKegiatan::class, 'kegiatan_id'); }
    public function absensi()  { return $this->hasMany(ControllingAbsensi::class, 'jadwal_id'); }
}
