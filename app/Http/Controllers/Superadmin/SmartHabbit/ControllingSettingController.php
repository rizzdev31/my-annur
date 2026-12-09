<?php

namespace App\Http\Controllers\Superadmin\SmartHabbit;

use App\Http\Controllers\Controller;
use App\Models\ControllingPeriode;
use App\Models\ControllingKegiatan;
use App\Models\ControllingJadwal;
use App\Models\ControllingPetugas;
use App\Models\Kelas;
use App\Services\ControllingPesertaService;
use App\Services\SasaranSantriService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Setting Smart Controlling: periode (1 bulan), master kegiatan, jadwal per periode.
 * Jadwal inilah yang dipakai endpoint scan untuk menentukan Hadir/Telat/Alpha.
 */
class ControllingSettingController extends Controller
{
    /** Nama bulan Indonesia (index 1-12) — dipakai untuk nama periode & dropdown. */
    private const NAMA_BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function index(Request $request, ControllingPesertaService $peserta)
    {
        $periodeAktif = ControllingPeriode::aktif();
        $periodeId    = $request->periode_id ? (int) $request->periode_id : $periodeAktif?->id;

        return Inertia::render('Admin/SmartHabbit/Controlling/Index', [
            'periodeList'   => ControllingPeriode::orderByDesc('tahun')->orderByDesc('bulan')->get()
                ->map(fn($p) => [
                    'id' => $p->id, 'nama' => $p->nama, 'bulan' => $p->bulan, 'tahun' => $p->tahun,
                    'is_aktif' => $p->is_aktif, 'is_uji' => $p->is_uji,
                    'bulan_label' => (self::NAMA_BULAN[$p->bulan] ?? $p->bulan) . ' ' . $p->tahun,
                    'jumlah_jadwal' => ControllingJadwal::where('periode_id', $p->id)->count(),
                    // Dipakai sakelar "mulai sungguhan": admin harus tahu masih
                    // ada berapa baris latihan sebelum menutup masa uji.
                    'jumlah_uji'    => \App\Models\ControllingAbsensi::uji()->where('periode_id', $p->id)->count(),
                ]),
            'periodeAktif'  => $periodeAktif,
            'periodeId'     => $periodeId,
            'bulanOpsi'     => collect(self::NAMA_BULAN)->map(fn($nama, $v) => ['v' => $v, 'label' => $nama])->values(),
            // Peringatan pergantian bulan: apakah periode untuk bulan sistem sudah dibuat.
            'bulanIni'          => ['ada' => ControllingPeriode::adaBulanIni(), 'label' => self::NAMA_BULAN[(int) now()->format('n')] . ' ' . now()->format('Y')],
            // Jumlah peserta ditampilkan di sini, SEBELUM kegiatan dijadwalkan.
            // Lingkup yang salah paling murah ketahuan di layar ini: "Subuh Putri
            // · 168 santri" langsung terlihat keliru, sedangkan kalau baru
            // ketahuan dari form petugas, 88 ketukan sudah terbuang.
            'kegiatanList'  => ControllingKegiatan::orderBy('jenis')->orderBy('nama')->get()
                ->map(fn($k) => [
                    'id' => $k->id, 'nama' => $k->nama, 'jenis' => $k->jenis,
                    'lingkup' => $k->lingkup, 'tempat' => $k->tempat,
                    'sasaran' => $k->sasaran, 'sasaran_nilai' => $k->sasaran_nilai ?? [],
                    'keterangan' => $k->keterangan, 'is_aktif' => $k->is_aktif,
                    'ringkas'    => $peserta->ringkasSasaran($k),
                    'jumlah_peserta' => $peserta->jumlah($k),
                ]),
            // Hanya kelas yang keanggotaannya masih dipakai — kelas sekolah &
            // pesantren. Kelas tahfidz/tahsin disaring lewat sasaran 'program'.
            'kelasOpsi'     => Kelas::aktif()->reguler()->orderBy('nama')
                ->get(['id', 'nama', 'jenis', 'tingkat'])
                ->map(fn($k) => ['id' => $k->id, 'nama' => $k->nama, 'jenis' => $k->jenis]),
            'lingkupOpsi'   => [
                ['v' => 'putra', 'label' => 'Putra saja'],
                ['v' => 'putri', 'label' => 'Putri saja'],
                ['v' => 'semua', 'label' => 'Putra & Putri (gabungan)'],
            ],
            'sasaranOpsi'   => [
                ['v' => 'semua',   'label' => 'Semua dalam lingkup'],
                ['v' => 'jenjang', 'label' => 'Jenjang tertentu (SMP / SMA)'],
                ['v' => 'kelas',   'label' => 'Kelas tertentu'],
                ['v' => 'program', 'label' => 'Program Quran (tahsin / tahfidz)'],
            ],
            'jadwalList'    => $periodeId
                ? ControllingJadwal::with('kegiatan')
                    ->where('periode_id', $periodeId)
                    ->orderByRaw("FIELD(hari,'senin','selasa','rabu','kamis','jumat','sabtu','ahad')")
                    ->orderBy('jam_mulai')->get()
                    ->map(fn($j) => [
                        'id' => $j->id, 'kegiatan_id' => $j->kegiatan_id,
                        'kegiatan' => $j->kegiatan?->nama ?? '—', 'jenis' => $j->kegiatan?->jenis,
                        // Lingkup dibawa ke baris jadwal: dua kegiatan bernama mirip
                        // di asrama berbeda tidak boleh terlihat sama di layar.
                        'lingkup' => $j->kegiatan?->lingkup ?? 'semua',
                        'tempat'  => $j->kegiatan?->tempat,
                        'hari' => $j->hari, 'jam_mulai' => substr($j->jam_mulai, 0, 5),
                        'jam_selesai' => substr($j->jam_selesai, 0, 5),
                        'ambang_telat_menit' => $j->ambang_telat_menit, 'is_aktif' => $j->is_aktif,
                        'berlaku_dari'   => $j->berlaku_dari?->toDateString(),
                        'berlaku_sampai' => $j->berlaku_sampai?->toDateString(),
                    ])
                : [],
            'hariOpsi' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'ahad'],

            // Petugas absen = kunci perangkat per lingkup, bukan akun (K5).
            'petugasList' => ControllingPetugas::orderBy('lingkup')->orderBy('nama')->get()
                ->map(fn($p) => [
                    'id' => $p->id, 'nama' => $p->nama, 'lingkup' => $p->lingkup,
                    'is_aktif' => $p->is_aktif, 'keterangan' => $p->keterangan,
                    'terakhir_dipakai' => $p->terakhir_dipakai?->timezone(\App\Services\TimezoneHelper::TZ)
                        ->format('d/m/Y H:i'),
                ]),

            // Kunci HANYA pernah muncul sekali, lewat flash — begitu halaman
            // disegarkan ia hilang dan tidak ada cara membacanya lagi (yang
            // tersimpan hanya sha256-nya). Pola yang sama dengan kode
            // aktivasi akun wali.
            'kunciBaru' => session('kunci_baru'),
        ]);
    }

    // ── Periode ───────────────────────────────────────────────────────────
    public function periodeStore(Request $request)
    {
        $d = $request->validate([
            'bulan'      => 'required|integer|min:1|max:12',
            'tahun'      => 'required|integer|min:2024|max:2100',
            // Opsional: salin seluruh jadwal dari periode lain → kegiatan berjalan
            // di bulan ini juga (carry-over), lalu boleh ditambah/dikurangi (override).
            'salin_dari' => 'nullable|integer|exists:controlling_periode,id',
            // Periode KARANTINA PENGUJIAN: absensinya tidak terkirim ke wali/RamahAnak,
            // tidak terbaca laporan, dan bisa dibuang dengan `controlling:bersihkan-uji`.
            'is_uji'     => 'boolean',
        ]);

        // Cegah duplikat bulan+tahun (1 periode per bulan).
        if (ControllingPeriode::where('bulan', $d['bulan'])->where('tahun', $d['tahun'])->exists()) {
            return back()->withErrors(['bulan' => 'Periode untuk bulan tersebut sudah ada.']);
        }

        $nama = self::NAMA_BULAN[$d['bulan']] . ' ' . $d['tahun'];
        DB::transaction(function () use ($d, $nama) {
            $periode = ControllingPeriode::create([
                'nama' => $nama, 'bulan' => $d['bulan'], 'tahun' => $d['tahun'], 'is_aktif' => false,
                'is_uji' => (bool) ($d['is_uji'] ?? false),
            ]);
            if (!empty($d['salin_dari'])) {
                $this->salinJadwal((int) $d['salin_dari'], $periode->id);
            }
        });

        $extra = !empty($d['salin_dari']) ? ' (jadwal disalin dari periode lain)' : '';
        $extra .= !empty($d['is_uji']) ? ' — MODE UJI COBA: datanya tidak dikirim ke wali/RamahAnak dan bisa dibuang.' : '';
        return back()->with('success', "Periode {$nama} ditambahkan{$extra}.");
    }

    /** Buat periode bulan BERIKUTNYA dengan menyalin seluruh jadwal periode ini. */
    public function periodeDuplikat(ControllingPeriode $periode)
    {
        $bulan = $periode->bulan + 1;
        $tahun = $periode->tahun;
        if ($bulan > 12) { $bulan = 1; $tahun++; }

        if (ControllingPeriode::where('bulan', $bulan)->where('tahun', $tahun)->exists()) {
            return back()->withErrors(['bulan' => 'Periode bulan berikutnya sudah ada.']);
        }

        $nama = self::NAMA_BULAN[$bulan] . ' ' . $tahun;
        DB::transaction(function () use ($periode, $bulan, $tahun, $nama) {
            $baru = ControllingPeriode::create([
                'nama' => $nama, 'bulan' => $bulan, 'tahun' => $tahun, 'is_aktif' => false,
                // Sifat uji ikut tersalin. Tanpa ini, duplikat periode uji akan
                // jadi periode SUNGGUHAN tanpa ada yang menyadarinya — dan WA ke
                // wali mulai mengalir dari jadwal yang masih berisi latihan.
                'is_uji' => (bool) $periode->is_uji,
            ]);
            $this->salinJadwal($periode->id, $baru->id);
        });

        return back()->with('success', "Periode {$nama} dibuat dari salinan {$periode->nama}.");
    }

    /**
     * Salin semua baris jadwal dari satu periode ke periode lain.
     *
     * Masa berlaku (`berlaku_dari`/`berlaku_sampai`) DENGAN SENGAJA tidak
     * disalin. Rentang tanggal milik bulan lalu — mis. jadwal Ramadhan
     * 1–10 Des — bila ikut tersalin ke Januari akan membuat jadwalnya tidak
     * pernah berlaku, dan tidak ada yang tahu sampai sesi harian hilang.
     * Salinannya berlaku terus; pembatasannya diisi ulang bila memang perlu.
     */
    private function salinJadwal(int $fromId, int $toId): int
    {
        $rows = ControllingJadwal::where('periode_id', $fromId)->get();
        foreach ($rows as $r) {
            ControllingJadwal::create([
                'periode_id'         => $toId,
                'kegiatan_id'        => $r->kegiatan_id,
                'hari'               => $r->hari,
                'jam_mulai'          => $r->jam_mulai,
                'jam_selesai'        => $r->jam_selesai,
                'ambang_telat_menit' => $r->ambang_telat_menit,
                'berlaku_dari'       => null,
                'berlaku_sampai'     => null,
                'is_aktif'           => $r->is_aktif,
            ]);
        }
        return $rows->count();
    }

    public function periodeActivate(ControllingPeriode $periode)
    {
        DB::transaction(function () use ($periode) {
            ControllingPeriode::where('is_aktif', true)->update(['is_aktif' => false]);
            $periode->update(['is_aktif' => true]);
        });
        return back()->with('success', "Periode {$periode->nama} diaktifkan.");
    }

    /**
     * Hidup/matikan mode uji coba periode — inilah sakelar "mulai sungguhan" (T6).
     *
     * Yang berubah hanya baris BARU. Absensi & sesi yang sudah ada menyimpan
     * stempel `is_uji`-nya sendiri, jadi mematikan mode uji TIDAK membuat
     * latihan petugas bulan ini tiba-tiba terbaca wali sebagai kehadiran
     * anaknya — justru itu alasan stempelnya didenormalisasi sejak awal.
     * Data lamanya dibuang dengan `controlling:bersihkan-uji`.
     *
     * Dan satu hal yang TIDAK ikut menyala: pengiriman. WA wali & RamahAnak
     * tetap tertahan sampai K7 dilepas tersendiri.
     */
    public function periodeUji(ControllingPeriode $periode)
    {
        $periode->update(['is_uji' => !$periode->is_uji]);

        $sisaUji = \App\Models\ControllingAbsensi::uji()->where('periode_id', $periode->id)->count();
        $sisaSesi = \App\Models\ControllingSesi::uji()->where('periode_id', $periode->id)->count();

        $pesan = $periode->is_uji
            ? "Periode {$periode->nama} ditandai UJI COBA. Absensi baru tidak terbaca laporan & tidak dikirim ke mana pun."
            : "Periode {$periode->nama} kini SUNGGUHAN. Absensi baru terbaca laporan admin & PWA wali.";

        if (!$periode->is_uji && ($sisaUji || $sisaSesi)) {
            $pesan .= " Catatan: {$sisaUji} baris absensi & {$sisaSesi} sesi uji lama TETAP bertanda uji"
                . ' (tidak akan muncul di laporan). Buang dengan: php artisan controlling:bersihkan-uji --eksekusi';
        }
        if (!$periode->is_uji) {
            $pesan .= ' Pengiriman WA wali/RamahAnak TIDAK ikut menyala — masih tertahan.';
        }

        return back()->with('success', $pesan);
    }

    public function periodeDestroy(ControllingPeriode $periode)
    {
        $periode->delete(); // cascade jadwal & absensi
        return back()->with('success', 'Periode dihapus.');
    }

    // ── Kegiatan (master) ───────────────────────────────────────────────────

    /**
     * Validasi kegiatan + normalisasi sasaran.
     *
     * Dipakai store & update supaya aturan lingkup/sasaran tidak punya dua
     * salinan yang bisa berbeda — persisnya alasan yang sama kenapa roster
     * hanya boleh punya satu pintu.
     */
    private function validasiKegiatan(Request $request, bool $update = false): array
    {
        $aturan = [
            'nama'          => 'required|string|max:100',
            'jenis'         => 'required|in:harian,kajian',
            'lingkup'       => 'required|in:putra,putri,semua',
            'tempat'        => 'nullable|string|max:100',
            'sasaran'       => 'required|in:semua,jenjang,kelas,program',
            'sasaran_nilai' => 'nullable|array',
            'keterangan'    => 'nullable|string|max:255',
        ];
        if ($update) {
            $aturan['is_aktif'] = 'boolean';
        }
        $d = $request->validate($aturan);

        $nilai = array_values(array_filter(
            (array) ($d['sasaran_nilai'] ?? []),
            fn($v) => $v !== null && $v !== '' && $v !== []
        ));

        // Penyempit yang nilainya kosong berarti kegiatan TANPA PESERTA (lihat
        // ControllingPesertaService). Ditolak di sini, bukan dibiarkan terbit:
        // kalau lolos, kesalahannya baru ketahuan saat petugas membuka form
        // absen di masjid dan daftarnya kosong.
        if ($d['sasaran'] !== 'semua' && !$nilai) {
            throw ValidationException::withMessages([
                'sasaran_nilai' => 'Isi sasarannya dulu — sasaran kosong berarti kegiatan ini tidak punya peserta.',
            ]);
        }

        $sah = match ($d['sasaran']) {
            'jenjang' => !array_diff($nilai, SasaranSantriService::JENJANG),
            'program' => !array_diff($nilai, ['tahsin', 'tahfidz']),
            'kelas'   => Kelas::whereIn('id', array_map('intval', $nilai))->count() === count($nilai),
            default   => true,
        };
        if (!$sah) {
            throw ValidationException::withMessages(['sasaran_nilai' => 'Isi sasaran tidak dikenali.']);
        }

        $d['sasaran_nilai'] = $d['sasaran'] === 'semua'
            ? null
            : ($d['sasaran'] === 'kelas' ? array_map('intval', $nilai) : $nilai);

        return $d;
    }

    /** Pesan simpan yang menyebut jumlah peserta — lingkup salah ketahuan seketika. */
    private function pesanKegiatan(ControllingKegiatan $kegiatan, string $kata): string
    {
        $svc = app(ControllingPesertaService::class);
        $n   = $svc->jumlah($kegiatan);

        return "Kegiatan {$kegiatan->nama} {$kata} — {$svc->ringkasSasaran($kegiatan)}: {$n} santri peserta."
            . ($n === 0 ? ' PERIKSA LINGKUP/SASARANNYA: tidak ada santri yang menjadi pesertanya.' : '');
    }

    public function kegiatanStore(Request $request)
    {
        $kegiatan = ControllingKegiatan::create($this->validasiKegiatan($request) + ['is_aktif' => true]);

        return back()->with('success', $this->pesanKegiatan($kegiatan, 'ditambahkan'));
    }

    public function kegiatanUpdate(Request $request, ControllingKegiatan $kegiatan)
    {
        $kegiatan->update($this->validasiKegiatan($request, true));

        return back()->with('success', $this->pesanKegiatan($kegiatan->refresh(), 'diperbarui'));
    }

    public function kegiatanDestroy(ControllingKegiatan $kegiatan)
    {
        // Hapus kegiatan = hapus jadwal DAN absensinya (FK cascade). Untuk
        // kegiatan yang sudah punya kehadiran SUNGGUHAN itu bukan "hapus
        // master", itu menghapus riwayat santri tanpa jejak. Nonaktifkan saja.
        $riwayat = \App\Models\ControllingAbsensi::where('kegiatan_id', $kegiatan->id)
            ->where('is_uji', false)->count();
        if ($riwayat > 0) {
            return back()->withErrors(['nama' =>
                "Kegiatan {$kegiatan->nama} sudah punya {$riwayat} baris absensi sungguhan. " .
                'Nonaktifkan kegiatannya (ubah → tidak aktif) agar riwayat kehadiran santri tidak hilang.']);
        }

        $kegiatan->delete();

        return back()->with('success', 'Kegiatan dihapus.');
    }

    // ── Petugas absen (kunci perangkat) ───────────────────────────────────

    public function petugasStore(Request $request)
    {
        $d = $request->validate([
            'nama'       => 'required|string|max:100',
            'lingkup'    => 'required|in:putra,putri,semua',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $kunci = ControllingPetugas::kunciBaru();
        $petugas = ControllingPetugas::create($d + [
            'token_hash' => ControllingPetugas::hash($kunci),
            'is_aktif'   => true,
        ]);

        return back()
            ->with('kunci_baru', $this->bentukKunci($petugas, $kunci))
            ->with('success', "Petugas {$petugas->nama} ditambahkan. Kunci di bawah hanya tampil SEKALI.");
    }

    public function petugasUpdate(Request $request, ControllingPetugas $petugas)
    {
        $d = $request->validate([
            'nama'       => 'required|string|max:100',
            'lingkup'    => 'required|in:putra,putri,semua',
            'keterangan' => 'nullable|string|max:255',
            'is_aktif'   => 'boolean',
        ]);
        $petugas->update($d);

        return back()->with('success', "Petugas {$petugas->nama} diperbarui.");
    }

    /**
     * Terbitkan kunci baru — yang lama MATI seketika.
     *
     * Itu inti K5: HP hilang atau pengurus berganti tidak memerlukan deploy,
     * cukup satu tombol. Dan karena yang tersimpan hanya hashnya, kunci yang
     * hilang memang tidak bisa dibacakan lagi — hanya diganti.
     */
    public function petugasKunci(ControllingPetugas $petugas)
    {
        $kunci = ControllingPetugas::kunciBaru();
        $petugas->update(['token_hash' => ControllingPetugas::hash($kunci), 'is_aktif' => true]);

        return back()
            ->with('kunci_baru', $this->bentukKunci($petugas, $kunci))
            ->with('success', "Kunci {$petugas->nama} diganti. Kunci lama tidak berlaku lagi.");
    }

    public function petugasDestroy(ControllingPetugas $petugas)
    {
        // Sesi yang pernah dibuka petugas ini tetap ada (FK nullOnDelete);
        // jejak namanya sudah tersimpan sebagai teks di `dibuka_oleh`.
        $petugas->delete();

        return back()->with('success', 'Petugas dihapus. Kuncinya tidak berlaku lagi.');
    }

    private function bentukKunci(ControllingPetugas $petugas, string $kunci): array
    {
        return [
            'nama'    => $petugas->nama,
            'lingkup' => $petugas->labelLingkup(),
            'kunci'   => $kunci,
            'tautan'  => route('absen-kegiatan.papan') . '?kunci=' . $kunci,
        ];
    }

    // ── Jadwal (per periode) ──────────────────────────────────────────────
    public function jadwalStore(Request $request)
    {
        // 'hari' berupa ARRAY → 1 kegiatan bisa dijadwalkan ke banyak hari sekaligus
        // (mis. Senin-Ahad untuk kegiatan harian, atau cukup Senin untuk kajian mingguan).
        $d = $request->validate([
            'periode_id'         => 'required|exists:controlling_periode,id',
            'kegiatan_id'        => 'required|exists:controlling_kegiatan,id',
            'hari'               => 'required|array|min:1',
            'hari.*'             => 'in:senin,selasa,rabu,kamis,jumat,sabtu,ahad',
            'jam_mulai'          => 'required|date_format:H:i',
            'jam_selesai'        => 'required|date_format:H:i|after:jam_mulai',
            'ambang_telat_menit' => 'nullable|integer|min:0|max:120',
            // Masa berlaku (T4): dipakai saat jamnya bergeser untuk sebagian
            // bulan (Ramadhan, pekan ujian). Kosong = berlaku terus, dan itu
            // yang normal — bukan "tidak berlaku".
            'berlaku_dari'       => 'nullable|date',
            'berlaku_sampai'     => 'nullable|date|after_or_equal:berlaku_dari',
        ]);

        $dibuat = 0; $lewat = 0;
        foreach (array_unique($d['hari']) as $hari) {
            // Hindari duplikat: kegiatan + hari + jam_mulai yang sama pada periode ini.
            $ada = ControllingJadwal::where('periode_id', $d['periode_id'])
                ->where('kegiatan_id', $d['kegiatan_id'])->where('hari', $hari)
                ->where('jam_mulai', $d['jam_mulai'])->exists();
            if ($ada) { $lewat++; continue; }
            ControllingJadwal::create([
                'periode_id'         => $d['periode_id'],
                'kegiatan_id'        => $d['kegiatan_id'],
                'hari'               => $hari,
                'jam_mulai'          => $d['jam_mulai'],
                'jam_selesai'        => $d['jam_selesai'],
                'ambang_telat_menit' => $d['ambang_telat_menit'] ?? 0,
                'berlaku_dari'       => $d['berlaku_dari'] ?? null,
                'berlaku_sampai'     => $d['berlaku_sampai'] ?? null,
                'is_aktif'           => true,
            ]);
            $dibuat++;
        }
        $msg = "{$dibuat} jadwal ditambahkan" . ($lewat ? ", {$lewat} dilewati (sudah ada)" : '') . '.';
        return back()->with('success', $msg);
    }

    public function jadwalDestroy(ControllingJadwal $jadwal)
    {
        $jadwal->delete();
        return back()->with('success', 'Jadwal dihapus.');
    }

    // ── Kiosk Scan (web admin) ──────────────────────────────────────────────
    public function scanPage()
    {
        return Inertia::render('Admin/SmartHabbit/Controlling/Scan', [
            'periodeAktif' => ControllingPeriode::aktif()?->only(['id', 'nama']),
        ]);
    }

    // ── Kartu santri ber-barcode (NIP) ──────────────────────────────────────
    public function kartu(Request $request)
    {
        $q = trim((string) $request->q);
        return Inertia::render('Admin/SmartHabbit/Controlling/Kartu', [
            'santri' => \App\Models\Santri::where('is_aktif', true)
                ->when($q !== '', fn($x) => $x->where(fn($w) =>
                    $w->where('nama_lengkap', 'like', "%{$q}%")->orWhere('nip', 'like', "%{$q}%")))
                ->orderBy('nama_lengkap')->limit(500)
                ->get(['id', 'nip', 'nama_lengkap'])
                ->map(fn($s) => ['id' => $s->id, 'nip' => $s->nip, 'nama' => $s->nama_lengkap]),
            'filter' => ['q' => $q],
        ]);
    }

    /** SVG barcode Code128 untuk satu NIP (dipakai <img> di kartu). */
    public function barcode(string $nip)
    {
        $svg = app(\App\Services\BarcodeService::class)->code128Svg($nip);
        return response($svg, 200)->header('Content-Type', 'image/svg+xml');
    }

    /** JSON (dipanggil via fetch dari halaman kiosk). Admin terautentikasi → tanpa device token. */
    public function scanSubmit(Request $request)
    {
        $request->validate(['nip' => 'required|string|max:50', 'kegiatan_id' => 'nullable|integer']);
        try {
            $hasil = app(\App\Services\ControllingService::class)->scan(
                trim($request->nip),
                $request->kegiatan_id ? (int) $request->kegiatan_id : null,
                'kiosk:' . (auth()->user()->name ?? 'admin')
            );
        } catch (\DomainException $e) {
            $code = in_array($e->getCode(), [404, 422], true) ? $e->getCode() : 422;
            return response()->json(['success' => false, 'message' => $e->getMessage()], $code);
        }
        return response()->json(['success' => true, 'data' => $hasil]);
    }
}

