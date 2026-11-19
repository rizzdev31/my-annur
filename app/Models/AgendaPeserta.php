<?php

namespace App\Models;

use App\Services\AgendaSantriService;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu santri yang diundang pada sebuah agenda, beserta keadaan hadirnya.
 *
 * `token` adalah isi QR di akun wali. Acak dan unik — bukan turunan id,
 * karena token yang bisa ditebak berarti kehadiran orang lain bisa
 * dicatatkan dari jauh.
 */
class AgendaPeserta extends Model
{
    protected $table = 'agenda_peserta';

    protected $fillable = [
        'agenda_id', 'santri_id', 'token', 'status',
        'waktu_hadir', 'waktu_jemput', 'waktu_kembali', 'terlambat_menit',
        'penjemput_nama', 'penjemput_hubungan', 'catatan',
        'dipindai_oleh', 'izin_santri_id',
    ];

    protected function casts(): array
    {
        return [
            'waktu_hadir'     => 'datetime',
            'waktu_jemput'    => 'datetime',
            'waktu_kembali'   => 'datetime',
            'terlambat_menit' => 'integer',
        ];
    }

    public function agenda() { return $this->belongsTo(Agenda::class); }
    public function santri() { return $this->belongsTo(Santri::class); }
    public function izin()   { return $this->belongsTo(IzinSantri::class, 'izin_santri_id'); }
    public function pemindai() { return $this->belongsTo(User::class, 'dipindai_oleh'); }

    /** Sudah tercatat datang, apa pun bentuk agendanya. */
    public function sudahDatang(): bool
    {
        return in_array($this->status, [
            AgendaSantriService::HADIR,
            AgendaSantriService::DIJEMPUT,
            AgendaSantriService::KEMBALI,
        ], true);
    }

    public function terlambat(): bool
    {
        return (int) $this->terlambat_menit > 0;
    }

    public function scopeBelumDipindai($q)
    {
        return $q->where('status', AgendaSantriService::DIUNDANG);
    }
}
