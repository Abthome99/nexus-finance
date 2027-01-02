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
})