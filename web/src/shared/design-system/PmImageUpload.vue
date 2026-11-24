<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import PmAvatar from './PmAvatar.vue'
import PmButton from './PmButton.vue'

/*
 * An image picker with its preview, upload progress and errors (P1-04, D8; prototype photo upload
 * 5680-5685, logo tile 4225-4233). Presentational: the page runs the upload (useImageUpload) and
 * passes its phase, progress and error in. Only JPEG, PNG and WebP are offered (no SVG).
 */
const props = withDefaults(
  defineProps<{
    name: string
    src?: string | null
    shape?: 'round' | 'tile'
    phase: 'idle' | 'uploading' | 'processing' | 'done' | 'error'
    progress?: number
    error?: string | null
    hint?: string
    chooseLabel: string
    replaceLabel: string
    removeLabel: string
    /** P2-03: false hides Remove (a partner sets a project's cover but never removes it). */
    removable?: boolean
  }>(),
  { src: null, shape: 'round', progress: 0, error: null, hint: undefined, removable: true },
)
const emit = defineEmits<{ select: [file: File]; remove: []; cancel: [] }>()
const { t } = useI18n()
const input = ref<HTMLInputElement | null>(null)
const busy = computed(() => props.phase === 'uploading' || props.phase === 'processing')
const initials = computed(() =>
  props.name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join(''),
)

function onChange(event: Event): void {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  target.value = ''
  if (file) emit('select', file)
}
</script>

<template>
  <div class="pm-upload" :class="`pm-upload--${shape}`" data-test="image-upload">
    <PmAvatar v-if="shape === 'round'" :name="name" :src="src" size="xl" />
    <span v-else class="pm-upload__tile" aria-hidden="true">
      <img v-if="src" :src="src" alt="" class="pm-upload__logo" data-test="logo-preview" />
      <span v-else class="pm-upload__initials">{{ initials }}</span>
    </span>

    <div class="pm-upload__side">
      <input
        ref="input"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        class="visually-hidden"
        tabindex="-1"
        :aria-label="src ? replaceLabel : chooseLabel"
        data-test="image-input"
        @change="onChange"
      />
      <div class="pm-upload__actions">
        <PmButton
          variant="secondary"
          size="sm"
          :disabled="busy"
          data-test="image-choose"
          @click="input?.click()"
          >{{ src ? replaceLabel : chooseLabel }}</PmButton
        >
        <PmButton
          v-if="src && !busy && removable"
          variant="ghost"
          size="sm"
          data-test="image-remove"
          @click="emit('remove')"
          >{{ removeLabel }}</PmButton
        >
        <PmButton
          v-if="phase === 'uploading'"
          variant="ghost"
          size="sm"
          data-test="image-cancel"
          @click="emit('cancel')"
          >{{ t('upload.cancel') }}</PmButton
        >
      </div>
      <div v-if="busy" class="pm-upload__progress" role="status" data-test="image-progress">
        <progress
          class="pm-upload__bar"
          max="100"
          :value="phase === 'uploading' ? progress : undefined"
          :aria-label="
            phase === 'uploading'
              ? t('upload.progress', { percent: progress })
              : t('upload.processing')
          "
        />
        <span class="pm-upload__status">{{
          phase === 'uploading'
            ? t('upload.progress', { percent: progress })
            : t('upload.processing')
        }}</span>
      </div>
      <p v-else-if="error" class="pm-upload__error" role="alert" data-test="image-error">
        {{ error }}
      </p>
      <p v-else-if="hint" class="pm-upload__hint">{{ hint }}</p>
    </div>
  </div>
</template>

<style scoped>
.pm-upload {
  display: flex;
  align-items: center;
  gap: var(--sp-6);
}
.pm-upload__side {
  display: grid;
  flex: 1;
  gap: var(--sp-3);
  min-width: 0;
}
.pm-upload__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
.pm-upload__tile {
  display: grid;
  flex: none;
  place-items: center;
  overflow: hidden;
  width: var(--logo-tile-w);
  height: var(--logo-tile-h);
  /* CH-001 part 4: the drop area's look: dashed, the strong border, radius 10. */
  border: var(--hairline) dashed var(--border2);
  border-radius: var(--r-lg);
  background: var(--bg);
}
.pm-upload__logo {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}
.pm-upload__initials {
  color: var(--text3);
  font-size: var(--fs-md);
  font-weight: var(--fw-semibold);
  letter-spacing: var(--ls-label);
}
.pm-upload__progress {
  display: grid;
  gap: var(--sp-2);
}
.pm-upload__bar {
  width: 100%;
  height: var(--progress-h);
  overflow: hidden;
  border: 0;
  border-radius: var(--r-pill);
  background: var(--card2);
  appearance: none;
}
.pm-upload__bar::-webkit-progress-bar {
  background: var(--card2);
}
.pm-upload__bar::-webkit-progress-value {
  background: var(--red);
}
.pm-upload__bar::-moz-progress-bar {
  background: var(--red);
}
.pm-upload__status,
.pm-upload__hint {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-sm);
}
.pm-upload__error {
  margin: 0;
  color: var(--danger-text);
  font-size: var(--fs-sm);
}
</style>
