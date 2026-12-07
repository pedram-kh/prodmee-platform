import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import * as stream from '@/api/sicalaStream'
import { setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { useSicalaStore } from './sicalaStore'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeSicalaStatus: vi.fn(),
  v1CompanySicalaStatus: vi.fn(),
  v1MeSicalaConversationsIndex: vi.fn(),
  v1MeSicalaConversationsStore: vi.fn(),
  v1MeSicalaConversationsShow: vi.fn(),
  v1MeContentSicalaStatus: vi.fn(),
  v1MeContentSicalaConversationsIndex: vi.fn(),
  v1MeContentSicalaConversationsStore: vi.fn(),
  v1MeContentSicalaConversationsShow: vi.fn(),
}))
vi.mock('@/api/sicalaStream', () => ({ streamSicala: vi.fn() }))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1MeSicalaStatus).mockResolvedValue(reply(200, { data: { enabled: true } }))
  vi.mocked(api.v1MeSicalaConversationsIndex).mockResolvedValue(reply(200, { data: [] }))
})

describe('sicalaStore', () => {
  it('uses the personal routes with no company, and reads the conversation back after a dropped stream', async () => {
    vi.mocked(api.v1MeSicalaConversationsStore).mockResolvedValue(
      reply(201, { data: { id: 'c1' } }),
    )
    vi.mocked(stream.streamSicala).mockImplementation(async (_url, _body, onEvent) => {
      onEvent({ event: 'text.delta', data: { text: 'Half an ans' } })
      throw new TypeError('network error') // the connection drops
    })
    vi.mocked(api.v1MeSicalaConversationsShow).mockResolvedValue(
      reply(200, {
        data: {
          id: 'c1',
          items: [
            { id: 'm1', role: 'assistant', text: 'The whole answer.', createdAt: '', toolRuns: [] },
          ],
        },
      }),
    )
    const sicala = useSicalaStore()
    await sicala.send('Hello', 'members')

    expect(vi.mocked(stream.streamSicala).mock.calls[0]![0]).toBe(
      '/api/v1/me/sicala/conversations/c1/messages',
    )
    expect(vi.mocked(stream.streamSicala).mock.calls[0]![1]).toEqual({
      text: 'Hello',
      screen: 'members',
    })
    // What the server stored replaces the half-streamed text.
    expect(sicala.items.map((i) => i.text)).toEqual(['The whole answer.'])
    expect(sicala.live).toBeNull()
    expect(sicala.streaming).toBe(false)
    expect(sicala.error).toBeNull()
  })

  it('marks a reply that finished while the panel was closed, and clears it when opened', async () => {
    vi.mocked(api.v1MeSicalaConversationsStore).mockResolvedValue(
      reply(201, { data: { id: 'c1' } }),
    )
    vi.mocked(stream.streamSicala).mockResolvedValue({ status: 200 })
    vi.mocked(api.v1MeSicalaConversationsShow).mockResolvedValue(
      reply(200, { data: { id: 'c1', items: [] } }),
    )
    const sicala = useSicalaStore()
    await sicala.send('Hello', null)
    expect(sicala.unseen).toBe(true)
    sicala.show()
    expect(sicala.unseen).toBe(false)
  })

  it('a status answer for a scope that is no longer chosen is ignored (P1-07 walk F2)', async () => {
    // After a sign-in no company is stored: the personal status is asked first (always on), then
    // the company is chosen and its status asked. The personal answer arriving last must not show
    // Sícala in a company where it is off.
    let personal: (value: never) => void = () => {}
    vi.mocked(api.v1MeSicalaStatus).mockReturnValue(new Promise((resolve) => (personal = resolve)))
    vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(reply(200, { data: { enabled: false } }))
    const company = useCompanyStore()
    const sicala = useSicalaStore()

    const first = sicala.loadStatus()
    company.select('acme')
    await sicala.loadStatus()
    personal(reply(200, { data: { enabled: true } }))
    await first

    expect(sicala.available).toBe(false)
    expect(sicala.status?.enabled).toBe(false)
  })
})

// P2-03 (D11, C1, C2): documents attached to a message.
describe('sicalaStore: the Content door (P4 run 3, Q6)', () => {
  it("uses the writer's own routes, with a company chosen or not, and its own conversations", async () => {
    useCompanyStore().activeId = 'acme'
    vi.mocked(api.v1MeContentSicalaStatus).mockResolvedValue(
      reply(200, { data: { enabled: true } }),
    )
    vi.mocked(api.v1MeContentSicalaConversationsIndex).mockResolvedValue(
      reply(200, { data: [{ id: 'w1', title: 'My stories' }] }),
    )
    vi.mocked(api.v1MeContentSicalaConversationsStore).mockResolvedValue(
      reply(201, { data: { id: 'w2' } }),
    )
    vi.mocked(api.v1MeContentSicalaConversationsShow).mockResolvedValue(
      reply(200, { data: { id: 'w2', items: [] } }),
    )
    vi.mocked(stream.streamSicala).mockResolvedValue({ status: 200 })
    const sicala = useSicalaStore()
    sicala.setDoor('content')
    await sicala.loadStatus()
    await sicala.loadConversations()
    expect(api.v1MeContentSicalaStatus).toHaveBeenCalled()
    expect(api.v1CompanySicalaStatus).not.toHaveBeenCalled()
    expect(sicala.conversations.map((c) => c.id)).toEqual(['w1'])

    await sicala.send('Which of my stories has offers?', 'write-offers')
    expect(vi.mocked(stream.streamSicala).mock.calls[0]![0]).toBe(
      '/api/v1/me/content/sicala/conversations/w2/messages',
    )
    // No file drop in the writer's door: documents are a company's.
    expect(await sicala.dropFile(new File(['x'], 'deck.pdf', { type: 'application/pdf' }))).toBe(
      false,
    )
  })
})

describe('sicalaStore: documents', () => {
  it('sends the attached documents with their project, clears them, and keeps what was not sent', async () => {
    vi.mocked(api.v1MeSicalaConversationsStore).mockResolvedValue(
      reply(201, { data: { id: 'c1' } }),
    )
    vi.mocked(stream.streamSicala).mockImplementation(async (_url, _body, onEvent) => {
      onEvent({
        event: 'documents.not_sent',
        data: { documents: [{ documentId: 'd2', name: 'b.pdf', reason: 'over_turn_budget' }] },
      })
      return { status: 200 }
    })
    vi.mocked(api.v1MeSicalaConversationsShow).mockResolvedValue(
      reply(200, { data: { id: 'c1', items: [] } }),
    )
    const sicala = useSicalaStore()
    sicala.attach([
      { id: 'd1', name: 'a.pdf', projectId: 'p1' },
      { id: 'd2', name: 'b.pdf', projectId: 'p1' },
    ])

    await sicala.send('Read both', 'project', null)

    expect(vi.mocked(stream.streamSicala).mock.calls[0]![1]).toEqual({
      text: 'Read both',
      screen: 'project',
      projectId: 'p1',
      documentIds: ['d1', 'd2'],
    })
    expect(sicala.attached).toEqual([])
    expect(sicala.notSent).toEqual([
      { documentId: 'd2', name: 'b.pdf', reason: 'over_turn_budget' },
    ])
  })

  it('keeps five documents of one project at a time; another project replaces them', () => {
    const sicala = useSicalaStore()
    const docs = (project: string, n: number) =>
      Array.from({ length: n }, (_, i) => ({
        id: `${project}${i}`,
        name: `${i}`,
        projectId: project,
      }))

    expect(sicala.attach(docs('a', 7))).toBe(2)
    expect(sicala.attached).toHaveLength(5)
    sicala.attach(docs('b', 1))
    expect(sicala.attached.map((d) => d.projectId)).toEqual(['b'])
    sicala.detach('b0')
    expect(sicala.attached).toEqual([])
  })
})
