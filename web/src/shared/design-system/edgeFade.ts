import { computed, onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

/*
 * CH-001 (Pedram's look W2; final polish 10): a row that scrolls sideways draws no scrollbar and
 * fades at each edge that cuts its content. Used by the tab row (PmTabs) and the project header's
 * stage bar on a phone. The element gets the classes `pm-edge-fade--start` / `--end` (the mask is in
 * base.css) and `data-cut` says where it is cut: start, end, both or none.
 */
export function useEdgeFade(target: () => HTMLElement | null | undefined): {
  cutStart: Ref<boolean>
  cutEnd: Ref<boolean>
  cut: Readonly<Ref<'start' | 'end' | 'both' | 'none'>>
  classes: Readonly<Ref<Record<string, boolean>>>
  measure: () => void
} {
  const cutStart = ref(false)
  const cutEnd = ref(false)
  let el: HTMLElement | null = null
  let resize: ResizeObserver | null = null
  function measure(): void {
    if (!el) return
    const room = el.scrollWidth - el.clientWidth
    // Right to left, scrollLeft runs from 0 down to -room.
    const at = Math.abs(el.scrollLeft)
    cutStart.value = room > 1 && at > 1
    cutEnd.value = room > 1 && at < room - 1
  }
  onMounted(() => {
    el = target() ?? null
    el?.addEventListener('scroll', measure, { passive: true })
    if (el && typeof ResizeObserver !== 'undefined') {
      resize = new ResizeObserver(measure)
      resize.observe(el)
    }
    measure()
  })
  onBeforeUnmount(() => {
    el?.removeEventListener('scroll', measure)
    resize?.disconnect()
  })
  const cut = computed(() =>
    cutStart.value && cutEnd.value
      ? 'both'
      : cutStart.value
        ? 'start'
        : cutEnd.value
          ? 'end'
          : 'none',
  )
  const classes = computed(() => ({
    'pm-edge-fade': true,
    'pm-edge-fade--start': cutStart.value,
    'pm-edge-fade--end': cutEnd.value,
  }))
  return { cutStart, cutEnd, cut, classes, measure }
}
