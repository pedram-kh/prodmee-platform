import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { createAppRouter } from './index'

/* P4 (content, run 1): the route guard for the writer's door. */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1MeShow: vi.fn(),
  v1MeCompanies: vi.fn(),
  v1MeStoriesIndex: vi.fn(),
  v1MeWriterShow: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const ACME = { id: '0192f0c8-0000-7000-8000-00000000000a', name: 'Acme', role: 'owner' }

function signedIn(
  writer: { id: string; penName: string; status: string } | null,
  companies = [] as object[],
) {
  setToken('uuid|prodmee_t')
  vi.mocked(api.v1MeShow).mockResolvedValue(
    reply(200, {
      data: {
        id: 'u1',
        email: 'r@x.test',
        name: 'Rosa',
        locale: 'en',
        platformRole: 'none',
        writer,
      },
    }),
  )
  vi.mocked(api.v1MeCompanies).mockResolvedValue(reply(200, { data: companies }))
}

const WRITER = { id: 'w1', penName: 'R. Vega', status: 'active' }

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  vi.clearAllMocks()
  vi.mocked(api.v1MeStoriesIndex).mockResolvedValue(reply(200, { data: [] }))
})

describe("the writer's door guard", () => {
  it('a writer with no company starts on My content', async () => {
    signedIn(WRITER)
    const router = createAppRouter()
    await router.push('/')
    expect(router.currentRoute.value.name).toBe('write')
    expect(router.currentRoute.value.meta.door).toBe('content')
  })

  it('a writer who is also in a company starts on the Slate home', async () => {
    signedIn(WRITER, [ACME])
    const router = createAppRouter()
    await router.push('/')
    expect(router.currentRoute.value.name).toBe('home')
  })

  it('the writing pages without the persona lead to Become a writer', async () => {
    signedIn(null, [ACME])
    const router = createAppRouter()
    await router.push('/write/new')
    expect(router.currentRoute.value.name).toBe('write-start')
  })

  it('a writer is sent from Become a writer to My content', async () => {
    signedIn(WRITER)
    const router = createAppRouter()
    await router.push('/write/start')
    expect(router.currentRoute.value.name).toBe('write')
  })

  it('sign-up is for signed-out people only', async () => {
    const out = createAppRouter()
    await out.push('/signup')
    expect(out.currentRoute.value.name).toBe('signup')

    setActivePinia(createPinia())
    signedIn(WRITER)
    const router = createAppRouter()
    await router.push('/signup')
    expect(router.currentRoute.value.name).toBe('write')
  })
})
