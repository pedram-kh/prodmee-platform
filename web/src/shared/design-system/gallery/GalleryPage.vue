<script setup lang="ts">
// Component gallery (P1-03, D8): development only, never in the production build (the route is
// registered only when import.meta.env.DEV; scripts/smoke-web.sh checks dist/). English only (P13).
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Archive, Bell, Inbox, Pencil, Plus, Share2, Trash2 } from '@lucide/vue'

import NavMenu from '@/shared/layout/NavMenu.vue'

import {
  PmAvatar,
  PmBadge,
  PmButton,
  PmCard,
  PmCheckbox,
  PmChipsInput,
  PmCombobox,
  PmImageUpload,
  PmPopover,
  PmSwitch,
  PmDialog,
  PmEmptyState,
  PmField,
  PmInput,
  PmMenu,
  PmNotice,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmSpinner,
  PmTable,
  PmTabs,
  PmTextarea,
  STATUS,
  statusEntry,
  useConfirm,
  useToast,
  type StatusKey,
} from '../index'

// CH-001 part 4: every status pill the app can show, from the one status table.
const statuses = Object.entries(STATUS).flatMap(([kind, group]) =>
  Object.keys(group).map((value) => `${kind}.${value}` as StatusKey),
)
// Sample values for the labels with a number in them (Transcribing: 4 of 12 pages).
const SAMPLE = { done: 4, pages: 12 }
const { t } = useI18n()
const pick = ref('')
const chips = ref(['Drama', 'Thriller'])
const off = ref(false)
const noRows: { email: string }[] = []

const text = ref('')
const bio = ref('')
const role = ref('member')
const agree = ref(true)
const sicalaOn = ref(true)
const tab = ref('one')
const dialogOpen = ref(false)
const lastConfirm = ref('—')
const toast = useToast()
const confirm = useConfirm()
const rows = [
  { id: '1', name: 'Ana García', email: 'ana@example.test', role: 'Owner' },
  { id: '2', name: 'Lucía Pérez', email: 'lucia@example.test', role: 'Member' },
]

async function ask(): Promise<void> {
  const ok = await confirm({
    title: 'Disable Lucía?',
    message: 'She loses access at once.',
    confirmLabel: 'Disable',
    danger: true,
  })
  lastConfirm.value = ok ? 'confirmed' : 'cancelled'
}
</script>

<template>
  <main class="gallery" data-gallery="pm-gallery-marker">
    <PmPageHeader title="Component gallery" count="dev only">
      <template #badge><PmBadge tone="red">Gallery</PmBadge></template>
      <template #actions
        ><PmButton variant="primary" :icon="Plus">Primary action</PmButton></template
      >
    </PmPageHeader>

    <section class="gallery__section">
      <h2>Buttons</h2>
      <div class="gallery__row">
        <PmButton variant="primary">Primary</PmButton>
        <PmButton>Secondary</PmButton>
        <PmButton variant="soft">Soft</PmButton>
        <PmButton variant="ghost">Ghost</PmButton>
        <PmButton variant="danger" :icon="Trash2">Danger</PmButton>
        <PmButton size="sm">Small</PmButton>
        <PmButton loading>Loading</PmButton>
        <PmButton disabled>Disabled</PmButton>
        <PmButton :icon="Plus" icon-only label="Add" />
      </div>
      <div class="gallery__row">
        <PmButton variant="primary" loading>Primary, loading</PmButton>
        <PmButton variant="primary" disabled>Primary, disabled</PmButton>
        <PmButton variant="soft" disabled>Soft, disabled</PmButton>
        <PmButton variant="ghost" disabled>Ghost, disabled</PmButton>
        <PmButton variant="danger" size="sm">Danger, small</PmButton>
        <PmButton size="sm" :icon="Plus" icon-only label="Add, small" />
      </div>
      <p class="gallery__note">
        Hover and focus: move the pointer over a control, or press Tab, to see those states.
      </p>
      <div class="gallery__row"></div>
    </section>

    <section class="gallery__section" data-test="gallery-icon-motion">
      <h2>Icon hover and press</h2>
      <p class="gallery__note">
        An icon-only button's icon grows about 10% and lifts 2px on hover, and settles to 96% on
        press (150ms, transform only; nothing around it moves). Not on a disabled button; none under
        reduced motion. A sidebar item's icon grows 6% on hover, without lifting.
      </p>
      <div class="gallery__row">
        <PmButton :icon="Pencil" icon-only label="Edit" />
        <PmButton variant="primary" :icon="Share2" icon-only label="Share with client" />
        <PmButton variant="danger" :icon="Archive" icon-only label="Archive" />
        <PmButton variant="ghost" :icon="Bell" icon-only label="Notifications" />
        <PmButton size="sm" :icon="Plus" icon-only label="Add, small" />
        <PmButton :icon="Plus" icon-only label="Add, disabled" disabled />
      </div>
      <div class="gallery__nav"><NavMenu /></div>
    </section>

    <section class="gallery__section">
      <h2>Form fields</h2>
      <div class="gallery__grid">
        <PmField label="Email" hint="Used to sign in"
          ><PmInput v-model="text" type="email"
        /></PmField>
        <PmField label="Name" error="This field is required." required><PmInput /></PmField>
        <PmField label="Role">
          <PmSelect
            v-model="role"
            :options="[
              { value: 'owner', label: 'Owner' },
              { value: 'member', label: 'Member' },
            ]"
          />
        </PmField>
        <PmField label="Bio"><PmTextarea v-model="bio" /></PmField>
        <PmField label="Disabled"><PmInput model-value="Read only" disabled /></PmField>
        <PmField label="Notes" error="Too long: 2,000 characters at most."
          ><PmTextarea model-value="A long note"
        /></PmField>
        <PmField label="Project (searchable)"
          ><PmCombobox
            v-model="pick"
            :options="[
              { value: '', label: 'All projects' },
              { value: 'faro', label: 'Faro' },
              { value: 'salt', label: 'The Salt Road' },
            ]"
        /></PmField>
        <PmField label="Genres"><PmChipsInput v-model="chips" :max="5" :max-length="40" /></PmField>
        <PmCheckbox v-model="agree" label="I agree" />
        <PmCheckbox v-model="off" label="Not checked" />
        <PmSwitch v-model="sicalaOn" label="Sícala" />
        <PmSwitch v-model="off" label="Mail" />
      </div>
    </section>

    <section class="gallery__section">
      <h2>Table</h2>
      <PmTable
        caption="Members"
        caption-visible
        :columns="[
          { key: 'name', label: 'Name' },
          { key: 'email', label: 'Email' },
          { key: 'role', label: 'Role' },
        ]"
        :rows="rows"
        :row-key="(r) => r.id"
      />
    </section>

    <section class="gallery__section">
      <h2>Table, empty</h2>
      <PmTable
        caption="Invitations"
        caption-visible
        :columns="[{ key: 'email', label: 'Email' }]"
        :rows="noRows"
        :row-key="() => ''"
        empty="No pending invitations."
      />
    </section>

    <section class="gallery__section">
      <h2>Status pills (the status table)</h2>
      <div class="gallery__row">
        <PmBadge v-for="key in statuses" :key="key" :status="key" :title="key">{{
          t(statusEntry(key)?.label ?? '', SAMPLE)
        }}</PmBadge>
      </div>
      <h2>Chips</h2>
      <div class="gallery__row">
        <PmBadge>Neutral chip</PmBadge>
        <PmBadge tone="accent">Owner</PmBadge>
        <PmBadge tone="info">Coprod</PmBadge>
        <PmBadge tone="success">This device</PmBadge>
        <PmBadge tone="warning">Last owner</PmBadge>
        <PmBadge tone="ai">AI</PmBadge>
      </div>
    </section>

    <section class="gallery__section">
      <h2>Image upload</h2>
      <div class="gallery__grid">
        <PmImageUpload
          name="Acme Films"
          phase="idle"
          shape="tile"
          hint="PNG or JPG, 5 MB at most."
          choose-label="Choose a logo"
          replace-label="Replace"
          remove-label="Remove"
        />
        <PmImageUpload
          name="Acme Films"
          phase="uploading"
          :progress="40"
          choose-label="Choose a logo"
          replace-label="Replace"
          remove-label="Remove"
        />
        <PmImageUpload
          name="Acme Films"
          phase="error"
          error="This file is not an image."
          choose-label="Choose a logo"
          replace-label="Replace"
          remove-label="Remove"
        />
      </div>
    </section>

    <section class="gallery__section">
      <h2>Tabs</h2>
      <PmTabs
        v-model="tab"
        label="Example tabs"
        :tabs="[
          { value: 'one', label: 'Users', count: 12 },
          { value: 'two', label: 'API key' },
        ]"
      >
        <template #one><p>Users panel</p></template>
        <template #two><p>API key panel</p></template>
      </PmTabs>
    </section>

    <section class="gallery__section">
      <h2>Overlays</h2>
      <div class="gallery__row">
        <PmButton @click="dialogOpen = true">Open dialog</PmButton>
        <PmButton @click="ask">Confirm ({{ lastConfirm }})</PmButton>
        <PmButton @click="toast.show('Invitation sent to lucia@example.test.')">Toast</PmButton>
        <PmButton @click="toast.show('Something went wrong.', 'error')">Error toast</PmButton>
        <PmMenu
          heading="ana@example.test"
          :items="[
            { key: 'en', label: 'English', current: true },
            { key: 'es', label: 'Español' },
            { key: 'out', label: 'Sign out', separatorBefore: true },
          ]"
        >
          <template #trigger><PmButton>Menu</PmButton></template>
        </PmMenu>
        <PmPopover label="Popover">
          <template #trigger><PmButton>Popover</PmButton></template>
          <p class="gallery__pop">A popover: the raised surface, radius 10, the overlay shadow.</p>
        </PmPopover>
      </div>
      <PmDialog
        v-model:open="dialogOpen"
        title="Invite someone"
        description="They get an email with a link."
      >
        <PmField label="Email"><PmInput type="email" /></PmField>
        <template #footer>
          <PmButton @click="dialogOpen = false">Cancel</PmButton>
          <PmButton variant="primary">Send invitation</PmButton>
        </template>
      </PmDialog>
    </section>

    <section class="gallery__section">
      <h2>Feedback and display</h2>
      <div class="gallery__grid">
        <PmNotice tone="info">Information notice</PmNotice>
        <PmNotice tone="ok">Success notice</PmNotice>
        <PmNotice tone="warn">Warning notice</PmNotice>
        <PmNotice tone="error">Error notice</PmNotice>
      </div>
      <div class="gallery__row">
        <PmBadge>Neutral</PmBadge>
        <PmBadge tone="red">Owner</PmBadge>
        <PmBadge tone="ok" dot>Active</PmBadge>
        <PmBadge tone="info">Member</PmBadge>
        <PmBadge tone="warn">Pending</PmBadge>
        <PmAvatar name="Ana García" />
        <PmAvatar name="Lucía Pérez" tone="external" size="lg" />
        <PmSpinner />
      </div>
      <PmCard>
        <template #header><h3>Card</h3></template>
        <PmSkeleton />
      </PmCard>
      <PmEmptyState
        title="You are not in a company yet"
        text="Ask an owner or admin to invite you."
        :icon="Inbox"
      />
    </section>
  </main>
</template>

<style scoped>
.gallery {
  display: grid;
  gap: var(--sp-8);
}
.gallery__section {
  display: grid;
  gap: var(--sp-5);
}
.gallery__section h2 {
  color: var(--red-text);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.gallery__note {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.gallery__pop {
  margin: 0;
  padding: var(--sp-5) var(--sp-9) var(--sp-5) var(--sp-5);
}
.gallery__nav {
  width: var(--sidebar-w);
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--surface);
}
.gallery__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-4);
}
.gallery__grid {
  /* Each field at its own height (a tall textarea does not stretch its row's controls). */
  align-items: start;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(var(--sidebar-w), 1fr));
  gap: var(--sp-5);
}
</style>
