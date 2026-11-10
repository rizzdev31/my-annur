<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tenaga_pendidik.nip  ->  tenaga_pendidik.nbm
 *
 * Pesantren Muhammadiyah memakai NBM (Nomor Baku Muhammadiyah), bukan NIP
 * (Nomor Induk Pegawai) yang istilah ASN. Kolomnya salah nama sejak awal.
 *
 * CATATAN PENTING — kolom `nip` juga ada di tabel `santri`, dan di sana ia
 * berisi NISN. Migrasi ini TIDAK menyentuh tabel itu; penyeragamannya
 * dikerjakan terpisah supaya satu migrasi tidak mengubah dua arti sekaligus.
 *
 * Nilainya dipindah apa adanya: renameColumn mempertahankan isi, indeks unik,
 * dan tipe kolom. Tidak ada data yang ditulis ulang, jadi tidak ada yang bisa
 * hilang — dan down() mengembalikannya persis.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tenaga_pendidik', 'nbm')) {
            return; // sudah pernah dijalankan
        }

        Schema::table('tenaga_pendidik', function (Blueprint $table) {
            $table->renameColumn('nip', 'nbm');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('tenaga_pendidik', 'nbm')) {
            return;
        }

        Schema::table('tenaga_pendidik', function (Blueprint $table) {
            $table->renameColumn('nbm', 'nip');
        });
    }
};
