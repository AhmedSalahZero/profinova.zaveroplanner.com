<template>
  <Head :title="`Reverse Factoring — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="reverse_factoring" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ──────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid rgba(34, 211, 238, 0.5);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="`/companies/${company.id}/financial-studies`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Studies
          </Link>
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-normal uppercase tracking-widest text-blue-400">Reverse Factoring Revenue Stream</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Reverse Factoring Sales Projection</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>
            <div class="flex items-center gap-3 flex-wrap">
              <!-- Write-up -->
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-normal px-3 py-2 rounded-lg"
                style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                Write-up
              </button>
              <!-- Save -->
              <button @click="saveRows" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>
              <!-- Calculate -->
              <button @click="calculate" :disabled="calculating || rows.length === 0"
                class="flex items-center gap-2 text-white text-sm font-normal px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>
              <!-- Loan Report — only after calculation -->
              <button v-if="results.length > 0"
                @click="openLoanReport"
                :disabled="reportLoading"
                class="flex items-center gap-2 text-sm font-normal px-4 py-2 rounded-lg disabled:opacity-50"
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
              <button v-if="nextStream" @click="saveAndNext" :disabled="savingAndNext || saving"
                class="flex items-center gap-1.5 text-sm font-normal px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="savingAndNext" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save &amp; Next
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                  </svg>
                  <span class="text-xs font-normal opacity-60 ml-0.5">{{ nextStream.label }}</span>
                </template>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ── BODY ────────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Flash -->
        <div v-if="flash" class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:var(--green-ink);'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:var(--red-ink);'">
          {{ flash.message }}
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 1 — REVENUE STREAM CONFIG
             One row per client/tranche.
             Columns: Category | Tenor (days) | Spread (%) | Payment Structure | ▼ expand | ✕
        ══════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">
                Reverse Factoring Revenue Stream — Row Configuration
              </p>
              <p class="text-xs text-slate-400 mt-0.5">
                Each row = one client / tranche. Choose payment structure — Quarterly or Semi-annual interest triggers an Accrued Revenue account.
              </p>
            </div>
          </div>
          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="w-8 px-2 py-2 text-cyan-300"></th>
                  <th class="px-3 py-2 text-left text-cyan-300 font-normal" style="min-width:200px;">Category / Client</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-normal" style="min-width:90px;">Tenor (Months)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-normal" style="min-width:90px;">Spread (%)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-normal" style="min-width:280px;">Payment Structure</th>
                  <th class="px-2 py-2" style="min-width:40px;"></th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in rows" :key="row._id">
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <!-- Expand toggle -->
                    <td class="px-2 py-2 text-center">
                      <button @click="toggleExpand(ri)"
                        class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                        style="background:var(--blue-soft); color:var(--blue-ink);">
                        {{ expandedRow === ri ? '▲' : '▼' }}
                      </button>
                    </td>
                    <!-- Category -->
                    <td class="px-3 py-2">
                      <input type="text" v-model="row.client_name"
                        class="cell-input w-full" placeholder="e.g. Buyer Co. / Supply Chain"
                        @focus="$event.target.select()" />
                    </td>
                    <!-- Tenor months -->
                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                          class="cell-input w-14 text-center" @focus="$event.target.select()" />
                        <span class="text-slate-500">mo</span>
                      </div>
                    </td>
                    <!-- Spread % — user enters directly -->
                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" step="0.01" min="0" max="50" v-model.number="row.spread_rate"
                          class="cell-input w-14 text-center" @focus="$event.target.select()" />
                        <span class="text-slate-500">%</span>
                      </div>
                    </td>
                    <!-- Payment Structure (6 options) -->
                    <td class="px-2 py-2">
                      <select v-model="row.payment_structure" class="cell-select w-full">
                        <option value="m_interest_m_installment">Monthly Interest + Monthly Installment</option>
                        <option value="m_interest_q_installment">Monthly Interest + Quarterly Installment</option>
                        <option value="q_interest_q_installment">Quarterly Interest + Quarterly Installment ⚠ Accrued</option>
                        <option value="m_interest_s_installment">Monthly Interest + Semi-annual Installment</option>
                        <option value="q_interest_s_installment">Quarterly Interest + Semi-annual Installment ⚠ Accrued</option>
                        <option value="s_interest_s_installment">Semi-annual Interest + Semi-annual Installment ⚠ Accrued</option>
                      </select>
                      <!-- Accrued revenue badge -->
                      <div v-if="hasAccruedRevenue(row.payment_structure)"
                        class="mt-1 inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded"
                        style="background:rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.3); color:var(--amber-ink);">
                        ⚠ Accrued Revenue — reflects on Balance Sheet
                      </div>
                    </td>
                    <!-- Delete -->
                    <td class="px-2 py-2 text-right">
                      <button @click="removeRow(ri)"
                        class="text-xs px-2 py-1 rounded-md"
                        style="background:rgba(239,68,68,0.15); border:1px solid rgba(239,68,68,0.35); color:var(--red-ink);">
                        ✕
                      </button>
                    </td>
                  </tr>
                  <!-- Expanded info row -->
                  <tr v-if="expandedRow === ri"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td></td>
                    <td colspan="6" class="px-4 py-3">
                      <div class="grid grid-cols-2 gap-4 text-xs">
                        <div class="rounded-lg px-3 py-2" style="background:var(--surface-2); border:1px solid var(--line);">
                          <p class="text-slate-400 mb-1 font-medium">Effective Annual Rate</p>
                          <p class="text-white  font-normal text-sm">
                            {{ effectiveRate(row) }}%
                            <span class="text-slate-500 font-normal text-xs ml-1">(CBE {{ cbeAtMonth0 }}% + Spread {{ row.spread_rate }}%)</span>
                          </p>
                        </div>
                        <div class="rounded-lg px-3 py-2" style="background:var(--surface-2); border:1px solid var(--line);">
                          <p class="text-slate-400 mb-1 font-medium">Term</p>
                          <p class="text-white  font-normal text-sm">
                            {{ row.tenor_months }} month(s)
                          </p>
                        </div>
                      </div>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
            <button @click="addRow"
              class="mt-3 text-xs px-4 py-2 rounded-lg"
              style="background:var(--surface-2); border:1px dashed var(--line); color:var(--mute);">
              + Add Row
            </button>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 2 — MONTHLY INVOICE VOLUMES
             One row per client. Month columns + Year Total + Grand Total.
        ══════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">
                Reverse Factoring — Monthly Invoice Volume (EGP)
              </p>
              <p class="text-xs text-slate-400 mt-0.5">Invoice amounts financed per month per client. Use <strong class="text-cyan-400">•••</strong> to repeat within the year.</p>
            </div>
            <button @click="sections.volume = !sections.volume"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.volume ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.volume" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-normal sticky left-0 z-10"
                    style="background:var(--surface-2); min-width:200px;">Client / Category</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`vh-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal" style="min-width:90px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500 font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="text-center px-2 py-2 font-normal"
                      style="min-width:90px; color:var(--green-ink); background:var(--green-soft); border-left:1px solid var(--line);">
                      {{ yr }}<br><span class="font-normal" style="color:var(--green-ink);">Total</span>
                    </th>
                  </template>
                  <th class="text-center px-2 py-2 font-normal"
                    style="min-width:100px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                    Grand<br><span class="font-normal" style="color:var(--amber-ink);">Total</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 font-medium sticky left-0 z-10 text-white"
                    :style="(ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);') + 'min-width:200px;'">
                    {{ row.client_name || 'Client ' + (ri + 1) }}
                    <div class="text-slate-500 text-xs font-normal">{{ row.tenor_months }}mo · {{ row.spread_rate }}% spread</div>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`vc-${ri}-${yr}-${mn}`"
                      class="px-1 py-2 text-center align-top">
                      <div class="flex flex-col items-center gap-1">
                        <input type="text"
                          :value="getAmtDisplay(ri, yr, mni)" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                          @focus="onAmtFocus($event, ri, yr, mni)"
                          @blur="onAmtBlur($event, ri, yr, mni)"
                          @keydown.enter="$event.target.blur()"
                          class="amt-input" placeholder="0" />
                        <button v-if="!beforeOperation(yr, mni)" @click="repeatInYear(ri, yr, mni)"
                          class="text-cyan-500 hover:text-cyan-300 font-bold"
                          style="font-size:1rem; line-height:1.2;" title="Repeat for rest of year">•••</button>
                      </div>
                    </td>
                    <td class="px-2 py-2 text-center font-normal"
                      style="background:var(--green-soft); border-left:1px solid var(--line); color:var(--green-ink); vertical-align:middle;">
                      {{ fmtNum(yearTotal(ri, yr)) }}
                    </td>
                  </template>
                  <td class="px-2 py-2 text-center font-normal "
                    style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink); vertical-align:middle;">
                    {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 3 — ADMIN FEE & ECL RATES
        ══════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Administration Fee Rate &amp; ECL Rate</p>
              <p class="text-xs text-slate-400 mt-0.5">Applied monthly across all rows. Use <strong class="text-cyan-400">•••</strong> to repeat.</p>
            </div>
            <button @click="sections.adminFee = !sections.adminFee"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.adminFee ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.adminFee" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-normal w-56">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`s3h-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal min-w-[64px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, gi) in globalRateRows" :key="gi"
                  :style="gi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 text-slate-300 font-medium">{{ gRow.label }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="inline-flex items-center">
                        <input type="number" step="0.01" min="0" max="100"
                          v-model.number="globalRates[gRow.key][mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillGlobalFrom(gRow.key, mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 4 — FUNDING STRUCTURE
        ══════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">RF New Portfolio Funding Structure</p>
              <p class="text-xs text-slate-400 mt-0.5">Equity vs. debt funding split. Use <strong class="text-cyan-400">•••</strong> to repeat.</p>
            </div>
            <button @click="sections.funding = !sections.funding"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.funding ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.funding" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-normal w-60">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`s4h-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal min-w-[72px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="text-center px-2 py-2 font-normal"
                      style="min-width:90px; color:var(--green-ink); background:var(--green-soft); border-left:1px solid var(--line);">
                      {{ yr }}<br><span class="font-normal" style="color:var(--green-ink);">Total</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Equity % -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--blue-ink);">Equity (%)</td>
                  <!-- each calendar year's months, then its (empty) total cell, under the header's columns (round 3: the
                       total cells came after every month, so from the second year each cell sat under the next month) -->
                  <template v-for="yr in studyYears" :key="yr">
                  <td v-for="{ index: mi } in monthsOf(yr)" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="funding.equity_pct[mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @input="onEquityInput(mi)" @focus="$event.target.select()" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillFundingFrom('equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                    <td style="background:var(--green-soft); border-left:1px solid var(--line);"></td>
                  </template>
                </tr>
                <!-- Equity value (auto) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-400 font-medium italic">Equity Value (EGP)</td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ev-${yr}-${mn}`" class="px-1 py-1 text-center">
                      <span class="text-white font-normal text-xs">
                        {{ fmtNum(totalDisbursement(flatIdx(yr, mni)) * (funding.equity_pct[flatIdx(yr, mni)] || 0) / 100) }}
                      </span>
                    </td>
                    <td class="px-2 py-1 text-center font-normal "
                      style="background:var(--green-soft); border-left:1px solid var(--line); color:var(--green-ink);">
                      {{ fmtNum(equityValueYearTotal(yr)) }}
                    </td>
                  </template>
                </tr>
                <!-- Loans % — read-only, auto = 100 − Equity % -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--green-ink);">Bank Loans (%) <span class="text-slate-500 text-xs font-normal">(auto)</span></td>
                  <!-- each calendar year's months, then its (empty) total cell, under the header's columns (round 3: the
                       total cells came after every month, so from the second year each cell sat under the next month) -->
                  <template v-for="yr in studyYears" :key="yr">
                  <td v-for="{ index: mi } in monthsOf(yr)" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-xs" style="color:var(--green-ink);">
                      {{ parseFloat((100 - (funding.equity_pct[mi] || 0)).toFixed(2)) }}%
                    </span>
                  </td>
                    <td style="background:var(--green-soft); border-left:1px solid var(--line);"></td>
                  </template>
                </tr>
                <!-- RF Bank MTL Lending Rate — read-only from General Assumptions -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--green-ink);">
                    RF Bank MTL Lending Rate (% pa)
                    <span class="text-white text-xs font-normal ml-1">(from GA)</span>
                  </td>
                  <!-- each calendar year's months, then its (empty) total cell, under the header's columns (round 3: the
                       total cells came after every month, so from the second year each cell sat under the next month) -->
                  <template v-for="yr in studyYears" :key="yr">
                  <td v-for="{ index: mi } in monthsOf(yr)" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-xs" style="color:var(--green-ink);">
                      {{ (parseFloat(props.cbeCorridor?.[mi] ?? 22) + parseFloat(props.cbeChanges?.[mi] ?? 0) + parseFloat(props.gaMarginRF?.[mi] ?? 2)).toFixed(2) }}%
                    </span>
                  </td>
                    <td style="background:var(--green-soft); border-left:1px solid var(--line);"></td>
                  </template>
                </tr>
                <!-- Bank Loan Value (auto) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-white font-medium italic">Bank Loan Value (EGP)</td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`lv-${yr}-${mn}`" class="px-1 py-1 text-center">
                      <span class="text-white font-normal text-xs">
                        {{ fmtNum(totalDisbursement(flatIdx(yr, mni)) * (funding.loans_pct[flatIdx(yr, mni)] || 0) / 100) }}
                      </span>
                    </td>
                    <td class="px-2 py-1 text-center font-normal"
                      style="background:var(--green-soft); border-left:1px solid var(--line); color:var(--green-ink);">
                      {{ fmtNum(loansValueYearTotal(yr)) }}
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 5 — RESULTS (shown after calculate)
        ══════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Reverse Factoring Revenue Projection Results</p>
              <p class="text-xs text-slate-400 mt-0.5">Aggregated monthly output. Accrued Revenue = interest earned but not yet collected (Quarterly/Semi-annual interest structures).</p>
            </div>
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
                  <th class="text-left px-3 py-2 text-cyan-300 font-normal w-56">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rr-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal min-w-[68px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="text-center px-3 py-2 text-cyan-300 font-normal min-w-[90px]">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi"
                  :style="[
                    mi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);',
                    metric.highlight  ? 'border-left:3px solid #f59e0b;' : '',
                    metric.negative   ? 'border-left:3px solid #ef4444;' : '',
                  ].join('')">
                  <!-- Row label -->
                  <td class="px-3 py-2 font-medium whitespace-nowrap"
                    :style="metric.highlight ? 'color:var(--amber-ink);' : metric.negative ? 'color:var(--red-ink);' : 'color:var(--ink);'">
                    {{ metric.label }}
                    <span v-if="metric.highlight" class="ml-1 text-xs" style="color:var(--amber-ink);">⚠</span>
                    <span v-if="metric.negative"  class="ml-1 text-xs" style="color:var(--red-ink);">↓</span>
                  </td>
                  <!-- Monthly cells -->
                  <td v-for="(result, ri) in results" :key="ri" class="px-1 py-1 text-center">
                    <span class="text-xs font-normal"
                      :style="metric.negative && (parseFloat(result[metric.key]) || 0) !== 0
                        ? 'color:var(--red-ink);'
                        : 'color:var(--ink);'">
                      {{ metric.negative && (parseFloat(result[metric.key]) || 0) !== 0
                          ? '(' + fmtNum(result[metric.key]) + ')'
                          : fmtNum(result[metric.key]) }}
                    </span>
                  </td>
                  <!-- Total cell -->
                  <td class="px-3 py-1 text-center">
                    <span class="text-xs font-normal "
                      :style="metric.negative ? 'color:var(--red-ink);' : 'color:color-mix(in srgb, var(--cyan) 72%, var(--ink));'">
                      {{ metric.negative && results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0) !== 0
                          ? '(' + fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) + ')'
                          : fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /body -->

      <!-- ── LOAN REPORT SLIDE PANEL ─────────────────────────────────── -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 z-50 flex justify-end"
          style="background:rgba(0,0,0,0.65);">
          <div class="absolute inset-0" @click="reportOpen = false"></div>
          <div class="relative h-full flex flex-col"
            style="width:min(98vw,1280px); background:var(--bg); border-left:2px solid var(--line); z-index:1;">

            <!-- Panel header -->
            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-emerald-400 font-normal uppercase tracking-widest">Reverse Factoring Loan Report</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursements — Client Loan &amp; Bank Funding Loan</p>
                <p class="text-xs text-slate-400 mt-0.5">
                  {{ reportLoans.length }} loan(s) · Variable schedule · Click a row to expand its full schedule
                </p>
              </div>
              <div class="flex items-center gap-3">
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/reverse-factoring/report/export`"
                  target="_blank"
                  class="flex items-center gap-2 text-xs font-normal px-4 py-2 rounded-lg"
                  style="background:var(--green-soft); border:1px solid #16a34a; color:var(--green-ink);">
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
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:var(--blue-soft);"></div>
                <span class="text-xs text-slate-400">Client Loan (Company → Invoice Buyer)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:var(--card);"></div>
                <span class="text-xs text-slate-400">Bank Loan (Bank → Company)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-emerald-400"></div>
                <span class="text-xs text-slate-400">Disbursement row</span>
              </div>
            </div>

            <!-- Summary table -->
            <div class="flex-1 overflow-y-auto overflow-x-auto">
              <table class="w-full text-xs" style="min-width:900px; border-collapse:collapse;">
                <thead class="sticky top-0 z-10">
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-normal w-8"></th>
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-normal whitespace-nowrap">Client / Category</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-normal whitespace-nowrap">Disb. Month</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-normal whitespace-nowrap">Tenor</th>
                    <th class="text-right px-3 py-2.5 font-normal whitespace-nowrap" style="color:var(--blue-ink); background:var(--blue-soft);">Client Principal</th>
                    <th class="text-center px-2 py-2.5 font-normal whitespace-nowrap" style="color:var(--blue-ink); background:var(--blue-soft);">Rate %</th>
                    <th class="text-right px-2 py-2.5 font-normal whitespace-nowrap" style="color:var(--blue-ink); background:var(--blue-soft);">Total Interest</th>
                    <th class="text-right px-2 py-2.5 font-normal whitespace-nowrap" style="color:var(--blue-ink); background:var(--blue-soft);">Total Paid</th>
                    <th class="text-center px-2 py-2.5 font-normal whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Bank %</th>
                    <th class="text-right px-3 py-2.5 font-normal whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Bank Principal</th>
                    <th class="text-center px-2 py-2.5 font-normal whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Rate %</th>
                    <th class="text-right px-2 py-2.5 font-normal whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Bank Interest</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">
                    <tr @click="toggleReportRow(li)" class="cursor-pointer transition-colors"
                      :style="expandedReportRows.has(li)
                        ? 'background:var(--blue-soft); border-left:3px solid #3b82f6;'
                        : (li % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')"
                      style="border-bottom:1px solid var(--line);">
                      <td class="px-3 py-2 text-center text-slate-400">
                        <svg class="w-3.5 h-3.5 inline transition-transform duration-200"
                          :style="expandedReportRows.has(li) ? 'transform:rotate(90deg)' : ''"
                          fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                      </td>
                      <td class="px-3 py-2 font-medium text-white whitespace-nowrap">{{ loan.client_name }}</td>
                      <td class="px-2 py-2 text-center text-slate-300 whitespace-nowrap">{{ loan.disb_month_label }}</td>
                      <td class="px-2 py-2 text-center text-slate-400 whitespace-nowrap">{{ loan.tenor_months }}mo</td>
                      <!-- Client -->
                      <td class="px-3 py-2 text-right font-normal text-blue-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">{{ fmtNum(loan.client_principal) }}</td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap" style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">
                        <span class="text-blue-300">{{ loan.client_rate_pct?.toFixed(2) }}%</span>
                        <span class="text-slate-500 ml-1 text-xs">(CBE+{{ loan.client_spread_pct?.toFixed(2) }})</span>
                      </td>
                      <td class="px-2 py-2 text-right font-normal text-blue-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                      <td class="px-2 py-2 text-right font-normal text-blue-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--blue-soft) 30%, transparent);">{{ fmtNum(loan.client_summary?.total_installments) }}</td>
                      <!-- Bank -->
                      <td class="px-2 py-2 text-center text-emerald-400 font-normal whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ loan.bank_loans_pct?.toFixed(0) }}%</td>
                      <td class="px-3 py-2 text-right font-normal text-emerald-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ fmtNum(loan.bank_principal) }}</td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">
                        <span class="text-emerald-300">{{ loan.bank_rate_pct?.toFixed(2) }}%</span>
                        <span class="text-slate-500 ml-1 text-xs">(CBE+{{ loan.bank_margin_pct?.toFixed(2) }})</span>
                      </td>
                      <td class="px-2 py-2 text-right font-normal text-emerald-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ fmtNum(loan.bank_summary?.total_interest) }}</td>
                    </tr>

                    <!-- Expanded schedule -->
                    <tr v-if="expandedReportRows.has(li)" style="background:var(--card); border-bottom:2px solid var(--line);">
                      <td colspan="12" class="p-0">
                        <div class="overflow-x-auto">
                          <table class="w-full text-xs" style="min-width:1100px; border-collapse:collapse;">
                            <thead>
                              <tr>
                                <td colspan="6" class="px-3 py-1.5 font-normal text-blue-300 text-xs uppercase tracking-wider"
                                  style="background:var(--blue-soft); border-bottom:1px solid var(--line);">
                                  📋 CLIENT LOAN — {{ fmtNum(loan.client_principal) }} EGP @ {{ loan.client_rate_pct?.toFixed(2) }}%
                                </td>
                                <td style="background:var(--card); width:12px;"></td>
                                <td colspan="6" class="px-3 py-1.5 font-normal text-emerald-300 text-xs uppercase tracking-wider"
                                  style="background:var(--green-soft); border-bottom:1px solid var(--line);">
                                  🏦 BANK LOAN — {{ fmtNum(loan.bank_principal) }} EGP @ {{ loan.bank_rate_pct?.toFixed(2) }}%
                                </td>
                              </tr>
                              <tr style="background:var(--surface-2);">
                                <th v-for="h in ['Per.','Date','Days','Opening','Interest Income','Interest Paid','Installment','Prin.','Closing']"
                                  :key="h" class="px-2 py-1.5 text-center font-normal"
                                  style="color:var(--blue-ink); background:var(--blue-soft);">
                                  {{ h }}
                                </th>
                                <td style="background:var(--card);"></td>
                                <th v-for="h in ['Per.','Date','Days','Opening','Interest Income','Interest Paid','Installment','Prin.','Closing']"
                                  :key="'b'+h" class="px-2 py-1.5 text-center font-normal"
                                  style="color:var(--green-ink); background:var(--green-soft);">{{ h }}</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="(_, si) in Array.from({ length: Math.max(loan.client_schedule?.length ?? 0, loan.bank_schedule?.length ?? 0) })"
                                :key="si"
                                :style="scheduleRowStyle(loan, si)">
                                <!-- Client side -->
                                <template v-if="loan.client_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="schedCellStyle(loan.client_schedule[si], 'client')">{{ loan.client_schedule[si].period ?? 'D' }}</td>
                                  <td class="px-2 py-1 text-center font-normal text-slate-400" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ (loan.client_schedule[si].date ?? '').slice(0,7) }}</td>
                                  <td class="px-2 py-1 text-center font-normal text-slate-400" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ loan.client_schedule[si].days_in_period ?? '' }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ fmtNum(loan.client_schedule[si].opening_balance) }}</td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:var(--amber-ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">
                                    {{ (loan.client_schedule[si].monthly_interest ?? 0) > 0 ? fmtNum(loan.client_schedule[si].monthly_interest) : '—' }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal " style="color:var(--blue-ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ loan.client_schedule[si].interest_payment > 0 ? fmtNum(loan.client_schedule[si].interest_payment) : '—' }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ loan.client_schedule[si].installment > 0 ? fmtNum(loan.client_schedule[si].installment) : '—' }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ loan.client_schedule[si].principal > 0 ? fmtNum(loan.client_schedule[si].principal) : '—' }}</td>
                                  <td class="px-2 py-1 text-right font-normal" :style="(loan.client_schedule[si].closing_balance ?? 0) < 1 ? 'color:var(--green-ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);' : 'color:var(--ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);'">{{ fmtNum(loan.client_schedule[si].closing_balance) }}</td>
                                </template>
                                <template v-else><td colspan="9" style="background:color-mix(in srgb, var(--blue-soft) 20%, transparent);"></td></template>

                                <td style="background:var(--card);"></td>

                                <!-- Bank side -->
                                <template v-if="loan.bank_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="schedCellStyle(loan.bank_schedule[si], 'bank')">{{ loan.bank_schedule[si].period ?? 'D' }}</td>
                                  <td class="px-2 py-1 text-center font-normal text-slate-400" style="background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">{{ (loan.bank_schedule[si].date ?? '').slice(0,7) }}</td>
                                  <td class="px-2 py-1 text-center font-normal text-slate-400" style="background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">{{ loan.bank_schedule[si].days_in_period ?? '' }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">{{ fmtNum(loan.bank_schedule[si].opening_balance) }}</td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:var(--amber-ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">
                                    {{ (loan.bank_schedule[si].monthly_interest ?? 0) > 0 ? fmtNum(loan.bank_schedule[si].monthly_interest) : '—' }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-normal " style="color:var(--green-ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">{{ loan.bank_schedule[si].interest_payment > 0 ? fmtNum(loan.bank_schedule[si].interest_payment) : '—' }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">{{ loan.bank_schedule[si].installment > 0 ? fmtNum(loan.bank_schedule[si].installment) : '—' }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);">{{ loan.bank_schedule[si].principal > 0 ? fmtNum(loan.bank_schedule[si].principal) : '—' }}</td>
                                  <td class="px-2 py-1 text-right font-normal" :style="(loan.bank_schedule[si].closing_balance ?? 0) < 1 ? 'color:var(--green-ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);' : 'color:var(--ink); background:color-mix(in srgb, var(--cyan-soft) 40%, transparent);'">{{ fmtNum(loan.bank_schedule[si].closing_balance) }}</td>
                                </template>
                                <template v-else><td colspan="9" style="background:color-mix(in srgb, var(--cyan-soft) 20%, transparent);"></td></template>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>
                  </template>

                  <tr v-if="reportLoans.length === 0">
                    <td colspan="12" class="px-6 py-12 text-center text-slate-500">
                      No disbursements found. Please save and calculate first.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </transition>

      <!-- ── WRITE-UP SLIDE-OVER ─────────────────────────────────────── -->
      <transition name="slide">
        <div v-if="writeupOpen"
          class="fixed inset-0 z-50 flex justify-end"
          style="background:rgba(0,0,0,0.5);"
          @click.self="writeupOpen = false">
          <div class="w-full max-w-xl h-full overflow-y-auto flex flex-col"
            style="background:var(--card); border-left:1px solid var(--line);">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Write-up</p>
              <button @click="writeupOpen = false" class="text-slate-400 hover:text-white text-lg">✕</button>
            </div>
            <div class="p-6 flex-1">
              <table class="w-full text-xs mb-6" style="border-collapse:collapse;">
                <tbody>
                  <tr style="border-bottom:1px solid var(--line);">
                    <td class="py-2 pr-4 text-slate-400 font-medium w-40">Clients / Tranches</td>
                    <td class="py-2 text-white">{{ rows.length }}</td>
                  </tr>
                  <tr v-for="(row, ri) in rows" :key="ri" style="border-bottom:1px solid var(--line);">
                    <td class="py-2 pr-4 text-slate-400 font-medium">{{ row.client_name || 'Client ' + (ri + 1) }}</td>
                    <td class="py-2 text-white text-xs">
                      {{ row.invoice_tenor_days }}d · {{ row.spread_rate }}% spread · {{ paymentStructureLabel(row.payment_structure) }}
                      <span v-if="hasAccruedRevenue(row.payment_structure)" class="ml-1 text-yellow-400">⚠ Accrued</span>
                    </td>
                  </tr>
                </tbody>
              </table>
              <label class="text-xs text-slate-400 block mb-2">Narrative</label>
              <textarea v-model="writeupText" rows="8"
                class="w-full rounded-lg px-3 py-2 text-sm resize-none"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink); outline:none;"
                placeholder="Add notes about this projection…"></textarea>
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
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

const props = defineProps({
  company:         Object,
  study:           Object,
  revenueStreams:  Array,
  sectionStatuses: Object,
  savedRows:       Array,
  savedResults:    Array,
  gaMarginRF:      Array,
  cbeCorridor:     Array,
  cbeChanges:      Array,
})

// ── Flash ──────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(message, type = 'success') {
  flash.value = { message, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Status badge ───────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.reverse_factoring
  if (!s)                                        return 'bg-slate-700 text-slate-400'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation)                     return 'bg-amber-900 text-amber-300'
  if (s.is_saved)                                return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-slate-400'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.reverse_factoring
  if (!s)                                        return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Calendar ───────────────────────────────────────────────────────────────────
const monthNames   = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
const monthIndexes = computed(() => Array.from({ length: totalMonths.value }, (_, i) => i))

// ── CBE at month 0 (for display only) ─────────────────────────────────────────
const cbeAtMonth0 = computed(() =>
  (parseFloat(props.cbeCorridor?.[0] ?? 22) + parseFloat(props.cbeChanges?.[0] ?? 0)).toFixed(2)
)

// ── Payment structure helpers ──────────────────────────────────────────────────
// Structures that require accrued revenue account (interest NOT collected monthly)
const ACCRUED_STRUCTURES = new Set([
  'q_interest_q_installment',
  'q_interest_s_installment',
  's_interest_s_installment',
])

function hasAccruedRevenue(ps) {
  return ACCRUED_STRUCTURES.has(ps)
}

// Map payment_structure → { interest_interval, installment_interval }
const STRUCTURE_MAP = {
  m_interest_m_installment: { interest: 'monthly',     installment: 'monthly'     },
  m_interest_q_installment: { interest: 'monthly',     installment: 'quarterly'   },
  q_interest_q_installment: { interest: 'quarterly',   installment: 'quarterly'   },
  m_interest_s_installment: { interest: 'monthly',     installment: 'semi_annual' },
  q_interest_s_installment: { interest: 'quarterly',   installment: 'semi_annual' },
  s_interest_s_installment: { interest: 'semi_annual', installment: 'semi_annual' },
}

const STRUCTURE_LABELS = {
  m_interest_m_installment: 'Monthly Interest + Monthly Installment',
  m_interest_q_installment: 'Monthly Interest + Quarterly Installment',
  q_interest_q_installment: 'Quarterly Interest + Quarterly Installment',
  m_interest_s_installment: 'Monthly Interest + Semi-annual Installment',
  q_interest_s_installment: 'Quarterly Interest + Semi-annual Installment',
  s_interest_s_installment: 'Semi-annual Interest + Semi-annual Installment',
}

function paymentStructureLabel(ps) {
  return STRUCTURE_LABELS[ps] ?? ps
}

// ── Helpers ────────────────────────────────────────────────────────────────────
function effectiveRate(row) {
  const cbe = parseFloat(props.cbeCorridor?.[0] ?? 22) + parseFloat(props.cbeChanges?.[0] ?? 0)
  return (cbe + parseFloat(row.spread_rate || 0)).toFixed(2)
}

// ── Loan Report ────────────────────────────────────────────────────────────────
const reportOpen         = ref(false)
const reportLoading      = ref(false)
const reportData         = ref(null)
const reportLoans        = computed(() => reportData.value?.loans ?? [])
const expandedReportRows = ref(new Set())

async function openLoanReport() {
  reportLoading.value = true
  try {
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/reverse-factoring/report`
    const res = await fetch(url, { method: 'GET', headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
    if (!res.ok) throw new Error(`Server error ${res.status}`)
    const contentType = res.headers.get('content-type') ?? ''
    if (!contentType.includes('application/json')) {
      const text = await res.text()
      throw new Error('Not JSON: ' + text.slice(0, 150))
    }
    const json = await res.json()
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) { showFlash('No disbursements found. Save and Calculate first.', 'error'); return }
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
  if (s.has(li)) s.delete(li); else s.add(li)
  expandedReportRows.value = s
}

function scheduleRowStyle(loan, si) {
  const c = loan.client_schedule?.[si]
  const b = loan.bank_schedule?.[si]
  const rowType = c?.row_type ?? b?.row_type ?? ''
  if (rowType === 'disbursement') return 'background:#0a1f0a; border-bottom:1px solid #1e3a5a;'
  if (c?.is_adjusted || b?.is_adjusted) return 'background:#0a1f14; border-bottom:1px solid #1e3a5a;'
  return si % 2 === 0
    ? 'background:#0b1323; border-bottom:1px solid #0f2040;'
    : 'background:#08101c; border-bottom:1px solid #0f2040;'
}

function schedCellStyle(row, side) {
  if (row?.row_type === 'disbursement') return side === 'client'
    ? 'color:#4ade80; font-weight:600; background:rgba(13,30,56,0.4);'
    : 'color:#4ade80; font-weight:600; background:rgba(13,30,32,0.4);'
  return side === 'client'
    ? 'color:#94a3b8; background:rgba(13,30,56,0.4);'
    : 'color:#94a3b8; background:rgba(13,30,32,0.4);'
}

// ── Write-up ───────────────────────────────────────────────────────────────────
const sections = reactive({ volume: true, adminFee: true, funding: true, results: true })

// ── Global rates (Section 3) ───────────────────────────────────────────────────
const globalRateRows = [
  { key: 'admin_fee', label: 'Administration Fee Rate (% pa)' },
  { key: 'ecl_rate',  label: 'Expected Credit Loss Rate (% pa)' },
]
const globalRates = reactive({
  admin_fee: Array.from({ length: totalMonths.value }, () => 1),
  ecl_rate:  Array.from({ length: totalMonths.value }, () => 1),
})
function fillGlobalFrom(key, fromIdx) {
  const val = globalRates[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) globalRates[key][i] = val
}

// ── Funding (Section 4) ────────────────────────────────────────────────────────
const funding = reactive({
  equity_pct: Array.from({ length: totalMonths.value }, () => 20),
  loans_pct:  Array.from({ length: totalMonths.value }, () => 80),
  loans_rate: Array.from({ length: totalMonths.value }, (_, i) =>
    parseFloat(props.gaMarginRF?.[i] ?? 22)
  ),
})
function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    funding[key][i] = val
    if (key === 'equity_pct') funding.loans_pct[i]  = parseFloat((100 - val).toFixed(2))
    if (key === 'loans_pct')  funding.equity_pct[i] = parseFloat((100 - val).toFixed(2))
  }
}
function onEquityInput(mi) {
  const v = parseFloat(funding.equity_pct[mi]) || 0
  funding.loans_pct[mi] = parseFloat((100 - v).toFixed(2))
}
function onLoansInput(mi) {
  const v = parseFloat(funding.loans_pct[mi]) || 0
  funding.equity_pct[mi] = parseFloat((100 - v).toFixed(2))
}

// ── Disbursement helpers ───────────────────────────────────────────────────────
// Round 2 (as Vero, whose pages show the operation months only): nothing is lent before the operation start, so those
// months are locked here, sent as 0, and refused by the server (App\Support\OperationStart)
const operationStart = computed(() => operationStartIndex(props.study))
function beforeOperation(yr, mni) { return flatIdx(yr, mni) < operationStart.value }
function withoutMonthsBeforeOperation(list) { return (list ?? []).map((v, k) => (k < operationStart.value ? 0 : v)) }
function flatIdx(yr, mni) {
  return studyMonthIndex(props.study, yr, mni)
}
// the months of calendar year `yr` inside the study, [{ mn, mni, index }]
function monthsOf(yr) { return studyMonthsOfYear(props.study, yr) }
function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}
function equityValueYearTotal(yr) {
  let sum = 0
  for (const { index: mi } of monthsOf(yr)) {
    sum += totalDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100
  }
  return sum
}
function loansValueYearTotal(yr) {
  let sum = 0
  for (const { index: mi } of monthsOf(yr)) {
    sum += totalDisbursement(mi) * (funding.loans_pct[mi] || 0) / 100
  }
  return sum
}

// ── Rows ───────────────────────────────────────────────────────────────────────
let _uid = 1
let _rowCount = 0
const rows = ref([])

function blankRow() {
  _rowCount++
  return {
    _id:                _uid++,
    client_name:        'Client ' + _rowCount,
    tenor_months:       12,
    spread_rate:        2,
    payment_structure:  'm_interest_m_installment',
    monthly_amounts:    Array.from({ length: totalMonths.value }, () => 0),
  }
}

function restoreRow(r) {
  // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js)
  const monthly = restoreSeries(r.portfolio_by_year, totalMonths.value, 0, { extend: 'default' })

  if (r === props.savedRows?.[0]) {
    if (Array.isArray(r.funding_equity_pct))
      funding.equity_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_equity_pct, totalMonths.value, 20))
    if (Array.isArray(r.funding_loans_pct))
      funding.loans_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_loans_pct, totalMonths.value, 80))
    if (Array.isArray(r.funding_loans_rate))
      funding.loans_rate.splice(0, totalMonths.value, ...restoreSeries(r.funding_loans_rate, totalMonths.value, 22))
    if (Array.isArray(r.admin_fee_monthly))
      globalRates.admin_fee.splice(0, totalMonths.value, ...restoreSeries(r.admin_fee_monthly, totalMonths.value, 1))
    if (Array.isArray(r.ecl_rate_monthly))
      globalRates.ecl_rate.splice(0, totalMonths.value, ...restoreSeries(r.ecl_rate_monthly, totalMonths.value, 1))
  }

  _rowCount++
  return {
    _id:               _uid++,
    client_name:       r.client_name       ?? 'Client ' + _rowCount,
    tenor_months:      r.tenor_months      ?? 12,
    spread_rate:       r.spread_rate       ?? 2,
    payment_structure: r.payment_structure ?? 'm_interest_m_installment',
    monthly_amounts:   monthly,
  }
}

rows.value = props.savedRows?.length
  ? props.savedRows.map(restoreRow)
  : [blankRow()]

function addRow()     { rows.value.push(blankRow()) }
function removeRow(i) { rows.value.splice(i, 1) }

const expandedRow = ref(-1)
function toggleExpand(ri) {
  expandedRow.value = expandedRow.value === ri ? -1 : ri
}

// ── Monthly amount helpers ─────────────────────────────────────────────────────
function getAmt(ri, yr, mni) {
  return rows.value[ri].monthly_amounts[flatIdx(yr, mni)] || 0
}
function setAmt(ri, yr, mni, rawVal) {
  rows.value[ri].monthly_amounts[flatIdx(yr, mni)] = parseFloat(String(rawVal).replace(/,/g, '')) || 0
}
function repeatInYear(ri, yr, mni) {
  const val  = getAmt(ri, yr, mni)
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].monthly_amounts[index] = val
}
function yearTotal(ri, yr) {
  let sum = 0
  for (const { index } of monthsOf(yr)) sum += rows.value[ri].monthly_amounts[index] || 0
  return sum
}
function getAmtDisplay(ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  return v === 0 ? '' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}
function onAmtFocus(event, ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : String(v)
  event.target.select()
}
function onAmtBlur(event, ri, yr, mni) {
  setAmt(ri, yr, mni, event.target.value)
  const v = getAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Results ────────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])
const resultMetrics = [
  { key: 'new_disbursements',     label: 'New Invoice Volume (EGP)',       highlight: false, negative: false },
  { key: 'outstanding_portfolio', label: 'Outstanding Portfolio (EGP)',    highlight: false, negative: false },
  { key: 'interest_income',       label: 'Discount Fee Income (EGP)',      highlight: false, negative: false },
  { key: 'accrued_revenue',       label: 'Accrued Revenue (EGP)',          highlight: true,  negative: false },
  { key: 'accrued_expense',       label: 'Accrued Expense (EGP)',          highlight: false, negative: true  },
  { key: 'admin_fee_income',      label: 'Admin Fee Income (EGP)',         highlight: false, negative: false },
  { key: 'ecl_provision',         label: 'ECL Provision (EGP)',            highlight: false, negative: false },
  { key: 'active_contracts',      label: 'Active Contracts',               highlight: false, negative: false },
]

function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Write-up ───────────────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref('')

// ── Save & Next — dynamic, Securitization forced last ─────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'reverse_factoring', props.company.id, props.study.id))

// ── Build payload ──────────────────────────────────────────────────────────────
function buildPayload() {
  return {
    rows: rows.value.map(r => ({
      client_name:        r.client_name,
      tenor_months:       r.tenor_months,
      spread_rate:        r.spread_rate,
      payment_structure:  r.payment_structure,
      portfolio_by_year: withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
      admin_fee_monthly:  [...globalRates.admin_fee],
      ecl_rate_monthly:   [...globalRates.ecl_rate],
      funding_equity_pct: [...funding.equity_pct],
      funding_loans_pct:  [...funding.loans_pct],
      funding_loans_rate: [...funding.loans_rate],
    })),
  }
}

// ── Save ───────────────────────────────────────────────────────────────────────
const saving = ref(false)
function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/reverse-factoring`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash('Reverse Factoring rows saved successfully.') },
      onError:   () => { saving.value = false; showFlash('Save failed. Please try again.', 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Save & Next ────────────────────────────────────────────────────────────────
const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/reverse-factoring`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => { savingAndNext.value = false; router.visit(nextStream.value.url) },
      onError:   () => { savingAndNext.value = false; showFlash('Save failed — please try again.', 'error') },
      onFinish:  () => { savingAndNext.value = false },
    }
  )
}

// ── Calculate ──────────────────────────────────────────────────────────────────
const calculating = ref(false)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/reverse-factoring/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => { calculating.value = false; showFlash('Reverse Factoring calculated successfully.') },
      onError:   () => { calculating.value = false; showFlash('Calculation failed. Save rows first.', 'error') },
      onFinish:  () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.cell-input {
  background: var(--blue-soft);
  border: 1px solid var(--line);
  border-radius: 4px;
  color: var(--ink);
  font-size: 0.75rem;
  padding: 3px 6px;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus { border-color: #3b82f6; }

.cell-select {
  background: var(--blue-soft);
  border: 1px solid var(--line);
  border-radius: 4px;
  color: var(--ink);
  font-size: 0.75rem;
  padding: 3px 6px;
  outline: none;
}
.cell-select:focus { border-color: #3b82f6; }

.amt-input {
  width: 88px;
  text-align: right;
  background: var(--blue-soft);
  border: 1px solid var(--line);
  border-radius: 4px;
  color: var(--ink);
  font-size: 0.72rem;
  padding: 3px 5px;
  outline: none;
  font-variant-numeric: tabular-nums;
}
.amt-input:focus { border-color: #3b82f6; background: var(--blue-soft); }

.slide-enter-active, .slide-leave-active {
  transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.slide-enter-from, .slide-leave-to {
  transform: translateX(100%);
}
</style>