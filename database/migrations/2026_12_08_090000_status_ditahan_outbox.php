<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Status `ditahan` untuk antrean keluar: WA wali & RamahAnak.
 *
 * Sebelum ini, "integrasi dimatikan" hanya berarti job-nya tidak di-dispatch —
 * barisnya tetap lahir berstatus `pending`. Akibatnya terukur di produksi
 * 8 Des 2026: 3.087 baris `outbox_laporan` menumpuk sejak 31 Agu (2.937 absensi,
 * 148 guru_sync, 2 santri_sync) sementara `RAMAHANAK_ENABLED=false`. Dan
 * `ramahanak:flush` memproses `pending,failed` tanpa batas umur — jadi satu
 * perintah setelah sakelarnya dinyalakan akan mengirim tiga bulan kejadian
 * sekaligus ke sistem yang belum siap menerimanya.
 *
 * `pending` dan `ditahan` memang beda arti, dan perbedaannya penting:
 *   pending : sudah boleh terkirim, sedang menunggu antrean/percobaan ulang.
 *   ditahan : SENGAJA belum boleh terkirim karena integrasinya dipending.
 *
 * Yang menahan bukan daftar status di `ramahanak:flush` (itu bisa ditimpa
 * `--status`), melainkan keadaan barisnya sendiri. Melepasnya butuh perintah
 * tersendiri yang berpratinjau: `ramahanak:lepas`.
 *
 * Aditif: enum hanya ditambah, tidak ada nilai lama yang hilang, dan tidak ada
 * baris yang diubah oleh migrasi ini. Pemindahan 3.087 baris `pending` menjadi
 * `ditahan` dikerjakan terpisah lewat `ramahanak:tahan` — perubahan data
 * sebanyak itu harus dilihat dan dipratinjau manusia, bukan ikut hanyut
 * dalam langkah deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE outbox_laporan MODIFY status
            ENUM('pending','sent','failed','duplicate','ditahan') NOT NULL DEFAULT 'pending'");

        DB::statement("ALTER TABLE wa_outbox MODIFY status
            ENUM('pending','sent','failed','skipped','ditahan') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        // Nilai `ditahan` harus pergi sebelum enum-nya menyusut, kalau tidak
        // MySQL mengubahnya menjadi string kosong tanpa bilang apa-apa.
        DB::table('outbox_laporan')->where('status', 'ditahan')->update(['status' => 'pending']);
        DB::table('wa_outbox')->where('status', 'ditahan')->update(['status' => 'pending']);

        DB::statement("ALTER TABLE outbox_laporan MODIFY status
            ENUM('pending','sent','failed','duplicate') NOT NULL DEFAULT 'pending'");

        DB::statement("ALTER TABLE wa_outbox MODIFY status
            ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending'");
    }
};
