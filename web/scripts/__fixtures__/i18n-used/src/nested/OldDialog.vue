<script setup lang="ts">
// The old P2-04 A-S3 case: ui.save named, not in the locale files.
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const other = { t: (key: string) => key }
const status = (s: string) => t(`sales.status.${s}`)
const error = (code: string) => t('errors.' + code)
const missingPrefix = (x: string) => t(`buyers.${x}`)
</script>

<template>
  <button>{{ t('ui.save') }}</button>
  <button>{{ $t('ui.cancel') }}</button>
  <p>{{ status('sent') }} {{ error('generic') }} {{ missingPrefix('x') }}</p>
  <p>{{ other.t('not.a.key') }}</p>
</template>
