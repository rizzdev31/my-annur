<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Setting Jenis Izin Santri — daftar izin yang boleh dipilih wali.
 *
 * Sebelum ini wali hanya punya dua pilihan di PWA: "Syar'i" dan
 * "Non-Syar'i", lalu mengarang sendiri alasannya di kotak teks. Hasilnya
 * terlihat di data: 46 dari 48 izin yang pernah masuk bertanda 'syari',
 * karena itu pilihan pertama dan tidak ada yang merasa salah memilihnya.
 * Jadi kolom `jenis` selama ini tidak memberi tahu apa pun, dan tidak ada
 * satu pun batas yang bisa ditegakkan: tidak ada nama izin, berarti tidak
 * ada yang bisa dihitung.
 *
 * Tabel ini memindahkan kebijakan dari kode ke DATA: superadmin menentukan
 * nama izin, kuotanya, satuannya, dan sejak kapan dihitung. Wali hanya bisa
 * memilih dari daftar itu.
 *
 * Kolom `jenis` enum lama TIDAK dihapus dan tetap diisi (dari `sifat`
 * jenis yang dipilih) — ia dibaca di ~20 tempat, termasuk roster absensi
 * santri, templat WA, dan laporan kehadiran. Yang berubah hanya dari mana
 * nilainya datang.
 *
 * Aditif. 48 izin lama dibiarkan tanpa jenis: kuota "terhitung sejak fitur
 * ini berjalan", jadi memetakan izin lama ke jenis baru akan membuat santri
 * langsung kehabisan kuota atas izin yang aturannya belum ada saat itu.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('jenis_izin_santri')) {
            Schema::create('jenis_izin_santri', function (Blueprint $t) {
                $t->id();
                $t->string('nama');
                $t->string('kode')->unique();
                $t->string('deskripsi')->nullable();   // kalimat bantu di layar wali

                // Menyuapi izin_santri.jenis — pembaca lama tidak perlu tahu
                // tabel ini ada.
                $t->enum('sifat', ['syari', 'non_syari'])->default('syari');

                // ── Kuota ────────────────────────────────────────────────
                // null = tanpa batas. Tidak semua izin boleh dibatasi:
                // kematian keluarga dan rujukan dokter tidak punya kuota.
                $t->unsignedSmallInteger('maks_per_periode')->nullable();
                $t->enum('satuan_kuota', ['pengajuan', 'hari'])->default('pengajuan');
                // sejak_berlaku = satu hitungan berjalan sejak berlaku_mulai,
                // tidak pernah di-reset. Inilah "max 3x terhitung dari
                // ketika fitur ini berjalan".
                $t->enum('basis_kuota', ['sejak_berlaku', 'tahun_ajaran', 'semester', 'bulan'])
                    ->default('sejak_berlaku');
                // Titik nol hitungan. Izin bertanggal sebelum ini tidak
                // dihitung — itu yang melindungi 48 baris lama.
                $t->date('berlaku_mulai');

                // ── Aturan pengajuan ─────────────────────────────────────
                $t->unsignedSmallInteger('maks_hari_per_izin')->nullable();
                // H-berapa harus diajukan. 0 = boleh mendadak (izin pulang
                // karena kakek meninggal tidak bisa menunggu H-3).
                $t->unsignedSmallInteger('min_hari_sebelumnya')->default(0);
                $t->boolean('butuh_lampiran')->default(false);
                $t->string('keterangan_lampiran')->nullable();

                // ── Siapa boleh memakai ──────────────────────────────────
                $t->boolean('boleh_wali')->default(true);   // tampil di PWA wali
                $t->boolean('boleh_guru')->default(true);   // tampil di app guru

                // Pintu darurat: satu jenis bebas-teks untuk izin mendadak
                // yang belum ada namanya di daftar. Ditandai supaya
                // superadmin bisa melihat mana yang sering dipakai dan
                // mengangkatnya jadi jenis sendiri.
                $t->boolean('is_lainnya')->default(false);

                $t->unsignedSmallInteger('urutan')->default(0);
                $t->boolean('is_aktif')->default(true);
                $t->timestamps();

                $t->index(['is_aktif', 'urutan']);
            });
        }

        Schema::table('izin_santri', function (Blueprint $t) {
            if (!Schema::hasColumn('izin_santri', 'jenis_izin_santri_id')) {
                // nullable: izin lama dan izin dari Smart Health yang belum
                // dipetakan tetap sah tanpa jenis.
                $t->foreignId('jenis_izin_santri_id')->nullable()->after('jenis')
                    ->constrained('jenis_izin_santri')->nullOnDelete();
            }
            if (!Schema::hasColumn('izin_santri', 'di_luar_kuota')) {
                // Klep pengecualian. Tanpa ini, kuota "max 3x" akan bertemu
                // keadaan darurat keempat dan satu-satunya jalan keluar
                // adalah menyuruh wali memilih jenis yang salah — yang
                // merusak data persis pada kejadian yang paling penting
                // untuk dicatat benar.
                $t->boolean('di_luar_kuota')->default(false)->after('jenis_izin_santri_id');
                $t->string('kuota_catatan')->nullable()->after('di_luar_kuota');
                $t->foreignId('kuota_dilepas_oleh')->nullable()->after('kuota_catatan')
                    ->constrained('users')->nullOnDelete();
            }
        });

        // ── Isi awal ────────────────────────────────────────────────────
        // Diturunkan dari 48 izin yang benar-benar masuk Agu–Des 2026,
        // bukan dari daftar karangan: kontrol/berobat gigi muncul 7 kali,
        // kematian keluarga 4 kali, keperluan sekolah (cap 3 jari, ijazah,
        // ujian, lomba) 8 kali. Semuanya bisa diubah superadmin di layar.
        if (DB::table('jenis_izin_santri')->count() === 0) {
            $now = now();
            $mulai = $now->toDateString();   // "terhitung dari fitur ini berjalan"

            $baris = [
                [
                    'nama' => 'Izin Pulang', 'kode' => 'PULANG', 'sifat' => 'non_syari',
                    'deskripsi' => 'Pulang ke rumah tanpa alasan syar’i. Dibatasi kuota.',
                    'maks_per_periode' => 3, 'satuan_kuota' => 'pengajuan', 'basis_kuota' => 'sejak_berlaku',
                    'maks_hari_per_izin' => 3, 'min_hari_sebelumnya' => 0,
                    'butuh_lampiran' => false, 'urutan' => 1,
                ],
                [
                    'nama' => 'Kontrol / Berobat', 'kode' => 'BEROBAT', 'sifat' => 'syari',
                    'deskripsi' => 'Periksa atau kontrol ke dokter, puskesmas, atau klinik.',
                    // Tanpa kuota, tapi wajib bukti: inilah jenis yang paling
                    // mudah dipakai untuk menyiasati kuota pulang.
                    'maks_per_periode' => null, 'maks_hari_per_izin' => 2, 'min_hari_sebelumnya' => 0,
                    'butuh_lampiran' => true,
                    'keterangan_lampiran' => 'Surat/kartu kontrol, resep, atau foto rujukan',
                    'urutan' => 2,
                ],
                [
                    'nama' => 'Keluarga Meninggal / Musibah', 'kode' => 'DUKA', 'sifat' => 'syari',
                    'deskripsi' => 'Kematian atau musibah pada keluarga.',
                    'maks_per_periode' => null, 'maks_hari_per_izin' => 4, 'min_hari_sebelumnya' => 0,
                    'urutan' => 3,
                ],
                [
                    'nama' => 'Keperluan Sekolah / Lomba', 'kode' => 'SEKOLAH', 'sifat' => 'syari',
                    'deskripsi' => 'Ujian luar, lomba, cap tiga jari, pengambilan ijazah, pendaftaran sekolah.',
                    'maks_per_periode' => null, 'maks_hari_per_izin' => 7, 'min_hari_sebelumnya' => 0,
                    'urutan' => 4,
                ],
                [
                    'nama' => 'Acara Keluarga', 'kode' => 'ACARA', 'sifat' => 'non_syari',
                    'deskripsi' => 'Hajatan, walimah, atau acara keluarga lain.',
                    'maks_per_periode' => 2, 'satuan_kuota' => 'pengajuan', 'basis_kuota' => 'sejak_berlaku',
                    'maks_hari_per_izin' => 2, 'min_hari_sebelumnya' => 0,
                    'urutan' => 5,
                ],
                [
                    'nama' => 'Sakit (Poskestren)', 'kode' => 'SAKIT_POSKESTREN', 'sifat' => 'syari',
                    'deskripsi' => 'Izin pulang karena sakit, atas keputusan Bagian Kesehatan.',
                    // Dibuat sistem dari Smart Health, bukan diajukan wali.
                    'maks_per_periode' => null, 'maks_hari_per_izin' => 14, 'min_hari_sebelumnya' => 0,
                    'boleh_wali' => false, 'urutan' => 6,
                ],
                [
                    'nama' => 'Penjengukan', 'kode' => 'PENJENGUKAN', 'sifat' => 'non_syari',
                    'deskripsi' => 'Santri dijemput wali pada agenda penjengukan pesantren.',
                    // Diterbitkan sistem dari Agenda, bukan diajukan siapa pun.
                    'maks_per_periode' => null, 'maks_hari_per_izin' => 2, 'min_hari_sebelumnya' => 0,
                    'boleh_wali' => false, 'boleh_guru' => false, 'urutan' => 7,
                ],
                [
                    'nama' => 'Izin Lainnya (Mendadak)', 'kode' => 'LAINNYA', 'sifat' => 'non_syari',
                    'deskripsi' => 'Keadaan mendadak yang belum ada di daftar. Tuliskan keterangan selengkapnya.',
                    'maks_per_periode' => 2, 'satuan_kuota' => 'pengajuan', 'basis_kuota' => 'sejak_berlaku',
                    'maks_hari_per_izin' => 2, 'min_hari_sebelumnya' => 0,
                    'is_lainnya' => true, 'urutan' => 99,
                ],
            ];

            foreach ($baris as $b) {
                DB::table('jenis_izin_santri')->insert(array_merge([
                    'satuan_kuota'        => 'pengajuan',
                    'basis_kuota'         => 'sejak_berlaku',
                    'berlaku_mulai'       => $mulai,
                    'min_hari_sebelumnya' => 0,
                    'butuh_lampiran'      => false,
                    'boleh_wali'          => true,
                    'boleh_guru'          => true,
                    'is_lainnya'          => false,
                    'is_aktif'            => true,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ], $b));
            }
        }
    }

    public function down(): void
    {
        Schema::table('izin_santri', function (Blueprint $t) {
            foreach (['jenis_izin_santri_id', 'kuota_dilepas_oleh'] as $k) {
                if (Schema::hasColumn('izin_santri', $k)) $t->dropConstrainedForeignId($k);
            }
            foreach (['di_luar_kuota', 'kuota_catatan'] as $k) {
                if (Schema::hasColumn('izin_santri', $k)) $t->dropColumn($k);
            }
        });
        Schema::dropIfExists('jenis_izin_santri');
    }
};
