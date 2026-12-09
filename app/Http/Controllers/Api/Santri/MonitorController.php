<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Models\AbsensiMengajar;
use App\Models\AbsensiSantri;
use App\Models\ControllingAbsensi;
use App\Models\IzinSantri;
use App\Models\SetoranTahfidz;
use App\Models\SmartHealthLaporan;
use App\Models\TahsinPenilaianRiwayat;
use App\Models\TugasTasmi;
use App\Models\TugasTasnif;
use App\Services\TahfidzService;
use App\Services\PengumumanSantriService;
use App\Services\SertifikatQuranService;
use App\Services\TahsinService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Portal Santri — MONITORING READ-ONLY. Semua query di-scope ke santri token.
 */
class MonitorController extends Controller
{
    private function periode(Request $request): array
    {
        $now = $request->filled('bulan') ? Carbon::parse($request->bulan . '-01') : Carbon::now();
        return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), $now->locale('id')->isoFormat('MMMM YYYY')];
    }

    /** GET /api/santri/beranda — profil + statistik detail (chart/tabel). */
    public function beranda(Request $request): JsonResponse
    {
        $s = $request->user();
        [$dari, $sampai, $label] = $this->periode($request);

        // KBM bulan ini (breakdown)
        $kbm = AbsensiSantri::where('santri_id', $s->id)
            ->whereHas('absensiMengajar', fn($q) => $q->whereBetween('tanggal', [$dari, $sampai]))
            ->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $kbmTotal = (int) $kbm->sum();
        $kbmHadir = (int) ($kbm['hadir'] ?? 0);

        // Smart Controlling bulan ini (breakdown). Dua penyaring yang wajib:
        //   • `bukanUji()` — hasil latihan petugas tidak boleh terbaca wali
        //     sebagai kehadiran anaknya;
        //   • `dinilai()`  — peserta yang petugasnya belum sentuh ('belum')
        //     bukan kehadiran DAN bukan ketidakhadiran. Bila ia ikut jadi
        //     penyebut, kelalaian pengurus mengabsen akan terbaca wali sebagai
        //     persentase kehadiran anaknya yang jatuh.
        $ctrl = ControllingAbsensi::bukanUji()->dinilai()
            ->where('santri_id', $s->id)->whereBetween('tanggal', [$dari, $sampai])
            ->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $ctrlTotal = (int) $ctrl->sum();

        // Tren kehadiran KBM 6 bulan terakhir
        $mulai6 = now()->copy()->subMonths(5)->startOfMonth();
        $trenRaw = AbsensiSantri::where('absensi_santri.santri_id', $s->id)
            ->join('absensi_mengajar', 'absensi_mengajar.id', '=', 'absensi_santri.absensi_mengajar_id')
            ->where('absensi_mengajar.tanggal', '>=', $mulai6->toDateString())
            ->selectRaw("DATE_FORMAT(absensi_mengajar.tanggal,'%Y-%m') ym,
                SUM(absensi_santri.status='hadir') hadir,
                SUM(absensi_santri.status='telat') telat,
                SUM(absensi_santri.status='alpha') alpha,
                COUNT(*) total")
            ->groupBy('ym')->get()->keyBy('ym');
        $tren = collect(range(0, 5))->map(function ($i) use ($mulai6, $trenRaw) {
            $m = $mulai6->copy()->addMonths($i);
            $r = $trenRaw->get($m->format('Y-m'));
            $tot = (int) ($r->total ?? 0);
            return [
                'bulan' => $m->locale('id')->isoFormat('MMM'),
                'hadir' => (int) ($r->hadir ?? 0), 'telat' => (int) ($r->telat ?? 0), 'alpha' => (int) ($r->alpha ?? 0),
                'total' => $tot, 'persen' => $tot ? round(((int) ($r->hadir ?? 0)) / $tot * 100) : 0,
            ];
        })->values();

        // Tahfidz + Tahsin
        $stat = (new TahfidzService())->statusSantri($s->id);
        $tasmiLulus = TugasTasmi::where('santri_id', $s->id)->where('status', 'selesai')->where('lulus', true)->count();
        $level = (int) ($s->tahsin_level ?? 1);
        $materiTotal = \App\Models\SettingTahsinMateri::where('is_aktif', true)->where('level', $level)->count();
        $materiLulus = \App\Models\TahsinPenilaian::where('santri_id', $s->id)->where('level', $level)->where('lulus', true)->count();
        $tasnifLulus = TugasTasnif::where('santri_id', $s->id)->where('status', 'selesai')->where('lulus', true)->count();

        // Counter modul lain
        $izinTotal = IzinSantri::where('santri_id', $s->id)->count();
        $izinDisetujui = IzinSantri::where('santri_id', $s->id)->where('status', 'disetujui')->count();
        $kesehatanAktif = SmartHealthLaporan::where('santri_id', $s->id)->whereIn('status', ['menunggu', 'dalam_pengecekan'])->count();

        // Bentuk profil disusun AuthController::profil() — satu sumber untuk
        // /auth/me dan /beranda, supaya tidak ada halaman yang kebagian ruas
        // berbeda tergantung endpoint mana yang kebetulan dipanggil duluan.
        $profil = AuthController::profil($s);

        // Masa berlaku kartu = akhir tahun ajaran aktif. Kalau tidak ada tahun
        // ajaran aktif, nilainya null dan ruas itu tidak digambar — lebih baik
        // kosong daripada tanggal karangan di atas kartu identitas.
        $ta = \App\Models\TahunAjaran::where('is_aktif', true)->first();

        $berita = \App\Models\Pengumuman::aktif()->terurut()->get()
            ->filter(fn ($x) => $x->bisaDitampilkan())
            ->take(6)
            ->map(fn ($p) => [
                'id'     => $p->id,
                'judul'  => $p->judul,
                'isi'    => $p->isi,
                'gambar' => $p->gambar ? url('storage/' . $p->gambar) : null,
                'link'   => $p->link_url,
                'tanggal' => $p->updated_at?->locale('id')->isoFormat('D MMMM YYYY'),
            ])->values();

        return response()->json(['success' => true, 'data' => [
            'santri' => $profil,
            'berlaku_sampai' => $ta?->tanggal_selesai
                ? Carbon::parse($ta->tanggal_selesai)->format('m/y') : null,
            'berita' => $berita,
            'bulan' => $label,
            'kbm' => [
                'hadir' => $kbmHadir, 'telat' => (int) ($kbm['telat'] ?? 0),
                'izin' => (int) ($kbm['izin'] ?? 0), 'sakit' => (int) ($kbm['sakit'] ?? 0),
                'alpha' => (int) ($kbm['alpha'] ?? 0),
                'total' => $kbmTotal, 'persen_hadir' => $kbmTotal ? round($kbmHadir / $kbmTotal * 100) : 0,
            ],
            'controlling' => [
                'hadir' => (int) ($ctrl['hadir'] ?? 0), 'telat' => (int) ($ctrl['telat'] ?? 0), 'alpha' => (int) ($ctrl['alpha'] ?? 0),
                'total' => $ctrlTotal, 'persen_hadir' => $ctrlTotal ? round(((int) ($ctrl['hadir'] ?? 0)) / $ctrlTotal * 100) : 0,
            ],
            'tren' => $tren,
            'tahfidz' => [
                'persen' => $stat['persen'] ?? 0, 'juz_selesai' => $stat['juz_selesai_total'] ?? 0,
                'total_ayat' => $stat['total_ayat'] ?? 0, 'tasmi_lulus' => $tasmiLulus,
            ],
            'tahsin' => [
                'level' => $level, 'label' => TahsinService::levelLabel($level),
                'materi_lulus' => $materiLulus, 'materi_total' => $materiTotal,
                'persen' => $materiTotal ? round($materiLulus / $materiTotal * 100) : 0, 'tasnif_lulus' => $tasnifLulus,
            ],
            // Prestasi SUNGGUHAN. Sebelum ini beranda memberi judul
            // "Prestasi Santri" pada Juz/Tasmi'/Level Tahsin — kemajuan
            // Qur'an, bukan penghargaan — sehingga angkanya tidak pernah
            // bisa cocok dengan prestasi yang benar-benar diraih.
            'prestasi' => \App\Services\PrestasiService::rekapSantri($s->id),
            'lainnya' => ['izin_total' => $izinTotal, 'izin_disetujui' => $izinDisetujui, 'kesehatan_aktif' => $kesehatanAktif],
        ]]);
    }

    /** GET /api/santri/absensi — rekap KBM per bulan. */
    public function absensi(Request $request): JsonResponse
    {
        $s = $request->user();
        [$dari, $sampai, $label] = $this->periode($request);

        $sumber = AbsensiSantri::where('santri_id', $s->id)
            ->whereHas('absensiMengajar', fn($q) => $q->whereBetween('tanggal', [$dari, $sampai]))
            ->with(['absensiMengajar.jadwalMengajar.mataPelajaran', 'absensiMengajar.tenagaPendidik.user:id,name'])
            ->get();

        $rows = $sumber
            ->sortByDesc(fn($a) => optional($a->absensiMengajar)->tanggal)
            ->map(function ($a) {
                $j = $a->absensiMengajar?->jadwalMengajar;
                $mulai = $j?->jam_mulai ? substr((string) $j->jam_mulai, 0, 5) : null;
                $selesai = $j?->jam_selesai ? substr((string) $j->jam_selesai, 0, 5) : null;

                // Satu hari santri An-Nur punya TIGA blok yang berbeda sifat,
                // dan ketiganya masuk ke endpoint ini (diukur Desember 2026:
                // 4.962 baris — 1.496 Qur'an, 3.000 sekolah, 466 pesantren).
                // Pembedanya mata_pelajaran.tipe, BUKAN jadwal.sifat: sesi
                // Tahfidz & Tahsin pukul 05.00/18.00 tercatat sifat 'reguler'
                // sama seperti pelajaran sekolah.
                $tipe = $j?->mataPelajaran?->tipe ?? 'reguler';
                $blok = in_array($tipe, ['tahfidz', 'tahsin'], true)
                    ? 'quran'
                    : (($j?->sifat ?? 'reguler') === 'pesantren' ? 'pesantren' : 'sekolah');

                return [
                    'tanggal' => optional(optional($a->absensiMengajar)->tanggal)?->locale('id')->isoFormat('dd, D MMM'),
                    // Tanggal mesin: dipakai mengelompokkan per hari di sisi
                    // klien. Versi 'tanggal' sudah terlanjur diformat untuk
                    // dibaca manusia, jadi tidak bisa dipakai sebagai kunci.
                    'iso'     => optional(optional($a->absensiMengajar)->tanggal)?->toDateString(),
                    'mapel'   => $a->absensiMengajar?->jadwalMengajar?->mataPelajaran?->nama ?? '—',
                    'guru'    => $a->absensiMengajar?->tenagaPendidik?->user?->name ?? '—',
                    'status'  => $a->status,
                    // Materi & catatan sudah lama tersimpan tapi tidak pernah
                    // dikirim ke wali — padahal itu isi laporannya.
                    'materi'  => $a->absensiMengajar?->materi,
                    'catatan' => $a->catatan,
                    'jp'      => $a->absensiMengajar?->jp_terlaksana,
                    // Jam dari JADWAL, bukan jam aktual guru membuka jurnal:
                    // yang dibaca wali adalah "pelajaran jam berapa", bukan
                    // "gurunya menekan tombol pukul berapa".
                    'jam'     => $mulai && $selesai ? "{$mulai}–{$selesai}" : $mulai,
                    'mulai'   => $mulai,
                    'blok'    => $blok,
                    // Sesi Qur'an TIDAK mencatat materi — setorannya dicatat
                    // di modul Tahfidz/Tahsin. Terukur: 1.496 dari 1.496 sesi
                    // Qur'an kosong materinya, sementara sesi sekolah hanya
                    // 48 dari 3.000. Tanpa bendera ini, layar akan menuduh
                    // guru Qur'an lalai 1.496 kali sebulan atas catatan yang
                    // memang bukan urusan mereka.
                    'materi_berlaku' => $blok !== 'quran',
                ];
            })->values();

        // Sesi kelasnya yang TIDAK menghasilkan satu baris pun untuk anak ini.
        $bayangan = $this->sesiTanpaCatatan($s, $dari, $sampai, $sumber->pluck('absensi_mengajar_id'));

        $rekap = $rows->groupBy('status')->map->count();
        return response()->json(['success' => true, 'data' => [
            'periode' => $label,
            'rekap'   => ['hadir' => (int) ($rekap['hadir'] ?? 0), 'telat' => (int) ($rekap['telat'] ?? 0), 'izin' => (int) ($rekap['izin'] ?? 0), 'sakit' => (int) ($rekap['sakit'] ?? 0), 'alpha' => (int) ($rekap['alpha'] ?? 0), 'total' => $rows->count()],
            'per_mapel' => $this->kelompokkan($rows, 'mapel', $bayangan),
            'per_hari'  => $this->perHari($rows, $bayangan),
            'per_blok'  => $this->perBlok($rows),
            'tak_tercatat' => $bayangan->count(),
            // Hanya dihitung atas sesi yang MEMANG mencatat materi.
            'materi_kosong' => $rows->filter(fn($r) => ($r['materi_berlaku'] ?? true) && blank($r['materi'] ?? null))->count(),
        ]]);
    }

    /** GET /api/santri/tahfidz — progres + riwayat setoran + tasmi lulus. */
    public function tahfidz(Request $request): JsonResponse
    {
        $s = $request->user();
        $stat = (new TahfidzService())->statusSantri($s->id);

        $riwayat = SetoranTahfidz::where('santri_id', $s->id)->orderByDesc('tanggal')->orderByDesc('id')->limit(50)->get()
            ->map(fn($r) => [
                'tanggal' => $r->tanggal?->locale('id')->isoFormat('dd, D MMM YYYY'),
                'jenis' => $r->jenis, 'jumlah_ayat' => $r->jumlah_ayat, 'nilai' => $r->nilai, 'lulus' => $r->lulus, 'catatan' => $r->catatan,
            ]);

        $tasmi = TugasTasmi::where('santri_id', $s->id)->where('status', 'selesai')->where('lulus', true)
            ->with('penguji.user:id,name')->orderBy('juz')->get()
            ->map(fn($t) => [
                'id' => $t->id, 'juz' => $t->juz, 'nilai' => $t->nilai,
                'rubrik' => ['kelancaran' => $t->nilai_kelancaran, 'makhorijul_huruf' => $t->nilai_makhorijul_huruf, 'tajwid' => $t->nilai_tajwid, 'fashohah' => $t->nilai_fashohah],
                'rubrik_ada' => $t->nilai_kelancaran !== null,
                'penguji' => $t->penguji?->user?->name ?? '—',
                'tanggal' => optional($t->updated_at)->locale('id')->isoFormat('D MMM YYYY'),
            ]);

        // Rincian per jenis setoran. Tahfidz punya EMPAT jenis dengan arti
        // berbeda — ziyadah (hafalan baru), murojaah wajib, murojaah tambahan,
        // dan tasmi' — dan sebelumnya semuanya tertumpuk jadi satu daftar.
        $perJenis = SetoranTahfidz::where('santri_id', $s->id)
            ->selectRaw('jenis, COUNT(*) kali, COALESCE(SUM(jumlah_ayat),0) ayat, AVG(nilai) rerata')
            ->groupBy('jenis')->get()->keyBy('jenis');

        $bulanIni = SetoranTahfidz::where('santri_id', $s->id)
            ->whereBetween('tanggal', [now()->startOfMonth(), now()->endOfMonth()])
            ->selectRaw('jenis, COUNT(*) kali, COALESCE(SUM(jumlah_ayat),0) ayat')
            ->groupBy('jenis')->get()->keyBy('jenis');

        $jenisLabel = [
            'ziyadah'           => 'Hafalan Baru',
            'murojaah_wajib'    => 'Murojaah Wajib',
            'murojaah_tambahan' => 'Murojaah +',
            'tasmi'             => "Tasmi'",
        ];
        // get(), bukan [$kode]: offsetGet pada Collection melempar kalau
        // kuncinya tidak ada, dan santri baru memang belum punya keempatnya.
        $jenis = collect($jenisLabel)->map(function ($label, $kode) use ($perJenis, $bulanIni) {
            $semua = $perJenis->get($kode);
            $bulan = $bulanIni->get($kode);

            return [
                'kode'   => $kode,
                'label'  => $label,
                'kali'   => (int) ($semua->kali ?? 0),
                'ayat'   => (int) ($semua->ayat ?? 0),
                'rerata' => isset($semua->rerata) ? round((float) $semua->rerata, 1) : null,
                'bulan_ini_kali' => (int) ($bulan->kali ?? 0),
                'bulan_ini_ayat' => (int) ($bulan->ayat ?? 0),
            ];
        })->values();

        // Peta 30 juz untuk kisi visual. Hanya ruas yang dipakai layar yang
        // dikirim — payload penuh dari service jauh lebih besar dari perlunya.
        $juz = collect($stat['juz'] ?? [])->map(fn ($j) => [
            'juz'    => $j['juz'],
            'persen' => ($j['jumlah_ayat_juz'] ?? 0) > 0
                ? min(100, (int) round(($j['cakupan_nyata'] ?? 0) / $j['jumlah_ayat_juz'] * 100)) : 0,
            'status' => $j['status'] ?? 'belum',
        ])->values();

        return response()->json(['success' => true, 'data' => [
            'total_ayat' => $stat['total_ayat'] ?? 0, 'persen' => $stat['persen'] ?? 0,
            'juz_selesai' => $stat['juz_selesai_total'] ?? 0,
            // Diteruskan dari service — sebelumnya dihitung lalu dibuang.
            'total_ayat_quran' => $stat['total_ayat_quran'] ?? null,
            'perlu_murojaah'   => (int) ($stat['perlu_murojaah'] ?? 0),
            'selesai_semua'    => (bool) ($stat['selesai_semua'] ?? false),
            'terakhir'         => $stat['last'] ?? null,
            'lanjut_dari'      => $stat['lanjut_dari'] ?? null,
            'jenis'            => $jenis,
            'juz'              => $juz,
            'riwayat' => $riwayat, 'tasmi_lulus' => $tasmi,
        ]]);
    }

    /** GET /api/santri/tahsin — level + riwayat + tasnif lulus. */
    public function tahsin(Request $request): JsonResponse
    {
        $s = $request->user();
        $level = (int) ($s->tahsin_level ?? 1);
        $svc = new TahsinService();

        // Nilai & catatan per materi sudah dikembalikan service sejak awal;
        // dulu tampilan hanya memakai nama + lulus, sisanya terbuang.
        $materi = collect($svc->materiSantri($s->id, $level));
        $lulus   = $materi->where('lulus', true)->count();
        $dinilai = $materi->where('sudah_dinilai', true)->count();

        $riwayat = TahsinPenilaianRiwayat::where('santri_id', $s->id)
            ->with(['materi:id,nama', 'tenagaPendidik.user:id,name'])
            ->orderByDesc('tanggal')->orderByDesc('id')->limit(50)->get()
            ->map(fn($r) => [
                'tanggal' => $r->tanggal?->locale('id')->isoFormat('dd, D MMM YYYY'),
                'level' => $r->level, 'materi' => $r->materi?->nama ?? '—', 'nilai' => $r->nilai, 'lulus' => $r->lulus, 'catatan' => $r->catatan,
                // Wali berhak tahu siapa yang menilai, sama seperti di
                // laporan pembelajaran sekolah.
                'guru' => $r->tenagaPendidik?->user?->name,
            ]);

        $tasnif = TugasTasnif::where('santri_id', $s->id)->where('status', 'selesai')->where('lulus', true)
            ->with('penguji.user:id,name')->orderBy('level')->get()
            ->map(fn($t) => [
                'id' => $t->id, 'level' => $t->level, 'level_label' => TahsinService::levelLabel($t->level), 'nilai' => $t->nilai,
                'rubrik' => ['pemahaman_materi' => $t->nilai_pemahaman_materi, 'kelancaran' => $t->nilai_kelancaran, 'fashohah' => $t->nilai_fashohah, 'makhorijul_huruf' => $t->nilai_makhorijul_huruf],
                'penguji' => $t->penguji?->user?->name ?? '—',
                'catatan' => $t->catatan,
                'tanggal' => optional($t->updated_at)->locale('id')->isoFormat('D MMM YYYY'),
            ]);

        // Ujian yang sedang berjalan sebelumnya tidak pernah terlihat wali:
        // penyaringnya hanya status 'selesai' DAN lulus, sehingga tasnif yang
        // baru ditugaskan atau yang tidak lulus hilang tanpa jejak.
        $berjalan = TugasTasnif::where('santri_id', $s->id)
            ->where('status', '!=', 'selesai')->whereNull('dibatalkan_pada')
            ->orderBy('level')->get()
            ->map(fn($t) => [
                'level' => $t->level, 'level_label' => TahsinService::levelLabel($t->level),
                'status' => $t->status,
            ]);

        $riwayatLevel = \App\Models\RiwayatLevelTahsin::where('santri_id', $s->id)
            ->orderByDesc('created_at')->limit(20)->get()
            ->map(fn($r) => [
                'dari' => $r->level_dari, 'ke' => $r->level_ke,
                'dari_label' => $r->level_dari ? TahsinService::levelLabel((int) $r->level_dari) : null,
                'ke_label' => TahsinService::levelLabel((int) $r->level_ke),
                'sebab' => $r->label_sebab, 'kelas' => $r->kelas_nama, 'catatan' => $r->catatan,
                'tanggal' => optional($r->created_at)->locale('id')->isoFormat('D MMM YYYY'),
            ]);

        return response()->json(['success' => true, 'data' => [
            'level' => $level, 'level_label' => TahsinService::levelLabel($level),
            'level_max' => TahsinService::LEVEL_MAX,
            // Persentase level BERJALAN, bukan seluruh program: itulah yang
            // menentukan kapan anaknya boleh ikut tasnif.
            'persen' => $materi->count() ? (int) round($lulus / $materi->count() * 100) : 0,
            'ringkas' => [
                'materi' => $materi->count(), 'lulus' => $lulus,
                'belum_lulus' => $dinilai - $lulus, 'belum_dinilai' => $materi->count() - $dinilai,
            ],
            'siap_tasnif' => $svc->levelSelesai($s->id, $level),
            'selesai_semua' => $level >= TahsinService::LEVEL_MAX && $svc->levelSelesai($s->id, $level),
            'materi' => $materi->values(),
            // Service memakai toDateString() karena jurnal guru butuh
            // tanggal mentah; di layar wali ia harus sama bentuknya dengan
            // tanggal lain, jadi diubah di sini bukan di service.
            'materi_tambahan' => collect($svc->materiTambahanSantri($s->id))
                ->map(fn($m) => array_merge($m, ['tanggal' => $m['tanggal']
                    ? Carbon::parse($m['tanggal'])->locale('id')->isoFormat('dd, D MMM YYYY') : null]))
                ->values(),
            'riwayat' => $riwayat, 'tasnif_lulus' => $tasnif,
            'tasnif_berjalan' => $berjalan, 'riwayat_level' => $riwayatLevel,
        ]]);
    }

    /** GET /api/santri/controlling — kehadiran kegiatan harian per bulan. */
    public function controlling(Request $request): JsonResponse
    {
        $s = $request->user();
        [$dari, $sampai, $label] = $this->periode($request);

        // 'belum' TIDAK dibawa ke sini. Baris itu memang ada di roster, tapi
        // artinya "pengurus belum menandai", dan itu bukan kabar tentang
        // anaknya — menampilkannya hanya melahirkan pertanyaan yang tidak bisa
        // dijawab wali. Yang belum ditandai dibaca admin di papan sesi.
        $rows = ControllingAbsensi::bukanUji()->where('santri_id', $s->id)
            ->whereBetween('tanggal', [$dari, $sampai])->where('status', '!=', 'belum')
            ->with('kegiatan:id,nama')->orderByDesc('tanggal')->get()
            ->map(fn($a) => [
                'tanggal' => Carbon::parse($a->tanggal)->locale('id')->isoFormat('dd, D MMM'),
                'iso' => Carbon::parse($a->tanggal)->toDateString(),
                'kegiatan' => $a->kegiatan?->nama ?? '—', 'status' => $a->status,
                // Detik tidak berarti apa pun bagi pembaca laporan.
                'jam' => $a->jam_scan ? substr((string) $a->jam_scan, 0, 5) : null,
                'mulai' => $a->jam_scan ? substr((string) $a->jam_scan, 0, 5) : null,
                'catatan' => $a->keterangan,
            ]);
        $rekap = $rows->groupBy('status')->map->count();

        return response()->json(['success' => true, 'data' => [
            'periode' => $label,
            // 'izin' ada di enum controlling_absensi tapi dulu tidak ikut
            // dihitung, jadi jumlah ringkasan tidak pernah sama dengan total.
            'rekap' => ['hadir' => (int) ($rekap['hadir'] ?? 0), 'telat' => (int) ($rekap['telat'] ?? 0), 'izin' => (int) ($rekap['izin'] ?? 0), 'sakit' => (int) ($rekap['sakit'] ?? 0), 'alpha' => (int) ($rekap['alpha'] ?? 0), 'total' => $rows->count()],
            'per_kegiatan' => $this->kelompokkan($rows, 'kegiatan'),
            'per_hari'     => $this->perHari($rows),
        ]]);
    }

    /** GET /api/santri/izin — daftar izin. */

    /** GET /api/santri/kesehatan — laporan + timeline pengecekan. */
    public function kesehatan(Request $request): JsonResponse
    {
        $s = $request->user();
        $rows = SmartHealthLaporan::where('santri_id', $s->id)->with('pengecekan')->orderByDesc('id')->limit(50)->get()
            ->map(fn($l) => [
                'penyakit' => $l->deskripsi_penyakit, 'status' => $l->status, 'kondisi_akhir' => $l->kondisi_akhir,
                'foto' => $l->foto ? url('storage/' . $l->foto) : null,
                'tanggal' => optional($l->created_at)->locale('id')->isoFormat('D MMM YYYY'),
                'riwayat' => ($l->pengecekan ?? collect())->sortBy('hari_ke')->map(fn($p) => [
                    'hari_ke' => $p->hari_ke, 'keputusan' => $p->keputusan, 'catatan' => $p->catatan,
                    'tanggal' => $p->tanggal?->locale('id')->isoFormat('D MMM'),
                ])->values(),
            ]);
        return response()->json(['success' => true, 'data' => $rows]);
    }

    /**
     * GET /api/santri/{tahfidz/tasmi|tahsin/tasnif}/{id}/sertifikat
     *
     * Datanya disusun SertifikatQuranService — pintu yang sama dengan layar
     * guru dan admin. Dulu halaman ini menyusun sendiri, dan hasilnya
     * menyimpang: wali tidak pernah melihat masukan pimpinan maupun ambang
     * kelulusan, dan tasnif tanpa nilai rubrik tampil sebagai tabel kosong.
     *
     * Yang tetap diputuskan DI SINI cuma satu: sertifikat ini miliknya atau
     * bukan. Itu aturan khas pintu santri dan tidak boleh pindah ke service.
     */
    public function tasmiSertifikat(Request $request, $id): JsonResponse
    {
        return $this->sertifikat($request, 'tasmi', $id);
    }

    /** GET /api/santri/tahsin/tasnif/{id}/sertifikat */
    public function tasnifSertifikat(Request $request, $id): JsonResponse
    {
        return $this->sertifikat($request, 'tasnif', $id);
    }

    private function sertifikat(Request $request, string $jenis, $id): JsonResponse
    {
        $t = SertifikatQuranService::muat($jenis, $id);

        // Pesannya sengaja TIDAK membedakan "bukan milikmu" dari "belum lulus":
        // wali tidak perlu bisa menebak hasil ujian santri lain dengan menukar
        // nomor di URL.
        if ($t->santri_id !== $request->user()->id || !SertifikatQuranService::siap($t)) {
            return response()->json(['success' => false, 'message' => 'Sertifikat tidak tersedia.'], 422);
        }

        return response()->json([
            'success' => true,
            'data'    => SertifikatQuranService::payload($t, $jenis),
        ]);
    }

    /**
     * GET /api/santri/pengumuman — pengumuman aktif untuk wali/santri.
     *
     * Sejak 26 Sep 2026 pengumuman boleh lebih dari satu dan bisa berupa berkas PDF
     * (mis. notulensi rapat yang diterbitkan admin). `daftar` berisi semuanya;
     * `data` tetap satu pengumuman pertama agar klien versi lama tidak rusak.
     */
    public function pengumuman(Request $request): JsonResponse
    {
        $santri = $request->user();
        $semua  = PengumumanSantriService::untukSantri($santri);

        // Tanda baca diambil sekali untuk semua baris — bukan satu query per
        // pengumuman, karena daftar ini dimuat tiap kali beranda dibuka.
        $sudah = \App\Models\PengumumanDibaca::where('santri_id', $santri->id)
            ->whereIn('pengumuman_id', $semua->pluck('id'))
            ->pluck('dibaca_pada', 'pengumuman_id');

        $bentuk = fn ($p) => [
            'id'         => $p->id,
            'judul'      => $p->judul,
            'tipe'       => $p->tipe ?? 'gambar',
            'isi'        => $p->isi,
            'gambar_url' => $p->gambar ? url('storage/' . $p->gambar) : null,
            'file_url'   => $p->file ? url('storage/' . $p->file) : null,
            'nama_file'  => $p->nama_file,
            'link_url'   => $p->link_url,
            'versi'      => $p->updated_at?->timestamp,
            'khusus'     => $p->khusus(),
            'sudah_dibaca' => isset($sudah[$p->id]),
            'tanggal'    => $p->updated_at?->locale('id')->isoFormat('D MMM YYYY'),
        ];

        $khusus = $semua->filter(fn ($p) => $p->khusus())->values();
        $umum   = $semua->reject(fn ($p) => $p->khusus())->values();

        return response()->json([
            'success' => true,
            // `daftar` tetap berisi SEMUA — klien lama membacanya apa adanya
            // dan tidak boleh kehilangan apa pun karena pemisahan ini.
            'daftar'  => $semua->map($bentuk)->all(),
            'total'   => $semua->count(),
            // Dipisah supaya PWA bisa memberi wadah tersendiri: pengumuman
            // khusus itu untuk ananda, bukan tempelan papan pengumuman.
            'khusus'        => $khusus->map($bentuk)->all(),
            'umum'          => $umum->map($bentuk)->all(),
            'khusus_belum'  => $khusus->filter(fn ($p) => !isset($sudah[$p->id]))->count(),
            'data'    => $semua->first() ? $bentuk($semua->first()) : null,
        ]);
    }

    /**
     * POST /api/santri/pengumuman/{id}/baca — tanda terima wali.
     *
     * Lewat gerbang yang sama dengan daftarnya, jadi menebak id pengumuman
     * orang lain tidak menghasilkan apa-apa selain 404.
     */
    public function bacaPengumuman(Request $request, $id): JsonResponse
    {
        $santri = $request->user();
        $p = \App\Models\Pengumuman::aktif()->findOrFail($id);

        if (!PengumumanSantriService::bolehDilihat($p, $santri)) {
            return response()->json(['success' => false, 'message' => 'Pengumuman tidak tersedia.'], 404);
        }

        $tanda = PengumumanSantriService::tandaiDibaca($p, $santri);

        return response()->json([
            'success' => true,
            'data' => ['dibaca_pada' => $tanda->dibaca_pada?->toIso8601String()],
        ]);
    }

    /**
     * Sesi kelas yang tidak meninggalkan satu baris pun untuk santri ini.
     *
     * Tanpa ini, jadwal yang tidak terisi HILANG dari laporan, dan hari yang
     * dijadwalkan lima pelajaran terlihat persis sama dengan hari yang
     * memang cuma tiga. Diukur Desember 2026: 145 dari 506 sesi (29%) tidak
     * punya roster sama sekali.
     *
     * Labelnya TIDAK diseragamkan jadi "tidak terlaksana", karena datanya
     * menunjukkan dua hal yang berbeda:
     *   • 107 sesi berstatus tidak_terlaksana — jurnal dibuka 0, materi 0.
     *     Gurunya memang tidak pernah menyentuhnya.
     *   •  30 sesi berstatus terlaksana — jurnal dibuka 29, ada materi 28.
     *     Pelajarannya JALAN dan gurunya mencatat materinya; yang kosong
     *     cuma absensi santrinya. Menyebut ini "tidak terlaksana" berarti
     *     membantah catatan gurunya sendiri.
     * Jadi penentunya sudah_buka_jurnal, bukan dugaan.
     *
     * Baris bayangan ini TIDAK pernah masuk rekap, persen, atau per_blok:
     * ia bukan kehadiran maupun ketidakhadiran, dan memasukkannya ke
     * penyebut akan menghukum anak atas sesi yang tidak pernah ada.
     */
    private function sesiTanpaCatatan($santri, $dari, $sampai, $idTercatat)
    {
        // Keanggotaan kelas yang menyentuh periode ini — bukan sekadar
        // is_aktif. Santri yang pindah kelas pertengahan bulan tidak boleh
        // diberi bayangan sesi kelas yang belum/sudah bukan miliknya.
        $anggota = $santri->kelas()->get()
            ->map(fn($k) => [
                'id' => $k->id,
                'masuk' => $k->pivot->tanggal_masuk,
                'keluar' => $k->pivot->tanggal_keluar,
            ])
            ->filter(fn($a) => (blank($a['masuk']) || $a['masuk'] <= $sampai->toDateString())
                && (blank($a['keluar']) || $a['keluar'] >= $dari->toDateString()));

        if ($anggota->isEmpty()) return collect();

        return AbsensiMengajar::whereBetween('tanggal', [$dari, $sampai])
            ->whereNotIn('id', $idTercatat)
            ->whereHas('jadwalMengajar', fn($q) => $q->whereIn('kelas_id', $anggota->pluck('id')))
            ->with(['jadwalMengajar.mataPelajaran', 'tenagaPendidik.user:id,name'])
            ->get()
            ->filter(function ($am) use ($anggota) {
                $tgl = $am->tanggal?->toDateString();
                $kelasId = $am->jadwalMengajar?->kelas_id;
                return $anggota->contains(fn($a) => $a['id'] === $kelasId
                    && (blank($a['masuk']) || $a['masuk'] <= $tgl)
                    && (blank($a['keluar']) || $a['keluar'] >= $tgl));
            })
            ->map(function ($am) {
                $j = $am->jadwalMengajar;
                $mulai = $j?->jam_mulai ? substr((string) $j->jam_mulai, 0, 5) : null;
                $selesai = $j?->jam_selesai ? substr((string) $j->jam_selesai, 0, 5) : null;
                $tipe = $j?->mataPelajaran?->tipe ?? 'reguler';

                return [
                    'bayangan' => true,
                    'iso'      => $am->tanggal?->toDateString(),
                    'tanggal'  => $am->tanggal?->locale('id')->isoFormat('dd, D MMM'),
                    'mapel'    => $j?->mataPelajaran?->nama ?? '—',
                    'guru'     => $am->tenagaPendidik?->user?->name ?? '—',
                    'jam'      => $mulai && $selesai ? "{$mulai}–{$selesai}" : $mulai,
                    'mulai'    => $mulai,
                    'blok'     => in_array($tipe, ['tahfidz', 'tahsin'], true)
                        ? 'quran'
                        : (($j?->sifat ?? 'reguler') === 'pesantren' ? 'pesantren' : 'sekolah'),
                    'keadaan'  => $this->labelTanpaCatatan($am),
                ];
            })->values();
    }

    /** Kata yang dipakai untuk sesi tanpa catatan — dari bukti, bukan dugaan. */
    private function labelTanpaCatatan(AbsensiMengajar $am): string
    {
        if ($am->sudah_buka_jurnal) return 'Absensi belum diisi';

        return match ($am->status) {
            'tidak_terlaksana' => 'Tidak terlaksana',
            'izin'             => 'Guru berhalangan',
            'libur'            => 'Libur pembelajaran',
            default            => 'Belum tercatat',
        };
    }

    /**
     * Rekap per BLOK hari: sekolah, Al-Qur'an, pesantren malam.
     *
     * Satu angka untuk seluruh halaman menyembunyikan selisih yang nyata.
     * Desember 2026: sekolah 95%, Qur'an 85%, pesantren 98% — angka
     * gabungannya 92%, yang tidak menggambarkan satu pun di antaranya.
     * Wali yang membaca "92%" tidak akan tahu bahwa yang bolong justru
     * subuh, dan wali yang anaknya rajin subuh ikut tertarik turun oleh
     * rata-rata yang bukan miliknya.
     */
    private function perBlok(\Illuminate\Support\Collection $rows)
    {
        $label = ['sekolah' => 'Sekolah', 'quran' => "Al-Qur'an", 'pesantren' => 'Pesantren malam'];

        return collect(array_keys($label))
            ->map(function ($kode) use ($rows, $label) {
                $sesi = $rows->where('blok', $kode);
                $total = $sesi->count();
                if (!$total) return null;
                $ikut = $sesi->whereIn('status', ['hadir', 'telat'])->count();

                return [
                    'kode'   => $kode,
                    'label'  => $label[$kode],
                    'total'  => $total,
                    'ikut'   => $ikut,
                    'persen' => (int) round($ikut / $total * 100),
                ];
            })
            ->filter()->values();
    }

    /**
     * Kelompokkan baris sesi menurut HARI.
     *
     * Pelengkap kelompokkan(), bukan penggantinya. Rekap per mata pelajaran
     * menjawab "pelajaran mana yang bermasalah sebulan ini"; susunan per hari
     * menjawab pertanyaan yang lebih sering ditanya lebih dulu: "kemarin
     * anak saya ngapain saja, dan hasilnya bagaimana". Satu bulan utuh
     * sebagai satu angka menyembunyikan hari yang hancur di antara hari-hari
     * yang baik.
     *
     * Hanya hari yang PUNYA sesi tercatat yang masuk. Hari tanpa baris bukan
     * "0% hadir" — bisa libur, bisa jurnalnya belum diisi guru — dan menebak
     * di antara keduanya akan jadi tuduhan kepada anak yang tidak bersalah.
     * Klien yang menggambar hari kosong itu apa adanya.
     */
    private function perHari(\Illuminate\Support\Collection $rows, \Illuminate\Support\Collection $bayangan = null)
    {
        $bayangan = ($bayangan ?? collect())->filter(fn($r) => filled($r['iso'] ?? null))->groupBy('iso');
        $nyata = $rows->filter(fn($r) => filled($r['iso'] ?? null))->groupBy('iso');

        // Hari yang SELURUH sesinya tak tercatat tetap muncul. Hari seperti
        // itu justru yang paling perlu dilihat wali, dan kalau dibuang ia
        // tidak bisa dibedakan dari hari libur.
        return collect($nyata->keys())->merge($bayangan->keys())->unique()->sort()
            ->map(function ($iso) use ($nyata, $bayangan) {
                $sesi = $nyata->get($iso, collect());
                $bay = $bayangan->get($iso, collect());
                $t = Carbon::parse($iso)->locale('id');
                $total = $sesi->count();
                $ikut = $sesi->whereIn('status', ['hadir', 'telat'])->count();

                return [
                    'iso'    => $iso,
                    'tak_tercatat' => $bay->count(),
                    'label'  => $t->isoFormat('dddd, D MMMM YYYY'),
                    'total'  => $total,
                    'hadir'  => $sesi->where('status', 'hadir')->count(),
                    'telat'  => $sesi->where('status', 'telat')->count(),
                    'izin'   => $sesi->where('status', 'izin')->count(),
                    'sakit'  => $sesi->where('status', 'sakit')->count(),
                    'alpha'  => $sesi->where('status', 'alpha')->count(),
                    // 'telat' ikut dihitung hadir, sama persis dengan rekap
                    // bulanan — dua angka yang berbeda aturan di satu halaman
                    // akan dibaca sebagai salah satunya bohong.
                    'persen' => $total ? (int) round($ikut / $total * 100) : 0,
                    // Urut jam: inilah "jadwal harian" yang dibaca wali.
                    // Yang jamnya tidak diketahui turun ke bawah, bukan naik
                    // ke pukul 00.00 yang tidak pernah terjadi.
                    // Bayangan ikut diurutkan bersama sesi nyata: yang dibaca
                    // wali adalah SATU hari berurutan jam, bukan dua daftar.
                    'sesi'   => $sesi->concat($bay)->sortBy(fn($x) => $x['mulai'] ?? '99:99')->values(),
                ];
            })
            ->values();
    }

    /**
     * Kelompokkan baris sesi menurut satu sumbu (mata pelajaran / kegiatan).
     *
     * Wali bertanya "bagaimana Matematikanya?", bukan "apa yang terjadi
     * Selasa?" — jadi laporan disusun per pelajaran, bukan per tanggal.
     * 'telat' dihitung hadir untuk persentase: anaknya tetap ikut belajar.
     */
    private function kelompokkan(\Illuminate\Support\Collection $rows, string $sumbu, \Illuminate\Support\Collection $bayangan = null)
    {
        $takTercatat = ($bayangan ?? collect())->groupBy($sumbu)->map->count();

        $kelompok = $rows->groupBy($sumbu)->map(function ($sesi, $nama) use ($sumbu, $takTercatat) {
            $total = $sesi->count();
            $hadir = $sesi->whereIn('status', ['hadir', 'telat'])->count();

            return [
                $sumbu   => $nama,
                'tak_tercatat' => (int) ($takTercatat[$nama] ?? 0),
                'guru'   => $sesi->pluck('guru')->filter()->unique()->values()->implode(', '),
                'total'  => $total,
                'hadir'  => $sesi->where('status', 'hadir')->count(),
                'telat'  => $sesi->where('status', 'telat')->count(),
                'izin'   => $sesi->where('status', 'izin')->count(),
                'sakit'  => $sesi->where('status', 'sakit')->count(),
                'alpha'  => $sesi->where('status', 'alpha')->count(),
                'persen' => $total ? (int) round($hadir / $total * 100) : 0,
                'sesi'   => $sesi->values(),
            ];
        });

        /* Mata pelajaran yang SATU PUN sesinya tidak tercatat bulan ini tidak
           punya kelompok sama sekali — justru keadaan yang paling pantas
           dilihat wali, dan justru yang paling mudah luput. Ia ditambahkan
           dengan persen NULL, bukan 0: nol berarti "anaknya tidak pernah
           ikut", dan itu tuduhan atas sesi yang tidak pernah dicatat
           siapa pun. */
        $hanyaBayangan = $takTercatat->keys()
            ->reject(fn($nama) => $kelompok->has($nama))
            ->map(fn($nama) => [
                $sumbu   => $nama,
                'tak_tercatat' => (int) $takTercatat[$nama],
                'guru'   => '',
                'total'  => 0,
                'hadir'  => 0, 'telat' => 0, 'izin' => 0, 'sakit' => 0, 'alpha' => 0,
                'persen' => null,
                'sesi'   => [],
            ]);

        return $kelompok->values()->concat($hanyaBayangan)->sortBy($sumbu)->values();
    }
}
