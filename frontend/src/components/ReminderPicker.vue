<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue'
import type { ReminderUnit, TaskReminder } from '@/types/api'
import {
  MAX_REMINDERS,
  REMINDER_PRESETS,
  REMINDER_UNIT_MAX,
  formatReminder,
  formatReminderShort,
  normalizeReminders,
  sameReminder,
  unitName,
} from '@/utils/reminders'
import AppIcon from './AppIcon.vue'
import SegmentedControl from './SegmentedControl.vue'

const props = defineProps<{ allDay?: boolean; error?: string }>()
const reminders = defineModel<TaskReminder[]>({ required: true })

const panelId = useId()
const open = ref(false)
const custom = ref(false)
const customAmount = ref(3)
const customUnit = ref<ReminderUnit>('days')
const customInput = ref<HTMLInputElement | null>(null)

const UNIT_OPTIONS: { value: ReminderUnit; label: string }[] = [
  { value: 'minutes', label: 'Min' },
  { value: 'hours', label: 'Horas' },
  { value: 'days', label: 'Días' },
  { value: 'weeks', label: 'Sem.' },
  { value: 'months', label: 'Meses' },
]

const canAdd = computed(() => reminders.value.length < MAX_REMINDERS)
const customMax = computed(() => REMINDER_UNIT_MAX[customUnit.value])
const customValid = computed(
  () => Number.isInteger(customAmount.value) && customAmount.value >= 1 && customAmount.value <= customMax.value,
)
const customReminder = computed<TaskReminder>(() => ({ amount: customAmount.value, unit: customUnit.value }))
const customDuplicate = computed(() => reminders.value.some((r) => sameReminder(r, customReminder.value)))

function isChosen(reminder: TaskReminder): boolean {
  return reminders.value.some((r) => sameReminder(r, reminder))
}

function add(reminder: TaskReminder): void {
  if (!canAdd.value || isChosen(reminder)) return
  reminders.value = normalizeReminders([...reminders.value, reminder])
  close()
}

function remove(reminder: TaskReminder): void {
  reminders.value = reminders.value.filter((r) => !sameReminder(r, reminder))
}

function close(): void {
  open.value = false
  custom.value = false
}

async function openCustom(): Promise<void> {
  custom.value = true
  await nextTick()
  customInput.value?.select()
}

function step(delta: number): void {
  const next = (Number.isInteger(customAmount.value) ? customAmount.value : 1) + delta
  customAmount.value = Math.min(customMax.value, Math.max(1, next))
}

function addCustom(): void {
  if (customValid.value && !customDuplicate.value) add(customReminder.value)
}
</script>

<template>
  <fieldset>
    <legend class="label flex items-center gap-1.5">
      <AppIcon name="bell" :size="15" />
      Avisos
    </legend>

    <TransitionGroup tag="ul" name="chip" class="flex flex-wrap gap-2">
      <li v-for="reminder in reminders" :key="`${reminder.amount}-${reminder.unit}`">
        <span
          class="inline-flex min-h-11 items-center gap-1 rounded-full bg-primary-soft pl-4 pr-1 text-sm font-medium text-primary"
        >
          {{ formatReminder(reminder, props.allDay) }}
          <button
            type="button"
            class="flex size-9 items-center justify-center rounded-full text-primary/70 transition hover:bg-primary/10 hover:text-primary"
            :aria-label="`Quitar aviso: ${formatReminder(reminder, props.allDay)}`"
            @click="remove(reminder)"
          >
            <AppIcon name="close" :size="14" />
          </button>
        </span>
      </li>
      <li v-if="canAdd" key="add">
        <button
          type="button"
          class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-dashed px-4 text-sm font-medium transition"
          :class="open ? 'border-primary bg-card text-primary' : 'border-line text-muted hover:border-primary hover:text-primary'"
          :aria-expanded="open"
          :aria-controls="panelId"
          @click="open ? close() : (open = true)"
        >
          <AppIcon name="plus" :size="16" />
          {{ reminders.length ? 'Añadir otro' : 'Añadir aviso' }}
        </button>
      </li>
    </TransitionGroup>

    <Transition name="pop">
      <div v-if="open" :id="panelId" class="mt-2 rounded-2xl border border-line bg-surface p-3">
        <div v-if="!custom" class="grid grid-cols-3 gap-2 sm:grid-cols-4">
          <button
            v-for="preset in REMINDER_PRESETS"
            :key="`${preset.amount}-${preset.unit}`"
            type="button"
            class="flex min-h-11 items-center justify-center gap-1 rounded-xl border px-2 text-sm transition"
            :class="
              isChosen(preset)
                ? 'border-transparent bg-primary-soft text-muted'
                : 'border-line bg-card text-ink hover:border-primary active:scale-[0.97]'
            "
            :disabled="isChosen(preset)"
            :aria-label="formatReminder(preset, props.allDay)"
            @click="add(preset)"
          >
            <AppIcon v-if="isChosen(preset)" name="check" :size="14" />
            {{ formatReminderShort(preset) }}
          </button>
          <button
            type="button"
            class="col-span-2 flex min-h-11 items-center justify-center rounded-xl bg-primary px-3 text-sm font-medium text-on-primary transition hover:bg-primary-dark active:scale-[0.97] sm:col-span-2"
            @click="openCustom"
          >
            Personalizado…
          </button>
        </div>

        <div v-else class="space-y-3">
          <div class="flex items-center justify-center gap-3">
            <button
              type="button"
              class="flex size-11 items-center justify-center rounded-full border border-line bg-card transition hover:border-primary disabled:opacity-40"
              aria-label="Uno menos"
              :disabled="customAmount <= 1"
              @click="step(-1)"
            >
              <AppIcon name="minus" :size="18" />
            </button>
            <input
              ref="customInput"
              v-model.number="customAmount"
              type="number"
              inputmode="numeric"
              min="1"
              :max="customMax"
              aria-label="Cantidad"
              class="h-14 w-24 appearance-none rounded-2xl border border-line bg-card text-center text-2xl font-semibold tabular-nums [-moz-appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
              @keydown.enter.prevent="addCustom"
            />
            <button
              type="button"
              class="flex size-11 items-center justify-center rounded-full border border-line bg-card transition hover:border-primary disabled:opacity-40"
              aria-label="Uno más"
              :disabled="customAmount >= customMax"
              @click="step(1)"
            >
              <AppIcon name="plus" :size="18" />
            </button>
          </div>

          <SegmentedControl v-model="customUnit" :options="UNIT_OPTIONS" label="Unidad del aviso" />

          <p class="text-center text-sm" :class="customValid ? 'text-muted' : 'text-red-600'" aria-live="polite">
            <template v-if="!customValid">Elige entre 1 y {{ customMax }} {{ unitName(customUnit, customMax) }}.</template>
            <template v-else-if="customDuplicate">Ya tienes ese aviso.</template>
            <template v-else>
              Te avisaremos <strong class="font-semibold text-ink">{{ formatReminder(customReminder) }}</strong>
            </template>
          </p>

          <div class="flex gap-2">
            <button
              type="button"
              class="min-h-11 flex-1 rounded-xl border border-line bg-card text-sm font-medium"
              @click="custom = false"
            >
              Atrás
            </button>
            <button
              type="button"
              class="min-h-11 flex-1 rounded-xl bg-primary text-sm font-medium text-on-primary transition hover:bg-primary-dark disabled:opacity-50"
              :disabled="!customValid || customDuplicate"
              @click="addCustom"
            >
              Añadir aviso
            </button>
          </div>
        </div>
      </div>
    </Transition>

    <p v-if="props.allDay && reminders.length" class="mt-1.5 text-sm text-muted">
      En las tareas de todo el día, los avisos cuentan desde las 9 AM.
    </p>
    <p v-if="props.error" class="field-error">{{ props.error }}</p>
    <slot />
  </fieldset>
</template>
