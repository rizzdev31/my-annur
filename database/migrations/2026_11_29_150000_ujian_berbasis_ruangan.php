<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UJIAN SEKOLAH — dari berbasis KELAS menjadi berbasis RUANGAN.
 *
 * ── Kenapa dirombak ─────────────────────────────────────────────────────
 * Rancangan awal menjadikan KELAS sebagai satuan: satu sesi = satu kelas,
 * dan `ruangan` hanya label teks. Daftar santrinya pun diturunkan dari
 * `kelas_id`. Akibatnya pola ujian yang paling lazim tidak bisa diungkapkan
 * sama sekali: satu ruang berisi campuran santri dari beberapa kelas, duduk
 * berselang-seling supaya tidak bersebelahan dengan teman sekelasnya.
 *
 * Aman dirombak karena fiturnya belum terpakai: terukur 29 Nov 2026 di
 * server ada 1 paket ujian dengan 0 sesi. Tidak ada data yang perlu
 * dimigrasi, dan `kelas_id` tetap dipertahankan (nullable) supaya sesi
 * gaya lama — satu kelas utuh satu ruang — tetap sah.
 *
 * ── Yang TIDAK berubah ──────────────────────────────────────────────────
 * Keputusan struktural aslinya tetap: satu sesi ujian tetap diwujudkan
 * sebagai baris `jadwal_mengajar` berlaku sehari atas nama penjaga,
 * sehingga absensi mengajar, JP, inval, laporan, dan kinerja ikut bekerja
 * tanpa ditulis ulang. Yang berubah hanya ASAL daftar santrinya dan
 * jumlah penjaga yang mungkin.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Ruangan ───────────────────────────────────────────────────
        if (!Schema::hasTable('ujian_ruangan')) {
            Schema::create('ujian_ruangan', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ujian_id')->constrained('ujian')->cascadeOnDelete();
                $t->string('nama', 60);                 // "Ruang 1", "Lab IPA"
                $t->unsignedSmallInteger('kapasitas')->default(20);
                $t->string('lokasi', 100)->nullable();  // "Gedung A lantai 2"
                $t->unsignedSmallInteger('urutan')->default(0);
                $t->timestamps();

                $t->unique(['ujian_id', 'nama']);
                $t->index(['ujian_id', 'urutan']);
            });
        }

        // ── 2. Peserta: santri ditempatkan ke ruang ──────────────────────
        /**
         * Penempatan berlaku untuk SELURUH paket ujian, bukan per sesi:
         * santri duduk di kursi yang sama sampai ujian selesai. Itu yang
         * paling mudah bagi pengawas (denah sekali cetak) dan bagi santri
         * (tidak perlu mengecek ruang tiap pagi).
         */
        if (!Schema::hasTable('ujian_peserta')) {
            Schema::create('ujian_peserta', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ujian_id')->constrained('ujian')->cascadeOnDelete();
                $t->foreignId('ujian_ruangan_id')->constrained('ujian_ruangan')->cascadeOnDelete();
                $t->foreignId('santri_id')->constrained('santri')->cascadeOnDelete();
                // Kelas asalnya DISIMPAN, bukan dibaca ulang dari kelas_santri:
                // santri yang pindah kelas di tengah ujian tidak boleh membuat
                // denah tempat duduk yang sudah dicetak jadi salah.
                $t->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
                $t->unsignedSmallInteger('nomor_kursi')->nullable();
                $t->timestamps();

                $t->unique(['ujian_id', 'santri_id'], 'ujian_peserta_unik');
                $t->index(['ujian_ruangan_id', 'nomor_kursi']);
            });
        }

        // ── 3. Sesi: ditambah ruangan, kelas jadi opsional ───────────────
        Schema::table('ujian_sesi', function (Blueprint $t) {
            if (!Schema::hasColumn('ujian_sesi', 'ujian_ruangan_id')) {
                $t->foreignId('ujian_ruangan_id')->nullable()->after('ujian_id')
                  ->constrained('ujian_ruangan')->cascadeOnDelete();
            }
        });

        // kelas_id boleh kosong untuk sesi berbasis ruang campuran.
        DB::statement('ALTER TABLE ujian_sesi MODIFY kelas_id BIGINT UNSIGNED NULL');

        // Kunci unik lama mengandaikan kelas selalu ada. Diganti kunci ruang:
        // satu ruang tidak boleh dipakai dua sesi pada jam yang sama.
        //
        // Indeks `kelas_id` dibuat LEBIH DULU, dan itu wajib: kunci unik lama
        // berawalan kelas_id, sehingga MySQL memakainya sebagai penopang kunci
        // asing kelas_id. Menghapusnya tanpa pengganti ditolak dengan
        // "errno 1553: needed in a foreign key constraint".
        if (!$this->punyaIndeks('ujian_sesi', 'ujian_sesi_kelas_id_index')) {
            Schema::table('ujian_sesi', fn (Blueprint $t) => $t->index('kelas_id'));
        }

        $this->lepasIndeks('ujian_sesi', 'ujian_kelas_jam_unik');

        if (!$this->punyaIndeks('ujian_sesi', 'ujian_ruang_jam_unik')) {
            Schema::table('ujian_sesi', function (Blueprint $t) {
                $t->unique(['ujian_ruangan_id', 'tanggal', 'jam_mulai'], 'ujian_ruang_jam_unik');
            });
        }

        // ── 4. Penjaga: boleh lebih dari satu per sesi ───────────────────
        /**
         * `ujian_sesi.penjaga_id` DIPERTAHANKAN sebagai penjaga utama —
         * dialah yang jadwalnya membawa daftar santri, supaya absensi santri
         * tidak tercatat dua kali ketika satu ruang dijaga dua orang.
         * Penjaga tambahan tetap mendapat jadwal sendiri (jadi absensi dan
         * JP-nya terhitung) tetapi tanpa roster santri.
         */
        if (!Schema::hasTable('ujian_sesi_penjaga')) {
            Schema::create('ujian_sesi_penjaga', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ujian_sesi_id')->constrained('ujian_sesi')->cascadeOnDelete();
                $t->foreignId('tenaga_pendidik_id')->constrained('tenaga_pendidik')->cascadeOnDelete();
                $t->boolean('is_utama')->default(false);
                // Snapshot tarif saat ditunjuk — pola yang sama dengan vakasi
                // ekskul & piket: tarif boleh berubah tanpa menggeser slip lama.
                $t->decimal('nominal_vakasi', 12, 2)->default(0);
                $t->boolean('vakasi_dibayar')->default(false);
                $t->unsignedBigInteger('dibayar_periode_id')->nullable();
                $t->timestamps();

                $t->unique(['ujian_sesi_id', 'tenaga_pendidik_id'], 'ujian_penjaga_unik');
                $t->index('dibayar_periode_id');
            });
        }

        // Jadwal ujian kini satu baris PER PENJAGA, bukan per sesi.
        $this->lepasIndeks('jadwal_mengajar', 'jadwal_mengajar_ujian_sesi_id_unique');
        Schema::table('jadwal_mengajar', function (Blueprint $t) {
            if (!Schema::hasColumn('jadwal_mengajar', 'ujian_bawa_roster')) {
                // Penanda: hanya jadwal inilah yang membawa daftar santri
                // ruangan. Tanpa penanda, dua penjaga di satu ruang akan
                // menghasilkan dua set absensi santri untuk orang yang sama.
                $t->boolean('ujian_bawa_roster')->default(false)->after('ujian_sesi_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('jadwal_mengajar', function (Blueprint $t) {
            if (Schema::hasColumn('jadwal_mengajar', 'ujian_bawa_roster')) {
                $t->dropColumn('ujian_bawa_roster');
            }
        });

        Schema::dropIfExists('ujian_sesi_penjaga');

        $this->lepasIndeks('ujian_sesi', 'ujian_ruang_jam_unik');
        Schema::table('ujian_sesi', function (Blueprint $t) {
            if (Schema::hasColumn('ujian_sesi', 'ujian_ruangan_id')) {
                $t->dropConstrainedForeignKey('ujian_ruangan_id');
            }
        });

        Schema::dropIfExists('ujian_peserta');
        Schema::dropIfExists('ujian_ruangan');

        // Kembalikan kunci lama hanya bila datanya memungkinkan.
        DB::table('ujian_sesi')->whereNull('kelas_id')->delete();
        DB::statement('ALTER TABLE ujian_sesi MODIFY kelas_id BIGINT UNSIGNED NOT NULL');
        Schema::table('ujian_sesi', function (Blueprint $t) {
            $t->unique(['kelas_id', 'tanggal', 'jam_mulai'], 'ujian_kelas_jam_unik');
        });
    }

    private function punyaIndeks(string $tabel, string $indeks): bool
    {
        return collect(DB::select("SHOW INDEX FROM `{$tabel}`"))
            ->pluck('Key_name')->contains($indeks);
    }

    /** Lepas indeks bila ada — namanya berbeda antar MySQL/MariaDB. */
    private function lepasIndeks(string $tabel, string $indeks): void
    {
        if ($this->punyaIndeks($tabel, $indeks)) {
            DB::statement("ALTER TABLE `{$tabel}` DROP INDEX `{$indeks}`");
        }
    }
};
