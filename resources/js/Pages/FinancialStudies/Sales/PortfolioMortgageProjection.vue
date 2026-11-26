<template>
  <Head :title="`Portfolio Mortgage — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="portfolio_mortgage" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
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
                <span class="text-xs font-semibold uppercase tracking-widest text-amber-400">Portfolio Mortgage Revenue Stream</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Portfolio Mortgage Sales Projection</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Write-up -->
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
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
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Save & Next -->
              <button v-if="nextStream"
                @click="saveAndNext"
                :disabled="savingAndNext || saving"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid #6366f1; color:var(--blue-ink);">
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

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — PORTFOLIO MORTGAGE REVENUE STREAMS (row config)
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400">Portfolio Mortgage Revenue Streams</p>
              <p class="text-xs text-white mt-0.5">
                Each row = one purchased check portfolio. The monthly check grid (Section 2) is auto-calculated as
                <strong class="text-cyan-400">Total Face Value ÷ Tenor Months</strong>.
              </p>
            </div>
            <button @click="addRow"
              class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
              style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Portfolio
            </button>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:860px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="w-7 px-2 py-2 text-cyan-300">#</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:200px;">Portfolio Name</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:150px;">Total Face Value (EGP)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:100px;">Tenor (Months)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Spread Rate (%)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:130px;">Purchase Month</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:120px;">Check / Month (auto)</th>
                  <th class="px-2 py-2 text-right text-cyan-300 font-semibold" style="min-width:60px;"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

                  <!-- # -->
                  <td class="px-2 py-2 text-center">
                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                      style="background:var(--amber-soft); color:var(--amber-ink);">{{ ri + 1 }}</span>
                  </td>

                  <!-- Portfolio Name -->
                  <td class="px-2 py-2">
                    <input type="text" v-model="row.portfolio_name"
                      class="cell-input w-full"
                      placeholder="e.g. Residential Portfolio A"
                      @focus="$event.target.select()" />
                  </td>

                  <!-- Total Face Value -->
                  <td class="px-2 py-2 text-center">
                    <input
                      type="text"
                      :value="row._fvFocused ? row.total_face_value : fmtNumInput(row.total_face_value)"
                      @focus="row._fvFocused = true; $event.target.value = row.total_face_value || ''; $event.target.select()"
                      @blur="e => { row.total_face_value = parseFloat(String(e.target.value).replace(/,/g,'')) || 0; row._fvFocused = false; e.target.value = fmtNumInput(row.total_face_value) }"
                      @keydown.enter="$event.target.blur()"
                      class="cell-input w-36 text-right"
                      placeholder="60,000,000" />
                  </td>

                  <!-- Tenor Months -->
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                      class="cell-input w-16 text-center" @focus="$event.target.select()" />
                  </td>

                  <!-- Spread Rate -->
                  <td class="px-2 py-2 text-center">
                    <div class="inline-flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" max="20" v-model.number="row.spread_rate"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                      <span class="text-white">%</span>
                    </div>
                  </td>

                  <!-- Purchase Month (dropdown of study months) -->
                  <td class="px-2 py-2 text-center">
                    <select v-model.number="row.purchase_month" class="cell-select">
                      <option v-for="(lbl, idx) in monthLabels" :key="idx" :value="idx" :disabled="idx < operationStart"
                        :title="idx < operationStart ? beforeOperationTitle(study) : undefined">
                        {{ lbl }}
                      </option>
                    </select>
                  </td>

                  <!-- Check per month (auto) -->
                  <td class="px-2 py-2 text-center">
                    <span class="font-normal text-amber-400  text-xs">
                      {{ row.tenor_months > 0 ? fmtNum(row.total_face_value / row.tenor_months) : '—' }}
                    </span>
                  </td>

                  <!-- Delete -->
                  <td class="px-2 py-2 text-right">
                    <button @click="removeRow(ri)"
                      class="text-xs px-2 py-1 rounded-md"
                      style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                      ✕
                    </button>
                  </td>
                </tr>

                <tr v-if="rows.length === 0">
                  <td colspan="8" class="px-4 py-8 text-center text-white text-xs">
                    No portfolios added yet. Click <strong class="text-cyan-400">Add Portfolio</strong> to begin.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — MONTHLY CHECK SCHEDULE (read-only, auto-calculated)
        ═══════════════════════════════════════════════════════════════════ -->
        <div id="monthly-schedule" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid #f59e0b;">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400">
                Portfolio Mortgage — Monthly Check Maturity Schedule
              </p>
              <p class="text-xs text-white mt-0.5">
                Auto-calculated: each cell = <strong class="text-amber-400">Total Face Value ÷ Tenor</strong>.
                Checks are distributed starting from the month after purchase.
                <span class="text-white">Read-only — edit in Section 1.</span>
              </p>
            </div>
            <button @click="sections.schedule = !sections.schedule"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.schedule ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.schedule" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold sticky left-0 z-10"
                    style="background:var(--surface-2); min-width:180px;">Portfolio</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold"
                      style="min-width:90px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:90px; color:var(--green-ink); background:var(--green-soft); border-left:1px solid var(--line);">
                      {{ yr }}<br><span class="font-normal" style="color:var(--green-ink);">Total</span>
                    </th>
                  </template>
                  <th class="text-center px-2 py-2 font-semibold"
                    style="min-width:100px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                    Grand<br><span class="font-normal" style="color:var(--amber-ink);">Total</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

                  <td class="px-2 py-3 text-left font-medium sticky left-0 z-10"
                    style="min-width:180px; vertical-align:middle;"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <div class="flex items-start gap-2">
                      <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold flex-shrink-0 mt-0.5"
                        style="background:var(--amber-soft); color:var(--amber-ink);">{{ ri + 1 }}</span>
                      <div class="text-xs leading-tight">
                        <p class="text-white font-semibold">{{ row.portfolio_name || 'Portfolio ' + (ri + 1) }}</p>
                        <p class="text-white">{{ row.tenor_months }}M · {{ row.spread_rate }}% spread</p>
                        <p class="text-white">Purchased: {{ monthLabels[row.purchase_month] || '—' }}</p>
                      </div>
                    </div>
                  </td>

                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`"
                      class="px-1 py-2 text-center">
                      <span class="font-normal text-xs"
                        :style="checkAmount(row, yr, mni) > 0 ? 'color:var(--amber-ink);' : 'color:var(--faint);'">
                        {{ checkAmount(row, yr, mni) > 0 ? fmtNum(checkAmount(row, yr, mni)) : '—' }}
                      </span>
                    </td>
                    <td class="px-2 py-2 text-center font-normal "
                      style="background:var(--green-soft); border-left:1px solid var(--line); color:var(--green-ink); vertical-align:middle;">
                      {{ fmtNum(scheduleYearTotal(row, yr)) }}
                    </td>
                  </template>

                  <td class="px-2 py-2 text-center font-normal "
                    style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink); vertical-align:middle;">
                    {{ fmtNum(row.total_face_value) }}
                  </td>
                </tr>

                <tr v-if="rows.length === 0">
                  <td :colspan="2 + totalMonths + studyYears.length" class="px-4 py-6 text-center text-white text-xs">
                    Add a portfolio in Section 1 to see the check schedule.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400">Administration Fee Rate &amp; ECL Rate</p>
              <p class="text-xs text-white mt-0.5">Applied monthly across all portfolios. Use <strong class="text-cyan-400">•••</strong> to repeat to end of year.</p>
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
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-56">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[64px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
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
                        <span class="ml-0.5 text-white text-xs">%</span>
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

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — PORTFOLIO FUNDING STRUCTURE
             3 rows: Equity % | Bank Debt % | Bank MTL Lending Rate %
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400">Portfolio New Funding Structure</p>
              <p class="text-xs text-white mt-0.5">
                Equity vs. bank debt split for each disbursement month. Use <strong class="text-cyan-400">•••</strong> to repeat.
              </p>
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
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-56">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rf-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[72px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>

                <!-- ROW 1: Equity Funding % -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--blue-ink);">Equity Funding (%)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="relative inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="funding.equity_pct[mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-white text-xs">%</span>
                      </div>
                      <button @click="fillFundingFrom('equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>

                <!-- ROW 2: Bank Debt % — auto = 100 − Equity % -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--green-ink);">
                    Bank Debt Funding (%)
                    <span class="ml-1 text-xs text-white">(auto = 100 − Equity %)</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="inline-flex items-center justify-center gap-0.5 rounded px-2 py-1"
                      style="background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line));">
                      <span class="font-normal text-xs " style="color:var(--green-ink);">
                        {{ (100 - (funding.equity_pct[mi] || 0)).toFixed(1) }}
                      </span>
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                </tr>

                <!-- ROW 3: Bank MTL Lending Rate % — auto = Net Corridor + PM Margin (from GA) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--k4);">
                    Portfolio Bank MTL Lending Rate (% pa)
                    <span class="ml-1 text-xs text-white">(Net Corridor Rate + PM Margin)</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-0.5">
                      <div class="inline-flex items-center justify-center gap-0.5 rounded px-2 py-1"
                        style="background:var(--blue-soft); border:1px solid color-mix(in srgb, var(--k4) 35%, var(--line));">
                        <span class="font-normal text-xs " style="color:var(--ink);">
                          {{ totalLendingRate[mi].toFixed(2) }}
                        </span>
                        <span class="text-white text-xs">%</span>
                      </div>
                      <div class="text-xs" style="color:var(--mute); font-size:0.6rem; white-space:nowrap;">
                        {{ netCorridorRate[mi].toFixed(2) }}% + {{ (parseFloat(props.gaMarginPM[mi] ?? 0)).toFixed(2) }}%
                      </div>
                    </div>
                  </td>
                </tr>

                <!-- Auto-calculated EGP value rows -->
                <tr style="background:var(--surface-2); border-top:1px solid var(--line);">
                  <td class="px-3 py-2 text-white font-medium text-xs italic">Equity Funding Value (auto)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-xs">
                      {{ fmtNum(totalDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-white font-medium text-xs italic">Bank Debt Funding Value (auto)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-xs">
                      {{ fmtNum(totalDisbursement(mi) * (funding.loans_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>

              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — RESULTS (shown only after calculation)
        ═══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400">Portfolio Mortgage Revenue Projection By Category</p>
              <p class="text-xs text-white mt-0.5">Monthly results across all portfolios combined. Deferred Revenue is a B/S liability; Bank Interest Expense is a monthly P&amp;L charge.</p>
            </div>
            <button @click="sections.results = !sections.results"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.results ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.results" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px; border-collapse:collapse;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold sticky left-0 z-10"
                    style="background:var(--surface-2); min-width:220px;">Metric</th>
                  <th v-for="(result, ri) in results" :key="ri"
                    class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[90px]">
                    {{ formatResultMonth(result.month) }}
                  </th>
                  <th class="text-center px-3 py-2 font-semibold"
                    style="min-width:100px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                    Total
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi"
                  :style="metricRowStyle(metric)">
                  <td class="px-3 py-2 font-medium sticky left-0 z-10"
                    :style="metricLabelStyle(metric)">
                    <div class="flex items-center gap-1.5">
                      <span v-if="metric.badge" class="text-xs">{{ metric.badge }}</span>
                      {{ metric.label }}
                    </div>
                    <p v-if="metric.note" class="text-xs font-normal mt-0.5" style="color:var(--mute);">{{ metric.note }}</p>
                  </td>
                  <td v-for="(result, ri) in results" :key="ri" class="px-1 py-1 text-center">
                    <span class="text-xs font-normal" :style="metricValueStyle(metric, result[metric.key])">
                      {{ metric.isCount ? (result[metric.key] || 0) : fmtNum(result[metric.key]) }}
                    </span>
                  </td>
                  <td class="px-3 py-1 text-center"
                    style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                    <span class="text-amber-400 text-xs font-normal">
                      <template v-if="metric.isCount">
                        {{ Math.max(...results.map(r => r[metric.key] || 0)) }}
                      </template>
                      <template v-else>
                        {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                      </template>
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /body -->

      <!-- ══ WRITE-UP SLIDE PANEL ════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="writeupOpen" class="fixed inset-0 flex justify-end"
          style="background:rgba(0,0,0,0.65); z-index:9999;">
          <div class="absolute inset-0" @click="writeupOpen = false"></div>
          <div class="relative h-full flex flex-col overflow-y-auto"
            style="width:min(98vw,560px); background:var(--bg); border-left:2px solid var(--line); z-index:10000;">

            <div class="flex items-center justify-between px-6 py-4 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-amber-400 font-semibold uppercase tracking-widest">Write-up</p>
                <p class="text-sm font-bold text-white mt-0.5">Portfolio Mortgage — Projection Notes</p>
              </div>
              <button @click="writeupOpen = false"
                class="flex items-center justify-center w-9 h-9 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>

            <div class="px-6 py-5 flex-1">
              <!-- Portfolio summary -->
              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400 mb-3">Portfolio Summary</p>
              <table class="w-full text-xs mb-5" style="border-collapse:collapse;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 text-cyan-300">Portfolio</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Tenor</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Spread</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Purchase</th>
                    <th class="text-right px-3 py-2 text-cyan-300">Face Value</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="ri"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-3 py-2 text-white">{{ row.portfolio_name || 'Portfolio ' + (ri+1) }}</td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.tenor_months }}m</td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.spread_rate }}%</td>
                    <td class="px-2 py-2 text-center text-white">{{ monthLabels[row.purchase_month] || '—' }}</td>
                    <td class="px-3 py-2 text-right text-amber-400 font-semibold">
                      {{ fmtNum(row.total_face_value) }}
                    </td>
                  </tr>
                </tbody>
              </table>

              <div v-if="results.length > 0" class="mb-5">
                <p class="text-xs font-semibold uppercase tracking-widest text-amber-400 mb-3">Key Totals</p>
                <div class="grid grid-cols-2 gap-3">
                  <div v-for="m in resultMetrics.filter(x => !x.isCount)" :key="m.key"
                    class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                    <p class="text-xs text-white mb-1">{{ m.label }}</p>
                    <p class="text-sm font-bold text-white">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[m.key]) || 0), 0)) }}
                    </p>
                  </div>
                </div>
              </div>

              <p class="text-xs font-semibold uppercase tracking-widest text-amber-400 mb-2">Narrative Notes</p>
              <textarea v-model="writeupText" rows="8"
                placeholder="Add commentary about the portfolio composition, discount rate assumptions, CBE corridor sensitivity and expected cash collections…"
                class="w-full rounded-lg px-3 py-2 text-sm resize-y"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink); outline:none;">
              </textarea>
            </div>

            <div class="px-6 py-4" style="border-top:1px solid var(--line);">
              <button @click="writeupOpen = false"
                class="w-full text-white text-sm font-semibold py-2 rounded-lg"
                style="background:#1d4ed8;">Done</button>
            </div>
          </div>
        </div>
      </transition>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  savedRows:        Array,
  savedResults:     Array,
  gaMarginPM:       Array,   // margin_portfolio_mortgage from GA
  cbeCorridor:      Array,
  cbeChanges:       Array,
})

// Round 2 (as Vero, whose pages show the operation months only): no portfolio is bought before the operation start, so
// those months cannot be picked, and the server refuses them (App\Support\OperationStart)
const operationStart = computed(() => operationStartIndex(props.study))

// ── Flash ─────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(message, type = 'success') {
  flash.value = { message, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.portfolio_mortgage
  if (!s)                                        return 'bg-slate-700 text-white'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation)                     return 'bg-amber-900 text-amber-300'
  if (s.is_saved)                                return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-white'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.portfolio_mortgage
  if (!s)                                        return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Constants ─────────────────────────────────────────────────────────────────
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']

// ── Study calendar ────────────────────────────────────────────────────────────
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
// the months of calendar year `yr` inside the study, [{ mn, mni, index }]
function monthsOf(yr) { return studyMonthsOfYear(props.study, yr) }
const monthIndexes = computed(() => Array.from({ length: totalMonths.value }, (_, i) => i))

// Full month labels for the study e.g. ["Jan 2026", "Feb 2026", …]: study month i is the start month + i
const monthLabels = computed(() =>
  Array.from({ length: totalMonths.value }, (_, i) => {
    const { name, year } = studyMonthAt(props.study?.study_start_date, i)
    return `${name} ${year}`
  })
)

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ schedule: true, adminFee: true, funding: true, results: true })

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

// ── Funding structure (Section 4) ─────────────────────────────────────────────
const funding = reactive({
  equity_pct:  Array.from({ length: totalMonths.value }, () => 20),
  loans_pct:   Array.from({ length: totalMonths.value }, () => 80),
  loans_rate:  Array.from({ length: totalMonths.value }, () => 22),
})

// ── Corridor-derived rate arrays (read-only display) ─────────────────────────
// Net corridor rate per month = cbeCorridor[mi] + cbeChanges[mi]
const netCorridorRate = computed(() =>
  monthIndexes.value.map(mi =>
    (parseFloat(props.cbeCorridor?.[mi] ?? 22) + parseFloat(props.cbeChanges?.[mi] ?? 0))
  )
)

// Total bank MTL lending rate = Net Corridor + PM Margin from GA
const totalLendingRate = computed(() =>
  monthIndexes.value.map(mi =>
    netCorridorRate.value[mi] + parseFloat(props.gaMarginPM?.[mi] ?? 0)
  )
)

// Keep funding.loans_pct in sync with equity_pct (auto = 100 − equity_pct)
watch(
  () => [...funding.equity_pct],
  () => {
    for (let i = 0; i < totalMonths.value; i++) {
      funding.loans_pct[i] = parseFloat((100 - (funding.equity_pct[i] || 0)).toFixed(2))
    }
  },
  { immediate: true }
)

// Keep funding.loans_rate in sync with totalLendingRate
watch(
  totalLendingRate,
  (rates) => {
    for (let i = 0; i < totalMonths.value; i++) {
      funding.loans_rate[i] = parseFloat((rates[i] ?? 22).toFixed(4))
    }
  },
  { immediate: true }
)



function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    funding[key][i] = val
  }
}

// Total net disbursement across all rows for a given study month
// Used by Section 4 auto EGP rows
function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => {
    const checkAmt = r.tenor_months > 0 ? r.total_face_value / r.tenor_months : 0
    // Only the purchase month contributes to "new" disbursement
    return s + (r.purchase_month === mi ? checkAmt * r.tenor_months : 0)
  }, 0)
}

// ── Rows ──────────────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  return {
    _id:              _uid++,
    _fvFocused:       false,
    portfolio_name:   '',
    total_face_value: 0,
    tenor_months:     60,
    spread_rate:      2,
    purchase_month:   operationStart.value,   // nothing is bought before the operation start (round 2)
  }
}

function restoreRow(r) {
  // Restore funding from first saved row
  if (r === props.savedRows?.[0]) {
    // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js)
    const equityPct = Array.isArray(r.funding_equity_pct) ? restoreSeries(r.funding_equity_pct, totalMonths.value, 20) : [...funding.equity_pct]
    const loansPct = Array.isArray(r.funding_loans_pct) ? restoreSeries(r.funding_loans_pct, totalMonths.value, 80) : [...funding.loans_pct]
    const loansRate = Array.isArray(r.funding_loans_rate) ? restoreSeries(r.funding_loans_rate, totalMonths.value, 22) : [...funding.loans_rate]

    funding.equity_pct.splice(0, totalMonths.value, ...equityPct)
    funding.loans_pct.splice(0,  totalMonths.value, ...loansPct)
    funding.loans_rate.splice(0, totalMonths.value, ...loansRate)

    // Restore global rates
    if (Array.isArray(r.admin_fee_monthly) && r.admin_fee_monthly.length) {
      globalRates.admin_fee = restoreSeries(r.admin_fee_monthly, totalMonths.value, 1)
    }
    if (Array.isArray(r.ecl_rate_monthly) && r.ecl_rate_monthly.length) {
      globalRates.ecl_rate = restoreSeries(r.ecl_rate_monthly, totalMonths.value, 1)
    }
  }

  return {
    _id:              _uid++,
    _fvFocused:       false,
    portfolio_name:   r.portfolio_name   ?? '',
    total_face_value: (float => float)(parseFloat(r.total_face_value) || 0),
    tenor_months:     parseInt(r.tenor_months)   || 60,
    spread_rate:      parseFloat(r.spread_rate)  || 2,
    purchase_month:   parseInt(r.purchase_month) || 0,
  }
}

const rows = ref(
  props.savedRows?.length
    ? props.savedRows.map(restoreRow)
    : [blankRow()]
)

function addRow()     { rows.value.push(blankRow()) }
function removeRow(i) { rows.value.splice(i, 1) }

// ── Section 2 — Check schedule helpers ───────────────────────────────────────
// Returns the check face value that matures in a given study month for a row.
// Checks start from purchase_month+1 and run for tenor_months.
function checkAmount(row, yr, mni) {
  const studyMonth = studyMonthIndex(props.study, yr, mni)   // calendar month mni of yr (round 3)
  const checkValue = row.tenor_months > 0 ? row.total_face_value / row.tenor_months : 0
  // Check i matures at purchase_month + i + 1 (i is 0-indexed)
  // So studyMonth has a check if: studyMonth > purchase_month AND studyMonth <= purchase_month + tenor_months
  if (
    studyMonth > row.purchase_month &&
    studyMonth <= row.purchase_month + row.tenor_months
  ) {
    return checkValue
  }
  return 0
}

function scheduleYearTotal(row, yr) {
  let sum = 0
  for (const { mni } of studyMonthsOfYear(props.study, yr)) sum += checkAmount(row, yr, mni)
  return sum
}

// ── Results ───────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])

const resultMetrics = [
  {
    key:   'new_face_value',
    label: 'New Portfolio Face Value',
    note:  'Total face value of checks purchased this month',
  },
  {
    key:   'new_disbursements',
    label: 'New Disbursements (Net)',
    note:  'Cash paid out after discounting',
  },
  {
    key:   'outstanding_portfolio',
    label: 'Outstanding Portfolio (Face)',
    note:  'Total face value of open checks',
  },
  {
    key:   'discount_fee_recognised',
    label: 'Discount Fee Income (P&L)',
    note:  'Deferred revenue amortised into P&L this month',
  },
  {
    key:   'deferred_revenue',
    label: 'Deferred Revenue (B/S)',
    badge: '📋',
    note:  'Running unamortised discount fee — liability on B/S',
    isPositiveHighlight: false,
  },
  {
    key:   'bank_interest_expense',
    label: 'Bank Interest Expense',
    badge: '⬇',
    note:  'Monthly MTL bank interest cost — P&L charge',
    isNegativeHighlight: true,
  },
  {
    key:   'admin_fee_income',
    label: 'Administration Fee Income',
  },
  {
    key:   'ecl_provision',
    label: 'ECL Provision',
  },
  {
    key:      'active_contracts',
    label:    'Active Contracts (Open Checks)',
    isCount:  true,
  },
]

function metricRowStyle(metric) {
  if (metric.isPositiveHighlight) return 'background:#0a1f12; border-top:1px solid #1e4060;'
  if (metric.isNegativeHighlight) return 'background:#1a0a0a; border-top:1px solid #4a1010;'
  return ''
}

function metricLabelStyle(metric) {
  const base = 'color:#e2e8f0;'
  if (metric.isPositiveHighlight) return base + 'background:#0a1f12;'
  if (metric.isNegativeHighlight) return base + 'background:#1a0a0a;'
  return base + 'background:#0f1d2e;'
}

function metricValueStyle(metric, val) {
  const v = parseFloat(val) || 0
  if (metric.isPositiveHighlight && v > 0) return 'color:#f59e0b; font-weight:600;'
  if (metric.isNegativeHighlight && v > 0) return 'color:#f87171; font-weight:600;'
  return 'color:#e2e8f0;'
}

function formatResultMonth(dateStr) {
  if (!dateStr) return ''
  const d = new Date(dateStr)
  return monthNames[d.getMonth()] + ' ' + d.getFullYear()
}

// ── Format helpers ────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function fmtNumInput(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return ''
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Write-up ──────────────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref('')

// ── Save ──────────────────────────────────────────────────────────────────────
const saving = ref(false)

function buildPayload() {
  return rows.value.map(r => ({
    portfolio_name:     r.portfolio_name,
    total_face_value:   r.total_face_value,
    tenor_months:       r.tenor_months,
    spread_rate:        r.spread_rate,
    purchase_month:     r.purchase_month,
    admin_fee_monthly:  [...globalRates.admin_fee],
    ecl_rate_monthly:   [...globalRates.ecl_rate],
    funding_equity_pct: [...funding.equity_pct],
    funding_loans_pct:  [...funding.loans_pct],
    funding_loans_rate: [...funding.loans_rate],
  }))
}

function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/portfolio-mortgage`,
    { rows: buildPayload() },
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash('Portfolio Mortgage rows saved successfully.') },
      onError:   () => { saving.value = false; showFlash('Save failed. Please try again.', 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Save & Next ───────────────────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'portfolio_mortgage', props.company.id, props.study.id))

const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/portfolio-mortgage`,
    { rows: buildPayload() },
    {
      preserveScroll: true,
      onSuccess: () => {
        savingAndNext.value = false
        router.visit(nextStream.value.url)
      },
      onError: () => {
        savingAndNext.value = false
        showFlash('Save failed — please try again.', 'error')
      },
      onFinish: () => { savingAndNext.value = false },
    }
  )
}

// ── Calculate ─────────────────────────────────────────────────────────────────
const calculating = ref(false)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/portfolio-mortgage/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        calculating.value = false
        showFlash('Portfolio Mortgage projection calculated successfully.')
      },
      onError: () => {
        calculating.value = false
        showFlash('Calculation failed. Save rows first, then try again.', 'error')
      },
      onFinish: () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.cell-select {
  background: var(--blue-soft);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 3px 6px;
  font-size: 0.7rem;
  outline: none;
  cursor: pointer;
}
.cell-select:focus { border-color: #3b82f6; }

.cell-input {
  background: var(--blue-soft);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 3px 6px;
  font-size: 0.7rem;
  outline: none;
}
.cell-input:focus { border-color: #3b82f6; }

.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }
</style>