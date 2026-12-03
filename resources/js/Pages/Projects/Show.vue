<template>
  <Head :title="tx('{name} — Projects', { name: project.name })" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div class="wk-title">
        <Link :href="`/companies/${company.id}/projects`" class="small wk-back">{{ tx('← Projects') }}</Link>
        <p v-if="project.phase" class="eyebrow mb0">{{ project.phase }}</p>
        <div class="row gap2 wk-name">
          <h2 class="mb0">{{ project.name }}</h2>
          <span class="badge wk-status" :class="statusBadgeClass(project.status)">{{ statusLabel(project.status) }}</span>
        </div>
      </div>
      <div class="actions">
        <div class="seg" role="group" :aria-label="tx('View')">
          <button type="button" class="btn sm" :class="{ 'btn-line': viewMode !== 'list' }" :aria-pressed="String(viewMode === 'list')" @click="viewMode = 'list'">{{ tx('List') }}</button>
          <button type="button" class="btn sm" :class="{ 'btn-line': viewMode !== 'kanban' }" :aria-pressed="String(viewMode === 'kanban')" @click="viewMode = 'kanban'">{{ tx('Kanban') }}</button>
        </div>
        <button type="button" class="btn" @click="showAddTaskModal = true">{{ tx('+ Add Task') }}</button>
      </div>
    </div>

    <div class="wk-page">
      <div class="tiles wk-tiles">
        <div class="tile"><span>{{ tx('Tasks') }}</span><b class="num">{{ project.tasks.length }}</b></div>
        <div class="tile ok"><span>{{ tx('Done') }}</span><b class="num">{{ doneTasks }}</b></div>
        <div class="tile"><span>{{ tx('Hours Logged') }}</span><b class="num">{{ totalHours.toFixed(1) }}</b></div>
        <div class="tile wk-amber"><span>{{ tx('Internal Cost') }}</span><b class="num">{{ fmtMoney(project.total_internal_cost) }}</b></div>
        <div class="tile"><span>{{ tx('Total Cost') }}</span><b class="num">{{ fmtMoney(project.total_project_cost) }}</b></div>
      </div>

      <section class="card">
        <div class="row wk-progress-head">
          <strong class="small">{{ tx('Overall Progress') }}</strong>
          <b class="num wk-blue">{{ overallProgress }}%</b>
        </div>
        <div class="wk-meter wk-big" role="progressbar" :aria-valuenow="overallProgress" aria-valuemin="0" aria-valuemax="100" :aria-label="tx('Overall progress')"><span :class="overallProgress >= 100 ? 'tone-green' : 'tone-blue'" :style="{ width: overallProgress + '%' }"></span></div>
        <p class="small mute mb0 wk-dates"><span>📅 {{ fmtDate(project.start_date) || tx('No start date') }}</span><span>🏁 {{ fmtDate(project.end_date) || tx('No end date') }}</span></p>
      </section>

      <!-- the tasks as a list -->
      <div v-if="viewMode === 'list'" class="wk-tasks">
        <div v-if="project.tasks.length === 0" class="empty wk-empty"><p class="mute small mb0">{{ tx('No tasks yet — click "Add Task" to get started') }}</p></div>
        <article v-for="task in project.tasks" :key="task.id" class="card wk-task">
          <div class="wk-task-row" @click="toggleTask(task.id)">
            <button type="button" class="wk-task-toggle" :aria-expanded="String(expandedTasks.includes(task.id))" :aria-label="tx('Time logs of {name}', { name: task.name })" @click.stop="toggleTask(task.id)">
              <span class="wk-order">{{ task.order }}</span>
              <i class="wk-dot" :class="taskStatusDotClass(task.status)" aria-hidden="true"></i>
              <span class="wk-task-name">
                <strong>{{ task.name }}</strong>
                <span v-if="task.depends_on_task_id" class="small mute">{{ ' ' }}{{ tx('← depends on #{taskOrderById}', { taskOrderById: taskOrderById(task.depends_on_task_id) }) }}</span>
                <span v-if="task.description" class="small mute wk-task-desc">{{ tx(task.description) }}</span>
              </span>
              <span class="wk-chev" :class="{ 'wk-open': expandedTasks.includes(task.id) }" aria-hidden="true">⌄</span>
            </button>
            <span class="badge wk-status" :class="priorityBadgeClass(task.priority)">{{ task.priority }}</span>
            <span class="badge wk-status" :class="taskStatusBadgeClass(task.status)">{{ taskStatusLabel(task.status) }}</span>
            <span class="wk-task-progress">
              <span class="small mute num">{{ task.progress_pct }}%</span>
              <span class="wk-meter"><span :style="{ width: task.progress_pct + '%' }"></span></span>
            </span>
            <span class="small num" :class="isOverdue(task.due_date, task.status) ? 'neg wk-strong' : 'mute'">{{ task.due_date ? fmtDate(task.due_date) : '—' }}</span>
            <span class="wk-avatars">
              <span v-for="a in task.assignees.slice(0, 3)" :key="a.id" class="wk-avatar" :title="a.name">{{ a.name.charAt(0).toUpperCase() }}</span>
              <span v-if="task.assignees.length > 3" class="wk-avatar wk-more">+{{ task.assignees.length - 3 }}</span>
            </span>
            <span class="small mute num">{{ tx('⏱ {n}h', { n: task.total_hours.toFixed(1) }) }}</span>
            <span class="wk-tools" @click.stop>
              <button type="button" class="wk-ic wk-log" :aria-label="tx('Log time on {name}', { name: task.name })" :title="tx('Log time')" @click="openLogModal(task)">⏱</button>
              <button type="button" class="wk-ic" :aria-label="tx('Edit {name}', { name: task.name })" :title="tx('Edit task')" @click="openEditTask(task)">✎</button>
              <button type="button" class="wk-ic dng" :aria-label="tx('Delete {name}', { name: task.name })" :title="tx('Delete')" @click="deleteTask(task.id)">✕</button>
            </span>
          </div>
          <div v-if="expandedTasks.includes(task.id)" class="wk-logs">
            <p v-if="task.logs.length === 0" class="small mute tc mb0">{{ tx('No time logs yet') }}</p>
            <ul v-else>
              <li v-for="log in task.logs" :key="log.id" class="row gap3 small">
                <strong class="wk-blue wk-log-user">{{ log.user_name }}</strong>
                <span class="mute">{{ fmtDate(log.log_date) }}</span>
                <strong class="num">{{ tx('{hours}h', { hours: log.hours }) }}</strong>
                <span v-if="log.progress_pct" class="mute">{{ tx('→ {progress_pct}% progress', { progress_pct: log.progress_pct }) }}</span>
                <span v-if="log.notes" class="mute wk-log-notes">{{ log.notes }}</span>
                <button type="button" class="wk-ic dng wk-end" :aria-label="tx('Delete the log of {user_name}', { user_name: log.user_name })" @click="deleteLog(task.id, log.id)">✕</button>
              </li>
            </ul>
          </div>
        </article>
      </div>

      <!-- the tasks as a kanban board -->
      <div v-else class="wk-kanban">
        <section v-for="col in kanbanColumns" :key="col.status" class="card wk-col" :class="col.headerClass">
          <div class="row wk-col-head">
            <strong class="small">{{ tx(col.label) }}</strong>
            <span class="badge wk-flat">{{ tasksByStatus(col.status).length }}</span>
          </div>
          <div class="wk-col-body">
            <div v-for="task in tasksByStatus(col.status)" :key="task.id" class="wk-kcard">
              <div class="row wk-kcard-head">
                <strong class="small">{{ task.name }}</strong>
                <span class="badge wk-status" :class="priorityBadgeClass(task.priority)" :title="task.priority">{{ task.priority.charAt(0).toUpperCase() }}</span>
              </div>
              <span class="wk-meter"><span :style="{ width: task.progress_pct + '%' }"></span></span>
              <p class="row small mute mb0 wk-kcard-meta"><span>{{ task.due_date ? fmtDate(task.due_date) : '—' }}</span><span>{{ tx('⏱ {n}h', { n: task.total_hours.toFixed(1) }) }}</span></p>
              <div class="row wk-kcard-foot">
                <span class="wk-avatars"><span v-for="a in task.assignees.slice(0, 3)" :key="a.id" class="wk-avatar" :title="a.name">{{ a.name.charAt(0) }}</span></span>
                <span class="wk-tools wk-hover">
                  <button type="button" class="wk-ic wk-log" :aria-label="tx('Log time on {name}', { name: task.name })" @click.stop="openLogModal(task)">⏱</button>
                  <button type="button" class="wk-ic" :aria-label="tx('Edit {name}', { name: task.name })" @click.stop="openEditTask(task)">✎</button>
                </span>
              </div>
            </div>
            <p v-if="tasksByStatus(col.status).length === 0" class="small mute tc mb0 wk-none">{{ tx('No tasks') }}</p>
          </div>
        </section>
      </div>

      <!-- the external expenses -->
      <section class="card">
        <div class="row wk-exp-head">
          <div>
            <p class="eyebrow mb0">{{ tx('External Expenses') }}</p>
            <h3 class="mb0">{{ tx('Project Cost Card') }}</h3>
          </div>
          <div class="row gap3">
            <div class="wk-exp-total">
              <span class="small mute">{{ tx('Total External') }}</span>
              <b class="num t-amber">{{ fmtMoney(project.total_external_cost) }}</b>
            </div>
            <button type="button" class="btn btn-amber" @click="showExpenseModal = true">{{ tx('+ Add Expense') }}</button>
          </div>
        </div>
        <p v-if="project.expenses.length === 0" class="small mute tc mb0 wk-none">{{ tx('No external expenses logged yet') }}</p>
        <div v-else class="tw nomax">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Category') }}</th>
                <th>{{ tx('Description') }}</th>
                <th>{{ tx('Date') }}</th>
                <th class="num">{{ tx('Amount') }}</th>
                <th class="tc">{{ tx('By') }}</th>
                <th><span class="vh">{{ tx('Delete') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="exp in project.expenses" :key="exp.id">
                <td><span class="badge wk-status" :class="expenseCategoryClass(exp.category)">{{ exp.display_category || exp.category }}</span></td>
                <td class="name-cell">{{ tx(exp.description) }}</td>
                <td class="mute">{{ fmtDate(exp.expense_date) }}</td>
                <td class="num"><strong>{{ fmtMoney(exp.amount) }}</strong></td>
                <td class="tc small mute">{{ exp.created_by_name }}</td>
                <td class="tc"><button type="button" class="wk-ic dng" :aria-label="tx('Delete {description}', { description: exp.description })" @click="deleteExpense(exp.id)">✕</button></td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="tot">
                <td colspan="3">{{ tx('Total Internal Labor + External') }}</td>
                <td class="num"><span class="small mute">{{ tx('Internal: {fmtMoney}', { fmtMoney: fmtMoney(project.total_internal_cost) }) }}</span><br>{{ fmtMoney(project.total_project_cost) }}</td>
                <td colspan="2"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>
    </div>

    <!-- add or edit a task -->
    <ZvModal :open="!!(showAddTaskModal || editingTask)" :title="editingTask ? tx('Edit Task') : tx('Add Task')" dismiss="backdrop" @close="closeTaskModal">
      <div class="wk-form">
        <div class="fld">
          <label class="fld-label" for="wk-task-name">{{ tx('Task Name *') }}</label>
          <input id="wk-task-name" v-model="taskForm.name" type="text" :placeholder="tx('e.g. Review financial statements')" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-task-desc">{{ tx('Description') }}</label>
          <textarea id="wk-task-desc" v-model="taskForm.description" rows="2" class="inp"></textarea>
        </div>
        <div class="wk-pair">
        <div class="fld">
          <label class="fld-label" for="wk-task-status">{{ tx('Status') }}</label>
          <select id="wk-task-status" v-model="taskForm.status" class="sel">
            <option value="not_started">{{ tx('Not Started') }}</option>
            <option value="in_progress">{{ tx('In Progress') }}</option>
            <option value="completed">{{ tx('Completed') }}</option>
            <option value="blocked">{{ tx('Blocked') }}</option>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-task-priority">{{ tx('Priority') }}</label>
          <select id="wk-task-priority" v-model="taskForm.priority" class="sel">
            <option value="low">{{ tx('Low') }}</option>
            <option value="medium">{{ tx('Medium') }}</option>
            <option value="high">{{ tx('High') }}</option>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-task-start">{{ tx('Start Date') }}</label>
          <input id="wk-task-start" v-model="taskForm.start_date" type="date" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-task-due">{{ tx('Due Date') }}</label>
          <input id="wk-task-due" v-model="taskForm.due_date" type="date" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-task-days">{{ tx('Estimated Days') }}</label>
          <input id="wk-task-days" v-model="taskForm.estimated_days" type="number" min="1" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-task-progress">{{ tx('Progress %') }}</label>
          <input id="wk-task-progress" v-model="taskForm.progress_pct" type="number" min="0" max="100" class="inp" />
        </div>
        </div>
        <div v-if="project.tasks.length > 0" class="fld">
          <label class="fld-label" for="wk-task-after">{{ tx('Depends On (runs after)') }}</label>
          <select id="wk-task-after" v-model="taskForm.depends_on_task_id" class="sel">
            <option :value="null">{{ tx('— None —') }}</option>
            <template v-for="t in project.tasks" :key="t.id">
              <option v-if="!editingTask || t.id !== editingTask.id" :value="t.id">#{{ t.order }} {{ t.name }}</option>
            </template>
          </select>
        </div>
        <div class="fld">
          <span id="wk-assign-label" class="fld-label">{{ tx('Assign To') }}</span>
          <div class="wk-assign" role="group" aria-labelledby="wk-assign-label">
            <button v-for="user in companyUsers" :key="user.id" type="button" class="btn sm" :class="{ 'btn-line': !taskForm.assignee_ids.includes(user.id) }" :aria-pressed="String(taskForm.assignee_ids.includes(user.id))" @click="toggleAssignee(user.id)"><span class="wk-avatar sm" aria-hidden="true">{{ user.name.charAt(0) }}</span> {{ user.name }}</button>
          </div>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="closeTaskModal">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="saving" @click="saveTask">{{ saving ? tx('Saving...') : (editingTask ? tx('Update Task') : tx('Add Task')) }}</button>
      </template>
    </ZvModal>

    <!-- log time on a task -->
    <ZvModal :open="!!(showLogModal && loggingTask)" :title="tx('Log Time')" :subtitle="loggingTask?.name || ''" dismiss="backdrop" @close="showLogModal = false">
      <div class="wk-form">
        <div class="wk-pair">
        <div class="fld">
          <label class="fld-label" for="wk-log-date">{{ tx('Date *') }}</label>
          <input id="wk-log-date" v-model="logForm.log_date" type="date" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-log-hours">{{ tx('Hours *') }}</label>
          <input id="wk-log-hours" v-model="logForm.hours" type="number" min="0.25" max="24" step="0.25" :placeholder="tx('e.g. 3.5')" class="inp" />
        </div>
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-log-progress">{{ tx('Update Progress %') }} <span class="mute">{{ tx('(optional)') }}</span></label>
          <div class="row gap3">
            <input id="wk-log-progress" v-model="logForm.progress_pct" type="range" min="0" max="100" step="5" class="wk-range" />
            <b class="num wk-range-value">{{ logForm.progress_pct || 0 }}%</b>
          </div>
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-log-notes">{{ tx('Notes') }}</label>
          <textarea id="wk-log-notes" v-model="logForm.notes" rows="2" :placeholder="tx('What did you accomplish?')" class="inp"></textarea>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="showLogModal = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn wk-green" :disabled="saving" @click="saveLog">{{ saving ? tx('Saving...') : tx('Log Time') }}</button>
      </template>
    </ZvModal>

    <!-- add an external expense -->
    <ZvModal :open="showExpenseModal" :title="tx('Add External Expense')" dismiss="backdrop" @close="showExpenseModal = false">
      <div class="wk-form">
        <div class="fld">
          <label class="fld-label" for="wk-exp-category">{{ tx('Category *') }}</label>
          <select id="wk-exp-category" v-model="expenseForm.category" class="sel">
            <optgroup :label="tx('People')">
              <option value="consultant">{{ tx('Consultant') }}</option>
              <option value="freelancer">{{ tx('Freelancer') }}</option>
              <option value="legal">{{ tx('Legal Fees') }}</option>
              <option value="accounting">{{ tx('Accounting & Audit') }}</option>
              <option value="training">{{ tx('Training') }}</option>
            </optgroup>
            <optgroup :label="tx('Technology')">
              <option value="software">{{ tx('Software / IT') }}</option>
              <option value="saas_subscription">{{ tx('SaaS Subscription') }}</option>
              <option value="hardware">{{ tx('Hardware / Equipment') }}</option>
            </optgroup>
            <optgroup :label="tx('Operations')">
              <option value="purchase">{{ tx('Purchase') }}</option>
              <option value="raw_materials">{{ tx('Raw Materials') }}</option>
              <option value="maintenance">{{ tx('Maintenance & Repair') }}</option>
              <option value="logistics">{{ tx('Logistics & Shipping') }}</option>
              <option value="insurance">{{ tx('Insurance') }}</option>
            </optgroup>
            <optgroup :label="tx('Commercial')">
              <option value="marketing">{{ tx('Marketing') }}</option>
              <option value="travel">{{ tx('Travel') }}</option>
              <option value="accommodation">{{ tx('Accommodation') }}</option>
            </optgroup>
            <optgroup :label="tx('Finance & Admin')">
              <option value="government_fees">{{ tx('Government Fees') }}</option>
              <option value="bank_charges">{{ tx('Bank Charges') }}</option>
            </optgroup>
            <optgroup :label="tx('Other')">
              <option value="other">{{ tx('Other') }}</option>
            </optgroup>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-exp-label">{{ tx('Custom Label') }} <span class="mute">{{ tx('(optional — overrides category name in display)') }}</span></label>
          <input id="wk-exp-label" v-model="expenseForm.custom_category" type="text" :placeholder="expenseCategoryPlaceholder(expenseForm.category)" class="inp" />
          <p v-if="expenseForm.custom_category" class="small wk-blue mb0">{{ tx('Will display as:') }} <strong>{{ expenseForm.custom_category }}</strong></p>
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-exp-desc">{{ tx('Description *') }}</label>
          <input id="wk-exp-desc" v-model="expenseForm.description" type="text" :placeholder="tx('e.g. Legal review by Smith & Co')" class="inp" />
        </div>
        <div class="wk-pair">
        <div class="fld">
          <label class="fld-label" for="wk-exp-amount">{{ tx('Amount *') }}</label>
          <input id="wk-exp-amount" v-model="expenseForm.amount" type="number" min="0" step="0.01" placeholder="0.00" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-exp-date">{{ tx('Date *') }}</label>
          <input id="wk-exp-date" v-model="expenseForm.expense_date" type="date" class="inp" />
        </div>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="showExpenseModal = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-amber" :disabled="saving" @click="saveExpense">{{ saving ? tx('Saving...') : tx('Add Expense') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:      { type: Object, required: true },
  project:      { type: Object, required: true },
  companyUsers: { type: Array,  default: () => [] },
})

// Make project reactive so we can update it after API calls
const project = reactive(JSON.parse(JSON.stringify(props.project)))

const viewMode    = ref('list')
const saving      = ref(false)
const expandedTasks = ref([])

// ── Task Modal ──
const showAddTaskModal = ref(false)
const editingTask      = ref(null)
const emptyTaskForm = () => ({
  name: '', description: '', status: 'not_started', priority: 'medium',
  estimated_days: '', start_date: '', due_date: '', progress_pct: 0,
  depends_on_task_id: null, assignee_ids: []
})
const taskForm = reactive(emptyTaskForm())

function openEditTask(task) {
  editingTask.value = task
  Object.assign(taskForm, {
    name:               task.name,
    description:        task.description || '',
    status:             task.status,
    priority:           task.priority,
    estimated_days:     task.estimated_days || '',
    start_date:         task.start_date || '',
    due_date:           task.due_date || '',
    progress_pct:       task.progress_pct || 0,
    depends_on_task_id: task.depends_on_task_id || null,
    assignee_ids:       task.assignees.map(a => a.id),
  })
}
function closeTaskModal() {
  showAddTaskModal.value = false
  editingTask.value = null
  Object.assign(taskForm, emptyTaskForm())
}
function toggleAssignee(uid) {
  const idx = taskForm.assignee_ids.indexOf(uid)
  if (idx >= 0) taskForm.assignee_ids.splice(idx, 1)
  else taskForm.assignee_ids.push(uid)
}

// ── Log Modal ──
const showLogModal = ref(false)
const loggingTask  = ref(null)
const logForm = reactive({ log_date: '', hours: '', notes: '', progress_pct: 0 })

function openLogModal(task) {
  loggingTask.value = task
  Object.assign(logForm, {
    log_date: todayLocal(),
    hours: '',
    notes: '',
    progress_pct: task.progress_pct || 0,
  })
  showLogModal.value = true
}

// ── Expense Modal ──
const showExpenseModal = ref(false)
  const expenseForm = reactive({
    category: 'consultant', custom_category: '', description: '', amount: '', expense_date: ''
  })

// ── Computed ──
const doneTasks = computed(() => project.tasks.filter(t => t.status === 'completed').length)
const totalHours = computed(() => project.tasks.reduce((sum, t) => sum + t.total_hours, 0))
const overallProgress = computed(() => {
  if (!project.tasks.length) return 0
  return Math.round(project.tasks.reduce((sum, t) => sum + t.progress_pct, 0) / project.tasks.length)
})

const kanbanColumns = [
  { status: 'not_started', label: tx('Not Started'), headerClass: '' },
  { status: 'in_progress', label: tx('In Progress'),  headerClass: 'tone-blue' },
  { status: 'blocked',     label: tx('Blocked'),       headerClass: 'tone-red' },
  { status: 'completed',   label: tx('Completed'),     headerClass: 'tone-green' },
]

function tasksByStatus(status) { return project.tasks.filter(t => t.status === status) }
function taskOrderById(id) { return project.tasks.find(t => t.id === id)?.order || id }
function toggleTask(id) {
  const idx = expandedTasks.value.indexOf(id)
  if (idx >= 0) expandedTasks.value.splice(idx, 1)
  else expandedTasks.value.push(id)
}

// ── API Calls ──
function todayLocal() {
  const n = new Date()
  const p = (v) => String(v).padStart(2, '0')
  return `${n.getFullYear()}-${p(n.getMonth() + 1)}-${p(n.getDate())}`
}
function accepted(res, what) {
  if (res && res.ok) return true
  window.alert(`The ${what} could not be saved. Please try again.`)
  return false
}
function apiFetch(url, opts = {}) {
  const token = document.cookie.split(';').find(c => c.trim().startsWith('XSRF-TOKEN='))
  const xsrf  = token ? decodeURIComponent(token.trim().split('=')[1]) : ''
  return fetch(url, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf },
    ...opts,
  })
}
const base = `/companies/${props.company.id}/projects/${props.project.id}`

async function refreshProject() {
  const res = await apiFetch(`${base}/refresh`)
  if (!res.ok) return
  const data = await res.json()
  Object.assign(project, data)
}

async function saveTask() {
  if (!taskForm.name.trim()) return
  saving.value = true
  const url = editingTask.value ? `${base}/tasks/${editingTask.value.id}` : `${base}/tasks`
  const method = editingTask.value ? 'PUT' : 'POST'
  const res = await apiFetch(url, { method, body: JSON.stringify(taskForm) })
  saving.value = false
  if (!accepted(res, 'task')) return
  closeTaskModal()
  await refreshProject()
}

async function deleteTask(taskId) {
  if (!confirm(tx('Delete this task and all its time logs?'))) return
  const res = await apiFetch(`${base}/tasks/${taskId}`, { method: 'DELETE' })
  if (!accepted(res, 'task deletion')) return
  await refreshProject()
}

async function saveLog() {
  if (!logForm.log_date || !logForm.hours) return
  saving.value = true
  const res = await apiFetch(`${base}/tasks/${loggingTask.value.id}/logs`, {
    method: 'POST', body: JSON.stringify(logForm)
  })
  saving.value = false
  if (!accepted(res, 'time log')) return
  showLogModal.value = false
  await refreshProject()
}

async function deleteLog(taskId, logId) {
  const res = await apiFetch(`${base}/tasks/${taskId}/logs/${logId}`, { method: 'DELETE' })
  if (!accepted(res, 'log deletion')) return
  await refreshProject()
}

async function saveExpense() {
  if (!expenseForm.description || !expenseForm.amount || !expenseForm.expense_date) return
  saving.value = true
  const res = await apiFetch(`${base}/expenses`, { method: 'POST', body: JSON.stringify(expenseForm) })
  saving.value = false
  if (!accepted(res, 'expense')) return
  showExpenseModal.value = false
  Object.assign(expenseForm, { category: 'consultant', custom_category: '', description: '', amount: '', expense_date: '' })
  await refreshProject()
}

async function deleteExpense(expId) {
  if (!confirm(tx('Delete this expense?'))) return
  const res = await apiFetch(`${base}/expenses/${expId}`, { method: 'DELETE' })
  if (!accepted(res, 'expense deletion')) return
  await refreshProject()
}

// ── Formatting ──
function fmtDate(d) {
  if (!d) return ''
  return new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' })
}
function fmtMoney(v) {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: project.currency || 'USD', maximumFractionDigits: 0 }).format(v || 0)
}
function isOverdue(due, status) {
  if (!due || status === 'completed') return false
  return String(due).slice(0, 10) < todayLocal()
}
function statusLabel(s) {
  return { not_started: tx('Not Started'), in_progress: tx('In Progress'), on_hold: tx('On Hold'), completed: 'Completed', cancelled: 'Cancelled' }[s] || s
}
// a tag in a tone ('wk-tag tone-x'), or grey ('wk-flat') when there is none
const tag = tone => (tone ? 'wk-tag ' + tone : 'wk-flat')
function statusBadgeClass(s) {
  return tag({ in_progress: 'tone-blue', on_hold: 'tone-amber', completed: 'tone-green', cancelled: 'tone-red' }[s])
}
function taskStatusLabel(s) {
  return { not_started: tx('Not Started'), in_progress: tx('In Progress'), completed: 'Done', blocked: 'Blocked' }[s] || s
}
const TASK_TONE = { in_progress: 'tone-blue', completed: 'tone-green', blocked: 'tone-red' }
function taskStatusBadgeClass(s) {
  return tag(TASK_TONE[s])
}
function taskStatusDotClass(s) {
  return TASK_TONE[s] || ''
}
function priorityBadgeClass(p) {
  return tag({ medium: 'tone-amber', high: 'tone-red' }[p])
}
// each expense category in a tone; the ones without one in grey
function expenseCategoryClass(c) {
    const map = {
      consultant: 'tone-violet', freelancer: 'tone-violet', legal: 'tone-red', accounting: 'wk-orange',
      training: 'tone-amber', software: 'tone-blue', saas_subscription: 'tone-cyan', hardware: 'tone-blue',
      purchase: 'tone-amber', raw_materials: 'tone-green', logistics: 'tone-cyan', insurance: 'tone-violet',
      marketing: 'tone-pink', travel: 'tone-green', accommodation: 'tone-green',
    }
    return tag(map[c])
  }

// ADD this new function right after expenseCategoryClass:
  function expenseCategoryPlaceholder(c) {
    const map = {
      consultant: tx('McKinsey Strategy Review'),
      freelancer: tx('John Doe — UX Design'),
      legal: tx('Smith & Co — SPA Review'),
      accounting: tx('KPMG — Annual Audit'),
      training: tx('Excel Advanced Course'),
      software: tx('Custom ERP Module'),
      saas_subscription: tx('Salesforce CRM'),
      hardware: tx('Dell Servers x5'),
      purchase: tx('Office Furniture'),
      raw_materials: tx('Steel Coils Q1'),
      maintenance: tx('AC Overhaul — HQ'),
      logistics: tx('DHL — Q3 Shipments'),
      insurance: tx('Property Insurance 2026'),
      marketing: tx('Google Ads Campaign'),
      travel: tx('Board Meeting — Dubai'),
      accommodation: tx('Marriott — 3 nights'),
      government_fees: tx('Commercial Registry Renewal'),
      bank_charges: tx('LC Issuance Fees'),
      other: tx('Add a specific label...'),
    }
    return map[c] || tx('Describe this expense...')
  }

</script>

<style scoped>
.wk-back {
  display: inline-block;
  margin-bottom: 2px;
  color: var(--mute);
}

.wk-back:hover {
  color: var(--ink);
}

.wk-title {
  min-width: 0;
}

.wk-name {
  flex-wrap: wrap;
}

.wk-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.wk-page .card,
.wk-page .tiles {
  margin-bottom: 0;
}

.wk-tiles {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 160px), 1fr));
}

.wk-tiles > .tile > b {
  font-size: 22px;
}

.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.wk-amber { --tc: var(--k2); }

.wk-strong { font-weight: 700; }
.wk-blue { color: var(--blue-ink); }

/* a tag in its tone, the ones without one in grey */
.wk-status {
  flex-shrink: 0;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.wk-tag {
  background: color-mix(in srgb, var(--tone, var(--blue)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--blue)) 62%, var(--ink));
}

.wk-flat {
  background: var(--surface-3);
  color: var(--mute);
}

/* there is no orange token: orange is amber and red mixed */
.wk-orange {
  --tone: color-mix(in srgb, var(--amber) 55%, var(--red));
  background: color-mix(in srgb, var(--tone) 14%, var(--card));
  color: color-mix(in srgb, var(--tone) 62%, var(--ink));
}

.wk-progress-head {
  justify-content: space-between;
  margin-bottom: 6px;
}

.wk-meter {
  display: block;
  overflow: hidden;
  height: 6px;
  border-radius: 999px;
  background: var(--surface-3);
}

.wk-meter.wk-big {
  height: 10px;
}

.wk-meter > span {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--tone, var(--blue));
  transition: width 0.3s;
}

.wk-dates {
  display: flex;
  gap: var(--s5);
  margin-top: 6px;
}

.wk-empty {
  max-width: none;
  align-items: center;
}

.wk-tasks {
  display: grid;
  gap: var(--s2);
}

.wk-task {
  padding: 0;
  overflow: hidden;
}

.wk-task-row {
  cursor: pointer;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s3);
  padding: 10px 14px;
}

.wk-task-toggle {
  display: flex;
  flex: 1 1 280px;
  align-items: center;
  gap: var(--s3);
  min-width: 0;
  padding: 0;
  border: 0;
  background: none;
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.wk-order {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border-radius: var(--r-sm);
  background: var(--surface-3);
  color: var(--mute);
  font-size: 12px;
  font-weight: 700;
}

.wk-dot {
  display: inline-block;
  flex-shrink: 0;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--tone, var(--faint));
}

.wk-task-name {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.wk-task-name strong,
.wk-task-desc {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.wk-chev {
  margin-inline-start: auto;
  color: var(--mute);
  transition: transform 0.15s;
}

.wk-chev.wk-open {
  transform: rotate(180deg);
}

.wk-task-progress {
  display: grid;
  gap: 2px;
  width: 80px;
}

.wk-avatars {
  display: flex;
}

.wk-avatar {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  margin-inline-start: -4px;
  border: 2px solid var(--card);
  border-radius: 50%;
  background: var(--blue);
  color: var(--card);
  font-size: 11px;
  font-weight: 700;
}

.wk-avatar:first-child {
  margin-inline-start: 0;
}

.wk-avatar.wk-more {
  background: var(--surface-3);
  color: var(--mute);
}

.wk-avatar.sm {
  width: 18px;
  height: 18px;
  margin: 0;
  border: 0;
  font-size: 10px;
}

.wk-tools {
  display: flex;
  gap: 4px;
}

.wk-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  font-size: 13px;
  cursor: pointer;
}

.wk-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.wk-ic.wk-log {
  color: var(--pos);
}

.wk-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.wk-logs {
  padding: 10px 14px;
  border-top: 1px solid var(--line);
  background: var(--surface-2);
}

.wk-logs ul {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.wk-logs li {
  flex-wrap: nowrap;
  padding: 6px 10px;
  border-radius: var(--r-sm);
  background: var(--card);
}

.wk-log-user {
  width: 96px;
  flex-shrink: 0;
}

.wk-log-notes {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.wk-end {
  margin-inline-start: auto;
}

/* the kanban columns, each headed in the tone of its status */
.wk-kanban {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr));
  gap: var(--s4);
}

.wk-col {
  padding: 0;
  overflow: hidden;
  border-top: 4px solid var(--tone, var(--line-2));
}

.wk-col-head {
  justify-content: space-between;
  padding: 10px 14px;
  background: color-mix(in srgb, var(--tone, var(--line)) 10%, var(--card));
}

.wk-col-body {
  display: grid;
  gap: var(--s2);
  min-height: 160px;
  align-content: start;
  padding: 12px;
}

.wk-kcard {
  display: grid;
  gap: 6px;
  padding: 10px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.wk-kcard-head,
.wk-kcard-meta,
.wk-kcard-foot {
  justify-content: space-between;
  gap: var(--s2);
}

.wk-hover {
  opacity: 0;
  transition: opacity 0.15s;
}

.wk-kcard:hover .wk-hover,
.wk-kcard:focus-within .wk-hover {
  opacity: 1;
}

.wk-none {
  padding: var(--s4) 0;
}

.wk-exp-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.wk-exp-total {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
}

.wk-exp-total b {
  font-size: 18px;
}

/* the dialogs */
.wk-form {
  display: grid;
  gap: var(--s3);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.wk-pair {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.wk-assign {
  display: flex;
  flex-wrap: wrap;
  gap: var(--s2);
}

.wk-range {
  flex: 1;
  accent-color: var(--blue);
}

.wk-range-value {
  width: 44px;
  text-align: end;
}

.btn.wk-green {
  border-color: var(--green);
  background: var(--green);
  color: var(--card);
}
</style>
