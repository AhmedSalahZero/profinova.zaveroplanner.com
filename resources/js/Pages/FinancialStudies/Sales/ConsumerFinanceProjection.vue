<template>
  <Head :title="`Consumer Finance — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="consumer_finance" :streams="revenueStreams" :statuses="sectionStatuses" />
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
                <span class="text-xs font-semibold uppercase tracking-widest text-orange-400">Consumer Finance Revenue Stream</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Consumer Finance Sales Projection</h1>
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
              <button @click="saveRows" :disabled="saving || savingAndNext"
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

              <!-- Loan Report -->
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

        <!-- No products warning -->
        <div v-if="cfProducts.length === 0"
          class="rounded-xl px-6 py-5 flex items-start gap-4"
          style="background:rgba(251,146,60,0.08); border:1px solid rgba(251,146,60,0.3);">
          <span class="text-2xl flex-shrink-0">⚠️</span>
          <div>
            <p class="text-sm font-semibold text-orange-300">No Consumer Finance Products Configured</p>
            <p class="text-xs text-white mt-1">
              Go to <strong class="text-white">Company Settings → Consumer Finance Products</strong> and add at least one active product before projecting.
            </p>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — PRODUCT CONFIGURATION
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-orange-400">Section 1 — Consumer Finance Product Configuration</p>
              <p class="text-xs text-white mt-0.5">
                Products are pulled from Company Settings. Set tenor, funding source and flat rate per month.
                Hover ℹ on any cell to see the equivalent decreasing rate. Use ••• to repeat a value to end of year.
              </p>
            </div>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1400px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="w-7 px-2 py-2 text-cyan-300 text-center">#</th>
                  <th class="px-3 py-2 text-left text-cyan-300 font-semibold" style="min-width:160px;">Product Name</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:75px;">Tenor<br>Months</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:95px;">Funded By</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <template v-for="{ mn, mni } in monthsOf(yr)" :key="`h1-${yr}-${mni}`">
                      <th class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:90px;">
                        {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}
                      </th>
                    </template>
                  </template>
                  <th class="px-2 py-2 text-right text-cyan-300 font-semibold" style="min-width:100px;">Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="rows.length === 0">
                  <td colspan="100%" class="px-4 py-6 text-center text-white text-xs">
                    {{ cfProducts.length === 0
                      ? 'Add Consumer Finance products in Company Settings first.'
                      : 'Click a product below to add it.' }}
                  </td>
                </tr>

                <template v-for="(row, ri) in rows" :key="row._id">

                  <!-- ── Row A: Config row (product name, tenor, funded by) ── -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-2 py-3 text-center" rowspan="3"
                      style="border-right:2px solid var(--line); vertical-align:middle;">
                      <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                        style="background:#7c2d12; color:var(--amber-ink);">{{ ri + 1 }}</span>
                    </td>

                    <td class="px-3 py-2" rowspan="3"
                      style="border-right:1px solid var(--line); vertical-align:middle;">
                      <div class="flex flex-col gap-1">
                        <span class="text-white font-medium">{{ row.product_name }}</span>
                        <span class="text-xs px-1.5 py-0.5 rounded w-fit"
                          style="background:rgba(251,146,60,0.1); border:1px solid rgba(251,146,60,0.3); color:var(--amber-ink);">
                          Fixed at End
                        </span>
                      </div>
                    </td>

                    <!-- Tenor -->
                    <td class="px-2 py-2 text-center" rowspan="3" style="vertical-align:middle;">
                      <input type="number" min="1" max="240"
                        v-model.number="row.tenor_months"
                        class="cell-input w-14 text-center"
                        @focus="$event.target.select()"
                        @change="autoFundedBy(row)" />
                    </td>

                    <!-- Funded By — styled badge + select like microfinance -->
                    <td class="px-2 py-2 text-center" rowspan="3"
                      style="border-right:2px solid var(--line); vertical-align:middle;">
                      <div class="flex flex-col items-center gap-1">
                        <span class="text-xs font-semibold"
                          :style="row.funded_by === 'by_odas'
                            ? 'color:var(--green-ink);'
                            : 'color:var(--blue-ink);'">
                          {{ row.funded_by === 'by_odas' ? 'ODAs' : 'MTLs' }}
                        </span>
                        <select v-model="row.funded_by"
                          class="text-xs rounded px-1.5 py-1 outline-none cursor-pointer"
                          style="background:var(--surface-2); border:1px solid var(--line); color:var(--mute); max-width:80px;">
                          <option value="by_odas">By ODAs</option>
                          <option value="by_bank">By MTLs</option>
                        </select>
                        <button @click="autoFundedBy(row)"
                          class="text-xs leading-none"
                          style="color:var(--faint);"
                          title="Auto-detect from tenor">↺ auto</button>
                      </div>
                    </td>

                    <!-- Row A label spanning month columns -->
                    <td colspan="100%" class="px-2 py-1.5"
                      style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                      <span class="text-xs font-semibold" style="color:var(--amber-ink);">▸ Product Config</span>
                    </td>
                  </tr>

                  <!-- ── Row B: Flat Rate label row ── -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td colspan="100%" class="px-2 py-1.5"
                      style="background:var(--surface-2); border-bottom:1px solid var(--line); border-top:1px solid var(--line);">
                      <span class="text-xs font-semibold" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">▸ Flat Rate % (annual, hover ℹ for decreasing equivalent)</span>
                    </td>
                  </tr>

                  <!-- ── Row C: Flat Rate monthly inputs — one <td> per month ── -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`flat-${ri}-${yr}-${mni}`"
                        class="px-1 py-2 text-center">
                        <div class="flex flex-col items-center gap-1">
                          <div class="flex items-center gap-0.5 relative">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="row.flat_rate_monthly[flatIdx(yr, mni)]"
                              class="cell-input w-14 text-center"
                              style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));"
                              @focus="$event.target.select()" />
                            <span class="text-cyan-400 text-xs font-bold">%</span>
                            <!-- ℹ decreasing rate tooltip -->
                            <div class="relative inline-block">
                              <button
                                class="w-4 h-4 rounded-full flex items-center justify-center text-xs ml-0.5"
                                style="background:var(--blue-soft); color:var(--blue-ink); border:1px solid #3b82f6;"
                                @mouseenter="showDecRateCF(row, ri, yr, mni)"
                                @mouseleave="decRateTooltip = null">
                                ℹ
                              </button>
                              <div v-if="decRateTooltip && decRateTooltip.ri === ri && decRateTooltip.yr === yr && decRateTooltip.mni === mni"
                                class="text-xs rounded px-2 py-1 whitespace-nowrap"
                                style="position:absolute; z-index:9999; bottom:calc(100% + 4px); left:50%; transform:translateX(-50%); background:var(--surface-2); border:1px solid #3b82f6; color:var(--blue-ink); pointer-events:none;">
                                ≈ {{ decRateTooltip.dec }}% p.a. decreasing
                              </div>
                            </div>
                          </div>
                          <button class="text-cyan-400 hover:text-cyan-200 text-xs leading-none"
                            @click="repeatFlatRate(ri, yr, mni)" title="Repeat to end of year">•••</button>
                        </div>
                      </td>
                    </template>
                    <!-- Actions in the last column -->
                    <td class="px-2 py-2 text-right align-middle">
                      <div class="flex flex-col items-end gap-1.5">
                        <button @click="scrollToPortfolio(ri)"
                          class="text-xs px-2 py-1 rounded-md transition-all whitespace-nowrap"
                          :style="highlightedRow === ri
                            ? 'background:#7c2d12; border:1px solid #fb923c; color:var(--amber-ink);'
                            : 'background:var(--surface-2); border:1px solid var(--line); color:var(--mute);'">
                          Portfolio ▾
                        </button>
                        <button @click="removeRow(ri)"
                          class="text-xs px-2 py-1 rounded-md whitespace-nowrap"
                          style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                          ✕ Remove
                        </button>
                      </div>
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>

            <!-- Add product buttons -->
            <div v-if="addableProducts.length > 0" class="mt-3 flex flex-wrap gap-2">
              <button v-for="p in addableProducts" :key="p.id"
                @click="addRow(p)"
                class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-lg transition-all"
                style="background:var(--card); border:1px solid rgba(251,146,60,0.4); color:var(--amber-ink);">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                {{ p.name }}
              </button>
            </div>
            <p v-else-if="cfProducts.length > 0 && addableProducts.length === 0"
              class="mt-3 text-xs text-white">
              All products have been added.
            </p>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — MONTHLY DISBURSEMENT AMOUNTS
        ═══════════════════════════════════════════════════════════════════ -->
        <div id="monthly-projection" class="rounded-xl overflow-hidden"
          style="background:var(--card); border:1px solid #fb923c;">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-orange-400">
                Consumer Finance Loans Monthly Projection Amounts
              </p>
              <p class="text-xs text-white mt-0.5">
                Monthly new loan disbursements (EGP) per product. Use <strong class="text-cyan-400">•••</strong> to repeat across the rest of the year.
              </p>
            </div>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold sticky left-0 z-10"
                    style="background:var(--surface-2); min-width:160px;">Product</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold"
                      style="min-width:110px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:100px; color:var(--green-ink); background:var(--green-soft); border-left:1px solid var(--line);">
                      {{ yr }}<br><span class="font-normal" style="color:var(--green-ink);">Total</span>
                    </th>
                  </template>
                  <th class="text-center px-2 py-2 font-semibold"
                    style="min-width:110px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                    Grand<br><span class="font-normal" style="color:var(--amber-ink);">Total</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="rows.length === 0">
                  <td :colspan="2 + totalMonths + studyYears.length"
                    class="px-4 py-8 text-center text-white text-xs">
                    Add products in Section 1 first.
                  </td>
                </tr>
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :id="`portfolio-row-${ri}`"
                  :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

                  <td class="px-2 py-3 text-left font-medium sticky left-0 z-10"
                    style="min-width:160px; vertical-align:middle;"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <div class="flex items-start gap-2">
                      <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold flex-shrink-0 mt-0.5"
                        style="background:#7c2d12; color:var(--amber-ink);">{{ ri + 1 }}</span>
                      <div class="text-xs leading-tight">
                        <p class="text-white font-semibold">{{ row.product_name }}</p>
                        <p class="text-white">{{ row.flat_rate_monthly[0] ?? 30 }}% flat</p>
                        <p class="text-white">{{ row.tenor_months }}M</p>
                      </div>
                    </div>
                  </td>

                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`"
                      class="px-1 py-2 text-center align-top">
                      <div class="flex flex-col items-center gap-1">
                        <input
                          type="text"
                          :value="getAmtDisplay(ri, yr, mni)" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                          @focus="onAmtFocus($event, ri, yr, mni)"
                          @blur="onAmtBlur($event, ri, yr, mni)"
                          @keydown.enter="$event.target.blur()"
                          class="amt-input"
                          placeholder="0"
                        />
                        <button
                          v-if="!beforeOperation(yr, mni)" @click="repeatInYear(ri, yr, mni)"
                          class="text-cyan-500 hover:text-cyan-300 font-bold"
                          style="font-size:1rem; line-height:1.2;"
                          title="Repeat this value for the rest of the year">
                          •••
                        </button>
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

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-orange-400">Section 3 — Administration Fee Rate &amp; ECL Rate</p>
              <p class="text-xs text-white mt-0.5">Global rates applied monthly across all Consumer Finance products. Use <strong class="text-cyan-400">•••</strong> to repeat.</p>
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
        ═══════════════════════════════════════════════════════════════════ -->

        <!-- ── TABLE A — ODA-FUNDED PRODUCTS ── -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--amber-ink);">
                Section 4A — ODA-Funded Products Funding Structure
              </p>
              <p class="text-xs text-white mt-0.5">
                For products funded by ODAs. ODA lending rate is from General Assumptions.
                <strong class="text-white">Equity % + ODA % must equal 100%.</strong>
                ODA interest = Net CBE rate + ODA Lending Rate.
              </p>
            </div>
            <button @click="sections.fundingOda = !sections.fundingOda"
              class="text-xs px-3 py-1.5 rounded-lg flex-shrink-0"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.fundingOda ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.fundingOda" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 font-semibold w-64" style="color:var(--amber-ink);">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`oda-h-${yr}-${mn}`"
                      class="text-center px-1 py-2 font-semibold min-w-[72px] text-xs" style="color:var(--amber-ink);">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- ODA Equity % -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-300 font-medium">Equity Funding %</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="funding.oda_equity_pct[mi]"
                          data-test="oda-equity-pct"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-white text-xs">%</span>
                      </div>
                      <button @click="fillFundingFrom('oda_equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>
                <!-- ODA Funding % (auto = 100 - Equity %) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--amber-ink);">
                    ODA Funding %
                    <span class="ml-1 text-xs text-white">auto = 100 − Equity %</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-xs " style="color:var(--amber-ink);">
                      {{ Math.max(0, 100 - (funding.oda_equity_pct[mi] || 0)).toFixed(2) }}%
                    </span>
                  </td>
                </tr>
                <!-- ODA Lending Rate — read-only, derived from GA -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--amber-ink);">
                    ODA Lending Rate (% pa)
                    <div class="text-xs text-white mt-0.5 font-normal">Net CBE Corridor + ODAs Banks Lending Margin Rate %</div>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-xs " style="color:var(--amber-ink);">
                      {{ ((gaCbeRates[mi] ?? 0) + (funding.oda_rate[mi] ?? 0)).toFixed(2) }}%
                    </span>
                  </td>
                </tr>
                <!-- ODA Equity Value -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-300 font-medium">Equity Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-xs">
                      {{ fmtNum(odaDisbursement(mi) * (funding.oda_equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <!-- ODA Value -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 font-medium" style="color:var(--amber-ink);">ODA Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="font-normal text-xs" style="color:var(--amber-ink);">
                      {{ fmtNum(odaDisbursement(mi) * Math.max(0, 100 - (funding.oda_equity_pct[mi] || 0)) / 100) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── TABLE B — MTL / BANK-FUNDED PRODUCTS ── -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-cyan-400">
                Section 4B — MTL / Bank-Funded Products Funding Structure
              </p>
              <p class="text-xs text-white mt-0.5">
                For products funded by Bank MTLs. Bank lending rate = CBE Corridor + Margin (from GA).
                <strong class="text-white">Equity % + Bank Debt % must equal 100%.</strong>
              </p>
            </div>
            <button @click="sections.fundingMtl = !sections.fundingMtl"
              class="text-xs px-3 py-1.5 rounded-lg flex-shrink-0"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.fundingMtl ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.fundingMtl" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-64">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`mtl-h-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[72px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- MTL Equity % -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-300 font-medium">Equity Funding %</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="funding.equity_pct[mi]"
                          data-test="mtl-equity-pct"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:var(--blue-soft); border:1px solid var(--line); color:var(--ink); outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-white text-xs">%</span>
                      </div>
                      <button @click="fillFundingFrom('equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>
                <!-- Bank Debt % (auto = 100 - Equity %) -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-300 font-medium">
                    Bank Debt %
                    <span class="ml-1 text-xs text-white">auto = 100 − Equity %</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-xs">
                      {{ Math.max(0, 100 - (funding.equity_pct[mi] || 0)).toFixed(2) }}%
                    </span>
                  </td>
                </tr>
                <!-- Bank MTL Lending Rate — read-only, derived from GA -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-300 font-medium">
                    Bank MTL Lending Rate (% pa)
                    <div class="text-xs text-white mt-0.5 font-normal">Net CBE Corridor + Consumer Finance MTLs Banks Lending Margin %</div>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-300 font-normal text-xs ">
                      {{ ((gaCbeRates[mi] ?? 0) + (funding.loans_rate[mi] ?? 0)).toFixed(2) }}%
                    </span>
                  </td>
                </tr>
                <!-- MTL Equity Value -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-slate-300 font-medium">Equity Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-xs">
                      {{ fmtNum(mtlDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <!-- Bank Debt Value -->
                <tr style="background:var(--surface-2);">
                  <td class="px-3 py-2 text-cyan-300 font-medium">Bank Debt Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-normal text-xs">
                      {{ fmtNum(mtlDisbursement(mi) * Math.max(0, 100 - (funding.equity_pct[mi] || 0)) / 100) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — REVENUE PROJECTION RESULTS
        ═══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-orange-400">Section 5 — Consumer Finance Revenue Projection</p>
              <p class="text-xs text-white mt-0.5">Monthly results after calculation.</p>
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
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-52">Metric</th>
                  <th v-for="(res, ri) in results" :key="ri"
                    class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[80px]">
                    {{ monthLabel(res.date) }}
                  </th>
                  <th class="text-center px-3 py-2 text-cyan-300 font-semibold min-w-[90px]">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi"
                  :style="mi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-3 py-2 text-white font-medium">{{ metric.label }}</td>
                  <td v-for="(res, ri) in results" :key="ri" class="px-1 py-1 text-center">
                    <span class="text-white text-xs font-normal">{{ fmtNum(res[metric.key]) }}</span>
                  </td>
                  <td class="px-3 py-1 text-center">
                    <span class="text-cyan-400 text-xs font-normal ">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
                <!-- ODA Funding Rate % — full composed rate (CBE + margin) -->
                <tr style="background:var(--card);">
                  <td class="px-3 py-2 font-medium" style="color:var(--amber-ink);">ODA Lending Rate (% pa)</td>
                  <td v-for="(res, ri) in results" :key="ri" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-0">
                      <span class="text-xs font-normal " style="color:var(--amber-ink);">
                        {{ ((gaCbeRates[ri] ?? 0) + (funding.oda_rate[ri] ?? 0)).toFixed(2) }}%
                      </span>
                      <span class="text-xs" style="color:var(--mute);">
                        {{ (gaCbeRates[ri] ?? 0).toFixed(2) }}+{{ (funding.oda_rate[ri] ?? 0).toFixed(2) }}
                      </span>
                    </div>
                  </td>
                  <td class="px-3 py-1 text-center">
                    <span class="text-xs font-normal" style="color:var(--amber-ink);">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /body -->

      <!-- ══ LOAN REPORT SLIDE PANEL ═══════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 flex justify-end" style="background:rgba(0,0,0,0.65); z-index:9999;">
          <div class="absolute inset-0" @click="reportOpen = false"></div>
          <div class="relative h-full flex flex-col" style="width:min(98vw,1400px); background:var(--bg); border-left:2px solid var(--line); z-index:10000;">

            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-emerald-400 font-semibold uppercase tracking-widest">Consumer Finance Loan Report</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursements — Client, Bank MTL &amp; ODA Schedules</p>
                <p class="text-xs text-white mt-0.5">{{ reportLoans.length }} loan(s) · Click a row to expand its schedule</p>
                <p class="text-xs mt-1 px-2 py-1 rounded" style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);">
                  Indicative only. The ODA cost in the financial statements comes from the ODA Statement (Net CBE + ODA margin).
                </p>

              </div>
              <div class="flex items-center gap-3">
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/consumer-finance/report/export`"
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
                  class="flex items-center justify-center w-9 h-9 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700"
                  title="Close">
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
                <span class="text-xs text-white">Bank MTL (Bank → Company)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:var(--amber-soft);"></div>
                <span class="text-xs text-white">ODA Facility</span>
              </div>
            </div>

            <!-- Scrollable table -->
            <div class="flex-1 overflow-y-auto overflow-x-auto">
              <table class="w-full text-xs" style="min-width:1000px; border-collapse:collapse;">
                <thead class="sticky top-0 z-10">
                  <tr style="background:var(--surface-2);">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold">Product</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold">Disb.</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold">Tenor</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold">Flat %</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold">Dec %</th>
                    <!-- Client -->
                    <th class="text-right px-3 py-2.5 font-semibold" style="color:var(--blue-ink); background:var(--blue-soft);">Client Principal</th>
                    <th class="text-right px-2 py-2.5 font-semibold" style="color:var(--blue-ink); background:var(--blue-soft);">Client Interest</th>
                    <!-- Bank -->
                    <th class="text-center px-2 py-2.5 font-semibold" style="color:var(--green-ink); background:var(--green-soft);">Bank %</th>
                    <th class="text-right px-2 py-2.5 font-semibold" style="color:var(--green-ink); background:var(--green-soft);">Bank Principal</th>
                    <th class="text-right px-2 py-2.5 font-semibold" style="color:var(--green-ink); background:var(--green-soft);">Bank Interest</th>
                    <!-- ODA -->
                    <th class="text-center px-2 py-2.5 font-semibold" style="color:var(--amber-ink); background:var(--card);">ODA %</th>
                    <th class="text-right px-2 py-2.5 font-semibold" style="color:var(--amber-ink); background:var(--card);">ODA Principal</th>
                    <th class="text-right px-2 py-2.5 font-semibold" style="color:var(--amber-ink); background:var(--card);">ODA Interest</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">
                    <!-- Summary row -->
                    <tr @click="toggleReportRow(li)"
                      class="cursor-pointer transition-colors"
                      :style="expandedReportRows.has(li)
                        ? 'background:var(--blue-soft); border-left:3px solid #fb923c;'
                        : (li % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')"
                      style="border-bottom:1px solid var(--line);">
                      <td class="px-3 py-2 text-center">
                        <span class="text-white text-xs">{{ expandedReportRows.has(li) ? '▼' : '▶' }}</span>
                      </td>
                      <td class="px-3 py-2 text-white font-medium">{{ loan.product_name }}</td>
                      <td class="px-2 py-2 text-center text-slate-300">{{ loan.disb_month_label }}</td>
                      <td class="px-2 py-2 text-center text-slate-300">{{ loan.tenor_months }}m</td>
                      <td class="px-2 py-2 text-center" style="color:var(--amber-ink);">{{ loan.flat_rate_pct }}%</td>
                      <td class="px-2 py-2 text-center text-cyan-400">{{ loan.dec_rate_pct }}%</td>
                      <td class="px-3 py-2 text-right font-normal" style="color:var(--blue-ink);">{{ fmtNum(loan.client_principal) }}</td>
                      <td class="px-2 py-2 text-right font-normal" style="color:var(--blue-ink);">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                      <td class="px-2 py-2 text-center text-white">{{ loan.bank_pct }}%</td>
                      <td class="px-2 py-2 text-right font-normal" style="color:var(--green-ink);">{{ fmtNum(loan.bank_principal) }}</td>
                      <td class="px-2 py-2 text-right font-normal" style="color:var(--green-ink);">{{ fmtNum(loan.bank_summary?.total_interest) }}</td>
                      <td class="px-2 py-2 text-center text-white">{{ loan.oda_pct }}%</td>
                      <td class="px-2 py-2 text-right font-normal" style="color:var(--amber-ink);">{{ fmtNum(loan.oda_principal) }}</td>
                      <td class="px-2 py-2 text-right font-normal" style="color:var(--amber-ink);">{{ fmtNum(loan.oda_summary?.total_interest) }}</td>
                    </tr>

                    <!-- Expanded schedule rows -->
                    <tr v-if="expandedReportRows.has(li)">
                      <td colspan="17" class="p-0">
                        <div class="overflow-x-auto" style="background:var(--card); border-bottom:2px solid var(--line);">
                          <table class="w-full text-xs" style="min-width:900px;">
                            <thead>
                              <tr style="background:var(--surface-2);">
                                <th class="text-left px-3 py-1.5 text-white">Period</th>
                                <th class="text-left px-2 py-1.5 text-white">Date</th>
                                <th class="text-left px-2 py-1.5 text-white">Type</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--blue-ink);">Client Opening</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--blue-ink);">Client Interest</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--blue-ink);">Client Principal</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--blue-ink);">Client Installment</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--amber-ink);">Client End Bal</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--green-ink);">Bank Interest</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--green-ink);">Bank Installment</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--green-ink);">Bank End Bal</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--amber-ink);">ODA Interest</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--amber-ink);">ODA Installment</th>
                                <th class="text-right px-2 py-1.5 font-semibold" style="color:var(--amber-ink);">ODA End Bal</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="(sp, si) in loan.client_schedule" :key="si"
                                :style="sp.row_type === 'disbursement'
                                  ? 'background:var(--green-soft);'
                                  : (si % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--card);')"
                                style="border-bottom:1px solid var(--line);">
                                <td class="px-3 py-1 text-white">{{ sp.period }}</td>
                                <td class="px-2 py-1 text-white">{{ sp.date }}</td>
                                <td class="px-2 py-1">
                                  <span :style="sp.row_type === 'disbursement' ? 'color:var(--green-ink);' : 'color:var(--mute);'">
                                    {{ sp.row_type }}
                                  </span>
                                </td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--blue-ink);">{{ fmtNum(sp.opening_balance) }}</td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--blue-ink);">{{ fmtNum(sp.interest ?? sp.interest_payment) }}</td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--blue-ink);">{{ fmtNum(sp.principal) }}</td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--blue-ink);">{{ fmtNum(sp.installment) }}</td>
                                <td class="px-2 py-1 text-right font-normal "
                                  :style="(sp.closing_balance ?? 0) <= 0.01 ? 'color:var(--green-ink);' : 'color:var(--amber-ink);'">
                                  {{ fmtNum(sp.closing_balance) }}
                                </td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--green-ink);">{{ fmtNum(loan.bank_schedule?.[si]?.interest ?? loan.bank_schedule?.[si]?.interest_payment) }}</td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--green-ink);">{{ fmtNum(loan.bank_schedule?.[si]?.installment) }}</td>
                                <td class="px-2 py-1 text-right font-normal "
                                  :style="(loan.bank_schedule?.[si]?.closing_balance ?? 0) <= 0.01 ? 'color:var(--green-ink);' : 'color:var(--green-ink);'">
                                  {{ fmtNum(loan.bank_schedule?.[si]?.closing_balance) }}
                                </td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--amber-ink);">{{ fmtNum(loan.oda_schedule?.[si]?.interest ?? loan.oda_schedule?.[si]?.interest_payment) }}</td>
                                <td class="px-2 py-1 text-right font-normal" style="color:var(--amber-ink);">{{ fmtNum(loan.oda_schedule?.[si]?.installment) }}</td>
                                <td class="px-2 py-1 text-right font-normal"
                                  :style="(loan.oda_schedule?.[si]?.closing_balance ?? 0) <= 0.01 ? 'color:var(--green-ink);' : 'color:var(--amber-ink);'">
                                  {{ fmtNum(loan.oda_schedule?.[si]?.closing_balance) }}
                                </td>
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

      <!-- ══ WRITE-UP SLIDE PANEL ═══════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="writeupOpen" class="fixed inset-0 flex justify-end" style="background:rgba(0,0,0,0.65); z-index:9999;">
          <div class="absolute inset-0" @click="writeupOpen = false"></div>
          <div class="relative h-full flex flex-col" style="width:min(98vw,600px); background:var(--bg); border-left:2px solid var(--line); z-index:10000;">
            <div class="flex items-center justify-between px-6 py-4 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-orange-400 font-semibold uppercase tracking-widest">Write-up</p>
                <p class="text-sm font-bold text-white mt-0.5">Consumer Finance Sales Projection</p>
              </div>
              <button @click="writeupOpen = false" class="text-white hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>

            <div class="px-6 pt-5 pb-3 overflow-y-auto flex-1">
              <p class="text-xs font-semibold uppercase tracking-widest text-orange-400 mb-3">Product Summary</p>
              <table class="w-full text-xs mb-5">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 text-cyan-300">Product</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Flat Rate</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Dec. Rate</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Tenor</th>
                    <th class="text-right px-3 py-2 text-cyan-300">Total Portfolio</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="ri"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-3 py-2 text-white">{{ row.product_name }}</td>
                    <td class="px-2 py-2 text-center" style="color:var(--amber-ink);">{{ row.flat_rate_monthly[0] ?? 30 }}%</td>
                    <td class="px-2 py-2 text-center text-cyan-400">{{ decreasingRate(row) }}%</td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.tenor_months }}m</td>
                    <td class="px-3 py-2 text-right text-cyan-400 font-semibold">
                      {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>

              <div v-if="results.length > 0" class="mb-5">
                <p class="text-xs font-semibold uppercase tracking-widest text-orange-400 mb-3">Key Totals</p>
                <div class="grid grid-cols-2 gap-3">
                  <div v-for="m in resultMetrics" :key="m.key"
                    class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                    <p class="text-xs text-white mb-1">{{ m.label }}</p>
                    <p class="text-sm font-bold text-white">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[m.key]) || 0), 0)) }}
                    </p>
                  </div>
                </div>
              </div>

              <p class="text-xs font-semibold uppercase tracking-widest text-orange-400 mb-2">Narrative Notes</p>
              <textarea v-model="writeupText" rows="8"
                placeholder="Add commentary about product assumptions, target segments, and expected performance…"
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
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

// ── Props ──────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  cfProducts:       Array,    // from company settings — consumer_finance_products
  savedRows:        Array,
  savedResults:     Array,
  gaMarginConsumer: Array,    // margin_consumer from GA
  gaOdaRate:        Array,    // odas_margin from GA
  gaCbeRates:       Array,    // net CBE corridor rates per month as % (corridor + changes)
  totalMonths:      Number,
})

// ── Flash ──────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(message, type = 'success') {
  flash.value = { message, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Status badge ───────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.consumer_finance
  if (!s)                                        return 'bg-slate-700 text-white'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation)                     return 'bg-amber-900 text-amber-300'
  if (s.is_saved)                                return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-white'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.consumer_finance
  if (!s)                                        return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Calendar helpers ───────────────────────────────────────────────────────────
const monthNames  = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
const monthIndexes = computed(() => Array.from({ length: totalMonths.value }, (_, i) => i))

function monthLabel(dateStr) {
  if (!dateStr) return ''
  const d = new Date(dateStr)
  return monthNames[d.getMonth()] + ' ' + String(d.getFullYear()).slice(2)
}

// ── Section toggles ────────────────────────────────────────────────────────────
const sections = reactive({ adminFee: true, fundingOda: true, fundingMtl: true, results: true })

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
// a GA margin saved as 0 is 0 (it took the default); the server sends GA's margins with a month with nothing saved
// filled from the month before (round 3), 2.75 for the ODA as the statements charge it
const gaRate = (series, i, fallback) => {
  const v = parseFloat(series?.[i])
  return Number.isFinite(v) ? v : fallback
}
const funding = reactive({
  // the equity share of a loan funded by the bank (By MTLs) and of one funded by the ODA (By ODAs): each its own table,
  // as Vero (round 3: one share was used for both)
  equity_pct:     Array.from({ length: totalMonths.value }, () => 20),
  oda_equity_pct: Array.from({ length: totalMonths.value }, () => 20),
  loans_rate: Array.from({ length: totalMonths.value }, (_, i) => gaRate(props.gaMarginConsumer, i, 3)),
  oda_rate:   Array.from({ length: totalMonths.value }, (_, i) => gaRate(props.gaOdaRate, i, 2.75)),
})
function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    funding[key][i] = val
  }
}
function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}
// Disbursement only for ODA-funded rows
function odaDisbursement(mi) {
  return rows.value
    .filter(r => r.funded_by === 'by_odas')
    .reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}
// Disbursement only for Bank MTL-funded rows
function mtlDisbursement(mi) {
  return rows.value
    .filter(r => r.funded_by !== 'by_odas')
    .reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}

// ── Row management ────────────────────────────────────────────────────────────
let _uid = 1
function blankRow(product) {
  return {
    _id:               _uid++,
    product_id:        product?.id   ?? null,
    product_name:      product?.name ?? '',
    flat_rate_monthly: Array.from({ length: totalMonths.value }, () => 30),
    tenor_months:      24,
    grace_months:      0,
    funded_by:         'by_bank',
    monthly_amounts:   Array.from({ length: totalMonths.value }, () => 0),
  }
}

function autoFundedBy(row) {
  row.funded_by = row.tenor_months > 12 ? 'by_bank' : 'by_odas'
}

function restoreRow(r) {
  // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js)
  const monthly = restoreSeries(r.portfolio_by_year, totalMonths.value, 0, { extend: 'default' })

  // Restore flat_rate_monthly — fill to totalMonths, default 30
  const flatRates = restoreSeries(r.flat_rate_monthly, totalMonths.value, 30)

  // Restore funding from the first row (shared structure)
  if (r === props.savedRows?.[0]) {
    // each table's equity is 100 − the debt share saved for it; a row saved before (one equity for both) gives both the
    // same share
    const equityOf = (debt) => restoreSeries(debt, totalMonths.value, 80).map(v => Math.max(0, 100 - v))
    if (Array.isArray(r.funding_loans_pct))
      funding.equity_pct.splice(0, totalMonths.value, ...equityOf(r.funding_loans_pct))
    else if (Array.isArray(r.funding_equity_pct))
      funding.equity_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_equity_pct, totalMonths.value, 20))
    if (Array.isArray(r.funding_oda_pct))
      funding.oda_equity_pct.splice(0, totalMonths.value, ...equityOf(r.funding_oda_pct))
    else if (Array.isArray(r.funding_equity_pct))
      funding.oda_equity_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_equity_pct, totalMonths.value, 20))
    if (Array.isArray(r.funding_loans_rate))
      funding.loans_rate.splice(0, totalMonths.value, ...restoreSeries(r.funding_loans_rate, totalMonths.value, 3))
    if (Array.isArray(r.funding_oda_rate))
      // Stored value is composed (CBE + margin) — subtract CBE to recover margin for display
      funding.oda_rate.splice(0, totalMonths.value, ...restoreSeries(r.funding_oda_rate, totalMonths.value, 0).map(
        (v, i) => parseFloat((Math.max(0, v - (props.gaCbeRates?.[i] ?? 0))).toFixed(4))
      ))
  }

  return {
    ...r,
    _id:               _uid++,
    flat_rate_monthly: flatRates,
    funded_by:         r.funded_by ?? (r.tenor_months > 12 ? 'by_bank' : 'by_odas'),
    monthly_amounts:   monthly,
  }
}

const rows = ref(
  props.savedRows?.length
    ? props.savedRows.map(restoreRow)
    : []
)

// Restore global rates from first saved row
if (props.savedRows?.length && props.savedRows[0].admin_fee_monthly?.length) {
  // fitted to the study's months, the months it gained keeping the last saved rate (round 3: a study that ends in
  // December now can be longer than the saved rates; they were taken as saved, the missing months 1 % on the server)
  globalRates.admin_fee = restoreSeries(props.savedRows[0].admin_fee_monthly, totalMonths.value, 1)
  globalRates.ecl_rate  = props.savedRows[0].ecl_rate_monthly ? restoreSeries(props.savedRows[0].ecl_rate_monthly, totalMonths.value, 1) : globalRates.ecl_rate
}

// Products already in rows
const usedProductIds = computed(() => new Set(rows.value.map(r => r.product_id)))

// Products that can still be added
const addableProducts = computed(() =>
  (props.cfProducts ?? []).filter(p => !usedProductIds.value.has(p.id))
)

function addRow(product) {
  rows.value.push(blankRow(product))
}
function removeRow(i) {
  rows.value.splice(i, 1)
}

// ── Flat rate helpers (microfinance-style) ────────────────────────────────────
function flatToDecreasingJS(flatPct, amortMonths) {
  if (amortMonths <= 0 || flatPct <= 0) return 0
  const n   = amortMonths
  const pmt = (flatPct / 100 / 12) + (1.0 / n)
  let irr   = flatPct / 100 / 12
  for (let i = 0; i < 200; i++) {
    if (Math.abs(irr) < 1e-12) break
    const disc = Math.pow(1 + irr, -n)
    const f    = pmt * (1 - disc) / irr - 1.0
    const df   = pmt * (
      (n * disc / (irr * (1 + irr))) - (1 - disc) / (irr * irr)
    )
    if (Math.abs(df) < 1e-14) break
    let irrNew = irr - f / df
    if (irrNew <= 0) irrNew = irr / 2
    if (Math.abs(irrNew - irr) < 1e-12) { irr = irrNew; break }
    irr = irrNew
  }
  return +(irr * 12 * 100).toFixed(2)
}

// Legacy helper used in write-up sidebar
function decreasingRate(row) {
  const flat  = parseFloat(row.flat_rate_monthly?.[0] ?? 30) || 30
  const amort = Math.max(1, row.tenor_months || 24)   // a consumer finance loan has no grace period (phase 4)
  return flatToDecreasingJS(flat, amort)
}

// Repeat flat rate to end of current year (same as microfinance repeatFlatRate)
function repeatFlatRate(ri, yr, mni) {
  const val  = rows.value[ri].flat_rate_monthly[flatIdx(yr, mni)]
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].flat_rate_monthly[index] = val
}

// ── Decreasing rate tooltip (microfinance pattern) ────────────────────────────
const decRateTooltip = ref(null)

function showDecRateCF(row, ri, yr, mni) {
  const flat  = row.flat_rate_monthly[flatIdx(yr, mni)] ?? 30
  const amort = Math.max(1, row.tenor_months || 24)   // no grace period (phase 4)
  const dec   = flatToDecreasingJS(flat, amort)
  decRateTooltip.value = { ri, yr, mni, dec: dec.toFixed(2) }
}

// ── Portfolio highlight ───────────────────────────────────────────────────────
const highlightedRow = ref(null)
function scrollToPortfolio(ri) {
  highlightedRow.value = ri
  document.getElementById('monthly-projection')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// ── Monthly amount helpers ─────────────────────────────────────────────────────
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
  return rows.value[ri].monthly_amounts[flatIdx(yr, mni)] || 0
}
function setAmt(ri, yr, mni, rawVal) {
  const cleaned = String(rawVal).replace(/,/g, '').trim()
  rows.value[ri].monthly_amounts[flatIdx(yr, mni)] = parseFloat(cleaned) || 0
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

// ── Results ────────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])
const resultMetrics = [
  { key: 'new_disbursements',     label: 'New Disbursements' },
  { key: 'outstanding_portfolio', label: 'Outstanding Portfolio' },
  { key: 'interest_income',       label: 'Interest Income' },
  { key: 'admin_fee_income',      label: 'Admin Fee Income' },
  { key: 'ecl_provision',         label: 'ECL Provision' },
  { key: 'bank_funding_cost',     label: 'Bank MTL Funding Cost' },
  { key: 'oda_funding_cost',      label: 'ODA Funding Cost' },
  { key: 'principal_collected',   label: 'Principal Collected' },
  { key: 'active_contracts',      label: 'Active Contracts' },
]

// ── Format helper ──────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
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
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/consumer-finance/report`
    const res = await fetch(url, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin',
    })
    if (!res.ok) throw new Error(`Server error ${res.status}`)
    const contentType = res.headers.get('content-type') ?? ''
    if (!contentType.includes('application/json')) {
      const text = await res.text()
      throw new Error('Non-JSON response: ' + text.slice(0, 150))
    }
    const json = await res.json()
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash('No disbursements found. Enter monthly amounts, Save, then Calculate first.', 'error')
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

// ── Write-up ───────────────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref('')

// ── Save & Next ────────────────────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'consumer_finance', props.company.id, props.study.id))

// ── Build payload ──────────────────────────────────────────────────────────────
function buildPayload() {
  rows.value.forEach(r => {
    r.admin_fee_monthly = [...globalRates.admin_fee]
    r.ecl_rate_monthly  = [...globalRates.ecl_rate]
  })
  // Derive debt % from equity % per row's funding type
  const derivedLoansPct = funding.equity_pct.map(e => Math.max(0, 100 - (e || 0)))
  const derivedOdaPct   = funding.oda_equity_pct.map(e => Math.max(0, 100 - (e || 0)))
  return {
    rows: rows.value.map(r => ({
      product_id:          r.product_id,
      product_name:        r.product_name,
      flat_rate_monthly:   [...(r.flat_rate_monthly ?? [])],
      funded_by:           r.funded_by ?? 'by_bank',
      tenor_months:        r.tenor_months,
      grace_months:        0,   // a consumer finance loan has no grace period (phase 4)
      portfolio_by_year: withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
      admin_fee_monthly:   r.admin_fee_monthly,
      ecl_rate_monthly:    r.ecl_rate_monthly,
      funding_equity_pct:  [...funding.equity_pct],
      funding_loans_pct:   derivedLoansPct,
      funding_loans_rate:  [...funding.loans_rate],
      funding_oda_pct:     derivedOdaPct,
      // Send composed ODA rate: CBE corridor + ODA margin — controller uses this directly ÷100
      funding_oda_rate:    funding.oda_rate.map((margin, i) =>
        parseFloat(((props.gaCbeRates?.[i] ?? 0) + (margin ?? 0)).toFixed(4))
      ),
    })),
  }
}

// the first message the server gave for a refused save or calculation (round 3), if any
const firstError = (errors) => Object.values(errors ?? {}).find(m => typeof m === 'string' && m !== '') ?? null

// ── Save ───────────────────────────────────────────────────────────────────────
const saving = ref(false)
function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/consumer-finance`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash('Consumer Finance data saved successfully.') },
      onError:   (errors) => { saving.value = false; showFlash(firstError(errors) ?? 'Save failed. Please try again.', 'error') },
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
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/consumer-finance`,
    buildPayload(),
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

// ── Calculate ──────────────────────────────────────────────────────────────────
const calculating = ref(false)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/consumer-finance/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        calculating.value = false
        showFlash('Consumer Finance projection calculated successfully.')
      },
      onError: (errors) => {
        calculating.value = false
        // the server says why (a loan that cannot be calculated, or no rows saved)
        showFlash(firstError(errors) ?? 'Calculation failed. Save rows first, then try again.', 'error')
      },
      onFinish: () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.cell-input {
  background: var(--blue-soft);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 3px 6px;
  font-size: 0.7rem;
  outline: none;
}
.cell-input:focus { border-color: #fb923c; }

.amt-input {
  background: var(--blue-soft);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.72rem;
  outline: none;
  text-align: right;
  width: 88px;
  transition: width 0.15s ease, border-color 0.15s ease;
  -moz-appearance: textfield;
}
.amt-input:focus {
  border-color: #fb923c;
  width: 130px;
}
.amt-input::placeholder { color: var(--faint); }
.amt-input::-webkit-outer-spin-button,
.amt-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }
</style>