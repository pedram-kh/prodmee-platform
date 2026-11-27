import { computed, inject, provide, ref, type ComputedRef, type InjectionKey, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { useToast } from '@/shared/design-system'
import { apiMessage, pipelineOf, type PipelineAnswer } from './types'

/*
 * P3: one pipeline on screen and the writes to it. Every write answers the whole pipeline (the
 * API's PipelineResource), so the screen re-renders from the write's answer; a refused write shows
 * the API's own message (in the request's language), or the generic one.
 */
export interface GreenlightContext {
  answer: Ref<PipelineAnswer | null>
  busy: Ref<boolean>
  run: (request: () => Promise<{ status: number; data: unknown }>) => Promise<boolean>
  /**
   * The variant of the current stage's own action (DESIGN-SYSTEM.md §6: one filled primary per
   * page). On the project page "Share with client" is the one primary, so the pipeline's actions
   * are Soft there; on the pipeline's own page they are the primary.
   */
  action: ComputedRef<'primary' | 'soft'>
}

const KEY: InjectionKey<GreenlightContext> = Symbol('greenlight')

export function provideGreenlight(
  onChange: (a: PipelineAnswer) => void,
  soft: () => boolean = () => false,
): GreenlightContext {
  const { t } = useI18n()
  const toast = useToast()
  const answer = ref<PipelineAnswer | null>(null)
  const busy = ref(false)
  async function run(request: () => Promise<{ status: number; data: unknown }>): Promise<boolean> {
    busy.value = true
    try {
      const response = await request()
      const next =
        response.status >= 200 && response.status < 300 ? pipelineOf(response.data) : null
      if (next) {
        answer.value = next
        onChange(next)
        return true
      }
      toast.show(apiMessage(response.data) ?? t('greenlight.pipeline.saveFailed'), 'error')
      return false
    } finally {
      busy.value = false
    }
  }
  const action = computed(() => (soft() ? 'soft' : 'primary') as 'primary' | 'soft')
  const context = { answer, busy, run, action }
  provide(KEY, context)
  return context
}

export function useGreenlight(): GreenlightContext {
  const context = inject(KEY)
  if (!context) throw new Error('useGreenlight() outside a <GreenlightPipeline>')
  return context
}
