import { formatNit, formatNrc } from './taxId'

/**
 * Máscaras de entrada para MaskedInput. El formulario guarda siempre el valor
 * limpio, como lo pide la API; el formato es solo lo que se ve en el campo.
 */
export interface InputMask {
  /** Texto del campo a valor limpio: "0614-123" → "0614123". */
  clean(text: string): string
  /** Valor limpio, completo o a medio escribir, a lo que se muestra. */
  format(value: string): string
  /**
   * Reinterpreta un carácter recién tecleado; `rest` es el resto del campo y
   * `code`, la tecla física (KeyboardEvent.code), vacía si no se conoce.
   */
  typed?(character: string, rest: string, code: string): string
  /** Reinterpreta un texto que entra completo: pegado, dictado o sugerido. */
  pasted?(text: string): string
}

const identity = (value: string): string => value

/** "-" si el número lleva el signo al inicio: "-5", "$ -5". */
const signOf = (text: string): string => (/^[\s$]*-/.test(text) ? '-' : '')

/**
 * Número pegado a la forma 1234.56. Con los dos separadores, el decimal es el
 * último. Uno solo es de miles si agrupa de tres en tres, salvo un punto
 * único, que es decimal: "1,234" → 1234, "3,5" → 3.5. En un entero, ese punto
 * también es de miles, y los decimales se descartan: "125.430" → 125430.
 */
function normalizePastedNumber(text: string, isInteger: boolean): string {
  const value = text.replace(/[^\d.,]/g, '')
  const lastComma = value.lastIndexOf(',')
  const lastDot = value.lastIndexOf('.')

  let decimalAt = Math.max(lastComma, lastDot)
  if (decimalAt === -1) return value
  if (lastComma === -1 || lastDot === -1) {
    const grouped = /^[1-9]\d{0,2}(?:([.,])\d{3})(?:\1\d{3})*$/.test(value)
    const singleDot = lastDot !== -1 && value.indexOf('.') === lastDot
    if (grouped && (isInteger || !singleDot)) decimalAt = value.length
  }

  const integer = value.slice(0, decimalAt).replace(/[.,]/g, '')
  const decimals = value.slice(decimalAt + 1).replace(/[.,]/g, '')
  return decimals === '' || isInteger ? integer : `${integer}.${decimals}`
}

/**
 * Número con comas de miles y hasta `scale` decimales. Ningún campo admite
 * negativos, pero el signo se conserva para que la validación lo rechace:
 * quitarlo guardaría -5 como 5.
 */
export function decimalMask(scale: number): InputMask {
  return {
    clean(text) {
      const [integer = '', ...rest] = text.replace(/[^\d.]/g, '').split('.')
      const signed = signOf(text) + integer
      if (rest.length === 0 || scale === 0) return signed
      return `${signed}.${rest.join('').slice(0, scale)}`
    },
    format(value) {
      const [integer = '', decimals] = value.split('.')
      const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
      return decimals === undefined ? grouped : `${grouped}.${decimals}`
    },
    // La coma de la tecla de coma se ignora: quien escribe "1,500" separa miles,
    // y esas comas se ponen solas. La del teclado numérico en español, o la de
    // un teléfono, es la única tecla decimal que hay: vale como punto.
    typed(character, rest, code) {
      if (character === ',' && code === 'Comma') return ''
      if (character !== ',' && character !== '.') return character
      return scale === 0 || rest.includes('.') ? '' : '.'
    },
    pasted: (text) => signOf(text) + normalizePastedNumber(text, scale === 0),
  }
}

/** Kilometraje: entero con comas de miles. */
export const integerMask = decimalMask(0)
/** Dinero y cantidades de inventario y órdenes. */
export const twoDecimalsMask = decimalMask(2)
export const gallonsMask = decimalMask(3)
export const fuelMoneyMask = decimalMask(4)

/** NIT de 14 dígitos, o un DUI de 9; el formato depende de cuántos lleve. */
export const nitMask: InputMask = {
  clean: (text) => text.replace(/\D/g, '').slice(0, 14),
  format(value) {
    if (value.length < 10) return formatNit(value) ?? ''
    return [value.slice(0, 4), value.slice(4, 10), value.slice(10, 13), value.slice(13)]
      .filter(Boolean)
      .join('-')
  },
}

export const nrcMask: InputMask = {
  clean: (text) => text.replace(/\D/g, '').slice(0, 8),
  format: (value) => formatNrc(value) ?? '',
}

/** Dígitos con un + opcional al inicio. */
export const phoneMask: InputMask = {
  clean(text) {
    const plus = /^\D*\+/.test(text) ? '+' : ''
    return (plus + text.replace(/\D/g, '')).slice(0, 20)
  },
  format: identity,
}

export const plateMask: InputMask = {
  clean: (text) => text.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 15),
  format: identity,
}

/** Un VIN no lleva I, O ni Q. */
export const vinMask: InputMask = {
  clean: (text) => text.toUpperCase().replace(/[^A-HJ-NPR-Z0-9]/g, '').slice(0, 17),
  format: identity,
}

/** Código de producto: conserva los separadores, que son parte del código. */
export const productCodeMask: InputMask = {
  clean: (text) => text.toUpperCase().replace(/[^A-Z0-9 ./-]/g, '').slice(0, 30),
  format: identity,
}
