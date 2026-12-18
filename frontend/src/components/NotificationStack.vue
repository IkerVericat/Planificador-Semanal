<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useNotificationsStore, type InAppNotification } from '@/stores/notifications'
import { usePlannerStore } from '@/stores/planner'
import AppIcon from './AppIcon.vue'

/**
 * Avisos dentro de la app (cuando llega un push con la app a la vista).
 * Apilados uno detrás de otro; al pasar el ratón, enfocar o tocar la pila se despliegan.
 * Cada uno se cierra solo al acabar su barra de progreso (en pausa mientras la pila está desplegada),
 * con la ✕ o deslizándolo hacia un lado.
 */
const DURATION_MS = 8000
const GAP = 8
/** Cuánto asoma cada aviso de detrás cuando la pila está recogida */
const PEEK = 10
/** Desplazamiento a partir del cual soltar el aviso lo cierra */
const SWIPE_CLOSE = 80

const notifications = useNotificationsStore()
const planner = usePlannerStore()
const router = useRouter()

const expanded = ref(false)
const heights = reactive(new Map<number, number>())
const swipe = reactive({ id: 0, startX: 0, dx: 0 })

const elements = new Map<number, HTMLElement>()
const observer = new ResizeObserver((entries) => {
  for (const entry of entries) {
    const id = Number((entry.target as HTMLElement).dataset.id)
    heights.set(id, (entry.target as HTMLElement).offsetHeight)
  }
})

function track(id: number, el: Element | null): void {
  const previous = elements.get(id)
  if (previous === el) return
  if (previous) observer.unobserve(previous)
  if (el instanceof HTMLElement) {
    elements.set(id, el)
    observer.observe(el)
  } else {
    elements.delete(id)
    heights.delete(id)
  }
}

onBeforeUnmount(() => observer.disconnect())

const items = computed(() => notifications.items)
const frontHeight = computed(() => heights.get(items.value[0]?.id ?? -1) ?? 0)

/** Posición de cada aviso: desplegados uno bajo otro; recogidos, asomando por debajo del primero */
function offset(index: number): number {
  if (!expanded.value) return index * PEEK
  return items.value.slice(0, index).reduce((sum, item) => sum + (heights.get(item.id) ?? 0) + GAP, 0)
}

const stackHeight = computed(() => {
  const count = items.value.length
  if (count === 0) return 0
  const last = items.value[count - 1]!
  return expanded.value ? offset(count - 1) + (heights.get(last.id) ?? 0) : frontHeight.value + (count - 1) * PEEK
})

function itemStyle(item: InAppNotification, index: number): Record<string, string> {
  const scale = expanded.value ? 1 : 1 - index * 0.05
  const dx = swipe.id === item.id ? swipe.dx : 0
  return {
    zIndex: String(items.value.length - index),
    transform: `translate3d(${dx}px, ${offset(index)}px, 0) scale(${scale})`,
    opacity: swipe.id === item.id ? String(Math.max(0, 1 - Math.abs(dx) / 220)) : '1',
    // Recogidos, los de detrás miden lo mismo que el primero para que solo asome el borde
    ...(expanded.value || index === 0 ? {} : { height: `${frontHeight.value}px` }),
    transition: swipe.id === item.id ? 'none' : '',
  }
}

function label(item: InAppNotification): string {
  return item.message.data?.type === 'test' ? 'Prueba' : 'Recordatorio'
}

function color(item: InAppNotification): string | undefined {
  return item.message.data?.color ?? undefined
}

function goToDay(item: InAppNotification): void {
  const url = item.message.data?.url
  if (url) router.push(url)
  notifications.dismiss(item.id)
}

function openTask(item: InAppNotification): void {
  const data = item.message.data
  goToDay(item)
  if (!data?.task_id || !data.date) return
  planner.openEdit({
    task_id: data.task_id,
    date: data.date,
    original_date: data.original_date ?? data.date,
    start_time: data.start_time ?? null,
    end_time: data.end_time ?? null,
    title: item.message.title,
    notes: null,
    category_id: data.category_id ?? null,
    is_completed: false,
    is_recurring: data.is_recurring ?? false,
  })
}

function onPointerDown(item: InAppNotification, event: PointerEvent): void {
  if ((event.target as HTMLElement).closest('button')) return
  swipe.id = item.id
  swipe.startX = event.clientX
  swipe.dx = 0
  ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
}

function onPointerMove(event: PointerEvent): void {
  if (swipe.id) swipe.dx = event.clientX - swipe.startX
}

function onPointerUp(): void {
  if (!swipe.id) return
  if (Math.abs(swipe.dx) > SWIPE_CLOSE) notifications.dismiss(swipe.id)
  swipe.id = 0
  swipe.dx = 0
}
</script>

<template>
  <section
    aria-label="Notificaciones"
    aria-live="polite"
    class="pointer-events-none fixed inset-x-0 top-[max(0.75rem,env(safe-area-inset-top))] z-[60] flex justify-center px-3 lg:left-auto lg:right-6 lg:top-6 lg:w-96 lg:px-0"
  >
    <TransitionGroup
      tag="ol"
      name="notice"
      class="pointer-events-auto relative w-full max-w-sm transition-[height] duration-300"
      :style="{ height: `${stackHeight}px` }"
      @mouseenter="expanded = true"
      @mouseleave="expanded = false"
      @focusin="expanded = true"
      @focusout="expanded = false"
    >
      <li
        v-for="(item, index) in items"
        :key="item.id"
        class="notice absolute inset-x-0 top-0 origin-bottom touch-pan-y select-none"
        :class="{ 'is-behind': !expanded && index > 0 }"
        :style="itemStyle(item, index)"
        @pointerdown="onPointerDown(item, $event)"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerUp"
        @click="!expanded && index > 0 && (expanded = true)"
      >
        <article
          :ref="(el) => track(item.id, el as Element | null)"
          :data-id="item.id"
          class="notice-card relative overflow-hidden rounded-2xl border border-card/70 bg-card/85 shadow-xl shadow-ink/10 ring-1 ring-ink/5 backdrop-blur-xl backdrop-saturate-150"
        >
          <div class="notice-content flex gap-3 p-3 pr-1.5">
            <div
              class="relative flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-ink"
              :style="color(item) ? { backgroundColor: color(item) } : undefined"
            >
              <AppIcon name="bell" :size="20" class="bell-ring" />
              <span class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-primary ring-2 ring-card" />
            </div>

            <div class="min-w-0 flex-1 py-0.5">
              <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">
                {{ label(item) }} <span aria-hidden="true">·</span> ahora
              </p>
              <p class="truncate font-semibold leading-snug text-ink">{{ item.message.title }}</p>
              <p class="text-sm leading-snug text-muted">{{ item.message.body }}</p>

              <div v-if="item.message.data?.type === 'reminder'" class="mt-2 flex gap-2">
                <button
                  type="button"
                  class="min-h-11 rounded-xl bg-primary px-4 text-sm font-medium text-on-primary transition hover:bg-primary-dark active:scale-[0.97]"
                  @click="openTask(item)"
                >
                  Abrir tarea
                </button>
                <button
                  type="button"
                  class="min-h-11 rounded-xl px-3 text-sm font-medium text-muted transition hover:bg-primary-soft hover:text-ink"
                  @click="goToDay(item)"
                >
                  Ver el día
                </button>
              </div>
            </div>

            <button
              type="button"
              class="flex size-11 shrink-0 items-center justify-center rounded-full text-muted transition hover:bg-primary-soft hover:text-ink"
              aria-label="Cerrar aviso"
              @click="notifications.dismiss(item.id)"
            >
              <AppIcon name="close" :size="16" />
            </button>
          </div>

          <div class="notice-track absolute inset-x-0 bottom-0 h-[3px] bg-ink/5" aria-hidden="true">
            <div
              class="notice-progress h-full origin-left bg-primary/60"
              :style="{
                animationDuration: `${DURATION_MS}ms`,
                animationPlayState: expanded ? 'paused' : 'running',
                ...(color(item) ? { backgroundColor: color(item) } : {}),
              }"
              @animationend="notifications.dismiss(item.id)"
            />
          </div>
        </article>
      </li>
    </TransitionGroup>
  </section>
</template>
