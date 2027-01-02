<script setup lang="ts">
import { onMounted } from 'vue'
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()

onMounted(() => {
  auth.restoreUser()
  window.addEventListener('nexus:unauthorized', () => {
    auth.user = null
  })
})
</script>

<template>
  <router-view />
</template>