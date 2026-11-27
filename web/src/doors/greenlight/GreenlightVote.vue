<script setup lang="ts">
import { computed } from 'vue'
import { Check, Minus, X } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { v1GreenlightClose, v1GreenlightVote } from '@/api/generated/prodmee'
import { useAuthStore } from '@/shared/auth/authStore'
import { PmBadge, PmButton, useConfirm, type StatusKey } from '@/shared/design-system'
import { relativeTime } from '@/shared/time'
import { useGreenlight } from './context'
import { joinNames } from './scores'
import { APPROVER_STAGES, type VoteValue, type VotingStage } from './types'

/*
 * P3: a stage's vote (the prototype's voteBlock, L6531–L6588). The pool by name, each with their
 * vote as a pill (waiting while the stage is open), "n of pool voted" and who it still waits for
 * (walk F4); the three vote buttons for a member of the pool (their vote marked): yes in the
 * stage's own words (Success), "Don't approve" at every stage (Danger; walk F2, F3) and Abstain
 * (Ghost); "Close vote now" for owners and admins once someone has voted. A decided stage shows how
 * it was decided; a later one says when voting opens. `lock` (Four-quadrant analysis): the vote
 * stays shut until every quadrant has a score.
 */
const props = defineProps<{ stage: VotingStage; lock?: string }>()
const { t, locale } = useI18n()
const confirm = useConfirm()
const auth = useAuthStore()
const { answer, busy, run } = useGreenlight()

const p = computed(() => answer.value!.pipeline!)
const can = computed(() => answer.value!.can)
const approverStage = computed(() => (APPROVER_STAGES as readonly string[]).includes(props.stage))
const active = computed(() => p.value.stage === props.stage && p.value.status === 'open')

interface Row {
  key: string
  name: string
  you: boolean
  counts: boolean
  vote: VoteValue | null
}
const rows = computed<Row[]>(() => {
  const me = auth.user?.id
  if (active.value)
    return p.value.pool.map((m, i) => ({
      key: m.id ?? `x${i}`,
      name: m.name,
      you: m.id !== null && m.id === me,
      counts: m.counts,
      vote: m.vote,
    }))
  const cast = p.value.votes.filter((v) => v.stage === props.stage)
  if (cast.length) {
    const round = Math.max(...cast.map((v) => v.round))
    return cast
      .filter((v) => v.round === round)
      .map((v, i) => ({
        key: v.person.id ?? `x${i}`,
        name: v.person.name,
        you: v.person.id !== null && v.person.id === me,
        counts: v.person.counts,
        vote: v.value,
      }))
  }
  const pool = approverStage.value
    ? p.value.approvers[props.stage as 'initial' | 'gutcheck']
    : p.value.committee
  return pool.map((m, i) => ({
    key: m.id ?? `x${i}`,
    name: m.name,
    you: m.id !== null && m.id === me,
    counts: m.counts,
    vote: null,
  }))
})

const tally = computed(() => p.value.tally ?? { yes: 0, no: 0, abstain: 0, pool: 0 })
const cast = computed(() =>
  active.value
    ? tally.value.yes + tally.value.no + tally.value.abstain
    : rows.value.filter((r) => r.vote).length,
)
const poolSize = computed(() => (active.value ? tally.value.pool : rows.value.length))
const myVote = computed(() => rows.value.find((r) => r.you)?.vote ?? null)
// Walk F4: who the open vote still waits for (people who still count), joined in the locale's way.
const waiting = computed(() =>
  active.value ? rows.value.filter((r) => r.counts && !r.vote).map((r) => r.name) : [],
)
const waitingLine = computed(() =>
  waiting.value.length
    ? t('greenlight.vote.waitingFor', { names: joinNames(waiting.value, locale.value) })
    : '',
)
const decided = computed(() =>
  p.value.log.find(
    (e) => e.stage === props.stage && ['approved', 'rejected', 'greenlit'].includes(e.event),
  ),
)
const reached = computed(
  () =>
    ['initial', 'gutcheck', 'quadrant', 'ready', 'committee'].indexOf(p.value.stage) >=
    ['initial', 'gutcheck', 'quadrant', 'ready', 'committee'].indexOf(props.stage),
)

function pill(row: Row): StatusKey | null {
  if (row.vote) return `greenlightVote.${row.vote}`
  return active.value ? 'greenlightVote.waiting' : null
}

async function vote(value: VoteValue): Promise<void> {
  await run(() =>
    v1GreenlightVote(answer.value!.project.id, props.stage, { round: p.value.round, value }),
  )
}

async function close(): Promise<void> {
  const ok = await confirm({
    title: t('greenlight.vote.closeTitle'),
    message: t('greenlight.vote.closeText', { ...tally.value }),
    confirmLabel: t('greenlight.vote.closeConfirm'),
  })
  if (!ok) return
  await run(() =>
    v1GreenlightClose(answer.value!.project.id, { stage: props.stage, round: p.value.round }),
  )
}
</script>

<template>
  <div class="glv" :data-test="`gl-vote-${stage}`">
    <p class="glv__head">
      {{
        t(approverStage ? 'greenlight.vote.approvers' : 'greenlight.vote.committee', {
          n: cast,
          pool: poolSize,
        })
      }}
    </p>
    <ul v-if="rows.length" class="glv__rows">
      <li
        v-for="row in rows"
        :key="row.key"
        class="glv__row"
        :class="{ 'glv__row--gone': !row.counts }"
        :data-test="`gl-voter`"
      >
        <span class="glv__name">
          {{ row.name }}
          <span v-if="row.you" class="glv__muted">{{ t('greenlight.vote.you') }}</span>
          <span v-if="!row.counts" class="glv__muted">· {{ t('greenlight.vote.notCounted') }}</span>
        </span>
        <PmBadge v-if="pill(row)" :status="pill(row)!" data-test="gl-voter-vote" />
      </li>
    </ul>
    <p v-else class="glv__hint">
      {{ approverStage ? t('greenlight.vote.noApprover') : t('greenlight.vote.noCommittee') }}
    </p>

    <template v-if="active">
      <p v-if="lock" class="glv__hint" data-test="gl-vote-locked">{{ lock }}</p>
      <template v-else-if="rows.length">
        <div
          v-if="can.vote"
          class="glv__buttons"
          role="group"
          :aria-label="t('greenlight.vote.group', { stage: t(`greenlight.stages.${stage}`) })"
        >
          <PmButton
            variant="success"
            :icon="Check"
            :disabled="busy"
            :aria-pressed="myVote === 'yes'"
            data-test="gl-vote-yes"
            @click="vote('yes')"
            >{{ t(`greenlight.vote.words.${stage}.yes`) }}</PmButton
          >
          <PmButton
            variant="danger"
            :icon="X"
            :disabled="busy"
            :aria-pressed="myVote === 'no'"
            data-test="gl-vote-no"
            @click="vote('no')"
            >{{ t('greenlight.vote.dontApprove') }}</PmButton
          >
          <PmButton
            variant="ghost"
            :icon="Minus"
            :disabled="busy"
            :aria-pressed="myVote === 'abstain'"
            data-test="gl-vote-abstain"
            @click="vote('abstain')"
            >{{ t('greenlight.vote.abstain') }}</PmButton
          >
        </div>
        <p v-if="can.vote && myVote" class="glv__hint" data-test="gl-my-vote">
          {{ t('greenlight.vote.yours', { vote: t(`greenlight.votes.${myVote}`) }) }}
        </p>
        <p
          v-if="!can.vote && approverStage && waitingLine"
          class="glv__hint"
          data-test="gl-waiting"
        >
          {{ waitingLine }}
        </p>
        <p v-else-if="!can.vote && !approverStage" class="glv__hint">
          {{ t('greenlight.vote.committeeVotes', { n: poolSize }) }}
        </p>
      </template>
      <div v-if="can.decide && cast > 0 && !lock">
        <PmButton size="sm" :disabled="busy" data-test="gl-vote-close" @click="close">{{
          t('greenlight.vote.close', { yes: tally.yes, no: tally.no })
        }}</PmButton>
      </div>
    </template>
    <p v-else-if="decided" class="glv__hint" data-test="gl-vote-decided">
      {{
        t('greenlight.vote.decided', {
          event: t(`greenlight.events.${decided.event}`),
          yes: decided.tally?.yes ?? 0,
          no: decided.tally?.no ?? 0,
          time: relativeTime(decided.createdAt, locale),
        })
      }}
    </p>
    <p v-else-if="!reached" class="glv__hint">{{ t('greenlight.vote.opensLater') }}</p>
  </div>
</template>

<style scoped>
.glv {
  display: grid;
  gap: var(--sp-3);
  padding: var(--sp-4);
  border: var(--hairline) solid var(--border2);
  border-radius: var(--r-md);
  background: var(--card);
}
.glv__head {
  margin: 0;
  color: var(--text2);
  font-size: var(--fs-label);
  font-weight: var(--fw-semibold);
  letter-spacing: var(--ls-label);
  text-transform: uppercase;
}
.glv__rows {
  display: grid;
  gap: var(--sp-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.glv__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--sp-2);
}
.glv__name {
  min-width: 0;
  color: var(--text);
  font-weight: var(--fw-medium);
  overflow-wrap: anywhere;
}
.glv__row--gone .glv__name {
  text-decoration: line-through;
}
.glv__muted {
  color: var(--text3);
  font-size: var(--fs-xs);
  font-weight: var(--fw-regular);
}
.glv__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: var(--sp-3);
}
/* The person's own vote, marked by more than colour: the pressed state and a 2px ring. */
.glv__buttons [aria-pressed='true'] {
  outline: var(--bw-top-accent) solid var(--red-text);
  outline-offset: var(--sp-1);
}
.glv__hint {
  margin: 0;
  color: var(--text3);
  font-size: var(--fs-sm);
}
</style>
