<template>
  <Head title="Expense Analysis — Upload" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <h2>Expense Analysis</h2>
        <p class="lead mb0">{{ company.name }} — Upload expense data</p>
      </div>
      <div class="actions">
        <nav class="seg" aria-label="Expense Analysis">
          <a :href="`/companies/${company.id}/expenses/dashboard`" class="btn btn-line sm">Dashboard</a>
          <span class="btn sm" aria-current="page">Upload</span>
          <a :href="`/companies/${company.id}/expenses/reports`" class="btn btn-line sm">Reports</a>
        </nav>
        <a :href="`/companies/${company.id}/sales`" class="btn btn-amber sm">↗ Sales Dashboard</a>
      </div>
    </div>

    <!-- what the server said -->
    <div v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</div>
    <div v-if="deleteSuccess" class="note ok">✓ Upload and all its data deleted successfully.</div>

    <!-- step 1: the template -->
    <section class="card">
      <p class="eyebrow">Step 1 — Download Template</p>
      <p class="mute">
        Download the Excel template, fill in your expense data, then upload below.
        The template has 5 columns: <strong class="up-ink">Date, Expense Category, Expense Sub Category, Expense Name, Expense Amount</strong>.
      </p>
      <a :href="`/companies/${company.id}/expenses/template`" class="btn">
        <ZvIcon name="download" :size="16" />
        Download Excel Template
      </a>
      <p class="eyebrow mt4">Column Guide</p>
      <div class="col-guide">
        <div class="col-item"><strong>Date</strong><span class="mute">Required</span></div>
        <div class="col-item"><strong>Expense Category</strong><span class="mute">Required (e.g. COGS)</span></div>
        <div class="col-item"><strong>Expense Sub Category</strong><span class="pos">Optional</span></div>
        <div class="col-item"><strong>Expense Name</strong><span class="mute">Required (e.g. Salaries)</span></div>
        <div class="col-item"><strong>Expense Amount</strong><span class="mute">Required (numeric)</span></div>
      </div>
    </section>

    <!-- step 2: the file -->
    <section class="card">
      <p class="eyebrow">Step 2 — Upload Your File</p>

      <form @submit.prevent="submitUpload">
        <div class="drop" :class="{ over: dragging }"
          @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="handleDrop" @click="$refs.fileInput.click()">
          <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" hidden @change="handleFileSelect" />
          <template v-if="!selectedFile">
            <h3>Drag &amp; drop your Excel file here</h3>
            <p class="mute small mb0">or click to browse — .xlsx, .xls, .csv supported</p>
            <p class="mute small mb0">Maximum 50,000 rows</p>
          </template>
          <div v-else class="up-file">
            <div>
              <strong>{{ selectedFile.name }}</strong>
              <p class="mute small mb0">{{ (selectedFile.size / 1024).toFixed(1) }} KB</p>
            </div>
            <button type="button" class="xbtn" aria-label="Remove the file" @click.stop="clearFile">✕</button>
          </div>
        </div>

        <div class="up-grid mt3">
          <label class="fld">
            <span class="fld-label">Period From <span class="neg">*</span></span>
            <input v-model="form.period_from" type="date" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">Period To <span class="neg">*</span></span>
            <input v-model="form.period_to" type="date" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">Date Format in File <span class="neg">*</span></span>
            <select v-model="form.date_format" class="sel">
              <option value="DD/MM/YYYY">DD/MM/YYYY (e.g. 25/01/2024)</option>
              <option value="MM/DD/YYYY">MM/DD/YYYY (e.g. 01/25/2024)</option>
              <option value="YYYY/MM/DD">YYYY/MM/DD (e.g. 2024/01/25)</option>
              <option value="DD-MM-YYYY">DD-MM-YYYY (e.g. 25-01-2024)</option>
              <option value="MM-DD-YYYY">MM-DD-YYYY (e.g. 01-25-2024)</option>
              <option value="YYYY-MM-DD">YYYY-MM-DD (e.g. 2024-01-25)</option>
            </select>
          </label>
        </div>

        <div class="row mt3 up-submit">
          <button type="submit" class="btn" :disabled="!selectedFile || uploading">
            {{ uploading ? 'Uploading...' : 'Upload File' }}
          </button>
        </div>
      </form>
    </section>

    <!-- earlier uploads -->
    <section v-if="uploads.length > 0" class="card">
      <p class="eyebrow">Upload History</p>
      <div class="tw nomax">
        <table>
          <thead>
            <tr>
              <th>Uploaded</th>
              <th>Period</th>
              <th class="num">Rows</th>
              <th>Status</th>
              <th><span class="vh">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="u in uploadList" :key="u.id">
              <td class="nowrap">{{ u.created_at }}</td>
              <td class="nowrap">{{ u.period_from }} → {{ u.period_to }}</td>
              <td class="num">{{ u.row_count.toLocaleString() }}</td>
              <td>
                <span class="badge up-status" :class="{
                  'b-green': u.status === 'completed',
                  'b-red': u.status === 'failed',
                  'b-amber': u.status === 'processing',
                }">{{ u.status }}</span>
              </td>
              <td class="right">
                <button type="button" class="btn btn-line sm dng" :disabled="u.deleting" @click="confirmDelete(u)">
                  {{ u.deleting ? '...' : 'Delete' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- the delete question -->
    <ZvModal :open="!!deleteTarget" title="Delete Upload?" subtitle="This cannot be undone." @close="deleteTarget = null">
      <p class="mb2"><strong>{{ deleteTarget?.period_from }} → {{ deleteTarget?.period_to }}</strong></p>
      <div class="note bad mb0">⚠️ All {{ (deleteTarget?.row_count || 0).toLocaleString() }} data rows will be permanently deleted.</div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">Cancel</button>
        <button type="button" class="btn btn-red" @click="executeDelete">Yes, Delete Everything</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'

const props = defineProps({
  company: Object,
  uploads: { type: Array, default: () => [] },
})

const uploadList    = reactive(props.uploads.map(u => ({ ...u, deleting: false })))
const deleteTarget  = ref(null)
const deleteSuccess = ref(false)
const dragging      = ref(false)
const selectedFile = ref(null)
const uploading    = ref(false)

const form = useForm({
  file:        null,
  period_from: '',
  period_to:   '',
  date_format: 'DD/MM/YYYY',
})

function handleDrop(e) {
  dragging.value = false
  const file = e.dataTransfer.files[0]
  if (file) selectedFile.value = file
}

function handleFileSelect(e) {
  const file = e.target.files[0]
  if (file) selectedFile.value = file
}

function clearFile() {
  selectedFile.value = null
}

function confirmDelete(upload) { deleteTarget.value = upload }

async function executeDelete() {
  const upload = deleteTarget.value
  if (!upload) return
  deleteTarget.value = null
  upload.deleting = true
  try {
    await axios.delete(`/companies/${props.company.id}/expenses/uploads/${upload.id}`)
    const idx = uploadList.findIndex(u => u.id === upload.id)
    if (idx !== -1) uploadList.splice(idx, 1)
    deleteSuccess.value = true
    setTimeout(() => { deleteSuccess.value = false }, 4000)
  } catch(e) { console.error(e); upload.deleting = false }
}

function submitUpload() {
  if (!selectedFile.value) return
  uploading.value = true
  form.file = selectedFile.value
  form.post(`/companies/${props.company.id}/expenses/upload`, {
    onFinish: () => { uploading.value = false },
  })
}
</script>

<style scoped>
.up-ink {
  color: var(--ink);
}

.col-guide {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: var(--s2);
}

.col-item {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 8px 10px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
  font-size: 12.5px;
}

.up-file {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--s3);
  text-align: start;
}

.up-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: var(--s3);
}

.up-submit {
  justify-content: flex-end;
}

.up-status {
  text-transform: capitalize;
}
</style>
