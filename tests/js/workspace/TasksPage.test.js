// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Tasks page
//  Location: tests/js/workspace/TasksPage.test.js
//
//  Filters, the KPI cards, creating / editing / deleting a task, the quick
//  status cycle, and what happens when the server refuses.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { openPage, button, text, tick } from '../helpers/behaviour.js'

const PAGE = 'Tasks/Index.vue'
const T = (id, o = {}) => ({
  id, title: `Task ${id}`, description: '', priority: 'medium', status: 'not_started', company_id: 1,
  expected_start_date: null, expected_duration_days: null, expected_end_date: null,
  actual_start_date: null, actual_duration_days: null, actual_end_date: null,
  reminder_enabled: true, completion_notes: '', is_overdue: false, is_due_today: false, ...o,
})
const TASKS = [
  T(1, { title: 'Prepare budget', status: 'in_progress', priority: 'high' }),
  T(2, { title: 'Send report', status: 'completed', priority: 'low' }),
  T(3, { title: 'Chase client', is_overdue: true, description: 'overdue invoice' }),
  T(4, { title: 'Call bank', is_due_today: true }),
]
const COUNTS = { total: 4, in_progress: 1, completed: 1, overdue: 1, due_today: 1 }
const open = (props = {}) => openPage(PAGE, { props: { tasks: TASKS, companies: [{ id: 1, name: 'Acme' }], counts: COUNTS, ...props } })
const titles = (w) => w.vm.filteredTasks.map((t) => t.id)
const reply = (body, ok = true, status = 200) => vi.fn(() => Promise.resolve({ ok, status, json: () => Promise.resolve(body) }))

beforeEach(() => { vi.stubGlobal('fetch', reply({ success: true })) })

describe('filters', () => {
  it('shows every task at first', async () => { expect(titles(await open())).toEqual([1, 2, 3, 4]) })
  it('filters by status', async () => {
    const w = await open(); w.vm.filterStatus = 'completed'
    expect(titles(w)).toEqual([2])
  })
  it('Overdue shows only overdue tasks', async () => {
    const w = await open(); w.vm.filterStatus = 'overdue'
    expect(titles(w)).toEqual([3])
  })
  it('the Due Today card shows only tasks due today', async () => {
    const w = await open()
    const card = w.findAll('div').find((d) => d.text().startsWith('Due Today') && d.classes().includes('cursor-pointer'))
    await card.trigger('click')
    expect(titles(w)).toEqual([4])
  })
  it('filters by priority', async () => {
    const w = await open(); w.vm.filterPriority = 'high'
    expect(titles(w)).toEqual([1])
  })
  it('searches title and description, ignoring capitals', async () => {
    const w = await open(); w.vm.search = 'INVOICE'
    expect(titles(w)).toEqual([3])
    w.vm.search = 'bank'
    expect(titles(w)).toEqual([4])
  })
  it('a filter with no match shows the hint', async () => {
    const w = await open(); w.vm.search = 'zzz'; await tick()
    expect(text(w)).toContain('Try adjusting the filters')
  })
  it('an empty list invites the first task', async () => {
    const w = await open({ tasks: [], counts: {} })
    expect(text(w)).toContain('add your first task')
  })
})

describe('badges', () => {
  it('a task with no delay figure shows no "NaNd early" badge', async () => {
    const w = await open()
    expect(text(w)).not.toContain('NaN')
  })
})

describe('KPI cards', () => {
  it('show the counts from the server', async () => {
    const w = await open()
    expect(w.vm.kpiCards.map((c) => c.value)).toEqual([4, 1, 1, 1, 1])
  })
})

describe('dates', () => {
  it('End date = start + duration - 1 days', async () => {
    const w = await open()
    w.vm.form.expected_start_date = '2026-03-01'; w.vm.form.expected_duration_days = 10
    w.vm.calcExpectedEnd()
    expect(w.vm.form.expected_end_date).toBe('2026-03-10')
  })
  it('works across a month end and a year end', async () => {
    const w = await open()
    w.vm.form.expected_start_date = '2026-12-30'; w.vm.form.expected_duration_days = 5
    w.vm.calcExpectedEnd()
    expect(w.vm.form.expected_end_date).toBe('2027-01-03')
  })
  it('shows the delay between expected and actual end', async () => {
    const w = await open()
    w.vm.form.expected_end_date = '2026-03-10'; w.vm.form.actual_end_date = '2026-03-14'
    expect(w.vm.computedDelay).toBe(4)
    w.vm.form.actual_end_date = '2026-03-08'
    expect(w.vm.computedDelay).toBe(-2)
    w.vm.form.actual_end_date = ''
    expect(w.vm.computedDelay).toBeNull()
  })
  it('formats a date as written, never a day early', async () => {
    const w = await open()
    expect(w.vm.formatDate('2026-03-01')).toBe('01 Mar 2026')
    expect(w.vm.formatDate('')).toBe('')
  })
})

describe('creating and editing', () => {
  it('refuses a task with no name and sends nothing', async () => {
    const w = await open(); w.vm.openModal(); await w.vm.saveTask()
    expect(w.vm.errors.title).toBeTruthy()
    expect(fetch).not.toHaveBeenCalled()
  })
  it('posts a new task as JSON and adds it on top', async () => {
    const w = await open(); w.vm.openModal(); w.vm.form.title = 'New one'
    fetch.mockImplementation(reply({ success: true, task: T(9, { title: 'New one' }) }))
    await w.vm.saveTask(); await tick()
    const [url, opt] = fetch.mock.calls[0]
    expect(url).toBe('/tasks'); expect(opt.method).toBe('POST')
    expect(opt.headers.Accept).toBe('application/json')
    expect(JSON.parse(opt.body).title).toBe('New one')
    expect(titles(w)[0]).toBe(9)
    expect(w.vm.counts.total).toBe(5)
    expect(w.vm.modal.open).toBe(false)
  })
  it('editing sends PUT to the task address and replaces it in place', async () => {
    const w = await open(); w.vm.openModal(TASKS[0])
    expect(w.vm.form.title).toBe('Prepare budget'); expect(w.vm.modal.editing).toBe(true)
    fetch.mockImplementation(reply({ success: true, task: T(1, { title: 'Budget v2', status: 'in_progress' }) }))
    await w.vm.saveTask()
    expect(fetch.mock.calls[0][0]).toBe('/tasks/1'); expect(fetch.mock.calls[0][1].method).toBe('PUT')
    expect(w.vm.filteredTasks.find((t) => t.id === 1).title).toBe('Budget v2')
    expect(w.vm.counts.total).toBe(4)
  })
  it('a refusal keeps the window open and shows the server reason', async () => {
    const w = await open(); w.vm.openModal(); w.vm.form.title = 'X'
    fetch.mockImplementation(reply({ errors: { title: ['Title too long'] } }, false, 422))
    await w.vm.saveTask(); await tick()
    expect(w.vm.modal.open).toBe(true)
    expect(w.vm.tasks).toHaveLength(4)
    expect(document.body.textContent).toContain('Title too long')
    expect(w.vm.saving).toBe(false)
  })
  it('a refusal with no reason still tells the user', async () => {
    const w = await open(); w.vm.openModal(); w.vm.form.title = 'X'
    fetch.mockImplementation(reply({}, false, 500))
    await w.vm.saveTask(); await tick()
    expect(document.body.textContent).toContain('could not be saved')
  })
  it('a dropped connection does not leave the button stuck', async () => {
    const w = await open(); w.vm.openModal(); w.vm.form.title = 'X'
    fetch.mockImplementation(() => Promise.reject(new Error('offline')))
    await w.vm.saveTask()
    expect(w.vm.saving).toBe(false); expect(w.vm.errors.form).toBeTruthy()
  })
  it('opening the window again clears old errors', async () => {
    const w = await open(); w.vm.openModal(); await w.vm.saveTask()
    expect(w.vm.errors.title).toBeTruthy()
    w.vm.openModal()
    expect(w.vm.errors.title).toBeUndefined()
  })
  it('a new task starts blank, not with the last task\'s data', async () => {
    const w = await open(); w.vm.openModal(TASKS[0]); w.vm.openModal()
    expect(w.vm.form.title).toBe(''); expect(w.vm.modal.id).toBeNull()
  })
})

describe('deleting', () => {
  it('removes the task after the server agrees', async () => {
    const w = await open(); w.vm.confirmDelete(TASKS[1]); await w.vm.deleteTask()
    expect(fetch.mock.calls[0][0]).toBe('/tasks/2'); expect(fetch.mock.calls[0][1].method).toBe('DELETE')
    expect(titles(w)).toEqual([1, 3, 4]); expect(w.vm.counts.total).toBe(3)
    expect(w.vm.deleteTarget).toBeNull()
  })
  it('keeps the task when the server refuses', async () => {
    fetch.mockImplementation(reply({}, false, 403))
    const w = await open(); w.vm.confirmDelete(TASKS[1]); await w.vm.deleteTask()
    expect(titles(w)).toEqual([1, 2, 3, 4])
  })
})

describe('quick status cycle', () => {
  it.each([['not_started', 'in_progress'], ['in_progress', 'completed'], ['completed', 'not_started'], ['cancelled', 'not_started']])('%s goes to %s', async (from, to) => {
    const w = await open({ tasks: [T(1, { status: from })] })
    await w.vm.cycleStatus(w.vm.tasks[0])
    const [url, opt] = fetch.mock.calls[0]
    expect(url).toBe('/tasks/1/status'); expect(opt.method).toBe('PATCH')
    expect(JSON.parse(opt.body)).toEqual({ status: to })
    expect(w.vm.tasks[0].status).toBe(to)
  })
  it('does not change the screen when the server refuses', async () => {
    fetch.mockImplementation(reply({}, false, 500))
    const w = await open({ tasks: [T(1)] })
    await w.vm.cycleStatus(w.vm.tasks[0])
    expect(w.vm.tasks[0].status).toBe('not_started')
  })
  it('recounts the cards after a change', async () => {
    const w = await open()
    await w.vm.cycleStatus(w.vm.tasks.find((t) => t.id === 3))
    expect(w.vm.counts.in_progress).toBe(2)
  })
})
