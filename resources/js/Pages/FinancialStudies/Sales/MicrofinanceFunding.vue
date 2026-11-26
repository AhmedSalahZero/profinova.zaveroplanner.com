<template>
  <Head :title="`Microfinance — Portfolio Funding Structure`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="micro_finance" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            ← Back to New Branches
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-semibold uppercase tracking-widest text-indigo-400">Microfinance — Portfolio Funding</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Microfinance Portfolio Funding Structure</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>
            <div class="flex items-center gap-3 flex-wrap">
              <button @click="saveData" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>
              <button @click="calculate" :disabled="calculating"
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
                style="background:var(--green-soft); border:1px solid #10b981; color:var(--green-ink);">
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

              <!-- Save & Next -->
              <button v-if="nextStream"
                @click="saveAndNext"
                :disabled="saving || calculating"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid #6366f1; color:var(--ink);">
                Save &amp; Next → {{ nextStream.label }}
              </button>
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
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:var(--green-ink);'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:var(--red-ink);'">
          {{ flash.message }}
        </div>

        <!-- Aggregated disbursements notice -->
        <div class="rounded-lg px-5 py-4 text-sm" style="background:var(--card); border:1px solid var(--line);">
          <p class="text-slate-300">
            <span class="text-cyan-400 font-semibold">How this works:</span>
            The funding structure aggregates total monthly disbursements from <strong>Existing Branches</strong> + <strong>New Branches</strong> per product.
            Products funded by ODAs use Table A below. Products funded by MTLs (Bank) use Table B.
            On Calculate, the engine runs the bank/ODA loan schedules.
            <strong class="text-amber-300">CBE corridor changes affect only the bank/ODA funding loan rates — client loans are NOT recalculated.</strong>
          </p>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             TABLE A — ODA-FUNDED PRODUCTS
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid #f59e0b;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400">
                Table A — ODA-Funded Products Funding Structure
              </p>
              <p class="text-xs text-white mt-0.5">
                For products funded by ODAs. ODA lending rate is from General Assumptions.
                <span class="text-amber-400 font-medium">Equity % + ODA % must equal 100%.</span>
                ODA interest = Net CBE rate + ODA Lending Rate.
              </p>
            </div>
            <button @click="sections.oda = !sections.oda"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.oda ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.oda" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1200px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-amber-300 font-semibold sticky left-0 z-10"
                    style="background:var(--surface-2); min-width:240px;">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`oah-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-amber-300 font-semibold" style="min-width:90px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(fRow, fi) in odaFundingRows" :key="fRow.key"
                  :style="fi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 sticky left-0 z-10"
                    :style="[fi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);',
                      fRow.readOnly ? 'color:var(--mute);' : (fRow.amber ? 'color:var(--amber-ink);' : 'color:var(--ink);')]">
                    <template v-if="fRow.label.includes('\n')">
                      <div class="font-medium">{{ fRow.label.split('\n')[0] }}</div>
                      <div class="text-white text-xs font-normal mt-0.5">{{ fRow.label.split('\n')[1] }}</div>
                    </template>
                    <template v-else>
                      <span class="font-medium">{{ fRow.label }}</span>
                    </template>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`oac-${yr}-${mni}`" class="px-1 py-1 text-center">
                      <!-- EGP read-only computed values -->
                      <template v-if="fRow.readOnly">
                        <span class="text-white font-normal text-xs">
                          {{ fmtNum(computeOdaEgp(fRow.key, yr, mni)) }}
                        </span>
                      </template>
                      <!-- Auto-calculated view-only display (ODA % and ODA Rate) -->
                      <template v-else-if="fRow.autoCalc">
                        <span class="font-normal text-xs "
                          :style="fRow.key === 'oda_rate'
                            ? 'color:var(--amber-ink);'
                            : 'color:var(--amber-ink);'">
                          {{ getOdaAutoVal(fRow.key, flatIdx(yr, mni)).toFixed(2) }}%
                        </span>
                      </template>
                      <!-- Editable input (Equity % only) -->
                      <template v-else>
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="fundingOda[fRow.key][flatIdx(yr, mni)]"
                              class="cell-input w-14 text-center"
                              :style="fRow.amber ? 'border-color:color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);' : ''"
                              @focus="$event.target.select()" />
                            <span class="text-white text-xs">%</span>
                          </div>
                          <button class="text-amber-400 text-xs leading-none"
                            @click="fillFundingOdaFrom(fRow.key, flatIdx(yr, mni))">•••</button>
                        </div>
                      </template>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             TABLE B — MTL/BANK-FUNDED PRODUCTS
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid #3b82f6;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Table B — MTL / Bank-Funded Products Funding Structure
              </p>
              <p class="text-xs text-white mt-0.5">
                For products funded by Bank MTLs. Bank lending rate = CBE Corridor + Margin (from GA).
                Equity % + Bank Debt % must equal 100%.
              </p>
            </div>
            <button @click="sections.mtl = !sections.mtl"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.mtl ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.mtl" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1200px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-blue-300 font-semibold sticky left-0 z-10"
                    style="background:var(--surface-2); min-width:240px;">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`mbh-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-blue-300 font-semibold" style="min-width:90px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(fRow, fi) in mtlFundingRows" :key="fRow.key"
                  :style="fi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 sticky left-0 z-10"
                    :style="[fi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);',
                      fRow.readOnly ? 'color:var(--mute);' : 'color:var(--ink);']">
                    <template v-if="fRow.label.includes('\n')">
                      <div class="font-medium">{{ fRow.label.split('\n')[0] }}</div>
                      <div class="text-white text-xs font-normal mt-0.5">{{ fRow.label.split('\n')[1] }}</div>
                    </template>
                    <template v-else>
                      <span class="font-medium">{{ fRow.label }}</span>
                    </template>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`mbc-${yr}-${mni}`" class="px-1 py-1 text-center">
                      <!-- EGP read-only computed values -->
                      <template v-if="fRow.readOnly">
                        <span class="text-white font-normal text-xs">
                          {{ fmtNum(computeMtlEgp(fRow.key, yr, mni)) }}
                        </span>
                      </template>
                      <!-- Auto-calculated view-only display (Bank Debt % and Bank Rate) -->
                      <template v-else-if="fRow.autoCalc">
                        <span class="font-normal text-xs "
                          :style="fRow.key === 'loans_rate'
                            ? 'color:var(--blue-ink);'
                            : 'color:color-mix(in srgb, var(--cyan) 72%, var(--ink));'">
                          {{ getMtlAutoVal(fRow.key, flatIdx(yr, mni)).toFixed(2) }}%
                        </span>
                      </template>
                      <!-- Editable input (Equity % only) -->
                      <template v-else>
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="fundingMtl[fRow.key][flatIdx(yr, mni)]"
                              class="cell-input w-14 text-center"
                              @focus="$event.target.select()" />
                            <span class="text-white text-xs">%</span>
                          </div>
                          <button class="text-blue-400 text-xs leading-none"
                            @click="fillFundingMtlFrom(fRow.key, flatIdx(yr, mni))">•••</button>
                        </div>
                      </template>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             RESULTS TABLE
        ═══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
              Microfinance Revenue Projection By Category (Final)
            </p>
            <button @click="sections.results = !sections.results"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.results ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.results" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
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
                  :style="mi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 font-medium"
                    :style="metric.color ? `color:${metric.color};` : 'color:var(--ink);'">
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

        <!-- Bottom nav -->
        <div class="flex items-center justify-between pt-2 pb-8">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
            class="text-sm text-cyan-400 hover:text-white">
            ← New Branches
          </Link>
          <div v-if="nextStream" class="flex gap-3">
            <button @click="saveAndNext" :disabled="saving || calculating"
              class="flex items-center gap-1.5 text-sm font-semibold px-5 py-2.5 rounded-lg disabled:opacity-50"
              style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
              Save &amp; Next → {{ nextStream.label }}
            </button>
          </div>
        </div>

      </div><!-- /body -->

      <!-- ══ LOAN REPORT SLIDE PANEL ════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 flex justify-end"
          style="background:rgba(0,0,0,0.65); z-index:9999;">

          <div class="absolute inset-0" @click="reportOpen = false"></div>

          <div class="relative h-full flex flex-col" style="width:min(98vw,1340px); background:var(--bg); border-left:2px solid var(--line); z-index:10000;">

            <!-- Panel header -->
            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-emerald-400 font-semibold uppercase tracking-widest">Microfinance Loan Report</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursements — Client Loans &amp; Funding Loans (Bank / ODA)</p>
                <p class="text-xs text-white mt-0.5">
                  {{ reportLoans.length }} loan group(s) · Click a row to expand its full amortisation schedule
                </p>
                <p class="text-xs mt-1 px-2 py-1 rounded" style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);">
                  Indicative only. The ODA cost in the financial statements comes from the ODA Statement (Net CBE + ODA margin).
                </p>

              </div>
              <div class="flex items-center gap-3">
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/funding/report/export`"
                  target="_blank"
                  class="flex items-center gap-2 text-xs font-semibold px-4 py-2 rounded-lg"
                  style="background:var(--green-soft); border:1px solid #16a34a; color:var(--green-ink);">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                  </svg>
                  Export to Excel
                </a>
                <button @click="reportOpen = false"
                  class="flex items-center justify-center w-9 h-9 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors"
                  title="Close report">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Legend -->
            <div class="flex items-center gap-6 px-6 py-2 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:var(--blue-soft);"></div>
                <span class="text-xs text-white">Client Loan (Company → Borrower)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:var(--card);"></div>
                <span class="text-xs text-white">Bank MTL Loan (Bank → Company)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:var(--amber-soft);"></div>
                <span class="text-xs text-white">ODA Loan (ODA → Company)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-amber-400"></div>
                <span class="text-xs text-white">Grace period</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-emerald-400"></div>
                <span class="text-xs text-white">Disbursement</span>
              </div>
            </div>

            <!-- Scrollable table body -->
            <div class="flex-1 overflow-y-auto overflow-x-auto">
              <table class="w-full text-xs" style="min-width:1000px; border-collapse:collapse;">
                <thead class="sticky top-0 z-10">
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold whitespace-nowrap w-8"></th>
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Product</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Disb. Month</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Funded By</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Tenor</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Loans #</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--blue-ink); background:var(--blue-soft);">Client Principal</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--blue-ink); background:var(--blue-soft);">Client Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--blue-ink); background:var(--blue-soft);">Total Interest</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--blue-ink); background:var(--blue-soft);">Total Paid</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--green-ink); background:var(--green-soft);">Funding Principal</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--green-ink); background:var(--green-soft);">Funding Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:var(--green-ink); background:var(--green-soft);">Funding Interest</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">

                    <tr @click="toggleReportRow(li)"
                      class="cursor-pointer transition-colors"
                      :style="expandedReportRows.has(li)
                        ? 'background:var(--blue-soft); border-left:3px solid #3b82f6;'
                        : (li % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')"
                      style="border-bottom:1px solid var(--line);">

                      <td class="px-3 py-2 text-center text-white">
                        <svg class="w-3.5 h-3.5 inline transition-transform duration-200"
                          :style="expandedReportRows.has(li) ? 'transform:rotate(90deg)' : ''"
                          fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                      </td>

                      <td class="px-3 py-2 font-medium text-white whitespace-nowrap">{{ loan.product_name }}</td>
                      <td class="px-2 py-2 text-center text-slate-300 whitespace-nowrap">{{ loan.disb_month_label }}</td>
                      <td class="px-2 py-2 text-center whitespace-nowrap">
                        <span class="text-xs px-2 py-0.5 rounded-full font-medium"
                          :style="loan.funded_by === 'by_odas'
                            ? 'background:var(--amber-soft); color:var(--amber-ink);'
                            : 'background:var(--green-soft); color:var(--green-ink);'">
                          {{ loan.funded_by === 'by_odas' ? 'ODA' : 'Bank MTL' }}
                        </span>
                      </td>
                      <td class="px-2 py-2 text-center text-white">{{ loan.tenor_months }}m</td>
                      <td class="px-2 py-2 text-center text-slate-300">{{ loan.num_loans?.toLocaleString() }}</td>

                      <!-- Client loan columns -->
                      <td class="px-3 py-2 text-right font-normal text-blue-200 whitespace-nowrap"
                        style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">
                        {{ fmtNum(loan.client_principal) }}
                      </td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap"
                        style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">
                        <span class="text-blue-300">{{ loan.client_rate_pct?.toFixed(2) }}%</span>
                        <span class="text-white ml-1 text-xs">(flat {{ loan.flat_rate_pct?.toFixed(2) }}%)</span>
                      </td>
                      <td class="px-2 py-2 text-right font-normal text-blue-200 whitespace-nowrap"
                        style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">
                        {{ fmtNum(loan.client_summary?.total_interest) }}
                      </td>
                      <td class="px-2 py-2 text-right font-normal text-blue-200 whitespace-nowrap"
                        style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">
                        {{ fmtNum(loan.client_summary?.total_paid) }}
                      </td>

                      <!-- Funding loan columns (bank or ODA) -->
                      <td class="px-2 py-2 text-right font-normal whitespace-nowrap"
                        :style="loan.funded_by === 'by_odas'
                          ? 'color:var(--amber-ink); background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                          : 'color:var(--green-ink); background:color-mix(in srgb, var(--card) 40%, transparent);'">
                        {{ fmtNum(loan.funding_principal) }}
                      </td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap"
                        :style="loan.funded_by === 'by_odas'
                          ? 'color:var(--amber-ink); background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                          : 'color:var(--green-ink); background:color-mix(in srgb, var(--card) 40%, transparent);'">
                        {{ loan.funding_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="px-2 py-2 text-right font-normal whitespace-nowrap"
                        :style="loan.funded_by === 'by_odas'
                          ? 'color:var(--amber-ink); background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                          : 'color:var(--green-ink); background:color-mix(in srgb, var(--card) 40%, transparent);'">
                        {{ fmtNum(loan.funding_summary?.total_interest) }}
                      </td>
                    </tr>

                    <!-- Expanded schedule -->
                    <tr v-if="expandedReportRows.has(li)"
                      style="background:var(--card); border-bottom:2px solid var(--line);">
                      <td colspan="13" class="p-0">
                        <div class="overflow-x-auto">
                          <table class="w-full text-xs" style="min-width:1100px; border-collapse:collapse;">
                            <thead>
                              <tr>
                                <td colspan="6" class="px-3 py-1.5 font-semibold text-blue-300 text-xs uppercase tracking-wider"
                                  style="background:var(--blue-soft); border-bottom:1px solid var(--line);">
                                  📋 CLIENT LOAN — {{ fmtNum(loan.client_principal) }} EGP @ {{ loan.client_rate_pct?.toFixed(2) }}%
                                  (flat rate {{ loan.flat_rate_pct?.toFixed(2) }}% → decreasing {{ loan.client_rate_pct?.toFixed(2) }}%)
                                  · {{ loan.num_loans?.toLocaleString() }} loans
                                </td>
                                <td class="px-2 py-1.5" style="background:var(--card); width:24px;"></td>
                                <td colspan="6" class="px-3 py-1.5 font-semibold text-xs uppercase tracking-wider"
                                  :style="loan.funded_by === 'by_odas'
                                    ? 'color:var(--amber-ink); background:var(--card); border-bottom:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));'
                                    : 'color:var(--green-ink); background:var(--green-soft); border-bottom:1px solid var(--line);'">
                                  {{ loan.funded_by === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN' }}
                                  — {{ fmtNum(loan.funding_principal) }} EGP @ {{ loan.funding_rate_pct?.toFixed(2) }}%
                                </td>
                              </tr>
                              <tr style="background:var(--surface-2);">
                                <th class="px-2 py-1.5 text-left text-white font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-white font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-blue-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Installment</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Closing Bal</th>
                                <th style="background:var(--card); width:24px;"></th>
                                <th class="px-2 py-1.5 text-left text-white font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-white font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right font-medium"
                                  :style="loan.funded_by === 'by_odas' ? 'color:var(--amber-ink);' : 'color:var(--green-ink);'">Interest</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Installment</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Closing Bal</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.funding_schedule?.length ?? 0))" :key="si"
                                :style="scheduleRowStyle(loan, si)">

                                <!-- Client schedule columns -->
                                <template v-if="loan.client_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="schedCellStyle(loan.client_schedule[si], 'client')">
                                    {{ loan.client_schedule[si].period ?? 'D' }}
                                  </td>
                                  <td class="px-2 py-1 text-center font-normal text-white"
                                    style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">
                                    {{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300"
                                    style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">
                                    {{ fmtNum(loan.client_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal font-semibold"
                                    style="color:var(--blue-ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">
                                    {{ fmtNum(loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300"
                                    style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">
                                    {{ fmtNum(loan.client_schedule[si].installment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal"
                                    :style="(loan.client_schedule[si].closing_balance ?? 0) < 1
                                      ? 'color:var(--green-ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);'
                                      : 'color:var(--ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);'">
                                    {{ fmtNum(loan.client_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="6" style="background:color-mix(in srgb, var(--blue-soft) 20%, transparent);"></td>
                                </template>

                                <td style="background:var(--card);"></td>

                                <!-- Funding schedule columns (bank or ODA) -->
                                <template v-if="loan.funding_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal"
                                    :style="schedCellStyle(loan.funding_schedule[si], loan.funded_by === 'by_odas' ? 'oda' : 'bank')">
                                    {{ loan.funding_schedule[si].period ?? 'D' }}
                                  </td>
                                  <td class="px-2 py-1 text-center font-normal text-white"
                                    :style="loan.funded_by === 'by_odas'
                                      ? 'background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                                      : 'background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);'">
                                    {{ (loan.funding_schedule[si].date ?? loan.funding_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300"
                                    :style="loan.funded_by === 'by_odas'
                                      ? 'background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                                      : 'background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);'">
                                    {{ fmtNum(loan.funding_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal "
                                    :style="loan.funded_by === 'by_odas'
                                      ? 'color:var(--amber-ink); background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                                      : 'color:var(--green-ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);'">
                                    {{ fmtNum(loan.funding_schedule[si].interest ?? loan.funding_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300"
                                    :style="loan.funded_by === 'by_odas'
                                      ? 'background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                                      : 'background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);'">
                                    {{ fmtNum(loan.funding_schedule[si].installment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal"
                                    :style="(loan.funding_schedule[si].closing_balance ?? 0) < 1
                                      ? (loan.funded_by === 'by_odas'
                                          ? 'color:var(--green-ink); background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                                          : 'color:var(--green-ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);')
                                      : (loan.funded_by === 'by_odas'
                                          ? 'color:var(--ink); background:color-mix(in srgb, var(--amber-soft) 40%, transparent);'
                                          : 'color:var(--ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);')">
                                    {{ fmtNum(loan.funding_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="6"
                                    :style="loan.funded_by === 'by_odas'
                                      ? 'background:color-mix(in srgb, var(--amber-soft) 20%, transparent);'
                                      : 'background:color-mix(in srgb, var(--cyan-soft) 20%, transparent);'">
                                  </td>
                                </template>

                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>

                  </template>

                  <tr v-if="reportLoans.length === 0">
                    <td colspan="13" class="px-6 py-12 text-center text-white">
                      No disbursements found. Please save and calculate first.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </transition>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { studyMonthAt, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'

const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  savedFunding:     Object,
  savedResults:     Array,
  gaMarginMf:       Array,
  gaOdaRate:        Array,
  gaCbeRates:       Array,
  aggregatedDisbursements: Array, // monthly totals passed from controller
  odaDisbursements:  Array,        // ODA-funded products only
  mtlDisbursements:  Array,        // MTL/Bank-funded products only
  totalMonths:      { type: Number, default: 12 },
})

const flash = ref(null)
function showFlash(msg, type = 'success') {
  flash.value = { message: msg, type }
  setTimeout(() => { flash.value = null }, 5000)
}

const sections = reactive({ oda: true, mtl: true, results: true })

// Status badge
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

// Calendar
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const totalMonthsComp = computed(() => parseInt(props.totalMonths) || studyTotalMonths(props.study))   // the server's count (round 3)
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
function flatIdx(yr, mni) { return studyMonthIndex(props.study, yr, mni) }
function monthsOf(yr)          { return studyMonthsOfYear(props.study, yr) }   // the months of calendar year `yr` in the study

// Aggregated disbursements (for EGP value computation)
const totalDisbursements = computed(() =>
  props.aggregatedDisbursements?.length
    ? props.aggregatedDisbursements
    : Array.from({ length: totalMonthsComp.value }, () => 0)
)

// ODA-only disbursements (Table A)
const odaDisbursementsArr = computed(() =>
  props.odaDisbursements?.length
    ? props.odaDisbursements
    : Array.from({ length: totalMonthsComp.value }, () => 0)
)

// MTL/Bank-only disbursements (Table B)
const mtlDisbursementsArr = computed(() =>
  props.mtlDisbursements?.length
    ? props.mtlDisbursements
    : Array.from({ length: totalMonthsComp.value }, () => 0)
)

// ── ODA Funding ───────────────────────────────────────────────────────────────
const odaFundingRows = [
  { key: 'equity_pct', label: 'Equity Funding %' },
  { key: 'oda_pct',    label: 'ODA Funding %  auto = 100 − Equity %', amber: true, autoCalc: true },
  { key: 'oda_rate',   label: 'ODA Lending Rate (% pa)\nNet CBE Corridor + ODA Banks Lending Margin Rate %', amber: true, autoCalc: true },
  { key: 'equity_egp', label: 'Equity Value (EGP)', readOnly: true },
  { key: 'oda_egp',    label: 'ODA Value (EGP)', readOnly: true },
]

const fundingOda = reactive({
  // saved shares fitted to the study's months: a month it gained takes the last saved share, and a saved 0 % stays 0 %
  // (round 3; a gained month took 20 % and a saved 0 % became 20 %)
  equity_pct: restoreSeries(props.savedFunding?.oda_equity_pct, totalMonthsComp.value, 20),
  oda_pct: restoreSeries(props.savedFunding?.oda_oda_pct, totalMonthsComp.value, 80),
  oda_rate: Array.from({ length: totalMonthsComp.value }, (_, i) =>
    parseFloat(props.gaOdaRate?.[i] ?? props.savedFunding?.oda_rate?.[i] ?? 5) || 5),
})

function fillFundingOdaFrom(key, fromIdx) {
  const val = fundingOda[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonthsComp.value; i++) fundingOda[key][i] = val
}

// Auto-computed ODA values (view-only, derived from equity input + GA props)
function getOdaAutoVal(key, mi) {
  if (key === 'oda_pct')  return Math.max(0, 100 - (fundingOda.equity_pct[mi] || 0))
  if (key === 'oda_rate') {
    const corridor = parseFloat(props.gaCbeRates?.[mi] ?? 0) || 0
    const margin   = parseFloat(props.gaOdaRate?.[mi]  ?? 0) || 0
    return corridor + margin
  }
  return 0
}

function computeOdaEgp(key, yr, mni) {
  const mi  = flatIdx(yr, mni)
  const disb = parseFloat(odaDisbursementsArr.value[mi]) || 0
  if (key === 'equity_egp') return disb * (fundingOda.equity_pct[mi] || 0) / 100
  if (key === 'oda_egp')    return disb * (fundingOda.oda_pct[mi] || 0) / 100
  return 0
}

// ── MTL Funding ───────────────────────────────────────────────────────────────
const mtlFundingRows = [
  { key: 'equity_pct', label: 'Equity Funding %' },
  { key: 'loans_pct',  label: 'Bank Debt %  auto = 100 − Equity %', autoCalc: true },
  { key: 'loans_rate', label: 'Bank MTL Lending Rate (% pa)\nNet CBE Corridor + MTL Banks Lending Margin Rate %', autoCalc: true },
  { key: 'equity_egp', label: 'Equity Value (EGP)', readOnly: true },
  { key: 'bank_egp',   label: 'Bank Debt Value (EGP)', readOnly: true },
]

const fundingMtl = reactive({
  equity_pct: restoreSeries(props.savedFunding?.mtl_equity_pct, totalMonthsComp.value, 20),   // as the ODA table (round 3)
  loans_pct: restoreSeries(props.savedFunding?.mtl_loans_pct, totalMonthsComp.value, 80),
  loans_rate: Array.from({ length: totalMonthsComp.value }, (_, i) =>
    parseFloat(props.gaMarginMf?.[i] ?? props.savedFunding?.mtl_loans_rate?.[i] ?? 22) || 22),
})

function fillFundingMtlFrom(key, fromIdx) {
  const val = fundingMtl[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonthsComp.value; i++) fundingMtl[key][i] = val
}

// Auto-computed MTL values (view-only, derived from equity input + GA props)
function getMtlAutoVal(key, mi) {
  if (key === 'loans_pct')  return Math.max(0, 100 - (fundingMtl.equity_pct[mi] || 0))
  if (key === 'loans_rate') {
    const corridor = parseFloat(props.gaCbeRates?.[mi] ?? 0) || 0
    const margin   = parseFloat(props.gaMarginMf?.[mi]  ?? 0) || 0
    return corridor + margin
  }
  return 0
}

function computeMtlEgp(key, yr, mni) {
  const mi  = flatIdx(yr, mni)
  const disb = parseFloat(mtlDisbursementsArr.value[mi]) || 0
  if (key === 'equity_egp') return disb * (fundingMtl.equity_pct[mi] || 0) / 100
  if (key === 'bank_egp')   return disb * (fundingMtl.loans_pct[mi]  || 0) / 100
  return 0
}

// ── Results ───────────────────────────────────────────────────────────────────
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
  { key: 'equity_funding_cost',   label: 'Equity Funding Cost', color: '#f87171' },
  { key: 'principal_collected',   label: 'Principal Collected' },
  { key: 'active_contracts',      label: 'Active Contracts' },
  { key: 'new_contracts',         label: 'New Contracts' },
]

function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Loan Report ───────────────────────────────────────────────────────────────
const reportOpen         = ref(false)
const reportLoading      = ref(false)
const reportData         = ref(null)
const reportLoans        = computed(() => reportData.value?.loans ?? [])
const expandedReportRows = ref(new Set())

async function openLoanReport() {
  reportLoading.value = true
  try {
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/funding/report`
    const res = await fetch(url, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin',
    })
    if (!res.ok) {
      const errText = await res.text()
      throw new Error(`Server error ${res.status}: ${errText.slice(0, 300)}`)
    }
    const contentType = res.headers.get('content-type') ?? ''
    if (!contentType.includes('application/json')) {
      const text = await res.text()
      throw new Error('Server did not return JSON. Got: ' + text.slice(0, 150))
    }
    const json = await res.json()
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash('No disbursements found. Save and Calculate first.', 'error')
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
  if (s.has(li)) s.delete(li)
  else s.add(li)
  expandedReportRows.value = s
}

function scheduleRowStyle(loan, si) {
  const c = loan.client_schedule?.[si]
  const f = loan.funding_schedule?.[si]
  const rowType = c?.row_type ?? f?.row_type ?? ''
  if (rowType === 'disbursement') return 'background:#0a1f0a; border-bottom:1px solid #1e3a5a;'
  if (rowType === 'grace')        return 'background:#1a180a; border-bottom:1px solid #1e3a5a;'
  if (c?.is_adjusted || f?.is_adjusted) return 'background:#0a1f14; border-bottom:1px solid #1e3a5a;'
  return si % 2 === 0
    ? 'background:#0b1323; border-bottom:1px solid #0f2040;'
    : 'background:#08101c; border-bottom:1px solid #0f2040;'
}

function schedCellStyle(row, side) {
  const rowType = row?.row_type ?? ''
  if (rowType === 'disbursement') {
    if (side === 'client') return 'color:#4ade80; font-weight:600; background:rgba(13,30,56,0.4);'
    if (side === 'oda')    return 'color:#4ade80; font-weight:600; background:rgba(42,26,5,0.4);'
    return 'color:#4ade80; font-weight:600; background:rgba(13,30,32,0.4);'
  }
  if (rowType === 'grace') {
    if (side === 'client') return 'color:#fbbf24; background:rgba(13,30,56,0.4);'
    if (side === 'oda')    return 'color:#fbbf24; background:rgba(42,26,5,0.4);'
    return 'color:#fbbf24; background:rgba(13,30,32,0.4);'
  }
  if (side === 'client') return 'color:#94a3b8; background:rgba(13,30,56,0.4);'
  if (side === 'oda')    return 'color:#94a3b8; background:rgba(42,26,5,0.4);'
  return 'color:#94a3b8; background:rgba(13,30,32,0.4);'
}

// ── Save & Next ───────────────────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'micro_finance', props.company.id, props.study.id))

const saving      = ref(false)
const calculating = ref(false)

function buildPayload() {
  const n = totalMonthsComp.value
  return {
    funding: {
      oda_equity_pct:  [...fundingOda.equity_pct],
      oda_oda_pct:     Array.from({ length: n }, (_, i) => getOdaAutoVal('oda_pct', i)),
      oda_rate:        Array.from({ length: n }, (_, i) => getOdaAutoVal('oda_rate', i)),
      mtl_equity_pct:  [...fundingMtl.equity_pct],
      mtl_loans_pct:   Array.from({ length: n }, (_, i) => getMtlAutoVal('loans_pct', i)),
      mtl_loans_rate:  Array.from({ length: n }, (_, i) => getMtlAutoVal('loans_rate', i)),
    },
  }
}

const saveUrl = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/funding/save`
const calcUrl = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/funding/calculate`

function saveData() {
  saving.value = true
  router.post(saveUrl, buildPayload(), {
    preserveScroll: true,
    onSuccess: () => showFlash('Funding structure saved.'),
    onError: () => showFlash('Save failed.', 'error'),
    onFinish: () => { saving.value = false },
  })
}

function calculate() {
  calculating.value = true
  router.post(calcUrl, buildPayload(), {
    preserveScroll: false,
    preserveState: false,
    onSuccess: () => showFlash('Calculation complete.'),
    onError: () => showFlash('Calculation failed.', 'error'),
    onFinish: () => { calculating.value = false },
  })
}

function saveAndNext() {
  if (!nextStream.value) return
  saving.value = true
  router.post(saveUrl, buildPayload(), {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(nextStream.value.url)
    },
    onError: () => { showFlash('Save failed.', 'error'); saving.value = false },
    onFinish: () => { saving.value = false },
  })
}
</script>

<style scoped>
.cell-input {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.75rem;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus { border-color: #3b82f6; background: var(--blue-soft); }
.cell-select {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.75rem;
  outline: none;
}
.cell-select:focus { border-color: #3b82f6; }

.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }
</style>