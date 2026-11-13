import { describe, expect, it } from 'vitest'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmImageUpload from './PmImageUpload.vue'

const labels = {
  chooseLabel: 'Upload photo',
  replaceLabel: 'Replace photo',
  removeLabel: 'Remove photo',
}

describe('PmImageUpload', () => {
  it('shows progress, success, a size error before uploading, and a server rejection', async () => {
    const wrapper = mountUi(PmImageUpload, {
      props: {
        name: 'Ana García',
        phase: 'idle',
        hint: 'JPEG, PNG or WebP, up to 8 MB',
        ...labels,
      },
    })
    // Only the allowed image types are offered; no SVG.
    expect(wrapper.get('[data-test="image-input"]').attributes('accept')).toBe(
      'image/jpeg,image/png,image/webp',
    )
    expect(wrapper.text()).toContain('JPEG, PNG or WebP, up to 8 MB')
    expect(wrapper.get('[data-test="image-choose"]').text()).toBe('Upload photo')
    await expectNoA11yViolations(document.body)

    // A chosen file is handed to the page.
    const file = new File(['x'], 'me.jpg', { type: 'image/jpeg' })
    const input = wrapper.get('[data-test="image-input"]').element as HTMLInputElement
    Object.defineProperty(input, 'files', { value: [file], configurable: true })
    await wrapper.get('[data-test="image-input"]').trigger('change')
    expect(wrapper.emitted('select')?.[0]).toEqual([file])

    await wrapper.setProps({ phase: 'uploading', progress: 42 })
    expect(wrapper.get('[data-test="image-progress"]').text()).toContain('Uploading… 42%')
    expect(wrapper.get('progress').attributes('value')).toBe('42')
    expect(wrapper.get('[data-test="image-choose"]').attributes('disabled')).toBeDefined()
    await wrapper.get('[data-test="image-cancel"]').trigger('click')
    expect(wrapper.emitted('cancel')).toHaveLength(1)
    await expectNoA11yViolations(document.body)

    await wrapper.setProps({ phase: 'processing' })
    expect(wrapper.get('[data-test="image-progress"]').text()).toContain('Processing…')

    await wrapper.setProps({ phase: 'done', src: 'http://files.test/lg.webp' })
    expect(wrapper.find('[data-test="image-progress"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="image-choose"]').text()).toBe('Replace photo')
    await wrapper.get('[data-test="image-remove"]').trigger('click')
    expect(wrapper.emitted('remove')).toHaveLength(1)

    await wrapper.setProps({ phase: 'error', error: 'The file is larger than 8 MB.' })
    expect(wrapper.get('[data-test="image-error"]').attributes('role')).toBe('alert')
    expect(wrapper.get('[data-test="image-error"]').text()).toBe('The file is larger than 8 MB.')
  })
})
