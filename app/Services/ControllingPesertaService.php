<?php

namespace App\Services;

use App\Models\ControllingKegiatan;
use App\Models\Santri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * SATU PINTU roster kegiatan santri (Smart Controlling).
 *
 * Setiap pembaca peserta kegiatan — form absen petugas, penutup sesi, papan
 * sesi admin, rekap kelengkapan — WAJIB lewat sini. Tidak boleh ada query
 * kedua. Pelajarannya mahal dan sudah pernah dibayar dua kali:
 *
 *   • `Santri::anggotaKelas()` lahir setelah 16 query roster yang menyalin
 *     sendiri aturan kelas dan membocorkan riwayat kelas lama;
 *   • `controlling:auto-alpha` memakai `Santri::where('is_aktif',true)` tanpa
 *     konsep peserta sama sekali → satu jadwal cukup untuk menulis 168 baris
 *     alpha, termasuk ke santri yang kegiatannya bukan di asramanya.
 *
 * Urutan penyaringnya TIDAK boleh ditukar:
 *   1. LINGKUP (pagar luar) — dari `santri.jenis_kelamin`, karena kelas SMA
 *      campur putra/putri (X = 8L/6P, XI = 6L/11P, XII = 9L/6P).
 *   2. SASARAN (penyempit di dalam lingkup) — jenjang/kelas/program.
 *
 * Aturan jenjang & kelas TIDAK ditulis ulang di sini; ia diteruskan ke
 * SasaranSantriService, satu-satunya tempat yang tahu bahwa `kelas.tingkat`
 * itu VARCHAR (sehingga '7' > '10' bila tidak dicor ke angka) dan bahwa
 * `kelas_santri` menyimpan riwayat (sehingga wajib `is_aktif = true`).
 */
class ControllingPesertaService
{
    /**
     * Query peserta — bentuk paling dasar, boleh dirangkai lagi oleh pemanggil.
     *
     * Sasaran yang nilainya KOSONG mengembalikan himpunan kosong, bukan
     * "semua". Disengaja, dan sama dengan kebijakan SasaranSantriService:
     * kegiatan yang penyempitnya lupa diisi lebih baik tidak punya peserta
     * (ketahuan hari itu) daripada diam-diam menagih seluruh pesantren.
     */
    public function query(ControllingKegiatan $kegiatan): Builder
    {
        $q = Santri::query()->where('santri.is_aktif', true);

        // ── 1. Lingkup ────────────────────────────────────────────────────
        $kelamin = ControllingKegiatan::KELAMIN[$kegiatan->lingkup] ?? null;
        if ($kelamin) {
            $q->where('santri.jenis_kelamin', $kelamin);
        }

        // ── 2. Sasaran (penyempit) ────────────────────────────────────────
        $aturan = $kegiatan->aturanSasaran();

        if (!empty($aturan['semua'])) {
            return $q;
        }

        if (array_key_exists('program', $aturan)) {
            $program = $aturan['program'];
            return $program
                ? $q->whereIn('santri.program_quran', $program)
                : $q->whereRaw('1 = 0');
        }

        if (array_key_exists('kelas', $aturan)) {
            $kelasIds = $aturan['kelas'];
            if (!$kelasIds) {
                return $q->whereRaw('1 = 0');
            }
            // `kelas_santri.is_aktif` BUKAN hiasan: tanpa itu santri yang sudah
            // pindah kelas tetap terundang atas nama kelas lamanya.
            return $q->whereHas('kelas', fn ($k) => $k
                ->whereIn('kelas.id', $kelasIds)
                ->where('kelas_santri.is_aktif', true));
        }

        if (array_key_exists('jenjang', $aturan)) {
            $jenjangs = array_values(array_intersect($aturan['jenjang'], SasaranSantriService::JENJANG));
            if (!$jenjangs) {
                return $q->whereRaw('1 = 0');
            }
            return $q->where(function ($w) use ($jenjangs) {
                $w->whereRaw('1 = 0');
                foreach ($jenjangs as $j) {
                    $w->orWhere(fn ($x) => SasaranSantriService::syaratJenjang($x, $j));
                }
            });
        }

        return $q->whereRaw('1 = 0');
    }

    /**
     * Daftar peserta, urut nama.
     *
     * `$tanggal` diterima karena SEMUA pemanggil nanti punya tanggal sesi dan
     * harus membiasakan diri menyerahkannya. Hari ini roster tidak berubah
     * menurut tanggal — `santri.is_aktif` maupun `kelas_santri.is_aktif` tidak
     * bertanggal — jadi nilainya belum dipakai menyaring. Ketika keanggotaan
     * menjadi sadar-tanggal (riwayat pindah kelas), yang berubah HANYA berkas
     * ini, bukan belasan pemanggilnya.
     */
    public function peserta(ControllingKegiatan $kegiatan, ?string $tanggal = null): Collection
    {
        return $this->query($kegiatan)
            ->orderBy('santri.nama_lengkap')
            ->get(['santri.id', 'santri.nip', 'santri.nama_lengkap', 'santri.jenis_kelamin',
                   'santri.program_quran', 'santri.no_whatsapp']);
    }

    /** Id peserta saja — untuk selisih "siapa yang belum ditandai". */
    public function ids(ControllingKegiatan $kegiatan, ?string $tanggal = null): array
    {
        return $this->query($kegiatan)->pluck('santri.id')->all();
    }

    public function jumlah(ControllingKegiatan $kegiatan, ?string $tanggal = null): int
    {
        return $this->query($kegiatan)->count();
    }

    /**
     * Arah KEBALIKAN dari query(): apakah satu santri peserta kegiatan ini?
     *
     * Dipakai gerbang penulisan (petugas mengirim santri_id dari form yang
     * basi, atau santri pindah lingkup setelah sesi dibuka). Keduanya WAJIB
     * sepakat — kalau berbeda, roster dan izin menulis akan saling bertengkar.
     */
    public function cocok(Santri $santri, ControllingKegiatan $kegiatan): bool
    {
        if (!$santri->is_aktif) {
            return false;
        }

        $kelamin = ControllingKegiatan::KELAMIN[$kegiatan->lingkup] ?? null;
        if ($kelamin && $santri->jenis_kelamin !== $kelamin) {
            return false;
        }

        $aturan = $kegiatan->aturanSasaran();

        if (array_key_exists('program', $aturan)) {
            return (bool) $aturan['program']
                && in_array($santri->program_quran, $aturan['program'], true);
        }

        return SasaranSantriService::cocok($santri, $aturan);
    }

    /** Ringkasan sasaran untuk layar admin, mis. "Putri · SMA saja". */
    public function ringkasSasaran(ControllingKegiatan $kegiatan): string
    {
        $nilai = array_values(array_filter((array) ($kegiatan->sasaran_nilai ?? [])));

        $penyempit = match ($kegiatan->sasaran) {
            'jenjang' => $nilai ? 'jenjang ' . implode(', ', array_map(
                fn ($j) => ['smp' => 'SMP', 'ma' => 'SMA/MA'][$j] ?? $j, $nilai)) : 'jenjang (belum diisi)',
            'kelas'   => $nilai
                ? 'kelas ' . \App\Models\Kelas::whereIn('id', $nilai)->orderBy('nama')->pluck('nama')->implode(', ')
                : 'kelas (belum diisi)',
            'program' => $nilai ? 'program ' . implode(', ', $nilai) : 'program (belum diisi)',
            default   => null,
        };

        return $penyempit
            ? $kegiatan->lingkupLabel() . ' · ' . $penyempit
            : $kegiatan->lingkupLabel();
    }
}
