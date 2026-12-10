import type {
  ContentRules,
  SegmentField,
  SegmentLimits,
  SegmentOperator,
  SegmentValueShape,
} from '../../api/types'

export const LIMITS: SegmentLimits = {
  max_in_values: 50,
  min_relative_days: 1,
  max_relative_days: 365,
}

/** A field as the server describes it; only what a test cares about needs to be given. */
export function field(
  name: string,
  label: string,
  overrides: Partial<SegmentField> = {},
): SegmentField {
  return {
    name,
    label,
    type: 'enum',
    min: null,
    max: null,
    values: [],
    operators: [],
    ...overrides,
  }
}

export function operator(
  name: string,
  template: string,
  valueShape: SegmentValueShape,
  label = name,
): SegmentOperator {
  return { name, label, template, value_shape: valueShape }
}

export function segment(
  fields: SegmentField[],
  operators: SegmentOperator[],
): ContentRules['segment'] {
  return { fields, operators, limits: LIMITS }
}
