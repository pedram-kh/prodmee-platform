import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { DocumentResource } from '@/api/generated/prodmee'
import * as storage from '@/api/storage'
import { setCompany, setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { useSicalaStore } from '@/shared/sicala/sicalaStore'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import CoverFromPdf from './CoverFromPdf.vue'
import ProjectAutofill from './ProjectAutofill.vue'
import ProjectCard from './ProjectCard.vue'
import ProjectCoverEdit from './ProjectCoverEdit.vue'
import ProjectDocuments from './ProjectDocuments.vue'
import { card, detail } from './fixtures'
import { acceptFor, typeOf } from './useDocumentUpload'

/* P2-03, the web: documents, the cover, auto-fill, and Sícala's attachments. */

vi.mock('@/api/generated/prodmee', () => ({
  v1ProjectsDocumentsIndex: vi.fn(),
  v1ProjectsDocumentsUpload: vi.fn(),
  v1ProjectsDocumentsConfirm: vi.fn(),
  v1ProjectsDocumentsUploadState: vi.fn(),
  v1ProjectsDocumentsUpdate: vi.fn(),
  v1ProjectsDocumentsDestroy: vi.fn(),
  v1ProjectsDocumentsUrl: vi.fn(),
  v1ProjectsCoverUpload: vi.fn(),
  v1ProjectsCoverConfirm: vi.fn(),
  v1ProjectsCoverUploadState: vi.fn(),
  v1ProjectsCoverDestroy: vi.fn(),
  v1ProjectsAutofillStart: vi.fn(),
  // P2-06 C-S4: auto-fill's cost note and a scanned PDF's transcription.
  v1ProjectsAutofillEstimate: vi.fn(async () => ({
    status: 200,
    data: { data: { large: false } },
  })),
  v1ProjectsDocumentsTranscription: vi.fn(),
  v1ProjectsDocumentsTranscribe: vi.fn(),
  v1ProjectsDocumentsPages: vi.fn(),
  v1ProjectsCoverFromPage: vi.fn(),
  v1CompanySicalaDocumentsEstimate: vi.fn(async () => ({
    status: 200,
    data: { data: { large: false } },
  })),
  v1ProjectsAutofillShow: vi.fn(),
  v1MeCompanies: vi.fn(),
}))
vi.mock('@/api/storage', async (original) => ({
  ...(await original<typeof import('@/api/storage')>()),
  uploadToStorage: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const PDF = 'application/pdf'
const doc = (over: Partial<DocumentResource>): DocumentResource =>
  ({
    id: 'd1',
    collection: 'scripts',
    label: null,
    name: 'Guion.pdf',
    kind: 'pdf',
    sizeBytes: 2 * 1024 * 1024,
    pages: 12,
    status: 'ready',
    aiReadable: true,
    addedAt: '2026-11-16T10:00:00Z',
    addedBy: { id: 'u1', name: 'Olga Owner' },
    reading: null,
    transcription: null,
    can: { manage: true, remove: true, transcribe: false },
    ...over,
  }) as DocumentResource
const ALL = ['pitch_deck', 'scripts', 'bible', 'budget', 'general']
const listed = (documents: DocumentResource[], keys = ALL) =>
  reply(200, {
    data: documents,
    meta: { collections: keys.map((key) => ({ key, types: [PDF] })), perCollection: 20 },
  })

const managed = () => detail({ can: { ...detail().can, manageDocuments: true } })
const named = () => ({
  global: {
    plugins: [
      createAppI18n('en'),
      createRouter({
        history: createMemoryHistory(),
        routes: [
          { path: '/:any(.*)*', component: { render: () => null } },
          { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
        ],
      }),
    ],
  },
})

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
  toastState.toasts = []
  confirmState.pending = null
})

describe('ProjectDocuments', () => {
  it('shows the collections the audience may see, each with its documents, name, size, pages and uploader', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed([
        doc({}),
        doc({ id: 'd2', collection: 'pitch_deck', label: 'Deck v2', name: 'deck.pdf', pages: 3 }),
      ]),
    )
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    // P2-04 (QA5): the two collections a client may see on a share page are marked; the rest Internal.
    expect(wrapper.findAll('h3').map((h) => h.text())).toEqual([
      'Pitch deck · 1 Client-visible',
      'Scripts · 1 Internal',
      'Series bible · 0 Internal',
      'Budget · 0 Internal',
      'Files · 0 Client-visible',
    ])
    expect(wrapper.get('[data-test="document-d2"]').text()).toContain('Deck v2')
    expect(wrapper.get('[data-test="document-d2"]').text()).toContain(
      'deck.pdf · 2 MB · 3 pages · added by Olga Owner',
    )
    expect(wrapper.get('[data-test="documents-bible"]').text()).toContain('No series bible yet.')
    await expectNoA11yViolations(wrapper.element)
  })

  it('an external gets no budget section and no management buttons', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed(
        [doc({ can: { manage: false, remove: false, transcribe: false }, addedBy: null })],
        ['pitch_deck', 'scripts', 'bible', 'general'],
      ),
    )
    const project = detail({
      audience: 'external',
      can: { ...detail().can, manageDocuments: false },
    })
    const wrapper = mountUi(ProjectDocuments, { props: { project } })
    await flushPromises()

    expect(wrapper.find('[data-test="documents-budget"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="documents-upload-scripts"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="documents-client-pitch_deck"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="documents-internal-scripts"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="document-remove"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="document-open"]').exists()).toBe(true)
  })

  it('uploads into a collection, polls until the file is checked, and reloads the list', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex)
      .mockResolvedValueOnce(listed([]))
      .mockResolvedValue(listed([doc({})]))
    vi.mocked(api.v1ProjectsDocumentsUpload).mockResolvedValue(
      reply(201, { data: { id: 'f1', url: 'https://s3', fields: {} } }),
    )
    vi.mocked(storage.uploadToStorage).mockResolvedValue()
    vi.mocked(api.v1ProjectsDocumentsConfirm).mockResolvedValue(
      reply(202, { data: { id: 'f1', status: 'processing' } }),
    )
    vi.mocked(api.v1ProjectsDocumentsUploadState).mockResolvedValue(
      reply(200, { data: { id: 'f1', status: 'ready' } }),
    )
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    const input = wrapper.get('[data-test="documents-upload-scripts"]')
    Object.defineProperty(input.element, 'files', {
      value: [new File(['%PDF-'], 'Guion.pdf', { type: PDF })],
    })
    await input.trigger('change')
    await vi.waitFor(() => expect(api.v1ProjectsDocumentsUploadState).toHaveBeenCalled(), {
      timeout: 3000,
    })
    await flushPromises()

    expect(api.v1ProjectsDocumentsUpload).toHaveBeenCalledWith('p1', {
      collection: 'scripts',
      contentType: PDF,
      sizeBytes: 5,
      name: 'Guion.pdf',
    })
    expect(api.v1ProjectsDocumentsConfirm).toHaveBeenCalledWith('p1', 'f1', {
      collection: 'scripts',
      label: null,
    })
    expect(wrapper.find('[data-test="document-d1"]').exists()).toBe(true)
    expect(toastState.toasts[toastState.toasts.length - 1]?.message).toBe('Guion.pdf uploaded')
  })

  it('refuses a file of another type in the browser, and says why the worker refused one', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(listed([]))
    vi.mocked(api.v1ProjectsDocumentsUpload).mockResolvedValue(
      reply(201, { data: { id: 'f1', url: 'https://s3', fields: {} } }),
    )
    vi.mocked(storage.uploadToStorage).mockResolvedValue()
    vi.mocked(api.v1ProjectsDocumentsConfirm).mockResolvedValue(
      reply(202, { data: { id: 'f1', status: 'rejected', reason: 'macros' } }),
    )
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()
    const input = wrapper.get('[data-test="documents-upload-scripts"]')

    Object.defineProperty(input.element, 'files', {
      value: [new File(['x'], 'notes.html', { type: 'text/html' })],
      configurable: true,
    })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.get('[data-test="documents-upload-error-scripts"]').text()).toBe(
      'This collection does not take this kind of file.',
    )
    expect(api.v1ProjectsDocumentsUpload).not.toHaveBeenCalled()

    Object.defineProperty(input.element, 'files', {
      value: [new File(['%PDF-'], 'macro.pdf', { type: PDF })],
      configurable: true,
    })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.get('[data-test="documents-upload-error-scripts"]').text()).toBe(
      'Office files with macros are not accepted.',
    )
  })

  it('renames, moves and removes after confirming', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed([doc({}), doc({ id: 'd2', name: 'Two.pdf' })]),
    )
    vi.mocked(api.v1ProjectsDocumentsUpdate).mockResolvedValue(reply(204))
    vi.mocked(api.v1ProjectsDocumentsDestroy).mockResolvedValue(reply(204))
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    await wrapper.get('[data-test="document-d2"] [data-test="document-up"]').trigger('click')
    await flushPromises()
    expect(api.v1ProjectsDocumentsUpdate).toHaveBeenCalledWith('p1', 'd2', { move: 'up' })
    expect(
      wrapper.get('[data-test="document-d1"] [data-test="document-up"]').attributes('disabled'),
    ).toBeDefined()

    await wrapper.get('[data-test="document-d1"] [data-test="document-rename"]').trigger('click')
    await wrapper.get('[data-test="document-label-input"]').setValue('Episode 1')
    await wrapper.get('[data-test="document-label-save"]').trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsDocumentsUpdate).toHaveBeenCalledWith('p1', 'd1', { label: 'Episode 1' })

    await wrapper.get('[data-test="document-d1"] [data-test="document-remove"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Remove this document?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ProjectsDocumentsDestroy).toHaveBeenCalledWith('p1', 'd1')
  })

  it('opens a PDF through a fresh URL, and a Word file is download only', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed([doc({}), doc({ id: 'd2', kind: 'word', aiReadable: false })]),
    )
    vi.mocked(api.v1ProjectsDocumentsUrl).mockResolvedValue(
      reply(200, { data: { url: 'https://s3/doc', expiresAt: '' } }),
    )
    const opened = vi.spyOn(window, 'open').mockReturnValue(null)
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    await wrapper.get('[data-test="document-d1"] [data-test="document-open"]').trigger('click')
    await flushPromises()

    expect(api.v1ProjectsDocumentsUrl).toHaveBeenCalledWith('p1', 'd1', undefined)
    expect(opened).toHaveBeenCalledWith('https://s3/doc', '_blank', 'noopener')
    expect(wrapper.find('[data-test="document-d2"] [data-test="document-open"]').exists()).toBe(
      false,
    )
    expect(wrapper.find('[data-test="document-d2"] [data-test="document-discuss"]').exists()).toBe(
      false,
    )
  })

  it('"Discuss with Sícala" attaches the document; "Ask Sícala" attaches the readable ones, five at most', async () => {
    const many = Array.from({ length: 7 }, (_, i) =>
      doc({ id: `d${i}`, name: `d${i}.pdf`, collection: 'general' }),
    )
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(listed(many))
    const sicala = useSicalaStore()
    sicala.status = { enabled: true } as never
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    await wrapper.get('[data-test="document-d3"] [data-test="document-discuss"]').trigger('click')
    expect(sicala.attached.map((d) => d.name)).toEqual(['d3.pdf'])
    expect(sicala.open).toBe(true)

    await wrapper.get('[data-test="documents-ask"]').trigger('click')
    expect(sicala.attached).toHaveLength(5)
    expect(toastState.toasts[toastState.toasts.length - 1]?.message).toBe(
      '2 more documents did not fit: Sícala reads five at a time.',
    )
  })
})

describe('useDocumentUpload', () => {
  it('knows a file by its extension and offers each collection its own types', () => {
    expect(typeOf(new File([''], 'Pitch.KEY'))).toBe('application/vnd.apple.keynote')
    expect(typeOf(new File([''], 'budget.csv', { type: 'application/vnd.ms-excel' }))).toBe(
      'text/csv',
    )
    expect(acceptFor([PDF, 'text/csv'])).toBe('.pdf,.csv')
  })
})

describe('the cover', () => {
  it('is on the card as a strip, and a partner sees no Remove on the edit page', async () => {
    const strip = mountUi(ProjectCard, {
      props: {
        project: card({ cover: { card: 'https://s3/card.webp', hero: 'https://s3/hero.webp' } }),
        stages: ['idea'],
        canMove: false,
        draggable: false,
        picked: false,
      },
      ...named(),
    })
    expect(strip.get('[data-test="card-cover"]').attributes('src')).toBe('https://s3/card.webp')

    const edit = mountUi(ProjectCoverEdit, {
      props: {
        project: detail({
          cover: { card: 'https://s3/card.webp', hero: 'x' },
          can: { ...detail().can, manageDocuments: true, removeCover: false },
        }),
      },
    })
    expect(edit.find('[data-test="image-remove"]').exists()).toBe(false)
    await expectNoA11yViolations(edit.element)
  })
})

describe('auto-fill', () => {
  it('runs on the button, waits for the answer and hands the suggestions over, listing documents it did not read', async () => {
    vi.mocked(api.v1ProjectsAutofillStart).mockResolvedValue(
      reply(202, { data: { runId: 'r1', status: 'pending' } }),
    )
    vi.mocked(api.v1ProjectsAutofillShow).mockResolvedValue(
      reply(200, {
        data: {
          runId: 'r1',
          status: 'ready',
          fields: { tagline: 'A night.' },
          skipped: [{ id: 'd9', name: 'old.pdf', reason: 'over_turn_budget' }],
        },
      }),
    )
    const wrapper = mountUi(ProjectAutofill, { props: { projectId: 'p1', filled: 1 } })

    await wrapper.get('[data-test="autofill-run"]').trigger('click')
    await flushPromises()

    expect(wrapper.emitted('fill')?.[0]).toEqual([{ tagline: 'A night.' }])
    expect(wrapper.get('[data-test="autofill-done"]').text()).toBe(
      '1 field filled from your documents. Review and save.',
    )
    expect(wrapper.get('[data-test="autofill-skipped"]').text()).toContain('old.pdf')
    await expectNoA11yViolations(wrapper.element)
  })

  // Re-walk fix X2 (Pedram's set) and X4, X5: the documents read are named; each one not read is
  // listed once, with its own reason; one read in part says how much.
  it('names the documents read and lists each one not read once, with its own reason', async () => {
    vi.mocked(api.v1ProjectsAutofillStart).mockResolvedValue(
      reply(202, { data: { runId: 'r1', status: 'pending' } }),
    )
    vi.mocked(api.v1ProjectsAutofillShow).mockResolvedValue(
      reply(200, {
        data: {
          runId: 'r1',
          status: 'ready',
          fields: {},
          read: [
            { id: 'd1', name: 'deck.pptx' },
            { id: 'd2', name: 'script.pdf' },
            { id: 'd3', name: 'series-bible.docx' },
          ],
          skipped: [
            { id: 'd4', name: 'episode.docx', reason: 'autofill_limit' },
            { id: 'd5', name: 'episode.docx', reason: 'autofill_limit' },
            { id: 'd6', name: 'feature.pdf', reason: 'too_many_pages', pages: 143, limit: 120 },
          ],
          cut: [{ id: 'd3', name: 'series-bible.docx', sent: 200000, total: 251234 }],
        },
      }),
    )
    const wrapper = mountUi(ProjectAutofill, { props: { projectId: 'p1', filled: 0 } })

    await wrapper.get('[data-test="autofill-run"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="autofill-read"]').text()).toBe(
      'Read: deck.pptx, script.pdf, series-bible.docx.',
    )
    const lines = wrapper.findAll('[data-test="autofill-skipped"] li').map((li) => li.text())
    expect(lines).toEqual([
      'Read in part: series-bible.docx (the first 200,000 of 251,234 characters).',
      'Not read: episode.docx (Auto-fill reads three documents at a time)',
      'Not read: episode.docx (Auto-fill reads three documents at a time)',
      'Not read: feature.pdf (143 pages; Sícala reads up to 120)',
    ])
    await expectNoA11yViolations(wrapper.element)
  })

  it('says why it cannot run', async () => {
    vi.mocked(api.v1ProjectsAutofillStart).mockResolvedValue(
      reply(422, { error: { code: 'sicala_cap_reached', message: 'x' } }),
    )
    const wrapper = mountUi(ProjectAutofill, { props: { projectId: 'p1', filled: 0 } })

    await wrapper.get('[data-test="autofill-run"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-test="autofill-error"]').text()).toBe(
      'This month’s Sícala budget is used up.',
    )
  })
})

describe('P2-06 C-S4: how a PDF is read, and a scanned PDF transcribed', () => {
  it('shows a badge for a scanned, protected or transcribed PDF; none for a PDF with text', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed([
        doc({ id: 'a', reading: 'text', name: 'text.pdf' }),
        doc({ id: 'b', reading: 'scanned', name: 'scan.pdf' }),
        doc({ id: 'c', reading: 'protected', name: 'locked.pdf' }),
        doc({ id: 'd', reading: 'transcribed', name: 'done.pdf' }),
      ]),
    )
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    expect(wrapper.find('[data-test="document-a"] [data-test^="document-reading-"]').exists()).toBe(
      false,
    )
    expect(wrapper.get('[data-test="document-b"]').text()).toContain(
      'Scanned: not read by Sícala yet',
    )
    expect(wrapper.get('[data-test="document-c"]').text()).toContain('Password-protected: not read')
    expect(wrapper.get('[data-test="document-d"]').text()).toContain('Transcribed by AI')
    await expectNoA11yViolations(wrapper.element)
  })

  it('L4 (live-ai run 2): a low-text deck as the API sends it shows no scan badge and no Transcribe; the same file in Scripts shows both', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed([
        doc({ id: 'deck', collection: 'pitch_deck', reading: null, name: 'deck.pdf' }),
        doc({
          id: 'script',
          collection: 'scripts',
          reading: 'scanned',
          name: 'deck.pdf',
          can: { manage: true, remove: true, transcribe: true },
        }),
      ]),
    )
    const wrapper = mountUi(ProjectDocuments, { props: { project: managed() } })
    await flushPromises()

    const deck = wrapper.get('[data-test="document-deck"]')
    expect(deck.find('[data-test^="document-reading-"]').exists()).toBe(false)
    expect(deck.text()).not.toContain('Scanned: not read by Sícala yet')
    expect(deck.find('[data-test="document-transcribe"]').exists()).toBe(false)
    const script = wrapper.get('[data-test="document-script"]')
    expect(script.text()).toContain('Scanned: not read by Sícala yet')
    expect(script.find('[data-test="document-transcribe"]').exists()).toBe(true)
  })

  it('Transcribe shows the cost first, then starts; progress is shown while it runs', async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex)
      .mockResolvedValueOnce(
        listed([
          doc({
            id: 's',
            reading: 'scanned',
            name: 'scan.pdf',
            pages: 13,
            can: { manage: true, remove: true, transcribe: true },
          }),
        ]),
      )
      .mockResolvedValue(
        listed([
          doc({
            id: 's',
            reading: 'scanned',
            name: 'scan.pdf',
            transcription: { status: 'running', done: 12, pages: 13 },
            can: { manage: true, remove: true, transcribe: true },
          }),
        ]),
      )
    vi.mocked(api.v1ProjectsDocumentsTranscription).mockResolvedValue(
      reply(200, {
        data: {
          pages: 13,
          micros: 420_000,
          currency: 'USD',
          remainingMicros: 49_000_000,
          reason: null,
          status: null,
        },
      }),
    )
    vi.mocked(api.v1ProjectsDocumentsTranscribe).mockResolvedValue(
      reply(202, { data: { status: 'running' } }),
    )
    const wrapper = mountUi(ProjectDocuments, {
      props: { project: managed() },
      attachTo: document.body,
    })
    await flushPromises()

    await wrapper.get('[data-test="document-transcribe"]').trigger('click')
    await flushPromises()
    // PmDialog's own attributes do not reach its content: find it by its role.
    const dialog = document.querySelector('[role="dialog"]')!
    expect(dialog.textContent).toContain('It costs about $0.42.')
    expect(dialog.textContent).toContain(
      'this month’s Sícala limit ($49.00 left)'.replace('’', "'"),
    )
    expect(api.v1ProjectsDocumentsTranscribe).not.toHaveBeenCalled()
    ;(document.querySelector('[data-test="transcribe-start"]') as HTMLButtonElement).click()
    await flushPromises()

    expect(api.v1ProjectsDocumentsTranscribe).toHaveBeenCalledWith(managed().id, 's')
    expect(wrapper.get('[data-test="document-transcribing"]').text()).toBe(
      'Transcribing: 12 of 13 pages',
    )
    expect(wrapper.find('[data-test="document-transcribe"]').exists()).toBe(false)
    wrapper.unmount()
  })
})

describe('P2-06 C-S6: a cover from a PDF page', () => {
  it("lists the project's readable PDFs, shows a PDF's pages, and sets the chosen page as the cover", async () => {
    vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
      listed([
        doc({ id: 'p1', name: 'deck.pdf', reading: 'text' }),
        doc({ id: 'p2', name: 'locked.pdf', reading: 'protected' }),
        doc({ id: 'w1', name: 'notes.docx', kind: 'word' }),
      ]),
    )
    vi.mocked(api.v1ProjectsDocumentsPages).mockResolvedValue(
      reply(200, {
        data: {
          status: 'ready',
          pages: [
            { page: 1, url: 'https://s3.test/page-1.jpg' },
            { page: 2, url: 'https://s3.test/page-2.jpg' },
          ],
        },
      }),
    )
    vi.mocked(api.v1ProjectsCoverFromPage).mockResolvedValue(
      reply(202, { data: { status: 'rendering' } }),
    )
    const wrapper = mountUi(CoverFromPdf, { props: { projectId: 'p0' } })
    await flushPromises()

    const select = wrapper.get('[data-test="cover-pdf-select"]').element as HTMLSelectElement
    expect(Array.from(select.options).map((o) => o.text)).toEqual([
      'Choose a PDF of this project',
      'deck.pdf',
    ])
    select.value = 'p1'
    select.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(
      wrapper.findAll('[data-test="cover-pdf-pages"] img').map((i) => i.attributes('alt')),
    ).toEqual(['Page 1', 'Page 2'])
    await expectNoA11yViolations(wrapper.element)

    await wrapper.get('[data-test="cover-pdf-page-2"]').trigger('click')
    await flushPromises()
    expect(api.v1ProjectsCoverFromPage).toHaveBeenCalledWith('p0', { documentId: 'p1', page: 2 })
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })
})
