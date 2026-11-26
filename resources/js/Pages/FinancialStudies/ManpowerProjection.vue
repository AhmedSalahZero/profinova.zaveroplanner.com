<template>
  <Head :title="`Manpower — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="manpower" :streams="revenueStreams" :statuses="sectionStatuses" />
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
                <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Manpower Plan</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Department Manpower Projection</h1>
              <p class="text-sm mt-0.5" style="color:var(--mute);">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">

              <!-- Summary pill -->
              <div v-if="rows.length > 0"
                class="hidden md:flex items-center gap-2 rounded-lg px-4 py-2 text-xs"
                style="background:var(--surface-2); border:1px solid var(--line);">
                <span style="color:var(--ink);">Total Positions: <span class="font-semibold text-cyan-400">{{ rows.length }}</span></span>
                <span style="color:var(--ink);">Monthly Cost (Y1 avg): <span class="font-semibold" style="color:var(--green-ink);">{{ fmt(totalMonthlyCostY1) }}</span></span>
              </div>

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
              <button @click="saveRows" :disabled="saving || calculating"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Calculate -->
              <button @click="calculate" :disabled="calculating || saving || rows.length === 0"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Save & Next -->
              <button v-if="nextStep" @click="saveAndNext" :disabled="saving || calculating"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                Save & Next → {{ nextStep.label }}
              </button>

            </div>
          </div>
        </div>
      </div>

      <!-- Flash -->
      <div v-if="flashMsg"
        class="mx-4 sm:mx-6 lg:mx-8 mt-4 px-4 py-3 rounded-lg text-sm font-medium flex items-center gap-2"
        :style="flashMsg.type === 'success'
          ? 'background:var(--green-soft); border:1px solid #10b981; color:var(--green-ink);'
          : 'background:var(--red-soft); border:1px solid #ef4444; color:var(--red-ink);'">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path v-if="flashMsg.type === 'success'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M5 13l4 4L19 7"/>
          <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        {{ flashMsg.text }}
      </div>

      <!-- ── INFO BANNER — no department titles set up ──────────────────── -->
      <div v-if="allTitles.length === 0"
        class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-5 rounded-xl"
        style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
        <div class="flex items-start gap-3">
          <svg class="w-5 h-5 mt-0.5 flex-shrink-0" style="color:var(--amber-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <div>
            <p class="font-semibold" style="color:var(--amber-ink);">No Department Titles Configured</p>
            <p class="text-sm mt-1" style="color:var(--amber-ink);">
              Go to <strong>Company Settings → Manpower</strong> and add department titles (non-branch) first.
              Branch staff (Loan Officers, Branch Managers) are planned in the Microfinance Branches section.
            </p>
          </div>
        </div>
      </div>

      <!-- ── CONTENT ─────────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-6">

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!-- SECTION 1 — Department Titles Grid                                -->
        <!-- ══════════════════════════════════════════════════════════════════ -->
        <div v-if="allTitles.length > 0" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <!-- Section header -->
          <div class="flex items-center justify-between px-6 py-4" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Section 1</p>
              <p class="text-base font-bold text-white mt-0.5">Position Configuration</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">
                Titles from Company Settings — headcount entered per month below.
                Salary Tax ({{ defaultTaxRate }}%) &amp; Social Insurance ({{ defaultSocInsRate }}%) pre-filled from study assumptions, editable per row.
              </p>
            </div>
          </div>

          <!-- Department tabs -->
          <div class="flex items-center gap-2 px-6 py-3 overflow-x-auto" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <button v-for="dept in departmentData" :key="dept.id"
              @click="activeDept = dept.id"
              :class="activeDept === dept.id ? 'active-dept-tab' : 'inactive-dept-tab'"
              class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors flex-shrink-0">
              {{ dept.name }}
              <span class="px-1.5 py-0.5 rounded-full text-xs font-bold"
                :style="activeDept === dept.id
                  ? 'background:rgba(255,255,255,0.2);'
                  : 'background:var(--card); color:var(--mute);'">
                {{ rowsByDept(dept.id).length }}
              </span>
            </button>
            <!-- All departments tab -->
            <button @click="activeDept = null"
              :class="activeDept === null ? 'active-dept-tab' : 'inactive-dept-tab'"
              class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors flex-shrink-0">
              All Departments
              <span class="px-1.5 py-0.5 rounded-full text-xs font-bold"
                :style="activeDept === null
                  ? 'background:rgba(255,255,255,0.2);'
                  : 'background:var(--card); color:var(--mute);'">
                {{ rows.length }}
              </span>
            </button>
          </div>

          <!-- Config table — only non-branch titles from settings -->
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                <tr>
                  <th class="text-left py-3 px-4 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:60px;">#</th>
                  <th class="text-left py-3 px-4 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:160px;">Department</th>
                  <th class="text-left py-3 px-4 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:200px;">Job Title</th>
                  <th class="text-center py-3 px-3 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:120px;">Net Salary ({{ study.study_currency }})</th>
                  <th class="text-center py-3 px-3 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:100px;">Salary Tax %</th>
                  <th class="text-center py-3 px-3 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:100px;">Social Ins. %</th>
                  <th class="text-center py-3 px-3 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:100px;">Annual Incr. %</th>
                  <th class="text-center py-3 px-3 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink); min-width:110px;"
                    title="Of the first month's headcount, how many were already employed when the study starts (they already have their per-employee assets). Empty: everyone for an existing company, nobody for a new one.">Employed at Start</th>
                  <th class="text-center py-3 px-3 text-xs font-semibold uppercase tracking-widest" style="color:var(--green-ink); min-width:120px;">Gross/month (auto)</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in visibleRows" :key="row._id">
                  <tr style="border-bottom:1px solid var(--line);"
                    class="transition-colors"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

                    <!-- Row number -->
                    <td class="py-3 px-4">
                      <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold"
                        style="background:var(--blue-soft); color:var(--blue-ink);">{{ ri + 1 }}</span>
                    </td>

                    <!-- Department -->
                    <td class="py-3 px-4">
                      <span class="text-xs font-medium px-2 py-1 rounded" style="background:var(--card); color:var(--mute);">
                        {{ row.department_name }}
                      </span>
                    </td>

                    <!-- Title -->
                    <td class="py-3 px-4">
                      <span class="text-sm font-medium text-white">{{ row.title_name }}</span>
                    </td>

                    <!-- Net Salary -->
                    <td class="py-3 px-3">
                      <input type="number" min="0" step="1" v-model.number="row.net_salary"
                        class="cell-input text-center w-full"
                        placeholder="0"/>
                    </td>

                    <!-- Salary Tax % -->
                    <td class="py-3 px-3">
                      <div class="flex items-center gap-1">
                        <input type="number" min="0" max="100" step="0.01" v-model.number="row.salary_taxes_pct"
                          class="cell-input text-center w-full"/>
                        <span class="text-xs" style="color:var(--mute);">%</span>
                      </div>
                    </td>

                    <!-- Social Insurance % -->
                    <td class="py-3 px-3">
                      <div class="flex items-center gap-1">
                        <input type="number" min="0" max="100" step="0.01" v-model.number="row.social_insurance_pct"
                          class="cell-input text-center w-full"/>
                        <span class="text-xs" style="color:var(--mute);">%</span>
                      </div>
                    </td>

                    <!-- Annual Increase % -->
                    <td class="py-3 px-3">
                      <div class="flex items-center gap-1">
                        <input type="number" min="0" max="100" step="0.01" v-model.number="row.annual_increase_pct"
                          class="cell-input text-center w-full"/>
                        <span class="text-xs" style="color:var(--mute);">%</span>
                      </div>
                    </td>

                    <!-- Employed at the start (phase 6: per-employee assets are bought for new hires only) -->
                    <td class="py-3 px-3">
                      <input type="number" min="0" step="1" :max="row.y1_count[0] || 0" v-model.number="row.existing_count"
                        :disabled="operationStart > 0" :title="operationStart > 0 ? beforeOperationTitle(study) + ': the staff at the start are the first month' : undefined"
                        data-test="existing-count" class="cell-input text-center w-full" placeholder="—"/>
                    </td>

                    <!-- Gross/month auto -->
                    <td class="py-3 px-3 text-center">
                      <span class="font-semibold text-sm" style="color:var(--green-ink);">{{ fmt(grossPerMonth(row)) }}</span>
                    </td>
                  </tr>
                </template>

                <!-- Empty state -->
                <tr v-if="visibleRows.length === 0">
                  <td colspan="9" class="py-10 text-center text-sm" style="color:var(--mute);">
                    No titles in this department. Add them in Company Settings → Manpower.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!-- SECTION 2 — Monthly Headcount Grid                                -->
        <!-- ══════════════════════════════════════════════════════════════════ -->
        <div v-if="rows.length > 0" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Section 2</p>
              <p class="text-base font-bold text-white mt-0.5">Headcount Plan</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">
                Enter number of employees per position per month.
                Y1 &amp; Y2 are monthly. Y3+ are annual averages.
              </p>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                <tr>
                  <th class="text-left py-3 px-4 text-xs font-semibold uppercase tracking-widest sticky left-0 z-10"
                    style="color:var(--blue-ink); min-width:220px; background:var(--surface-2);">Position</th>

                  <!-- Y1 months -->
                  <th v-for="(lbl, mi) in allMonthLabels.y1" :key="'h-y1-'+mi"
                    class="text-center py-3 px-2 text-xs font-medium whitespace-nowrap"
                    style="color:var(--blue-ink); min-width:60px;">{{ lbl }}</th>

                  <!-- Y1 total -->
                  <th class="text-center py-3 px-2 text-xs font-semibold whitespace-nowrap"
                    style="color:var(--green-ink); min-width:80px; background:var(--green-soft);">Y1 Total</th>

                  <!-- Y2 months -->
                  <th v-for="(lbl, mi) in allMonthLabels.y2" :key="'h-y2-'+mi"
                    class="text-center py-3 px-2 text-xs font-medium whitespace-nowrap"
                    style="color:var(--k4); min-width:60px;">{{ lbl }}</th>

                  <!-- Y2 total if exists -->
                  <th v-if="allMonthLabels.y2.length > 0"
                    class="text-center py-3 px-2 text-xs font-semibold whitespace-nowrap"
                    style="color:var(--green-ink); min-width:80px; background:var(--green-soft);">Y2 Total</th>

                  <!-- Y3+ annual -->
                  <th v-for="(yr, yi) in allMonthLabels.annual" :key="'h-ya-'+yi"
                    class="text-center py-3 px-2 text-xs font-semibold whitespace-nowrap"
                    style="color:var(--green-ink); min-width:80px;">{{ yr }}</th>

                  <!-- Grand total -->
                  <th class="text-center py-3 px-2 text-xs font-semibold whitespace-nowrap"
                    style="color:var(--amber-ink); min-width:100px; background:var(--card);">Grand Total</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in rows" :key="row._id">
                  <tr style="border-bottom:1px solid var(--line);"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

                    <!-- Position name sticky -->
                    <td class="py-2 px-4 sticky left-0 z-10" :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                      <div class="text-sm font-medium text-white truncate" style="max-width:200px;">{{ row.title_name }}</div>
                      <div class="text-xs mt-0.5" style="color:var(--mute);">{{ row.department_name }}</div>
                    </td>

                    <!-- Y1 monthly headcount -->
                    <td v-for="(lbl, mi) in allMonthLabels.y1" :key="'r-y1-'+mi" class="py-2 px-1">
                      <input type="number" min="0" step="1" v-model.number="row.y1_count[mi]" :data-test="`y1-${mi}`" :disabled="beforeOperation('y1', mi)" :title="beforeOperation('y1', mi) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation('y1', mi) }" @change="mi === 0 && syncBeforeOperation(row)"
                        class="cell-input text-center w-full" style="min-width:56px;"/>
                      <button v-if="mi < allMonthLabels.y1.length - 1"
                        type="button" @click="copyRight(row.y1_count, mi)"
                        class="w-full flex items-center justify-center mt-0.5 transition-colors opacity-50 hover:opacity-100"
                        style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));" title="Copy to all months →">
                        <span class="text-xs leading-none tracking-tighter">···</span>
                      </button>
                      <div v-else class="mt-0.5 h-4"></div>
                    </td>

                    <!-- Y1 total -->
                    <td class="py-2 px-2 text-center" style="background:var(--green-soft);">
                      <span class="text-xs font-semibold" style="color:var(--green-ink);">{{ rowY1Total(row) }}</span>
                    </td>

                    <!-- Y2 monthly headcount -->
                    <td v-for="(lbl, mi) in allMonthLabels.y2" :key="'r-y2-'+mi" class="py-2 px-1">
                      <input type="number" min="0" step="1" v-model.number="row.y2_count[mi]" :disabled="beforeOperation('y2', mi)" :title="beforeOperation('y2', mi) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation('y2', mi) }"
                        class="cell-input text-center w-full" style="min-width:56px;"/>
                      <button v-if="mi < allMonthLabels.y2.length - 1"
                        type="button" @click="copyRight(row.y2_count, mi)"
                        class="w-full flex items-center justify-center mt-0.5 transition-colors opacity-50 hover:opacity-100"
                        style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));" title="Copy to all months →">
                        <span class="text-xs leading-none tracking-tighter">···</span>
                      </button>
                      <div v-else class="mt-0.5 h-4"></div>
                    </td>

                    <!-- Y2 total if exists -->
                    <td v-if="allMonthLabels.y2.length > 0" class="py-2 px-2 text-center" style="background:var(--green-soft);">
                      <span class="text-xs font-semibold" style="color:var(--green-ink);">{{ rowY2Total(row) }}</span>
                    </td>

                    <!-- Y3+ annual headcount -->
                    <td v-for="(yr, yi) in allMonthLabels.annual" :key="'r-ya-'+yi" class="py-2 px-1">
                      <input type="number" min="0" step="1" v-model.number="row.annual_count[yi]" :disabled="beforeOperation('annual', yi)" :title="beforeOperation('annual', yi) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation('annual', yi) }"
                        class="cell-input text-center w-full" style="min-width:72px;"/>
                      <button v-if="yi < allMonthLabels.annual.length - 1"
                        type="button" @click="copyRight(row.annual_count, yi)"
                        class="w-full flex items-center justify-center mt-0.5 transition-colors opacity-50 hover:opacity-100"
                        style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));" title="Copy to all years →">
                        <span class="text-xs leading-none tracking-tighter">···</span>
                      </button>
                      <div v-else class="mt-0.5 h-4"></div>
                    </td>

                    <!-- Grand total headcount -->
                    <td class="py-2 px-2 text-center" style="background:var(--card);">
                      <span class="text-xs font-semibold" style="color:var(--amber-ink);">{{ rowGrandTotal(row) }}</span>
                    </td>
                  </tr>
                </template>

                <!-- Totals row -->
                <tr style="background:var(--surface-2); border-top:2px solid var(--line);">
                  <td class="py-3 px-4 text-xs font-bold uppercase tracking-widest sticky left-0 z-10" style="color:var(--blue-ink); background:var(--surface-2);">
                    Total Headcount
                  </td>
                  <td v-for="(lbl, mi) in allMonthLabels.y1" :key="'tot-y1-'+mi"
                    class="py-3 px-1 text-center text-xs font-bold" style="color:var(--blue-ink);">
                    {{ colTotalY1(mi) }}
                  </td>
                  <td class="py-3 px-2 text-center" style="background:var(--green-soft);">
                    <span class="text-xs font-bold" style="color:var(--green-ink);">{{ grandColTotalY1 }}</span>
                  </td>
                  <td v-for="(lbl, mi) in allMonthLabels.y2" :key="'tot-y2-'+mi"
                    class="py-3 px-1 text-center text-xs font-bold" style="color:var(--k4);">
                    {{ colTotalY2(mi) }}
                  </td>
                  <td v-if="allMonthLabels.y2.length > 0" class="py-3 px-2 text-center" style="background:var(--green-soft);">
                    <span class="text-xs font-bold" style="color:var(--green-ink);">{{ grandColTotalY2 }}</span>
                  </td>
                  <td v-for="(yr, yi) in allMonthLabels.annual" :key="'tot-ya-'+yi"
                    class="py-3 px-1 text-center text-xs font-bold" style="color:var(--green-ink);">
                    {{ colTotalAnnual(yi) }}
                  </td>
                  <td class="py-3 px-2 text-center" style="background:var(--card);">
                    <span class="text-xs font-bold" style="color:var(--amber-ink);">{{ grandTotal }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!-- SECTION 3 — Results: Monthly Cost Schedule                        -->
        <!-- ══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Section 3</p>
              <p class="text-base font-bold text-white mt-0.5">Manpower Cost Schedule — Calculated Results</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">
                Salary taxes &amp; social insurance for month M are <strong style="color:var(--amber-ink);">payable in month M+1</strong> (one-month lag).
              </p>
            </div>
            <button @click="resultsExpanded = !resultsExpanded"
              class="text-xs px-3 py-1.5 rounded-lg transition-colors"
              style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);">
              {{ resultsExpanded ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-if="resultsExpanded" class="overflow-x-auto">

            <!-- Department breakdown toggle -->
            <div class="flex items-center gap-3 px-6 py-3" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <span class="text-xs font-medium" style="color:var(--mute);">Breakdown by:</span>
              <button @click="resultView = 'total'"
                class="text-xs px-3 py-1.5 rounded-lg transition-colors"
                :style="resultView === 'total'
                  ? 'background:#1d4ed8; color:#fff;'
                  : 'background:var(--card); border:1px solid var(--line); color:var(--mute);'">
                Total
              </button>
              <button @click="resultView = 'dept'"
                class="text-xs px-3 py-1.5 rounded-lg transition-colors"
                :style="resultView === 'dept'
                  ? 'background:#1d4ed8; color:#fff;'
                  : 'background:var(--card); border:1px solid var(--line); color:var(--mute);'">
                By Department
              </button>
            </div>

            <!-- Total view -->
            <table v-if="resultView === 'total'" class="w-full text-sm">
              <thead style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                <tr>
                  <th class="text-left py-3 px-4 text-xs font-semibold uppercase tracking-widest sticky left-0 z-10"
                    style="color:var(--blue-ink); min-width:240px; background:var(--surface-2);">Row</th>
                  <th v-for="r in results" :key="r.month_index"
                    class="text-center py-3 px-2 text-xs font-medium whitespace-nowrap"
                    style="color:var(--blue-ink); min-width:90px;">
                    {{ fmtMonth(r.month) }}
                  </th>
                  <th class="text-center py-3 px-3 text-xs font-semibold whitespace-nowrap"
                    style="color:var(--amber-ink); min-width:110px; background:var(--card);">Total</th>
                </tr>
              </thead>
              <tbody>
                <!-- Net Salary Cost -->
                <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                  <td class="py-3 px-4 text-sm font-medium text-white sticky left-0 z-10" style="background:var(--surface-2);">
                    Net Salary Cost
                    <div class="text-xs mt-0.5" style="color:var(--mute);">Total take-home pay</div>
                  </td>
                  <td v-for="r in results" :key="r.month_index" class="py-3 px-2 text-center text-xs text-white whitespace-nowrap">
                    {{ fmt(r.net_salary_cost) }}
                  </td>
                  <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">
                    {{ fmt(sumResults('net_salary_cost')) }}
                  </td>
                </tr>

                <!-- Salary Taxes Expense -->
                <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                  <td class="py-3 px-4 text-sm font-medium text-white sticky left-0 z-10" style="background:var(--surface-2);">
                    Salary Taxes (P&L)
                    <div class="text-xs mt-0.5" style="color:var(--mute);">Accrued this month → paid next month</div>
                  </td>
                  <td v-for="r in results" :key="r.month_index" class="py-3 px-2 text-center text-xs text-white whitespace-nowrap">
                    {{ fmt(r.salary_taxes_expense) }}
                  </td>
                  <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">
                    {{ fmt(sumResults('salary_taxes_expense')) }}
                  </td>
                </tr>

                <!-- Salary Taxes Payable (B/S) -->
                <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                  <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--surface-2);">
                    <div class="flex items-center gap-2">
                      <span class="w-2 h-2 rounded-full flex-shrink-0" style="background:#fbbf24;"></span>
                      <div>
                        <div class="text-sm font-medium" style="color:var(--amber-ink);">Salary Taxes Payable (B/S)</div>
                        <div class="text-xs mt-0.5" style="color:var(--mute);">Balance sheet liability — cleared next month</div>
                      </div>
                    </div>
                  </td>
                  <td v-for="r in results" :key="r.month_index" class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--amber-ink);">
                    {{ fmt(r.salary_taxes_payable) }}
                  </td>
                  <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">
                    —
                  </td>
                </tr>

                <!-- Social Insurance Expense -->
                <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                  <td class="py-3 px-4 text-sm font-medium text-white sticky left-0 z-10" style="background:var(--surface-2);">
                    Social Insurance (P&L)
                    <div class="text-xs mt-0.5" style="color:var(--mute);">Accrued this month → paid next month</div>
                  </td>
                  <td v-for="r in results" :key="r.month_index" class="py-3 px-2 text-center text-xs text-white whitespace-nowrap">
                    {{ fmt(r.social_ins_expense) }}
                  </td>
                  <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">
                    {{ fmt(sumResults('social_ins_expense')) }}
                  </td>
                </tr>

                <!-- Social Insurance Payable (B/S) -->
                <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                  <td class="py-3 px-4 sticky left-0 z-10" style="background:var(--surface-2);">
                    <div class="flex items-center gap-2">
                      <span class="w-2 h-2 rounded-full flex-shrink-0" style="background:#fbbf24;"></span>
                      <div>
                        <div class="text-sm font-medium" style="color:var(--amber-ink);">Social Insurance Payable (B/S)</div>
                        <div class="text-xs mt-0.5" style="color:var(--mute);">Balance sheet liability — cleared next month</div>
                      </div>
                    </div>
                  </td>
                  <td v-for="r in results" :key="r.month_index" class="py-3 px-2 text-center text-xs whitespace-nowrap" style="color:var(--amber-ink);">
                    {{ fmt(r.social_ins_payable) }}
                  </td>
                  <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">
                    —
                  </td>
                </tr>

                <!-- Gross Salary Cost (total) -->
                <tr style="background:var(--surface-2); border-top:2px solid var(--line);">
                  <td class="py-3 px-4 text-sm font-bold text-white sticky left-0 z-10" style="background:var(--surface-2);">
                    Total Gross Cost
                    <div class="text-xs mt-0.5" style="color:var(--mute);">Net + Tax + Social Insurance</div>
                  </td>
                  <td v-for="r in results" :key="r.month_index" class="py-3 px-2 text-center text-xs font-bold whitespace-nowrap" style="color:var(--green-ink);">
                    {{ fmt(r.gross_salary_cost) }}
                  </td>
                  <td class="py-3 px-3 text-center text-xs font-bold whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">
                    {{ fmt(sumResults('gross_salary_cost')) }}
                  </td>
                </tr>
              </tbody>
            </table>

            <!-- Department breakdown view -->
            <div v-if="resultView === 'dept'">
              <template v-for="deptName in uniqueResultDepts" :key="deptName">
                <div class="px-6 py-3" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                  <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--blue-ink);">{{ deptName }}</span>
                </div>
                <table class="w-full text-sm">
                  <tbody>
                    <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                      <td class="py-2 px-4 text-xs text-white sticky left-0 z-10" style="background:var(--surface-2); min-width:200px;">Net Salary</td>
                      <td v-for="r in results" :key="r.month_index"
                        class="py-2 px-2 text-center text-xs text-white whitespace-nowrap">
                        {{ fmt(r.department_breakdown?.[deptName]?.net ?? 0) }}
                      </td>
                      <td class="py-2 px-3 text-center text-xs font-bold" style="color:var(--amber-ink); background:var(--card); min-width:110px;">
                        {{ fmt(sumDeptResults(deptName, 'net')) }}
                      </td>
                    </tr>
                    <tr style="border-bottom:1px solid var(--line); background:var(--surface-2);">
                      <td class="py-2 px-4 text-xs sticky left-0 z-10" style="color:var(--amber-ink); background:var(--surface-2);">Taxes + Social Ins.</td>
                      <td v-for="r in results" :key="r.month_index"
                        class="py-2 px-2 text-center text-xs whitespace-nowrap" style="color:var(--amber-ink);">
                        {{ fmt((r.department_breakdown?.[deptName]?.taxes ?? 0) + (r.department_breakdown?.[deptName]?.soc_ins ?? 0)) }}
                      </td>
                      <td class="py-2 px-3 text-center text-xs font-bold" style="color:var(--amber-ink); background:var(--card);">
                        {{ fmt(sumDeptResults(deptName, 'taxes') + sumDeptResults(deptName, 'soc_ins')) }}
                      </td>
                    </tr>
                    <tr style="border-bottom:2px solid var(--line); background:var(--surface-2);">
                      <td class="py-2 px-4 text-xs font-bold sticky left-0 z-10" style="color:var(--green-ink); background:var(--surface-2);">Gross Cost</td>
                      <td v-for="r in results" :key="r.month_index"
                        class="py-2 px-2 text-center text-xs font-bold whitespace-nowrap" style="color:var(--green-ink);">
                        {{ fmt(r.department_breakdown?.[deptName]?.gross ?? 0) }}
                      </td>
                      <td class="py-2 px-3 text-center text-xs font-bold" style="color:var(--green-ink); background:var(--green-soft);">
                        {{ fmt(sumDeptResults(deptName, 'gross')) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </template>
            </div>

          </div>
        </div>

        <!-- ── No titles warning ──────────────────────────────────────────── -->
        <div v-if="rows.length === 0 && allTitles.length === 0" class="py-20 text-center">
          <svg class="w-12 h-12 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color:var(--faint);">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
          </svg>
          <p class="text-base font-semibold mb-2" style="color:var(--mute);">No Department Manpower Titles Found</p>
          <p class="text-sm" style="color:var(--faint);">Add titles in Company Settings → Manpower (non-branch positions)</p>
        </div>

      </div><!-- end content -->
    </div>

      <!-- ══════════════════════════════════════════════════════════════════ -->
      <!-- WRITE-UP SLIDE-OVER PANEL                                         -->
      <!-- ══════════════════════════════════════════════════════════════════ -->
      <div v-if="writeupOpen" class="fixed inset-0 z-50 flex justify-end"
        style="background:rgba(0,0,0,0.55);" @click.self="writeupOpen = false">
        <div class="h-full w-full max-w-lg flex flex-col" style="background:var(--card); border-left:1px solid var(--line);">

          <!-- Panel header -->
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Write-up</p>
              <p class="text-sm font-bold text-white mt-0.5">Department Manpower Plan</p>
            </div>
            <button @click="writeupOpen = false" class="text-white hover:text-white transition-colors">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="px-6 pt-5 pb-3 overflow-y-auto flex-1 space-y-5">

            <!-- Department summary table -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--blue-ink);">Positions by Department</p>
              <table class="w-full text-xs">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2" style="color:var(--blue-ink);">Department</th>
                    <th class="text-center px-2 py-2" style="color:var(--blue-ink);">Positions</th>
                    <th class="text-right px-3 py-2" style="color:var(--blue-ink);">Monthly Cost (Y1 avg)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(dept, di) in departmentData" :key="dept.id"
                    :style="di % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-3 py-2 text-white">{{ dept.name }}</td>
                    <td class="px-2 py-2 text-center" style="color:var(--mute);">{{ rowsByDept(dept.id).length }}</td>
                    <td class="px-3 py-2 text-right font-semibold" style="color:var(--green-ink);">
                      {{ fmt(deptMonthlyCostY1(dept.id)) }}
                    </td>
                  </tr>
                  <tr style="background:var(--surface-2); border-top:1px solid var(--line);">
                    <td class="px-3 py-2 font-bold text-white">Total</td>
                    <td class="px-2 py-2 text-center font-bold text-white">{{ rows.length }}</td>
                    <td class="px-3 py-2 text-right font-bold" style="color:var(--green-ink);">{{ fmt(totalMonthlyCostY1) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Calculated totals — shown only after Calculate -->
            <div v-if="results.length > 0">
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--blue-ink);">Calculated Totals (Full Study)</p>
              <div class="grid grid-cols-2 gap-3">
                <div class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                  <p class="text-xs mb-1" style="color:var(--mute);">Total Gross Cost</p>
                  <p class="text-sm font-bold text-white">{{ fmt(sumResults('gross_salary_cost')) }}</p>
                </div>
                <div class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                  <p class="text-xs mb-1" style="color:var(--mute);">Total Net Salary</p>
                  <p class="text-sm font-bold text-white">{{ fmt(sumResults('net_salary_cost')) }}</p>
                </div>
                <div class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                  <p class="text-xs mb-1" style="color:var(--amber-ink);">Total Salary Taxes (P&L)</p>
                  <p class="text-sm font-bold" style="color:var(--amber-ink);">{{ fmt(sumResults('salary_taxes_expense')) }}</p>
                </div>
                <div class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                  <p class="text-xs mb-1" style="color:var(--amber-ink);">Total Social Insurance (P&L)</p>
                  <p class="text-sm font-bold" style="color:var(--amber-ink);">{{ fmt(sumResults('social_ins_expense')) }}</p>
                </div>
              </div>
            </div>

            <!-- Narrative textarea -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-2" style="color:var(--blue-ink);">Narrative Notes</p>
              <textarea v-model="writeupText" rows="8"
                placeholder="Add commentary about staffing assumptions, hiring plan, cost drivers…"
                class="w-full rounded-lg px-3 py-2 text-sm resize-y"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink); outline:none;">
              </textarea>
            </div>

          </div>

          <!-- Panel footer -->
          <div class="px-6 py-4 flex items-center gap-3" style="border-top:1px solid var(--line);">
            <button @click="saveWriteup" :disabled="savingWriteup"
              class="flex-1 text-white text-sm font-semibold py-2 rounded-lg disabled:opacity-50 transition-colors"
              style="background:#1d4ed8;">
              {{ savingWriteup ? 'Saving…' : 'Save Write-up' }}
            </button>
            <button @click="writeupOpen = false"
              class="px-4 py-2 text-sm rounded-lg transition-colors"
              style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);">
              Close
            </button>
          </div>

        </div>
      </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { operationStartIndex, beforeOperationTitle, studyTotalMonths } from '@/Utils/studyCalendar.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { grossSalary } from '@/Utils/salaryGrossUp.js'

// ── Props ──────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          { type: Object, required: true },
  study:            { type: Object, required: true },
  departmentData:   { type: Array, default: () => [] },
  savedRows:        { type: Array, default: () => [] },
  savedResults:     { type: Array, default: () => [] },
  defaultTaxRate:   { type: Number, default: 0 },
  defaultSocInsRate:{ type: Number, default: 0 },
  revenueStreams:   { type: Array, default: () => [] },
  sectionStatuses:  { type: Object, default: () => ({}) },
  writeupText:      { type: String, default: '' },
})

// ── Status badge ───────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.manpower
  if (!s) return 'text-gray-400 bg-[#0C1829]'
  if (s.is_calculated && !s.needs_recalculation) return 'text-green-300 bg-green-900/40'
  if (s.needs_recalculation) return 'text-amber-300 bg-amber-900/40'
  if (s.is_saved) return 'text-blue-300 bg-blue-900/40'
  return 'text-gray-400 bg-[#0C1829]'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.manpower
  if (!s) return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return 'Calculated'
  if (s.needs_recalculation) return 'Needs Recalculation'
  if (s.is_saved) return 'Saved'
  return 'Not Started'
})

// ── Save & Next step ───────────────────────────────────────────────────────
const nextStep = computed(() => {
  // Manpower is always followed by Expenses (fixed, not stream-dependent)
  return { label: 'Expenses', href: `/companies/${props.company.id}/financial-studies/${props.study.id}/expenses` }
})

// ── All titles (flat list across all departments) ──────────────────────────
const allTitles = computed(() => {
  return props.departmentData.flatMap(d => d.titles)
})

// ── Rows state ─────────────────────────────────────────────────────────────
let _nextId = 1
// the study's months and the yearly headcounts after year 2 (round 3, see the month labels below)
const studyMonths = computed(() => studyTotalMonths({ ...props.study, start_date: props.study.start_date || '2026-01' }))
const annualSlots = computed(() => Math.max(0, Math.ceil(studyMonths.value / 12) - 2))
// months of the k-th yearly headcount (the last may be short)
function annualMonths(k) { return Math.max(0, Math.min(12, studyMonths.value - 24 - 12 * k)) }
function makeRow(t, dept, saved = null) {
  return {
    _id:                  _nextId++,
    manpower_title_id:    t.title_id,
    manpower_dept_id:     t.dept_id ?? dept.id,
    title_name:           t.title_name,
    department_name:      dept.name,
    net_salary:           saved?.net_salary           ?? 0,
    salary_taxes_pct:     saved?.salary_taxes_pct     ?? props.defaultTaxRate,
    social_insurance_pct: saved?.social_insurance_pct ?? props.defaultSocInsRate,
    annual_increase_pct:  saved?.annual_increase_pct  ?? 0,
    y1_count:             saved?.y1_count             ?? Array(12).fill(0),
    // a headcount stays until it changes: the slots a longer study gained take the last one (round 3)
    y2_count:             saved?.y2_count ? restoreSeries(saved.y2_count, 12, 0) : Array(12).fill(0),
    annual_count:         restoreSeries(saved?.annual_count, annualSlots.value, 0),
    existing_count:       saved?.existing_count       ?? null,
  }
}

// Build rows: one per title, merged with any saved data
const rows = reactive((() => {
  const savedMap = {}
  props.savedRows.forEach(r => { savedMap[r.manpower_title_id] = r })

  return props.departmentData.flatMap(dept =>
    dept.titles.map(t => makeRow(t, dept, savedMap[t.title_id] ?? null))
  )
})())

// ── Before the operation start (round 2, as Vero's manpower page, which shows the operation months only) ──
// Nobody is hired and nobody leaves before it: those months keep the first month's headcount (locked here), and the
// staff employed at the start are that whole headcount. The server refuses anything else (ManpowerProjectionController)
// and the calculation reads those months as the first one (ManpowerHeadcount::countAt).
// Example: operation from September (8) → months 1-7 show January's 5, and "employed at start" is 5.
const operationStart = computed(() => operationStartIndex(props.study))
// study month of a cell: y1 → mi, y2 → 12 + mi, annual → the whole year 24 + 12 × yi (locked only when it all comes before)
function beforeOperation(part, i) {
  if (part === 'y1') return i > 0 && i < operationStart.value
  if (part === 'y2') return 12 + i < operationStart.value
  return 24 + 12 * (i + 1) <= operationStart.value
}
function syncBeforeOperation(row) {
  if (!operationStart.value) return
  const first = row.y1_count[0] || 0
  for (let i = 1; i < 12; i++) if (beforeOperation('y1', i)) row.y1_count[i] = first
  for (let i = 0; i < 12; i++) if (beforeOperation('y2', i)) row.y2_count[i] = first
  for (let i = 0; i < row.annual_count.length; i++) if (beforeOperation('annual', i)) row.annual_count[i] = first
  row.existing_count = first
}
rows.forEach(syncBeforeOperation)

// ── Department tab ─────────────────────────────────────────────────────────
const activeDept = ref(props.departmentData[0]?.id ?? null)

function rowsByDept(deptId) {
  return rows.filter(r => r.manpower_dept_id === deptId)
}
const visibleRows = computed(() => {
  if (activeDept.value === null) return rows
  return rows.filter(r => r.manpower_dept_id === activeDept.value)
})

// ── Month labels ───────────────────────────────────────────────────────────
// The page keeps its 12-month blocks from the study start (year 1 month by month, year 2 month by month, one headcount
// for each year after). Round 3 (as Vero, the study ends in December of its last year): the blocks cover all the
// study's months, the last one may be short. A July 2026 study of 1 year has 18 months: year 1 (Jul'26–Jun'27) and
// 6 months of year 2 (it had year 1 only, so its last 6 months had no staff); a March 2026 study of 3 years has 46: years
// 1 and 2, and 2 yearly headcounts (12 + 10 months; it had 1). A January study is as before.
const allMonthLabels = computed(() => {
  const startStr = props.study.start_date || '2026-01'
  const [y, m] = startStr.split('-').map(Number)

  const y1 = Array.from({ length: Math.min(12, studyMonths.value) }, (_, i) => {
    const d = new Date(y, m - 1 + i)
    return d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
  })
  const y2 = Array.from({ length: Math.max(0, Math.min(12, studyMonths.value - 12)) }, (_, i) => {
    const d = new Date(y, m - 1 + 12 + i)
    return d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
  })
  const annual = Array.from({ length: annualSlots.value }, (_, i) => y + 2 + i)

  return { y1, y2, annual }
})

// ── Copy-right helper ──────────────────────────────────────────────────────
function copyRight(arr, fromIdx) {
  const val = arr[fromIdx] || 0
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}

// ── Gross per month per person (single row) ────────────────────────────────
function grossPerMonth(row) {
  return grossSalary(row.net_salary, row.salary_taxes_pct, row.social_insurance_pct)
}

// ── Row headcount totals ───────────────────────────────────────────────────
function rowY1Total(row) { return row.y1_count.reduce((a, b) => a + (b || 0), 0) }
function rowY2Total(row) { return row.y2_count.slice(0, allMonthLabels.value.y2.length).reduce((a, b) => a + (b || 0), 0) }
function rowGrandTotal(row) {
  // person-months: a yearly headcount counts for the months of its year in the study (the last may be short)
  const annualSum = row.annual_count.reduce((a, b, k) => a + (b || 0) * annualMonths(k), 0)
  return rowY1Total(row) + rowY2Total(row) + annualSum
}

// ── Column totals ──────────────────────────────────────────────────────────
function colTotalY1(mi) { return rows.reduce((s, r) => s + (r.y1_count[mi] || 0), 0) }
function colTotalY2(mi) { return rows.reduce((s, r) => s + (r.y2_count[mi] || 0), 0) }
function colTotalAnnual(yi) { return rows.reduce((s, r) => s + (r.annual_count[yi] || 0), 0) }
const grandColTotalY1 = computed(() => allMonthLabels.value.y1.reduce((s, _, mi) => s + colTotalY1(mi), 0))
const grandColTotalY2 = computed(() => allMonthLabels.value.y2.reduce((s, _, mi) => s + colTotalY2(mi), 0))
const grandTotal = computed(() => {
  const annual = allMonthLabels.value.annual.reduce((s, _, yi) => s + colTotalAnnual(yi) * annualMonths(yi), 0)
  return grandColTotalY1.value + grandColTotalY2.value + annual
})

// ── Y1 average monthly cost ────────────────────────────────────────────────
const totalMonthlyCostY1 = computed(() => {
  return rows.reduce((sum, row) => {
    const avgCount = rowY1Total(row) / 12
    return sum + grossPerMonth(row) * avgCount
  }, 0)
})

// ── Results state ──────────────────────────────────────────────────────────
const results = ref(props.savedResults || [])
const resultsExpanded = ref(true)
const resultView = ref('total')

const uniqueResultDepts = computed(() => {
  const depts = new Set()
  results.value.forEach(r => Object.keys(r.department_breakdown ?? {}).forEach(d => depts.add(d)))
  return Array.from(depts)
})

function sumResults(key) {
  return results.value.reduce((s, r) => s + (r[key] || 0), 0)
}
function sumDeptResults(deptName, key) {
  return results.value.reduce((s, r) => s + (r.department_breakdown?.[deptName]?.[key] ?? 0), 0)
}

// ── Flash message ──────────────────────────────────────────────────────────
const flashMsg = ref(null)
let flashTimer = null
function flash(text, type = 'success') {
  clearTimeout(flashTimer)
  flashMsg.value = { text, type }
  flashTimer = setTimeout(() => flashMsg.value = null, 4000)
}

// ── API helper ─────────────────────────────────────────────────────────────
function apiFetch(url, body) {
  const xsrf = document.cookie.split('; ')
    .find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return fetch(url, {
    method: 'POST',
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-XSRF-TOKEN': xsrf ? decodeURIComponent(xsrf) : '',
    },
    body: JSON.stringify(body),
  })
}

// ── Build payload ──────────────────────────────────────────────────────────
function buildPayload() {
  rows.forEach(syncBeforeOperation)
  return rows.map(({ _id, ...rest }) => rest)
}

// ── Save ───────────────────────────────────────────────────────────────────
const saving = ref(false)
async function saveRows() {
  saving.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower`,
      { rows: buildPayload() }
    )
    const json = await res.json()
    if (json.success) flash('Saved successfully')
    else flash(json.message || 'Save failed', 'error')
  } catch (e) {
    flash('Save failed: ' + e.message, 'error')
  } finally {
    saving.value = false
  }
}

// ── Calculate ──────────────────────────────────────────────────────────────
const calculating = ref(false)
async function calculate() {
  // First save, then calculate
  saving.value = true
  try {
    await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower`,
      { rows: buildPayload() }
    )
  } finally {
    saving.value = false
  }

  calculating.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower/calculate`,
      {}
    )
    const json = await res.json()
    if (json.success) {
      results.value = json.results
      flash('Calculated successfully')
    } else {
      flash(json.message || 'Calculation failed', 'error')
    }
  } catch (e) {
    flash('Calculation failed: ' + e.message, 'error')
  } finally {
    calculating.value = false
  }
}

// ── Save & Next ────────────────────────────────────────────────────────────
async function saveAndNext() {
  saving.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower`,
      { rows: buildPayload() }
    )
    // Only move on when the server confirms the save (a refused save keeps the user here).
    const json = await res.json().catch(() => ({}))
    if (!res.ok || !json.success) {
      flash(json.message || 'Save failed', 'error')
      saving.value = false
      return
    }
    router.visit(nextStep.value.href)
  } catch (e) {
    flash('Save failed: ' + e.message, 'error')
    saving.value = false
  }
}

// ── Write-up ───────────────────────────────────────────────────────────────
const writeupOpen   = ref(false)
const writeupText   = ref(props.writeupText ?? '')
const savingWriteup = ref(false)

async function saveWriteup() {
  savingWriteup.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/writeup`,
      { step: 'manpower', text: writeupText.value, lang: 'en' }
    )
    const json = await res.json()
    if (json.success) flash('Write-up saved')
    else flash('Write-up save failed', 'error')
  } catch (e) {
    flash('Write-up save failed: ' + e.message, 'error')
  } finally {
    savingWriteup.value = false
  }
}

// ── Dept monthly cost helper (used in write-up summary) ────────────────────
function deptMonthlyCostY1(deptId) {
  return rowsByDept(deptId).reduce((sum, row) => {
    const avgCount = rowY1Total(row) / 12
    return sum + grossPerMonth(row) * avgCount
  }, 0)
}

// ── Formatters ─────────────────────────────────────────────────────────────
function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function fmtMonth(str) {
  if (!str) return ''
  const [y, m] = str.split('-')
  const d = new Date(parseInt(y), parseInt(m) - 1)
  return d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
}
</script>

<style scoped>
.cell-input {
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 6px;
  padding: 4px 8px;
  color: var(--ink);
  font-size: 0.75rem;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15);
}

.cell-select {
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 6px;
  padding: 4px 8px;
  color: var(--ink);
  font-size: 0.75rem;
  outline: none;
}

.active-dept-tab {
  background: #1d4ed8;
  color: #ffffff;
}
.inactive-dept-tab {
  background: var(--card);
  border: 1px solid var(--line);
  color: var(--mute);
}
.inactive-dept-tab:hover {
  background: var(--surface-2);
  color: var(--ink);
}
</style>