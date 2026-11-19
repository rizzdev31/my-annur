<script setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import Layout from './Layout.vue'
import SpriteIkon from './components/SpriteIkon.vue'
import ToastHost from './components/ToastHost.vue'
import { auth } from './store/auth'

const route = useRoute()
// Pratinjau ikut memakai shell (topbar + bottom nav) supaya komponennya
// dinilai dalam konteks sesungguhnya, bukan di halaman kosong.
const useShell = computed(() => !route.meta.guest && !route.meta.bare)

onMounted(() => { if (auth.isLoggedIn && !auth.santri) auth.fetchMe() })
</script>

<template>
    <!-- Sprite ikon dipasang sekali di akar; <Ikon> di mana pun merujuk ke sini. -->
    <SpriteIkon />
    <Layout v-if="useShell"><router-view /></Layout>
    <router-view v-else />
    <ToastHost />
</template>
