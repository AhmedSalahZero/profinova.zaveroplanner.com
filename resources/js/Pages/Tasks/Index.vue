<template>
  <Head :title="tx('My Tasks')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <h2><span aria-hidden="true">✅</span> {{ tx('My Tasks') }}</h2>
        <p class="lead mb0">{{ tx('{total} task{v}', { total: counts.total, v: counts.total !== 1 ? 's' : '' }) }}<template v-if="counts.overdue > 0 || counts.due_today > 0"> · </template><strong v-if="counts.overdue > 0" class="neg">{{ tx('{overdue} overdue', { overdue: counts.overdue }) }}</strong><span v-if="counts.overdue > 0 && counts.due_today > 0"> · </span><strong v-if="counts.due_today > 0" class="t-amber">{{ tx('{due_today} due today', { due_today: counts.due_today }) }}</strong></p>
      </div>
      <div class="actions">
        <button type="button" class="btn" @click="openModal()">{{ tx('+ New Task') }}</button>
      </div>
    </div>

    <div class="tk-cards" role="group" :aria-label="tx('Show')">
      <button v-for="card in kpiCards" :key="card.label" type="button" class="tk-card" :class="[card.color, { on: filterStatus === card.filter }]" :aria-pressed="String(filterStatus === card.filter)" @click="filterStatus = card.filter">
        <span class="tk-card-label">{{ tx(card.label) }}</span>
        <b class="num">{{ card.value }}</b>
      </button>
    </div>

    <div class="row tk-filters">
      <div class="seg" role="group" :aria-label="tx('Status')">
        <button v-for="f in statusFilters" :key="f.value" type="button" class="btn sm" :class="{ 'btn-line': filterStatus !== f.value }" :aria-pressed="String(filterStatus === f.value)" @click="filterStatus = f.value">{{ tx(f.label) }}</button>
      </div>
      <div class="seg" role="group" :aria-label="tx('Priority')">
        <button v-for="f in priorityFilters" :key="f.value" type="button" class="btn sm" :class="{ 'btn-line': filterPriority !== f.value }" :aria-pressed="String(filterPriority === f.value)" @click="filterPriority = f.value">{{ tx(f.label) }}</button>
      </div>
      <div class="fld tk-search">
        <label for="tk-search" class="vh">{{ tx('Search tasks') }}</label>
        <input id="tk-search" v-model="search" type="search" :placeholder="tx('🔍 Search tasks...')" class="inp" />
      </div>
    </div>

    <div v-if="filteredTasks.length === 0" class="empty tk-empty">
      <span class="tk-empty-ic" aria-hidden="true">📋</span>
      <strong>{{ tx('No tasks found') }}</strong>
      <p class="mute small mb0">{{ tasks.length === 0 ? tx('Click "New Task" to add your first task.') : tx('Try adjusting the filters.') }}</p>
      <button v-if="tasks.length === 0" type="button" class="btn" @click="openModal()">{{ tx('+ Add First Task') }}</button>
    </div>

    <div v-else class="tk-list">
      <article v-for="task in filteredTasks" :key="task.id" class="card tk-task" :class="{ 'tone-red': task.is_overdue, 'tone-amber': !task.is_overdue && task.is_due_today }">
        <button type="button" class="tk-circle" :class="statusCircleClass(task.status)" :aria-label="tx('Move {title} to the next status', { title: task.title })" @click="cycleStatus(task)"><span v-if="task.status === 'completed'" aria-hidden="true">✓</span></button>
        <div class="tk-main">
          <div class="tk-top">
            <div class="tk-text">
              <p class="mb0" :class="{ 'tk-struck': task.status === 'completed' }"><strong>{{ tx(task.title) }}</strong></p>
              <p v-if="task.description" class="small mute mb0 tk-desc">{{ tx(task.description) }}</p>
            </div>
            <div class="row gap2 tk-badges">
              <span class="badge" :class="priorityBadge(task.priority)">{{ priorityLabel(task.priority) }}</span>
              <span class="badge" :class="statusBadge(task.status)">{{ statusLabel(task.status) }}</span>
              <button type="button" class="tk-ic" :aria-label="tx('Edit {title}', { title: task.title })" :title="tx('Edit')" @click="openModal(task)">✎</button>
              <button type="button" class="tk-ic dng" :aria-label="tx('Delete {title}', { title: task.title })" :title="tx('Delete')" @click="confirmDelete(task)">✕</button>
            </div>
          </div>
          <p class="small mute mb0 tk-meta">
            <span v-if="task.expected_end_date" :class="task.is_overdue ? 'neg tk-strong' : task.is_due_today ? 't-amber tk-strong' : ''">{{ tx('📅 Due: {formatDate}', { formatDate: formatDate(task.expected_end_date) }) }}<template v-if="task.is_overdue"> {{ tx('⚠️ Overdue') }}</template><template v-else-if="task.is_due_today"> {{ tx('⏰ Today!') }}</template></span>
            <span v-if="task.expected_start_date">{{ tx('🚀 Start: {formatDate}', { formatDate: formatDate(task.expected_start_date) }) }}</span>
            <span v-if="task.expected_duration_days">{{ tx('⏱ {expected_duration_days}d planned', { expected_duration_days: task.expected_duration_days }) }}</span>
            <span v-if="task.company_name" class="tk-blue">🏢 {{ task.company_name }}</span>
            <span v-if="task.delay_days != null && task.delay_days !== 0" :class="task.delay_days > 0 ? 'neg' : 'pos'">{{ task.delay_days > 0 ? tx('+{delay_days}d delay', { delay_days: task.delay_days }) : tx('{n}d early', { n: Math.abs(task.delay_days) }) }}</span>
            <span v-if="task.actual_end_date && task.status === 'completed'" class="pos">{{ tx('✅ Completed: {formatDate}', { formatDate: formatDate(task.actual_end_date) }) }}</span>
          </p>
        </div>
      </article>
    </div>

    <!-- add or edit a task -->
    <ZvModal :open="modal.open" :title="modal.editing ? tx('Edit Task') : tx('New Task')" wide dismiss="backdrop" @close="modal.open = false">
      <div class="tk-form">
        <div class="fld">
          <label class="fld-label" for="tk-title">{{ tx('Task Name *') }}</label>
          <input id="tk-title" v-model="form.title" :placeholder="tx('What needs to be done?')" class="inp" :aria-invalid="errors.title ? 'true' : null" :aria-describedby="errors.title ? 'tk-title-error' : null" />
          <p v-if="errors.title" id="tk-title-error" class="small neg mb0">{{ tx(errors.title) }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="tk-desc">{{ tx('Description') }}</label>
          <textarea id="tk-desc" v-model="form.description" rows="3" :placeholder="tx('Add details, context, or links...')" class="inp"></textarea>
        </div>
        <div class="tk-grid2">
          <div class="fld">
            <label class="fld-label" for="tk-priority">{{ tx('Priority') }}</label>
            <select id="tk-priority" v-model="form.priority" class="sel">
              <option value="low">{{ tx('🟢 Low') }}</option>
              <option value="medium">{{ tx('🟡 Medium') }}</option>
              <option value="high">{{ tx('🔴 High') }}</option>
            </select>
          </div>
          <div class="fld">
            <label class="fld-label" for="tk-status">{{ tx('Status') }}</label>
            <select id="tk-status" v-model="form.status" class="sel">
              <option value="not_started">{{ tx('⭕ Not Started') }}</option>
              <option value="in_progress">{{ tx('🔵 In Progress') }}</option>
              <option value="completed">{{ tx('✅ Completed') }}</option>
              <option value="cancelled">{{ tx('❌ Cancelled') }}</option>
            </select>
          </div>
        </div>
        <div class="fld">
          <label class="fld-label" for="tk-company">{{ tx('Related Company (optional)') }}</label>
          <select id="tk-company" v-model="form.company_id" class="sel">
            <option :value="null">{{ tx('— None —') }}</option>
            <option v-for="co in userCompanies" :key="co.id" :value="co.id">{{ co.name }}</option>
          </select>
        </div>
        <fieldset class="tk-set">
          <legend class="eyebrow">{{ tx('📅 Planned Timeline') }}</legend>
          <div class="tk-grid3">
            <div class="fld"><label class="fld-label" for="tk-start">{{ tx('Start Date') }}</label><input id="tk-start" v-model="form.expected_start_date" type="date" class="inp" @change="calcExpectedEnd" /></div>
            <div class="fld"><label class="fld-label" for="tk-days">{{ tx('Duration (days)') }}</label><input id="tk-days" v-model.number="form.expected_duration_days" type="number" min="1" :placeholder="tx('e.g. 7')" class="inp" @input="calcExpectedEnd" /></div>
            <div class="fld"><label class="fld-label" for="tk-end">{{ tx('End Date') }}</label><input id="tk-end" v-model="form.expected_end_date" type="date" class="inp" /></div>
          </div>
          <p class="small mute mb0">{{ tx('💡 Fill Start Date + Duration and End Date auto-calculates — or set End Date directly.') }}</p>
        </fieldset>
        <fieldset v-if="modal.editing || form.status !== 'not_started'" class="tk-set">
          <legend class="eyebrow">{{ tx('📊 Actual Timeline') }}</legend>
          <div class="tk-grid3">
            <div class="fld"><label class="fld-label" for="tk-a-start">{{ tx('Actual Start') }}</label><input id="tk-a-start" v-model="form.actual_start_date" type="date" class="inp" @change="calcActualEnd" /></div>
            <div class="fld"><label class="fld-label" for="tk-a-days">{{ tx('Actual Duration') }}</label><input id="tk-a-days" v-model.number="form.actual_duration_days" type="number" min="1" :placeholder="tx('e.g. 10')" class="inp" @input="calcActualEnd" /></div>
            <div class="fld"><label class="fld-label" for="tk-a-end">{{ tx('Actual End') }}</label><input id="tk-a-end" v-model="form.actual_end_date" type="date" class="inp" /></div>
          </div>
          <p v-if="computedDelay !== null" class="small mb0 tk-strong" :class="computedDelay > 0 ? 'neg' : computedDelay < 0 ? 'pos' : 'mute'">{{ computedDelay > 0 ? tx('⚠️ {computedDelay} day(s) behind schedule', { computedDelay: computedDelay }) : computedDelay < 0 ? tx('✅ {n} day(s) ahead of schedule', { n: Math.abs(computedDelay) }) : tx('✅ On schedule') }}</p>
        </fieldset>
        <div v-if="form.status === 'completed'" class="fld">
          <label class="fld-label" for="tk-notes">{{ tx('Completion Notes') }}</label>
          <textarea id="tk-notes" v-model="form.completion_notes" rows="2" :placeholder="tx('Any notes on how this was completed...')" class="inp"></textarea>
        </div>
        <div class="row gap2">
          <input id="tk-reminder" v-model="form.reminder_enabled" type="checkbox" role="switch" class="tk-switch" />
          <label for="tk-reminder" class="small">{{ tx('🔔 Alert me on the due date') }}</label>
        </div>
      </div>
      <template #footer>
        <!-- next to the buttons, so it shows without scrolling the form -->
        <p v-if="errors.form" class="note bad small mb0 tk-form-error" role="alert">{{ errors.form }}</p>
        <button type="button" class="btn btn-line" @click="modal.open = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="saving" @click="saveTask">{{ modal.editing ? tx('Save Changes') : tx('Create Task') }}</button>
      </template>
    </ZvModal>

    <!-- the delete question -->
    <ZvModal :open="!!deleteTarget" :title="tx('Delete this task?')" @close="deleteTarget = null">
      <p class="mb0">"{{ tx(deleteTarget?.title) }}"</p>
      <p class="small neg mb0">{{ tx('This cannot be undone.') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="deleteTask">{{ tx('Delete') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  tasks:     { type: Array,  default: () => [] },
  companies: { type: Array,  default: () => [] },
  counts:    { type: Object, default: () => ({}) },
})

// ── Auth user (shared via HandleInertiaRequests) ──────────────────────────────
const page = usePage()
const authUser = computed(() => page.props.auth?.user)

// ── Filter companies to only those matching the logged-in user's company_id ───
// The controller passes all companies; we filter to the user's own company only.
// This means the dropdown shows only 1 entry (their company), or 0 if unlinked.
const userCompanies = computed(() => {
  if (!authUser.value?.company_id) return props.companies
  return props.companies.filter(co => co.id === authUser.value.company_id)
})

// ── State ──────────────────────────────────────────────────────────────────
const tasks          = ref([...props.tasks])
const filterStatus   = ref('all')
const filterPriority = ref('all')
const search         = ref('')
const saving         = ref(false)
const deleteTarget   = ref(null)

const modal = reactive({ open: false, editing: false, id: null })

const emptyForm = () => ({
  title: '', description: '', priority: 'medium', status: 'not_started',
  company_id: null,
  expected_start_date: '', expected_duration_days: null, expected_end_date: '',
  actual_start_date:   '', actual_duration_days:   null, actual_end_date: '',
  reminder_enabled: true, completion_notes: '',
})
const form   = reactive(emptyForm())
const errors = reactive({})

// ── Filters ─────────────────────────────────────────────────────────────────
const statusFilters = [
  { label: tx('All'),            value: 'all' },
  { label: tx('⭕ Not Started'), value: 'not_started' },
  { label: tx('🔵 In Progress'), value: 'in_progress' },
  { label: tx('✅ Completed'),   value: 'completed' },
  { label: tx('🔴 Overdue'),     value: 'overdue' },
]
const priorityFilters = [
  { label: tx('All Priority'), value: 'all' },
  { label: tx('🔴 High'),      value: 'high' },
  { label: tx('🟡 Medium'),    value: 'medium' },
  { label: tx('🟢 Low'),       value: 'low' },
]

const filteredTasks = computed(() => {
  return tasks.value.filter(t => {
    if (filterStatus.value === 'overdue' && !t.is_overdue) return false
    if (filterStatus.value === 'due_today' && !t.is_due_today) return false
    if (filterStatus.value !== 'all' && filterStatus.value !== 'overdue' && filterStatus.value !== 'due_today' && t.status !== filterStatus.value) return false
    if (filterPriority.value !== 'all' && t.priority !== filterPriority.value) return false
    if (search.value) {
      const q = search.value.toLowerCase()
      if (!t.title.toLowerCase().includes(q) && !(t.description || '').toLowerCase().includes(q)) return false
    }
    return true
  })
})

// ── KPI Cards ───────────────────────────────────────────────────────────────
const counts = ref({ ...props.counts })
const kpiCards = computed(() => [
  { label: tx('Total'),       value: counts.value.total,       color: '',           filter: 'all' },
  { label: tx('In Progress'), value: counts.value.in_progress, color: 'tone-blue',  filter: 'in_progress' },
  { label: tx('Completed'),   value: counts.value.completed,   color: 'tone-green', filter: 'completed' },
  { label: tx('Overdue'),     value: counts.value.overdue,     color: 'tone-red',   filter: 'overdue' },
  { label: tx('Due Today'),   value: counts.value.due_today,   color: 'tone-amber', filter: 'due_today' },
])

// ── Helpers ──────────────────────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return ''
  return new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' })
}

function addDays(dateStr, days) {
  if (!dateStr || !days) return ''
  const d = new Date(String(dateStr).slice(0, 10) + 'T00:00:00Z')
  d.setUTCDate(d.getUTCDate() + days - 1)
  return d.toISOString().split('T')[0]
}

function calcExpectedEnd() {
  if (form.expected_start_date && form.expected_duration_days) {
    form.expected_end_date = addDays(form.expected_start_date, form.expected_duration_days)
  }
}
function calcActualEnd() {
  if (form.actual_start_date && form.actual_duration_days) {
    form.actual_end_date = addDays(form.actual_start_date, form.actual_duration_days)
  }
}

const computedDelay = computed(() => {
  if (!form.actual_end_date || !form.expected_end_date) return null
  const a = new Date(form.actual_end_date)
  const e = new Date(form.expected_end_date)
  return Math.round((a - e) / 86400000)
})

// ── Badge helpers ────────────────────────────────────────────────────────────
// the badge of a priority: high red, medium amber, low green
function priorityBadge(p) {
  return 'tk-tag ' + (p === 'high' ? 'tone-red' : p === 'medium' ? 'tone-amber' : 'tone-green')
}
function priorityLabel(p) {
  return p === 'high' ? '🔴 High' : p === 'medium' ? '🟡 Medium' : '🟢 Low'
}
// the badge of a status: completed green, in progress blue, the others grey
function statusBadge(s) {
  return s === 'completed'   ? 'tk-tag tone-green'
       : s === 'in_progress' ? 'tk-tag tone-blue'
       :                       'tk-flat'
}
function statusLabel(s) {
  return s === 'completed'  ? '✅ Done'
       : s === 'in_progress' ? '🔵 In Progress'
       : s === 'cancelled'   ? '❌ Cancelled'
       :                       '⭕ Not Started'
}
// the status circle: filled green when done, half blue in progress, empty otherwise
function statusCircleClass(s) {
  return s === 'completed'   ? 'tk-done'
       : s === 'in_progress' ? 'tk-going'
       :                       ''
}

// ── Modal ────────────────────────────────────────────────────────────────────
function clearErrors() {
  Object.keys(errors).forEach(k => delete errors[k])
}

function openModal(task = null) {
  clearErrors()
  if (task) {
    Object.assign(form, {
      title:                  task.title,
      description:            task.description || '',
      priority:               task.priority,
      status:                 task.status,
      company_id:             task.company_id,
      expected_start_date:    task.expected_start_date || '',
      expected_duration_days: task.expected_duration_days,
      expected_end_date:      task.expected_end_date || '',
      actual_start_date:      task.actual_start_date || '',
      actual_duration_days:   task.actual_duration_days,
      actual_end_date:        task.actual_end_date || '',
      reminder_enabled:       task.reminder_enabled,
      completion_notes:       task.completion_notes || '',
    })
    modal.editing = true
    modal.id      = task.id
  } else {
    Object.assign(form, emptyForm())
    modal.editing = false
    modal.id      = null
  }
  modal.open = true
}

function getCsrfToken() {
  const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/)
  return match ? decodeURIComponent(match[1]) : ''
}

function jsonHeaders() {
  return { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': getCsrfToken() }
}

async function saveTask() {
  clearErrors()
  if (!form.title.trim()) { errors.title = tx('Task name is required.'); return }
  saving.value = true
  const url    = modal.editing ? `/tasks/${modal.id}` : '/tasks'
  const method = modal.editing ? 'PUT' : 'POST'
  try {
    const res  = await fetch(url, {
      method,
      credentials: 'include',
      headers: jsonHeaders(),
      body: JSON.stringify(form),
    })
    const data = await res.json().catch(() => ({}))
    if (res.ok && data.success) {
      if (modal.editing) {
        const idx = tasks.value.findIndex(t => t.id === modal.id)
        if (idx !== -1) tasks.value[idx] = data.task
      } else {
        tasks.value.unshift(data.task)
        counts.value.total++
      }
      rebuildCounts()
      modal.open = false
    } else {
      const first = data.errors ? Object.values(data.errors).flat()[0] : null
      errors.form = first || data.message || tx('The task could not be saved. Please try again.')
    }
  } catch (e) {
    errors.form = tx('The task could not be saved. Please try again.')
  } finally {
    saving.value = false
  }
}

// ── Delete ───────────────────────────────────────────────────────────────────
function confirmDelete(task) { deleteTarget.value = task }
async function deleteTask() {
  const id = deleteTarget.value.id
  const res = await fetch(`/tasks/${id}`, {
    method: 'DELETE',
    credentials: 'include',
    headers: { 'Accept': 'application/json', 'X-XSRF-TOKEN': getCsrfToken() },
  })
  if (!res.ok) { deleteTarget.value = null; return }
  tasks.value = tasks.value.filter(t => t.id !== id)
  rebuildCounts()
  deleteTarget.value = null
}

// ── Quick status cycle ───────────────────────────────────────────────────────
const statusCycle = { not_started: 'in_progress', in_progress: 'completed', completed: 'not_started', cancelled: 'not_started' }
async function cycleStatus(task) {
  const next = statusCycle[task.status]
  const res = await fetch(`/tasks/${task.id}/status`, {
    method: 'PATCH',
    credentials: 'include',
    headers: jsonHeaders(),
    body: JSON.stringify({ status: next }),
  })
  if (!res.ok) return
  task.status = next
  rebuildCounts()
}

function rebuildCounts() {
  const c = { total: tasks.value.length, not_started: 0, in_progress: 0, completed: 0, overdue: 0, due_today: 0 }
  tasks.value.forEach(t => {
    if (t.status === 'not_started') c.not_started++
    if (t.status === 'in_progress') c.in_progress++
    if (t.status === 'completed')   c.completed++
    if (t.is_overdue)               c.overdue++
    if (t.is_due_today)             c.due_today++
  })
  Object.assign(counts.value, c)
}
</script>

<style scoped>
.tk-strong { font-weight: 700; }
.tk-blue { color: var(--blue-ink); }

/* the count cards filter the list; each in the tone of what it counts */
.tk-cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.tk-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: var(--r-md);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.tk-card:hover {
  border-color: color-mix(in srgb, var(--blue) 40%, var(--line));
}

.tk-card.on {
  border-color: var(--blue);
  background: var(--blue-soft);
}

.tk-card-label {
  color: var(--mute);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.tk-card b {
  color: color-mix(in srgb, var(--tone, var(--ink)) 70%, var(--ink));
  font-size: 24px;
}

.tk-filters {
  flex-wrap: wrap;
  gap: var(--s2);
  margin-bottom: var(--s4);
}

.tk-search {
  margin-inline-start: auto;
  width: 220px;
}

.tk-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

.tk-empty-ic {
  font-size: 40px;
}

.tk-list {
  display: grid;
  gap: var(--s3);
}

/* a task card: an overdue one framed red, one due today amber */
.tk-form-error {
  flex: 1 1 100%;
}

.tk-task {
  display: flex;
  align-items: flex-start;
  gap: var(--s3);
  margin-bottom: 0;
  border-color: color-mix(in srgb, var(--tone, var(--line)) 55%, var(--line));
}

.tk-circle {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  margin-top: 2px;
  padding: 0;
  border: 2px solid var(--line-2);
  border-radius: 50%;
  background: transparent;
  color: var(--card);
  font-size: 12px;
  font-weight: 800;
  cursor: pointer;
}

.tk-circle:hover {
  border-color: var(--mute);
}

.tk-circle.tk-going {
  border-color: var(--blue);
  background: color-mix(in srgb, var(--blue) 30%, var(--card));
}

.tk-circle.tk-done {
  border-color: var(--green);
  background: var(--green);
}

.tk-main {
  flex: 1;
  min-width: 0;
}

.tk-top {
  flex-wrap: wrap;
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s2);
}

.tk-text {
  flex: 1 1 160px;
  min-width: 0;
}

.tk-struck {
  color: var(--mute);
  text-decoration: line-through;
}

.tk-desc {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.tk-badges {
  flex-wrap: wrap;
  flex-shrink: 0;
  flex-wrap: nowrap;
}

.tk-tag {
  background: color-mix(in srgb, var(--tone, var(--blue)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--blue)) 62%, var(--ink));
}

.tk-flat {
  background: var(--surface-3);
  color: var(--mute);
}

.tk-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.tk-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.tk-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.tk-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px var(--s3);
  margin-top: 6px;
}

/* the dialog */
.tk-form {
  display: grid;
  gap: var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.tk-grid2 {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.tk-grid3 {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: var(--s3);
  margin-bottom: var(--s2);
}

.tk-set {
  margin: 0;
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
}

.tk-set legend {
  padding: 0 6px;
}

.tk-switch {
  position: relative;
  flex-shrink: 0;
  width: 36px;
  height: 20px;
  margin: 0;
  border-radius: 999px;
  background: var(--line-2);
  cursor: pointer;
  appearance: none;
}

.tk-switch::after {
  position: absolute;
  top: 2px;
  inset-inline-start: 2px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  content: "";
  transition: inset-inline-start 0.15s;
}

.tk-switch:checked {
  background: var(--blue);
}

.tk-switch:checked::after {
  inset-inline-start: 18px;
}

.tk-switch:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}
</style>
