<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControllingAbsensi extends Model
{
    protected $table = 'controlling_absensi';

    protected $fillable = [
        'periode_id', 'jadwal_id', 'sesi_id', 'kegiatan_id', 'santri_id', 'tanggal',
        'status', 'jam_scan', 'petugas', 'sumber', 'ditandai_oleh_petugas_id',
        'keterangan', 'dikirim_outbox', 'is_uji',
    ];

    /**
     * 'belum' BUKAN sebuah penilaian — ia berarti peserta sudah ada di roster
     * tapi belum ada manusia yang menyentuhnya (K4). Hanya status ini yang
     * boleh bertahan setelah sesi ditutup oleh petugas, dan hanya sebagai
     * penanda `tidak_lengkap` pada sesinya; ia tidak pernah dihitung sebagai
     * kehadiran maupun alpha di rekap mana pun.
     */
    public const DINILAI = ['hadir', 'telat', 'alpha'];

    /** Status yang boleh dipilih petugas di form absen. */
    public const PILIHAN_PETUGAS = ['hadir', 'telat', 'izin', 'sakit', 'alpha'];

    protected $casts = [
        'tanggal' => 'date', 'dikirim_outbox' => 'boolean', 'is_uji' => 'boolean',
    ];

    public function santri()   { return $this->belongsTo(Santri::class); }
    public function jadwal()   { return $this->belongsTo(ControllingJadwal::class, 'jadwal_id'); }
    public function sesi()     { return $this->belongsTo(ControllingSesi::class, 'sesi_id'); }
    public function petugas()  { return $this->belongsTo(ControllingPetugas::class, 'ditandai_oleh_petugas_id'); }
    public function kegiatan() { return $this->belongsTo(ControllingKegiatan::class, 'kegiatan_id'); }

    /**
     * Data SUNGGUHAN saja — hasil uji coba dikecualikan.
     *
     * Ini bawaan yang harus dipakai setiap pembaca laporan (PWA wali, rekap
     * admin, dashboard, kinerja, kiriman RamahAnak). Lupa memasangnya berarti
     * data latihan terbaca wali sebagai kehadiran anaknya.
     */
    public function scopeBukanUji($q) { return $q->where('is_uji', false); }

    /** Hanya hasil uji coba — dipakai layar verifikasi & pembersih data uji. */
    public function scopeUji($q) { return $q->where('is_uji', true); }

    /**
     * Baris yang sudah dinilai manusia. Pembaca rekap WAJIB memakainya:
     * tanpa itu, peserta yang petugasnya belum sentuh ikut jadi penyebut
     * persentase kehadiran — dan kelalaian pengurus terbaca sebagai
     * ketidakhadiran santri.
     */
    public function scopeDinilai($q) { return $q->whereIn('status', self::DINILAI); }
}
