<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { Check, ChevronDown, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import PmIcon from './PmIcon.vue'
import type { SelectOption } from './PmSelect.vue'
import { useField } from './field'

/*
 * A searchable picker (P2-04 walk F6; the ARIA 1.2 combobox with a listbox): type to filter
 * (ignoring case and accents), Up and Down move, Enter chooses, Escape closes (and only the list,
 * not a surrounding dialog), a click chooses. Built for long lists (a company's hundred projects).
 * - One value: `v-model`. The input shows the chosen label; typing filters, leaving restores it.
 * - Several (`multiple`): `v-model:selected`, in the order chosen. The chosen ones are removable
 *   chips above the input, numbered in that order; Backspace in an empty input removes the last.
 * `fit` makes the control as wide as its text (a filter bar); otherwise it fills its container.
 * Inside a PmField the input takes the field's id, hint, error and required state.
 */
const props = withDefaults(
  defineProps<{
    options: SelectOption[]
    multiple?: boolean
    placeholder?: string
    fit?: boolean
    ariaLabel?: string
  }>(),
  { multiple: false, placeholder: undefined, fit: false, ariaLabel: undefined },
)
const model = defineModel<string>({ default: '' })
const selected = defineModel<string[]>('selected', { default: () => [] })
const { t } = useI18n()
const field = useField()
const uid = useId()
const listId = `${uid}-list`
const optionId = (index: number) => `${uid}-opt-${index}`

const open = ref(false)
const query = ref('')
const typed = ref(false)
const active = ref(-1)
const input = ref<HTMLInputElement | null>(null)
const root = ref<HTMLElement | null>(null)
function focusOut(event: FocusEvent): void {
  if (!root.value?.contains(event.relatedTarget as Node | null)) close()
}

const fold = (s: string) =>
  s
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
const byValue = computed(() => new Map(props.options.map((o) => [o.value, o])))
const current = computed(() => byValue.value.get(model.value))
const chips = computed(() =>
  selected.value.map((value) => ({ value, label: byValue.value.get(value)?.label ?? value })),
)
const chosen = (value: string) =>
  props.multiple ? selected.value.includes(value) : model.value === value
const filtered = computed(() => {
  const q = typed.value ? fold(query.value.trim()) : ''
  return q === '' ? props.options : props.options.filter((o) => fold(o.label).includes(q))
})
// What the input shows: while typing, the text typed; otherwise the chosen label (one value).
const shown = computed(() =>
  typed.value || props.multiple ? query.value : (current.value?.label ?? ''),
)
const width = computed(() => {
  if (!props.fit) return undefined
  const longest = Math.max(shown.value.length, props.placeholder?.length ?? 0, 6)
  // The input's own padding (left --sp-5, right --sp-9 for the toggle), plus room for wide letters:
  // `ch` is the width of "0", narrower than many capitals (the phone's 16 px text cut it, walk F3).
  return `calc(${longest + 3}ch + var(--sp-5) + var(--sp-9))`
})

watch(filtered, (list) => {
  if (active.value >= list.length) active.value = list.length - 1
})

function show(): void {
  if (open.value) return
  open.value = true
  const index = props.multiple ? -1 : filtered.value.findIndex((o) => o.value === model.value)
  active.value = index >= 0 ? index : filtered.value.length > 0 ? 0 : -1
  scrollActive()
}
function close(): void {
  open.value = false
  typed.value = false
  query.value = ''
  active.value = -1
}
function scrollActive(): void {
  void nextTick(() =>
    document.getElementById(optionId(active.value))?.scrollIntoView?.({ block: 'nearest' }),
  )
}

function choose(option: SelectOption): void {
  if (option.disabled) return
  if (props.multiple) {
    selected.value = chosen(option.value)
      ? selected.value.filter((v) => v !== option.value)
      : [...selected.value, option.value]
    query.value = ''
    typed.value = false
    return
  }
  model.value = option.value
  close()
}
function remove(value: string): void {
  selected.value = selected.value.filter((v) => v !== value)
  input.value?.focus()
}

function onInput(event: Event): void {
  query.value = (event.target as HTMLInputElement).value
  typed.value = true
  open.value = true
  active.value = filtered.value.length > 0 ? 0 : -1
}
function move(step: number): void {
  if (!open.value) {
    show()
    return
  }
  const count = filtered.value.length
  if (count === 0) return
  active.value = (active.value + step + count) % count
  scrollActive()
}
function onKeydown(event: KeyboardEvent): void {
  switch (event.key) {
    case 'ArrowDown':
      event.preventDefault()
      move(1)
      break
    case 'ArrowUp':
      event.preventDefault()
      move(-1)
      break
    case 'Home':
    case 'End':
      if (!open.value || filtered.value.length === 0) return
      event.preventDefault()
      active.value = event.key === 'Home' ? 0 : filtered.value.length - 1
      scrollActive()
      break
    case 'Enter': {
      if (!open.value) return
      event.preventDefault()
      const option = filtered.value[active.value]
      if (option) choose(option)
      break
    }
    case 'Escape':
      // Close the list only: a dialog around it stays open.
      if (!open.value) return
      event.preventDefault()
      event.stopPropagation()
      close()
      break
    case 'Backspace':
      if (props.multiple && query.value === '' && selected.value.length > 0) {
        selected.value = selected.value.slice(0, -1)
      }
      break
    case 'Tab':
      close()
      break
  }
}
function toggle(): void {
  if (open.value) close()
  else show()
  input.value?.focus()
}
</script>

<template>
  <div ref="root" class="pm-combo" :class="{ 'pm-combo--fit': fit }" @focusout="focusOut">
    <ol v-if="multiple && chips.length > 0" class="pm-combo__chips" data-test="combo-chips">
      <li
        v-for="(chip, index) in chips"
        :key="chip.value"
        class="pm-combo__chip"
        :data-value="chip.value"
        data-test="combo-chip"
      >
        <span class="pm-combo__order mono" aria-hidden="true">{{ index + 1 }}</span>
        <span>{{ chip.label }}</span>
        <button
          type="button"
          class="pm-combo__remove"
          :aria-label="t('chips.remove', { item: chip.label })"
          data-test="combo-remove"
          @click="remove(chip.value)"
        >
          <PmIcon :icon="X" size="sm" />
        </button>
      </li>
    </ol>
    <div class="pm-combo__entry" :style="width ? { width } : undefined">
      <input
        :id="field?.id"
        ref="input"
        class="pm-control pm-combo__input"
        type="text"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        :aria-expanded="open && filtered.length > 0 ? 'true' : 'false'"
        :aria-controls="listId"
        :aria-activedescendant="open && active >= 0 ? optionId(active) : undefined"
        :aria-label="ariaLabel"
        :aria-describedby="field?.describedBy.value"
        :aria-invalid="field?.invalid.value ? 'true' : undefined"
        :aria-required="(!multiple && field?.required.value) || undefined"
        :placeholder="multiple || !current ? placeholder : undefined"
        :value="shown"
        data-test="combo-input"
        @input="onInput"
        @keydown="onKeydown"
        @click="show"
      />
      <button
        type="button"
        class="pm-combo__toggle"
        tabindex="-1"
        :aria-label="t('combo.showOptions')"
        @mousedown.prevent
        @click="toggle"
      >
        <PmIcon :icon="ChevronDown" size="sm" />
      </button>
      <ul
        v-show="open && filtered.length > 0"
        :id="listId"
        class="pm-combo__list"
        role="listbox"
        :aria-label="ariaLabel"
        :aria-multiselectable="multiple || undefined"
        data-test="combo-list"
      >
        <li
          v-for="(option, index) in filtered"
          :id="optionId(index)"
          :key="option.value"
          class="pm-combo__option"
          :class="{ 'pm-combo__option--active': index === active }"
          role="option"
          :aria-selected="chosen(option.value) ? 'true' : 'false'"
          :aria-disabled="option.disabled || undefined"
          :data-value="option.value"
          data-test="combo-option"
          @mousedown.prevent
          @mousemove="active = index"
          @click="choose(option)"
        >
          <span class="pm-combo__check" aria-hidden="true">
            <PmIcon v-if="chosen(option.value)" :icon="Check" size="sm" />
          </span>
          <span>{{ option.label }}</span>
        </li>
      </ul>
      <p v-if="open && filtered.length === 0" class="pm-combo__none" data-test="combo-none">
        {{ t('combo.noMatches') }}
      </p>
    </div>
  </div>
</template>

<style scoped src="./control.css"></style>
<style scoped>
.pm-combo {
  display: grid;
  gap: var(--sp-2);
  min-width: 0;
}
.pm-combo--fit {
  display: inline-grid;
}
.pm-combo__entry {
  position: relative;
  max-width: 100%;
}
.pm-combo__input {
  padding-right: var(--sp-9);
  text-overflow: ellipsis;
}
.pm-combo--fit .pm-combo__input {
  min-height: var(--control-h);
  padding-top: 0;
  padding-bottom: 0;
}
.pm-combo__toggle {
  position: absolute;
  top: 50%;
  right: var(--sp-2);
  display: grid;
  place-items: center;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-round);
  background: transparent;
  color: var(--text3);
  transform: translateY(-50%);
  cursor: pointer;
}
.pm-combo__list,
.pm-combo__none {
  position: absolute;
  top: calc(100% + var(--sp-1));
  left: 0;
  z-index: var(--z-dropdown);
  min-width: 100%;
  margin: 0;
  /* CH-001 part 4: an overlay: the raised surface, radius 10, the one overlay shadow. */
  border: var(--hairline) solid var(--border);
  border-radius: var(--r-lg);
  background: var(--card2);
  box-shadow: var(--shadow-pop);
}
.pm-combo__list {
  max-height: var(--combo-list-max-h);
  overflow-y: auto;
  padding: var(--sp-1);
  list-style: none;
}
.pm-combo__none {
  padding: var(--sp-3) var(--sp-4);
  color: var(--text3);
  font-size: var(--fs-sm);
}
.pm-combo__option {
  display: flex;
  align-items: center;
  gap: var(--sp-2);
  padding: var(--sp-2) var(--sp-3);
  border-radius: var(--r-sm);
  color: var(--text);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
  cursor: pointer;
}
.pm-combo__option--active {
  background: var(--border);
}
.pm-combo__option[aria-disabled='true'] {
  color: var(--text3);
  cursor: not-allowed;
}
.pm-combo__check {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--sp-5);
  color: var(--red-text);
}
.pm-combo__chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.pm-combo__chip {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  max-width: 100%;
  padding: var(--sp-1) var(--sp-2) var(--sp-1) var(--sp-3);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: var(--card2);
  font-size: var(--fs-sm);
  overflow-wrap: anywhere;
}
.pm-combo__order {
  color: var(--red-text);
  font-size: var(--fs-xs);
}
.pm-combo__remove {
  display: grid;
  flex: none;
  place-items: center;
  padding: var(--sp-1);
  border: 0;
  border-radius: var(--r-round);
  background: transparent;
  color: var(--text2);
  cursor: pointer;
}
.pm-combo__remove:hover {
  color: var(--text);
}
.pm-combo__remove:focus-visible,
.pm-combo__toggle:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
</style>
