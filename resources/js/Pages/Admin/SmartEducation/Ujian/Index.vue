<template>
    <AdminLayout title="Ujian Sekolah" subtitle="Smart Education">

        <Head title="Ujian Sekolah" />

        <div class="flex items-start justify-between gap-3 mb-6">
            <div>
                <h2 class="text-xl font-semibold text-gray-900">Ujian Sekolah</h2>
                <p class="text-sm text-gray-400 mt-0.5">
                    Pembelajaran diganti sesi ujian berpenjaga — penjaganya boleh guru mana saja, bukan hanya yang berjadwal.
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <input v-model.number="filterTahun" @change="gantiTahun" type="number"
                    class="w-24 px-3 py-2 rounded-xl border border-gray-200 text-sm bg-white focus:outline-none focus:border-indigo-500" />
                <button @click="bukaPaket"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl">
                    + Paket Ujian
                </button>
            </div>
        </div>

        <!-- Ringkasan -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
            <div v-for="k in kartu" :key="k.label" :class="['rounded-2xl border px-4 py-3', k.bg]">
                <p class="text-xs text-gray-400">{{ k.label }}</p>
                <p :class="['text-2xl font-bold mt-0.5', k.warna]">{{ k.nilai }}</p>
            </div>
        </div>

        <!-- ══ Tarif vakasi jaga ujian belum diatur ══
             Nominalnya DIBEKUKAN saat penjaga ditunjuk, bukan saat gaji
             dihitung. Jadi menunjuk penjaga sekarang lalu mengatur tarif
             nanti akan meninggalkan sesi-sesi itu di Rp 0 selamanya —
             kegagalan yang baru ketahuan di slip akhir bulan. -->
        <div v-if="!vakasiJaga.siap"
            class="rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3 mb-6 text-xs text-amber-900 leading-relaxed">
            <b>Tarif vakasi jaga ujian belum diatur.</b>
            Penjaga yang ditunjuk sekarang akan dibekukan di <b>Rp 0</b> — dan mengatur tarifnya
            belakangan <b>tidak memperbaiki</b> sesi yang sudah terlanjur ditunjuk, karena nominalnya
            dikunci pada saat penunjukan. Atur dulu tarifnya, baru tunjuk penjaga.
            <Link :href="route('admin.smart-payroll.setting-gaji.vakasi.create')"
                class="font-semibold underline underline-offset-2 whitespace-nowrap">
                Atur tarif Jaga Ujian →
            </Link>
        </div>
        <div v-else-if="vakasiJaga.umum === null"
            class="rounded-2xl bg-amber-50 border border-amber-200 px-4 py-3 mb-6 text-xs text-amber-900 leading-relaxed">
            <b>Tarif jaga ujian hanya berlaku untuk sebagian guru</b>
            ({{ vakasiJaga.khusus }} aturan khusus, tidak ada yang berlaku untuk semua).
            Guru di luar cakupan itu akan dibekukan di Rp 0 saat ditunjuk — periksa nominal
            tiap sesi setelah menunjuk penjaganya.
        </div>

        <div class="rounded-2xl bg-sky-50 border border-sky-100 px-4 py-3 mb-6 text-xs text-sky-800 leading-relaxed">
            <b>Cara kerjanya.</b> Setiap sesi ujian menjadi jadwal sehari atas nama penjaganya, jadi penjaga
            mengabsen seperti mengajar dan mengisi kehadiran santri. Pembelajaran reguler kelas peserta
            dimatikan lewat <b>Libur Pembelajaran</b> tanpa mengisi absensi santri, supaya kehadiran hari itu
            tidak terhitung dua kali. Vakasi penjaga dihitung <b>per sesi</b>; bila di-inval, penggantinya yang
            dibayar dengan nominal yang sama.
        </div>

        <!-- Daftar paket -->
        <div v-if="!ujian.length" class="bg-white rounded-2xl border border-gray-200 p-12 text-center">
            <p class="text-sm text-gray-400">Belum ada paket ujian pada tahun {{ tahun }}.</p>
            <p class="text-xs text-gray-300 mt-1">Buat paket dulu, lalu susun jadwal sesi &amp; penjaganya.</p>
        </div>

        <div v-for="u in ujian" :key="u.id" class="bg-white rounded-2xl border border-gray-200 mb-4 overflow-hidden"
            :class="u.is_dibatalkan ? 'opacity-60' : ''">
            <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-base font-semibold text-gray-900">{{ u.nama }}</h3>
                        <span v-if="u.is_dibatalkan" class="px-2 py-0.5 rounded-lg bg-red-50 text-red-600 text-[11px] font-semibold">Dibatalkan</span>
                        <span v-else-if="u.libur_aktif" class="px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-700 text-[11px] font-semibold">
                            Pembelajaran dimatikan
                        </span>
                        <span v-else class="px-2 py-0.5 rounded-lg bg-amber-50 text-amber-700 text-[11px] font-semibold">
                            Pembelajaran masih berjalan
                        </span>
                    </div>
                    <p class="text-xs text-gray-400 mt-0.5">
                        {{ u.rentang }}<span v-if="u.durasi_hari > 1"> · {{ u.durasi_hari }} hari</span>
                        · {{ u.sesi.length }} sesi
                        <span v-if="u.belum_penjaga" class="text-amber-600 font-semibold"> · {{ u.belum_penjaga }} belum ada penjaga</span>
                    </p>
                    <p v-if="u.is_dibatalkan && u.alasan_pembatalan" class="text-[11px] text-red-500 mt-0.5">{{ u.alasan_pembatalan }}</p>
                </div>

                <div v-if="!u.is_dibatalkan" class="flex flex-wrap gap-2 shrink-0">
                    <button @click="bukaUbahPaket(u)"
                        class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">
                        Edit Paket
                    </button>
                    <button @click="bukaSesi(u)" class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold">+ Sesi</button>
                    <button @click="bukaGenerator(u)" class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold">Susun Massal</button>
                    <button @click="sebar(u)" :disabled="!u.belum_penjaga"
                        class="px-3 py-1.5 rounded-lg bg-violet-50 text-violet-700 text-xs font-semibold disabled:opacity-40">
                        Sebar Penjaga
                    </button>
                    <button @click="sinkronLibur(u)" :disabled="!u.sesi.length"
                        class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 text-xs font-semibold disabled:opacity-40">
                        {{ u.libur_aktif ? 'Perbarui Libur' : 'Matikan Pembelajaran' }}
                    </button>
                    <button @click="bukaBatal(u)" class="px-3 py-1.5 rounded-lg bg-red-50 text-red-600 text-xs font-semibold">Batalkan</button>
                </div>
            </div>

            <!-- ══ Ruangan & penempatan peserta ══
                 Satuan ujian adalah RUANG, bukan kelas: satu ruang berisi
                 campuran santri beberapa kelas yang diselang-seling supaya
                 tidak duduk bersebelahan dengan teman sekelasnya. -->
            <div v-if="!u.is_dibatalkan" class="px-5 py-3 border-t border-gray-100 bg-slate-50/60">
                <div class="flex items-center justify-between gap-3 flex-wrap mb-2">
                    <p class="text-xs font-bold text-gray-600">
                        RUANGAN
                        <span class="font-normal text-gray-400">
                            {{ u.ruangan.ruangan }} ruang · {{ u.ruangan.ditempatkan }}/{{ u.ruangan.daya_tampung }} kursi terisi
                            <span v-if="u.ruangan.kelas_terlibat"> · {{ u.ruangan.kelas_terlibat }} kelas</span>
                        </span>
                    </p>
                    <div class="flex gap-2">
                        <button @click="bukaRuangan(u)" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">
                            + Ruang
                        </button>
                        <button @click="bukaSebar(u)" :disabled="!u.ruangan.ruangan"
                            class="px-3 py-1.5 rounded-lg bg-violet-50 text-violet-700 text-xs font-semibold disabled:opacity-40">
                            Sebar Peserta
                        </button>
                    </div>
                </div>

                <div v-if="u.ruangan.per_ruangan.length" class="flex flex-wrap gap-1.5">
                    <div v-for="r in u.ruangan.per_ruangan" :key="r.id"
                        class="inline-flex items-center gap-2 pl-3 pr-1.5 py-1 rounded-lg bg-white border border-gray-200">
                        <!-- aria-label memuat nama ruangnya: `title` saja akan
                             MENGGANTI nama tombol bagi pembaca layar, sehingga
                             ketiga chip terbaca sama persis dan tak terbedakan. -->
                        <button @click="bukaUbahRuangan(u, r)"
                            :title="`Ubah ${r.nama} — nama, kapasitas, atau lokasi`"
                            :aria-label="`Ubah ${r.nama}`"
                            class="text-xs font-semibold text-gray-700 hover:text-indigo-600 hover:underline">
                            {{ r.nama }}
                        </button>
                        <!-- Tiga keadaan, bukan dua: kosong perlu diisi, penuh
                             perlu diketahui sebelum seseorang dicoba dipindah
                             ke sini. -->
                        <span class="text-[11px]" :class="!r.terisi ? 'text-amber-600 font-semibold'
                            : (r.terisi >= r.kapasitas ? 'text-rose-600 font-semibold' : 'text-gray-500')">
                            {{ r.terisi }}/{{ r.kapasitas }}
                        </span>
                        <Link :href="route('admin.smart-education.ujian.ruangan.denah', r.id)"
                            class="text-[11px] font-semibold text-indigo-600 hover:underline">denah</Link>
                        <button @click="hapusRuangan(r)" class="px-1 text-gray-300 hover:text-red-500 text-xs">✕</button>
                    </div>
                </div>
                <p v-else class="text-xs text-gray-400">
                    Belum ada ruang. Tambahkan ruang dulu, lalu sebar santrinya.
                </p>
            </div>

            <div v-if="!u.sesi.length" class="px-5 py-8 text-center text-sm text-gray-400">
                Belum ada sesi. Pakai <b>+ Sesi</b> untuk satu-satu, atau <b>Susun Massal</b> untuk banyak kelas sekaligus.
            </div>

            <table v-else class="w-full">
                <thead>
                    <tr class="bg-gray-50/50 border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Tanggal &amp; Jam</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Ruang / Kelas</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Mata Ujian</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-400 uppercase">Penjaga</th>
                        <th class="px-3 py-3 text-center text-xs font-semibold text-gray-400 uppercase">Status</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold text-gray-400 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr v-for="s in u.sesi" :key="s.id" class="hover:bg-gray-50/40">
                        <td class="px-5 py-3">
                            <p class="text-sm text-gray-800">{{ s.tanggal_label }}</p>
                            <p class="text-xs text-gray-400 tabular-nums">{{ s.jam }} · {{ s.jumlah_jp }} JP</p>
                        </td>
                        <!-- Satuan sesi adalah RUANG; kelas hanya terisi pada
                             sesi pola lama (satu kelas utuh satu sesi). Yang
                             mana pun yang ada, itulah yang ditampilkan — jangan
                             memberi awalan "Ruang", karena nama ruangnya sendiri
                             sudah memuatnya ("Ruang 1"). -->
                        <td class="px-3 py-3 text-sm text-gray-700">
                            <span v-if="s.ruangan">{{ s.ruangan }}</span>
                            <span v-else-if="s.kelas">{{ s.kelas }}</span>
                            <span v-else class="text-gray-300">—</span>
                            <span v-if="s.ruangan && s.kelas" class="block text-[11px] text-gray-400">{{ s.kelas }}</span>
                        </td>
                        <td class="px-3 py-3 text-sm text-gray-700">{{ s.mapel }}</td>
                        <td class="px-3 py-3">
                            <p v-if="s.penjaga" class="text-sm text-gray-800">{{ s.penjaga }}</p>
                            <p v-else class="text-xs text-amber-600 font-semibold">belum ditunjuk</p>
                            <p v-if="s.inval_oleh" class="text-[11px] text-sky-600">→ inval {{ s.inval_oleh }}</p>
                            <!-- Rp 0 dulu disembunyikan, sehingga sesi yang
                                 ditunjuk sebelum tarifnya ada tampak normal
                                 dan tak seorang pun tahu guru itu tidak
                                 dibayar. Sekarang justru paling terlihat. -->
                            <p v-if="s.penjaga_id" class="text-[11px]"
                                :class="s.nominal_vakasi > 0 ? 'text-gray-400' : 'text-amber-600 font-semibold'">
                                <template v-if="s.nominal_vakasi > 0">
                                    {{ rupiah(s.nominal_vakasi) }}<span v-if="s.vakasi_dibayar"> · sudah dibayar</span>
                                </template>
                                <template v-else>Rp 0 — tarif belum diatur saat ditunjuk</template>
                            </p>
                            <!-- Pendamping: punya jadwal & vakasi sendiri,
                                 tapi tidak membawa daftar santri. -->
                            <p v-for="p in s.pendamping" :key="p.id" class="text-[11px] text-violet-700">
                                + {{ p.nama }}
                                <button v-if="!p.dibayar && !u.is_dibatalkan"
                                    @click="lepasPendamping(s, p)"
                                    class="text-gray-300 hover:text-red-500 ml-0.5">✕</button>
                            </p>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span :class="['px-2 py-1 rounded-lg text-[11px] font-semibold', badge(s.status).cls]">
                                {{ badge(s.status).label }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <template v-if="!u.is_dibatalkan">
                                <button @click="bukaPenjaga(s)" class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-[11px] font-semibold">
                                    {{ s.penjaga_id ? 'Ganti' : 'Tunjuk' }}
                                </button>
                                <button v-if="s.penjaga_id" @click="bukaPendamping(s)"
                                    class="ml-1 px-2.5 py-1 rounded-lg bg-violet-50 text-violet-700 text-[11px] font-semibold">
                                    + Pendamping
                                </button>
                                <button v-if="s.penjaga_id && !s.inval_oleh && !s.sudah_dijaga" @click="bukaInval(s)"
                                    class="ml-1 px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 text-[11px] font-semibold">Inval</button>
                                <button v-if="s.inval_oleh && !s.sudah_dijaga" @click="batalInval(s)"
                                    class="ml-1 px-2.5 py-1 rounded-lg bg-amber-50 text-amber-700 text-[11px] font-semibold">Batal Inval</button>
                                <button v-if="!s.vakasi_dibayar" @click="hapusSesi(s)"
                                    class="ml-1 px-2.5 py-1 rounded-lg bg-red-50 text-red-600 text-[11px] font-semibold">Hapus</button>
                            </template>
                            <span v-else class="text-xs text-gray-300">—</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- ═══════════ MODAL: PAKET ═══════════ -->
        <div v-if="modalPaket" class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/50">
            <div class="bg-white rounded-2xl w-full max-w-md p-6">
                <h3 class="text-base font-semibold text-gray-900 mb-1">
                    {{ paketDiedit ? 'Edit Paket — ' + paketDiedit.nama : 'Paket Ujian Baru' }}
                </h3>
                <!-- Rentang tanggal bukan label: ia pagar bagi penambahan sesi
                     DAN penentu hari mana pembelajaran reguler dimatikan. -->
                <p v-if="paketDiedit" class="text-xs text-gray-500 leading-relaxed mb-4">
                    Mengubah tanggal akan <b>memasang ulang tanda libur pembelajaran</b> mengikuti rentang baru:
                    hari yang keluar kembali jadi pembelajaran biasa, hari yang masuk ikut diliburkan dan
                    jurnalnya terisi otomatis. Sesi yang sudah ada harus tetap berada di dalam rentang.
                </p>
                <div class="space-y-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama <span class="text-red-500">*</span></label>
                        <input v-model="fPaket.nama" type="text" placeholder="cth: UAS Semester 1" :class="inp" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Mulai <span class="text-red-500">*</span></label>
                            <input v-model="fPaket.tanggal_mulai" type="date" :class="inp" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">
                                Selesai <span class="text-gray-400 font-normal">(opsional)</span>
                            </label>
                            <input v-model="fPaket.tanggal_selesai" type="date" :min="fPaket.tanggal_mulai" :class="inp" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Keterangan</label>
                        <textarea v-model="fPaket.keterangan" rows="2" :class="inp"></textarea>
                    </div>
                </div>
                <div class="flex gap-2 mt-5">
                    <button @click="modalPaket = false" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 text-sm font-semibold">Batal</button>
                    <button @click="simpanPaket" :disabled="!fPaket.nama || !fPaket.tanggal_mulai || busy"
                        class="flex-1 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold disabled:opacity-50">
                        {{ busy ? 'Menyimpan…' : 'Simpan' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══════════ MODAL: SESI ═══════════ -->
        <div v-if="modalSesi" class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/50">
            <div class="bg-white rounded-2xl w-full max-w-lg p-6">
                <h3 class="text-base font-semibold text-gray-900">Tambah Sesi Ujian</h3>
                <p class="text-xs text-gray-400 mt-0.5 mb-4">{{ paketAktif?.nama }} · {{ paketAktif?.rentang }}</p>
                <div class="space-y-3">
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal</label>
                            <select v-model="fSesi.tanggal" :class="inp">
                                <option v-for="t in paketAktif?.tanggal_cakupan ?? []" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Jam Mulai</label>
                            <input v-model="fSesi.jam_mulai" type="time" :class="inp" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Jam Selesai</label>
                            <input v-model="fSesi.jam_selesai" type="time" :class="inp" />
                        </div>
                    </div>
                    <!-- Satuan sesi: RUANG (pola baru) atau KELAS (pola lama).
                         Dulu hanya kelas, sehingga paket berbasis ruang tidak
                         bisa dibuatkan sesi sama sekali dari layar ini. -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Satuan sesi</label>
                        <div class="flex gap-2 text-xs mb-2">
                            <button @click="fSesi.satuan = 'ruang'" :disabled="!(paketAktif?.ruangan.per_ruangan ?? []).length"
                                :class="[tabRuang(fSesi.satuan === 'ruang'), 'disabled:opacity-40']">Per Ruang</button>
                            <button @click="fSesi.satuan = 'kelas'" :class="tabRuang(fSesi.satuan === 'kelas')">Per Kelas</button>
                        </div>
                        <select v-if="fSesi.satuan === 'ruang'" v-model.number="fSesi.ujian_ruangan_id" :class="inp">
                            <option :value="null">— pilih ruang</option>
                            <option v-for="r in paketAktif?.ruangan.per_ruangan ?? []" :key="r.id" :value="r.id">
                                {{ r.nama }} — {{ r.terisi }}/{{ r.kapasitas }} terisi
                            </option>
                        </select>
                        <select v-else v-model.number="fSesi.kelas_id" :class="inp">
                            <option :value="null">— pilih kelas</option>
                            <option v-for="k in kelasOpsi" :key="k.id" :value="k.id">{{ k.nama }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Mata Ujian</label>
                        <select v-model.number="fSesi.mata_pelajaran_id" :class="inp">
                            <option :value="null">— pilih</option>
                            <option v-for="m in mapelOpsi" :key="m.id" :value="m.id">{{ m.nama }}</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Ruangan</label>
                            <input v-model="fSesi.ruangan" type="text" placeholder="opsional" :class="inp" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Catatan</label>
                            <input v-model="fSesi.catatan" type="text" placeholder="opsional" :class="inp" />
                        </div>
                    </div>
                </div>
                <div class="flex gap-2 mt-5">
                    <button @click="modalSesi = false" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 text-sm font-semibold">Batal</button>
                    <button @click="simpanSesi" :disabled="!sesiValid || busy"
                        class="flex-1 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold disabled:opacity-50">Tambah</button>
                </div>
            </div>
        </div>

        <!-- ═══════════ MODAL: GENERATOR ═══════════ -->
        <div v-if="modalGen" class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/50">
            <div class="bg-white rounded-2xl w-full max-w-2xl max-h-[92vh] overflow-y-auto p-6">
                <h3 class="text-base font-semibold text-gray-900">Susun Sesi Massal</h3>
                <p class="text-xs text-gray-400 mt-0.5 mb-4">
                    Setiap slot jam di bawah akan dibuat untuk <b>setiap {{ fGen.satuan === 'ruang' ? 'ruang' : 'kelas' }}</b>
                    yang dipilih. Sesi yang bertabrakan jam dilewati dan dilaporkan.
                </p>

                <div class="flex gap-2 text-xs mb-2">
                    <button @click="fGen.satuan = 'ruang'" :disabled="!(paketAktif?.ruangan.per_ruangan ?? []).length"
                        :class="[tabRuang(fGen.satuan === 'ruang'), 'disabled:opacity-40']">Per Ruang</button>
                    <button @click="fGen.satuan = 'kelas'" :class="tabRuang(fGen.satuan === 'kelas')">Per Kelas</button>
                </div>

                <label class="block text-sm font-medium text-gray-700 mb-1.5">
                    {{ fGen.satuan === 'ruang' ? 'Ruang' : 'Kelas' }}
                    <span class="text-gray-400 font-normal">({{ genSasaran.length }} dipilih)</span>
                </label>
                <div class="flex flex-wrap gap-1.5 p-3 rounded-xl border border-gray-200 bg-gray-50/50 max-h-36 overflow-y-auto mb-4">
                    <template v-if="fGen.satuan === 'ruang'">
                        <button v-for="r in paketAktif?.ruangan.per_ruangan ?? []" :key="r.id" type="button"
                            @click="toggleSasaran(fGen.ruangan_ids, r.id)"
                            :class="['px-2.5 py-1.5 rounded-lg text-xs font-medium border',
                                fGen.ruangan_ids.includes(r.id) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200']">
                            {{ r.nama }} <span class="opacity-60">· {{ r.terisi }}</span>
                        </button>
                        <p v-if="!(paketAktif?.ruangan.per_ruangan ?? []).length" class="text-xs text-gray-400">
                            Belum ada ruang. Tambahkan ruang dulu, atau susun per kelas.
                        </p>
                    </template>
                    <template v-else>
                        <button v-for="k in kelasOpsi" :key="k.id" type="button" @click="toggleSasaran(fGen.kelas_ids, k.id)"
                            :class="['px-2.5 py-1.5 rounded-lg text-xs font-medium border',
                                fGen.kelas_ids.includes(k.id) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200']">
                            {{ k.nama }}
                        </button>
                    </template>
                </div>

                <div class="flex items-center justify-between mb-2">
                    <label class="block text-sm font-medium text-gray-700">Slot Jam &amp; Mata Ujian</label>
                    <button @click="tambahSlot" class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold">+ Slot</button>
                </div>
                <div v-for="(sl, i) in fGen.slot" :key="i" class="grid grid-cols-12 gap-2 mb-2">
                    <select v-model="sl.tanggal" class="col-span-3 px-2 py-2 rounded-lg border border-gray-200 text-xs">
                        <option v-for="t in paketAktif?.tanggal_cakupan ?? []" :key="t" :value="t">{{ t }}</option>
                    </select>
                    <input v-model="sl.jam_mulai" type="time" class="col-span-2 px-2 py-2 rounded-lg border border-gray-200 text-xs" />
                    <input v-model="sl.jam_selesai" type="time" class="col-span-2 px-2 py-2 rounded-lg border border-gray-200 text-xs" />
                    <select v-model.number="sl.mata_pelajaran_id" class="col-span-4 px-2 py-2 rounded-lg border border-gray-200 text-xs">
                        <option :value="null">— mata ujian</option>
                        <option v-for="m in mapelOpsi" :key="m.id" :value="m.id">{{ m.nama }}</option>
                    </select>
                    <button @click="fGen.slot.splice(i, 1)" class="col-span-1 rounded-lg bg-red-50 text-red-600 text-xs font-bold">×</button>
                </div>

                <p class="text-[11px] text-gray-500 mt-3">
                    Akan dibuat <b>{{ genSasaran.length * fGen.slot.filter(s => s.tanggal && s.jam_mulai && s.jam_selesai && s.mata_pelajaran_id).length }}</b> sesi.
                </p>

                <div class="flex gap-2 mt-5">
                    <button @click="modalGen = false" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 text-sm font-semibold">Batal</button>
                    <button @click="simpanGen" :disabled="!genValid || busy"
                        class="flex-1 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold disabled:opacity-50">Susun</button>
                </div>
            </div>
        </div>

        <!-- ═══════════ MODAL: PENJAGA / INVAL ═══════════ -->
        <div v-if="modalPenjaga" class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/50">
            <div class="bg-white rounded-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-6">
                <h3 class="text-base font-semibold text-gray-900">
                    {{ modePendamping ? 'Tambah Penjaga Pendamping'
                        : (modeInval ? 'Inval Penjaga'
                        : (sesiAktif?.penjaga_id ? 'Ganti Penjaga' : 'Tunjuk Penjaga')) }}
                </h3>
                <p class="text-xs text-gray-400 mt-0.5 mb-1">
                    {{ sesiAktif?.tanggal_label }} · {{ sesiAktif?.jam }} · {{ sesiAktif?.kelas }} — {{ sesiAktif?.mapel }}
                </p>
                <p v-if="modePendamping" class="text-[11px] text-violet-700 bg-violet-50 rounded-lg px-3 py-2 mb-3 leading-snug">
                    Pendamping mendapat jadwal, absensi, JP, dan vakasinya sendiri —
                    tetapi <b>tidak membawa daftar santri</b>. Daftar hadir ruang tetap
                    dipegang penjaga utama, supaya satu santri tidak terabsen dua kali.
                </p>
                <p v-if="modeInval" class="text-[11px] text-sky-700 bg-sky-50 rounded-lg px-3 py-2 mb-3 leading-snug">
                    Penjaga <b>{{ sesiAktif?.penjaga }}</b> berhalangan. Sesi dialihkan ke guru lain; penjaga asli
                    menjadi netral di kinerja dan <b>vakasinya ikut pindah</b> ke pengganti.
                </p>

                <input v-if="modeInval" v-model="fInval.alasan" type="text" placeholder="Alasan (dicatat sebagai jejak keputusan)"
                    class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm mb-3" />

                <input v-model="cariGuru" type="text" placeholder="Cari nama guru…"
                    class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm mb-3" />

                <p v-if="loadingCalon" class="text-xs text-gray-400 py-6 text-center">Memeriksa jadwal setiap guru…</p>
                <div v-else class="rounded-xl border border-gray-200 divide-y divide-gray-50 max-h-72 overflow-y-auto">
                    <button v-for="c in calonTampil" :key="c.id" type="button" :disabled="!c.boleh"
                        @click="pilihPenjaga(c)"
                        class="w-full text-left px-3 py-2.5 hover:bg-gray-50 disabled:bg-gray-50/50 disabled:cursor-not-allowed">
                        <div class="flex items-center justify-between gap-2">
                            <span class="min-w-0">
                                <span class="block text-sm font-medium truncate"
                                    :class="c.boleh ? 'text-gray-800' : 'text-gray-400'">{{ c.nama }}</span>
                                <span v-if="c.alasan" class="block text-[11px] text-red-500">{{ c.alasan }}</span>
                                <span v-else class="block text-[11px] text-gray-400">
                                    Jaga hari ini: {{ c.jaga_hari_ini }} · total paket: {{ c.jaga_paket }}
                                </span>
                            </span>
                            <span v-if="c.id === sesiAktif?.penjaga_id"
                                class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">penjaga saat ini</span>
                        </div>
                    </button>
                    <p v-if="!calonTampil.length" class="px-3 py-6 text-center text-sm text-gray-400">Tidak ada guru yang cocok.</p>
                </div>

                <button @click="modalPenjaga = false" class="w-full mt-4 py-2.5 rounded-xl border border-gray-200 text-gray-600 text-sm font-semibold">Tutup</button>
            </div>
        </div>

        <!-- ═══════════ MODAL: BATALKAN PAKET ═══════════ -->
        <div v-if="modalBatal" class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-black/50">
            <div class="bg-white rounded-2xl w-full max-w-md p-6">
                <h3 class="text-base font-semibold text-gray-900 mb-1">Batalkan "{{ paketAktif?.nama }}"?</h3>
                <p class="text-xs text-gray-500 leading-relaxed mb-4">
                    Jadwal sesi ujian beserta absensinya dihapus dan pembelajaran reguler dipulihkan.
                    <b class="text-gray-700">Sesi yang vakasinya sudah dibayar dipertahankan</b> karena slipnya sudah terbit.
                </p>
                <input v-model="fBatal.alasan" type="text" placeholder="Alasan (opsional)"
                    class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm mb-4" />
                <div class="flex gap-2">
                    <button @click="modalBatal = false" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 text-sm font-semibold">Tutup</button>
                    <button @click="kirimBatal" class="flex-1 py-2.5 rounded-xl bg-red-600 text-white text-sm font-semibold">Ya, Batalkan</button>
                </div>
            </div>
        </div>

        <!-- ══ Dialog: tambah ruang ══ -->
        <Transition name="modal">
            <div v-if="showRuangan" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/40" @click="showRuangan = false"></div>
                <div class="relative bg-white w-full max-w-md rounded-2xl p-6 space-y-4">
                    <h2 class="font-bold text-gray-800">
                        {{ ruangDiedit ? 'Ubah ' + ruangDiedit.nama : 'Tambah Ruang' }} — {{ ujianAktif?.nama }}
                    </h2>

                    <!-- Saat mengubah satu ruang, pilihan "beberapa sekaligus"
                         tidak punya arti dan hanya bisa salah ditekan. -->
                    <div v-if="!ruangDiedit" class="flex gap-2 text-xs">
                        <button @click="modeRuang = 'satu'" :class="tabRuang(modeRuang === 'satu')">Satu ruang</button>
                        <button @click="modeRuang = 'massal'" :class="tabRuang(modeRuang === 'massal')">Beberapa sekaligus</button>
                    </div>

                    <p v-if="ruangDiedit && ruangDiedit.terisi" class="text-[11px] text-gray-500 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                        Sudah ada <b>{{ ruangDiedit.terisi }} santri</b> di ruang ini, jadi kapasitasnya
                        tidak bisa diturunkan di bawah angka itu. Keluarkan atau pindahkan dulu lewat denahnya.
                    </p>

                    <template v-if="ruangDiedit || modeRuang === 'satu'">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama ruang</label>
                            <input v-model="fRuang.nama" type="text" placeholder="Ruang 1 / Lab IPA" :class="inp" />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Kapasitas</label>
                                <input v-model.number="fRuang.kapasitas" type="number"
                                    :min="ruangDiedit ? Math.max(1, ruangDiedit.terisi) : 1" :class="inp" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Lokasi</label>
                                <input v-model="fRuang.lokasi" type="text" placeholder="Gedung A" :class="inp" />
                            </div>
                        </div>
                    </template>

                    <template v-else-if="modeRuang === 'massal'">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Berapa ruang</label>
                                <input v-model.number="fMassal.jumlah" type="number" min="1" max="50" :class="inp" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Kapasitas per ruang</label>
                                <input v-model.number="fMassal.kapasitas" type="number" min="1" :class="inp" />
                            </div>
                        </div>
                        <p class="text-[11px] text-gray-500">
                            Akan dibuat "{{ fMassal.awalan }} 1" sampai "{{ fMassal.awalan }} {{ fMassal.jumlah }}",
                            melanjutkan penomoran ruang yang sudah ada.
                        </p>
                    </template>

                    <div class="flex justify-end gap-3 pt-2">
                        <button @click="showRuangan = false" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-100">Batal</button>
                        <button @click="simpanRuangan" :disabled="sibukRuang"
                            class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold disabled:opacity-60">
                            {{ sibukRuang ? 'Menyimpan…' : 'Simpan' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ══ Dialog: sebar peserta ══ -->
        <Transition name="modal">
            <div v-if="showSebar" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/40" @click="showSebar = false"></div>
                <div class="relative bg-white w-full max-w-2xl rounded-2xl p-6 space-y-4 max-h-[92vh] overflow-y-auto">
                    <div>
                        <h2 class="font-bold text-gray-800">Sebar Peserta — {{ ujianAktif?.nama }}</h2>
                        <p class="text-xs text-gray-500 mt-0.5">
                            {{ ujianAktif?.ruangan.ruangan }} ruang · {{ ujianAktif?.ruangan.daya_tampung }} kursi.
                            Pilih kelasnya dulu, lalu centang nama bila tidak semuanya ikut.
                        </p>
                    </div>

                    <div>
                        <p class="text-sm font-medium text-gray-700 mb-1.5">Kelas yang ikut ujian</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button v-for="k in opsiKelasRuang" :key="k.id" type="button"
                                @click="pilihKelas(k.id)"
                                :class="['px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors',
                                    fSebar.kelas.includes(k.id)
                                        ? 'bg-indigo-600 border-indigo-600 text-white'
                                        : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50']">
                                {{ k.nama }} <span class="opacity-60">· {{ k.santri }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- ══ Centang nama ══
                         Daftar lengkap kelas terpilih. Semua tercentang saat
                         dimuat, karena itu keadaan yang paling sering benar —
                         panitia tinggal mengeluarkan yang perlu dikeluarkan. -->
                    <div v-if="fSebar.kelas.length">
                        <div class="flex items-center justify-between gap-2 mb-1.5 flex-wrap">
                            <p class="text-sm font-medium text-gray-700">
                                Nama peserta
                                <span class="text-xs font-normal text-gray-400">
                                    {{ terpilihJml }} dari {{ calonPeserta.length }} tercentang
                                </span>
                            </p>
                            <div class="flex gap-2 text-[11px] font-semibold">
                                <button @click="centangSemua(true)" class="text-indigo-600 hover:underline">Centang semua</button>
                                <span class="text-gray-300">·</span>
                                <button @click="centangSemua(false)" class="text-gray-500 hover:underline">Kosongkan</button>
                            </div>
                        </div>

                        <!-- Sudah punya ruang vs belum. Inilah pertanyaan yang
                             paling sering ditanyakan di layar ini, jadi ia
                             dijawab sebagai angka di atas, lencana di tiap
                             baris, dan saringan — bukan hanya teks abu-abu. -->
                        <div class="flex items-center gap-2 mb-2 flex-wrap text-[11px]">
                            <span class="px-2 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">
                                {{ sudahBerruang }} sudah punya ruang
                            </span>
                            <span class="px-2 py-1 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 font-semibold">
                                {{ calonPeserta.length - sudahBerruang }} belum
                            </span>
                            <label class="ml-auto inline-flex items-center gap-1.5 cursor-pointer text-gray-600">
                                <input type="checkbox" v-model="hanyaBelum" class="w-3.5 h-3.5 rounded text-indigo-600" />
                                Tampilkan yang belum punya ruang saja
                            </label>
                        </div>

                        <input v-model="cariSantri" type="search" placeholder="Cari nama atau NISN…" :class="inp" />

                        <p v-if="memuatPeserta" class="text-xs text-gray-400 py-6 text-center">Memuat nama…</p>
                        <p v-else-if="!calonPeserta.length" class="text-xs text-gray-400 py-6 text-center">
                            Tidak ada santri aktif di kelas yang dipilih.
                        </p>

                        <div v-else class="mt-2 max-h-64 overflow-y-auto rounded-xl border border-gray-200 divide-y divide-gray-50">
                            <template v-for="grup in calonTersaring" :key="grup.kelas">
                                <div class="flex items-center justify-between gap-2 px-3 py-1.5 bg-gray-50 sticky top-0">
                                    <span class="text-[11px] font-bold text-gray-500 uppercase tracking-wide">
                                        {{ grup.kelas }} <span class="font-normal normal-case">· {{ grup.santri.length }}</span>
                                    </span>
                                    <button @click="centangKelas(grup)" class="text-[11px] font-semibold text-indigo-600 hover:underline">
                                        {{ grup.semua ? 'Kosongkan kelas ini' : 'Centang kelas ini' }}
                                    </button>
                                </div>
                                <label v-for="s in grup.santri" :key="s.id"
                                    class="flex items-center gap-3 px-3 py-2 cursor-pointer hover:bg-indigo-50/40">
                                    <input type="checkbox" :value="s.id" v-model="fSebar.santri"
                                        class="w-4 h-4 rounded text-indigo-600 shrink-0" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm text-gray-800 truncate">{{ s.nama }}</span>
                                        <span class="block text-[11px] text-gray-400">{{ s.nisn || 'NISN —' }}</span>
                                    </span>
                                    <span v-if="s.ruang"
                                        class="shrink-0 inline-flex items-center gap-1 px-2 py-0.5 rounded-md
                                               bg-emerald-50 text-emerald-700 border border-emerald-200
                                               text-[11px] font-semibold">
                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                        {{ s.ruang }}
                                    </span>
                                    <span v-else class="shrink-0 text-[11px] text-amber-600 font-semibold">belum</span>
                                </label>
                            </template>
                        </div>
                    </div>

                    <!-- ══ Tujuan penempatan ══ -->
                    <div v-if="fSebar.kelas.length">
                        <p class="text-sm font-medium text-gray-700 mb-1.5">Tempatkan ke mana</p>
                        <label class="flex items-start gap-2.5 px-3 py-2 rounded-lg border cursor-pointer mb-1.5"
                            :class="fSebar.tujuan === 'semua' ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200'">
                            <input type="radio" value="semua" v-model="fSebar.tujuan" class="mt-0.5 w-4 h-4 text-indigo-600" />
                            <span>
                                <span class="block text-sm font-medium text-gray-800">Bagi rata ke semua ruang</span>
                                <span class="block text-[11px] text-gray-500 leading-snug">
                                    Menulis ulang seluruh penempatan paket ini, termasuk nomor kursi.
                                </span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 px-3 py-2 rounded-lg border cursor-pointer"
                            :class="fSebar.tujuan === 'satu' ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200'">
                            <input type="radio" value="satu" v-model="fSebar.tujuan" class="mt-0.5 w-4 h-4 text-indigo-600" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-gray-800">Masukkan ke satu ruang tertentu</span>
                                <span class="block text-[11px] text-gray-500 leading-snug mb-1.5">
                                    Hanya menambah ke ruang itu — penempatan ruang lain tidak diacak ulang.
                                    Nama yang sudah duduk di ruang lain akan dipindahkan ke sini.
                                </span>
                                <select v-model.number="fSebar.ruangan" :disabled="fSebar.tujuan !== 'satu'"
                                    :class="[inp, 'disabled:bg-gray-50 disabled:text-gray-400']">
                                    <option :value="null">— pilih ruang —</option>
                                    <option v-for="r in (ujianAktif?.ruangan.per_ruangan ?? [])" :key="r.id" :value="r.id">
                                        {{ r.nama }} — {{ r.terisi }}/{{ r.kapasitas }} terisi
                                    </option>
                                </select>
                            </span>
                        </label>
                    </div>

                    <div v-if="fSebar.tujuan === 'semua'">
                        <p class="text-sm font-medium text-gray-700 mb-1.5">Pola penempatan</p>
                        <label v-for="p in POLA" :key="p.nilai"
                            class="flex items-start gap-2.5 px-3 py-2 rounded-lg border cursor-pointer mb-1.5"
                            :class="fSebar.pola === p.nilai ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200'">
                            <input type="radio" :value="p.nilai" v-model="fSebar.pola" class="mt-0.5 w-4 h-4 text-indigo-600" />
                            <span>
                                <span class="block text-sm font-medium text-gray-800">{{ p.label }}</span>
                                <span class="block text-[11px] text-gray-500 leading-snug">{{ p.ket }}</span>
                            </span>
                        </label>
                    </div>

                    <p class="text-[11px] rounded-lg px-3 py-2 border"
                        :class="muatCukup
                            ? 'text-gray-600 bg-gray-50 border-gray-200'
                            : 'text-amber-800 bg-amber-50 border-amber-200 font-semibold'">
                        {{ terpilihJml }} nama tercentang · daya tampung {{ dayaTujuan }} kursi{{ labelTujuan }}.
                        <span v-if="!muatCukup">Kurang {{ terpilihJml - dayaTujuan }} kursi — sisanya tidak akan dapat tempat.</span>
                        <span v-else>Cetak ulang denahnya setelah ini.</span>
                    </p>

                    <div class="flex justify-end gap-3">
                        <button @click="showSebar = false" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-100">Batal</button>
                        <button @click="simpanSebar" :disabled="!bolehSebar"
                            class="px-5 py-2.5 rounded-xl bg-violet-600 text-white text-sm font-semibold disabled:opacity-50">
                            {{ sibukSebar ? 'Menempatkan…' : (fSebar.tujuan === 'satu' ? 'Tempatkan ke Ruang' : 'Sebar Sekarang') }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </AdminLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    ujian: { type: Array, default: () => [] },
    tahun: { type: Number, default: new Date().getFullYear() },
    kelasOpsi: { type: Array, default: () => [] },
    mapelOpsi: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    vakasiJaga: { type: Object, default: () => ({ siap: true, umum: 0, khusus: 0 }) },
    opsiKelasRuang: { type: Array, default: () => [] },
})

// ── Ruangan & penempatan peserta ────────────────────────────────────────
const POLA = [
    { nilai: 'selang_kelas', label: 'Selang-seling kelas (disarankan)',
      ket: 'Santri diacak di dalam kelasnya, lalu diambil bergiliran antar kelas — kursi bersebelahan hampir tidak pernah sekelas.' },
    { nilai: 'acak', label: 'Acak penuh',
      ket: 'Semua dikocok bersama. Kadang menaruh beberapa anak sekelas berurutan.' },
    { nilai: 'urut_nama', label: 'Urut nama per kelas',
      ket: 'Tidak dicampur — satu kelas mengisi ruang berurutan. Untuk ujian yang memang tidak perlu diacak.' },
]

const showRuangan = ref(false)
const showSebar   = ref(false)
const sibukRuang  = ref(false)
const sibukSebar  = ref(false)
const ujianAktif  = ref(null)
const modeRuang   = ref('massal')
const ruangDiedit = ref(null)   // null = dialog ruang sedang menambah, bukan mengubah

const fRuang  = reactive({ nama: '', kapasitas: 20, lokasi: '' })
const fMassal = reactive({ jumlah: 5, kapasitas: 20, awalan: 'Ruang' })
const fSebar  = reactive({ kelas: [], pola: 'selang_kelas', santri: [], tujuan: 'semua', ruangan: null })

// Daftar nama kelas terpilih. Diambil lewat JSON, bukan ikut prop halaman:
// ratusan nama tidak perlu dikirim ulang setiap daftar paket dimuat.
const calonPeserta  = ref([])
const memuatPeserta = ref(false)
const cariSantri    = ref('')
const hanyaBelum    = ref(false)
let   mintaKe = 0

async function muatPeserta() {
    if (!ujianAktif.value || !fSebar.kelas.length) { calonPeserta.value = []; fSebar.santri = []; return }

    // Penanda permintaan: mengklik beberapa kelas cepat-cepat membuat
    // beberapa permintaan berjalan bersamaan, dan yang datang terakhir belum
    // tentu yang terbaru. Hanya jawaban permintaan termutakhir yang dipakai.
    const milikku = ++mintaKe
    memuatPeserta.value = true
    try {
        const q = fSebar.kelas.map((id) => `kelas[]=${id}`).join('&')
        const res = await fetch(
            `${route('admin.smart-education.ujian.calon-peserta', ujianAktif.value.id)}?${q}`,
            { headers: { Accept: 'application/json' } })
        const data = await res.json()
        if (milikku !== mintaKe) return
        calonPeserta.value = data?.data ?? []
        fSebar.santri = calonPeserta.value.map((s) => s.id)   // bawaan: semua ikut
    } catch {
        if (milikku === mintaKe) calonPeserta.value = []
    } finally {
        if (milikku === mintaKe) memuatPeserta.value = false
    }
}

watch(() => [...fSebar.kelas], muatPeserta)

const terpilihJml = computed(() => fSebar.santri.length)

const sudahBerruang = computed(() => calonPeserta.value.filter((s) => s.ruang).length)

const calonTersaring = computed(() => {
    const q = cariSantri.value.trim().toLowerCase()
    const grup = []
    for (const s of calonPeserta.value) {
        if (hanyaBelum.value && s.ruang) continue
        if (q && !`${s.nama} ${s.nisn ?? ''}`.toLowerCase().includes(q)) continue
        let g = grup.find((x) => x.kelas === s.kelas)
        if (!g) { g = { kelas: s.kelas, santri: [] }; grup.push(g) }
        g.santri.push(s)
    }
    // `semua` dipakai tombol per-kelas untuk memilih label yang benar.
    for (const g of grup) g.semua = g.santri.every((s) => fSebar.santri.includes(s.id))
    return grup
})

function centangSemua(nyala) {
    const tampak = calonTersaring.value.flatMap((g) => g.santri).map((s) => s.id)
    fSebar.santri = nyala
        ? [...new Set([...fSebar.santri, ...tampak])]
        : fSebar.santri.filter((id) => !tampak.includes(id))
}

function centangKelas(grup) {
    const ids = grup.santri.map((s) => s.id)
    fSebar.santri = grup.semua
        ? fSebar.santri.filter((id) => !ids.includes(id))
        : [...new Set([...fSebar.santri, ...ids])]
}

const ruangTujuan = computed(() =>
    (ujianAktif.value?.ruangan?.per_ruangan ?? []).find((r) => r.id === fSebar.ruangan))

// Daya tampung yang relevan bergantung pada tujuan: seluruh paket, atau
// kursi yang MASIH KOSONG di satu ruang.
const dayaTujuan = computed(() => fSebar.tujuan === 'satu'
    ? Math.max(0, (ruangTujuan.value?.kapasitas ?? 0) - (ruangTujuan.value?.terisi ?? 0))
    : (ujianAktif.value?.ruangan?.daya_tampung ?? 0))

const labelTujuan = computed(() => fSebar.tujuan === 'satu'
    ? (ruangTujuan.value ? ` tersisa di ${ruangTujuan.value.nama}` : ' (ruang belum dipilih)')
    : '')

const muatCukup = computed(() => terpilihJml.value <= dayaTujuan.value)

const bolehSebar = computed(() => !sibukSebar.value
    && fSebar.kelas.length > 0
    && terpilihJml.value > 0
    && (fSebar.tujuan !== 'satu' || !!fSebar.ruangan))

const tabRuang = (aktif) => [
    'px-3 py-1.5 rounded-lg font-semibold transition-colors',
    aktif ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200',
]

function bukaRuangan(u) {
    ujianAktif.value = u
    ruangDiedit.value = null
    modeRuang.value = u.ruangan.ruangan ? 'satu' : 'massal'
    fRuang.nama = ''; fRuang.kapasitas = 20; fRuang.lokasi = ''
    showRuangan.value = true
}

/** Dialog yang sama, diisi lebih dulu — ini menjadi ubah, bukan tambah. */
function bukaUbahRuangan(u, r) {
    ujianAktif.value = u
    ruangDiedit.value = r
    modeRuang.value = 'satu'
    fRuang.nama = r.nama
    fRuang.kapasitas = r.kapasitas
    fRuang.lokasi = r.lokasi ?? ''
    showRuangan.value = true
}

function simpanRuangan() {
    const u = ujianAktif.value
    sibukRuang.value = true
    const opts = { preserveScroll: true, onFinish: () => { sibukRuang.value = false; showRuangan.value = false } }

    if (ruangDiedit.value) {
        router.put(route('admin.smart-education.ujian.ruangan.update', ruangDiedit.value.id), { ...fRuang }, opts)
        return
    }

    modeRuang.value === 'massal'
        ? router.post(route('admin.smart-education.ujian.ruangan.massal', u.id), { ...fMassal }, opts)
        : router.post(route('admin.smart-education.ujian.ruangan.store', u.id), { ...fRuang }, opts)
}

async function hapusRuangan(r) {
    if (!(await confirm({
        title: `Hapus ${r.nama}?`,
        message: 'Penempatan santri di ruang ini ikut terhapus. Ruang yang sudah dipakai sesi tidak bisa dihapus.',
        variant: 'danger', confirmLabel: 'Ya, hapus',
    }))) return
    router.delete(route('admin.smart-education.ujian.ruangan.destroy', r.id), { preserveScroll: true })
}

function bukaSebar(u) {
    ujianAktif.value = u
    fSebar.kelas = []
    fSebar.pola = 'selang_kelas'
    fSebar.santri = []
    fSebar.tujuan = 'semua'
    fSebar.ruangan = null
    calonPeserta.value = []
    cariSantri.value = ''
    hanyaBelum.value = false
    showSebar.value = true
}

const pilihKelas = (id) => {
    const i = fSebar.kelas.indexOf(id)
    i === -1 ? fSebar.kelas.push(id) : fSebar.kelas.splice(i, 1)
}

function simpanSebar() {
    sibukSebar.value = true
    const opts = { preserveScroll: true, onFinish: () => { sibukSebar.value = false; showSebar.value = false } }

    if (fSebar.tujuan === 'satu') {
        router.post(route('admin.smart-education.ujian.ruangan.tempatkan', fSebar.ruangan),
            { santri: fSebar.santri }, opts)
        return
    }

    // `santri` dikirim hanya bila panitia benar-benar menyaring. Mengirim
    // daftar lengkap pun sah, tapi membiarkannya kosong membuat maksudnya
    // jelas di log: "seluruh anggota kelas", bukan "kebetulan semuanya".
    const semuanya = fSebar.santri.length === calonPeserta.value.length
    router.post(route('admin.smart-education.ujian.sebar-peserta', ujianAktif.value.id),
        { kelas: fSebar.kelas, pola: fSebar.pola, santri: semuanya ? null : fSebar.santri },
        opts)
}

const inp = 'w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-indigo-500 bg-white'
const busy = ref(false)
const filterTahun = ref(props.tahun)
const rupiah = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID')

const kartu = computed(() => [
    { label: 'Paket Ujian', nilai: props.summary.paket ?? 0, bg: 'bg-white border-gray-200', warna: 'text-gray-900' },
    { label: 'Total Sesi', nilai: props.summary.sesi ?? 0, bg: 'bg-indigo-50 border-indigo-100', warna: 'text-indigo-700' },
    { label: 'Belum Ada Penjaga', nilai: props.summary.belum_penjaga ?? 0, bg: 'bg-amber-50 border-amber-100', warna: 'text-amber-700' },
    { label: 'Belum Diabsen', nilai: props.summary.belum_diabsen ?? 0, bg: 'bg-rose-50 border-rose-100', warna: 'text-rose-700' },
])

function badge(st) {
    return {
        belum_penjaga: { label: 'Belum ada penjaga', cls: 'bg-amber-50 text-amber-700' },
        ditugaskan:    { label: 'Ditugaskan', cls: 'bg-sky-50 text-sky-700' },
        inval:         { label: 'Di-inval', cls: 'bg-violet-50 text-violet-700' },
        dijaga:        { label: 'Dijaga', cls: 'bg-emerald-50 text-emerald-700' },
        dijaga_inval:  { label: 'Dijaga (inval)', cls: 'bg-emerald-50 text-emerald-700' },
        tidak_dijaga:  { label: 'Tidak dijaga', cls: 'bg-red-50 text-red-600' },
    }[st] ?? { label: st, cls: 'bg-gray-100 text-gray-600' }
}

const gantiTahun = () => router.get(route('admin.smart-education.ujian.index'),
    { tahun: filterTahun.value }, { preserveState: true, preserveScroll: true })

const kirim = (url, data = {}, metode = 'post') => {
    busy.value = true
    router[metode](url, data, {
        preserveScroll: true,
        onFinish: () => { busy.value = false },
    })
}

// ── Paket ───────────────────────────────────────────────────────────────────
const modalPaket = ref(false)
const paketAktif = ref(null)
const fPaket = reactive({ nama: '', tanggal_mulai: new Date().toISOString().slice(0, 10), tanggal_selesai: '', keterangan: '' })
const paketDiedit = ref(null)   // null = dialog paket sedang membuat, bukan mengubah

function bukaPaket() {
    paketDiedit.value = null
    Object.assign(fPaket, { nama: '', tanggal_mulai: new Date().toISOString().slice(0, 10), tanggal_selesai: '', keterangan: '' })
    modalPaket.value = true
}
/** Dialog yang sama, diisi lebih dulu — ini menjadi ubah, bukan buat baru. */
function bukaUbahPaket(u) {
    paketDiedit.value = u
    Object.assign(fPaket, {
        nama: u.nama,
        tanggal_mulai: u.tanggal_mulai,
        tanggal_selesai: u.tanggal_selesai,
        keterangan: u.keterangan ?? '',
    })
    modalPaket.value = true
}

function simpanPaket() {
    busy.value = true
    const data = { ...fPaket, tanggal_selesai: fPaket.tanggal_selesai || null }
    const opts = {
        preserveScroll: true,
        onSuccess: () => { modalPaket.value = false },
        onFinish: () => busy.value = false,
    }

    paketDiedit.value
        ? router.put(route('admin.smart-education.ujian.update', paketDiedit.value.id), data, opts)
        : router.post(route('admin.smart-education.ujian.store'), data, opts)
}

const modalBatal = ref(false)
const fBatal = reactive({ alasan: '' })
function bukaBatal(u) { paketAktif.value = u; fBatal.alasan = ''; modalBatal.value = true }
function kirimBatal() {
    busy.value = true
    router.post(route('admin.smart-education.ujian.batalkan', paketAktif.value.id), { alasan: fBatal.alasan },
        { preserveScroll: true, onSuccess: () => { modalBatal.value = false }, onFinish: () => busy.value = false })
}

function sinkronLibur(u) {
    kirim(route('admin.smart-education.ujian.sinkron-libur', u.id))
}
function sebar(u) {
    kirim(route('admin.smart-education.ujian.sebar-penjaga', u.id))
}

// ── Sesi ────────────────────────────────────────────────────────────────────
const modalSesi = ref(false)
const fSesi = reactive({ tanggal: '', jam_mulai: '07:30', jam_selesai: '09:30', satuan: 'ruang',
    ujian_ruangan_id: null, kelas_id: null, mata_pelajaran_id: null, ruangan: '', catatan: '' })

const sesiValid = computed(() => fSesi.tanggal && fSesi.jam_mulai && fSesi.jam_selesai
    && fSesi.mata_pelajaran_id
    && (fSesi.satuan === 'ruang' ? !!fSesi.ujian_ruangan_id : !!fSesi.kelas_id))

function bukaSesi(u) {
    paketAktif.value = u
    Object.assign(fSesi, {
        tanggal: u.tanggal_cakupan[0], jam_mulai: '07:30', jam_selesai: '09:30',
        // Paket yang sudah punya ruang mulai di mode ruang: itu satuan yang
        // benar sejak rombak, dan memilihkannya menghemat satu klik.
        satuan: u.ruangan.per_ruangan.length ? 'ruang' : 'kelas',
        ujian_ruangan_id: null, kelas_id: null, mata_pelajaran_id: null, ruangan: '', catatan: '',
    })
    modalSesi.value = true
}
function simpanSesi() {
    busy.value = true
    // Hanya satuan yang dipakai yang dikirim: mengirim keduanya membuat
    // tambahSesi() memilih ruang dan diam-diam mengabaikan kelasnya.
    const { satuan, ...sisa } = fSesi
    const data = satuan === 'ruang'
        ? { ...sisa, kelas_id: null }
        : { ...sisa, ujian_ruangan_id: null }

    router.post(route('admin.smart-education.ujian.sesi.store', paketAktif.value.id), data,
        { preserveScroll: true, onSuccess: () => { modalSesi.value = false }, onFinish: () => busy.value = false })
}
async function hapusSesi(s) {
    if (!(await confirm({ title: `Hapus sesi ${s.ruangan || s.kelas || ''} ${s.jam}?`, message: 'Jadwal & absensi sesi ini ikut terhapus.', variant: 'danger', confirmLabel: 'Ya, Hapus' }))) return
    kirim(route('admin.smart-education.ujian.sesi.destroy', s.id), {}, 'delete')
}

// ── Generator ───────────────────────────────────────────────────────────────
const modalGen = ref(false)
const fGen = reactive({ satuan: 'ruang', ruangan_ids: [], kelas_ids: [], slot: [] })

/** Sasaran yang sedang dipakai — ruang atau kelas, tidak pernah keduanya. */
const genSasaran = computed(() => fGen.satuan === 'ruang' ? fGen.ruangan_ids : fGen.kelas_ids)

const genValid = computed(() => genSasaran.value.length > 0
    && fGen.slot.some(s => s.tanggal && s.jam_mulai && s.jam_selesai && s.mata_pelajaran_id))

function bukaGenerator(u) {
    paketAktif.value = u
    fGen.satuan = u.ruangan.per_ruangan.length ? 'ruang' : 'kelas'
    fGen.ruangan_ids = []
    fGen.kelas_ids = []
    fGen.slot = [{ tanggal: u.tanggal_cakupan[0], jam_mulai: '07:30', jam_selesai: '09:30', mata_pelajaran_id: null }]
    modalGen.value = true
}
const toggleSasaran = (daftar, id) => {
    const i = daftar.indexOf(id)
    i >= 0 ? daftar.splice(i, 1) : daftar.push(id)
}
const tambahSlot = () => {
    const akhir = fGen.slot[fGen.slot.length - 1]
    fGen.slot.push({
        tanggal: akhir?.tanggal ?? paketAktif.value.tanggal_cakupan[0],
        jam_mulai: akhir?.jam_selesai ?? '07:30', jam_selesai: '', mata_pelajaran_id: null,
    })
}
function simpanGen() {
    busy.value = true
    // Satu kunci saja yang dikirim — pemeriksaan `required_without` di server
    // mengandalkan yang lain benar-benar tidak ada.
    const sasaran = fGen.satuan === 'ruang'
        ? { ruangan_ids: fGen.ruangan_ids }
        : { kelas_ids: fGen.kelas_ids }

    router.post(route('admin.smart-education.ujian.sesi.generate', paketAktif.value.id), {
        ...sasaran,
        slot: fGen.slot.filter(s => s.tanggal && s.jam_mulai && s.jam_selesai && s.mata_pelajaran_id),
    }, { preserveScroll: true, onSuccess: () => { modalGen.value = false }, onFinish: () => busy.value = false })
}

// ── Penjaga & inval ─────────────────────────────────────────────────────────
const modalPenjaga = ref(false)
const modeInval = ref(false)
const modePendamping = ref(false)
const sesiAktif = ref(null)
const calon = ref([])
const loadingCalon = ref(false)
const cariGuru = ref('')
const fInval = reactive({ alasan: '' })

const calonTampil = computed(() => {
    const q = cariGuru.value.trim().toLowerCase()
    return q ? calon.value.filter(c => c.nama.toLowerCase().includes(q)) : calon.value
})

async function muatCalon(s) {
    loadingCalon.value = true; calon.value = []
    try {
        const res = await fetch(route('admin.smart-education.ujian.sesi.calon-penjaga', s.id),
            { headers: { Accept: 'application/json' } })
        calon.value = (await res.json())?.data?.calon ?? []
    } catch (_) { calon.value = [] } finally { loadingCalon.value = false }
}
function bukaPenjaga(s) {
    sesiAktif.value = s; modeInval.value = false; modePendamping.value = false; cariGuru.value = ''
    modalPenjaga.value = true; muatCalon(s)
}

/**
 * Tambah penjaga pendamping. Memakai dialog yang sama dengan penunjukan
 * penjaga — daftar calonnya pun sama, karena syarat tak-boleh-menjaga
 * (bentrok jadwal, sudah menjaga ruang lain) berlaku identik.
 */
function bukaPendamping(s) {
    sesiAktif.value = s; modeInval.value = false; modePendamping.value = true; cariGuru.value = ''
    modalPenjaga.value = true; muatCalon(s)
}

async function lepasPendamping(s, p) {
    if (!(await confirm({
        title: `Lepas ${p.nama} dari sesi ini?`,
        message: 'Jadwal dan absensi pendamping untuk sesi ini ikut dihapus.',
        variant: 'danger', confirmLabel: 'Ya, lepas',
    }))) return

    router.post(route('admin.smart-education.ujian.sesi.lepas-pendamping', s.id),
        { tenaga_pendidik_id: p.id }, { preserveScroll: true })
}
function bukaInval(s) {
    sesiAktif.value = s; modeInval.value = true; modePendamping.value = false; cariGuru.value = ''; fInval.alasan = ''
    modalPenjaga.value = true; muatCalon(s)
}
function pilihPenjaga(c) {
    const url = modePendamping.value
        ? route('admin.smart-education.ujian.sesi.pendamping', sesiAktif.value.id)
        : (modeInval.value
            ? route('admin.smart-education.ujian.sesi.inval', sesiAktif.value.id)
            : route('admin.smart-education.ujian.sesi.penjaga', sesiAktif.value.id))
    const data = modePendamping.value
        ? { tenaga_pendidik_id: c.id }
        : (modeInval.value
            ? { pengganti_id: c.id, alasan: fInval.alasan }
            : { penjaga_id: c.id })

    busy.value = true
    router.post(url, data, {
        preserveScroll: true,
        onSuccess: () => { modalPenjaga.value = false },
        onFinish: () => busy.value = false,
    })
}
async function batalInval(s) {
    if (!(await confirm({ title: 'Batalkan inval sesi ini?', message: 'Sesi kembali menjadi tugas penjaga yang ditunjuk.', confirmLabel: 'Ya, Batalkan' }))) return
    kirim(route('admin.smart-education.ujian.sesi.batal-inval', s.id))
}
</script>
