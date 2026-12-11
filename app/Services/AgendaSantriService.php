<?php

namespace App\Services;

use App\Models\Agenda;
use App\Models\AgendaPeserta;
use App\Models\IzinSantri;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gerbang tunggal Agenda Santri.
 *
 * ── Bentuk agenda ───────────────────────────────────────────────────────
 *   undangan     : wali datang, dipindai SEKALI.      (wisuda, rapat wali)
 *   penjengukan  : wali MENJEMPUT lalu MENGEMBALIKAN. Dipindai DUA kali.
 *                  Terlambat dihitung dari `batas_kembali`.
 *
 * ── Kenapa semuanya lewat sini ──────────────────────────────────────────
 * Pemindaian menyentuh empat hal sekaligus: status peserta, jam datang,
 * perhitungan telat, dan PENERBITAN IZIN pembelajaran. Kalau alurnya
 * tersebar di controller admin dan controller PWA guru, cukup satu di
 * antaranya lupa menerbitkan izin, dan santri yang jelas-jelas sedang
 * dijemput walinya tercatat alpa di roster — dengan segala akibatnya pada
 * laporan kehadiran.
 *
 * ── Izin otomatis ───────────────────────────────────────────────────────
 * Izin terbit saat santri BENAR-BENAR dijemput, bukan saat diundang: yang
 * walinya batal datang tidak boleh ikut mendapat izin. Izinnya ditandai
 * `sumber = 'agenda:<id>'` supaya layar Perizinan Santri jujur bahwa itu
 * lahir dari agenda, bukan diajukan wali.
 *
 * Jebakan yang sudah dibayar: `izin_santri.diajukan_oleh` dan
 * `disetujui_oleh` menunjuk tabel `tenaga_pendidik`, BUKAN `users`. Saat
 * yang memindai superadmin (yang tidak punya baris tenaga pendidik), kedua
 * kolom itu HARUS dibiarkan kosong — mengisinya dengan id user akan
 * menunjuk guru yang salah, atau melanggar kunci asing.
 */
class AgendaSantriService
{
    // ── Jenis agenda ─────────────────────────────────────────────────────
    public const UNDANGAN    = 'undangan';
    public const PENJENGUKAN = 'penjengukan';
    public const JENIS = [self::UNDANGAN, self::PENJENGUKAN];

    // ── Status agenda ────────────────────────────────────────────────────
    public const DRAF    = 'draf';
    public const TERBIT  = 'terbit';
    public const SELESAI = 'selesai';
    public const BATAL   = 'batal';
    public const STATUS = [self::DRAF, self::TERBIT, self::SELESAI, self::BATAL];

    // ── Status peserta ───────────────────────────────────────────────────
    public const DIUNDANG    = 'diundang';
    public const HADIR       = 'hadir';        // undangan: selesai
    public const DIJEMPUT    = 'dijemput';     // penjengukan: sedang di luar
    public const KEMBALI     = 'kembali';      // penjengukan: selesai
    public const TIDAK_HADIR = 'tidak_hadir';

    /** Awalan isi QR, supaya pemindai bisa membedakannya dari NISN. */
    public const AWALAN_QR = 'AGD:';

    // ═════════════════════════════════════════════════════════════════════
    // Sasaran & penerbitan
    // ═════════════════════════════════════════════════════════════════════

    /** Aturan sasaran agenda dalam bentuk yang dimengerti SasaranSantriService. */
    public static function aturan(Agenda $a): array
    {
        $b = $a->sasaran()->get();

        return [
            'semua'   => $b->contains('tipe', 'semua'),
            'santri'  => $b->where('tipe', 'santri')->pluck('santri_id')->filter()->all(),
            'kelas'   => $b->where('tipe', 'kelas')->pluck('kelas_id')->filter()->all(),
            'jenjang' => $b->where('tipe', 'jenjang')->pluck('jenjang')->filter()->unique()->all(),
        ];
    }

    /** Tulis ulang aturan sasaran. Selalu ganti seluruhnya, tidak menambal. */
    public static function simpanSasaran(Agenda $a, array $aturan): int
    {
        return DB::transaction(function () use ($a, $aturan) {
            $a->sasaran()->delete();
            $now = now();
            $baris = [];

            if (!empty($aturan['semua'])) {
                $baris[] = ['agenda_id' => $a->id, 'tipe' => 'semua', 'santri_id' => null,
                            'kelas_id' => null, 'jenjang' => null, 'created_at' => $now, 'updated_at' => $now];
            } else {
                foreach (array_unique(array_filter($aturan['santri'] ?? [])) as $id) {
                    $baris[] = ['agenda_id' => $a->id, 'tipe' => 'santri', 'santri_id' => (int) $id,
                                'kelas_id' => null, 'jenjang' => null, 'created_at' => $now, 'updated_at' => $now];
                }
                foreach (array_unique(array_filter($aturan['kelas'] ?? [])) as $id) {
                    $baris[] = ['agenda_id' => $a->id, 'tipe' => 'kelas', 'santri_id' => null,
                                'kelas_id' => (int) $id, 'jenjang' => null, 'created_at' => $now, 'updated_at' => $now];
                }
                foreach (array_unique(array_filter($aturan['jenjang'] ?? [])) as $j) {
                    if (!in_array($j, SasaranSantriService::JENJANG, true)) continue;
                    $baris[] = ['agenda_id' => $a->id, 'tipe' => 'jenjang', 'santri_id' => null,
                                'kelas_id' => null, 'jenjang' => $j, 'created_at' => $now, 'updated_at' => $now];
                }
            }

            if ($baris) DB::table('agenda_sasaran')->insert($baris);

            return count($baris);
        });
    }

    /** Berapa santri yang akan terundang bila agenda ini diterbitkan sekarang. */
    public static function pratinjauSasaran(Agenda $a): int
    {
        return count(SasaranSantriService::idDariAturan(self::aturan($a)));
    }

    /**
     * Terbitkan agenda: wujudkan sasaran jadi baris peserta bertoken, lalu
     * beri tahu wali.
     *
     * Idempoten. Menerbitkan ulang hanya MENAMBAH peserta baru (mis. setelah
     * sasarannya diperluas) dan tidak pernah menerbitkan token baru untuk
     * peserta lama — token lama sudah ada di layar HP wali, dan menggantinya
     * membuat QR yang sudah mereka simpan berhenti bekerja.
     *
     * @return array{peserta_baru:int, total_peserta:int, notifikasi:int}
     */
    public static function terbitkan(Agenda $a): array
    {
        if ($a->status === self::BATAL) {
            throw new \DomainException('Agenda yang sudah dibatalkan tidak bisa diterbitkan.');
        }

        $ids = SasaranSantriService::idDariAturan(self::aturan($a));
        if (!$ids) {
            throw new \DomainException('Belum ada sasaran yang dipilih — tidak ada wali yang bisa diundang.');
        }

        $sudah = $a->peserta()->pluck('santri_id')->all();
        $baru  = array_values(array_diff($ids, $sudah));

        DB::transaction(function () use ($a, $baru) {
            $now = now();
            foreach (array_chunk($baru, 200) as $bagian) {
                $rows = array_map(fn ($id) => [
                    'agenda_id'  => $a->id,
                    'santri_id'  => $id,
                    'token'      => self::buatToken(),
                    'status'     => self::DIUNDANG,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $bagian);
                DB::table('agenda_peserta')->insert($rows);
            }

            if (!$a->terbit()) {
                $a->update(['status' => self::TERBIT, 'terbit_pada' => $now]);
            }
        });

        return [
            'peserta_baru'  => count($baru),
            'total_peserta' => $a->peserta()->count(),
            'notifikasi'    => self::beriTahuWali($a, $baru),
        ];
    }

    /**
     * Token acak 24 karakter. Diulang bila bentrok — peluangnya hampir nol,
     * tapi kunci unik di DB yang memastikannya, bukan harapan.
     */
    private static function buatToken(): string
    {
        do {
            $t = Str::lower(Str::random(24));
        } while (AgendaPeserta::where('token', $t)->exists());

        return $t;
    }

    /** Isi QR yang ditampilkan di akun wali. */
    public static function isiQr(AgendaPeserta $p): string
    {
        return self::AWALAN_QR . $p->token;
    }

    private static function beriTahuWali(Agenda $a, array $santriIds): int
    {
        if (!$santriIds) return 0;

        $tgl = $a->tanggal?->locale('id')->isoFormat('dddd, D MMMM YYYY');
        $jam = $a->jam_mulai ? ' pukul ' . substr($a->jam_mulai, 0, 5) : '';
        $pesan = $a->penjengukan()
            ? "Penjengukan {$tgl}{$jam}. Tunjukkan QR di aplikasi saat menjemput dan saat mengembalikan ananda."
            : "{$tgl}{$jam}" . ($a->lokasi ? " di {$a->lokasi}" : '') . '. Tunjukkan QR di aplikasi saat hadir.';

        $n = 0;
        foreach ($santriIds as $id) {
            NotifikasiService::keSantri($id, $a->judul, $pesan, 'agenda', ['agenda_id' => $a->id]);
            $n++;
        }

        return $n;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Pemindaian
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Siapa boleh memindai agenda ini.
     *
     * Tiga pintu, disengaja berbeda sifatnya:
     *  - superadmin            : selalu boleh
     *  - admin berhak modul    : lewat RBAC 'agenda_santri'
     *  - guru yang DITUGASKAN  : hanya pada agenda tempat ia terdaftar
     */
    public static function bolehMemindai(Agenda $a, ?User $u): bool
    {
        if (!$u) return false;
        if ($u->isSuperAdmin()) return true;

        if ($u->bolehModul('agenda_santri')) {
            return true;
        }

        $tp = $u->tenagaPendidik;

        return $tp && $a->petugas()->where('tenaga_pendidik_id', $tp->id)->exists();
    }

    /**
     * Catat satu pemindaian.
     *
     * Menerima isi QR agenda (AGD:token) maupun NISN santri. NISN diterima
     * sebagai jaring pengaman untuk wali yang HP-nya mati atau belum memuat
     * agendanya — petugas tetap bisa mencatat, dan kejadiannya tetap
     * terikat ke agenda yang sedang dipindai, jadi tidak ada ambiguitas.
     *
     * @return array{ok:bool, pesan:string, kode:string, peserta:?AgendaPeserta}
     */
    public static function pindai(Agenda $a, string $kode, ?User $oleh = null, array $tambahan = []): array
    {
        $kode = trim($kode);
        if ($kode === '') {
            return self::hasil(false, 'Kode kosong.', 'KOSONG');
        }
        if (!$a->terbit()) {
            return self::hasil(false, 'Agenda ini belum terbit atau sudah ditutup.', 'AGENDA_TUTUP');
        }

        $peserta = self::cariPeserta($a, $kode);
        if (!$peserta) {
            return self::hasil(false, 'Peserta tidak ditemukan pada agenda ini.', 'TIDAK_TERDAFTAR');
        }

        if ($peserta->status === self::TIDAK_HADIR) {
            // Agenda sempat ditutup lalu dibuka lagi — perlakukan sebagai
            // belum dipindai daripada menolak orang yang berdiri di depan meja.
            $peserta->status = self::DIUNDANG;
        }

        return $a->penjengukan()
            ? self::pindaiPenjengukan($a, $peserta, $oleh, $tambahan)
            : self::pindaiUndangan($a, $peserta, $oleh, $tambahan);
    }

    private static function cariPeserta(Agenda $a, string $kode): ?AgendaPeserta
    {
        if (Str::startsWith($kode, self::AWALAN_QR)) {
            $kode = substr($kode, strlen(self::AWALAN_QR));
        }

        $p = $a->peserta()->with('santri:id,nama_lengkap,nip')->where('token', $kode)->first();
        if ($p) return $p;

        // Bukan token → coba sebagai NISN (kolom `nip` di tabel santri).
        $santri = Santri::where('nip', $kode)->first();

        return $santri
            ? $a->peserta()->with('santri:id,nama_lengkap,nip')->where('santri_id', $santri->id)->first()
            : null;
    }

    private static function pindaiUndangan(Agenda $a, AgendaPeserta $p, ?User $oleh, array $tambahan): array
    {
        if ($p->status === self::HADIR) {
            return self::hasil(false, 'Sudah tercatat hadir pada ' . $p->waktu_hadir?->format('H:i') . '.',
                'SUDAH_HADIR', $p);
        }

        $p->update([
            'status'         => self::HADIR,
            'waktu_hadir'    => TimezoneHelper::now(),
            'dipindai_oleh'  => $oleh?->id,
            'penjemput_nama' => $tambahan['penjemput_nama'] ?? $p->penjemput_nama,
            'catatan'        => $tambahan['catatan'] ?? $p->catatan,
        ]);

        return self::hasil(true, 'Kehadiran tercatat.', 'HADIR', $p->fresh('santri'));
    }

    private static function pindaiPenjengukan(Agenda $a, AgendaPeserta $p, ?User $oleh, array $tambahan): array
    {
        $now = TimezoneHelper::now();

        // ── Pemindaian pertama: menjemput ────────────────────────────────
        if ($p->status === self::DIUNDANG) {
            $izin = self::terbitkanIzin($a, $p, $oleh);

            $p->update([
                'status'             => $a->wajib_kembali ? self::DIJEMPUT : self::KEMBALI,
                'waktu_jemput'       => $now,
                'waktu_kembali'      => $a->wajib_kembali ? null : $now,
                'dipindai_oleh'      => $oleh?->id,
                'izin_santri_id'     => $izin?->id,
                'penjemput_nama'     => $tambahan['penjemput_nama'] ?? null,
                'penjemput_hubungan' => $tambahan['penjemput_hubungan'] ?? null,
                'catatan'            => $tambahan['catatan'] ?? null,
            ]);

            $pesan = $a->wajib_kembali
                ? 'Santri dijemput pukul ' . $now->format('H:i')
                    . ($a->batas_kembali ? '. Harap dikembalikan sebelum ' . substr($a->batas_kembali, 0, 5) . '.' : '.')
                : 'Santri dijemput pukul ' . $now->format('H:i') . '.';

            return self::hasil(true, $pesan, 'DIJEMPUT', $p->fresh('santri'));
        }

        // ── Pemindaian kedua: mengembalikan ──────────────────────────────
        if ($p->status === self::DIJEMPUT) {
            $telat = self::hitungTelat($a, $now);

            $p->update([
                'status'          => self::KEMBALI,
                'waktu_kembali'   => $now,
                'terlambat_menit' => $telat,
                'dipindai_oleh'   => $oleh?->id,
                'catatan'         => $tambahan['catatan'] ?? $p->catatan,
            ]);

            $pesan = 'Santri kembali pukul ' . $now->format('H:i') . '.';
            if ($telat > 0) {
                $pesan .= ' TERLAMBAT ' . self::sebutDurasi($telat) . ' dari batas '
                        . substr($a->batas_kembali, 0, 5) . '.';
            }

            return self::hasil(true, $pesan, $telat > 0 ? 'KEMBALI_TELAT' : 'KEMBALI', $p->fresh('santri'));
        }

        return self::hasil(false, 'Sudah selesai — santri tercatat kembali pukul '
            . $p->waktu_kembali?->format('H:i') . '.', 'SUDAH_SELESAI', $p);
    }

    /**
     * Menit keterlambatan pengembalian.
     *
     * Dihitung DI PHP, bukan di MySQL: `NOW()` di basis data ini berjalan
     * pada UTC sementara cap waktu aplikasi memakai WIB, dan selisih tujuh
     * jam pada perhitungan telat bukan kesalahan yang mudah terlihat —
     * semua orang akan tampak terlambat tujuh jam, atau tidak pernah telat.
     */
    public static function hitungTelat(Agenda $a, \Carbon\Carbon $waktuKembali): int
    {
        if (!$a->batas_kembali) return 0;

        $batas = $a->tanggal->copy()
            ->setTimeFromTimeString(substr($a->batas_kembali, 0, 8));

        return $waktuKembali->greaterThan($batas)
            ? (int) $batas->diffInMinutes($waktuKembali)
            : 0;
    }

    public static function sebutDurasi(int $menit): string
    {
        if ($menit < 60) return $menit . ' menit';
        $j = intdiv($menit, 60);
        $m = $menit % 60;

        return $m ? "{$j} jam {$m} menit" : "{$j} jam";
    }

    private static function hasil(bool $ok, string $pesan, string $kode, ?AgendaPeserta $p = null): array
    {
        return ['ok' => $ok, 'pesan' => $pesan, 'kode' => $kode, 'peserta' => $p];
    }

    // ═════════════════════════════════════════════════════════════════════
    // Izin pembelajaran otomatis
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Terbitkan izin pembelajaran untuk santri yang baru dijemput.
     *
     * Hanya untuk penjengukan, dan hanya sekali per santri per tanggal:
     * roster membaca izin berdasarkan rentang tanggal, jadi izin ganda tidak
     * menambah apa pun selain kebingungan di layar Perizinan.
     *
     * Keterbatasan yang diketahui: izinnya BERLAKU SEHARI PENUH. Santri yang
     * dijemput pukul 08.00 juga tercatat izin pada halaqah subuh hari itu.
     * Izin berbasis jam sudah ada rancangannya di proyek ini
     * (docs/PRD-Izin-Sementara.md) tapi jenisnya masih dinonaktifkan;
     * begitu aktif, tempat ini yang pertama harus menyesuaikan.
     */
    private static function terbitkanIzin(Agenda $a, AgendaPeserta $p, ?User $oleh): ?IzinSantri
    {
        if (!$a->penjengukan()) return null;

        $tanggal = $a->tanggal->toDateString();

        $ada = IzinSantri::where('santri_id', $p->santri_id)
            ->whereIn('status', ['disetujui', 'selesai'])
            ->whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->first();
        if ($ada) return $ada;

        // diajukan_oleh & disetujui_oleh menunjuk `tenaga_pendidik`, BUKAN
        // `users`. Superadmin tidak punya barisnya → dibiarkan kosong.
        $tpId = $oleh?->tenagaPendidik?->id;

        // Penjengukan adalah agenda pesantren, bukan permintaan wali:
        // diberi jenisnya sendiri supaya laporan menyebut namanya dengan
        // benar, dan ditandai di luar kuota supaya tidak memakan hak
        // pulang santri.
        $jenisId = \App\Models\JenisIzinSantri::where('kode', 'PENJENGUKAN')->value('id');

        return IzinSantri::create([
            'santri_id'       => $p->santri_id,
            'jenis'           => 'non_syari',
            'jenis_izin_santri_id' => $jenisId,
            'di_luar_kuota'   => true,
            'alasan'          => 'Penjengukan: ' . $a->judul,
            'tanggal_mulai'   => $tanggal,
            'tanggal_selesai' => $tanggal,
            'status'          => 'disetujui',
            'pengaju_tipe'    => 'guru',
            'diajukan_oleh'   => $tpId,
            'disetujui_oleh'  => $tpId,
            'catatan_petugas' => 'Terbit otomatis saat santri dijemput wali.',
            'diputuskan_pada' => TimezoneHelper::now(),
            'sumber'          => 'agenda:' . $a->id,
        ]);
    }

    // ═════════════════════════════════════════════════════════════════════
    // Penutupan & rekap
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Tutup agenda: yang belum dipindai ditandai tidak hadir.
     *
     * Peserta penjengukan yang sudah dijemput tetapi BELUM dikembalikan
     * sengaja TIDAK ditandai tidak hadir — ia jelas-jelas datang. Baris
     * seperti itu dibiarkan berstatus 'dijemput' supaya tetap terlihat
     * sebagai santri yang belum kembali, bukan dihapus dari perhatian.
     */
    public static function tutup(Agenda $a): array
    {
        $belum = $a->peserta()->where('status', self::DIUNDANG)->update([
            'status' => self::TIDAK_HADIR, 'updated_at' => now(),
        ]);

        $a->update(['status' => self::SELESAI, 'ditutup_pada' => now()]);

        return [
            'ditandai_tidak_hadir' => $belum,
            'belum_kembali'        => $a->peserta()->where('status', self::DIJEMPUT)->count(),
        ];
    }

    /** Buka kembali agenda yang sempat ditutup. */
    public static function bukaLagi(Agenda $a): void
    {
        $a->peserta()->where('status', self::TIDAK_HADIR)->update(['status' => self::DIUNDANG]);
        $a->update(['status' => self::TERBIT, 'ditutup_pada' => null]);
    }

    public static function rekap(Agenda $a): array
    {
        $p = $a->peserta();
        $total = (clone $p)->count();
        $hitung = fn (string $s) => (clone $p)->where('status', $s)->count();

        $datang = $hitung(self::HADIR) + $hitung(self::DIJEMPUT) + $hitung(self::KEMBALI);

        return [
            'total'        => $total,
            'datang'       => $datang,
            'belum'        => $hitung(self::DIUNDANG),
            'tidak_hadir'  => $hitung(self::TIDAK_HADIR),
            'dijemput'     => $hitung(self::DIJEMPUT),
            'kembali'      => $hitung(self::KEMBALI),
            'terlambat'    => (clone $p)->where('terlambat_menit', '>', 0)->count(),
            'persen'       => $total > 0 ? round($datang / $total * 100) : null,
        ];
    }
}
