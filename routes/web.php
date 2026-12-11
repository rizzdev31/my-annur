<?php

use Illuminate\Support\Facades\Route;

// ── Auth ──────────────────────────────────────────────────────────────────────
use App\Http\Controllers\Auth\AuthController;

// ── Master Data ───────────────────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\DashboardController;
use App\Http\Controllers\Superadmin\NotifikasiController;
use App\Http\Controllers\Superadmin\PeranController;
use App\Http\Controllers\Superadmin\AkunController;
use App\Http\Controllers\Superadmin\PengumumanController;
use App\Http\Controllers\Superadmin\TenagaPendidikController;
use App\Http\Controllers\Superadmin\JabatanGuruController;
use App\Http\Controllers\Superadmin\JabatanController;
use App\Http\Controllers\Superadmin\JadwalMengajarController;
use App\Http\Controllers\Superadmin\MataPelajaranController;
use App\Http\Controllers\Superadmin\TahunAjaranController;

// ── Smart Payroll — Absensi & Monitoring ──────────────────────────────────────
use App\Http\Controllers\Superadmin\AbsensiController;
use App\Http\Controllers\Superadmin\MonitoringController;

// ── Smart Payroll — Kinerja ───────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\KinerjaController;

// ── Smart Payroll — Tugas ─────────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\TugasJabatanController;
use App\Http\Controllers\Superadmin\LemburController;
use App\Http\Controllers\Superadmin\TugasTambahanController;
use App\Http\Controllers\Superadmin\AbsensiKegiatanController;

// ── Smart Payroll — Izin & Libur ──────────────────────────────────────────────
use App\Http\Controllers\Superadmin\PengajuanIzinController;
use App\Http\Controllers\Superadmin\HariLiburController;
use App\Http\Controllers\Superadmin\BukuTamuController;
use App\Http\Controllers\Superadmin\LiburPembelajaranController;
use App\Http\Controllers\Superadmin\LiburTendikController;
use App\Http\Controllers\Superadmin\InventarisController;
use App\Http\Controllers\Superadmin\AgendaController;
use App\Http\Controllers\Superadmin\PerizinanController;
use App\Http\Controllers\Superadmin\SmartHealthController;
use App\Http\Controllers\Superadmin\SettingWaController;
use App\Http\Controllers\Superadmin\WaOutboxController;
use App\Http\Controllers\Superadmin\WaInboxController;

// ── Smart Payroll — Penggajian ────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\PeriodePenggajianController;
use App\Http\Controllers\Superadmin\GajiPokokController;
use App\Http\Controllers\Superadmin\PenggajianController;

// ── Smart Payroll — Laporan ───────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\LaporanController;

// ── Setting ───────────────────────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\SettingGajiController;
use App\Http\Controllers\Superadmin\SettingKinerjaController;
use App\Http\Controllers\Superadmin\SettingLokasiAbsensiController;
use App\Http\Controllers\Superadmin\SettingPotonganController;
use App\Http\Controllers\Superadmin\SettingJenisPengajuanController;

// ── Smart Education ───────────────────────────────────────────────────────────
use App\Http\Controllers\Superadmin\Education\SantriController;
use App\Http\Controllers\Superadmin\Education\UjianController;
use App\Http\Controllers\Superadmin\Education\KelasController;
use App\Http\Controllers\Superadmin\Education\JurnalMengajarController;
use App\Http\Controllers\Superadmin\Education\LaporanController as EducationLaporanController;
use App\Http\Controllers\Superadmin\Education\TahfidzController as EducationTahfidzController;
use App\Http\Controllers\Superadmin\Education\MonitoringTahfidzController;
use App\Http\Controllers\Superadmin\Education\MateriTahsinController;
use App\Http\Controllers\Superadmin\Education\MonitoringTahsinController;
use App\Http\Controllers\Superadmin\Education\HasilUjianQuranController;
use App\Http\Controllers\Superadmin\Education\AkunWaliController;
use App\Http\Controllers\Superadmin\Education\PrestasiController;
use App\Http\Controllers\Superadmin\Education\TahsinController as EducationTahsinController;
use App\Http\Controllers\Superadmin\SmartHabbit\ControllingSettingController;
use App\Http\Controllers\Superadmin\SmartHabbit\EksekusiController as SmartEksekusiController;
use App\Http\Controllers\Superadmin\SmartHabbit\ControllingRekapController;
use App\Http\Controllers\Superadmin\SmartHabbit\ControllingSesiController;
use App\Http\Controllers\Superadmin\Piket\KategoriController as PiketKategoriController;
use App\Http\Controllers\Superadmin\Piket\JadwalController as PiketJadwalController;
use App\Http\Controllers\Superadmin\Piket\SanggahController as PiketSanggahController;

// ═════════════════════════════════════════════════════════════════════════════
// ROOT REDIRECT
// ═════════════════════════════════════════════════════════════════════════════

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('login');
});

// ─────────────────────────────────────────────────────────────────────────────
// GURU MOBILE-WEB (PWA SPA) — semua rute /guru/* dilayani shell SPA;
// routing internal ditangani Vue Router. Auth lewat API token (bukan session).
// ─────────────────────────────────────────────────────────────────────────────
// ── BUKU TAMU (PUBLIK) ───────────────────────────────────────────────────────
// Satu-satunya pintu tanpa login. Dibatasi laju per IP: cukup lapang untuk
// antrean tamu di meja penerima, tetapi menutup pengisian otomatis beruntun.
Route::prefix('tamu')->name('tamu.')->group(function () {
    Route::get('/{token}', [\App\Http\Controllers\Publik\BukuTamuController::class, 'show'])
        ->middleware('throttle:60,1')->name('form');
    Route::post('/{token}', [\App\Http\Controllers\Publik\BukuTamuController::class, 'store'])
        ->middleware('throttle:8,1')->name('simpan');
    Route::get('/{token}/sukses', [\App\Http\Controllers\Publik\BukuTamuController::class, 'sukses'])
        ->middleware('throttle:60,1')->name('sukses');
    // Versi web notulensi — pengganti lampiran PDF pada email. 404 selama
    // notulensinya belum dikirim, jadi naskah garapan tidak bocor ke peserta.
    Route::get('/{token}/notulensi', [\App\Http\Controllers\Publik\BukuTamuController::class, 'notulensi'])
        ->middleware('throttle:60,1')->name('notulensi');
});

// ── ABSEN KEGIATAN SANTRI (PETUGAS SANTRI) ───────────────────────────────────
// Tanpa login, tapi bukan publik: dijaga kunci perangkat per lingkup yang
// disimpan di DB (lihat VerifyPetugasKegiatan & ControllingPetugas). Dipakai
// di HP asrama — satu ketukan petugas = satu permintaan kecil, jadi batas
// lajunya dibuat lapang untuk 88 nama berturut-turut.
Route::prefix('absen-kegiatan')->name('absen-kegiatan.')
    ->middleware(['petugas.kegiatan', 'throttle:240,1'])->group(function () {
        Route::get('/', [\App\Http\Controllers\Publik\AbsenKegiatanController::class, 'papan'])->name('papan');
        Route::post('/buka', [\App\Http\Controllers\Publik\AbsenKegiatanController::class, 'buka'])->name('buka');
        Route::get('/sesi/{sesi}', [\App\Http\Controllers\Publik\AbsenKegiatanController::class, 'form'])->name('form');
        Route::post('/sesi/{sesi}/tandai', [\App\Http\Controllers\Publik\AbsenKegiatanController::class, 'tandai'])->name('tandai');
        Route::post('/sesi/{sesi}/sisanya', [\App\Http\Controllers\Publik\AbsenKegiatanController::class, 'sisanya'])->name('sisanya');
        Route::post('/sesi/{sesi}/tutup', [\App\Http\Controllers\Publik\AbsenKegiatanController::class, 'tutup'])->name('tutup');
    });

Route::get('/guru/{any?}', fn () => view('guru'))
    ->where('any', '.*')
    ->name('guru');

// Portal Santri/Wali (PWA SPA) — routing internal oleh Vue Router, auth via API token.
Route::get('/santri/{any?}', fn () => view('santri'))
    ->where('any', '.*')
    ->name('santri');

// ═════════════════════════════════════════════════════════════════════════════
// AUTH
// ═════════════════════════════════════════════════════════════════════════════

Route::middleware('guest')->group(function () {
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// ═════════════════════════════════════════════════════════════════════════════
// SUPERADMIN AREA
// ═════════════════════════════════════════════════════════════════════════════

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'role:super_admin,admin', 'akses'])
    ->group(function () {

        // Dashboard
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        // Data ringan untuk penyegaran berkala dashboard (JSON)
        Route::get('/dashboard/live', [DashboardController::class, 'live'])->name('dashboard.live');

        // Notifikasi (dropdown lonceng topbar — dikonsumsi via fetch)
        Route::get('notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
        Route::get('notifikasi/count', [NotifikasiController::class, 'count'])->name('notifikasi.count');
        Route::post('notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
        Route::post('notifikasi/{id}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');

        // ── RBAC: Kelola Peran & Akun (superadmin only via fail-safe 'akses') ──
        Route::get('peran', [PeranController::class, 'index'])->name('peran.index');
        Route::post('peran', [PeranController::class, 'store'])->name('peran.store');
        Route::put('peran/{peran}', [PeranController::class, 'update'])->name('peran.update');
        Route::patch('peran/{peran}/toggle', [PeranController::class, 'toggle'])->name('peran.toggle');
        Route::delete('peran/{peran}', [PeranController::class, 'destroy'])->name('peran.destroy');

        Route::get('akun', [AkunController::class, 'index'])->name('akun.index');
        Route::post('akun', [AkunController::class, 'store'])->name('akun.store');
        Route::put('akun/{akun}', [AkunController::class, 'update'])->name('akun.update');
        Route::patch('akun/{akun}/toggle', [AkunController::class, 'toggle'])->name('akun.toggle');
        Route::patch('akun/{akun}/reset-password', [AkunController::class, 'resetPassword'])->name('akun.reset-password');
        Route::delete('akun/{akun}', [AkunController::class, 'destroy'])->name('akun.destroy');

        // ── Pengumuman/Pamflet pop-up aplikasi Flutter (superadmin only) ──────
        Route::get('pengumuman', [PengumumanController::class, 'index'])->name('pengumuman.index');
        Route::post('pengumuman', [PengumumanController::class, 'store'])->name('pengumuman.store');
        Route::post('pengumuman/{pengumuman}', [PengumumanController::class, 'update'])->name('pengumuman.update');
        Route::patch('pengumuman/{pengumuman}/toggle', [PengumumanController::class, 'toggle'])->name('pengumuman.toggle');
        Route::delete('pengumuman/{pengumuman}', [PengumumanController::class, 'destroy'])->name('pengumuman.destroy');

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  MASTER DATA                                                     ║
        // ╚══════════════════════════════════════════════════════════════════╝

        Route::prefix('master')->name('master.')->group(function () {

            // ── Jabatan ───────────────────────────────────────────────────
            Route::patch('jabatan/{jabatan}/toggle-status',
                [JabatanController::class, 'toggleStatus'])->name('jabatan.toggle-status');
            Route::get('jabatan/multi',
                [JabatanController::class, 'multiJabatan'])->name('jabatan.multi');
            Route::resource('jabatan', JabatanController::class);

            // ── Tenaga Pendidik ───────────────────────────────────────────
            Route::get('tenaga-pendidik/{tenagaPendidik}/rekap-absensi',
                [TenagaPendidikController::class, 'rekapAbsensi'])->name('tenaga-pendidik.rekap-absensi');
            Route::patch('tenaga-pendidik/{tenagaPendidik}/toggle-status',
                [TenagaPendidikController::class, 'toggleStatus'])->name('tenaga-pendidik.toggle-status');

            // ── Status Kepegawaian (resign/cuti/pensiun + aktif kembali) ──
            // Harus satu grup dengan halamannya (admin.master.*): sebelumnya
            // terdaftar di grup smart-payroll, sehingga route() yang dipanggil
            // Index.vue tidak ditemukan Ziggy dan seluruh tombol status diam
            // tanpa pesan — fiturnya tampak "belum ada" padahal sudah lengkap.
            Route::post('tenaga-pendidik/{tenagaPendidik}/ubah-status',
                [TenagaPendidikController::class, 'ubahStatus'])->name('tenaga-pendidik.ubah-status');
            Route::patch('tenaga-pendidik/{tenagaPendidik}/aktifkan',
                [TenagaPendidikController::class, 'aktifkanKembali'])->name('tenaga-pendidik.aktifkan');
            Route::get('tenaga-pendidik/{tenagaPendidik}/riwayat-status',
                [TenagaPendidikController::class, 'riwayatStatus'])->name('tenaga-pendidik.riwayat-status');
            // Pratinjau beban yang masih melekat, dibaca sebelum konfirmasi.
            Route::get('tenaga-pendidik/{tenagaPendidik}/dampak-status',
                [TenagaPendidikController::class, 'dampakStatus'])->name('tenaga-pendidik.dampak-status');
            Route::post('tenaga-pendidik/{tenagaPendidik}/libur/setujui',
                [TenagaPendidikController::class, 'setujuiLibur'])->name('tenaga-pendidik.libur.setujui');
            Route::post('tenaga-pendidik/{tenagaPendidik}/libur/tolak',
                [TenagaPendidikController::class, 'tolakLibur'])->name('tenaga-pendidik.libur.tolak');
            Route::get('tenaga-pendidik/pengajuan-libur',
                [TenagaPendidikController::class, 'pengajuanLiburIndex'])->name('tenaga-pendidik.pengajuan-libur');

            // Jabatan Guru (pivot multi-jabatan)
            Route::get('tenaga-pendidik/{tenagaPendidik}/jabatan',
                [JabatanGuruController::class, 'index'])->name('jabatan-guru.index');
            Route::post('tenaga-pendidik/{tenagaPendidik}/jabatan',
                [JabatanGuruController::class, 'store'])->name('jabatan-guru.store');
            Route::patch('tenaga-pendidik/{tenagaPendidik}/jabatan/{jabatanGuru}',
                [JabatanGuruController::class, 'update'])->name('jabatan-guru.update');
            Route::patch('tenaga-pendidik/{tenagaPendidik}/jabatan/{jabatanGuru}/set-utama',
                [JabatanGuruController::class, 'setUtama'])->name('jabatan-guru.set-utama');
            Route::delete('tenaga-pendidik/{tenagaPendidik}/jabatan/{jabatanGuru}',
                [JabatanGuruController::class, 'destroy'])->name('jabatan-guru.destroy');

            // Import Excel (HARUS sebelum resource agar tidak tertangkap {tenagaPendidik})
            Route::get('tenaga-pendidik/template-import', [TenagaPendidikController::class, 'templateImport'])->name('tenaga-pendidik.template-import');
            Route::post('tenaga-pendidik/import', [TenagaPendidikController::class, 'import'])->name('tenaga-pendidik.import');
            Route::resource('tenaga-pendidik', TenagaPendidikController::class);

            // ── Tahun Ajaran ──────────────────────────────────────────────
            Route::patch('tahun-ajaran/{tahunAjaran}/set-aktif',
                [TahunAjaranController::class, 'setAktif'])->name('tahun-ajaran.set-aktif');
            Route::get('tahun-ajaran',                 [TahunAjaranController::class, 'index'])->name('tahun-ajaran.index');
            Route::post('tahun-ajaran',                [TahunAjaranController::class, 'store'])->name('tahun-ajaran.store');
            Route::put('tahun-ajaran/{tahunAjaran}',   [TahunAjaranController::class, 'update'])->name('tahun-ajaran.update');
            Route::delete('tahun-ajaran/{tahunAjaran}',[TahunAjaranController::class, 'destroy'])->name('tahun-ajaran.destroy');

            // ── Mata Pelajaran ────────────────────────────────────────────
            Route::get('mata-pelajaran',                    [MataPelajaranController::class, 'index'])->name('mata-pelajaran.index');
            Route::get('mata-pelajaran/template-import',    [MataPelajaranController::class, 'templateImport'])->name('mata-pelajaran.template-import');
            Route::post('mata-pelajaran/import',            [MataPelajaranController::class, 'import'])->name('mata-pelajaran.import');
            Route::post('mata-pelajaran',                   [MataPelajaranController::class, 'store'])->name('mata-pelajaran.store');
            Route::put('mata-pelajaran/{mataPelajaran}',    [MataPelajaranController::class, 'update'])->name('mata-pelajaran.update');
            Route::delete('mata-pelajaran/{mataPelajaran}', [MataPelajaranController::class, 'destroy'])->name('mata-pelajaran.destroy');

            // ── Jadwal Mengajar ───────────────────────────────────────────
            Route::get('jadwal-mengajar/export',
                [JadwalMengajarController::class, 'export'])->name('jadwal-mengajar.export');
            Route::resource('jadwal-mengajar', JadwalMengajarController::class)
                ->except(['create', 'edit', 'show']);
        });

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  INVENTARIS — master + pengajuan pemakaian (anti double-booking)  ║
        // ╚══════════════════════════════════════════════════════════════════╝
        Route::prefix('inventaris')->name('inventaris.')->group(function () {
            Route::get('/rekap', [InventarisController::class, 'rekap'])->name('rekap');
            Route::get('/',  [InventarisController::class, 'index'])->name('index');
            Route::post('/', [InventarisController::class, 'store'])->name('store');
            Route::patch('/{inventaris}',  [InventarisController::class, 'update'])->name('update');
            Route::delete('/{inventaris}', [InventarisController::class, 'destroy'])->name('destroy');
            // Keputusan pengajuan
            Route::patch('/peminjaman/{peminjaman}/setujui', [InventarisController::class, 'setujui'])->name('peminjaman.setujui');
            Route::patch('/peminjaman/{peminjaman}/tolak',   [InventarisController::class, 'tolak'])->name('peminjaman.tolak');
            Route::patch('/peminjaman/{peminjaman}/selesai', [InventarisController::class, 'selesai'])->name('peminjaman.selesai');
            Route::patch('/peminjaman/{peminjaman}/batal',   [InventarisController::class, 'batal'])->name('peminjaman.batal');
        });

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  PERIZINAN SANTRI — delegasi petugas + monitor                    ║
        // ╚══════════════════════════════════════════════════════════════════╝
        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  AGENDA SANTRI — kegiatan yang mengundang kehadiran WALI          ║
        // ║  Dipindai dari layar ini maupun dari PWA guru yang ditugaskan.    ║
        // ╚══════════════════════════════════════════════════════════════════╝
        Route::prefix('agenda')->name('agenda.')->group(function () {
            Route::get('/',                   [AgendaController::class, 'index'])->name('index');
            Route::post('/',                  [AgendaController::class, 'store'])->name('store');
            Route::get('/{agenda}',           [AgendaController::class, 'show'])->name('show');
            Route::put('/{agenda}',           [AgendaController::class, 'update'])->name('update');
            Route::delete('/{agenda}',        [AgendaController::class, 'destroy'])->name('destroy');
            Route::post('/{agenda}/terbitkan',[AgendaController::class, 'terbitkan'])->name('terbitkan');
            Route::post('/{agenda}/tutup',    [AgendaController::class, 'tutup'])->name('tutup');
            Route::post('/{agenda}/buka',     [AgendaController::class, 'bukaLagi'])->name('buka');
            Route::post('/{agenda}/pindai',   [AgendaController::class, 'pindai'])->name('pindai');
        });

        Route::prefix('perizinan')->name('perizinan.')->group(function () {
            Route::get('/',         [PerizinanController::class, 'index'])->name('index');
            Route::post('/petugas', [PerizinanController::class, 'simpanPetugas'])->name('petugas');

            // Setting jenis izin: daftar yang boleh dipilih wali + kuotanya.
            Route::post('/jenis',            [PerizinanController::class, 'simpanJenis'])->name('jenis.store');
            Route::put('/jenis/{jenis}',     [PerizinanController::class, 'simpanJenis'])->name('jenis.update');
            Route::delete('/jenis/{jenis}',  [PerizinanController::class, 'hapusJenis'])->name('jenis.destroy');

            // Klep: kecualikan satu izin dari hitungan kuota.
            Route::post('/{izin}/kuota',     [PerizinanController::class, 'kuota'])->name('kuota');
        });

        // Smart Health — delegasi petugas kesehatan + monitor kasus
        Route::prefix('smart-health')->name('smart-health.')->group(function () {
            Route::get('/',         [SmartHealthController::class, 'index'])->name('index');
            Route::post('/petugas', [SmartHealthController::class, 'simpanPetugas'])->name('petugas');
        });

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  MONITORING PIMPINAN — penunjukan pengawas (dipakai di PWA)      ║
        // ╚══════════════════════════════════════════════════════════════════╝
        Route::prefix('pengawas')->name('pengawas.')->group(function () {
            Route::get('/',                  [\App\Http\Controllers\Superadmin\PengawasController::class, 'index'])->name('index');
            Route::post('/',                 [\App\Http\Controllers\Superadmin\PengawasController::class, 'store'])->name('store');
            Route::put('/{pengawas}',        [\App\Http\Controllers\Superadmin\PengawasController::class, 'update'])->name('update');
            Route::patch('/{pengawas}/toggle', [\App\Http\Controllers\Superadmin\PengawasController::class, 'toggle'])->name('toggle');
            Route::delete('/{pengawas}',     [\App\Http\Controllers\Superadmin\PengawasController::class, 'destroy'])->name('destroy');
        });

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  SARAN & MASUKAN — kanal keluhan/usulan pengguna sistem          ║
        // ╚══════════════════════════════════════════════════════════════════╝
        Route::prefix('masukan')->name('masukan.')->group(function () {
            Route::get('/',                 [\App\Http\Controllers\Superadmin\MasukanController::class, 'index'])->name('index');
            Route::get('/{masukan}',        [\App\Http\Controllers\Superadmin\MasukanController::class, 'show'])->name('show');
            Route::post('/{masukan}/balas', [\App\Http\Controllers\Superadmin\MasukanController::class, 'balas'])->name('balas');
            Route::patch('/{masukan}/status', [\App\Http\Controllers\Superadmin\MasukanController::class, 'status'])->name('status');
            Route::delete('/{masukan}',     [\App\Http\Controllers\Superadmin\MasukanController::class, 'destroy'])->name('destroy');
        });

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  SMART PAYROLL                                                   ║
        // ╚══════════════════════════════════════════════════════════════════╝

        Route::prefix('smart-payroll')->name('smart-payroll.')->group(function () {

            // ── 1. ABSENSI ────────────────────────────────────────────────
            Route::prefix('absensi')->name('absensi.')->group(function () {
                Route::get('/',               [AbsensiController::class, 'index'])->name('index');
                Route::get('/harian',         [AbsensiController::class, 'harian'])->name('harian');
                Route::post('/harian',        [AbsensiController::class, 'storeHarian'])->name('store-harian');
                Route::post('/massal',        [AbsensiController::class, 'massal'])->name('massal');
                Route::get('/mengajar',       [AbsensiController::class, 'mengajar'])->name('mengajar');
                // Sesi kosong dalam RENTANG tanggal — alat periksa sebelum gajian.
                // Dipasang sebelum rute ber-parameter apa pun di grup ini.
                Route::get('/mengajar-kosong', [AbsensiController::class, 'mengajarKosong'])->name('mengajar-kosong');
                Route::post('/mengajar',      [AbsensiController::class, 'storeMengajar'])->name('store-mengajar');
                Route::get('/rekap',          [AbsensiController::class, 'rekap'])->name('rekap');
                Route::get('/export',         [AbsensiController::class, 'export'])->name('export');
                Route::post('/insert-manual', [AbsensiController::class, 'insertManual'])->name('insert-manual');
                Route::patch('/koreksi-harian/{absensi}',   [AbsensiController::class, 'koreksiHarian'])->name('koreksi-harian');
                Route::patch('/koreksi-mengajar/{absensi}', [AbsensiController::class, 'koreksiMengajar'])->name('koreksi-mengajar');
                Route::get('/koreksi', [AbsensiController::class, 'koreksi'])->name('koreksi.index');
                // Inval cepat: admin mengalihkan sesi tanpa menunggu izin guru.
                Route::get('/jadwal/{jadwal}/calon-inval', [AbsensiController::class, 'calonInval'])->name('calon-inval');
                Route::post('/inval-cepat',               [AbsensiController::class, 'invalCepat'])->name('inval-cepat');
                Route::post('/batal-inval/{absensi}',     [AbsensiController::class, 'batalInval'])->name('batal-inval');
            });

            // ── 2. MONITORING HARIAN ──────────────────────────────────────
            Route::prefix('monitoring')->name('monitoring.')->group(function () {
                Route::get('/',                      [MonitoringController::class, 'index'])->name('index');
                Route::get('/detail/{guru}',         [MonitoringController::class, 'detailGuru'])->name('detail');
                Route::post('/koreksi',              [MonitoringController::class, 'koreksi'])->name('koreksi');
                Route::post('/verifikasi-log/{log}', [MonitoringController::class, 'verifikasiLog'])->name('verifikasi-log');
            });

            // ── 3. KINERJA ────────────────────────────────────────────────
            Route::prefix('kinerja')->name('kinerja.')->group(function () {
                Route::get('/',                               [KinerjaController::class, 'index'])->name('index');
                Route::get('/log-kerja',                      [KinerjaController::class, 'logKerja'])->name('log-kerja');
                // Log aktivitas: kenaikan & penurunan skor, siapa & kenapa.
                Route::get('/log-aktivitas',                  [KinerjaController::class, 'logAktivitas'])->name('log-aktivitas');
                Route::get('/log-aktivitas/pdf',              [KinerjaController::class, 'logAktivitasPdf'])->name('log-aktivitas.pdf');
                Route::post('/verifikasi-bulk',               [KinerjaController::class, 'verifikasiBulk'])->name('verifikasi-bulk');
                Route::post('/hitung-rekap',                  [KinerjaController::class, 'hitungRekap'])->name('hitung-rekap');
                Route::post('/log/{log}/verifikasi',          [KinerjaController::class, 'verifikasi'])->name('log.verifikasi');
                Route::post('/log/{log}/tolak',               [KinerjaController::class, 'tolak'])->name('log.tolak');
                Route::post('/rekap/{rekap}/catatan',         [KinerjaController::class, 'catatanRekap'])->name('rekap.catatan');
                Route::get('/punishment',                     [KinerjaController::class, 'punishmentIndex'])->name('punishment.index');
                Route::get('/guru/{guru}',                    [KinerjaController::class, 'detailGuru'])->name('detail-guru');
                Route::get('/guru/{guru}/raport',             [KinerjaController::class, 'raport'])->name('raport');
                Route::post('/guru/{guru}/override',          [KinerjaController::class, 'overrideSkor'])->name('override');
                Route::post('/guru/{guru}/reset',             [KinerjaController::class, 'resetRekap'])->name('reset');
                Route::post('/reset-semua',                   [KinerjaController::class, 'resetSemua'])->name('reset-semua');
                // Mengunci/membuka skor satu periode adalah kewenangan SUPERADMIN.
                // Dijaga di rute, bukan hanya disembunyikan tombolnya di layar.
                Route::post('/kunci-periode',                 [KinerjaController::class, 'kunciPeriode'])
                    ->middleware('role:super_admin')->name('kunci-periode');
                Route::post('/buka-kunci-periode',            [KinerjaController::class, 'bukaKunciPeriode'])
                    ->middleware('role:super_admin')->name('buka-kunci-periode');
                Route::post('/guru/{guru}/punishment',        [KinerjaController::class, 'punishmentStore'])->name('punishment.store');
                Route::delete('/punishment/{punishment}',     [KinerjaController::class, 'punishmentDestroy'])->name('punishment.destroy');
            });

            // ── 4. TUGAS ──────────────────────────────────────────────────

            // Tugas Jabatan — route spesifik HARUS sebelum resource
            Route::post('tugas-jabatan/realisasi/{realisasi}/verifikasi',
                [TugasJabatanController::class, 'verifikasi'])->name('tugas-jabatan.verifikasi');
            Route::resource('tugas-jabatan', TugasJabatanController::class);

            // ── 4b. LEMBUR ────────────────────────────────────────────────
            Route::prefix('lembur')->name('lembur.')->group(function () {
                Route::get('/',                       [LemburController::class, 'index'])->name('index');
                Route::get('/create',                 [LemburController::class, 'create'])->name('create');
                Route::post('/',                      [LemburController::class, 'store'])->name('store');
                Route::get('/{lembur}',               [LemburController::class, 'show'])->name('show');
                Route::post('/{lembur}/setujui',      [LemburController::class, 'setujui'])->name('setujui');
                Route::post('/{lembur}/tolak',        [LemburController::class, 'tolak'])->name('tolak');
                Route::post('/{lembur}/batalkan',     [LemburController::class, 'batalkan'])->name('batalkan');
                Route::post('/peserta/{peserta}/sahkan',   [LemburController::class, 'sahkanManual'])->name('peserta.sahkan');
                Route::post('/peserta/{peserta}/batalkan', [LemburController::class, 'batalkanPeserta'])->name('peserta.batalkan');
            });

            // Tugas Tambahan — route spesifik HARUS sebelum resource
            Route::get('tugas-tambahan/{tugasTambahan}/berita-acara',
                [TugasTambahanController::class, 'beritaAcara'])->name('tugas-tambahan.berita-acara');
            Route::post('tugas-tambahan/{tugasTambahan}/assign',
                [TugasTambahanController::class, 'assign'])->name('tugas-tambahan.assign');
            Route::patch('penugasan/{penugasan}/verifikasi',
                [TugasTambahanController::class, 'verifikasi'])->name('tugas-tambahan.verifikasi');
            // Keputusan admin atas tenggat pengisian (tidak terlaksana / perpanjang)
            Route::patch('penugasan/{penugasan}/keputusan-tenggat',
                [TugasTambahanController::class, 'keputusanTenggat'])->name('penugasan.keputusan-tenggat');
            Route::patch('penugasan/{penugasan}/vakasi',
                [TugasTambahanController::class, 'updateVakasiPenerima'])->name('penugasan.vakasi');
            // Vakasi tingkat TUGAS — alasan wajib, tercatat, dan ditolak bila
            // ada penerima yang slipnya sudah terbit.
            Route::post('tugas-tambahan/{tugasTambahan}/vakasi',
                [TugasTambahanController::class, 'updateVakasiTugas'])->name('tugas-tambahan.vakasi');
            // Tutup tugas walau pengisian belum lengkap; perlakuan penerima yang
            // belum mengisi dipilih superadmin (tidak dinilai / ditandai gagal).
            // Keputusan tingkat PERIODE: seluruh tugas tambahan periode itu jadi
            // tanpa vakasi. Ditolak bila ada slip periode itu yang sudah final.
            Route::post('tugas-tambahan/vakasi-periode/nolkan',
                [TugasTambahanController::class, 'nolkanVakasiPeriode'])->name('tugas-tambahan.vakasi-periode');
            Route::post('tugas-tambahan/{tugasTambahan}/selesaikan',
                [TugasTambahanController::class, 'selesaikan'])->name('tugas-tambahan.selesaikan');
            Route::post('tugas-tambahan/{tugasTambahan}/batalkan',
                [TugasTambahanController::class, 'destroy'])->name('tugas-tambahan.hapus');
            Route::resource('tugas-tambahan', TugasTambahanController::class);

            // Absensi Kegiatan (tugas tipe absen_kegiatan)
            Route::prefix('absensi-kegiatan')->name('absensi-kegiatan.')->group(function () {
                Route::get('/',                                  [AbsensiKegiatanController::class, 'index'])->name('index');
                Route::post('/',                                 [AbsensiKegiatanController::class, 'store'])->name('store');
                // Route spesifik harus sebelum /{absensiKegiatan}
                Route::patch('/peserta/{peserta}',               [AbsensiKegiatanController::class, 'updatePeserta'])->name('update-peserta');
                Route::post('/peserta/{peserta}/hapus',          [AbsensiKegiatanController::class, 'hapusPeserta'])->name('hapus-peserta');
                // /{absensiKegiatan} routes
                Route::get('/{absensiKegiatan}/edit',            [AbsensiKegiatanController::class, 'edit'])->name('edit');
                Route::patch('/{absensiKegiatan}',               [AbsensiKegiatanController::class, 'update'])->name('update');
                // Vakasi per peserta: boleh diatur/dikosongkan walau sudah selesai
                Route::post('/{absensiKegiatan}/vakasi',         [AbsensiKegiatanController::class, 'aturVakasi'])->name('vakasi');
                Route::post('/{absensiKegiatan}/hapus',          [AbsensiKegiatanController::class, 'destroy'])->name('destroy');
                Route::get('/{absensiKegiatan}',                 [AbsensiKegiatanController::class, 'show'])->name('show');
                Route::post('/{absensiKegiatan}/peserta',        [AbsensiKegiatanController::class, 'tambahPeserta'])->name('tambah-peserta');
                Route::patch('/{absensiKegiatan}/peserta-bulk',  [AbsensiKegiatanController::class, 'updateBulk'])->name('update-bulk');
                Route::post('/{absensiKegiatan}/selesaikan',     [AbsensiKegiatanController::class, 'selesaikan'])->name('selesaikan');
                // Notulensi PDF → pengumuman untuk semua guru (boleh lebih dari satu aktif).
                Route::post('/{absensiKegiatan}/jadikan-pengumuman', [AbsensiKegiatanController::class, 'jadikanPengumuman'])->name('jadikan-pengumuman');
                Route::post('/{absensiKegiatan}/batalkan-pengumuman', [AbsensiKegiatanController::class, 'batalkanPengumuman'])->name('batalkan-pengumuman');
            });

            // ── 5. PENGAJUAN IZIN ─────────────────────────────────────────
            Route::post('pengajuan-izin/{pengajuanIzin}/setujui',
                [PengajuanIzinController::class, 'setujui'])->name('pengajuan-izin.setujui');
            Route::post('pengajuan-izin/{pengajuanIzin}/tolak',
                [PengajuanIzinController::class, 'tolak'])->name('pengajuan-izin.tolak');
            Route::post('pengajuan-izin/{pengajuanIzin}/batalkan',
                [PengajuanIzinController::class, 'batalkan'])->name('pengajuan-izin.batalkan');
            // Izin Sementara (admin buatkan atas nama guru) — JSON (axios)
            Route::post('pengajuan-izin/sementara/preview',          [PengajuanIzinController::class, 'sementaraPreview'])->name('pengajuan-izin.sementara.preview');
            Route::post('pengajuan-izin/sementara',                  [PengajuanIzinController::class, 'sementaraStore'])->name('pengajuan-izin.sementara.store');
            Route::post('pengajuan-izin/sementara/tunjuk-pengganti', [PengajuanIzinController::class, 'sementaraTunjukPengganti'])->name('pengajuan-izin.sementara.tunjuk-pengganti');
            Route::post('pengajuan-izin/{pengajuanIzin}/sementara-batal', [PengajuanIzinController::class, 'sementaraBatal'])->name('pengajuan-izin.sementara-batal');
            Route::resource('pengajuan-izin', PengajuanIzinController::class)
                ->only(['index', 'create', 'store', 'show']);

            // ── BUKU TAMU ─────────────────────────────────────────────────
            Route::prefix('buku-tamu')->name('buku-tamu.')->group(function () {
                Route::get('/',  [BukuTamuController::class, 'index'])->name('index');
                Route::post('/', [BukuTamuController::class, 'store'])->name('store');
                Route::get('/{kegiatanTamu}',          [BukuTamuController::class, 'show'])->name('show');
                Route::put('/{kegiatanTamu}',          [BukuTamuController::class, 'update'])->name('update');
                Route::patch('/{kegiatanTamu}/toggle', [BukuTamuController::class, 'toggle'])->name('toggle');
                Route::get('/{kegiatanTamu}/cetak',    [BukuTamuController::class, 'cetak'])->name('cetak');
                // Notulensi: simpan naskah dulu, kirim belakangan — dua aksi
                // terpisah supaya naskah bisa digarap bertahap tanpa risiko
                // terkirim setengah jadi.
                Route::put('/{kegiatanTamu}/notulensi',       [BukuTamuController::class, 'simpanNotulensi'])->name('notulensi');
                Route::post('/{kegiatanTamu}/notulensi/kirim',[BukuTamuController::class, 'kirimNotulensi'])->name('notulensi.kirim');
                Route::post('/{kegiatanTamu}/notulensi/uji',  [BukuTamuController::class, 'ujiKirim'])->name('notulensi.uji');
            });

            // ── 6. HARI LIBUR ─────────────────────────────────────────────
            Route::post('hari-libur/darurat',
                [HariLiburController::class, 'storeDarurat'])->name('hari-libur.darurat');
            Route::post('hari-libur/import-nasional',
                [HariLiburController::class, 'importNasional'])->name('hari-libur.import-nasional');
            Route::patch('hari-libur/{hariLibur}/toggle',
                [HariLiburController::class, 'toggleAktif'])->name('hari-libur.toggle');
            Route::post('hari-libur/{hariLibur}/batalkan',
                [HariLiburController::class, 'batalkanDarurat'])->name('hari-libur.batalkan');
            // Libur PEMBELAJARAN (kegiatan) — tab di halaman yang sama, karena itu
            // rutenya ikut prefix hari-libur (modul RBAC `kalender_libur`).
            Route::post('hari-libur/pembelajaran/preview',
                [LiburPembelajaranController::class, 'preview'])->name('hari-libur.pembelajaran.preview');
            Route::post('hari-libur/pembelajaran/opsi-sesi',
                [LiburPembelajaranController::class, 'opsiSesi'])->name('hari-libur.pembelajaran.opsi-sesi');
            Route::post('hari-libur/pembelajaran',
                [LiburPembelajaranController::class, 'store'])->name('hari-libur.pembelajaran.store');
            Route::post('hari-libur/pembelajaran/{liburPembelajaran}/batalkan',
                [LiburPembelajaranController::class, 'batalkan'])->name('hari-libur.pembelajaran.batalkan');

            Route::resource('hari-libur', HariLiburController::class)
                ->except(['create', 'edit', 'show']);

            // ── 6b. LIBUR INDIVIDU TENAGA PENDIDIK (guru mukim) ───────────
            Route::post('libur-tendik/kelola-mukim',
                [LiburTendikController::class, 'kelolaMukim'])->name('libur-tendik.kelola-mukim');
            // Mode libur asrama per guru: tidak / paten (+hari) / pengajuan.
            Route::post('libur-tendik/mode-libur',
                [LiburTendikController::class, 'simpanModeLibur'])->name('libur-tendik.mode-libur');
            Route::post('libur-tendik/generate',
                [LiburTendikController::class, 'generate'])->name('libur-tendik.generate');
            Route::post('libur-tendik/tukar',
                [LiburTendikController::class, 'tukar'])->name('libur-tendik.tukar');
            Route::patch('libur-tendik/{liburTendik}/pindah',
                [LiburTendikController::class, 'pindah'])->name('libur-tendik.pindah');
            Route::resource('libur-tendik', LiburTendikController::class)
                ->only(['index', 'store', 'destroy']);

            // Template Bot WhatsApp (Fonnte)
            Route::get('setting-wa',       [SettingWaController::class, 'index'])->name('setting-wa.index');
            Route::patch('setting-wa',     [SettingWaController::class, 'update'])->name('setting-wa.update');
            Route::post('setting-wa/test', [SettingWaController::class, 'test'])->name('setting-wa.test');

            // Monitor Outbox WhatsApp
            Route::get('wa-outbox',                       [WaOutboxController::class, 'index'])->name('wa-outbox.index');
            Route::post('wa-outbox/retry-gagal',          [WaOutboxController::class, 'retryGagal'])->name('wa-outbox.retry-gagal');
            Route::post('wa-outbox/{waOutbox}/retry',     [WaOutboxController::class, 'retry'])->name('wa-outbox.retry');

            // Kotak Masuk WhatsApp (balasan wali)
            Route::get('wa-inbox',                  [WaInboxController::class, 'index'])->name('wa-inbox.index');
            Route::post('wa-inbox/baca-semua',      [WaInboxController::class, 'bacaSemua'])->name('wa-inbox.baca-semua');
            Route::patch('wa-inbox/{waInbox}/baca', [WaInboxController::class, 'baca'])->name('wa-inbox.baca');

            // ── 7. PENGGAJIAN ─────────────────────────────────────────────
            Route::patch('periode/{periode}/kunci',
                [PeriodePenggajianController::class, 'kunci'])->name('periode.kunci');
            Route::resource('periode', PeriodePenggajianController::class);

            // ── GAJI POKOK per guru (komponen: jam mengajar, jabatan, tunjangan) ──
            Route::prefix('gaji-pokok')->name('gaji-pokok.')->group(function () {
                Route::get('/', [GajiPokokController::class, 'index'])->name('index');
                // Menetapkan gaji orang adalah kewenangan superadmin.
                // Katalog variabel: hanya mengisi formulir, tidak menggeser gaji.
                Route::post('/variabel/simpan', [GajiPokokController::class, 'variabelSimpan'])
                    ->middleware('role:super_admin')->name('variabel.simpan');
                Route::delete('/variabel/{variabel}', [GajiPokokController::class, 'variabelHapus'])
                    ->middleware('role:super_admin')->name('variabel.hapus');
                Route::post('/{tenagaPendidik}', [GajiPokokController::class, 'simpan'])
                    ->middleware('role:super_admin')->name('simpan');
            });

            Route::prefix('penggajian')->name('penggajian.')->group(function () {
                Route::get('/',                             [PenggajianController::class, 'index'])->name('index');
                Route::post('/{periode}/generate',          [PenggajianController::class, 'generate'])->name('generate');
                Route::post('/{periode}/generate/{guru}',   [PenggajianController::class, 'generateSatu'])->name('generate-satu');
                Route::patch('/{periode}/finalisasi-semua', [PenggajianController::class, 'finalisasiSemua'])->name('finalisasi-semua');
                // Reset periode: hapus seluruh slip + lepas penanda vakasi.
                // Dibatasi superadmin — ini satu-satunya jalan pulang setelah
                // Generate ditekan, dan menyentuh seluruh slip sekaligus.
                Route::delete('/{periode}/reset', [PenggajianController::class, 'reset'])
                    ->middleware('role:super_admin')->name('reset');
                Route::get('/{periode}/export',             [PenggajianController::class, 'export'])->name('export');
                Route::get('/{periode}/preview',            [PenggajianController::class, 'preview'])->name('preview');
                Route::get('/{periode}',                    [PenggajianController::class, 'detail'])->name('detail');
                // Penanda tangan slip (nama + gambar PNG) — kewenangan superadmin.
                Route::post('/ttd', [PenggajianController::class, 'simpanTtd'])
                    ->middleware('role:super_admin')->name('ttd');
                Route::patch('/{penggajian}/override',      [PenggajianController::class, 'override'])->name('override');
                Route::patch('/{penggajian}/penyesuaian-liburan', [PenggajianController::class, 'penyesuaianLiburan'])->name('penyesuaian-liburan');
                Route::patch('/{penggajian}/finalisasi',    [PenggajianController::class, 'finalisasi'])->name('finalisasi');
                Route::get('/{penggajian}/slip',            [PenggajianController::class, 'slip'])->name('slip');
            });

            // ── 8. LAPORAN ────────────────────────────────────────────────
            Route::prefix('laporan')->name('laporan.')->group(function () {
                Route::get('/ringkasan',            [LaporanController::class, 'ringkasan'])->name('ringkasan');
                Route::get('/kehadiran',            [LaporanController::class, 'kehadiran'])->name('kehadiran');
                Route::get('/mengajar',             [LaporanController::class, 'mengajar'])->name('mengajar');
                // Khusus sesi yang diampu guru pengganti (inval)
                Route::get('/pengganti',            [LaporanController::class, 'pengganti'])->name('pengganti');
                Route::get('/absensi',              [LaporanController::class, 'absensi'])->name('absensi');
                Route::get('/penggajian',           [LaporanController::class, 'penggajian'])->name('penggajian');
                Route::get('/penggajian/{penggajian}/slip', [LaporanController::class, 'slipGaji'])->name('slip-gaji');
                Route::get('/vakasi',               [LaporanController::class, 'vakasi'])->name('vakasi');
                Route::get('/vakasi/{penggajian}/detail', [LaporanController::class, 'vakasiDetail'])->name('vakasi-detail');
                Route::get('/guru/{guru}',          [LaporanController::class, 'detailGuru'])->name('detail-guru');
                Route::get('/guru/{guru}/export',   [LaporanController::class, 'exportDetailGuru'])->name('export-guru');
                Route::get('/export/{tipe}',        [LaporanController::class, 'export'])->name('export');
            });

            // ══════════════════════════════════════════════════════════════
            // PENGATURAN
            // ══════════════════════════════════════════════════════════════

            // ── Setting Gaji (Pokok + Vakasi + Jam Kerja) ─────────────────
            Route::prefix('setting-gaji')->name('setting-gaji.')->group(function () {

                // Setting gaji pokok PER JABATAN sudah tidak dipakai: nominalnya
                // ditetapkan per guru di Smart Payroll → Gaji Pokok, dan 63 baris
                // setting lama sudah dinonaktifkan semuanya (nol baris aktif, nol
                // guru memakainya). Layarnya dicabut karena store()-nya selalu
                // menulis is_aktif = true — satu klik "tambah" akan menghidupkan
                // kembali jalur kedua penentu gaji. Tabel & datanya DIBIARKAN:
                // slip September 2026 dibuat dari sana, itu satu-satunya catatan
                // asal angkanya.

                Route::get('vakasi',               [SettingGajiController::class, 'vakasiIndex'])->name('vakasi.index');
                Route::get('vakasi/create',        [SettingGajiController::class, 'vakasiCreate'])->name('vakasi.create');
                Route::post('vakasi',              [SettingGajiController::class, 'vakasiStore'])->name('vakasi.store');
                Route::get('vakasi/{vakasi}/edit', [SettingGajiController::class, 'vakasiEdit'])->name('vakasi.edit');
                Route::put('vakasi/{vakasi}',      [SettingGajiController::class, 'vakasiUpdate'])->name('vakasi.update');
                Route::delete('vakasi/{vakasi}',   [SettingGajiController::class, 'vakasiDestroy'])->name('vakasi.destroy');

                Route::patch('jam-kerja/{jamKerja}/set-default',
                    [SettingGajiController::class, 'setDefault'])->name('jam-kerja.set-default');
                Route::post('jam-kerja/{jamKerja}/duplicate',
                    [SettingGajiController::class, 'jamKerjaDuplicate'])->name('jam-kerja.duplicate');
                Route::post('jam-kerja/{jamKerja}/generate',
                    [SettingGajiController::class, 'jamKerjaGenerate'])->name('jam-kerja.generate');
                Route::get('jam-kerja',                 [SettingGajiController::class, 'jamKerjaIndex'])->name('jam-kerja.index');
                Route::get('jam-kerja/create',          [SettingGajiController::class, 'jamKerjaCreate'])->name('jam-kerja.create');
                Route::post('jam-kerja',                [SettingGajiController::class, 'jamKerjaStore'])->name('jam-kerja.store');
                Route::get('jam-kerja/{jamKerja}/edit', [SettingGajiController::class, 'jamKerjaEdit'])->name('jam-kerja.edit');
                Route::put('jam-kerja/{jamKerja}',      [SettingGajiController::class, 'jamKerjaUpdate'])->name('jam-kerja.update');
                Route::delete('jam-kerja/{jamKerja}',   [SettingGajiController::class, 'jamKerjaDestroy'])->name('jam-kerja.destroy');
            });

            // ── Setting Kinerja ───────────────────────────────────────────
            Route::post('setting-kinerja/{settingKinerja}/set-default',
                [SettingKinerjaController::class, 'setDefault'])->name('setting-kinerja.set-default');
            Route::post('setting-kinerja/{settingKinerja}/preview',
                [SettingKinerjaController::class, 'preview'])->name('setting-kinerja.preview');
            Route::resource('setting-kinerja', SettingKinerjaController::class)
                ->except(['create', 'edit', 'show']);

            // ── Setting Lokasi Absensi ────────────────────────────────────
            Route::post('setting-lokasi/test',
                [SettingLokasiAbsensiController::class, 'testValidasi'])->name('setting-lokasi.test');
            Route::patch('setting-lokasi/{settingLokasi}/toggle',
                [SettingLokasiAbsensiController::class, 'toggleAktif'])->name('setting-lokasi.toggle');
            Route::post('setting-lokasi/{settingLokasi}/assign-guru',
                [SettingLokasiAbsensiController::class, 'assignGuru'])->name('setting-lokasi.assign-guru');
            Route::post('setting-lokasi/{settingLokasi}/unassign-guru',
                [SettingLokasiAbsensiController::class, 'unassignGuru'])->name('setting-lokasi.unassign-guru');
            Route::post('setting-lokasi/guru/{guru}/assign',
                [SettingLokasiAbsensiController::class, 'assignLokasiToGuru'])->name('setting-lokasi.assign-to-guru');
            Route::resource('setting-lokasi', SettingLokasiAbsensiController::class)
                ->except(['create', 'edit', 'show']);

            // ── Setting Notifikasi ────────────────────────────────────────
            Route::get('setting-notifikasi',
                [\App\Http\Controllers\Superadmin\SettingNotifikasiController::class, 'index'])->name('setting-notifikasi.index');
            Route::post('setting-notifikasi/broadcast',
                [\App\Http\Controllers\Superadmin\SettingNotifikasiController::class, 'broadcast'])->name('setting-notifikasi.broadcast');
            Route::put('setting-notifikasi/{setting}',
                [\App\Http\Controllers\Superadmin\SettingNotifikasiController::class, 'update'])->name('setting-notifikasi.update');

            // ── Kegiatan Penting Guru (tracking oleh guru piket) ──────────
            Route::get('kegiatan-penting/laporan',
                [\App\Http\Controllers\Superadmin\KegiatanPentingController::class, 'laporan'])->name('kegiatan-penting.laporan');
            // Peserta khusus: tambahan (wajib walau di luar sasaran) / dikecualikan
            Route::post('kegiatan-penting/{kegiatanPenting}/peserta-khusus',
                [\App\Http\Controllers\Superadmin\KegiatanPentingController::class, 'simpanPesertaKhusus'])
                ->name('kegiatan-penting.peserta-khusus');
            Route::delete('kegiatan-penting/peserta-khusus/{peserta}',
                [\App\Http\Controllers\Superadmin\KegiatanPentingController::class, 'hapusPesertaKhusus'])
                ->name('kegiatan-penting.peserta-khusus.hapus');
            Route::patch('kegiatan-penting/{kegiatanPenting}/toggle',
                [\App\Http\Controllers\Superadmin\KegiatanPentingController::class, 'toggle'])->name('kegiatan-penting.toggle');
            Route::resource('kegiatan-penting',
                \App\Http\Controllers\Superadmin\KegiatanPentingController::class)->only(['index', 'store', 'update', 'destroy']);

            // ── Jadwal Shift (satpam) ─────────────────────────────────────
            Route::post('jadwal-shift/rotasi',
                [\App\Http\Controllers\Superadmin\JadwalShiftController::class, 'rotasi'])->name('jadwal-shift.rotasi');
            Route::get('jadwal-shift',
                [\App\Http\Controllers\Superadmin\JadwalShiftController::class, 'index'])->name('jadwal-shift.index');
            Route::post('jadwal-shift',
                [\App\Http\Controllers\Superadmin\JadwalShiftController::class, 'store'])->name('jadwal-shift.store');
            Route::delete('jadwal-shift/{jadwalShift}',
                [\App\Http\Controllers\Superadmin\JadwalShiftController::class, 'destroy'])->name('jadwal-shift.destroy');

            // ── Setting Potongan ──────────────────────────────────────────
            Route::patch('setting-potongan/{settingPotongan}/toggle',
                [SettingPotonganController::class, 'toggleStatus'])->name('setting-potongan.toggle');
            Route::resource('setting-potongan', SettingPotonganController::class);

            // ── Potongan Gaji per Guru (murni, terpisah dari absensi) ─────
            Route::get('potongan',                 [\App\Http\Controllers\Superadmin\PotonganController::class, 'index'])->name('potongan.index');
            Route::get('potongan/guru/{tenagaPendidik}',  [\App\Http\Controllers\Superadmin\PotonganController::class, 'guru'])->name('potongan.guru');
            Route::post('potongan/guru/{tenagaPendidik}', [\App\Http\Controllers\Superadmin\PotonganController::class, 'simpanGuru'])->name('potongan.guru.simpan');
            // Potongan khusus — milik satu guru, di luar daftar jenis umum.
            Route::post('potongan/guru/{tenagaPendidik}/khusus', [\App\Http\Controllers\Superadmin\PotonganController::class, 'storeKhusus'])->name('potongan.khusus.store');
            Route::put('potongan/khusus/{potongan}',      [\App\Http\Controllers\Superadmin\PotonganController::class, 'updateKhusus'])->name('potongan.khusus.update');
            Route::delete('potongan/khusus/{potongan}',   [\App\Http\Controllers\Superadmin\PotonganController::class, 'destroyKhusus'])->name('potongan.khusus.destroy');
            Route::post('potongan/jenis',                 [\App\Http\Controllers\Superadmin\PotonganController::class, 'storeJenis'])->name('potongan.jenis.store');
            Route::put('potongan/jenis/{jenisPotongan}',  [\App\Http\Controllers\Superadmin\PotonganController::class, 'updateJenis'])->name('potongan.jenis.update');
            Route::patch('potongan/jenis/{jenisPotongan}/toggle', [\App\Http\Controllers\Superadmin\PotonganController::class, 'toggleJenis'])->name('potongan.jenis.toggle');
            Route::delete('potongan/jenis/{jenisPotongan}', [\App\Http\Controllers\Superadmin\PotonganController::class, 'destroyJenis'])->name('potongan.jenis.destroy');

            // ── Setting Jenis Pengajuan Izin ──────────────────────────────
            Route::patch('setting-pengajuan/{settingPengajuan}/toggle-aktif',
                [SettingJenisPengajuanController::class, 'toggleAktif'])->name('setting-pengajuan.toggle-aktif');
            Route::resource('setting-pengajuan', SettingJenisPengajuanController::class);

        });

        // ╔══════════════════════════════════════════════════════════════════╗
        // ║  SMART EDUCATION                                                 ║
        // ╚══════════════════════════════════════════════════════════════════╝

        Route::prefix('smart-education')->name('smart-education.')->group(function () {

            // ── Akun Wali Santri ──────────────────────────────────────────
            // Penerbitan kode aktivasi/reset. Menggantikan aktivasi mandiri
            // lewat NISN + tanggal lahir, yang bisa ditebak dan bahkan bisa
            // merebut akun wali yang sudah aktif.
            Route::prefix('akun-wali')->name('akun-wali.')->group(function () {
                Route::get('/',  [AkunWaliController::class, 'index'])->name('index');
                Route::post('/massal', [AkunWaliController::class, 'terbitkanMassal'])->name('massal');
                Route::post('/{santri}/terbitkan',  [AkunWaliController::class, 'terbitkan'])->name('terbitkan');
                Route::post('/{santri}/cabut',      [AkunWaliController::class, 'cabut'])->name('cabut');
                Route::post('/{santri}/nonaktif',   [AkunWaliController::class, 'nonaktifkan'])->name('nonaktif');
            });

            // ── Prestasi Santri ───────────────────────────────────────────
            // Satu prestasi menampung 1..N santri: perorangan hanyalah tim
            // beranggota satu, jadi tidak ada dua bentuk data yang bisa
            // menyimpang. Pintu yang sama dipakai PWA guru lewat API.
            Route::prefix('prestasi')->name('prestasi.')->group(function () {
                Route::get('/',              [PrestasiController::class, 'index'])->name('index');
                Route::post('/',             [PrestasiController::class, 'store'])->name('store');
                // POST (bukan PUT) karena membawa unggahan berkas.
                Route::post('/{prestasi}',   [PrestasiController::class, 'update'])->name('update');
                Route::delete('/{prestasi}', [PrestasiController::class, 'destroy'])->name('destroy');
            });

            // ── Ujian Sekolah ─────────────────────────────────────────────
            // Inval penjaga HANYA dari sini (keputusan 8 Okt 2026): tugas jaga
            // diatur panitia, guru tidak mencari penggantinya sendiri.
            // Koreksi pembelajaran (sesi & absensi santri) dari jurnal/laporan.
            Route::get('jurnal/sesi/{absensi}/roster',          [JurnalMengajarController::class, 'rosterSesi'])->name('jurnal.sesi.roster');
            Route::post('jurnal/sesi/{absensi}/koreksi',        [JurnalMengajarController::class, 'koreksiSesi'])->name('jurnal.sesi.koreksi');
            Route::post('jurnal/sesi/{absensi}/koreksi-roster', [JurnalMengajarController::class, 'koreksiRoster'])->name('jurnal.sesi.koreksi-roster');

            Route::get('ujian',   [UjianController::class, 'index'])->name('ujian.index');
            Route::post('ujian',  [UjianController::class, 'store'])->name('ujian.store');
            Route::post('ujian/{ujian}/batalkan',      [UjianController::class, 'batalkan'])->name('ujian.batalkan');
            Route::put('ujian/{ujian}',                [UjianController::class, 'update'])->name('ujian.update');
            Route::post('ujian/{ujian}/sinkron-libur', [UjianController::class, 'sinkronLibur'])->name('ujian.sinkron-libur');
            Route::post('ujian/{ujian}/sesi',          [UjianController::class, 'storeSesi'])->name('ujian.sesi.store');
            Route::post('ujian/{ujian}/sesi/generate', [UjianController::class, 'generateSesi'])->name('ujian.sesi.generate');
            Route::post('ujian/{ujian}/sebar-penjaga', [UjianController::class, 'sebarPenjaga'])->name('ujian.sebar-penjaga');
            Route::delete('ujian/sesi/{ujianSesi}',    [UjianController::class, 'destroySesi'])->name('ujian.sesi.destroy');

            // ── Ruangan & penempatan peserta ──────────────────────────
            // Satuan ujian adalah RUANG, bukan kelas: satu ruang berisi
            // campuran santri beberapa kelas yang diselang-seling.
            Route::post('ujian/{ujian}/ruangan',        [UjianController::class, 'storeRuangan'])->name('ujian.ruangan.store');
            Route::post('ujian/{ujian}/ruangan/massal', [UjianController::class, 'ruanganMassal'])->name('ujian.ruangan.massal');
            Route::put('ujian/ruangan/{ujianRuangan}',    [UjianController::class, 'updateRuangan'])->name('ujian.ruangan.update');
            Route::delete('ujian/ruangan/{ujianRuangan}', [UjianController::class, 'destroyRuangan'])->name('ujian.ruangan.destroy');
            Route::get('ujian/ruangan/{ujianRuangan}/denah', [UjianController::class, 'denah'])->name('ujian.ruangan.denah');
            Route::post('ujian/{ujian}/sebar-peserta',  [UjianController::class, 'sebarPeserta'])->name('ujian.sebar-peserta');
            Route::get('ujian/{ujian}/calon-peserta',   [UjianController::class, 'calonPeserta'])->name('ujian.calon-peserta');
            Route::post('ujian/ruangan/{ujianRuangan}/tempatkan', [UjianController::class, 'tempatkanRuang'])->name('ujian.ruangan.tempatkan');
            Route::post('ujian/peserta/{ujianPeserta}/pindah', [UjianController::class, 'pindahPeserta'])->name('ujian.peserta.pindah');
            Route::delete('ujian/peserta/{ujianPeserta}',      [UjianController::class, 'keluarkanPeserta'])->name('ujian.peserta.keluarkan');

            // Penjaga pendamping — satu ruang boleh dijaga lebih dari satu guru.
            Route::post('ujian/sesi/{ujianSesi}/pendamping',       [UjianController::class, 'tambahPendamping'])->name('ujian.sesi.pendamping');
            Route::post('ujian/sesi/{ujianSesi}/lepas-pendamping', [UjianController::class, 'lepasPendamping'])->name('ujian.sesi.lepas-pendamping');
            Route::get('ujian/sesi/{ujianSesi}/calon-penjaga', [UjianController::class, 'calonPenjaga'])->name('ujian.sesi.calon-penjaga');
            Route::post('ujian/sesi/{ujianSesi}/penjaga',       [UjianController::class, 'tunjukPenjaga'])->name('ujian.sesi.penjaga');
            Route::post('ujian/sesi/{ujianSesi}/lepas-penjaga', [UjianController::class, 'lepasPenjaga'])->name('ujian.sesi.lepas-penjaga');
            Route::post('ujian/sesi/{ujianSesi}/inval',         [UjianController::class, 'inval'])->name('ujian.sesi.inval');
            Route::post('ujian/sesi/{ujianSesi}/batal-inval',   [UjianController::class, 'batalInval'])->name('ujian.sesi.batal-inval');

            // ── Santri ────────────────────────────────────────────────────
            Route::get('santri',             [SantriController::class, 'index'])->name('santri.index');
            Route::get('santri/template-import', [SantriController::class, 'templateImport'])->name('santri.template-import');
            Route::post('santri/import',     [SantriController::class, 'import'])->name('santri.import');
            Route::post('santri',            [SantriController::class, 'store'])->name('santri.store');
            Route::put('santri/{santri}',    [SantriController::class, 'update'])->name('santri.update');
            Route::delete('santri/{santri}', [SantriController::class, 'destroy'])->name('santri.destroy');
            Route::patch('santri/{santri}/aktifkan', [SantriController::class, 'aktifkan'])->name('santri.aktifkan');
            Route::delete('santri/{santri}/foto', [SantriController::class, 'hapusFoto'])->name('santri.hapus-foto');
            Route::patch('santri/{santri}/reset-password-portal', [SantriController::class, 'resetPasswordPortal'])->name('santri.reset-password-portal');
            Route::patch('santri/{santri}/set-password-portal', [SantriController::class, 'setPasswordPortal'])->name('santri.set-password-portal');

            // ── Kelas ─────────────────────────────────────────────────────
            Route::get('kelas',            [KelasController::class, 'index'])->name('kelas.index');
            Route::post('kelas',           [KelasController::class, 'store'])->name('kelas.store');
            Route::put('kelas/{kelas}',    [KelasController::class, 'update'])->name('kelas.update');
            Route::delete('kelas/{kelas}', [KelasController::class, 'destroy'])->name('kelas.destroy');
            Route::patch('kelas/{kelas}/aktifkan', [KelasController::class, 'aktifkan'])->name('kelas.aktifkan');
            Route::get('kelas/{kelas}/santri', [KelasController::class, 'santriKelas'])->name('kelas.santri');
            Route::post('kelas/{kelas}/naik-kelas', [KelasController::class, 'naikKelas'])->name('kelas.naik-kelas');
            // Papan perombakan: banyak santri → banyak kelas tujuan, sekali simpan.
            // Dipasang SEBELUM rute ber-parameter {kelas} agar "perombakan" tidak
            // ditangkap sebagai nama kelas.
            Route::get('kelas/perombakan',  [KelasController::class, 'perombakan'])->name('kelas.perombakan');
            Route::post('kelas/perombakan', [KelasController::class, 'simpanPerombakan'])->name('kelas.perombakan.simpan');
            // Panel centang "Atur Santri": satu layanan keanggotaan, riwayat dijaga.
            Route::get('kelas/{kelas}/atur-santri', [KelasController::class, 'aturSantriData'])->name('kelas.atur-santri.data');
            Route::post('kelas/{kelas}/atur-santri', [KelasController::class, 'aturSantri'])->name('kelas.atur-santri');

            // ── Ekstrakurikuler ───────────────────────────────────────────
            Route::get('ekstrakurikuler',  [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'index'])->name('ekstrakurikuler.index');
            Route::post('ekstrakurikuler', [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'store'])->name('ekstrakurikuler.store');
            Route::put('ekstrakurikuler/{ekstrakurikuler}',    [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'update'])->name('ekstrakurikuler.update');
            Route::delete('ekstrakurikuler/{ekstrakurikuler}', [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'destroy'])->name('ekstrakurikuler.destroy');
            Route::get('ekstrakurikuler/{ekstrakurikuler}/anggota',  [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'anggota'])->name('ekstrakurikuler.anggota');
            Route::post('ekstrakurikuler/{ekstrakurikuler}/anggota', [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'simpanAnggota'])->name('ekstrakurikuler.anggota.simpan');
            Route::post('ekstrakurikuler/{ekstrakurikuler}/anggota/cocokkan', [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'cocokkanNama'])->name('ekstrakurikuler.anggota.cocokkan');
            Route::get('ekstrakurikuler/{ekstrakurikuler}/monitoring', [\App\Http\Controllers\Superadmin\EkstrakurikulerController::class, 'monitoring'])->name('ekstrakurikuler.monitoring');

            // ── Jurnal Mengajar (monitoring absensi santri) ───────────────
            Route::get('jurnal-mengajar', [JurnalMengajarController::class, 'index'])->name('jurnal.index');

            // ── Laporan (pembelajaran, tahfidz, tahsin) ───────────────────
            Route::get('laporan', [EducationLaporanController::class, 'index'])->name('laporan.index');
            Route::get('laporan/tahfidz', [EducationLaporanController::class, 'tahfidz'])->name('laporan.tahfidz');
            Route::get('laporan/tahsin', [EducationLaporanController::class, 'tahsin'])->name('laporan.tahsin');
            // Rekap bulanan kehadiran santri di pembelajaran (bukan jurnal guru).
            Route::get('laporan/kehadiran-santri', [EducationLaporanController::class, 'kehadiranSantri'])->name('laporan.kehadiran-santri');
            // Rekap berapa kali guru mengajar tahfidz & tahsin (harian/mingguan/bulanan).
            Route::get('laporan/mengajar-quran', [EducationLaporanController::class, 'mengajarQuran'])->name('laporan.mengajar-quran');
            Route::get('laporan/ujian', [EducationLaporanController::class, 'ujian'])->name('laporan.ujian');

            // ── Smart Tahfidz (hub + setting penilaian) ───────────────────
            Route::get('tahfidz', [EducationTahfidzController::class, 'index'])->name('tahfidz.index');
            Route::put('tahfidz/setting', [EducationTahfidzController::class, 'updateSetting'])->name('tahfidz.setting');
            Route::post('tahfidz/generate-jadwal', [EducationTahfidzController::class, 'generateJadwal'])->name('tahfidz.generate-jadwal');
            Route::get('tahfidz/sinkron-hafalan', [EducationTahfidzController::class, 'sinkronisasiIndex'])->name('tahfidz.sinkron-hafalan');
            Route::post('tahfidz/sinkronisasi', [EducationTahfidzController::class, 'sinkronisasi'])->name('tahfidz.sinkronisasi');
            // Koreksi pencapaian walau santri sudah setoran (bangun ulang dari riwayat).
            Route::post('tahfidz/koreksi-pencapaian', [EducationTahfidzController::class, 'koreksiPencapaian'])->name('tahfidz.koreksi-pencapaian');
            // Reset pencapaian (massal) — jurnal setoran tetap utuh.
            Route::post('tahfidz/reset-pencapaian', [EducationTahfidzController::class, 'resetPencapaian'])->name('tahfidz.reset-pencapaian');

            // ── Monitoring Tahfidz (progres hafalan santri) ───────────────
            Route::get('tahfidz-monitoring', [MonitoringTahfidzController::class, 'index'])->name('tahfidz-monitoring.index');
            Route::get('tahfidz-monitoring/{santri}', [MonitoringTahfidzController::class, 'detail'])->name('tahfidz-monitoring.detail');
            // Override superadmin saat data pencapaian tidak sesuai kenyataan
            // (tombol tasmi' muncul/tidak muncul keliru). Semua berjejak.
            Route::post('tahfidz-monitoring/{santri}/hitung-ulang',
                [MonitoringTahfidzController::class, 'hitungUlang'])->name('tahfidz-monitoring.hitung-ulang');
            Route::post('tahfidz-monitoring/{santri}/status-juz',
                [MonitoringTahfidzController::class, 'setStatusJuz'])->name('tahfidz-monitoring.status-juz');
            Route::post('tahfidz-monitoring/{santri}/lepas-kunci',
                [MonitoringTahfidzController::class, 'lepasKunciJuz'])->name('tahfidz-monitoring.lepas-kunci');
            Route::post('tahfidz-monitoring/tasmi/{tugasTasmi}/batal',
                [MonitoringTahfidzController::class, 'batalkanTasmi'])->name('tahfidz-monitoring.tasmi-batal');

            // ── Materi Tahsin (setting per level) ─────────────────────────
            Route::get('tahsin', [EducationTahsinController::class, 'index'])->name('tahsin.index');
            Route::post('tahsin/generate-jadwal', [EducationTahsinController::class, 'generateJadwal'])->name('tahsin.generate-jadwal');
            Route::get('materi-tahsin',           [MateriTahsinController::class, 'index'])->name('materi-tahsin.index');
            Route::post('materi-tahsin',          [MateriTahsinController::class, 'store'])->name('materi-tahsin.store');
            Route::put('materi-tahsin/{materi}',  [MateriTahsinController::class, 'update'])->name('materi-tahsin.update');
            Route::delete('materi-tahsin/{materi}', [MateriTahsinController::class, 'destroy'])->name('materi-tahsin.destroy');

            // ── Monitoring Tahsin (progres level & materi santri) ─────────
            Route::get('tahsin-monitoring', [MonitoringTahsinController::class, 'index'])->name('tahsin-monitoring.index');
            Route::get('tahsin-monitoring/{santri}', [MonitoringTahsinController::class, 'detail'])->name('tahsin-monitoring.detail');

            // ── HASIL UJIAN QUR'AN (tasmi' & tasnif) — kendali superadmin ──
            // Satu tempat untuk melihat SELURUH hasil, menanggapinya, dan
            // mencetak sertifikatnya; sebelumnya hasil hanya terlihat per
            // penguji di PWA atau per santri di monitoring.
            Route::get('hasil-ujian-quran',
                [HasilUjianQuranController::class, 'index'])->name('hasil-ujian-quran.index');
            Route::post('hasil-ujian-quran/{jenis}/{id}/masukan',
                [HasilUjianQuranController::class, 'beriMasukan'])
                ->whereIn('jenis', ['tasmi', 'tasnif'])->name('hasil-ujian-quran.masukan');
            Route::post('hasil-ujian-quran/{jenis}/{id}/batal',
                [HasilUjianQuranController::class, 'batalkan'])
                ->whereIn('jenis', ['tasmi', 'tasnif'])->name('hasil-ujian-quran.batal');
            Route::get('hasil-ujian-quran/{jenis}/{id}/sertifikat',
                [HasilUjianQuranController::class, 'sertifikat'])
                ->whereIn('jenis', ['tasmi', 'tasnif'])->name('hasil-ujian-quran.sertifikat');
            Route::post('tahsin-monitoring/tasnif/{tugasTasnif}/batal',
                [MonitoringTahsinController::class, 'batalkanTasnif'])->name('tahsin-monitoring.tasnif-batal');
        });

        // ══════════════ SMART HABBIT ══════════════
        Route::prefix('smart-habbit')->name('smart-habbit.')->group(function () {
            // Setting Smart Controlling
            Route::get('controlling', [ControllingSettingController::class, 'index'])->name('controlling.index');
            Route::post('controlling/periode', [ControllingSettingController::class, 'periodeStore'])->name('controlling.periode.store');
            Route::post('controlling/periode/{periode}/activate', [ControllingSettingController::class, 'periodeActivate'])->name('controlling.periode.activate');
            Route::post('controlling/periode/{periode}/duplikat', [ControllingSettingController::class, 'periodeDuplikat'])->name('controlling.periode.duplikat');
            // Sakelar "mulai sungguhan" (T6) — tidak menyalakan pengiriman apa pun.
            Route::post('controlling/periode/{periode}/uji', [ControllingSettingController::class, 'periodeUji'])->name('controlling.periode.uji');
            Route::delete('controlling/periode/{periode}', [ControllingSettingController::class, 'periodeDestroy'])->name('controlling.periode.destroy');
            Route::post('controlling/kegiatan', [ControllingSettingController::class, 'kegiatanStore'])->name('controlling.kegiatan.store');
            Route::put('controlling/kegiatan/{kegiatan}', [ControllingSettingController::class, 'kegiatanUpdate'])->name('controlling.kegiatan.update');
            Route::delete('controlling/kegiatan/{kegiatan}', [ControllingSettingController::class, 'kegiatanDestroy'])->name('controlling.kegiatan.destroy');
            Route::post('controlling/jadwal', [ControllingSettingController::class, 'jadwalStore'])->name('controlling.jadwal.store');
            Route::delete('controlling/jadwal/{jadwal}', [ControllingSettingController::class, 'jadwalDestroy'])->name('controlling.jadwal.destroy');
            // Papan sesi kegiatan santri (T2/T4): yang dibaca di sini adalah
            // sesi yang TIDAK terlaksana & TIDAK lengkap — ukuran kedisiplinan
            // pengurus, bukan bahan untuk mengalpha santri.
            Route::get('controlling/sesi', [ControllingSesiController::class, 'index'])->name('controlling.sesi.index');
            Route::get('controlling/sesi/{sesi}', [ControllingSesiController::class, 'detail'])->name('controlling.sesi.detail');
            Route::post('controlling/sesi/buka', [ControllingSesiController::class, 'buka'])->name('controlling.sesi.buka');
            Route::post('controlling/sesi/tiadakan', [ControllingSesiController::class, 'tiadakan'])->name('controlling.sesi.tiadakan');
            Route::post('controlling/sesi/{sesi}/tutup', [ControllingSesiController::class, 'tutup'])->name('controlling.sesi.tutup');
            Route::post('controlling/sesi/{sesi}/buka-ulang', [ControllingSesiController::class, 'bukaUlang'])->name('controlling.sesi.buka-ulang');
            Route::post('controlling/sesi/{sesi}/tandai', [ControllingSesiController::class, 'tandai'])->name('controlling.sesi.tandai');

            // Petugas absen kegiatan (kunci perangkat per lingkup)
            Route::post('controlling/petugas', [ControllingSettingController::class, 'petugasStore'])->name('controlling.petugas.store');
            Route::put('controlling/petugas/{petugas}', [ControllingSettingController::class, 'petugasUpdate'])->name('controlling.petugas.update');
            Route::post('controlling/petugas/{petugas}/kunci', [ControllingSettingController::class, 'petugasKunci'])->name('controlling.petugas.kunci');
            Route::delete('controlling/petugas/{petugas}', [ControllingSettingController::class, 'petugasDestroy'])->name('controlling.petugas.destroy');
            // Kiosk scan (web admin)
            Route::get('controlling/scan', [ControllingSettingController::class, 'scanPage'])->name('controlling.scan');
            Route::post('controlling/scan', [ControllingSettingController::class, 'scanSubmit'])->name('controlling.scan.submit');
            // Kartu santri ber-barcode (NIP)
            Route::get('controlling/kartu', [ControllingSettingController::class, 'kartu'])->name('controlling.kartu');
            Route::get('controlling/barcode/{nip}', [ControllingSettingController::class, 'barcode'])->name('controlling.barcode');
            // Rekap controlling (per santri & per kegiatan) + detail harian per sesi
            Route::get('controlling/rekap', [ControllingRekapController::class, 'index'])->name('controlling.rekap');
            Route::get('controlling/harian', [ControllingRekapController::class, 'harian'])->name('controlling.harian');

            // Smart Eksekusi + Monitor Outbox
            Route::get('eksekusi', [SmartEksekusiController::class, 'index'])->name('eksekusi.index');
            Route::post('eksekusi', [SmartEksekusiController::class, 'store'])->name('eksekusi.store');
            Route::get('outbox', [SmartEksekusiController::class, 'outbox'])->name('outbox.index');
            Route::post('outbox/{outbox}/retry', [SmartEksekusiController::class, 'retry'])->name('outbox.retry');
            Route::post('sync-kode', [SmartEksekusiController::class, 'syncKode'])->name('sync-kode');
        });

        // ── GURU PIKET (penilaian kinerja keliling) ───────────────────
        Route::prefix('piket')->name('piket.')->group(function () {
            // Tahap 2 — Rubrik kategori penilaian
            Route::get('kategori',               [PiketKategoriController::class, 'index'])->name('kategori.index');
            Route::post('kategori',              [PiketKategoriController::class, 'store'])->name('kategori.store');
            Route::put('kategori/{kategori}',    [PiketKategoriController::class, 'update'])->name('kategori.update');
            Route::delete('kategori/{kategori}', [PiketKategoriController::class, 'destroy'])->name('kategori.destroy');

            // Tahap 3 — Penunjukan piket harian
            Route::get('jadwal',             [PiketJadwalController::class, 'index'])->name('jadwal.index');
            Route::post('jadwal',            [PiketJadwalController::class, 'store'])->name('jadwal.store');
            Route::post('jadwal-rentang',    [PiketJadwalController::class, 'storeRentang'])->name('jadwal.rentang');
            Route::delete('jadwal/{jadwal}', [PiketJadwalController::class, 'destroy'])->name('jadwal.destroy');
            // Tahap 7 — peninjauan sanggah penilaian
            Route::get('sanggah',                  [PiketSanggahController::class, 'index'])->name('sanggah.index');
            Route::post('sanggah/{penilaian}/tinjau', [PiketSanggahController::class, 'tinjau'])->name('sanggah.tinjau');
        });
    });