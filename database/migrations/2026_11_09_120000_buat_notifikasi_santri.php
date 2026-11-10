<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi untuk santri/wali.
 *
 * Tabel `notifikasi` yang sudah ada berkunci pada `users.id`, sedangkan
 * santri BUKAN user: ia punya tabel sendiri dengan kata sandi sendiri dan
 * masuk lewat penjaga Sanctum terpisah. Jadi tidak ada jalan menyelipkan
 * wali ke tabel lama tanpa memalsukan akun user untuk setiap santri —
 * yang berarti 167 akun bayangan yang bisa ikut terpilih di mana-mana.
 *
 * Bentuk kolomnya disengaja kembar dengan `notifikasi` supaya kedua lonceng
 * (admin/guru dan wali) berperilaku sama dan gampang dibaca berdampingan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifikasi_santri')) {
            return;
        }

        Schema::create('notifikasi_santri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santri')->cascadeOnDelete();
            $table->string('judul');
            $table->text('pesan');
            // Sejenis dengan kolom `tipe` di tabel notifikasi staf: dipakai
            // memilih ikon dan warna, bukan untuk logika.
            $table->string('tipe', 32)->default('pengumuman');
            $table->string('event_kode', 64)->nullable();
            $table->json('data')->nullable();
            $table->boolean('sudah_dibaca')->default(false);
            $table->timestamp('dibaca_pada')->nullable();
            $table->timestamps();

            // Dua pertanyaan yang ditanyakan tiap kali lonceng dibuka:
            // "ada yang belum dibaca?" dan "mana yang terbaru?".
            $table->index(['santri_id', 'sudah_dibaca']);
            $table->index(['santri_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi_santri');
    }
};
