<script setup>
/**
 * Prestasi Santri — pencatatan dari HP guru.
 *
 * Dipakai di lokasi lomba, selagi fotonya masih ada di galeri. Prestasi
 * yang ditunda sampai kembali ke kantor sering tidak pernah tercatat.
 *
 * Formulirnya sengaja pendek: judul, peringkat, tingkat, tanggal, santri,
 * foto. Sisanya (kategori, penyelenggara, tempat, deskripsi) ada tapi
 * dilipat — berdiri di lapangan bukan tempat mengisi delapan kolom.
 */
import { ref, computed, onMounted } from 'vue'
import api from '../api'
import { toast } from '../store/toast'
import PageHeader from '../components/PageHeader.vue'

const memuat = ref(true)
const sibuk = ref(false)
const daftar = ref([])
const milikSaya = ref([])
const opsi = ref({ kategori: {}, tingkat: {}, peringkat: {}, maks_foto: 6, santri: [] })

const mode = ref('daftar')      // daftar | isi
const rinciTerbuka = ref(false)
const cari = ref('')
const foto = ref([])
const sertifikat = ref(null)

const f = ref(kosong())
function kosong() {
    return {
        judul: '', deskripsi: '', kategori: 'akademik',
        tingkat: 'pesantren', peringkat: 'juara_1',
        penyelenggara: '', tempat: '',
        tanggal: new Date().toISOString().slice(0, 10),
        santri: [],
    }
}

async function muat() {
    memuat.value = true
    try {
        const [a, b] = await Promise.all([api.get('/prestasi'), api.get('/prestasi/opsi')])
        daftar.value = a.data.data ?? []
        milikSaya.value = a.data.milik_saya ?? []
        opsi.value = { ...opsi.value, ...b.data }
    } catch (_) {
        toast.error('Gagal memuat prestasi.')
    } finally {
        memuat.value = false
    }
}
onMounted(muat)

const santriTampil = computed(() => {
    const q = cari.value.trim().toLowerCase()
    const cocok = q
        ? opsi.value.santri.filter((x) => x.nama.toLowerCase().includes(q) || String(x.nisn || '').includes(q))
        : opsi.value.santri
    return cocok.filter((x) => !f.value.santri.includes(x.id)).slice(0, 40)
})
const namaSantri = (id) => opsi.value.santri.find((x) => x.id === id)?.nama || `#${id}`

function pilih(id) {
    const i = f.value.santri.indexOf(id)
    i === -1 ? f.value.santri.push(id) : f.value.santri.splice(i, 1)
}

function pilihFoto(e) {
    foto.value = Array.from(e.target.files || []).slice(0, opsi.value.maks_foto)
}

function mulai() {
    f.value = kosong()
    foto.value = []; sertifikat.value = null
    cari.value = ''; rinciTerbuka.value = false
    mode.value = 'isi'
}

async function simpan() {
    if (!f.value.judul.trim()) { toast.error('Judul prestasi belum diisi.'); return }
    if (!f.value.santri.length) { toast.error('Pilih minimal satu santri.'); return }

    sibuk.value = true
    try {
        const fd = new FormData()
        for (const [k, v] of Object.entries(f.value)) {
            if (k === 'santri') v.forEach((id) => fd.append('santri[]', id))
            else if (v !== '' && v !== null) fd.append(k, v)
        }
        foto.value.forEach((x) => fd.append('foto[]', x))
        if (sertifikat.value) fd.append('sertifikat', sertifikat.value)

        const r = (await api.post('/prestasi', fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        })).data

        toast.success(r.message || 'Prestasi tersimpan.')
        mode.value = 'daftar'
        await muat()
    } catch (e) {
        const p = e.response?.data
        toast.error(p?.message || Object.values(p?.errors || {})[0]?.[0] || 'Gagal menyimpan prestasi.')
    } finally {
        sibuk.value = false
    }
}

const juara = (p) => ['juara_1', 'juara_2', 'juara_3'].includes(p.peringkat)
</script>

<template>
    <div>
        <PageHeader title="Prestasi Santri" />

        <div class="px-4 pb-24 pt-3">
            <div v-if="memuat" class="pt-16 flex justify-center">
                <div class="w-8 h-8 border-2 border-[#0C78FF] border-t-transparent rounded-full animate-spin"></div>
            </div>

            <!-- ══ Daftar ══ -->
            <template v-else-if="mode === 'daftar'">
                <button type="button" @click="mulai"
                    class="w-full py-3 rounded-2xl bg-[#0C78FF] text-white text-[13px] font-bold mb-3 active:scale-[.99] transition">
                    + Catat Prestasi Baru
                </button>

                <p class="text-[12px] text-gray-400 mb-3">
                    Satu prestasi bisa untuk satu santri atau satu tim. Foto cukup diunggah
                    sekali dan muncul di PWA wali seluruh anggotanya.
                </p>

                <div v-if="daftar.length" class="space-y-2.5">
                    <div v-for="p in daftar" :key="p.id" class="rounded-2xl bg-white border border-gray-100 overflow-hidden">
                        <img v-if="p.foto.length" :src="p.foto[0].url" :alt="p.judul"
                            class="w-full h-36 object-cover" loading="lazy" />
                        <div class="p-3.5">
                            <div class="flex items-center gap-1.5 flex-wrap mb-1">
                                <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full"
                                    :class="juara(p) ? 'bg-amber-400 text-amber-950' : 'bg-emerald-50 text-emerald-700'">
                                    {{ p.peringkat_label }}
                                </span>
                                <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-blue-50 text-[#0C78FF]">
                                    {{ p.tingkat_label }}
                                </span>
                                <span v-if="p.tim" class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-sky-50 text-sky-700">
                                    TIM · {{ p.santri.length }}
                                </span>
                                <span v-if="milikSaya.includes(p.id)" class="text-[10px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">
                                    catatan saya
                                </span>
                            </div>
                            <p class="text-[14px] font-extrabold text-gray-900 leading-tight">{{ p.judul }}</p>
                            <p class="text-[12px] text-gray-400 mt-0.5">{{ p.tanggal_teks }}</p>
                            <p class="text-[12px] text-gray-600 mt-1">
                                {{ p.santri.map(s => s.nama).join(', ') }}
                            </p>
                        </div>
                    </div>
                </div>

                <div v-else class="rounded-2xl bg-white border border-gray-100 py-14 text-center">
                    <p class="text-[13px] text-gray-400">Belum ada prestasi tercatat.</p>
                </div>
            </template>

            <!-- ══ Formulir ══ -->
            <template v-else>
                <button type="button" @click="mode = 'daftar'"
                    class="text-[12px] font-bold text-gray-500 mb-3">← Batal</button>

                <div class="rounded-2xl bg-white border border-gray-100 p-4 space-y-3">
                    <div>
                        <label class="block text-[12px] font-bold text-gray-600 mb-1">Judul prestasi</label>
                        <input v-model="f.judul" type="text" placeholder="mis. Juara 1 MTQ Kabupaten"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-[13px]" />
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[12px] font-bold text-gray-600 mb-1">Peringkat</label>
                            <select v-model="f.peringkat" class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-[13px]">
                                <option v-for="(l, v) in opsi.peringkat" :key="v" :value="v">{{ l }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[12px] font-bold text-gray-600 mb-1">Tingkat</label>
                            <select v-model="f.tingkat" class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-[13px]">
                                <option v-for="(l, v) in opsi.tingkat" :key="v" :value="v">{{ l }}</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[12px] font-bold text-gray-600 mb-1">Tanggal</label>
                        <input v-model="f.tanggal" type="date"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-[13px]" />
                    </div>

                    <!-- Foto: langsung dari kamera HP. -->
                    <div>
                        <label class="block text-[12px] font-bold text-gray-600 mb-1">
                            Foto <span class="font-normal text-gray-400">(maks {{ opsi.maks_foto }})</span>
                        </label>
                        <input type="file" accept="image/*" multiple capture="environment" @change="pilihFoto"
                            class="block w-full text-[12px] text-gray-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-[12px] file:font-bold file:bg-blue-50 file:text-[#0C78FF]" />
                        <p v-if="foto.length" class="text-[11px] text-gray-500 mt-1">{{ foto.length }} foto dipilih</p>
                    </div>

                    <!-- Rincian tambahan dilipat: di lapangan, kolom yang
                         jarang diisi hanya memperlambat. -->
                    <button type="button" @click="rinciTerbuka = !rinciTerbuka"
                        class="w-full text-left text-[12px] font-bold text-[#0C78FF] py-1">
                        {{ rinciTerbuka ? '− Sembunyikan rincian' : '+ Rincian lain (kategori, penyelenggara, deskripsi)' }}
                    </button>

                    <template v-if="rinciTerbuka">
                        <div>
                            <label class="block text-[12px] font-bold text-gray-600 mb-1">Kategori</label>
                            <select v-model="f.kategori" class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-[13px]">
                                <option v-for="(l, v) in opsi.kategori" :key="v" :value="v">{{ l }}</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <input v-model="f.penyelenggara" type="text" placeholder="Penyelenggara"
                                class="px-3 py-2.5 rounded-xl border border-gray-200 text-[13px]" />
                            <input v-model="f.tempat" type="text" placeholder="Tempat"
                                class="px-3 py-2.5 rounded-xl border border-gray-200 text-[13px]" />
                        </div>
                        <textarea v-model="f.deskripsi" rows="3" placeholder="Ceritakan lombanya untuk wali santri…"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-[13px]"></textarea>
                        <div>
                            <label class="block text-[12px] font-bold text-gray-600 mb-1">Sertifikat</label>
                            <input type="file" accept="image/*,application/pdf" @change="sertifikat = $event.target.files?.[0] || null"
                                class="block w-full text-[12px] text-gray-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-[12px] file:font-bold file:bg-gray-100 file:text-gray-700" />
                        </div>
                    </template>
                </div>

                <!-- ══ Santri ══ -->
                <div class="rounded-2xl bg-white border border-gray-100 p-4 mt-3">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-[12px] font-bold text-gray-600">Santri penerima</p>
                        <span v-if="f.santri.length" class="text-[11px] font-bold text-[#0C78FF]">{{ f.santri.length }} dipilih</span>
                    </div>

                    <div v-if="f.santri.length" class="space-y-1.5 mb-2">
                        <div v-for="id in f.santri" :key="id"
                            class="flex items-center gap-2 px-3 py-2 rounded-xl bg-blue-50">
                            <span class="text-[13px] text-gray-800 truncate flex-1">{{ namaSantri(id) }}</span>
                            <button type="button" @click="pilih(id)" class="text-gray-400 text-[12px] font-bold px-1">✕</button>
                        </div>
                    </div>

                    <input v-model="cari" type="search" placeholder="Cari nama atau NISN…"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-[13px] mb-2" />
                    <div class="max-h-56 overflow-y-auto rounded-xl border border-gray-100 divide-y divide-gray-50">
                        <button v-for="x in santriTampil" :key="x.id" type="button" @click="pilih(x.id)"
                            class="w-full text-left px-3 py-2.5 hover:bg-gray-50 active:bg-gray-100">
                            <span class="block text-[13px] text-gray-800 truncate">{{ x.nama }}</span>
                            <span class="block text-[11px] text-gray-400">{{ x.nisn || '—' }}</span>
                        </button>
                        <p v-if="!santriTampil.length" class="px-3 py-4 text-[12px] text-gray-400 text-center">
                            Tidak ada santri yang cocok.
                        </p>
                    </div>
                </div>

                <p class="text-[11px] text-gray-400 mt-3">
                    Setelah disimpan, prestasi langsung tampil di PWA wali santri
                    dan walinya menerima notifikasi.
                </p>

                <button @click="simpan" :disabled="sibuk"
                    class="w-full py-3 rounded-2xl bg-[#0C78FF] text-white text-[13px] font-bold mt-3 disabled:opacity-50">
                    {{ sibuk ? 'Menyimpan…' : 'Simpan Prestasi' }}
                </button>
            </template>
        </div>
    </div>
</template>
