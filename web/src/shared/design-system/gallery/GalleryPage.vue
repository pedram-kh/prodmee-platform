<script setup lang="ts">
// Component gallery (P1-03, D8): development only, never in the production build (the route is
// registered only when import.meta.env.DEV; scripts/smoke-web.sh checks dist/). English only (P13).
import { ref } from 'vue'
import { Inbox, Plus, Trash2 } from '@lucide/vue'

import {
  PmAvatar,
  PmBadge,
  PmButton,
  PmCard,
  PmCheckbox,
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
  useConfirm,
  useToast,
} from '../index'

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
        <PmButton variant="ghost">Ghost</PmButton>
        <PmButton variant="danger" :icon="Trash2">Danger</PmButton>
        <PmButton size="sm">Small</PmButton>
        <PmButton loading>Loading</PmButton>
        <PmButton disabled>Disabled</PmButton>
        <PmButton :icon="Plus" icon-only label="Add" />
      </div>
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
        <PmCheckbox v-model="agree" label="I agree" />
        <PmSwitch v-model="sicalaOn" label="Sícala" />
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
      <h2>Tabs</h2>
      <PmTabs
        v-model="tab"
        label="Example tabs"
        :tabs="[
          { value: 'one', label: 'Users' },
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
  font-family: var(--font-mono);
  font-size: var(--fs-2xs);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.gallery__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--sp-4);
}
.gallery__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(var(--sidebar-w), 1fr));
  gap: var(--sp-5);
}
</style>
