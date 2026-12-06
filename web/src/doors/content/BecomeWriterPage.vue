<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'

import { v1MeWriterStore } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { PmButton, PmCard, PmField, PmInput, PmNotice, PmPageHeader } from '@/shared/design-system'
import { useAuthStore } from '@/shared/auth/authStore'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'

/*
 * P4: a signed-in person adds the writer persona (P1 = A): a pen name and, optionally, their
 * representation. The Content door opens on My content (the door gate's Writer card, N5378–5441).
 */
const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const fields = useFieldErrors()
const form = reactive({ penName: auth.user?.name ?? '', representation: '' })
const busy = ref(false)
const failed = ref(false)

async function submit(): Promise<void> {
  busy.value = true
  failed.value = false
  fields.clear()
  const response = await v1MeWriterStore({
    penName: form.penName.trim(),
    representation: form.representation.trim() || null,
  })
  if (response.status === 201 || errorCode(response.data) === 'writer_exists') {
    await auth.reloadMe()
    busy.value = false
    await router.push({ name: 'write' })
    return
  }
  busy.value = false
  fields.set(response.data)
  if (!fields.has()) failed.value = true
}
</script>

<template>
  <div class="start">
    <PmPageHeader :title="t('writer.start.title')" />
    <PmCard>
      <p class="start__intro">{{ t('writer.start.intro') }}</p>
      <form class="start__form" data-test="writer-start" novalidate @submit.prevent="submit">
        <PmField
          :label="t('writer.fields.penName')"
          :hint="t('writer.fields.penNameHint')"
          :error="fields.error('penName')"
          required
        >
          <PmInput v-model="form.penName" maxlength="80" data-test="writer-pen-name" />
        </PmField>
        <PmField
          :label="t('writer.fields.representation')"
          :hint="t('writer.fields.representationHint')"
          :error="fields.error('representation')"
        >
          <PmInput
            v-model="form.representation"
            maxlength="200"
            data-test="writer-representation"
          />
        </PmField>
        <PmNotice v-if="failed" tone="error" role="alert">{{ t('errors.generic') }}</PmNotice>
        <div class="start__actions">
          <PmButton
            type="submit"
            variant="primary"
            :loading="busy"
            :disabled="form.penName.trim() === ''"
            data-test="writer-start-submit"
            >{{ t('writer.start.submit') }}</PmButton
          >
        </div>
      </form>
    </PmCard>
  </div>
</template>

<style scoped>
.start {
  display: grid;
  gap: var(--sp-5);
  max-width: var(--form-w);
}
.start__intro {
  margin: 0 0 var(--sp-5);
  color: var(--text2);
}
.start__form {
  display: grid;
  gap: var(--sp-5);
}
.start__actions {
  display: flex;
  justify-content: flex-end;
}
</style>
