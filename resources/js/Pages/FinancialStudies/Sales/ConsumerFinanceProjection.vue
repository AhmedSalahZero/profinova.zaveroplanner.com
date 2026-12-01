<template>
  <Head :title="`Consumer Finance — ${study.name}`" />
  <ZaveroLayout accent="violet">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="consumer_finance" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">← Back to Studies</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">Consumer Finance Revenue Stream</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>Consumer Finance Sales Projection</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> Write-up
        </button>
      </div>
    </div>

    <div class="cf-page">

        <!-- No products warning -->
        <div v-if="cfProducts.length === 0" class="note">
          <strong>No Consumer Finance Products Configured.</strong>
          Go to <strong>Company Settings → Consumer Finance Products</strong> and add at least one active product before projecting.
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — PRODUCT CONFIGURATION
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>Section 1 — Consumer Finance Product Configuration</h3>
          <p class="mute small">
            Products are pulled from Company Settings. Set tenor, funding source and flat rate per month.
            Hover ℹ on any cell to see the equivalent decreasing rate. Use <strong>⋯</strong> to repeat a value to the end of the year.
          </p>

          <div class="tw nomax mt3">
            <table class="cf-grid">
              <thead>
                <tr>
                  <th class="index-col">#</th>
                  <th class="product-col">Product Name</th>
                  <th class="tc">Tenor<br>Months</th>
                  <th class="tc funding-col">Funded By</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <template v-for="{ mn, mni } in monthsOf(yr)" :key="`h1-${yr}-${mni}`">
                      <th class="tc month-col">
                        {{ calMonth(yr, mn).name }}'{{ String(calMonth(yr, mn).year).slice(2) }}
                      </th>
                    </template>
                  </template>
                  <th class="right action-col">Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="rows.length === 0">
                  <td colspan="100%" class="empty-state">
                    {{ cfProducts.length === 0
                      ? 'Add Consumer Finance products in Company Settings first.'
                      : 'Click a product below to add it.' }}
                  </td>
                </tr>

                <template v-for="(row, ri) in rows" :key="row._id">

                  <!-- ── Row A: Config row (product name, tenor, funded by) ── -->
                  <tr class="product-config">
                    <td class="tc" rowspan="3">
                      <span class="chip row-chip">{{ ri + 1 }}</span>
                    </td>

                    <td rowspan="3">
                      <div class="product-name">
                        <strong data-test="cf-product-name">{{ row.product_name }}</strong>
                        <span class="badge b-amber">Fixed at End</span>
                      </div>
                    </td>

                    <!-- Tenor -->
                    <td class="tc" rowspan="3">
                      <input type="number" min="1" max="240"
                        v-model.number="row.tenor_months"
                        class="inp compact-number"
                        @focus="$event.target.select()"
                        @change="autoFundedBy(row)" />
                    </td>

                    <!-- Funded By -->
                    <td class="tc" rowspan="3">
                      <div class="funding-stack">
                        <span class="badge" :class="{ 'b-green': row.funded_by === 'by_odas' }">
                          {{ row.funded_by === 'by_odas' ? 'ODAs' : 'MTLs' }}
                        </span>
                        <select v-model="row.funded_by" class="sel">
                          <option value="by_odas">By ODAs</option>
                          <option value="by_bank">By MTLs</option>
                        </select>
                        <button type="button" class="btn btn-line sm" title="Auto-detect from tenor" @click="autoFundedBy(row)">↺ auto</button>
                      </div>
                    </td>

                    <!-- Row A label spanning month columns -->
                    <td colspan="100%" class="group-label config-label">▸ Product Config</td>
                  </tr>

                  <!-- ── Row B: Flat Rate label row ── -->
                  <tr class="rate-label-row">
                    <td colspan="100%" class="group-label rate-label">▸ Flat Rate % (annual, hover ℹ for decreasing equivalent)</td>
                  </tr>

                  <!-- ── Row C: Flat Rate monthly inputs — one <td> per month ── -->
                  <tr class="rate-values">
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`flat-${ri}-${yr}-${mni}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="row.flat_rate_monthly[flatIdx(yr, mni)]"
                              class="inp compact-number"
                              @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                            <!-- ℹ decreasing rate -->
                            <button type="button" class="rate-info" aria-label="Decreasing rate"
                              @mouseenter="showDecRateCF(row, ri, yr, mni, $event)"
                              @mouseleave="decRateTooltip = null">ℹ</button>
                          </div>
                          <button type="button" class="cin-dots" title="Repeat to end of year"
                            @click="repeatFlatRate(ri, yr, mni)">⋯</button>
                        </div>
                      </td>
                    </template>
                    <!-- Actions in the last column -->
                    <td class="right">
                      <div class="action-stack">
                        <button type="button" class="btn btn-line sm" :class="{ active: highlightedRow === ri }"
                          @click="scrollToPortfolio(ri)">Portfolio ▾</button>
                        <button type="button" class="xbtn" title="Remove product" @click="askRemoveRow(ri)">✕</button>
                      </div>
                    </td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>

          <!-- Add product buttons -->
          <div v-if="addableProducts.length > 0" class="row gap2 mt3">
            <button v-for="p in addableProducts" :key="p.id" type="button" class="btn btn-line sm" @click="addRow(p)">
              + {{ p.name }}
            </button>
          </div>
          <p v-else-if="cfProducts.length > 0 && addableProducts.length === 0" class="mute small mt3">
            All products have been added.
          </p>
        </section>

        <Teleport to="body">
          <div v-if="decRateTooltip" class="tip rate-tip"
            :style="{ top: `${decRateTooltip.top}px`, left: `${decRateTooltip.left}px` }">
            ≈ {{ decRateTooltip.dec }}% p.a. decreasing
          </div>
        </Teleport>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — MONTHLY DISBURSEMENT AMOUNTS
        ═══════════════════════════════════════════════════════════════════ -->
        <section id="monthly-projection" class="card">
          <h3>Consumer Finance Loans Monthly Projection Amounts</h3>
          <p class="mute small">
            Monthly new loan disbursements (EGP) per product. Use <strong>⋯</strong> to repeat across the rest of the year.
          </p>

          <div class="tw nomax mt3">
            <table class="projection-table">
              <thead>
                <tr>
                  <th class="product-col">Product</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`" class="tc amount-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="tc yt total-col">
                      {{ yr }}<br><span>Total</span>
                    </th>
                  </template>
                  <th class="tc gt total-col">
                    Grand<br><span>Total</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="rows.length === 0">
                  <td :colspan="2 + totalMonths + studyYears.length" class="empty-state">
                    Add products in Section 1 first.
                  </td>
                </tr>
                <tr v-for="(row, ri) in rows" :key="row._id" :id="`portfolio-row-${ri}`">
                  <td class="product-col">
                    <div class="row product-label">
                      <span class="chip row-chip">{{ ri + 1 }}</span>
                      <div class="small">
                        <p><strong>{{ row.product_name }}</strong></p>
                        <p class="mute">{{ row.flat_rate_monthly[0] ?? 30 }}% flat</p>
                        <p class="dim">{{ row.tenor_months }}M</p>
                      </div>
                    </div>
                  </td>

                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`" class="tc month-cell">
                      <div class="month-input-stack">
                        <input
                          type="text"
                          :value="getAmtDisplay(ri, yr, mni)"
                          :disabled="beforeOperation(yr, mni)"
                          :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                          @focus="onAmtFocus($event, ri, yr, mni)"
                          @blur="onAmtBlur($event, ri, yr, mni)"
                          @keydown.enter="$event.target.blur()"
                          class="amt-input inp"
                          placeholder="0"
                        />
                        <button
                          v-if="!beforeOperation(yr, mni)"
                          type="button"
                          class="cin-dots"
                          title="Repeat this value for the rest of the year"
                          aria-label="Repeat this value for the rest of the year"
                          @click="repeatInYear(ri, yr, mni)"
                        >⋯</button>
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

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>Section 3 — Administration Fee Rate &amp; ECL Rate</h3>
          <p class="mute small">Global rates applied monthly across all Consumer Finance products. Use <strong>⋯</strong> to repeat to the end of the study.</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.adminFee = !sections.adminFee">
            {{ sections.adminFee ? 'Hide' : 'Show' }}
          </button>

          <div v-show="sections.adminFee" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, ri) in globalRateRows" :key="ri">
                  <td class="name-cell">{{ gRow.label }}</td>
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
             SECTION 4 — PORTFOLIO FUNDING STRUCTURE
             TABLE A — ODA-FUNDED PRODUCTS
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>Section 4A — ODA-Funded Products Funding Structure</h3>
          <p class="mute small">
            For products funded by ODAs. ODA lending rate is from General Assumptions.
            <strong>Equity % + ODA % must equal 100%.</strong>
            ODA interest = Net CBE rate + ODA Lending Rate.
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.fundingOda = !sections.fundingOda">
            {{ sections.fundingOda ? 'Hide' : 'Show' }}
          </button>

          <div v-show="sections.fundingOda" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`oda-h-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- ODA Equity % -->
                <tr>
                  <td class="name-cell">Equity Funding %</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <CopyInput
                      v-model="funding.oda_equity_pct[mi]"
                      data-test="oda-equity-pct"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.1"
                      suffix="%"
                      @copy="fillFundingFrom('oda_equity_pct', mi)"
                    />
                  </td>
                </tr>
                <!-- ODA Funding % (auto = 100 - Equity %) -->
                <tr>
                  <td class="name-cell">
                    ODA Funding %
                    <span class="mute small">auto = 100 − Equity %</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ Math.max(0, 100 - (funding.oda_equity_pct[mi] || 0)).toFixed(2) }}%</span>
                  </td>
                </tr>
                <!-- ODA Lending Rate — read-only, derived from GA -->
                <tr>
                  <td class="name-cell">
                    ODA Lending Rate (% pa)
                    <p class="mute small rate-note">Net CBE Corridor + ODAs Banks Lending Margin Rate %</p>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ ((gaCbeRates[mi] ?? 0) + (funding.oda_rate[mi] ?? 0)).toFixed(2) }}%</span>
                  </td>
                </tr>
                <!-- ODA Equity Value -->
                <tr>
                  <td class="name-cell">Equity Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(odaDisbursement(mi) * (funding.oda_equity_pct[mi] || 0) / 100) }}</span>
                  </td>
                </tr>
                <!-- ODA Value -->
                <tr>
                  <td class="name-cell">ODA Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(odaDisbursement(mi) * Math.max(0, 100 - (funding.oda_equity_pct[mi] || 0)) / 100) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ── TABLE B — MTL / BANK-FUNDED PRODUCTS ── -->
        <section class="card">
          <h3>Section 4B — MTL / Bank-Funded Products Funding Structure</h3>
          <p class="mute small">
            For products funded by Bank MTLs. Bank lending rate = CBE Corridor + Margin (from GA).
            <strong>Equity % + Bank Debt % must equal 100%.</strong>
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.fundingMtl = !sections.fundingMtl">
            {{ sections.fundingMtl ? 'Hide' : 'Show' }}
          </button>

          <div v-show="sections.fundingMtl" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">Funding Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`mtl-h-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- MTL Equity % -->
                <tr>
                  <td class="name-cell">Equity Funding %</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <CopyInput
                      v-model="funding.equity_pct[mi]"
                      data-test="mtl-equity-pct"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.1"
                      suffix="%"
                      @copy="fillFundingFrom('equity_pct', mi)"
                    />
                  </td>
                </tr>
                <!-- Bank Debt % (auto = 100 - Equity %) -->
                <tr>
                  <td class="name-cell">
                    Bank Debt %
                    <span class="mute small">auto = 100 − Equity %</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ Math.max(0, 100 - (funding.equity_pct[mi] || 0)).toFixed(2) }}%</span>
                  </td>
                </tr>
                <!-- Bank MTL Lending Rate — read-only, derived from GA -->
                <tr>
                  <td class="name-cell">
                    Bank MTL Lending Rate (% pa)
                    <p class="mute small rate-note">Net CBE Corridor + Consumer Finance MTLs Banks Lending Margin %</p>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ ((gaCbeRates[mi] ?? 0) + (funding.loans_rate[mi] ?? 0)).toFixed(2) }}%</span>
                  </td>
                </tr>
                <!-- MTL Equity Value -->
                <tr>
                  <td class="name-cell">Equity Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(mtlDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100) }}</span>
                  </td>
                </tr>
                <!-- Bank Debt Value -->
                <tr>
                  <td class="name-cell">Bank Debt Value (EGP)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(mtlDisbursement(mi) * Math.max(0, 100 - (funding.equity_pct[mi] || 0)) / 100) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — REVENUE PROJECTION RESULTS
        ═══════════════════════════════════════════════════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <h3>Section 5 — Consumer Finance Revenue Projection</h3>
          <p class="mute small">Monthly results after calculation.</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.results = !sections.results">
            {{ sections.results ? 'Hide' : 'Show' }}
          </button>

          <div v-show="sections.results" class="tw nomax mt3">
            <table class="results-table">
              <thead>
                <tr>
                  <th class="item-col">Metric</th>
                  <th v-for="(res, ri) in results" :key="ri" class="tc result-col">
                    {{ monthLabel(res.date) }}
                  </th>
                  <th class="tc total-col">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi">
                  <td class="name-cell">{{ metric.label }}</td>
                  <td v-for="(res, ri) in results" :key="ri" class="tc">
                    <span class="num">{{ fmtNum(res[metric.key]) }}</span>
                  </td>
                  <td class="tc">
                    <span class="num output-value">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
                <!-- ODA Funding Rate % — full composed rate (CBE + margin) -->
                <tr class="sub">
                  <td>ODA Lending Rate (% pa)</td>
                  <td v-for="(res, ri) in results" :key="ri" class="tc">
                    <div class="output-stack">
                      <span class="num">{{ ((gaCbeRates[ri] ?? 0) + (funding.oda_rate[ri] ?? 0)).toFixed(2) }}%</span>
                      <span class="mute small">{{ (gaCbeRates[ri] ?? 0).toFixed(2) }}+{{ (funding.oda_rate[ri] ?? 0).toFixed(2) }}</span>
                    </div>
                  </td>
                  <td class="tc">—</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="busy" @click="saveRows">
            {{ saving ? 'Saving…' : 'Save' }}
          </button>
          <button type="button" class="btn" :disabled="busy || rows.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? 'Calculating…' : 'Calculate' }}
          </button>
          <button
            v-if="results.length > 0"
            type="button"
            class="btn btn-line"
            :disabled="reportLoading"
            @click="openLoanReport"
          >
            <ZvIcon name="report" :size="15" /> {{ reportLoading ? 'Loading…' : 'Loan Report' }}
          </button>
          <button
            v-if="nextStream"
            type="button"
            class="btn"
            :disabled="busy"
            @click="saveAndNext"
          >
            Save &amp; Next
            <span class="small">{{ nextStream.label }}</span>
          </button>
        </div>

    </div><!-- /body -->

    <ZvModal :open="removeIndex !== null" title="Remove product" @close="removeIndex = null">
      <p class="mute">Remove this product row and its monthly amounts?</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="removeIndex = null">Cancel</button>
        <button type="button" class="btn" @click="confirmRemoveRow">Remove</button>
      </template>
    </ZvModal>

    <!-- ══ LOAN REPORT DRAWER ════════════════════════════════════════════════ -->
    <ZvDrawer
      :open="reportOpen"
      title="All Disbursements — Client, Bank MTL & ODA Schedules"
      :subtitle="`${reportLoans.length} loan(s) · Click a row to expand its schedule`"
      eyebrow="Consumer Finance Loan Report"
      wide
      @close="reportOpen = false"
    >
      <template #actions>
        <a
          :href="`/companies/${company.id}/financial-studies/${study.id}/sales/consumer-finance/report/export`"
          target="_blank"
          class="btn btn-line sm"
        >
          <ZvIcon name="download" :size="15" /> Export to Excel
        </a>
      </template>

      <p class="note">
        Indicative only. The ODA cost in the financial statements comes from the ODA Statement (Net CBE + ODA margin).
      </p>

      <div class="legend report-legend">
        <span><i class="sw report-client"></i>Client Loan (Company → Borrower)</span>
        <span><i class="sw report-bank"></i>Bank MTL (Bank → Company)</span>
        <span><i class="sw report-oda"></i>ODA Facility</span>
      </div>

      <div class="tw report-table-wrap">
        <table class="report-table">
          <thead>
            <tr>
              <th class="toggle-col"></th>
              <th>Product</th>
              <th class="tc">Disb.</th>
              <th class="tc">Tenor</th>
              <th class="tc">Flat %</th>
              <th class="tc">Dec %</th>
              <th class="num client-col">Client Principal</th>
              <th class="num client-col">Client Interest</th>
              <th class="tc bank-col">Bank %</th>
              <th class="num bank-col">Bank Principal</th>
              <th class="num bank-col">Bank Interest</th>
              <th class="tc oda-col">ODA %</th>
              <th class="num oda-col">ODA Principal</th>
              <th class="num oda-col">ODA Interest</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(loan, li) in reportLoans" :key="li">
              <!-- Summary row -->
              <tr
                class="report-summary"
                :class="{ expanded: expandedReportRows.has(li) }"
                @click="toggleReportRow(li)"
              >
                <td class="tc dim">
                  <span class="report-caret" :class="{ open: expandedReportRows.has(li) }">›</span>
                </td>
                <td class="name-cell"><strong>{{ loan.product_name }}</strong></td>
                <td class="tc">{{ loan.disb_month_label }}</td>
                <td class="tc mute">{{ loan.tenor_months }}m</td>
                <td class="tc num">{{ loan.flat_rate_pct }}%</td>
                <td class="tc num">{{ loan.dec_rate_pct }}%</td>
                <td class="num client-col">{{ fmtNum(loan.client_principal) }}</td>
                <td class="num client-col">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                <td class="tc num bank-col">{{ loan.bank_pct }}%</td>
                <td class="num bank-col">{{ fmtNum(loan.bank_principal) }}</td>
                <td class="num bank-col">{{ fmtNum(loan.bank_summary?.total_interest) }}</td>
                <td class="tc num oda-col">{{ loan.oda_pct }}%</td>
                <td class="num oda-col">{{ fmtNum(loan.oda_principal) }}</td>
                <td class="num oda-col">{{ fmtNum(loan.oda_summary?.total_interest) }}</td>
              </tr>

              <!-- Expanded schedule rows -->
              <tr v-if="expandedReportRows.has(li)" class="schedule-detail">
                <td colspan="14" class="schedule-shell">
                  <div class="schedule-scroll">
                    <table class="schedule-table">
                      <thead>
                        <tr>
                          <th>Period</th>
                          <th>Date</th>
                          <th>Type</th>
                          <th class="num client-col">Client Opening</th>
                          <th class="num client-col">Client Interest</th>
                          <th class="num client-col">Client Principal</th>
                          <th class="num client-col">Client Installment</th>
                          <th class="num client-col">Client End Bal</th>
                          <th class="num bank-col">Bank Interest</th>
                          <th class="num bank-col">Bank Installment</th>
                          <th class="num bank-col">Bank End Bal</th>
                          <th class="num oda-col">ODA Interest</th>
                          <th class="num oda-col">ODA Installment</th>
                          <th class="num oda-col">ODA End Bal</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(sp, si) in loan.client_schedule" :key="si" :class="scheduleRowClass(sp, si)">
                          <td class="num">{{ sp.period }}</td>
                          <td>{{ sp.date }}</td>
                          <td :class="sp.row_type === 'disbursement' ? 'disb-type' : 'mute'">{{ sp.row_type }}</td>
                          <td class="num loan-sched-cell client">{{ fmtNum(sp.opening_balance) }}</td>
                          <td class="num loan-sched-cell client">{{ fmtNum(sp.interest ?? sp.interest_payment) }}</td>
                          <td class="num loan-sched-cell client">{{ fmtNum(sp.principal) }}</td>
                          <td class="num loan-sched-cell client">{{ fmtNum(sp.installment) }}</td>
                          <td class="num loan-sched-cell" :class="balanceClass(sp.closing_balance)">{{ fmtNum(sp.closing_balance) }}</td>
                          <td class="num loan-sched-cell bank">{{ fmtNum(loan.bank_schedule?.[si]?.interest ?? loan.bank_schedule?.[si]?.interest_payment) }}</td>
                          <td class="num loan-sched-cell bank">{{ fmtNum(loan.bank_schedule?.[si]?.installment) }}</td>
                          <td class="num loan-sched-cell bank">{{ fmtNum(loan.bank_schedule?.[si]?.closing_balance) }}</td>
                          <td class="num loan-sched-cell oda">{{ fmtNum(loan.oda_schedule?.[si]?.interest ?? loan.oda_schedule?.[si]?.interest_payment) }}</td>
                          <td class="num loan-sched-cell oda">{{ fmtNum(loan.oda_schedule?.[si]?.installment) }}</td>
                          <td class="num loan-sched-cell" :class="balanceClass(loan.oda_schedule?.[si]?.closing_balance)">{{ fmtNum(loan.oda_schedule?.[si]?.closing_balance) }}</td>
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

    <!-- ══ WRITE-UP DRAWER ══════════════════════════════════════════════════ -->
    <ZvDrawer
      :open="writeupOpen"
      title="Consumer Finance Sales Projection"
      eyebrow="Write-up"
      @close="writeupOpen = false"
    >
      <h4>Product Summary</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>Product</th>
              <th class="tc">Flat Rate</th>
              <th class="tc">Dec. Rate</th>
              <th class="tc">Tenor</th>
              <th class="num">Total Portfolio</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, ri) in rows" :key="ri">
              <td>{{ row.product_name }}</td>
              <td class="tc">{{ row.flat_rate_monthly[0] ?? 30 }}%</td>
              <td class="tc">{{ decreasingRate(row) }}%</td>
              <td class="tc">{{ row.tenor_months }}m</td>
              <td class="num output-value">{{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="results.length > 0" class="mb3">
        <h4>Key Totals</h4>
        <div class="tiles writeup-tiles">
          <div v-for="m in resultMetrics" :key="m.key" class="tile">
            <span>{{ m.label }}</span>
            <b class="num">{{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[m.key]) || 0), 0)) }}</b>
          </div>
        </div>
      </div>

      <h4>Narrative Notes</h4>
      <textarea
        v-model="writeupText"
        rows="8"
        placeholder="Add commentary about product assumptions, target segments, and expected performance…"
        class="pin writeup-notes"
      ></textarea>

      <template #footer>
        <button type="button" class="btn" @click="writeupOpen = false">Done</button>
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

// ── Flash (layout-level toast) ─────────────────────────────────────────────────
const { showToast } = useZvToast()
function showFlash(message, type = 'success') {
  showToast({ message, type })
}

// ── Status badge ───────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.consumer_finance
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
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
// A product row is removed only after the confirm box says so
const removeIndex = ref(null)
function askRemoveRow(i) { removeIndex.value = i }
function confirmRemoveRow() {
  if (removeIndex.value === null) return
  rows.value.splice(removeIndex.value, 1)
  removeIndex.value = null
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

// the tooltip sits on <body> (the table frame would clip it), just above the ℹ that was hovered
function showDecRateCF(row, ri, yr, mni, event) {
  const flat  = row.flat_rate_monthly[flatIdx(yr, mni)] ?? 30
  const amort = Math.max(1, row.tenor_months || 24)   // no grace period (phase 4)
  const dec   = flatToDecreasingJS(flat, amort)
  const rect  = event.currentTarget.getBoundingClientRect()
  decRateTooltip.value = { ri, yr, mni, dec: dec.toFixed(2), top: rect.top - 8, left: rect.left + (rect.width / 2) }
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

// The Loan Report is a plain fetch, so leaving the page does not cancel it: its late answer must not
// show a message (in the one layout toast) on the page the user went to.
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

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
    if (pageLeft) return   // the user left this page before the answer came
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash('No disbursements found. Enter monthly amounts, Save, then Calculate first.', 'error')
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

// a schedule row: the disbursement stands out, the others alternate
function scheduleRowClass(sp, si) {
  if (sp.row_type === 'disbursement') return 'loan-sched-row is-disbursement'
  return si % 2 === 0 ? 'loan-sched-row' : 'loan-sched-row alternate'
}
// a closing balance: paid off (green) or still owed (amber)
function balanceClass(v) {
  return (v ?? 0) <= 0.01 ? 'paid' : 'owed'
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
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/consumer-finance`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => {
        leaving = true
        router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
      },
      onError: () => {
        savingAndNext.value = false
        showFlash('Save failed — please try again.', 'error')
      },
      onFinish: () => { if (!leaving) savingAndNext.value = false },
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
.cf-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.cf-page > .card,
.cf-page > .note {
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

.index-col,
.toggle-col {
  width: 42px;
  min-width: 42px;
}

.product-col {
  min-width: 170px;
  max-width: 220px;
  white-space: normal;
}

.funding-col {
  min-width: 110px;
}

.month-col,
.rate-col {
  min-width: 110px;
}

.amount-col {
  min-width: 156px;
}

.item-col {
  min-width: 230px;
}

.result-col {
  min-width: 84px;
}

.total-col {
  min-width: 110px;
}

.action-col {
  min-width: 120px;
}

.cf-grid,
.projection-table,
.grid-table,
.results-table {
  min-width: 100%;
}

.product-config > td {
  vertical-align: middle;
}

.product-config > td:nth-child(-n+4) {
  border-inline-end: 1px solid var(--line);
}

.product-name,
.funding-stack,
.action-stack {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.product-name {
  align-items: flex-start;
  white-space: normal;
}

.funding-stack {
  align-items: center;
}

.action-stack {
  align-items: flex-end;
}

.group-label {
  padding: 8px 12px;
  font-size: 12.5px;
  font-weight: 700;
}

/* the two label rows of a product: they keep their tint on hover and on even rows */
.group-label.config-label {
  background: var(--amber-soft);
  color: var(--amber-ink);
}

.group-label.rate-label {
  background: var(--blue-soft);
  color: var(--blue-ink);
}

.rate-label-row td,
.rate-values td {
  border-top: 1px solid var(--line);
}

/* a product's cells span several rows, so in these rows the first cell is a month, not the pinned name column */
.month-cell:first-child {
  position: static;
  box-shadow: none;
  font-weight: 400;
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

.month-input-stack .cin {
  justify-content: center;
}

input.inp.compact-number {
  width: 68px;
}

/* the monthly amount cells (HEAD had 88px, 130px while typing; .inp has no width of its own) */
input.amt-input.inp {
  width: 140px;
  text-align: end;
  -moz-appearance: textfield;
}

.amt-input::-webkit-outer-spin-button,
.amt-input::-webkit-inner-spin-button {
  margin: 0;
  -webkit-appearance: none;
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.compact-number) {
  flex: none;
  width: 68px;
}

.cin {
  justify-content: center;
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
  cursor: help;
}

.rate-tip {
  transform: translate(-50%, -100%);
  white-space: nowrap;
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

.output-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
}

.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

.rate-note {
  white-space: normal;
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

.report-oda {
  --sw: var(--k2);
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

/* amber text: the amber ink token (a mix of the light --k2 with ink stayed under 4.5:1 on the amber cells) */
.oda-col {
  background: color-mix(in srgb, var(--k2) 12%, var(--row-bg, var(--card)));
  color: var(--amber-ink);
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

.loan-sched-cell.client {
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.loan-sched-cell.bank {
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.loan-sched-cell.oda {
  color: var(--amber-ink);
}

.disb-type,
.loan-sched-cell.paid {
  color: var(--green-ink);
  font-weight: 700;
}

.loan-sched-cell.owed {
  color: var(--amber-ink);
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

@media (max-width: 700px) {
  .writeup-tiles {
    grid-template-columns: 1fr;
  }
}
</style>
