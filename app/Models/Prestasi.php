<?php

namespace App\Models;

use App\Services\PrestasiService;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu penghargaan yang diraih — perorangan maupun tim.
 *
 * Perorangan hanyalah tim beranggota satu, jadi bentuknya sama persis dan
 * tidak ada dua jalur yang bisa menyimpang. Aturan mainnya dipegang
 * PrestasiService; model ini hanya menyimpan dan menyediakan jalan pintas
 * baca yang tidak memutuskan apa pun.
 */
class Prestasi extends Model
{
    protected $table = 'prestasi';

    protected $fillable = [
        'judul', 'deskripsi', 'kategori', 'tingkat', 'peringkat',
        'penyelenggara', 'tempat', 'tanggal',
        'sertifikat', 'sertifikat_nama', 'dicatat_oleh', 'sumber',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public function santri()
    {
        return $this->belongsToMany(Santri::class, 'prestasi_santri')
            ->withPivot('peran')->withTimestamps();
    }

    public function foto()
    {
        return $this->hasMany(PrestasiFoto::class)->orderBy('urutan');
    }

    public function pencatat()
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function tim(): bool
    {
        return $this->santri()->count() > 1;
    }

    public function sertifikatUrl(): ?string
    {
        return $this->sertifikat ? url('storage/' . $this->sertifikat) : null;
    }

    public function labelPeringkat(): string
    {
        return PrestasiService::LABEL_PERINGKAT[$this->peringkat] ?? $this->peringkat;
    }

    public function labelTingkat(): string
    {
        return PrestasiService::LABEL_TINGKAT[$this->tingkat] ?? $this->tingkat;
    }

    public function labelKategori(): string
    {
        return PrestasiService::LABEL_KATEGORI[$this->kategori] ?? $this->kategori;
    }

    /** Terbaru dulu — yang baru diraih itu yang paling ingin dilihat. */
    public function scopeTerurut($q)
    {
        return $q->orderByDesc('tanggal')->orderByDesc('id');
    }

    public function scopeMilikSantri($q, int $santriId)
    {
        return $q->whereHas('santri', fn ($s) => $s->where('santri.id', $santriId));
    }
}
