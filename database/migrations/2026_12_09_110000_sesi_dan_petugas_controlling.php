<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T2 — Sesi kegiatan & petugas absen.
 *
 * Sebelum ini, "kegiatan berjalan atau tidak" hanya bisa DITEBAK dari ada atau
 * tidaknya baris absensi — dan tebakan itulah yang membuat auto-alpha
 * menyamakan "tidak ada yang mengabsen" dengan "semua santri alpha". Dua hal
 * yang sama sekali berbeda. `controlling_sesi` membuat keduanya bisa
 * dinyatakan, mengikuti kebijakan yang sudah berlaku di pembelajaran
 * (SesiMengajarService): sesi tidak terlaksana menyalahkan prosesnya, bukan
 * orang yang tidak hadir.
 *
 *   terjadwal        → belum waktunya / belum dibuka
 *   berjalan         → petugas sudah membuka, form sedang diisi
 *   selesai          → ditutup; `tidak_lengkap` bila masih ada yang 'belum'
 *   tidak_terlaksana → windownya lewat tanpa pernah dibuka → NOL baris absensi
 *   ditiadakan       → dinyatakan tidak berjalan (ada alasannya)
 *
 * Petugasnya BUKAN akun baru (K5). Akun di tabel `santri` akan ikut terhitung
 * di `Santri::where('is_aktif',true)` di banyak tempat (jumlah santri jadi 170,
 * masuk roster, ikut tersinkron ke RamahAnak lewat NISN); akun `User`/guru
 * ditolak login PWA karena rolenya bukan `tenaga_pendidik` dan berujung "guru
 * palsu" yang masuk penggajian. Yang dipakai: halaman ber-kunci-perangkat per
 * lingkup, kuncinya di DB agar rotasi = satu tombol, bukan deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Petugas absen (kunci perangkat per lingkup) ────────────────────
        Schema::create('controlling_petugas', function (Blueprint $t) {
            $t->id();
            $t->string('nama');                        // mis. "Asrama Putri — HP Pengurus"
            $t->enum('lingkup', ['putra', 'putri', 'semua'])->default('putra');

            // sha256 dari kunci acak, BUKAN bcrypt: pencarian harus satu query
            // (kunci dibawa setiap ketukan). Bukan kata sandi manusia — 40
            // karakter acak — jadi tidak ada yang bisa ditebak dari hashnya.
            $t->char('token_hash', 64)->unique();

            $t->string('keterangan')->nullable();
            $t->boolean('is_aktif')->default(true);
            $t->timestamp('terakhir_dipakai')->nullable();
            $t->timestamps();
            $t->index(['lingkup', 'is_aktif']);
        });

        // ── Kapan sesi boleh dibuka & sampai kapan ─────────────────────────
        Schema::table('controlling_kegiatan', function (Blueprint $t) {
            // Window kini milik manusia (K2), jadi yang tersisa dari jam jadwal
            // adalah PAGARNYA: subuh tidak boleh dibuka jam 10 pagi.
            $t->unsignedSmallInteger('toleransi_buka_menit')->default(30)->after('sasaran_nilai');
            $t->unsignedSmallInteger('batas_tutup_menit')->default(60)->after('toleransi_buka_menit');
            // CATATAN: `mode_window` (ketat/fleksibel) dari rancangan TIDAK
            // dibuat. Hanya satu mode yang hidup hari ini; kolom yang tidak
            // dibaca satu barispun kode hanya akan dipercaya orang lain nanti.
        });

        // ── Sesi: satu baris per (jadwal, tanggal) ─────────────────────────
        Schema::create('controlling_sesi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('periode_id')->constrained('controlling_periode')->cascadeOnDelete();
            $t->foreignId('jadwal_id')->constrained('controlling_jadwal')->cascadeOnDelete();
            $t->foreignId('kegiatan_id')->constrained('controlling_kegiatan')->cascadeOnDelete();
            $t->date('tanggal');

            // Lingkup DISTEMPEL dari kegiatan saat sesi lahir — sama alasannya
            // dengan `is_uji`: sesi yang sudah terjadi tidak boleh berubah
            // artinya karena lingkup kegiatannya diperbaiki bulan depan.
            $t->enum('lingkup', ['putra', 'putri', 'semua'])->default('semua');

            $t->enum('status', ['terjadwal', 'berjalan', 'selesai', 'tidak_terlaksana', 'ditiadakan'])
                ->default('terjadwal');

            $t->timestamp('dibuka_pada')->nullable();
            $t->timestamp('ditutup_pada')->nullable();
            $t->foreignId('dibuka_oleh_petugas_id')->nullable()
                ->constrained('controlling_petugas')->nullOnDelete();
            // 'petugas:Asrama Putri' | 'admin:Rizal' — dalam bentuk yang masih
            // terbaca setelah baris petugasnya dihapus atau kuncinya dirotasi.
            $t->string('dibuka_oleh')->nullable();
            // 'petugas:12' | 'admin:Rizal' | 'sistem' — siapa yang menutup,
            // karena tutup paksa oleh admin melahirkan alpha dan itu harus berjejak.
            $t->string('ditutup_oleh')->nullable();

            // Roster dibekukan saat sesi dibuka: kelengkapan dihitung terhadap
            // angka ini, bukan terhadap jumlah santri hari ini.
            $t->unsignedSmallInteger('jumlah_peserta')->nullable();

            $t->boolean('tidak_lengkap')->default(false);
            $t->string('alasan_ditiadakan')->nullable();
            $t->boolean('is_uji')->default(false);
            $t->timestamps();

            $t->unique(['jadwal_id', 'tanggal']);
            $t->index(['tanggal', 'status']);
            $t->index(['is_uji', 'tanggal']);
            $t->index(['lingkup', 'tanggal']);
        });

        // ── Absensi: milik sesi, dan punya status 'belum' ──────────────────
        Schema::table('controlling_absensi', function (Blueprint $t) {
            $t->foreignId('sesi_id')->nullable()->after('jadwal_id')
                ->constrained('controlling_sesi')->cascadeOnDelete();
            // Dari mana baris ini: form petugas / barcode (T7) / sistem / koreksi admin.
            $t->enum('sumber', ['form', 'barcode', 'auto', 'koreksi'])->default('barcode')->after('petugas');
            $t->foreignId('ditandai_oleh_petugas_id')->nullable()->after('sumber')
                ->constrained('controlling_petugas')->nullOnDelete();
        });

        // 'belum' = peserta sudah ada di roster tapi BELUM disentuh manusia.
        // Inti K4: tidak ada yang dianggap hadir sebelum ada yang menekan.
        // 'sakit' = fakta yang sudah tercatat di Smart Health, bukan dugaan.
        DB::statement("ALTER TABLE controlling_absensi
            MODIFY status ENUM('belum','hadir','telat','izin','sakit','alpha') NOT NULL DEFAULT 'belum'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE controlling_absensi
            MODIFY status ENUM('hadir','telat','alpha','izin') NOT NULL");

        Schema::table('controlling_absensi', function (Blueprint $t) {
            $t->dropConstrainedForeignId('ditandai_oleh_petugas_id');
            $t->dropColumn('sumber');
            $t->dropConstrainedForeignId('sesi_id');
        });

        Schema::dropIfExists('controlling_sesi');

        Schema::table('controlling_kegiatan', function (Blueprint $t) {
            $t->dropColumn(['toleransi_buka_menit', 'batas_tutup_menit']);
        });

        Schema::dropIfExists('controlling_petugas');
    }
};
