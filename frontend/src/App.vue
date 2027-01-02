<script setup lang="ts">
import { onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from './stores/auth'
import AppShell from './components/AppShell.vue'

const auth = useAuthStore()
const route = useRoute()

onMounted(() => {
  auth.restoreUser()
  window.addEventListener('nexus:unauthorized', () => {
    auth.user = null
  })
})
</script>

<template>
  <!-- Refonte v2 : coquille globale (sidebar groupée) hors page de connexion ;
       le NavBar par vue est supprimé — la navigation vit désormais dans AppShell. -->
  <AppShell v-if="route.name !== 'login'">
    <router-view />
  </AppShell>
  <router-view v-else />
</template>
