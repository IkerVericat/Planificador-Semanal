import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import TimeSelect from '../TimeSelect.vue'

describe('TimeSelect', () => {
  it('muestra la hora actual y emite "HH:mm" al elegir hora o minutos', async () => {
    const wrapper = mount(TimeSelect, { props: { id: 'hora', modelValue: '09:30' } })
    const [hour, minute] = wrapper.findAll('select')

    expect(hour!.attributes('id')).toBe('hora')
    expect((hour!.element as HTMLSelectElement).value).toBe('09')
    expect((minute!.element as HTMLSelectElement).value).toBe('30')

    await hour!.setValue('14')
    await minute!.setValue('45')

    expect(wrapper.emitted('update:modelValue')).toEqual([['14:30'], ['14:45']])
  })

  it('conserva un minuto que no es múltiplo de 5', () => {
    const wrapper = mount(TimeSelect, { props: { id: 'hora', modelValue: '10:07' } })

    expect((wrapper.findAll('select')[1]!.element as HTMLSelectElement).value).toBe('07')
  })

  it('si es opcional se puede dejar sin hora', async () => {
    const wrapper = mount(TimeSelect, { props: { id: 'hora', modelValue: '', optional: true } })
    const [hour, minute] = wrapper.findAll('select')

    expect(minute!.attributes('disabled')).toBeDefined()

    await hour!.setValue('08')
    expect(wrapper.emitted('update:modelValue')).toEqual([['08:00']])

    await wrapper.setProps({ modelValue: '08:00' })
    await hour!.setValue('')
    expect(wrapper.emitted('update:modelValue')).toContainEqual([''])
  })
})
