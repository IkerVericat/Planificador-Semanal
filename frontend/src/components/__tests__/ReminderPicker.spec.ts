import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import type { TaskReminder } from '@/types/api'
import ReminderPicker from '../ReminderPicker.vue'

function mountPicker(initial: TaskReminder[] = [], allDay = false) {
  const wrapper = mount(ReminderPicker, {
    props: {
      modelValue: initial,
      allDay,
      'onUpdate:modelValue': (value: TaskReminder[]) => wrapper.setProps({ modelValue: value }),
    },
  })
  return wrapper
}

/** El último "Añadir aviso" es el botón de confirmar del panel personalizado */
const confirmButton = (wrapper: ReturnType<typeof mountPicker>) => {
  const matches = wrapper.findAll('button').filter((b) => b.text() === 'Añadir aviso')
  return matches[matches.length - 1]!
}

const button = (wrapper: ReturnType<typeof mountPicker>, text: string) =>
  wrapper.findAll('button').find((b) => b.text().includes(text) || b.attributes('aria-label') === text)!

describe('ReminderPicker', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('añade un atajo y lo ordena con los demás', async () => {
    const wrapper = mountPicker([{ amount: 1, unit: 'days' }])

    await button(wrapper, 'Añadir otro').trigger('click')
    await button(wrapper, '15 minutos antes').trigger('click')

    expect(wrapper.props('modelValue')).toEqual([
      { amount: 15, unit: 'minutes' },
      { amount: 1, unit: 'days' },
    ])
    expect(wrapper.text()).toContain('15 minutos antes')
  })

  it('los atajos ya elegidos no se pueden repetir', async () => {
    const wrapper = mountPicker([{ amount: 1, unit: 'hours' }])

    await button(wrapper, 'Añadir otro').trigger('click')

    expect(button(wrapper, '1 hora antes').attributes('disabled')).toBeDefined()
  })

  it('añade un aviso personalizado', async () => {
    const wrapper = mountPicker()

    await button(wrapper, 'Añadir aviso').trigger('click')
    await button(wrapper, 'Personalizado').trigger('click')
    await wrapper.find('input[type="number"]').setValue(3)
    await wrapper.find('[role="radio"][aria-checked="false"]').trigger('click') // Min
    expect(wrapper.text()).toContain('Te avisaremos 3 minutos antes')

    await button(wrapper, 'Horas').trigger('click')
    await confirmButton(wrapper).trigger('click')

    expect(wrapper.props('modelValue')).toEqual([{ amount: 3, unit: 'hours' }])
  })

  it('no deja pasar del máximo de la unidad', async () => {
    const wrapper = mountPicker()

    await button(wrapper, 'Añadir aviso').trigger('click')
    await button(wrapper, 'Personalizado').trigger('click')
    await button(wrapper, 'Meses').trigger('click')
    await wrapper.find('input[type="number"]').setValue(13)

    expect(wrapper.text()).toContain('Elige entre 1 y 12 meses.')
    expect(confirmButton(wrapper).attributes('disabled')).toBeDefined()
  })

  it('quita un aviso y oculta "Añadir" al llegar a 5', async () => {
    const five: TaskReminder[] = [0, 5, 15, 30, 60].map((amount) => ({ amount, unit: 'minutes' }))
    const wrapper = mountPicker(five)

    expect(wrapper.text()).not.toContain('Añadir')

    await button(wrapper, 'Quitar aviso: 5 minutos antes').trigger('click')

    expect(wrapper.props('modelValue')).toHaveLength(4)
    expect(wrapper.text()).toContain('Añadir otro')
  })

  it('en tareas de todo el día explica desde qué hora cuentan', () => {
    const wrapper = mountPicker([{ amount: 0, unit: 'minutes' }], true)

    expect(wrapper.text()).toContain('El mismo día a las 9 AM')
    expect(wrapper.text()).toContain('cuentan desde las 9 AM')
  })
})
