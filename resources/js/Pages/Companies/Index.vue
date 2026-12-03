<template>
  <Head :title="tx('Companies')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Super Admin · Company Management') }}</p>
        <h2>{{ tx('Companies') }}</h2>
        <p class="lead mb0">{{ tx('{n} {v} registered', { n: companies.length, v: companies.length === 1 ? 'company' : 'companies' }) }}</p>
      </div>
      <div class="actions">
        <Link :href="route('companies.create')" class="btn">{{ tx('+ New Company') }}</Link>
      </div>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>
    <p v-if="$page.props.flash?.error" class="note bad">{{ $page.props.flash.error }}</p>

    <div class="co-filters">
      <div class="fld co-search">
        <label for="co-search" class="vh">{{ tx('Search companies') }}</label>
        <input id="co-search" v-model="search" type="search" :placeholder="tx('Search companies...')" class="inp" />
      </div>
      <div class="fld">
        <label for="co-status" class="vh">{{ tx('Status') }}</label>
        <select id="co-status" v-model="filterStatus" class="sel">
          <option value="">{{ tx('All Statuses') }}</option>
          <option value="active">{{ tx('Active') }}</option>
          <option value="inactive">{{ tx('Inactive') }}</option>
        </select>
      </div>
      <div class="fld">
        <label for="co-type" class="vh">{{ tx('Product type') }}</label>
        <select id="co-type" v-model="filterType" class="sel">
          <option value="">{{ tx('All Product Types') }}</option>
          <option v-for="pt in allProductTypes" :key="pt.value" :value="pt.value">{{ tx(pt.label) }}</option>
        </select>
      </div>
      <div class="fld">
        <label for="co-subscription" class="vh">{{ tx('Subscription') }}</label>
        <select id="co-subscription" v-model="filterSubscription" class="sel">
          <option value="">{{ tx('All Subscriptions') }}</option>
          <option value="expired">{{ tx('Expired') }}</option>
          <option value="expiring">{{ tx('Expiring Soon') }}</option>
          <option value="active">{{ tx('Active') }}</option>
        </select>
      </div>
    </div>

    <div v-if="filtered.length === 0" class="empty co-empty">
      <strong>{{ tx('No Companies Found') }}</strong>
      <p class="mute small mb0">{{ companies.length === 0 ? tx('Get started by creating your first company.') : tx('Try adjusting your search or filters.') }}</p>
      <Link v-if="companies.length === 0" :href="route('companies.create')" class="btn">{{ tx('Create First Company') }}</Link>
    </div>

    <div v-else class="co-grid">
      <article v-for="company in filtered" :key="company.id" class="card co-card">
        <div class="co-card-head">
          <div class="row gap3 co-name">
            <span class="co-avatar" aria-hidden="true">{{ initials(company.name) }}</span>
            <div class="co-name-text">
              <h3 class="mb0">{{ company.name }}</h3>
              <p v-if="company.trade_name" class="small mute mb0">{{ company.trade_name }}</p>
            </div>
          </div>
          <span class="badge" :class="company.is_active ? 'b-green' : 'co-off'">{{ company.is_active ? tx('Active') : tx('Inactive') }}</span>
        </div>

        <p class="small mute mb0 co-meta">
          <span v-if="company.legal_structure">{{ company.legal_structure }}</span>
          <span v-if="company.country">{{ company.city ? company.city + ', ' : '' }}{{ company.country }}</span>
          <span v-if="company.currency">{{ company.currency }}</span>
        </p>

        <dl class="co-dates">
          <div><dt>{{ tx('Subscription End Date') }}</dt><dd class="num">{{ company.subscription_end_date ?? tx('Not set') }}</dd></div>
          <div><dt>{{ tx('Remaining Time') }}</dt><dd :class="remainingTimeClass(company)">{{ remainingTimeLabel(company) }}</dd></div>
        </dl>

        <div v-if="company.product_types?.length" class="co-tags">
          <span v-for="pt in company.product_types.slice(0, 3)" :key="pt" class="badge co-tag">{{ formatProductType(pt) }}</span>
          <span v-if="company.product_types.length > 3" class="badge co-off">+{{ company.product_types.length - 3 }}</span>
        </div>

        <div class="co-foot">
          <p class="small mute mb0">{{ tx('{v} users', { v: company.users_count ?? 0 }) }}<span v-if="company.parent">{{ ' ' }}{{ tx('· Sub of {name}', { name: company.parent.name }) }}</span></p>
          <div class="co-tools">
            <Link :href="route('dashboard', { company_id: company.id })" class="btn sm co-enter" :aria-label="tx('Enter {name}', { name: company.name })" :title="tx('Enter this company')">{{ tx('Enter') }}</Link>
            <Link :href="route('companies.show', company.id)" class="co-ic" :aria-label="tx('View {name}', { name: company.name })" :title="tx('View')">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
            </Link>
            <Link :href="route('company.settings.index', company.id)" class="co-ic" :aria-label="tx('Settings of {name}', { name: company.name })" :title="tx('Company Settings')">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
            </Link>
            <Link :href="route('companies.edit', company.id)" class="co-ic" :aria-label="tx('Edit {name}', { name: company.name })" :title="tx('Edit')">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
            </Link>
            <button type="button" class="co-ic dng" :aria-label="tx('Delete {name}', { name: company.name })" :title="tx('Delete')" @click="confirmDelete(company)">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
            </button>
          </div>
        </div>
      </article>
    </div>

    <ZvModal :open="!!deleteTarget" :title="tx('Delete Company')" :subtitle="tx('This action cannot be undone.')" @close="deleteTarget = null">
      <p class="mb0">{{ tx('Are you sure you want to delete') }} <strong>{{ deleteTarget?.name }}</strong>{{ tx('? All associated data will be permanently removed.') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn btn-red" @click="doDelete">{{ tx('Delete Company') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  companies: Array,
  warningDays: { type: Number, default: 30 },
  displayDaysPerMonth: { type: Number, default: 30 },
})

// ── Search & Filter ───────────────────────────────────────────────────────────
const search       = ref('')
const filterStatus = ref('')
const filterType   = ref('')
const filterSubscription = ref('')

const allProductTypes = [
  { value: 'leasing',           label: tx('Leasing') },
  { value: 'direct_factoring',  label: tx('Direct Factoring') },
  { value: 'reverse_factoring', label: tx('Reverse Factoring') },
  { value: 'ijara_mortgage',    label: tx('Ijara Mortgage') },
  { value: 'portfolio_mortgage',label: tx('Portfolio Mortgage') },
  { value: 'micro_finance',     label: tx('Micro Finance') },
  { value: 'consumer_finance',  label: tx('Consumer Finance') },
  { value: 'sukuk',             label: tx('Sukuk') },
  { value: 'securitization',    label: tx('Securitization') },
]

const filtered = computed(() => {
  return props.companies.filter(c => {
    const q = search.value.toLowerCase()
    if (q && !c.name.toLowerCase().includes(q) && !c.trade_name?.toLowerCase().includes(q)) return false
    if (filterStatus.value === 'active'   && !c.is_active) return false
    if (filterStatus.value === 'inactive' &&  c.is_active) return false
    if (filterType.value && !c.product_types?.includes(filterType.value)) return false
    if (filterSubscription.value === 'expired' && !c.is_expired) return false
    if (filterSubscription.value === 'expiring' && !c.is_expiring_soon) return false
    if (filterSubscription.value === 'active' && (c.is_expired || c.is_expiring_soon)) return false
    return true
  })
})

// ── Helpers ───────────────────────────────────────────────────────────────────
function initials(name) {
  return name.split(' ').slice(0, 2).map(w => w[0]).join('').toUpperCase()
}

function formatProductType(val) {
  return allProductTypes.find(pt => pt.value === val)?.label ?? val
}

function remainingTimeLabel(company) {
  const remaining = company.remaining_days

  if (remaining === null || remaining === undefined) return tx('Not set')
  if (remaining < 0) return 'Expired'
  if (remaining <= props.warningDays) return `${remaining} day${remaining === 1 ? '' : 's'}`

  const months = Math.ceil(remaining / props.displayDaysPerMonth)
  return `${months} month${months === 1 ? '' : 's'}`
}

function remainingTimeClass(company) {
  const remaining = company.remaining_days

  if (remaining === null || remaining === undefined) return 'mute'
  if (remaining <= props.warningDays) return 'neg co-strong'

  return 'pos co-strong'
}

// ── Delete ────────────────────────────────────────────────────────────────────
const deleteTarget = ref(null)

function confirmDelete(company) {
  deleteTarget.value = company
}

function doDelete() {
  if (!deleteTarget.value) return
  router.delete(route('companies.destroy', deleteTarget.value.id), {
    onFinish: () => { deleteTarget.value = null },
  })
}
</script>

<style scoped>
.co-filters {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s3);
  margin-bottom: var(--s4);
}

@media (min-width: 900px) {
  .co-filters {
    grid-template-columns: minmax(0, 1fr) 176px 208px 224px;
  }
}

.co-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

.co-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: var(--s4);
}

.co-card {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s3);
  margin-bottom: 0;
}

.co-card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s2);
}

.co-name {
  min-width: 0;
  flex-wrap: nowrap;
}

.co-name-text {
  min-width: 0;
}

.co-name-text h3,
.co-name-text p {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.co-avatar {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border-radius: var(--r-md);
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-weight: 800;
}

.co-off {
  background: var(--surface-3);
  color: var(--mute);
}

.co-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px var(--s3);
}

.co-dates {
  display: grid;
  gap: 4px;
  margin: 0;
  font-size: 12.5px;
}

.co-dates div {
  display: flex;
  justify-content: space-between;
  gap: var(--s2);
}

.co-dates dt {
  color: var(--mute);
}

.co-dates dd {
  margin: 0;
}

.co-strong {
  font-weight: 700;
}

.co-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.co-tag {
  background: var(--blue-soft);
  color: var(--blue-ink);
}

.co-foot {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--s2);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.co-tools {
  display: flex;
  align-items: center;
  gap: 4px;
}

.co-enter {
  margin-inline-end: 6px;
}

.co-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.co-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.co-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.co-ic svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}
</style>
