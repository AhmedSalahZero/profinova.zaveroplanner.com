<template>
  <Head :title="`Direct Factoring — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="direct_factoring" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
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
                <span class="text-xs font-normal uppercase tracking-widest text-blue-400">Direct Factoring Revenue Stream</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Direct Factoring Sales Projection</h1>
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

              <!-- Loan Report -->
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
              <button v-if="nextStream"
                @click="saveAndNext"
                :disabled="savingAndNext || saving"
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
                </template>
                <span class="text-xs font-normal opacity-60 ml-0.5">{{ nextStream.label }}</span>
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

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 1 — DIRECT FACTORING REVENUE STREAMS
        ═════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Direct Factoring Revenue Stream</p>
              <p class="text-xs text-slate-400 mt-0.5">Each row = one client / invoice category. Click <strong class="text-cyan-400">Portfolio ▾</strong> to enter monthly face-value amounts.</p>
            </div>
            <button @click="addRow"
              class="flex items-center gap-1.5 text-xs font-normal px-3 py-1.5 rounded-lg"
              style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Row
            </button>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="w-7 px-2 py-2 text-cyan-300">#</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-normal" style="min-width:160px;">Client /<br>Category</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-normal" style="min-width:140px;">Funding<br>Mode</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-normal" style="min-width:100px;">Invoice Tenor<br>(Days)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-normal" style="min-width:110px;">Discount Spread<br>% pa</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-normal" style="min-width:110px;">Portfolio ▾</th>
                  <th class="px-2 py-2 text-right text-cyan-300 font-normal" style="min-width:80px;">Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

                  <td class="px-2 py-2 text-center">
                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                      style="background:var(--blue-soft); color:var(--blue-ink);">{{ ri + 1 }}</span>
                  </td>

                  <td class="px-2 py-2">
                    <input type="text" v-model="row.investing_category"
                      class="cell-input w-full"
                      placeholder="e.g. FMCG Buyer"
                      @focus="$event.target.select()" />
                  </td>

                  <td class="px-2 py-2">
                    <select v-model="row.funding_mode" class="cell-select w-full">
                      <option value="bridge">Bridge Finance (MTL)</option>
                      <option value="oda">ODA Facility</option>
                    </select>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <select v-model.number="row.invoice_tenor_days" class="cell-select w-24">
                      <option v-for="d in tenorOptions" :key="d" :value="d">{{ d }} days</option>
                    </select>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <div class="relative inline-flex items-center">
                      <input type="number" step="0.01" min="0" v-model.number="row.spread_rate"
                        class="cell-input w-20 text-center pr-5" @focus="$event.target.select()" />
                      <span class="absolute right-1 text-slate-500 text-xs">%</span>
                    </div>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <button @click="scrollToPortfolio(ri)"
                      class="flex items-center gap-1 text-xs font-normal px-2.5 py-1.5 rounded-lg mx-auto"
                      style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
                      Portfolio ▾
                    </button>
                  </td>

                  <td class="px-2 py-2 text-right">
                    <button @click="removeRow(ri)"
                      class="text-xs px-2 py-1 rounded transition-colors"
                      style="color:var(--red-ink); background:rgba(239,68,68,0.08);"
                      @mouseenter="$event.target.style.background='rgba(239,68,68,0.2)'"
                      @mouseleave="$event.target.style.background='rgba(239,68,68,0.08)'">
                      ✕
                    </button>
                  </td>
                </tr>
                <tr v-if="rows.length === 0">
                  <td colspan="7" class="px-6 py-8 text-center text-slate-500 italic text-xs">
                    No rows yet — click <strong class="text-cyan-400">Add Row</strong> to begin.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 2 — INVOICE FACE VALUE MONTHLY (EGP)
        ═════════════════════════════════════════════════════════════════ -->
        <div ref="portfolioSection" id="monthly-projection" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Invoice Face Value Monthly (EGP)</p>
              <p class="text-xs text-slate-400 mt-0.5">Enter the gross invoice face-value per client per month. Click <strong class="text-cyan-400">•••</strong> below any cell to repeat that value to the end of the year.</p>
            </div>
          </div>

          <div v-if="rows.length === 0" class="px-6 py-8 text-slate-500 text-xs italic">
            Add rows in Section 1 first.
          </div>

          <div v-else class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1200px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-normal" style="min-width:160px; position:sticky; left:0; background:var(--surface-2); z-index:2;">Client</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`fv-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal min-w-[120px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="text-center px-2 py-2 font-normal min-w-[90px] text-xs"
                      style="color:var(--green-ink); background:var(--card); border-left:1px solid var(--line);">
                      Y{{ yr - studyYears[0] + 1 }}<br><span style="color:var(--green-ink);">Total</span>
                    </th>
                  </template>
                  <th class="text-center px-2 py-2 font-normal min-w-[100px] text-xs"
                    style="color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                    Grand<br>Total
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="`fv-row-${ri}`"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 font-medium text-white text-xs"
                    style="position:sticky; left:0; z-index:1;"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    {{ row.investing_category || `Row ${ri + 1}` }}
                    <span class="ml-1 text-xs px-1 py-0.5 rounded font-bold"
                      :style="row.funding_mode === 'oda'
                        ? 'background:rgba(251,191,36,0.15); color:var(--amber-ink);'
                        : 'background:rgba(99,102,241,0.15); color:var(--blue-ink);'">
                      {{ row.funding_mode === 'oda' ? 'ODA' : 'Bridge' }}
                    </span>
                  </td>
                  <template v-for="yr in studyYears" :key="`fv-${yr}`">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`fv-${yr}-${mni}`" class="px-1 py-1 text-center">
                      <div class="flex flex-col items-center gap-0.5">
                        <input
                          :value="getAmtDisplay(ri, yr, mni)" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                          @focus="e => onAmtFocus(e, ri, yr, mni)"
                          @blur="e => onAmtBlur(e, ri, yr, mni)"
                          class="fv-cell text-center text-xs rounded px-1 py-1 transition-all duration-150"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none; min-width:66px;" />
                        <button @click="repeatFromMonth(ri, yr, mni)"
                          class="text-cyan-500 hover:text-cyan-300 font-bold leading-none"
                          style="font-size:0.85rem;"
                          title="Repeat this value to end of year">•••</button>
                      </div>
                    </td>
                    <td class="px-2 py-1 text-center font-normal font-normal text-xs"
                      style="color:var(--green-ink); background:var(--card); border-left:1px solid var(--line); vertical-align:middle;">
                      {{ fmtNum(yearTotal(ri, yr)) }}
                    </td>
                  </template>
                  <td class="px-2 py-2 text-center font-normal font-bold text-xs"
                    style="color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); vertical-align:middle;">
                    {{ fmtNum(row.face_value_monthly.reduce((s, v) => s + (v || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE (Global)
        ═════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Administration Fee Rate &amp; ECL Rate</p>
              <p class="text-xs text-slate-400 mt-0.5">Applied monthly across the entire Direct Factoring projection. Use <strong class="text-cyan-400">•••</strong> to repeat across the rest of the study.</p>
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
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal min-w-[64px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, ri) in globalRateRows" :key="ri"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 text-slate-300 font-medium">{{ gRow.label }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="relative inline-flex items-center">
                        <input type="number" step="0.01" min="0" max="100"
                          v-model.number="globalRates[gRow.key][mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillGlobalFrom(gRow.key, mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;"
                        title="Repeat to end of study">•••</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 4A — TABLE A: ODA-FUNDED PRODUCTS FUNDING STRUCTURE
             Only shown when at least one row has funding_mode === 'oda'
        ═════════════════════════════════════════════════════════════════ -->
        <div v-if="hasOdaRows" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest" style="color:var(--amber-ink);">
                Table A — ODA-Funded Products Funding Structure
              </p>
              <p class="text-xs text-slate-400 mt-0.5">
                For products funded by ODAs. ODA lending rate is from General Assumptions.
                <strong class="text-yellow-400">Equity % + ODA % must equal 100%.</strong>
                ODA interest = Net CBE rate + ODA Lending Rate.
              </p>
            </div>
            <button @click="sections.fundingOda = !sections.fundingOda"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--card); border:1px solid var(--line); color:var(--amber-ink);">
              {{ sections.fundingOda ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.fundingOda" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 font-normal w-72" style="color:var(--amber-ink);">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`oa-${yr}-${mn}`"
                      class="text-center px-1 py-2 font-normal min-w-[80px] text-xs" style="color:var(--amber-ink);">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>

                <!-- Row 1: Equity % (ODA table) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--blue-ink);">Equity Funding %</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="relative inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="fundingOda.equity_pct[mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--card); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()"
                          @input="onOdaEquityInput(mi)" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillOdaFundingFrom('equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>

                <!-- Row 2: ODA Funding % (auto = 100 - equity) -->
                <tr style="background:var(--card);">
                  <td class="px-3 py-2 font-normal" style="color:var(--amber-ink);">
                    ODA Funding %
                    <span class="ml-1 text-xs" style="color:var(--ink);">auto = 100 − Equity %</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-sm font-normal" style="color:var(--amber-ink);">
                      {{ parseFloat((100 - (fundingOda.equity_pct[mi] || 0)).toFixed(2)) }}%
                    </span>
                  </td>
                </tr>

                <!-- Row 3: ODA Lending Rate (read-only — change in General Assumptions) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-normal" style="color:var(--amber-ink);">
                    ODA Lending Rate (% pa)
                    <span class="ml-1 text-xs text-white">(Net CBE Corridor + ODA Margin from GA)</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-sm" style="color:var(--ink);">
                      {{ effectiveOdaRate(mi).toFixed(2) }}%
                    </span>
                  </td>
                </tr>

                <!-- Auto-calculated value rows -->
                <tr style="background:var(--surface-2); border-top:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                  <td class="px-3 py-2 text-white font-medium text-xs italic">Equity Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-sm">
                      {{ fmtNum(odaFaceValueTotal(mi) * (fundingOda.equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium text-xs italic" style="color:var(--amber-ink);">ODA Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-sm font-normal" style="color:var(--amber-ink);">
                      {{ fmtNum(odaFaceValueTotal(mi) * (100 - (fundingOda.equity_pct[mi] || 0)) / 100) }}
                    </span>
                  </td>
                </tr>

              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 4B — TABLE B: MTL / BANK-FUNDED PRODUCTS FUNDING STRUCTURE
             Only shown when at least one row has funding_mode === 'bridge'
        ═════════════════════════════════════════════════════════════════ -->
        <div v-if="hasBridgeRows" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">
                Table B — MTL / Bank-Funded Products Funding Structure
              </p>
              <p class="text-xs text-slate-400 mt-0.5">
                For products funded by Bank MTLs. Bank lending rate = CBE Corridor + Margin (from GA).
                <strong class="text-emerald-400">Equity % + Bank Debt % must equal 100%.</strong>
              </p>
            </div>
            <button @click="sections.fundingBridge = !sections.fundingBridge"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.fundingBridge ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.fundingBridge" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-normal w-72">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`bf-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-normal min-w-[80px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>

                <!-- Row 1: Equity % (Bridge table) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--blue-ink);">Equity Funding %</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="relative inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="fundingBridge.equity_pct[mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()"
                          @input="onBridgeEquityInput(mi)" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillBridgeFundingFrom('equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>

                <!-- Row 2: Bank Debt % (auto = 100 - equity) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--green-ink);">
                    Bank Debt %
                    <span class="ml-1 text-xs" style="color:var(--ink);">auto = 100 − Equity %</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-sm " style="color:var(--green-ink);">
                      {{ parseFloat((100 - (fundingBridge.equity_pct[mi] || 0)).toFixed(2)) }}%
                    </span>
                  </td>
                </tr>

                <!-- Row 3: Bank MTL Lending Rate (read-only display from GA) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--green-ink);">
                    Bank MTL Lending Rate (% pa)
                    <span class="ml-1 text-xs text-white">(CBE Corridor + Margin from GA)</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-sm" style="color:var(--ink);">
                      {{ effectiveBridgeRate(mi).toFixed(2) }}%
                    </span>
                  </td>
                </tr>

                <!-- Auto-calculated value rows -->
                <tr style="background:var(--surface-2); border-top:1px solid var(--line);">
                  <td class="px-3 py-2 text-slate-400 font-medium text-xs italic">Equity Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-sm">
                      {{ fmtNum(bridgeFaceValueTotal(mi) * (fundingBridge.equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium text-xs italic" style="color:var(--green-ink);">Bank Debt Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-sm" style="color:var(--green-ink);">
                      {{ fmtNum(bridgeFaceValueTotal(mi) * (100 - (fundingBridge.equity_pct[mi] || 0)) / 100) }}
                    </span>
                  </td>
                </tr>

              </tbody>
            </table>
          </div>
        </div>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 5 — DIRECT FACTORING REVENUE PROJECTION BY CATEGORY
        ═════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">
                Direct Factoring Revenue Projection By Category
              </p>
              <p class="text-xs text-white mt-0.5">Aggregated monthly output from the calculation engine.</p>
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
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="text-center px-3 py-2 text-cyan-300 font-normal min-w-[90px]">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi"
                  :style="mi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 font-medium" :style="metric.labelStyle || 'color:var(--ink);'">
                    {{ metric.label }}
                    <span v-if="metric.badge" class="ml-1 text-xs opacity-60">{{ metric.badge }}</span>
                  </td>
                  <td v-for="(result, ri) in results" :key="ri" class="px-1 py-1 text-center">
                    <span class="text-white text-xs font-normal">
                      {{ metric.key === 'active_contracts' ? (result[metric.key] ?? '—') : fmtNum(result[metric.key]) }}
                    </span>
                  </td>
                  <td class="px-3 py-1 text-center">
                    <span class="text-cyan-400 text-xs  font-normal">
                      {{ metric.key === 'active_contracts' ? '—' : fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /body -->

      <!-- ════════════════════════════════════════════════════════════════
           LOAN REPORT SLIDE PANEL
      ═════════════════════════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 flex justify-end"
          style="background:rgba(0,0,0,0.65); z-index:9999;">

          <div class="absolute inset-0" @click="reportOpen = false"></div>

          <div class="relative h-full flex flex-col" style="width:min(98vw,1280px); background:var(--bg); border-left:2px solid var(--line); z-index:10000;">

            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-emerald-400 font-normal uppercase tracking-widest">Direct Factoring Loan Report</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursements — Client Invoice &amp; Bank Funding Loan</p>
                <p class="text-xs text-slate-400 mt-0.5">
                  {{ reportLoans.length }} loan(s) · Click a row to expand its full schedule
                </p>
              </div>
              <div class="flex items-center gap-3">
                <a :href="route('company.financial-studies.sales-projection.direct-factoring.report.export', { company: company.id, study: study.id })"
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

            <div class="flex-1 overflow-y-auto px-6 py-5">
              <div v-if="reportLoading" class="text-slate-400 text-sm py-10 text-center">Loading report…</div>
              <div v-else-if="reportError" class="text-red-400 text-sm py-6">{{ reportError }}</div>
              <div v-else-if="reportLoans.length === 0" class="text-slate-400 text-sm py-10 text-center">No disbursements found.</div>
              <div v-else>

                <!-- Summary Table -->
                <div class="overflow-x-auto mb-6">
                  <table class="w-full text-xs border border-slate-700 rounded-lg overflow-hidden" style="min-width:900px;">
                    <thead>
                      <tr style="background:var(--blue-soft); color:var(--ink);">
                        <th class="px-3 py-2 text-left">Client</th>
                        <th class="px-3 py-2 text-center">Month</th>
                        <th class="px-3 py-2 text-center">Tenor (d)</th>
                        <th class="px-3 py-2 text-right">Face Value</th>
                        <th class="px-3 py-2 text-right">Net Disbursed</th>
                        <th class="px-3 py-2 text-right">Discount Fee</th>
                        <th class="px-3 py-2 text-center">Client Rate %</th>
                        <th class="px-3 py-2 text-center">Funding</th>
                        <th class="px-3 py-2 text-right">Bank / ODA Principal</th>
                        <th class="px-3 py-2 text-center">Funding Rate %</th>
                        <th class="px-3 py-2 text-center">Details</th>
                      </tr>
                    </thead>
                    <tbody>
                      <template v-for="(loan, li) in reportLoans" :key="li">

                        <!-- ── Summary row — always clickable ── -->
                        <tr
                          class="cursor-pointer transition-colors"
                          :style="expandedLoans.has(li)
                            ? 'background:var(--blue-soft); border-left:3px solid #3b82f6;'
                            : (li % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')"
                          style="border-bottom:1px solid var(--line);"
                          @click="toggleLoanDetail(li)">
                          <td class="px-3 py-2 font-medium text-white">{{ loan.client_name }}</td>
                          <td class="px-3 py-2 text-center text-slate-300">{{ loan.disb_month_label }}</td>
                          <td class="px-3 py-2 text-center text-slate-300">{{ loan.tenor_days }}d</td>
                          <td class="px-3 py-2 text-right text-blue-300">{{ fmtNum(loan.client_face_value) }}</td>
                          <td class="px-3 py-2 text-right text-slate-200">{{ fmtNum(loan.client_net_disb) }}</td>
                          <td class="px-3 py-2 text-right text-emerald-400">{{ fmtNum(loan.client_discount_fee) }}</td>
                          <td class="px-3 py-2 text-center text-slate-300">{{ loan.client_rate_pct?.toFixed(2) }}%</td>
                          <td class="px-3 py-2 text-center">
                            <span
                              :class="loan.funding_mode === 'bridge' ? 'bg-indigo-900 text-indigo-200' : 'bg-yellow-900 text-yellow-200'"
                              class="px-2 py-0.5 rounded text-xs font-bold uppercase">
                              {{ loan.funding_mode === 'bridge' ? 'Bridge' : 'ODA' }}
                            </span>
                          </td>
                          <td class="px-3 py-2 text-right text-slate-200">{{ fmtNum(loan.bank_principal) }}</td>
                          <td class="px-3 py-2 text-center text-slate-300">{{ loan.bank_rate_pct?.toFixed(2) }}%</td>
                          <td class="px-3 py-2 text-center text-blue-400 font-bold text-sm select-none">
                            {{ expandedLoans.has(li) ? '▲' : '▼' }}
                          </td>
                        </tr>

                        <!-- ── Expanded detail panel (inline under summary row) ── -->
                        <tr v-if="expandedLoans.has(li)" :key="`detail-${li}`">
                          <td colspan="11" class="p-0" style="border-bottom:2px solid var(--line);">
                            <div style="background:var(--card);">

                              <!-- Panel header bar -->
                              <div class="px-5 py-2.5 flex items-center gap-3 text-xs font-bold"
                                style="background:var(--surface-2); border-bottom:1px solid var(--line); border-top:1px solid var(--line);">
                                <span style="color:var(--blue-ink);">{{ loan.client_name }}</span>
                                <span class="text-slate-500">·</span>
                                <span class="text-slate-400">{{ loan.disb_month_label }}</span>
                                <span class="text-slate-500">·</span>
                                <span
                                  :class="loan.funding_mode === 'bridge' ? 'bg-indigo-900 text-indigo-200' : 'bg-yellow-900 text-yellow-200'"
                                  class="px-2 py-0.5 rounded font-bold uppercase text-xs">
                                  {{ loan.funding_mode === 'bridge' ? 'Bridge Finance' : 'ODA Facility' }}
                                </span>
                              </div>

                              <!-- Two-column layout: CLIENT left | BANK/ODA right -->
                              <div class="flex gap-0" style="min-height:200px;">

                                <!-- ═══════════════════════════════════════
                                     LEFT — CLIENT INVOICE (NBFS side)
                                ═══════════════════════════════════════ -->
                                <div class="flex-1 border-r" style="border-color:var(--line);">
                                  <!-- Section label -->
                                  <div class="px-4 py-2 text-xs font-bold uppercase tracking-widest"
                                    style="background:var(--surface-2); border-bottom:1px solid var(--line); color:var(--blue-ink);">
                                    ▸ CLIENT INVOICE — Direct Factoring
                                  </div>

                                  <!-- Key metrics row -->
                                  <div class="grid grid-cols-3 gap-0" style="border-bottom:1px solid var(--line);">
                                    <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                      <p class="text-xs text-slate-500 mb-0.5">Face Value (EGP)</p>
                                      <p class="text-sm font-bold text-blue-300 font-normal">{{ fmtNum(loan.client_face_value) }}</p>
                                    </div>
                                    <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                      <p class="text-xs text-slate-500 mb-0.5">Net Disbursed (EGP)</p>
                                      <p class="text-sm font-bold text-white font-normal">{{ fmtNum(loan.client_net_disb) }}</p>
                                    </div>
                                    <div class="px-4 py-2.5">
                                      <p class="text-xs text-slate-500 mb-0.5">Discount Fee (EGP)</p>
                                      <p class="text-sm font-bold text-emerald-400 font-normal">{{ fmtNum(loan.client_discount_fee) }}</p>
                                    </div>
                                  </div>
                                  <div class="grid grid-cols-3 gap-0" style="border-bottom:1px solid var(--line);">
                                    <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                      <p class="text-xs text-slate-500 mb-0.5">Tenor</p>
                                      <p class="text-sm font-bold text-slate-200">{{ loan.tenor_days }} days</p>
                                    </div>
                                    <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                      <p class="text-xs text-slate-500 mb-0.5">CBE Rate</p>
                                      <p class="text-sm font-bold text-slate-200">{{ loan.client_cbe_pct?.toFixed(2) }}%</p>
                                    </div>
                                    <div class="px-4 py-2.5">
                                      <p class="text-xs text-slate-500 mb-0.5">Spread (Client Rate)</p>
                                      <p class="text-sm font-bold text-slate-200">
                                        {{ loan.client_spread_pct?.toFixed(2) }}%
                                        <span class="text-xs text-slate-500 font-normal ml-1">→ {{ loan.client_rate_pct?.toFixed(2) }}% total</span>
                                      </p>
                                    </div>
                                  </div>

                                  <!-- Deferred Revenue Amortisation schedule -->
                                  <div class="px-4 pt-3 pb-1">
                                    <p class="text-xs font-normal uppercase tracking-wider mb-2" style="color:var(--blue-ink);">
                                      Deferred Revenue Amortisation — Monthly P&amp;L Recognition
                                    </p>
                                    <table class="w-full text-xs">
                                      <thead>
                                        <tr style="background:var(--surface-2); color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); border-bottom:1px solid var(--line);">
                                          <th class="px-2 py-1.5 text-center">Period</th>
                                          <th class="px-2 py-1.5 text-center">Month</th>
                                          <th class="px-2 py-1.5 text-right">DR Recognised (EGP)</th>
                                          <th class="px-2 py-1.5 text-right">Cumulative (EGP)</th>
                                          <th class="px-2 py-1.5 text-right">Deferred Balance</th>
                                        </tr>
                                      </thead>
                                      <tbody>
                                        <!-- Earned from the purchase month, 30 days a month (the server's schedule, what Calculate books) -->
                                        <tr v-for="(cr, cri) in (loan.client_schedule || [])" :key="cri"
                                          :style="cri % 2 === 0 ? 'background:var(--card); border-bottom:1px solid var(--line);' : 'background:var(--card); border-bottom:1px solid var(--line);'">
                                          <td class="px-2 py-1.5 text-center" style="color:var(--mute);">{{ cri + 1 }}</td>
                                          <td class="px-2 py-1.5 text-center text-slate-400">{{ cr.month_label }}</td>
                                          <td class="px-2 py-1.5 text-right font-normal" style="color:var(--green-ink);">
                                            {{ fmtNum(cr.recognised) }}
                                          </td>
                                          <td class="px-2 py-1.5 text-right text-slate-300 font-normal">
                                            {{ fmtNum(cr.cumulative) }}
                                          </td>
                                          <td class="px-2 py-1.5 text-right font-normal"
                                            :style="cr.deferred_balance <= 0 ? 'color:var(--green-ink);' : 'color:var(--k5);'">
                                            {{ fmtNum(cr.deferred_balance) }}
                                          </td>
                                        </tr>
                                      </tbody>
                                    </table>
                                  </div>
                                </div>

                                <!-- ═══════════════════════════════════════
                                     RIGHT — BANK BRIDGE / ODA FUNDING
                                ═══════════════════════════════════════ -->
                                <div class="flex-1">

                                  <!-- BRIDGE: full amortisation schedule -->
                                  <template v-if="loan.funding_mode === 'bridge'">
                                    <div class="px-4 py-2 text-xs font-bold uppercase tracking-widest"
                                      style="background:var(--green-soft); border-bottom:1px solid var(--line); color:var(--green-ink);">
                                      ▸ BANK BRIDGE — Amortisation Schedule
                                    </div>
                                    <!-- Key metrics -->
                                    <div class="grid grid-cols-3 gap-0" style="border-bottom:1px solid var(--line);">
                                      <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                        <p class="text-xs text-slate-500 mb-0.5">Bank Principal (EGP)</p>
                                        <p class="text-sm font-bold text-emerald-300 font-normal">{{ fmtNum(loan.bank_principal) }}</p>
                                      </div>
                                      <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                        <p class="text-xs text-slate-500 mb-0.5">Bank Rate (CBE + Margin)</p>
                                        <p class="text-sm font-bold text-slate-200">{{ loan.bank_rate_pct?.toFixed(2) }}%</p>
                                      </div>
                                      <div class="px-4 py-2.5">
                                        <p class="text-xs text-slate-500 mb-0.5">Margin</p>
                                        <p class="text-sm font-bold text-slate-200">{{ loan.bank_margin_pct?.toFixed(2) }}%</p>
                                      </div>
                                    </div>
                                    <!-- Schedule table -->
                                    <div v-if="loan.bank_schedule?.length" class="px-4 pt-3 pb-1">
                                      <p class="text-xs font-normal uppercase tracking-wider mb-2" style="color:var(--green-ink);">
                                        Bank Bridge Loan — Variable Amortisation
                                      </p>
                                      <table class="w-full text-xs">
                                        <thead>
                                          <tr style="background:var(--card); color:var(--green-ink); border-bottom:1px solid var(--line);">
                                            <th class="px-2 py-1.5 text-center">Period</th>
                                            <th class="px-2 py-1.5 text-center">Date</th>
                                            <th class="px-2 py-1.5 text-center">Days</th>
                                            <th class="px-2 py-1.5 text-right">Opening Bal</th>
                                            <th class="px-2 py-1.5 text-right">Interest</th>
                                            <th class="px-2 py-1.5 text-right">Installment</th>
                                            <th class="px-2 py-1.5 text-right">Principal</th>
                                            <th class="px-2 py-1.5 text-right">Closing Bal</th>
                                          </tr>
                                        </thead>
                                        <tbody>
                                          <tr v-for="(sRow, sri) in loan.bank_schedule" :key="sri"
                                            :style="sRow.row_type === 'disbursement'
                                              ? 'background:var(--green-soft); border-bottom:1px solid var(--line);'
                                              : (sri % 2 === 0 ? 'background:var(--card); border-bottom:1px solid var(--line);' : 'background:var(--card); border-bottom:1px solid var(--line);')">
                                            <td class="px-2 py-1.5 text-center"
                                              :style="sRow.row_type === 'disbursement' ? 'color:var(--green-ink);' : 'color:var(--mute);'">
                                              {{ sRow.period }}
                                            </td>
                                            <td class="px-2 py-1.5 text-center text-slate-400">{{ sRow.date || sRow.period_end || '—' }}</td>
                                            <td class="px-2 py-1.5 text-center text-slate-500">{{ sRow.days ?? '—' }}</td>
                                            <td class="px-2 py-1.5 text-right text-slate-200 font-normal">{{ fmtNum(sRow.opening_balance) }}</td>
                                            <td class="px-2 py-1.5 text-right font-normal"
                                              :style="sRow.row_type === 'disbursement' ? 'color:var(--faint);' : 'color:var(--green-ink);'">
                                              {{ fmtNum(sRow.interest ?? sRow.interest_payment) }}
                                            </td>
                                            <td class="px-2 py-1.5 text-right text-slate-200 font-normal">{{ fmtNum(sRow.installment) }}</td>
                                            <td class="px-2 py-1.5 text-right text-blue-300 font-normal">{{ fmtNum(sRow.principal) }}</td>
                                            <td class="px-2 py-1.5 text-right text-slate-200 font-normal">{{ fmtNum(sRow.closing_balance) }}</td>
                                          </tr>
                                        </tbody>
                                      </table>
                                    </div>
                                    <div v-else class="px-4 py-6 text-xs text-amber-400">
                                      ⚠ Bank schedule could not be generated for this disbursement.
                                    </div>
                                  </template>

                                  <!-- ODA: simple interest summary (no amortisation table) -->
                                  <template v-else>
                                    <div class="px-4 py-2 text-xs font-bold uppercase tracking-widest"
                                      style="background:var(--card); border-bottom:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);">
                                      ▸ ODA FACILITY — Simple Interest (Revolving)
                                    </div>
                                    <div class="grid grid-cols-2 gap-0" style="border-bottom:1px solid var(--line);">
                                      <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                        <p class="text-xs text-slate-500 mb-0.5">ODA Principal (EGP)</p>
                                        <p class="text-sm font-bold font-normal" style="color:var(--amber-ink);">{{ fmtNum(loan.bank_principal) }}</p>
                                      </div>
                                      <div class="px-4 py-2.5">
                                        <p class="text-xs text-slate-500 mb-0.5">Effective Rate (CBE + ODA Rate)</p>
                                        <p class="text-sm font-bold text-slate-200">{{ loan.bank_rate_pct?.toFixed(2) }}%</p>
                                      </div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-0" style="border-bottom:1px solid var(--line);">
                                      <div class="px-4 py-2.5 border-r" style="border-color:var(--line);">
                                        <p class="text-xs text-slate-500 mb-0.5">ODA Lending Rate (margin)</p>
                                        <p class="text-sm font-bold text-slate-200">{{ loan.bank_margin_pct?.toFixed(2) }}%</p>
                                      </div>
                                      <div class="px-4 py-2.5">
                                        <p class="text-xs text-slate-500 mb-0.5">Term</p>
                                        <p class="text-sm font-bold text-slate-200">{{ loan.tenor_days }} days ({{ loan.term_months }} months)</p>
                                      </div>
                                    </div>
                                    <div class="px-4 py-4">
                                      <p class="text-xs text-slate-400 leading-relaxed">
                                        ODA facilities use <strong class="text-yellow-300">simple revolving interest</strong>:
                                        interest is calculated each month as
                                        <span class="font-normal text-yellow-300">Principal × (CBE + ODA Rate) × Days / 360</span>.
                                        No amortisation schedule is generated — the full ODA principal is repaid when the invoice is collected.
                                      </p>
                                    </div>
                                  </template>

                                </div><!-- /right panel -->
                              </div><!-- /two-column -->
                            </div>
                          </td>
                        </tr>

                      </template>
                    </tbody>
                  </table>
                </div>

              </div>
            </div>
          </div>
        </div>
      </transition>

      <!-- ════════════════════════════════════════════════════════════════
           WRITE-UP SLIDE PANEL
      ═════════════════════════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="writeupOpen" class="fixed inset-0 flex justify-end"
          style="background:rgba(0,0,0,0.55); z-index:9999;">
          <div class="absolute inset-0" @click="writeupOpen = false"></div>
          <div class="relative h-full flex flex-col overflow-y-auto"
            style="width:min(98vw,520px); background:var(--bg); border-left:2px solid var(--line); z-index:10000;">

            <div class="px-6 py-4 flex-shrink-0" style="border-bottom:1px solid var(--line);">
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400">Write-up</p>
              <p class="text-sm font-bold text-white mt-0.5">Direct Factoring — {{ study.name }}</p>
            </div>

            <div class="px-6 py-5 flex-1">
              <p class="text-xs font-normal uppercase tracking-widest text-blue-400 mb-3">Portfolio Summary</p>
              <table class="w-full text-xs mb-5" style="border-collapse:collapse;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 text-cyan-300">Client</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Funding</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Tenor (d)</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Spread %</th>
                    <th class="text-right px-3 py-2 text-cyan-300">Total Face Value</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="ri"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-3 py-2 text-white">{{ row.investing_category || 'Row ' + (ri+1) }}</td>
                    <td class="px-2 py-2 text-center">
                      <span :class="row.funding_mode === 'oda' ? 'bg-yellow-900 text-yellow-200' : 'bg-indigo-900 text-indigo-200'"
                        class="px-1.5 py-0.5 rounded text-xs font-bold uppercase">
                        {{ row.funding_mode === 'oda' ? 'ODA' : 'Bridge' }}
                      </span>
                    </td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.invoice_tenor_days }}d</td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.spread_rate }}%</td>
                    <td class="px-3 py-2 text-right text-cyan-400 font-normal">
                      {{ fmtNum(row.face_value_monthly.reduce((s, v) => s + (v || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>

              <div v-if="results.length > 0" class="mb-5">
                <p class="text-xs font-normal uppercase tracking-widest text-blue-400 mb-3">Key Totals</p>
                <div class="grid grid-cols-2 gap-3">
                  <div v-for="m in resultMetrics.filter(x => x.key !== 'active_contracts')" :key="m.key"
                    class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                    <p class="text-xs text-slate-400 mb-1">{{ m.label }}</p>
                    <p class="text-sm font-bold text-white">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[m.key]) || 0), 0)) }}
                    </p>
                  </div>
                </div>
              </div>

              <p class="text-xs font-normal uppercase tracking-widest text-blue-400 mb-2">Narrative Notes</p>
              <textarea v-model="writeupText" rows="8"
                placeholder="Add commentary about client concentrations, invoice quality, expected factoring performance and funding mix…"
                class="w-full rounded-lg px-3 py-2 text-sm resize-y"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink); outline:none;">
              </textarea>
            </div>

            <div class="px-6 py-4" style="border-top:1px solid var(--line);">
              <button @click="writeupOpen = false"
                class="w-full text-white text-sm font-normal py-2 rounded-lg"
                style="background:#1d4ed8;">Done</button>
            </div>
          </div>
        </div>
      </transition>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, nextTick } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:         Object,
  study:           Object,
  revenueStreams:  { type: Array,  default: () => [] },
  sectionStatuses: { type: Object, default: () => ({}) },
  savedRows:       { type: Array,  default: () => [] },
  savedResults:    { type: Array,  default: () => [] },
  cbeCorridor:     { type: Array,  default: () => [] },
  cbeChanges:      { type: Array,  default: () => [] },
  gaMarginDF:      { type: Array,  default: () => [] },
  gaOdaRate:       { type: Array,  default: () => [] },
})

// ── Flash ─────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(message, type = 'success') {
  flash.value = { message, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.direct_factoring
  if (!s)                                        return 'bg-slate-700 text-slate-400'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation)                     return 'bg-amber-900 text-amber-300'
  if (s.is_saved)                                return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-slate-400'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.direct_factoring
  if (!s)                                        return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Constants ─────────────────────────────────────────────────────────────────
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const tenorOptions = [30, 45, 60, 90, 120, 150, 180, 270, 360]

// ── Study calendar ────────────────────────────────────────────────────────────
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
const monthIndexes = computed(() => Array.from({ length: totalMonths.value }, (_, i) => i))

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({
  adminFee:     true,
  fundingOda:   true,
  fundingBridge: true,
  results:      true,
})

// ── Global rates (Section 3) ──────────────────────────────────────────────────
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

// ── Funding structure — ODA (Table A) ─────────────────────────────────────────
// equity_pct is editable; oda_pct = 100 - equity_pct (computed on the fly)
// oda_rate is editable (ODA lending rate added to CBE net rate for interest)
const fundingOda = reactive({
  equity_pct: Array.from({ length: totalMonths.value }, () => 20),
  oda_rate:   Array.from({ length: totalMonths.value }, () => 5),
})

// Live complement: whenever equity_pct[mi] changes, oda_pct is just 100-equity
// (no stored oda_pct array needed — it is always derived in the template)
function onOdaEquityInput(mi) {
  // Clamp to 0-100
  fundingOda.equity_pct[mi] = Math.min(100, Math.max(0, fundingOda.equity_pct[mi] || 0))
}

function fillOdaFundingFrom(key, fromIdx) {
  const val = fundingOda[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    fundingOda[key][i] = val
  }
}

// ── Funding structure — Bridge (Table B) ──────────────────────────────────────
// equity_pct is editable; loans_pct = 100 - equity_pct (computed on the fly)
// loans_rate is derived from GA (CBE corridor + margin) — display only
const fundingBridge = reactive({
  equity_pct: Array.from({ length: totalMonths.value }, () => 20),
})

function onBridgeEquityInput(mi) {
  fundingBridge.equity_pct[mi] = Math.min(100, Math.max(0, fundingBridge.equity_pct[mi] || 0))
}

function fillBridgeFundingFrom(key, fromIdx) {
  const val = fundingBridge[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    fundingBridge[key][i] = val
  }
}

// Effective bridge lending rate per month (CBE corridor + GA margin) — display only
function effectiveBridgeRate(mi) {
  const corridor = parseFloat(props.cbeCorridor[mi] ?? 22)
  const change   = parseFloat(props.cbeChanges[mi]  ?? 0)
  const margin   = parseFloat(props.gaMarginDF[mi]  ?? 2)
  return corridor + change + margin
}

// Effective ODA lending rate per month (Net CBE corridor + ODA margin from GA) — display only
function effectiveOdaRate(mi) {
  const corridor = parseFloat(props.cbeCorridor[mi] ?? 22)
  const change   = parseFloat(props.cbeChanges[mi]  ?? 0)
  const margin   = parseFloat(props.gaOdaRate[mi]   ?? 5)
  return corridor + change + margin
}

// ── Initialise from GA defaults ───────────────────────────────────────────────
if (Array.isArray(props.gaOdaRate) && props.gaOdaRate.length) {
  for (let i = 0; i < totalMonths.value; i++) {
    fundingOda.oda_rate[i] = parseFloat(props.gaOdaRate[i] ?? 5) || 5
  }
}

// ── Rows ──────────────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  const n = totalMonths.value
  return {
    _id:                _uid++,
    investing_category: '',
    funding_mode:       'bridge',
    invoice_tenor_days: 90,
    spread_rate:        0,
    face_value_monthly: Array(n).fill(0),
  }
}

function restoreRow(sr) {
  const n   = totalMonths.value
  // Saved values are kept even when the study's length changed; new months take the last saved rate
  // (resources/js/Utils/restoreSeries.js)
  const pad = (arr, def) => restoreSeries(arr, n, def)

  // Restore global rates and funding from first row
  if (sr === props.savedRows?.[0]) {
    if (Array.isArray(sr.admin_fee_monthly) && sr.admin_fee_monthly.length) {
      globalRates.admin_fee.splice(0, n, ...pad(sr.admin_fee_monthly, 1))
    }
    if (Array.isArray(sr.ecl_rate_monthly) && sr.ecl_rate_monthly.length) {
      globalRates.ecl_rate.splice(0, n, ...pad(sr.ecl_rate_monthly, 1))
    }
  }

  // Restore ODA funding from first ODA row encountered
  if (sr.funding_mode === 'oda' && !_odaRestored) {
    if (Array.isArray(sr.funding_equity_pct) && sr.funding_equity_pct.length) {
      fundingOda.equity_pct.splice(0, n, ...pad(sr.funding_equity_pct, 20))
    }
    if (Array.isArray(sr.funding_oda_rate) && sr.funding_oda_rate.length) {
      fundingOda.oda_rate.splice(0, n, ...pad(sr.funding_oda_rate, 5))
    }
    _odaRestored = true
  }

  // Restore Bridge funding from first Bridge row encountered
  if (sr.funding_mode === 'bridge' && !_bridgeRestored) {
    if (Array.isArray(sr.funding_equity_pct) && sr.funding_equity_pct.length) {
      fundingBridge.equity_pct.splice(0, n, ...pad(sr.funding_equity_pct, 20))
    }
    _bridgeRestored = true
  }

  return {
    _id:                _uid++,
    investing_category: sr.investing_category ?? '',
    funding_mode:       sr.funding_mode        ?? 'bridge',
    invoice_tenor_days: sr.invoice_tenor_days  ?? 90,
    spread_rate:        sr.spread_rate         ?? 0,
    // an amount, not a rate: the months after the last saved one are 0 (round 3: they took the last face value, so a
    // study made longer bought that invoice again every new month)
    face_value_monthly: restoreSeries(sr.face_value_monthly, n, 0, { extend: 'default' }),
  }
}

let _odaRestored    = false
let _bridgeRestored = false

const rows    = ref(props.savedRows?.length ? props.savedRows.map(restoreRow) : [])
const results = ref(props.savedResults ?? [])

// ── Conditional table visibility ──────────────────────────────────────────────
const hasOdaRows    = computed(() => rows.value.some(r => r.funding_mode === 'oda'))
const hasBridgeRows = computed(() => rows.value.some(r => r.funding_mode === 'bridge'))

// ── Face value totals per mode per month ──────────────────────────────────────
function odaFaceValueTotal(mi) {
  return rows.value
    .filter(r => r.funding_mode === 'oda')
    .reduce((s, r) => s + (r.face_value_monthly[mi] || 0), 0)
}
function bridgeFaceValueTotal(mi) {
  return rows.value
    .filter(r => r.funding_mode === 'bridge')
    .reduce((s, r) => s + (r.face_value_monthly[mi] || 0), 0)
}

// ── State flags ───────────────────────────────────────────────────────────────
const saving        = ref(false)
const savingAndNext = ref(false)
const calculating   = ref(false)
const errorMsg      = ref('')
const portfolioSection = ref(null)

// ── Write-up ──────────────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref('')

// ── Result metrics ────────────────────────────────────────────────────────────
const resultMetrics = [
  { key: 'new_face_value',          label: 'New Invoice Face Value' },
  { key: 'new_disbursements',       label: 'Net Disbursements',            labelStyle: 'color:#93c5fd;' },
  { key: 'outstanding_portfolio',   label: 'Outstanding Invoice Portfolio' },
  { key: 'discount_fee_recognised', label: 'Discount Fee Recognised (P&L)', labelStyle: 'color:#34d399;', badge: '↑ Revenue' },
  { key: 'corridor_adjustment',     label: 'Corridor Rate Adjustment',      labelStyle: 'color:#fbbf24;', badge: '⚡ Same-month' },
  { key: 'deferred_revenue',        label: 'Deferred Revenue (Liability)',  labelStyle: 'color:#e879f9;', badge: '⚠ Balance Sheet' },
  { key: 'admin_fee_income',        label: 'Admin Fee Income' },
  { key: 'ecl_provision',           label: 'ECL Provision' },
  { key: 'bank_interest_expense',   label: 'Bank / ODA Interest Expense',  labelStyle: 'color:#f87171;', badge: '↓ Cost' },
  { key: 'active_contracts',        label: 'Active Invoices' },
]

// ── Format helpers ────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Amount helpers ────────────────────────────────────────────────────────────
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
function getAmt(ri, yr, mni) {
  return rows.value[ri].face_value_monthly[flatIdx(yr, mni)] || 0
}
function setAmt(ri, yr, mni, rawVal) {
  const cleaned = String(rawVal).replace(/,/g, '').trim()
  rows.value[ri].face_value_monthly[flatIdx(yr, mni)] = parseFloat(cleaned) || 0
}
function getAmtDisplay(ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  if (v === 0) return ''
  return v.toLocaleString('en-US', { maximumFractionDigits: 0 })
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
function repeatFromMonth(ri, yr, mni) {
  const val  = getAmt(ri, yr, mni)
  for (const { mni: m, index } of monthsOf(yr)) if (m > mni) rows.value[ri].face_value_monthly[index] = val
}
function yearTotal(ri, yr) {
  let sum = 0
  for (const { index } of monthsOf(yr)) sum += rows.value[ri].face_value_monthly[index] || 0
  return sum
}

// ── Row helpers ───────────────────────────────────────────────────────────────
function addRow()     { rows.value.push(blankRow()) }
function removeRow(i) { rows.value.splice(i, 1) }
function scrollToPortfolio() {
  nextTick(() => {
    document.getElementById('monthly-projection')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  })
}

// ── Build payload ─────────────────────────────────────────────────────────────
function buildPayload() {
  return rows.value.map(r => {
    const isOda = r.funding_mode === 'oda'
    const equityPct  = isOda ? [...fundingOda.equity_pct]   : [...fundingBridge.equity_pct]
    // Complement arrays — derived from equity
    const debtPct    = equityPct.map(e => parseFloat((100 - e).toFixed(2)))

    return {
      investing_category:  r.investing_category,
      funding_mode:        r.funding_mode,
      invoice_tenor_days:  r.invoice_tenor_days,
      spread_rate:         r.spread_rate,
      face_value_monthly: withoutMonthsBeforeOperation(r.face_value_monthly),   // the months before the operation start are 0
      admin_fee_monthly:   [...globalRates.admin_fee],
      ecl_rate_monthly:    [...globalRates.ecl_rate],
      // Bridge fields
      funding_equity_pct:  equityPct,
      funding_loans_pct:   isOda ? Array(totalMonths.value).fill(0) : debtPct,
      funding_loans_rate:  isOda
        ? Array(totalMonths.value).fill(0)
        : monthIndexes.value.map(mi => effectiveBridgeRate(mi)),
      // ODA fields
      funding_oda_pct:     isOda ? debtPct : Array(totalMonths.value).fill(0),
      funding_oda_rate:    isOda ? [...fundingOda.oda_rate] : Array(totalMonths.value).fill(0),
    }
  })
}

// ── Save ──────────────────────────────────────────────────────────────────────
function saveRows() {
  saving.value = true
  router.post(
    route('company.financial-studies.sales-projection.direct-factoring.save', {
      company: props.company.id,
      study:   props.study.id,
    }),
    { rows: buildPayload() },
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash('Direct Factoring rows saved successfully.') },
      onError:   () => { saving.value = false; showFlash('Save failed. Please try again.', 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Calculate ─────────────────────────────────────────────────────────────────
const calculateMsg = ref('')
function calculate() {
  calculating.value = true
  router.post(
    route('company.financial-studies.sales-projection.direct-factoring.calculate', {
      company: props.company.id,
      study:   props.study.id,
    }),
    { rows: buildPayload() },
    {
      preserveScroll: false,
      preserveState:  false,
      onFinish:  () => { calculating.value = false },
      onError:   () => { calculating.value = false; showFlash('Calculation failed. Please try again.', 'error') },
      onSuccess: (page) => {
        results.value = page.props.savedResults ?? []
      },
    }
  )
}

// ── Next stream ───────────────────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'direct_factoring', props.company.id, props.study.id))

// ── Save & Next ───────────────────────────────────────────────────────────────
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true

  router.post(
    route('company.financial-studies.sales-projection.direct-factoring.save', {
      company: props.company.id,
      study:   props.study.id,
    }),
    { rows: buildPayload() },
    {
      preserveScroll: false,
      preserveState:  false,
      onFinish:  () => { savingAndNext.value = false },
      onError:   () => { savingAndNext.value = false; showFlash('Save failed. Please try again.', 'error') },
      onSuccess: () => {
        router.get(nextStream.value.url)
      },
    }
  )
}

// ── Loan Report ───────────────────────────────────────────────────────────────
const reportOpen    = ref(false)
const reportLoading = ref(false)
const reportError   = ref('')
const reportLoans   = ref([])
const expandedLoans = ref(new Set())

async function openLoanReport() {
  reportLoading.value = true
  reportError.value   = ''
  reportLoans.value   = []
  expandedLoans.value = new Set()

  try {
    const url = route('company.financial-studies.sales-projection.direct-factoring.report', {
      company: props.company.id,
      study:   props.study.id,
    })
    const res = await fetch(url, {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
    if (!res.ok) throw new Error(`Server error ${res.status}`)
    const data = await res.json()
    if (data.error) throw new Error(data.error)
    if (!data.loans?.length) {
      showFlash('No disbursements found. Enter monthly amounts, Save, then Calculate first.', 'error')
      return
    }
    reportLoans.value = data.loans
    reportOpen.value  = true
  } catch (e) {
    reportError.value = 'Failed to load report: ' + e.message
    reportOpen.value  = true
  } finally {
    reportLoading.value = false
  }
}

function toggleLoanDetail(li) {
  const s = new Set(expandedLoans.value)
  s.has(li) ? s.delete(li) : s.add(li)
  expandedLoans.value = s
}
</script>

<style scoped>
.cell-input {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.375rem;
  padding: 0.25rem 0.375rem;
  font-size: 0.75rem;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus { border-color: #3b82f6; }

.cell-select {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.375rem;
  padding: 0.25rem 0.375rem;
  font-size: 0.75rem;
  outline: none;
}
.cell-select:focus { border-color: #3b82f6; }

.fv-cell {
  width: 120px;
}

.slide-enter-active,
.slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from,
.slide-leave-to    { transform: translateX(100%); }
</style>