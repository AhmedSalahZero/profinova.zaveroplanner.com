<template>
  <Head :title="tx('Reverse Factoring — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="reverse_factoring" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Reverse Factoring Revenue Stream') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Reverse Factoring Sales Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="rf-page">

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 1 — REVENUE STREAM CONFIG
             One row per client/tranche.
             Columns: ▼ expand | Category | Tenor (months) | Spread (%) | Payment Structure | ✕
        ══════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Reverse Factoring Revenue Stream — Row Configuration') }}</h3>
          <p class="mute small">
            {{ tx('Each row = one client / tranche. Choose payment structure — Quarterly or Semi-annual interest triggers an Accrued Revenue account.') }}
          </p>

          <div class="tw nomax mt3">
            <table class="config-table">
              <thead>
                <tr>
                  <th class="index-col"><span class="vh">{{ tx('Details') }}</span></th>
                  <th class="name-col">{{ tx('Category / Client') }}</th>
                  <th class="tc">{{ tx('Tenor (Months)') }}</th>
                  <th class="tc">{{ tx('Spread (%)') }}</th>
                  <th class="structure-col">{{ tx('Payment Structure') }}</th>
                  <th class="right"><span class="vh">{{ tx('Remove') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in rows" :key="row._id">
                  <tr>
                    <!-- Expand toggle -->
                    <td class="tc">
                      <button type="button" class="chip row-chip" :aria-expanded="expandedRow === ri" @click="toggleExpand(ri)">
                        {{ expandedRow === ri ? '▲' : '▼' }}
                      </button>
                    </td>
                    <!-- Category -->
                    <td>
                      <input type="text" v-model="row.client_name"
                        class="inp name-input" :placeholder="tx('e.g. Buyer Co. / Supply Chain')"
                        @focus="$event.target.select()" />
                    </td>
                    <!-- Tenor months -->
                    <td class="tc">
                      <span class="cin">
                        <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                          class="inp compact-number" @focus="$event.target.select()" />
                        <span class="cin-suffix">{{ tx('mo') }}</span>
                      </span>
                    </td>
                    <!-- Spread % — user enters directly -->
                    <td class="tc">
                      <CopyInput v-model="row.spread_rate" input-class="compact-number" :min="0" :max="50" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <!-- Payment Structure (6 options) -->
                    <td>
                      <select v-model="row.payment_structure" class="sel structure-select">
                        <option value="m_interest_m_installment">{{ tx('Monthly Interest + Monthly Installment') }}</option>
                        <option value="m_interest_q_installment">{{ tx('Monthly Interest + Quarterly Installment') }}</option>
                        <option value="q_interest_q_installment">{{ tx('Quarterly Interest + Quarterly Installment ⚠ Accrued') }}</option>
                        <option value="m_interest_s_installment">{{ tx('Monthly Interest + Semi-annual Installment') }}</option>
                        <option value="q_interest_s_installment">{{ tx('Quarterly Interest + Semi-annual Installment ⚠ Accrued') }}</option>
                        <option value="s_interest_s_installment">{{ tx('Semi-annual Interest + Semi-annual Installment ⚠ Accrued') }}</option>
                      </select>
                      <!-- Accrued revenue badge -->
                      <div v-if="hasAccruedRevenue(row.payment_structure)" class="mt2">
                        <span class="badge b-amber">{{ tx('⚠ Accrued Revenue — reflects on Balance Sheet') }}</span>
                      </div>
                    </td>
                    <!-- Delete -->
                    <td class="right">
                      <button type="button" class="xbtn" :title="tx('Remove row')" @click="askRemoveRow(ri)">✕</button>
                    </td>
                  </tr>
                  <!-- Expanded info row -->
                  <tr v-if="expandedRow === ri" class="info-row">
                    <td></td>
                    <td colspan="5">
                      <div class="tiles info-tiles">
                        <div class="tile">
                          <span>{{ tx('Effective Annual Rate') }}</span>
                          <b class="num">{{ effectiveRate(row) }}%</b>
                          <span>{{ tx('(CBE {cbeAtMonth0}% + Spread {spread_rate}%)', { cbeAtMonth0: cbeAtMonth0, spread_rate: row.spread_rate }) }}</span>
                        </div>
                        <div class="tile">
                          <span>{{ tx('Term') }}</span>
                          <b class="num">{{ tx('{tenor_months} month(s)', { tenor_months: row.tenor_months }) }}</b>
                        </div>
                      </div>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <button type="button" class="btn btn-line sm mt3" @click="addRow">{{ tx('+ Add Row') }}</button>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 2 — MONTHLY INVOICE VOLUMES
             One row per client. Month columns + Year Total + Grand Total.
        ══════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Reverse Factoring — Monthly Invoice Volume (EGP)') }}</h3>
          <p class="mute small">{{ tx('Invoice amounts financed per month per client. Use') }} <strong>⋯</strong> {{ tx('to repeat within the year.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.volume = !sections.volume">
            {{ sections.volume ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.volume" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="product-col">{{ tx('Client / Category') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`vh-${yr}-${mn}`" class="tc amount-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="tc yt total-col">
                      {{ yr }}<br><span>{{ tx('Total') }}</span>
                    </th>
                  </template>
                  <th class="tc gt total-col">
                    {{ tx('Grand') }}<br><span>{{ tx('Total') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id">
                  <td class="product-col">
                    <strong>{{ row.client_name || tx('Client {ri}{v}', { ri: ri, v: 1 }) }}</strong>
                    <p class="mute small">{{ tx('{tenor_months}mo · {spread_rate}% spread', { tenor_months: row.tenor_months, spread_rate: row.spread_rate }) }}</p>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`vc-${ri}-${yr}-${mn}`" class="tc month-cell">
                      <div class="month-input-stack">
                        <input type="text"
                          :value="getAmtDisplay(ri, yr, mni)"
                          :disabled="beforeOperation(yr, mni)"
                          :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                          @focus="onAmtFocus($event, ri, yr, mni)"
                          @blur="onAmtBlur($event, ri, yr, mni)"
                          @keydown.enter="$event.target.blur()"
                          class="amt-input inp" placeholder="0" />
                        <button v-if="!beforeOperation(yr, mni)" type="button" class="cin-dots"
                          :title="tx('Repeat for rest of year')" :aria-label="tx('Repeat for rest of year')"
                          @click="repeatInYear(ri, yr, mni)">⋯</button>
                      </div>
                    </td>
                    <td class="tc num yt">
                      {{ fmtNum(yearTotal(ri, yr)) }}
                    </td>
                  </template>
                  <td class="tc num gt">
                    {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 3 — ADMIN FEE & ECL RATES
        ══════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Administration Fee Rate & ECL Rate') }}</h3>
          <p class="mute small">{{ tx('Applied monthly across all rows. Use') }} <strong>⋯</strong> {{ tx('to repeat to the end of the study.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.adminFee = !sections.adminFee">
            {{ sections.adminFee ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.adminFee" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`s3h-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, gi) in globalRateRows" :key="gi">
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

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 4 — FUNDING STRUCTURE
        ══════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('RF New Portfolio Funding Structure') }}</h3>
          <p class="mute small">{{ tx('Equity vs. debt funding split. Use') }} <strong>⋯</strong> {{ tx('to repeat to the end of the study.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.funding = !sections.funding">
            {{ sections.funding ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.funding" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`s4h-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="tc yt total-col">
                      {{ yr }}<br><span>{{ tx('Total') }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Equity % -->
                <tr>
                  <td class="name-cell">{{ tx('Equity (%)') }}</td>
                  <!-- each calendar year's months, then its (empty) total cell, under the header's columns (round 3: the
                       total cells came after every month, so from the second year each cell sat under the next month) -->
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ index: mi } in monthsOf(yr)" :key="mi" class="tc">
                      <!-- @input reaches CopyInput's root from its input: the bank share follows as the equity share is typed -->
                      <CopyInput
                        v-model="funding.equity_pct[mi]"
                        data-test="rf-equity-pct"
                        input-class="compact-number"
                        :min="0"
                        :max="100"
                        step="0.1"
                        suffix="%"
                        @input="onEquityInput(mi)"
                        @copy="fillFundingFrom('equity_pct', mi)"
                      />
                    </td>
                    <td class="yt"></td>
                  </template>
                </tr>
                <!-- Equity value (auto) -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Value (EGP)') }}</td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ev-${yr}-${mn}`" class="tc">
                      <span class="num">{{ fmtNum(totalDisbursement(flatIdx(yr, mni)) * (funding.equity_pct[flatIdx(yr, mni)] || 0) / 100) }}</span>
                    </td>
                    <td class="tc num yt">
                      {{ fmtNum(equityValueYearTotal(yr)) }}
                    </td>
                  </template>
                </tr>
                <!-- Loans % — read-only, auto = 100 − Equity % -->
                <tr>
                  <td class="name-cell">{{ tx('Bank Loans (%)') }} <span class="mute small">{{ tx('(auto)') }}</span></td>
                  <!-- each calendar year's months, then its (empty) total cell, under the header's columns (round 3: the
                       total cells came after every month, so from the second year each cell sat under the next month) -->
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ index: mi } in monthsOf(yr)" :key="mi" class="tc">
                      <span class="num output-value">{{ parseFloat((100 - (funding.equity_pct[mi] || 0)).toFixed(2)) }}%</span>
                    </td>
                    <td class="yt"></td>
                  </template>
                </tr>
                <!-- RF Bank MTL Lending Rate — read-only from General Assumptions -->
                <tr>
                  <td class="name-cell">
                    {{ tx('RF Bank MTL Lending Rate (% pa)') }}
                    <span class="mute small">{{ tx('(from GA)') }}</span>
                  </td>
                  <!-- each calendar year's months, then its (empty) total cell, under the header's columns (round 3: the
                       total cells came after every month, so from the second year each cell sat under the next month) -->
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ index: mi } in monthsOf(yr)" :key="mi" class="tc">
                      <span class="num">{{ (parseFloat(props.cbeCorridor?.[mi] ?? 22) + parseFloat(props.cbeChanges?.[mi] ?? 0) + parseFloat(props.gaMarginRF?.[mi] ?? 2)).toFixed(2) }}%</span>
                    </td>
                    <td class="yt"></td>
                  </template>
                </tr>
                <!-- Bank Loan Value (auto) -->
                <tr>
                  <td class="name-cell">{{ tx('Bank Loan Value (EGP)') }}</td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`lv-${yr}-${mn}`" class="tc">
                      <span class="num">{{ fmtNum(totalDisbursement(flatIdx(yr, mni)) * (funding.loans_pct[flatIdx(yr, mni)] || 0) / 100) }}</span>
                    </td>
                    <td class="tc num yt">
                      {{ fmtNum(loansValueYearTotal(yr)) }}
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             SECTION 5 — RESULTS (shown after calculate)
        ══════════════════════════════════════════════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <h3>{{ tx('Reverse Factoring Revenue Projection Results') }}</h3>
          <p class="mute small">{{ tx('Aggregated monthly output. Accrued Revenue = interest earned but not yet collected (Quarterly/Semi-annual interest structures).') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.results = !sections.results">
            {{ sections.results ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.results" class="tw nomax mt3">
            <table class="results-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rr-${yr}-${mn}`" class="tc result-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="tc total-col">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi" :class="{ 'highlight-row': metric.highlight, 'cost-row': metric.negative }">
                  <!-- Row label -->
                  <td :class="{ 'ink-amber': metric.highlight, neg: metric.negative }">
                    {{ tx(metric.label) }}
                    <span v-if="metric.highlight" class="small">⚠</span>
                    <span v-if="metric.negative" class="small">↓</span>
                  </td>
                  <!-- Monthly cells -->
                  <td v-for="(result, ri) in results" :key="ri" class="tc">
                    <span class="num" :class="{ neg: metric.negative && (parseFloat(result[metric.key]) || 0) !== 0 }">
                      {{ metric.negative && (parseFloat(result[metric.key]) || 0) !== 0
                          ? '(' + fmtNum(result[metric.key]) + ')'
                          : fmtNum(result[metric.key]) }}
                    </span>
                  </td>
                  <!-- Total cell -->
                  <td class="tc">
                    <span class="num" :class="metric.negative ? 'neg' : 'output-value'">
                      {{ metric.negative && results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0) !== 0
                          ? '(' + fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) + ')'
                          : fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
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
          <!-- Loan Report — only after calculation -->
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

    <ZvModal :open="removeIndex !== null" :title="tx('Remove row')" @close="removeIndex = null">
      <p class="mute">{{ tx('Remove this client row and its monthly amounts?') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="removeIndex = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmRemoveRow">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>

    <!-- ── LOAN REPORT DRAWER ───────────────────────────────────────── -->
    <ZvDrawer
      :open="reportOpen"
      :title="tx('All Disbursements — Client Loan & Bank Funding Loan')"
      :subtitle="tx('{n} loan(s) · Variable schedule · Click a row to expand its full schedule', { n: reportLoans.length })"
      :eyebrow="tx('Reverse Factoring Loan Report')"
      wide
      @close="reportOpen = false"
    >
      <template #actions>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/reverse-factoring/report/export`"
          target="_blank"
          class="btn btn-line sm">
          <ZvIcon name="download" :size="15" /> {{ tx('Export to Excel') }}
        </a>
      </template>

      <div class="legend report-legend">
        <span><i class="sw report-client"></i>{{ tx('Client Loan (Company → Invoice Buyer)') }}</span>
        <span><i class="sw report-bank"></i>{{ tx('Bank Loan (Bank → Company)') }}</span>
        <span><i class="sw report-dot report-disb"></i>{{ tx('Disbursement row') }}</span>
      </div>

      <div class="tw report-table-wrap">
        <table class="report-table">
          <thead>
            <tr>
              <th class="toggle-col"></th>
              <th>{{ tx('Client / Category') }}</th>
              <th class="tc">{{ tx('Disb. Month') }}</th>
              <th class="tc">{{ tx('Tenor') }}</th>
              <th class="num client-col">{{ tx('Client Principal') }}</th>
              <th class="tc client-col">{{ tx('Rate %') }}</th>
              <th class="num client-col">{{ tx('Total Interest') }}</th>
              <th class="num client-col">{{ tx('Total Paid') }}</th>
              <th class="tc bank-col">{{ tx('Bank %') }}</th>
              <th class="num bank-col">{{ tx('Bank Principal') }}</th>
              <th class="tc bank-col">{{ tx('Rate %') }}</th>
              <th class="num bank-col">{{ tx('Bank Interest') }}</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(loan, li) in reportLoans" :key="li">
              <tr class="report-summary" :class="{ expanded: expandedReportRows.has(li) }" @click="toggleReportRow(li)">
                <td class="tc dim">
                  <span class="report-caret" :class="{ open: expandedReportRows.has(li) }">›</span>
                </td>
                <td class="name-cell"><strong>{{ loan.client_name }}</strong></td>
                <td class="tc">{{ loan.disb_month_label }}</td>
                <td class="tc mute">{{ tx('{tenor_months}mo', { tenor_months: loan.tenor_months }) }}</td>
                <!-- Client -->
                <td class="num client-col">{{ fmtNum(loan.client_principal) }}</td>
                <td class="tc num client-col">
                  <span>{{ loan.client_rate_pct?.toFixed(2) }}%</span>
                  <span class="mute small sub-note">{{ tx('(CBE+{v})', { v: loan.client_spread_pct?.toFixed(2) }) }}</span>
                </td>
                <td class="num client-col">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                <td class="num client-col">{{ fmtNum(loan.client_summary?.total_installments) }}</td>
                <!-- Bank -->
                <td class="tc num bank-col">{{ loan.bank_loans_pct?.toFixed(0) }}%</td>
                <td class="num bank-col">{{ fmtNum(loan.bank_principal) }}</td>
                <td class="tc num bank-col">
                  <span>{{ loan.bank_rate_pct?.toFixed(2) }}%</span>
                  <span class="mute small sub-note">{{ tx('(CBE+{v})', { v: loan.bank_margin_pct?.toFixed(2) }) }}</span>
                </td>
                <td class="num bank-col">{{ fmtNum(loan.bank_summary?.total_interest) }}</td>
              </tr>

              <!-- Expanded schedule -->
              <tr v-if="expandedReportRows.has(li)" class="schedule-detail">
                <td colspan="12" class="schedule-shell">
                  <div class="schedule-scroll">
                    <table class="schedule-table">
                      <thead>
                        <tr>
                          <td colspan="9" class="schedule-title client">
                            {{ tx('📋 CLIENT LOAN — {fmtNum} EGP @ {v}%', { fmtNum: fmtNum(loan.client_principal), v: loan.client_rate_pct?.toFixed(2) }) }}
                          </td>
                          <td class="schedule-gap"></td>
                          <td colspan="9" class="schedule-title bank">
                            {{ tx('🏦 BANK LOAN — {fmtNum} EGP @ {v}%', { fmtNum: fmtNum(loan.bank_principal), v: loan.bank_rate_pct?.toFixed(2) }) }}
                          </td>
                        </tr>
                        <tr>
                          <th v-for="h in SCHEDULE_HEADS" :key="h" class="tc client-col">{{ h }}</th>
                          <th class="schedule-gap"></th>
                          <th v-for="h in SCHEDULE_HEADS" :key="'b' + h" class="tc bank-col">{{ h }}</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(_, si) in Array.from({ length: Math.max(loan.client_schedule?.length ?? 0, loan.bank_schedule?.length ?? 0) })"
                          :key="si"
                          :class="scheduleRowClass(loan, si)">
                          <!-- Client side -->
                          <template v-if="loan.client_schedule?.[si]">
                            <td class="num" :class="schedCellClass(loan.client_schedule[si], 'client')">{{ loan.client_schedule[si].period ?? tx('D') }}</td>
                            <td class="tc num loan-sched-cell client">{{ (loan.client_schedule[si].date ?? '').slice(0,7) }}</td>
                            <td class="tc num loan-sched-cell client">{{ loan.client_schedule[si].days_in_period ?? '' }}</td>
                            <td class="num loan-sched-cell client">{{ fmtNum(loan.client_schedule[si].opening_balance) }}</td>
                            <td class="num loan-sched-cell client income">
                              {{ (loan.client_schedule[si].monthly_interest ?? 0) > 0 ? fmtNum(loan.client_schedule[si].monthly_interest) : '—' }}
                            </td>
                            <td class="num loan-sched-cell client emphasis">{{ loan.client_schedule[si].interest_payment > 0 ? fmtNum(loan.client_schedule[si].interest_payment) : '—' }}</td>
                            <td class="num loan-sched-cell client">{{ loan.client_schedule[si].installment > 0 ? fmtNum(loan.client_schedule[si].installment) : '—' }}</td>
                            <td class="num loan-sched-cell client">{{ loan.client_schedule[si].principal > 0 ? fmtNum(loan.client_schedule[si].principal) : '—' }}</td>
                            <td class="num loan-sched-cell client" :class="{ paid: (loan.client_schedule[si].closing_balance ?? 0) < 1 }">{{ fmtNum(loan.client_schedule[si].closing_balance) }}</td>
                          </template>
                          <template v-else><td colspan="9" class="loan-sched-cell client loan-sched-empty"></td></template>

                          <td class="schedule-gap"></td>

                          <!-- Bank side -->
                          <template v-if="loan.bank_schedule?.[si]">
                            <td class="num" :class="schedCellClass(loan.bank_schedule[si], 'bank')">{{ loan.bank_schedule[si].period ?? tx('D') }}</td>
                            <td class="tc num loan-sched-cell bank">{{ (loan.bank_schedule[si].date ?? '').slice(0,7) }}</td>
                            <td class="tc num loan-sched-cell bank">{{ loan.bank_schedule[si].days_in_period ?? '' }}</td>
                            <td class="num loan-sched-cell bank">{{ fmtNum(loan.bank_schedule[si].opening_balance) }}</td>
                            <td class="num loan-sched-cell bank income">
                              {{ (loan.bank_schedule[si].monthly_interest ?? 0) > 0 ? fmtNum(loan.bank_schedule[si].monthly_interest) : '—' }}
                            </td>
                            <td class="num loan-sched-cell bank emphasis">{{ loan.bank_schedule[si].interest_payment > 0 ? fmtNum(loan.bank_schedule[si].interest_payment) : '—' }}</td>
                            <td class="num loan-sched-cell bank">{{ loan.bank_schedule[si].installment > 0 ? fmtNum(loan.bank_schedule[si].installment) : '—' }}</td>
                            <td class="num loan-sched-cell bank">{{ loan.bank_schedule[si].principal > 0 ? fmtNum(loan.bank_schedule[si].principal) : '—' }}</td>
                            <td class="num loan-sched-cell bank" :class="{ paid: (loan.bank_schedule[si].closing_balance ?? 0) < 1 }">{{ fmtNum(loan.bank_schedule[si].closing_balance) }}</td>
                          </template>
                          <template v-else><td colspan="9" class="loan-sched-cell bank loan-sched-empty"></td></template>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </td>
              </tr>
            </template>

            <tr v-if="reportLoans.length === 0">
              <td colspan="12" class="empty-state">
                {{ tx('No disbursements found. Please save and calculate first.') }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </ZvDrawer>

    <!-- ── WRITE-UP DRAWER ──────────────────────────────────────────── -->
    <ZvDrawer
      :open="writeupOpen"
      :title="tx('Reverse Factoring Sales Projection')"
      :eyebrow="tx('Write-up')"
      @close="writeupOpen = false"
    >
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <tbody>
            <tr>
              <td class="mute">{{ tx('Clients / Tranches') }}</td>
              <td>{{ rows.length }}</td>
            </tr>
            <tr v-for="(row, ri) in rows" :key="ri">
              <td class="mute">{{ row.client_name || tx('Client {ri}{v}', { ri: ri, v: 1 }) }}</td>
              <td class="writeup-detail">
                {{ tx('{tenor_months} months · {spread_rate}% spread · {paymentStructureLabel}', { tenor_months: row.tenor_months, spread_rate: row.spread_rate, paymentStructureLabel: paymentStructureLabel(row.payment_structure) }) }}
                <span v-if="hasAccruedRevenue(row.payment_structure)" class="badge b-amber">{{ tx('⚠ Accrued') }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <label class="writeup-label" for="rf-writeup-notes">{{ tx('Narrative') }}</label>
      <textarea id="rf-writeup-notes" v-model="writeupText" rows="8"
        class="pin writeup-notes"
        :placeholder="tx('Add notes about this projection…')"></textarea>

      <template #footer>
        <button type="button" class="btn" @click="writeupOpen = false">{{ tx('Done') }}</button>
      </template>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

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

// ── Flash (layout-level toast) ─────────────────────────────────────────────────
const { showToast } = useZvToast()
function showFlash(message, type = 'success') {
  showToast({ message, type })
}

// ── Status badge ───────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.reverse_factoring
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.reverse_factoring
  if (!s)                                        return tx('Not Started')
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
  m_interest_m_installment: tx('Monthly Interest + Monthly Installment'),
  m_interest_q_installment: tx('Monthly Interest + Quarterly Installment'),
  q_interest_q_installment: tx('Quarterly Interest + Quarterly Installment'),
  m_interest_s_installment: tx('Monthly Interest + Semi-annual Installment'),
  q_interest_s_installment: tx('Quarterly Interest + Semi-annual Installment'),
  s_interest_s_installment: tx('Semi-annual Interest + Semi-annual Installment'),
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
// the columns of each side of an expanded schedule
const SCHEDULE_HEADS = ['Per.', 'Date', 'Days', 'Opening', tx('Interest Income'), tx('Interest Paid'), 'Installment', 'Prin.', 'Closing']

// The Loan Report is a plain fetch, so leaving the page does not cancel it: its late answer must not
// show a message (in the one layout toast) on the page the user went to.
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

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
    if (pageLeft) return   // the user left this page before the answer came
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) { showFlash(tx('No disbursements found. Save and Calculate first.'), 'error'); return }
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
  if (s.has(li)) s.delete(li); else s.add(li)
  expandedReportRows.value = s
}

// a schedule row: the disbursement and an adjusted period stand out, the others alternate
function scheduleRowClass(loan, si) {
  const c = loan.client_schedule?.[si]
  const b = loan.bank_schedule?.[si]
  const rowType = c?.row_type ?? b?.row_type ?? ''
  if (rowType === 'disbursement') return 'loan-sched-row is-disbursement'
  if (c?.is_adjusted || b?.is_adjusted) return 'loan-sched-row is-adjusted'
  return si % 2 === 0 ? 'loan-sched-row' : 'loan-sched-row alternate'
}

// the period cell of one side: the disbursement period in green
function schedCellClass(row, side) {
  return ['loan-sched-cell', side, row?.row_type === 'disbursement' ? 'is-disbursement' : 'period']
}

// ── Write-up ───────────────────────────────────────────────────────────────────
const sections = reactive({ volume: true, adminFee: true, funding: true, results: true })

// ── Global rates (Section 3) ───────────────────────────────────────────────────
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

function addRow() { rows.value.push(blankRow()) }

// A row is removed only after the confirm box says so
const removeIndex = ref(null)
function askRemoveRow(i) { removeIndex.value = i }
function confirmRemoveRow() {
  if (removeIndex.value === null) return
  rows.value.splice(removeIndex.value, 1)
  removeIndex.value = null
}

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
  { key: 'new_disbursements',     label: tx('New Invoice Volume (EGP)'),       highlight: false, negative: false },
  { key: 'outstanding_portfolio', label: tx('Outstanding Portfolio (EGP)'),    highlight: false, negative: false },
  { key: 'interest_income',       label: tx('Discount Fee Income (EGP)'),      highlight: false, negative: false },
  { key: 'accrued_revenue',       label: tx('Accrued Revenue (EGP)'),          highlight: true,  negative: false },
  { key: 'accrued_expense',       label: tx('Accrued Expense (EGP)'),          highlight: false, negative: true  },
  { key: 'admin_fee_income',      label: tx('Admin Fee Income (EGP)'),         highlight: false, negative: false },
  { key: 'ecl_provision',         label: tx('ECL Provision (EGP)'),            highlight: false, negative: false },
  { key: 'active_contracts',      label: tx('Active Contracts'),               highlight: false, negative: false },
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
      onSuccess: () => { saving.value = false; showFlash(tx('Reverse Factoring rows saved successfully.')) },
      onError:   () => { saving.value = false; showFlash(tx('Save failed. Please try again.'), 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Save & Next ────────────────────────────────────────────────────────────────
const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/reverse-factoring`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => {
        leaving = true
        router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
      },
      onError:   () => { savingAndNext.value = false; showFlash(tx('Save failed — please try again.'), 'error') },
      onFinish:  () => { if (!leaving) savingAndNext.value = false },
    }
  )
}

// ── Calculate ──────────────────────────────────────────────────────────────────
const calculating = ref(false)
// Save, Calculate and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || savingAndNext.value || calculating.value)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/reverse-factoring/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => { calculating.value = false; showFlash(tx('Reverse Factoring calculated successfully.')) },
      onError:   () => { calculating.value = false; showFlash(tx('Calculation failed. Save rows first.'), 'error') },
      onFinish:  () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.rf-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.rf-page > .card {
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

.row-chip {
  justify-content: center;
  min-width: 26px;
  margin: 0;
  padding: 3px 7px;
  border: 0;
  cursor: pointer;
}

.index-col,
.toggle-col {
  width: 42px;
  min-width: 42px;
}

.name-col {
  min-width: 220px;
}

.structure-col {
  min-width: 300px;
}

.item-col {
  min-width: 240px;
}

.product-col {
  min-width: 190px;
}

.amount-col {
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

.config-table {
  min-width: 900px;
}

.grid-table,
.results-table {
  min-width: 100%;
}

input.name-input.inp,
.structure-select {
  width: 100%;
}

input.inp.compact-number {
  width: 68px;
}

/* the monthly amount cells (HEAD had 88px; .inp has no width of its own) */
input.amt-input.inp {
  width: 140px;
  text-align: end;
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.compact-number) {
  flex: none;
  width: 68px;
}

.cin {
  justify-content: center;
}

.info-row td {
  white-space: normal;
}

.info-tiles {
  grid-template-columns: repeat(2, minmax(0, 260px));
  margin: 0;
}

.month-cell {
  vertical-align: top;
}

.month-input-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
}

.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

.sub-note {
  margin-inline-start: 4px;
}

.ink-amber {
  color: var(--amber-ink);
}

/* an accrued line (amber) or a cost line (red): marked on its first cell */
.highlight-row > td:first-child {
  box-shadow: inset 3px 0 0 var(--amber);
}

.cost-row > td:first-child {
  box-shadow: inset 3px 0 0 var(--red);
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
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

.report-disb {
  --sw: var(--green-soft);
  border-color: var(--green-ink);
  border-width: 2px;
}

.report-table-wrap {
  border-radius: var(--r-sm);
}

.report-table {
  min-width: 1100px;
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
  min-width: 1300px;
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
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.schedule-title.bank {
  background: color-mix(in srgb, var(--k3) 8%, var(--card));
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.loan-sched-cell.client {
  background: color-mix(in srgb, var(--k1) 8%, var(--row-bg, var(--card)));
}

.loan-sched-cell.bank {
  background: color-mix(in srgb, var(--k3) 8%, var(--row-bg, var(--card)));
}

.loan-sched-cell.client.emphasis {
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.loan-sched-cell.bank.emphasis {
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

/* the interest earned in the period (shown apart from the interest paid) */
.loan-sched-cell.income {
  color: var(--amber-ink);
}

.loan-sched-cell.period {
  color: var(--mute);
}

.schedule-gap {
  width: 12px;
  min-width: 12px;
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

.loan-sched-row.is-adjusted {
  --row-bg: var(--cyan-soft);
}

.loan-sched-cell.is-disbursement,
.loan-sched-cell.paid {
  color: var(--green-ink);
  font-weight: 700;
}

.loan-sched-cell.loan-sched-empty {
  opacity: .55;
}

.writeup-table {
  min-width: 480px;
}

.writeup-detail {
  white-space: normal;
}

.writeup-label {
  display: block;
  margin-bottom: var(--s2);
  color: var(--mute);
  font-size: 12.5px;
}

.writeup-notes {
  width: 100%;
  min-height: 180px;
  text-align: start;
  resize: vertical;
}
</style>
