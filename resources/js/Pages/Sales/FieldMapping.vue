<template>
  <Head :title="tx('Field Mapping — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <h2>{{ tx('Loan Field Mapping') }}</h2>
        <p class="lead mb0">{{ tx('Select the fields that match your company\'s loan data structure') }}</p>
      </div>
      <FlowSteps :steps="[{ label: tx('Field Mapping'), current: true }, { label: tx('Upload Data') }, { label: tx('Reports') }]" />
    </div>

    <!-- what the server said -->
    <div v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</div>

    <div class="note info">
      <strong>{{ tx('How it works') }}</strong><br>
      {{ tx('Select the fields your company uses. Then download the Excel template which will contain only those columns. Fill it with your data and upload it back.') }}
    </div>

    <!-- the fields -->
    <section class="card">
      <div class="row fm-head">
        <p class="eyebrow mb0">{{ tx('Available Fields') }} <span class="badge fm-count">{{ tx('{activeCount} selected', { activeCount: activeCount }) }}</span></p>
        <div class="row gap2">
          <button type="button" class="btn btn-line sm" @click="selectAll">{{ tx('Select All') }}</button>
          <button type="button" class="btn btn-line sm" @click="deselectAll">{{ tx('Deselect All') }}</button>
        </div>
      </div>

      <div class="fm-grid mt3">
        <button v-for="field in localFields" :key="field.key" type="button" class="fm-field" :class="{ on: field.is_active }"
          :aria-pressed="String(!!field.is_active)" @click="toggleField(field.key)">
          <span class="fm-box" aria-hidden="true">{{ field.is_active ? '✓' : '' }}</span>
          <span class="fm-label">{{ tx(field.label) }}</span>
          <span v-if="isKeyField(field.key)" class="badge">{{ tx('Key') }}</span>
        </button>
      </div>
    </section>

    <div class="toolbar fm-bar">
      <button type="button" class="btn" :disabled="saving" @click="saveMapping">
        {{ saving ? tx('Saving...') : tx('Save Field Mapping') }}
      </button>
      <a :href="route('company.sales.template', { company: company.id })" class="btn btn-line">
        <ZvIcon name="download" :size="16" />
        {{ tx('Download Excel Template') }}
      </a>
      <Link :href="`/companies/${company.id}/sales/upload`" class="btn btn-line">{{ tx('Next: Upload Data →') }}</Link>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import FlowSteps from '@/Components/Zavero/FlowSteps.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company: Object,
  fields:  { type: Array, default: () => [] },
})

// Local copy so we can toggle without submitting
const localFields = ref(props.fields.map(f => ({ ...f })))
const saving      = ref(false)

const activeCount = computed(() => localFields.value.filter(f => f.is_active).length)

const KEY_FIELDS = ['loan_disbursement_date', 'loan_amount', 'customer_name', 'branch', 'delay_type']

function isKeyField(key) { return KEY_FIELDS.includes(key) }

function toggleField(key) {
  const f = localFields.value.find(f => f.key === key)
  if (f) f.is_active = !f.is_active
}

function selectAll()   { localFields.value.forEach(f => f.is_active = true) }
function deselectAll() { localFields.value.forEach(f => f.is_active = false) }

const form = useForm({})

function saveMapping() {
  saving.value = true
  form.transform(() => ({
    fields: localFields.value.map(f => ({ key: f.key, active: f.is_active }))
  })).post(route('company.sales.save-field-mappings', { company: props.company.id }), {
    onFinish: () => { saving.value = false }
  })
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

.fm-bar {
  border-bottom: 0;
}
</style>
