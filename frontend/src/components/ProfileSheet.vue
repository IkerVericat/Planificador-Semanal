<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ApiError } from '@/api'
import { useAuthStore } from '@/stores/auth'
import { useNotificationsStore } from '@/stores/notifications'
import type { ViewName } from '@/types/api'
import AppIcon from './AppIcon.vue'
import BottomSheet from './BottomSheet.vue'
import PushHint from './PushHint.vue'
import SegmentedControl from './SegmentedControl.vue'

defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()

const auth = useAuthStore()
const notifications = useNotificationsStore()
const testSent = ref(false)

/** El interruptor solo se puede tocar cuando hay algo que activar o desactivar */
const canToggle = computed(() => notifications.status === 'on' || notifications.status === 'off')

function toggleNotifications(): void {
  testSent.value = false
  if (notifications.status === 'on') notifications.disable()
  else notifications.enable()
}

async function sendTest(): Promise<void> {
  testSent.value = (await notifications.sendTest()) > 0
}
const router = useRouter()
const error = ref<string | null>(null)
const loggingOut = ref(false)

const VIEW_OPTIONS: { value: ViewName; label: string }[] = [
  { value: 'week', label: 'Semana' },
  { value: 'month', label: 'Mes' },
  { value: 'year', label: 'Año' },
]

const SHORTCUTS: [string[], string][] = [
  [['N'], 'Nueva tarea'],
  [['←', '→'], 'Periodo anterior / siguiente'],
  [['T'], 'Volver a hoy'],
  [['1', '2', '3'], 'Semana / Mes / Año'],
  [['Ctrl', 'Z'], 'Deshacer el último cambio'],
]

const defaultView = computed<ViewName>({
  get: () => auth.user?.default_view ?? 'week',
  set: async (value) => {
    error.value = null
    try {
      await auth.updateProfile({ default_view: value })
    } catch (e) {
      error.value = e instanceof ApiError ? e.message : 'No se ha podido guardar.'
    }
  },
})

async function logout(): Promise<void> {
  loggingOut.value = true
  try {
    await auth.logout()
  } catch {
    // La sesión local ya se ha cerrado aunque falle la llamada
  } finally {
    loggingOut.value = false
    emit('close')
    await router.replace({ name: 'login' })
  }
}
</script>

<template>
  <BottomSheet :open="open" title="Tu cuenta" @close="emit('close')">
    <div v-if="auth.user" class="space-y-6">
      <div>
        <p class="font-semibold">{{ auth.user.name }}</p>
        <p class="text-sm text-muted">{{ auth.user.email }}</p>
      </div>

      <div>
        <p id="default-view-label" class="label">Vista al abrir la app</p>
        <SegmentedControl v-model="defaultView" :options="VIEW_OPTIONS" label="Vista al abrir la app" />
        <p v-if="error" class="field-error" role="alert">{{ error }}</p>
      </div>

      <div>
        <p class="label">Notificaciones</p>
        <div class="rounded-2xl border border-line bg-card p-3">
          <div class="flex items-center gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary">
              <AppIcon name="bell" :size="18" />
            </span>
            <div class="min-w-0 flex-1">
              <p id="push-switch-label" class="font-medium">Avisos de tareas</p>
              <p class="text-sm text-muted">
                {{ notifications.isOn ? 'Activos en este dispositivo' : 'Desactivados en este dispositivo' }}
              </p>
            </div>
            <button
              type="button"
              role="switch"
              aria-labelledby="push-switch-label"
              :aria-checked="notifications.isOn"
              :disabled="!canToggle || notifications.busy"
              class="relative inline-flex h-8 w-13 shrink-0 items-center rounded-full p-1 transition-colors disabled:opacity-50"
              :class="notifications.isOn ? 'bg-primary' : 'bg-line'"
              @click="toggleNotifications"
            >
              <span
                class="size-6 rounded-full bg-card shadow-sm transition-transform duration-200"
                :class="notifications.isOn ? 'translate-x-5' : 'translate-x-0'"
              />
            </button>
          </div>

          <button
            v-if="notifications.isOn"
            type="button"
            class="mt-3 min-h-11 w-full rounded-xl bg-surface text-sm font-medium transition hover:bg-primary-soft"
            @click="sendTest"
          >
            {{ testSent ? 'Enviada ✓ · Enviar otra' : 'Enviar notificación de prueba' }}
          </button>
        </div>
        <PushHint v-if="notifications.status !== 'off'" />
        <p v-else-if="notifications.error" class="field-error" role="alert">{{ notifications.error }}</p>
      </div>

      <div class="hidden lg:block">
        <p class="label">Atajos de teclado</p>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
          <template v-for="[keys, action] in SHORTCUTS" :key="action">
            <dt>
              <kbd
                v-for="key in keys"
                :key="key"
                class="mr-1 inline-flex min-w-6 justify-center rounded-md border border-line bg-surface px-1.5 font-sans text-xs"
                >{{ key }}</kbd
              >
            </dt>
            <dd class="text-muted">{{ action }}</dd>
          </template>
        </dl>
      </div>

      <button
        type="button"
        class="min-h-12 w-full rounded-xl border border-line font-medium text-red-600 hover:bg-red-50"
        :disabled="loggingOut"
        @click="logout"
      >
        Cerrar sesión
      </button>
    </div>
  </BottomSheet>
</template>
