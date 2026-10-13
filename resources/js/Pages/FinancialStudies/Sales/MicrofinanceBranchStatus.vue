<template>
  <Head :title="`Microfinance — Branch Planning Status`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:#0c203d; color:#e2e8f0;">

      <StudyNav
        :company-id="company.id"
        :study-id="study.id"
        current-page="micro_finance"
        :streams="revenueStreams"
        :statuses="sectionStatuses"
      />

      <!-- Header -->
      <div style="background:#0c203d; border-bottom:1px solid #1490A8;">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Microfinance Overview
          </Link>
          <div class="flex items-center justify-between">
            <div>
              <span class="text-xs font-semibold uppercase tracking-widest text-blue-400">Microfinance — By Branch Mode</span>
              <h1 class="text-2xl font-bold text-white mt-1">Branches Planning Status</h1>
              <p class="text-sm text-slate-300 mt-0.5">{{ company.name }} · {{ study.name }}</p>
            </div>
            <!-- Company Loan Report button (placeholder) -->
            <button class="text-sm font-semibold px-4 py-2 rounded-lg"
              style="background:#0f3a2a; border:1px solid #10b981; color:#34d399;">
              Company Loan Report
            </button>
          </div>
        </div>
      </div>

      <!-- Body -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7">
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">

          <div class="px-6 py-4" style="border-bottom:1px solid #334155;">
            <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Branches Planning Status</p>
            <p class="text-xs text-white mt-0.5">Click <strong class="text-cyan-400">Start Planning</strong> to open the planning page for each branch.</p>
          </div>

          <div class="p-4">
            <table class="w-full text-sm" style="border-collapse:collapse;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-left px-4 py-3 text-cyan-300 font-semibold" style="min-width:300px;">Branch Name</th>
                  <th class="text-center px-4 py-3 text-cyan-300 font-semibold">Action</th>
                  <th class="text-center px-4 py-3 text-cyan-300 font-semibold">Planning Status</th>
                  <th class="text-center px-4 py-3 text-cyan-300 font-semibold">Reports</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(branch, bi) in branches" :key="branch.id"
                  :style="bi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">

                  <!-- Branch name -->
                  <td class="px-4 py-3">
                    <div class="flex items-center gap-3">
                      <input type="text" :value="branch.name"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium"
                        style="background:#0c1525; border:1px solid #334155; color:#e2e8f0; min-width:240px;"
                        readonly />
                    </div>
                  </td>

                  <!-- Start Planning -->
                  <td class="px-4 py-3 text-center">
                    <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/branches/${branch.id}`"
                      class="inline-flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-full transition-all"
                      style="background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;">
                      Start Planning
                    </Link>
                  </td>

                  <!-- Status -->
                  <td class="px-4 py-3 text-center">
                    <span v-if="!branchStatuses[branch.id]"
                      class="text-xs font-semibold"
                      style="color:#ef4444;">Not Yet</span>
                    <span v-else-if="branchStatuses[branch.id].is_calculated && !branchStatuses[branch.id].needs_recalculation"
                      class="text-xs font-semibold"
                      style="color:#10b981;">✓ Calculated</span>
                    <span v-else-if="branchStatuses[branch.id].needs_recalculation"
                      class="text-xs font-semibold"
                      style="color:#f59e0b;">⚠ Stale</span>
                    <span v-else-if="branchStatuses[branch.id].is_saved"
                      class="text-xs font-semibold"
                      style="color:#3b82f6;">● Saved</span>
                    <span v-else
                      class="text-xs font-semibold"
                      style="color:#ef4444;">Not Yet</span>
                  </td>

                  <!-- Loan Report -->
                  <td class="px-4 py-3 text-center">
                    <button
                      class="inline-flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-full transition-all"
                      style="background:#0f3a2a; border:1px solid #10b981; color:#34d399;">
                      Loan Report
                    </button>
                  </td>
                </tr>

                <tr v-if="!branches?.length">
                  <td colspan="4" class="px-6 py-12 text-center text-white">
                    No branches found. Please add branches in Company Settings first.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import StudyNav from '@/Components/Study/StudyNav.vue'

defineProps({
  company:         Object,
  study:           Object,
  revenueStreams:  Array,
  sectionStatuses: Object,
  branches:        Array,
  branchStatuses:  Object,
})
</script>