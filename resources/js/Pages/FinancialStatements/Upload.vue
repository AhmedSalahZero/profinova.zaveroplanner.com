<template>
  <Head :title="`Upload Statement — ${company.name}`" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-statements`" class="backlink">← Back to Statements</Link>
        <h2 class="mt2">📤 Upload Financial Statement</h2>
        <p class="lead mb0">{{ company.name }} · Import a new period from Excel</p>
      </div>
    </div>

    <div class="fs-up">

      <!-- no statement yet: the first one is made by hand -->
      <div v-if="!hasData" class="empty">
        <h3 class="mb0">⚠️ No Statements Found</h3>
        <p class="mute mb0">
          You need to create at least one financial statement manually first.
          That statement becomes the structure template for all future Excel uploads.
        </p>
        <Link :href="`/companies/${company.id}/financial-statements/create`" class="btn">Create First Statement Manually</Link>
      </div>

      <template v-else>

        <!-- how it works -->
        <section class="card">
          <p class="eyebrow">How It Works</p>
          <ol class="how">
            <li>
              <span class="how-no" aria-hidden="true">1</span>
              <strong>Pick a Template</strong>
              <span class="mute small">Choose an existing statement whose structure you want to reuse</span>
            </li>
            <li>
              <span class="how-no" aria-hidden="true">2</span>
              <strong>Download &amp; Fill</strong>
              <span class="mute small">Download the Excel template and fill in the numbers for the new period</span>
            </li>
            <li>
              <span class="how-no" aria-hidden="true">3</span>
              <strong>Upload</strong>
              <span class="mute small">Upload the filled file and set the period dates — done!</span>
            </li>
          </ol>
        </section>

        <!-- step 1: the template -->
        <section class="card">
          <p class="eyebrow">Step 1 — Select Template Statement</p>
          <p class="mute small">
            The template defines which line items your Excel must contain.
            Pick the statement whose structure matches what you want to upload.
          </p>
          <select v-model="selectedStatementId" class="sel fs-wide" aria-label="Template statement">
            <option value="" disabled>— Select a statement —</option>
            <option v-for="stmt in statements" :key="stmt.id" :value="stmt.id">{{ stmt.label }}</option>
          </select>

          <div v-if="selectedStatementId" class="mt3">
            <a :href="downloadUrl" class="btn">
              <ZvIcon name="download" :size="16" />
              Download Excel Template
            </a>
            <p class="mute small mt2 mb0">
              Fill in column B on each sheet (Income Statement, Balance Sheet, Cash Flow) then upload below.
            </p>
          </div>
        </section>

        <!-- step 2: the period -->
        <section class="card">
          <p class="eyebrow">Step 2 — New Statement Period</p>
          <div class="up-grid">
            <label class="fld">
              <span class="fld-label">From <span class="neg">*</span></span>
              <input v-model="form.period_from" type="date" class="inp" :class="{ 'is-bad': errors.period_from }" />
              <small v-if="errors.period_from" class="neg">{{ errors.period_from }}</small>
            </label>
            <label class="fld">
              <span class="fld-label">To <span class="neg">*</span></span>
              <input v-model="form.period_to" type="date" class="inp" :class="{ 'is-bad': errors.period_to }" />
              <small v-if="errors.period_to" class="neg">{{ errors.period_to }}</small>
            </label>
            <label class="fld">
              <span class="fld-label">Status</span>
              <select v-model="form.status" class="sel">
                <option value="draft">Draft</option>
                <option value="final">Final</option>
              </select>
            </label>
          </div>
          <label class="fld mt3">
            <span class="fld-label">Notes (optional)</span>
            <input v-model="form.notes" type="text" placeholder="e.g. Audited, Preliminary..." class="inp" />
          </label>
        </section>

        <!-- step 3: the file -->
        <section class="card">
          <p class="eyebrow">Step 3 — Upload Filled Excel File</p>

          <div class="drop" :class="{ over: dragging, 'is-set': !dragging && !!selectedFile }"
            @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="onDrop" @click="$refs.fileInput.click()">
            <input ref="fileInput" type="file" accept=".xlsx,.xls" hidden @change="onFileSelect" />
            <template v-if="!selectedFile">
              <h3>Drop your Excel file here</h3>
              <p class="mute small mb0">or click to browse · .xlsx / .xls · max 10MB</p>
            </template>
            <template v-else>
              <h3>✓ {{ selectedFile.name }}</h3>
              <p class="mute small mb0">{{ formatBytes(selectedFile.size) }} · Click to change</p>
            </template>
          </div>

          <p v-if="errors.file" class="note bad mt3 mb0 fs-error">⚠️ {{ errors.file }}</p>
        </section>

        <!-- send -->
        <div class="toolbar fs-bar">
          <Link :href="`/companies/${company.id}/financial-statements`" class="btn btn-line">Cancel</Link>
          <button type="button" class="btn" :disabled="uploading || !selectedFile || !selectedStatementId" @click="submitUpload">
            {{ uploading ? 'Validating & Importing...' : 'Upload & Import' }}
          </button>
        </div>

      </template>
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'

const props = defineProps({
  company:    Object,
  statements: Array,
  hasData:    Boolean,
})

const selectedStatementId = ref('')
const selectedFile        = ref(null)
const dragging            = ref(false)
const uploading           = ref(false)
const errors              = ref({})

const form = ref({
  period_from: '',
  period_to:   '',
  status:      'draft',
  notes:       '',
})

// Download URL — passes selected statement_id as query param
const downloadUrl = computed(() =>
  `/companies/${props.company.id}/financial-statements/download-template?statement_id=${selectedStatementId.value}`
)

function onFileSelect(e) {
  const file = e.target.files[0]
  if (file) selectedFile.value = file
}

function onDrop(e) {
  dragging.value = false
  const file = e.dataTransfer.files[0]
  if (file && (file.name.endsWith('.xlsx') || file.name.endsWith('.xls'))) {
    selectedFile.value = file
  }
}

function formatBytes(bytes) {
  if (bytes < 1024)        return bytes + ' B'
  if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB'
  return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}

function submitUpload() {
  errors.value = {}

  if (!selectedStatementId.value) { errors.value.file = 'Please select a template statement first.'; return }
  if (!form.value.period_from)    { errors.value.period_from = 'Required'; return }
  if (!form.value.period_to)      { errors.value.period_to   = 'Required'; return }
  if (!selectedFile.value)        { errors.value.file = 'Please select a file to upload.'; return }

  uploading.value = true

  const data = new FormData()
  data.append('statement_id', selectedStatementId.value)
  data.append('period_from',  form.value.period_from)
  data.append('period_to',    form.value.period_to)
  data.append('status',       form.value.status)
  data.append('notes',        form.value.notes)
  data.append('file',         selectedFile.value)

  router.post(
    `/companies/${props.company.id}/financial-statements/upload`,
    data,
    {
      forceFormData: true,
      onError:  (e) => { errors.value = e; uploading.value = false },
      onFinish: ()  => { uploading.value = false },
    }
  )
}
</script>

<style scoped>
.fs-up {
  max-width: 860px;
}

.how {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: var(--s3);
  margin: 0;
  padding: 0;
  list-style: none;
}

.how li {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: var(--s3);
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
  text-align: center;
}

.how-no {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--sec-soft);
  color: var(--sec-ink);
  font-weight: 700;
}

.fs-wide {
  width: 100%;
}

.up-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: var(--s3);
}

input.inp.is-bad {
  border-color: var(--red);
}

.drop.is-set {
  border-color: var(--green);
  background: var(--green-soft);
}

.fs-error {
  white-space: pre-line;
}

.fs-bar {
  justify-content: space-between;
  border-bottom: 0;
}
</style>
