import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { getCompany, notifyUnauthorized, setCompany, setToken } from '@/api/session'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { createAppRouter } from './index'

vi.mock('@/api/generated/prodmee', () => ({
  v1AuthLoginCode: vi.fn(),
  v1AuthLogin: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeShow: vi.fn(),
  v1MeUpdate: vi.fn(),
  v1MeCompanies: vi.fn(),
  v1Health: vi.fn(),
}))

const user = {
  id: '0192f0c8-0000-7000-8000-000000000001',
  email: 'ana@example.test',
  name: 'Ana',
  locale: 'en',
  platformRole: 'none',
}

describe('the route guard', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(api.v1MeShow).mockReset()
    vi.mocked(api.v1MeCompanies).mockReset()
    // The guard loads the company list for a signed-in page (P2-03 CI fix); none by default.
    vi.mocked(api.v1MeCompanies).mockResolvedValue({
      status: 200,
      data: { data: [] },
      headers: new Headers(),
    } as unknown as Awaited<ReturnType<typeof api.v1MeCompanies>>)
  })

  it('sends a signed-out user to login', async () => {
    const router = createAppRouter()

    await router.push('/')

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('keeps where a signed-out user was going', async () => {
    const router = createAppRouter()

    await router.push('/somewhere/deep')

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('sends a signed-in user away from login', async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1MeShow).mockResolvedValue({
      status: 200,
      data: { data: user },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1MeShow>>)
    const router = createAppRouter()

    await router.push('/login')

    expect(router.currentRoute.value.name).toBe('home')
  })

  // P2-03 CI fix (4df9f1b): a page's company requests go out as soon as it mounts, before the
  // shell's own load of the company list. So the guard chooses the company first: with none
  // stored, a person sent straight to a project (a link, then sign-in) sent no X-Company (403).
  it("chooses a signed-in person's only company before the page loads, when none is stored", async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1MeShow).mockResolvedValue({
      status: 200,
      data: { data: user },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1MeShow>>)
    vi.mocked(api.v1MeCompanies).mockResolvedValue({
      status: 200,
      data: {
        data: [{ id: '0192f0c8-0000-7000-8000-00000000000a', name: 'Acme', role: 'external' }],
      },
      headers: new Headers(),
    } as unknown as Awaited<ReturnType<typeof api.v1MeCompanies>>)
    const router = createAppRouter()

    await router.push('/projects/0192f0c8-0000-7000-8000-0000000000b1')

    expect(getCompany()).toBe('0192f0c8-0000-7000-8000-00000000000a')
    expect(api.v1MeCompanies).toHaveBeenCalledTimes(1)
  })

  it('keeps a stored company and does not ask for the list again on the next page', async () => {
    setToken('uuid|prodmee_t')
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    vi.mocked(api.v1MeShow).mockResolvedValue({
      status: 200,
      data: { data: user },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1MeShow>>)
    vi.mocked(api.v1MeCompanies).mockResolvedValue({
      status: 200,
      data: {
        data: [
          { id: '0192f0c8-0000-7000-8000-00000000000a', name: 'Acme', role: 'owner' },
          { id: '0192f0c8-0000-7000-8000-00000000000b', name: 'Beta', role: 'owner' },
        ],
      },
      headers: new Headers(),
    } as unknown as Awaited<ReturnType<typeof api.v1MeCompanies>>)
    const router = createAppRouter()

    await router.push('/slate')
    await router.push('/projects')

    expect(getCompany()).toBe('0192f0c8-0000-7000-8000-00000000000a')
    expect(api.v1MeCompanies).toHaveBeenCalledTimes(1)
  })

  // P2-03 (Claude's review of ebed584): a session that ends without Sign out (a 401: expired or
  // revoked token, signed out on another device) forgets the company store too, so the next person
  // on this tab starts from their own company, not the previous person's.
  it("after a session ends with a 401, the next person's first page carries their own company", async () => {
    const acme = '0192f0c8-0000-7000-8000-00000000000a'
    const gamma = '0192f0c8-0000-7000-8000-00000000000c'
    const companies = (id: string) =>
      ({
        status: 200,
        data: { data: [{ id, name: id === acme ? 'Acme' : 'Gamma', role: 'owner' }] },
        headers: new Headers(),
      }) as unknown as Awaited<ReturnType<typeof api.v1MeCompanies>>
    const me = (email: string) =>
      ({
        status: 200,
        data: { data: { ...user, email } },
        headers: new Headers(),
      }) as Awaited<ReturnType<typeof api.v1MeShow>>

    // Person A: signed in, their only company chosen by the guard.
    setToken('a|prodmee_a')
    vi.mocked(api.v1MeShow).mockResolvedValue(me('a@example.test'))
    vi.mocked(api.v1MeCompanies).mockResolvedValue(companies(acme))
    const router = createAppRouter()
    await router.push('/slate')
    expect(useCompanyStore().activeId).toBe(acme)

    // A's session ends: a request answered 401.
    notifyUnauthorized()

    // Person B signs in on the same tab; their first page.
    vi.mocked(api.v1AuthLogin).mockResolvedValue({
      status: 200,
      data: { data: { token: 'b|prodmee_b', user: { ...user, email: 'b@example.test' } } },
      headers: new Headers(),
    } as unknown as Awaited<ReturnType<typeof api.v1AuthLogin>>)
    vi.mocked(api.v1MeShow).mockResolvedValue(me('b@example.test'))
    vi.mocked(api.v1MeCompanies).mockResolvedValue(companies(gamma))
    await useAuthStore().login('b@example.test', '123456')
    await router.push('/projects')

    expect(getCompany()).toBe(gamma)
    expect(useCompanyStore().activeId).toBe(gamma)
    expect(useCompanyStore().companies.map((c) => c.id)).toEqual([gamma])
  })

  // CH-002 (TD-074): a sign-in check that got no answer (status 0: a page left while /me was in
  // flight, or the network dropped; or a 5xx) does not send the person to Sign in, and does not loop:
  // the page opens signed in, and the next navigation checks again. A 401 still goes to Sign in.
  it.each([0, 503])(
    'a check answered %i keeps the person signed in; the next page checks again',
    async (status) => {
      setToken('uuid|prodmee_t')
      vi.mocked(api.v1MeShow).mockResolvedValueOnce({
        status,
        data: {},
        headers: new Headers(),
      } as unknown as Awaited<ReturnType<typeof api.v1MeShow>>)
      const router = createAppRouter()

      await router.push('/slate')
      expect(router.currentRoute.value.name).toBe('slate-board')
      expect(useAuthStore().isSignedIn).toBe(true)
      expect(api.v1MeShow).toHaveBeenCalledTimes(1)

      // Sign in is not offered to someone still signed in: /login goes home. The redirect runs the
      // guard once more (one check each for /login and /), then stops: no loop.
      vi.mocked(api.v1MeShow).mockResolvedValue({
        status,
        data: {},
        headers: new Headers(),
      } as unknown as Awaited<ReturnType<typeof api.v1MeShow>>)
      await router.push('/login')
      expect(router.currentRoute.value.name).toBe('home')
      expect(api.v1MeShow).toHaveBeenCalledTimes(3)

      vi.mocked(api.v1MeShow).mockResolvedValueOnce({
        status: 200,
        data: { data: user },
        headers: new Headers(),
      } as Awaited<ReturnType<typeof api.v1MeShow>>)
      await router.push('/projects')
      expect(router.currentRoute.value.name).toBe('projects')
      expect(useAuthStore().user?.email).toBe(user.email)
      expect(api.v1MeShow).toHaveBeenCalledTimes(4)
    },
  )

  it('a check answered 401 sends the person to Sign in', async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1MeShow).mockResolvedValueOnce({
      status: 401,
      data: { error: {} },
      headers: new Headers(),
    } as unknown as Awaited<ReturnType<typeof api.v1MeShow>>)
    const router = createAppRouter()

    await router.push('/slate')

    expect(router.currentRoute.value.name).toBe('login')
    expect(useAuthStore().isSignedIn).toBe(false)
  })

  it('lets anyone see the status page', async () => {
    const router = createAppRouter()

    await router.push('/status')

    expect(router.currentRoute.value.name).toBe('status')
  })

  it('sends a signed-out invitee to login and keeps the invitation link for after sign-in', async () => {
    const router = createAppRouter()

    await router.push('/invitations/accept?token=abc')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/invitations/accept?token=abc')
  })

  it('the gallery route does not exist in production', () => {
    expect(createAppRouter({ gallery: false }).hasRoute('gallery')).toBe(false)
    expect(createAppRouter({ gallery: true }).hasRoute('gallery')).toBe(true)
  })
})

// P2-04 (C3): a public share page in a signed-in browser never loads the company list.
describe('public share pages', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(api.v1MeShow).mockReset()
    vi.mocked(api.v1MeCompanies).mockReset()
  })

  it('open signed in without loading the company store', async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1MeShow).mockResolvedValue({
      status: 200,
      data: { data: user },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1MeShow>>)
    const router = createAppRouter()

    await router.push('/share/shr_' + 'a'.repeat(43))

    expect(router.currentRoute.value.name).toBe('public-share')
    expect(api.v1MeCompanies).not.toHaveBeenCalled()
    expect(useCompanyStore().loaded).toBe(false)
  })

  it('open signed out, without going to login', async () => {
    const router = createAppRouter()

    await router.push('/share/shr_' + 'a'.repeat(43))

    expect(router.currentRoute.value.name).toBe('public-share')
    expect(api.v1MeShow).not.toHaveBeenCalled()
  })
})
