<?php

namespace App\Services;

use App\Models\Santri;
use Illuminate\Database\Eloquent\Builder;

/**
 * Penerjemah tunggal "aturan sasaran → daftar santri".
 *
 * Dipakai dua fitur yang mengundang orang yang sama dengan cara berbeda:
 *   - Pengumuman khusus (dinilai saat dibaca)
 *   - Agenda Santri   (diwujudkan jadi baris peserta saat terbit)
 *
 * Diangkat ke sini karena penerjemahan itu menyimpan DUA jebakan yang mahal
 * kalau tersalin dan salah satu salinannya lupa diperbaiki:
 *
 * 1. `kelas.tingkat` bertipe VARCHAR berisi "7".."12". Dibandingkan apa
 *    adanya, aturannya aturan TEKS: '7' > '10' bernilai benar, sehingga
 *    seluruh santri SMP terbaca MA. Semua perbandingan di sini mengecor ke
 *    angka lebih dulu.
 *
 * 2. `kelas_santri` menyimpan RIWAYAT. Santri yang pindah kelas tetap punya
 *    baris lama, dan tanpa `is_aktif = true` ia ikut terundang atas nama
 *    kelas lamanya — bug yang dulu membuat absensi ganda dan WA wali
 *    terkirim dua kali.
 */
class SasaranSantriService
{
    public const JENJANG = ['smp', 'ma'];

    /** Batas tingkat kelas sekolah: >= ini berarti MA/SMA. */
    public const TINGKAT_MA = 10;

    /** Id kelas yang keanggotaannya MASIH BERJALAN (jebakan #2). */
    public static function kelasAktifIds(Santri $s): array
    {
        return $s->kelas()->wherePivot('is_aktif', true)->pluck('kelas.id')->all();
    }

    /**
     * Jenjang santri, diturunkan dari tingkat kelas SEKOLAH-nya.
     *
     * Santri tanpa kelas sekolah mengembalikan null dan dengan sengaja TIDAK
     * dianggap SMP: menebak jenjang berarti mengundang orang yang salah.
     */
    public static function jenjang(Santri $s): ?string
    {
        $tingkat = $s->kelas()
            ->wherePivot('is_aktif', true)
            ->where('kelas.jenis', 'sekolah')
            ->orderByRaw('CAST(kelas.tingkat AS UNSIGNED) DESC')
            ->value('kelas.tingkat');

        if ($tingkat === null || $tingkat === '') {
            return null;
        }

        return (int) $tingkat >= self::TINGKAT_MA ? 'ma' : 'smp';
    }

    /** Tambahkan syarat "santri berjenjang X" ke sebuah query Santri. */
    public static function syaratJenjang(Builder $q, string $jenjang): Builder
    {
        return $q->whereHas('kelas', function ($k) use ($jenjang) {
            $k->where('kelas.jenis', 'sekolah')
              ->where('kelas_santri.is_aktif', true);

            $jenjang === 'ma'
                ? $k->whereRaw('CAST(kelas.tingkat AS UNSIGNED) >= ?', [self::TINGKAT_MA])
                : $k->whereRaw('CAST(kelas.tingkat AS UNSIGNED) > 0')
                    ->whereRaw('CAST(kelas.tingkat AS UNSIGNED) < ?', [self::TINGKAT_MA]);
        });
    }

    /**
     * Terjemahkan aturan jadi id santri AKTIF.
     *
     * @param array $aturan ['santri'=>[id], 'kelas'=>[id], 'jenjang'=>['smp'|'ma'], 'semua'=>bool]
     *
     * Aturan KOSONG mengembalikan himpunan kosong, bukan "semua". Itu
     * disengaja: undangan yang penerimanya lupa diisi lebih baik tidak
     * terkirim sama sekali daripada terkirim ke seluruh pesantren.
     */
    public static function idDariAturan(array $aturan): array
    {
        $aktif = Santri::where('is_aktif', true);

        if (!empty($aturan['semua'])) {
            return $aktif->pluck('id')->all();
        }

        $santriIds = array_values(array_filter($aturan['santri'] ?? []));
        $kelasIds  = array_values(array_filter($aturan['kelas'] ?? []));
        $jenjangs  = array_values(array_unique(array_filter($aturan['jenjang'] ?? [])));

        if (!$santriIds && !$kelasIds && !$jenjangs) {
            return [];
        }

        $id = $aktif->where(function ($w) use ($santriIds, $kelasIds, $jenjangs) {
            $w->whereRaw('1 = 0');   // mulai dari himpunan kosong, lalu tambah

            if ($santriIds) {
                $w->orWhereIn('santri.id', $santriIds);
            }
            if ($kelasIds) {
                $w->orWhereHas('kelas', fn ($k) => $k
                    ->whereIn('kelas.id', $kelasIds)
                    ->where('kelas_santri.is_aktif', true));
            }
            foreach ($jenjangs as $j) {
                if (!in_array($j, self::JENJANG, true)) continue;
                $w->orWhere(fn ($x) => self::syaratJenjang($x, $j));
            }
        })->pluck('id')->all();

        return array_values(array_unique($id));
    }

    /**
     * Apakah santri ini cocok dengan aturan? Arah KEBALIKAN dari
     * idDariAturan(), dan keduanya wajib sepakat.
     */
    public static function cocok(Santri $s, array $aturan): bool
    {
        if (!empty($aturan['semua'])) {
            return (bool) $s->is_aktif;
        }
        if (in_array($s->id, array_map('intval', $aturan['santri'] ?? []), true)) {
            return true;
        }
        if (array_intersect(self::kelasAktifIds($s), array_map('intval', $aturan['kelas'] ?? []))) {
            return true;
        }

        $j = self::jenjang($s);

        return $j !== null && in_array($j, $aturan['jenjang'] ?? [], true);
    }
}
