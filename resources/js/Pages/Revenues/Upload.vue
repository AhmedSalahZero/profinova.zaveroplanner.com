<template>
  <Head :title="`Upload Revenues Data — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- HEADER -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <Link :href="`/companies/${company.id}`"
            class="flex items-center gap-2 text-sm text-gray-400 hover:text-white transition-colors mb-2 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            Back to {{ company.name }}
          </Link>
          <div class="flex items-center justify-between">
            <div>
              <div class="flex items-center gap-3 mb-1">
                <span class="text-xs font-semibold text-blue-400 uppercase tracking-widest bg-blue-900/40 border border-blue-700/50 px-2.5 py-1 rounded-full">
                  Revenues Analysis
                </span>
              </div>
              <h1 class="text-2xl font-bold text-white">Upload Revenues Data</h1>
              <p class="text-gray-400 text-sm mt-1">Upload your filled Excel template to import revenues data</p>
            </div>
            <div class="hidden md:flex items-center gap-2">
              <Link :href="`/companies/${company.id}/revenues/field-mappings`"
                class="flex items-center gap-1.5 bg-[#0C1829] text-gray-400 text-xs font-semibold px-3 py-1.5 rounded-full hover:bg-blue-700 transition-colors">
                <span class="w-4 h-4 rounded-full bg-green-600 text-white flex items-center justify-center text-xs">✓</span>
                Field Mapping
              </Link>
              <div class="w-6 h-px bg-blue-700"></div>
              <div class="flex items-center gap-1.5 bg-blue-700 text-white text-xs font-semibold px-3 py-1.5 rounded-full">
                <span class="w-4 h-4 rounded-full bg-white text-blue-700 flex items-center justify-center text-xs font-bold">2</span>
                Upload Data
              </div>
              <div class="w-6 h-px bg-blue-700"></div>
              <div class="flex items-center gap-1.5 bg-[#0C1829] text-gray-400 text-xs font-semibold px-3 py-1.5 rounded-full">
                <span class="w-4 h-4 rounded-full bg-blue-700 flex items-center justify-center text-xs">3</span>
                Reports
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Flash success -->
        <div v-if="$page.props.flash?.success"
          class="bg-green-900 border border-green-700 text-green-300 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
          </svg>
          {{ $page.props.flash.success }}
        </div>

        <!-- Flash error -->
        <div v-if="$page.props.errors?.file"
          class="bg-red-900 border border-red-700 text-red-300 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          {{ $page.props.errors.file }}
        </div>

        <!-- Delete success -->
        <div v-if="deleteSuccess"
          class="bg-green-900 border border-green-700 text-green-300 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
          </svg>
          Upload and all its data deleted successfully.
        </div>

        <!-- Info banner -->
        <div class="bg-blue-950/30 border border-[#1490A8] rounded-xl p-4 flex items-start gap-3">
          <svg class="w-5 h-5 text-blue-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div class="text-sm text-blue-300">
            <p class="font-medium mb-0.5">Upload Limits</p>
            <p class="text-blue-400 text-xs">
              Maximum <span class="font-bold text-white">50,000 rows</span> per upload.
              For larger datasets, split by date range into multiple uploads.
              Supported formats: <span class="font-bold text-white">.xlsx, .xls</span>
            </p>
          </div>
        </div>

        <!-- Upload form -->
        <div class="bg-[#0C1829] rounded-xl border border-[#1490A8] p-6">
          <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-6">Upload New File</p>

          <form @submit.prevent="submit" enctype="multipart/form-data">

            <!-- Drop zone -->
            <div
              @dragover.prevent="dragOver = true"
              @dragleave.prevent="dragOver = false"
              @drop.prevent="onDrop"
              :class="dragOver ? 'border-blue-500 bg-blue-950/20' : 'border-[#1490A8] hover:border-gray-600'"
              class="border-2 border-dashed rounded-xl p-8 text-center transition-all cursor-pointer mb-6"
              @click="fileInput.click()">

              <input ref="fileInput" type="file" accept=".xlsx,.xls" class="hidden" @change="onFileSelect" />

              <div v-if="!selectedFile">
                <svg class="w-10 h-10 text-gray-600 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <p class="text-gray-400 text-sm font-medium mb-1">Drop your Excel file here or click to browse</p>
                <p class="text-gray-600 text-xs">Accepts .xlsx and .xls files</p>
              </div>
              <div v-else class="flex items-center justify-center gap-4">
                <div class="w-10 h-10 bg-green-900 rounded-lg flex items-center justify-center flex-shrink-0">
                  <svg class="w-5 h-5 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                  </svg>
                </div>
                <div class="text-left">
                  <p class="text-white text-sm font-medium">{{ selectedFile.name }}</p>
                  <p class="text-gray-500 text-xs">{{ formatFileSize(selectedFile.size) }}</p>
                </div>
                <button type="button" @click.stop="clearFile"
                  class="ml-auto text-gray-500 hover:text-red-400 transition-colors">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Date range + format -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Period From</label>
                <input v-model="form.period_from" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"/>
              </div>
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Period To</label>
                <input v-model="form.period_to" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"/>
              </div>
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Date Format in File</label>
                <select v-model="form.date_format"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option v-for="f in dateFormats" :key="f.value" :value="f.value">
                    {{ f.value }} — {{ f.example }}
                  </option>
                </select>
              </div>
            </div>

            <!-- Submit -->
            <div class="flex items-center gap-3">
              <button type="submit" :disabled="form.processing || !selectedFile"
                class="flex items-center gap-2 bg-blue-700 hover:bg-blue-600 disabled:opacity-50 disabled:cursor-not-allowed text-white font-medium px-6 py-3 rounded-lg transition-colors text-sm">
                <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                {{ form.processing ? 'Uploading & Processing...' : 'Upload & Import' }}
              </button>
              <Link :href="`/companies/${company.id}/revenues/reports`"
                class="flex items-center gap-2 bg-[#0C1829] hover:bg-blue-700 text-gray-300 hover:text-white text-sm font-medium px-6 py-3 rounded-lg transition-colors border border-blue-700/50">
                Go to Reports
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
              </Link>
            </div>

          </form>
        </div>

        <!-- Upload History -->
        <div v-if="uploadList.length > 0" class="bg-[#0C1829] rounded-xl border border-[#1490A8] p-6">
          <div class="flex items-center justify-between mb-4">
            <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest">Upload History</p>
            <p class="text-xs text-gray-600">Click Delete to remove an upload and all its data rows</p>
          </div>
          <div class="space-y-3">
            <template v-for="upload in uploadList" :key="upload.id">
              <div class="flex items-center gap-4 p-3 bg-[#0C1829]/50 rounded-lg border border-[#1490A8]">
                <div :class="upload.status === 'done' ? 'bg-green-900' : upload.status === 'failed' ? 'bg-red-900' : 'bg-yellow-900'"
                  class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0">
                  <svg v-if="upload.status === 'done'" class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                  </svg>
                  <svg v-else-if="upload.status === 'failed'" class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                  </svg>
                  <svg v-else class="w-4 h-4 text-yellow-400 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                  </svg>
                </div>
                <div class="flex-1 min-w-0">
                  <p class="text-white text-sm font-medium">{{ upload.period_from }} → {{ upload.period_to }}</p>
                  <p class="text-gray-500 text-xs">
                    {{ (upload.row_count || 0).toLocaleString() }} rows ·
                    Format: <span class="text-gray-400 font-mono">{{ upload.date_format }}</span> ·
                    {{ upload.created_at }}
                  </p>
                </div>
                <span :class="statusClass(upload.status)"
                  class="text-xs font-semibold px-2.5 py-1 rounded-full border capitalize flex-shrink-0">
                  {{ upload.status }}
                </span>
                <button @click="confirmDelete(upload)" :disabled="upload.deleting"
                  class="flex items-center gap-1.5 text-xs text-red-400 hover:text-red-300 bg-red-950/30 hover:bg-red-950/60 border border-red-900/50 px-3 py-1.5 rounded-lg transition-colors disabled:opacity-50 flex-shrink-0">
                  <svg v-if="upload.deleting" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                  </svg>
                  <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                  {{ upload.deleting ? 'Deleting...' : 'Delete' }}
                </button>
              </div>
            </template>
          </div>
        </div>

      </div>
    </div>

    <!-- Confirm Delete Modal -->
    <Teleport to="body">
      <div v-if="deleteTarget" class="fixed inset-0 bg-black/75 flex items-center justify-center z-50 p-4" @click.self="deleteTarget = null">
        <div class="bg-[#0C1829] border border-blue-700/50 rounded-2xl w-full max-w-md shadow-2xl p-6">
          <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-red-900 flex items-center justify-center flex-shrink-0">
              <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
              </svg>
            </div>
            <div>
              <p class="text-white font-bold">Delete Upload?</p>
              <p class="text-gray-400 text-sm">This cannot be undone.</p>
            </div>
          </div>
          <div class="bg-[#0C1829] rounded-xl p-4 mb-5">
            <p class="text-white text-sm font-medium mb-1">{{ deleteTarget?.period_from }} → {{ deleteTarget?.period_to }}</p>
            <p class="text-red-400 text-xs font-semibold">⚠️ All {{ (deleteTarget?.row_count || 0).toLocaleString() }} data rows will be permanently deleted.</p>
          </div>
          <div class="flex gap-3">
            <button @click="deleteTarget = null"
              class="flex-1 bg-[#0C1829] hover:bg-blue-700 text-gray-300 font-medium py-2.5 rounded-lg transition-colors text-sm">
              Cancel
            </button>
            <button @click="executeDelete"
              class="flex-1 bg-red-700 hover:bg-red-600 text-white font-medium py-2.5 rounded-lg transition-colors text-sm">
              Yes, Delete Everything
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company: Object,
  uploads: { type: Array, default: () => [] },
})

const uploadList    = reactive(props.uploads.map(u => ({ ...u, deleting: false })))
const dragOver      = ref(false)
const selectedFile  = ref(null)
const fileInput     = ref(null)
const deleteTarget  = ref(null)
const deleteSuccess = ref(false)

const dateFormats = [
  { value: 'DD/MM/YYYY', example: '25/02/2026' },
  { value: 'MM/DD/YYYY', example: '02/25/2026' },
  { value: 'YYYY/MM/DD', example: '2026/02/25' },
  { value: 'DD-MM-YYYY', example: '25-02-2026' },
  { value: 'MM-DD-YYYY', example: '02-25-2026' },
  { value: 'YYYY-MM-DD', example: '2026-02-25' },
]

const form = useForm({ file: null, period_from: '', period_to: '', date_format: 'DD/MM/YYYY' })

function onFileSelect(e) {
  const file = e.target.files[0]
  if (file) { selectedFile.value = file; form.file = file }
}
function onDrop(e) {
  dragOver.value = false
  const file = e.dataTransfer.files[0]
  if (file && (file.name.endsWith('.xlsx') || file.name.endsWith('.xls'))) {
    selectedFile.value = file; form.file = file
  }
}
function clearFile() {
  selectedFile.value = null; form.file = null
  if (fileInput.value) fileInput.value.value = ''
}
function formatFileSize(bytes) {
  if (bytes < 1024) return bytes + ' B'
  if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB'
  return (bytes / 1048576).toFixed(1) + ' MB'
}
function statusClass(status) {
  return {
    done:       'bg-green-900 text-green-400 border-green-700',
    failed:     'bg-red-900 text-red-400 border-red-700',
    processing: 'bg-yellow-900 text-yellow-400 border-yellow-700',
  }[status] || 'bg-[#0C1829] text-gray-400 border-blue-700/50'
}
function submit() {
  form.post(route('company.revenues.upload', { company: props.company.id }), { forceFormData: true })
}
function confirmDelete(upload) { deleteTarget.value = upload }
async function executeDelete() {
  const upload = deleteTarget.value
  if (!upload) return
  deleteTarget.value = null
  upload.deleting = true
  try {
    await axios.delete(`/companies/${props.company.id}/revenues/uploads/${upload.id}`)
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