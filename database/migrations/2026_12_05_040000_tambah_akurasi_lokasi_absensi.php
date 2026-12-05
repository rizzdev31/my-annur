<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rekam AKURASI fix GPS (meter) saat check-in & check-out.
 *
 * Tanpa kolom ini, fix ±5 meter dan fix ±2 kilometer tersimpan sama persis:
 * hanya sepasang lat/lng. Akibatnya satu HP yang selama dua bulan mengembalikan
 * posisi cache yang beku (koordinat identik 15x, meleset 734 m) tidak bisa
 * dibedakan dari absen yang sah — masalahnya baru ketemu setelah dibandingkan
 * manual dengan guru lain.
 *
 * `akurasi_*` = radius keyakinan yang dilaporkan peramban (coords.accuracy).
 * Nullable: absen lama tidak punya nilainya, dan absen lewat WiFi memang tak
 * punya fix GPS sama sekali.
 */
return new class extends Migration
{
    /**
     * `validasi_lokasi` adalah ENUM, jadi keadaan baru WAJIB didaftarkan di sini.
     * Tanpa ini MySQL menolak (atau memotong diam-diam) nilai 'akurasi_rendah'.
     * Keadaan ini sengaja dipisah dari 'invalid': "fix GPS-nya tak bisa dipakai"
     * beda sebab dan beda penanganannya dari "guru memang di luar area".
     */
    private const ENUM_LAMA = "'valid_koordinat','valid_wifi','valid_dinas_luar',"
        . "'valid_izin','invalid','bypass_admin','tidak_diperiksa'";

    private const ENUM_BARU = self::ENUM_LAMA . ",'akurasi_rendah'";

    public function up(): void
    {
        Schema::table('absensi_harian', function (Blueprint $table) {
            $table->decimal('akurasi_masuk', 8, 2)->nullable()->after('lng_masuk');
            $table->decimal('akurasi_pulang', 8, 2)->nullable()->after('lng_pulang');
        });

        DB::statement("ALTER TABLE absensi_harian MODIFY COLUMN validasi_lokasi ENUM("
            . self::ENUM_BARU . ") NOT NULL DEFAULT 'tidak_diperiksa'");
    }

    public function down(): void
    {
        // Baris yang memakai nilai baru dikembalikan ke 'invalid' lebih dulu,
        // kalau tidak ALTER-nya gagal di tengah jalan.
        DB::table('absensi_harian')->where('validasi_lokasi', 'akurasi_rendah')
            ->update(['validasi_lokasi' => 'invalid']);

        DB::statement("ALTER TABLE absensi_harian MODIFY COLUMN validasi_lokasi ENUM("
            . self::ENUM_LAMA . ") NOT NULL DEFAULT 'tidak_diperiksa'");

        Schema::table('absensi_harian', function (Blueprint $table) {
            $table->dropColumn(['akurasi_masuk', 'akurasi_pulang']);
        });
    }
};
