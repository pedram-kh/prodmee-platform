import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'

import {
  v1CompanySicalaConversationsDestroy,
  v1CompanySicalaConversationsIndex,
  v1CompanySicalaConversationsShow,
  v1CompanySicalaConversationsStore,
  v1CompanySicalaConversationsUpdate,
  v1CompanySicalaDocumentsEstimate,
  v1CompanySicalaFilesConfirm,
  v1CompanySicalaFilesState,
  v1CompanySicalaFilesUpload,
  v1CompanySicalaStatus,
  v1MeContentSicalaConversationsDestroy,
  v1MeContentSicalaConversationsIndex,
  v1MeContentSicalaConversationsShow,
  v1MeContentSicalaConversationsStore,
  v1MeContentSicalaConversationsUpdate,
  v1MeContentSicalaStatus,
  v1MeSicalaConversationsDestroy,
  v1MeSicalaConversationsIndex,
  v1MeSicalaConversationsShow,
  v1MeSicalaConversationsStore,
  v1MeSicalaConversationsUpdate,
  v1MeSicalaStatus,
  type ConversationResource,
  type ToolRunResource,
  type TranscriptItemResource,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { streamSicala, type SicalaEvent } from '@/api/sicalaStream'
import { useCompanyStore } from '@/shared/company/companyStore'
import { uploadToStorage } from '@/api/storage'

/*
 * Sícala (P1-06, D8, D12, C7). Company conversations when a company is chosen, personal ones
 * otherwise. While a reply streams, a live item grows; when the stream ends (or drops) the
 * conversation is read back from the server, so what is shown is what was stored.
 */

export interface SicalaStatus {
  enabled: boolean
  configured: boolean
  keySource: string | null
  model: string
  capMicros: number
  spentMicros: number
  percent: number
  warning: boolean
  reached: boolean
  resetsOn: string
}

export type OrbState = 'idle' | 'thinking' | 'responding'

/** A project document attached to the next message (P2-03 D11): sent as an id, read on the server. */
export interface AttachedDocument {
  id: string
  name: string
  projectId: string
}

/** A document of the latest message the server did not send to Sícala, and why (C1; X5: a PDF's pages). */
export interface NotSentDocument {
  documentId: string
  name: string
  reason: string
  pages?: string
  limit?: string
}

/** A text document of the latest message sent in part: its first `sent` of `total` characters (X4). */
export interface CutDocument {
  documentId: string
  name: string
  sent: string
  total: string
}

/** At most five documents a message (P12 = A). */
export const MAX_ATTACHED = 5

export const useSicalaStore = defineStore('sicala', () => {
  const company = useCompanyStore()
  const open = ref(false)
  const view = ref<'chat' | 'list'>('chat')
  const status = ref<SicalaStatus | null>(null)
  const conversations = ref<ConversationResource[]>([])
  const conversationId = ref<string | null>(null)
  const items = ref<TranscriptItemResource[]>([])
  const live = ref<TranscriptItemResource | null>(null)
  const streaming = ref(false)
  const orb = ref<OrbState>('idle')
  const error = ref<string | null>(null)
  /** A reply finished while the panel was closed (the prototype's notif state). */
  const unseen = ref(false)
  /** P2-03: the documents attached to the next message, and those of the last one not sent. */
  const attached = ref<AttachedDocument[]>([])
  const notSent = ref<NotSentDocument[]>([])
  const cut = ref<CutDocument[]>([])

  const companyId = computed(() => company.activeId)
  /*
   * P4 run 3 (P12, Q6): the Content door has its own Sícala, the writer's (`/me/content/sicala`, no
   * company, its own conversations). The shell says which door is in front (setDoor).
   */
  const door = ref<'slate' | 'content'>('slate')
  type Where = 'company' | 'me' | 'content'
  const where = computed<Where>(() =>
    door.value === 'content' ? 'content' : companyId.value ? 'company' : 'me',
  )
  /** The scope an answer was asked for: kept only if it is still the chosen one. */
  const scopeKey = computed(() => `${where.value}:${companyId.value ?? ''}`)
  /** The call for the chosen scope; each scope's responses keep their own types. */
  function pick<A, B, C>(calls: { company: () => A; me: () => B; content: () => C }): A | B | C {
    const chosen = where.value
    return chosen === 'company' ? calls.company() : chosen === 'me' ? calls.me() : calls.content()
  }
  const base = computed(() =>
    pick({
      company: () => '/api/v1/company/sicala',
      me: () => '/api/v1/me/sicala',
      content: () => '/api/v1/me/content/sicala',
    }),
  )

  /** The shell's door changed: the other door's Sícala, with its own status and conversations. */
  function setDoor(next: 'slate' | 'content'): void {
    if (door.value === next) return
    door.value = next
    reset()
    void loadStatus()
  }
  const title = computed(
    () => conversations.value.find((c) => c.id === conversationId.value)?.title ?? null,
  )
  const available = computed(() => status.value?.enabled === true)

  /*
   * The answer is kept only if it is for the scope still chosen (P1-07 walk F2). After a sign-in
   * the personal status (always on) is asked before the company is chosen; arriving after the
   * company's answer, it showed Sícala in a company where it is off.
   */
  async function loadStatus(): Promise<void> {
    const asked = scopeKey.value
    const response = await pick({
      company: () => v1CompanySicalaStatus(),
      me: () => v1MeSicalaStatus(),
      content: () => v1MeContentSicalaStatus(),
    })
    if (scopeKey.value !== asked) return
    status.value = response.status === 200 ? (response.data.data as SicalaStatus) : null
  }

  async function loadConversations(): Promise<void> {
    const asked = scopeKey.value
    const response = await pick({
      company: () => v1CompanySicalaConversationsIndex(),
      me: () => v1MeSicalaConversationsIndex(),
      content: () => v1MeContentSicalaConversationsIndex(),
    })
    if (scopeKey.value !== asked) return // as loadStatus
    if (response.status === 200) conversations.value = response.data.data
  }

  async function openConversation(id: string): Promise<void> {
    const asked = scopeKey.value
    const response = await pick({
      company: () => v1CompanySicalaConversationsShow(id),
      me: () => v1MeSicalaConversationsShow(id),
      content: () => v1MeContentSicalaConversationsShow(id),
    })
    if (scopeKey.value !== asked) return // as loadStatus
    if (response.status === 200) {
      conversationId.value = id
      items.value = response.data.data.items
      view.value = 'chat'
    }
  }

  function newConversation(): void {
    conversationId.value = null
    chatFiles.value = []
    items.value = []
    live.value = null
    error.value = null
    view.value = 'chat'
  }

  async function rename(id: string, newTitle: string): Promise<void> {
    const response = await pick({
      company: () => v1CompanySicalaConversationsUpdate(id, { title: newTitle }),
      me: () => v1MeSicalaConversationsUpdate(id, { title: newTitle }),
      content: () => v1MeContentSicalaConversationsUpdate(id, { title: newTitle }),
    })
    if (response.status === 200) await loadConversations()
  }

  async function remove(id: string): Promise<void> {
    const response = await pick({
      company: () => v1CompanySicalaConversationsDestroy(id),
      me: () => v1MeSicalaConversationsDestroy(id),
      content: () => v1MeContentSicalaConversationsDestroy(id),
    })
    if (response.status === 204) {
      if (conversationId.value === id) newConversation()
      await loadConversations()
    }
  }

  async function ensureConversation(): Promise<string | null> {
    if (conversationId.value) return conversationId.value
    const response = await pick({
      company: () => v1CompanySicalaConversationsStore(),
      me: () => v1MeSicalaConversationsStore(),
      content: () => v1MeContentSicalaConversationsStore(),
    })
    if (response.status !== 201) return null
    conversationId.value = response.data.data.id
    return conversationId.value
  }

  function liveRuns(): ToolRunResource[] {
    if (!live.value) live.value = emptyLive()
    return live.value.toolRuns
  }

  function onEvent(e: SicalaEvent): void {
    const d = e.data
    switch (e.event) {
      case 'text.delta':
        if (!live.value) live.value = emptyLive()
        live.value.text += typeof d.text === 'string' ? d.text : ''
        orb.value = 'responding'
        break
      case 'tool.status':
        liveRuns().push(run(d, 'read', (d.status as string) ?? 'executed'))
        break
      case 'tool.proposal':
        liveRuns().push({
          ...run(d, 'write', 'proposed'),
          summary: (d.summary as Record<string, string>) ?? {},
        })
        break
      case 'conversation.title':
        void loadConversations()
        break
      case 'error':
        error.value = typeof d.code === 'string' ? d.code : 'sicala_error'
        break
      case 'documents.not_sent':
        notSent.value = Array.isArray(d.documents) ? (d.documents as NotSentDocument[]) : []
        break
      case 'documents.cut':
        cut.value = Array.isArray(d.documents) ? (d.documents as CutDocument[]) : []
        break
    }
  }

  async function stream(url: string, body: Record<string, unknown>): Promise<void> {
    streaming.value = true
    orb.value = 'thinking'
    error.value = null
    notSent.value = []
    cut.value = []
    live.value = null
    try {
      const outcome = await streamSicala(url, body, onEvent)
      if (outcome.status !== 200) error.value = errorCode(outcome.body) ?? 'sicala_error'
    } catch {
      // A dropped connection: the server finished the turn and stored it; read it back below.
    } finally {
      streaming.value = false
      orb.value = 'idle'
      if (!open.value) unseen.value = true
      if (conversationId.value) await openConversation(conversationId.value)
      live.value = null
      void loadStatus()
    }
  }

  /** `projectId`: the project on screen (P2-01, D8); the server adds it only if it is visible. */
  async function send(
    text: string,
    screen: string | null,
    projectId: string | null = null,
  ): Promise<void> {
    const trimmed = text.trim()
    if (trimmed === '' || streaming.value) return
    const id = await ensureConversation()
    if (!id) {
      error.value = 'sicala_error'
      return
    }
    // P2-03: attached documents go with this message (their project, whatever is on screen).
    const documents = attached.value
    const project = documents[0]?.projectId ?? projectId
    attached.value = []
    // P2-06 C-S5: files dropped into this conversation, ready ones only.
    const files = chatFiles.value.filter((f) => f.status === 'ready')
    chatFiles.value = chatFiles.value.filter((f) => f.status !== 'ready')
    items.value = [
      ...items.value,
      {
        id: `local-${Date.now()}`,
        role: 'user',
        text: trimmed,
        createdAt: new Date().toISOString(),
        toolRuns: [],
        documents: [...documents, ...files].map((d) => ({ id: d.id, name: d.name })),
      },
    ]
    await stream(`${base.value}/conversations/${id}/messages`, {
      text: trimmed,
      screen,
      ...(project ? { projectId: project } : {}),
      ...(documents.length ? { documentIds: documents.map((d) => d.id) } : {}),
      ...(files.length ? { fileIds: files.map((f) => f.id) } : {}),
    })
    void loadConversations()
  }

  /*
   * P2-06 C-S5 (D-C3, QC1 = A, QC2 = B): files dropped into a company conversation (the paperclip).
   * Each goes up through the same checks as a project document, then waits until it is ready; it
   * is sent with the next message, private to the person until filed into a project.
   */
  interface ChatFile {
    id: string
    name: string
    status: 'uploading' | 'ready' | 'rejected'
  }
  const chatFiles = ref<ChatFile[]>([])
  const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

  async function dropFile(file: File): Promise<boolean> {
    if (where.value !== 'company') return false
    const id = await ensureConversation()
    if (!id) return false
    const ticket = await v1CompanySicalaFilesUpload(id, {
      contentType: file.type as never,
      sizeBytes: file.size,
      name: file.name,
    })
    if (ticket.status !== 201) return false
    const entry: ChatFile = { id: ticket.data.data.id, name: file.name, status: 'uploading' }
    chatFiles.value = [...chatFiles.value, entry]
    try {
      await uploadToStorage(ticket.data.data, file)
      const confirmed = await v1CompanySicalaFilesConfirm(id, entry.id)
      if (confirmed.status !== 202) throw new Error('confirm')
      for (let i = 0; i < 60; i++) {
        const state = await v1CompanySicalaFilesState(id, entry.id)
        const status = state.status === 200 ? state.data.data.status : 'rejected'
        if (status === 'ready' || status === 'rejected') {
          setFileStatus(entry.id, status)
          return status === 'ready'
        }
        await wait(1000)
      }
    } catch {
      // Refused or lost: shown as such; the person can try again.
    }
    setFileStatus(entry.id, 'rejected')
    return false
  }

  function setFileStatus(id: string, status: ChatFile['status']): void {
    chatFiles.value = chatFiles.value.map((f) => (f.id === id ? { ...f, status } : f))
  }

  function removeFile(id: string): void {
    chatFiles.value = chatFiles.value.filter((f) => f.id !== id)
  }

  async function decide(runId: string, confirm: boolean): Promise<void> {
    if (streaming.value) return
    await stream(`${base.value}/tool-runs/${runId}/${confirm ? 'confirm' : 'reject'}`, {})
  }

  function show(): void {
    open.value = true
    unseen.value = false
  }

  /**
   * "Discuss with Sícala" and "Ask Sícala" (P2-03 D11): documents of one project for the next
   * message, at most five; another project's documents replace them. Returns how many did not fit.
   */
  function attach(documents: AttachedDocument[]): number {
    const sameProject = attached.value.filter((d) => d.projectId === documents[0]?.projectId)
    const merged = [...sameProject]
    for (const d of documents) if (!merged.some((m) => m.id === d.id)) merged.push(d)
    attached.value = merged.slice(0, MAX_ATTACHED)
    view.value = 'chat'
    show()
    return Math.max(0, merged.length - MAX_ATTACHED)
  }

  function detach(id: string): void {
    attached.value = attached.value.filter((d) => d.id !== id)
  }

  /*
   * P2-06 C-S4 (QC10 = A, TD-061): before a large read (over 30 pages or 50,000 characters), what
   * reading the attached documents costs on this message and on each next one. Asked again when
   * the attached documents change; a stale answer is dropped.
   */
  // CH-007 F7: the amounts only when the company sees Sícala's costs; otherwise the share of this
  // month's allowance the first message will use (null with the company's own key: no note).
  const costNote = ref<{ first: number; cached: number } | { percent: number } | null>(null)
  let costAsked = 0
  watch(
    () => attached.value.map((d) => d.id).join(','),
    async () => {
      const asked = ++costAsked
      costNote.value = null
      const docs = attached.value
      if (where.value !== 'company' || docs.length === 0) return
      const response = await v1CompanySicalaDocumentsEstimate({
        projectId: docs[0]!.projectId,
        documentIds: docs.map((d) => d.id),
      })
      if (asked !== costAsked || response.status !== 200 || !response.data.data.large) return
      const { firstMicros, cachedMicros, percentOfAllowance } = response.data.data
      if (firstMicros !== undefined && cachedMicros !== undefined)
        costNote.value = { first: firstMicros, cached: cachedMicros }
      else if (typeof percentOfAllowance === 'number')
        costNote.value = { percent: percentOfAllowance }
    },
  )

  function reset(): void {
    newConversation()
    conversations.value = []
    status.value = null
  }

  return {
    open,
    view,
    status,
    available,
    conversations,
    conversationId,
    title,
    items,
    live,
    streaming,
    orb,
    error,
    unseen,
    attached,
    chatFiles,
    dropFile,
    removeFile,
    costNote,
    notSent,
    cut,
    attach,
    detach,
    loadStatus,
    loadConversations,
    openConversation,
    newConversation,
    rename,
    remove,
    send,
    decide,
    show,
    reset,
    door,
    setDoor,
  }
})

function emptyLive(): TranscriptItemResource {
  return {
    id: 'live',
    role: 'assistant',
    text: '',
    createdAt: new Date().toISOString(),
    toolRuns: [],
    documents: [],
  }
}

function run(d: Record<string, unknown>, risk: 'read' | 'write', status: string): ToolRunResource {
  return {
    id: typeof d.runId === 'string' ? d.runId : '',
    tool: typeof d.tool === 'string' ? d.tool : '',
    risk,
    status: status as ToolRunResource['status'],
    reason: null,
    error: null,
    summary: {},
    // P2-06 (DC-9): a page open_page offers, from the stream's tool.status.
    link: (d.link as ToolRunResource['link']) ?? null,
  }
}
