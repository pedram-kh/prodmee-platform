<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { Check, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1CompanyPartnerInvitationsAccept,
  v1CompanyPartnerInvitationsDecline,
  v1CompanyPartnerInvitationsIndex,
  type PartnerInvitationResource,
} from '@/api/generated/prodmee'
import { useCompanyStore } from '@/shared/company/companyStore'
import { PmButton, PmNotice, useConfirm, useToast } from '@/shared/design-system'
import { shortDate } from '@/shared/time'

/*
 * Co-production invitations your company received (P2-02 half 2, D7 amendment b, C9), on the board,
 * for your owners and admins: who invites, the project's title, who sent it, the access offered and
 * when; nothing else of the project before you accept. Accepting puts it on your board.
 */
const emit = defineEmits<{ accepted: [] }>()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const company = useCompanyStore()
const invitations = ref<PartnerInvitationResource[]>([])
const busy = ref<string | null>(null)

async function load(): Promise<void> {
  const role = company.active?.role
  if (role !== 'owner' && role !== 'admin') {
    invitations.value = []
    return
  }
  const response = await v1CompanyPartnerInvitationsIndex()
  invitations.value = response.status === 200 ? response.data.data : []
}
onMounted(load)
watch(() => [company.activeId, company.active?.role], load)

async function accept(i: PartnerInvitationResource): Promise<void> {
  busy.value = i.id
  const response = await v1CompanyPartnerInvitationsAccept(i.id)
  busy.value = null
  if (response.status === 200) {
    invitations.value = response.data.data
    toast.show(t('partners.accepted', { title: i.projectTitle }), 'ok')
    emit('accepted')
  } else if (response.status === 409) toast.show(t('partners.acceptArchived'), 'error')
  else toast.show(t('errors.generic'), 'error')
}

async function decline(i: PartnerInvitationResource): Promise<void> {
  const ok = await confirm({
    title: t('partners.declineTitle'),
    message: t('partners.declineConfirm', { owner: i.ownerCompany.name, title: i.projectTitle }),
    confirmLabel: t('partners.decline'),
    danger: true,
  })
  if (!ok) return
  busy.value = i.id
  const response = await v1CompanyPartnerInvitationsDecline(i.id)
  busy.value = null
  if (response.status === 200) invitations.value = response.data.data
  else toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <PmNotice v-if="invitations.length" tone="info" data-test="partner-invitations">
    <p class="invites__title">
      {{ t('partners.invitationsTitle', { count: invitations.length }, invitations.length) }}
    </p>
    <ul class="invites__list">
      <li
        v-for="i in invitations"
        :key="i.id"
        class="invites__row"
        :data-test="`partner-invitation-${i.id}`"
      >
        <span class="invites__text">
          {{
            t('partners.invitationLine', {
              owner: i.ownerCompany.name,
              title: i.projectTitle,
              by: i.invitedBy?.name ?? t('partners.someone'),
              access: t(`partners.access.${i.access}`),
              date: shortDate(i.invitedAt, locale),
            })
          }}
        </span>
        <span class="invites__actions">
          <PmButton
            size="sm"
            variant="primary"
            :icon="Check"
            :loading="busy === i.id"
            data-test="partner-invitation-accept"
            @click="accept(i)"
            >{{ t('partners.accept') }}</PmButton
          >
          <PmButton
            size="sm"
            :icon="X"
            :disabled="busy === i.id"
            data-test="partner-invitation-decline"
            @click="decline(i)"
            >{{ t('partners.decline') }}</PmButton
          >
        </span>
      </li>
    </ul>
  </PmNotice>
</template>

<style scoped>
.invites__title {
  margin: 0 0 var(--sp-2);
  font-weight: var(--fw-bold);
}
.invites__list {
  display: grid;
  gap: var(--sp-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.invites__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-3);
}
.invites__text {
  flex: 1 1 var(--search-min-w);
  min-width: 0;
}
.invites__actions {
  display: flex;
  gap: var(--sp-2);
}
</style>
