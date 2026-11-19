<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu aturan "siapa yang diundang" pada sebuah agenda.
 *
 * Aturan, bukan daftar orang. Daftar orangnya lahir saat agenda TERBIT dan
 * disimpan di agenda_peserta — lihat alasannya di docblock migrasi.
 */
class AgendaSasaran extends Model
{
    protected $table = 'agenda_sasaran';

    protected $fillable = ['agenda_id', 'tipe', 'santri_id', 'kelas_id', 'jenjang'];

    public function agenda() { return $this->belongsTo(Agenda::class); }
    public function santri() { return $this->belongsTo(Santri::class); }
    public function kelas()  { return $this->belongsTo(Kelas::class); }
}
