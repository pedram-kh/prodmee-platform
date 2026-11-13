import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import MyProfilePage from './MyProfilePage.vue'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeProfileShow: vi.fn(),
  v1MeProfileUpdate: vi.fn(),
  v1MeProfilePhotoUploadsStore: vi.fn(),
  v1MeProfilePhotoUploadsConfirm: vi.fn(),
  v1MeProfilePhotoUploadsShow: vi.fn(),
  v1MeProfilePhotoDestroy: vi.fn(),
}))

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

const empty = {
  userId: 'u1',
  saved: false,
  displayName: 'Ana García',
  headline: null,
  bio: null,
  availability: null,
  visibility: 'private',
  languages: [],
  skills: [],
  links: {
    imdb: null,
    linkedin: null,
    instagram: null,
    facebook: null,
    vimeo: null,
    website: null,
  },
  roles: [],
  locations: [],
  credits: [],
  photo: null,
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  vi.clearAllMocks()
  vi.mocked(api.v1MeProfileShow).mockResolvedValue(reply(200, { data: empty }))
})

async function mountPage() {
  const wrapper = mountUi(MyProfilePage)
  await flushPromises()
  return wrapper
}

describe('MyProfilePage', () => {
  it('edits and saves every field', async () => {
    const wrapper = await mountPage()
    expect(wrapper.get('[data-test="profile-name"]').text()).toBe('Ana García')
    expect(wrapper.get('[data-test="profile-visibility"]').text()).toBe(
      'Only you and people in your companies',
    )

    await wrapper.get('[data-test="profile-edit"]').trigger('click')
    await wrapper.get('[data-test="profile-headline-input"]').setValue('Producer')
    await wrapper.get('[data-test="profile-bio-input"]').setValue('Co-productions.')
    await wrapper.get('[data-test="profile-role-0"]').setValue('Producer')
    await wrapper.get('[data-test="profile-add-role"]').trigger('click')
    await wrapper.get('[data-test="profile-role-1"]').setValue('Line producer')
    await wrapper.get('[data-test="profile-add-location"]').trigger('click')
    await wrapper.get('[data-test="profile-country-0"]').setValue('ES')
    await wrapper.get('[data-test="profile-city-0"]').setValue('Madrid')
    await wrapper.get('[data-test="profile-add-language"]').trigger('click')
    await wrapper.get('[data-test="profile-language-0"]').setValue('es')
    await wrapper.get('[data-test="chips-input"]').setValue('Packaging')
    await wrapper.get('[data-test="chips-input"]').trigger('keydown', { key: 'Enter' })
    await wrapper.get('[data-test="profile-availability-input"]').setValue('From August')
    await wrapper.get('[data-test="profile-link-imdb"]').setValue('https://www.imdb.com/name/nm1/')
    await wrapper.get('[data-test="profile-add-credit"]').trigger('click')
    await wrapper.get('[data-test="profile-credit-title-0"]').setValue('Norte')
    await wrapper.get('[data-test="profile-credit-role-0"]').setValue('Producer')
    await wrapper.get('[data-test="profile-credit-year-0"]').setValue('2021')
    await wrapper.get('[data-test="profile-visibility-input"]').setValue('public')
    await expectNoA11yViolations(document.body)

    const saved = {
      ...empty,
      saved: true,
      headline: 'Producer',
      roles: ['Producer', 'Line producer'],
      visibility: 'public',
    }
    vi.mocked(api.v1MeProfileUpdate).mockResolvedValue(reply(200, { data: saved }))
    await wrapper.get('[data-test="profile-save"]').trigger('click')
    await flushPromises()

    expect(api.v1MeProfileUpdate).toHaveBeenCalledWith({
      displayName: 'Ana García',
      headline: 'Producer',
      bio: 'Co-productions.',
      availability: 'From August',
      visibility: 'public',
      roles: ['Producer', 'Line producer'],
      locations: [{ country: 'ES', city: 'Madrid' }],
      languages: ['es'],
      skills: ['Packaging'],
      links: {
        imdb: 'https://www.imdb.com/name/nm1/',
        linkedin: null,
        instagram: null,
        facebook: null,
        vimeo: null,
        website: null,
      },
      credits: [{ title: 'Norte', role: 'Producer', year: 2021 }],
    })
    // Back to the view, with the saved profile.
    expect(wrapper.find('[data-test="profile-form"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="profile-visibility"]').text()).toBe(
      'Anyone signed in to Prodmee',
    )
  })

  it('shows server field errors under their fields', async () => {
    const wrapper = await mountPage()
    await wrapper.get('[data-test="profile-edit"]').trigger('click')
    await wrapper.get('[data-test="profile-name-input"]').setValue('')
    await wrapper.get('[data-test="profile-add-credit"]').trigger('click')
    await wrapper.get('[data-test="profile-credit-title-0"]').setValue('Old')
    await wrapper.get('[data-test="profile-credit-role-0"]').setValue('Grip')
    await wrapper.get('[data-test="profile-credit-year-0"]').setValue('1800')
    vi.mocked(api.v1MeProfileUpdate).mockResolvedValue(
      reply(422, {
        error: {
          code: 'validation_failed',
          message: 'Some fields are not valid.',
          fields: {
            displayName: ['The full name field is required.'],
            'credits.0.year': ['The year field must be at least 1900.'],
          },
        },
      }),
    )
    await wrapper.get('[data-test="profile-save"]').trigger('click')
    await flushPromises()

    const name = wrapper.get('[data-test="profile-name-input"]')
    const nameError = document.getElementById(
      String(name.attributes('aria-describedby')).split(' ').pop() ?? '',
    )
    expect(nameError?.textContent).toBe('The full name field is required.')
    expect(name.attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('The year field must be at least 1900.')
    // Still editing.
    expect(wrapper.find('[data-test="profile-form"]').exists()).toBe(true)
    await expectNoA11yViolations(document.body)
  })
})
