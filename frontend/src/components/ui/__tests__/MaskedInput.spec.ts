import { mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { gallonsMask, integerMask, nitMask, plateMask, type InputMask } from '@/utils/inputMasks'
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

/** Teclea en la posición del cursor. */
async function type(text: string) {
  for (const data of text) {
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

  it('la coma tecleada vale como punto decimal, una sola vez', async () => {
    setup(gallonsMask)
    await type('3,5,2')
    expect(value()).toBe('3.52')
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
    setup(plateMask, 'P123')
    input().setSelectionRange(4, 4)
    await type('-a')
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
    setup(plateMask)
    await edit('p-1', 3, { isComposing: true })
    expect(input().value).toBe('p-1')
    expect(value()).toBe('P1')

    input().dispatchEvent(new CompositionEvent('compositionend', { bubbles: true }))
    await wrapper.vm.$nextTick()
    await wrapper.vm.$nextTick()
    expect(input().value).toBe('P1')
  })
})
