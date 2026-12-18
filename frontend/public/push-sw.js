/* global self */
// Notificaciones Web Push. El service worker que genera vite-plugin-pwa lo carga con importScripts
// (vite.config.ts → workbox.importScripts). JavaScript sin compilar: no uses import ni TypeScript.

/** Safari (macOS e iOS) retira la suscripción si un push no muestra notificación */
const mustAlwaysShow = /Safari/.test(self.navigator.userAgent) && !/Chrome|Chromium|Android/.test(self.navigator.userAgent)

function windowClients() {
  return self.clients.matchAll({ type: 'window', includeUncontrolled: true })
}

self.addEventListener('push', (event) => {
  let message
  try {
    message = event.data ? event.data.json() : {}
  } catch {
    message = { title: 'Planificador', body: event.data ? event.data.text() : '' }
  }

  event.waitUntil(
    (async () => {
      const clients = await windowClients()
      const visible = clients.filter((client) => client.visibilityState === 'visible')

      // Con la app a la vista se muestra el aviso dentro de ella (NotificationStack)
      for (const client of visible) client.postMessage({ type: 'push', payload: message })
      if (!mustAlwaysShow && visible.some((client) => client.focused)) return

      await self.registration.showNotification(message.title || 'Planificador', {
        body: message.body || '',
        tag: message.tag,
        renotify: Boolean(message.tag),
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-192.png',
        lang: 'es',
        timestamp: Date.now(),
        vibrate: [80, 40, 80],
        data: message.data || { url: '/' },
      })
    })(),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const path = (event.notification.data && event.notification.data.url) || '/'

  event.waitUntil(
    (async () => {
      const clients = await windowClients()
      const client = clients.find((c) => new URL(c.url).origin === self.location.origin)

      if (client) {
        await client.focus()
        client.postMessage({ type: 'open', url: path })
        return
      }
      await self.clients.openWindow(new URL(path, self.location.origin).href)
    })(),
  )
})
