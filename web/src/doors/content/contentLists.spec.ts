import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { mountUi } from '@/test/mount'
import { useContentLabels } from './content'
import { useContentListsStore } from './contentListsStore'

/*
 * P4 run 3 (V4): the formats and genres writers choose from come from the content lists. A hidden
 * option is not offered for a new choice but stays (named) on a story that has it; Discover's
 * filters show the visible options and those a published story still uses.
 */
vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ContentListsIndex: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const item = (
  code: string,
  nameEn: string,
  nameEs: string,
  over: Record<string, unknown> = {},
) => ({
  code,
  nameEn,
  nameEs,
  builtin: true,
  hidden: false,
  inUse: false,
  ...over,
})

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
  vi.mocked(api.v1ContentListsIndex).mockResolvedValue(
    reply(200, {
      data: {
        formats: [
          item('series', 'Series', 'Serie'),
          item('vertical', 'Vertical', 'Vertical', { hidden: true }),
          item('podcast', 'Podcast', 'Pódcast', { builtin: false }),
        ],
        genres: [
          item('drama', 'Drama', 'Drama'),
          item('telenovela', 'Telenovela', 'Telenovela', {
            builtin: false,
            hidden: true,
            inUse: true,
          }),
          item('western', 'Western', 'Wéstern', { hidden: true }),
        ],
      },
    }),
  )
})

async function labels(locale: 'en' | 'es' = 'en') {
  let out!: ReturnType<typeof useContentLabels>
  mountUi(
    defineComponent({
      setup() {
        out = useContentLabels()
        return () => h('div')
      },
    }),
    {},
    locale,
  )
  await flushPromises()
  return out
}

describe('content lists for writers and Discover (V4)', () => {
  it('a hidden option is not offered for a new story, but stays on a story that has it', async () => {
    const l = await labels()
    expect(l.options('format').map((o) => o.value)).toEqual(['series', 'podcast'])
    expect(l.options('format', 'vertical').map((o) => o.value)).toEqual([
      'series',
      'vertical',
      'podcast',
    ])
    // Its name is still shown where it is used.
    expect(l.format('vertical')).toBe('Vertical')
  })

  it("Discover's filters: the visible options and those still in use", async () => {
    const l = await labels()
    expect(l.filterOptions('genre').map((o) => o.value)).toEqual(['drama', 'telenovela'])
  })

  it('names an added option in the current language; loads the lists once', async () => {
    const l = await labels('es')
    expect(l.format('podcast')).toBe('Pódcast')
    expect(l.line({ format: 'podcast', genre: 'western', language: null })).toBe(
      'Pódcast · Wéstern',
    )
    await labels('es')
    expect(api.v1ContentListsIndex).toHaveBeenCalledTimes(1)
    expect(useContentListsStore().loaded).toBe(true)
  })
})
