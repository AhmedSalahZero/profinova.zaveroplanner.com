<template>
  <Head :title="tx('KPI Library — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="route('company.kpis.index', company.id)" class="backlink">{{ tx('← Back to KPI Dashboard') }}</Link>
        <p class="eyebrow mt2">{{ tx('KPIs') }}</p>
        <h2>{{ tx('KPI Library') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Manage tracked KPIs', { name: company.name }) }}</p>
      </div>
      <div class="actions">
        <button type="button" class="btn" @click="openAddModal">{{ tx('Add Custom KPI') }}</button>
      </div>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">✅ {{ $page.props.flash.success }}</p>

    <p class="eyebrow">{{ tx('💰 Financial KPIs') }}</p>
    <div class="tw nomax">
      <table>
        <thead>
          <tr>
            <th>{{ tx('KPI Name') }}</th>
            <th>{{ tx('Unit') }}</th>
            <th>{{ tx('Source') }}</th>
            <th>{{ tx('Direction') }}</th>
            <th>{{ tx('Type') }}</th>
            <th class="tc">{{ tx('Active') }}</th>
            <th class="tc">{{ tx('Actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="def in financialDefs" :key="def.id" :class="{ 'kpi-off': !def.is_active }">
            <td class="name-cell"><strong>{{ tx(def.name) }}</strong></td>
            <td>{{ tx(formatUnit(def.unit)) }}</td>
            <td><span :class="sourceBadge(def.source)">{{ sourceLabel(def.source) }}</span></td>
            <td><span class="badge" :class="def.higher_is_better ? 'b-green' : 'b-red'">{{ def.higher_is_better ? tx('↑ Higher Better') : tx('↓ Lower Better') }}</span></td>
            <td>{{ def.organization_id ? tx('Custom') : tx('Standard') }}</td>
            <td class="tc">
              <input type="checkbox" role="switch" class="kpi-switch" :checked="def.is_active" :aria-label="tx('{name} active', { name: def.name })" @change="toggleActive(def)" />
            </td>
            <td class="tc">
              <div class="row gap2 kpi-acts">
                <button v-if="def.organization_id" type="button" class="btn btn-line sm" @click="openEditModal(def)">{{ tx('Edit') }}</button>
                <button v-if="def.organization_id" type="button" class="btn btn-line sm dng" @click="confirmDelete(def)">{{ tx('Delete') }}</button>
                <span v-if="!def.organization_id" class="mute small"><i>{{ tx('Standard') }}</i></span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <p class="eyebrow mt3">{{ tx('📊 Non-Financial KPIs') }}</p>
    <div class="tw nomax">
      <table>
        <thead>
          <tr>
            <th>{{ tx('KPI Name') }}</th>
            <th>{{ tx('Unit') }}</th>
            <th>{{ tx('Source') }}</th>
            <th>{{ tx('Direction') }}</th>
            <th>{{ tx('Type') }}</th>
            <th class="tc">{{ tx('Active') }}</th>
            <th class="tc">{{ tx('Actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="def in nonFinancialDefs" :key="def.id" :class="{ 'kpi-off': !def.is_active }">
            <td class="name-cell"><strong>{{ tx(def.name) }}</strong></td>
            <td>{{ tx(formatUnit(def.unit)) }}</td>
            <td><span :class="sourceBadge(def.source)">{{ sourceLabel(def.source) }}</span></td>
            <td><span class="badge" :class="def.higher_is_better ? 'b-green' : 'b-red'">{{ def.higher_is_better ? tx('↑ Higher Better') : tx('↓ Lower Better') }}</span></td>
            <td>{{ def.organization_id ? tx('Custom') : tx('Standard') }}</td>
            <td class="tc">
              <input type="checkbox" role="switch" class="kpi-switch" :checked="def.is_active" :aria-label="tx('{name} active', { name: def.name })" @change="toggleActive(def)" />
            </td>
            <td class="tc">
              <div class="row gap2 kpi-acts">
                <button v-if="def.organization_id" type="button" class="btn btn-line sm" @click="openEditModal(def)">{{ tx('Edit') }}</button>
                <button v-if="def.organization_id" type="button" class="btn btn-line sm dng" @click="confirmDelete(def)">{{ tx('Delete') }}</button>
                <span v-if="!def.organization_id" class="mute small"><i>{{ tx('Standard') }}</i></span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- add or edit a custom KPI -->
    <ZvModal :open="showModal" :title="isEditMode ? tx('Edit KPI') : tx('Add Custom KPI')" dismiss="none" @close="closeModal">
      <div class="kpi-form">
        <div class="fld">
          <label class="fld-label" for="kpi-name">{{ tx('Name') }}</label>
          <input id="kpi-name" v-model="kpiForm.name" type="text" class="inp" :placeholder="tx('e.g. Customer Acquisition Cost')" />
        </div>
        <div class="fld">
          <label class="fld-label" for="kpi-category">{{ tx('Category') }}</label>
          <select id="kpi-category" v-model="kpiForm.category" class="sel">
            <option value="financial">{{ tx('Financial') }}</option>
            <option value="non_financial">{{ tx('Non-Financial') }}</option>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="kpi-unit">{{ tx('Unit') }}</label>
          <select id="kpi-unit" v-model="kpiForm.unit" class="sel">
            <option value="currency">{{ tx('Currency ($)') }}</option>
            <option value="number">{{ tx('Number') }}</option>
            <option value="percentage">{{ tx('Percentage (%)') }}</option>
            <option value="ratio">{{ tx('Ratio') }}</option>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="kpi-direction">{{ tx('Direction') }}</label>
          <select id="kpi-direction" v-model="kpiForm.higher_is_better" class="sel">
            <option :value="true">{{ tx('↑ Higher is Better (e.g. Revenue, Profit)') }}</option>
            <option :value="false">{{ tx('↓ Lower is Better (e.g. Costs, Churn)') }}</option>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="kpi-description">{{ tx('Description (Optional)') }}</label>
          <textarea id="kpi-description" v-model="kpiForm.description" rows="2" class="inp kpi-textarea" :placeholder="tx('What does this KPI measure?')"></textarea>
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="closeModal">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="kpiForm.processing" @click="submitKpi">{{ kpiForm.processing ? tx('Saving...') : (isEditMode ? tx('Update KPI') : tx('Add KPI')) }}</button>
      </template>
    </ZvModal>

    <!-- delete a custom KPI -->
    <ZvModal :open="showDeleteConfirm" :title="tx('Confirm Delete')" @close="showDeleteConfirm = false">
      <p class="mb0">{{ tx('Are you sure you want to delete "{name}"? This action cannot be undone.', { name: selectedDef?.name }) }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="showDeleteConfirm = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" :disabled="deleting" @click="deleteKpi">{{ deleting ? tx('Deleting...') : tx('Delete') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:     Object,
  definitions: Array,
})

const showModal        = ref(false)
const isEditMode       = ref(false)
const selectedDef      = ref(null)
const showDeleteConfirm = ref(false)
const deleting         = ref(false)
const toggling         = ref(null)   // tracks which def id is currently being toggled

const financialDefs    = computed(() => (props.definitions ?? []).filter(d => d.category === 'financial'))
const nonFinancialDefs = computed(() => (props.definitions ?? []).filter(d => d.category === 'non_financial'))

const kpiForm = useForm({
  name:             '',
  category:         'financial',
  unit:             'currency',
  higher_is_better: true,
  description:      '',
})

// ── Bug Fix 1: toggleActive was missing entirely — now implemented ─────────
function toggleActive(def) {
  if (toggling.value === def.id) return   // prevent double-clicks
  toggling.value = def.id

  router.patch(
    route('company.kpis.toggle-active', { company: props.company.id, definition: def.id }),
    {},
    {
      preserveScroll: true,
      onSuccess: () => { toggling.value = null },
      onError:   () => { toggling.value = null },
    }
  )
}

function openAddModal() {
  isEditMode.value = false
  kpiForm.reset()
  showModal.value = true
}

function openEditModal(def) {
  selectedDef.value = def
  isEditMode.value = true
  kpiForm.name             = def.name
  kpiForm.category         = def.category
  kpiForm.unit             = def.unit
  kpiForm.higher_is_better = def.higher_is_better
  kpiForm.description      = def.description ?? ''
  showModal.value = true
}

function closeModal() {
  showModal.value = false
  kpiForm.reset()
  selectedDef.value = null
}

function submitKpi() {
  if (isEditMode.value) {
    kpiForm.patch(route('company.kpis.update-custom', { company: props.company.id, definition: selectedDef.value.id }), {
      onSuccess: () => closeModal()
    })
  } else {
    kpiForm.post(route('company.kpis.store-custom', props.company.id), {
      onSuccess: () => closeModal()
    })
  }
}

function confirmDelete(def) {
  selectedDef.value = def
  showDeleteConfirm.value = true
}

function deleteKpi() {
  deleting.value = true
  router.delete(route('company.kpis.delete-custom', { company: props.company.id, definition: selectedDef.value.id }), {
    onSuccess: () => {
      showDeleteConfirm.value = false
      deleting.value = false
      selectedDef.value = null
    },
    onError: () => { deleting.value = false },
  })
}

function formatUnit(unit) {
  if (!unit) return ''
  return unit.charAt(0).toUpperCase() + unit.slice(1)
}

// the badge of a source, as ZAVERO classes: a figure synced from the statements in cyan, a typed one plain
function sourceBadge(source) {
  return source === 'auto_fs' ? 'badge kpi-tone tone-cyan' : 'badge kpi-plain'
}

function sourceLabel(source) {
  return source === 'auto_fs' ? '⚡ Auto' : '✏️ Manual'
}
</script>

<style scoped>
.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

/* a switched-off KPI steps back */
.kpi-off td > :not(strong) {
  opacity: .45;
}

.kpi-off td {
  color: color-mix(in srgb, var(--ink) 45%, var(--card));
}

.kpi-acts {
  justify-content: center;
}

.kpi-tone {
  background: color-mix(in srgb, var(--tone, var(--faint)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
}

.kpi-plain {
  background: var(--surface-3);
  color: var(--mute);
}

/* the active switch: a checkbox drawn as a sliding switch */
.kpi-switch {
  position: relative;
  width: 40px;
  height: 22px;
  margin: 0;
  border-radius: 999px;
  background: var(--surface-3);
  box-shadow: inset 0 0 0 1.5px var(--line-2);
  cursor: pointer;
  appearance: none;
  vertical-align: middle;
}

.kpi-switch::after {
  position: absolute;
  top: 3px;
  inset-inline-start: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  box-shadow: 0 1px 3px color-mix(in srgb, var(--ink) 25%, transparent);
  content: "";
  transition: transform .15s;
}

.kpi-switch:checked {
  background: var(--sec-btn);
  box-shadow: none;
}

.kpi-switch:checked::after {
  transform: translateX(18px);
}

[dir="rtl"] .kpi-switch:checked::after {
  transform: translateX(-18px);
}

.kpi-switch:focus-visible {
  outline: 2px solid var(--sec);
  outline-offset: 2px;
}

.kpi-form {
  display: grid;
  gap: var(--s3);
}

.kpi-textarea {
  height: auto;
  padding: 8px 10px;
  resize: vertical;
}
</style>
