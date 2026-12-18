/* global self */
// Notificaciones Web Push. El service worker que genera vite-plugin-pwa lo carga con importScripts
// (vite.config.ts → workbox.importScripts). JavaScript sin compilar: no uses import ni TypeScript.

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
      // Con la app a la vista, además, el aviso dentro de ella (NotificationStack)
      const clients = await windowClients()
      for (const client of clients) {
        if (client.visibilityState === 'visible') client.postMessage({ type: 'push', payload: message })
      }

      // Siempre se muestra la notificación del sistema: así queda en la bandeja del móvil y en el centro de
      // notificaciones. Además, Apple (Safari e iPhone) retira la suscripción si un push no muestra ninguna.
      await self.registration.showNotification(message.title || 'Planificador', {
        body: message.body || '',
        tag: message.tag,
        renotify: Boolean(message.tag),
        icon: '/icons/icon-192.png',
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
