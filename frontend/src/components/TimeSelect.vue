<script setup lang="ts">
import { computed } from 'vue'

/**
 * Hora con dos desplegables (hora y minutos). Se usa en Android en lugar de `<input type="time">`
 * porque el selector nativo de Samsung no tiene botón para confirmar la hora.
 * El valor es "HH:mm", o "" sin hora si es `optional`.
 */
const model = defineModel<string>({ required: true })
const props = defineProps<{ id: string; optional?: boolean }>()

const pad = (value: number): string => String(value).padStart(2, '0')
const HOURS = Array.from({ length: 24 }, (_, hour) => pad(hour))

const hour = computed({
  get: () => model.value.slice(0, 2),
  set: (value: string) => {
    model.value = value === '' ? '' : `${value}:${minute.value || '00'}`
  },
})

const minute = computed({
  get: () => model.value.slice(3, 5),
  set: (value: string) => {
    model.value = `${hour.value || '00'}:${value}`
  },
})

/** De 5 en 5, más el minuto actual si no es múltiplo de 5, para no perderlo al guardar */
const minutes = computed(() => {
  const values = Array.from({ length: 12 }, (_, i) => pad(i * 5))
  if (minute.value && !values.includes(minute.value)) values.push(minute.value)
  return values.sort()
})
</script>

<template>
  <div class="flex items-center gap-1">
    <select :id="props.id" v-model="hour" class="input min-w-0 flex-1 appearance-none px-2 text-center">
      <option v-if="props.optional" value="">--</option>
      <option v-for="value in HOURS" :key="value" :value="value">{{ value }}</option>
    </select>
    <span aria-hidden="true">:</span>
    <select
      v-model="minute"
      class="input min-w-0 flex-1 appearance-none px-2 text-center disabled:opacity-50"
      aria-label="Minutos"
      :disabled="!hour"
    >
      <option v-if="!hour" value="">--</option>
      <option v-for="value in minutes" :key="value" :value="value">{{ value }}</option>
    </select>
  </div>
</template>
