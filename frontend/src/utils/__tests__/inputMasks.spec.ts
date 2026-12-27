import { describe, expect, it } from 'vitest'
import {
  fuelMoneyMask,
  gallonsMask,
  integerMask,
  nitMask,
  nrcMask,
  phoneMask,
  plateMask,
  productCodeMask,
  twoDecimalsMask,
  vinMask,
  type InputMask,
} from '../inputMasks'

const shown = (mask: InputMask, text: string) => mask.format(mask.clean(text))

describe('máscaras de números', () => {
  it.each([
    ['', ''],
    ['1234567', '1,234,567'],
    ['1234.', '1,234.'],
    ['1234.5', '1,234.5'],
    ['1234.567', '1,234.56'],
    ['$ 1,234.50', '1,234.50'],
    ['-1234.5', '-1,234.5'],
    ['-123', '-123'],
    ['10-5', '105'],
  ])('muestra %j como %j', (text, expected) => {
    expect(shown(twoDecimalsMask, text)).toBe(expected)
  })

  it('cada máscara respeta sus decimales', () => {
    expect(integerMask.clean('125,430')).toBe('125430')
    expect(gallonsMask.clean('1.23456')).toBe('1.234')
    expect(fuelMoneyMask.clean('4.10559')).toBe('4.1055')
  })

  it.each([
    ['1,234', '1234'],
    ['1,234,567', '1234567'],
    ['1,234.5', '1234.5'],
    ['1.234,5', '1234.5'],
    ['3,5', '3.5'],
    ['0,125', '0.125'],
    ['1.234', '1.234'],
    ['$12.50', '12.50'],
    ['-1,234.5', '-1234.5'],
    ['$ -5', '-5'],
  ])('pegar %j se lee como %j', (text, expected) => {
    expect(gallonsMask.pasted!(text)).toBe(expected)
  })

  it.each([
    ['125.430', '125430'],
    ['125,430 km', '125430'],
    ['125430.7', '125430'],
  ])('en un entero, pegar %j deja %j', (text, expected) => {
    expect(integerMask.clean(integerMask.pasted!(text))).toBe(expected)
  })
})

describe('máscaras de texto', () => {
  it.each([
    ['01234567', '01234567'],
    ['012345678', '01234567-8'],
    ['0614123456', '0614-123456'],
    ['06141234561', '0614-123456-1'],
    ['06141234561023', '0614-123456-102-3'],
    ['0614-123456-102-399', '0614-123456-102-3'],
  ])('NIT %j se ve %j', (text, expected) => {
    expect(shown(nitMask, text)).toBe(expected)
  })

  it('NRC, con el guion antes del verificador', () => {
    expect(shown(nrcMask, '1234567')).toBe('123456-7')
    expect(shown(nrcMask, '1')).toBe('1')
  })

  it('teléfono, solo con dígitos y el + inicial', () => {
    expect(phoneMask.clean('+503 2222-3333')).toBe('+50322223333')
    expect(phoneMask.clean('(+503) 2222')).toBe('+5032222')
    expect(phoneMask.clean('2222+3333')).toBe('22223333')
  })

  it('placa, VIN y código en mayúsculas y sin caracteres inválidos', () => {
    expect(plateMask.clean('p 123-abc')).toBe('P123ABC')
    expect(vinMask.clean('1hgcm82633a00435ioq2')).toBe('1HGCM82633A004352')
    expect(productCodeMask.clean('fil-123_ñ a/b.c')).toBe('FIL-123 A/B.C')
  })
})
