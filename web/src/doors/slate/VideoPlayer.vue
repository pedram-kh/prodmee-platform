<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { v1ProjectsDocumentsPlayback } from '@/api/generated/prodmee'
import { PmNotice } from '@/shared/design-system'

/*
 * A screener played in the page (P2-05, D-B6, QB8 = B, PQ3 = A). The URL lives 15 minutes; when the
 * player fails (the URL expired, or a seek past it) the page asks for a new one, which checks access
 * again, and resumes at the same second. Playback therefore stops within 15 minutes of someone
 * losing access. A MOV may not play in every browser: "Download it" is offered under the player.
 */
const props = defineProps<{ projectId: string; documentId: string; title: string }>()
const emit = defineEmits<{ download: [] }>()
const { t } = useI18n()
const src = ref<string | null>(null)
const failed = ref(false)
const player = ref<HTMLVideoElement | null>(null)
let renewals = 0
let resumeAt = 0
let resumePlaying = false

async function fetchUrl(): Promise<boolean> {
  const response = await v1ProjectsDocumentsPlayback(props.projectId, props.documentId)
  if (response.status !== 200) return false
  src.value = response.data.data.url
  return true
}

onMounted(async () => {
  failed.value = !(await fetchUrl())
})

async function renew(): Promise<void> {
  // At most three renewals in a row: a file the browser cannot play is not an expired link.
  if (renewals >= 3) {
    failed.value = true
    return
  }
  renewals++
  resumeAt = player.value?.currentTime ?? 0
  resumePlaying = player.value ? !player.value.paused : false
  if (!(await fetchUrl())) failed.value = true
}

function loaded(): void {
  if (resumeAt > 0 && player.value) {
    player.value.currentTime = resumeAt
    if (resumePlaying) void player.value.play().catch(() => undefined)
    resumeAt = 0
  }
}
</script>

<template>
  <div class="player" data-test="video-player">
    <video
      v-if="src && !failed"
      ref="player"
      class="player__video"
      :src="src"
      controls
      preload="metadata"
      :aria-label="title"
      data-test="video"
      @error="renew"
      @loadedmetadata="loaded"
      @playing="renewals = 0"
    />
    <PmNotice v-if="failed" tone="warn" data-test="video-failed">{{ t('video.failed') }}</PmNotice>
    <p class="player__hint">
      {{ t('video.hint') }}
      <button
        type="button"
        class="player__download"
        data-test="video-download"
        @click="emit('download')"
      >
        {{ t('video.download') }}
      </button>
    </p>
  </div>
</template>

<style scoped>
.player {
  display: grid;
  gap: var(--sp-2);
}
.player__video {
  width: 100%;
  max-height: var(--video-max-h);
  border-radius: var(--r-md);
  background: var(--bg);
}
.player__hint {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-xs);
}
.player__download {
  padding: 0;
  border: 0;
  background: none;
  color: var(--red-text);
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}
</style>
