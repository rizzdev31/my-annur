<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PengajuanIzin extends Model
{
    use SoftDeletes;

    protected $table = 'pengajuan_izin';

    protected $fillable = [
        'tenaga_pendidik_id',
        'setting_jenis_pengajuan_id',
        'tanggal_mulai',
        'tanggal_selesai',
        'jam_mulai',
        'jam_selesai',
        'is_sementara',
        'is_datang_terlambat',
        'jumlah_hari',
        'alasan',
        'file_dokumen',
        'nama_dokumen',
        'status',
        'catatan_admin',
        'diproses_oleh',
        'tanggal_keputusan',
        'absensi_sudah_diupdate',
        'status_kepegawaian_diupdate',
        // Tautan ke tugas tambahan yang terbit otomatis dari dinas luar.
        // WAJIB didaftarkan: tanpa ini Eloquent melewati update()-nya tanpa
        // galat, tautannya tidak tersimpan, dan otomatisasinya kehilangan
        // sifat idempoten (tugas terbit berulang setiap proses persetujuan).
        'tugas_tambahan_id', 'penugasan_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai'                => 'date',
            'tanggal_selesai'              => 'date',
            'tanggal_keputusan'            => 'datetime',
            'is_sementara'                 => 'boolean',
            'is_datang_terlambat'          => 'boolean',
            'absensi_sudah_diupdate'       => 'boolean',
            'status_kepegawaian_diupdate'  => 'boolean',
        ];
    }

    // ─── Relasi ──────────────────────────────────────────────────────────────

    public function tenagaPendidik()
    {
        return $this->belongsTo(TenagaPendidik::class);
    }

    public function jenisPengajuan()
    {
        return $this->belongsTo(SettingJenisPengajuan::class, 'setting_jenis_pengajuan_id');
    }

    public function diprosesOleh()
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    // ─── Helper ──────────────────────────────────────────────────────────────

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'pending'    => ['label' => 'Menunggu',   'class' => 'bg-amber-50 text-amber-700'],
            'disetujui'  => ['label' => 'Disetujui',  'class' => 'bg-emerald-50 text-emerald-700'],
            'ditolak'    => ['label' => 'Ditolak',    'class' => 'bg-red-50 text-red-700'],
            'dibatalkan' => ['label' => 'Dibatalkan', 'class' => 'bg-gray-100 text-gray-600'],
            default      => ['label' => ucfirst($this->status), 'class' => 'bg-gray-100 text-gray-600'],
        };
    }

    public function isPending(): bool    { return $this->status === 'pending'; }
    public function isDisetujui(): bool  { return $this->status === 'disetujui'; }
    public function isDitolak(): bool    { return $this->status === 'ditolak'; }
    public function isSementara(): bool  { return (bool) $this->is_sementara; }

    /** Izin sementara (partial-day) yang disetujui pada tanggal tertentu. */
    public function scopeSementaraAktif($query, int $tpId, string $tanggal)
    {
        return $query->where('tenaga_pendidik_id', $tpId)
            ->where('is_sementara', true)
            ->where('status', 'disetujui')
            ->whereDate('tanggal_mulai', $tanggal);
    }

    /**
     * Apakah izin ini MENCAKUP satu sesi mengajar (jam_mulai–jam_selesai jadwal)?
     *
     * Dipakai sebagai aturan TUNGGAL di jalur mengajar/inval. Tanpa ini, izin
     * berbasis jam dibaca sebagai izin SEHARI PENUH: izin datang terlambat
     * sampai 07:00 membuat sesi pukul 20:00 ikut tercatat 'izin' / dialihkan ke
     * inval, padahal gurunya sudah hadir sejak pagi (41 sesi salah catat
     * Okt–Des 2026).
     *
     *  - izin sehari penuh (sakit/izin/cuti/dinas) → selalu mencakup
     *  - izin sementara   → hanya sesi yang BERIRISAN dengan window izin
     *                       (rumus sama dengan IzinSementaraService::sesiTerdampak)
     *  - datang terlambat → hanya sesi yang MULAI sebelum batas jam datang;
     *                       sesi setelah guru tiba tidak lagi terdampak
     *  - jamnya kosong    → dianggap sehari penuh (tidak bisa dipersempit;
     *                       default yang aman, kelas tetap dapat pengganti)
     */
    public function mencakupSesi(?string $jamMulai, ?string $jamSelesai): bool
    {
        if ($this->is_datang_terlambat) {
            $batas = $this->jamNormal($this->jam_mulai);

            return $batas === null || $jamMulai === null
                || $this->jamNormal($jamMulai) < $batas;
        }

        if ($this->is_sementara) {
            $awal  = $this->jamNormal($this->jam_mulai);
            $akhir = $this->jamNormal($this->jam_selesai);
            if ($awal === null || $akhir === null || $jamMulai === null || $jamSelesai === null) {
                return true;
            }

            return $this->jamNormal($jamMulai) < $akhir && $this->jamNormal($jamSelesai) > $awal;
        }

        return true;
    }

    /** Izin berbasis jam (sementara / datang terlambat) — bukan sehari penuh. */
    public function isBerbasisJam(): bool
    {
        return (bool) ($this->is_sementara || $this->is_datang_terlambat);
    }

    /** Samakan bentuk jam ke H:i:s agar perbandingan string tetap sah. */
    private function jamNormal(?string $jam): ?string
    {
        if ($jam === null || $jam === '') return null;
        $p = explode(':', substr($jam, 0, 8));

        return sprintf('%02d:%02d:%02d', (int) ($p[0] ?? 0), (int) ($p[1] ?? 0), (int) ($p[2] ?? 0));
    }

    /**
     * Konversi kategori jenis ke status absensi.
     */
    public function getStatusAbsensi(): string
    {
        return match ($this->jenisPengajuan->kategori) {
            'sakit' => 'sakit',
            'cuti'  => 'izin',
            'dinas' => 'dinas_luar',
            default => 'izin',
        };
    }

    // ─── Scope ───────────────────────────────────────────────────────────────

    public function scopePending($query)   { return $query->where('status', 'pending'); }
    public function scopeDisetujui($query) { return $query->where('status', 'disetujui'); }

    public function scopeByBulan($query, int $bulan, int $tahun)
    {
        return $query->whereMonth('tanggal_mulai', $bulan)
                     ->whereYear('tanggal_mulai', $tahun);
    }

    public function tugasTambahan()
    {
        return $this->belongsTo(TugasTambahan::class, 'tugas_tambahan_id');
    }

    public function penugasan()
    {
        return $this->belongsTo(PenugasanTambahan::class, 'penugasan_id');
    }
}
