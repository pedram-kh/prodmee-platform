import { useI18n } from 'vue-i18n'
import type { Ref } from 'vue'

import { v1ProjectsShow, v1ProjectsStage, type ProjectResource } from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { useToast } from '@/shared/design-system'

type Stage =
  | 'idea'
  | 'development'
  | 'packaging'
  | 'financing'
  | 'preproduction'
  | 'production'
  | 'postproduction'
  | 'delivered'

/**
 * Moving a card (P2-01, D4, D5, C2). The card moves at once; the request names the stage the
 * person saw (`from`). If someone moved it first (409 stage_conflict) the card goes to the stage
 * the server has, a toast says so, and the live region announces it. If it was archived meanwhile,
 * it leaves the board. Any other failure puts it back.
 */
export function useProjectMove(
  projects: Ref<ProjectResource[]>,
  announce: (message: string) => void,
) {
  const { t } = useI18n()
  const toast = useToast()
  const stageName = (code: string) => t(`slate.stage.${code}`)

  function place(id: string, stage: string, at: string): void {
    projects.value = projects.value.map((p) =>
      p.id === id ? { ...p, stage, stageChangedAt: at } : p,
    )
  }

  async function move(project: ProjectResource, to: string): Promise<void> {
    const from = project.stage
    if (from === to) return
    const before = project.stageChangedAt
    place(project.id, to, new Date().toISOString())
    announce(t('slate.board.a11y.moved', { title: project.title, stage: stageName(to) }))

    const response = await v1ProjectsStage(project.id, { from: from as Stage, to: to as Stage })
    if (response.status === 200) {
      place(project.id, response.data.data.stage, response.data.data.stageChangedAt)
      return
    }
    const code = errorCode(response.data)
    if (response.status === 409 && code === 'stage_conflict') {
      const current = await v1ProjectsShow(project.id)
      if (current.status === 200) {
        const real = current.data.data
        if (real.archivedAt) {
          projects.value = projects.value.filter((p) => p.id !== project.id)
        } else {
          place(project.id, real.stage, real.stageChangedAt)
        }
        const message = t('slate.board.conflict', {
          title: project.title,
          stage: stageName(real.stage),
        })
        toast.show(message, 'error')
        announce(message)
        return
      }
    }
    if (response.status === 409 && code === 'project_archived') {
      projects.value = projects.value.filter((p) => p.id !== project.id)
      toast.show(t('errors.projectArchived'), 'error')
      announce(t('errors.projectArchived'))
      return
    }
    place(project.id, from, before)
    toast.show(t('slate.board.moveFailed'), 'error')
    announce(t('slate.board.moveFailed'))
  }

  return { move }
}
