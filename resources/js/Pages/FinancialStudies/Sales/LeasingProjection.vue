<template>
  <Head :title="tx('Leasing Projection — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="leasing" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Leasing Revenue Stream') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Leasing Sales Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="leasing-page">

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — LEASING REVENUE STREAM (row config)
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Leasing Revenue Stream') }}</h3>
          <p class="mute small">{{ tx('Each row = one lease product type. Click') }} <strong>{{ tx('Portfolio ▾') }}</strong> {{ tx('to enter monthly disbursement amounts.') }}</p>

          <div class="tw nomax mt3">
            <table class="leasing-config-table">
              <thead>
                <tr>
                  <th class="index-col">#</th>
                  <th>{{ tx('Investing') }}<br>{{ tx('Category') }}</th>
                  <th>{{ tx('Loan') }}<br>{{ tx('Nature') }}</th>
                  <th>{{ tx('Loan') }}<br>{{ tx('Type') }}</th>
                  <th class="tc">{{ tx('Tenor') }}<br>{{ tx('Months') }}</th>
                  <th class="tc">{{ tx('Grace') }}<br>{{ tx('Period') }}</th>
                  <th class="tc">{{ tx('Spread') }}<br>{{ tx('Rate (%)') }}</th>
                  <th class="tc">{{ tx('Installment') }}<br>{{ tx('Interval') }}</th>
                  <th class="tc">{{ tx('Step') }}<br>{{ tx('Rate (%)') }}</th>
                  <th class="tc">{{ tx('Step') }}<br>{{ tx('Interval') }}</th>
                  <th class="right">{{ tx('Actions') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id">
                  <td class="tc">
                    <span class="chip row-chip">{{ ri + 1 }}</span>
                  </td>

                  <td>
                    <select v-model="row.investing_category" class="sel config-select">
                      <option v-for="opt in investingCategories" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                  </td>

                  <td>
                    <select v-model="row.loan_nature" class="sel config-select">
                      <option value="fixed_at_end">{{ tx('Fixed Annuity (End)') }}</option>
                      <option value="fixed_at_beginning">{{ tx('Fixed Annuity (Begin)') }}</option>
                      <option value="variable">{{ tx('Variable') }}</option>
                      <option value="bullet">{{ tx('Bullet') }}</option>
                    </select>
                  </td>

                  <td>
                    <select v-model="row.loan_type" class="sel config-select" @change="onLoanTypeChange(row)">
                      <option value="normal">{{ tx('Normal') }}</option>
                      <option value="step_up">{{ tx('Step Up') }}</option>
                      <option value="step_down">{{ tx('Step Down') }}</option>
                      <option value="grace_no_cap">{{ tx('Grace (No Cap)') }}</option>
                      <option value="grace_cap">{{ tx('Grace (Capitalised)') }}</option>
                      <option value="step_up_grace">{{ tx('Grace + Step Up') }}</option>
                      <option value="step_down_grace">{{ tx('Grace + Step Down') }}</option>
                      <option value="step_up_grace_no_cap">{{ tx('Grace (No Cap) + Step Up') }}</option>
                      <option value="step_down_grace_no_cap">{{ tx('Grace (No Cap) + Step Down') }}</option>
                    </select>
                  </td>

                  <td class="tc">
                    <input type="number" min="1" max="240" v-model.number="row.tenor_months"
                      class="inp compact-number" @focus="$event.target.select()" />
                  </td>

                  <td class="tc">
                    <!-- only the Grace loan types have a grace period (a normal or step loan cannot, phase 4) -->
                    <input type="number" min="0" max="60" v-model.number="row.grace_months"
                      class="inp compact-number" @focus="$event.target.select()"
                      :disabled="!hasGrace(row)"
                      :title="hasGrace(row) ? '' : tx('Choose a Grace loan type to set a grace period')" />
                  </td>

                  <td class="tc">
                    <CopyInput v-model="row.spread_rate" input-class="compact-number" :min="0" :max="20" step="0.01" suffix="%" :copy="false" />
                  </td>

                  <td class="tc">
                    <select v-model="row.installment_interval" class="sel">
                      <option value="monthly">{{ tx('Monthly') }}</option>
                      <option value="quarterly">{{ tx('Quarterly') }}</option>
                      <option value="semi_annual">{{ tx('Semi-Annual') }}</option>
                    </select>
                  </td>

                  <td class="tc">
                    <CopyInput v-model="row.step_pct" input-class="compact-number" :min="0" :max="50" step="0.1" suffix="%" :copy="false" :disabled="!hasStep(row)" />
                  </td>

                  <td class="tc">
                    <select v-model="row.installment_interval_step" class="sel"
                      :disabled="!hasStep(row)">
                      <!-- round 3: as Vero, a step every quarter (not shorter than the installment period) -->
                      <option value="quarterly" :disabled="row.installment_interval === 'semi_annual'">{{ tx('Quarterly') }}</option>
                      <option value="semi_annual">{{ tx('Semi-Annual') }}</option>
                      <option value="annual">{{ tx('Annual') }}</option>
                    </select>
                  </td>

                  <td class="right">
                    <div class="row action-cell">
                      <button
                        type="button"
                        class="btn btn-line sm"
                        :class="{ active: expandedRow === ri }"
                        @click="togglePortfolio(ri)"
                      >
                        {{ tx('Portfolio ▾') }}
                      </button>
                      <button type="button" class="xbtn" :title="tx('Remove row')" @click="askRemoveRow(ri)">✕</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <button type="button" class="btn btn-line sm mt3" @click="addRow">{{ tx('+ Add another row') }}</button>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — LEASING LOANS MONTHLY PROJECTION AMOUNTS
             All rows visible, one row per leasing product
        ═══════════════════════════════════════════════════════════════════ -->
        <section id="monthly-projection" class="card">
          <h3>{{ tx('Leasing Loans Monthly Projection Amounts') }}</h3>
          <p class="mute small">
            {{ tx('Monthly new loan disbursements (EGP) per product. Numbers format automatically on exit. Use') }} <strong>⋯</strong> {{ tx('to repeat across the rest of the year.') }}
          </p>

          <div class="tw nomax">
            <table class="projection-table">
              <thead>
                <!-- Header row: month columns + Year Total after each 12 months -->
                <tr>
                  <th class="product-col">{{ tx('Leasing Product') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`"
                      class="tc month-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <!-- Year total column -->
                    <th class="tc yt total-col">
                      {{ yr }}<br><span>{{ tx('Total') }}</span>
                    </th>
                  </template>
                  <!-- Grand total -->
                  <th class="tc gt total-col">
                    {{ tx('Grand') }}<br><span>{{ tx('Total') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <!-- One row per leasing product row -->
                <tr v-for="(row, ri) in rows" :key="row._id">

                  <!-- Row label: number + category + nature + tenor -->
                  <td class="product-col">
                    <div class="row product-label">
                      <span class="chip row-chip">{{ ri + 1 }}</span>
                      <div class="small">
                        <p><strong>{{ row.investing_category }}</strong></p>
                        <p class="mute">{{ loanNatureLabel(row.loan_nature) }}</p>
                        <p class="dim">{{ tx('{tenor_months}M / {installment_interval}', { tenor_months: row.tenor_months, installment_interval: row.installment_interval }) }}</p>
                      </div>
                    </div>
                  </td>

                  <!-- Month cells -->
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`"
                      class="tc month-cell">
                      <div class="cin amount-cell">
                        <input
                          type="text"
                          :value="getAmtDisplay(ri, yr, mni)"
                          :disabled="beforeOperation(yr, mni)"
                          :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                          @focus="onAmtFocus($event, ri, yr, mni)"
                          @blur="onAmtBlur($event, ri, yr, mni)"
                          @keydown.enter="$event.target.blur()"
                          class="amt-input inp wide"
                          placeholder="0"
                        />
                        <button
                          v-if="!beforeOperation(yr, mni)"
                          type="button"
                          class="cin-dots"
                          :title="tx('Repeat this value for the rest of the year')"
                          :aria-label="tx('Repeat this value for the rest of the year')"
                          @click="repeatInYear(ri, yr, mni)"
                        >
                          ⋯
                        </button>
                      </div>
                    </td>
                    <!-- Year total cell -->
                    <td class="tc num yt">
                      {{ fmtNum(yearTotal(ri, yr)) }}
                    </td>
                  </template>

                  <!-- Grand total cell -->
                  <td class="tc num gt">
                    {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Administration Fee Rate & ECL Rate') }}</h3>
          <p class="mute small">{{ tx('Applied monthly across all leasing rows. Use') }} <strong>⋯</strong> {{ tx('to repeat across the rest of the year.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.adminFee = !sections.adminFee">
            {{ sections.adminFee ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.adminFee" class="tw nomax mt3">
            <table class="rates-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`"
                      class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, ri) in globalRateRows" :key="ri">
                  <td class="name-cell">{{ tx(gRow.label) }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <CopyInput
                      v-model="globalRates[gRow.key][mi]"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.01"
                      suffix="%"
                      @copy="fillGlobalFrom(gRow.key, mi)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — LEASING NEW PORTFOLIO FUNDING STRUCTURE
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Leasing New Portfolio Funding Structure') }}</h3>
          <p class="mute small">{{ tx('Equity vs. borrowed funds split for monthly new disbursements. Use') }} <strong>⋯</strong> {{ tx('to repeat across the rest of the year.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.funding = !sections.funding">
            {{ sections.funding ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.funding" class="tw nomax mt3">
            <table class="rates-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rf-${yr}-${mn}`"
                      class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Equity Funding Rate % -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Funding Rate (%)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <CopyInput
                      v-model="funding.equity_pct[mi]"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.1"
                      suffix="%"
                      @copy="fillFundingFrom('equity_pct', mi)"
                    />
                  </td>
                </tr>
                <!-- Equity Funding Value (read-only, auto-calculated) -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Funding Value') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">
                      {{ fmtNum(totalDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <!-- New Loans Funding Rate % — auto-calculated as 100 − Equity % -->
                <tr>
                  <td class="name-cell">
                    {{ tx('New Loans Funding Rate (%)') }}
                    <span class="mute small">{{ tx('(= 100 − Equity %)') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">
                      {{ parseFloat((100 - (funding.equity_pct[mi] || 0)).toFixed(2)) }}%
                    </span>
                  </td>
                </tr>
                <!-- New Loans Funding Value (read-only, auto-calculated) -->
                <tr>
                  <td class="name-cell">{{ tx('New Loans Funding Value') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">
                      {{ fmtNum(totalDisbursement(mi) * (100 - (funding.equity_pct[mi] || 0)) / 100) }}
                    </span>
                  </td>
                </tr>
                <!-- Leasing Bank MTL Lending Rate — auto = Net Corridor + Leasing Margin (from GA) -->
                <tr>
                  <td class="name-cell">
                    {{ tx('Leasing Bank MTL Lending Rate (% pa)') }}
                    <span class="mute small">{{ tx('(Net Corridor Rate + Leasing Margin)') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <div class="output-stack">
                      <div class="chip">
                        <span class="num">
                          {{ totalLendingRate[mi].toFixed(2) }}
                        </span>
                        <span class="mute small">%</span>
                      </div>
                      <div class="dim small nowrap">
                        {{ netCorridorRate[mi].toFixed(2) }}% + {{ (parseFloat(props.gaMarginLeasing?.[mi] ?? 0)).toFixed(2) }}%
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — LEASING REVENUE PROJECTION BY CATEGORY (Results)
        ═══════════════════════════════════════════════════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <h3>{{ tx('Leasing Revenue Projection By Category') }}</h3>
          <p class="mute small">{{ tx('Aggregated monthly output from LoanEngine calculation.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.results = !sections.results">
            {{ sections.results ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.results" class="tw nomax mt3">
            <table class="results-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rr-${yr}-${mn}`"
                      class="tc result-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="tc total-col">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi">
                  <td class="name-cell">{{ tx(metric.label) }}</td>
                  <td v-for="(result, ri) in results" :key="ri" class="tc">
                    <span class="num">{{ fmtNum(result[metric.key]) }}</span>
                  </td>
                  <td class="tc">
                    <span class="num output-value">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="busy" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="busy || rows.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <button
            v-if="results.length > 0"
            type="button"
            class="btn btn-line"
            :disabled="reportLoading"
            @click="openLoanReport"
          >
            <ZvIcon name="report" :size="15" /> {{ reportLoading ? tx('Loading…') : tx('Loan Report') }}
          </button>
          <button
            v-if="nextStream"
            type="button"
            class="btn"
            :disabled="busy"
            @click="saveAndNext"
          >
            {{ tx('Save & Next') }}
            <span class="small">{{ tx(nextStream.label) }}</span>
          </button>
        </div>

      </div><!-- /body -->

      <!-- ══ LOAN REPORT DRAWER ════════════════════════════════════════════════ -->
      <ZvModal :open="removeIndex !== null" :title="tx('Remove row')" @close="removeIndex = null">
        <p class="mute">{{ tx('Remove this leasing product row and its monthly amounts?') }}</p>
        <template #footer>
          <button type="button" class="btn btn-line" @click="removeIndex = null">{{ tx('Cancel') }}</button>
          <button type="button" class="btn" @click="confirmRemoveRow">{{ tx('Remove') }}</button>
        </template>
      </ZvModal>

      <ZvDrawer
        :open="reportOpen"
        :title="tx('All Disbursements — Client Loan & Bank Funding Loan')"
        :subtitle="tx('{n} loan(s) · Click a row to expand its full schedule', { n: reportLoans.length })"
        :eyebrow="tx('Leasing Loan Report')"
        wide
        @close="reportOpen = false"
      >
        <template #actions>
          <a
            :href="`/companies/${company.id}/financial-studies/${study.id}/sales/leasing/report/export`"
            target="_blank"
            class="btn btn-line sm"
          >
            <ZvIcon name="download" :size="15" /> {{ tx('Export to Excel') }}
          </a>
        </template>

        <div class="legend report-legend">
          <span><i class="sw report-client"></i>{{ tx('Client Loan (Full disbursement → Lessee)') }}</span>
          <span><i class="sw report-bank"></i>{{ tx('Bank Loan (Bank → Company)') }}</span>
          <span><i class="sw report-dot report-grace"></i>{{ tx('Grace period') }}</span>
          <span><i class="sw report-dot report-disb"></i>{{ tx('Disbursement') }}</span>
        </div>

        <div class="tw report-table-wrap">
          <table class="report-table">
            <thead>
              <tr>
                <th class="toggle-col"></th>
                <th>{{ tx('Category') }}</th>
                <th class="tc">{{ tx('Disb. Month') }}</th>
                <th class="tc">{{ tx('Tenor') }}</th>
                <th class="tc">{{ tx('Grace') }}</th>
                    <!-- Full disbursement column -->
                <th class="num">{{ tx('Full Disbursement') }}</th>
                    <!-- Client columns -->
                <th class="tc client-col">{{ tx('Equity %') }}</th>
                <th class="num client-col">{{ tx('Client Principal') }}</th>
                <th class="tc client-col">{{ tx('Rate %') }}</th>
                <th class="num client-col">{{ tx('Total Interest') }}</th>
                <th class="num client-col">{{ tx('Total Paid') }}</th>
                    <!-- Bank columns -->
                <th class="tc bank-col">{{ tx('Bank %') }}</th>
                <th class="num bank-col">{{ tx('Bank Principal') }}</th>
                <th class="tc bank-col">{{ tx('Rate %') }}</th>
                <th class="num bank-col">{{ tx('Bank Interest') }}</th>
              </tr>
            </thead>
            <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">

                    <!-- ── Summary Row (clickable to expand) ── -->
                    <tr
                      class="report-summary"
                      :class="{ expanded: expandedReportRows.has(li) }"
                      @click="toggleReportRow(li)"
                    >

                      <!-- Expand toggle -->
                      <td class="tc dim">
                        <span class="report-caret" :class="{ open: expandedReportRows.has(li) }">›</span>
                      </td>

                      <td class="name-cell"><strong>{{ loan.investing_category }}</strong></td>
                      <td class="tc">{{ loan.disb_month_label }}</td>
                      <td class="tc mute">{{ tx('{tenor_months}m', { tenor_months: loan.tenor_months }) }}</td>
                      <td class="tc mute">{{ loan.grace_months > 0 ? tx('{grace_months}m', { grace_months: loan.grace_months }) : '—' }}</td>

                      <!-- Full disbursement -->
                      <td class="num">
                        {{ fmtNum(loan.full_disbursement) }}
                      </td>
                      <!-- Equity -->
                      <td class="tc num client-col">
                        {{ loan.equity_pct?.toFixed(0) }}%
                      </td>
                      <td class="num client-col">
                        {{ fmtNum(loan.client_principal) }}
                      </td>
                      <td class="tc num client-col">
                        <span>{{ loan.client_rate_pct?.toFixed(2) }}%</span>
                        <span class="dim small">({{ loan.client_cbe_pct?.toFixed(2) }}+{{ loan.client_spread_pct?.toFixed(2) }})</span>
                      </td>
                      <td class="num client-col">
                        {{ fmtNum(loan.client_summary?.total_interest) }}
                      </td>
                      <td class="num client-col">
                        {{ fmtNum(loan.client_summary?.total_paid) }}
                      </td>
                      <!-- Bank -->
                      <td class="tc num bank-col">
                        {{ loan.bank_loans_pct?.toFixed(0) }}%
                      </td>
                      <td class="num bank-col">
                        {{ fmtNum(loan.bank_principal) }}
                      </td>
                      <td class="tc num bank-col">
                        <span>{{ loan.bank_rate_pct?.toFixed(2) }}%</span>
                        <span class="dim small">{{ tx('(CBE+{v})', { v: loan.bank_margin_pct?.toFixed(2) }) }}</span>
                      </td>
                      <td class="num bank-col">
                        {{ fmtNum(loan.bank_summary?.total_interest) }}
                      </td>
                    </tr>

                    <!-- ── Expanded: Side-by-Side Schedules ── -->
                    <tr v-if="expandedReportRows.has(li)" class="schedule-detail">
                      <td colspan="16" class="schedule-shell">
                        <div class="schedule-scroll">
                          <table class="schedule-table">

                            <!-- Sub-header: Client -->
                            <thead>
                              <tr>
                                <td colspan="7" class="schedule-title client">
                                  {{ tx('🏢 CLIENT LOAN (Full Disbursement → Lessee) — {fmtNum} {currency} @ {v}% (CBE {v2}% + Spread {v3}%)', { fmtNum: fmtNum(loan.client_principal), currency: reportData?.currency, v: loan.client_rate_pct?.toFixed(2), v2: loan.client_cbe_pct?.toFixed(2), v3: loan.client_spread_pct?.toFixed(2) }) }}
                                </td>
                                <td class="schedule-gap"></td>
                                <td colspan="7" class="schedule-title bank">
                                  {{ tx('🏦 BANK LOAN — {fmtNum} {currency} @ {v}% (Net CBE {v2}% + MTLs Margin {v3}%) · {v4}% of disbursement', { fmtNum: fmtNum(loan.bank_principal), currency: reportData?.currency, v: loan.bank_rate_pct?.toFixed(2), v2: loan.client_cbe_pct?.toFixed(2), v3: loan.bank_margin_pct?.toFixed(2), v4: loan.bank_loans_pct?.toFixed(0) }) }}
                                </td>
                              </tr>
                              <tr>
                                <!-- Client columns -->
                                <th>{{ tx('Period') }}</th>
                                <th class="tc">{{ tx('Date') }}</th>
                                <th class="num">{{ tx('Opening Bal') }}</th>
                                <th class="num client-col">{{ tx('Interest') }}</th>
                                <th class="num client-col">{{ tx('Principal') }}</th>
                                <th class="num">{{ tx('Installment') }}</th>
                                <th class="num">{{ tx('Closing Bal') }}</th>
                                <!-- Gap -->
                                <th class="schedule-gap"></th>
                                <!-- Bank columns -->
                                <th>{{ tx('Period') }}</th>
                                <th class="tc">{{ tx('Date') }}</th>
                                <th class="num">{{ tx('Opening Bal') }}</th>
                                <th class="num bank-col">{{ tx('Interest') }}</th>
                                <th class="num bank-col">{{ tx('Principal') }}</th>
                                <th class="num">{{ tx('Installment') }}</th>
                                <th class="num">{{ tx('Closing Bal') }}</th>
                              </tr>
                            </thead>

                            <tbody>
                              <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.bank_schedule?.length ?? 0))" :key="si"
                                :class="scheduleRowStyle(loan, si)">

                                <!-- Client row -->
                                <template v-if="loan.client_schedule?.[si]">
                                  <td class="num" :class="schedCellStyle(loan.client_schedule[si], 'client')">
                                    {{ loan.client_schedule[si].period ?? tx('D') }}
                                  </td>
                                  <td class="tc num loan-sched-cell client">
                                    {{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="num loan-sched-cell client">
                                    {{ fmtNum(loan.client_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="num loan-sched-cell client emphasis">
                                    {{ fmtNum(loan.client_schedule[si].monthly_interest ?? loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="num loan-sched-cell client emphasis">
                                    {{ fmtNum(loan.client_schedule[si].principal) }}
                                  </td>
                                  <td class="num loan-sched-cell client">
                                    {{ fmtNum(loan.client_schedule[si].installment) }}
                                  </td>
                                  <td
                                    class="num loan-sched-cell client"
                                    :class="{ paid: (loan.client_schedule[si].closing_balance ?? 0) < 1 }"
                                  >
                                    {{ fmtNum(loan.client_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="7" class="loan-sched-cell client loan-sched-empty"></td>
                                </template>

                                <!-- Gap column -->
                                <td class="schedule-gap"></td>

                                <!-- Bank row -->
                                <template v-if="loan.bank_schedule?.[si]">
                                  <td class="num" :class="schedCellStyle(loan.bank_schedule[si], 'bank')">
                                    {{ loan.bank_schedule[si].period ?? tx('D') }}
                                  </td>
                                  <td class="tc num loan-sched-cell bank">
                                    {{ (loan.bank_schedule[si].date ?? loan.bank_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="num loan-sched-cell bank">
                                    {{ fmtNum(loan.bank_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="num loan-sched-cell bank emphasis">
                                    {{ fmtNum(loan.bank_schedule[si].monthly_interest ?? loan.bank_schedule[si].interest ?? loan.bank_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="num loan-sched-cell bank emphasis">
                                    {{ fmtNum(loan.bank_schedule[si].principal) }}
                                  </td>
                                  <td class="num loan-sched-cell bank">
                                    {{ fmtNum(loan.bank_schedule[si].installment) }}
                                  </td>
                                  <td
                                    class="num loan-sched-cell bank"
                                    :class="{ paid: (loan.bank_schedule[si].closing_balance ?? 0) < 1 }"
                                  >
                                    {{ fmtNum(loan.bank_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="7" class="loan-sched-cell bank loan-sched-empty"></td>
                                </template>

                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>

                  </template>

                  <!-- Empty state -->
                  <tr v-if="reportLoans.length === 0">
                    <td colspan="17" class="empty-state">
                      {{ tx('No disbursements found. Please save and calculate first.') }}
                    </td>
                  </tr>
            </tbody>
          </table>
        </div>
      </ZvDrawer>

      <!-- ══ WRITE-UP DRAWER ══════════════════════════════════════════════════ -->
      <ZvDrawer
        :open="writeupOpen"
        :title="tx('Leasing Sales Projection')"
        :eyebrow="tx('Write-up')"
        @close="writeupOpen = false"
      >
        <h4>{{ tx('Loan Rows Summary') }}</h4>
        <div class="tw nomax mb3">
              <table class="writeup-table">
                <thead>
                  <tr>
                    <th>{{ tx('Row') }}</th>
                    <th class="tc">{{ tx('Tenor') }}</th>
                    <th class="tc">{{ tx('Spread') }}</th>
                    <th class="num">{{ tx('Total Portfolio') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="ri">
                    <td>{{ row.investing_category }}</td>
                    <td class="tc">{{ tx('{tenor_months}m', { tenor_months: row.tenor_months }) }}</td>
                    <td class="tc">{{ row.spread_rate }}%</td>
                    <td class="num output-value">
                      {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
        </div>

        <div v-if="results.length > 0" class="mb3">
          <h4>{{ tx('Key Totals') }}</h4>
          <div class="tiles writeup-tiles">
                  <div v-for="m in resultMetrics" :key="m.key" class="tile">
                    <span>{{ tx(m.label) }}</span>
                    <b class="num">
                      {{ fmtNum(aggregateMetric(m)) }}
                    </b>
                  </div>
          </div>
        </div>

        <h4>{{ tx('Narrative Notes') }}</h4>
        <textarea
          v-model="writeupText"
          rows="8"
          :placeholder="tx('Add commentary about assumptions, concentrations, and expected performance…')"
          class="pin writeup-notes"
        ></textarea>

        <template #footer>
          <button type="button" class="btn" @click="writeupOpen = false">{{ tx('Done') }}</button>
        </template>
      </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, watch, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries, restoreMonthlyAmounts } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  savedRows:        Array,
  savedResults:     Array,
  gaMarginLeasing:  Array,
  cbeCorridor:      Array,
  cbeChanges:       Array,
})

// ── Flash (layout-level toast) ────────────────────────────────────────────────
const { showToast } = useZvToast()
function showFlash(message, type = 'success') {
  showToast({ message, type })
}

const removeIndex = ref(null)
function askRemoveRow(i) { removeIndex.value = i }
function confirmRemoveRow() {
  if (removeIndex.value === null) return
  rows.value.splice(removeIndex.value, 1)
  removeIndex.value = null
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.leasing
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.leasing
  if (!s)                                        return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Constants ─────────────────────────────────────────────────────────────────
const investingCategories = [
  tx('Real Estate'), tx('Commercial Vehicles'), tx('Urban Vehicles'),
  'Equipment', tx('Medical Equipment'), 'Manufacturing', 'Agriculture', 'Other',
]
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']

function loanNatureLabel(v) {
  const map = {
    fixed_at_end:       tx('Fixed Annuity (End)'),
    fixed_at_beginning: tx('Fixed Annuity (Begin)'),
    variable:           'Variable',
    bullet:             'Bullet',
  }
  return map[v] ?? v
}

// ── Study calendar ────────────────────────────────────────────────────────────
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
// Array of indexes — Vue 3 cannot v-for over a plain number
const monthIndexes = computed(() =>
  Array.from({ length: totalMonths.value }, (_, i) => i)
)

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ adminFee: true, funding: true, results: true })

// ── Global rates ──────────────────────────────────────────────────────────────
const globalRateRows = [
  { key: 'admin_fee', label: tx('Administration Fee Rate (% pa)') },
  { key: 'ecl_rate',  label: tx('Expected Credit Loss Rate (% pa)') },
]
const globalRates = reactive({
  admin_fee: Array.from({ length: totalMonths.value }, () => 1),
  ecl_rate:  Array.from({ length: totalMonths.value }, () => 1),
})
function fillGlobalFrom(key, fromIdx) {
  const val = globalRates[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) globalRates[key][i] = val
}

// ── Funding structure ─────────────────────────────────────────────────────────
const funding = reactive({
  equity_pct: Array.from({ length: totalMonths.value }, () => 20),
  loans_pct:  Array.from({ length: totalMonths.value }, () => 80),   // kept for save payload; always = 100 - equity_pct
  loans_rate: Array.from({ length: totalMonths.value }, () => 0),    // seeded by totalLendingRate watcher
})
function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    funding[key][i] = val
  }
}
// Keep loans_pct in sync whenever equity_pct changes (reactive watcher)
watch(
  () => [...funding.equity_pct],
  (newVals) => {
    newVals.forEach((eq, i) => {
      funding.loans_pct[i] = parseFloat((100 - (eq || 0)).toFixed(2))
    })
  },
  { deep: false }
)

// ── Corridor-derived rate arrays (read-only display) ─────────────────────────
// Net corridor rate per month = cbeCorridor[mi] + cbeChanges[mi]
const netCorridorRate = computed(() =>
  monthIndexes.value.map(mi =>
    (parseFloat(props.cbeCorridor?.[mi] ?? 22) + parseFloat(props.cbeChanges?.[mi] ?? 0))
  )
)

// Total bank MTL lending rate = Net Corridor + Leasing Margin from GA
const totalLendingRate = computed(() =>
  monthIndexes.value.map(mi =>
    netCorridorRate.value[mi] + parseFloat(props.gaMarginLeasing?.[mi] ?? 0)
  )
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

function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}

// ── Rows ──────────────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  return {
    _id:                        _uid++,
    investing_category:         tx('Real Estate'),
    loan_nature:                'fixed_at_end',
    loan_type:                  'normal',
    installment_interval:       'monthly',
    tenor_months:               60,
    grace_months:               0,
    spread_rate:                2,
    disbursement_month:         null,
    installment_interval_step:  'annual',
    step_pct:                   5,
    monthly_amounts:            Array.from({ length: totalMonths.value }, () => 0),
    admin_fee_monthly:          [...globalRates.admin_fee],
    ecl_rate_monthly:           [...globalRates.ecl_rate],
  }
}

function restoreRow(r) {
  // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js);
  // old studies saved one total per year, spread evenly over its months.
  const monthly = restoreMonthlyAmounts(r.portfolio_by_year, totalMonths.value)

  // Restore funding structure — fall back to defaults if not saved yet
  const equityPct = restoreSeries(r.funding_equity_pct, totalMonths.value, 20)
  // loans_pct is always the complement of equity_pct — never stored independently
  const loansPct = equityPct.map(eq => parseFloat((100 - eq).toFixed(2)))
  const loansRate = Array.isArray(r.funding_loans_rate) && r.funding_loans_rate.length
    ? restoreSeries(r.funding_loans_rate, totalMonths.value, 2)
    : Array.from({ length: totalMonths.value }, (_, i) => parseFloat(props.gaMarginLeasing?.[i] ?? 2) || 2)

  // Restore funding reactive from the first saved row
  if (r === props.savedRows?.[0]) {
    funding.equity_pct.splice(0, totalMonths.value, ...equityPct)
    funding.loans_pct.splice(0, totalMonths.value, ...loansPct)
    funding.loans_rate.splice(0, totalMonths.value, ...loansRate)
  }

  return {
    ...r,
    _id:               _uid++,
    monthly_amounts:   monthly,
    admin_fee_monthly: Array.isArray(r.admin_fee_monthly) ? restoreSeries(r.admin_fee_monthly, totalMonths.value, 1) : [...globalRates.admin_fee],
    ecl_rate_monthly:  Array.isArray(r.ecl_rate_monthly)  ? restoreSeries(r.ecl_rate_monthly, totalMonths.value, 1)  : [...globalRates.ecl_rate],
    funding_equity_pct: equityPct,
    funding_loans_pct:  loansPct,
  }
}

const rows = ref(
  props.savedRows?.length
    ? props.savedRows.map(restoreRow)
    : [blankRow()]
)

if (props.savedRows?.length && props.savedRows[0].admin_fee_monthly?.length) {
  globalRates.admin_fee = restoreSeries(props.savedRows[0].admin_fee_monthly, totalMonths.value, 1)
  globalRates.ecl_rate  = props.savedRows[0].ecl_rate_monthly ? restoreSeries(props.savedRows[0].ecl_rate_monthly, totalMonths.value, 1) : globalRates.ecl_rate
}

function addRow()     { rows.value.push(blankRow()) }
function hasStep(row) {
  return ['step_up','step_down','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(row.loan_type)
}
// Only the Grace loan types have a grace period (LoanEngine::takesGrace on the server, which refuses the others).
function hasGrace(row) {
  return ['grace_no_cap','grace_cap','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(row.loan_type)
}
function onLoanTypeChange(row) {
  if (!hasGrace(row)) row.grace_months = 0
}

// ── Portfolio button — scrolls to the monthly amounts section ─────────────────
const expandedRow = ref(0)  // kept for button highlight only
function togglePortfolio(ri) {
  expandedRow.value = ri
  // Scroll smoothly to the monthly projection section
  document.getElementById('monthly-projection')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// ── Monthly amount helpers ────────────────────────────────────────────────────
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
  const val = getAmt(ri, yr, mni)
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].monthly_amounts[index] = val
}
function yearTotal(ri, yr) {
  let sum = 0
  for (const { index } of monthsOf(yr)) sum += rows.value[ri].monthly_amounts[index] || 0
  return sum
}

// Display formatted (with commas) when not focused
function getAmtDisplay(ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  if (v === 0) return ''
  return v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}
// On focus: show raw number so user can type/edit freely
function onAmtFocus(event, ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : String(v)
  event.target.select()
}
// On blur: parse, store, reformat display
function onAmtBlur(event, ri, yr, mni) {
  setAmt(ri, yr, mni, event.target.value)
  const v = getAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Results ───────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])
const resultMetrics = [
  { key: 'new_disbursements',     label: tx('New Disbursements'),     agg: 'sum' },
  { key: 'outstanding_portfolio', label: tx('Outstanding Portfolio'), agg: 'last' },
  { key: 'interest_income',       label: tx('Interest Income'),       agg: 'sum' },
  { key: 'admin_fee_income',      label: tx('Admin Fee Income'),      agg: 'sum' },
  { key: 'ecl_provision',         label: tx('ECL Provision (Gross)'), agg: 'sumPositive' },
  { key: 'principal_collected',   label: tx('Principal Collected'),   agg: 'sum' },
  { key: 'active_contracts',      label: tx('Peak Active Contracts'), agg: 'max' },
]

/** Aggregate results array per metric agg rule */
function aggregateMetric(m) {
  if (!results.value.length) return 0
  const vals = results.value.map(r => parseFloat(r[m.key]) || 0)
  if (m.agg === 'sum')         return vals.reduce((s, v) => s + v, 0)
  if (m.agg === 'sumPositive') return vals.reduce((s, v) => s + Math.max(0, v), 0)
  if (m.agg === 'last')        return vals[vals.length - 1] ?? 0
  if (m.agg === 'max')         return Math.max(...vals)
  return vals.reduce((s, v) => s + v, 0)
}

// ── Format helpers ────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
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
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing/report`
    // IMPORTANT: Do NOT send X-Requested-With or X-Inertia headers.
    // Those headers cause Inertia's middleware to intercept and wrap the response
    // in its own format, destroying our JSON. A plain GET with Accept:application/json
    // is enough for Laravel to return raw JSON.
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
    if (pageLeft) return   // the user left this page before the answer came
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash(tx('No disbursements found in saved rows. Enter monthly amounts, Save, then Calculate first.'), 'error')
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
  if (s.has(li)) s.delete(li)
  else s.add(li)
  expandedReportRows.value = s
}

function scheduleRowStyle(loan, si) {
  const c = loan.client_schedule?.[si]
  const b = loan.bank_schedule?.[si]
  const type = c?.type ?? b?.type ?? ''
  const rowType = c?.row_type ?? b?.row_type ?? ''
  if (type === 'disbursement' || rowType === 'disbursement') return 'loan-sched-row is-disbursement'
  if (type === 'grace' || rowType === 'grace' || c?.is_grace || b?.is_grace) return 'loan-sched-row is-grace'
  if (c?.is_adjusted || b?.is_adjusted) return 'loan-sched-row is-adjusted'
  return si % 2 === 0 ? 'loan-sched-row' : 'loan-sched-row alternate'
}

function schedCellStyle(row, side) {
  const type = row?.type ?? ''
  const state = type === 'disbursement' || row?.row_type === 'disbursement'
    ? 'is-disbursement'
    : (type === 'grace' || row?.row_type === 'grace' || row?.is_grace ? 'is-grace' : '')
  return ['loan-sched-cell', side, state]
}


const writeupOpen = ref(false)
const writeupText  = ref('')

// ── Save ──────────────────────────────────────────────────────────────────────

// Route map — same canonical order as StudyBar's streams.
// We look up label + route from revenueStreams which is ALREADY the company's
// filtered & ordered list of active streams (from json_decode($study->products)).
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'leasing', props.company.id, props.study.id))

const saving = ref(false)
function saveRows() {
  saving.value = true
  rows.value.forEach(r => {
    r.admin_fee_monthly = [...globalRates.admin_fee]
    r.ecl_rate_monthly  = [...globalRates.ecl_rate]
  })

  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing`,
    {
      rows: rows.value.map(r => ({
        investing_category:        r.investing_category,
        loan_nature:               r.loan_nature,
        loan_type:                 r.loan_type,
        installment_interval:      r.installment_interval,
        tenor_months:              r.tenor_months,
        grace_months:              hasGrace(r) ? r.grace_months : 0,   // a grace saved on a normal or step row is dropped
        spread_rate:               r.spread_rate,
        disbursement_month:        r.disbursement_month,
        installment_interval_step: r.installment_interval_step,
        step_pct:                  r.step_pct,
        // flat monthly array stored in portfolio_by_year column
        portfolio_by_year: withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
        admin_fee_monthly:         r.admin_fee_monthly,
        ecl_rate_monthly:          r.ecl_rate_monthly,
        funding_equity_pct:        [...funding.equity_pct],
        funding_loans_pct:         [...funding.loans_pct],
        funding_loans_rate:        [...funding.loans_rate],
      })),
    },
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash(tx('Rows saved successfully.')) },
      onError:   () => { saving.value = false; showFlash(tx('Save failed. Please try again.'), 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Save & Next ───────────────────────────────────────────────────────────────
const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has

  rows.value.forEach(r => {
    r.admin_fee_monthly = [...globalRates.admin_fee]
    r.ecl_rate_monthly  = [...globalRates.ecl_rate]
  })

  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing`,
    {
      rows: rows.value.map(r => ({
        investing_category:        r.investing_category,
        loan_nature:               r.loan_nature,
        loan_type:                 r.loan_type,
        installment_interval:      r.installment_interval,
        tenor_months:              r.tenor_months,
        grace_months:              hasGrace(r) ? r.grace_months : 0,   // a grace saved on a normal or step row is dropped
        spread_rate:               r.spread_rate,
        disbursement_month:        r.disbursement_month,
        installment_interval_step: r.installment_interval_step,
        step_pct:                  r.step_pct,
        portfolio_by_year: withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
        admin_fee_monthly:         r.admin_fee_monthly,
        ecl_rate_monthly:          r.ecl_rate_monthly,
        funding_equity_pct:        [...funding.equity_pct],
        funding_loans_pct:         [...funding.loans_pct],
        funding_loans_rate:        [...funding.loans_rate],
      })),
    },
    {
      preserveScroll: true,
      onSuccess: () => {
        leaving = true
        router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
      },
      onError: () => {
        savingAndNext.value = false
        showFlash(tx('Save failed — please try again.'), 'error')
      },
      onFinish: () => { if (!leaving) savingAndNext.value = false },
    }
  )
}

// ── Calculate ─────────────────────────────────────────────────────────────────
const calculating = ref(false)
// Save, Calculate and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || savingAndNext.value || calculating.value)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing/calculate`,
    {},
    {
      // preserveScroll MUST be false — otherwise Inertia doesn't re-render the page
      // and savedResults never comes back from leasingIndex. The controller does
      // return back() which redirects to leasingIndex, which returns savedResults.
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        calculating.value = false
        showFlash(tx('Leasing projection calculated successfully.'))
      },
      onError: () => {
        calculating.value = false
        showFlash(tx('Calculation failed. Save rows first, then try again.'), 'error')
      },
      onFinish: () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.leasing-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.leasing-page > .card,
.leasing-page > .tiles {
  margin-bottom: 0;
}

.backlink {
  color: var(--sec-ink);
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
}

.backlink:hover {
  text-decoration: underline;
}

.section-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.section-head > div {
  min-width: 0;
}

.row-chip {
  justify-content: center;
  min-width: 26px;
  margin: 0;
  padding: 3px 7px;
}

.index-col,
.toggle-col {
  width: 42px;
  min-width: 42px;
}

.item-col {
  min-width: 230px;
}

.product-col {
  min-width: 190px;
  max-width: 220px;
}

.month-col {
  min-width: 156px;
}

.rate-col {
  min-width: 110px;
}

.result-col {
  min-width: 84px;
}

.total-col {
  min-width: 110px;
}

.leasing-config-table {
  min-width: 1180px;
}

.projection-table,
.rates-table,
.results-table {
  min-width: 100%;
}

.config-select {
  width: 100%;
  min-width: 214px;
}

input.inp.compact-number {
  width: 68px;
}

/* the monthly amount cells (HEAD had 88px; .wide has no width for .inp) */
input.amt-input.inp {
  width: 140px;
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.compact-number) {
  flex: none;
  width: 68px;
}

.cin {
  justify-content: center;
}

.action-cell {
  justify-content: flex-end;
  flex-wrap: nowrap;
}

.btn.active {
  border-color: var(--sec);
  background: var(--sec-soft);
  color: var(--sec-ink);
}

.product-label {
  align-items: flex-start;
  flex-wrap: nowrap;
}

.month-cell {
  vertical-align: top;
}

.amount-cell,
.output-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--s1);
}

.amt-input {
  -moz-appearance: textfield;
}

.amt-input::-webkit-outer-spin-button,
.amt-input::-webkit-inner-spin-button {
  margin: 0;
  -webkit-appearance: none;
}

.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

.report-legend {
  margin-bottom: var(--s3);
}

.report-client {
  --sw: var(--k1);
}

.report-bank {
  --sw: var(--k3);
}

.report-dot {
  border-radius: 50%;
}

/* row-state dots look like the tinted rows (soft fill, dark ring), apart from the solid client / bank squares */
.report-grace {
  --sw: var(--amber-soft);
  border-color: var(--amber-ink);
  border-width: 2px;
}

.report-disb {
  --sw: var(--green-soft);
  border-color: var(--green-ink);
  border-width: 2px;
}

.report-table-wrap {
  border-radius: var(--r-sm);
}

.report-table {
  min-width: 1200px;
}

.client-col {
  background: color-mix(in srgb, var(--k1) 10%, var(--row-bg, var(--card)));
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.bank-col {
  background: color-mix(in srgb, var(--k3) 10%, var(--row-bg, var(--card)));
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.report-summary {
  cursor: pointer;
}

.report-summary.expanded {
  --row-bg: color-mix(in srgb, var(--sec) 13%, var(--card));
}

.report-caret {
  display: inline-block;
  font-size: 20px;
  line-height: 1;
  transition: transform .15s ease;
}

.report-caret.open {
  transform: rotate(90deg);
}

.schedule-detail {
  --row-bg: var(--surface-2);
}

.schedule-shell {
  padding: 0;
}

.schedule-scroll {
  overflow-x: auto;
}

.schedule-table {
  min-width: 1120px;
  font-size: 12px;
}

.schedule-title {
  padding: 8px 12px;
  border-bottom: 1px solid var(--line);
  font-weight: 700;
  letter-spacing: .03em;
  white-space: normal;
}

.schedule-title.client {
  background: color-mix(in srgb, var(--k1) 8%, var(--card));
}

.loan-sched-cell.client {
  background: color-mix(in srgb, var(--k1) 8%, var(--row-bg, var(--card)));
}

.schedule-title.bank {
  background: color-mix(in srgb, var(--k3) 8%, var(--card));
}

.loan-sched-cell.bank {
  background: color-mix(in srgb, var(--k3) 8%, var(--row-bg, var(--card)));
}

.schedule-title.client,
.loan-sched-cell.client.emphasis {
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.schedule-title.bank,
.loan-sched-cell.bank.emphasis {
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.schedule-gap {
  width: 24px;
  min-width: 24px;
  background: var(--surface-3);
}

/* .schedule-table raises this above the global `.tw tbody tr:hover`, so no schedule row reacts to hover */
.schedule-table .loan-sched-row {
  --row-bg: var(--card);
}

.loan-sched-row.alternate {
  --row-bg: var(--surface-2);
}

.loan-sched-row.is-disbursement {
  --row-bg: var(--green-soft);
}

.loan-sched-row.is-grace {
  --row-bg: var(--amber-soft);
}

.loan-sched-row.is-adjusted {
  --row-bg: var(--cyan-soft);
}

.loan-sched-cell.is-disbursement {
  color: var(--green-ink);
  font-weight: 700;
}

.loan-sched-cell.is-grace {
  color: var(--amber-ink);
  font-weight: 700;
}

.loan-sched-cell.paid {
  color: var(--green-ink);
  font-weight: 700;
}

.loan-sched-cell.loan-sched-empty {
  opacity: .55;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.writeup-table {
  min-width: 520px;
}

.writeup-tiles {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.writeup-tiles .tile {
  padding: 12px 14px;
}

.writeup-tiles .tile b {
  font-size: 18px;
}

.writeup-notes {
  width: 100%;
  min-height: 180px;
  text-align: start;
  resize: vertical;
}

@media (max-width: 700px) {
  .section-head {
    align-items: stretch;
    flex-direction: column;
  }

  .writeup-tiles {
    grid-template-columns: 1fr;
  }
}
</style>