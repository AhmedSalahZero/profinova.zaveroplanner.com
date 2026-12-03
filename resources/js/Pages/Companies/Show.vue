<template>
  <Head :title="company.name" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div class="row gap3 cs-title">
        <span class="cs-avatar" aria-hidden="true">{{ initials(company.name) }}</span>
        <div>
          <Link :href="route('companies.index')" class="small cs-back">{{ tx('← Companies') }}</Link>
          <div class="row gap2 cs-name">
            <h2 class="mb0">{{ company.name }}</h2>
            <span class="badge" :class="company.is_active ? 'b-green' : 'cs-off'">{{ company.is_active ? tx('Active') : tx('Inactive') }}</span>
          </div>
          <p v-if="company.trade_name" class="lead mb0">{{ company.trade_name }}</p>
        </div>
      </div>
      <div class="actions">
        <Link :href="route('companies.edit', company.id)" class="btn btn-line">{{ tx('Edit') }}</Link>
        <button type="button" class="btn btn-line dng" @click="confirmDelete = true">{{ tx('Delete') }}</button>
      </div>
    </div>

    <div class="cs-page">
      <div class="cs-row">
        <section class="card cs-details">
          <h3>{{ tx('Company Details') }}</h3>
          <dl class="cs-fields">
            <div v-for="field in detailFields" :key="field.label">
              <dt>{{ tx(field.label) }}</dt>
              <dd>{{ field.value || '—' }}</dd>
            </div>
          </dl>
        </section>

        <section class="card">
          <h3>{{ tx('NBFS Products') }}</h3>
          <div v-if="company.product_types?.length" class="cs-tags">
            <span v-for="pt in company.product_types" :key="pt" class="badge cs-tag">{{ formatProductType(pt) }}</span>
          </div>
          <p v-else class="mute small mb0">{{ tx('No product types assigned.') }}</p>
        </section>
      </div>

      <section v-if="company.parent || company.subsidiaries?.length" class="card">
        <h3>{{ tx('Company Structure') }}</h3>
        <ul class="cs-list">
          <li v-if="company.parent">
            <span class="cs-avatar sm" aria-hidden="true">↑</span>
            <div class="cs-list-text">
              <p class="small mute mb0">{{ tx('Parent Company') }}</p>
              <p class="mb0"><strong>{{ company.parent.name }}</strong></p>
            </div>
            <Link :href="route('companies.show', company.parent.id)" class="small">{{ tx('View →') }}</Link>
          </li>
        </ul>
        <template v-if="company.subsidiaries?.length">
          <p class="eyebrow cs-sub-head">{{ tx('Subsidiaries ({n})', { n: company.subsidiaries.length }) }}</p>
          <ul class="cs-list">
            <li v-for="sub in company.subsidiaries" :key="sub.id">
              <span class="cs-avatar sm" aria-hidden="true">{{ initials(sub.name) }}</span>
              <div class="cs-list-text">
                <p class="mb0"><strong>{{ sub.name }}</strong></p>
                <p v-if="sub.legal_structure" class="small mute mb0">{{ sub.legal_structure }}</p>
              </div>
              <span class="badge" :class="sub.is_active ? 'b-green' : 'cs-off'">{{ sub.is_active ? tx('Active') : tx('Inactive') }}</span>
              <Link :href="route('companies.show', sub.id)" class="small">{{ tx('View →') }}</Link>
            </li>
          </ul>
        </template>
      </section>

      <section class="card">
        <div class="row cs-head">
          <h3 class="mb0">{{ tx('Users') }} <span class="mute small">({{ company.users?.length ?? 0 }})</span></h3>
          <Link :href="route('users.create', { company_id: company.id })" class="btn btn-line sm">{{ tx('+ Add User') }}</Link>
        </div>
        <ul v-if="company.users?.length" class="cs-list">
          <li v-for="user in company.users" :key="user.id">
            <span class="cs-avatar sm" aria-hidden="true">{{ initials(user.name) }}</span>
            <div class="cs-list-text">
              <p class="mb0"><strong>{{ user.name }}</strong></p>
              <p class="small mute mb0">{{ user.email }}{{ user.job_title ? ' · ' + user.job_title : '' }}</p>
            </div>
            <span class="badge" :class="user.is_active ? 'b-green' : 'cs-off'">{{ user.is_active ? tx('Active') : tx('Inactive') }}</span>
            <Link :href="route('users.edit', user.id)" class="small">{{ tx('Edit →') }}</Link>
          </li>
        </ul>
        <p v-else class="mute small mb0">{{ tx('No users assigned to this company yet.') }}</p>
      </section>

      <section v-if="company.notes" class="card">
        <h3>{{ tx('Internal Notes') }}</h3>
        <p class="small mute mb0 cs-notes">{{ company.notes }}</p>
      </section>
    </div>

    <ZvModal :open="confirmDelete" :title="tx('Delete Company')" :subtitle="tx('This action cannot be undone.')" @close="confirmDelete = false">
      <p class="mb0">{{ tx('Are you sure you want to permanently delete') }} <strong>{{ company.name }}</strong>?</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="confirmDelete = false">{{ tx('Cancel') }}</button>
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
  company: Object,
})

const confirmDelete = ref(false)

function doDelete() {
  router.delete(route('companies.destroy', props.company.id))
}

function initials(name) {
  return name.split(' ').slice(0, 2).map(w => w[0]).join('').toUpperCase()
}

const productTypeMap = {
  leasing: 'Leasing', direct_factoring: tx('Direct Factoring'), reverse_factoring: tx('Reverse Factoring'),
  ijara_mortgage: tx('Ijara Mortgage'), portfolio_mortgage: tx('Portfolio Mortgage'),
  micro_finance: tx('Micro Finance'), consumer_finance: tx('Consumer Finance'),
  sukuk: 'Sukuk', securitization: 'Securitization',
}
function formatProductType(val) { return productTypeMap[val] ?? val }

const detailFields = computed(() => [
  { label: tx('Legal Structure'),    value: props.company.legal_structure },
  { label: tx('Established Year'),   value: props.company.established_year },
  { label: tx('Currency'),           value: props.company.currency },
  { label: tx('Fiscal Year Start'),  value: props.company.fiscal_year_start ? monthName(props.company.fiscal_year_start) : null },
  { label: tx('Country'),            value: props.company.country },
  { label: tx('City'),               value: props.company.city },
  { label: tx('Phone'),              value: props.company.phone },
  { label: tx('Email'),              value: props.company.email },
  { label: tx('Website'),            value: props.company.website },
])

function monthName(n) {
  return ['','January','February','March','April','May','June','July','August','September','October','November','December'][n] ?? n
}
</script>

<style scoped>
.cs-title {
  flex-wrap: nowrap;
  min-width: 0;
}

.cs-back {
  display: inline-block;
  margin-bottom: 2px;
  color: var(--mute);
}

.cs-back:hover {
  color: var(--ink);
}

.cs-name {
  flex-wrap: wrap;
}

.cs-avatar {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 52px;
  height: 52px;
  border-radius: var(--r-md);
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-size: 18px;
  font-weight: 800;
}

.cs-avatar.sm {
  width: 34px;
  height: 34px;
  font-size: 13px;
}

.cs-off {
  background: var(--surface-3);
  color: var(--mute);
}

.cs-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.cs-page .card {
  margin-bottom: 0;
}

.cs-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

@media (min-width: 1024px) {
  .cs-row {
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  }
}

.cs-fields {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr));
  gap: var(--s3) var(--s5);
  margin: 0;
}

.cs-fields div {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.cs-fields dt {
  color: var(--mute);
  font-size: 12px;
}

.cs-fields dd {
  margin: 0;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.cs-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cs-tag {
  background: var(--blue-soft);
  color: var(--blue-ink);
}

.cs-head {
  justify-content: space-between;
  gap: var(--s2);
  margin-bottom: var(--s3);
}

.cs-sub-head {
  margin: var(--s3) 0 var(--s2);
}

.cs-list {
  display: grid;
  gap: var(--s2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.cs-list li {
  display: flex;
  align-items: center;
  gap: var(--s3);
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.cs-list-text {
  flex: 1;
  min-width: 0;
}

.cs-list-text p {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cs-notes {
  white-space: pre-line;
}
</style>
