<template>
  <Head :title="tx('Projects — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="small wk-back">← {{ company.name }}</Link>
        <p class="eyebrow">{{ tx('Projects') }}</p>
        <h2>{{ tx('Project & Task Management') }}</h2>
        <p class="lead mb0">{{ tx('{n} project{v}', { n: projects.length, v: projects.length !== 1 ? 's' : '' }) }}</p>
      </div>
      <div class="actions">
        <button type="button" class="btn btn-line" @click="openCostRatesModal">{{ tx('💰 Cost Rates') }}</button>
        <button type="button" class="btn" @click="openCreateModal">{{ tx('+ New Project') }}</button>
      </div>
    </div>

    <p v-if="flash" class="note ok">{{ flash }}</p>

    <div v-if="projects.length === 0" class="empty wk-empty">
      <strong>{{ tx('No projects yet') }}</strong>
      <p class="mute small mb0">{{ tx('Create your first project to start tracking tasks and costs') }}</p>
      <button type="button" class="btn" @click="openCreateModal">{{ tx('+ Create Project') }}</button>
    </div>

    <div v-else class="wk-grid">
      <article v-for="proj in projects" :key="proj.id" class="card wk-project" :class="statusBarClass(proj.status)">
        <div class="wk-project-head">
          <div class="wk-project-title">
            <p v-if="proj.phase" class="eyebrow mb0">{{ proj.phase }}</p>
            <h3 class="mb0">{{ proj.name }}</h3>
          </div>
          <span class="badge wk-status" :class="statusBadgeClass(proj.status)">{{ statusLabel(proj.status) }}</span>
        </div>
        <p v-if="proj.description" class="small mute mb0 wk-desc">{{ tx(proj.description) }}</p>

        <div>
          <div class="row wk-progress-head">
            <span class="small mute">{{ tx('Tasks') }}</span>
            <b class="small num">{{ proj.task_done }} / {{ proj.task_total }}</b>
          </div>
          <div class="wk-meter" role="progressbar" :aria-valuenow="proj.task_done" aria-valuemin="0" :aria-valuemax="proj.task_total" :aria-label="tx('Tasks done in {name}', { name: proj.name })"><span :style="{ width: (proj.task_total > 0 ? Math.round(proj.task_done / proj.task_total * 100) : 0) + '%' }"></span></div>
        </div>

        <p v-if="proj.start_date || proj.end_date" class="small mute mb0"><span v-if="proj.start_date">📅 {{ fmtDate(proj.start_date) }}</span><span v-if="proj.end_date"> → {{ fmtDate(proj.end_date) }}</span></p>

        <div v-if="proj.total_cost > 0" class="row wk-cost">
          <span class="small mute">{{ tx('External Cost') }}</span>
          <b class="t-amber num">{{ fmtMoney(proj.total_cost, proj.currency) }}</b>
        </div>

        <div class="wk-foot">
          <Link :href="`/companies/${company.id}/projects/${proj.id}`" class="btn btn-line sm wk-open">{{ tx('Open Project →') }}</Link>
          <button type="button" class="wk-ic" :aria-label="tx('Edit {name}', { name: proj.name })" :title="tx('Edit')" @click="openEditModal(proj)">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
          </button>
          <button type="button" class="wk-ic dng" :aria-label="tx('Delete {name}', { name: proj.name })" :title="tx('Delete')" @click="confirmDelete(proj)">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
          </button>
        </div>
      </article>
    </div>

    <!-- a project -->
    <ZvModal :open="showProjectModal" :title="editingProject ? tx('Edit Project') : tx('New Project')" dismiss="backdrop" @close="showProjectModal = false">
      <div class="wk-form">
        <div class="fld">
          <label class="fld-label" for="wk-name">{{ tx('Project Name *') }}</label>
          <input id="wk-name" v-model="form.name" type="text" :placeholder="tx('e.g. Acquisition Due Diligence')" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-phase">{{ tx('Phase / Category') }}</label>
          <input id="wk-phase" v-model="form.phase" type="text" :placeholder="tx('e.g. Phase 1: Due Diligence')" class="inp" />
        </div>
        <div class="fld">
          <label class="fld-label" for="wk-description">{{ tx('Description') }}</label>
          <textarea id="wk-description" v-model="form.description" rows="2" :placeholder="tx('Brief project summary...')" class="inp"></textarea>
        </div>
        <div class="wk-pair">
          <div class="fld">
            <label class="fld-label" for="wk-status">{{ tx('Status') }}</label>
            <select id="wk-status" v-model="form.status" class="sel">
              <option value="not_started">{{ tx('Not Started') }}</option>
              <option value="in_progress">{{ tx('In Progress') }}</option>
              <option value="on_hold">{{ tx('On Hold') }}</option>
              <option value="completed">{{ tx('Completed') }}</option>
              <option value="cancelled">{{ tx('Cancelled') }}</option>
            </select>
          </div>
          <div class="fld">
            <label class="fld-label" for="wk-currency">{{ tx('Currency') }}</label>
            <input id="wk-currency" v-model="form.currency" type="text" :placeholder="tx('USD')" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="wk-start">{{ tx('Start Date') }}</label>
            <input id="wk-start" v-model="form.start_date" type="date" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="wk-end">{{ tx('End Date') }}</label>
            <input id="wk-end" v-model="form.end_date" type="date" class="inp" />
          </div>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="showProjectModal = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="saving" @click="saveProject">{{ saving ? tx('Saving...') : (editingProject ? tx('Update Project') : tx('Create Project')) }}</button>
      </template>
    </ZvModal>

    <!-- the team cost rates -->
    <ZvModal :open="showCostRatesModal" :title="tx('Team Cost Rates')" :subtitle="tx('Set hourly or daily rates per user to calculate project labor costs')" wide dismiss="backdrop" @close="showCostRatesModal = false">
      <div class="tw nomax">
        <table>
          <thead>
            <tr>
              <th>{{ tx('Team Member') }}</th>
              <th class="tc">{{ tx('Hourly Rate') }}</th>
              <th class="tc">{{ tx('Daily Rate') }}</th>
              <th class="tc">{{ tx('Currency') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in companyUsers" :key="user.id">
              <td><strong>{{ user.name }}</strong></td>
              <td><input v-model="rateForm[user.id].hourly_rate" type="number" min="0" step="0.01" placeholder="0.00" class="inp wk-rate" :aria-label="tx('Hourly rate of {name}', { name: user.name })" /></td>
              <td><input v-model="rateForm[user.id].daily_rate" type="number" min="0" step="0.01" placeholder="0.00" class="inp wk-rate" :aria-label="tx('Daily rate of {name}', { name: user.name })" /></td>
              <td><input v-model="rateForm[user.id].currency" type="text" :placeholder="tx('USD')" class="inp wk-rate" :aria-label="tx('Currency of {name}', { name: user.name })" /></td>
            </tr>
          </tbody>
        </table>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="showCostRatesModal = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="saving" @click="saveCostRates">{{ saving ? tx('Saving...') : tx('Save Rates') }}</button>
      </template>
    </ZvModal>

    <!-- the delete question -->
    <ZvModal :open="!!deleteTarget" :title="tx('Delete Project?')" @close="deleteTarget = null">
      <p class="mb0">{{ tx('This will permanently delete') }} <strong>{{ deleteTarget?.name }}</strong> {{ tx('and all its tasks, logs, and expenses.') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="deleteProject">{{ tx('Delete') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:      { type: Object, required: true },
  projects:     { type: Array,  default: () => [] },
  companyUsers: { type: Array,  default: () => [] },
  costRates:    { type: Object, default: () => ({}) },
})

const flash = ref(null)
const saving = ref(false)
const showProjectModal  = ref(false)
const showCostRatesModal = ref(false)
const editingProject = ref(null)
const deleteTarget = ref(null)

// ── Project Form ──
const emptyForm = () => ({
  name: '', description: '', phase: '', status: 'not_started',
  start_date: '', end_date: '', currency: props.company.currency || 'EGP'
})
const form = reactive(emptyForm())

function openCreateModal() {
  editingProject.value = null
  Object.assign(form, emptyForm())
  showProjectModal.value = true
}
function openEditModal(proj) {
  editingProject.value = proj
  Object.assign(form, {
    name: proj.name, description: proj.description || '',
    phase: proj.phase || '', status: proj.status,
    start_date: proj.start_date || '', end_date: proj.end_date || '',
    currency: proj.currency || props.company.currency || 'EGP',
  })
  showProjectModal.value = true
}

async function saveProject() {
  if (!form.name.trim()) return
  saving.value = true
  const url = editingProject.value
    ? `/companies/${props.company.id}/projects/${editingProject.value.id}`
    : `/companies/${props.company.id}/projects`
  const method = editingProject.value ? 'PUT' : 'POST'
  const res = await apiFetch(url, { method, body: JSON.stringify(form) })
  saving.value = false
  if (!res.ok) { window.alert(tx('The project could not be saved. Please try again.')); return }
  showProjectModal.value = false
  window.location.reload()
}

function confirmDelete(proj) { deleteTarget.value = proj }

async function deleteProject() {
  const res = await apiFetch(`/companies/${props.company.id}/projects/${deleteTarget.value.id}`, { method: 'DELETE' })
  deleteTarget.value = null
  if (!res.ok) { window.alert(tx('The project could not be deleted. Please try again.')); return }
  window.location.reload()
}

// ── Cost Rates Form ──
const rateForm = reactive({})
function openCostRatesModal() {
  props.companyUsers.forEach(u => {
    const existing = props.costRates[u.id]
    rateForm[u.id] = {
      hourly_rate: existing?.hourly_rate ?? '',
      daily_rate:  existing?.daily_rate ?? '',
      currency:    existing?.currency ?? props.company.currency ?? 'EGP',
    }
  })
  showCostRatesModal.value = true
}
async function saveCostRates() {
  saving.value = true
  const rates = props.companyUsers.map(u => ({
    user_id:     u.id,
    hourly_rate: rateForm[u.id].hourly_rate || null,
    daily_rate:  rateForm[u.id].daily_rate || null,
    currency:    rateForm[u.id].currency || props.company.currency || 'EGP',
  }))
  const res = await apiFetch(`/companies/${props.company.id}/projects/cost-rates`, {
    method: 'POST', body: JSON.stringify({ rates })
  })
  saving.value = false
  if (!res.ok) { window.alert(tx('The cost rates could not be saved. Please try again.')); return }
  showCostRatesModal.value = false
  flash.value = tx('Cost rates saved.')
  setTimeout(() => flash.value = null, 3000)
}

// ── Helpers ──
function apiFetch(url, opts = {}) {
  const token = document.cookie.split(';').find(c => c.trim().startsWith('XSRF-TOKEN='))
  const xsrf  = token ? decodeURIComponent(token.trim().split('=')[1]) : ''
  return fetch(url, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf },
    ...opts,
  })
}

function fmtDate(d) {
  if (!d) return ''
  return new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' })
}
function fmtMoney(v, cur) {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: cur || 'USD', maximumFractionDigits: 0 }).format(v)
}
function statusLabel(s) {
  return { not_started: tx('Not Started'), in_progress: tx('In Progress'), on_hold: tx('On Hold'), completed: 'Completed', cancelled: 'Cancelled' }[s] || s
}
// the tone of a project status: its card edge and its badge (not started in grey)
const STATUS_TONE = { in_progress: 'tone-blue', on_hold: 'tone-amber', completed: 'tone-green', cancelled: 'tone-red' }
function statusBarClass(s) {
  return STATUS_TONE[s] || ''
}
function statusBadgeClass(s) {
  return STATUS_TONE[s] ? 'wk-tag ' + STATUS_TONE[s] : 'wk-flat'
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

.wk-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

.wk-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: var(--s4);
}

/* a project card carries the tone of its status on its top edge */
.wk-project {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s3);
  margin-bottom: 0;
  border-top: 4px solid var(--tone, var(--line-2));
}

.wk-project-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s2);
}

.wk-project-title {
  min-width: 0;
}

.wk-project-title h3 {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.wk-status {
  flex-shrink: 0;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

/* a status badge in its tone, not started in grey */
.wk-tag {
  background: color-mix(in srgb, var(--tone, var(--blue)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--blue)) 62%, var(--ink));
}

.wk-flat {
  background: var(--surface-3);
  color: var(--mute);
}

.wk-desc {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.wk-progress-head {
  justify-content: space-between;
  margin-bottom: 4px;
}

.wk-meter {
  overflow: hidden;
  height: 6px;
  border-radius: 999px;
  background: var(--surface-3);
}

.wk-meter > span {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--blue);
  transition: width 0.3s;
}

.wk-cost {
  justify-content: space-between;
  padding: 8px 12px;
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.wk-foot {
  display: flex;
  align-items: center;
  gap: 6px;
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.wk-open {
  flex: 1;
  justify-content: center;
}

.wk-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.wk-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.wk-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.wk-ic svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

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

.wk-rate.inp {
  width: 100%;
  text-align: center;
}
</style>
