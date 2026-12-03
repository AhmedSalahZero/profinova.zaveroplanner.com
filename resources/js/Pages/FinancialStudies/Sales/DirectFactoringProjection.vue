<template>
  <Head :title="tx('Direct Factoring — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="direct_factoring" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Direct Factoring Revenue Stream') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Direct Factoring Sales Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="df-page">

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 1 — DIRECT FACTORING REVENUE STREAMS
        ═════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Direct Factoring Revenue Stream') }}</h3>
          <p class="mute small">{{ tx('Each row = one client / invoice category. Click') }} <strong>{{ tx('Portfolio ▾') }}</strong> {{ tx('to enter monthly face-value amounts.') }}</p>

          <div class="tw nomax mt3">
            <table class="config-table">
              <thead>
                <tr>
                  <th class="index-col">#</th>
                  <th class="name-col">{{ tx('Client /') }}<br>{{ tx('Category') }}</th>
                  <th>{{ tx('Funding') }}<br>{{ tx('Mode') }}</th>
                  <th class="tc">{{ tx('Invoice Tenor') }}<br>{{ tx('(Days)') }}</th>
                  <th class="tc">{{ tx('Discount Spread') }}<br>{{ tx('% pa') }}</th>
                  <th class="tc">{{ tx('Portfolio ▾') }}</th>
                  <th class="right">{{ tx('Actions') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id">
                  <td class="tc">
                    <span class="chip row-chip">{{ ri + 1 }}</span>
                  </td>

                  <td>
                    <input type="text" v-model="row.investing_category"
                      class="inp name-input"
                      :placeholder="tx('e.g. FMCG Buyer')"
                      @focus="$event.target.select()" />
                  </td>

                  <td>
                    <select v-model="row.funding_mode" class="sel">
                      <option value="bridge">{{ tx('Bridge Finance (MTL)') }}</option>
                      <option value="oda">{{ tx('ODA Facility') }}</option>
                    </select>
                  </td>

                  <td class="tc">
                    <select v-model.number="row.invoice_tenor_days" class="sel">
                      <option v-for="d in tenorOptions" :key="d" :value="d">{{ tx('{d} days', { d: d }) }}</option>
                    </select>
                  </td>

                  <td class="tc">
                    <CopyInput v-model="row.spread_rate" input-class="compact-number" :min="0" step="0.01" suffix="%" :copy="false" />
                  </td>

                  <td class="tc">
                    <button type="button" class="btn btn-line sm" @click="scrollToPortfolio(ri)">{{ tx('Portfolio ▾') }}</button>
                  </td>

                  <td class="right">
                    <button type="button" class="xbtn" :title="tx('Remove row')" @click="askRemoveRow(ri)">✕</button>
                  </td>
                </tr>
                <tr v-if="rows.length === 0">
                  <td colspan="7" class="empty-state">
                    {{ tx('No rows yet — click') }} <strong>{{ tx('Add Row') }}</strong> {{ tx('to begin.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <button type="button" class="btn btn-line sm mt3" @click="addRow">{{ tx('+ Add Row') }}</button>
        </section>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 2 — INVOICE FACE VALUE MONTHLY (EGP)
        ═════════════════════════════════════════════════════════════════ -->
        <section ref="portfolioSection" id="monthly-projection" class="card">
          <h3>{{ tx('Invoice Face Value Monthly (EGP)') }}</h3>
          <p class="mute small">{{ tx('Enter the gross invoice face-value per client per month. Click') }} <strong>⋯</strong> {{ tx('below any cell to repeat that value to the end of the year.') }}</p>

          <p v-if="rows.length === 0" class="empty-state">
            {{ tx('Add rows in Section 1 first.') }}
          </p>

          <div v-else class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="product-col">{{ tx('Client') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`fv-${yr}-${mn}`" class="tc amount-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="tc yt total-col">
                      {{ tx('Y{v}', { v: yr - studyYears[0] + 1 }) }}<br><span>{{ tx('Total') }}</span>
                    </th>
                  </template>
                  <th class="tc gt total-col">
                    {{ tx('Grand') }}<br>{{ tx('Total') }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="`fv-row-${ri}`">
                  <td class="product-col">
                    <strong>{{ row.investing_category || tx('Row {v}', { v: ri + 1 }) }}</strong>
                    <span class="badge mode-badge" :class="{ 'b-amber': row.funding_mode === 'oda' }">
                      {{ row.funding_mode === 'oda' ? tx('ODA') : tx('Bridge') }}
                    </span>
                  </td>
                  <template v-for="yr in studyYears" :key="`fv-${yr}`">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`fv-${yr}-${mni}`" class="tc month-cell">
                      <div class="month-input-stack">
                        <input
                          type="text"
                          :value="getAmtDisplay(ri, yr, mni)"
                          :disabled="beforeOperation(yr, mni)"
                          :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                          @focus="e => onAmtFocus(e, ri, yr, mni)"
                          @blur="e => onAmtBlur(e, ri, yr, mni)"
                          class="amt-input inp" />
                        <button type="button" class="cin-dots" :title="tx('Repeat this value to end of year')"
                          :aria-label="tx('Repeat this value to end of year')"
                          @click="repeatFromMonth(ri, yr, mni)">⋯</button>
                      </div>
                    </td>
                    <td class="tc num yt">
                      {{ fmtNum(yearTotal(ri, yr)) }}
                    </td>
                  </template>
                  <td class="tc num gt">
                    {{ fmtNum(row.face_value_monthly.reduce((s, v) => s + (v || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE (Global)
        ═════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Administration Fee Rate & ECL Rate') }}</h3>
          <p class="mute small">{{ tx('Applied monthly across the entire Direct Factoring projection. Use') }} <strong>⋯</strong> {{ tx('to repeat across the rest of the study.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.adminFee = !sections.adminFee">
            {{ sections.adminFee ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.adminFee" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`" class="tc rate-col">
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

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 4A — TABLE A: ODA-FUNDED PRODUCTS FUNDING STRUCTURE
             Only shown when at least one row has funding_mode === 'oda'
        ═════════════════════════════════════════════════════════════════ -->
        <section v-if="hasOdaRows" class="card">
          <h3>{{ tx('Table A — ODA-Funded Products Funding Structure') }}</h3>
          <p class="mute small">
            {{ tx('For products funded by ODAs. ODA lending rate is from General Assumptions.') }}
            <strong>{{ tx('Equity % + ODA % must equal 100%.') }}</strong>
            {{ tx('ODA interest = Net CBE rate + ODA Lending Rate.') }}
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.fundingOda = !sections.fundingOda">
            {{ sections.fundingOda ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.fundingOda" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Funding Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`oa-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Row 1: Equity % (ODA table) -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Funding %') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <!-- @input reaches CopyInput's root from its input (the share is kept between 0 and 100 as it is typed) -->
                    <CopyInput
                      v-model="fundingOda.equity_pct[mi]"
                      data-test="oda-equity-pct"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.1"
                      suffix="%"
                      @input="onOdaEquityInput(mi)"
                      @copy="fillOdaFundingFrom('equity_pct', mi)"
                    />
                  </td>
                </tr>

                <!-- Row 2: ODA Funding % (auto = 100 - equity) -->
                <tr>
                  <td class="name-cell">
                    {{ tx('ODA Funding %') }}
                    <span class="mute small">{{ tx('auto = 100 − Equity %') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ parseFloat((100 - (fundingOda.equity_pct[mi] || 0)).toFixed(2)) }}%</span>
                  </td>
                </tr>

                <!-- Row 3: ODA Lending Rate (read-only — change in General Assumptions) -->
                <tr>
                  <td class="name-cell">
                    {{ tx('ODA Lending Rate (% pa)') }}
                    <span class="mute small">{{ tx('(Net CBE Corridor + ODA Margin from GA)') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ effectiveOdaRate(mi).toFixed(2) }}%</span>
                  </td>
                </tr>

                <!-- Auto-calculated value rows -->
                <tr class="first-value-row">
                  <td>{{ tx('Equity Value (EGP)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(odaFaceValueTotal(mi) * (fundingOda.equity_pct[mi] || 0) / 100) }}</span>
                  </td>
                </tr>
                <tr>
                  <td class="name-cell">{{ tx('ODA Value (EGP)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(odaFaceValueTotal(mi) * (100 - (fundingOda.equity_pct[mi] || 0)) / 100) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 4B — TABLE B: MTL / BANK-FUNDED PRODUCTS FUNDING STRUCTURE
             Only shown when at least one row has funding_mode === 'bridge'
        ═════════════════════════════════════════════════════════════════ -->
        <section v-if="hasBridgeRows" class="card">
          <h3>{{ tx('Table B — MTL / Bank-Funded Products Funding Structure') }}</h3>
          <p class="mute small">
            {{ tx('For products funded by Bank MTLs. Bank lending rate = CBE Corridor + Margin (from GA).') }}
            <strong>{{ tx('Equity % + Bank Debt % must equal 100%.') }}</strong>
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.fundingBridge = !sections.fundingBridge">
            {{ sections.fundingBridge ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.fundingBridge" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Funding Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`bf-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Row 1: Equity % (Bridge table) -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Funding %') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <!-- @input reaches CopyInput's root from its input (the share is kept between 0 and 100 as it is typed) -->
                    <CopyInput
                      v-model="fundingBridge.equity_pct[mi]"
                      data-test="bridge-equity-pct"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.1"
                      suffix="%"
                      @input="onBridgeEquityInput(mi)"
                      @copy="fillBridgeFundingFrom('equity_pct', mi)"
                    />
                  </td>
                </tr>

                <!-- Row 2: Bank Debt % (auto = 100 - equity) -->
                <tr>
                  <td class="name-cell">
                    {{ tx('Bank Debt %') }}
                    <span class="mute small">{{ tx('auto = 100 − Equity %') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ parseFloat((100 - (fundingBridge.equity_pct[mi] || 0)).toFixed(2)) }}%</span>
                  </td>
                </tr>

                <!-- Row 3: Bank MTL Lending Rate (read-only display from GA) -->
                <tr>
                  <td class="name-cell">
                    {{ tx('Bank MTL Lending Rate (% pa)') }}
                    <span class="mute small">{{ tx('(CBE Corridor + Margin from GA)') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ effectiveBridgeRate(mi).toFixed(2) }}%</span>
                  </td>
                </tr>

                <!-- Auto-calculated value rows -->
                <tr class="first-value-row">
                  <td>{{ tx('Equity Value (EGP)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(bridgeFaceValueTotal(mi) * (fundingBridge.equity_pct[mi] || 0) / 100) }}</span>
                  </td>
                </tr>
                <tr>
                  <td class="name-cell">{{ tx('Bank Debt Value (EGP)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(bridgeFaceValueTotal(mi) * (100 - (fundingBridge.equity_pct[mi] || 0)) / 100) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ════════════════════════════════════════════════════════════════
             SECTION 5 — DIRECT FACTORING REVENUE PROJECTION BY CATEGORY
        ═════════════════════════════════════════════════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <h3>{{ tx('Direct Factoring Revenue Projection By Category') }}</h3>
          <p class="mute small">{{ tx('Aggregated monthly output from the calculation engine.') }}</p>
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
                <tr v-for="(metric, mi) in resultMetrics" :key="mi">
                  <td class="name-cell" :class="metric.tone">
                    {{ tx(metric.label) }}
                    <span v-if="metric.badge" class="small badge-note">{{ tx(metric.badge) }}</span>
                  </td>
                  <td v-for="(result, ri) in results" :key="ri" class="tc">
                    <span class="num">
                      {{ metric.key === 'active_contracts' ? (result[metric.key] ?? '—') : fmtNum(result[metric.key]) }}
                    </span>
                  </td>
                  <td class="tc">
                    <span class="num output-value">
                      {{ metric.key === 'active_contracts' ? '—' : fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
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

    <ZvModal :open="removeIndex !== null" :title="tx('Remove row')" @close="removeIndex = null">
      <p class="mute">{{ tx('Remove this client row and its monthly face values?') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="removeIndex = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmRemoveRow">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>

    <!-- ════════════════════════════════════════════════════════════════
         LOAN REPORT DRAWER
    ═════════════════════════════════════════════════════════════════ -->
    <ZvDrawer
      :open="reportOpen"
      :title="tx('All Disbursements — Client Invoice & Bank Funding Loan')"
      :subtitle="tx('{n} loan(s) · Click a row to expand its full schedule', { n: reportLoans.length })"
      :eyebrow="tx('Direct Factoring Loan Report')"
      wide
      @close="reportOpen = false"
    >
      <template #actions>
        <a :href="route('company.financial-studies.sales-projection.direct-factoring.report.export', { company: company.id, study: study.id })"
          target="_blank"
          class="btn btn-line sm">
          <ZvIcon name="download" :size="15" /> {{ tx('Export to Excel') }}
        </a>
      </template>

      <p v-if="reportLoading" class="empty-state">{{ tx('Loading report…') }}</p>
      <p v-else-if="reportError" class="note bad">{{ reportError }}</p>
      <p v-else-if="reportLoans.length === 0" class="empty-state">{{ tx('No disbursements found.') }}</p>
      <div v-else class="tw report-table-wrap">
        <table class="report-table">
          <thead>
            <tr>
              <th>{{ tx('Client') }}</th>
              <th class="tc">{{ tx('Month') }}</th>
              <th class="tc">{{ tx('Tenor (d)') }}</th>
              <th class="num">{{ tx('Face Value') }}</th>
              <th class="num">{{ tx('Net Disbursed') }}</th>
              <th class="num">{{ tx('Discount Fee') }}</th>
              <th class="tc">{{ tx('Client Rate %') }}</th>
              <th class="tc">{{ tx('Funding') }}</th>
              <th class="num">{{ tx('Bank / ODA Principal') }}</th>
              <th class="tc">{{ tx('Funding Rate %') }}</th>
              <th class="tc">{{ tx('Details') }}</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(loan, li) in reportLoans" :key="li">

              <!-- ── Summary row — always clickable ── -->
              <tr class="report-summary" :class="{ expanded: expandedLoans.has(li) }" @click="toggleLoanDetail(li)">
                <td class="name-cell"><strong>{{ loan.client_name }}</strong></td>
                <td class="tc">{{ loan.disb_month_label }}</td>
                <td class="tc mute">{{ tx('{tenor_days}d', { tenor_days: loan.tenor_days }) }}</td>
                <td class="num">{{ fmtNum(loan.client_face_value) }}</td>
                <td class="num">{{ fmtNum(loan.client_net_disb) }}</td>
                <td class="num pos">{{ fmtNum(loan.client_discount_fee) }}</td>
                <td class="tc num">{{ loan.client_rate_pct?.toFixed(2) }}%</td>
                <td class="tc">
                  <span class="badge mode-badge" :class="{ 'b-amber': loan.funding_mode !== 'bridge' }">
                    {{ loan.funding_mode === 'bridge' ? tx('Bridge') : tx('ODA') }}
                  </span>
                </td>
                <td class="num">{{ fmtNum(loan.bank_principal) }}</td>
                <td class="tc num">{{ loan.bank_rate_pct?.toFixed(2) }}%</td>
                <td class="tc">
                  <span class="report-caret" :class="{ open: expandedLoans.has(li) }">›</span>
                </td>
              </tr>

              <!-- ── Expanded detail panel (inline under summary row) ── -->
              <tr v-if="expandedLoans.has(li)" :key="`detail-${li}`" class="schedule-detail">
                <td colspan="11" class="schedule-shell">
                  <div class="detail-head">
                    <strong>{{ loan.client_name }}</strong>
                    <span class="mute">· {{ loan.disb_month_label }} ·</span>
                    <span class="badge mode-badge" :class="{ 'b-amber': loan.funding_mode !== 'bridge' }">
                      {{ loan.funding_mode === 'bridge' ? tx('Bridge Finance') : tx('ODA Facility') }}
                    </span>
                  </div>

                  <!-- Two-column layout: CLIENT left | BANK/ODA right -->
                  <div class="detail-cols">

                    <!-- LEFT — CLIENT INVOICE (NBFS side) -->
                    <div class="detail-side">
                      <p class="side-title client">{{ tx('▸ CLIENT INVOICE — Direct Factoring') }}</p>
                      <div class="metric-grid">
                        <div><span>{{ tx('Face Value (EGP)') }}</span><b class="num">{{ fmtNum(loan.client_face_value) }}</b></div>
                        <div><span>{{ tx('Net Disbursed (EGP)') }}</span><b class="num">{{ fmtNum(loan.client_net_disb) }}</b></div>
                        <div><span>{{ tx('Discount Fee (EGP)') }}</span><b class="num pos">{{ fmtNum(loan.client_discount_fee) }}</b></div>
                        <div><span>{{ tx('Tenor') }}</span><b>{{ tx('{tenor_days} days', { tenor_days: loan.tenor_days }) }}</b></div>
                        <div><span>{{ tx('CBE Rate') }}</span><b class="num">{{ loan.client_cbe_pct?.toFixed(2) }}%</b></div>
                        <div>
                          <span>{{ tx('Spread (Client Rate)') }}</span>
                          <b class="num">{{ loan.client_spread_pct?.toFixed(2) }}% <span class="mute small">{{ tx('→ {v}% total', { v: loan.client_rate_pct?.toFixed(2) }) }}</span></b>
                        </div>
                      </div>

                      <!-- Deferred Revenue Amortisation schedule -->
                      <p class="side-subtitle">{{ tx('Deferred Revenue Amortisation — Monthly P&L Recognition') }}</p>
                      <div class="schedule-scroll">
                        <table class="schedule-table client-schedule">
                          <thead>
                            <tr>
                              <th class="tc">{{ tx('Period') }}</th>
                              <th class="tc">{{ tx('Month') }}</th>
                              <th class="num">{{ tx('DR Recognised (EGP)') }}</th>
                              <th class="num">{{ tx('Cumulative (EGP)') }}</th>
                              <th class="num">{{ tx('Deferred Balance') }}</th>
                            </tr>
                          </thead>
                          <tbody>
                            <!-- Earned from the purchase month, 30 days a month (the server's schedule, what Calculate books) -->
                            <tr v-for="(cr, cri) in (loan.client_schedule || [])" :key="cri" class="loan-sched-row">
                              <td class="tc mute">{{ cri + 1 }}</td>
                              <td class="tc">{{ cr.month_label }}</td>
                              <td class="num pos">{{ fmtNum(cr.recognised) }}</td>
                              <td class="num">{{ fmtNum(cr.cumulative) }}</td>
                              <td class="num" :class="cr.deferred_balance <= 0 ? 'paid' : 'deferred'">{{ fmtNum(cr.deferred_balance) }}</td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </div>

                    <!-- RIGHT — BANK BRIDGE / ODA FUNDING -->
                    <div class="detail-side">

                      <!-- BRIDGE: full amortisation schedule -->
                      <template v-if="loan.funding_mode === 'bridge'">
                        <p class="side-title bank">{{ tx('▸ BANK BRIDGE — Amortisation Schedule') }}</p>
                        <div class="metric-grid">
                          <div><span>{{ tx('Bank Principal (EGP)') }}</span><b class="num">{{ fmtNum(loan.bank_principal) }}</b></div>
                          <div><span>{{ tx('Bank Rate (CBE + Margin)') }}</span><b class="num">{{ loan.bank_rate_pct?.toFixed(2) }}%</b></div>
                          <div><span>{{ tx('Margin') }}</span><b class="num">{{ loan.bank_margin_pct?.toFixed(2) }}%</b></div>
                        </div>
                        <template v-if="loan.bank_schedule?.length">
                          <p class="side-subtitle">{{ tx('Bank Bridge Loan — Variable Amortisation') }}</p>
                          <div class="schedule-scroll">
                            <table class="schedule-table bank-schedule">
                              <thead>
                                <tr>
                                  <th class="tc">{{ tx('Period') }}</th>
                                  <th class="tc">{{ tx('Date') }}</th>
                                  <th class="tc">{{ tx('Days') }}</th>
                                  <th class="num">{{ tx('Opening Bal') }}</th>
                                  <th class="num">{{ tx('Interest') }}</th>
                                  <th class="num">{{ tx('Installment') }}</th>
                                  <th class="num">{{ tx('Principal') }}</th>
                                  <th class="num">{{ tx('Closing Bal') }}</th>
                                </tr>
                              </thead>
                              <tbody>
                                <tr v-for="(sRow, sri) in loan.bank_schedule" :key="sri" :class="bankRowClass(sRow, sri)">
                                  <td class="tc" :class="sRow.row_type === 'disbursement' ? 'disb-type' : 'mute'">{{ sRow.period }}</td>
                                  <td class="tc">{{ sRow.date || sRow.period_end || '—' }}</td>
                                  <td class="tc mute">{{ sRow.days ?? '—' }}</td>
                                  <td class="num">{{ fmtNum(sRow.opening_balance) }}</td>
                                  <td class="num" :class="sRow.row_type === 'disbursement' ? 'dim' : 'pos'">{{ fmtNum(sRow.interest ?? sRow.interest_payment) }}</td>
                                  <td class="num">{{ fmtNum(sRow.installment) }}</td>
                                  <td class="num">{{ fmtNum(sRow.principal) }}</td>
                                  <td class="num">{{ fmtNum(sRow.closing_balance) }}</td>
                                </tr>
                              </tbody>
                            </table>
                          </div>
                        </template>
                        <p v-else class="note">{{ tx('⚠ Bank schedule could not be generated for this disbursement.') }}</p>
                      </template>

                      <!-- ODA: simple interest summary (no amortisation table) -->
                      <template v-else>
                        <p class="side-title oda">{{ tx('▸ ODA FACILITY — Simple Interest (Revolving)') }}</p>
                        <div class="metric-grid pair">
                          <div><span>{{ tx('ODA Principal (EGP)') }}</span><b class="num">{{ fmtNum(loan.bank_principal) }}</b></div>
                          <div><span>{{ tx('Effective Rate (CBE + ODA Rate)') }}</span><b class="num">{{ loan.bank_rate_pct?.toFixed(2) }}%</b></div>
                          <div><span>{{ tx('ODA Lending Rate (margin)') }}</span><b class="num">{{ loan.bank_margin_pct?.toFixed(2) }}%</b></div>
                          <div><span>{{ tx('Term') }}</span><b>{{ tx('{tenor_days} days ({term_months} months)', { tenor_days: loan.tenor_days, term_months: loan.term_months }) }}</b></div>
                        </div>
                        <p class="mute small oda-note">
                          {{ tx('ODA facilities use') }} <strong>{{ tx('simple revolving interest') }}</strong>{{ tx(': interest is calculated each month as') }}
                          <strong>{{ tx('Principal × (CBE + ODA Rate) × Days / 360') }}</strong>{{ tx('. No amortisation schedule is generated — the full ODA principal is repaid when the invoice is collected.') }}
                        </p>
                      </template>

                    </div><!-- /right panel -->
                  </div><!-- /two-column -->
                </td>
              </tr>

            </template>
          </tbody>
        </table>
      </div>
    </ZvDrawer>

    <!-- ════════════════════════════════════════════════════════════════
         WRITE-UP DRAWER
    ═════════════════════════════════════════════════════════════════ -->
    <ZvDrawer
      :open="writeupOpen"
      :title="tx('Direct Factoring — {name}', { name: study.name })"
      :eyebrow="tx('Write-up')"
      @close="writeupOpen = false"
    >
      <h4>{{ tx('Portfolio Summary') }}</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>{{ tx('Client') }}</th>
              <th class="tc">{{ tx('Funding') }}</th>
              <th class="tc">{{ tx('Tenor (d)') }}</th>
              <th class="tc">{{ tx('Spread %') }}</th>
              <th class="num">{{ tx('Total Face Value') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, ri) in rows" :key="ri">
              <td>{{ row.investing_category || tx('Row {ri}{v}', { ri: ri, v: 1 }) }}</td>
              <td class="tc">
                <span class="badge mode-badge" :class="{ 'b-amber': row.funding_mode === 'oda' }">
                  {{ row.funding_mode === 'oda' ? tx('ODA') : tx('Bridge') }}
                </span>
              </td>
              <td class="tc">{{ tx('{invoice_tenor_days}d', { invoice_tenor_days: row.invoice_tenor_days }) }}</td>
              <td class="tc">{{ row.spread_rate }}%</td>
              <td class="num output-value">{{ fmtNum(row.face_value_monthly.reduce((s, v) => s + (v || 0), 0)) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="results.length > 0" class="mb3">
        <h4>{{ tx('Key Totals') }}</h4>
        <div class="tiles writeup-tiles">
          <div v-for="m in resultMetrics.filter(x => x.key !== 'active_contracts')" :key="m.key" class="tile">
            <span>{{ tx(m.label) }}</span>
            <b class="num">{{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[m.key]) || 0), 0)) }}</b>
          </div>
        </div>
      </div>

      <h4>{{ tx('Narrative Notes') }}</h4>
      <textarea
        v-model="writeupText"
        rows="8"
        :placeholder="tx('Add commentary about client concentrations, invoice quality, expected factoring performance and funding mix…')"
        class="pin writeup-notes"
      ></textarea>

      <template #footer>
        <button type="button" class="btn" @click="writeupOpen = false">{{ tx('Done') }}</button>
      </template>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, nextTick, onBeforeUnmount } from 'vue'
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

// ── Flash (layout-level toast) ────────────────────────────────────────────────
const { showToast } = useZvToast()
function showFlash(message, type = 'success') {
  showToast({ message, type })
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.direct_factoring
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.direct_factoring
  if (!s)                                        return tx('Not Started')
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
// tone: the label colour (pos = revenue, neg = cost, the others mark a line to read with care)
const resultMetrics = [
  { key: 'new_face_value',          label: tx('New Invoice Face Value') },
  { key: 'new_disbursements',       label: tx('Net Disbursements'),            tone: 'ink-blue' },
  { key: 'outstanding_portfolio',   label: tx('Outstanding Invoice Portfolio') },
  { key: 'discount_fee_recognised', label: tx('Discount Fee Recognised (P&L)'), tone: 'pos', badge: tx('↑ Revenue') },
  { key: 'corridor_adjustment',     label: tx('Corridor Rate Adjustment'),      tone: 'ink-amber', badge: tx('⚡ Same-month') },
  { key: 'deferred_revenue',        label: tx('Deferred Revenue (Liability)'),  tone: 'ink-pink', badge: tx('⚠ Balance Sheet') },
  { key: 'admin_fee_income',        label: tx('Admin Fee Income') },
  { key: 'ecl_provision',           label: tx('ECL Provision') },
  { key: 'bank_interest_expense',   label: tx('Bank / ODA Interest Expense'),  tone: 'neg', badge: tx('↓ Cost') },
  { key: 'active_contracts',        label: tx('Active Invoices') },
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
function addRow() { rows.value.push(blankRow()) }

// A row is removed only after the confirm box says so
const removeIndex = ref(null)
function askRemoveRow(i) { removeIndex.value = i }
function confirmRemoveRow() {
  if (removeIndex.value === null) return
  rows.value.splice(removeIndex.value, 1)
  removeIndex.value = null
}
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
      onSuccess: () => { saving.value = false; showFlash(tx('Direct Factoring rows saved successfully.')) },
      onError:   () => { saving.value = false; showFlash(tx('Save failed. Please try again.'), 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Calculate ─────────────────────────────────────────────────────────────────
const calculateMsg = ref('')
// Save, Calculate and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || savingAndNext.value || calculating.value)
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
      onError:   () => { calculating.value = false; showFlash(tx('Calculation failed. Please try again.'), 'error') },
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
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has

  router.post(
    route('company.financial-studies.sales-projection.direct-factoring.save', {
      company: props.company.id,
      study:   props.study.id,
    }),
    { rows: buildPayload() },
    {
      preserveScroll: false,
      preserveState:  false,
      onFinish:  () => { if (!leaving) savingAndNext.value = false },
      onError:   () => { savingAndNext.value = false; showFlash(tx('Save failed. Please try again.'), 'error') },
      onSuccess: () => {
        leaving = true
        router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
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

// The Loan Report is a plain fetch, so leaving the page does not cancel it: its late answer must not
// show a message (in the one layout toast) on the page the user went to.
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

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
    if (pageLeft) return   // the user left this page before the answer came
    if (data.error) throw new Error(data.error)
    if (!data.loans?.length) {
      showFlash(tx('No disbursements found. Enter monthly amounts, Save, then Calculate first.'), 'error')
      return
    }
    reportLoans.value = data.loans
    reportOpen.value  = true
  } catch (e) {
    if (pageLeft) return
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

// a bank schedule row: the disbursement stands out, the others alternate
function bankRowClass(sRow, sri) {
  if (sRow.row_type === 'disbursement') return 'loan-sched-row is-disbursement'
  return sri % 2 === 0 ? 'loan-sched-row' : 'loan-sched-row alternate'
}
</script>

<style scoped>
.df-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.df-page > .card {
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
}

.index-col {
  width: 42px;
  min-width: 42px;
}

.name-col {
  min-width: 200px;
}

.item-col {
  min-width: 260px;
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

input.name-input.inp {
  width: 100%;
  min-width: 180px;
}

/* the monthly face value cells (HEAD had 120px; .inp has no width of its own) */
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

.mode-badge {
  margin-inline-start: 6px;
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

.first-value-row td {
  border-top: 1px solid var(--line-2);
}

.ink-blue {
  color: var(--blue-ink);
}

.ink-amber {
  color: var(--amber-ink);
}

.ink-pink {
  color: color-mix(in srgb, var(--k5) 72%, var(--ink));
}

.badge-note {
  margin-inline-start: 4px;
  opacity: .75;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.report-table-wrap {
  border-radius: var(--r-sm);
}

.report-table {
  min-width: 1100px;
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
  white-space: normal;
  max-width: none;
}

.detail-head {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  border-bottom: 1px solid var(--line);
}

.detail-cols {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.detail-side {
  min-width: 0;
  padding-bottom: var(--s3);
}

.detail-side + .detail-side {
  border-inline-start: 1px solid var(--line);
}

.side-title {
  margin: 0;
  padding: 8px 16px;
  border-bottom: 1px solid var(--line);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .05em;
}

.side-title.client {
  background: color-mix(in srgb, var(--k1) 8%, var(--card));
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.side-title.bank {
  background: var(--green-soft);
  color: var(--green-ink);
}

.side-title.oda {
  background: var(--amber-soft);
  color: var(--amber-ink);
}

.side-subtitle {
  margin: var(--s3) 16px var(--s2);
  font-size: 12px;
  font-weight: 700;
  color: var(--mute);
}

.metric-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  border-bottom: 1px solid var(--line);
}

.metric-grid.pair {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.metric-grid > div {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 10px 16px;
}

.metric-grid > div > span {
  color: var(--mute);
  font-size: 12px;
}

.oda-note {
  margin: var(--s3) 16px 0;
  line-height: 1.5;
}

.schedule-scroll {
  overflow-x: auto;
  padding-inline: 16px;
}

.schedule-table {
  font-size: 12px;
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

.disb-type,
td.paid {
  color: var(--green-ink);
  font-weight: 700;
}

td.deferred {
  color: color-mix(in srgb, var(--k5) 72%, var(--ink));
  font-weight: 700;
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

@media (max-width: 900px) {
  .detail-cols {
    grid-template-columns: 1fr;
  }

  .detail-side + .detail-side {
    border-inline-start: 0;
    border-top: 1px solid var(--line);
  }
}

@media (max-width: 700px) {
  .writeup-tiles {
    grid-template-columns: 1fr;
  }
}
</style>
