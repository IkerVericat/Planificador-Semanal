import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { ApiError, pushApi } from '@/api'
import type { PushMessage } from '@/types/api'

/**
 * Estado de las notificaciones push en este dispositivo:
 * - unsupported: el navegador no tiene Web Push
 * - needs-install: iPhone/iPad fuera de la pantalla de inicio (Safari solo lo permite en la PWA instalada)
 * - unavailable: el servidor no tiene claves VAPID o no hay service worker (p. ej. con `npm run dev`)
 * - denied: el usuario las bloqueó en el navegador
 * - off / on: se pueden activar / están activas
 */
export type PushStatus = 'checking' | 'unsupported' | 'needs-install' | 'unavailable' | 'denied' | 'off' | 'on'

/** Aviso dentro de la app (cuando llega un push con la app abierta) */
export interface InAppNotification {
  id: number
  message: PushMessage
}

/** Avisos visibles a la vez dentro de la app */
const MAX_VISIBLE = 3

function isIos(): boolean {
  return /iPhone|iPad|iPod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
}

function isStandalone(): boolean {
  return (
    window.matchMedia?.('(display-mode: standalone)').matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true
  )
}

function pushSupported(): boolean {
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

/** Clave VAPID en base64url → bytes, como la pide pushManager.subscribe */
export function base64UrlToBytes(value: string): Uint8Array<ArrayBuffer> {
  const base64 = (value + '='.repeat((4 - (value.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/')
  const raw = atob(base64)
  const bytes = new Uint8Array(new ArrayBuffer(raw.length))
  for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i)
  return bytes
}

/** Registro del service worker; en desarrollo no hay, así que no se espera para siempre */
async function registration(): Promise<ServiceWorkerRegistration | null> {
  const current = await navigator.serviceWorker.getRegistration()
  if (current) return current
  const timeout = new Promise<null>((resolve) => setTimeout(() => resolve(null), 3000))
  return Promise.race([navigator.serviceWorker.ready, timeout])
}

export const useNotificationsStore = defineStore('notifications', () => {
  const status = ref<PushStatus>('checking')
  const busy = ref(false)
  const error = ref<string | null>(null)
  const items = ref<InAppNotification[]>([])

  let seq = 0
  let publicKey: string | null = null
  /** Registro del service worker ya resuelto, para poder suscribir sin esperas dentro del toque del usuario */
  let workerRegistration: ServiceWorkerRegistration | null = null
  let initialized = false
  let onOpen: (url: string) => void = () => {}

  const isOn = computed(() => status.value === 'on')

  function show(message: PushMessage): void {
    // Un aviso nuevo de la misma tarea y día sustituye al anterior
    const rest = message.tag ? items.value.filter((item) => item.message.tag !== message.tag) : items.value
    items.value = [{ id: ++seq, message }, ...rest].slice(0, MAX_VISIBLE)
  }

  function dismiss(id: number): void {
    items.value = items.value.filter((item) => item.id !== id)
  }

  function onWorkerMessage(event: MessageEvent): void {
    const data = event.data as { type?: string; payload?: PushMessage; url?: string } | null
    if (data?.type === 'push' && data.payload) show(data.payload)
    if (data?.type === 'open' && data.url) onOpen(data.url)
  }

  /**
   * Comprueba el estado y, si ya estaba activo, vuelve a enviar la suscripción al servidor
   * (el navegador puede renovarla, y así queda asociada a la cuenta con la que se ha entrado).
   */
  async function init(options: { onOpen?: (url: string) => void } = {}): Promise<void> {
    if (options.onOpen) onOpen = options.onOpen
    if (initialized) return
    initialized = true

    if (!pushSupported()) {
      status.value = isIos() && !isStandalone() ? 'needs-install' : 'unsupported'
      return
    }

    navigator.serviceWorker.addEventListener('message', onWorkerMessage)
    await refresh()
  }

  async function refresh(): Promise<void> {
    try {
      publicKey ??= (await pushApi.publicKey()).public_key
      const reg = publicKey ? await registration() : null
      workerRegistration = reg
      if (!reg) {
        status.value = 'unavailable'
        return
      }
      if (Notification.permission === 'denied') {
        status.value = 'denied'
        return
      }
      const subscription = await reg.pushManager.getSubscription()
      if (subscription && Notification.permission === 'granted') {
        await pushApi.subscribe(subscription.toJSON() as Parameters<typeof pushApi.subscribe>[0])
        status.value = 'on'
      } else {
        status.value = 'off'
      }
    } catch {
      status.value = 'unavailable'
    }
  }

  /**
   * Suscribe este dispositivo; el navegador pide el permiso al hacerlo. Hay que llamarlo desde un toque del usuario.
   *
   * pushManager.subscribe() es lo PRIMERO que se ejecuta, sin ningún await antes: Safari solo acepta la
   * suscripción dentro del gesto del usuario, y cualquier espera previa (pedir el permiso aparte, buscar el
   * service worker…) hace que la rechace con NotAllowedError. Si ya había suscripción con la misma clave,
   * subscribe() devuelve esa misma.
   */
  async function enable(): Promise<void> {
    if (busy.value) return
    const reg = workerRegistration
    if (!reg || !publicKey) {
      status.value = 'unavailable'
      return
    }
    busy.value = true
    error.value = null
    try {
      const subscription = await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: base64UrlToBytes(publicKey),
      })
      await pushApi.subscribe(subscription.toJSON() as Parameters<typeof pushApi.subscribe>[0])
      status.value = 'on'
    } catch (e) {
      if (Notification.permission === 'denied') {
        status.value = 'denied'
      } else if (e instanceof ApiError) {
        error.value = e.message
      } else {
        console.error('No se ha podido suscribir a las notificaciones push', e)
        error.value = 'No se han podido activar las notificaciones.'
      }
    } finally {
      busy.value = false
    }
  }

  /** Deja de recibir avisos en este dispositivo */
  async function disable(): Promise<void> {
    if (busy.value) return
    busy.value = true
    error.value = null
    try {
      await forgetDevice()
      status.value = 'off'
    } catch (e) {
      error.value = e instanceof ApiError ? e.message : 'No se han podido desactivar las notificaciones.'
    } finally {
      busy.value = false
    }
  }

  /** Borra la suscripción en el servidor y en el navegador (también al cerrar sesión) */
  async function forgetDevice(): Promise<void> {
    if (!pushSupported()) return
    const reg = await navigator.serviceWorker.getRegistration()
    const subscription = await reg?.pushManager.getSubscription()
    if (!subscription) return
    try {
      await pushApi.unsubscribe(subscription.endpoint)
    } catch (e) {
      // Si el servidor ya no la tenía, da igual
      if (!(e instanceof ApiError && e.status === 404)) throw e
    } finally {
      await subscription.unsubscribe()
    }
  }

  async function sendTest(): Promise<number> {
    error.value = null
    try {
      const { sent } = await pushApi.test()
      if (sent === 0) error.value = 'No ha llegado a ningún dispositivo. Desactiva y vuelve a activar las notificaciones.'
      return sent
    } catch (e) {
      error.value = e instanceof ApiError ? e.message : 'No se ha podido enviar la prueba.'
      return 0
    }
  }

  /** Al cerrar sesión: olvida los avisos en pantalla y vuelve a comprobar el estado en el próximo inicio */
  function reset(): void {
    items.value = []
    error.value = null
    status.value = 'checking'
    publicKey = null
    workerRegistration = null
    initialized = false
    if (pushSupported()) navigator.serviceWorker.removeEventListener('message', onWorkerMessage)
  }

  return {
    status,
    busy,
    error,
    items,
    isOn,
    init,
    refresh,
    enable,
    disable,
    forgetDevice,
    sendTest,
    show,
    dismiss,
    reset,
  }
})
