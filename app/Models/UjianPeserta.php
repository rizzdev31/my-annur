<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Penempatan satu santri pada satu ruang ujian.
 *
 * Berlaku untuk SELURUH paket ujian, bukan per sesi: santri duduk di kursi
 * yang sama sampai ujian selesai, sehingga denah tempat duduk cukup dicetak
 * sekali.
 *
 * `kelas_id` DISALIN ke sini, bukan dibaca ulang dari kelas_santri. Santri
 * yang pindah kelas di tengah pekan ujian tidak boleh membuat denah yang
 * sudah dicetak dan ditempel di pintu ruang menjadi salah.
 */
class UjianPeserta extends Model
{
    protected $table = 'ujian_peserta';

    protected $fillable = ['ujian_id', 'ujian_ruangan_id', 'santri_id', 'kelas_id', 'nomor_kursi'];

    protected function casts(): array
    {
        return ['nomor_kursi' => 'integer'];
    }

    public function ujian()   { return $this->belongsTo(Ujian::class); }
    public function ruangan() { return $this->belongsTo(UjianRuangan::class, 'ujian_ruangan_id'); }
    public function santri()  { return $this->belongsTo(Santri::class); }
    public function kelas()   { return $this->belongsTo(Kelas::class); }
}
