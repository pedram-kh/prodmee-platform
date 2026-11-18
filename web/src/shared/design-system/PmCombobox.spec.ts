import { beforeEach, describe, expect, it } from 'vitest'
import { h, ref } from 'vue'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmCombobox from './PmCombobox.vue'
import PmField from './PmField.vue'

/* P2-04 walk F6: the searchable picker (one value, or several in the order chosen). */

const options = [
  { value: 'p1', label: 'Costa Norte' },
  { value: 'p2', label: 'Faro' },
  { value: 'p3', label: 'Árbol de Pascua' },
  { value: 'p4', label: 'Costa Sur' },
]

beforeEach(() => {
  document.body.innerHTML = ''
})

function single(initial = '') {
  const value = ref(initial)
  const wrapper = mountUi({
    render: () =>
      h(PmField, { label: 'Project', required: true }, () =>
        h(PmCombobox, {
          options,
          modelValue: value.value,
          'onUpdate:modelValue': (v: string) => (value.value = v),
        }),
      ),
  })
  return { wrapper, value }
}

function several(initial: string[] = []) {
  const selected = ref(initial)
  const wrapper = mountUi({
    render: () =>
      h(PmField, { label: 'Projects' }, () =>
        h(PmCombobox, {
          options,
          multiple: true,
          selected: selected.value,
          'onUpdate:selected': (v: string[]) => (selected.value = v),
        }),
      ),
  })
  return { wrapper, selected }
}

const shownLabels = () =>
  [...document.querySelectorAll('[data-test="combo-option"]')].map((o) => o.textContent?.trim())

describe('PmCombobox', () => {
  it('one value: the label names the combobox; typing filters ignoring case and accents; Enter chooses', async () => {
    const { wrapper, value } = single('p2')
    const input = wrapper.get('[data-test="combo-input"]')
    expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'))
    expect(input.attributes('role')).toBe('combobox')
    expect(input.attributes('aria-required')).toBe('true')
    expect((input.element as HTMLInputElement).value).toBe('Faro')
    expect(input.attributes('aria-expanded')).toBe('false')

    await input.trigger('click')
    expect(input.attributes('aria-expanded')).toBe('true')
    expect(shownLabels()).toEqual(['Costa Norte', 'Faro', 'Árbol de Pascua', 'Costa Sur'])
    // The list opens on the chosen one.
    expect(input.attributes('aria-activedescendant')).toBe(
      wrapper.findAll('[role="option"]')[1]?.attributes('id'),
    )
    await expectNoA11yViolations(document.body)

    await input.setValue('arbol')
    expect(shownLabels()).toEqual(['Árbol de Pascua'])
    await input.setValue('COSTA')
    expect(shownLabels()).toEqual(['Costa Norte', 'Costa Sur'])
    await input.trigger('keydown', { key: 'ArrowDown' })
    await input.trigger('keydown', { key: 'Enter' })
    expect(value.value).toBe('p4')
    expect((input.element as HTMLInputElement).value).toBe('Costa Sur')
    expect(input.attributes('aria-expanded')).toBe('false')
  })

  it('one value: Escape closes the list and keeps the value; a click chooses; no match says so', async () => {
    const { wrapper, value } = single('p1')
    const input = wrapper.get('[data-test="combo-input"]')
    await input.setValue('far')
    const escape = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true })
    let reachedWindow = false
    const listener = () => (reachedWindow = true)
    window.addEventListener('keydown', listener)
    input.element.dispatchEvent(escape)
    window.removeEventListener('keydown', listener)
    await wrapper.vm.$nextTick()
    // Only the list closes: a dialog around it (which listens on window) never hears it.
    expect(reachedWindow).toBe(false)
    expect(value.value).toBe('p1')
    expect((input.element as HTMLInputElement).value).toBe('Costa Norte')

    await input.setValue('zzz')
    expect(wrapper.get('[data-test="combo-none"]').text()).toBe('No matches')
    await input.setValue('faro')
    await wrapper.get('[data-test="combo-option"]').trigger('click')
    expect(value.value).toBe('p2')
  })

  it('several: chosen in order as numbered chips; removable; Backspace removes the last', async () => {
    const { wrapper, selected } = several()
    const input = wrapper.get('[data-test="combo-input"]')
    await input.trigger('click')
    expect(wrapper.get('[role="listbox"]').attributes('aria-multiselectable')).toBe('true')

    await input.setValue('faro')
    await input.trigger('keydown', { key: 'Enter' })
    await input.setValue('norte')
    await input.trigger('keydown', { key: 'Enter' })
    await input.setValue('sur')
    await input.trigger('keydown', { key: 'Enter' })
    expect(selected.value).toEqual(['p2', 'p1', 'p4'])
    // The list stays open for the next choice, and the typed text is cleared.
    expect(input.attributes('aria-expanded')).toBe('true')
    expect((input.element as HTMLInputElement).value).toBe('')
    expect(wrapper.findAll('[data-test="combo-chip"]').map((c) => c.text())).toEqual([
      '1Faro',
      '2Costa Norte',
      '3Costa Sur',
    ])
    expect(
      wrapper
        .findAll('[role="option"]')
        .filter((o) => o.attributes('aria-selected') === 'true')
        .map((o) => o.text()),
    ).toEqual(['Costa Norte', 'Faro', 'Costa Sur'])
    await expectNoA11yViolations(document.body)

    // Choosing a chosen one again removes it.
    await input.setValue('faro')
    await input.trigger('keydown', { key: 'Enter' })
    expect(selected.value).toEqual(['p1', 'p4'])

    const remove = wrapper.get('[data-test="combo-remove"]')
    expect(remove.attributes('aria-label')).toBe('Remove Costa Norte')
    await remove.trigger('click')
    expect(selected.value).toEqual(['p4'])

    await input.trigger('keydown', { key: 'Backspace' })
    expect(selected.value).toEqual([])
  })

  it('several: Up and Down wrap round; Home and End', async () => {
    const { wrapper, selected } = several()
    const input = wrapper.get('[data-test="combo-input"]')
    await input.trigger('keydown', { key: 'ArrowDown' }) // opens on the first
    await input.trigger('keydown', { key: 'ArrowUp' }) // wraps to the last
    await input.trigger('keydown', { key: 'Enter' })
    await input.trigger('keydown', { key: 'Home' })
    await input.trigger('keydown', { key: 'Enter' })
    expect(selected.value).toEqual(['p4', 'p1'])
  })
})
