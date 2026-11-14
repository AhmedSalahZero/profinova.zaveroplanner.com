// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Projects list and Project detail
//  Location: tests/js/workspace/ProjectsPages.test.js
//
//  Creating / editing / deleting projects, cost rates, tasks, time logs,
//  expenses, progress maths, and what happens when the server refuses.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { openPage, text, tick } from '../helpers/behaviour.js'

const reply = (body = {}, ok = true, status = 200) => vi.fn(() => Promise.resolve({ ok, status, json: () => Promise.resolve(body) }))
const COMPANY = { id: 7, name: 'Acme', currency: 'EGP' }
const USERS = [{ id: 1, name: 'Sara' }, { id: 2, name: 'Omar' }]
let reload
beforeEach(() => {
  vi.stubGlobal('fetch', reply())
  vi.spyOn(window, 'alert').mockImplementation(() => {})
  vi.spyOn(window, 'confirm').mockReturnValue(true)
  reload = vi.fn()
  Object.defineProperty(window, 'location', { value: { ...window.location, reload }, writable: true, configurable: true })
})

// ───────────────────────── Projects list ─────────────────────────────────
const P = (id, o = {}) => ({ id, name: `Project ${id}`, description: '', phase: '', status: 'in_progress', start_date: '2026-03-01', end_date: '2026-06-30', currency: 'EGP', progress: 40, ...o })
const openIndex = (props = {}) => openPage('Projects/Index.vue', { props: { company: COMPANY, projects: [P(1), P(2, { status: 'completed' })], companyUsers: USERS, costRates: {}, ...props } })

describe('Projects list', () => {
  it('opens without errors', async () => { const w = await openIndex(); expect(w.problems).toEqual([]); expect(text(w)).toContain('Project 1') })

  it('a new project uses the COMPANY currency, not a made-up dollar', async () => {
    const w = await openIndex(); w.vm.openCreateModal()
    expect(w.vm.form.currency).toBe('EGP')
  })
  it('falls back to EGP when the company has no currency', async () => {
    const w = await openIndex({ company: { id: 7, name: 'Acme' } }); w.vm.openCreateModal()
    expect(w.vm.form.currency).toBe('EGP')
  })
  it('editing loads the project\'s own details', async () => {
    const w = await openIndex(); w.vm.openEditModal(P(1, { description: 'd', phase: 'Phase A', currency: 'USD' }))
    expect(w.vm.form).toMatchObject({ name: 'Project 1', phase: 'Phase A', currency: 'USD', start_date: '2026-03-01' })
  })
  it('does nothing without a name', async () => {
    const w = await openIndex(); w.vm.openCreateModal(); await w.vm.saveProject()
    expect(fetch).not.toHaveBeenCalled()
  })
  it('creates with POST to the company\'s projects address and reloads', async () => {
    const w = await openIndex(); w.vm.openCreateModal(); w.vm.form.name = 'Rollout'
    await w.vm.saveProject()
    const [url, opt] = fetch.mock.calls[0]
    expect(url).toBe('/companies/7/projects'); expect(opt.method).toBe('POST')
    expect(opt.headers.Accept).toBe('application/json')
    expect(JSON.parse(opt.body).name).toBe('Rollout')
    expect(reload).toHaveBeenCalled(); expect(w.vm.showProjectModal).toBe(false)
  })
  it('editing uses PUT on the project\'s address', async () => {
    const w = await openIndex(); w.vm.openEditModal(P(2)); await w.vm.saveProject()
    expect(fetch.mock.calls[0][0]).toBe('/companies/7/projects/2'); expect(fetch.mock.calls[0][1].method).toBe('PUT')
  })
  it('a refused save warns, keeps the window open and does not reload', async () => {
    fetch.mockImplementation(reply({}, false, 422))
    const w = await openIndex(); w.vm.openCreateModal(); w.vm.form.name = 'X'
    await w.vm.saveProject()
    expect(window.alert).toHaveBeenCalled(); expect(reload).not.toHaveBeenCalled()
    expect(w.vm.showProjectModal).toBe(true); expect(w.vm.saving).toBe(false)
  })
  it('deletes with DELETE then reloads', async () => {
    const w = await openIndex(); w.vm.confirmDelete(P(2)); await w.vm.deleteProject()
    expect(fetch.mock.calls[0][0]).toBe('/companies/7/projects/2'); expect(fetch.mock.calls[0][1].method).toBe('DELETE')
    expect(reload).toHaveBeenCalled()
  })
  it('a refused delete warns and does not reload as if it worked', async () => {
    fetch.mockImplementation(reply({}, false, 403))
    const w = await openIndex(); w.vm.confirmDelete(P(2)); await w.vm.deleteProject()
    expect(window.alert).toHaveBeenCalled(); expect(reload).not.toHaveBeenCalled()
  })
  it('cost-rate window lists everyone, filled from saved rates', async () => {
    const w = await openIndex({ costRates: { 1: { hourly_rate: 50, daily_rate: 400, currency: 'EGP' } } })
    w.vm.openCostRatesModal()
    expect(w.vm.rateForm[1]).toEqual({ hourly_rate: 50, daily_rate: 400, currency: 'EGP' })
    expect(w.vm.rateForm[2]).toEqual({ hourly_rate: '', daily_rate: '', currency: 'EGP' })
  })
  it('saving cost rates sends blanks as null and shows a message', async () => {
    const w = await openIndex(); w.vm.openCostRatesModal(); w.vm.rateForm[1].hourly_rate = 60
    await w.vm.saveCostRates()
    const [url, opt] = fetch.mock.calls[0]
    expect(url).toBe('/companies/7/projects/cost-rates')
    expect(JSON.parse(opt.body).rates).toEqual([
      { user_id: 1, hourly_rate: 60, daily_rate: null, currency: 'EGP' },
      { user_id: 2, hourly_rate: null, daily_rate: null, currency: 'EGP' }])
    expect(w.vm.flash).toBe('Cost rates saved.'); expect(w.vm.showCostRatesModal).toBe(false)
  })
  it('refused cost rates are not announced as saved', async () => {
    fetch.mockImplementation(reply({}, false, 500))
    const w = await openIndex(); w.vm.openCostRatesModal(); await w.vm.saveCostRates()
    expect(w.vm.flash).toBeNull(); expect(window.alert).toHaveBeenCalled()
  })
  it('dates show as written and statuses have names', async () => {
    const w = await openIndex()
    expect(w.vm.fmtDate('2026-03-01')).toBe('01 Mar 2026')
    expect(w.vm.statusLabel('on_hold')).toBe('On Hold'); expect(w.vm.statusLabel('weird')).toBe('weird')
  })
})

// ───────────────────────── Project detail ────────────────────────────────
const TASK = (id, o = {}) => ({ id, name: `Task ${id}`, description: '', status: 'not_started', priority: 'medium', estimated_days: 5, start_date: '2026-03-01', due_date: '2026-03-10', progress_pct: 0, depends_on_task_id: null, assignees: [{ id: 1, name: 'Sara' }], logs: [], total_hours: 0, order: id, ...o })
const PROJECT = (o = {}) => ({ id: 3, name: 'Rollout', status: 'in_progress', currency: 'EGP', tasks: [TASK(1, { status: 'completed', progress_pct: 100, total_hours: 8 }), TASK(2, { status: 'in_progress', progress_pct: 50, total_hours: 4 }), TASK(3)], expenses: [], total_internal_cost: 1000, total_external_cost: 500, total_project_cost: 1500, ...o })
const openShow = (project = PROJECT()) => openPage('Projects/Show.vue', { props: { company: COMPANY, project, companyUsers: USERS } })
const BASE = '/companies/7/projects/3'

describe('Project detail', () => {
  it('opens without errors', async () => { const w = await openShow(); expect(w.problems).toEqual([]) })
  it('counts done tasks, hours and overall progress', async () => {
    const w = await openShow()
    expect(w.vm.doneTasks).toBe(1); expect(w.vm.totalHours).toBe(12); expect(w.vm.overallProgress).toBe(50)
  })
  it('overall progress is 0 with no tasks', async () => {
    const w = await openShow(PROJECT({ tasks: [] })); expect(w.vm.overallProgress).toBe(0)
  })
  it('groups tasks into board columns', async () => {
    const w = await openShow()
    expect(w.vm.tasksByStatus('completed').map((t) => t.id)).toEqual([1]); expect(w.vm.tasksByStatus('blocked')).toEqual([])
  })
  it('opening a task twice collapses it', async () => {
    const w = await openShow(); w.vm.toggleTask(2); expect(w.vm.expandedTasks).toEqual([2]); w.vm.toggleTask(2); expect(w.vm.expandedTasks).toEqual([])
  })
  it('assignees toggle on and off', async () => {
    const w = await openShow(); w.vm.toggleAssignee(2); w.vm.toggleAssignee(1)
    expect(w.vm.taskForm.assignee_ids).toEqual([2, 1])
    w.vm.toggleAssignee(2); expect(w.vm.taskForm.assignee_ids).toEqual([1])
  })
  it('a task due today is not overdue; yesterday is', async () => {
    const w = await openShow(); const t = w.vm.todayLocal()
    expect(w.vm.isOverdue(t, 'in_progress')).toBe(false)
    expect(w.vm.isOverdue('2000-01-01', 'in_progress')).toBe(true)
    expect(w.vm.isOverdue('2000-01-01', 'completed')).toBe(false)
    expect(w.vm.isOverdue(null, 'in_progress')).toBe(false)
  })
  it('today\'s date is the local day', async () => {
    const w = await openShow(); const n = new Date()
    expect(w.vm.todayLocal()).toBe(`${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}-${String(n.getDate()).padStart(2, '0')}`)
  })
  it('money uses the project currency', async () => {
    const w = await openShow(PROJECT({ currency: 'USD' })); expect(w.vm.fmtMoney(1500)).toBe('$1,500')
    expect(w.vm.fmtMoney(null)).toBe('$0')
  })
  it('formats dates without shifting the day', async () => { const w = await openShow(); expect(w.vm.fmtDate('2026-03-01')).toBe('01 Mar 2026') })

  describe('tasks', () => {
    it('does not send a nameless task', async () => { const w = await openShow(); await w.vm.saveTask(); expect(fetch).not.toHaveBeenCalled() })
    it('creates a task, closes the window, then refreshes', async () => {
      fetch.mockImplementation(reply({ ...PROJECT({ name: 'Rollout v2' }) }))
      const w = await openShow(); w.vm.showAddTaskModal = true; w.vm.taskForm.name = 'Draft'
      await w.vm.saveTask(); await tick()
      expect(fetch.mock.calls[0][0]).toBe(`${BASE}/tasks`); expect(fetch.mock.calls[0][1].method).toBe('POST')
      expect(fetch.mock.calls[1][0]).toBe(`${BASE}/refresh`)
      expect(w.vm.showAddTaskModal).toBe(false); expect(w.vm.project.name).toBe('Rollout v2')
    })
    it('editing sends PUT to the task', async () => {
      const w = await openShow(); w.vm.openEditTask(w.vm.project.tasks[1]); await w.vm.saveTask()
      expect(fetch.mock.calls[0][0]).toBe(`${BASE}/tasks/2`); expect(fetch.mock.calls[0][1].method).toBe('PUT')
    })
    it('a refused task save warns and keeps the form', async () => {
      fetch.mockImplementation(reply({}, false, 422))
      const w = await openShow(); w.vm.showAddTaskModal = true; w.vm.taskForm.name = 'Draft'
      await w.vm.saveTask()
      expect(window.alert).toHaveBeenCalled(); expect(w.vm.showAddTaskModal).toBe(true); expect(w.vm.taskForm.name).toBe('Draft')
      expect(fetch).toHaveBeenCalledTimes(1)
    })
    it('delete asks first and does nothing on No', async () => {
      window.confirm.mockReturnValue(false)
      const w = await openShow(); await w.vm.deleteTask(1); expect(fetch).not.toHaveBeenCalled()
    })
    it('delete sends DELETE then refreshes', async () => {
      const w = await openShow(); await w.vm.deleteTask(1)
      expect(fetch.mock.calls[0][1].method).toBe('DELETE'); expect(fetch.mock.calls[1][0]).toBe(`${BASE}/refresh`)
    })
    it('a refused delete warns and does not refresh', async () => {
      fetch.mockImplementation(reply({}, false, 403))
      const w = await openShow(); await w.vm.deleteTask(1)
      expect(window.alert).toHaveBeenCalled(); expect(fetch).toHaveBeenCalledTimes(1)
    })
    it('a failed refresh leaves the screen as it was', async () => {
      fetch.mockImplementation(reply({ error: 'x' }, false, 500))
      const w = await openShow(); await w.vm.refreshProject()
      expect(w.vm.project.tasks).toHaveLength(3)
    })
  })

  describe('time logs', () => {
    it('opens with today and the task\'s progress', async () => {
      const w = await openShow(); w.vm.openLogModal(w.vm.project.tasks[1])
      expect(w.vm.logForm).toMatchObject({ log_date: w.vm.todayLocal(), progress_pct: 50, hours: '' })
    })
    it('needs a date and hours', async () => {
      const w = await openShow(); w.vm.openLogModal(w.vm.project.tasks[1]); await w.vm.saveLog(); expect(fetch).not.toHaveBeenCalled()
    })
    it('posts the log to the task and refreshes', async () => {
      const w = await openShow(); w.vm.openLogModal(w.vm.project.tasks[1]); w.vm.logForm.hours = 3
      await w.vm.saveLog()
      expect(fetch.mock.calls[0][0]).toBe(`${BASE}/tasks/2/logs`); expect(JSON.parse(fetch.mock.calls[0][1].body).hours).toBe(3)
      expect(fetch.mock.calls[1][0]).toBe(`${BASE}/refresh`); expect(w.vm.showLogModal).toBe(false)
    })
    it('a refused log keeps the window open', async () => {
      fetch.mockImplementation(reply({}, false, 422))
      const w = await openShow(); w.vm.openLogModal(w.vm.project.tasks[1]); w.vm.logForm.hours = 3
      await w.vm.saveLog(); expect(w.vm.showLogModal).toBe(true); expect(window.alert).toHaveBeenCalled()
    })
    it('deleting a log goes to the log address', async () => {
      const w = await openShow(); await w.vm.deleteLog(2, 9)
      expect(fetch.mock.calls[0][0]).toBe(`${BASE}/tasks/2/logs/9`)
    })
  })

  describe('expenses', () => {
    it('needs description, amount and date', async () => {
      const w = await openShow(); w.vm.expenseForm.description = 'x'; await w.vm.saveExpense(); expect(fetch).not.toHaveBeenCalled()
    })
    it('posts, clears the form and REFRESHES so the new expense appears', async () => {
      const w = await openShow(); Object.assign(w.vm.expenseForm, { description: 'Audit', amount: 900, expense_date: '2026-03-02' })
      await w.vm.saveExpense()
      expect(fetch.mock.calls[0][0]).toBe(`${BASE}/expenses`)
      expect(fetch.mock.calls[1][0]).toBe(`${BASE}/refresh`)
      expect(w.vm.expenseForm.description).toBe(''); expect(w.vm.showExpenseModal).toBe(false)
    })
    it('a refused expense keeps what was typed', async () => {
      fetch.mockImplementation(reply({}, false, 422))
      const w = await openShow(); Object.assign(w.vm.expenseForm, { description: 'Audit', amount: 900, expense_date: '2026-03-02' })
      await w.vm.saveExpense(); expect(w.vm.expenseForm.description).toBe('Audit'); expect(window.alert).toHaveBeenCalled()
    })
    it('deleting asks first', async () => {
      window.confirm.mockReturnValue(false)
      const w = await openShow(); await w.vm.deleteExpense(4); expect(fetch).not.toHaveBeenCalled()
      window.confirm.mockReturnValue(true); await w.vm.deleteExpense(4)
      expect(fetch.mock.calls[0][0]).toBe(`${BASE}/expenses/4`)
    })
    it('every category has a label hint and a colour', async () => {
      const w = await openShow()
      expect(w.vm.expenseCategoryPlaceholder('legal')).toContain('SPA'); expect(w.vm.expenseCategoryPlaceholder('nope')).toBe('Describe this expense...')
      expect(w.vm.expenseCategoryClass('nope')).toContain('text-gray-400')
    })
  })
})
