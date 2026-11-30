<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sejak kapan sebuah potongan berlaku.
 *
 * Tanpa kolom ini, potongan tidak punya awal: ia ikut periode MANA PUN yang
 * dihitung. Di sistem ini tidak ada satu pun periode yang terkunci — November
 * 2026 sudah punya 52 slip tapi `dikunci_pada` masih kosong — jadi menambah
 * pinjaman hari ini lalu menghitung ulang November akan memotongnya MUNDUR
 * dari slip yang sudah terbit, tanpa ada yang meminta.
 *
 * Null = berlaku sejak kapan pun. Itu nilai untuk 169 baris yang sudah ada,
 * supaya perilakunya persis seperti sebelumnya dan tidak ada slip lama yang
 * berubah angkanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('potongan_guru', function (Blueprint $t) {
            $t->date('mulai_tanggal')->nullable()->after('total_tagihan');
        });
    }

    public function down(): void
    {
        Schema::table('potongan_guru', fn (Blueprint $t) => $t->dropColumn('mulai_tanggal'));
    }
};
