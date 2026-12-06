<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1MeWriterShow, v1MeWriterUpdate } from '@/api/generated/prodmee'
import {
  PmButton,
  PmCard,
  PmField,
  PmInput,
  PmNotice,
  PmPageHeader,
  PmSkeleton,
  PmSwitch,
  useToast,
} from '@/shared/design-system'
import { useAuthStore } from '@/shared/auth/authStore'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'

/*
 * P4: the writer's own profile in the Content door: the pen name producers see, the representation
 * (an agent or manager), and "Pause my stories" (paused: the writer's stories leave Discover until
 * switched back, Clearance Q5).
 */
const { t } = useI18n()
const toast = useToast()
const auth = useAuthStore()
const fields = useFieldErrors()
const form = reactive({ penName: '', representation: '', paused: false })
const state = ref<'loading' | 'ready' | 'error'>('loading')
const busy = ref(false)

onMounted(async () => {
  const response = await v1MeWriterShow()
  if (response.status !== 200) {
    state.value = 'error'
    return
  }
  const w = response.data.data
  Object.assign(form, {
    penName: w.penName,
    representation: w.representation ?? '',
    paused: w.status === 'paused',
  })
  state.value = 'ready'
})

async function save(): Promise<void> {
  busy.value = true
  fields.clear()
  const response = await v1MeWriterUpdate({
    penName: form.penName.trim(),
    representation: form.representation.trim() || null,
    status: form.paused ? 'paused' : 'active',
  })
  busy.value = false
  if (response.status === 200) {
    toast.show(t('writer.profile.saved'), 'ok')
    await auth.reloadMe()
    return
  }
  fields.set(response.data)
  if (!fields.has()) toast.show(t('errors.generic'), 'error')
}
</script>

<template>
  <div class="wprofile">
    <PmPageHeader :title="t('writer.profile.title')" />
    <PmSkeleton v-if="state === 'loading'" :lines="4" />
    <PmNotice v-else-if="state === 'error'" tone="error">{{
      t('writer.profile.loadFailed')
    }}</PmNotice>
    <PmCard v-else>
      <form class="wprofile__form" data-test="writer-profile" novalidate @submit.prevent="save">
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
        <div class="wprofile__pause">
          <PmSwitch
            v-model="form.paused"
            :label="t('writer.profile.pause')"
            data-test="writer-pause"
          />
          <p class="wprofile__hint">{{ t('writer.profile.pauseHint') }}</p>
        </div>
        <div class="wprofile__actions">
          <PmButton
            type="submit"
            variant="primary"
            :loading="busy"
            :disabled="form.penName.trim() === ''"
            data-test="writer-profile-save"
            >{{ t('writer.profile.save') }}</PmButton
          >
        </div>
      </form>
    </PmCard>
  </div>
</template>

<style scoped>
.wprofile {
  display: grid;
  gap: var(--sp-5);
  max-width: var(--form-w);
}
.wprofile__form {
  display: grid;
  gap: var(--sp-5);
}
.wprofile__pause {
  display: grid;
  gap: var(--sp-2);
}
.wprofile__hint {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.wprofile__actions {
  display: flex;
  justify-content: flex-end;
}
</style>
