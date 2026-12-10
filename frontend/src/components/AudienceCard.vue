<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ApiError } from '../api/errors'
import type { Campaign, ContentRules, SegmentCondition } from '../api/types'
import { describeCondition } from '../segment/describeCondition'
import ConditionEditor from './ConditionEditor.vue'

const NEW_CONDITION = -1

const props = defineProps<{
  campaign: Campaign
  segment: ContentRules['segment']
  // True until approval, the same time the audience can be extracted again.
  editable: boolean
  busy: boolean
  error: ApiError | null
  // Resolves true once the server has accepted the whole new list of conditions.
  save: (conditions: SegmentCondition[]) => Promise<boolean>
}>()
const emit = defineEmits<{ dismissError: [] }>()
const { t } = useI18n()

const conditions = computed(() => props.campaign.segment_rule?.conditions ?? [])
const chips = computed(() =>
  conditions.value.map((condition) => describeCondition(condition, props.segment)),
)
const counts = computed(() => [
  { label: t('channel.sms'), value: props.campaign.audience_counts?.channel_counts.sms ?? 0 },
  { label: t('channel.email'), value: props.campaign.audience_counts?.channel_counts.email ?? 0 },
  { label: t('total'), value: props.campaign.audience_counts?.unique_total ?? 0 },
])
const unsupported = computed(() => props.campaign.unsupported_criteria ?? [])

// The condition being changed (NEW_CONDITION for one being added) and the one waiting for a removal answer.
const editing = ref<number | null>(null)
const removing = ref<number | null>(null)
const canRemove = computed(() => conditions.value.length > 1)

// Both are positions in the list, so a rule that was replaced (saved, or extracted again) must not
// leave them pointing at whatever condition now sits there. The campaign is also read again when the
// text has been written; that brings the same rule as a new object and must not close an open form.
watch(
  () => JSON.stringify(conditions.value),
  () => {
    editing.value = null
    removing.value = null
  },
)

function startEditing(index: number): void {
  emit('dismissError')
  removing.value = null
  editing.value = index
}

function startRemoving(index: number): void {
  emit('dismissError')
  editing.value = null
  removing.value = index
}

function stopEditing(): void {
  emit('dismissError')
  editing.value = null
  removing.value = null
}

async function submit(next: SegmentCondition[], done: () => void): Promise<void> {
  if (await props.save(next)) done()
}

async function saveCondition(index: number, condition: SegmentCondition): Promise<void> {
  const next = [...conditions.value]
  if (index === NEW_CONDITION) next.push(condition)
  else next[index] = condition
  await submit(next, () => (editing.value = null))
}

async function removeCondition(index: number): Promise<void> {
  await submit(
    conditions.value.filter((_, position) => position !== index),
    () => (removing.value = null),
  )
}

// The server names a problem by where it is, e.g. `conditions[1].value`; those go beside that condition.
function conditionPath(index: number): string {
  return `conditions[${index === NEW_CONDITION ? conditions.value.length : index}]`
}

// `conditions[1]` must not also take `conditions[10]`'s problems.
function isWithin(path: string, prefix: string): boolean {
  return path === prefix || path.startsWith(`${prefix}.`)
}

function problemsOf(index: number): string[] {
  const prefix = conditionPath(index)
  return Object.entries(props.error?.fieldErrors ?? {})
    .filter(([path]) => isWithin(path, prefix))
    .flatMap(([, messages]) => messages)
}

// Problems with no editor open beside them (e.g. another condition turned out invalid while one was
// removed) are listed here and name the condition they belong to.
const generalProblems = computed(() => {
  if (!props.error) return []
  const openPrefix = editing.value === null ? null : conditionPath(editing.value)
  const listed = Object.entries(props.error.fieldErrors)
    .filter(([path]) => openPrefix === null || !isWithin(path, openPrefix))
    .flatMap(([path, messages]) => {
      const position = /^conditions\[(\d+)\]/.exec(path)?.[1]
      const chip = position === undefined ? undefined : chips.value[Number(position)]
      return messages.map((message) => (chip === undefined ? message : `${chip}: ${message}`))
    })
  if (listed.length > 0) return listed
  const besideEditor = editing.value !== null && problemsOf(editing.value).length > 0
  return besideEditor ? [] : [props.error.message]
})

const buttonClass =
  'rounded border border-slate-300 px-2 py-0.5 text-xs hover:bg-slate-50 disabled:opacity-50 focus:outline-2 focus:outline-indigo-600'
</script>

<template>
  <section
    aria-labelledby="audience-heading"
    class="space-y-4 rounded border border-slate-200 bg-white p-4"
  >
    <h3 id="audience-heading" class="font-semibold">{{ t('audience.heading') }}</h3>

    <ul class="space-y-2" :aria-label="t('audience.rule')">
      <li v-for="(chip, index) in chips" :key="`${index}-${chip}`">
        <ConditionEditor
          v-if="editing === index"
          :segment="segment"
          :condition="conditions[index] ?? null"
          :busy="busy"
          :errors="problemsOf(index)"
          @save="saveCondition(index, $event)"
          @cancel="stopEditing"
        />
        <div v-else class="flex flex-wrap items-center gap-2">
          <span class="chip rounded-full bg-indigo-50 px-3 py-1 text-sm text-indigo-900">{{
            chip
          }}</span>
          <template v-if="editable && removing !== index">
            <button
              type="button"
              :class="buttonClass"
              :disabled="busy"
              :aria-label="t('rule.editNamed', { rule: chip })"
              @click="startEditing(index)"
            >
              {{ t('rule.edit') }}
            </button>
            <button
              type="button"
              :class="buttonClass"
              :disabled="busy || !canRemove"
              :aria-label="t('rule.removeNamed', { rule: chip })"
              :title="canRemove ? undefined : t('rule.lastCondition')"
              @click="startRemoving(index)"
            >
              {{ t('rule.remove') }}
            </button>
          </template>
          <template v-if="removing === index">
            <span class="text-sm">{{ t('rule.removeQuestion') }}</span>
            <button
              type="button"
              :class="buttonClass"
              :disabled="busy"
              @click="removeCondition(index)"
            >
              {{ t('rule.confirmRemove') }}
            </button>
            <button type="button" :class="buttonClass" :disabled="busy" @click="stopEditing">
              {{ t('rule.keep') }}
            </button>
          </template>
        </div>
      </li>
      <li v-if="editing === NEW_CONDITION">
        <ConditionEditor
          :segment="segment"
          :condition="null"
          :busy="busy"
          :errors="problemsOf(NEW_CONDITION)"
          @save="saveCondition(NEW_CONDITION, $event)"
          @cancel="stopEditing"
        />
      </li>
    </ul>

    <div v-if="editable && editing !== NEW_CONDITION" class="space-y-1">
      <button
        type="button"
        :class="buttonClass"
        :disabled="busy"
        @click="startEditing(NEW_CONDITION)"
      >
        {{ t('rule.add') }}
      </button>
      <p v-if="!canRemove" class="text-xs text-slate-600">{{ t('rule.lastCondition') }}</p>
    </div>

    <ul v-if="generalProblems.length > 0" role="alert" class="list-disc pl-5 text-sm text-red-800">
      <li v-for="message in generalProblems" :key="message">{{ message }}</li>
    </ul>

    <p v-if="editable" class="text-xs text-slate-600">{{ t('rule.note') }}</p>

    <div
      v-if="unsupported.length > 0"
      role="note"
      class="rounded border border-amber-300 bg-amber-50 p-3 text-sm"
    >
      <p class="font-medium text-amber-900">{{ t('audience.unsupported') }}</p>
      <ul class="list-disc pl-5 text-amber-900">
        <li v-for="criterion in unsupported" :key="criterion">{{ criterion }}</li>
      </ul>
    </div>

    <dl class="grid grid-cols-3 gap-4">
      <div v-for="count in counts" :key="count.label" class="rounded bg-slate-50 p-3 text-center">
        <dt class="text-sm text-slate-600">{{ count.label }}</dt>
        <dd class="text-2xl font-semibold">{{ count.value }}</dd>
      </div>
    </dl>
  </section>
</template>
