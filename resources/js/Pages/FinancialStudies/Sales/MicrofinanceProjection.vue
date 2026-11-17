<template>
  <Head :title="`Microfinance — ${branch ? branch.name : 'Existing Branches'}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:#0c203d; color:#e2e8f0; position:relative; z-index:1;">

      <StudyNav
        :company-id="company.id"
        :study-id="study.id"
        current-page="micro_finance"
        :streams="revenueStreams"
        :statuses="sectionStatuses"
      />

      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:#0c203d; border-bottom:1px solid #1490A8;">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link
            :href="branch
              ? `/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/branches`
              : `/companies/${company.id}/financial-studies`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            {{ branch ? 'Back to Branch Status' : 'Back to Studies' }}
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-semibold uppercase tracking-widest text-blue-400">Microfinance — Existing Branches</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">
                {{ branch ? branch.name : 'All Branches' }} — Existing Branch Planning
              </h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <button @click="saveData" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#0C1829; border:1px solid #475569; color:#94a3b8;">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <button @click="calculate" :disabled="calculating || rows.length === 0"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Loan Report button — only shown after calculation -->
              <button v-if="results.length > 0"
                @click="openLoanReport"
                :disabled="reportLoading"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#0f3a2a; border:1px solid #10b981; color:#34d399;">
                <svg v-if="reportLoading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                {{ reportLoading ? 'Loading…' : 'Loan Report' }}
              </button>

              <!-- Navigate to New Branches page -->
              <Link
                :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg"
                style="background:#0C1829; border:1px solid #10b981; color:#ffffff;">
                New Branches →
              </Link>
            </div>
          </div>
        </div>
      </div>

      <!-- ── BODY ───────────────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Flash -->
        <div v-if="flash"
          class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:#34d399;'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:#f87171;'">
          {{ flash.message }}
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — PRODUCT MIX CONFIG
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Section 1 — Branches Product Mix Configuration
              </p>
              <p class="text-xs text-white mt-0.5">
                One row per microfinance product. Select product from settings. Contribution rates per column must total 100%.
              </p>
            </div>
            <div class="flex items-center gap-3">
              <!-- Existing branches count (all_branches mode only) -->
              <div v-if="!branch" class="flex items-center gap-2">
                <label class="text-xs text-white whitespace-nowrap">Existing Branches Count:</label>
                <input type="number" min="0" v-model.number="existingBranchesCount"
                  class="cell-input w-16 text-center" @focus="$event.target.select()" />
                <span class="text-xs text-white">(auto-filled from settings, editable)</span>
              </div>
              <button @click="addRow"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
                style="background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add Product Row
              </button>
            </div>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1400px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="w-7 px-2 py-2 text-cyan-300">#</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:200px;">Product</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">Tenor<br>(Months)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:100px;">Early Pmnt<br>Installments</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Avg Loan<br>Amount</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:100px;">Funded By</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <template v-for="{ mn, mni } in monthsOf(yr)" :key="`fh-${yr}-${mni}`">
                      <th class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:90px;">
                        {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}
                      </th>
                    </template>
                  </template>
                  <th class="px-2 py-2 text-right text-cyan-300 font-semibold" style="min-width:60px;">Actions</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in rows" :key="row._id">

                  <!-- ── Row A: Product config (static fields) ── -->
                  <tr :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                    <td class="px-1 py-3 text-center" rowspan="3"
                      style="border-right:2px solid #1e3a5f; vertical-align:middle;">
                      <span class="inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold"
                        style="background:#1e3a5f; color:#60a5fa;">{{ ri + 1 }}</span>
                    </td>
                    <td class="px-1 py-1" rowspan="3" style="border-right:1px solid #1e3a5f; vertical-align:middle;">
                      <select v-model="row.product_name" class="cell-select w-full">
                        <option value="">— Select Product —</option>
                        <option v-for="p in mfProducts" :key="p.id" :value="p.name">{{ p.name }}</option>
                      </select>
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="3" style="vertical-align:middle;">
                      <input type="number" min="1" max="120" v-model.number="row.tenor_months"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" @change="autoFundedBy(row)" />
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="3" style="vertical-align:middle;">
                      <input type="number" min="0" v-model.number="row.early_payment_installments_count"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="3" style="vertical-align:middle;">
                      <input type="text" :value="fmtAvg(row)" class="cell-input w-18 text-center"
                        @focus="onAvgFocus($event, row)" @blur="onAvgBlur($event, row)" />
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="3" style="border-right:2px solid #1e3a5f; vertical-align:middle;">
                      <select v-model="row.funded_by" class="cell-select">
                        <option value="by_odas">By ODAs</option>
                        <option value="by_bank">By MTLs</option>
                      </select>
                    </td>
                    <!-- Row label -->
                    <td colspan="100%" class="px-2 py-1.5" style="background:#0a1a2e; border-bottom:1px solid #1e3a5f;">
                      <span class="text-xs font-semibold" style="color:#f59e0b;">▸ Mix % (product contribution per month — must total 100%)</span>
                    </td>
                  </tr>

                  <!-- ── Row B: Mix % monthly inputs ── -->
                  <tr :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`mix-${yr}-${mni}`"
                        class="px-1 py-2 text-center" style="min-width:90px; border-bottom:1px solid #1e3a5f;">
                        <div class="flex flex-col items-center gap-1">
                          <div class="flex items-center gap-0.5">
                            <input type="number" step="0.1" min="0" max="100"
                              v-model.number="row.product_mix_monthly[flatIdx(yr, mni)]"
                              class="cell-input w-14 text-center"
                              style="color:#fcd34d; border-color:#78350f;"
                              @focus="$event.target.select()" />
                            <span class="text-amber-400 text-xs font-bold">%</span>
                          </div>
                          <div class="text-xs font-semibold"
                            :style="Math.abs(colMixTotal(yr, mni) - 100) < 0.1 ? 'color:#34d399;' : 'color:#f87171;'">
                            Σ {{ colMixTotal(yr, mni).toFixed(0) }}%
                          </div>
                          <button class="text-amber-400 hover:text-amber-200 text-xs leading-none"
                            @click="repeatMixRate(ri, yr, mni)" title="Repeat to end of year">•••</button>
                        </div>
                      </td>
                    </template>
                    <td class="px-2 py-2 text-right">
                      <button @click="removeRow(ri)"
                        class="text-xs px-2 py-1 rounded-md"
                        style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:#f87171;">
                        ✕
                      </button>
                    </td>
                  </tr>

                  <!-- ── Row C: Flat Rate % monthly inputs ── -->
                  <tr :style="ri % 2 === 0 ? 'background:#0c1828;' : 'background:#0e1c2e;'">
                    <td colspan="100%" class="px-2 py-1.5" style="background:#0a1a2e; border-bottom:1px solid #1e3a5f; border-top:1px solid #1e3a5f;">
                      <span class="text-xs font-semibold" style="color:#67e8f9;">▸ Flat Rate % (annual, hover ℹ for decreasing equivalent)</span>
                    </td>
                  </tr>
                  <tr :style="ri % 2 === 0 ? 'background:#0c1828;' : 'background:#0e1c2e;'">
                    <td colspan="6"></td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`flat-${yr}-${mni}`"
                        class="px-1 py-2 text-center">
                        <div class="flex flex-col items-center gap-1">
                          <div class="flex items-center gap-0.5 relative">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="row.flat_rate_monthly[flatIdx(yr, mni)]"
                              class="cell-input w-14 text-center"
                              style="color:#67e8f9; border-color:#164e63;"
                              @focus="$event.target.select()" />
                            <span class="text-cyan-400 text-xs font-bold">%</span>
                            <!-- ℹ decreasing rate button -->
                            <div class="relative inline-block">
                              <button
                                class="w-4 h-4 rounded-full flex items-center justify-center text-xs ml-0.5"
                                style="background:#1e3a5f; color:#60a5fa; border:1px solid #3b82f6;"
                                @mouseenter="showDecRate(row, ri, yr, mni, $event)"
                                @mouseleave="decRateTooltip = null">
                                ℹ
                              </button>
                              <!-- Tooltip — absolute position relative to parent -->
                              <div v-if="decRateTooltip && decRateTooltip.ri === ri && decRateTooltip.yr === yr && decRateTooltip.mni === mni"
                                class="text-xs rounded px-2 py-1 whitespace-nowrap"
                                style="position:absolute; z-index:9999; bottom:calc(100% + 4px); left:50%; transform:translateX(-50%); background:#0c1525; border:1px solid #3b82f6; color:#60a5fa; pointer-events:none;">
                                ≈ {{ decRateTooltip.dec }}% p.a. decreasing
                              </div>
                            </div>
                          </div>
                          <button class="text-cyan-400 hover:text-cyan-200 text-xs leading-none"
                            @click="repeatFlatRate(ri, yr, mni)" title="Repeat to end of year">•••</button>
                        </div>
                      </td>
                    </template>
                    <td></td>
                  </tr>

                  <!-- Setup Fees sub-rows (expanded per product) -->
                  <tr v-if="row.showSetupFees" :style="ri % 2 === 0 ? 'background:#0c1828;' : 'background:#0e1c2e;'">
                    <td colspan="6" class="px-3 py-2 text-amber-300 text-xs font-semibold sticky left-0">
                      Setup Fee Rate % ({{ row.product_name || 'Product ' + (ri+1) }})
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`sfr-${yr}-${mni}`" class="px-1 py-1 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0"
                              v-model.number="row.setup_fee_rate_monthly[flatIdx(yr, mni)]"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <span class="text-amber-400 text-xs">%</span>
                          </div>
                          <button class="text-amber-400 text-xs leading-none"
                            @click="repeatSetupFeeRate(ri, yr, mni)">•••</button>
                        </div>
                      </td>
                    </template>
                    <td></td>
                  </tr>

                  <tr v-if="row.showSetupFees" :style="ri % 2 === 0 ? 'background:#0c1828;' : 'background:#0e1c2e;'">
                    <td colspan="6" class="px-3 py-2 text-amber-300 text-xs font-semibold sticky left-0">
                      Setup Fee Duration (Months)
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`sfd-${yr}-${mni}`" class="px-1 py-1 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="flex items-center gap-0.5">
                            <input type="number" min="1" max="60"
                              v-model.number="row.setup_fee_duration_monthly[flatIdx(yr, mni)]"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <span class="text-white text-xs">m</span>
                          </div>
                          <button class="text-amber-400 text-xs leading-none"
                            @click="repeatSetupFeeDur(ri, yr, mni)">•••</button>
                        </div>
                      </td>
                    </template>
                    <td></td>
                  </tr>

                  <!-- Toggle setup fees row -->
                  <tr :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                    <td colspan="100%" class="px-3 py-1">
                      <button @click="row.showSetupFees = !row.showSetupFees"
                        class="text-xs text-amber-400 hover:text-amber-200">
                        {{ row.showSetupFees ? '▲ Hide Setup Fees' : '▼ Setup Fees & Duration' }}
                      </button>
                    </td>
                  </tr>
                </template>

                <tr v-if="rows.length === 0">
                  <td colspan="100%" class="px-4 py-8 text-center text-white">
                    No products added. Click "Add Product Row" to start.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — EXISTING BRANCH MANPOWER HIRING
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Section 2 — Existing Branch Manpower Hiring
              </p>
              <p class="text-xs text-white mt-0.5">
                Staff titles from Settings → Manpower. Enter initial head count and monthly hirings.
              </p>
            </div>
            <button @click="sections.manpower = !sections.manpower"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.manpower ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.manpower" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1400px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:80px;">Initial<br>Count</th>
                  <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:110px;">Net Salary<br><span class="text-white font-normal text-xs">(EGP/mo)</span></th>
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position Title</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn, mni } in monthsOf(yr)" :key="`mph-${yr}-${mni}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                      {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}<br>
                      <span class="text-white font-normal text-xs">Hiring #</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(pos, pi) in manpowerPositions" :key="pi"
                  :style="pi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="0" v-model.number="pos.initial_count"
                      class="cell-input w-16 text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="0" v-model.number="pos.net_salary"
                      class="cell-input w-24 text-center" @focus="$event.target.select()"
                      placeholder="0" />
                  </td>
                  <td class="px-3 py-2">
                    <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                      style="background:#1e3a5f; color:#93c5fd;">{{ pos.title }}</span>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`mpc-${pi}-${yr}-${mni}`"
                      class="px-1 py-1 text-center">
                      <div class="flex flex-col items-center gap-0.5">
                        <input type="number" min="0"
                          v-model.number="pos.hiring[flatIdx(yr, mni)]" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                          class="cell-input w-12 text-center" @focus="$event.target.select()" />
                        <button class="text-blue-400 text-xs leading-none"
                          v-if="!beforeOperation(yr, mni)" @click="repeatHiring(pos, yr, mni)">•••</button>
                      </div>
                    </td>
                  </template>
                </tr>
                <tr v-if="manpowerPositions.length === 0">
                  <td colspan="100%" class="px-4 py-6 text-center text-white text-xs">
                    No branch staff titles configured. Go to Settings → Manpower → Branch Staff Titles.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — LOAN OFFICERS TABLES (3 sub-tables as per image)
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Section 3 — Loan Officers & Cases Projection
              </p>
              <p class="text-xs text-white mt-0.5">
                Loan cases drive monthly disbursements: Officer Count × Cases/Officer × Product Mix → Disbursements per product.
              </p>
            </div>
            <button @click="sections.loanOfficers = !sections.loanOfficers"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.loanOfficers ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.loanOfficers" class="p-6 space-y-8">

            <!-- Sub-table A: Existing Loan Officers Hiring -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400 mb-3">
                Existing Loan Officers Hiring
              </p>
              <div class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:1400px;">
                  <thead>
                    <tr style="background:#0c1525;">
                      <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:80px;">Initial<br>Count</th>
                      <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:110px;">Net Salary<br><span class="text-white font-normal text-xs">(EGP/mo)</span></th>
                      <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position</th>
                      <template v-for="yr in studyYears" :key="yr">
                        <th v-for="{ mn, mni } in monthsOf(yr)" :key="`loh-${yr}-${mni}`"
                          class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                          {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}<br>
                          <span class="text-white font-normal text-xs">Hiring #</span>
                        </th>
                      </template>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi"
                      :style="pi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                      <td class="px-2 py-2 text-center">
                        <input type="number" min="0" v-model.number="pos.initial_count"
                          class="cell-input w-16 text-center" @focus="$event.target.select()" />
                      </td>
                      <td class="px-2 py-2 text-center">
                        <input type="number" min="0" v-model.number="pos.net_salary"
                          class="cell-input w-24 text-center" @focus="$event.target.select()"
                          placeholder="0" />
                      </td>
                      <td class="px-3 py-2">
                        <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                          style="background:#14532d; color:#86efac;">{{ pos.title }}</span>
                      </td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`loc-${pi}-${yr}-${mni}`"
                          class="px-1 py-1 text-center">
                          <div class="flex flex-col items-center gap-0.5">
                            <input type="number" min="0"
                              v-model.number="pos.hiring[flatIdx(yr, mni)]" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <button class="text-emerald-400 text-xs leading-none"
                              v-if="!beforeOperation(yr, mni)" @click="repeatLOHiring(pos, yr, mni)">•••</button>
                          </div>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Sub-table B: Existing Loan Officers Cases Projection -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400 mb-3">
                Existing Loan Officers Cases Projection (Cases Per Officer Per Month)
              </p>
              <div class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:1400px;">
                  <thead>
                    <tr style="background:#0c1525;">
                      <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position</th>
                      <template v-for="yr in studyYears" :key="yr">
                        <th v-for="{ mn, mni } in monthsOf(yr)" :key="`ecch-${yr}-${mni}`"
                          class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                          {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}<br>
                          <span class="text-white font-normal text-xs">Cases #</span>
                        </th>
                      </template>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi"
                      :style="pi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                      <td class="px-3 py-2">
                        <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                          style="background:#14532d; color:#86efac;">{{ pos.title }}</span>
                      </td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ecc-${pi}-${yr}-${mni}`"
                          class="px-1 py-1 text-center">
                          <div class="flex flex-col items-center gap-0.5">
                            <input type="number" min="0"
                              v-model.number="pos.cases[flatIdx(yr, mni)]" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <button class="text-emerald-400 text-xs leading-none"
                              v-if="!beforeOperation(yr, mni)" @click="repeatLOCases(pos, yr, mni)">•••</button>
                          </div>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>
              <!-- Computed total cases per month -->
              <div class="mt-3 p-3 rounded-lg text-xs" style="background:#0c1525; border:1px solid #1e4060;">
                <p class="text-white mb-1">Total Cases Per Month (all officers combined) — drives disbursements calculation:</p>
                <p class="text-blue-300 font-normal">Total Loans = Σ(Officer Count × Cases/Officer) → Split by Mix % per product → × Avg Loan Amount = Monthly Disbursements</p>
              </div>
            </div>

            <!-- Sub-table C: Computed Total Officer Count (read-only display) -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400 mb-3">
                Cumulative Officer Count Per Month (Initial + Cumulative Hiring)
              </p>
              <div class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:1400px;">
                  <thead>
                    <tr style="background:#0c1525;">
                      <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position</th>
                      <template v-for="yr in studyYears" :key="yr">
                        <th v-for="{ mn, mni } in monthsOf(yr)" :key="`coh-${yr}-${mni}`"
                          class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                          {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}
                        </th>
                      </template>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi"
                      :style="pi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                      <td class="px-3 py-2">
                        <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                          style="background:#0f3a2a; color:#34d399;">{{ pos.title }}</span>
                      </td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`coc-${pi}-${yr}-${mni}`"
                          class="px-1 py-1 text-center">
                          <span class="text-emerald-300 font-normal  text-xs">
                            {{ cumulativeOfficerCount(pos, yr, mni) }}
                          </span>
                        </td>
                      </template>
                    </tr>
                    <!-- Total cases row -->
                    <tr style="background:#0a1520;">
                      <td class="px-3 py-2 text-cyan-400 font-semibold">Total Loans/Month</td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`tl-${yr}-${mni}`"
                          class="px-1 py-1 text-center">
                          <span class="text-cyan-300 font-normal text-xs">
                            {{ totalLoansPerMonth(yr, mni) }}
                          </span>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — ADMIN FEE & ECL RATES (Global)
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Section 4 — Administration Fee Rate &amp; ECL Rate
              </p>
              <p class="text-xs text-white mt-0.5">Global rates applied to the entire Microfinance book.</p>
            </div>
            <button @click="sections.adminFee = !sections.adminFee"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.adminFee ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.adminFee" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1200px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold sticky left-0 z-10"
                    style="background:#0c1525; min-width:240px;">Rate Type</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`gh-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:85px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(grRow, gri) in globalRateRows" :key="grRow.key"
                  :style="gri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                  <td class="px-3 py-2 sticky left-0 z-10 font-medium text-white"
                    :style="gri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                    {{ grRow.label }}
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`gc-${yr}-${mni}`" class="px-1 py-1 text-center">
                      <div class="flex flex-col items-center gap-0.5">
                        <div class="flex items-center gap-0.5">
                          <input type="number" step="0.01" min="0"
                            v-model.number="globalRates[grRow.key][flatIdx(yr, mni)]"
                            class="cell-input w-14 text-center" @focus="$event.target.select()" />
                          <span class="text-white text-xs">%</span>
                        </div>
                        <button class="text-blue-400 text-xs leading-none"
                          @click="fillGlobalFrom(grRow.key, flatIdx(yr, mni))">•••</button>
                      </div>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — EXISTING BRANCHES EXPENSES
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Section 5 — Existing Branch Expenses
              </p>
              <p class="text-xs text-white mt-0.5">Recurring expenses for existing branches. Salaries are handled in the manpower section.</p>
            </div>
            <div class="flex items-center gap-2">
              <button @click="addExpense"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;">
                + Add Expense
              </button>
              <button @click="sections.expenses = !sections.expenses"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
                {{ sections.expenses ? 'Hide' : 'Show' }}
              </button>
            </div>
          </div>

          <div v-show="sections.expenses" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="px-2 py-2 text-cyan-300 w-8">✕</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:160px;">Expense Category</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:160px;">Expense Name</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:110px;">Start Date</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:110px;">End Date</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:110px;">Monthly Amount</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:130px;">Payment Terms</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">VAT %</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Withhold %</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(exp, ei) in branchExpenses" :key="ei"
                  :style="ei % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                  <td class="px-2 py-2 text-center">
                    <button @click="removeExpense(ei)"
                      class="text-xs px-1.5 py-0.5 rounded"
                      style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:#f87171;">✕</button>
                  </td>
                  <td class="px-2 py-2">
                    <select v-model="exp.expense_category_id"
                      @change="onExpenseCategoryChange(exp)"
                      class="cell-select w-full">
                      <option :value="null" disabled>— Select Category —</option>
                      <option v-for="cat in branchExpenseCategories" :key="cat.id" :value="cat.id"
                        style="background:#0C1829; color:#e2e8f0;">
                        {{ cat.name }}
                      </option>
                    </select>
                  </td>
                  <td class="px-2 py-2">
                    <select v-model="exp.expense_item_id"
                      @change="onExpenseItemChange(exp)"
                      class="cell-select w-full"
                      :disabled="!exp.expense_category_id">
                      <option :value="null" disabled>— Select Expense —</option>
                      <option v-for="item in expenseItemsForCategory(exp.expense_category_id)"
                        :key="item.id" :value="item.id"
                        style="background:#0C1829; color:#e2e8f0;">
                        {{ item.name }}
                      </option>
                    </select>
                  </td>
                  <td class="px-2 py-2">
                    <input type="month" v-model="exp.start_date" class="cell-input w-full text-center" />
                  </td>
                  <td class="px-2 py-2">
                    <input type="month" v-model="exp.end_date" class="cell-input w-full text-center" />
                  </td>
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="0" v-model.number="exp.monthly_amount"
                      class="cell-input w-full text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-2 py-2 text-center">
                    <button @click="openPolicyModal(exp)"
                      class="text-xs font-semibold px-3 py-1.5 rounded-lg w-full"
                      style="background:#0C1829; border:1px solid #6366f1; color:#a5b4fc;">
                      {{ policyLabel(exp) }}
                    </button>
                  </td>
                  <td class="px-2 py-2 text-center">
                    <div class="flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" v-model.number="exp.vat_rate"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                  <td class="px-2 py-2 text-center">
                    <div class="flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" v-model.number="exp.withhold_rate"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                </tr>
                <tr v-if="branchExpenses.length === 0">
                  <td colspan="9" class="px-4 py-6 text-center text-white">No expenses added yet.</td>
                </tr>
                <tr v-if="branchExpenseCategories.length === 0">
                  <td colspan="9" class="px-4 py-4 text-center">
                    <span class="text-xs px-3 py-1.5 rounded-lg" style="background:rgba(251,191,36,0.1); border:1px solid rgba(251,191,36,0.3); color:#fbbf24;">
                      ⚠️ No branch expense items found in Company Settings → Costs & Expenses. Tag items as "Branch Expense" to populate this selector.
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 6 — RESULTS TABLE
        ═══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Microfinance Revenue Projection By Category
              </p>
              <p class="text-xs text-white mt-0.5">Aggregated monthly output from calculation engine.</p>
            </div>
            <button @click="sections.results = !sections.results"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.results ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.results" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-52">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rh-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[68px]">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="text-center px-3 py-2 text-cyan-300 font-semibold min-w-[90px]">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi"
                  :style="mi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                  <td class="px-3 py-2 font-medium"
                    :style="metric.color ? `color:${metric.color};` : 'color:#e2e8f0;'">
                    {{ metric.label }}
                  </td>
                  <td v-for="(result, ri2) in results" :key="ri2" class="px-1 py-1 text-center">
                    <span class="text-white text-xs font-normal">{{ fmtNum(result[metric.key]) }}</span>
                  </td>
                  <td class="px-3 py-1 text-center">
                    <span class="text-cyan-400 text-xs font-normal ">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Bottom navigation -->
        <div class="flex items-center justify-between pt-2 pb-8">
          <Link
            v-if="branch"
            :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/branches`"
            class="text-sm text-cyan-400 hover:text-white">
            ← Back to Branch Status
          </Link>
          <div v-else></div>
          <div class="flex items-center gap-3">
            <Link
              :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
              class="flex items-center gap-1.5 text-sm font-semibold px-5 py-2.5 rounded-lg"
              style="background:#14532d; border:1px solid #10b981; color:#34d399;">
              Next: New Branches →
            </Link>
          </div>
        </div>

      </div><!-- /body -->
    </div>

    <!-- ── PAYMENT POLICY MODAL ──────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="policyModalRow && policyDraft"
        class="fixed inset-0 z-[10000] flex items-center justify-center"
        style="background:rgba(0,0,0,0.7);"
        @click.self="closePolicyModal">

        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden"
          style="background:#0f172a; border:1px solid #334155; max-height:90vh; display:flex; flex-direction:column;">

          <!-- Header -->
          <div class="flex items-center justify-between px-6 py-4"
            style="background:#0c1525; border-bottom:1px solid #0C1829;">
            <div>
              <p class="text-base font-bold text-white">Payment Policy</p>
              <p class="text-xs mt-0.5" style="color:#64748b;">Expense</p>
            </div>
            <button @click="closePolicyModal" class="p-1.5 rounded-lg transition-colors"
              style="color:#64748b;" onmouseenter="this.style.color='#fff'" onmouseleave="this.style.color='#64748b'">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="p-4 space-y-4" style="overflow-y:auto; flex:1;">

            <!-- Presets -->
            <div>
              <p class="text-xs font-bold uppercase tracking-widest mb-2" style="color:#3b82f6;">Select Preset</p>
              <div class="flex flex-wrap gap-2">
                <button v-for="p in ['cash','quarterly','semi_annual','annual','custom']" :key="p"
                  type="button"
                  @click="policyDraft.preset = p"
                  class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-all"
                  :style="policyDraft.preset === p
                    ? 'background:#7c3aed; color:#fff; border:1px solid #7c3aed;'
                    : 'background:#0C1829; color:#94a3b8; border:1px solid #334155;'">
                  {{ p === 'cash' ? 'Cash' : p === 'quarterly' ? 'Quarterly' : p === 'semi_annual' ? 'Semi-Annual' : p === 'annual' ? 'Annual' : 'Custom' }}
                </button>
              </div>
            </div>

            <!-- Custom tranches -->
            <div v-if="policyDraft.preset === 'custom'">
              <p class="text-xs font-bold uppercase tracking-widest mb-1" style="color:#3b82f6;">Custom Payment Tranches</p>
              <p class="text-xs mb-2" style="color:#64748b;">3 tranches must sum to 100%. Days = days after invoice date.</p>
              <div class="space-y-2">
                <div v-for="(t, ti) in policyDraft.tranches" :key="ti"
                  class="rounded-lg p-3" style="background:#0b1520; border:1px solid #0C1829;">
                  <p class="text-xs font-semibold mb-2" style="color:#94a3b8;">Tranche {{ ti + 1 }}</p>
                  <div class="grid grid-cols-2 gap-2">
                    <div>
                      <label class="block text-xs mb-1" style="color:#64748b;">Percentage %</label>
                      <div class="flex items-center gap-1">
                        <input type="number" min="0" max="100" step="1"
                          v-model.number="t.pct"
                          class="cell-input w-full text-center"/>
                        <span class="text-xs" style="color:#64748b;">%</span>
                      </div>
                    </div>
                    <div>
                      <label class="block text-xs mb-1" style="color:#64748b;">Due in (days)</label>
                      <input type="number" min="0" step="1"
                        v-model.number="t.days"
                        class="cell-input w-full text-center"/>
                    </div>
                  </div>
                </div>
              </div>
              <!-- Validation -->
              <div class="mt-2 flex items-center gap-2 text-xs font-medium"
                :style="tranchesValid ? 'color:#22c55e;' : 'color:#f97316;'">
                <span class="inline-block w-2 h-2 rounded-full flex-shrink-0"
                  :style="tranchesValid ? 'background:#22c55e;' : 'background:#f97316;'"></span>
                Tranches sum to {{ trancheSum }}%
                <span v-if="tranchesValid"> ✓</span>
                <span v-else> (must equal 100%)</span>
              </div>
            </div>

          </div>

          <!-- Footer -->
          <div class="flex items-center justify-end gap-3 px-4 py-3" style="border-top:1px solid #0C1829;">
            <button @click="closePolicyModal"
              class="px-4 py-2 text-sm transition-colors" style="color:#64748b;"
              onmouseenter="this.style.color='#fff'" onmouseleave="this.style.color='#64748b'">
              Cancel
            </button>
            <button @click="applyPolicy"
              :disabled="policyDraft.preset === 'custom' && !tranchesValid"
              class="px-5 py-2 text-sm font-bold rounded-lg disabled:opacity-40 transition-colors"
              style="background:#7c3aed; color:#fff; border:none;"
              onmouseenter="this.style.background='#6d28d9'" onmouseleave="this.style.background='#7c3aed'">
              Apply Policy
            </button>
          </div>
        </div>
      </div>
    </Teleport>

      <!-- ══ LOAN REPORT SLIDE PANEL ═══════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 z-50 flex justify-end"
          style="background:rgba(0,0,0,0.65);">
          <div class="absolute inset-0" @click="reportOpen = false"></div>
          <div class="relative h-full flex flex-col"
            style="width:min(98vw,1280px); background:#0b1120; border-left:2px solid #1e3a5a; z-index:1;">

            <!-- Panel header -->
            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:#111827; border-bottom:1px solid #1e3a5a;">
              <div>
                <p class="text-xs text-emerald-400 font-semibold uppercase tracking-widest">Microfinance Loan Report — Existing Branches</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursement Cohorts — Client &amp; Funding Schedule</p>
                <p class="text-xs text-white mt-0.5">{{ reportLoans.length }} cohort(s) · Click a row to expand its full schedule</p>
              </div>
              <div class="flex items-center gap-3">
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/report/export`"
                  target="_blank"
                  class="flex items-center gap-2 text-xs font-semibold px-4 py-2 rounded-lg"
                  style="background:#14532d; border:1px solid #16a34a; color:#4ade80;">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                  </svg>
                  Export to Excel
                </a>
                <button @click="reportOpen = false"
                  class="flex items-center justify-center w-9 h-9 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Legend -->
            <div class="flex items-center gap-6 px-6 py-2 flex-shrink-0"
              style="background:#0d1520; border-bottom:1px solid #1e3a5a;">
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:#1E3A5F;"></div>
                <span class="text-xs text-white">Client Loan (Company → Borrower)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:#0f3a2a;"></div>
                <span class="text-xs text-white">ODA / Bank MTL (Funder → Company)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-amber-400"></div>
                <span class="text-xs text-white">Grace period</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-emerald-400"></div>
                <span class="text-xs text-white">Disbursement row</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full" style="background:#c4b5fd;"></div>
                <span class="text-xs text-white">Early payment bundle</span>
              </div>
            </div>

            <!-- Summary table -->
            <div class="flex-1 overflow-y-auto overflow-x-auto">
              <table class="w-full text-xs" style="min-width:960px; border-collapse:collapse;">
                <thead class="sticky top-0 z-10">
                  <tr style="background:#0c1a2e;">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Product</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Disb. Month</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Tenor</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Grace</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap"># Loans</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap" style="color:#94a3b8; background:#0c1525;">Total Disbursed</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#fcd34d; background:#1a1200;">Flat Rate %</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#fcd34d; background:#1a1200;">Dec. Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#fcd34d; background:#1a1200;">Client Interest</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#6ee7b7; background:#0d1e16;">Funded By</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#6ee7b7; background:#0d1e16;">Debt %</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap" style="color:#6ee7b7; background:#0d1e16;">Funding Principal</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#6ee7b7; background:#0d1e16;">Funding Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap" style="color:#6ee7b7; background:#0d1e16;">Funding Interest</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">

                    <!-- Summary row (clickable) -->
                    <tr @click="toggleReportRow(li)" class="cursor-pointer"
                      :style="expandedReportRows.has(li)
                        ? 'background:#0f2240; border-left:3px solid #3b82f6;'
                        : (li % 2 === 0 ? 'background:#0f1a2e;' : 'background:#0b1520;')"
                      style="border-bottom:1px solid #1e3a5a;">
                      <td class="px-3 py-2 text-center text-white">
                        <svg class="w-3.5 h-3.5 inline transition-transform duration-200"
                          :style="expandedReportRows.has(li) ? 'transform:rotate(90deg)' : ''"
                          fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                      </td>
                      <td class="px-3 py-2 font-medium text-white whitespace-nowrap">{{ loan.product_name }}</td>
                      <td class="px-2 py-2 text-center text-slate-300 whitespace-nowrap">{{ loan.disb_month_label }}</td>
                      <td class="px-2 py-2 text-center text-white">
                        {{ loan.tenor_months }}m
                        <span v-if="loan.early_count > 0"
                          class="ml-1 text-xs px-1 py-0.5 rounded font-bold"
                          style="background:#3b1f6e; color:#c4b5fd; font-size:0.65rem; letter-spacing:0.02em;">
                          E{{ loan.early_count }}
                        </span>
                      </td>
                      <td class="px-2 py-2 text-center text-white">{{ loan.grace_months > 0 ? loan.grace_months + 'm' : '—' }}</td>
                      <td class="px-2 py-2 text-center font-normal text-cyan-300">{{ loan.num_loans }}</td>
                      <td class="px-3 py-2 text-right font-normal text-slate-300 whitespace-nowrap" style="background:rgba(15,25,40,0.5);">
                        {{ fmtNum(loan.client_principal) }}
                      </td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap" style="background:rgba(26,18,0,0.5); color:#fcd34d;">
                        {{ loan.flat_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap" style="background:rgba(26,18,0,0.5); color:#fde68a;">
                        {{ loan.client_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="px-2 py-2 text-right font-normal whitespace-nowrap" style="background:rgba(26,18,0,0.5); color:#fde68a;">
                        {{ fmtNum(loan.client_summary?.total_interest) }}
                      </td>
                      <td class="px-2 py-2 text-center whitespace-nowrap" style="background:rgba(26,48,32,0.4);">
                        <span class="text-xs px-1.5 py-0.5 rounded font-semibold"
                          :style="loan.funded_by === 'by_odas'
                            ? 'background:#3a2a05; color:#fbbf24;'
                            : 'background:#0d2010; color:#6ee7b7;'">
                          {{ loan.funded_by === 'by_odas' ? 'ODA' : 'Bank MTL' }}
                        </span>
                      </td>
                      <td class="px-2 py-2 text-center font-normal text-emerald-300 whitespace-nowrap" style="background:rgba(26,48,32,0.4);">
                        {{ loan.debt_pct?.toFixed(0) }}%
                      </td>
                      <td class="px-3 py-2 text-right font-normal text-emerald-200 whitespace-nowrap" style="background:rgba(26,48,32,0.4);">
                        {{ fmtNum(loan.funding_principal) }}
                      </td>
                      <td class="px-2 py-2 text-center font-normal text-emerald-300 whitespace-nowrap" style="background:rgba(26,48,32,0.4);">
                        {{ loan.funding_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="px-2 py-2 text-right font-normal text-emerald-200 whitespace-nowrap" style="background:rgba(26,48,32,0.4);">
                        {{ fmtNum(loan.funding_summary?.total_interest) }}
                      </td>
                    </tr>

                    <!-- Expanded: side-by-side schedules -->
                    <tr v-if="expandedReportRows.has(li)"
                      style="background:#070e1a; border-bottom:2px solid #1e3a5a;">
                      <td colspan="15" class="p-0">
                        <div class="overflow-x-auto">
                          <table class="w-full text-xs" style="min-width:1100px; border-collapse:collapse;">
                            <thead>
                              <tr>
                                <td colspan="7" class="px-3 py-1.5 font-semibold text-blue-300 text-xs uppercase tracking-wider"
                                  style="background:#0d1e38; border-bottom:1px solid #1e3a5a;">
                                  🏢 CLIENT LOAN — {{ fmtNum(loan.client_principal) }} EGP @ {{ loan.flat_rate_pct?.toFixed(2) }}% flat ({{ loan.client_rate_pct?.toFixed(2) }}% decreasing)
                                  <span v-if="loan.early_count > 0"
                                    style="margin-left:10px; color:#c4b5fd; font-size:0.65rem; font-weight:700; background:#3b1f6e; padding:2px 6px; border-radius:4px; text-transform:none; letter-spacing:0;">
                                    ⚡ Early payment: first {{ loan.early_count }} installment{{ loan.early_count > 1 ? 's' : '' }} bundled at disbursement
                                  </span>
                                </td>
                                <td class="px-2 py-1.5" style="background:#050a12; width:24px;"></td>
                                <td colspan="6" class="px-3 py-1.5 font-semibold text-emerald-300 text-xs uppercase tracking-wider"
                                  style="background:#0d1e16; border-bottom:1px solid #1e3a5a;">
                                  {{ loan.funded_by === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN' }} — {{ fmtNum(loan.funding_principal) }} EGP @ {{ loan.funding_rate_pct?.toFixed(2) }}% · {{ loan.debt_pct?.toFixed(0) }}% of disbursement
                                </td>
                              </tr>
                              <tr style="background:#0c1a2e;">
                                <th class="px-2 py-1.5 text-left text-white font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-white font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-blue-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-cyan-300 font-medium">Principal</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Installment</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Closing Bal</th>
                                <th style="background:#050a12; width:24px;"></th>
                                <th class="px-2 py-1.5 text-left text-white font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-white font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-emerald-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-cyan-300 font-medium">Principal</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Installment</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.funding_schedule?.length ?? 0))" :key="si"
                                :style="rptRowStyle(loan, si)">
                                <template v-if="loan.client_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="rptCellStyle(loan.client_schedule[si], 'client')">
                                    <template v-if="loan.client_schedule[si].is_early_bundle">
                                      <span style="color:#c4b5fd; font-weight:700; font-size:0.7rem;">
                                        {{ loan.client_schedule[si].period_label }}
                                      </span>
                                    </template>
                                    <template v-else>
                                      {{ loan.client_schedule[si].period ?? 'D' }}
                                    </template>
                                  </td>
                                  <td class="px-2 py-1 text-center font-normal text-white" style="background:rgba(13,30,56,0.4);">
                                    {{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal " style="color:#93c5fd; background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:#67e8f9; background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].principal) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].installment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal" style="background:rgba(13,30,56,0.4);"
                                    :style="(loan.client_schedule[si].closing_balance ?? 0) < 1 ? 'color:#4ade80;' : 'color:#94a3b8;'">
                                    {{ fmtNum(loan.client_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="7" style="background:rgba(13,30,56,0.2);"></td>
                                </template>
                                <td style="background:#050a12;"></td>
                                <template v-if="loan.funding_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="rptCellStyle(loan.funding_schedule[si], 'funding')">
                                    {{ loan.funding_schedule[si].period ?? 'D' }}
                                  </td>
                                  <td class="px-2 py-1 text-center font-normal text-white" style="background:rgba(13,30,22,0.4);">
                                    {{ (loan.funding_schedule[si].date ?? loan.funding_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:rgba(13,30,22,0.4);">
                                    {{ fmtNum(loan.funding_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal " style="color:#6ee7b7; background:rgba(13,30,22,0.4);">
                                    {{ fmtNum(loan.funding_schedule[si].interest ?? loan.funding_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:#67e8f9; background:rgba(13,30,22,0.4);">
                                    {{ fmtNum(loan.funding_schedule[si].principal) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:rgba(13,30,22,0.4);">
                                    {{ fmtNum(loan.funding_schedule[si].installment) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="6" style="background:rgba(13,30,22,0.2);"></td>
                                </template>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>

                  </template>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </transition>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import StudyNav from '@/Components/Study/StudyNav.vue'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:           Object,
  study:             Object,
  branch:            Object,
  revenueStreams:    Array,
  sectionStatuses:   Object,
  planningMode:      String,
  scopeType:         { type: String, default: 'all_branches' },
  scopeId:           { type: Number, default: null },
  existingBranchCount: { type: Number, default: 0 },
  mfProducts:        Array,
  branchStaffTitles: Array,   // from settings: all branch staff titles
  loanOfficerTitles: Array,   // from settings: loan officer titles only
  savedRows:         Array,
  savedManpower:     Array,   // existing branch manpower
  savedLoanOfficers: Array,
  branchExpenses:    Array,
  branchExpenseCategories: { type: Array, default: () => [] },
  savedGlobalRates:  Object,
  savedResults:      Array,
  gaMarginMf:        Array,
  totalMonths:       { type: Number, default: 12 },
})

// ── Flash ─────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(msg, type = 'success') {
  flash.value = { message: msg, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.micro_finance
  if (!s) return 'bg-slate-700 text-white'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation) return 'bg-amber-900 text-amber-300'
  if (s.is_saved) return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-white'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.micro_finance
  if (!s) return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation) return '● Stale – Recalculate'
  if (s.is_saved) return '● Saved'
  return '● Not Started'
})

// ── Calendar constants ────────────────────────────────────────────────────────
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const totalMonthsComp = computed(() => {
  const tm = parseInt(props.totalMonths)
  if (tm && tm > 0) return tm
  return studyTotalMonths(props.study)
})
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before. The page showed ceil(months ÷ 12) blocks of 12,
// past the end of the study.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}

// Round 2 (as Vero, whose microfinance page shows the operation months only): nobody is hired and nothing is lent
// before the operation start, so those months are locked here, sent as 0, and refused by the server
// (App\Support\OperationStart). The staff at the start (initial count) stay.
const operationStart = computed(() => operationStartIndex(props.study))
function beforeOperation(yr, mni) { return flatIdx(yr, mni) < operationStart.value }
function withoutMonthsBeforeOperation(list) { return (list ?? []).map((v, k) => (k < operationStart.value ? 0 : v)) }
function flatIdx(yr, mni) {
  return studyMonthIndex(props.study, yr, mni)
}
// the months of calendar year `yr` inside the study, [{ mn, mni, index }]
function monthsOf(yr) { return studyMonthsOfYear(props.study, yr) }

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({
  manpower: true,
  loanOfficers: true,
  adminFee: true,
  expenses: true,
  results: true,
})

// ── Existing branch count ─────────────────────────────────────────────────────
const existingBranchesCount = ref(props.existingBranchCount ?? 0)

// ── Product rows ──────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  return {
    _id: _uid++,
    product_name: '',
    tenor_months: 12,
    grace_months: 0,
    early_payment_installments_count: 0,
    funded_by: 'by_odas',
    flat_rate_monthly: Array.from({ length: totalMonthsComp.value }, () => 30),
    product_mix_monthly: Array.from({ length: totalMonthsComp.value }, () => 0),
    avg_amount_monthly: Array.from({ length: totalMonthsComp.value }, () => 0),
    setup_fee_rate_monthly: Array.from({ length: totalMonthsComp.value }, () => 1),
    setup_fee_duration_monthly: Array.from({ length: totalMonthsComp.value }, () => 12),
    showSetupFees: false,
  }
}

function restoreRow(r) {
  return {
    ...r,
    _id: _uid++,
    // Saved values are kept and fitted to the study's length (resources/js/Utils/restoreSeries.js)
    flat_rate_monthly: restoreSeries(r.flat_rate_monthly, totalMonthsComp.value, 30),
    product_mix_monthly: restoreSeries(r.product_mix_monthly, totalMonthsComp.value, 0),
    avg_amount_monthly: restoreSeries(r.avg_amount_monthly, totalMonthsComp.value, 0),
    setup_fee_rate_monthly: restoreSeries(r.setup_fee_rate_monthly, totalMonthsComp.value, 1),
    setup_fee_duration_monthly: restoreSeries(r.setup_fee_duration_monthly, totalMonthsComp.value, 12),
    showSetupFees: false,
  }
}

const rows = ref(props.savedRows?.length ? props.savedRows.map(restoreRow) : [blankRow()])

function addRow() { rows.value.push(blankRow()) }
function removeRow(i) { rows.value.splice(i, 1) }

// Auto-set funded by based on tenor rule: >12 months = MTLs, else ODAs
function autoFundedBy(row) {
  if (row.tenor_months > 12) {
    row.funded_by = 'by_bank'
  } else {
    row.funded_by = 'by_odas'
  }
}

// Column total for mix % validation
function colMixTotal(yr, mni) {
  return rows.value.reduce((s, r) => s + (parseFloat(r.product_mix_monthly[flatIdx(yr, mni)]) || 0), 0)
}

// Flat rate repeat and setup fee helpers
function repeatMixRate(ri, yr, mni) {
  const mixVal = rows.value[ri].product_mix_monthly[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].product_mix_monthly[index] = mixVal
}
function repeatFlatRate(ri, yr, mni) {
  const flatVal = rows.value[ri].flat_rate_monthly[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].flat_rate_monthly[index] = flatVal
}
function repeatSetupFeeRate(ri, yr, mni) {
  const val  = rows.value[ri].setup_fee_rate_monthly[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].setup_fee_rate_monthly[index] = val
}
function repeatSetupFeeDur(ri, yr, mni) {
  const val  = rows.value[ri].setup_fee_duration_monthly[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].setup_fee_duration_monthly[index] = val
}

// Avg amount display helpers
function fmtAvg(row) {
  const v = row.avg_amount_monthly[0] ?? 0
  if (v === 0) return '0'   // show '0' so the user can see the stored value is actually zero
  return v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}
function onAvgFocus(event, row) {
  const v = row.avg_amount_monthly[0] ?? 0
  event.target.value = v === 0 ? '' : String(v)  // clear to blank on focus so the user can just type
  event.target.select()
}
function onAvgBlur(event, row) {
  const cleaned = String(event.target.value).replace(/,/g, '').trim()
  const v = parseFloat(cleaned) || 0
  row.avg_amount_monthly = Array.from({ length: totalMonthsComp.value }, () => v)
  event.target.value = v === 0 ? '0' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })  // show '0' not blank after blur
}

// ── Decreasing rate tooltip ───────────────────────────────────────────────────
const decRateTooltip = ref(null)
const decRateCache = {}

function showDecRate(row, ri, yr, mni, event) {
  const flatPct  = row.flat_rate_monthly[flatIdx(yr, mni)]
  const tenor    = row.tenor_months || 12
  const cacheKey = `${flatPct}-${tenor}`
  const pos  = {}

  if (decRateCache[cacheKey] !== undefined) {
    decRateTooltip.value = { ri, yr, mni, dec: decRateCache[cacheKey], ...pos }
    return
  }

  decRateTooltip.value = { ri, yr, mni, dec: '…', ...pos }
  const params = new URLSearchParams({ flat_rate: flatPct, tenor })
  fetch(`/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/flat-to-decreasing?${params}`, {
    headers: { 'Accept': 'application/json' },
  })
    .then(r => r.json())
    .then(data => {
      if (data.decreasing_annual_pct !== undefined) {
        const dec = parseFloat(data.decreasing_annual_pct).toFixed(2)
        decRateCache[cacheKey] = dec
        decRateTooltip.value = { ri, yr, mni, dec, ...pos }
      } else {
        decRateTooltip.value = { ri, yr, mni, dec: '—', ...pos }
      }
    })
    .catch(() => { decRateTooltip.value = { ri, yr, mni, dec: '—', ...pos } })
}

// ── Manpower positions (from settings: all branch staff) ──────────────────────
const manpowerPositions = reactive(
  (props.branchStaffTitles?.length
    ? props.branchStaffTitles.map(t => {
        const saved = props.savedManpower?.find(s => s.title === t.title) ?? null
        return {
          title:         t.title,
          net_salary:    saved?.net_salary ?? 0,
          initial_count: saved?.initial_count ?? 0,
          hiring: restoreSeries(saved?.hiring, totalMonthsComp.value, 0, { extend: 'default' }),   // fitted to the study's months (round 3)
        }
      })
    : [
        { title: 'Branch Manager',       net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: 'Team Leader',          net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: 'Loan Officer',         net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: 'Senior Loan Officer',  net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
      ]
  )
)

function repeatHiring(pos, yr, mni) {
  const val  = pos.hiring[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) pos.hiring[index] = val
}

// ── Loan officer positions (subset: loan officers only) ───────────────────────
const loanOfficerPositions = reactive(
  (props.loanOfficerTitles?.length
    ? props.loanOfficerTitles.map(t => {
        const saved = props.savedLoanOfficers?.find(s => s.title === t.title) ?? null
        return {
          title:         t.title,
          net_salary:    saved?.net_salary ?? 0,
          initial_count: saved?.initial_count ?? 0,
          // fitted to the study's months (round 3): people hired in a new month are 0, the cases a month keep the last rate
          hiring: restoreSeries(saved?.hiring, totalMonthsComp.value, 0, { extend: 'default' }),
          cases:  restoreSeries(saved?.cases, totalMonthsComp.value, 0),
        }
      })
    : [
        { title: 'Senior Loan Officer', net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0), cases: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: 'Loan Officer',        net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0), cases: Array.from({ length: totalMonthsComp.value }, () => 0) },
      ]
  )
)

function repeatLOHiring(pos, yr, mni) {
  const val  = pos.hiring[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) pos.hiring[index] = val
}
function repeatLOCases(pos, yr, mni) {
  const val  = pos.cases[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) pos.cases[index] = val
}

// Compute cumulative officer count (initial + hiring up to this month)
function cumulativeOfficerCount(pos, yr, mni) {
  const idx = flatIdx(yr, mni)
  let total = pos.initial_count
  for (let i = 0; i <= idx; i++) total += (pos.hiring[i] || 0)
  return total
}

// Total loans per month (sum of officer_count × cases/officer across all LO types)
function totalLoansPerMonth(yr, mni) {
  return loanOfficerPositions.reduce((sum, pos) => {
    return sum + cumulativeOfficerCount(pos, yr, mni) * (pos.cases[flatIdx(yr, mni)] || 0)
  }, 0)
}

// ── Global rates ──────────────────────────────────────────────────────────────
const globalRateRows = [
  { key: 'admin_fee', label: 'Administration Fee Rate (% pa)' },
  { key: 'ecl_rate',  label: 'Expected Credit Loss Rate (% pa)' },
]
const globalRates = reactive({
  // fitted to the study's months: a month it gained takes the last saved rate, and a saved 0 % stays 0 % (round 3)
  admin_fee: restoreSeries(props.savedGlobalRates?.admin_fee, totalMonthsComp.value, 1),
  ecl_rate:  restoreSeries(props.savedGlobalRates?.ecl_rate, totalMonthsComp.value, 1),
})
function fillGlobalFrom(key, fromIdx) {
  const val = globalRates[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonthsComp.value; i++) globalRates[key][i] = val
}

// ── Branch expenses ───────────────────────────────────────────────────────────
function restoreExpenseRow(e) {
  // 1. Restore payment_policy from saved payment_terms JSON string
  let policy = { preset: 'cash', tranches: [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}] }
  if (e.payment_policy && typeof e.payment_policy === 'object') {
    policy = e.payment_policy
  } else if (e.payment_terms && typeof e.payment_terms === 'string') {
    try { policy = JSON.parse(e.payment_terms) } catch (_) {}
  }

  // 2. Reverse-lookup IDs from saved text names (DB only stores text, not IDs)
  let expense_category_id = e.expense_category_id ?? null
  let expense_item_id     = e.expense_item_id ?? null

  if (!expense_category_id && e.expense_category) {
    const cat = props.branchExpenseCategories.find(
      c => c.name === e.expense_category
    )
    if (cat) {
      expense_category_id = cat.id
      if (!expense_item_id && e.expense_name) {
        const item = cat.items.find(i => i.name === e.expense_name)
        if (item) expense_item_id = item.id
      }
    }
  }

  return { ...e, payment_policy: policy, expense_category_id, expense_item_id }
}

const branchExpenses = reactive(
  props.branchExpenses?.length
    ? props.branchExpenses.map(e => restoreExpenseRow(e))
    : []
)

// Helper: get items for a given category_id
function expenseItemsForCategory(categoryId) {
  if (!categoryId) return []
  const cat = props.branchExpenseCategories.find(c => c.id === categoryId || c.id === parseInt(categoryId))
  return cat ? cat.items : []
}

// When category changes on a row, sync text name and clear item selection
function onExpenseCategoryChange(exp) {
  const cat = props.branchExpenseCategories.find(c => c.id === exp.expense_category_id || c.id === parseInt(exp.expense_category_id))
  exp.expense_category = cat ? cat.name : ''
  exp.expense_item_id = null
  exp.expense_name = ''
}

// When item is selected, store name for display/save
function onExpenseItemChange(exp) {
  const items = expenseItemsForCategory(exp.expense_category_id)
  const found = items.find(i => i.id === exp.expense_item_id || i.id === parseInt(exp.expense_item_id))
  exp.expense_name = found ? found.name : ''
}

function addExpense() {
  const firstCat = props.branchExpenseCategories[0] ?? null
  branchExpenses.push({
    expense_category_id: firstCat ? firstCat.id : null,
    expense_category: firstCat ? firstCat.name : '',
    expense_item_id: null,
    expense_name: '',
    start_date: props.study?.study_start_date?.slice(0,7) ?? '',
    end_date: '',
    monthly_amount: 0,
    payment_policy: { preset: 'cash', tranches: [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}] },
    vat_rate: 0,
    withhold_rate: 0,
  })
}
function removeExpense(i) { branchExpenses.splice(i, 1) }

// ── Payment Policy Modal (Branch Expenses) ────────────────────────────────────
const policyModalRow = ref(null)
const policyDraft    = ref(null)

function openPolicyModal(exp) {
  policyModalRow.value = exp
  policyDraft.value = {
    preset:   exp.payment_policy?.preset ?? 'cash',
    tranches: (exp.payment_policy?.tranches ?? [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}])
                .map(t => ({ ...t })),
  }
}
function closePolicyModal() {
  policyModalRow.value = null
  policyDraft.value    = null
}
function applyPolicy() {
  if (!policyModalRow.value || !policyDraft.value) return
  policyModalRow.value.payment_policy = {
    preset:   policyDraft.value.preset,
    tranches: policyDraft.value.tranches.map(t => ({ pct: Number(t.pct), days: Number(t.days) })),
  }
  closePolicyModal()
}
const trancheSum     = computed(() => {
  if (!policyDraft.value) return 0
  return policyDraft.value.tranches.reduce((s, t) => s + (Number(t.pct) || 0), 0)
})
const tranchesValid  = computed(() => Math.abs(trancheSum.value - 100) < 0.01)
function policyLabel(exp) {
  const map = { cash: 'Cash', quarterly: 'Quarterly', semi_annual: 'Semi-Annual', annual: 'Annual', custom: 'Custom' }
  return map[exp.payment_policy?.preset ?? 'cash'] ?? 'Cash'
}


const results = ref(props.savedResults ?? [])
const resultMetrics = [
  { key: 'new_disbursements',     label: 'New Disbursements' },
  { key: 'outstanding_portfolio', label: 'Outstanding Portfolio' },
  { key: 'interest_income',       label: 'Interest Income' },
  { key: 'setup_fee_income',      label: 'Setup Fee Income' },
  { key: 'admin_fee_income',      label: 'Admin Fee Income' },
  { key: 'ecl_provision',         label: 'ECL Provision', color: '#f59e0b' },
  { key: 'bank_funding_cost',     label: 'Bank Funding Cost', color: '#f87171' },
  { key: 'oda_funding_cost',      label: 'ODA Funding Cost',  color: '#f59e0b' },
  // { key: 'equity_funding_cost',   label: 'Equity Funding Cost', color: '#f87171' },
  { key: 'principal_collected',   label: 'Principal Collected' },
  { key: 'active_contracts',      label: 'Active Contracts' },
  { key: 'new_contracts',         label: 'New Contracts' },
]

function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Build payload ─────────────────────────────────────────────────────────────
function buildPayload() {
  return {
    scope_type: props.scopeType ?? 'all_branches',
    existing_branches_count: existingBranchesCount.value,
    admin_fee_monthly: [...globalRates.admin_fee],
    ecl_rate_monthly:  [...globalRates.ecl_rate],
    rows: rows.value.map(r => ({
      product_name:                     r.product_name,
      tenor_months:                     r.tenor_months,
      grace_months:                     0,   // a microfinance loan has no grace period (phase 4)
      early_payment_installments_count: r.early_payment_installments_count,
      funded_by:                        r.funded_by,
      flat_rate_monthly:                r.flat_rate_monthly,
      product_mix_monthly:              r.product_mix_monthly,
      avg_amount_monthly:               r.avg_amount_monthly,
      setup_fee_rate_monthly:           r.setup_fee_rate_monthly,
      setup_fee_duration_monthly:       r.setup_fee_duration_monthly,
    })),
    manpower: manpowerPositions.map(p => ({
      title: p.title, net_salary: p.net_salary, initial_count: p.initial_count, hiring: withoutMonthsBeforeOperation(p.hiring),
    })),
    loan_officers: loanOfficerPositions.map(p => ({
      title: p.title, net_salary: p.net_salary, initial_count: p.initial_count, hiring: withoutMonthsBeforeOperation(p.hiring), cases: withoutMonthsBeforeOperation(p.cases),
    })),
    branch_expenses: branchExpenses.map(e => ({
      ...e,
      payment_terms: JSON.stringify(e.payment_policy ?? { preset: 'cash', tranches: [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}] }),
    })),
  }
}

// ── Save & Calculate ──────────────────────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)

const saveUrl = props.branch
  ? `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/branches/${props.branch.id}/save`
  : `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/save`

const calcUrl = props.branch
  ? `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/branches/${props.branch.id}/calculate`
  : `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/calculate`

function saveData() {
  saving.value = true
  router.post(saveUrl, buildPayload(), {
    preserveScroll: true,
    onSuccess: () => showFlash('Saved successfully.'),
    onError: () => showFlash('Save failed — please try again.', 'error'),
    onFinish: () => { saving.value = false },
  })
}

function calculate() {
  calculating.value = true
  router.post(calcUrl, buildPayload(), {
    preserveScroll: false,
    preserveState:  false,
    onSuccess: () => showFlash('Calculation complete.'),
    onError: () => showFlash('Calculation failed — please try again.', 'error'),
    onFinish: () => { calculating.value = false },
  })
}

// ── Loan Report ───────────────────────────────────────────────────────────────
const reportOpen    = ref(false)
const reportLoading = ref(false)
const reportData    = ref(null)
const reportLoans   = computed(() => reportData.value?.loans ?? [])
const expandedReportRows = ref(new Set())

async function openLoanReport() {
  reportLoading.value = true
  try {
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/report`
    const res = await fetch(url, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin',
    })
    if (!res.ok) throw new Error(`Server error ${res.status}`)
    const contentType = res.headers.get('content-type') ?? ''
    if (!contentType.includes('application/json')) {
      const text = await res.text()
      throw new Error('Server did not return JSON: ' + text.slice(0, 150))
    }
    const json = await res.json()
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash('No disbursement cohorts found. Save and Calculate first.', 'error')
      return
    }
    reportData.value = json
    expandedReportRows.value = new Set()
    reportOpen.value = true
  } catch (e) {
    showFlash('Loan Report error: ' + e.message, 'error')
  } finally {
    reportLoading.value = false
  }
}

function toggleReportRow(li) {
  const s = new Set(expandedReportRows.value)
  s.has(li) ? s.delete(li) : s.add(li)
  expandedReportRows.value = s
}

function rptRowStyle(loan, si) {
  const c = loan.client_schedule?.[si]
  const f = loan.funding_schedule?.[si]
  const rowType = c?.row_type ?? f?.row_type ?? ''
  if (c?.is_early_bundle || f?.is_early_bundle)
    return 'background:#1e0a3a; border-bottom:2px solid #6d28d9;'
  if (rowType === 'disbursement') return 'background:#0a1f0a; border-bottom:1px solid #1e3a5a;'
  if (rowType === 'grace')        return 'background:#1a180a; border-bottom:1px solid #1e3a5a;'
  return si % 2 === 0
    ? 'background:#0b1323; border-bottom:1px solid #0f2040;'
    : 'background:#08101c; border-bottom:1px solid #0f2040;'
}

function rptCellStyle(row, side) {
  const rt = row?.row_type ?? ''
  if (row?.is_early_bundle) return side === 'client'
    ? 'color:#c4b5fd; font-weight:700; background:rgba(59,31,110,0.5);'
    : 'color:#c4b5fd; font-weight:700; background:rgba(59,31,110,0.5);'
  if (rt === 'disbursement') return side === 'client'
    ? 'color:#4ade80; font-weight:600; background:rgba(13,30,56,0.4);'
    : 'color:#4ade80; font-weight:600; background:rgba(13,30,22,0.4);'
  if (rt === 'grace') return side === 'client'
    ? 'color:#fbbf24; background:rgba(13,30,56,0.4);'
    : 'color:#fbbf24; background:rgba(13,30,22,0.4);'
  return side === 'client'
    ? 'color:#94a3b8; background:rgba(13,30,56,0.4);'
    : 'color:#94a3b8; background:rgba(13,30,22,0.4);'
}
</script>

<style scoped>
.cell-input {
  background: #0c1525;
  border: 1px solid #334155;
  color: #e2e8f0;
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.75rem;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus {
  border-color: #3b82f6;
  background: #0f1e38;
}
.cell-select {
  background: #0c1525;
  border: 1px solid #334155;
  color: #e2e8f0;
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.75rem;
  outline: none;
}
.cell-select:focus { border-color: #3b82f6; }

.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }
</style>