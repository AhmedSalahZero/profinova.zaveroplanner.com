<template>
  <form class="cmp-form" @submit.prevent="$emit('submit')">
    <section class="card tone-blue">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">🏢</span>
        <div>
          <h3 class="mb0">{{ tx('Basic Information') }}</h3>
          <p class="small mute mb0">{{ tx('Legal name, trade name, and structure') }}</p>
        </div>
      </div>
      <div class="cmp-grid">
      <div class="fld cmp-wide">
        <label class="fld-label" for="cmp-name">{{ tx('Legal Name') }} <span class="neg">*</span></label>
        <input id="cmp-name" v-model="form.name" type="text" class="inp" :placeholder="tx('e.g. Nile Leasing S.A.E.')" :aria-invalid="errors.name ? 'true' : null" :aria-describedby="errors.name ? 'cmp-name-error' : null" />
        <p v-if="errors.name" id="cmp-name-error" class="small neg mb0">{{ errors.name }}</p>
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-trade">{{ tx('Trade / Brand Name') }}</label>
        <input id="cmp-trade" v-model="form.trade_name" type="text" class="inp" :placeholder="tx('e.g. NileLease')" />
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-legal">{{ tx('Legal Structure') }}</label>
        <select id="cmp-legal" v-model="form.legal_structure" class="sel">
          <option value="">{{ tx('— Select —') }}</option>
          <option v-for="ls in legalStructures" :key="ls" :value="ls">{{ ls }}</option>
        </select>
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-year">{{ tx('Established Year') }}</label>
        <input id="cmp-year" v-model.number="form.established_year" type="number" class="inp" :placeholder="tx('e.g. 2010')" min="1900" max="2100" />
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-parent">{{ tx('Parent Company') }}</label>
        <select id="cmp-parent" v-model="form.parent_id" class="sel">
          <option :value="null">{{ tx('— None (top-level) —') }}</option>
          <option v-if="parents.length === 0" disabled value="">{{ tx('No other companies exist yet') }}</option>
          <option v-for="p in parents" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
      </div>
      </div>
    </section>

    <section class="card tone-violet">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">🧩</span>
        <div>
          <h3 id="cmp-products-label" class="mb0">{{ tx('NBFS Product Types') }}</h3>
          <p class="small mute mb0">{{ tx('Select all financial products this company offers') }}</p>
        </div>
      </div>
      <div class="cmp-checks" role="group" aria-labelledby="cmp-products-label">
        <label v-for="pt in productTypes" :key="pt.value" class="cmp-check" :class="{ on: form.product_types.includes(pt.value) }">
          <input v-model="form.product_types" type="checkbox" :value="pt.value" />
          <span>{{ tx(pt.label) }}</span>
        </label>
      </div>
    </section>

    <section class="card tone-cyan">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">🧭</span>
        <div class="cmp-head-text">
          <h3 class="mb0">{{ tx('Platform Features') }}</h3>
          <p class="small mute mb0">{{ tx('Choose which modules appear in this company\'s sidebar. Settings is always visible.') }}</p>
        </div>
        <div class="row gap2">
          <button type="button" class="btn btn-line sm" @click="selectAllFeatures">{{ tx('All') }}</button>
          <button type="button" class="btn btn-line sm" @click="clearAllFeatures">{{ tx('None') }}</button>
        </div>
      </div>
      <div v-for="group in featureGroups" :key="group.label" class="cmp-group">
        <p :id="'cmp-group-' + group.label" class="eyebrow cmp-group-label">{{ tx(group.label) }}</p>
        <div class="cmp-checks" role="group" :aria-labelledby="'cmp-group-' + group.label">
          <label v-for="feat in group.items" :key="feat.value" class="cmp-check" :class="{ on: form.enabled_features.includes(feat.value) }">
            <input v-model="form.enabled_features" type="checkbox" :value="feat.value" />
            <span>{{ tx(feat.label) }}</span>
          </label>
        </div>
      </div>
      <p class="note info small mb0 cmp-after"><strong>{{ tx('Settings') }}</strong> {{ tx('is always visible and cannot be disabled.') }}</p>
    </section>

    <section class="card tone-green">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">💱</span>
        <div>
          <h3 class="mb0">{{ tx('Financial Settings') }}</h3>
          <p class="small mute mb0">{{ tx('Currency and fiscal year configuration') }}</p>
        </div>
      </div>
      <div class="cmp-grid">
      <div class="fld">
        <label class="fld-label" for="cmp-currency">{{ tx('Currency') }}</label>
        <select id="cmp-currency" v-model="form.currency" class="sel">
          <option value="">{{ tx('— Select —') }}</option>
          <option v-for="c in currencies" :key="c.value" :value="c.value">{{ tx(c.label) }}</option>
        </select>
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-fiscal">{{ tx('Fiscal Year Start') }}</label>
        <select id="cmp-fiscal" v-model.number="form.fiscal_year_start" class="sel">
          <option :value="null">{{ tx('— Select Month —') }}</option>
          <option v-for="m in months" :key="m.value" :value="m.value">{{ tx(m.label) }}</option>
        </select>
      </div>
      </div>
    </section>

    <section class="card tone-violet">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">📅</span>
        <div>
          <h3 class="mb0">{{ tx('Subscription') }}</h3>
          <p class="small mute mb0">{{ tx('Start date and duration drive automatic end date') }}</p>
        </div>
      </div>
      <div class="cmp-grid">
      <div class="fld">
        <label class="fld-label" for="cmp-sub-start">{{ tx('Subscription Start Date') }}</label>
        <input id="cmp-sub-start" v-model="form.subscription_start_date" type="date" class="inp" />
        <p v-if="errors.subscription_start_date" id="cmp-sub-start-error" class="small neg mb0">{{ errors.subscription_start_date }}</p>
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-sub-months">{{ tx('Subscription Duration (Months)') }}</label>
        <input id="cmp-sub-months" v-model.number="form.subscription_duration_months" type="number" min="1" class="inp" :placeholder="tx('e.g. 12')" />
        <p v-if="errors.subscription_duration_months" id="cmp-sub-months-error" class="small neg mb0">{{ errors.subscription_duration_months }}</p>
      </div>
      </div>
      <p v-if="calculatedEndDate" class="note info small mb0 cmp-after">{{ tx('Calculated End Date:') }} <strong class="num">{{ calculatedEndDate }}</strong></p>
    </section>

    <section class="card tone-blue">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">✉️</span>
        <div>
          <h3 class="mb0">{{ tx('Contact & Location') }}</h3>
          <p class="small mute mb0">{{ tx('Address, contact details and online presence') }}</p>
        </div>
      </div>
      <div class="cmp-grid">
      <div class="fld">
        <label class="fld-label" for="cmp-country">{{ tx('Country') }}</label>
        <input id="cmp-country" v-model="form.country" type="text" class="inp" :placeholder="tx('e.g. Egypt')" />
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-city">{{ tx('City') }}</label>
        <input id="cmp-city" v-model="form.city" type="text" class="inp" :placeholder="tx('e.g. Cairo')" />
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-phone">{{ tx('Phone') }}</label>
        <input id="cmp-phone" v-model="form.phone" type="text" class="inp" placeholder="+20 2 1234 5678" />
      </div>
      <div class="fld">
        <label class="fld-label" for="cmp-email">{{ tx('Email') }}</label>
        <input id="cmp-email" v-model="form.email" type="email" class="inp" :placeholder="tx('info@company.com')" />
        <p v-if="errors.email" id="cmp-email-error" class="small neg mb0">{{ errors.email }}</p>
      </div>
      <div class="fld cmp-wide">
        <label class="fld-label" for="cmp-website">{{ tx('Website') }}</label>
        <input id="cmp-website" v-model="form.website" type="url" class="inp" :placeholder="tx('https://www.company.com')" />
        <p v-if="errors.website" id="cmp-website-error" class="small neg mb0">{{ errors.website }}</p>
      </div>
      </div>
    </section>

    <section class="card tone-amber">
      <div class="cmp-head">
        <span class="cmp-ic" aria-hidden="true">📝</span>
        <div>
          <h3 class="mb0">{{ tx('Notes & Status') }}</h3>
          <p class="small mute mb0">{{ tx('Internal notes and activation state') }}</p>
        </div>
      </div>
      <div class="cmp-grid">
      <div class="fld cmp-wide">
        <label class="fld-label" for="cmp-notes">{{ tx('Internal Notes') }}</label>
        <textarea id="cmp-notes" v-model="form.notes" rows="3" class="inp" :placeholder="tx('Any internal notes about this company...')"></textarea>
      </div>
        <div class="row gap2 cmp-wide">
          <input id="cmp-active" v-model="form.is_active" type="checkbox" role="switch" class="cmp-switch" />
          <label for="cmp-active"><strong>{{ tx('Company is Active') }}</strong> <span class="small mute">{{ tx('(inactive companies are hidden from regular users)') }}</span></label>
        </div>
      </div>
    </section>

    <div class="row gap2 cmp-actions">
      <Link :href="route('companies.index')" class="btn btn-line">{{ tx('Cancel') }}</Link>
      <button type="submit" class="btn" :disabled="processing">{{ processing ? tx('Saving...') : submitLabel }}</button>
    </div>
  </form>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { tx } from '@/i18n/tx'

const props = defineProps({
  form:           Object,
  errors:         { type: Object,  default: () => ({}) },
  parents:        { type: Array,   default: () => [] },
  productTypes:   { type: Array,   default: () => [] },
  featureOptions: { type: Array,   default: () => [] },
  processing:     { type: Boolean, default: false },
  submitLabel:    { type: String,  default: tx('Save Company') },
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
  tx('S.A.E. (Joint Stock)'), 'S.A.R.L. (LLC)', 'Branch', tx('Holding Company'),
  tx('Sole Proprietorship'), 'Partnership', 'Cooperative', 'Other',
]

const currencies = [
  { value: 'EGP', label: tx('EGP — Egyptian Pound') },
  { value: 'USD', label: tx('USD — US Dollar') },
  { value: 'EUR', label: tx('EUR — Euro') },
  { value: 'GBP', label: tx('GBP — British Pound') },
  { value: 'SAR', label: tx('SAR — Saudi Riyal') },
  { value: 'AED', label: tx('AED — UAE Dirham') },
]

const months = [
  { value: 1,  label: tx('January')   },
  { value: 2,  label: tx('February')  },
  { value: 3,  label: tx('March')     },
  { value: 4,  label: tx('April')     },
  { value: 5,  label: tx('May')       },
  { value: 6,  label: tx('June')      },
  { value: 7,  label: tx('July')      },
  { value: 8,  label: tx('August')    },
  { value: 9,  label: tx('September') },
  { value: 10, label: tx('October')   },
  { value: 11, label: tx('November')  },
  { value: 12, label: tx('December')  },
]
</script>

<style scoped>
.cmp-form {
  display: grid;
  gap: var(--s4);
}

.cmp-form .card {
  margin-bottom: 0;
}

.cmp-head {
  display: flex;
  align-items: center;
  gap: var(--s3);
  margin-bottom: var(--s4);
}

.cmp-head-text {
  flex: 1;
  min-width: 0;
}

/* each section in its tone: the icon box */
.cmp-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border: 1px solid color-mix(in srgb, var(--tone, var(--line)) 30%, var(--line));
  border-radius: var(--r-sm);
  background: color-mix(in srgb, var(--tone, var(--line)) 12%, var(--card));
}

.cmp-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr));
  gap: var(--s3) var(--s4);
}

.cmp-wide {
  grid-column: 1 / -1;
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

/* a chosen product or feature: a checkbox card in the section tone */
.cmp-checks {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 180px), 1fr));
  gap: var(--s2);
}

.cmp-check {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 9px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}

.cmp-check:hover {
  background: var(--surface-2);
}

.cmp-check:focus-within {
  outline: 2px solid var(--blue);
  outline-offset: 1px;
}

.cmp-check input {
  accent-color: var(--tone, var(--blue));
}

.cmp-check.on {
  border-color: color-mix(in srgb, var(--tone, var(--blue)) 45%, var(--line));
  background: color-mix(in srgb, var(--tone, var(--blue)) 9%, var(--card));
}

.cmp-group {
  margin-top: var(--s3);
}

.cmp-group-label {
  margin-bottom: var(--s2);
}

.cmp-after {
  margin-top: var(--s3);
}

/* the active switch */
.cmp-switch {
  position: relative;
  flex-shrink: 0;
  width: 40px;
  height: 22px;
  margin: 0;
  border-radius: 999px;
  background: var(--line-2);
  cursor: pointer;
  appearance: none;
}

.cmp-switch::after {
  position: absolute;
  top: 3px;
  inset-inline-start: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  content: "";
  transition: inset-inline-start 0.15s;
}

.cmp-switch:checked {
  background: var(--green);
}

.cmp-switch:checked::after {
  inset-inline-start: 21px;
}

.cmp-switch:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}

.cmp-actions {
  justify-content: flex-end;
}
</style>
