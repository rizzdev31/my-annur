<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sinkron kode variabel RamahAnak (Smart Habbit) tiap jam.
Schedule::job(new \App\Jobs\SyncVariabelJob)->hourly();

// Auto-Alfa Absensi Harian tiap 15 menit: tandai tendik aktif yang tidak absen
// sampai shift kerjanya berakhir (overnight-aware). Idempotent + lewati libur.
Schedule::command('absensi:auto-alfa')->everyFifteenMinutes()->withoutOverlapping();

// Selaraskan status absensi tiap dini hari: hitung ulang dengan jam kerja/shift
// pada tanggalnya + izin datang terlambat, dan ubah baris alfa menjadi libur bila
// hari liburnya baru ditetapkan belakangan. Idempoten; melewati koreksi manual.
Schedule::command('absensi:sinkron-status --dari=' . now()->subDays(7)->toDateString())
    ->dailyAt('01:15')->withoutOverlapping();

// Auto-Checkout tiap 30 menit: tutup absensi yang sudah check-in tapi tak pernah
// check-out, SETELAH kesempatan check-out manual habis (window shift berikutnya
// sudah buka). Jam pulang diisi sesuai jadwal, bukan waktu perintah berjalan.
Schedule::command('absensi:auto-checkout')->everyThirtyMinutes()->withoutOverlapping();

// Sesi mengajar yang lewat batas (jam selesai + tenggang) tanpa absen & jurnal
// dicatat TIDAK TERLAKSANA, lalu guru piket bertugas & guru ybs dikabari.
// Tiap 5 menit agar piket masih sempat bertindak di hari yang sama.
Schedule::command('mengajar:tandai-tidak-terlaksana')->everyFiveMinutes()->withoutOverlapping();

// Pengingat & eskalasi notifikasi wajib (absensi + mengajar) tiap 15 menit.
Schedule::command('notifikasi:reminder')->everyFifteenMinutes()->withoutOverlapping();

// Sinkron berita CMS ke cache tiap jam (agar Beranda PWA instan, tak fetch eksternal saat request).
Schedule::command('berita:sync')->hourly()->withoutOverlapping()->runInBackground();

// Auto-selesai peminjaman inventaris yang jam pemakaiannya sudah lewat (tiap 15 menit).
Schedule::command('inventaris:auto-selesai')->everyFifteenMinutes()->withoutOverlapping();

// Auto-Alpha Smart Controlling — DIPENSIUNKAN (T0, 7 Des 2026). JANGAN
// dijadwalkan ulang; penggantinya `controlling:tutup-sesi` datang di T2.
//
// Alasannya terukur. Perintah ini memakai `Santri::where('is_aktif',true)` tanpa
// konsep peserta kegiatan, sehingga satu jadwal saja cukup untuk menulis 168
// baris alpha per kegiatan (±1.500 baris/hari untuk 9 kegiatan) — langsung
// terbaca wali di halaman "Kegiatan Pesantren". Dan karena window absen kini
// dibuka-tutup petugas, "tidak ada yang mengabsen" TIDAK berarti semua santri
// alpha; itu berarti kegiatannya tidak tercatat. Alpha hanya boleh lahir dari
// tindakan manusia yang sadar (petugas menandai, atau admin menutup paksa).
// Rinciannya: docs/BRAINSTORM-Absensi-Kegiatan-Santri.md §3.
//
// Schedule::command('controlling:auto-alpha')->everyMinute()->withoutOverlapping();

// Penggantinya (T2): merapikan KEADAAN SESI, tidak pernah menulis absensi.
// Tiap 10 menit — cukup rapat agar papan admin tidak basi, dan tidak ada
// alasan menjalankannya tiap menit karena tidak ada yang mendesak untuk
// ditulis. `--kemarin` dipakai sekali di dini hari untuk sesi larut malam
// (mis. kegiatan 20.00 dengan batas tutup panjang) yang melewati tengah malam.
Schedule::command('controlling:tutup-sesi')->everyTenMinutes()->withoutOverlapping();
Schedule::command('controlling:tutup-sesi --kemarin')->dailyAt('01:10')->withoutOverlapping();

// Penjaga periode controlling (T5). Dijalankan tiap hari, dan dari tanggal 25
// ke atas sekalian menyiapkan bulan berikutnya — supaya pergantian bulan tidak
// pernah dimulai tanpa periode. Periode yang lapse tidak melahirkan pesan
// kesalahan apa pun: jadwalnya ikut hilang bersama periodenya dan sesi berhenti
// terbuat diam-diam, seperti libur paten guru asrama yang pernah berhenti di
// November dan baru ketahuan setelahnya.
Schedule::command('controlling:pastikan-periode')->dailyAt('00:25');
Schedule::command('controlling:pastikan-periode --bulan-depan')->dailyAt('00:30')
    ->when(fn () => (int) \App\Services\TimezoneHelper::now()->format('j') >= 25);

// Auto-isi absensi mengajar (reguler/tahfidz/tahsin) jadi 'libur' tiap hari libur.
// Dini hari agar siap sebelum jam mengajar; tidak bergantung guru membuka aplikasi.
Schedule::command('mengajar:isi-libur')->dailyAt('00:30');

// Eskalasi anomali ke pengawas/pimpinan. Tiap jam pada jam kerja; aman diulang
// karena tiap jenis di-dedup per hari (satu ringkasan per jenis per pengawas).
Schedule::command('eskalasi:pimpinan')->hourlyAt(5)->between('07:00', '21:00')
    ->withoutOverlapping()->runInBackground();

// Kinerja: bulan berjalan dihitung tiap malam supaya angka tersimpan tidak
// bergantung siapa yang terakhir membuka halaman admin. Tanggal 1–5 sekalian
// memfinalkan bulan lalu sebelum periode gajinya dikunci.
Schedule::command('kinerja:hitung')->dailyAt('01:40');
Schedule::command('kinerja:hitung --dengan-bulan-lalu')->monthlyOn(1, '02:10');

// Periode penggajian berjalan 26→25. Pastikan tiap hari selalu ada periode yang
// mencakup hari ini, supaya kinerja memakai jendela yang sama dengan slip gaji
// (bukan bulan kalender) sejak hari pertama periode baru.
Schedule::command('periode:pastikan-berikutnya')->dailyAt('00:20');

// Libur PATEN guru asrama (hari tetap, mis. selalu Jumat) dijaga terisi 8 pekan
// ke depan. Generator di layar admin bersifat manual per bulan, dan terukur
// 1 Nov 2026 barisnya berhenti di 30 Okt — November kosong, sehingga libur yang
// seharusnya pasti lapse tanpa suara dan gurunya akan dialfa. Idempoten: hanya
// mengisi tanggal yang belum punya baris libur, dan tidak menyentuh masa lalu.
Schedule::command('libur:paten-generate')->dailyAt('00:25')->withoutOverlapping();

// Roster shift satpam — jaga agar selalu terisi 8 blok (16 pekan) ke depan.
// Alasannya sama dengan libur paten di atas, dan taruhannya lebih besar: kalau
// roster habis diam-diam, yang kosong bukan angka di slip melainkan pos jaga.
// Idempoten dan tidak pernah menyentuh tanggal sebelum jangkar rotasi.
Schedule::command('satpam:roster-generate')->dailyAt('00:35')->withoutOverlapping();
