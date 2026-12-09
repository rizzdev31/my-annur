<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControllingPeriode extends Model
{
    protected $table = 'controlling_periode';

    protected $fillable = ['nama', 'bulan', 'tahun', 'is_aktif', 'is_uji'];

    protected $casts = [
        'is_aktif' => 'boolean', 'is_uji' => 'boolean',
        'bulan' => 'integer', 'tahun' => 'integer',
    ];

    public function jadwal()
    {
        return $this->hasMany(ControllingJadwal::class, 'periode_id');
    }

    /**
     * Periode yang sedang berjalan.
     * UTAMAKAN periode yang cocok dengan BULAN+TAHUN sistem saat ini → otomatis
     * ikut pergantian bulan tanpa perlu "Aktifkan" manual (mis. hasil Duplikat
     * bulan berikutnya langsung dipakai begitu masuk bulannya).
     * FALLBACK ke periode yang ditandai aktif manual bila periode bulan berjalan
     * belum dibuat (agar sistem tidak mati mendadak di pergantian bulan).
     */
    public static function aktif(): ?self
    {
        $now = \App\Services\TimezoneHelper::now();
        return static::where('bulan', (int) $now->format('n'))
                ->where('tahun', (int) $now->format('Y'))
                ->first()
            ?? static::where('is_aktif', true)->latest('id')->first();
    }

    /**
     * Periode pemilik satu TANGGAL — bukan tanggal hari ini.
     *
     * Sesi kegiatan selalu lahir dengan tanggalnya sendiri (termasuk sesi yang
     * dicatat admin untuk kemarin), dan baris yang nyangkut di periode bulan
     * lain membuat rekap bulanan tidak pernah bisa dipercaya. Fallback-nya
     * sama dengan aktif(): sistem tidak boleh mati di pergantian bulan.
     */
    public static function untukTanggal(string $tanggal): ?self
    {
        $t = \App\Services\TimezoneHelper::parse($tanggal);

        return static::where('bulan', (int) $t->format('n'))
                ->where('tahun', (int) $t->format('Y'))
                ->first()
            ?? static::aktif();
    }

    /** Apakah sudah ada periode untuk bulan sistem saat ini (agar admin bisa diingatkan). */
    public static function adaBulanIni(): bool
    {
        $now = \App\Services\TimezoneHelper::now();
        return static::where('bulan', (int) $now->format('n'))
            ->where('tahun', (int) $now->format('Y'))->exists();
    }
}
