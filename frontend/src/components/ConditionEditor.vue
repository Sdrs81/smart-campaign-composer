<script setup lang="ts">
import { computed, reactive, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ContentRules, SegmentCondition } from '../api/types'
import { draftOf, emptyDraft, valueOf, type ValueDraft } from '../segment/conditionValue'

type ScalarSlot = 'single' | 'from' | 'to'

// A condition being changed keeps its field and operator; a new one picks them first.
const props = defineProps<{
  segment: ContentRules['segment']
  condition: SegmentCondition | null
  busy: boolean
  errors: string[]
}>()
const emit = defineEmits<{ save: [condition: SegmentCondition]; cancel: [] }>()

const { t } = useI18n()
const id = useId()

const isNew = computed(() => props.condition === null)
const fieldName = ref(props.condition?.field ?? props.segment.fields[0]?.name ?? '')
const field = computed(() =>
  props.segment.fields.find((candidate) => candidate.name === fieldName.value),
)
const operators = computed(() =>
  props.segment.operators.filter((operator) => field.value?.operators.includes(operator.name)),
)
const operatorName = ref(props.condition?.operator ?? operators.value[0]?.name ?? '')
const operator = computed(() =>
  props.segment.operators.find((candidate) => candidate.name === operatorName.value),
)
const draft = reactive<ValueDraft>(props.condition ? draftOf(props.condition) : emptyDraft())

const shape = computed(() => operator.value?.value_shape ?? 'none')
const fieldType = computed(() => field.value?.type ?? 'enum')
const slots = computed<{ key: ScalarSlot; label: string }[]>(() => {
  if (shape.value === 'single') return [{ key: 'single', label: t('rule.value') }]
  if (shape.value === 'range')
    return [
      { key: 'from', label: t('rule.from') },
      { key: 'to', label: t('rule.to') },
    ]
  return []
})

function valueLabel(value: string): string {
  return field.value?.value_labels?.[value] ?? value
}

function resetDraft(): void {
  Object.assign(draft, emptyDraft())
}

// Another field has other operators and values; another operator may want another kind of value.
watch(fieldName, () => {
  operatorName.value = operators.value[0]?.name ?? ''
  resetDraft()
})
watch(operatorName, resetDraft)

function save(): void {
  emit('save', {
    field: fieldName.value,
    operator: operatorName.value,
    value: valueOf(shape.value, fieldType.value, draft),
  })
}

const inputClass =
  'w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-sm focus:outline-2 focus:outline-indigo-600'
const labelClass = 'text-sm font-medium text-slate-700'
</script>

<template>
  <form
    class="space-y-4 rounded-lg border border-indigo-200 bg-white p-4 shadow-sm"
    :aria-label="isNew ? t('rule.add') : t('rule.edit')"
    @submit.prevent="save"
  >
    <h4 v-if="isNew" class="text-sm font-semibold text-slate-900">{{ t('rule.add') }}</h4>
    <p v-else class="text-sm font-semibold text-slate-900">
      {{ field?.label ?? fieldName }}
      <span class="font-normal text-slate-600">{{ operator?.label ?? operatorName }}</span>
    </p>

    <div v-if="isNew" class="grid gap-3 sm:grid-cols-2">
      <div class="flex flex-col gap-1">
        <label :for="`${id}-field`" :class="labelClass">{{ t('rule.field') }}</label>
        <select :id="`${id}-field`" v-model="fieldName" :class="inputClass">
          <option v-for="option in segment.fields" :key="option.name" :value="option.name">
            {{ option.label }}
          </option>
        </select>
      </div>
      <div class="flex flex-col gap-1">
        <label :for="`${id}-operator`" :class="labelClass">{{ t('rule.operator') }}</label>
        <select :id="`${id}-operator`" v-model="operatorName" :class="inputClass">
          <option v-for="option in operators" :key="option.name" :value="option.name">
            {{ option.label }}
          </option>
        </select>
      </div>
    </div>

    <p v-if="shape === 'none'" class="text-sm text-slate-600">{{ t('rule.noValue') }}</p>

    <div v-if="slots.length > 0" class="grid gap-3 sm:grid-cols-2">
      <div v-for="slot in slots" :key="slot.key" class="flex flex-col gap-1">
        <label :for="`${id}-${slot.key}`" :class="labelClass">{{ slot.label }}</label>
        <select
          v-if="fieldType === 'enum'"
          :id="`${id}-${slot.key}`"
          v-model="draft[slot.key]"
          :class="inputClass"
        >
          <option value="">—</option>
          <option v-for="value in field?.values ?? []" :key="value" :value="value">
            {{ valueLabel(value) }}
          </option>
        </select>
        <input
          v-else
          :id="`${id}-${slot.key}`"
          v-model="draft[slot.key]"
          :type="fieldType === 'date' ? 'date' : 'number'"
          :min="fieldType === 'number' ? (field?.min ?? undefined) : undefined"
          :max="fieldType === 'number' ? (field?.max ?? undefined) : undefined"
          :class="inputClass"
        />
        <p
          v-if="fieldType === 'number' && field?.min !== null && field?.max !== null"
          class="text-xs text-slate-600"
        >
          {{ t('rule.allowedRange', { min: field?.min, max: field?.max }) }}
        </p>
      </div>
    </div>

    <fieldset v-if="shape === 'list'" class="space-y-1">
      <legend :class="labelClass">
        {{ t('rule.values', { max: segment.limits.max_in_values }) }}
      </legend>
      <div
        class="flex max-h-40 flex-wrap gap-x-4 gap-y-1 overflow-y-auto rounded border border-slate-200 bg-slate-50 p-2"
      >
        <label
          v-for="value in field?.values ?? []"
          :key="value"
          class="flex items-center gap-1 text-sm"
        >
          <input v-model="draft.list" type="checkbox" :value="value" />
          {{ valueLabel(value) }}
        </label>
      </div>
    </fieldset>

    <div v-if="shape === 'days'" class="flex flex-col gap-1">
      <label :for="`${id}-days`" :class="labelClass">{{ t('rule.days') }}</label>
      <input
        :id="`${id}-days`"
        v-model="draft.days"
        type="number"
        :min="segment.limits.min_relative_days"
        :max="segment.limits.max_relative_days"
        :class="inputClass"
        class="sm:max-w-40"
      />
      <p class="text-xs text-slate-600">
        {{
          t('rule.allowedRange', {
            min: segment.limits.min_relative_days,
            max: segment.limits.max_relative_days,
          })
        }}
      </p>
    </div>

    <ul v-if="errors.length > 0" role="alert" class="list-disc pl-5 text-sm text-red-800">
      <li v-for="message in errors" :key="message">{{ message }}</li>
    </ul>

    <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
      <button
        type="button"
        class="rounded border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50 disabled:opacity-50 focus:outline-2 focus:outline-offset-2 focus:outline-indigo-600"
        :disabled="busy"
        @click="emit('cancel')"
      >
        {{ t('rule.cancel') }}
      </button>
      <button
        type="submit"
        class="rounded bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50 focus:outline-2 focus:outline-offset-2 focus:outline-indigo-600"
        :disabled="busy || operator === undefined"
      >
        {{ busy ? t('rule.saving') : t('rule.save') }}
      </button>
    </div>
  </form>
</template>
