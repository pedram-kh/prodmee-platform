import type { InjectionKey } from 'vue'

/** The shell provides the id of its header bar; PmPageHeader teleports into it. */
export const pageHeaderTargetKey: InjectionKey<string> = Symbol('pm-page-header-target')
