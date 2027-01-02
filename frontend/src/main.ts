import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import './assets/styles.css'

// Refonte v2 — restaurer le thème persisté AVANT le montage :
// corrige le bug « index.html fige data-theme=dark et le choix localStorage est ignoré au rechargement ».
const savedTheme = localStorage.getItem('nexus_theme')
if (savedTheme === 'light' || savedTheme === 'dark') {
  document.documentElement.setAttribute('data-theme', savedTheme)
}

createApp(App).use(createPinia()).use(router).mount('#app')