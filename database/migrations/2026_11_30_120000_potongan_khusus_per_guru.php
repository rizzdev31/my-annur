<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Potongan KHUSUS satu guru — di luar daftar jenis yang berlaku umum.
 *
 * Sebabnya: pinjaman pribadi di luar Simpan Pinjam. Hari ini satu-satunya
 * cara memotongnya adalah membuat `jenis_potongan` baru, dan jenis itu
 * langsung muncul sebagai baris bagi SELURUH guru — "Pinjaman Ustadz Fulan"
 * terpampang di formulir semua orang. Yang dibutuhkan adalah baris yang
 * hanya milik satu guru.
 *
 * Caranya tanpa tabel baru: `jenis_potongan_id` dibuat NULLABLE. Indeks unik
 * (jenis_potongan_id, tenaga_pendidik_id) tetap dipakai apa adanya karena
 * MySQL memperlakukan NULL sebagai nilai yang selalu berbeda — jadi satu guru
 * boleh punya BANYAK potongan khusus, sementara potongan berjenis tetap
 * dibatasi satu baris per jenis seperti semula.
 *
 * `total_tagihan` membuat potongan berhenti sendiri. Pinjaman itu terbatas:
 * Rp 3.000.000 dipotong Rp 300.000 sebulan harus berhenti di bulan ke-10.
 * Tanpa batas itu, satu-satunya pengingat adalah ingatan orang — dan proyek
 * ini sudah pernah memotong guru cuti sakit dua bulan berturut-turut tanpa
 * ada yang sadar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('potongan_guru', function (Blueprint $t) {
            // Nama sendiri; kosong berarti ikut nama jenisnya.
            $t->string('nama', 120)->nullable()->after('jenis_potongan_id');
            // Batas total. Null = potongan berulang tanpa akhir (voucher,
            // simpanan wajib) — perilaku lama, tidak berubah.
            $t->decimal('total_tagihan', 12, 2)->nullable()->after('nominal');
            $t->string('catatan', 255)->nullable()->after('total_tagihan');
        });

        // Dipisah: mengubah kolom yang dipakai indeks unik lebih aman
        // dijalankan sendiri, dan doctrine/dbal tidak dibutuhkan untuk
        // MODIFY mentah.
        Schema::disableForeignKeyConstraints();
        try {
            // FK-nya harus dilepas dulu — kolom yang ditunjuk foreign key
            // tidak bisa diubah tipenya selama FK masih terpasang.
            Schema::table('potongan_guru', function (Blueprint $t) {
                $t->dropForeign(['jenis_potongan_id']);
            });
        } catch (\Throwable $e) {
            // FK bisa saja bernama lain atau sudah tidak ada; lanjut.
        }

        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE potongan_guru MODIFY jenis_potongan_id BIGINT UNSIGNED NULL'
        );

        Schema::table('potongan_guru', function (Blueprint $t) {
            $t->foreign('jenis_potongan_id')->references('id')->on('jenis_potongan')->cascadeOnDelete();
        });
        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        // Baris khusus tidak punya jenis, jadi tidak ada nilai yang masuk akal
        // untuk mereka saat kolomnya dikembalikan NOT NULL. Dibuang — ia memang
        // data yang hanya ada karena fitur ini.
        \Illuminate\Support\Facades\DB::table('potongan_guru')->whereNull('jenis_potongan_id')->delete();

        Schema::disableForeignKeyConstraints();
        try {
            Schema::table('potongan_guru', fn (Blueprint $t) => $t->dropForeign(['jenis_potongan_id']));
        } catch (\Throwable $e) {
        }
        \Illuminate\Support\Facades\DB::statement(
            'ALTER TABLE potongan_guru MODIFY jenis_potongan_id BIGINT UNSIGNED NOT NULL'
        );
        Schema::table('potongan_guru', function (Blueprint $t) {
            $t->foreign('jenis_potongan_id')->references('id')->on('jenis_potongan')->cascadeOnDelete();
        });
        Schema::enableForeignKeyConstraints();

        Schema::table('potongan_guru', function (Blueprint $t) {
            $t->dropColumn(['nama', 'total_tagihan', 'catatan']);
        });
    }
};
