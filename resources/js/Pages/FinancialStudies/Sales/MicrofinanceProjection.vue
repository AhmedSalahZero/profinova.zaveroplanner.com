<template>
  <Head :title="tx('Microfinance — {v}', { v: branch ? branch.name : 'Existing Branches' })" />
  <ZaveroLayout accent="green">
    <template #subnav>
      <StudyBar
        :company-id="company.id"
        :study-id="study.id"
        :study-name="study.name"
        current-page="micro_finance"
        :streams="revenueStreams"
        :statuses="sectionStatuses"
      />
    </template>

    <section class="mf-page">
      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <header class="pagehead">
        <div>
          <Link
            :href="branch
              ? `/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/branches`
              : `/companies/${company.id}/financial-studies`"
            class="backlink">
            <span class="flip" aria-hidden="true">←</span>
            {{ branch ? tx('Back to Branch Status') : tx('Back to Studies') }}
          </Link>

          <div class="row page-title-row">
            <p class="eyebrow">{{ tx('Microfinance — Existing Branches') }}</p>
            <span :class="statusBadgeClass">{{ statusLabel }}</span>
          </div>
          <h2>{{ tx('{v} — Existing Branch Planning', { v: branch ? branch.name : 'All Branches' }) }}</h2>
          <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
          <Link
            :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
            class="btn btn-line sm mt2">
            {{ tx('New Branches →') }}
          </Link>
        </div>
      </header>

      <!-- ── BODY ───────────────────────────────────────────────────────────── -->
      <div class="mf-body">

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — PRODUCT MIX CONFIG
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card product-card">
          <h3>{{ tx('Section 1 — Branches Product Mix Configuration') }}</h3>
          <p class="mute small">
            {{ tx('One row per microfinance product. Select product from settings. Contribution rates per column must total 100%.') }}
          </p>
          <div class="actions mt2 mb3">
            <label v-if="!branch" class="fld branch-count">
              <span>{{ tx('Existing Branches Count') }}</span>
              <input type="number" min="0" v-model.number="existingBranchesCount"
                class="inp" @focus="$event.target.select()" />
              <span class="mute small">{{ tx('(auto-filled from settings, editable)') }}</span>
            </label>
            <button type="button" class="btn btn-line sm" @click="addRow">
              {{ tx('+ Add Product Row') }}
            </button>
          </div>

          <div class="tw nomax">
            <table class="mf-grid product-grid">
              <thead>
                <tr>
                  <th class="idx">#</th>
                  <th class="product-col">{{ tx('Product') }}</th>
                  <th class="num tenor-col">{{ tx('Tenor') }}<br>{{ tx('(Months)') }}</th>
                  <th class="num early-col">{{ tx('Early Pmnt') }}<br>{{ tx('Installments') }}</th>
                  <th class="num amount-col">{{ tx('Avg Loan') }}<br>{{ tx('Amount') }}</th>
                  <th class="funding-col">{{ tx('Funded By') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <template v-for="{ mn, mni } in monthsOf(yr)" :key="`fh-${yr}-${mni}`">
                      <th class="num month-col">
                        {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}
                      </th>
                    </template>
                  </template>
                  <th class="right action-col">{{ tx('Actions') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in rows" :key="row._id">

                  <!-- ── Row A: Product config (static fields) ── -->
                  <tr class="product-config">
                    <td class="idx" rowspan="3">
                      <span class="badge">{{ ri + 1 }}</span>
                    </td>
                    <td rowspan="3">
                      <!-- a long Arabic name is written right to left, so its start shows (it was cut off) -->
                      <select v-model="row.product_name" class="sel product-select"
                        :dir="textDirection(row.product_name)" :title="row.product_name || undefined">
                        <option value="">{{ tx('— Select Product —') }}</option>
                        <option v-for="p in mfProducts" :key="p.id" :value="p.name">{{ p.name }}</option>
                      </select>
                    </td>
                    <td class="num" rowspan="3">
                      <input type="number" min="1" max="120" v-model.number="row.tenor_months"
                        class="inp compact" @focus="$event.target.select()" @change="autoFundedBy(row)" />
                    </td>
                    <td class="num" rowspan="3">
                      <input type="number" min="0" v-model.number="row.early_payment_installments_count"
                        class="inp compact" @focus="$event.target.select()" />
                    </td>
                    <td class="num" rowspan="3">
                      <input type="text" :value="fmtAvg(row)" class="inp amount-input"
                        @focus="onAvgFocus($event, row)" @blur="onAvgBlur($event, row)" />
                    </td>
                    <td rowspan="3">
                      <select v-model="row.funded_by" class="sel">
                        <option value="by_odas">{{ tx('By ODAs') }}</option>
                        <option value="by_bank">{{ tx('By MTLs') }}</option>
                      </select>
                    </td>
                    <!-- Row label -->
                    <td colspan="100%" class="group-label mix-label">
                      {{ tx('▸ Mix % (product contribution per month — must total 100%)') }}
                    </td>
                  </tr>

                  <!-- ── Row B: Mix % monthly inputs ── -->
                  <tr class="product-values">
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`mix-${yr}-${mni}`"
                        class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.1" min="0" max="100"
                              v-model.number="row.product_mix_monthly[flatIdx(yr, mni)]"
                              class="inp compact"
                              @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                          </div>
                          <span class="badge"
                            :class="Math.abs(colMixTotal(yr, mni) - 100) < 0.1 ? 'b-green' : 'b-red'">
                            Σ {{ colMixTotal(yr, mni).toFixed(0) }}%
                          </span>
                          <button type="button" class="cin-dots"
                            @click="repeatMixRate(ri, yr, mni)" :title="tx('Repeat to end of year')">⋯</button>
                        </div>
                      </td>
                    </template>
                    <td class="right">
                      <button type="button" class="xbtn" @click="askRemoveProduct(ri)" :aria-label="tx('Remove product')">
                        ✕
                      </button>
                    </td>
                  </tr>

                  <!-- ── Row C: Flat Rate % monthly inputs ── -->
                  <tr class="rate-label-row">
                    <td colspan="100%" class="group-label rate-label">
                      {{ tx('▸ Flat Rate % (annual, hover ℹ for decreasing equivalent)') }}
                    </td>
                  </tr>
                  <tr class="product-values rate-values">
                    <td colspan="6"></td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`flat-${yr}-${mni}`"
                        class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="row.flat_rate_monthly[flatIdx(yr, mni)]"
                              class="inp compact"
                              @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                            <!-- ℹ decreasing rate button -->
                            <button type="button" class="rate-info"
                              @mouseenter="showDecRate(row, ri, yr, mni, $event)"
                              @mouseleave="hideDecRate">ℹ</button>
                          </div>
                          <button type="button" class="cin-dots"
                            @click="repeatFlatRate(ri, yr, mni)" :title="tx('Repeat to end of year')">⋯</button>
                        </div>
                      </td>
                    </template>
                    <td></td>
                  </tr>

                  <!-- Setup Fees sub-rows (expanded per product) -->
                  <tr v-if="row.showSetupFees" class="setup-row">
                    <td colspan="6" class="setup-label">
                      {{ tx('Setup Fee Rate % ({v})', { v: row.product_name || 'Product ' + (ri+1) }) }}
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`sfr-${yr}-${mni}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.01" min="0"
                              v-model.number="row.setup_fee_rate_monthly[flatIdx(yr, mni)]"
                              class="inp compact" @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                          </div>
                          <button type="button" class="cin-dots"
                            @click="repeatSetupFeeRate(ri, yr, mni)">⋯</button>
                        </div>
                      </td>
                    </template>
                    <td></td>
                  </tr>

                  <tr v-if="row.showSetupFees" class="setup-row">
                    <td colspan="6" class="setup-label">
                      {{ tx('Setup Fee Duration (Months)') }}
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`sfd-${yr}-${mni}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" min="1" max="60"
                              v-model.number="row.setup_fee_duration_monthly[flatIdx(yr, mni)]"
                              class="inp compact" @focus="$event.target.select()" />
                            <span class="cin-suffix">{{ tx('m') }}</span>
                          </div>
                          <button type="button" class="cin-dots"
                            @click="repeatSetupFeeDur(ri, yr, mni)">⋯</button>
                        </div>
                      </td>
                    </template>
                    <td></td>
                  </tr>

                  <!-- Toggle setup fees row -->
                  <tr class="setup-toggle-row">
                    <td colspan="100%">
                      <button type="button" class="btn btn-line sm" @click="row.showSetupFees = !row.showSetupFees">
                        {{ row.showSetupFees ? tx('▲ Hide Setup Fees') : tx('▼ Setup Fees & Duration') }}
                      </button>
                    </td>
                  </tr>
                </template>

                <tr v-if="rows.length === 0">
                  <td colspan="100%" class="empty-cell">
                    {{ tx('No products added. Click "Add Product Row" to start.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <Teleport to="body">
          <div v-if="decRateTooltip" class="tip rate-tip"
            :style="{ top: `${decRateTooltip.top}px`, left: `${decRateTooltip.left}px` }">
            {{ tx('≈ {dec}% p.a. decreasing', { dec: decRateTooltip.dec }) }}
          </div>
        </Teleport>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — EXISTING BRANCH MANPOWER HIRING
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.manpower"
          @toggle="sections.manpower = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 2 — Existing Branch Manpower Hiring') }}</h3>
              <p class="mute small">
                {{ tx('Staff titles from Settings → Manpower. Enter initial head count and monthly hirings.') }}
              </p>
            </div>
            <span class="badge">{{ sections.manpower ? tx('Hide') : tx('Show') }}</span>
          </summary>

          <div class="fold-body">
            <div class="tw nomax">
            <table class="mf-grid wide-grid">
              <thead>
                <tr>
                  <th class="num initial-col">{{ tx('Initial') }}<br>{{ tx('Count') }}</th>
                  <th class="num salary-col">{{ tx('Net Salary') }}<br><span class="mute small">{{ tx('(EGP/mo)') }}</span></th>
                  <th class="position-col">{{ tx('Position Title') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn, mni } in monthsOf(yr)" :key="`mph-${yr}-${mni}`"
                      class="num month-col">
                      {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}<br>
                      <span class="mute small">{{ tx('Hiring #') }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(pos, pi) in manpowerPositions" :key="pi">
                  <td class="num">
                    <input type="number" min="0" v-model.number="pos.initial_count"
                      class="inp compact" @focus="$event.target.select()" />
                  </td>
                  <td class="num">
                    <input type="number" min="0" v-model.number="pos.net_salary"
                      class="inp salary-input" @focus="$event.target.select()"
                      placeholder="0" />
                  </td>
                  <td>
                    <span class="chip">{{ tx(pos.title) }}</span>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`mpc-${pi}-${yr}-${mni}`"
                      class="num">
                      <div class="month-input-stack">
                        <input type="number" min="0"
                          v-model.number="pos.hiring[flatIdx(yr, mni)]" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                          class="inp compact" @focus="$event.target.select()" />
                        <button type="button" class="cin-dots"
                          v-if="!beforeOperation(yr, mni)" @click="repeatHiring(pos, yr, mni)">⋯</button>
                      </div>
                    </td>
                  </template>
                </tr>
                <tr v-if="manpowerPositions.length === 0">
                  <td colspan="100%" class="empty-cell">
                    {{ tx('No branch staff titles configured. Go to Settings → Manpower → Branch Staff Titles.') }}
                  </td>
                </tr>
              </tbody>
            </table>
            </div>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — LOAN OFFICERS TABLES (3 sub-tables as per image)
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.loanOfficers"
          @toggle="sections.loanOfficers = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 3 — Loan Officers & Cases Projection') }}</h3>
              <p class="mute small">
                {{ tx('Loan cases drive monthly disbursements: Officer Count × Cases/Officer × Product Mix → Disbursements per product.') }}
              </p>
            </div>
            <span class="badge">{{ sections.loanOfficers ? tx('Hide') : tx('Show') }}</span>
          </summary>

          <div class="fold-body loan-officer-body">

            <!-- Sub-table A: Existing Loan Officers Hiring -->
            <section class="report-group tone-green">
              <div class="report-group-head">
                <h3>{{ tx('Existing Loan Officers Hiring') }}</h3>
              </div>
              <div class="report-group-body">
              <div class="tw nomax">
                <table class="mf-grid wide-grid">
                  <thead>
                    <tr>
                      <th class="num initial-col">{{ tx('Initial') }}<br>{{ tx('Count') }}</th>
                      <th class="num salary-col">{{ tx('Net Salary') }}<br><span class="mute small">{{ tx('(EGP/mo)') }}</span></th>
                      <th class="position-col">{{ tx('Position') }}</th>
                      <template v-for="yr in studyYears" :key="yr">
                        <th v-for="{ mn, mni } in monthsOf(yr)" :key="`loh-${yr}-${mni}`"
                          class="num month-col">
                          {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}<br>
                          <span class="mute small">{{ tx('Hiring #') }}</span>
                        </th>
                      </template>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi">
                      <td class="num">
                        <input type="number" min="0" v-model.number="pos.initial_count"
                          class="inp compact" @focus="$event.target.select()" />
                      </td>
                      <td class="num">
                        <input type="number" min="0" v-model.number="pos.net_salary"
                          class="inp salary-input" @focus="$event.target.select()"
                          placeholder="0" />
                      </td>
                      <td>
                        <span class="chip m">{{ tx(pos.title) }}</span>
                      </td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`loc-${pi}-${yr}-${mni}`"
                          class="num">
                          <div class="month-input-stack">
                            <input type="number" min="0"
                              v-model.number="pos.hiring[flatIdx(yr, mni)]" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                              class="inp compact" @focus="$event.target.select()" />
                            <button type="button" class="cin-dots"
                              v-if="!beforeOperation(yr, mni)" @click="repeatLOHiring(pos, yr, mni)">⋯</button>
                          </div>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>
              </div>
            </section>

            <!-- Sub-table B: Existing Loan Officers Cases Projection -->
            <section class="report-group tone-green">
              <div class="report-group-head">
                <h3>{{ tx('Existing Loan Officers Cases Projection') }}</h3>
                <p class="mute small">{{ tx('Cases per officer per month.') }}</p>
              </div>
              <div class="report-group-body">
              <div class="tw nomax">
                <table class="mf-grid wide-grid">
                  <thead>
                    <tr>
                      <th class="position-col">{{ tx('Position') }}</th>
                      <template v-for="yr in studyYears" :key="yr">
                        <th v-for="{ mn, mni } in monthsOf(yr)" :key="`ecch-${yr}-${mni}`"
                          class="num month-col">
                          {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}<br>
                          <span class="mute small">{{ tx('Cases #') }}</span>
                        </th>
                      </template>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi">
                      <td>
                        <span class="chip m">{{ tx(pos.title) }}</span>
                      </td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ecc-${pi}-${yr}-${mni}`"
                          class="num">
                          <div class="month-input-stack">
                            <input type="number" min="0"
                              v-model.number="pos.cases[flatIdx(yr, mni)]" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                              class="inp compact" @focus="$event.target.select()" />
                            <button type="button" class="cin-dots"
                              v-if="!beforeOperation(yr, mni)" @click="repeatLOCases(pos, yr, mni)">⋯</button>
                          </div>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>
              <!-- Computed total cases per month -->
              <div class="note info">
                <p>{{ tx('Total Cases Per Month (all officers combined) — drives disbursements calculation:') }}</p>
                <p>{{ tx('Total Loans = Σ(Officer Count × Cases/Officer) → Split by Mix % per product → × Avg Loan Amount = Monthly Disbursements') }}</p>
              </div>
              </div>
            </section>

            <!-- Sub-table C: Computed Total Officer Count (read-only display) -->
            <section class="report-group tone-blue">
              <div class="report-group-head">
                <h3>{{ tx('Cumulative Officer Count Per Month') }}</h3>
                <p class="mute small">{{ tx('Initial + cumulative hiring.') }}</p>
              </div>
              <div class="report-group-body">
              <div class="tw nomax">
                <table class="mf-grid wide-grid">
                  <thead>
                    <tr>
                      <th class="position-col">{{ tx('Position') }}</th>
                      <template v-for="yr in studyYears" :key="yr">
                        <th v-for="{ mn, mni } in monthsOf(yr)" :key="`coh-${yr}-${mni}`"
                          class="num month-col">
                          {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}
                        </th>
                      </template>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi">
                      <td>
                        <span class="chip m">{{ tx(pos.title) }}</span>
                      </td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`coc-${pi}-${yr}-${mni}`"
                          class="num">
                          <span class="num">
                            {{ cumulativeOfficerCount(pos, yr, mni) }}
                          </span>
                        </td>
                      </template>
                    </tr>
                    <!-- Total cases row -->
                    <tr class="tot">
                      <td>{{ tx('Total Loans/Month') }}</td>
                      <template v-for="yr in studyYears" :key="yr">
                        <td v-for="{ mn, mni } in monthsOf(yr)" :key="`tl-${yr}-${mni}`"
                          class="num">
                          <span class="num">
                            {{ totalLoansPerMonth(yr, mni) }}
                          </span>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>
              </div>
            </section>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — ADMIN FEE & ECL RATES (Global)
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.adminFee"
          @toggle="sections.adminFee = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 4 — Administration Fee Rate & ECL Rate') }}</h3>
              <p class="mute small">{{ tx('Global rates applied to the entire Microfinance book.') }}</p>
            </div>
            <span class="badge">{{ sections.adminFee ? tx('Hide') : tx('Show') }}</span>
          </summary>
          <div class="fold-body">
            <div class="tw nomax">
            <table class="mf-grid rates-grid">
              <thead>
                <tr>
                  <th class="rate-type-col">{{ tx('Rate Type') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`gh-${yr}-${mn}`"
                      class="num month-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="grRow in globalRateRows" :key="grRow.key">
                  <td>
                    {{ tx(grRow.label) }}
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`gc-${yr}-${mni}`" class="num">
                      <div class="month-input-stack">
                        <div class="cin">
                          <input type="number" step="0.01" min="0"
                            v-model.number="globalRates[grRow.key][flatIdx(yr, mni)]"
                            class="inp compact" @focus="$event.target.select()" />
                          <span class="cin-suffix">%</span>
                        </div>
                        <button type="button" class="cin-dots"
                          @click="fillGlobalFrom(grRow.key, flatIdx(yr, mni))">⋯</button>
                      </div>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
            </div>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — EXISTING BRANCHES EXPENSES
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.expenses"
          @toggle="sections.expenses = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 5 — Existing Branch Expenses') }}</h3>
              <p class="mute small">{{ tx('Recurring expenses for existing branches. Salaries are handled in the manpower section.') }}</p>
            </div>
            <div class="actions">
              <button type="button" class="btn btn-line sm" @click.stop.prevent="addExpense">
                {{ tx('+ Add Expense') }}
              </button>
              <span class="badge">{{ sections.expenses ? tx('Hide') : tx('Show') }}</span>
            </div>
          </summary>

          <div class="fold-body">
            <div class="tw nomax">
            <table class="mf-grid expense-grid">
              <thead>
                <tr>
                  <th class="action-col">✕</th>
                  <th>{{ tx('Expense Category') }}</th>
                  <th>{{ tx('Expense Name') }}</th>
                  <th class="num">{{ tx('Start Date') }}</th>
                  <th class="num">{{ tx('End Date') }}</th>
                  <th class="num">{{ tx('Monthly Amount') }}</th>
                  <th>{{ tx('Payment Terms') }}</th>
                  <th class="num">{{ tx('VAT %') }}</th>
                  <th class="num">{{ tx('Withhold %') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(exp, ei) in branchExpenses" :key="ei">
                  <td>
                    <button type="button" class="xbtn" @click="askRemoveExpense(ei)" :aria-label="tx('Remove expense')">✕</button>
                  </td>
                  <td>
                    <select v-model="exp.expense_category_id"
                      @change="onExpenseCategoryChange(exp)"
                      class="sel expense-select">
                      <option :value="null" disabled>{{ tx('— Select Category —') }}</option>
                      <option v-for="cat in branchExpenseCategories" :key="cat.id" :value="cat.id">
                        {{ cat.name }}
                      </option>
                    </select>
                  </td>
                  <td>
                    <select v-model="exp.expense_item_id"
                      @change="onExpenseItemChange(exp)"
                      class="sel expense-select"
                      :disabled="!exp.expense_category_id">
                      <option :value="null" disabled>{{ tx('— Select Expense —') }}</option>
                      <option v-for="item in expenseItemsForCategory(exp.expense_category_id)"
                        :key="item.id" :value="item.id">
                        {{ item.name }}
                      </option>
                    </select>
                  </td>
                  <td class="num">
                    <input type="month" v-model="exp.start_date" class="inp date-input" />
                  </td>
                  <td class="num">
                    <input type="month" v-model="exp.end_date" class="inp date-input" />
                  </td>
                  <td class="num">
                    <input type="number" min="0" v-model.number="exp.monthly_amount"
                      class="inp amount-input" @focus="$event.target.select()" />
                  </td>
                  <td>
                    <button type="button" class="btn btn-line sm policy-button" @click="openPolicyModal(exp)">
                      {{ policyLabel(exp) }}
                    </button>
                  </td>
                  <td class="num">
                    <CopyInput v-model="exp.vat_rate"  input-class="compact" :min="0" step="0.01" suffix="%" :copy="false" />
                  </td>
                  <td class="num">
                    <CopyInput v-model="exp.withhold_rate"  input-class="compact" :min="0" step="0.01" suffix="%" :copy="false" />
                  </td>
                </tr>
                <tr v-if="branchExpenses.length === 0">
                  <td colspan="9" class="empty-cell">{{ tx('No expenses added yet.') }}</td>
                </tr>
                <tr v-if="branchExpenseCategories.length === 0">
                  <td colspan="9">
                    <div class="note">
                      {{ tx('⚠️ No branch expense items found in Company Settings → Costs & Expenses. Tag items as "Branch Expense" to populate this selector.') }}
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
            </div>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 6 — RESULTS TABLE
        ═══════════════════════════════════════════════════════════════════ -->
        <details v-if="results.length > 0" class="fold" :open="sections.results"
          @toggle="sections.results = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Microfinance Revenue Projection By Category') }}</h3>
              <p class="mute small">{{ tx('Aggregated monthly output from calculation engine.') }}</p>
            </div>
            <span class="badge">{{ sections.results ? tx('Hide') : tx('Show') }}</span>
          </summary>
          <div class="fold-body">
            <div class="tw nomax">
            <table class="mf-grid results-grid">
              <thead>
                <tr>
                  <th class="result-item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rh-${yr}-${mn}`"
                      class="num month-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="num total-col">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi">
                  <td :class="metricToneClass(metric)">
                    {{ tx(metric.label) }}
                  </td>
                  <td v-for="(result, ri2) in results" :key="ri2" class="num">
                    <span class="num">{{ fmtNum(result[metric.key]) }}</span>
                  </td>
                  <td class="num result-total">
                    <span class="num">
                      {{ fmtNum(resultMetricTotal(metric.key)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
            </div>
          </div>
        </details>

        <div v-if="results.length > 0" class="tiles result-tiles">
          <article class="tile">
            <span>{{ tx('New Disbursements') }}</span>
            <b class="num ltr">{{ fmtNum(resultMetricTotal('new_disbursements')) }}</b>
          </article>
          <article class="tile">
            <span>{{ tx('Interest Income') }}</span>
            <b class="num ltr">{{ fmtNum(resultMetricTotal('interest_income')) }}</b>
          </article>
          <article class="tile">
            <span>{{ tx('Setup Fee Income') }}</span>
            <b class="num ltr">{{ fmtNum(resultMetricTotal('setup_fee_income')) }}</b>
          </article>
          <article class="tile">
            <span>{{ tx('Admin Fee Income') }}</span>
            <b class="num ltr">{{ fmtNum(resultMetricTotal('admin_fee_income')) }}</b>
          </article>
        </div>

        <div class="toolbar">
          <button type="button" class="btn btn-line" @click="saveData" :disabled="saving">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" @click="calculate" :disabled="calculating || rows.length === 0">
            <ZvIcon name="calculator" :size="16" />
            {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <button
            v-if="results.length > 0"
            type="button"
            class="btn btn-line"
            @click="openLoanReport"
            :disabled="reportLoading"
          >
            <ZvIcon name="report" :size="16" />
            {{ reportLoading ? tx('Loading…') : tx('Loan Report') }}
          </button>
          <Link
            v-if="branch"
            :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/branches`"
            class="btn btn-line"
          >
            {{ tx('← Back to Branch Status') }}
          </Link>
          <Link
            :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
            class="btn"
          >
            {{ tx('Next: New Branches →') }}
          </Link>
        </div>

      </div><!-- /body -->
    </section>

    <ZvModal :open="pendingRemove !== null" :title="tx('Remove row')" @close="pendingRemove = null">
      <p class="mute">
        {{ pendingRemove?.type === 'expense' ? tx('Remove this expense row?') : tx('Remove this product row and its monthly rates?') }}
      </p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="pendingRemove = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmPendingRemove">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>

    <!-- ── PAYMENT POLICY MODAL ──────────────────────────────────────────────── -->
    <ZvModal
      :open="!!(policyModalRow && policyDraft)"
      :title="tx('Payment Policy')"
      :subtitle="tx('Expense')"
      dismiss="backdrop" @close="closePolicyModal"
    >
      <template v-if="policyDraft">
        <!-- Presets -->
        <div class="policy-section">
          <p class="eyebrow">{{ tx('Select Preset') }}</p>
          <div class="actions">
            <button v-for="p in ['cash','quarterly','semi_annual','annual','custom']" :key="p"
              type="button"
              class="btn sm"
              :class="{ 'btn-line': policyDraft.preset !== p }"
              @click="policyDraft.preset = p">
              {{ p === 'cash' ? tx('Cash') : p === 'quarterly' ? tx('Quarterly') : p === 'semi_annual' ? tx('Semi-Annual') : p === 'annual' ? tx('Annual') : tx('Custom') }}
            </button>
          </div>
        </div>

        <!-- Custom tranches -->
        <div v-if="policyDraft.preset === 'custom'" class="policy-section">
          <p class="eyebrow">{{ tx('Custom Payment Tranches') }}</p>
          <p class="mute small">{{ tx('3 tranches must sum to 100%. Days = days after invoice date.') }}</p>
          <div class="tranche-list">
            <div v-for="(t, ti) in policyDraft.tranches" :key="ti" class="card tight tranche-card">
              <p class="small"><strong>{{ tx('Tranche {v}', { v: ti + 1 }) }}</strong></p>
              <div class="tranche-grid">
                <label class="fld">
                  <span>{{ tx('Percentage %') }}</span>
                  <span class="cin">
                    <input type="number" min="0" max="100" step="1"
                      v-model.number="t.pct"
                      class="inp wide"/>
                    <span class="cin-suffix">%</span>
                  </span>
                </label>
                <label class="fld">
                  <span>{{ tx('Due in (days)') }}</span>
                  <input type="number" min="0" step="1"
                    v-model.number="t.days"
                    class="inp wide"/>
                </label>
              </div>
            </div>
          </div>
          <!-- Validation -->
          <div class="note" :class="tranchesValid ? 'ok' : 'warn'">
            {{ tx('Tranches sum to {trancheSum}%', { trancheSum: trancheSum }) }}
            <span v-if="tranchesValid"> ✓</span>
            <span v-else>{{ ' ' }}{{ tx('(must equal 100%)') }}</span>
          </div>
        </div>
      </template>

      <template #footer>
        <button type="button" class="btn btn-line" @click="closePolicyModal">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="applyPolicy"
          :disabled="policyDraft?.preset === 'custom' && !tranchesValid">
          {{ tx('Apply Policy') }}
        </button>
      </template>
    </ZvModal>

    <!-- ══ LOAN REPORT SLIDE PANEL ═══════════════════════════════════════════ -->
    <ZvDrawer
      :open="reportOpen"
      wide
      :eyebrow="tx('Microfinance Loan Report — Existing Branches')"
      :title="tx('All Disbursement Cohorts — Client & Funding Schedule')"
      :subtitle="tx('{n} cohort(s) · Click a row to expand its full schedule', { n: reportLoans.length })"
      @close="reportOpen = false"
    >
      <template #actions>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/report/export`"
          target="_blank"
          class="btn btn-line sm">
          <ZvIcon name="download" :size="15" />
          {{ tx('Export to Excel') }}
        </a>
      </template>

            <!-- Legend -->
      <div class="legend report-legend">
        <span><i class="sw k1"></i>{{ tx('Client Loan (Company → Borrower)') }}</span>
        <span><i class="sw k3"></i>{{ tx('ODA / Bank MTL (Funder → Company)') }}</span>
        <span><i class="sw report-dot report-grace"></i>{{ tx('Grace period') }}</span>
        <span><i class="sw report-dot report-disb"></i>{{ tx('Disbursement row') }}</span>
        <span><i class="sw k4"></i>{{ tx('Early payment bundle') }}</span>
      </div>

            <!-- Summary table -->
      <div class="tw report-table">
              <table class="loan-report-grid">
                <thead>
                  <tr>
                    <th class="action-col"></th>
                    <th>{{ tx('Product') }}</th>
                    <th class="num">{{ tx('Disb. Month') }}</th>
                    <th class="num">{{ tx('Tenor') }}</th>
                    <th class="num">{{ tx('Grace') }}</th>
                    <th class="num">{{ tx('# Loans') }}</th>
                    <th class="num client-col">{{ tx('Total Disbursed') }}</th>
                    <th class="num interest-col">{{ tx('Flat Rate %') }}</th>
                    <th class="num interest-col">{{ tx('Dec. Rate %') }}</th>
                    <th class="num interest-col">{{ tx('Client Interest') }}</th>
                    <th class="funding-col">{{ tx('Funded By') }}</th>
                    <th class="num funding-col">{{ tx('Debt %') }}</th>
                    <th class="num funding-col">{{ tx('Funding Principal') }}</th>
                    <th class="num funding-col">{{ tx('Funding Rate %') }}</th>
                    <th class="num funding-col">{{ tx('Funding Interest') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">

                    <!-- Summary row (clickable) -->
                    <tr class="report-summary" :class="{ expanded: expandedReportRows.has(li) }"
                      @click="toggleReportRow(li)">
                      <td class="report-toggle">
                        <span class="report-chevron" :class="{ open: expandedReportRows.has(li) }">›</span>
                      </td>
                      <td class="name-cell">{{ loan.product_name }}</td>
                      <td class="num">{{ loan.disb_month_label }}</td>
                      <td class="num">
                        {{ tx('{tenor_months}m', { tenor_months: loan.tenor_months }) }}
                        <span v-if="loan.early_count > 0"
                          class="badge early-badge">
                          {{ tx('E{early_count}', { early_count: loan.early_count }) }}
                        </span>
                      </td>
                      <td class="num">{{ loan.grace_months > 0 ? tx('{grace_months}m', { grace_months: loan.grace_months }) : '—' }}</td>
                      <td class="num">{{ loan.num_loans }}</td>
                      <td class="num client-col">
                        {{ fmtNum(loan.client_principal) }}
                      </td>
                      <td class="num interest-col">
                        {{ loan.flat_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="num interest-col">
                        {{ loan.client_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="num interest-col">
                        {{ fmtNum(loan.client_summary?.total_interest) }}
                      </td>
                      <td class="funding-col">
                        <span class="badge" :class="loan.funded_by === 'by_odas' ? 'b-amber' : 'b-green'">
                          {{ loan.funded_by === 'by_odas' ? tx('ODA') : tx('Bank MTL') }}
                        </span>
                      </td>
                      <td class="num funding-col">
                        {{ loan.debt_pct?.toFixed(0) }}%
                      </td>
                      <td class="num funding-col">
                        {{ fmtNum(loan.funding_principal) }}
                      </td>
                      <td class="num funding-col">
                        {{ loan.funding_rate_pct?.toFixed(2) }}%
                      </td>
                      <td class="num funding-col">
                        {{ fmtNum(loan.funding_summary?.total_interest) }}
                      </td>
                    </tr>

                    <!-- Expanded: side-by-side schedules -->
                    <tr v-if="expandedReportRows.has(li)" class="report-detail-row">
                      <td colspan="15">
                        <div class="tw nomax schedule-wrap">
                          <table class="schedule-table">
                            <thead>
                              <tr>
                                <td colspan="7" class="schedule-title client-side">
                                  {{ tx('🏢 CLIENT LOAN — {fmtNum} EGP @ {v}% flat ({v2}% decreasing)', { fmtNum: fmtNum(loan.client_principal), v: loan.flat_rate_pct?.toFixed(2), v2: loan.client_rate_pct?.toFixed(2) }) }}
                                  <span v-if="loan.early_count > 0" class="badge early-badge">
                                    {{ tx('⚡ Early payment: first {early_count} installment{v} bundled at disbursement', { early_count: loan.early_count, v: loan.early_count > 1 ? 's' : '' }) }}
                                  </span>
                                </td>
                                <td class="schedule-gap"></td>
                                <td colspan="6" class="schedule-title funding-side">
                                  {{ tx('{v} — {fmtNum} EGP @ {v2}% · {v3}% of disbursement', { v: loan.funded_by === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN', fmtNum: fmtNum(loan.funding_principal), v2: loan.funding_rate_pct?.toFixed(2), v3: loan.debt_pct?.toFixed(0) }) }}
                                </td>
                              </tr>
                              <tr>
                                <th>{{ tx('Period') }}</th>
                                <th class="num">{{ tx('Date') }}</th>
                                <th class="num">{{ tx('Opening Bal') }}</th>
                                <th class="num client-side">{{ tx('Interest') }}</th>
                                <th class="num client-side">{{ tx('Principal') }}</th>
                                <th class="num">{{ tx('Installment') }}</th>
                                <th class="num">{{ tx('Closing Bal') }}</th>
                                <th class="schedule-gap"></th>
                                <th>{{ tx('Period') }}</th>
                                <th class="num">{{ tx('Date') }}</th>
                                <th class="num">{{ tx('Opening Bal') }}</th>
                                <th class="num funding-side">{{ tx('Interest') }}</th>
                                <th class="num funding-side">{{ tx('Principal') }}</th>
                                <th class="num">{{ tx('Installment') }}</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.funding_schedule?.length ?? 0))" :key="si"
                                :class="rptRowStyle(loan, si)">
                                <template v-if="loan.client_schedule?.[si]">
                                  <td :class="rptCellStyle(loan.client_schedule[si], 'client')">
                                    <template v-if="loan.client_schedule[si].is_early_bundle">
                                      <span class="early-label">
                                        {{ loan.client_schedule[si].period_label }}
                                      </span>
                                    </template>
                                    <template v-else>
                                      {{ loan.client_schedule[si].period ?? tx('D') }}
                                    </template>
                                  </td>
                                  <td class="num client-cell">
                                    {{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="num client-cell">
                                    {{ fmtNum(loan.client_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="num client-cell client-interest">
                                    {{ fmtNum(loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="num client-cell principal-cell">
                                    {{ fmtNum(loan.client_schedule[si].principal) }}
                                  </td>
                                  <td class="num client-cell">
                                    {{ fmtNum(loan.client_schedule[si].installment) }}
                                  </td>
                                  <td class="num client-cell"
                                    :class="{ pos: (loan.client_schedule[si].closing_balance ?? 0) < 1 }">
                                    {{ fmtNum(loan.client_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="7" class="client-cell"></td>
                                </template>
                                <td class="schedule-gap"></td>
                                <template v-if="loan.funding_schedule?.[si]">
                                  <td :class="rptCellStyle(loan.funding_schedule[si], 'funding')">
                                    {{ loan.funding_schedule[si].period ?? tx('D') }}
                                  </td>
                                  <td class="num funding-cell">
                                    {{ (loan.funding_schedule[si].date ?? loan.funding_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="num funding-cell">
                                    {{ fmtNum(loan.funding_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="num funding-cell funding-interest">
                                    {{ fmtNum(loan.funding_schedule[si].interest ?? loan.funding_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="num funding-cell principal-cell">
                                    {{ fmtNum(loan.funding_schedule[si].principal) }}
                                  </td>
                                  <td class="num funding-cell">
                                    {{ fmtNum(loan.funding_schedule[si].installment) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="6" class="funding-cell"></td>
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
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { textDirection } from '@/Utils/textDirection.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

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
const { showToast } = useZvToast()
function showFlash(msg, type = 'success') {
  showToast({ message: msg, type })
}

const pendingRemove = ref(null) // { type: 'product'|'expense', index }
function askRemoveProduct(i) { pendingRemove.value = { type: 'product', index: i } }
function askRemoveExpense(i) { pendingRemove.value = { type: 'expense', index: i } }
function confirmPendingRemove() {
  if (!pendingRemove.value) return
  const { type, index } = pendingRemove.value
  if (type === 'product') rows.value.splice(index, 1)
  else if (type === 'expense') branchExpenses.splice(index, 1)
  pendingRemove.value = null
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.micro_finance
  if (!s) return 'badge b-na'
  if (s.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s.needs_recalculation) return 'badge b-amber'
  if (s.is_saved) return 'badge'
  return 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.micro_finance
  if (!s) return tx('Not Started')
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
function removeRow(i) { askRemoveProduct(i) }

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

// the pointer left: an answer still on its way must not bring the bubble back
let decRateAsked = 0
function hideDecRate() {
  decRateAsked++
  decRateTooltip.value = null
}

function showDecRate(row, ri, yr, mni, event) {
  const asked = ++decRateAsked
  const flatPct  = row.flat_rate_monthly[flatIdx(yr, mni)]
  const tenor    = row.tenor_months || 12
  const cacheKey = `${flatPct}-${tenor}`
  const rect = event.currentTarget.getBoundingClientRect()
  const pos = {
    top: rect.top - 8,
    left: rect.left + (rect.width / 2),
  }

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
        if (asked === decRateAsked) decRateTooltip.value = { ri, yr, mni, dec, ...pos }
      } else if (asked === decRateAsked) {
        decRateTooltip.value = { ri, yr, mni, dec: '—', ...pos }
      }
    })
    .catch(() => { if (asked === decRateAsked) decRateTooltip.value = { ri, yr, mni, dec: '—', ...pos } })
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
        { title: tx('Branch Manager'),       net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: tx('Team Leader'),          net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: tx('Loan Officer'),         net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: tx('Senior Loan Officer'),  net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0) },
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
        { title: tx('Senior Loan Officer'), net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0), cases: Array.from({ length: totalMonthsComp.value }, () => 0) },
        { title: tx('Loan Officer'),        net_salary: 0, initial_count: 0, hiring: Array.from({ length: totalMonthsComp.value }, () => 0), cases: Array.from({ length: totalMonthsComp.value }, () => 0) },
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
  { key: 'admin_fee', label: tx('Administration Fee Rate (% pa)') },
  { key: 'ecl_rate',  label: tx('Expected Credit Loss Rate (% pa)') },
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
  { key: 'new_disbursements',     label: tx('New Disbursements') },
  { key: 'outstanding_portfolio', label: tx('Outstanding Portfolio') },
  { key: 'interest_income',       label: tx('Interest Income') },
  { key: 'setup_fee_income',      label: tx('Setup Fee Income') },
  { key: 'admin_fee_income',      label: tx('Admin Fee Income') },
  { key: 'ecl_provision',         label: tx('ECL Provision'), tone: 'warn' },
  { key: 'bank_funding_cost',     label: tx('Bank Funding Cost'), tone: 'bad' },
  { key: 'oda_funding_cost',      label: tx('ODA Funding Cost'),  tone: 'warn' },
  // { key: 'equity_funding_cost',   label: 'Equity Funding Cost', tone: 'bad' },
  { key: 'principal_collected',   label: tx('Principal Collected') },
  { key: 'active_contracts',      label: tx('Active Contracts') },
  { key: 'new_contracts',         label: tx('New Contracts') },
]

function resultMetricTotal(key) {
  return results.value.reduce((sum, result) => sum + (parseFloat(result[key]) || 0), 0)
}

function metricToneClass(metric) {
  return metric.tone ? `metric-${metric.tone}` : ''
}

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
    onSuccess: () => showFlash(tx('Saved successfully.')),
    onError: () => showFlash(tx('Save failed — please try again.'), 'error'),
    onFinish: () => { saving.value = false },
  })
}

function calculate() {
  calculating.value = true
  router.post(calcUrl, buildPayload(), {
    preserveScroll: false,
    preserveState:  false,
    onSuccess: () => showFlash(tx('Calculation complete.')),
    onError: (errs) => showFlash(Object.values(errs ?? {})[0] || tx('Calculation failed — please try again.'), 'error'),
    onFinish: () => { calculating.value = false },
  })
}

// ── Loan Report ───────────────────────────────────────────────────────────────
const reportOpen    = ref(false)
const reportLoading = ref(false)
const reportData    = ref(null)
const reportLoans   = computed(() => reportData.value?.loans ?? [])
const expandedReportRows = ref(new Set())

// The Loan Report is a plain fetch, so leaving the page does not cancel it: its late answer must not
// show a message (in the one layout toast) on the page the user went to.
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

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
    if (pageLeft) return   // the user left this page before the answer came
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash(tx('No disbursement cohorts found. Save and Calculate first.'), 'error')
      return
    }
    reportData.value = json
    expandedReportRows.value = new Set()
    reportOpen.value = true
  } catch (e) {
    if (pageLeft) return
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
  if (c?.is_early_bundle || f?.is_early_bundle) return 'schedule-data-row is-early'
  if (rowType === 'disbursement') return 'schedule-data-row is-disbursement'
  if (rowType === 'grace') return 'schedule-data-row is-grace'
  return `schedule-data-row ${si % 2 === 0 ? 'is-even' : 'is-odd'}`
}

function rptCellStyle(row, side) {
  const rt = row?.row_type ?? ''
  const classes = [`${side}-cell`, 'schedule-key']
  if (row?.is_early_bundle) classes.push('is-early')
  else if (rt === 'disbursement') classes.push('is-disbursement')
  else if (rt === 'grace') classes.push('is-grace')
  return classes
}
</script>

<style scoped>
.mf-page {
  min-width: 0;
}

.mf-body {
  display: flex;
  flex-direction: column;
  gap: var(--s4);
}

.page-title-row,
.bottom-nav {
  justify-content: space-between;
}

.page-title-row {
  justify-content: flex-start;
  gap: var(--s2);
}

.page-title-row .eyebrow,
.policy-section .eyebrow {
  margin: 0;
}

details.fold summary > div:first-child {
  flex: 1 1 380px;
}

details.fold summary h3,
.report-group-head h3,
.product-card > h3 {
  margin: 0;
  font-size: 15px;
}

.report-group-head .mute {
  margin: 2px 0 0;
}

.product-card {
  margin-bottom: 0;
}

.branch-count {
  flex-wrap: wrap;
}

.branch-count .inp {
  width: 72px;
}

details.fold {
  margin-bottom: 0;
}

details.fold > summary {
  justify-content: space-between;
  align-items: center;
}

details.fold > .fold-body {
  padding-inline-end: 14px;
}

.loan-officer-body {
  display: flex;
  flex-direction: column;
  gap: var(--s4);
}

.report-group {
  overflow: hidden;
}

.report-group-head h3 {
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.report-group-body {
  padding: var(--s3);
}

.mf-grid {
  min-width: 1200px;
}

.product-grid,
.wide-grid {
  min-width: 1400px;
}

.expense-grid {
  min-width: 1120px;
}

.results-grid {
  min-width: 900px;
}

.loan-report-grid {
  min-width: 1180px;
}

.schedule-table {
  min-width: 1100px;
}

.idx,
.action-col {
  width: 54px;
  min-width: 54px;
  text-align: center;
}

.product-col {
  min-width: 200px;
}

.position-col {
  min-width: 170px;
}

.tenor-col,
.initial-col {
  min-width: 82px;
}

.early-col,
.salary-col {
  min-width: 112px;
}

.amount-col {
  min-width: 104px;
}

.funding-col {
  min-width: 110px;
}

.month-col {
  min-width: 88px;
}

.rate-type-col {
  min-width: 240px;
}

.result-item-col {
  min-width: 210px;
}

.total-col {
  min-width: 100px;
}

.product-select,
.expense-select,
.policy-button,
.date-input {
  width: 100%;
}

.expense-select {
  min-width: 170px;
}

.cin :deep(input.inp.compact),
input.inp.compact {
  width: 62px;
}

input.inp.salary-input {
  width: 104px;
}

input.inp.amount-input {
  width: 112px;
}

input.inp.date-input {
  width: 150px;
  text-align: center;
}

.product-config > td {
  vertical-align: middle;
}

.product-config > td:nth-child(-n+6) {
  border-inline-end: 1px solid var(--line);
}

.group-label {
  padding: 8px 12px;
  font-size: 12.5px;
  font-weight: 700;
}

.mix-label {
  background: var(--amber-soft) !important;
  color: var(--amber-ink);
}

.rate-label {
  background: var(--blue-soft) !important;
  color: var(--blue-ink);
}

.rate-label-row td,
.setup-row td,
.setup-toggle-row td {
  border-top: 1px solid var(--line);
}

/* a product's cells span several rows, so in these rows the first cell is a month, not the pinned name column */
.month-cell:first-child {
  position: static;
  box-shadow: none;
  font-weight: 400;
}

.month-cell,
.mf-grid td.num {
  text-align: end;
}

.month-input-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
}

.month-input-stack .cin {
  justify-content: center;
}

.month-input-stack .badge {
  height: 20px;
  padding-inline: 7px;
}

.setup-label {
  position: sticky;
  inset-inline-start: 0;
  z-index: 2;
  background: color-mix(in srgb, var(--amber) 10%, var(--card)) !important;
  color: var(--amber-ink) !important;
  font-size: 12.5px;
  font-weight: 700;
}

.setup-toggle-row td {
  padding-block: 8px;
}

.rate-info {
  display: inline-grid;
  width: 20px;
  height: 20px;
  flex: 0 0 20px;
  place-items: center;
  border: 1px solid var(--line-2);
  border-radius: 50%;
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-size: 11px;
}

.rate-tip {
  transform: translate(-50%, -100%);
  white-space: nowrap;
}

.empty-cell {
  padding: 28px !important;
  color: var(--mute) !important;
  text-align: center !important;
}

.note:last-child,
.tranche-card:last-child {
  margin-bottom: 0;
}

.result-total {
  color: var(--sec-ink);
  font-weight: 700;
}

.metric-warn {
  color: var(--amber-ink) !important;
}

.metric-bad {
  color: var(--red-ink) !important;
}

.result-tiles {
  margin-bottom: 0;
}

.bottom-nav {
  padding-block: var(--s2) var(--s5);
}

.policy-section + .policy-section {
  margin-top: var(--s4);
}

.policy-section > .mute {
  margin-bottom: var(--s3);
}

.tranche-list {
  display: grid;
  gap: var(--s3);
  margin-block: var(--s3);
}

.tranche-card {
  margin-bottom: 0;
}

.tranche-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.report-legend {
  margin-bottom: var(--s3);
}

.report-table {
  border-radius: var(--r-md);
}

.report-summary {
  cursor: pointer;
}

.report-summary.expanded {
  --row-bg: color-mix(in srgb, var(--blue) 12%, var(--card));
}

.report-toggle {
  text-align: center;
}

.report-chevron {
  display: inline-block;
  color: var(--mute);
  font-size: 20px;
  line-height: 1;
  transition: transform .15s ease;
}

.report-chevron.open {
  transform: rotate(90deg);
}

.client-col,
.client-cell {
  background: color-mix(in srgb, var(--k1) 7%, var(--row-bg, var(--card))) !important;
}

.interest-col {
  background: color-mix(in srgb, var(--k2) 9%, var(--row-bg, var(--card))) !important;
  color: color-mix(in srgb, var(--k2) 72%, var(--ink));
}

.funding-col,
.funding-cell {
  background: color-mix(in srgb, var(--k3) 8%, var(--row-bg, var(--card))) !important;
}

.early-badge {
  margin-inline-start: 6px;
  background: color-mix(in srgb, var(--k4) 18%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.report-detail-row > td {
  padding: 10px;
  background: var(--surface-2) !important;
}

.schedule-wrap {
  border-radius: var(--r-sm);
}

.schedule-title {
  padding: 9px 11px;
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: .04em;
  text-transform: uppercase;
}

.schedule-title.client-side {
  background: color-mix(in srgb, var(--k1) 14%, var(--card)) !important;
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.schedule-title.funding-side {
  background: color-mix(in srgb, var(--k3) 14%, var(--card)) !important;
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.schedule-gap {
  width: 22px;
  min-width: 22px;
  background: var(--surface-3) !important;
}

.schedule-data-row.is-early {
  --row-bg: color-mix(in srgb, var(--k4) 15%, var(--card));
}

.schedule-data-row.is-disbursement {
  --row-bg: color-mix(in srgb, var(--green) 12%, var(--card));
}

.schedule-data-row.is-grace {
  --row-bg: color-mix(in srgb, var(--amber) 13%, var(--card));
}

/* legend dots for the row states: the same tint as the rows (soft fill, dark ring), apart from the solid squares */
.report-dot {
  border-radius: 50%;
  border-width: 2px;
}

.report-grace {
  --sw: color-mix(in srgb, var(--amber) 13%, var(--card));
  border-color: var(--amber-ink);
}

.report-disb {
  --sw: color-mix(in srgb, var(--green) 12%, var(--card));
  border-color: var(--green-ink);
}

.schedule-key.is-early,
.early-label {
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
  font-weight: 700;
}

.schedule-key.is-disbursement {
  color: var(--green-ink);
  font-weight: 700;
}

.schedule-key.is-grace {
  color: var(--amber-ink);
}

.client-interest {
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.funding-interest {
  color: var(--green-ink);
}

.principal-cell {
  color: var(--sec-ink);
}

@media (max-width: 700px) {
  .tranche-grid {
    grid-template-columns: 1fr;
  }

  .branch-count {
    align-items: flex-start;
  }
}
</style>