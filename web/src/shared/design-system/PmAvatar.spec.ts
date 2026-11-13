import { describe, expect, it } from 'vitest'

import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import PmAvatar from './PmAvatar.vue'

describe('PmAvatar', () => {
  it('shows the photo, and initials when there is none or it fails to load', async () => {
    const withPhoto = mountUi(PmAvatar, {
      props: { name: 'Ana García', src: 'http://files.test/sm.webp' },
    })
    const img = withPhoto.get('[data-test="avatar-photo"]')
    expect(img.attributes('src')).toBe('http://files.test/sm.webp')
    expect(img.attributes('alt')).toBe('')
    expect(withPhoto.text()).toBe('')

    await img.trigger('error')
    expect(withPhoto.find('[data-test="avatar-photo"]').exists()).toBe(false)
    expect(withPhoto.text()).toBe('AG')

    // A new photo is tried again.
    await withPhoto.setProps({ src: 'http://files.test/other.webp' })
    expect(withPhoto.find('[data-test="avatar-photo"]').exists()).toBe(true)

    const none = mountUi(PmAvatar, { props: { name: 'Lucía', src: null } })
    expect(none.text()).toBe('L')
    await expectNoA11yViolations(document.body)
  })
})
