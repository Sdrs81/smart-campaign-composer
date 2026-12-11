import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { api, ApiError } from '../../api/client'
import type { Campaign, ContentRules } from '../../api/types'
import { routes } from '../../router'
import { field, operator, segment } from '../../segment/__tests__/fixtures'
import { useCampaignStore } from '../../stores/campaign'
import CampaignComposer from '../CampaignComposer.vue'

const BRIEF = 'Sepeti terk eden altın seviye müşterilere indirim gönder'

const RULES: ContentRules = {
  channels: {},
  limits: {},
  variables: [],
  brief: { min_length: 10, max_length: 1000 },
  segment: segment(
    [
      field('loyalty_tier', 'Sadakat seviyesi', {
        values: ['bronze', 'gold', 'platinum'],
        operators: ['in'],
      }),
      field('last_cart_add_at', 'Sepete son ekleme tarihi', {
        type: 'date',
        operators: ['within_last_days'],
      }),
    ],
    [
      operator('in', '{value}', 'list', 'şunlardan biri'),
      operator('within_last_days', 'son {value} gün içinde', 'days', 'son günlerde oldu'),
    ],
  ),
}

function campaign(overrides: Partial<Campaign> = {}): Campaign {
  return {
    id: 5,
    brief: BRIEF,
    status: 'draft',
    segment_rule: null,
    unsupported_criteria: null,
    audience_counts: null,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
    ...overrides,
  }
}

const EXTRACTED = campaign({
  status: 'audience_ready',
  segment_rule: {
    version: 1,
    conditions: [
      { field: 'loyalty_tier', operator: 'in', value: ['gold', 'platinum'] },
      { field: 'last_cart_add_at', operator: 'within_last_days', value: 7 },
    ],
  },
  unsupported_criteria: ['iPhone kullananlar'],
  audience_counts: {
    channel_counts: { sms: 120, email: 90 },
    unique_total: 150,
    sample: [],
    longest_values: {},
  },
})

async function mountComposer(path: string, rules: Partial<ContentRules> = {}) {
  vi.spyOn(api, 'getContentRules').mockResolvedValue({ ...RULES, ...rules })
  const router = createRouter({ history: createMemoryHistory(), routes })
  await router.push(path)
  await router.isReady()
  const pinia = createPinia()
  const wrapper = mount(CampaignComposer, {
    props: { id: path === '/campaigns/new' ? undefined : 5 },
    global: { plugins: [pinia, router] },
  })
  await flushPromises()
  return { wrapper, router, pinia }
}

async function submitBrief(wrapper: Awaited<ReturnType<typeof mountComposer>>['wrapper']) {
  await wrapper.find('textarea').setValue(BRIEF)
  await wrapper.find('form').trigger('submit')
  await flushPromises()
}

afterEach(() => vi.restoreAllMocks())

describe('CampaignComposer', () => {
  it('counts characters against the server limit and disables a too-short brief', async () => {
    const { wrapper } = await mountComposer('/campaigns/new')

    await wrapper.find('textarea').setValue('kısa')

    expect(wrapper.text()).toContain('4 / 1000')
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined()
  })

  it('has a back button to the list beside the title', async () => {
    const { wrapper } = await mountComposer('/campaigns/new')

    const back = wrapper.find('a[aria-label="Back to campaigns"]')

    expect(back.attributes('href')).toBe('/campaigns')
    expect(back.element.nextElementSibling?.tagName).toBe('H2')
  })

  it('counts an emoji family as one character', async () => {
    const { wrapper } = await mountComposer('/campaigns/new')

    await wrapper.find('textarea').setValue('👨‍👩‍👧')

    expect(wrapper.text()).toContain('1 / 1000')
  })

  it('creates the campaign, extracts the audience and shows chips and counts', async () => {
    const create = vi.spyOn(api, 'createCampaign').mockResolvedValue(campaign())
    const extract = vi.spyOn(api, 'defineAudience').mockResolvedValue(EXTRACTED)
    const stream = vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    const { wrapper, router } = await mountComposer('/campaigns/new')

    await submitBrief(wrapper)

    expect(create).toHaveBeenCalledWith(BRIEF)
    // A first extraction sends no brief: the campaign was just created from it.
    expect(extract).toHaveBeenCalledWith(5, undefined)
    // The "new" page is replaced right after this, so the stream must start on the campaign page.
    expect(stream).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('campaign')
    const chips = wrapper.findAll('ul[aria-label="Rule"] .chip').map((chip) => chip.text())
    expect(chips).toEqual([
      'Sadakat seviyesi: gold, platinum',
      'Sepete son ekleme tarihi: son 7 gün içinde',
    ])
    expect(wrapper.text()).toContain('iPhone kullananlar')
    const counts = wrapper.findAll('dd').map((count) => count.text())
    expect(counts).toEqual(['120', '90', '150'])
  })

  it('shows the model problems on a 422 and keeps the campaign for a retry', async () => {
    vi.spyOn(api, 'createCampaign').mockResolvedValue(campaign())
    const extract = vi
      .spyOn(api, 'defineAudience')
      .mockRejectedValueOnce(
        new ApiError(
          422,
          'segment_extraction_failed',
          'The brief could not be turned into a rule.',
          {
            errors: ['conditions[1].value: must be a number'],
            unsupported_criteria: ['iPhone kullananlar'],
          },
        ),
      )
      .mockResolvedValueOnce(EXTRACTED)
    // Still streaming: ending without a final event would show the "stream ended" alert.
    const stream = vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountComposer('/campaigns/new')

    await submitBrief(wrapper)

    const alert = wrapper.find('[role="alert"]')
    expect(alert.text()).toContain('could not be turned into a rule')
    expect(alert.text()).toContain('conditions[1].value: must be a number')
    expect(alert.text()).toContain('iPhone kullananlar')
    // A failed extraction starts no generation.
    expect(stream).not.toHaveBeenCalled()

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(extract).toHaveBeenCalledTimes(2)
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.findAll('dd').map((count) => count.text())).toEqual(['120', '90', '150'])
  })

  it('tells the marketer to try again on a 503', async () => {
    vi.spyOn(api, 'createCampaign').mockResolvedValue(campaign())
    vi.spyOn(api, 'defineAudience').mockRejectedValue(
      new ApiError(503, 'llm_unavailable', 'The language model is unreachable.'),
    )
    const { wrapper } = await mountComposer('/campaigns/new')

    await submitBrief(wrapper)

    const alert = wrapper.find('[role="alert"]')
    expect(alert.text()).toContain('language model is unreachable')
    expect(alert.text()).toContain('try again')
    expect(wrapper.find('button[type="submit"]').text()).toBe('Extract audience')
  })

  it('starts the first content by itself after extracting on the campaign page, but not on a reload', async () => {
    vi.spyOn(api, 'getCampaign').mockResolvedValue(campaign())
    vi.spyOn(api, 'defineAudience').mockResolvedValue(EXTRACTED)
    const stream = vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountComposer('/campaigns/5')
    expect(stream).not.toHaveBeenCalled()

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(stream).toHaveBeenCalledOnce()
  })

  it('lets the saved brief be edited, re-runs the extraction from it and writes the content again each time', async () => {
    const editedBrief = 'Sepeti terk eden kadın müşterilere indirim gönder'
    vi.spyOn(api, 'getCampaign').mockResolvedValue(EXTRACTED)
    const extract = vi
      .spyOn(api, 'defineAudience')
      .mockResolvedValue({ ...EXTRACTED, brief: editedBrief })
    const stream = vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountComposer('/campaigns/5')
    const textarea = () => wrapper.find('textarea')
    expect(textarea().attributes('readonly')).toBeUndefined()
    expect(textarea().element.value).toBe(BRIEF)

    await textarea().setValue(editedBrief)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(extract).toHaveBeenCalledExactlyOnceWith(5, editedBrief)
    expect(stream).toHaveBeenCalledOnce()
    expect(textarea().element.value).toBe(editedBrief)

    // The content component is already on screen now; a second run must still write the text again.
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(extract).toHaveBeenCalledTimes(2)
    expect(stream).toHaveBeenCalledTimes(2)
  })

  it('keeps the edited text in the box when the re-run fails, and starts no content', async () => {
    vi.spyOn(api, 'getCampaign').mockResolvedValue(EXTRACTED)
    vi.spyOn(api, 'defineAudience').mockRejectedValue(
      new ApiError(503, 'llm_unavailable', 'Model unreachable.'),
    )
    const stream = vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountComposer('/campaigns/5')

    await wrapper.find('textarea').setValue('Yeni bir kampanya özeti yazıyorum')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('textarea').element.value).toBe('Yeni bir kampanya özeti yazıyorum')
    expect(stream).not.toHaveBeenCalled()
  })

  it('shows a saved campaign read-only and hides the button once approved', async () => {
    vi.spyOn(api, 'getCampaign').mockResolvedValue({ ...EXTRACTED, status: 'approved' })
    const { wrapper } = await mountComposer('/campaigns/5')

    expect(wrapper.find('textarea').attributes('readonly')).toBeDefined()
    expect(wrapper.find('button[type="submit"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('can no longer be changed')
    expect(wrapper.findAll('ul[aria-label="Rule"] li')).toHaveLength(2)
    expect(wrapper.find('button[aria-label^="Edit condition"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Add condition')
  })

  it('explains a brief with nothing expressible in the interface language, asks to try again and shows nothing built on the earlier brief', async () => {
    vi.spyOn(api, 'getCampaign').mockResolvedValue(EXTRACTED)
    vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    vi.spyOn(api, 'defineAudience')
      .mockRejectedValueOnce(
        new ApiError(
          422,
          'segment_extraction_failed',
          'Nothing in the brief could be expressed as a segment condition.',
          {
            errors: ['conditions: no condition could be built from the brief.'],
            unsupported_criteria: ['iPhone kullananlar'],
            nothing_expressible: true,
          },
        ),
      )
      .mockResolvedValueOnce(EXTRACTED)
    const { wrapper } = await mountComposer('/campaigns/5')
    expect(wrapper.find('#audience-heading').exists()).toBe(true)

    await wrapper.find('textarea').setValue('iPhone kullananlar')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const alert = wrapper.find('[role="alert"]')
    expect(alert.text()).toContain('None of the criteria in the brief')
    expect(alert.text()).toContain('Not expressible: iPhone kullananlar')
    expect(alert.text()).toContain('try the extraction again')
    expect(alert.text()).not.toContain('Nothing in the brief could be expressed')
    expect(alert.text()).not.toContain('no condition could be built')
    expect(wrapper.find('#audience-heading').exists()).toBe(false)
    expect(wrapper.find('button[aria-label^="Edit condition"]').exists()).toBe(false)

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('#audience-heading').exists()).toBe(true)
    expect(wrapper.text()).not.toContain('try the extraction again')
  })

  it('keeps what a refused extraction hid out of sight while the extraction is tried again', async () => {
    vi.spyOn(api, 'getCampaign').mockResolvedValue(EXTRACTED)
    vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
    let answer: (defined: typeof EXTRACTED) => void = () => undefined
    vi.spyOn(api, 'defineAudience')
      .mockRejectedValueOnce(
        new ApiError(422, 'segment_extraction_failed', 'Nothing in the brief.', {
          unsupported_criteria: ['iPhone kullananlar'],
          nothing_expressible: true,
        }),
      )
      .mockReturnValueOnce(new Promise((resolve) => (answer = resolve)))
    const { wrapper } = await mountComposer('/campaigns/5')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('#audience-heading').exists()).toBe(false)

    // The second request is out and unanswered: the earlier audience must not show up in between.
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('#audience-heading').exists()).toBe(false)
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)

    answer(EXTRACTED)
    await flushPromises()

    expect(wrapper.find('#audience-heading').exists()).toBe(true)
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })

  it('keeps the server wording for an extraction that failed for another reason and asks to try again too', async () => {
    vi.spyOn(api, 'createCampaign').mockResolvedValue(campaign())
    vi.spyOn(api, 'defineAudience').mockRejectedValue(
      new ApiError(422, 'segment_extraction_failed', 'The model answered with an invalid rule.', {
        errors: ['conditions[0].value: must be a list.'],
        nothing_expressible: false,
      }),
    )
    const { wrapper } = await mountComposer('/campaigns/new')

    await submitBrief(wrapper)

    const alert = wrapper.find('[role="alert"]')
    expect(alert.text()).toContain('The model answered with an invalid rule.')
    expect(alert.text()).toContain('conditions[0].value: must be a list.')
    expect(alert.text()).toContain('try the extraction again')
  })

  describe('editing the rule', () => {
    const buttonNamed = (
      wrapper: Awaited<ReturnType<typeof mountComposer>>['wrapper'],
      name: string,
    ) => wrapper.findAll('button').find((button) => button.attributes('aria-label') === name)

    async function openEditable() {
      vi.spyOn(api, 'getCampaign').mockResolvedValue(EXTRACTED)
      const stream = vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
      const mounted = await mountComposer('/campaigns/5')
      return { ...mounted, stream }
    }

    it('removes a condition after a confirmation, then writes the content again', async () => {
      const update = vi.spyOn(api, 'updateAudienceRule').mockResolvedValue({
        ...EXTRACTED,
        segment_rule: { version: 1, conditions: [EXTRACTED.segment_rule!.conditions[1]!] },
      })
      const { wrapper, stream } = await openEditable()

      await buttonNamed(wrapper, 'Remove condition: Sadakat seviyesi: gold, platinum')!.trigger(
        'click',
      )
      expect(update).not.toHaveBeenCalled()
      await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Yes, remove')!
        .trigger('click')
      await flushPromises()

      expect(update).toHaveBeenCalledExactlyOnceWith(5, {
        version: 1,
        conditions: [{ field: 'last_cart_add_at', operator: 'within_last_days', value: 7 }],
      })
      expect(wrapper.findAll('ul[aria-label="Rule"] .chip')).toHaveLength(1)
      expect(stream).toHaveBeenCalledOnce()
    })

    it('does not let the last condition be removed', async () => {
      const single = {
        ...EXTRACTED,
        segment_rule: { version: 1, conditions: [EXTRACTED.segment_rule!.conditions[0]!] },
      }
      vi.spyOn(api, 'getCampaign').mockResolvedValue(single)
      const { wrapper } = await mountComposer('/campaigns/5')

      const remove = buttonNamed(wrapper, 'Remove condition: Sadakat seviyesi: gold, platinum')!

      expect(remove.attributes('disabled')).toBeDefined()
      expect(wrapper.text()).toContain('A rule needs at least one condition.')
    })

    it('changes a value and sends the whole rule', async () => {
      const update = vi.spyOn(api, 'updateAudienceRule').mockResolvedValue(EXTRACTED)
      const { wrapper } = await openEditable()

      await buttonNamed(
        wrapper,
        'Edit condition: Sepete son ekleme tarihi: son 7 gün içinde',
      )!.trigger('click')
      await wrapper.find('input[type="number"]').setValue('14')
      await wrapper.find('form[aria-label="Edit"]').trigger('submit')
      await flushPromises()

      expect(update).toHaveBeenCalledExactlyOnceWith(5, {
        version: 1,
        conditions: [
          { field: 'loyalty_tier', operator: 'in', value: ['gold', 'platinum'] },
          { field: 'last_cart_add_at', operator: 'within_last_days', value: 14 },
        ],
      })
      expect(wrapper.find('form[aria-label="Edit"]').exists()).toBe(false)
    })

    it('adds a condition from the registry fields and operators', async () => {
      const update = vi.spyOn(api, 'updateAudienceRule').mockResolvedValue(EXTRACTED)
      const { wrapper } = await openEditable()

      await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Add condition')!
        .trigger('click')
      const form = wrapper.find('form[aria-label="Add condition"]')
      await form.findAll('select')[0]!.setValue('last_cart_add_at')
      await form.find('input[type="number"]').setValue('30')
      await form.trigger('submit')
      await flushPromises()

      expect(update).toHaveBeenCalledOnce()
      expect(update.mock.calls[0]![1].conditions[2]).toEqual({
        field: 'last_cart_add_at',
        operator: 'within_last_days',
        value: 30,
      })
    })

    it('shows a problem of the eleventh condition only beside the eleventh', async () => {
      const condition = EXTRACTED.segment_rule!.conditions[1]!
      vi.spyOn(api, 'getCampaign').mockResolvedValue({
        ...EXTRACTED,
        segment_rule: { version: 1, conditions: Array.from({ length: 11 }, () => condition) },
      })
      vi.spyOn(api, 'updateAudienceRule').mockRejectedValue(
        new ApiError(422, 'validation_failed', 'The given data was invalid.', {
          errors: { 'conditions[10].value': ['must be a whole number of days.'] },
        }),
      )
      vi.spyOn(api, 'streamContent').mockReturnValue(new Promise(() => undefined))
      const { wrapper } = await mountComposer('/campaigns/5')

      const edits = wrapper.findAll('button[aria-label^="Edit condition"]')
      await edits[1]!.trigger('click')
      await wrapper.find('form[aria-label="Edit"]').trigger('submit')
      await flushPromises()

      // The save failed on condition 10, so the open editor of condition 1 shows nothing of it.
      expect(wrapper.find('form[aria-label="Edit"] [role="alert"]').exists()).toBe(false)
    })

    it('keeps an open editor when the campaign is read again with the same rule', async () => {
      const { wrapper, pinia } = await openEditable()
      await buttonNamed(wrapper, 'Edit condition: Sadakat seviyesi: gold, platinum')!.trigger(
        'click',
      )
      expect(wrapper.find('form[aria-label="Edit"]').exists()).toBe(true)

      // What happens when the text has been written: the same campaign, as a new object.
      vi.spyOn(api, 'getCampaign').mockResolvedValue(structuredClone(EXTRACTED))
      await useCampaignStore(pinia).reloadCurrent()
      await flushPromises()

      expect(wrapper.find('form[aria-label="Edit"]').exists()).toBe(true)
    })

    describe('when the audience is extracted again', () => {
      async function extractAgain() {
        const other = EXTRACTED.segment_rule!.conditions[1]!
        vi.spyOn(api, 'defineAudience').mockResolvedValue({
          ...EXTRACTED,
          segment_rule: { version: 1, conditions: [other, other] },
        })
        const { wrapper } = await openEditable()
        const submitBrief = async () => {
          await wrapper.find('form').trigger('submit')
          await flushPromises()
        }
        return { wrapper, submitBrief }
      }

      it('drops an open removal question', async () => {
        const { wrapper, submitBrief } = await extractAgain()

        await buttonNamed(wrapper, 'Remove condition: Sadakat seviyesi: gold, platinum')!.trigger(
          'click',
        )
        expect(wrapper.text()).toContain('Remove this condition?')
        await submitBrief()

        expect(wrapper.text()).not.toContain('Remove this condition?')
      })

      it('drops an open editor', async () => {
        const { wrapper, submitBrief } = await extractAgain()

        await buttonNamed(wrapper, 'Edit condition: Sadakat seviyesi: gold, platinum')!.trigger(
          'click',
        )
        expect(wrapper.find('form[aria-label="Edit"]').exists()).toBe(true)
        await submitBrief()

        expect(wrapper.find('form[aria-label="Edit"]').exists()).toBe(false)
      })
    })

    it('names the condition a failed removal is about when no editor is open', async () => {
      vi.spyOn(api, 'updateAudienceRule').mockRejectedValue(
        new ApiError(422, 'validation_failed', 'The given data was invalid.', {
          errors: { 'conditions[0].value': ['must be one of: female, male.'] },
        }),
      )
      const { wrapper } = await openEditable()

      await buttonNamed(
        wrapper,
        'Remove condition: Sepete son ekleme tarihi: son 7 gün içinde',
      )!.trigger('click')
      await wrapper
        .findAll('button')
        .find((button) => button.text() === 'Yes, remove')!
        .trigger('click')
      await flushPromises()

      const alert = wrapper.find('[role="alert"]')
      expect(alert.text()).toContain('must be one of: female, male.')
      expect(alert.text()).toContain('Sadakat seviyesi')
    })

    it('shows the server problem beside the condition and keeps the editor open', async () => {
      vi.spyOn(api, 'updateAudienceRule').mockRejectedValue(
        new ApiError(422, 'validation_failed', 'The given data was invalid.', {
          errors: {
            'conditions[1].value': ['must be a whole number of days from 1-365, got 999.'],
          },
        }),
      )
      const { wrapper, stream } = await openEditable()

      await buttonNamed(
        wrapper,
        'Edit condition: Sepete son ekleme tarihi: son 7 gün içinde',
      )!.trigger('click')
      await wrapper.find('input[type="number"]').setValue('999')
      await wrapper.find('form[aria-label="Edit"]').trigger('submit')
      await flushPromises()

      const form = wrapper.find('form[aria-label="Edit"]')
      expect(form.find('[role="alert"]').text()).toContain('from 1-365')
      expect(stream).not.toHaveBeenCalled()
      // The same message is not repeated below the list.
      expect(wrapper.findAll('[role="alert"]')).toHaveLength(1)
    })
  })

  it('approves from the confirmation and moves on to the dashboard', async () => {
    // Regression: the page used to swap the campaign to "approved" first, which removed the dialog
    // before it could report the approval, so nobody navigated.
    const ready: Campaign = {
      ...EXTRACTED,
      status: 'content_ready',
      messages: [
        { channel: 'sms', subject: null, body: 'Merhaba!', source: 'llm' },
        { channel: 'email', subject: 'Konu', body: 'Gövde', source: 'llm' },
      ],
    }
    vi.spyOn(api, 'getCampaign').mockResolvedValue(ready)
    vi.spyOn(api, 'previewCampaign').mockResolvedValue({ customer: { id: null }, messages: [] })
    const approve = vi
      .spyOn(api, 'approveCampaign')
      .mockResolvedValue({ ...ready, status: 'approved' })
    const { wrapper, router } = await mountComposer('/campaigns/5', {
      limits: { sms_body_max: 160, email_subject_max: 80, email_body_max: 2000 },
    })

    const open = wrapper.findAll('button').find((button) => button.text() === 'Approve campaign')!
    await open.trigger('click')
    const confirm = wrapper
      .findAll('button')
      .find((button) => button.text() === 'Approve and send')!
    await confirm.trigger('click')
    await flushPromises()

    expect(approve).toHaveBeenCalledExactlyOnceWith(5)
    // The dashboard page is a lazy import, so the navigation finishes a moment after the click.
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('campaign-dashboard'))
    expect(router.currentRoute.value.params.id).toBe('5')
  })
})
