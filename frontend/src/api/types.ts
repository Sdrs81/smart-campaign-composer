// Mirrors the backend resources (CampaignResource, CampaignStats, ContentRulesController, ContentEvent).

export type CampaignStatus =
  'draft' | 'audience_ready' | 'content_ready' | 'approved' | 'sending' | 'completed' | 'failed'

export type Channel = 'sms' | 'email'

export type MessageSource = 'llm' | 'human'

export type DeliveryStatus = 'pending' | 'sending' | 'sent' | 'failed' | 'skipped'

export interface CampaignMessage {
  channel: Channel
  subject: string | null
  body: string
  source: MessageSource
}

export type ConditionValue = string | number | (string | number)[] | null

export interface SegmentCondition {
  field: string
  operator: string
  value: ConditionValue
}

export interface SegmentRule {
  version: number
  conditions: SegmentCondition[]
}

export interface SampleCustomer {
  id: number
  first_name: string | null
  last_name: string
  city: string
}

export interface AudienceCounts {
  channel_counts: Partial<Record<Channel, number>>
  unique_total: number
  sample: SampleCustomer[]
  // channel => variable => the longest value among the customers who get that channel.
  longest_values: Partial<Record<Channel, Record<string, number>>>
}

export interface Campaign {
  id: number
  brief: string
  status: CampaignStatus
  segment_rule: SegmentRule | null
  unsupported_criteria: string[] | null
  audience_counts: AudienceCounts | null
  // Present on the detail endpoint only.
  messages?: CampaignMessage[]
  created_at: string
  updated_at: string
}

export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export type SegmentFieldType = 'enum' | 'number' | 'date'

// What a condition's value looks like for an operator: none (is_null), one value, a list, a [from, to] pair
// or a number of days.
export type SegmentValueShape = 'none' | 'single' | 'list' | 'range' | 'days'

export interface SegmentField {
  name: string
  label: string
  // Maps a stored value to its Turkish name ("female" → "Kadın"); empty for most fields.
  value_labels?: Record<string, string>
  type: SegmentFieldType
  // The bounds of a number field; null for the other types.
  min: number | null
  max: number | null
  // The values an enum field accepts; empty for the other types.
  values: string[]
  // The names of the operators this field accepts.
  operators: string[]
}

export interface SegmentOperator {
  name: string
  // The name as a person picks it in the rule editor, e.g. "arasında".
  label: string
  // Holds a `{value}` placeholder, e.g. "son {value} gün içinde".
  template: string
  value_shape: SegmentValueShape
}

export interface SegmentLimits {
  max_in_values: number
  min_relative_days: number
  max_relative_days: number
}

export interface ContentRules {
  channels: Record<string, unknown>
  limits: Record<string, number>
  variables: { name: string; fallback: string }[]
  brief: { min_length: number; max_length: number }
  segment: {
    fields: SegmentField[]
    operators: SegmentOperator[]
    limits: SegmentLimits
  }
}

export interface EditableContent {
  sms: { body: string }
  email: { subject: string; body: string }
}

export interface PreviewMessage {
  channel: Channel
  subject: string | null
  body: string
  lengths: { subject: number | null; body: number }
}

export interface Preview {
  customer: { id: number | null } & Record<string, unknown>
  messages: PreviewMessage[]
}

// Mirrors App\Delivery\DeliveryErrorCode; the dashboard explains each one in plain language.
export const DELIVERY_ERROR_CODES = [
  'consent_withdrawn',
  'provider_unreachable',
  'provider_busy',
  'provider_error',
  'retries_exhausted',
  'outcome_unknown',
  'provider_rejected',
  'content_invalid',
  'internal',
] as const
export type DeliveryErrorCode = (typeof DELIVERY_ERROR_CODES)[number]

export interface DeliveryError {
  delivery_id: number
  channel: Channel
  status: DeliveryStatus
  attempts: number
  // null for a delivery stored before codes existed; an unknown string if the backend is newer.
  code: string | null
  error: string
  at: string
}

export interface CampaignStats {
  campaign_id: number
  status: CampaignStatus
  channels: Record<Channel, Record<DeliveryStatus | 'total', number>>
  send_rate_per_second: number
  total_retries: number
  recent_errors: DeliveryError[]
}

export interface ContentStreamError {
  code: string
  message: string
  errors: string[]
}

export type ContentStreamEvent =
  | { type: 'delta'; text: string }
  | { type: 'final'; sms: { body: string }; email: EditableContent['email']; repaired: boolean }
  | ({ type: 'error' } & ContentStreamError)

/** Field path (e.g. `sms.body`) to its messages, as in a 422 response. */
export type FieldErrors = Record<string, string[]>
