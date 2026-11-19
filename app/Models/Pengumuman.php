<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengumuman/pamflet pop-up aplikasi Flutter. Dikelola superadmin via web.
 */
class Pengumuman extends Model
{
    protected $table = 'pengumuman';

    protected $fillable = [
        'judul', 'tipe', 'gambar', 'file', 'nama_file', 'isi',
        'link_url', 'aktif', 'urutan', 'sumber_tipe', 'sumber_id',
        // WAJIB terdaftar. Kolom yang lupa di-$fillable dilewati Eloquent
        // TANPA galat sama sekali — di proyek ini jebakan itu sudah dua kali
        // menelan data (kolom pembatalan tasmi' & tasnif). Kalau 'sasaran'
        // hilang di sini, setiap pengumuman khusus tersimpan sebagai 'umum'
        // dan langsung terbaca SELURUH pesantren.
        'sasaran', 'diberitahukan_pada',
    ];

    protected $casts = ['aktif' => 'boolean', 'urutan' => 'integer', 'diberitahukan_pada' => 'datetime'];

    /** Pamflet gambar atau berkas PDF (mis. notulensi rapat). */
    public const TIPE = ['gambar', 'pdf'];

    /**
     * Sasaran pembaca. Nilainya dipegang PengumumanSantriService supaya
     * aturan "siapa melihat apa" hanya hidup di satu tempat.
     */
    public function penerima()
    {
        return $this->hasMany(PengumumanPenerima::class);
    }

    public function dibaca()
    {
        return $this->hasMany(PengumumanDibaca::class);
    }

    /** Pengumuman bersasaran khusus (personal/kelas/jenjang). */
    public function khusus(): bool
    {
        return $this->sasaran === \App\Services\PengumumanSantriService::KHUSUS;
    }

    /** Pengumuman yang boleh dibaca aplikasi/PWA guru. */
    public function scopeUntukGuru($query)
    {
        return $query->whereIn('sasaran', \App\Services\PengumumanSantriService::UNTUK_GURU);
    }

    /** URL penuh gambar (dikonsumsi Flutter & Inertia). */
    public function getGambarUrlAttribute(): ?string
    {
        return $this->gambar ? asset('storage/' . $this->gambar) : null;
    }

    /** URL unduh berkas PDF (null bila pengumuman ini berupa gambar). */
    public function getFileUrlAttribute(): ?string
    {
        return $this->file ? asset('storage/' . $this->file) : null;
    }

    /** Pengumuman layak tampil bila ada isi yang bisa dibuka. */
    public function bisaDitampilkan(): bool
    {
        return (bool) ($this->gambar ?: $this->file ?: $this->isi);
    }

    public function scopeAktif($query)
    {
        return $query->where('aktif', true);
    }

    /** Urutan tampil: urutan kecil dulu, lalu yang terbaru. */
    public function scopeTerurut($query)
    {
        return $query->orderBy('urutan')->orderByDesc('updated_at');
    }
}
