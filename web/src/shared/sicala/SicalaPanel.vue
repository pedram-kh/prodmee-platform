<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui'
import {
  Check,
  ExternalLink,
  FileText,
  History,
  Paperclip,
  Pencil,
  Plus,
  Trash2,
  X,
  TriangleAlert,
} from '@lucide/vue'

import type { ToolRunResource, TranscriptItemResource } from '@/api/generated/prodmee'
import { PmButton, PmIcon, PmNotice } from '@/shared/design-system'
import { useConfirm } from '@/shared/design-system/confirm'
import { relativeTime } from '@/shared/time'
import ProposalCard from './ProposalCard.vue'
import SicalaOrb from './SicalaOrb.vue'
import { useIsPhone } from '@/shared/layout/useIsPhone'
import { useSicalaStore } from './sicalaStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { formatReply } from './formatReply'
import { documentCut, documentReason } from './documentReason'
import { usd } from './usd'

/*
 * The Sícala panel (P1-06, D12, C7; the prototype's #asstPanel, 1314-1331): header with the orb,
 * the conversation, and the input (Enter sends, Shift+Enter is a new line). Replies stream in;
 * read tools show as short status lines and a proposed change as a card with Confirm and Reject.
 * ☰ lists past conversations: open, rename, delete, or start a new one. A right-hand sheet on
 * desktop, full screen on phones; drawn unscoped above the page (the P1-03 F5 lesson).
 */
const { t, locale } = useI18n()
const route = useRoute()
const sicala = useSicalaStore()
const router = useRouter()
const company = useCompanyStore()

// P2-06 C-S7 (DC-9): open a page Sícala offered (a route of a fixed list; never a URL). CH-001
// part 5: a project's section is a tab of the project page, so the page opens on that tab
// (`?tab=`; the API's section names, `shortlist` is the Talent tab) and the tab takes the focus
// (C3). On a phone the panel closes so the page shows.
const SECTION_TAB: Record<string, string> = {
  budget: 'budget',
  shortlist: 'talent',
  prepro: 'prepro',
  production: 'production',
  post: 'post',
  delivery: 'delivery',
  distribution: 'distribution',
  documents: 'documents',
  // CH-007 F6: no Greenlight tab; Sícala offers the page `greenlight-pipeline` instead.
}
/** The element once it is on the page (the project loads first), or null after a few seconds. */
async function appears(selector: string, ms = 5000): Promise<HTMLElement | null> {
  const end = Date.now() + ms
  for (;;) {
    const el = document.querySelector<HTMLElement>(selector)
    if (el || Date.now() > end) return el
    await new Promise((resolve) => setTimeout(resolve, 50))
  }
}
const PREFILL_KEYS = ['counter', 'note', 'termLabel', 'termValue']
async function openPage(link: { route: string; params: Record<string, string>; label: string }) {
  const { section, ...rest } = link.params
  const tab = section ? SECTION_TAB[section] : undefined
  // P4 run 3: an offer opened with the counter form filled carries its fields in the query (the
  // writer reviews and sends it); every other parameter is the route's own.
  const query: Record<string, string> = tab ? { tab } : {}
  const params: Record<string, string> = {}
  for (const [key, value] of Object.entries(rest)) {
    if (PREFILL_KEYS.includes(key)) query[key] = value
    else params[key] = value
  }
  await router.push({ name: link.route, params, query })
  if (isPhone.value) sicala.open = false
  if (tab) (await appears(`[data-test="tab-${tab}"]`))?.focus()
}

// P2-06 C-S5: the paperclip (company conversations). The types a project document takes, no video.
const CHAT_FILE_TYPES = [
  'application/pdf',
  'image/jpeg',
  'image/png',
  'image/webp',
  'text/csv',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
].join(',')
const filePicker = ref<HTMLInputElement | null>(null)
async function onFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file) await sicala.dropFile(file)
}
const confirm = useConfirm()
const isPhone = useIsPhone()
const draft = ref('')

/*
 * Over the page (CH-007 F9, replacing P1-07 P13 = B; C4 stands): on desktop the panel is not modal
 * and floats over the page with the overlay shadow; the page keeps its full width and stays usable
 * (no focus trap, nothing hidden from assistive technology). Clicking the page does not close it; Escape and ✕ do. Opening
 * moves focus to the message field; closing returns it to the orb. On phones it fills the screen
 * and is modal.
 */
function keepOpen(event: Event): void {
  // W3: on a phone the toast stack sits over the open panel; a tap on a toast (or its ✕) is not
  // a tap outside the panel.
  const target = (event as CustomEvent<{ originalEvent?: Event }>).detail?.originalEvent?.target
  const onToast = target instanceof Element && target.closest('.pm-toaster') !== null
  if (!isPhone.value || onToast) event.preventDefault()
}
function focusInput(event: Event): void {
  event.preventDefault()
  void nextTick(() => document.querySelector<HTMLElement>('[data-test="sicala-input"]')?.focus())
}
function focusLauncher(event: Event): void {
  event.preventDefault()
  document.querySelector<HTMLElement>('[data-test="sicala-launcher"]')?.focus()
}
const list = ref<HTMLElement | null>(null)

/*
 * P2-03 walk fix W3: on a phone the panel fills the screen and its composer sits at the bottom,
 * where the toast stack is. While the panel is open there, the stack is raised above the composer
 * (`--pm-toaster-bottom`, read by PmToaster), following the composer's height as it grows.
 */
const composer = ref<HTMLElement | null>(null)
let composerWatch: ResizeObserver | null = null
function raiseToasts(): void {
  const height = composer.value?.getBoundingClientRect().height ?? 0
  document.documentElement.style.setProperty(
    '--pm-toaster-bottom',
    `calc(${Math.ceil(height)}px + var(--sp-4))`,
  )
}
function lowerToasts(): void {
  composerWatch?.disconnect()
  composerWatch = null
  document.documentElement.style.removeProperty('--pm-toaster-bottom')
}
watch(
  () => [sicala.open, isPhone.value, composer.value] as const,
  ([open, phone, element]) => {
    lowerToasts()
    if (!open || !phone || !element) return
    raiseToasts()
    if (typeof ResizeObserver !== 'undefined') {
      composerWatch = new ResizeObserver(raiseToasts)
      composerWatch.observe(element)
    }
  },
  { flush: 'post' },
)
onBeforeUnmount(lowerToasts)
const renaming = ref<string | null>(null)
const renameText = ref('')

// P4 walk fixes Z5 (Pedram 2026-12-08): the writer's Sícala (the Content door) suggests the writer's
// own questions and says what it is for; never the company's (the team, inviting someone).
const inContent = computed(() => sicala.door === 'content')
const examples = computed(() =>
  inContent.value
    ? [
        t('sicala.empty.examples.offers'),
        t('sicala.empty.examples.published'),
        t('sicala.empty.examples.logline'),
      ]
    : [
        t('sicala.empty.examples.team'),
        t('sicala.empty.examples.invite'),
        t('sicala.empty.examples.headline'),
      ],
)
const shown = computed<TranscriptItemResource[]>(() =>
  sicala.live ? [...sicala.items, sicala.live] : sicala.items,
)
const pending = computed(() => sicala.streaming && (!sicala.live || sicala.live.text === ''))
const resetDate = computed(() =>
  sicala.status
    ? new Date(`${sicala.status.resetsOn}T00:00:00Z`).toLocaleDateString(locale.value)
    : '',
)

watch(
  () => sicala.open,
  (open) => {
    if (open) {
      void sicala.loadStatus()
      void sicala.loadConversations()
    }
  },
)
watch(
  () => [shown.value.length, sicala.live?.text],
  async () => {
    await nextTick()
    if (list.value) list.value.scrollTop = list.value.scrollHeight
  },
)

async function submit(text?: string): Promise<void> {
  const message = (text ?? draft.value).trim()
  if (!message || sicala.streaming) return
  draft.value = ''
  const projectId = typeof route.params.projectId === 'string' ? route.params.projectId : null
  await sicala.send(message, typeof route.name === 'string' ? route.name : null, projectId)
}

function onKey(e: KeyboardEvent): void {
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    void submit()
  }
}

function runLine(run: ToolRunResource): string {
  return `${t(`sicala.tools.${run.tool}`)} · ${t(`sicala.runStatus.${run.status}`)}`
}

function startRename(id: string, current: string | null): void {
  renaming.value = id
  renameText.value = current ?? ''
}

async function saveRename(id: string): Promise<void> {
  const title = renameText.value.trim()
  renaming.value = null
  if (title) await sicala.rename(id, title)
}

async function remove(id: string): Promise<void> {
  const ok = await confirm({
    title: t('sicala.conversations.deleteConfirm'),
    message: t('sicala.conversations.deleteBody'),
    confirmLabel: t('sicala.conversations.delete'),
    danger: true,
  })
  if (ok) await sicala.remove(id)
}
</script>

<template>
  <DialogRoot v-model:open="sicala.open" :modal="isPhone">
    <DialogPortal>
      <DialogContent
        class="sicala-panel"
        data-test="sicala-panel"
        @interact-outside="keepOpen"
        @open-auto-focus="focusInput"
        @close-auto-focus="focusLauncher"
      >
        <header class="sicala-panel__head">
          <SicalaOrb size="sm" :state="sicala.orb" />
          <div class="sicala-panel__titles">
            <DialogTitle class="sicala-panel__title">{{ t('sicala.title') }}</DialogTitle>
            <DialogDescription class="sicala-panel__subtitle" data-test="sicala-subtitle">{{
              t(inContent ? 'sicala.subtitleContent' : 'sicala.subtitle')
            }}</DialogDescription>
          </div>
          <button
            type="button"
            class="sicala-panel__icon"
            :aria-label="t('sicala.history')"
            :aria-pressed="sicala.view === 'list'"
            data-test="sicala-history"
            @click="sicala.view = sicala.view === 'list' ? 'chat' : 'list'"
          >
            <PmIcon :icon="History" />
          </button>
          <button
            type="button"
            class="sicala-panel__icon"
            :aria-label="t('sicala.newChat')"
            data-test="sicala-new"
            @click="sicala.newConversation()"
          >
            <PmIcon :icon="Plus" />
          </button>
          <DialogClose
            class="sicala-panel__icon"
            :aria-label="t('sicala.close')"
            data-test="sicala-close"
          >
            <PmIcon :icon="X" />
          </DialogClose>
        </header>

        <!-- Past conversations (C7). -->
        <div
          v-if="sicala.view === 'list'"
          class="sicala-panel__body"
          data-test="sicala-conversations"
        >
          <h2 class="sicala-panel__section">{{ t('sicala.conversations.title') }}</h2>
          <p v-if="sicala.conversations.length === 0" class="sicala-panel__muted">
            {{ t('sicala.conversations.empty') }}
          </p>
          <ul v-else class="sicala-conversations">
            <li
              v-for="c in sicala.conversations"
              :key="c.id"
              class="sicala-conversations__row"
              :data-test="`sicala-conversation-${c.id}`"
            >
              <form
                v-if="renaming === c.id"
                class="sicala-conversations__rename"
                @submit.prevent="saveRename(c.id)"
              >
                <input
                  v-model="renameText"
                  class="sicala-conversations__input"
                  maxlength="120"
                  :aria-label="t('sicala.conversations.renameLabel')"
                  data-test="sicala-rename-input"
                />
                <button
                  type="submit"
                  class="sicala-panel__icon"
                  :aria-label="t('sicala.conversations.save')"
                  data-test="sicala-rename-save"
                >
                  <PmIcon :icon="Check" />
                </button>
              </form>
              <template v-else>
                <button
                  type="button"
                  class="sicala-conversations__open"
                  data-test="sicala-conversation-open"
                  @click="sicala.openConversation(c.id)"
                >
                  <span class="sicala-conversations__title">{{
                    c.title ?? t('sicala.conversations.untitled')
                  }}</span>
                  <span class="sicala-conversations__time">{{
                    relativeTime(c.lastMessageAt ?? c.createdAt, locale)
                  }}</span>
                </button>
                <button
                  type="button"
                  class="sicala-panel__icon"
                  :aria-label="t('sicala.conversations.rename')"
                  data-test="sicala-rename"
                  @click="startRename(c.id, c.title)"
                >
                  <PmIcon :icon="Pencil" />
                </button>
                <button
                  type="button"
                  class="sicala-panel__icon"
                  :aria-label="t('sicala.conversations.delete')"
                  data-test="sicala-delete"
                  @click="remove(c.id)"
                >
                  <PmIcon :icon="Trash2" />
                </button>
              </template>
            </li>
          </ul>
        </div>

        <!-- The conversation. -->
        <div
          v-else
          ref="list"
          class="sicala-panel__body"
          data-test="sicala-messages"
          aria-live="polite"
        >
          <PmNotice
            v-if="sicala.status && !sicala.status.configured"
            tone="info"
            data-test="sicala-not-configured"
          >
            {{ t('sicala.notConfigured') }}
          </PmNotice>
          <PmNotice v-else-if="sicala.status?.reached" tone="warn" data-test="sicala-cap-reached">
            {{ t('sicala.capReached', { date: resetDate }) }}
          </PmNotice>
          <PmNotice v-else-if="sicala.status?.warning" tone="warn" data-test="sicala-cap-warning">
            {{ t('sicala.capWarning', { percent: sicala.status.percent }) }}
          </PmNotice>

          <div v-if="shown.length === 0 && !sicala.streaming" class="sicala-empty">
            <SicalaOrb size="fab" />
            <p class="sicala-empty__title">{{ t('sicala.empty.title') }}</p>
            <button
              v-for="(example, i) in examples"
              :key="i"
              type="button"
              class="sicala-empty__example"
              :data-test="`sicala-example-${i}`"
              @click="submit(example)"
            >
              {{ example }}
            </button>
          </div>

          <template v-for="item in shown" :key="item.id">
            <div
              v-if="item.role === 'user'"
              class="sicala-bubble sicala-bubble--user"
              data-test="sicala-user"
            >
              <span
                v-if="item.documents?.length"
                class="sicala-docs sicala-docs--sent"
                data-test="sicala-user-documents"
              >
                <span v-for="d in item.documents" :key="d.id" class="sicala-doc">
                  <PmIcon :icon="FileText" />{{ d.name || t('sicala.documents.unnamed') }}
                </span>
              </span>
              {{ item.text }}
            </div>
            <div v-else class="sicala-reply" data-test="sicala-reply">
              <template v-for="r in item.toolRuns" :key="r.id">
                <p
                  v-if="
                    r.risk === 'read' ||
                    (r.status === 'failed' && Object.keys(r.summary).length === 0)
                  "
                  class="sicala-reply__status"
                  :data-test="`sicala-status-${r.tool}`"
                >
                  <PmIcon :icon="r.status === 'failed' ? TriangleAlert : Check" />
                  {{ runLine(r) }}
                </p>
              </template>
              <!-- W4: formatReply escapes the model's text first, then adds only attribute-free
                   tags (p, br, strong, em, code, pre, ul, ol, li); see formatReply.ts. -->
              <!-- eslint-disable vue/no-v-html -->
              <div
                v-if="item.text"
                class="sicala-bubble sicala-bubble--bot sicala-bubble--formatted"
                data-test="sicala-reply-text"
                v-html="formatReply(item.text)"
              />
              <!-- eslint-enable vue/no-v-html -->
              <template v-for="r in item.toolRuns" :key="`card-${r.id}`">
                <!-- P2-06 (DC-9): a page Sícala offers; nothing opens until it is pressed. -->
                <PmButton
                  v-if="r.link"
                  size="sm"
                  :icon="ExternalLink"
                  class="sicala-panel__open"
                  :data-test="`sicala-open-${r.link.route}`"
                  @click="openPage(r.link)"
                  >{{ t('sicala.openPage', { label: r.link.label }) }}</PmButton
                >
                <ProposalCard
                  v-if="r.risk === 'write' && Object.keys(r.summary).length > 0"
                  :run="r"
                  :busy="sicala.streaming"
                  @confirm="sicala.decide(r.id, true)"
                  @reject="sicala.decide(r.id, false)"
                />
              </template>
            </div>
          </template>

          <div
            v-if="pending"
            class="sicala-bubble sicala-bubble--bot sicala-bubble--pending"
            data-test="sicala-pending"
            :aria-label="t('sicala.thinking')"
          >
            <span /><span /><span />
          </div>
          <PmNotice v-if="sicala.error" tone="error" data-test="sicala-error">
            {{ t(`sicala.errors.${sicala.error}`) }}
          </PmNotice>
          <PmNotice v-if="sicala.notSent.length" tone="warn" data-test="sicala-not-sent">
            {{
              t('sicala.documents.notSent', {
                list: sicala.notSent
                  .map((d) => `${d.name} (${documentReason(t, locale, d)})`)
                  .join(', '),
              })
            }}
          </PmNotice>
          <PmNotice v-if="sicala.cut.length" tone="info" data-test="sicala-cut">
            {{
              t('sicala.documents.cut', {
                list: sicala.cut.map((d) => documentCut(t, locale, d)).join(', '),
              })
            }}
          </PmNotice>
        </div>

        <ul
          v-if="sicala.view === 'chat' && sicala.attached.length"
          class="sicala-docs sicala-panel__attached"
          :aria-label="t('sicala.documents.attached')"
          data-test="sicala-attached"
        >
          <li v-for="d in sicala.attached" :key="d.id" class="sicala-doc">
            <PmIcon :icon="FileText" />
            <span class="sicala-doc__name">{{ d.name }}</span>
            <button
              type="button"
              class="sicala-doc__remove"
              :aria-label="t('sicala.documents.detach', { name: d.name })"
              :data-test="`sicala-detach-${d.id}`"
              @click="sicala.detach(d.id)"
            >
              <PmIcon :icon="X" />
            </button>
          </li>
        </ul>
        <!-- P2-06 C-S5 (D-C3): files dropped into this conversation, private to the person. -->
        <div
          v-if="sicala.view === 'chat' && sicala.chatFiles.length"
          class="sicala-panel__attached"
          data-test="sicala-files"
        >
          <ul class="sicala-docs" :aria-label="t('sicala.files.title')">
            <li
              v-for="f in sicala.chatFiles"
              :key="f.id"
              class="sicala-doc"
              :data-test="`sicala-file-${f.status}`"
            >
              <PmIcon :icon="Paperclip" />
              <span class="sicala-doc__name">{{ f.name }}</span>
              <span v-if="f.status !== 'ready'" class="sicala-doc__state">{{
                t(`sicala.files.${f.status}`)
              }}</span>
              <button
                type="button"
                class="sicala-doc__remove"
                :aria-label="t('sicala.files.remove', { name: f.name })"
                @click="sicala.removeFile(f.id)"
              >
                <PmIcon :icon="X" />
              </button>
            </li>
          </ul>
          <p class="sicala-files__hint">{{ t('sicala.files.private') }}</p>
        </div>
        <PmNotice
          v-if="sicala.view === 'chat' && sicala.attached.length && sicala.costNote"
          class="sicala-panel__notice"
          data-test="sicala-cost-note"
          >{{
            'percent' in sicala.costNote
              ? t('sicala.cost.percentNote', { percent: sicala.costNote.percent })
              : t('sicala.cost.note', {
                  first: usd(sicala.costNote.first, locale),
                  cached: usd(sicala.costNote.cached, locale),
                })
          }}</PmNotice
        >

        <form
          v-if="sicala.view === 'chat'"
          ref="composer"
          class="sicala-panel__input"
          @submit.prevent="submit()"
        >
          <textarea
            v-model="draft"
            class="sicala-panel__textarea"
            rows="1"
            maxlength="8000"
            :placeholder="t('sicala.input')"
            :aria-label="t('sicala.input')"
            data-test="sicala-input"
            @keydown="onKey"
          />
          <template v-if="company.activeId && sicala.door === 'slate'">
            <input
              ref="filePicker"
              type="file"
              class="visually-hidden"
              :accept="CHAT_FILE_TYPES"
              tabindex="-1"
              aria-hidden="true"
              data-test="sicala-file-input"
              @change="onFile"
            />
            <PmButton
              variant="ghost"
              :icon="Paperclip"
              icon-only
              :label="t('sicala.files.attach')"
              :disabled="sicala.streaming"
              data-test="sicala-attach"
              @click="filePicker?.click()"
            />
          </template>
          <PmButton
            type="submit"
            variant="primary"
            :disabled="sicala.streaming || draft.trim() === ''"
            data-test="sicala-send"
          >
            {{ t('sicala.send') }}
          </PmButton>
        </form>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style>
/* P2-06 C-S7: a page Sícala offers to open. */
.sicala-panel__open {
  justify-self: start;
  margin-top: var(--sp-2);
}
/* P2-06 C-S5: a chat file's state and the privacy line under the chips. */
.sicala-doc__state {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.sicala-files__hint {
  margin: var(--sp-2) 0 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
/* P2-03: attached documents (chips above the input, and on the person's sent message). */
.sicala-docs {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.sicala-panel__attached {
  padding: var(--sp-3) var(--sp-5) 0;
}
.sicala-docs--sent {
  margin-bottom: var(--sp-2);
}
.sicala-doc {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-1);
  max-width: 100%;
  padding: var(--sp-1) var(--sp-2);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card2);
  color: var(--text2);
  font-size: var(--fs-xs);
}
.sicala-doc__name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.sicala-doc__remove {
  display: inline-flex;
  padding: 0;
  border: 0;
  background: none;
  color: var(--text3);
  cursor: pointer;
}
.sicala-panel {
  position: fixed;
  top: 0;
  right: 0;
  bottom: 0;
  z-index: var(--z-dialog);
  display: flex;
  flex-direction: column;
  width: min(var(--sicala-panel-w), 100vw);
  /* CH-001 part 4: the new surfaces and borders; the overlay shadow. */
  border-left: var(--hairline) solid var(--border);
  background: var(--surface);
  box-shadow: var(--shadow-dialog);
}
.sicala-panel:focus {
  outline: none;
}
.sicala-panel__head {
  display: flex;
  align-items: center;
  gap: var(--sp-3);
  padding: var(--sp-4) var(--sp-5);
  border-bottom: var(--bw) solid var(--border);
}
.sicala-panel__titles {
  flex: 1;
  min-width: 0;
}
.sicala-panel__title {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-md);
  font-weight: var(--fw-bold);
}
.sicala-panel__subtitle {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  letter-spacing: var(--ls-label);
}
.sicala-panel__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: var(--control-h-sm);
  height: var(--control-h-sm);
  flex: none;
  padding: 0;
  border: 0;
  border-radius: var(--r-sm);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.sicala-panel__icon:hover,
.sicala-panel__icon[aria-pressed='true'] {
  background: var(--card);
  color: var(--text);
}
.sicala-panel__icon:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.sicala-panel__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: var(--sp-4);
  overflow-y: auto;
  padding: var(--sp-5);
}
/* CH-001 final polish 9: the H4 title (15/20, 600, text-primary), no longer red capitals. */
.sicala-panel__section {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.sicala-panel__muted {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.sicala-panel__input {
  display: flex;
  align-items: flex-end;
  gap: var(--sp-3);
  padding: var(--sp-4) var(--sp-5);
  border-top: var(--bw) solid var(--border);
}
.sicala-panel__textarea {
  flex: 1;
  min-height: var(--control-h);
  max-height: var(--sicala-input-max-h);
  padding: var(--sp-3) var(--sp-4);
  resize: vertical;
  border: var(--bw) solid var(--border2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--text);
  font: inherit;
  font-size: var(--fs-input);
}
.sicala-panel__textarea:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.sicala-empty {
  display: grid;
  justify-items: center;
  gap: var(--sp-3);
  margin: auto 0;
  text-align: center;
}
.sicala-empty__title {
  margin: 0;
  color: var(--text);
  font-weight: var(--fw-semibold);
}
.sicala-empty__example {
  padding: var(--sp-2) var(--sp-4);
  border: var(--bw) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card);
  color: var(--text2);
  font: inherit;
  font-size: var(--fs-sm);
  cursor: pointer;
}
.sicala-empty__example:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.sicala-bubble {
  max-width: var(--sicala-bubble-max);
  padding: var(--sp-3) var(--sp-4);
  border-radius: var(--r-md);
  font-size: var(--fs-sm);
  line-height: var(--lh-body);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.sicala-bubble--user {
  align-self: flex-end;
  background: var(--red);
  color: var(--on-red);
}
.sicala-bubble--bot {
  align-self: flex-start;
  border: var(--bw) solid var(--border);
  background: var(--card);
  color: var(--text);
}
.sicala-bubble--formatted {
  white-space: normal;
}
.sicala-bubble--formatted :deep(p),
.sicala-bubble--formatted :deep(ul),
.sicala-bubble--formatted :deep(ol),
.sicala-bubble--formatted :deep(pre) {
  margin: 0 0 var(--sp-2);
}
.sicala-bubble--formatted :deep(:last-child) {
  margin-bottom: 0;
}
.sicala-bubble--formatted :deep(ul),
.sicala-bubble--formatted :deep(ol) {
  padding-left: var(--sp-5);
}
.sicala-bubble--formatted :deep(code) {
  padding: 0 var(--sp-1);
  border-radius: var(--r-sm);
  background: var(--card2);
  font-family: var(--font-mono);
  font-size: var(--fs-xs);
}
.sicala-bubble--formatted :deep(pre) {
  padding: var(--sp-3);
  overflow-x: auto;
  border-radius: var(--r-sm);
  background: var(--card2);
  white-space: pre;
}
.sicala-bubble--formatted :deep(pre code) {
  padding: 0;
  background: none;
}
.sicala-bubble--pending {
  display: inline-flex;
  gap: var(--sp-1);
}
.sicala-bubble--pending span {
  width: var(--sp-2);
  height: var(--sp-2);
  border-radius: var(--r-round);
  background: var(--text3);
}
.sicala-reply {
  display: grid;
  gap: var(--sp-2);
}
.sicala-reply__status {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-xs);
}
.sicala-conversations {
  display: grid;
  gap: var(--sp-1);
  margin: 0;
  padding: 0;
  list-style: none;
}
.sicala-conversations__row {
  display: flex;
  align-items: center;
  gap: var(--sp-1);
}
.sicala-conversations__open {
  display: grid;
  flex: 1;
  min-width: 0;
  padding: var(--sp-3);
  border: 0;
  border-radius: var(--r-sm);
  background: transparent;
  color: var(--text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.sicala-conversations__open:hover {
  background: var(--card);
}
.sicala-conversations__open:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.sicala-conversations__title {
  overflow: hidden;
  font-size: var(--fs-sm);
  text-overflow: ellipsis;
  white-space: nowrap;
}
.sicala-conversations__time {
  color: var(--text3);
  font-size: var(--fs-xs);
}
.sicala-conversations__rename {
  display: flex;
  flex: 1;
  gap: var(--sp-2);
}
.sicala-conversations__input {
  flex: 1;
  padding: var(--sp-2) var(--sp-3);
  border: var(--bw) solid var(--border2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--text);
  font: inherit;
  font-size: var(--fs-input);
}
@media (max-width: 760px) {
  .sicala-panel {
    left: 0;
    width: 100vw;
    border-left: 0;
  }
}
</style>
