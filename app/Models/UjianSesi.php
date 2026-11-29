<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu sesi ujian: satu kelas, satu mata ujian, satu penjaga.
 *
 * Sesi ini DIWUJUDKAN sebagai baris `jadwal_mengajar` bermasa-berlaku sehari
 * (relasi `jadwal`), sehingga absensi, roster santri, laporan, papan piket,
 * kinerja, dan INVAL berjalan dengan mesin yang sudah ada. Baris di tabel ini
 * menyimpan hal yang khas ujian: mata ujian, ruangan, dan buku-besar vakasinya.
 *
 * Vakasi penjaga dibayar PER SESI dan nominalnya di-snapshot saat penjaga
 * ditunjuk, supaya perubahan tarif tidak mengubah slip yang sudah terbit.
 */
class UjianSesi extends Model
{
    protected $table = 'ujian_sesi';

    protected $fillable = [
        'ujian_id', 'ujian_ruangan_id', 'tanggal', 'jam_mulai', 'jam_selesai',
        'kelas_id', 'mata_pelajaran_id', 'ruangan', 'jumlah_jp',
        'penjaga_id', 'nominal_vakasi', 'vakasi_dibayar', 'dibayar_periode_id',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal'        => 'date',
            'jumlah_jp'      => 'integer',
            'nominal_vakasi' => 'float',
            'vakasi_dibayar' => 'boolean',
        ];
    }

    // ─── Relasi ──────────────────────────────────────────────────────────────

    public function ujian()
    {
        return $this->belongsTo(Ujian::class);
    }

    /**
     * Ruang ujian sesi ini.
     *
     * JANGAN diberi nama `ruangan()`. Tabel ini punya KOLOM `ruangan` (nama
     * ruang yang dibekukan saat sesi dibuat, dipakai slip gaji & laporan agar
     * tetap benar walau ruangnya kelak diubah namanya). Eloquent selalu
     * mendahulukan atribut daripada relasi, jadi `$sesi->ruangan` akan
     * mengembalikan string itu — bukan model. Relasi bernama sama akan
     * terbayang senyap: `with("ruangan")` memuat data yang tak pernah
     * terbaca, dan `$sesi->ruangan?->nama` memicu peringatan "Attempt to read
     * property on string" yang oleh Laravel diubah menjadi ErrorException.
     */
    public function ruang()
    {
        return $this->belongsTo(UjianRuangan::class, 'ujian_ruangan_id');
    }

    /** Seluruh penjaga sesi ini — utama maupun tambahan. */
    public function penjagaSesi()
    {
        return $this->hasMany(UjianSesiPenjaga::class, 'ujian_sesi_id');
    }

    /**
     * Daftar santri sesi ini.
     *
     * Berbasis RUANG bila sesinya punya ruangan; kalau tidak, jatuh kembali
     * ke keanggotaan kelas (pola lama, satu kelas utuh satu sesi).
     */
    public function pesertaRuangan()
    {
        return $this->hasManyThrough(
            UjianPeserta::class, UjianRuangan::class,
            'id', 'ujian_ruangan_id', 'ujian_ruangan_id', 'id'
        );
    }

    public function kelas()
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function mataPelajaran()
    {
        return $this->belongsTo(MataPelajaran::class);
    }

    public function penjaga()
    {
        return $this->belongsTo(TenagaPendidik::class, 'penjaga_id');
    }

    /** Jadwal bentukan sesi ini (ada setelah penjaga ditunjuk). */
    /**
     * Jadwal sesi ini — yaitu jadwal PENJAGA UTAMA.
     *
     * Sejak satu ruang boleh dijaga lebih dari satu guru, baris jadwal untuk
     * satu sesi bisa lebih dari satu. Relasi ini sengaja menunjuk yang
     * membawa roster saja, karena itulah yang dimaksud seluruh pemanggil
     * lama: pemilik absensi santri, patokan inval, dan bukti sesi terjaga.
     */
    public function jadwal()
    {
        return $this->hasOne(JadwalMengajar::class, 'ujian_sesi_id')
            ->where('ujian_bawa_roster', true);
    }

    /** Seluruh jadwal sesi ini — satu per penjaga, utama maupun pendamping. */
    public function semuaJadwal()
    {
        return $this->hasMany(JadwalMengajar::class, 'ujian_sesi_id');
    }

    // ─── Turunan ─────────────────────────────────────────────────────────────

    /** Catatan absensi mengajar untuk sesi ini (null bila belum ada/belum ada jadwal). */
    public function absensi(): ?AbsensiMengajar
    {
        $jadwalId = $this->jadwal?->id;
        if (!$jadwalId) return null;

        return AbsensiMengajar::where('jadwal_mengajar_id', $jadwalId)
            ->whereDate('tanggal', $this->tanggal->toDateString())->first();
    }

    /**
     * Siapa yang BENAR-BENAR menjaga: pengganti bila sesinya di-inval, selain itu
     * penjaga yang ditunjuk. Dipakai pembayaran vakasi — karena bila di-inval,
     * yang dibayar adalah penggantinya dengan nominal vakasi penjaga yang sama.
     */
    public function penjagaAktual(): ?int
    {
        $am = $this->absensi();
        if ($am && $am->digantikan_oleh) return (int) $am->digantikan_oleh;

        return $this->penjaga_id ? (int) $this->penjaga_id : null;
    }

    /** Sesi sudah benar-benar dijaga (ada absen & JP terlaksana)? */
    public function sudahDijaga(): bool
    {
        $am = $this->absensi();
        if (!$am) return false;

        return in_array($am->status, ['terlaksana', 'hadir', 'pengganti'], true)
            && ((int) $am->jp_terlaksana > 0 || $am->jam_mulai_aktual);
    }

    public function jamLabel(): string
    {
        return substr((string) $this->jam_mulai, 0, 5) . '–' . substr((string) $this->jam_selesai, 0, 5);
    }

    public function durasiMenit(): int
    {
        return (int) round(
            (strtotime($this->tanggal->toDateString() . ' ' . $this->jam_selesai)
                - strtotime($this->tanggal->toDateString() . ' ' . $this->jam_mulai)) / 60
        );
    }

    // ─── Scope ───────────────────────────────────────────────────────────────

    public function scopePadaTanggal($q, string $tanggal)
    {
        return $q->whereDate('tanggal', $tanggal);
    }

    public function scopeBelumBerpenjaga($q)
    {
        return $q->whereNull('penjaga_id');
    }
}
