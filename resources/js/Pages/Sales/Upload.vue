<template>
  <Head :title="tx('Upload Loan Data — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <h2>{{ tx('Upload Loan Data') }}</h2>
        <p class="lead mb0">{{ tx('Upload your filled Excel template to import loan data') }}</p>
      </div>
      <FlowSteps :steps="[
        { label: tx('Field Mapping'), href: `/companies/${company.id}/sales/field-mappings`, done: true },
        { label: tx('Upload Data'), current: true },
        { label: tx('Reports') },
      ]" />
    </div>

    <!-- what the server said -->
    <div v-if="$page.props.flash?.success" class="note ok">✓ {{ $page.props.flash.success }}</div>
    <div v-if="$page.props.errors?.file" class="note bad">⚠ {{ $page.props.errors.file }}</div>
    <div v-if="deleteSuccess" class="note ok">{{ tx('✓ Upload and all its data deleted successfully.') }}</div>

    <div class="note info">
      <strong>{{ tx('Upload Limits') }}</strong><br>
      {{ tx('Maximum') }} <strong>{{ tx('50,000 rows') }}</strong> {{ tx('per upload. For larger datasets, split by date range into multiple uploads. Supported formats:') }} <strong>{{ tx('.xlsx, .xls') }}</strong>
    </div>

    <!-- the upload form -->
    <section class="card">
      <p class="eyebrow">{{ tx('Upload New File') }}</p>

      <form enctype="multipart/form-data" @submit.prevent="submit">
        <div class="drop" :class="{ over: dragOver }"
          @dragover.prevent="dragOver = true" @dragleave.prevent="dragOver = false" @drop.prevent="onDrop" @click="fileInput.click()">
          <input ref="fileInput" type="file" accept=".xlsx,.xls" hidden @change="onFileSelect" />
          <template v-if="!selectedFile">
            <h3>{{ tx('Drop your Excel file here or click to browse') }}</h3>
            <p class="mute small mb0">{{ tx('Accepts .xlsx and .xls files') }}</p>
          </template>
          <div v-else class="up-file">
            <div>
              <strong>{{ selectedFile.name }}</strong>
              <p class="mute small mb0">{{ formatFileSize(selectedFile.size) }}</p>
            </div>
            <button type="button" class="xbtn" :aria-label="tx('Remove the file')" @click.stop="clearFile">✕</button>
          </div>
        </div>

        <div class="up-grid mt3">
          <label class="fld">
            <span class="fld-label">{{ tx('Period From') }}</span>
            <input v-model="form.period_from" type="date" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Period To') }}</span>
            <input v-model="form.period_to" type="date" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Date Format in File') }}</span>
            <select v-model="form.date_format" class="sel">
              <option v-for="f in dateFormats" :key="f.value" :value="f.value">{{ f.value }} — {{ f.example }}</option>
            </select>
          </label>
        </div>

        <div class="row mt3">
          <button type="submit" class="btn" :disabled="form.processing || !selectedFile">
            {{ form.processing ? tx('Uploading & Processing...') : tx('Upload & Import') }}
          </button>
          <Link :href="`/companies/${company.id}/sales/reports`" class="btn btn-line">{{ tx('Go to Reports →') }}</Link>
        </div>
      </form>
    </section>

    <!-- earlier uploads -->
    <section v-if="uploadList.length > 0" class="card">
      <div class="row up-head">
        <p class="eyebrow mb0">{{ tx('Upload History') }}</p>
        <p class="mute small mb0">{{ tx('Click Delete to remove an upload and all its data rows') }}</p>
      </div>
      <div class="tw nomax mt3">
        <table>
          <thead>
            <tr>
              <th>{{ tx('Period') }}</th>
              <th class="num">{{ tx('Rows') }}</th>
              <th>{{ tx('Format') }}</th>
              <th>{{ tx('Uploaded') }}</th>
              <th>{{ tx('Status') }}</th>
              <th><span class="vh">{{ tx('Actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="upload in uploadList" :key="upload.id">
              <td class="name-cell nowrap">{{ upload.period_from }} → {{ upload.period_to }}</td>
              <td class="num">{{ (upload.row_count || 0).toLocaleString() }}</td>
              <td><code>{{ upload.date_format }}</code></td>
              <td class="nowrap">{{ upload.created_at }}</td>
              <td><span :class="statusClass(upload.status)" class="up-status">{{ upload.status }}</span></td>
              <td class="right">
                <button type="button" class="btn btn-line sm dng" :disabled="upload.deleting" @click="confirmDelete(upload)">
                  {{ upload.deleting ? tx('Deleting...') : tx('Delete') }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- the delete question -->
    <ZvModal :open="!!deleteTarget" :title="tx('Delete Upload?')" :subtitle="tx('This cannot be undone.')" @close="deleteTarget = null">
      <p class="mb2"><strong>{{ deleteTarget?.period_from }} → {{ deleteTarget?.period_to }}</strong></p>
      <div class="note bad mb0">{{ tx('⚠️ All {n} data rows will be permanently deleted.', { n: (deleteTarget?.row_count || 0).toLocaleString() }) }}</div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="executeDelete">{{ tx('Yes, Delete Everything') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { Head, Link, useForm, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import FlowSteps from '@/Components/Zavero/FlowSteps.vue'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company: Object,
  uploads: { type: Array, default: () => [] },
})

// Make uploads reactive so we can mutate deleting state & remove rows
const uploadList    = reactive(props.uploads.map(u => ({ ...u, deleting: false })))
const dragOver      = ref(false)
const selectedFile  = ref(null)
const fileInput     = ref(null)
const deleteTarget  = ref(null)
const deleteSuccess = ref(false)

const dateFormats = [
  { value: 'DD/MM/YYYY', label: tx('Day / Month / Year'),  example: '25/02/2026' },
  { value: 'MM/DD/YYYY', label: tx('Month / Day / Year'),  example: '02/25/2026' },
  { value: 'YYYY/MM/DD', label: tx('Year / Month / Day'),  example: '2026/02/25' },
  { value: 'DD-MM-YYYY', label: tx('Day - Month - Year'),  example: '25-02-2026' },
  { value: 'MM-DD-YYYY', label: tx('Month - Day - Year'),  example: '02-25-2026' },
  { value: 'YYYY-MM-DD', label: tx('Year - Month - Day'),  example: '2026-02-25' },
]

const form = useForm({
  file:        null,
  period_from: '',
  period_to:   '',
  date_format: 'DD/MM/YYYY',
})

function onFileSelect(e) {
  const file = e.target.files[0]
  if (file) { selectedFile.value = file; form.file = file }
}

function onDrop(e) {
  dragOver.value = false
  const file = e.dataTransfer.files[0]
  if (file && (file.name.endsWith('.xlsx') || file.name.endsWith('.xls'))) {
    selectedFile.value = file
    form.file = file
  }
}

function clearFile() {
  selectedFile.value = null
  form.file = null
  if (fileInput.value) fileInput.value.value = ''
}

function formatFileSize(bytes) {
  if (bytes < 1024) return bytes + ' B'
  if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB'
  return (bytes / 1048576).toFixed(1) + ' MB'
}

// the ZAVERO badge of an upload's state
function statusClass(status) {
  const map = {
    completed:  'badge b-green',
    failed:     'badge b-red',
    processing: 'badge b-amber',
  }
  return map[status] || 'badge'
}

function submit() {
 form.post(route('company.sales.upload', { company: props.company.id }), { forceFormData: true })
}

// ── Delete flow ──
function confirmDelete(upload) {
  deleteTarget.value = upload
}

async function executeDelete() {
  const upload = deleteTarget.value
  if (!upload) return
  deleteTarget.value = null
  upload.deleting = true
  try {
    await axios.delete(`/companies/${props.company.id}/sales/uploads/${upload.id}`)
    // Remove from list
    const idx = uploadList.findIndex(u => u.id === upload.id)
    if (idx !== -1) uploadList.splice(idx, 1)
    deleteSuccess.value = true
    setTimeout(() => { deleteSuccess.value = false }, 4000)
  } catch (e) {
    console.error(e)
    upload.deleting = false
  }
}
</script>

<style scoped>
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

.up-head {
  justify-content: space-between;
}

.up-status {
  text-transform: capitalize;
}
</style>
