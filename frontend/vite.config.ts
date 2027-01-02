import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// Proxy dev vers l'API Laravel locale (backend from zero, port 8899).
export default defineConfig({
  plugins: [vue()],
  server: {
    port: 5173,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8899',
        changeOrigin: true,
      },
    },
  },
  build: {
    // Code-splitting : ECharts (lourd, utilisé seulement par le Dashboard) isolé du bundle
    // principal — garde le chargement initial léger sur toutes les autres vues.
    rollupOptions: {
      output: {
        manualChunks: {
          echarts: ['echarts'],
          vendor: ['vue', 'vue-router', 'pinia'],
        },
      },
    },
  },
})