import { inject, provide, watch, type InjectionKey, type Ref } from 'vue'

/*
 * CH-001 part 5 (C1): the project page's tabs stay mounted once opened (so nothing typed is lost),
 * and each time a tab is opened again its sections load their data again, so a change made
 * elsewhere (a pre-production cost in the budget's linked line, a change Sícala made) shows. The
 * page gives each tab a counter; a section calls onTabRefresh(load).
 */
const TAB_REFRESH: InjectionKey<Ref<number>> = Symbol('tabRefresh')

export function provideTabRefresh(signal: Ref<number>): void {
  provide(TAB_REFRESH, signal)
}

export function onTabRefresh(load: () => unknown): void {
  const signal = inject(TAB_REFRESH, null)
  if (signal) watch(signal, () => void load())
}
