<template>
    <AdminLayout title="Detail Sesi Kegiatan" subtitle="Smart Controlling">
        <Head :title="`Sesi ${sesi.kegiatan}`" />

        <div class="mb-4">
            <Link :href="route('admin.smart-habbit.controlling.sesi.index', { tanggal: sesi.tanggal })"
                class="text-xs text-gray-400 hover:text-indigo-600">← Papan sesi</Link>
            <h2 class="text-xl font-semibold text-gray-900 mt-1">
                {{ sesi.kegiatan }}
                <span :class="['ml-1 text-[11px] px-2 py-0.5 rounded font-semibold align-middle', warnaStatus[sesi.status]]">
                    {{ sesi.status_label }}
                </span>
                <span v-if="sesi.tidak_lengkap" class="ml-1 text-[11px] px-2 py-0.5 rounded font-semibold align-middle bg-amber-100 text-amber-800">
                    TIDAK LENGKAP
                </span>
            </h2>
            <p class="text-sm text-gray-400 mt-0.5">
                {{ sesi.tanggal }} · {{ sesi.jam_mulai }}–{{ sesi.jam_selesai }}
                <span v-if="sesi.tempat"> · {{ sesi.tempat }}</span>
                <span v-if="sesi.petugas"> · petugas {{ sesi.petugas }}</span>
            </p>
            <p class="text-xs text-gray-400">
                <span v-if="sesi.dibuka_oleh">dibuka {{ sesi.dibuka_pada }} oleh {{ sesi.dibuka_oleh }}</span>
                <span v-if="sesi.ditutup_oleh"> · ditutup {{ sesi.ditutup_pada }} oleh {{ sesi.ditutup_oleh }}</span>
            </p>
            <p v-if="sesi.alasan_ditiadakan" class="text-xs text-gray-500 italic mt-1">{{ sesi.alasan_ditiadakan }}</p>
        </div>

        <div v-if="sesi.is_uji" class="mb-4 rounded-2xl border border-amber-300 bg-amber-100 px-4 py-3 text-sm text-amber-900">
            🧪 Sesi ini bagian dari periode <b>UJI COBA</b> — tidak terbaca di PWA wali, tidak dikirim ke mana pun, dan bisa dibuang.
        </div>

        <!-- Ringkasan -->
        <div class="grid grid-cols-3 md:grid-cols-6 gap-2 mb-4">
            <div v-for="k in kartu" :key="k.label" class="rounded-2xl border border-gray-200 bg-white p-3">
                <p class="text-xl font-bold text-gray-800">{{ k.nilai }}</p>
                <p class="text-[11px] text-gray-500">{{ k.label }}</p>
            </div>
        </div>

        <div class="mb-3 text-xs text-gray-500 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">
            Mengubah status di sini tercatat sebagai <b>koreksi admin</b> ({{ 'sumber: koreksi' }}) — termasuk pada sesi
            yang sudah ditutup. Yang masih <b>belum</b> tidak dihitung sebagai hadir maupun alpha.
        </div>

        <!-- Roster -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500">
                    <tr>
                        <th class="text-left px-3 py-2">Nama</th>
                        <th class="text-left px-3 py-2">Kelas</th>
                        <th class="text-left px-3 py-2">Jam</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-left px-3 py-2">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="r in peserta" :key="r.santri_id">
                        <td class="px-3 py-2 font-medium text-gray-800">{{ r.nama }}</td>
                        <td class="px-3 py-2 text-gray-500">{{ r.kelas }}</td>
                        <td class="px-3 py-2 text-gray-400">{{ r.jam ?? '—' }}</td>
                        <td class="px-3 py-2">
                            <select :value="r.status" @change="ubah(r, $event.target.value)"
                                :class="['px-2 py-1 rounded-lg text-xs font-semibold border', warna[r.status]]">
                                <option v-for="s in pilihan" :key="s" :value="s">{{ label[s] }}</option>
                                <option v-if="r.status === 'belum'" value="belum">Belum ditandai</option>
                            </select>
                        </td>
                        <td class="px-3 py-2 text-xs text-gray-400">{{ r.keterangan }}</td>
                    </tr>
                    <tr v-if="!peserta.length">
                        <td colspan="5" class="px-3 py-10 text-center text-sm text-gray-400">
                            Sesi ini tidak punya baris peserta — begitulah seharusnya sesi yang tidak terlaksana atau ditiadakan.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AdminLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    sesi: { type: Object, required: true },
    peserta: { type: Array, default: () => [] },
    ringkas: { type: Object, default: () => ({}) },
})

const pilihan = ['hadir', 'telat', 'izin', 'sakit', 'alpha']
const label = { belum: 'Belum ditandai', hadir: 'Hadir', telat: 'Telat', izin: 'Izin', sakit: 'Sakit', alpha: 'Alpha' }
const warna = {
    belum: 'bg-gray-50 text-gray-400 border-gray-200', hadir: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    telat: 'bg-amber-50 text-amber-700 border-amber-200', izin: 'bg-sky-50 text-sky-700 border-sky-200',
    sakit: 'bg-violet-50 text-violet-700 border-violet-200', alpha: 'bg-red-50 text-red-700 border-red-200',
}
const warnaStatus = {
    terjadwal: 'bg-gray-100 text-gray-500', berjalan: 'bg-indigo-100 text-indigo-700',
    selesai: 'bg-emerald-100 text-emerald-700', tidak_terlaksana: 'bg-red-100 text-red-700',
    ditiadakan: 'bg-amber-100 text-amber-800',
}

const kartu = computed(() => [
    { label: 'Peserta', nilai: props.ringkas.total ?? 0 },
    { label: 'Belum', nilai: props.ringkas.belum ?? 0 },
    { label: 'Hadir', nilai: props.ringkas.hadir ?? 0 },
    { label: 'Telat', nilai: props.ringkas.telat ?? 0 },
    { label: 'Izin / Sakit', nilai: (props.ringkas.izin ?? 0) + (props.ringkas.sakit ?? 0) },
    { label: 'Alpha', nilai: props.ringkas.alpha ?? 0 },
])

async function ubah(row, status) {
    if (status === row.status || status === 'belum') return
    if (!(await confirm({
        title: `Ubah ${row.nama} menjadi ${label[status]}?`,
        message: 'Tercatat sebagai koreksi admin beserta nama Anda.',
        variant: 'primary', confirmLabel: 'Ya, Ubah',
    }))) {
        router.reload({ only: ['peserta', 'ringkas'] })
        return
    }
    router.post(route('admin.smart-habbit.controlling.sesi.tandai', props.sesi.id),
        { santri_id: row.santri_id, status }, { preserveScroll: true })
}
</script>
