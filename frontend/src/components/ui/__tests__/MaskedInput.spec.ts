import { mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { gallonsMask, integerMask, nitMask, productCodeMask, type InputMask } from '@/utils/inputMasks'
import MaskedInput from '../MaskedInput.vue'

let wrapper: VueWrapper<InstanceType<typeof MaskedInput>>

function setup(mask: InputMask, modelValue: string | number = ''): void {
  wrapper = mount(MaskedInput, {
    attachTo: document.body,
    props: {
      mask,
      modelValue,
      'onUpdate:modelValue': (value: string) => void wrapper.setProps({ modelValue: value }),
    },
  })
  input().focus()
}

const input = () => wrapper.element as HTMLInputElement

/** Deja el campo como lo dejaría el navegador y avisa con su evento. */
async function edit(value: string, caret: number, init: InputEventInit = {}) {
  input().value = value
  input().setSelectionRange(caret, caret)
  input().dispatchEvent(new InputEvent('input', { bubbles: true, ...init }))
  await wrapper.vm.$nextTick()
}

/** Teclea en la posición del cursor; `codes` dice la tecla física de un carácter. */
async function type(text: string, codes: Record<string, string> = {}) {
  for (const data of text) {
    input().dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, key: data, code: codes[data] ?? '' }))
    const at = input().selectionStart!
    const value = input().value
    await edit(value.slice(0, at) + data + value.slice(at), at + 1, { inputType: 'insertText', data })
  }
}

async function paste(text: string) {
  const event = new Event('paste', { bubbles: true, cancelable: true })
  Object.assign(event, { clipboardData: { getData: () => text } })
  input().dispatchEvent(event)
  await wrapper.vm.$nextTick()
}

const value = () => wrapper.props('modelValue')

describe('MaskedInput', () => {
  afterEach(() => wrapper.unmount())

  it('muestra el valor inicial con formato y no emite nada', () => {
    setup(integerMask, 80_000)
    expect(input().value).toBe('80,000')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
  })

  it('muestra el formato al escribir y entrega el valor limpio', async () => {
    setup(gallonsMask)
    await type('1234.5678')
    expect(input().value).toBe('1,234.567')
    expect(value()).toBe('1234.567')
  })

  it('refleja un valor cambiado desde fuera', async () => {
    setup(gallonsMask, '1')
    await wrapper.setProps({ modelValue: '2500.5' })
    expect(input().value).toBe('2,500.5')
  })

  it('la tecla de coma se ignora: "1,500" son mil quinientos', async () => {
    setup(gallonsMask)
    await type('1,500.25', { ',': 'Comma' })
    expect(value()).toBe('1500.25')
    expect(input().value).toBe('1,500.25')
  })

  it.each(['NumpadDecimal', ''])('la coma de la tecla %j vale como punto decimal, una sola vez', async (code) => {
    setup(gallonsMask)
    await type('3,5,2', { ',': code })
    expect(value()).toBe('3.52')
  })

  it('conserva el signo menos, para que la validación lo rechace', async () => {
    setup(gallonsMask)
    await type('-1234')
    expect(value()).toBe('-1234')
    expect(input().value).toBe('-1,234')
    expect(input().selectionStart).toBe(6)
  })

  it('un signo menos a la mitad se ignora', async () => {
    setup(gallonsMask)
    await type('12-3')
    expect(value()).toBe('123')
  })

  it('un punto en un entero se ignora sin borrar el resto', async () => {
    setup(integerMask, '1234')
    input().setSelectionRange(1, 1)
    await type('.')
    expect(value()).toBe('1234')
    expect(input().value).toBe('1,234')
  })

  it('un texto que entra completo se interpreta como al pegar', async () => {
    setup(gallonsMask)
    await edit('12345,678', 9, { inputType: 'insertText', data: '12345,678' })
    expect(value()).toBe('12345.678')
  })

  it('un decimal insertado a la mitad de un entero no borra el resto', async () => {
    setup(integerMask, '80000')
    await edit('89.50,000', 4, { inputType: 'insertText', data: '9.5' })
    expect(input().value).toBe('890,000')
  })

  it('descarta lo inválido y lo quita también de la vista', async () => {
    setup(productCodeMask, 'P123')
    input().setSelectionRange(4, 4)
    await type('_a')
    expect(input().value).toBe('P123A')
  })

  it('mantiene el cursor al corregir a la mitad', async () => {
    setup(integerMask, '1234')
    input().setSelectionRange(1, 1)
    await type('9')
    expect(input().value).toBe('19,234')
    expect(input().selectionStart).toBe(2)
  })

  it('borrar un separador no atasca el cursor', async () => {
    setup(integerMask, '1234')
    await edit('1234', 1, { inputType: 'deleteContentBackward' })
    expect(input().selectionStart).toBe(1)
    await edit('1234', 1, { inputType: 'deleteContentForward' })
    expect(input().value).toBe('1,234')
    expect(input().selectionStart).toBe(2)
  })

  it('al pegar interpreta los separadores', async () => {
    setup(gallonsMask)
    await paste('1.234,5')
    expect(value()).toBe('1234.5')
  })

  it('al pegar reemplaza solo lo seleccionado', async () => {
    setup(nitMask, '06141234561023')
    input().setSelectionRange(0, 4)
    await paste('0210')
    expect(input().value).toBe('0210-123456-102-3')
    expect(value()).toBe('02101234561023')
  })

  it('no reescribe el campo a media composición', async () => {
    setup(productCodeMask)
    await edit('p_1', 3, { isComposing: true })
    expect(input().value).toBe('p_1')
    expect(value()).toBe('P1')

    input().dispatchEvent(new CompositionEvent('compositionend', { bubbles: true }))
    await wrapper.vm.$nextTick()
    await wrapper.vm.$nextTick()
    expect(input().value).toBe('P1')
  })
})
