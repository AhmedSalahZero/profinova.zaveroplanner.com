<template>
  <Head :title="tx('Microfinance — Branch Planning Status')" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="micro_finance" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance`" class="backlink">{{ tx('← Back to Microfinance Overview') }}</Link>
        <p class="eyebrow mt2">{{ tx('Microfinance — By Branch Mode') }}</p>
        <h2>{{ tx('Branches Planning Status') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
      </div>
      <!-- Company Loan Report button (placeholder) -->
      <button type="button" class="btn btn-line">{{ tx('Company Loan Report') }}</button>
    </div>

    <section class="card">
      <h3>{{ tx('Branches Planning Status') }}</h3>
      <p class="mute small">{{ tx('Click') }} <strong>{{ tx('Start Planning') }}</strong> {{ tx('to open the planning page for each branch.') }}</p>

      <div class="tw nomax mt3">
        <table class="status-table">
          <thead>
            <tr>
              <th class="name-col">{{ tx('Branch Name') }}</th>
              <th class="tc">{{ tx('Action') }}</th>
              <th class="tc">{{ tx('Planning Status') }}</th>
              <th class="tc">{{ tx('Reports') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="branch in branches" :key="branch.id">
              <!-- Branch name -->
              <td>
                <input type="text" :value="branch.name" class="inp name-input" readonly />
              </td>

              <!-- Start Planning -->
              <td class="tc">
                <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/branches/${branch.id}`"
                  class="btn sm">{{ tx('Start Planning') }}</Link>
              </td>

              <!-- Status -->
              <td class="tc">
                <span :class="statusOf(branch.id).badge">{{ tx(statusOf(branch.id).label) }}</span>
              </td>

              <!-- Loan Report (placeholder) -->
              <td class="tc">
                <button type="button" class="btn btn-line sm">{{ tx('Loan Report') }}</button>
              </td>
            </tr>

            <tr v-if="!branches?.length">
              <td colspan="4" class="empty-state">
                {{ tx('No branches found. Please add branches in Company Settings first.') }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </ZaveroLayout>
</template>

<script setup>
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:         Object,
  study:           Object,
  revenueStreams:  Array,
  sectionStatuses: Object,
  branches:        Array,
  branchStatuses:  Object,
})

// a branch's planning status, as a zv badge
function statusOf(branchId) {
  const s = props.branchStatuses?.[branchId]
  if (s?.is_calculated && !s.needs_recalculation) return { label: tx('✓ Calculated'), badge: tx('badge b-green') }
  if (s?.needs_recalculation)                     return { label: tx('⚠ Stale'),      badge: tx('badge b-amber') }
  if (s?.is_saved)                                return { label: tx('● Saved'),      badge: tx('badge') }
  return { label: tx('Not Yet'), badge: tx('badge b-red') }
}
</script>

<style scoped>
.backlink {
  color: var(--sec-ink);
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
}

.backlink:hover {
  text-decoration: underline;
}

.status-table {
  min-width: 720px;
}

.name-col {
  min-width: 300px;
}

input.name-input.inp {
  width: 100%;
  min-width: 240px;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}
</style>
