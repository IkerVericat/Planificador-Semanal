import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { pushApi } from '@/api'
import { base64UrlToBytes, useNotificationsStore } from '../notifications'

vi.mock('@/api', async (importOriginal) => {
  const original = await importOriginal<typeof import('@/api')>()
  return {
    ...original,
    pushApi: { publicKey: vi.fn(), subscribe: vi.fn(), unsubscribe: vi.fn(), test: vi.fn() },
  }
})

describe('notifications store', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('el aviso más nuevo va arriba y como mucho se ven 3', () => {
    const store = useNotificationsStore()

    for (const title of ['A', 'B', 'C', 'D']) store.show({ title, body: '' })

    expect(store.items.map((item) => item.message.title)).toEqual(['D', 'C', 'B'])
  })

  it('un aviso con la misma etiqueta sustituye al anterior', () => {
    const store = useNotificationsStore()

    store.show({ title: 'Dentista', body: 'Mañana · 9 AM', tag: 'task-1-2026-10-15' })
    store.show({ title: 'Otra', body: '' })
    store.show({ title: 'Dentista', body: 'Hoy · 9 AM', tag: 'task-1-2026-10-15' })

    expect(store.items.map((item) => item.message.body)).toEqual(['Hoy · 9 AM', ''])
  })

  it('cierra un aviso', () => {
    const store = useNotificationsStore()
    store.show({ title: 'A', body: '' })

    store.dismiss(store.items[0]!.id)

    expect(store.items).toEqual([])
  })
})

describe('base64UrlToBytes', () => {
  it('decodifica base64url sin relleno', () => {
    expect(Array.from(base64UrlToBytes('AQID_-8'))).toEqual([1, 2, 3, 255, 239])
  })
})

describe('activar las notificaciones', () => {
  const subscription = { endpoint: 'https://web.push.apple.com/abc', toJSON: () => ({ endpoint: 'https://web.push.apple.com/abc' }) }
  const pushManager = { getSubscription: vi.fn(), subscribe: vi.fn() }

  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
    vi.mocked(pushApi.publicKey).mockResolvedValue({ public_key: 'AQID' })
    vi.mocked(pushApi.subscribe).mockResolvedValue({ id: '1' })
    pushManager.getSubscription.mockResolvedValue(null)
    pushManager.subscribe.mockResolvedValue(subscription)
    const registration = { pushManager }
    vi.stubGlobal('PushManager', class {})
    vi.stubGlobal('Notification', { permission: 'default', requestPermission: vi.fn() })
    Object.defineProperty(navigator, 'serviceWorker', {
      configurable: true,
      value: {
        getRegistration: vi.fn().mockResolvedValue(registration),
        ready: Promise.resolve(registration),
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
      },
    })
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    Reflect.deleteProperty(navigator, 'serviceWorker')
  })

  it('suscribe en el mismo toque, sin esperas antes (Safari lo exige)', async () => {
    const store = useNotificationsStore()
    await store.init()
    expect(store.status).toBe('off')

    const pending = store.enable()
    // Sin await: subscribe() ya se ha llamado de forma síncrona
    expect(pushManager.subscribe).toHaveBeenCalledWith(expect.objectContaining({ userVisibleOnly: true }))
    expect(Notification.requestPermission).not.toHaveBeenCalled()

    await pending
    expect(pushApi.subscribe).toHaveBeenCalledWith({ endpoint: 'https://web.push.apple.com/abc' })
    expect(store.status).toBe('on')
  })

  it('si el usuario deniega el permiso queda como bloqueadas', async () => {
    const store = useNotificationsStore()
    await store.init()
    pushManager.subscribe.mockImplementation(async () => {
      ;(Notification as { permission: string }).permission = 'denied'
      throw new DOMException('Denied', 'NotAllowedError')
    })

    await store.enable()

    expect(store.status).toBe('denied')
    expect(store.error).toBeNull()
  })
})
