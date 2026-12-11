<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Perizinan santri: diajukan (sementara oleh guru petugas; santri menyusul),
 * disetujui/ditolak oleh petugas perizinan. Jenis: syar'i / non-syar'i.
 */
class IzinSantri extends Model
{
    protected $table = 'izin_santri';

    protected $fillable = [
        'santri_id', 'jenis', 'jenis_izin_santri_id', 'alasan',
        'tanggal_mulai', 'tanggal_selesai',
        'lampiran', 'status', 'pengaju_tipe', 'diajukan_oleh', 'disetujui_oleh',
        'catatan_petugas', 'diputuskan_pada', 'sumber',
        'di_luar_kuota', 'kuota_catatan', 'kuota_dilepas_oleh',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai'   => 'date',
            'tanggal_selesai' => 'date',
            'diputuskan_pada' => 'datetime',
            'di_luar_kuota'   => 'boolean',
        ];
    }

    public function santri()       { return $this->belongsTo(Santri::class); }
    public function jenisIzin()    { return $this->belongsTo(JenisIzinSantri::class, 'jenis_izin_santri_id'); }
    public function diajukanOleh()  { return $this->belongsTo(TenagaPendidik::class, 'diajukan_oleh'); }
    public function disetujuiOleh() { return $this->belongsTo(TenagaPendidik::class, 'disetujui_oleh'); }

    public function scopePending($q) { return $q->where('status', 'diajukan'); }

    /** Status yang menahan tanggal: dipakai kuota dan pencarian bentrok. */
    public function scopeHidup($q) { return $q->whereIn('status', ['diajukan', 'disetujui', 'selesai']); }

    /**
     * Nama izin untuk dibaca orang.
     *
     * Sejak ada Setting Jenis Izin, label yang berguna adalah nama jenisnya
     * ("Izin Pulang", "Kontrol / Berobat") — bukan "Syar'i", yang 46 dari 48
     * izin pertama pakai tanpa membedakan apa pun. Izin lama dan izin dari
     * Smart Health yang belum berjenis tetap jatuh ke label lama.
     */
    public function getJenisLabelAttribute(): string
    {
        return $this->jenisIzin?->nama ?? $this->sifat_label;
    }

    /** Syar'i / Non-Syar'i saja — untuk tempat yang memang membedakan itu. */
    public function getSifatLabelAttribute(): string
    {
        return $this->jenis === 'syari' ? "Syar'i" : 'Non-Syar\'i';
    }
}
