import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { WORK_ORDER_STATUSES, workOrderStatusFromSlug } from '@/config/workOrderStatus'
import type { WorkOrderStatus } from '@/types/workOrder'
import WorkOrderStatusBadge from '../WorkOrderStatusBadge.vue'

describe('WorkOrderStatusBadge', () => {
  it.each<[WorkOrderStatus, string]>([
    ['received', 'Recibida'],
    ['in_progress', 'En proceso'],
    ['completed', 'Terminada'],
    ['delivered', 'Entregada'],
    ['cancelled', 'Cancelada'],
  ])('%s se muestra como «%s» con su color', (status, label) => {
    const wrapper = mount(WorkOrderStatusBadge, { props: { status } })

    expect(wrapper.text()).toBe(label)
    expect(wrapper.classes()).toContain(`status-badge-${status}`)
  })
})

describe('workOrderStatusFromSlug', () => {
  it('traduce el valor de la URL al estado de la API', () => {
    expect(workOrderStatusFromSlug('en_proceso')).toBe('in_progress')
  })

  it.each([undefined, '', 'in_progress', 'pausada', ['recibida']])(
    'ignora un valor desconocido (%s)',
    (slug) => {
      expect(workOrderStatusFromSlug(slug)).toBeUndefined()
    },
  )

  it('cada estado tiene un slug distinto', () => {
    const slugs = WORK_ORDER_STATUSES.map((info) => info.slug)
    expect(new Set(slugs).size).toBe(slugs.length)
  })
})
