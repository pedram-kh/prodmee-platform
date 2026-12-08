import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import * as stream from '@/api/sicalaStream'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import SicalaLauncher from './SicalaLauncher.vue'
import SicalaPanel from './SicalaPanel.vue'
import { useSicalaStore } from './sicalaStore'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1CompanySicalaStatus: vi.fn(),
  v1CompanySicalaConversationsIndex: vi.fn(),
  v1CompanySicalaConversationsStore: vi.fn(),
  v1CompanySicalaConversationsShow: vi.fn(),
  v1CompanySicalaConversationsUpdate: vi.fn(),
  v1CompanySicalaConversationsDestroy: vi.fn(),
  v1CompanySicalaFilesUpload: vi.fn(),
  v1CompanySicalaFilesConfirm: vi.fn(),
  v1CompanySicalaFilesState: vi.fn(),
  // P2-06 C-S4: the cost note (not large unless a test says so).
  v1CompanySicalaDocumentsEstimate: vi.fn(async () => ({
    status: 200,
    data: { data: { large: false } },
  })),
  v1MeSicalaStatus: vi.fn(),
  v1MeSicalaConversationsIndex: vi.fn(),
  v1MeSicalaConversationsStore: vi.fn(),
  v1MeSicalaConversationsShow: vi.fn(),
  v1MeSicalaConversationsUpdate: vi.fn(),
  v1MeSicalaConversationsDestroy: vi.fn(),
  v1MeContentSicalaStatus: vi.fn(),
  v1MeContentSicalaConversationsIndex: vi.fn(),
  v1MeContentSicalaConversationsStore: vi.fn(),
  v1MeContentSicalaConversationsShow: vi.fn(),
  v1MeContentSicalaConversationsUpdate: vi.fn(),
  v1MeContentSicalaConversationsDestroy: vi.fn(),
}))
vi.mock('@/api/sicalaStream', () => ({ streamSicala: vi.fn() }))
vi.mock('@/api/storage', () => ({ uploadToStorage: vi.fn(async () => undefined) }))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const status = (over: Record<string, unknown> = {}) =>
  reply(200, {
    data: {
      enabled: true,
      configured: true,
      keySource: 'platform',
      model: 'claude-sonnet-5-5',
      capMicros: 50_000_000,
      spentMicros: 0,
      percent: 0,
      warning: false,
      reached: false,
      resetsOn: '2026-12-01',
      ...over,
    },
  })
const proposal = {
  id: 'run-1',
  tool: 'invite_member',
  risk: 'write',
  status: 'proposed',
  reason: null,
  error: null,
  summary: {
    email: 'lucia@example.test',
    name: 'Lucía Pérez',
    role: 'member',
    company: 'Acme Films',
  },
}

async function openPanel(statusOver: Record<string, unknown> = {}) {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme Films', role: 'owner', logo: null }] }),
  )
  setCompany(ACME)
  await useCompanyStore().load()
  vi.mocked(api.v1CompanySicalaStatus).mockResolvedValue(status(statusOver))
  vi.mocked(api.v1CompanySicalaConversationsIndex).mockResolvedValue(reply(200, { data: [] }))
  const wrapper = mountUi(SicalaPanel)
  useSicalaStore().show()
  await flushPromises()
  return wrapper
}

const panel = () => document.querySelector('[data-test="sicala-panel"]') as HTMLElement

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
})

describe('SicalaPanel', () => {
  it('on desktop floats over the page: not modal, the page stays usable, clicking it keeps the panel open; Escape closes and focus returns to the orb (CH-007 F9, C4)', async () => {
    const page = document.createElement('button')
    page.textContent = 'A page button'
    page.dataset.test = 'page-button'
    document.body.appendChild(page)
    const launcher = document.createElement('button')
    launcher.dataset.test = 'sicala-launcher'
    document.body.appendChild(launcher)

    await openPanel()
    const panel = document.querySelector('[data-test="sicala-panel"]') as HTMLElement
    expect(panel).not.toBeNull()
    // Not modal: no aria-modal, and nothing outside is hidden from assistive technology.
    expect(panel.getAttribute('aria-modal')).not.toBe('true')
    expect(page.closest('[aria-hidden="true"]')).toBeNull()
    expect(page.hasAttribute('inert')).toBe(false)
    // Opening moves focus to the message field.
    await flushPromises()
    expect(document.activeElement?.getAttribute('data-test')).toBe('sicala-input')

    // The page can be used: a click on it keeps the panel open, and focus can move there.
    page.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))
    page.click()
    page.focus()
    await flushPromises()
    expect(useSicalaStore().open).toBe(true)
    expect(document.activeElement).toBe(page)

    // Escape (from inside the panel) closes it, and focus returns to the orb.
    ;(document.querySelector('[data-test="sicala-input"]') as HTMLElement).focus()
    panel.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(useSicalaStore().open).toBe(false)
    expect(document.activeElement).toBe(launcher)
  })

  it('sends with Enter, streams the reply, then shows what the server stored', async () => {
    await openPanel()
    vi.mocked(api.v1CompanySicalaConversationsStore).mockResolvedValue(
      reply(201, {
        data: {
          id: 'c1',
          title: null,
          titleSource: null,
          status: 'idle',
          lastMessageAt: null,
          createdAt: '',
        },
      }),
    )
    vi.mocked(stream.streamSicala).mockImplementation(async (url, body, onEvent) => {
      expect(url).toBe('/api/v1/company/sicala/conversations/c1/messages')
      expect(body).toEqual({ text: 'Who is on my team?', screen: null })
      onEvent({ event: 'message.start', data: {} })
      onEvent({
        event: 'tool.status',
        data: { runId: 'r0', tool: 'list_team_members', status: 'executed', link: null },
      })
      onEvent({ event: 'text.delta', data: { text: 'You have ' } })
      onEvent({ event: 'text.delta', data: { text: 'two people.' } })
      onEvent({ event: 'message.end', data: { status: 'idle' } })
      return { status: 200 }
    })
    vi.mocked(api.v1CompanySicalaConversationsShow).mockResolvedValue(
      reply(200, {
        data: {
          id: 'c1',
          items: [
            {
              id: 'm1',
              role: 'user',
              text: 'Who is on my team?',
              createdAt: '',
              toolRuns: [],
              documents: [],
            },
            {
              id: 'm2',
              role: 'assistant',
              text: 'You have two people.',
              createdAt: '',
              toolRuns: [
                {
                  id: 'r0',
                  tool: 'list_team_members',
                  risk: 'read',
                  status: 'executed',
                  reason: null,
                  error: null,
                  summary: {},
                },
              ],
            },
          ],
        },
      }),
    )

    const input = panel().querySelector('[data-test="sicala-input"]') as HTMLTextAreaElement
    input.value = 'Who is on my team?'
    input.dispatchEvent(new Event('input'))
    input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
    await flushPromises()

    expect(panel().querySelector('[data-test="sicala-user"]')?.textContent).toContain(
      'Who is on my team?',
    )
    expect(panel().querySelector('[data-test="sicala-reply"]')?.textContent).toContain(
      'You have two people.',
    )
    expect(
      panel().querySelector('[data-test="sicala-status-list_team_members"]')?.textContent,
    ).toContain('Looked up the team · done')
    await expectNoA11yViolations(panel())
  })

  it('shows a proposal with the exact email and role, and confirms it on the stream', async () => {
    await openPanel()
    const sicala = useSicalaStore()
    sicala.conversationId = 'c1'
    sicala.items = [
      {
        id: 'm2',
        role: 'assistant',
        text: 'I can invite her.',
        createdAt: '',
        toolRuns: [proposal] as never,
        documents: [],
      },
    ]
    await flushPromises()

    const card = panel().querySelector('[data-test="proposal-invite_member"]') as HTMLElement
    expect(card.querySelector('[data-test="proposal-email"]')?.textContent).toBe(
      'lucia@example.test',
    )
    expect(card.querySelector('[data-test="proposal-role"]')?.textContent).toBe('Member')

    vi.mocked(stream.streamSicala).mockResolvedValue({ status: 200 })
    vi.mocked(api.v1CompanySicalaConversationsShow).mockResolvedValue(
      reply(200, { data: { id: 'c1', items: [] } }),
    )
    ;(card.querySelector('[data-test="proposal-confirm"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(vi.mocked(stream.streamSicala).mock.calls[0]![0]).toBe(
      '/api/v1/company/sicala/tool-runs/run-1/confirm',
    )
    // Confirm sends nothing but the run id (C1).
    expect(vi.mocked(stream.streamSicala).mock.calls[0]![1]).toEqual({})
    await expectNoA11yViolations(panel())
  })

  it('shows the budget warning, and an error from a refused send', async () => {
    await openPanel({ warning: true, percent: 84 })
    expect(panel().querySelector('[data-test="sicala-cap-warning"]')?.textContent).toContain('84%')

    vi.mocked(api.v1CompanySicalaConversationsStore).mockResolvedValue(
      reply(201, {
        data: {
          id: 'c1',
          title: null,
          titleSource: null,
          status: 'idle',
          lastMessageAt: null,
          createdAt: '',
        },
      }),
    )
    vi.mocked(stream.streamSicala).mockResolvedValue({
      status: 409,
      body: { error: { code: 'sicala_busy', message: 'x' } },
    })
    vi.mocked(api.v1CompanySicalaConversationsShow).mockResolvedValue(
      reply(200, { data: { id: 'c1', items: [] } }),
    )
    await useSicalaStore().send('Hello', null)
    await flushPromises()
    expect(panel().querySelector('[data-test="sicala-error"]')?.textContent).toContain(
      'Sícala is still answering',
    )
    await expectNoA11yViolations(panel())
  })

  it('lists past conversations: open, rename, delete', async () => {
    await openPanel()
    vi.mocked(api.v1CompanySicalaConversationsIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            id: 'c9',
            title: 'Team questions',
            titleSource: 'generated',
            status: 'idle',
            lastMessageAt: new Date().toISOString(),
            createdAt: '',
          },
        ],
      }),
    )
    await useSicalaStore().loadConversations()
    ;(panel().querySelector('[data-test="sicala-history"]') as HTMLButtonElement).click()
    await flushPromises()
    const row = panel().querySelector('[data-test="sicala-conversation-c9"]') as HTMLElement
    expect(row.textContent).toContain('Team questions')

    ;(row.querySelector('[data-test="sicala-rename"]') as HTMLButtonElement).click()
    await flushPromises()
    const input = panel().querySelector('[data-test="sicala-rename-input"]') as HTMLInputElement
    input.value = 'Hiring'
    input.dispatchEvent(new Event('input'))
    vi.mocked(api.v1CompanySicalaConversationsUpdate).mockResolvedValue(reply(200, { data: {} }))
    ;(panel().querySelector('[data-test="sicala-rename-save"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(api.v1CompanySicalaConversationsUpdate).toHaveBeenCalledWith('c9', { title: 'Hiring' })
    await expectNoA11yViolations(panel())
  })
})

// P2-03 (D11, C1): attached documents in the panel.
describe('SicalaPanel: documents', () => {
  it('shows the attached documents as chips that can be removed, the documents on a sent message, and what was not sent', async () => {
    await openPanel()
    const sicala = useSicalaStore()
    sicala.attach([{ id: 'd1', name: 'deck.pdf', projectId: 'p1' }])
    sicala.items = [
      {
        id: 'm1',
        role: 'user',
        text: 'Read it',
        createdAt: '',
        toolRuns: [],
        documents: [{ id: 'd0', name: 'script.pdf' }],
      },
    ]
    sicala.notSent = [{ documentId: 'd9', name: 'big.pdf', reason: 'too_large' }]
    await flushPromises()

    expect(panel().querySelector('[data-test="sicala-attached"]')?.textContent).toContain(
      'deck.pdf',
    )
    expect(panel().querySelector('[data-test="sicala-user-documents"]')?.textContent).toContain(
      'script.pdf',
    )
    expect(panel().querySelector('[data-test="sicala-not-sent"]')?.textContent).toContain(
      'Not sent with this message: big.pdf (too large).',
    )
    ;(panel().querySelector('[data-test="sicala-detach-d1"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(panel().querySelector('[data-test="sicala-attached"]')).toBeNull()
    await expectNoA11yViolations(panel())
  })

  // P2-06 C-S4 (QC10 = A, TD-061): before a large read, what reading the documents costs.
  it('shows the cost note only when the attached documents make a large read', async () => {
    await openPanel()
    const sicala = useSicalaStore()
    vi.mocked(api.v1CompanySicalaDocumentsEstimate).mockResolvedValueOnce(
      reply(200, { data: { large: false, firstMicros: 1000, cachedMicros: 100 } }),
    )
    sicala.attach([{ id: 'd1', name: 'one-pager.pdf', projectId: 'p1' }])
    await flushPromises()
    expect(panel().querySelector('[data-test="sicala-cost-note"]')).toBeNull()

    vi.mocked(api.v1CompanySicalaDocumentsEstimate).mockResolvedValueOnce(
      reply(200, { data: { large: true, firstMicros: 420_000, cachedMicros: 42_000 } }),
    )
    sicala.attach([{ id: 'd2', name: 'feature.pdf', projectId: 'p1' }])
    await flushPromises()
    expect(api.v1CompanySicalaDocumentsEstimate).toHaveBeenLastCalledWith({
      projectId: 'p1',
      documentIds: ['d1', 'd2'],
    })
    expect(panel().querySelector('[data-test="sicala-cost-note"]')?.textContent).toContain(
      'Reading these documents costs about $0.42 for this message, then about $0.04 for each next one.',
    )
    await expectNoA11yViolations(panel())
  })

  // P2-06 C-S5 (D-C3): the paperclip drops a file into the conversation; it is sent with the message.
  it('uploads a dropped file, shows it ready and private, and sends it as fileIds', async () => {
    await openPanel()
    vi.mocked(api.v1CompanySicalaConversationsStore).mockResolvedValue(
      reply(201, { data: { id: 'c1' } }),
    )
    vi.mocked(api.v1CompanySicalaFilesUpload).mockResolvedValue(
      reply(201, {
        data: { id: 'f1', url: 'https://s3.test/b', fields: {}, maxBytes: 10, expiresAt: '' },
      }),
    )
    vi.mocked(api.v1CompanySicalaFilesConfirm).mockResolvedValue(
      reply(202, { data: { status: 'processing' } }),
    )
    vi.mocked(api.v1CompanySicalaFilesState).mockResolvedValue(
      reply(200, { data: { status: 'ready' } }),
    )
    vi.mocked(stream.streamSicala).mockResolvedValue({ status: 200 })

    const input = panel().querySelector('[data-test="sicala-file-input"]') as HTMLInputElement
    Object.defineProperty(input, 'files', {
      value: [new File(['%PDF-1.4'], 'treatment.pdf', { type: 'application/pdf' })],
    })
    input.dispatchEvent(new Event('change'))
    await flushPromises()

    expect(api.v1CompanySicalaFilesUpload).toHaveBeenCalledWith('c1', {
      contentType: 'application/pdf',
      sizeBytes: 8,
      name: 'treatment.pdf',
    })
    expect(panel().querySelector('[data-test="sicala-file-ready"]')?.textContent).toContain(
      'treatment.pdf',
    )
    expect(panel().querySelector('[data-test="sicala-files"]')?.textContent).toContain(
      'Only you see these files.',
    )
    await expectNoA11yViolations(panel())

    const textarea = panel().querySelector('[data-test="sicala-input"]') as HTMLTextAreaElement
    textarea.value = 'Summarise it'
    textarea.dispatchEvent(new Event('input'))
    textarea.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
    await flushPromises()
    expect(vi.mocked(stream.streamSicala).mock.calls[0]![1]).toMatchObject({
      text: 'Summarise it',
      fileIds: ['f1'],
    })
    expect(panel().querySelector('[data-test="sicala-files"]')).toBeNull()
  })

  // P2-06 board at 6dd3297: the launcher keeps its own name (the Open button's key is another).
  it('the launcher is named "Open Sícala"', () => {
    const launcher = mountUi(SicalaLauncher)
    expect(launcher.get('[data-test="sicala-launcher"]').attributes('aria-label')).toBe(
      'Open Sícala',
    )
  })

  // P2-06 C-S7 (DC-9): open_page's link is a button; nothing opens until it is pressed.
  it('shows a page Sícala offers as an Open button with its label', async () => {
    await openPanel()
    const sicala = useSicalaStore()
    sicala.items = [
      {
        id: 'm1',
        role: 'assistant',
        text: 'Here is the budget.',
        createdAt: '',
        documents: [],
        toolRuns: [
          {
            id: 'r1',
            tool: 'open_page',
            risk: 'read',
            status: 'executed',
            reason: null,
            error: null,
            summary: {},
            link: {
              route: 'project',
              params: { projectId: 'p1', section: 'budget' },
              label: 'Costa Norte · Budget',
            },
          },
        ],
      },
    ]
    await flushPromises()
    expect(panel().querySelector('[data-test="sicala-open-project"]')?.textContent?.trim()).toBe(
      'Open: Costa Norte · Budget',
    )
    await expectNoA11yViolations(panel())
  })

  // P4 walk fixes Z5 (Pedram 2026-12-08): the writer's Sícala suggests the writer's questions and
  // says what it is for; no company suggestion appears in the Content door.
  it.each(['en', 'es'] as const)(
    "Z5: the Content door's empty state suggests the writer's questions, never the company's (%s)",
    async (locale) => {
      vi.mocked(api.v1MeCompanies).mockResolvedValue(reply(200, { data: [] }))
      vi.mocked(api.v1MeContentSicalaStatus).mockResolvedValue(status())
      vi.mocked(api.v1MeContentSicalaConversationsIndex).mockResolvedValue(reply(200, { data: [] }))
      mountUi(SicalaPanel, {}, locale)
      const sicala = useSicalaStore()
      sicala.setDoor('content')
      sicala.show()
      await flushPromises()
      const examples = [...panel().querySelectorAll('[data-test^="sicala-example-"]')].map((b) =>
        b.textContent?.trim(),
      )
      const subtitle = panel().querySelector('[data-test="sicala-subtitle"]')?.textContent?.trim()
      if (locale === 'en') {
        expect(examples).toEqual([
          'What offers do I have?',
          'Which of my stories are published?',
          'Tighten my logline',
        ])
        expect(subtitle).toBe('AI · Stories · Offers · Ask')
      } else {
        expect(examples).toEqual([
          '¿Qué ofertas tengo?',
          '¿Cuáles de mis historias están publicadas?',
          'Mejora mi logline',
        ])
        expect(subtitle).toBe('IA · Historias · Ofertas · Preguntar')
      }
      const text = panel().textContent ?? ''
      for (const company of [
        'Who is on my team?',
        'Invite someone to the team',
        '¿Quién está en mi equipo?',
        'Invita a alguien al equipo',
      ]) {
        expect(text).not.toContain(company)
      }
    },
  )

  it('the company door keeps the company suggestions', async () => {
    await openPanel()
    expect(
      [...panel().querySelectorAll('[data-test^="sicala-example-"]')].map((b) =>
        b.textContent?.trim(),
      ),
    ).toEqual(['Who is on my team?', 'Invite someone to the team', 'Update my profile headline'])
    expect(panel().querySelector('[data-test="sicala-subtitle"]')?.textContent?.trim()).toBe(
      'AI · Create · Move · Ask',
    )
  })

  it('P4 run 3: an offer opened with the counter filled carries the suggestion in the query', async () => {
    vi.mocked(api.v1MeCompanies).mockResolvedValue(reply(200, { data: [] }))
    vi.mocked(api.v1MeSicalaStatus).mockResolvedValue(status())
    vi.mocked(api.v1MeSicalaConversationsIndex).mockResolvedValue(reply(200, { data: [] }))
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { render: () => null } },
        { path: '/write/offers/:offerId', name: 'write-offer', component: { render: () => null } },
      ],
    })
    await router.push('/')
    mountUi(SicalaPanel, { global: { plugins: [createAppI18n('en'), router] } })
    const sicala = useSicalaStore()
    sicala.show()
    sicala.items = [
      {
        id: 'm1',
        role: 'assistant',
        text: 'Here is the counter.',
        createdAt: '',
        documents: [],
        toolRuns: [
          {
            id: 'r1',
            tool: 'content_open',
            risk: 'read',
            status: 'executed',
            reason: null,
            error: null,
            summary: {},
            link: {
              route: 'write-offer',
              params: {
                offerId: 'o1',
                counter: '1',
                termLabel: 'Option fee',
                termValue: '$9,000',
                note: 'More?',
              },
              label: 'Acme Films · Offer',
            },
          },
        ],
      },
    ]
    await flushPromises()
    ;(panel().querySelector('[data-test="sicala-open-write-offer"]') as HTMLElement).click()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/write/offers/o1')
    expect(router.currentRoute.value.query).toEqual({
      counter: '1',
      termLabel: 'Option fee',
      termValue: '$9,000',
      note: 'More?',
    })
  })

  // P2-03 walk fix W4 (TD-057): replies are formatted, and a reply's HTML stays text.
  it('formats a reply (bold, a list, code) and shows HTML in a reply as text', async () => {
    await openPanel()
    const sicala = useSicalaStore()
    sicala.items = [
      {
        id: 'a1',
        role: 'assistant',
        text: '**Two** people:\n- Ana\n- `Luis`\n\n<img src=x onerror="window.hacked=1"><script>window.hacked=1</script>',
        createdAt: '',
        toolRuns: [],
        documents: [],
      },
    ]
    await flushPromises()

    const bubble = panel().querySelector('[data-test="sicala-reply-text"]') as HTMLElement
    expect(bubble.querySelector('strong')?.textContent).toBe('Two')
    expect([...bubble.querySelectorAll('li')].map((li) => li.textContent)).toEqual(['Ana', 'Luis'])
    expect(bubble.querySelector('code')?.textContent).toBe('Luis')
    expect(bubble.querySelector('img, script')).toBeNull()
    expect(bubble.textContent).toContain('<script>window.hacked=1</script>')
    expect((window as unknown as { hacked?: number }).hacked).toBeUndefined()
    await expectNoA11yViolations(panel())
  })

  // Re-walk fixes X4, X5: a PDF over the page limit says its pages and the limit; a long text
  // document sent in part says how much.
  it('says how many pages a PDF has and how much of a long document was read', async () => {
    await openPanel()
    const sicala = useSicalaStore()
    sicala.notSent = [
      {
        documentId: 'd1',
        name: 'feature.pdf',
        reason: 'too_many_pages',
        pages: '143',
        limit: '120',
      },
    ]
    sicala.cut = [{ documentId: 'd2', name: 'script.docx', sent: '200000', total: '251234' }]
    await flushPromises()

    expect(panel().querySelector('[data-test="sicala-not-sent"]')?.textContent).toContain(
      'Not sent with this message: feature.pdf (143 pages; Sícala reads up to 120).',
    )
    expect(panel().querySelector('[data-test="sicala-cut"]')?.textContent).toContain(
      'Read in part: script.docx (the first 200,000 of 251,234 characters).',
    )
    await expectNoA11yViolations(panel())
  })
})
