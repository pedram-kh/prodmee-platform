import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import type { EventResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import AgendaList from './AgendaList.vue'
import CalendarPage from './CalendarPage.vue'
import EventDialog from './EventDialog.vue'

/* CH-010 Part B: the calendar on the web (T5a–T5f; P3, P10; K1 is the API's). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1EventsIndex: vi.fn(),
  v1EventsStore: vi.fn(),
  v1EventsUpdate: vi.fn(),
  v1EventsShow: vi.fn(),
  v1EventsInviteesUpdate: vi.fn(),
  v1CompanyMembersIndex: vi.fn(),
  v1ProjectsIndex: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

function event(over: Partial<EventResource> = {}): EventResource {
  return {
    id: 'e1',
    title: 'Shoot day',
    type: 'shoot',
    personal: false,
    project: { id: 'p1', title: 'Night Shift', archived: false },
    allDay: true,
    startsOn: '2027-03-10',
    endsOn: null,
    startsAt: null,
    endsAt: null,
    invitees: [],
    createdBy: { id: 'u1', name: 'Ana García', photo: null },
    createdAt: '2027-03-01T10:00:00Z',
    updatedAt: '2027-03-01T10:00:00Z',
    can: { update: true, delete: true, invite: true },
    ...over,
  } as EventResource
}

function phone(on: boolean) {
  vi.stubGlobal('matchMedia', (query: string) => ({
    matches: on && query === '(max-width: 760px)',
    media: query,
    addEventListener: () => {},
    removeEventListener: () => {},
  }))
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany(ACME)
  const company = useCompanyStore()
  company.companies = [{ id: ACME, name: 'Acme Films', role: 'member' }] as never
  company.select(ACME)
  useAuthStore().user = { id: 'u1', name: 'Ana García', timeZone: 'Europe/Madrid' } as never
  vi.clearAllMocks()
  phone(false)
  vi.mocked(api.v1EventsIndex).mockResolvedValue(reply(200, { data: [event()], tasks: [] }))
  vi.mocked(api.v1CompanyMembersIndex).mockResolvedValue(
    reply(200, {
      data: [
        { status: 'active', role: 'member', user: { id: 'u1', name: 'Ana García' } },
        { status: 'active', role: 'external', user: { id: 'u3', name: 'Ext Person' } },
      ],
    }),
  )
  vi.mocked(api.v1ProjectsIndex).mockResolvedValue(
    reply(200, {
      data: [{ id: 'p1', title: 'Night Shift', audience: 'internal', archivedAt: null }],
    }),
  )
})

async function mountPage(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/calendar', component: CalendarPage }],
  })
  await router.push(path)
  const host = document.createElement('div')
  document.body.appendChild(host)
  const wrapper = mount(
    { render: () => h(CalendarPage) },
    { attachTo: host, global: { plugins: [createAppI18n('en'), router] } },
  )
  await flushPromises()
  return { wrapper, router }
}

describe('CalendarPage', () => {
  it("asks for the month view's six weeks, then the week (Monday first) and the day; filters in the address", async () => {
    const { wrapper, router } = await mountPage('/calendar?day=2027-03-10')
    expect(api.v1EventsIndex).toHaveBeenLastCalledWith({ from: '2027-03-01', to: '2027-04-11' })
    expect(wrapper.get('[data-test="calendar-day-2027-03-10"]').text()).toContain('Shoot day')
    expect(wrapper.get('[data-test="calendar-title"]').text()).toBe('March 2027')
    await router.replace('/calendar?day=2027-03-10&view=week&filter=mine')
    await flushPromises()
    expect(api.v1EventsIndex).toHaveBeenLastCalledWith({
      from: '2027-03-08',
      to: '2027-03-14',
      'filter[mine]': 'true',
    })
    await router.replace('/calendar?day=2027-03-10&view=day&filter=p1')
    await flushPromises()
    expect(api.v1EventsIndex).toHaveBeenLastCalledWith({
      from: '2027-03-10',
      to: '2027-03-10',
      'filter[project]': 'p1',
    })
    await expectNoA11yViolations(wrapper.element)
  })

  it('the tasks layer asks for due dates and is remembered on this device', async () => {
    const { wrapper } = await mountPage('/calendar?day=2027-03-10')
    await wrapper.get('[data-test="calendar-tasks-layer"] input').setValue(true)
    await flushPromises()
    expect(api.v1EventsIndex).toHaveBeenLastCalledWith({
      from: '2027-03-01',
      to: '2027-04-11',
      withTasks: 'true',
    })
    expect(localStorage.getItem('prodmee.calendar.tasks')).toBe('1')
  })

  // CH-011 X4 (Pedram 2026-12-06): from the month a new event is a one-hour timed event (10:00 on a
  // day that is not today), "All day" a tick box; it was all day (T5b).
  it("a day's number opens a new one-hour event at 10:00 on that day; the filter's project is preset", async () => {
    const { wrapper } = await mountPage('/calendar?day=2027-03-10&filter=p1')
    await wrapper
      .get('[data-test="calendar-day-2027-03-12"] [data-test="calendar-add-day"]')
      .trigger('click')
    await flushPromises()
    const value = (test: string) =>
      (document.querySelector(`[data-test="${test}"]`) as HTMLInputElement).value
    expect(value('event-start-day')).toBe('2027-03-12')
    expect(value('event-start-time')).toBe('10:00')
    expect(value('event-end-day')).toBe('2027-03-12')
    expect(value('event-end-time')).toBe('11:00')
    expect(
      (document.querySelector('[data-test="event-all-day"] input') as HTMLInputElement).checked,
    ).toBe(false)
    expect((document.querySelector('[data-test="event-project"]') as HTMLSelectElement).value).toBe(
      'p1',
    )
  })

  it('X4: a click anywhere in a day cell adds an event that day; a click on its event opens it', async () => {
    vi.mocked(api.v1EventsShow).mockResolvedValue(reply(200, { data: event() }))
    const { wrapper, router } = await mountPage('/calendar?day=2027-03-10')
    const cell = wrapper.get('[data-test="calendar-day-2027-03-10"]')
    await cell.get('[data-test="event-chip"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.event).toBe('e1')
    await router.replace('/calendar?day=2027-03-10')
    await flushPromises()
    await wrapper.get('[data-test="calendar-day-2027-03-20"]').trigger('click')
    await flushPromises()
    expect(
      (document.querySelector('[data-test="event-start-day"]') as HTMLInputElement).value,
    ).toBe('2027-03-20')
  })

  it('on a phone, the month as an agenda of the days that have something', async () => {
    phone(true)
    const { wrapper } = await mountPage('/calendar?day=2027-03-10&view=week')
    expect(api.v1EventsIndex).toHaveBeenLastCalledWith({ from: '2027-03-01', to: '2027-03-31' })
    expect(wrapper.find('[data-test="calendar-views"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-test^="agenda-"]').map((x) => x.attributes('data-test'))).toEqual(
      ['agenda-2027-03-10'],
    )
  })
})

describe('EventDialog', () => {
  const props = {
    eventId: null,
    draft: { day: '2027-03-28', minutes: 600, projectId: null },
    people: [{ value: 'u2', label: 'Bea Ruiz' }],
    projects: [{ value: 'p1', label: 'Night Shift' }],
  }

  it("a new timed event is sent as instants of the person's zone (Madrid on its DST day), personal by default", async () => {
    vi.mocked(api.v1EventsStore).mockResolvedValue(reply(201, { data: event({ id: 'e9' }) }))
    const wrapper = mountUi(EventDialog, { props })
    await flushPromises()
    const title = document.querySelector('[data-test="event-title"]') as HTMLInputElement
    title.value = 'Call'
    title.dispatchEvent(new Event('input'))
    expect(document.querySelector('[data-test="event-zone"]')!.textContent).toContain(
      'Europe/Madrid',
    )
    ;(document.querySelector('[data-test="event-save"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(api.v1EventsStore).toHaveBeenCalledWith({
      title: 'Call',
      type: 'other',
      projectId: null,
      allDay: false,
      startsAt: '2027-03-28T08:00:00Z',
      endsAt: '2027-03-28T09:00:00Z',
      invitees: [],
    })
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('someone who may not change an event reads it: no form, no Delete', async () => {
    vi.mocked(api.v1EventsShow).mockResolvedValue(
      reply(200, { data: event({ can: { update: false, delete: false, invite: false } }) }),
    )
    mountUi(EventDialog, { props: { ...props, eventId: 'e1', draft: null } })
    await flushPromises()
    expect(document.querySelector('[data-test="event-facts"]')!.textContent).toContain(
      'Night Shift',
    )
    expect(document.querySelector('[data-test="event-title"]')).toBeNull()
    expect(document.querySelector('[data-test="event-delete"]')).toBeNull()
  })
})

describe('AgendaList', () => {
  it("lists a timed event on its day in the person's zone, not the UTC day", () => {
    useAuthStore().user = { id: 'u1', name: 'Ana', timeZone: 'America/Mexico_City' } as never
    const late = event({
      id: 'e2',
      title: 'Late call',
      allDay: false,
      startsOn: null,
      startsAt: '2027-03-11T05:30:00Z',
      endsAt: '2027-03-11T06:00:00Z',
    })
    const wrapper = mountUi(AgendaList, {
      props: {
        from: '2027-03-01',
        to: '2027-03-31',
        today: '2027-03-01',
        events: [late],
        tasks: [],
      },
    })
    expect(wrapper.findAll('[data-test^="agenda-"]').map((x) => x.attributes('data-test'))).toEqual(
      ['agenda-2027-03-10'],
    )
  })
})
