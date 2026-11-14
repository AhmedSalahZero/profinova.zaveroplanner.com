<template>
  <Head :title="`Revenues Field Mapping — ${company.name}`" />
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
                <span class="text-xs font-semibold text-blue-400 uppercase tracking-widest bg-blue-900/40 border border-[#1490A8] px-2.5 py-1 rounded-full">
                  Revenues Analysis
                </span>
              </div>
              <h1 class="text-2xl font-bold text-white">Revenues Field Mapping</h1>
              <p class="text-gray-400 text-sm mt-1">Select the fields that match your company's revenue data structure</p>
            </div>
            <!-- Step indicators -->
            <div class="hidden md:flex items-center gap-2">
              <div class="flex items-center gap-1.5 bg-blue-700 text-white text-xs font-semibold px-3 py-1.5 rounded-full">
                <span class="w-4 h-4 rounded-full bg-white text-blue-700 flex items-center justify-center text-xs font-bold">1</span>
                Field Mapping
              </div>
              <div class="w-6 h-px bg-gray-700"></div>
              <div class="flex items-center gap-1.5 bg-[#0C1829] text-gray-400 text-xs font-semibold px-3 py-1.5 rounded-full">
                <span class="w-4 h-4 rounded-full bg-gray-700 flex items-center justify-center text-xs">2</span>
                Upload Data
              </div>
              <div class="w-6 h-px bg-gray-700"></div>
              <div class="flex items-center gap-1.5 bg-[#0C1829] text-gray-400 text-xs font-semibold px-3 py-1.5 rounded-full">
                <span class="w-4 h-4 rounded-full bg-gray-700 flex items-center justify-center text-xs">3</span>
                Reports
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Flash -->
        <div v-if="$page.props.flash?.success"
          class="bg-green-900 border border-green-700 text-green-300 px-4 py-3 rounded-lg text-sm">
          {{ $page.props.flash.success }}
        </div>

        <!-- Info card -->
        <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-4 flex items-start gap-3">
          <svg class="w-5 h-5 text-white flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div class="text-sm text-blue-300">
            <p class="font-medium mb-1">Revenues Analysis Module</p>
            <p class="text-blue-400">Select the revenue fields your company tracks. Download the Excel template with only those columns, fill it with your revenues data, and upload it back. The 4 amount fields are the key metrics.</p>
          </div>
        </div>

        <!-- Field selection card -->
        <div class="bg-[#0C1829] rounded-xl border border-[#1490A8] p-6">
          <div class="flex items-center justify-between mb-6">
            <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest">
              Available Fields
              <span class="ml-2 bg-blue-700 text-white text-xs px-2 py-0.5 rounded-full">{{ activeCount }} selected</span>
            </p>
            <div class="flex items-center gap-3">
              <button type="button" @click="selectAll"
                class="text-xs text-blue-400 hover:text-blue-300 transition-colors font-medium">
                Select All
              </button>
              <span class="text-gray-700">|</span>
              <button type="button" @click="deselectAll"
                class="text-xs text-gray-500 hover:text-gray-300 transition-colors font-medium">
                Deselect All
              </button>
            </div>
          </div>

          <!-- Fields grid -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            <template v-for="field in localFields" :key="field.key">
              <div
                @click="toggleField(field.key)"
                :class="field.is_active
                  ? 'border-blue-700 bg-blue-950/20 text-white'
                  : 'border-blue-800/50 bg-[#0C1829]/20 text-gray-500 hover:border-blue-700/50'"
                class="flex items-center gap-3 px-4 py-3 rounded-lg border cursor-pointer transition-all">

                <div :class="field.is_active ? 'bg-blue-600 border-blue-600' : 'bg-transparent border-gray-600'"
                  class="w-5 h-5 rounded border-2 flex items-center justify-center flex-shrink-0 transition-colors">
                  <svg v-if="field.is_active" class="w-3 h-3 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                  </svg>
                </div>

                <span class="text-sm font-medium">{{ field.label }}</span>

                <!-- Badge: Metric fields -->
                <span v-if="isMetricField(field.key)"
                  class="ml-auto text-xs bg-blue-900 text-blue-400 border border-blue-700 px-2 py-0.5 rounded-full">
                  Metric
                </span>
                <!-- Badge: Key dimension fields -->
                <span v-else-if="isKeyField(field.key)"
                  class="ml-auto text-xs bg-indigo-900 text-indigo-400 border border-indigo-700 px-2 py-0.5 rounded-full">
                  Dimension
                </span>
              </div>
            </template>
          </div>
        </div>

        <!-- Action buttons -->
        <div class="flex flex-col sm:flex-row items-center gap-4">

          <button @click="saveMapping" :disabled="saving"
            class="w-full sm:w-auto flex items-center justify-center gap-2 bg-blue-700 hover:bg-blue-600 disabled:opacity-50 text-white text-sm font-medium px-8 py-3 rounded-lg transition-colors">
            <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            {{ saving ? 'Saving...' : 'Save Field Mapping' }}
          </button>

          <a :href="`/companies/${company.id}/revenues/download-template`"
            class="w-full sm:w-auto flex items-center justify-center gap-2 bg-green-700 hover:bg-green-600 text-white text-sm font-medium px-8 py-3 rounded-lg transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
            </svg>
            Download Excel Template
          </a>

          <Link :href="`/companies/${company.id}/revenues/upload`"
            class="w-full sm:w-auto flex items-center justify-center gap-2 bg-[#0C1829] hover:bg-gray-700 text-gray-300 hover:text-white text-sm font-medium px-8 py-3 rounded-lg transition-colors border border-blue-700/50">
            Next: Upload Data
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
            </svg>
          </Link>

        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company: Object,
  fields:  { type: Array, default: () => [] },
})

const METRIC_FIELDS    = ['interest_revenues_amount', 'admin_fees_revenues_amount', 'corridor_change_amount', 'other_revenues_amount']
const KEY_DIM_FIELDS   = ['date', 'revenue_stream', 'product_category', 'customer_name']

const localFields = reactive(props.fields.map(f => ({ ...f })))
const saving      = ref(false)

const activeCount = computed(() => localFields.filter(f => f.is_active).length)

function isMetricField(key) { return METRIC_FIELDS.includes(key) }
function isKeyField(key)    { return KEY_DIM_FIELDS.includes(key) }

function toggleField(key) {
  const f = localFields.find(f => f.key === key)
  if (f) f.is_active = !f.is_active
}

function selectAll()   { localFields.forEach(f => f.is_active = true) }
function deselectAll() { localFields.forEach(f => f.is_active = false) }

async function saveMapping() {
  saving.value = true
  try {
    const csrfToken = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1]
    const token     = csrfToken ? decodeURIComponent(csrfToken) : ''

    const res = await fetch(`/companies/${props.company.id}/revenues/field-mappings`, {
      method:      'POST',
      credentials: 'include',
      headers:     { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
      body:        JSON.stringify({ fields: localFields.map(f => ({ key: f.key, active: f.is_active })) }),
    })

    // fetch does not throw on 422 / 500: check the answer, or a refused save would look successful
    if (!res.ok) {
      alert('The field selection could not be saved. Please try again.')
      return
    }

    router.reload({ only: [] })
  } finally {
    saving.value = false
  }
}
</script>