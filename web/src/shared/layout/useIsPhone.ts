import { onBeforeUnmount, ref, type Ref } from 'vue'

/** True at phone width. Mirrors `--bp-phone` and the one `@media (max-width: 760px)`. */
export const PHONE_QUERY = '(max-width: 760px)'

export function useIsPhone(): Ref<boolean> {
  const mql =
    typeof window !== 'undefined' && window.matchMedia ? window.matchMedia(PHONE_QUERY) : null
  const isPhone = ref(mql?.matches ?? false)
  const update = (event: MediaQueryListEvent) => (isPhone.value = event.matches)
  mql?.addEventListener('change', update)
  onBeforeUnmount(() => mql?.removeEventListener('change', update))
  return isPhone
}
