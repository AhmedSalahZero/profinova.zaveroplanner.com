<template>
  <Head :title="`Revenues Field Mapping — ${company.name}`" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">← Back to {{ company.name }}</Link>
        <p class="eyebrow mt2">Revenues Analysis</p>
        <h2>Revenues Field Mapping</h2>
        <p class="lead mb0">Select the fields that match your company's revenue data structure</p>
      </div>
      <FlowSteps :steps="[{ label: 'Field Mapping', current: true }, { label: 'Upload Data' }, { label: 'Reports' }]" />
    </div>

    <!-- what the server said -->
    <div v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</div>

    <div class="note info">
      <strong>Revenues Analysis Module</strong><br>
      Select the revenue fields your company tracks. Download the Excel template with only those columns, fill it with your revenues data, and upload it back. The 4 amount fields are the key metrics.
    </div>

    <!-- the fields -->
    <section class="card">
      <div class="row fm-head">
        <p class="eyebrow mb0">Available Fields <span class="badge fm-count">{{ activeCount }} selected</span></p>
        <div class="row gap2">
          <button type="button" class="btn btn-line sm" @click="selectAll">Select All</button>
          <button type="button" class="btn btn-line sm" @click="deselectAll">Deselect All</button>
        </div>
      </div>

      <div class="fm-grid mt3">
        <button v-for="field in localFields" :key="field.key" type="button" class="fm-field" :class="{ on: field.is_active }"
          :aria-pressed="String(!!field.is_active)" @click="toggleField(field.key)">
          <span class="fm-box" aria-hidden="true">{{ field.is_active ? '✓' : '' }}</span>
          <span class="fm-label">{{ field.label }}</span>
          <span v-if="isMetricField(field.key)" class="badge">Metric</span>
          <span v-else-if="isKeyField(field.key)" class="badge b-violet">Dimension</span>
        </button>
      </div>
    </section>

    <div class="toolbar fm-bar">
      <button type="button" class="btn" :disabled="saving" @click="saveMapping">
        {{ saving ? 'Saving...' : 'Save Field Mapping' }}
      </button>
      <a :href="`/companies/${company.id}/revenues/download-template`" class="btn btn-line">
        <ZvIcon name="download" :size="16" />
        Download Excel Template
      </a>
      <Link :href="`/companies/${company.id}/revenues/upload`" class="btn btn-line">Next: Upload Data →</Link>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import FlowSteps from '@/Components/Zavero/FlowSteps.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'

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

<style scoped>
.fm-head {
  justify-content: space-between;
}

.fm-count {
  margin-inline-start: 8px;
  letter-spacing: 0;
  text-transform: none;
}

.fm-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr));
  gap: var(--s2);
}

.fm-field {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 10px 14px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  font: inherit;
  font-size: 13.5px;
  text-align: start;
  cursor: pointer;
  transition: border-color .12s, background-color .12s;
}

.fm-field:hover {
  border-color: var(--sec);
}

.fm-field.on {
  border-color: var(--sec);
  background: var(--sec-soft);
  color: var(--ink);
}

.fm-box {
  display: grid;
  place-items: center;
  flex: 0 0 18px;
  width: 18px;
  height: 18px;
  border: 2px solid var(--line-2);
  border-radius: 4px;
  font-size: 11px;
  font-weight: 700;
}

.fm-field.on .fm-box {
  border-color: var(--sec-btn);
  background: var(--sec-btn);
  color: white;
}

.fm-label {
  flex: 1;
  min-width: 0;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.badge.b-violet {
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.fm-bar {
  border-bottom: 0;
}
</style>
