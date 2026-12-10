import type {
  ConditionValue,
  SegmentCondition,
  SegmentFieldType,
  SegmentValueShape,
} from '../api/types'

/** What the rule editor's inputs hold: text as typed, converted to a condition value only on save. */
export interface ValueDraft {
  single: string
  list: string[]
  from: string
  to: string
  days: string
}

export function emptyDraft(): ValueDraft {
  return { single: '', list: [], from: '', to: '', days: '' }
}

/** The inputs' content for a condition that is being edited. */
export function draftOf(condition: SegmentCondition): ValueDraft {
  const draft = emptyDraft()
  const { value } = condition
  if (Array.isArray(value)) {
    draft.list = value.map(String)
    draft.from = value[0] === undefined ? '' : String(value[0])
    draft.to = value[1] === undefined ? '' : String(value[1])
  } else if (value !== null) {
    draft.single = String(value)
    draft.days = String(value)
  }
  return draft
}

// Vue hands a number input's content over as a number, so a draft field can hold either; both are read as text.
function typed(raw: string | number): string {
  return String(raw).trim()
}

// A blank input is sent as null so the server answers with its own "must be …" message for the field.
function scalar(type: SegmentFieldType, raw: string): string | number | null {
  const text = typed(raw)
  if (text === '') return null
  return type === 'number' ? Number(text) : text
}

/** The value the server expects for the operator's shape. The server decides whether it is acceptable. */
export function valueOf(
  shape: SegmentValueShape,
  type: SegmentFieldType,
  draft: ValueDraft,
): ConditionValue {
  switch (shape) {
    case 'none':
      return null
    case 'single':
      return scalar(type, draft.single)
    case 'list':
      return draft.list
    case 'range':
      return [scalar(type, draft.from), scalar(type, draft.to)] as ConditionValue
    case 'days':
      return typed(draft.days) === '' ? null : Number(draft.days)
  }
}
