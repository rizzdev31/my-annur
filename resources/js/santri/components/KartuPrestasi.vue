<script setup>
/**
 * Prestasi santri di beranda.
 *
 * Isinya sudah benar sejak dipisah dari capaian Qur'an: satu prestasi
 * terbaik disorot, angkanya menyusul di kaki. Yang diperbaiki di sini
 * bahasa visualnya — supaya ia bersaudara dengan panel kehadiran dan
 * capaian, bukan kartu ketiga dengan padding dan radius temuan sendiri:
 * baris sorot memakai anatomi `.s-baris` (tanda–isi–panah) dan angkanya
 * memakai `.s-kaki`.
 *
 * Satu hal yang memang ditambah: aura emas di belakang foto saat
 * peringkatnya juara 1–3. Penghargaan adalah satu-satunya tempat di portal
 * ini yang layak dapat kemewahan, dan emas sudah jadi warna aksen sistem
 * (--s-accent). Aura itu hiasan murni — artinya tetap dibawa lencana
 * berteks DAN ikon medali, jadi tidak ada informasi yang hilang bagi orang
 * yang tidak bisa melihat warnanya.
 */
import { computed } from 'vue'
import Ikon from './Ikon.vue'

const props = defineProps({
    // { total, juara, sorot: { peringkat, peringkat_label, tingkat_label, judul, tanggal_teks, foto } | null }
    prestasi: { type: Object, default: () => ({ total: 0, juara: 0, sorot: null }) },
    memuat: { type: Boolean, default: false },
})

/** Juara 1–3 ditandai medali + aksen; selain itu tetap dihargai tanpa
 *  berpura-pura juara. */
const juaraUtama = computed(() =>
    ['juara_1', 'juara_2', 'juara_3'].includes(props.prestasi?.sorot?.peringkat))

const sorot = computed(() => props.prestasi?.sorot || null)

const aria = computed(() => {
    const s = sorot.value
    if (!s) return 'Prestasi santri: belum ada yang tercatat'
    return `Prestasi terbaik: ${s.judul}, ${s.peringkat_label} tingkat ${s.tingkat_label}`
        + `${s.tanggal_teks ? ', ' + s.tanggal_teks : ''}. Total ${props.prestasi.total} prestasi`
})
</script>

<template>
    <div class="s-panel">
        <span class="s-panel-kilap" aria-hidden="true"></span>

        <div v-if="memuat" class="s-baris rangka">
            <span class="rangka-foto"></span>
            <span class="s-baris-isi">
                <i class="rangka-garis rangka-garis--lencana"></i>
                <i class="rangka-garis rangka-garis--judul"></i>
                <i class="rangka-garis rangka-garis--ket"></i>
            </span>
        </div>

        <template v-else>
            <RouterLink class="s-baris" :to="{ name: 'prestasi' }" :aria-label="aria">
                <span class="foto" :class="{ 'foto--juara': juaraUtama, 'foto--nihil': !sorot?.foto }">
                    <!-- Aura hanya dekor: di belakang foto, tidak membawa arti. -->
                    <span v-if="juaraUtama" class="aura" aria-hidden="true"></span>
                    <img v-if="sorot?.foto" :src="sorot.foto" alt="" loading="lazy" decoding="async">
                    <Ikon v-else nama="medal" />
                </span>

                <span class="s-baris-isi">
                    <template v-if="sorot">
                        <span class="s-pil s-pil--kuat" :class="juaraUtama ? 'nada--aksen' : 'nada--ok'">
                            <Ikon :nama="juaraUtama ? 'medal' : 'badge-check'" />
                            {{ sorot.peringkat_label }} · {{ sorot.tingkat_label }}
                        </span>
                        <b class="judul">{{ sorot.judul }}</b>
                        <small class="waktu">{{ sorot.tanggal_teks }}</small>
                    </template>
                    <template v-else>
                        <b class="judul">Belum ada prestasi tercatat</b>
                        <small class="waktu">Penghargaan yang diraih ananda akan muncul di sini beserta fotonya.</small>
                    </template>
                </span>

                <Ikon nama="chevron-right" class="s-baris-panah" />
            </RouterLink>

            <!-- Kaki angka hanya digambar kalau ada yang bisa dihitung.
                 "0 prestasi · 0 juara" bukan ringkasan, hanya baris kosong
                 yang membuat panelnya tampak lebih berisi daripada datanya. -->
            <div v-if="prestasi.total" class="s-kaki">
                <span><b class="s-angka">{{ prestasi.total }}</b> prestasi</span>
                <span v-if="prestasi.juara"><b class="s-angka">{{ prestasi.juara }}</b> juara 1–3</span>
                <span v-if="sorot?.tingkat_label" class="kaki-akhir">
                    tertinggi {{ sorot.tingkat_label }}
                </span>
            </div>
        </template>
    </div>
</template>

<style scoped>
.foto {
    position: relative; width: 64px; height: 64px;
    border-radius: var(--s-r); overflow: hidden;
    display: grid; place-items: center;
    background: var(--s-surface-2);
}
.foto img { width: 100%; height: 100%; object-fit: cover; display: block; position: relative; }
.foto--nihil { background: var(--s-accent-soft); color: var(--s-accent-soft-ink); }
.foto--nihil :deep(.ikon) { width: 28px; height: 28px; position: relative; }
/* Cincin emas tipis + aura: hanya untuk juara 1–3. */
.foto--juara { box-shadow: 0 0 0 2px var(--s-accent-dekor), 0 6px 18px -8px rgba(148, 101, 6, .75); }
.aura {
    position: absolute; inset: -40%;
    background: radial-gradient(circle at 30% 20%, rgba(214, 176, 101, .55), transparent 62%);
}

.judul {
    font-size: var(--f-sedang); font-weight: 800; color: var(--s-text); line-height: 1.3;
    /* Judul lomba sering panjang; dipotong dua baris agar tinggi panel tidak
       berubah-ubah dari satu santri ke santri lain. */
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.waktu { font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.4; }
.kaki-akhir {
    margin-left: auto; min-width: 0;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

/* ── Kerangka ───────────────────────────────────────────────────────────── */
.rangka { opacity: .6; animation: denyut 1.4s ease-in-out infinite; }
@keyframes denyut { 50% { opacity: .3; } }
.rangka-foto { width: 64px; height: 64px; border-radius: var(--s-r); background: var(--s-surface-2); }
.rangka-garis { display: block; height: 11px; border-radius: 999px; background: var(--s-surface-2); }
.rangka-garis--lencana { width: 46%; height: 14px; }
.rangka-garis--judul { width: 78%; height: 13px; margin-top: 5px; }
.rangka-garis--ket { width: 34%; margin-top: 5px; }
</style>
