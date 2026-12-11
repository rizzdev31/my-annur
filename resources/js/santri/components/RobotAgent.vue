<script setup>
/**
 * Maskot An Nur Agent — SVG, bukan GIF.
 *
 * Alasannya tiga dan semuanya praktis: SVG ikut berganti saat tema gelap
 * dinyalakan, beratnya nol kilobyte di atas markup yang sudah ada, dan
 * geraknya bisa benar-benar BERHENTI saat pemakai meminta prefers-reduced-
 * motion — GIF akan terus berputar apa pun yang diminta pemakai.
 *
 * Tiga keadaan, dan masing-masing punya pekerjaan:
 *   diam    — bernapas pelan; robotnya hidup tapi tidak menuntut perhatian
 *   melambai— sapaan saat layar Agent dibuka
 *   berpikir— mata menyipit + antena berdenyut, menemani gelembung mengetik
 */
defineProps({
    laku: { type: String, default: 'diam' },   // diam | melambai | berpikir
    ukuran: { type: Number, default: 96 },
})
</script>

<template>
    <svg class="robot" :class="`robot--${laku}`" :width="ukuran" :height="ukuran"
         viewBox="0 0 120 120" role="img" aria-label="Maskot An Nur Agent">
        <defs>
            <linearGradient id="rb-badan" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#4C7DF0" />
                <stop offset="1" stop-color="#0129AB" />
            </linearGradient>
            <linearGradient id="rb-kaca" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#0B1B46" />
                <stop offset="1" stop-color="#15295F" />
            </linearGradient>
        </defs>

        <!-- Bayangan: menambatkan robot ke lantai, kalau tidak ia tampak
             mengambang tanpa sebab saat bernapas. -->
        <ellipse class="rb-bayang" cx="60" cy="108" rx="26" ry="5" />

        <g class="rb-apung">
            <!-- Antena -->
            <line class="rb-tiang" x1="60" y1="24" x2="60" y2="14" />
            <circle class="rb-lampu" cx="60" cy="11" r="4.5" />

            <!-- Badan + lengan kiri (diam) -->
            <rect class="rb-badan" x="36" y="74" width="48" height="28" rx="12" />
            <rect class="rb-lengan" x="26" y="78" width="9" height="19" rx="4.5" />

            <!-- Lengan kanan: titik putarnya di bahu, bukan di tengah lengan,
                 supaya lambaiannya berayun seperti lengan dan bukan berputar
                 seperti jarum. -->
            <g class="rb-lambai">
                <rect x="85" y="78" width="9" height="19" rx="4.5" />
            </g>

            <!-- Kepala -->
            <rect class="rb-kepala" x="28" y="24" width="64" height="48" rx="18" />
            <rect class="rb-kaca" x="36" y="32" width="48" height="32" rx="13" />

            <g class="rb-mata">
                <circle cx="50" cy="48" r="5.5" />
                <circle cx="70" cy="48" r="5.5" />
            </g>
            <!-- Mata menyipit saat berpikir: dua garis menggantikan dua
                 lingkaran, jadi tidak perlu aset kedua. -->
            <g class="rb-sipit">
                <rect x="44" y="46" width="12" height="3.4" rx="1.7" />
                <rect x="64" y="46" width="12" height="3.4" rx="1.7" />
            </g>
        </g>
    </svg>
</template>

<style scoped>
.robot { display: block; overflow: visible; }

.rb-bayang { fill: rgba(1, 25, 80, .18); }
.rb-tiang { stroke: #4C7DF0; stroke-width: 3; stroke-linecap: round; }
.rb-lampu { fill: #7FE3C0; }
.rb-badan, .rb-kepala { fill: url(#rb-badan); }
.rb-lengan, .rb-lambai rect { fill: #3C6AE0; }
.rb-kaca { fill: url(#rb-kaca); }
.rb-mata circle { fill: #7FE3C0; }
.rb-sipit rect { fill: #7FE3C0; opacity: 0; }

/* ── Diam: bernapas ────────────────────────────────────────────────────────
   2,8 detik per tarikan — lebih cepat dari ini terbaca sebagai gelisah. */
.rb-apung { animation: rb-napas 2.8s ease-in-out infinite; transform-origin: 60px 100px; }
@keyframes rb-napas {
    0%, 100% { transform: translateY(0); }
    50%      { transform: translateY(-3px); }
}
.rb-bayang { animation: rb-bayang 2.8s ease-in-out infinite; transform-origin: 60px 108px; }
@keyframes rb-bayang {
    0%, 100% { transform: scaleX(1); opacity: .18; }
    50%      { transform: scaleX(.92); opacity: .12; }
}

/* Kedip: jeda panjang lalu satu kedipan cepat. Kedipan berirama tetap
   terbaca sebagai mesin; yang hidup berkedip tak terduga. */
.rb-mata { animation: rb-kedip 5.4s ease-in-out infinite; transform-origin: 60px 48px; }
@keyframes rb-kedip {
    0%, 92%, 100% { transform: scaleY(1); }
    95%           { transform: scaleY(.1); }
}

.rb-lampu { animation: rb-lampu 2.8s ease-in-out infinite; }
@keyframes rb-lampu {
    0%, 100% { opacity: .55; r: 4.5; }
    50%      { opacity: 1; r: 5.2; }
}

/* ── Melambai ───────────────────────────────────────────────────────────── */
.rb-lambai { transform-origin: 89px 82px; }
.robot--melambai .rb-lambai { animation: rb-lambai 1s ease-in-out 3; }
@keyframes rb-lambai {
    0%, 100% { transform: rotate(0deg); }
    25%      { transform: rotate(-34deg); }
    75%      { transform: rotate(-12deg); }
}

/* ── Berpikir ───────────────────────────────────────────────────────────── */
.robot--berpikir .rb-mata { opacity: 0; animation: none; }
.robot--berpikir .rb-sipit rect { opacity: 1; }
.robot--berpikir .rb-lampu { animation: rb-pikir .9s ease-in-out infinite; }
@keyframes rb-pikir {
    0%, 100% { opacity: .35; }
    50%      { opacity: 1; }
}

/* Gerak di sini hiasan: saat pemakai memintanya berhenti, tidak ada
   informasi yang ikut hilang. */
@media (prefers-reduced-motion: reduce) {
    .rb-apung, .rb-bayang, .rb-mata, .rb-lampu, .rb-lambai { animation: none; }
}
</style>
