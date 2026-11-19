<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Guru yang DITUGASKAN memindai agenda ini.
 *
 * Hak memindai menempel pada penugasan, bukan jabatan: penjengukan di
 * gerbang dijaga siapa pun yang ditunjuk hari itu, dan haknya ikut berakhir
 * bersama agendanya.
 */
class AgendaPetugas extends Model
{
    protected $table = 'agenda_petugas';

    protected $fillable = ['agenda_id', 'tenaga_pendidik_id'];

    public function agenda()        { return $this->belongsTo(Agenda::class); }
    public function tenagaPendidik() { return $this->belongsTo(TenagaPendidik::class); }
}
