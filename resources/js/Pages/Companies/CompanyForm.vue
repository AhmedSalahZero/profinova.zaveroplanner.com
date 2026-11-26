<template>
  <form @submit.prevent="$emit('submit')" class="space-y-8">

    <!-- ── SECTION 1: Basic Information ──────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-[#0c203d] border-blue-600/20">
          <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 00-1-1h-2a1 1 0 00-1 1v5m4 0H9"/>
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold fv-text-primary">Basic Information</h2>
          <p class="text-xs fv-text-muted">Legal name, trade name, and structure</p>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">

        <div class="fv-field sm:col-span-2">
          <label class="fv-label">Legal Name <span class="text-red-400">*</span></label>
          <input v-model="form.name" type="text" class="fv-input" placeholder="e.g. Nile Leasing S.A.E." />
          <p v-if="errors.name" class="fv-error">{{ errors.name }}</p>
        </div>

        <div class="fv-field">
          <label class="fv-label">Trade / Brand Name</label>
          <input v-model="form.trade_name" type="text" class="fv-input" placeholder="e.g. NileLease" />
        </div>

        <div class="fv-field">
          <label class="fv-label">Legal Structure</label>
          <select v-model="form.legal_structure" class="fv-select">
            <option value="">— Select —</option>
            <option v-for="ls in legalStructures" :key="ls" :value="ls">{{ ls }}</option>
          </select>
        </div>

        <div class="fv-field">
          <label class="fv-label">Established Year</label>
          <input v-model.number="form.established_year" type="number" class="fv-input" placeholder="e.g. 2010" min="1900" max="2100" />
        </div>

        <div class="fv-field">
          <label class="fv-label">Parent Company</label>
          <select v-model="form.parent_id" class="fv-select">
            <option :value="null">— None (top-level) —</option>
            <option v-if="parents.length === 0" disabled value="">No other companies exist yet</option>
            <option v-for="p in parents" :key="p.id" :value="p.id">{{ p.name }}</option>
          </select>
        </div>

      </div>
    </div>

    <!-- ── SECTION 2: NBFS Product Types ─────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-violet-600/10 border-violet-600/20">
          <svg class="w-4 h-4 text-violet-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold fv-text-primary">NBFS Product Types</h2>
          <p class="text-xs fv-text-muted">Select all financial products this company offers</p>
        </div>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 mt-4">
        <label
          v-for="pt in productTypes"
          :key="pt.value"
          class="fv-checkbox-card"
          :class="{ 'fv-checkbox-card-active': form.product_types.includes(pt.value) }"
        >
          <input
            type="checkbox"
            :value="pt.value"
            v-model="form.product_types"
            class="sr-only"
          />
          <span class="text-xs font-semibold">{{ pt.label }}</span>
          <svg v-if="form.product_types.includes(pt.value)"
            class="w-3.5 h-3.5 text-blue-400 ml-auto flex-shrink-0"
            fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
          </svg>
        </label>
      </div>
    </div>

    <!-- ── SECTION 3: Platform Features ─────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-teal-600/10 border-teal-600/20">
          <svg class="w-4 h-4 text-teal-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"/>
          </svg>
        </div>
        <div class="flex-1 min-w-0">
          <h2 class="text-sm font-bold fv-text-primary">Platform Features</h2>
          <p class="text-xs fv-text-muted">Choose which modules appear in this company's sidebar. Settings is always visible.</p>
        </div>
        <!-- Select All / Clear All -->
        <div class="flex items-center gap-2 flex-shrink-0 ml-4">
          <button type="button" class="fv-mini-btn" @click="selectAllFeatures">All</button>
          <button type="button" class="fv-mini-btn" @click="clearAllFeatures">None</button>
        </div>
      </div>

      <!-- Grouped by Analysis / Planning / Tools -->
      <div v-for="group in featureGroups" :key="group.label" class="mt-5">
        <div class="flex items-center gap-2 mb-2.5">
          <span class="text-xs font-bold uppercase tracking-widest" style="color: var(--blue-ink);">{{ group.label }}</span>
          <div class="flex-1 h-px" style="background: var(--blue-soft);"></div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
          <label
            v-for="feat in group.items"
            :key="feat.value"
            class="fv-checkbox-card"
            :class="{ 'fv-checkbox-card-active': form.enabled_features.includes(feat.value) }"
          >
            <input
              type="checkbox"
              :value="feat.value"
              v-model="form.enabled_features"
              class="sr-only"
            />
            <span class="text-xs font-semibold leading-tight">{{ feat.label }}</span>
            <svg v-if="form.enabled_features.includes(feat.value)"
              class="w-3.5 h-3.5 text-teal-400 ml-auto flex-shrink-0"
              fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
            </svg>
          </label>
        </div>
      </div>

      <!-- Settings always-on notice -->
      <div class="mt-4 flex items-center gap-2 px-3 py-2 rounded-lg" style="background: rgba(99,102,241,0.06); border: 1px solid rgba(99,102,241,0.2);">
        <svg class="w-3.5 h-3.5 flex-shrink-0" style="color: var(--blue-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span class="text-xs" style="color: var(--blue-ink);"><strong>Settings</strong> is always visible and cannot be disabled.</span>
      </div>
    </div>

    <!-- ── SECTION 4: Financial Settings ─────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-emerald-600/10 border-emerald-600/20">
          <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"/>
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold fv-text-primary">Financial Settings</h2>
          <p class="text-xs fv-text-muted">Currency and fiscal year configuration</p>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">

        <div class="fv-field">
          <label class="fv-label">Currency</label>
          <select v-model="form.currency" class="fv-select">
            <option value="">— Select —</option>
            <option v-for="c in currencies" :key="c.value" :value="c.value">{{ c.label }}</option>
          </select>
        </div>

        <div class="fv-field">
          <label class="fv-label">Fiscal Year Start</label>
          <select v-model.number="form.fiscal_year_start" class="fv-select">
            <option :value="null">— Select Month —</option>
            <option v-for="m in months" :key="m.value" :value="m.value">{{ m.label }}</option>
          </select>
        </div>

      </div>
    </div>

    <!-- ── SECTION 5: Subscription ───────────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-indigo-600/10 border-indigo-600/20">
          <svg class="w-4 h-4 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10m-11 9h12a2 2 0 002-2V7a2 2 0 00-2-2H6a2 2 0 00-2 2v11a2 2 0 002 2z"/>
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold fv-text-primary">Subscription</h2>
          <p class="text-xs fv-text-muted">Start date and duration drive automatic end date</p>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
        <div class="fv-field">
          <label class="fv-label">Subscription Start Date</label>
          <input v-model="form.subscription_start_date" type="date" class="fv-input" />
          <p v-if="errors.subscription_start_date" class="fv-error">{{ errors.subscription_start_date }}</p>
        </div>
        <div class="fv-field">
          <label class="fv-label">Subscription Duration (Months)</label>
          <input
            v-model.number="form.subscription_duration_months"
            type="number"
            min="1"
            class="fv-input"
            placeholder="e.g. 12"
          />
          <p v-if="errors.subscription_duration_months" class="fv-error">{{ errors.subscription_duration_months }}</p>
        </div>
      </div>
      <div v-if="calculatedEndDate" class="mt-3 text-xs text-indigo-300">
        Calculated End Date: <span class="font-semibold">{{ calculatedEndDate }}</span>
      </div>
    </div>

    <!-- ── SECTION 6: Contact & Location ─────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-sky-600/10 border-sky-600/20">
          <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold fv-text-primary">Contact & Location</h2>
          <p class="text-xs fv-text-muted">Address, contact details and online presence</p>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">

        <div class="fv-field">
          <label class="fv-label">Country</label>
          <input v-model="form.country" type="text" class="fv-input" placeholder="e.g. Egypt" />
        </div>

        <div class="fv-field">
          <label class="fv-label">City</label>
          <input v-model="form.city" type="text" class="fv-input" placeholder="e.g. Cairo" />
        </div>

        <div class="fv-field">
          <label class="fv-label">Phone</label>
          <input v-model="form.phone" type="text" class="fv-input" placeholder="+20 2 1234 5678" />
        </div>

        <div class="fv-field">
          <label class="fv-label">Email</label>
          <input v-model="form.email" type="email" class="fv-input" placeholder="info@company.com" />
          <p v-if="errors.email" class="fv-error">{{ errors.email }}</p>
        </div>

        <div class="fv-field sm:col-span-2">
          <label class="fv-label">Website</label>
          <input v-model="form.website" type="url" class="fv-input" placeholder="https://www.company.com" />
          <p v-if="errors.website" class="fv-error">{{ errors.website }}</p>
        </div>

      </div>
    </div>

    <!-- ── SECTION 7: Notes & Status ─────────────────────────────────────────── -->
    <div class="fv-section">
      <div class="fv-section-header">
        <div class="fv-section-icon bg-amber-600/10 border-amber-600/20">
          <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold fv-text-primary">Notes & Status</h2>
          <p class="text-xs fv-text-muted">Internal notes and activation state</p>
        </div>
      </div>
      <div class="space-y-4 mt-4">

        <div class="fv-field">
          <label class="fv-label">Internal Notes</label>
          <textarea v-model="form.notes" rows="3" class="fv-input resize-none" placeholder="Any internal notes about this company..."></textarea>
        </div>

        <label class="flex items-center gap-3 cursor-pointer group w-fit">
          <div class="fv-toggle" :class="form.is_active ? 'fv-toggle-on' : 'fv-toggle-off'" @click="form.is_active = !form.is_active">
            <div class="fv-toggle-thumb" :class="form.is_active ? 'translate-x-5' : 'translate-x-0.5'"></div>
          </div>
          <span class="text-sm fv-text-primary font-medium">Company is Active</span>
          <span class="text-xs fv-text-muted">(inactive companies are hidden from regular users)</span>
        </label>

      </div>
    </div>

    <!-- ── FORM ACTIONS ───────────────────────────────────────────────────────── -->
    <div class="flex items-center justify-end gap-3 pt-2">
      <Link :href="route('companies.index')" class="fv-btn-secondary text-sm px-5 py-2.5 rounded-lg">
        Cancel
      </Link>
      <button type="submit" :disabled="processing" class="fv-btn-primary text-sm px-6 py-2.5 rounded-lg flex items-center gap-2">
        <svg v-if="processing" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
        </svg>
        {{ processing ? 'Saving...' : submitLabel }}
      </button>
    </div>

  </form>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'

const props = defineProps({
  form:           Object,
  errors:         { type: Object,  default: () => ({}) },
  parents:        { type: Array,   default: () => [] },
  productTypes:   { type: Array,   default: () => [] },
  featureOptions: { type: Array,   default: () => [] },
  processing:     { type: Boolean, default: false },
  submitLabel:    { type: String,  default: 'Save Company' },
})

defineEmits(['submit'])

// Group featureOptions by their 'group' key
const featureGroups = computed(() => {
  const groupOrder = ['Analysis', 'Planning', 'Tools']
  return groupOrder.map(label => ({
    label,
    items: props.featureOptions.filter(f => f.group === label),
  })).filter(g => g.items.length > 0)
})

function selectAllFeatures() {
  props.form.enabled_features = props.featureOptions.map(f => f.value)
}

function clearAllFeatures() {
  props.form.enabled_features = []
}

const calculatedEndDate = computed(() => {
  const startDate = props.form.subscription_start_date
  const durationMonths = Number(props.form.subscription_duration_months)

  if (!startDate || !durationMonths || durationMonths < 1) return null

  const date = new Date(startDate + 'T00:00:00Z')
  date.setUTCMonth(date.getUTCMonth() + durationMonths)

  if (Number.isNaN(date.getTime())) return null

  return date.toISOString().slice(0, 10)
})

const legalStructures = [
  'S.A.E. (Joint Stock)', 'S.A.R.L. (LLC)', 'Branch', 'Holding Company',
  'Sole Proprietorship', 'Partnership', 'Cooperative', 'Other',
]

const currencies = [
  { value: 'EGP', label: 'EGP — Egyptian Pound' },
  { value: 'USD', label: 'USD — US Dollar' },
  { value: 'EUR', label: 'EUR — Euro' },
  { value: 'GBP', label: 'GBP — British Pound' },
  { value: 'SAR', label: 'SAR — Saudi Riyal' },
  { value: 'AED', label: 'AED — UAE Dirham' },
]

const months = [
  { value: 1,  label: 'January'   },
  { value: 2,  label: 'February'  },
  { value: 3,  label: 'March'     },
  { value: 4,  label: 'April'     },
  { value: 5,  label: 'May'       },
  { value: 6,  label: 'June'      },
  { value: 7,  label: 'July'      },
  { value: 8,  label: 'August'    },
  { value: 9,  label: 'September' },
  { value: 10, label: 'October'   },
  { value: 11, label: 'November'  },
  { value: 12, label: 'December'  },
]
</script>

<style scoped>
.fv-text-primary { color: var(--ink); }
.fv-text-muted   { color: var(--mute); }
.fv-border       { border-color: var(--line); }

/* Section wrapper */
.fv-section {
  background-color: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: 0.875rem;
  padding: 1.5rem;
}
.fv-section-header {
  display: flex;
  align-items: center;
  gap: 0.875rem;
}
.fv-section-icon {
  width: 2.25rem;
  height: 2.25rem;
  border-radius: 0.5rem;
  border: 1px solid;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

/* Field */
.fv-field { display: flex; flex-direction: column; gap: 0.375rem; }
.fv-label { font-size: 0.75rem; font-weight: 600; color: var(--mute); }
.fv-error { font-size: 0.7rem; color: var(--red-ink); margin-top: 0.2rem; }

/* Input / Select / Textarea */
.fv-input, .fv-select {
  background-color: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.5rem;
  padding: 0.625rem 0.875rem;
  font-size: 0.875rem;
  width: 100%;
  transition: border-color 0.15s ease;
}
.fv-input:focus, .fv-select:focus {
  outline: none;
  border-color: #3B82F6;
  box-shadow: 0 0 0 3px rgba(59,130,246,0.08);
}
.fv-input::placeholder { color: var(--faint); }

/* Checkbox Cards (Product Types + Features) */
.fv-checkbox-card {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  background-color: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: 0.5rem;
  padding: 0.625rem 0.875rem;
  cursor: pointer;
  transition: all 0.15s ease;
  color: var(--mute);
  user-select: none;
}
.fv-checkbox-card:hover {
  border-color: rgba(59,130,246,0.3);
  color: var(--mute);
}
.fv-checkbox-card-active {
  background-color: rgba(59,130,246,0.08);
  border-color: rgba(59,130,246,0.4);
  color: var(--blue-ink);
}

/* Mini Select/Clear All buttons */
.fv-mini-btn {
  font-size: 0.7rem;
  font-weight: 600;
  padding: 0.2rem 0.625rem;
  border-radius: 0.375rem;
  border: 1px solid var(--line);
  background-color: var(--surface-2);
  color: var(--mute);
  cursor: pointer;
  transition: all 0.15s ease;
}
.fv-mini-btn:hover {
  border-color: rgba(59,130,246,0.4);
  color: var(--blue-ink);
}

/* Toggle */
.fv-toggle {
  width: 2.5rem;
  height: 1.375rem;
  border-radius: 9999px;
  cursor: pointer;
  transition: background-color 0.2s ease;
  position: relative;
  flex-shrink: 0;
}
.fv-toggle-on  { background-color: #3B82F6; }
.fv-toggle-off { background-color: var(--blue-soft); }
.fv-toggle-thumb {
  position: absolute;
  top: 0.1875rem;
  width: 1rem;
  height: 1rem;
  background: white;
  border-radius: 9999px;
  transition: transform 0.2s ease;
}

/* Buttons */
.fv-btn-primary {
  background-color: #2563eb;
  color: white;
  font-weight: 600;
  border: none;
  cursor: pointer;
  transition: background-color 0.15s ease;
}
.fv-btn-primary:hover:not(:disabled) { background-color: #1d4ed8; }
.fv-btn-primary:disabled { opacity: 0.6; cursor: not-allowed; }

.fv-btn-secondary {
  display: inline-block;
  background-color: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--mute);
  cursor: pointer;
  text-align: center;
  text-decoration: none;
  transition: all 0.15s ease;
}
.fv-btn-secondary:hover { border-color: #3B82F6; color: var(--blue-ink); }
</style>