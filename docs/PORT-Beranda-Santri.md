# Porting Dashboard Santri → `Beranda.vue`

Analisis pemetaan desain baru (`public/desain-santri/`) ke data yang benar-benar
ada di basis data, sebelum sebaris kode Vue ditulis.

Tanggal: 5 November 2026 · Cabang: `santri-redesign` · **lokal saja, belum di-push**

---

## 1. Apa yang sudah ada

Portal santri **sudah punya** endpoint dan halaman. Ini bukan proyek dari nol —
yang berubah hanya lapisan tampilannya.

| Endpoint | Isi |
|---|---|
| `GET /api/santri/beranda` | profil, rekap KBM, Smart Controlling, tren 6 bulan, tahfidz, tahsin, counter izin/kesehatan |
| `GET /api/santri/absensi` | rekap + daftar absensi sekolah per bulan |
| `GET /api/santri/tahfidz` | progres, riwayat setoran, tasmi' lulus |
| `GET /api/santri/tahsin` | level, materi, tasnif |
| `GET /api/santri/controlling` | absensi pesantren |
| `GET /api/santri/izin`, `/kesehatan`, `/pengumuman` | modul pendukung |

Halaman Vue yang sudah ada: `Beranda`, `Absensi`, `Tahfidz`, `Tahsin`,
`Controlling`, `Izin`, `Kesehatan`, `Sertifikat`, `Login`.

## 2. Kolom tabel `santri`

```
id, nip, nama_lengkap, nama_panggilan, email, jenis_kelamin,
tempat_lahir, tanggal_lahir, no_whatsapp, password, foto,
is_aktif, tahsin_level, program_quran
```

**Tidak ada kolom alamat** dan **tidak ada kolom jenjang.**

## 3. Pemetaan kartu identitas

Desain kartu punya tujuh ruas. Hanya lima yang punya sumber data.

| Ruas di desain | Sumber | Status |
|---|---|---|
| Foto | `santri.foto` | ✅ ada |
| Nomor Induk Santri | `santri.nip` | ✅ ada |
| Nama | `santri.nama_lengkap` | ✅ ada |
| Tempat, tanggal lahir | `santri.tempat_lahir` + `tanggal_lahir` | ✅ ada |
| Sekolah + kelas | `kelas.nama` via `kelasAktif()` | ✅ ada |
| **Alamat santri** (2 baris) | — | ❌ **tidak ada kolomnya** |
| **Berlaku s/d** | `tahun_ajaran.tanggal_selesai` | ⚠️ turunan |

### Keputusan

- **Baris alamat santri diganti** baris program Qur'an (`program_quran` +
  `tahsin_level`) — data nyata, dan lebih berguna di portal pesantren daripada
  alamat rumah. Kalau kolom alamat nanti ditambahkan, baris ini tinggal ditukar.
- **Pita bawah** tetap berisi alamat **pesantren**, bukan alamat santri. Itu
  konstanta kelembagaan, bukan data santri — jadi memang pantas ditulis tetap.
- **Berlaku s/d** diambil dari tahun ajaran aktif. Kalau tidak ada tahun ajaran
  aktif, ruas ini tidak ditampilkan sama sekali (bukan diisi tanggal karangan).

### Jenjang SMP vs MA

Tidak ada kolomnya, tapi **bisa diturunkan dari `kelas.tingkat`**:

- tingkat ≤ 9 → **SMP** (kartu biru, logo MUBOSTA)
- tingkat ≥ 10 → **MA** (kartu navy `#1A2849` + pita emas `#D6B065`, logo eMAS)

Terverifikasi di data lokal: santri id 122 berada di kelas `X`, `jenis=sekolah`,
`tingkat=10` → MA. Pemetaan ini dikerjakan di backend, bukan ditebak di frontend.

## 4. Pemetaan menu

Desain punya 17 pintu. Yang punya halaman nyata hanya 7.

| Menu di desain | Rute | Status |
|---|---|---|
| Absensi (sekolah) | `absensi` | ✅ |
| Laporan Belajar Pesantren | `controlling` | ✅ (Smart Controlling) |
| Tahfidz | `tahfidz` | ✅ |
| Tahsin | `tahsin` | ✅ |
| Perizinan Santri | `izin` | ✅ |
| Kesehatan | `kesehatan` | ✅ |
| Laporan Belajar Sekolah | — | ⏭️ dilewati (rekapnya sudah di Absensi) |
| Keuangan / SPP | — | ⏭️ **belum ada modulnya** |
| An Nur Mart | — | ⏭️ belum ada |
| Ramah Anak | — | ⏭️ belum ada (ada di sistem lain) |
| Lapor Annur | — | ⏭️ belum ada |
| Ekstrakurikuler | — | ⏭️ ada di sisi guru, belum ada portal santrinya |
| Status Santri | — | ⏭️ belum ada |
| An Nur Agent (FAB) | — | ⏭️ belum ada |

### Akibatnya pada nav bawah

Desain memakai 2 + FAB + 2. **FAB-nya An Nur Agent, dan modul itu belum ada** —
jadi untuk sementara nav bawah memakai empat pintu rata tanpa FAB:

**Beranda · Sekolah · Pesantren · Tahfidz**

Slot FAB tetap ada di CSS; begitu An Nur Agent lahir, ia tinggal dipasang
kembali tanpa menyusun ulang nav.

## 5. Pemetaan "Prestasi Santri"

Desain menampilkan `10 Level / 47 Latihan / 2 Kelas` — angka contoh. Diganti
tiga angka nyata dari endpoint yang sudah ada:

| Desain | Diganti | Sumber |
|---|---|---|
| Level | **Juz** | `tahfidz.juz_selesai` |
| Latihan | **Tasmi'** | `tahfidz.tasmi_lulus` |
| Kelas | **Tahsin** | `tahsin.level` |

## 6. "Berita Terkini"

Di Figma, dua kartu berita adalah satu PNG dengan judul & ringkasan menyatu di
dalam gambar — mustahil diisi data. Diganti kartu sungguhan yang diisi dari
**`GET /api/santri/pengumuman`** (tabel `pengumuman`: judul, isi, gambar,
link_url). Kalau tidak ada pengumuman aktif, bagian ini tidak dirender.

## 7. Strip tanggal

Strip tanggal satu pekan **mengganti menu 10 tile**. Untuk tahap ini ia bekerja
sebagai pemilih bulan: memilih tanggal mengirim `?bulan=YYYY-MM` ke
`/api/santri/beranda`, yang memang sudah menerima parameter itu. Jadi ia bukan
hiasan — menggeser pekan ke bulan lain benar-benar memuat ulang rekapnya.

## 8. Perubahan backend

Hanya **penambahan** pada `MonitorController::beranda`, tidak ada yang dihapus
atau diubah bentuknya — halaman lama yang memakai endpoint ini tetap jalan:

```
data.santri.tempat_lahir      data.santri.tanggal_lahir_label
data.santri.jenjang           ('smp' | 'ma')
data.santri.sekolah           ('SMP Muhammadiyah 9 ...' | 'MA Entrepreneur ...')
data.santri.tingkat
data.berlaku_sampai           (dari tahun ajaran aktif, boleh null)
data.berita[]                 (dari pengumuman aktif)
```

## 9. Yang BELUM dikerjakan

- Modul keuangan/saldo — sisi balik kartu menampilkan keadaan "belum tersedia",
  bukan angka palsu.
- Halaman Akun.
- Ekstrakurikuler, Ramah Anak, An Nur Mart, Lapor Annur, An Nur Agent.
- Kolom alamat santri (kalau memang diperlukan di kartu).
- Kompresi aset: `noise.png` 1,4 MB masih perlu dikecilkan sebelum produksi.
