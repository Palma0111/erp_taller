import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import SearchPicker from '../SearchPicker.vue'

interface Item {
  id: number
  name: string
}

const ANA = { id: 1, name: 'Ana' }
const ANABEL = { id: 2, name: 'Anabel' }

const search = vi.fn<(term: string) => Promise<Item[]>>()

function setup(modelValue: Item | null = null) {
  const wrapper = mount(SearchPicker<Item>, {
    props: {
      inputId: 'p',
      modelValue,
      search,
      label: (item: Item) => item.name,
      'onUpdate:modelValue': (item: Item | null) => void wrapper.setProps({ modelValue: item }),
    },
  })
  return wrapper
}

async function type(wrapper: ReturnType<typeof setup>, text: string) {
  await wrapper.get('input').setValue(text)
  await vi.advanceTimersByTimeAsync(300)
  await flushPromises()
}

describe('SearchPicker', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    search.mockReset()
    search.mockResolvedValue([ANA, ANABEL])
  })

  afterEach(() => vi.useRealTimers())

  it('busca al dejar de escribir y elige con un clic', async () => {
    const wrapper = setup()

    await wrapper.get('input').setValue('a')
    await type(wrapper, 'an')
    expect(search).toHaveBeenCalledTimes(1)
    expect(search).toHaveBeenCalledWith('an')

    await wrapper.findAll('[role="option"]')[1]!.trigger('click')

    expect(wrapper.emitted('update:modelValue')).toEqual([[ANABEL]])
    expect(wrapper.get('input').element.value).toBe('Anabel')
    expect(wrapper.get('input').attributes('aria-expanded')).toBe('false')
  })

  it('con teclado: flecha y Enter eligen; Escape cierra', async () => {
    const wrapper = setup()
    await type(wrapper, 'an')

    await wrapper.get('input').trigger('keydown', { key: 'ArrowDown' })
    expect(wrapper.get('input').attributes('aria-activedescendant')).toBe('p-option-1')
    await wrapper.get('input').trigger('keydown', { key: 'Enter' })
    expect(wrapper.emitted('update:modelValue')).toEqual([[ANABEL]])

    await type(wrapper, 'an')
    await wrapper.get('input').trigger('keydown', { key: 'Escape' })
    expect(wrapper.get('input').attributes('aria-expanded')).toBe('false')
  })

  it('al salir elige el único resultado, aunque la búsqueda no haya empezado', async () => {
    search.mockResolvedValue([ANA])
    const wrapper = setup()

    await wrapper.get('input').setValue('ana')
    await wrapper.get('input').trigger('blur')
    await flushPromises()

    expect(wrapper.emitted('update:modelValue')).toEqual([[ANA]])
  })

  it('al salir no elige si hay varios', async () => {
    const wrapper = setup()
    await type(wrapper, 'an')

    await wrapper.get('input').trigger('blur')
    await flushPromises()

    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
  })

  it('escribir quita lo elegido sin borrar el texto; quitarlo desde fuera lo vacía', async () => {
    const wrapper = setup(ANA)
    expect(wrapper.get('input').element.value).toBe('Ana')

    await wrapper.get('input').setValue('An')
    await flushPromises()
    expect(wrapper.emitted('update:modelValue')).toEqual([[null]])
    expect(wrapper.get('input').element.value).toBe('An')

    await wrapper.setProps({ modelValue: ANABEL })
    await wrapper.setProps({ modelValue: null })
    expect(wrapper.get('input').element.value).toBe('')
  })

  it.each([
    ['al salir', 'blur', {}],
    ['con Enter', 'keydown', { key: 'Enter' }],
  ])('%s no elige la respuesta de un texto anterior que llegó tarde', async (_name, event, options) => {
    let answerOld = (_items: Item[]): void => {}
    search.mockImplementation((term) =>
      term === 'ana' ? new Promise((resolve) => (answerOld = resolve)) : Promise.resolve([ANABEL]),
    )
    const wrapper = setup()
    await type(wrapper, 'ana')

    // Se cambia el texto y, antes de buscarlo, llega la respuesta de «ana».
    await wrapper.get('input').setValue('anabel')
    answerOld([ANA])
    await flushPromises()
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)

    await wrapper.get('input').trigger(event, options)
    await flushPromises()

    expect(wrapper.emitted('update:modelValue')).toEqual([[ANABEL]])
  })

  it('dice si no hay resultados', async () => {
    search.mockResolvedValue([])
    const wrapper = setup()

    await type(wrapper, 'zz')

    expect(wrapper.get('[role="status"]').text()).toBe('Sin resultados.')
  })
})
