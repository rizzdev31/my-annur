# Brainstorming — Absensi Kegiatan Santri (Smart Controlling, versi form)

**Status:** Rancangan disetujui 2026-12-07. Menggantikan asumsi "absen via scan barcode" di
`PRD-Smart-Habbit.md` §4.3 untuk fase sekarang — kartu barcode belum dicetak, jadi pintu
absen yang dipakai adalah **form yang diisi petugas santri**. Jalur barcode tidak dibuang;
ia akan hidup berdampingan di T7.

> Pengerjaan **bertahap & dikarantina**: fitur ini dikerjakan langsung di atas produksi
> (`myannur.id`) tanpa pernah diuji, jadi tahap pertama (T0) adalah **pagarnya**, bukan
> fiturnya. Lihat §7.

---

## 1. Keadaan awal (terukur di produksi, 7 Des 2026)

| Hal | Keadaan |
|---|---|
| `controlling_periode` / `kegiatan` / `jadwal` / `absensi` | **0 / 0 / 0 / 0 baris** — modul belum pernah hidup |
| Santri aktif | **168** — putra **88**, putri **80**; 168/168 punya kelas sekolah aktif |
| `CONTROLLING_DEVICE_TOKEN` | kosong → `/api/controlling/scan` & `/aktif` menolak 401 (jalur barcode mati) |
| Fonnte (WA) / RamahAnak | **OFF / OFF**; `santri.no_whatsapp` terisi **0** dari 168 |
| Santri punya password PWA | 1 |
| `controlling:auto-alpha` | terjadwal **tiap menit** (`routes/console.php`) |

Dua kesimpulan yang menentukan urutan kerja:

1. **Karantina murah sekarang.** Belum ada satu baris data asli yang bisa tercampur data uji.
2. **Bahaya terbesar bukan WA, tapi auto-alpha.** `ControllingService::autoAlpha()` memakai
   `Santri::where('is_aktif',true)->get()` tanpa konsep peserta. Satu jadwal saja cukup untuk
   menulis **168 baris alpha** per kegiatan, ≤1 menit setelah window tutup — ±1.500 baris/hari
   untuk 9 kegiatan, dan semuanya langsung tampil di halaman PWA wali "Kegiatan Pesantren".
   WA mati hari ini, tapi jalur itu hidup begitu nomor wali diisi. **Karantina harus memotong di
   hulu (jangan enqueue), bukan menitipkan keselamatan pada dua sakelar `.env`.**

---

## 2. Keputusan yang sudah diambil

| # | Keputusan | Sumber |
|---|---|---|
| K1 | Putra & putri **beda kegiatan, beda tempat, beda petugas**. Absensi dilakukan di masing-masing tempat | pemilik produk |
| K2 | Window absen **dibuka & ditutup petugas** saat kegiatan benar-benar mulai (bukan jam kaku) | pemilik produk |
| K3 | Status lengkap: `hadir, telat, izin, sakit, alpha` | pemilik produk |
| K4 | Form **default kosong** — tidak ada yang dianggap hadir sebelum manusia menekan | pemilik produk |
| K5 | Akun petugas = **halaman ber-kunci-perangkat per lingkup**, kunci disimpan di DB (bukan `.env`) | rekomendasi, disetujui |
| K6 | Alpha hanya lahir dari tindakan manusia yang sadar; `controlling:auto-alpha` dipensiunkan | rekomendasi, disetujui |
| K7 | WA wali & RamahAnak **dipending** (bukan dihapus). Smart Controlling jalan lebih dulu agar kegiatan tetap ter-track; kiriman keluar berstatus `ditahan` dan dilepas bertahap saat penerimanya siap | pemilik produk, 8 Des 2026 |

### K1 — lingkup WAJIB dari `jenis_kelamin`, bukan dari kelas

Komposisi kelas sekolah di produksi:

| Kelas | Total | L | P |
|---|---|---|---|
| VII A / VII B | 17 / 14 | 17 / 0 | 0 / 14 |
| VIII A / VIII B | 26 / 17 | 26 / 0 | 0 / 17 |
| IX A / IX B | 22 / 26 | 22 / 0 | 0 / 26 |
| **X** | 14 | **8** | **6** |
| **XI** | 17 | **6** | **11** |
| **XII** | 15 | **9** | **6** |

Kelas SMP sudah terpisah, **tapi kelas SMA campur**. Kalau lingkup diturunkan dari kelas,
kegiatan asrama putri akan menagih kehadiran 23 santri putra di kelas X/XI/XII. Karena itu
lingkup diturunkan dari `santri.jenis_kelamin` (`L` → putra, `P` → putri), dan `sasaran`
(jenjang/kelas/program) hanya **penyempit di dalam** lingkup.

### K5 — mengapa bukan akun santri atau akun guru

| Pilihan | Harga |
|---|---|
| Akun di tabel `santri` | Ikut terhitung di `Santri::where('is_aktif',true)` di banyak tempat → jumlah santri jadi 170, masuk roster kegiatan, masuk dashboard, ikut tersinkron ke RamahAnak lewat NISN. Harus dikecualikan satu per satu, dan setiap fitur baru harus ingat mengecualikannya lagi |
| Akun `User`/guru | Login PWA guru menolak role ≠ `tenaga_pendidik` (`AuthApiController.php:45`) → berujung "guru palsu" yang masuk penggajian & kinerja |
| **Halaman ber-kunci perangkat** | Mesinnya sudah ada (`VerifyDeviceToken`). Tanpa akun baru, tanpa polusi data santri. Kunci per lingkup → HP asrama putri hanya bisa menyentuh kegiatan putri. Kunci di DB (tabel `controlling_petugas`) agar rotasi = satu tombol, bukan deploy; dan setiap sesi tercatat dibuka oleh petugas mana |

---

### K7 — pending harus berarti ditahan, bukan menumpuk

Terukur di produksi 8 Des 2026, dan ini mengubah satu premis T0:

| | Keadaan |
|---|---|
| WA ke wali | `FONNTE_ENABLED` tidak ada di `.env` → mati. Lebih mendasar: **0 dari 168** santri aktif punya `no_whatsapp`, jadi 49.107 baris `wa_outbox` lahir langsung sebagai `skipped`. WA tidak perlu dimatikan — ia belum punya penerima |
| RamahAnak | `RAMAHANAK_ENABLED=false`, tapi `OutboxService::enqueue()` tetap menulis `pending` dan hanya melewati dispatch-nya. Hasilnya **3.087 baris** menumpuk sejak 31 Agu (2.937 absensi, 148 `guru_sync`, 2 `santri_sync`), dan `ramahanak:flush --status=pending,failed` tidak punya batas umur |

Jadi "dipending" yang lama bocor: satu perintah setelah sakelarnya dinyalakan akan
mengirim tiga bulan kejadian serentak ke sistem yang belum siap menerimanya.

Dan T0 menggantung pemotong WA/RamahAnak pada `is_uji` — itu benar untuk data uji,
tetapi begitu T6 tercapai dan periode sungguhan jalan, `$uji` menjadi `false` dan
pengiriman **hidup kembali sendiri** padahal penerimanya masih belum siap.

Karena itu penundaan dinyatakan pada **barisnya**, bukan pada mode ujinya:

- status `ditahan` di `outbox_laporan` & `wa_outbox` — berbeda arti dari `pending`
  (boleh terkirim, sedang menunggu) dan dari `skipped` (tidak punya tujuan);
- lahirnya ditentukan satu sumber: `ramahanak.enabled` / `fonnte.enabled`;
- `ramahanak:flush` **menolak** `--status=ditahan` — pelepasan bukan efek samping;
- `ramahanak:tahan` (pending → ditahan, untuk tumpukan lama) dan `ramahanak:lepas`
  (ditahan → pending, `--batas` untuk bertahap), keduanya berpratinjau.

Akibatnya `is_uji` kembali ke tugas aslinya saja: data uji tidak dicatat & tidak
terbaca. Pending integrasi tidak lagi bergantung padanya.

---

## 3. Konsekuensi K2 + K6 — auto-alpha dipensiunkan

Kalau window dibuka manusia, **"tidak ada yang mengabsen" bukan berarti "semua santri alpha"**;
itu berarti **kegiatannya tidak tercatat**. Dua hal berbeda yang selama ini tertukar.

Aturannya meniru kebijakan `SesiMengajarService` yang sudah berlaku di pembelajaran (sesi tidak
terlaksana → JP hangus & kena kinerja guru, **tanpa** potongan gaji — sistem menyalahkan
prosesnya, bukan orangnya):

| Keadaan sesi | Status sesi | Baris absensi |
|---|---|---|
| Petugas tidak pernah membuka | `tidak_terlaksana` | **0 baris.** Tidak ada santri dialpha |
| Dibuka, ditandai semua, ditutup petugas | `selesai` | sesuai yang ditandai |
| Dibuka, baru sebagian, lewat batas | `selesai` + `tidak_lengkap` | yang ditandai tersimpan; sisanya tetap `belum` |
| Admin "tutup paksa" | `selesai` | sisanya `alpha`, jejak `ditutup_oleh = admin` |
| Admin/petugas menyatakan tidak berjalan | `ditiadakan` | 0 baris, ada `alasan_ditiadakan` |

`controlling:auto-alpha` → diganti `controlling:tutup-sesi` yang hanya menandai sesi kedaluwarsa
dan menutup sesi yang ditinggal terbuka. **Daya ledaknya turun dari ±1.500 baris/hari ke nol.**
Angka `tidak_terlaksana` / `tidak_lengkap` jadi ukuran kedisiplinan pengurus — ditampilkan ke
admin, bukan dibebankan ke santri.

---

## 4. Konsekuensi K4 — beban kerja & cara menjaganya

Default kosong berarti ±88 ketukan per kegiatan per asrama; untuk 9 kegiatan ≈ **790 ketukan
sehari**. Form seperti itu akan ditinggalkan setengah jalan. Empat penyempurnaan yang **tetap
menjaga "tidak ada yang dianggap hadir sebelum manusia menekan"**:

1. **Tombol massal di akhir, bukan nilai awal di depan.** Petugas menandai dulu yang
   izin/sakit/telat/alpha (biasanya sedikit), lalu **"Tandai sisanya HADIR"** — satu ketukan,
   dengan konfirmasi berisi jumlahnya. Tidak ada yang terisi otomatis; yang ada hanya penutup
   yang disengaja. Sejalan dengan aturan "jumlah baris wajib = total" di slip gaji.
2. **Simpan bertahap.** Baris peserta sudah ada sejak sesi dibuka, jadi tiap ketukan hanya
   mengubah status dan langsung dikirim. WiFi asrama mati di ketukan ke-70 tidak menghapus 69
   sebelumnya.
3. **Kelompokkan per kelas + kotak cari nama.** 88 nama dalam satu daftar tidak terbaca di HP.
4. **Bilah kemajuan menempel** ("ditandai 62 / 88"), dan sesi tidak bisa ditutup tanpa petugas
   melihat angka itu.

**Satu pengecualian atas K4:** santri yang **sudah punya fakta tercatat** — izin disetujui
(`IzinSantri`) atau sakit berjalan (`SmartHealthLaporan`) — terisi otomatis dengan lencana dan
boleh diubah petugas. Itu catatan yang sudah ada, bukan dugaan, dan polanya sama dengan roster
absen santri pembelajaran (`KehadiranSantriService`).

---

## 5. Skema

```
controlling_kegiatan      + lingkup      enum(putra,putri,semua)
                          + tempat       string nullable            -- judul form, mis. "Masjid Putri"
                          (mode_window DIBATALKAN — hanya satu mode yang hidup;
                           kolom yang tidak dibaca satu baris pun kode akan
                           dipercaya orang lain nanti sebagai sakelar yang ada)
                          + sasaran      enum(semua,jenjang,kelas,program)   -- penyempit DI DALAM lingkup
                          + toleransi_buka_menit, batas_tutup_menit

controlling_jadwal        + berlaku_dari, berlaku_sampai (nullable) + scope berlakuPada($tgl)
                            (pola jadwal_mengajar — ganti jam Ramadhan/ujian tanpa merusak riwayat)

controlling_sesi   BARU     periode_id, jadwal_id, kegiatan_id, tanggal, lingkup,
                            status enum(terjadwal,berjalan,selesai,tidak_terlaksana,ditiadakan),
                            dibuka_pada, ditutup_pada, dibuka_oleh_petugas_id,
                            dibuka_oleh (teks), ditutup_oleh (teks),
                            jumlah_peserta (roster dibekukan), tidak_lengkap bool,
                            alasan_ditiadakan, is_uji
                            UNIQUE(jadwal_id, tanggal)

controlling_petugas BARU    nama, lingkup, token_hash (sha256, BUKAN bcrypt → cari satu query),
                            keterangan, is_aktif, terakhir_dipakai
                            (pin_hash dibatalkan: kunci 40 karakter + lingkup sudah
                             jadi pagarnya; PIN kedua hanya akan ditulis di tembok asrama)

controlling_absensi       status: + 'belum', + 'sakit'   (default 'belum')
                          + sesi_id, + sumber enum(form,barcode,auto,koreksi)
                          + ditandai_oleh_petugas_id, diperbarui_pada, + is_uji
                          (UNIQUE(jadwal_id, santri_id, tanggal) yang sudah ada tetap dipakai)

controlling_periode       + is_uji        -- sumber kebenaran karantina
hari_libur                + libur_santri  -- "santri pulang", beda dari libur gaji/nasional
```

**Satu pintu roster:** `ControllingPesertaService::peserta($kegiatan, $tanggal)` → santri aktif,
disaring `jenis_kelamin` sesuai `lingkup`, lalu penyempit `sasaran`. Dipakai form **dan** penutup
sesi. Tidak boleh ada query kedua — roster bercabang selalu menyimpang (pelajaran dari
`Santri::anggotaKelas()`).

Baris peserta ditulis `belum` **saat sesi dibuka**: membekukan roster pada saat kegiatan benar-benar
berjalan, membuat hitungan kelengkapan tepat, dan membuat simpan-bertahap sekadar ubah status.

**Pagar jam** (karena window kini milik manusia): sesi hanya bisa dibuka **hari ini**, dalam rentang
`jam_mulai − toleransi_buka` … `jam_selesai + batas_tutup`, dan hanya oleh petugas yang lingkupnya
cocok. Subuh tidak bisa dibuka jam 10 pagi; tanggal lampau hanya lewat admin. Saat barcode hidup
lagi, patokan "telat" adalah `dibuka_pada + ambang`, **bukan** `jam_mulai` — jamaah yang mulai
terlambat tidak membuat semua orang telat.

---

## 6. Libur & sinkronisasi dengan logika yang sudah ada

| Sumber | Aturan |
|---|---|
| `hari_libur` | Saat ini `autoAlpha()` melewati hari bila ada **baris aktif apa pun** — termasuk libur nasional & libur yang maksudnya untuk gaji/tendik. Santri tetap di pesantren saat libur nasional dan tetap sholat jamaah → absensi hilang tanpa jejak. **Perbaikan:** kolom `libur_santri` (nilai awal diturunkan dari `sumber`: `pesantren` → true, `nasional` → false). Sesi hanya tidak dibuat bila `libur_santri = true` |
| `libur_pembelajaran` | Pembelajaran diganti kegiatan, **santri tetap masuk** → kegiatan pesantren **tetap** berjalan. Tapi hari seperti itu jamnya bergeser → pakai `ditiadakan` / buka sesi di jam sebenarnya |
| `IzinSantri` (disetujui) | Prefill `izin` + dikecualikan dari alpha |
| `SmartHealthLaporan` (berjalan) | Prefill `sakit` (butuh enum `sakit`) |
| `ControllingPeriode::aktif()` | Memilih periode per bulan kalender, dengan fallback `is_aktif`. Belum ada penjaga agar periode bulan berikutnya selalu ada → tambah `controlling:pastikan-periode` (pola `periode:pastikan-berikutnya` & `satpam:roster-generate`). Tanpa itu periode akan lapse diam-diam, seperti libur paten yang pernah berhenti di November |

---

## 7. Tahapan

| Tahap | Isi | Status |
|---|---|---|
| **T0** | `is_uji` (periode → absensi) + pemotong WA/RamahAnak di hulu + perintah pembersih berpratinjau + **pensiunkan `controlling:auto-alpha`** + data uji tidak terlihat di PWA wali & rekap | **dikerjakan** |
| **T0b** | K7 — status `ditahan` + `ramahanak:tahan`/`ramahanak:lepas` + `flush` menolak `ditahan` + kotak "Ditahan" di monitor outbox & WA | **dikerjakan** |
| **T1** | `lingkup` + `ControllingPesertaService` (satu pintu roster, dari `jenis_kelamin`) + `sasaran`/`sasaran_nilai` + jumlah peserta tampil di layar kegiatan | **dikerjakan** |
| **T2** | `controlling_sesi` + `controlling_petugas` + buka/tutup/tutup-paksa/ditiadakan/buka-ulang + `controlling:tutup-sesi` (terjadwal tiap 10 menit) | **dikerjakan** |
| **T3** | **Form absen** petugas di `/absen-kegiatan`: default kosong, simpan bertahap, "tandai sisanya", bilah kemajuan, enum `belum`+`sakit`, prefill izin/sakit, cari nama, kelompok per kelas | **dikerjakan** |
| **T4** | Papan sesi admin per lingkup (`tidak_terlaksana`/`tidak_lengkap`) + `berlaku_dari/sampai` pada jadwal (scope `berlakuPada`, dipakai 4 pembaca) | **dikerjakan** |
| **T5** | `libur_santri` (gerbang tunggal `liburSantriPada`) + `controlling:pastikan-periode` (harian + bulan depan dari tgl 25) | **dikerjakan** |
| **T6** | Sakelar "data sungguhan / data uji" di Rekap & Detail Harian + tombol **Mulai sungguhan** per periode (tanpa menyalakan pengiriman apa pun) + `bersihkan-uji` ikut membuang sesi uji | **dikerjakan** |
| **T7** | Barcode menulis ke SESI yang sama dengan form (bukan jalur kedua); telat diukur dari `dibuka_pada + ambang`. Vakasi guru ngaji untuk kajian: **belum** — menyangkut uang & butuh keputusan tarif | sebagian |

T0 tidak boleh dilewati: ia satu-satunya tahap yang memasang pagar sebelum data masuk.

---

## 8. Keputusan operasional

- **Boleh ubah sampai kapan:** bebas selama sesi masih **terbuka**; setelah ditutup hanya admin
  lewat jalur koreksi, dengan jejak. Petugas dapat meminta sesi dibuka ulang.
- **Lingkup karantina:** mulai **satu lingkup (putra) dengan 2 kegiatan** (mis. Subuh & Isya)
  beberapa hari, baru lebar. Alasannya langsung dari K4 — beban 88 ketukan per sesi perlu diukur
  dulu sebelum 9 kegiatan × 2 asrama dilepas.

## 9. Masih dibutuhkan (data, bukan kode)

Daftar kegiatan riil per lingkup — ini satu-satunya pemblokir untuk T3 berjalan sungguhan:

| Kegiatan | Lingkup | Tempat | Hari | Jam rencana | Penyempit |
|---|---|---|---|---|---|
| *(contoh)* Sholat Subuh | putri | Masjid Putri | Senin–Ahad | 04.30–04.45 | — |
| *(contoh)* Kajian Ahad | putra | Aula | Ahad | 06.00–07.30 | SMA saja |

---

## 10. Keadaan kode (9 Des 2026)

Seluruh T0–T3 ada di working tree dan **belum dikomit/dideploy**. Migrasi juga
**belum dijalankan**, jadi di produksi tabel sesi & petugas belum ada dan
`controlling:auto-alpha` masih terjadwal tiap menit sampai T0 tayang.

Berkas intinya:

| Lapis | Berkas |
|---|---|
| Roster | `app/Services/ControllingPesertaService.php` — **satu-satunya** penerjemah peserta; jenjang/kelas diteruskan ke `SasaranSantriService` |
| Sesi | `app/Services/ControllingSesiService.php` — buka/tandai/tandaiSisanya/tutup/tiadakan/bukaUlang/tutupKedaluwarsa + `roster()` |
| Prefill | `KehadiranSantriService::konteks()` dipakai apa adanya (izin disetujui & sakit berjalan) — nilai awalnya `belum`, bukan `hadir` |
| Petugas | `ControllingPetugas` + `VerifyPetugasKegiatan` (alias `petugas.kegiatan`), kunci sha256 di DB |
| Form petugas | `/absen-kegiatan` → `Publik/AbsenKegiatan/{Papan,Form}.vue` |
| Papan admin | `/admin/smart-habbit/controlling/sesi` → `Admin/SmartHabbit/Controlling/{Sesi,SesiDetail}.vue` |
| Penutup | `controlling:tutup-sesi` (tiap 10 menit + `--kemarin` pukul 01.10) |

### T4 — masa berlaku jadwal

`controlling_jadwal.berlaku_dari/sampai` + scope `berlakuPada($tgl)`, dipakai
SEMUA pembaca jadwal: `papan()`, `tutupKedaluwarsa()`, `ControllingService::scan()`,
`autoAlpha()`, dan `/api/controlling/aktif`. Kosong berarti berlaku terus.

Masa berlaku **tidak** ikut tersalin saat periode diduplikat (baik dari layar
admin maupun `controlling:pastikan-periode`): rentang "1–10 Des" yang tersalin
ke Januari akan membuat jadwalnya tidak pernah berlaku, dan tidak ada yang tahu
sampai sesi hariannya hilang.

### T5 — libur santri & penjaga periode

`hari_libur.libur_santri` memisahkan dua hal yang dulu tertukar: libur yang
mengubah gaji/absen tendik, dan libur yang membuat santri **tidak ada** di
pesantren. Gerbang tunggalnya `HariLibur::liburSantriPada()`, dipakai
`buka()`, `papan()`, `tutupKedaluwarsa()`, dan `autoAlpha()` — yang sebelumnya
melewatkan hari bila ada baris libur aktif **apa pun**, sehingga absensi
kegiatan hilang tanpa jejak di setiap tanggal merah. Nilai awal diturunkan dari
`sumber` (pesantren → true); darurat sengaja false, karena banjir belum tentu
memulangkan santri dan menebak di sini berarti kegiatan sebulan hilang diam-diam.
Sakelarnya ada di layar Hari Libur ("Santri pulang").

`controlling:pastikan-periode` jalan harian 00.25, dan dari tanggal 25 sekalian
menyiapkan bulan berikutnya. Sifat `is_uji` ikut tersalin **dan diberitakan
nyaring**: periode uji yang tersalin jadi uji masih bisa dibetulkan, sedangkan
yang tersalin jadi sungguhan langsung mengalirkan latihan petugas ke laporan wali.

### Yang SENGAJA belum dipasang

- **WA wali & RamahAnak tidak tersambung ke jalur form.** K7 masih berlaku, dan
  form yang menandai 88 santri sekaligus bukan tempat membangunkan 88 kiriman.
  Menyambungkannya adalah langkah tersendiri setelah penerimanya siap.
- **Sinkron `libur_pembelajaran`** (hari yang pembelajarannya diganti kegiatan):
  santri tetap masuk, jadi kegiatan pesantren tetap berjalan — pergeseran jamnya
  ditangani lewat `ditiadakan` atau membuka sesi di jam sebenarnya, belum otomatis.
- **Vakasi guru ngaji untuk kajian (sisa T7)**: menyangkut uang, dan tarifnya
  belum diputuskan. Resolver vakasi WAJIB `getVakasiUntukGuru()` bila nanti dibuat.
- **Sinkron ke RamahAnak dari jalur form** — lihat K7 di atas.

### Pembaca yang sudah disesuaikan dengan status baru

`belum` bukan penilaian, jadi ia dikeluarkan dari penyebut di semua pembaca:
rekap admin (`pct_hadir`), PWA wali (`persen_hadir` + daftar kegiatan tidak
memuat baris `belum`), dan kartu dashboard ("absensi hari ini" tidak lagi
melonjak 88 begitu sesi dibuka). `sakit` ditambahkan ke semua ringkasan.

### Cara mencobanya (urutan, di periode UJI)

1. Buat/pastikan periode bulan ini bertanda **uji coba**.
2. Buat 2 kegiatan putra (mis. Subuh & Isya) — lingkup **Putra**, isi tempatnya;
   layar langsung menyebut jumlah pesertanya (seharusnya 88).
3. Jadwalkan keduanya, lalu buat **1 petugas** lingkup Putra → buka tautan
   kuncinya **sekali** di HP pengurus.
4. Di jam kegiatan: petugas membuka sesi, menandai beberapa izin/sakit/alpha,
   lalu "Tandai sisanya HADIR", lalu Tutup.
5. Admin memeriksa papan sesi: `tidak_lengkap` & `tidak_terlaksana` harus masuk
   akal, dan `controlling:tutup-sesi` menutup sesi yang ditinggal terbuka.
6. Bersihkan dengan `php artisan controlling:bersihkan-uji` (pratinjau dulu).

---

## 11. T6 & T7 (9 Des 2026)

### T6 — melihat data uji, lalu mengakhirinya

Rekap & Detail Harian punya sakelar **"Data sungguhan / 🧪 Data uji coba"**;
keduanya tidak pernah dicampur, karena persentase kehadiran dari dua dunia yang
berbeda tidak berarti apa-apa. Masa uji diakhiri dari kartu periode di halaman
Setting: tombol **Mulai sungguhan**.

Yang berubah saat masa uji diakhiri hanya baris **BARU**. Absensi & sesi yang
sudah ada menyimpan stempel `is_uji`-nya sendiri — justru itu alasan stempelnya
didenormalisasi sejak T0 — jadi latihan petugas tidak pernah tiba-tiba terbaca
wali sebagai kehadiran anaknya. Layar menyebutkan jumlah baris latihan yang
masih tertinggal, dan membuangnya tetap pekerjaan `controlling:bersihkan-uji`.

Dan satu hal yang **tidak** ikut menyala: pengiriman. WA wali & RamahAnak tetap
tertahan sampai K7 dilepas tersendiri — dinyatakan di pesan tombolnya, supaya
tidak ada yang menyangka "mulai sungguhan" berarti "mulai mengirim".

### T7 — barcode berhenti menjadi sumber kebenaran kedua

Jalur kartu dulu menghitung sendiri hadir/telat dari jam jadwal dan menulis
baris absensi **tanpa sesi**: barisnya tidak muncul di papan sesi, tidak ikut
dihitung kelengkapan, dan telatnya diukur dari `jam_mulai` — padahal jamaah
yang mulai terlambat tidak membuat seluruh santri telat.

Sekarang `ControllingService::scan()`:

- hanya menerima kartu pada sesi berstatus **berjalan** (window milik manusia);
- memilih sesi yang menjadikan santri itu peserta, lalu yang **paling baru
  dibuka** bila beberapa terbuka sekaligus;
- mengubah baris roster yang sudah ada (`sumber = barcode`), bukan membuat baris
  baru di luar sesi;
- menentukan telat dari **`dibuka_pada + ambang`**.

`/api/controlling/aktif` ikut berubah artinya: ia menampilkan sesi yang sedang
dibuka petugas beserta kemajuannya, bukan "window jam yang kebetulan berjalan".

Akibatnya kartu dan form boleh dipakai bergantian dalam satu sesi — keduanya
menulis ke tempat yang sama. Kartunya sendiri belum dicetak dan
`CONTROLLING_DEVICE_TOKEN` masih kosong, jadi jalur ini tetap dorman; yang
dikerjakan adalah memastikan ia tidak menjadi jalan pintas ketika dihidupkan.
