<?php

namespace App\Services;

use App\Models\Pengumuman;
use App\Models\PengumumanDibaca;
use App\Models\PengumumanPenerima;
use App\Models\Santri;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gerbang tunggal "siapa boleh melihat pengumuman mana".
 *
 * Satu aturan dipakai dua arah, dan itu disengaja:
 *   maju   : santri → pengumuman apa saja yang ia lihat        (saringSantri)
 *   mundur : pengumuman → santri siapa saja yang disasar       (idSantriSasaran)
 *
 * Keduanya WAJIB sepakat. Kalau terpisah, yang terjadi adalah pengumuman
 * terkirim notifikasinya ke 30 wali tetapi hanya terbaca oleh 12, atau
 * sebaliknya — dan tidak ada yang tahu sampai ada yang mengeluh.
 *
 * ── Jebakan yang sudah dibayar di sini ──────────────────────────────────
 * 1. `kelas.tingkat` bertipe VARCHAR berisi "7".."12". Membandingkannya
 *    apa adanya memakai aturan TEKS: '7' > '10' bernilai benar, sehingga
 *    seluruh santri SMP akan terbaca MA. Semua perbandingan jenjang di sini
 *    mengecor ke angka lebih dulu.
 *
 * 2. `kelas_santri` menyimpan RIWAYAT. Santri yang pindah kelas tetap punya
 *    baris lama. Tanpa `is_aktif = true` ia akan menerima pengumuman kelas
 *    lamanya juga — persis bug yang dulu membuat absensi ganda dan WA wali
 *    terkirim dua kali.
 */
class PengumumanSantriService
{
    /** Siapa yang boleh melihat sebuah pengumuman. */
    public const UMUM   = 'umum';    // semua pembaca (perilaku lama)
    public const GURU   = 'guru';    // hanya aplikasi/PWA guru
    public const SANTRI = 'santri';  // semua santri
    public const KHUSUS = 'khusus';  // hanya penerima terdaftar

    public const SEMUA_SASARAN = [self::UMUM, self::GURU, self::SANTRI, self::KHUSUS];

    /** Sasaran yang isinya memang untuk santri/wali. */
    public const UNTUK_SANTRI = [self::UMUM, self::SANTRI, self::KHUSUS];

    /** Sasaran yang isinya memang untuk guru. */
    public const UNTUK_GURU = [self::UMUM, self::GURU];

    public const TIPE_PENERIMA = ['santri', 'kelas', 'jenjang'];
    public const JENJANG = ['smp', 'ma'];

    /** Batas tingkat kelas sekolah: >= ini berarti MA/SMA. */
    /** Dirujuk, bukan disalin — satu angka, satu sumber. */
    public const TINGKAT_MA = SasaranSantriService::TINGKAT_MA;

    // ── Identitas santri yang dipakai mencocokkan ────────────────────────

    /**
     * Identitas pencocokan didelegasikan ke SasaranSantriService supaya
     * aturan jenjang & riwayat kelas hanya hidup di SATU tempat — fitur
     * Agenda Santri memakai penerjemah yang sama persis.
     */
    public static function kelasAktifIds(Santri $s): array
    {
        return SasaranSantriService::kelasAktifIds($s);
    }

    public static function jenjang(Santri $s): ?string
    {
        return SasaranSantriService::jenjang($s);
    }

    // ── Arah maju: santri → pengumuman ───────────────────────────────────

    /**
     * Saring query pengumuman agar hanya menyisakan yang boleh dilihat santri ini.
     *
     * Dipakai juga oleh pintu lain (mis. tanda baca) supaya tidak ada jalan
     * memaksa membaca pengumuman yang bukan haknya hanya dengan menebak id.
     */
    public static function saringSantri(Builder $q, Santri $s): Builder
    {
        $kelasIds = self::kelasAktifIds($s);
        $jenjang  = self::jenjang($s);

        return $q->whereIn('sasaran', self::UNTUK_SANTRI)
            ->where(function ($w) use ($s, $kelasIds, $jenjang) {
                $w->whereIn('sasaran', [self::UMUM, self::SANTRI])
                  ->orWhere(fn ($k) => $k
                      ->where('sasaran', self::KHUSUS)
                      ->whereHas('penerima', fn ($p) => $p
                          ->where(function ($c) use ($s, $kelasIds, $jenjang) {
                              $c->where(fn ($x) => $x->where('tipe', 'santri')->where('santri_id', $s->id));

                              if ($kelasIds) {
                                  $c->orWhere(fn ($x) => $x->where('tipe', 'kelas')->whereIn('kelas_id', $kelasIds));
                              }
                              if ($jenjang) {
                                  $c->orWhere(fn ($x) => $x->where('tipe', 'jenjang')->where('jenjang', $jenjang));
                              }
                          })));
            });
    }

    /** Pengumuman aktif yang terlihat oleh santri ini, sudah terurut. */
    public static function untukSantri(Santri $s): Collection
    {
        return self::saringSantri(Pengumuman::query()->aktif(), $s)
            ->terurut()
            ->get()
            ->filter(fn ($p) => $p->bisaDitampilkan())
            ->values();
    }

    public static function bolehDilihat(Pengumuman $p, Santri $s): bool
    {
        return self::saringSantri(Pengumuman::query()->whereKey($p->id), $s)->exists();
    }

    // ── Arah mundur: pengumuman → santri ─────────────────────────────────

    /**
     * Id santri AKTIF yang disasar pengumuman ini.
     *
     * Dipakai untuk mengirim notifikasi dan menghitung tanda baca, jadi
     * aturannya harus sama persis dengan saringSantri() di atas.
     */
    public static function idSantriSasaran(Pengumuman $p): array
    {
        if (in_array($p->sasaran, [self::UMUM, self::SANTRI], true)) {
            return SasaranSantriService::idDariAturan(['semua' => true]);
        }
        if ($p->sasaran !== self::KHUSUS) {
            return [];   // sasaran 'guru' tidak punya santri
        }

        $baris = $p->penerima()->get();

        // Khusus tanpa penerima = tidak untuk siapa-siapa; idDariAturan()
        // sudah memegang aturan itu, jadi tidak diputuskan dua kali di sini.
        return SasaranSantriService::idDariAturan([
            'santri'  => $baris->where('tipe', 'santri')->pluck('santri_id')->filter()->all(),
            'kelas'   => $baris->where('tipe', 'kelas')->pluck('kelas_id')->filter()->all(),
            'jenjang' => $baris->where('tipe', 'jenjang')->pluck('jenjang')->filter()->unique()->all(),
        ]);
    }

    // ── Penerima ─────────────────────────────────────────────────────────

    /**
     * Tulis ulang daftar penerima. Selalu ganti seluruhnya, tidak menambal:
     * mencabut satu penerima harus sama mudahnya dengan menambah.
     *
     * $penerima = ['santri' => [id...], 'kelas' => [id...], 'jenjang' => ['smp'|'ma']]
     */
    public static function simpanPenerima(Pengumuman $p, array $penerima): int
    {
        return DB::transaction(function () use ($p, $penerima) {
            $p->penerima()->delete();

            $baris = [];
            $now = now();

            foreach (array_unique(array_filter($penerima['santri'] ?? [])) as $id) {
                $baris[] = ['pengumuman_id' => $p->id, 'tipe' => 'santri', 'santri_id' => (int) $id,
                            'kelas_id' => null, 'jenjang' => null, 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_unique(array_filter($penerima['kelas'] ?? [])) as $id) {
                $baris[] = ['pengumuman_id' => $p->id, 'tipe' => 'kelas', 'santri_id' => null,
                            'kelas_id' => (int) $id, 'jenjang' => null, 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_unique(array_filter($penerima['jenjang'] ?? [])) as $j) {
                if (!in_array($j, self::JENJANG, true)) continue;
                $baris[] = ['pengumuman_id' => $p->id, 'tipe' => 'jenjang', 'santri_id' => null,
                            'kelas_id' => null, 'jenjang' => $j, 'created_at' => $now, 'updated_at' => $now];
            }

            if ($baris) {
                PengumumanPenerima::insert($baris);
            }

            return count($baris);
        });
    }

    // ── Tanda baca ───────────────────────────────────────────────────────

    /**
     * Catat bahwa wali sudah membuka pengumuman ini.
     *
     * updateOrCreate, bukan create: pintunya dipanggil tiap halaman dibuka dan
     * bisa datang dari beberapa tab sekaligus. Waktu baca PERTAMA yang
     * dipertahankan — itu yang menjawab "kapan informasinya sampai".
     */
    public static function tandaiDibaca(Pengumuman $p, Santri $s): PengumumanDibaca
    {
        return PengumumanDibaca::firstOrCreate(
            ['pengumuman_id' => $p->id, 'santri_id' => $s->id],
            ['dibaca_pada' => now()],
        );
    }

    /** Ringkasan keterbacaan untuk layar admin. */
    public static function statistik(Pengumuman $p): array
    {
        $sasaran = self::idSantriSasaran($p);
        $total = count($sasaran);

        $dibaca = $total === 0 ? 0 : PengumumanDibaca::where('pengumuman_id', $p->id)
            ->whereIn('santri_id', $sasaran)->count();

        return [
            'total'   => $total,
            'dibaca'  => $dibaca,
            'belum'   => max(0, $total - $dibaca),
            'persen'  => $total > 0 ? round($dibaca / $total * 100) : null,
        ];
    }
}
