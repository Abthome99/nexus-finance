import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import App from '../src/App.vue'
import router from '../src/router'

/**
 * Reproduit le démarrage réel : createApp(App).use(pinia).use(router).mount('#app')
 * puis vérifie ce qui est rendu sur /login et après navigation vers /dashboard.
 */
async function bootAndMount(path: string) {
  setActivePinia(createPinia())
  const div = document.createElement('div')
  div.id = 'app'
  document.body.innerHTML = ''
  document.body.appendChild(div)

  await router.push(path)
  router.isReady().catch(() => {})
  await new Promise(r => setTimeout(r, 50))

  const { createApp } = await import('vue')
  const app = createApp(App)
  app.use(createPinia())
  app.use(router)
  app.mount(div)
  await new Promise(r => setTimeout(r, 100))
  return div.innerHTML
}

describe('Rendu réel de l application (reproduction du symptôme utilisateur)', () => {
  beforeEach(() => { localStorage.clear() })

  it('/login affiche UNIQUEMENT le formulaire de connexion', async () => {
    const html = await bootAndMount('/login')
    console.log('=== HTML RENDU SUR /login ===\n' + html.slice(0, 600))
    expect(html).toContain('Connexion')
    expect(html).not.toContain('Étape 4')      // le dashboard ne doit pas être là
    expect(html).not.toContain('Tableau de bord')
  })

  it('/dashboard sans token redirige vers /login', async () => {
    const html = await bootAndMount('/dashboard')
    console.log('=== HTML RENDU SUR /dashboard (sans token) ===\n' + html.slice(0, 600))
    expect(html).not.toContain('Étape 4')      // garde auth doit rediriger
  })
})
