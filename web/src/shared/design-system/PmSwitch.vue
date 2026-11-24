<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'

/*
 * An on/off switch for a setting (P1-07 walk F7, Pedram): every on/off setting uses it. A real
 * button with role="switch" and aria-checked, named by its visible <label> (a click on the label
 * toggles it too); Space and Enter toggle it
 * (a native button); the global focus ring shows on keyboard focus. The state is also written
 * ("On" / "Off", EN/ES), so it is never told by colour alone, and the track and thumb keep at least
 * 3:1 against the card (WCAG 1.4.11).
 *
 * The parent owns the value: `update:modelValue` asks for the change, and the switch shows whatever
 * the parent then holds (for example the value read back from the server after a fresh code).
 */
const model = defineModel<boolean>({ default: false })
const props = defineProps<{ label: string; disabled?: boolean; busy?: boolean }>()
const { t } = useI18n()
const id = `pm-switch-${useId()}`

function toggle(): void {
  if (props.disabled || props.busy) return
  model.value = !model.value
}
</script>

<template>
  <span class="pm-switch" :class="{ 'pm-switch--disabled': disabled }">
    <button
      :id="id"
      type="button"
      role="switch"
      class="pm-switch__control"
      :class="{ 'pm-switch__control--on': model }"
      :aria-checked="model ? 'true' : 'false'"
      :aria-busy="busy ? 'true' : undefined"
      :disabled="disabled"
      @click="toggle"
    >
      <span class="pm-switch__thumb" aria-hidden="true" />
    </button>
    <label :for="id" class="pm-switch__label">{{ label }}</label>
    <span class="pm-switch__state" aria-hidden="true">{{ model ? t('ui.on') : t('ui.off') }}</span>
  </span>
</template>

<style scoped>
.pm-switch {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-3);
}
/* CH-001 part 4: 32 by 18, the accent when on. */
.pm-switch__control {
  position: relative;
  flex: none;
  width: var(--switch-w);
  height: var(--switch-h);
  padding: 0;
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-pill);
  background: transparent;
  cursor: pointer;
  transition: background-color var(--t-fast) ease;
}
.pm-switch__thumb {
  position: absolute;
  top: 50%;
  left: var(--hairline);
  width: var(--switch-thumb);
  height: var(--switch-thumb);
  border-radius: 50%;
  background: var(--text2);
  transform: translateY(-50%);
  transition: transform var(--t-fast) ease;
}
.pm-switch__control:focus-visible {
  box-shadow: var(--focus-ring);
  outline: none;
}
.pm-switch__control--on {
  border-color: var(--red);
  background: var(--red);
}
.pm-switch__control--on .pm-switch__thumb {
  background: var(--on-red);
  transform: translate(var(--switch-travel), -50%);
}
.pm-switch__label {
  font-size: var(--fs-md);
  cursor: pointer;
}
.pm-switch__state {
  color: var(--text2);
  font-size: var(--fs-xs);
  font-weight: var(--fw-medium);
}
.pm-switch--disabled .pm-switch__control,
.pm-switch--disabled .pm-switch__label {
  cursor: not-allowed;
}
.pm-switch--disabled {
  opacity: 0.6;
}
@media (prefers-reduced-motion: reduce) {
  .pm-switch__control,
  .pm-switch__thumb {
    transition: none;
  }
}
</style>
