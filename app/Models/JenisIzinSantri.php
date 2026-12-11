<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Jenis izin santri yang boleh dipilih — kebijakan pesantren sebagai DATA.
 *
 * Wali tidak lagi mengarang jenis izinnya sendiri: ia memilih salah satu
 * baris di sini, dan batas-batas baris itulah yang ditegakkan. Superadmin
 * yang menentukan isinya, bukan kode.
 *
 * `sifat` tetap ada karena seluruh sistem lama (roster absensi santri, WA,
 * laporan kehadiran) membaca `izin_santri.jenis` sebagai syari/non_syari.
 * Jenis baru menyuapi kolom itu, bukan menggantikannya.
 */
class JenisIzinSantri extends Model
{
    protected $table = 'jenis_izin_santri';

    protected $fillable = [
        'nama', 'kode', 'deskripsi', 'sifat',
        'maks_per_periode', 'satuan_kuota', 'basis_kuota', 'berlaku_mulai',
        'maks_hari_per_izin', 'min_hari_sebelumnya',
        'butuh_lampiran', 'keterangan_lampiran',
        'boleh_wali', 'boleh_guru', 'is_lainnya', 'urutan', 'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'berlaku_mulai'       => 'date',
            'maks_per_periode'    => 'integer',
            'maks_hari_per_izin'  => 'integer',
            'min_hari_sebelumnya' => 'integer',
            'urutan'              => 'integer',
            'butuh_lampiran'      => 'boolean',
            'boleh_wali'          => 'boolean',
            'boleh_guru'          => 'boolean',
            'is_lainnya'          => 'boolean',
            'is_aktif'            => 'boolean',
        ];
    }

    public function izin()
    {
        return $this->hasMany(IzinSantri::class, 'jenis_izin_santri_id');
    }

    // ─── Scope ───────────────────────────────────────────────────────────

    public function scopeAktif($q)      { return $q->where('is_aktif', true); }
    public function scopeUntukWali($q)  { return $q->where('is_aktif', true)->where('boleh_wali', true); }
    public function scopeUntukGuru($q)  { return $q->where('is_aktif', true)->where('boleh_guru', true); }
    public function scopeTerurut($q)    { return $q->orderBy('urutan')->orderBy('nama'); }

    // ─── Kuota ───────────────────────────────────────────────────────────

    public function berkuota(): bool
    {
        return $this->maks_per_periode !== null && $this->maks_per_periode > 0;
    }

    /**
     * Awal periode hitungan kuota, sebagai tanggal.
     *
     * Tidak pernah lebih awal dari `berlaku_mulai`: kuota "terhitung sejak
     * fitur ini berjalan" berarti izin lama tidak boleh ikut dihitung,
     * sekalipun basisnya tahun ajaran yang sudah lama dimulai.
     */
    public function awalPeriode(?Carbon $acuan = null): Carbon
    {
        $acuan = ($acuan ?: Carbon::today())->copy()->startOfDay();
        $mulai = $this->berlaku_mulai
            ? $this->berlaku_mulai->copy()->startOfDay()
            : $acuan->copy();

        $awal = match ($this->basis_kuota) {
            'bulan'  => $acuan->copy()->startOfMonth(),

            // Satu baris tahun_ajaran = satu semester (nama + ganjil/genap),
            // jadi 'semester' adalah baris yang aktif itu sendiri.
            'semester' => TahunAjaran::aktif()?->tanggal_mulai?->copy()->startOfDay()
                ?: $mulai->copy(),

            // Satu tahun ajaran = dua baris bernama sama; ambil yang paling awal.
            'tahun_ajaran' => $this->awalTahunAjaran() ?: $mulai->copy(),

            default => $mulai->copy(),   // sejak_berlaku
        };

        return $awal->lt($mulai) ? $mulai : $awal;
    }

    private function awalTahunAjaran(): ?Carbon
    {
        $aktif = TahunAjaran::aktif();
        if (!$aktif) return null;

        $awal = TahunAjaran::where('nama', $aktif->nama)->min('tanggal_mulai');

        return $awal ? Carbon::parse($awal)->startOfDay() : null;
    }

    /** Kalimat periode untuk layar wali — angka saja tidak cukup jelas. */
    public function labelPeriode(): string
    {
        return match ($this->basis_kuota) {
            'bulan'        => 'bulan ini',
            'semester'     => 'semester ini',
            'tahun_ajaran' => 'tahun ajaran ini',
            default        => 'sejak ' . $this->awalPeriode()->locale('id')->isoFormat('D MMM YYYY'),
        };
    }

    /** "3 kali sejak 10 Des 2026" / "tanpa batas". */
    public function labelKuota(): string
    {
        if (!$this->berkuota()) return 'Tanpa batas';

        $satuan = $this->satuan_kuota === 'hari' ? 'hari' : 'kali';

        return $this->maks_per_periode . ' ' . $satuan . ' ' . $this->labelPeriode();
    }
}
