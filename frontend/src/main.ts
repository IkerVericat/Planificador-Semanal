import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'

const app = createApp(App)

app.use(createPinia())
app.use(router)

app.mount('#app')

// En `npm run dev` vite-plugin-pwa no registra service worker: se registra solo el de las notificaciones
// (sin caché, así no interfiere con la recarga en caliente). En producción lo carga el SW de Workbox.
if (import.meta.env.DEV && 'serviceWorker' in navigator) {
  navigator.serviceWorker.register('/push-sw.js').catch(() => {
    // Sin service worker las notificaciones salen como "no disponibles"
  })
}
