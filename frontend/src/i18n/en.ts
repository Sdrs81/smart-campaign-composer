// English is the master: `tr.ts` is typed against this object, so a missing or extra key fails type-check.
// Message syntax reserves { } @ | $ (vue-i18n), so none of them appears as plain text below.
// Named parameters avoid `count` and `n`, which vue-i18n reads as plural arguments.
export const en = {
  language: {
    switchTo: 'Switch language to {language}',
  },
  nav: {
    back: 'Back to campaigns',
  },
  status: {
    draft: 'Draft',
    audience_ready: 'Audience ready',
    content_ready: 'Content ready',
    approved: 'Approved',
    sending: 'Sending',
    completed: 'Completed',
    failed: 'Failed',
  },
  channel: {
    sms: 'SMS',
    email: 'Email',
  },
  deliveryStatus: {
    pending: 'Pending',
    sending: 'Sending',
    sent: 'Sent',
    failed: 'Failed',
    skipped: 'Skipped',
  },
  total: 'Total people',
  errors: {
    network: 'Could not reach the server: {reason}',
  },
  list: {
    heading: 'Campaigns',
    newCampaign: 'New campaign',
    loading: 'Loading campaigns…',
    empty: 'No campaigns yet. Create the first one.',
    loadFailed: 'Could not load campaigns: {reason}',
    pagination: 'Pagination',
    previous: 'Previous',
    next: 'Next',
    page: 'Page {page} of {last}',
  },
  brief: {
    label: 'Campaign brief',
    placeholder: 'e.g. Customers who left items in their cart this week',
    tooLong: 'Too long: at most {max} characters.',
    tooShort: 'At least {min} characters.',
    extracting: 'Extracting audience…',
    extract: 'Extract audience',
    rerun: 'Re-run extraction',
  },
  audience: {
    heading: 'Audience',
    rule: 'Rule',
    unsupported: 'Not applied to the audience (no matching field):',
  },
  composer: {
    newTitle: 'New campaign',
    title: 'Campaign #{id}',
    loading: 'Loading…',
    notExpressible: 'Not expressible: {criterion}',
    unreachable: 'The service is unreachable right now. Use the button above to try again.',
    approvedLocked: 'This campaign is approved; its audience can no longer be changed.',
    viewDashboard: 'View delivery dashboard',
  },
  content: {
    heading: 'Content',
    cancel: 'Cancel',
    generate: 'Generate content',
    generateAgain: 'Generate again',
    writing: 'Writing content…',
    cancelled: 'Cancelled. Nothing was saved.',
    repaired:
      'The first draft broke a content rule, so it was rewritten automatically. The text below is the checked version.',
    saved: 'Content checked and saved.',
    streamEnded: 'The stream ended before the content was complete.',
  },
  preview: {
    sms: 'SMS',
    email: 'Email',
    subject: 'Subject',
    writing: 'Writing…',
    noSms: 'No SMS yet.',
    noSubject: 'No subject yet.',
    noEmailBody: 'No email body yet.',
  },
  editor: {
    heading: 'Edit & preview',
    pending: 'Unsaved changes…',
    saving: 'Saving…',
    saved: 'Saved',
    failed: 'Not saved',
    locked: 'This campaign is approved; its content is locked.',
    insertVariable: 'Insert variable',
    insert: 'Insert:',
    smsText: 'SMS text',
    emailSubject: 'Email subject',
    emailBody: 'Email body',
    previewAs: 'Preview as',
    firstSample: 'First sample customer',
    noFirstName: '(no first name)',
    characters: '{amount} characters',
    emailLengths: 'Subject {subject} · body {body} characters',
  },
  counter: {
    over: '{amount} over the limit',
  },
  approve: {
    open: 'Approve campaign',
    blocked: 'Fix the content and wait for it to be saved before approving.',
    title: 'Approve and send?',
    warning: 'Sending starts right away to everyone below. This cannot be undone.',
    cancel: 'Cancel',
    confirm: 'Approve and send',
    approving: 'Approving…',
  },
  dashboard: {
    title: 'Campaign #{id} dashboard',
    finished: 'Finished',
    live: 'Live',
    connecting: 'Connecting…',
    reconnecting: 'Reconnecting…',
    lost: 'Connection lost. Reload the page to try again.',
    waiting: 'Waiting for the first update…',
    sendRate: 'Send rate',
    perSecond: '/ s',
    retries: 'Retries',
    recentErrors: 'Recent errors',
    noErrors: 'No errors so far.',
    time: 'Time',
    channel: 'Channel',
    status: 'Status',
    attempts: 'Attempts',
    error: 'Error',
    technicalDetail: 'Technical detail',
  },
  deliveryError: {
    consent_withdrawn:
      'The customer withdrew consent for this channel after the audience was fixed, so nothing was sent.',
    provider_unreachable:
      'The delivery service could not be reached or did not respond in time. Failed attempts are retried automatically.',
    provider_busy:
      'The delivery service was handling too many messages and asked us to slow down. Failed attempts are retried automatically after a short wait.',
    provider_error:
      'The delivery service had an internal error while receiving this message. Failed attempts are retried automatically.',
    retries_exhausted:
      'The delivery service stayed unavailable after several attempts, so this message was not sent.',
    outcome_unknown:
      'Outcome unknown: the delivery service did not give a clear answer after several attempts, so this message may or may not have been delivered. Check with the recipient or the provider before sending it again.',
    provider_rejected:
      'The delivery service refused this message, for example because of an invalid number or address.',
    content_invalid:
      'The message could not be sent because its text is missing or too long for the channel.',
    internal:
      'An unexpected error in our system stopped this message, so it was not sent. The software team needs to look into it.',
    unknown: 'There was a problem while sending this message.',
  },
  progress: {
    sent: 'Sent',
    failed: 'Failed',
    skipped: 'Skipped',
    waiting: 'Waiting',
    total: '{amount} total',
  },
}
