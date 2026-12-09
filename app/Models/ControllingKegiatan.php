<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControllingKegiatan extends Model
{
    protected $table = 'controlling_kegiatan';

    protected $fillable = [
        'nama', 'jenis', 'lingkup', 'tempat', 'sasaran', 'sasaran_nilai',
        'toleransi_buka_menit', 'batas_tutup_menit', 'keterangan', 'is_aktif',
    ];

    protected $casts = [
        'is_aktif'             => 'boolean',
        'sasaran_nilai'        => 'array',
        'toleransi_buka_menit' => 'integer',
        'batas_tutup_menit'    => 'integer',
    ];

    /** Lingkup → nilai `santri.jenis_kelamin`. 'semua' tidak menyaring apa pun. */
    public const KELAMIN = ['putra' => 'L', 'putri' => 'P'];

    public const LINGKUP = ['putra', 'putri', 'semua'];
    public const SASARAN = ['semua', 'jenjang', 'kelas', 'program'];

    public function scopeAktif($q) { return $q->where('is_aktif', true); }

    /**
     * Kegiatan yang boleh disentuh satu lingkup.
     *
     * Petugas asrama putri hanya boleh melihat & mengabsen kegiatan putri —
     * tetapi kegiatan berlingkup 'semua' (mis. apel gabungan) milik keduanya.
     */
    public function scopeUntukLingkup($q, string $lingkup)
    {
        return $lingkup === 'semua'
            ? $q
            : $q->whereIn('lingkup', [$lingkup, 'semua']);
    }

    /** Label untuk layar & pesan, mis. "Putri · Masjid Putri". */
    public function lingkupLabel(): string
    {
        $l = ['putra' => 'Putra', 'putri' => 'Putri', 'semua' => 'Putra & Putri'][$this->lingkup] ?? '—';
        return $this->tempat ? "{$l} · {$this->tempat}" : $l;
    }

    /**
     * Aturan sasaran dalam bentuk yang dimengerti SasaranSantriService.
     *
     * Dipisah ke sini supaya penyempit kegiatan tidak pernah diterjemahkan
     * dua kali dengan dua cara. 'program' TIDAK ikut ke sana — ia milik
     * `santri.program_quran` dan diurus ControllingPesertaService sendiri.
     */
    public function aturanSasaran(): array
    {
        $nilai = array_values(array_filter((array) ($this->sasaran_nilai ?? [])));

        return match ($this->sasaran) {
            'jenjang' => ['jenjang' => $nilai],
            'kelas'   => ['kelas'   => array_map('intval', $nilai)],
            'program' => ['program' => $nilai],
            default   => ['semua'   => true],
        };
    }
}
