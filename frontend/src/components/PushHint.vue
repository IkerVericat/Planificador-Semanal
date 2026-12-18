<script setup lang="ts">
import { computed } from 'vue'
import { useNotificationsStore, type PushStatus } from '@/stores/notifications'
import AppIcon from './AppIcon.vue'

/** Explica por qué no llegarán los avisos a este dispositivo (nada si ya están activas) */
const notifications = useNotificationsStore()

const MESSAGES: Partial<Record<PushStatus, string>> = {
  off: 'Activa las notificaciones en este dispositivo para recibir los avisos.',
  denied: 'Las notificaciones están bloqueadas. Permítelas en los ajustes del sitio del navegador.',
  'needs-install':
    'En iPhone y iPad, añade la app a la pantalla de inicio (Compartir → Añadir a pantalla de inicio) para recibir avisos.',
  unsupported: 'Este navegador no admite notificaciones; los avisos llegarán a tus otros dispositivos.',
  unavailable: 'Las notificaciones no están disponibles en este momento.',
}

const message = computed(() => MESSAGES[notifications.status])
</script>

<template>
  <div v-if="message" class="mt-3 flex items-center gap-3 rounded-2xl border border-line bg-card p-3 text-sm">
    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-primary">
      <AppIcon name="bell" :size="16" />
    </span>
    <p class="flex-1 text-muted">{{ message }}</p>
    <button
      v-if="notifications.status === 'off'"
      type="button"
      class="min-h-11 shrink-0 rounded-xl bg-primary px-4 font-medium text-on-primary transition hover:bg-primary-dark disabled:opacity-60"
      :disabled="notifications.busy"
      @click="notifications.enable()"
    >
      Activar
    </button>
  </div>
  <p v-if="notifications.error" class="field-error" role="alert">{{ notifications.error }}</p>
</template>
