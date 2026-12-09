<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu kali kegiatan berjalan: (jadwal × tanggal).
 *
 * Gunanya menyatakan hal yang dulu hanya bisa ditebak — apakah kegiatannya
 * benar-benar berlangsung. Angka `tidak_terlaksana` & `tidak_lengkap` adalah
 * ukuran kedisiplinan PENGURUS, dan ditampilkan ke admin; ia tidak pernah
 * dibebankan ke santri sebagai alpha.
 */
class ControllingSesi extends Model
{
    protected $table = 'controlling_sesi';

    protected $fillable = [
        'periode_id', 'jadwal_id', 'kegiatan_id', 'tanggal', 'lingkup', 'status',
        'dibuka_pada', 'ditutup_pada', 'dibuka_oleh_petugas_id', 'dibuka_oleh', 'ditutup_oleh',
        'jumlah_peserta', 'tidak_lengkap', 'alasan_ditiadakan', 'is_uji',
    ];

    protected $casts = [
        'tanggal'        => 'date',
        'dibuka_pada'    => 'datetime',
        'ditutup_pada'   => 'datetime',
        'tidak_lengkap'  => 'boolean',
        'is_uji'         => 'boolean',
        'jumlah_peserta' => 'integer',
    ];

    public const LABEL = [
        'terjadwal'        => 'Belum dibuka',
        'berjalan'         => 'Sedang berjalan',
        'selesai'          => 'Selesai',
        'tidak_terlaksana' => 'Tidak terlaksana',
        'ditiadakan'       => 'Ditiadakan',
    ];

    public function periode()  { return $this->belongsTo(ControllingPeriode::class, 'periode_id'); }
    public function jadwal()   { return $this->belongsTo(ControllingJadwal::class, 'jadwal_id'); }
    public function kegiatan() { return $this->belongsTo(ControllingKegiatan::class, 'kegiatan_id'); }
    public function absensi()  { return $this->hasMany(ControllingAbsensi::class, 'sesi_id'); }
    public function petugas()  { return $this->belongsTo(ControllingPetugas::class, 'dibuka_oleh_petugas_id'); }

    /** Data SUNGGUHAN saja — lihat ControllingAbsensi::scopeBukanUji(). */
    public function scopeBukanUji($q) { return $q->where('is_uji', false); }
    public function scopeUji($q)      { return $q->where('is_uji', true); }

    public function scopeTanggal($q, string $tanggal) { return $q->whereDate('tanggal', $tanggal); }

    /** Sesi yang boleh dilihat satu lingkup (kegiatan gabungan milik keduanya). */
    public function scopeUntukLingkup($q, string $lingkup)
    {
        return $lingkup === 'semua' ? $q : $q->whereIn('lingkup', [$lingkup, 'semua']);
    }

    public function sedangBerjalan(): bool { return $this->status === 'berjalan'; }

    /** Sudah final: tidak boleh ditandai lagi oleh petugas. */
    public function terkunci(): bool
    {
        return in_array($this->status, ['selesai', 'tidak_terlaksana', 'ditiadakan'], true);
    }

    public function labelStatus(): string
    {
        return self::LABEL[$this->status] ?? $this->status;
    }

    /** Berapa peserta yang belum disentuh manusia. */
    public function jumlahBelum(): int
    {
        return $this->absensi()->where('status', 'belum')->count();
    }
}
