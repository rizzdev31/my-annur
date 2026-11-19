<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengumuman bersasaran: personal (santri tertentu), kelas, atau jenjang.
 *
 * ── Kenapa ──────────────────────────────────────────────────────────────
 * Tabel `pengumuman` selama ini satu kantong untuk SEMUA pembaca, dan kedua
 * pintunya membaca kumpulan yang sama persis tanpa saringan:
 *
 *   PengumumanApiController::aktif()   → aplikasi/PWA guru
 *   MonitorController::pengumuman()    → PWA santri/wali
 *
 * Akibatnya notulensi rapat guru — yang diterbitkan lewat tombol "Jadikan
 * Pengumuman" di layar Absensi Kegiatan dengan sumber_tipe
 * 'notulensi_kegiatan' — ikut muncul di pop-up pengumuman WALI SANTRI.
 * Bukan dugaan: kedua controller memakai query yang sama (`aktif()->terurut()`)
 * dan tidak satu pun menyaring pembacanya.
 *
 * Kolom `sasaran` menutup celah itu sekaligus menjadi fondasi pengumuman
 * khusus yang diminta: informasi yang tidak untuk semua kelas dan tidak
 * untuk semua santri.
 *
 * ── Pengisian data lama ─────────────────────────────────────────────────
 * Baris lama diisi 'umum' supaya perilakunya PERSIS seperti sekarang —
 * kecuali notulensi kegiatan, yang dipindah ke 'guru'. Itu satu-satunya
 * perubahan perilaku yang disengaja di migrasi ini, dan arahnya menutup
 * kebocoran, bukan membuka.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pengumuman', 'sasaran')) {
            Schema::table('pengumuman', function (Blueprint $t) {
                // umum   : semua pembaca (perilaku lama)
                // guru   : hanya aplikasi/PWA guru
                // santri : semua santri, tanpa penyaringan lebih lanjut
                // khusus : hanya penerima di `pengumuman_penerima`
                $t->string('sasaran', 10)->default('umum')->after('aktif');
                // Kapan pemberitahuan ke wali sudah dikirim. Tanpa penanda ini,
                // setiap penyuntingan pengumuman akan mengirim notifikasi lagi
                // ke seluruh sasaran — satu salah ketik pada tagihan berarti
                // puluhan wali menerima dering kedua untuk hal yang sama.
                $t->timestamp('diberitahukan_pada')->nullable()->after('sasaran');
                $t->index(['sasaran', 'aktif']);
            });

            // Notulensi rapat guru bukan konsumsi wali santri.
            DB::table('pengumuman')
                ->where('sumber_tipe', 'notulensi_kegiatan')
                ->update(['sasaran' => 'guru']);
        }

        if (!Schema::hasTable('pengumuman_penerima')) {
            Schema::create('pengumuman_penerima', function (Blueprint $t) {
                $t->id();
                $t->foreignId('pengumuman_id')->constrained('pengumuman')->cascadeOnDelete();

                // santri | kelas | jenjang — satu baris satu sasaran, dan satu
                // pengumuman boleh punya campuran ketiganya (mis. "kelas VII A
                // + tiga santri tertentu").
                $t->string('tipe', 10);

                $t->foreignId('santri_id')->nullable()->constrained('santri')->cascadeOnDelete();
                $t->foreignId('kelas_id')->nullable()->constrained('kelas')->cascadeOnDelete();
                // 'smp' | 'ma'. Jenjang TIDAK punya kolom sendiri di tabel santri;
                // ia diturunkan dari tingkat kelas sekolah, jadi di sini disimpan
                // sebagai label, bukan relasi.
                $t->string('jenjang', 5)->nullable();

                $t->timestamps();

                $t->index(['pengumuman_id', 'tipe']);
                $t->index('santri_id');
                $t->index('kelas_id');
            });
        }

        if (!Schema::hasTable('pengumuman_dibaca')) {
            Schema::create('pengumuman_dibaca', function (Blueprint $t) {
                $t->id();
                $t->foreignId('pengumuman_id')->constrained('pengumuman')->cascadeOnDelete();
                $t->foreignId('santri_id')->constrained('santri')->cascadeOnDelete();
                $t->timestamp('dibaca_pada');
                $t->timestamps();

                // Satu santri satu tanda baca per pengumuman. Unik di DB, bukan
                // hanya dijaga kode: pintunya bisa dipanggil berkali-kali dari
                // beberapa tab sekaligus.
                $t->unique(['pengumuman_id', 'santri_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pengumuman_dibaca');
        Schema::dropIfExists('pengumuman_penerima');

        if (Schema::hasColumn('pengumuman', 'sasaran')) {
            Schema::table('pengumuman', function (Blueprint $t) {
                $t->dropIndex(['sasaran', 'aktif']);
                $t->dropColumn(['sasaran', 'diberitahukan_pada']);
            });
        }
    }
};
