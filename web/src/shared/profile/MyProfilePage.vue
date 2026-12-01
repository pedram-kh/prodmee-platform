<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { Plus, Trash2 } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import {
  v1MeProfilePhotoDestroy,
  v1MeProfilePhotoUploadsConfirm,
  v1MeProfilePhotoUploadsShow,
  v1MeProfilePhotoUploadsStore,
  v1MeProfileUpdate,
  type ProfileResource,
  type UpdateProfileRequest,
} from '@/api/generated/prodmee'
import {
  PmButton,
  PmCard,
  PmChipsInput,
  PmField,
  PmImageUpload,
  PmInput,
  PmPageHeader,
  PmSelect,
  PmSkeleton,
  PmTextarea,
  useToast,
  type SelectOption,
} from '@/shared/design-system'
import { useImageUpload } from '@/shared/files/useImageUpload'
import { useFieldErrors } from '@/shared/forms/useFieldErrors'
import { codeOptions } from './displayNames'
import ProfileView from './ProfileView.vue'
import TimeZoneCard from './TimeZoneCard.vue'
import { useProfileStore } from './profileStore'

/*
 * My profile (P1-04, D2, D8; prototype view 5594-5659, edit 5660-5741): the profile as others see
 * it, and an inline edit mode with Save and Cancel in the header. The photo uploads as soon as it
 * is chosen (straight to storage, with progress); the rest is saved together (P9 = A). Server
 * field messages appear under their fields (D9).
 */
const { t, locale } = useI18n()
const store = useProfileStore()
const toast = useToast()
const fields = useFieldErrors()

const PHOTO_MAX = 8 * 1024 * 1024
const LINK_KEYS = ['imdb', 'linkedin', 'instagram', 'facebook', 'vimeo', 'website'] as const

const editing = ref(false)
const saving = ref(false)
const draft = reactive({
  displayName: '',
  headline: '',
  bio: '',
  availability: '',
  visibility: 'private',
  roles: [] as string[],
  locations: [] as { country: string; city: string }[],
  languages: [] as string[],
  skills: [] as string[],
  links: Object.fromEntries(LINK_KEYS.map((k) => [k, ''])) as Record<
    (typeof LINK_KEYS)[number],
    string
  >,
  credits: [] as { title: string; role: string; year: string }[],
})

const countries = computed<SelectOption[]>(() => [
  { value: '', label: t('profile.choose'), disabled: true },
  ...codeOptions('region', locale.value),
])
const languages = computed<SelectOption[]>(() => [
  { value: '', label: t('profile.choose'), disabled: true },
  ...codeOptions('language', locale.value),
])
const visibilities = computed<SelectOption[]>(() => [
  { value: 'private', label: t('profile.visibility.private') },
  { value: 'public', label: t('profile.visibility.public') },
])

const upload = useImageUpload(
  {
    request: (body) => v1MeProfilePhotoUploadsStore(body),
    confirm: (id) => v1MeProfilePhotoUploadsConfirm(id),
    poll: (id) => v1MeProfilePhotoUploadsShow(id),
  },
  PHOTO_MAX,
)
const uploadError = computed(() =>
  upload.error.value ? t(`upload.errors.${upload.error.value}`, { size: '8 MB' }) : null,
)

onMounted(() => {
  if (!store.mine) void store.load()
})

function startEdit(): void {
  const p = store.mine
  if (!p) return
  Object.assign(draft, {
    displayName: p.displayName,
    headline: p.headline ?? '',
    bio: p.bio ?? '',
    availability: p.availability ?? '',
    visibility: p.visibility === 'public' ? 'public' : 'private',
    roles: p.roles.length > 0 ? [...p.roles] : [''],
    locations: p.locations.map((l) => ({ country: l.country, city: l.city ?? '' })),
    languages: [...p.languages],
    skills: [...p.skills],
    links: Object.fromEntries(LINK_KEYS.map((k) => [k, p.links[k] ?? ''])),
    credits: p.credits.map((c) => ({
      title: c.title,
      role: c.role,
      year: c.year ? String(c.year) : '',
    })),
  })
  fields.clear()
  editing.value = true
}

function body(): UpdateProfileRequest {
  const text = (value: string) => (value.trim() === '' ? null : value.trim())
  return {
    displayName: draft.displayName.trim(),
    headline: text(draft.headline),
    bio: text(draft.bio),
    availability: text(draft.availability),
    visibility: draft.visibility as UpdateProfileRequest['visibility'],
    roles: draft.roles.map((r) => r.trim()).filter((r) => r !== ''),
    locations: draft.locations
      .filter((l) => l.country !== '')
      .map((l) => ({ country: l.country, city: text(l.city) })),
    languages: draft.languages.filter((l) => l !== ''),
    skills: draft.skills,
    links: Object.fromEntries(
      LINK_KEYS.map((k) => [k, text(draft.links[k])]),
    ) as UpdateProfileRequest['links'],
    credits: draft.credits
      .filter((c) => c.title.trim() !== '' || c.role.trim() !== '')
      .map((c) => ({
        title: c.title.trim(),
        role: c.role.trim(),
        year: c.year ? Number(c.year) : null,
      })),
  } as UpdateProfileRequest
}

async function save(): Promise<void> {
  saving.value = true
  fields.clear()
  try {
    const response = await v1MeProfileUpdate(body())
    if (response.status === 200) {
      store.set(response.data.data)
      editing.value = false
      toast.show(t('profile.saved'), 'ok')
    } else if (response.status === 422) {
      fields.set(response.data)
    } else {
      toast.show(t('errors.generic'), 'error')
    }
  } finally {
    saving.value = false
  }
}

async function choosePhoto(file: File): Promise<void> {
  const image = await upload.upload(file)
  if (image && store.mine) {
    store.set({ ...store.mine, saved: true, photo: image } as ProfileResource)
  }
}

async function removePhoto(): Promise<void> {
  const response = await v1MeProfilePhotoDestroy()
  if (response.status === 204 && store.mine) {
    store.set({ ...store.mine, photo: null })
    upload.reset()
  }
}
</script>

<template>
  <div class="my-profile">
    <PmPageHeader :title="t('profile.title')">
      <template #actions>
        <template v-if="editing">
          <PmButton variant="primary" :loading="saving" data-test="profile-save" @click="save">{{
            t('profile.save')
          }}</PmButton>
          <PmButton data-test="profile-cancel" @click="editing = false">{{
            t('profile.cancel')
          }}</PmButton>
        </template>
        <PmButton
          v-else
          variant="primary"
          :disabled="!store.mine"
          data-test="profile-edit"
          @click="startEdit"
          >{{ t('profile.edit') }}</PmButton
        >
      </template>
    </PmPageHeader>

    <p class="my-profile__kicker">{{ t('profile.kicker') }}</p>
    <p class="my-profile__subtitle">{{ t('profile.subtitle') }}</p>

    <PmSkeleton v-if="!store.mine" />
    <ProfileView v-else-if="!editing" :profile="store.mine" own />

    <form v-else class="my-profile__form" data-test="profile-form" @submit.prevent="save">
      <PmCard>
        <template #header>
          <h2 class="my-profile__section">{{ t('profile.sections.details') }}</h2>
        </template>
        <div class="my-profile__grid">
          <PmField :label="t('profile.fields.photo')" class="my-profile__wide">
            <PmImageUpload
              :name="draft.displayName || store.mine.displayName"
              :src="store.mine.photo?.lg"
              :phase="upload.phase.value"
              :progress="upload.progress.value"
              :error="uploadError"
              :hint="t('photo.hint', { size: '8 MB' })"
              :choose-label="t('photo.upload')"
              :replace-label="t('photo.replace')"
              :remove-label="t('photo.remove')"
              @select="choosePhoto"
              @cancel="upload.cancel"
              @remove="removePhoto"
            />
          </PmField>
          <PmField
            :label="t('profile.fields.displayName')"
            :error="fields.error('displayName')"
            required
          >
            <PmInput v-model="draft.displayName" data-test="profile-name-input" />
          </PmField>
          <PmField :label="t('profile.fields.headline')" :error="fields.error('headline')">
            <PmInput v-model="draft.headline" data-test="profile-headline-input" />
          </PmField>
          <PmField
            :label="t('profile.fields.bio')"
            :error="fields.error('bio')"
            class="my-profile__wide"
          >
            <PmTextarea v-model="draft.bio" :rows="4" data-test="profile-bio-input" />
          </PmField>

          <fieldset class="my-profile__list my-profile__wide">
            <legend class="my-profile__legend">{{ t('profile.fields.roles') }}</legend>
            <div
              v-for="(_, i) in draft.roles"
              :key="`role-${i}`"
              class="my-profile__row my-profile__row--single"
            >
              <PmField
                :label="t('profile.fields.role', { n: i + 1 })"
                :error="fields.error(`roles.${i}`)"
              >
                <PmInput v-model="draft.roles[i]" :data-test="`profile-role-${i}`" />
              </PmField>
              <PmButton
                variant="ghost"
                size="sm"
                :icon="Trash2"
                icon-only
                :label="t('profile.remove.role', { n: i + 1 })"
                @click="draft.roles.splice(i, 1)"
              />
            </div>
            <p class="my-profile__hint">{{ t('profile.primaryHint') }}</p>
            <p v-if="fields.error('roles')" class="my-profile__error">
              {{ fields.error('roles') }}
            </p>
            <PmButton
              v-if="draft.roles.length < 5"
              size="sm"
              :icon="Plus"
              data-test="profile-add-role"
              @click="draft.roles.push('')"
              >{{ t('profile.add.role') }}</PmButton
            >
          </fieldset>

          <fieldset class="my-profile__list my-profile__wide">
            <legend class="my-profile__legend">{{ t('profile.fields.locations') }}</legend>
            <div
              v-for="(location, i) in draft.locations"
              :key="`loc-${i}`"
              class="my-profile__row my-profile__row--location"
            >
              <PmField
                :label="t('profile.fields.country')"
                :error="fields.error(`locations.${i}.country`)"
              >
                <PmSelect
                  v-model="location.country"
                  :options="countries"
                  :data-test="`profile-country-${i}`"
                />
              </PmField>
              <PmField
                :label="t('profile.fields.city')"
                :error="fields.error(`locations.${i}.city`)"
              >
                <PmInput v-model="location.city" :data-test="`profile-city-${i}`" />
              </PmField>
              <PmButton
                variant="ghost"
                size="sm"
                :icon="Trash2"
                icon-only
                :label="t('profile.remove.location', { n: i + 1 })"
                @click="draft.locations.splice(i, 1)"
              />
            </div>
            <p v-if="fields.error('locations')" class="my-profile__error">
              {{ fields.error('locations') }}
            </p>
            <PmButton
              v-if="draft.locations.length < 3"
              size="sm"
              :icon="Plus"
              data-test="profile-add-location"
              @click="draft.locations.push({ country: '', city: '' })"
              >{{ t('profile.add.location') }}</PmButton
            >
          </fieldset>

          <fieldset class="my-profile__list my-profile__wide">
            <legend class="my-profile__legend">{{ t('profile.fields.languages') }}</legend>
            <div
              v-for="(_, i) in draft.languages"
              :key="`lang-${i}`"
              class="my-profile__row my-profile__row--single"
            >
              <PmField
                :label="t('profile.fields.language', { n: i + 1 })"
                :error="fields.error(`languages.${i}`)"
              >
                <PmSelect
                  v-model="draft.languages[i]"
                  :options="languages"
                  :data-test="`profile-language-${i}`"
                />
              </PmField>
              <PmButton
                variant="ghost"
                size="sm"
                :icon="Trash2"
                icon-only
                :label="t('profile.remove.language', { n: i + 1 })"
                @click="draft.languages.splice(i, 1)"
              />
            </div>
            <p v-if="fields.error('languages')" class="my-profile__error">
              {{ fields.error('languages') }}
            </p>
            <PmButton
              v-if="draft.languages.length < 6"
              size="sm"
              :icon="Plus"
              data-test="profile-add-language"
              @click="draft.languages.push('')"
              >{{ t('profile.add.language') }}</PmButton
            >
          </fieldset>

          <PmField :label="t('profile.fields.availability')" :error="fields.error('availability')">
            <PmInput
              v-model="draft.availability"
              :placeholder="t('profile.fields.availabilityPlaceholder')"
              data-test="profile-availability-input"
            />
          </PmField>
          <PmField :label="t('profile.fields.skills')" :error="fields.anyUnder('skills')">
            <PmChipsInput
              v-model="draft.skills"
              :max="20"
              :max-length="40"
              :placeholder="t('profile.fields.skillsPlaceholder')"
            />
          </PmField>
          <PmField
            :label="t('profile.fields.visibility')"
            :error="fields.error('visibility')"
            class="my-profile__wide"
          >
            <PmSelect
              v-model="draft.visibility"
              :options="visibilities"
              data-test="profile-visibility-input"
            />
          </PmField>
        </div>
      </PmCard>

      <PmCard>
        <template #header>
          <h2 class="my-profile__section">{{ t('profile.sections.links') }}</h2>
        </template>
        <div class="my-profile__grid">
          <PmField
            v-for="key in LINK_KEYS"
            :key="key"
            :label="t(`profile.fields.links.${key}`)"
            :error="fields.error(`links.${key}`)"
          >
            <PmInput v-model="draft.links[key]" type="url" :data-test="`profile-link-${key}`" />
          </PmField>
        </div>
      </PmCard>

      <PmCard>
        <template #header>
          <h2 class="my-profile__section">{{ t('profile.fields.credits') }}</h2>
        </template>
        <div class="my-profile__list">
          <div
            v-for="(credit, i) in draft.credits"
            :key="`credit-${i}`"
            class="my-profile__row my-profile__row--credit"
          >
            <PmField
              :label="t('profile.fields.creditTitle')"
              :error="fields.error(`credits.${i}.title`)"
            >
              <PmInput v-model="credit.title" :data-test="`profile-credit-title-${i}`" />
            </PmField>
            <PmField
              :label="t('profile.fields.creditRole')"
              :error="fields.error(`credits.${i}.role`)"
            >
              <PmInput v-model="credit.role" :data-test="`profile-credit-role-${i}`" />
            </PmField>
            <PmField
              :label="t('profile.fields.creditYear')"
              :error="fields.error(`credits.${i}.year`)"
            >
              <PmInput
                v-model="credit.year"
                inputmode="numeric"
                maxlength="4"
                :data-test="`profile-credit-year-${i}`"
              />
            </PmField>
            <PmButton
              variant="ghost"
              size="sm"
              :icon="Trash2"
              icon-only
              :label="t('profile.remove.credit', { n: i + 1 })"
              @click="draft.credits.splice(i, 1)"
            />
          </div>
          <PmButton
            v-if="draft.credits.length < 50"
            size="sm"
            :icon="Plus"
            data-test="profile-add-credit"
            @click="draft.credits.push({ title: '', role: '', year: '' })"
            >{{ t('profile.add.credit') }}</PmButton
          >
        </div>
      </PmCard>
    </form>
    <!-- CH-010 P3, K5: the time zone, an account setting saved on its own. -->
    <TimeZoneCard />
  </div>
</template>

<style scoped>
.my-profile {
  display: grid;
  gap: var(--sp-5);
}
/* CH-001 final polish 9: the H4 title (15/20, 600, text-primary), no longer red capitals. */
.my-profile__kicker {
  margin: 0;
  color: var(--text);
  font-size: var(--fs-lg);
  font-weight: var(--fw-semibold);
  line-height: var(--lh-tight);
}
.my-profile__subtitle {
  margin: calc(-1 * var(--sp-4)) 0 0;
  color: var(--text2);
}
.my-profile__form {
  display: grid;
  gap: var(--sp-5);
}
.my-profile__section,
.my-profile__legend {
  margin: 0;
  padding: 0;
  color: var(--text3);
  font-size: var(--fs-label);
  font-weight: var(--fw-bold);
  letter-spacing: var(--ls-wide);
  text-transform: uppercase;
}
.my-profile__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--sp-6);
}
.my-profile__wide {
  grid-column: 1 / -1;
}
.my-profile__list {
  display: grid;
  justify-items: start;
  gap: var(--sp-4);
  margin: 0;
  padding: 0;
  border: 0;
  min-width: 0;
}
.my-profile__row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr)) auto;
  align-items: end;
  gap: var(--sp-4);
  width: 100%;
}
.my-profile__row--single {
  grid-template-columns: minmax(0, 1fr) auto;
}
.my-profile__row--credit {
  grid-template-columns: minmax(0, 2fr) minmax(0, 2fr) minmax(0, 1fr) auto;
}
.my-profile__hint {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
.my-profile__error {
  margin: 0;
  color: var(--danger-text);
  font-size: var(--fs-sm);
}
@media (max-width: 760px) {
  .my-profile__grid {
    grid-template-columns: 1fr;
  }
  /* Phones: wide fields take the whole row; the last field shares its row with the delete button. */
  .my-profile__row,
  .my-profile__row--location,
  .my-profile__row--credit {
    grid-template-columns: minmax(0, 1fr) auto;
  }
  .my-profile__row--location > :first-child,
  .my-profile__row--credit > :nth-child(-n + 2) {
    grid-column: 1 / -1;
  }
}
</style>
