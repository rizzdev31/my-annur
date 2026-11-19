<?php

namespace App\Models;

use App\Services\AgendaSantriService;
use Illuminate\Database\Eloquent\Model;

/**
 * Agenda Santri — kegiatan yang mengundang kehadiran WALI.
 *
 * Dua bentuk dalam satu tabel: 'undangan' (sekali pindai) dan 'penjengukan'
 * (dipindai saat menjemput dan saat mengembalikan). Aturan mainnya dipegang
 * AgendaSantriService; model ini hanya menyimpan dan menyediakan jalan
 * pintas baca yang tidak memutuskan apa pun.
 */
class Agenda extends Model
{
    protected $table = 'agenda';

    protected $fillable = [
        'judul', 'jenis', 'deskripsi', 'lokasi',
        'tanggal', 'jam_mulai', 'jam_selesai',
        'batas_kembali', 'wajib_kembali',
        'status', 'terbit_pada', 'ditutup_pada', 'dibuat_oleh',
    ];

    protected function casts(): array
    {
        return [
            'tanggal'       => 'date',
            'wajib_kembali' => 'boolean',
            'terbit_pada'   => 'datetime',
            'ditutup_pada'  => 'datetime',
        ];
    }

    public function sasaran() { return $this->hasMany(AgendaSasaran::class); }
    public function peserta() { return $this->hasMany(AgendaPeserta::class); }
    public function petugas() { return $this->hasMany(AgendaPetugas::class); }
    public function pembuat() { return $this->belongsTo(User::class, 'dibuat_oleh'); }

    public function penjengukan(): bool
    {
        return $this->jenis === AgendaSantriService::PENJENGUKAN;
    }

    public function terbit(): bool
    {
        return $this->status === AgendaSantriService::TERBIT;
    }

    /** Agenda yang pemindaiannya masih dibuka. */
    public function scopeBerjalan($q)
    {
        return $q->where('status', AgendaSantriService::TERBIT);
    }

    public function scopeTerurut($q)
    {
        return $q->orderByDesc('tanggal')->orderByDesc('id');
    }
}
