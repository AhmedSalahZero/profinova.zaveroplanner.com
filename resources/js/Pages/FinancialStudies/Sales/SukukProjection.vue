<template>
  <Head :title="tx('Sukuk Projection — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="sukuk" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('📜 Sukuk') }}</p>
          <span :class="statusBadgeClass('sukuk')">{{ tx('Purchase: {statusLabel}', { statusLabel: statusLabel('sukuk') }) }}</span>
          <span :class="statusBadgeClass('sukuk_issuance')">{{ tx('Issuance: {statusLabel}', { statusLabel: statusLabel('sukuk_issuance') }) }}</span>
        </div>
        <h2>{{ tx('Sukuk Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <!-- ── TAB BAR ────────────────────────────────────────────────────── -->
    <div class="subtabs" role="tablist">
      <button type="button" role="tab" :aria-selected="activeTab === 'purchase'" :class="{ on: activeTab === 'purchase' }"
        @click="activeTab = 'purchase'">{{ tx('📥 Purchased Sukuk') }}</button>
      <button type="button" role="tab" :aria-selected="activeTab === 'issuance'" :class="{ on: activeTab === 'issuance' }"
        @click="activeTab = 'issuance'">{{ tx('📤 Issued Sukuk') }}</button>
    </div>

    <div class="sukuk-page">

        <!-- ══════════════════════════════════════════════════════════════════
             TAB 1 — PURCHASED SUKUK
        ═══════════════════════════════════════════════════════════════════ -->
        <template v-if="activeTab === 'purchase'">

          <!-- SECTION 1 — Portfolio Configuration -->
          <section class="card">
            <h3>{{ tx('Sukuk Portfolio Configuration') }}</h3>
            <p class="mute small">{{ tx('Each row = one Sukuk tranche. Click') }} <strong>{{ tx('Portfolio ▾') }}</strong> {{ tx('to enter monthly investment amounts.') }}</p>

            <div class="tw nomax mt3">
              <table class="config-table">
                <thead>
                  <tr>
                    <th class="index-col">#</th>
                    <th class="name-col">{{ tx('Issuer / Tranche') }}<br>{{ tx('Name') }}</th>
                    <th>{{ tx('Sukuk') }}<br>{{ tx('Structure') }}</th>
                    <th class="tc">{{ tx('Distribution') }}<br>{{ tx('Rate (% pa)') }}</th>
                    <th class="tc">{{ tx('Tenor') }}<br>{{ tx('(Months)') }}</th>
                    <th class="tc">{{ tx('Distribution') }}<br>{{ tx('Frequency') }}</th>
                    <th class="tc">{{ tx('Purchase') }}<br>{{ tx('Price (%par)') }}</th>
                    <th class="tc">{{ tx('Issuer') }}<br>{{ tx('Rating') }}</th>
                    <th class="tc">{{ tx('Currency') }}</th>
                    <th class="right">{{ tx('Actions') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="row._id">
                    <td class="tc"><span class="chip row-chip">{{ ri + 1 }}</span></td>
                    <td>
                      <input type="text" v-model="row.issuer_name" class="inp name-input" :placeholder="tx('e.g. Government Sukuk T1')" />
                    </td>
                    <td>
                      <select v-model="row.sukuk_structure" class="sel">
                        <option value="ijara">{{ tx('Ijara (Lease-back)') }}</option>
                        <option value="murabaha">{{ tx('Murabaha (Cost+Markup)') }}</option>
                        <option value="musharaka">{{ tx('Musharaka (Profit-Share)') }}</option>
                        <option value="mudaraba">{{ tx('Mudaraba (Silent Partner)') }}</option>
                        <option value="wakala">{{ tx('Wakala (Agency)') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <CopyInput v-model="row.distribution_rate" input-class="compact-number" :min="0" :max="50" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <td class="tc">
                      <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                        class="inp compact-number" @focus="$event.target.select()" />
                    </td>
                    <td class="tc">
                      <select v-model="row.distribution_frequency" class="sel">
                        <option value="monthly">{{ tx('Monthly') }}</option>
                        <option value="quarterly">{{ tx('Quarterly') }}</option>
                        <option value="semi_annual">{{ tx('Semi-Annual') }}</option>
                        <option value="annual">{{ tx('Annual') }}</option>
                        <option value="at_maturity">{{ tx('At Maturity') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <CopyInput v-model="row.purchase_price_pct" input-class="compact-number" :min="50" :max="150" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <td class="tc">
                      <select v-model="row.issuer_rating" class="sel">
                        <option value="aaa">{{ tx('AAA') }}</option>
                        <option value="aa">{{ tx('AA') }}</option>
                        <option value="a">{{ tx('A') }}</option>
                        <option value="bbb">{{ tx('BBB') }}</option>
                        <option value="sovereign">{{ tx('Sovereign') }}</option>
                        <option value="unrated">{{ tx('Unrated') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <select v-model="row.currency" class="sel">
                        <option value="EGP">{{ tx('EGP') }}</option>
                        <option value="USD">{{ tx('USD') }}</option>
                        <option value="EUR">{{ tx('EUR') }}</option>
                        <option value="SAR">{{ tx('SAR') }}</option>
                      </select>
                    </td>
                    <td class="right">
                      <div class="row action-cell">
                        <button type="button" class="btn btn-line sm" @click="scrollToPortfolio">{{ tx('Portfolio ▾') }}</button>
                        <button type="button" class="xbtn" :title="tx('Remove tranche')" @click="askRemove('purchase', ri)">✕</button>
                      </div>
                    </td>
                  </tr>
                  <tr v-if="rows.length === 0">
                    <td colspan="10" class="empty-state">
                      {{ tx('No tranches added yet. Click') }} <strong>{{ tx('Add Tranche') }}</strong> {{ tx('to begin.') }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <button type="button" class="btn btn-line sm mt3" @click="addRow">{{ tx('+ Add Tranche') }}</button>
          </section>

          <!-- SECTION 2 — Monthly Investment Amounts -->
          <section id="sukuk-monthly-projection" class="card">
            <h3>{{ tx('Sukuk Monthly Investment Amounts (Face Value EGP)') }}</h3>
            <p class="mute small">{{ tx('New face value purchased each month per tranche.') }}</p>

            <div class="tw nomax mt3">
              <table class="grid-table">
                <thead>
                  <tr>
                    <th class="product-col">{{ tx('Sukuk Tranche') }}</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`" class="tc amount-col">
                        {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                      </th>
                      <th class="tc yt total-col">{{ yr }}<br><span>{{ tx('Total') }}</span></th>
                    </template>
                    <th class="tc gt total-col">{{ tx('Grand') }}<br><span>{{ tx('Total') }}</span></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="row._id">
                    <td class="product-col">
                      <div class="row product-label">
                        <span class="chip row-chip">{{ ri + 1 }}</span>
                        <div class="small">
                          <p><strong>{{ row.issuer_name || tx('Unnamed Tranche') }}</strong></p>
                          <p class="mute">{{ sukukStructureLabel(row.sukuk_structure) }}</p>
                          <p class="dim">{{ tx('{distribution_rate}% pa · {tenor_months}M', { distribution_rate: row.distribution_rate, tenor_months: row.tenor_months }) }}</p>
                        </div>
                      </div>
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`" class="tc month-cell">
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
                            :title="tx('Repeat this value for the rest of the year')" :aria-label="tx('Repeat this value for the rest of the year')"
                            @click="repeatInYear(ri, yr, mni)">⋯</button>
                        </div>
                      </td>
                      <td class="tc num yt">{{ fmtNum(yearTotal(ri, yr)) }}</td>
                    </template>
                    <td class="tc num gt">{{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <!-- SECTION 3 — Custody Fee & ECL Rate -->
          <section class="card">
            <h3>{{ tx('Custody Fee & ECL Rate') }}</h3>
            <p class="mute small">{{ tx('Annual % applied to the outstanding Sukuk portfolio. Use') }} <strong>⋯</strong> {{ tx('to repeat to the end of the study.') }}</p>
            <button type="button" class="btn btn-line sm mt2" @click="sections.ecl = !sections.ecl">
              {{ sections.ecl ? tx('Hide') : tx('Show') }}
            </button>

            <div v-show="sections.ecl" class="tw nomax mt3">
              <table class="grid-table">
                <thead>
                  <tr>
                    <th class="item-col">{{ tx('Item') }}</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`re-${yr}-${mn}`" class="tc rate-col">
                        {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                      </th>
                    </template>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="name-cell">
                      <span class="ink-amber">{{ tx('Custody / Management Fee (% pa)') }}</span>
                      <span class="neg small cost-mark">{{ tx('↓ cost') }}</span>
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`cust-${yr}-${mn}`" class="tc">
                        <CopyInput v-model="globalRates.custody_fee[flatIdx(yr, mni)]" input-class="compact-number"
                          :min="0" :max="5" step="0.01" suffix="%" @copy="fillGlobalFrom('custody_fee', flatIdx(yr, mni))" />
                      </td>
                    </template>
                  </tr>
                  <tr>
                    <td class="name-cell">
                      {{ tx('ECL Rate — IFRS 9 Provision (% pa)') }}
                      <span class="neg small cost-mark">{{ tx('↓ cost') }}</span>
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ecl-${yr}-${mn}`" class="tc">
                        <CopyInput v-model="globalRates.ecl_rate[flatIdx(yr, mni)]" input-class="compact-number"
                          :min="0" :max="20" step="0.01" suffix="%" @copy="fillGlobalFrom('ecl_rate', flatIdx(yr, mni))" />
                      </td>
                    </template>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <!-- SECTION 4 — Portfolio Funding Structure -->
          <section class="card">
            <h3>{{ tx('Sukuk Portfolio Funding Structure') }}</h3>
            <p class="mute small">{{ tx('How the company funds its Sukuk purchases. Equity + Bank + ODA must total 100%.') }}</p>
            <button type="button" class="btn btn-line sm mt2" @click="sections.funding = !sections.funding">
              {{ sections.funding ? tx('Hide') : tx('Show') }}
            </button>

            <div v-show="sections.funding" class="tw nomax mt3">
              <table class="grid-table">
                <thead>
                  <tr>
                    <th class="item-col">{{ tx('Funding Item') }}</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`rf-${yr}-${mn}`" class="tc rate-col">
                        {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                      </th>
                    </template>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="f in FUNDING_ROWS" :key="f.key">
                    <td :class="f.tone">{{ tx(f.label) }}</td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`${f.key}-${yr}-${mn}`" class="tc">
                        <!-- a change to a share checks that the three shares of the month still make 100 % -->
                        <CopyInput
                          v-model="funding[f.key][flatIdx(yr, mni)]"
                          :data-test="f.test"
                          input-class="compact-number"
                          :min="0" :max="f.max" :step="f.step" suffix="%"
                          @change="f.share && syncFunding(f.key, flatIdx(yr, mni))"
                          @copy="fillFundingFrom(f.key, flatIdx(yr, mni))"
                        />
                      </td>
                    </template>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <!-- SECTION 5 — Purchase Results -->
          <section v-if="results.length > 0" class="card">
            <h3>{{ tx('Sukuk Purchase Projection By Month') }}</h3>
            <p class="mute small">{{ tx('Calculated results — Income Statement, Balance Sheet, and Cash Flow items.') }}</p>
            <button type="button" class="btn btn-line sm mt2" @click="sections.results = !sections.results">
              {{ sections.results ? tx('Hide') : tx('Show') }}
            </button>

            <div v-show="sections.results" class="tw nomax mt3">
              <table class="results-table">
                <thead>
                  <tr>
                    <th class="item-col">{{ tx('Item') }}</th>
                    <th v-for="r in results" :key="r.month" class="tc result-col">{{ r.month?.slice(0,7) }}</th>
                    <th class="tc total-col">{{ tx('Total') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="metric in resultMetrics" :key="metric.key" :class="metric.row">
                    <td class="name-cell" :class="metric.tone">
                      {{ tx(metric.label) }}
                      <span v-if="metric.note" class="small metric-note">{{ tx(metric.note) }}</span>
                    </td>
                    <td v-for="r in results" :key="r.month" class="tc num" :class="metric.tone">
                      {{ metric.format === 'count' ? (r[metric.key] ?? '—') : fmtNum(r[metric.key]) }}
                    </td>
                    <td class="tc num total-cell" :class="metric.tone">
                      {{ metric.format === 'count'
                          ? Math.round(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0) / results.length)
                          : fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
          <div v-else-if="rows.length > 0" class="empty">
            <p class="mute">{{ tx('Save your rows first, then click') }} <strong>{{ tx('Calculate') }}</strong> {{ tx('to see the Sukuk Purchase Projection.') }}</p>
          </div>

        </template><!-- end purchase tab -->

        <!-- ══════════════════════════════════════════════════════════════════
             TAB 2 — ISSUED SUKUK
        ═══════════════════════════════════════════════════════════════════ -->
        <template v-else>

          <!-- INFO BANNER -->
          <div class="note info issuance-note">
            <strong>{{ tx('📤 Issued Sukuk') }}</strong> {{ tx('— Model tranches the company raises from investors. Distribution payments are a') }} <strong>{{ tx('cost') }}</strong> {{ tx('(P&L), outstanding balance is a') }}
            <strong>{{ tx('liability') }}</strong> {{ tx('(B/S), and proceeds from issuance are a') }}
            <strong>{{ tx('financing inflow') }}</strong> {{ tx('(CF).') }}
          </div>

          <!-- SECTION 1 — Issuance Configuration -->
          <section class="card">
            <h3>{{ tx('Issued Sukuk Tranche Configuration') }}</h3>
            <p class="mute small">{{ tx('Each row = one Sukuk tranche the company issues to investors.') }}</p>

            <div class="tw nomax mt3">
              <table class="config-table issuance-config">
                <thead>
                  <tr>
                    <th class="index-col">#</th>
                    <th class="name-col">{{ tx('Tranche Name') }}</th>
                    <th>{{ tx('Structure') }}</th>
                    <th class="tc">{{ tx('Rate Type') }}</th>
                    <th class="tc">{{ tx('Fixed Rate') }}<br>{{ tx('(% pa)') }}</th>
                    <th class="tc">{{ tx('CBE Margin') }}<br>{{ tx('(% pa)') }}</th>
                    <th class="tc">{{ tx('Repayment') }}</th>
                    <th class="tc">{{ tx('Tenor') }}<br>{{ tx('(Months)') }}</th>
                    <th class="tc">{{ tx('Dist.') }}<br>{{ tx('Frequency') }}</th>
                    <th class="tc">{{ tx('Issue Price') }}<br>{{ tx('(%par)') }}</th>
                    <th class="tc">{{ tx('Issuance Cost') }}<br>{{ tx('(EGP)') }}</th>
                    <th class="tc">{{ tx('Use of') }}<br>{{ tx('Proceeds') }}</th>
                    <th class="tc">{{ tx('Currency') }}</th>
                    <th class="right">{{ tx('Actions') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in issuanceRows" :key="row._id">
                    <td class="tc"><span class="chip row-chip">{{ ri + 1 }}</span></td>
                    <td>
                      <input type="text" v-model="row.tranche_name" class="inp name-input" :placeholder="tx('e.g. Series A 2026')" />
                    </td>
                    <td>
                      <select v-model="row.sukuk_structure" class="sel">
                        <option value="ijara">{{ tx('Ijara') }}</option>
                        <option value="murabaha">{{ tx('Murabaha') }}</option>
                        <option value="musharaka">{{ tx('Musharaka') }}</option>
                        <option value="wakala">{{ tx('Wakala') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <select v-model="row.rate_type" class="sel">
                        <option value="fixed">{{ tx('Fixed') }}</option>
                        <option value="variable">{{ tx('Variable (CBE)') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <CopyInput v-model="row.distribution_rate" input-class="compact-number" :min="0" :max="50" step="0.01" suffix="%"
                        :copy="false" :disabled="row.rate_type === 'variable'" />
                    </td>
                    <td class="tc">
                      <CopyInput v-model="row.margin_over_cbe" input-class="compact-number" :min="0" :max="20" step="0.01" suffix="%"
                        :copy="false" :disabled="row.rate_type === 'fixed'" />
                    </td>
                    <td class="tc">
                      <select v-model="row.repayment_type" class="sel">
                        <option value="bullet">{{ tx('Bullet') }}</option>
                        <option value="amortising">{{ tx('Amortising') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                        class="inp compact-number" @focus="$event.target.select()" />
                    </td>
                    <td class="tc">
                      <select v-model="row.distribution_frequency" class="sel">
                        <option value="monthly">{{ tx('Monthly') }}</option>
                        <option value="quarterly">{{ tx('Quarterly') }}</option>
                        <option value="semi_annual">{{ tx('Semi-Annual') }}</option>
                        <option value="annual">{{ tx('Annual') }}</option>
                        <option value="at_maturity">{{ tx('At Maturity') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <CopyInput v-model="row.issue_price_pct" input-class="compact-number" :min="50" :max="150" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <td class="tc">
                      <input type="text"
                        :value="fmtNum(row.issuance_cost)"
                        @focus="e => { e.target.value = row.issuance_cost || ''; e.target.select() }"
                        @blur="e => { row.issuance_cost = parseFloat(String(e.target.value).replace(/,/g,'')) || 0; e.target.value = fmtNum(row.issuance_cost) }"
                        class="inp cost-input" placeholder="0" />
                    </td>
                    <td class="tc">
                      <select v-model="row.funding_use" class="sel">
                        <option value="lending_portfolio">{{ tx('Lending Portfolio') }}</option>
                        <option value="general_cash">{{ tx('General Cash') }}</option>
                      </select>
                    </td>
                    <td class="tc">
                      <select v-model="row.currency" class="sel">
                        <option value="EGP">{{ tx('EGP') }}</option>
                        <option value="USD">{{ tx('USD') }}</option>
                        <option value="EUR">{{ tx('EUR') }}</option>
                        <option value="SAR">{{ tx('SAR') }}</option>
                      </select>
                    </td>
                    <td class="right">
                      <div class="row action-cell">
                        <button type="button" class="btn btn-line sm" @click="openIssuanceReport(row)">{{ tx('Schedule ▾') }}</button>
                        <button type="button" class="xbtn" :title="tx('Remove tranche')" @click="askRemove('issuance', ri)">✕</button>
                      </div>
                    </td>
                  </tr>
                  <tr v-if="issuanceRows.length === 0">
                    <td colspan="14" class="empty-state">
                      {{ tx('No tranches added yet. Click') }} <strong>{{ tx('Add Tranche') }}</strong> {{ tx('to begin.') }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <button type="button" class="btn btn-line sm mt3" @click="addIssuanceRow">{{ tx('+ Add Tranche') }}</button>
          </section>

          <!-- SECTION 2 — Monthly Issuance Amounts -->
          <section id="sukuk-issuance-monthly" class="card">
            <h3>{{ tx('Monthly Issuance Amounts (Face Value EGP)') }}</h3>
            <p class="mute small">
              {{ tx('Face value raised from investors each month per tranche. Use') }} <strong>⋯</strong> {{ tx('to repeat across the rest of the year.') }}
            </p>

            <div class="tw nomax mt3">
              <table class="grid-table">
                <thead>
                  <tr>
                    <th class="product-col">{{ tx('Issued Tranche') }}</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`ih-${yr}-${mn}`" class="tc amount-col">
                        {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                      </th>
                      <th class="tc yt total-col">{{ yr }}<br><span>{{ tx('Total') }}</span></th>
                    </template>
                    <th class="tc gt total-col">{{ tx('Grand') }}<br><span>{{ tx('Total') }}</span></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in issuanceRows" :key="row._id">
                    <td class="product-col">
                      <div class="row product-label">
                        <span class="chip row-chip">{{ ri + 1 }}</span>
                        <div class="small">
                          <p><strong>{{ row.tranche_name || tx('Unnamed Tranche') }}</strong></p>
                          <p class="mute">{{ sukukStructureLabel(row.sukuk_structure) }} ·
                            {{ row.rate_type === 'fixed' ? tx('{distribution_rate}% pa', { distribution_rate: row.distribution_rate }) : tx('CBE+{margin_over_cbe}%', { margin_over_cbe: row.margin_over_cbe }) }}
                          </p>
                          <p class="dim">{{ tx('{repayment_type} · {tenor_months}M', { repayment_type: row.repayment_type, tenor_months: row.tenor_months }) }}</p>
                        </div>
                      </div>
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ic-${ri}-${yr}-${mn}`" class="tc month-cell">
                        <div class="month-input-stack">
                          <!-- nothing is issued before the operation start (round 3, as the purchase tab) -->
                          <input type="text"
                            :value="getIssuanceAmtDisplay(ri, yr, mni)"
                            :disabled="beforeOperation(yr, mni)"
                            :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined"
                            @focus="onIssuanceAmtFocus($event, ri, yr, mni)"
                            @blur="onIssuanceAmtBlur($event, ri, yr, mni)"
                            @keydown.enter="$event.target.blur()"
                            class="amt-input issuance-amt inp" placeholder="0" />
                          <button v-if="!beforeOperation(yr, mni)" type="button" class="cin-dots"
                            :title="tx('Repeat this value for the rest of the year')" :aria-label="tx('Repeat this value for the rest of the year')"
                            @click="repeatIssuanceInYear(ri, yr, mni)">⋯</button>
                        </div>
                      </td>
                      <td class="tc num yt">{{ fmtNum(issuanceYearTotal(ri, yr)) }}</td>
                    </template>
                    <td class="tc num gt">{{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <!-- SECTION 3 — Issuance Results -->
          <section v-if="issuanceResults.length > 0" class="card">
            <h3>{{ tx('Sukuk Issuance Projection By Month') }}</h3>
            <p class="mute small">{{ tx('Calculated results — P&L cost, B/S liability, and CF financing items.') }}</p>
            <button type="button" class="btn btn-line sm mt2" @click="sections.issuanceResults = !sections.issuanceResults">
              {{ sections.issuanceResults ? tx('Hide') : tx('Show') }}
            </button>

            <div v-show="sections.issuanceResults" class="mt3">
              <div class="tw nomax">
                <table class="results-table">
                  <thead>
                    <tr>
                      <th class="item-col">{{ tx('Item') }}</th>
                      <th v-for="r in issuanceResults" :key="r.month" class="tc result-col">{{ r.month?.slice(0,7) }}</th>
                      <th class="tc total-col">{{ tx('Total') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="metric in issuanceResultMetrics" :key="metric.key ?? metric.label" :class="metric.section ? 'section-row' : metric.row">
                      <td class="name-cell" :class="metric.section ? '' : metric.tone">
                        <span v-if="metric.section" class="eyebrow">— {{ tx(metric.label) }}</span>
                        <template v-else>
                          {{ tx(metric.label) }}
                          <span v-if="metric.note" class="small metric-note">{{ tx(metric.note) }}</span>
                        </template>
                      </td>
                      <template v-if="!metric.section">
                        <td v-for="r in issuanceResults" :key="r.month" class="tc num" :class="metric.tone">
                          {{ metric.format === 'count' ? (r[metric.key] ?? '—') : fmtNum(r[metric.key]) }}
                        </td>
                        <td class="tc num total-cell" :class="metric.tone">
                          {{ metric.format === 'count'
                              ? Math.round(issuanceResults.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0) / issuanceResults.length)
                              : fmtNum(issuanceResults.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                        </td>
                      </template>
                      <td v-else :colspan="issuanceResults.length + 1"></td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <!-- Accounting note -->
              <div class="note info issuance-note mt3">
                <strong>{{ tx('📋 Accounting Note:') }}</strong>
                <strong>{{ tx('P&L') }}</strong>{{ tx(': Distribution Cost + Premium/Discount Amortisation + Issuance Cost = Net Financing Cost (expense).') }}
                <strong>{{ tx('B/S') }}</strong>{{ tx(': Outstanding Liability = total face value raised minus principal repaid to date. Accrued Distribution = unpaid distribution (B/S liability).') }}
                <strong>{{ tx('CF (Financing)') }}</strong>{{ tx(': Proceeds Received (inflow ↑) · Distribution Paid (outflow ↓) · Principal Repaid (outflow ↓) · Issuance Cost Cash (outflow ↓).') }}
              </div>
            </div>
          </section>
          <div v-else-if="issuanceRows.length > 0" class="empty">
            <p class="mute">{{ tx('Save your rows first, then click') }} <strong>{{ tx('Calculate') }}</strong> {{ tx('to see the Sukuk Issuance Projection.') }}</p>
          </div>

        </template><!-- end issuance tab -->

        <div class="toolbar">
          <!-- the Save and Calculate of the tab that is shown -->
          <template v-if="activeTab === 'purchase'">
            <button type="button" class="btn btn-line" :disabled="busy" @click="saveRows">
              {{ saving ? tx('Saving…') : tx('Save') }}
            </button>
            <button type="button" class="btn" :disabled="busy || rows.length === 0" @click="calculate">
              <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
            </button>
          </template>
          <template v-else>
            <button type="button" class="btn btn-line" :disabled="busy" @click="saveIssuanceRows">
              {{ savingIssuance ? tx('Saving…') : tx('Save') }}
            </button>
            <button type="button" class="btn" :disabled="busy || issuanceRows.length === 0" @click="calculateIssuance">
              <ZvIcon name="calculator" :size="15" /> {{ calculatingIssuance ? tx('Calculating…') : tx('Calculate') }}
            </button>
          </template>
          <button v-if="nextStream" type="button" class="btn" :disabled="busy" @click="saveAndNext">
            {{ tx('Save & Next') }}
            <span class="small">{{ tx(nextStream.label) }}</span>
          </button>
        </div>

    </div><!-- /body -->

    <ZvModal :open="pendingRemove !== null" :title="tx('Remove tranche')" @close="pendingRemove = null">
      <p class="mute">{{ tx('Remove this tranche and its monthly amounts?') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="pendingRemove = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmRemove">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>

    <!-- ══ ISSUANCE SCHEDULE REPORT DRAWER ═════════════════════════════ -->
    <ZvDrawer
      :open="issuanceReportOpen"
      wide
      :title="reportTrancheName"
      :eyebrow="tx('Issuance Schedule Report')"
      @close="issuanceReportOpen = false"
    >
      <template #actions>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/sukuk/issuance-report/export`"
          target="_blank"
          class="btn btn-line sm">
          <ZvIcon name="download" :size="15" /> {{ tx('Export XLSX') }}
        </a>
      </template>

      <p v-if="reportLoading" class="empty-state">{{ tx('Loading schedule…') }}</p>
      <p v-else-if="reportRows.length === 0" class="empty-state">{{ tx('No schedule data. Calculate issuance first.') }}</p>
      <div v-else class="tw schedule-wrap">
        <table class="schedule-table">
          <thead>
            <tr>
              <th>{{ tx('Date') }}</th>
              <th>{{ tx('Type') }}</th>
              <th class="num">{{ tx('Opening Bal') }}</th>
              <th class="num">{{ tx('Proceeds') }}</th>
              <th class="num">{{ tx('Dist. Cost') }}</th>
              <th class="num">{{ tx('Principal') }}</th>
              <th class="num">{{ tx('Prem/Disc') }}</th>
              <th class="num">{{ tx('Closing Bal') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(r, ri) in reportRows" :key="ri" :class="'type-' + rowTypeOf(r.row_type)">
              <td class="type-date">{{ r.date?.slice(0,7) }}</td>
              <td><span class="badge type-badge">{{ r.row_type }}</span></td>
              <td class="num">{{ fmtNum(r.opening_balance) }}</td>
              <td class="num pos">{{ r.proceeds > 0 ? fmtNum(r.proceeds) : '—' }}</td>
              <td class="num neg">{{ r.distribution_cost > 0 ? fmtNum(r.distribution_cost) : '—' }}</td>
              <td class="num ink-amber">{{ r.principal_repaid > 0 ? fmtNum(r.principal_repaid) : '—' }}</td>
              <td class="num">{{ fmtNum(r.prem_disc_amort) }}</td>
              <td class="num"><strong>{{ fmtNum(r.closing_balance) }}</strong></td>
            </tr>
          </tbody>
        </table>
      </div>
    </ZvDrawer>

    <!-- ══ WRITE-UP DRAWER ══════════════════════════════════════════════ -->
    <ZvDrawer :open="writeupOpen" :title="tx('Sukuk Projection')" :eyebrow="tx('Write-up')" @close="writeupOpen = false">
      <h4>{{ tx('Narrative Notes') }}</h4>
      <textarea v-model="writeupText" rows="10"
        :placeholder="tx('Add commentary about the Sukuk portfolio strategy, issuance rationale, credit quality, Sharia compliance approach…')"
        class="pin writeup-notes"></textarea>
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

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:               Object,
  study:                 Object,
  revenueStreams:        Array,
  sectionStatuses:       Object,

  // Purchase tab
  savedRows:             { type: Array,  default: () => [] },
  savedResults:          { type: Array,  default: () => [] },
  gaMarginSukuk:         { type: Array,  default: () => [] },
  cbeCorridor:           { type: Array,  default: () => [] },
  cbeChanges:            { type: Array,  default: () => [] },

  // Issuance tab
  savedIssuanceRows:     { type: Array,  default: () => [] },
  savedIssuanceResults:  { type: Array,  default: () => [] },
  gaMarginSukukIssuance: { type: Array,  default: () => [] },
})

// ── Flash (layout-level toast) ────────────────────────────────────────────────
const { showToast } = useZvToast()
function showFlash(message, type = 'success') {
  showToast({ message, type })
}

// ── Active tab ─────────────────────────────────────────────────────────────────
const activeTab = ref('purchase') // 'purchase' | 'issuance'

// ── Status badges (per section key) ───────────────────────────────────────────
function statusBadgeClass(key) {
  const s = props.sectionStatuses?.[key]
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
}
function statusLabel(key) {
  const s = props.sectionStatuses?.[key]
  if (!s)                                        return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
}

// ── Constants ─────────────────────────────────────────────────────────────────
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']

function sukukStructureLabel(v) {
  return { ijara:'Ijara', murabaha:'Murabaha', musharaka:'Musharaka', mudaraba:'Mudaraba', wakala:'Wakala' }[v] ?? v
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

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ ecl: true, funding: true, results: true, issuanceResults: true })

// ── Global rates (purchase) ───────────────────────────────────────────────────
const globalRates = reactive({
  custody_fee: Array.from({ length: totalMonths.value }, () => 0.1),
  ecl_rate:    Array.from({ length: totalMonths.value }, () => 0.5),
})
function fillGlobalFrom(key, fromIdx) {
  const val = globalRates[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) globalRates[key][i] = val
}

// ── Funding structure (purchase) ──────────────────────────────────────────────
const defaultBankRate = computed(() =>
  props.gaMarginSukuk?.length ? parseFloat(props.gaMarginSukuk[0]) || 18 : 18
)
const funding = reactive({
  equity_pct: Array.from({ length: totalMonths.value }, () => 30),
  bank_pct:   Array.from({ length: totalMonths.value }, () => 60),
  oda_pct:    Array.from({ length: totalMonths.value }, () => 10),
  bank_rate:  Array.from({ length: totalMonths.value }, (_, i) =>
    parseFloat(props.gaMarginSukuk?.[i] ?? defaultBankRate.value) || 18
  ),
  oda_rate:   Array.from({ length: totalMonths.value }, () => 8),
})
function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) funding[key][i] = val
}
// the funding table rows: the three shares (a change checks they still make 100 %) and the two lending rates
const FUNDING_ROWS = [
  { key: 'equity_pct', label: tx('Equity (%)'),              share: true, max: 100, step: 1, test: 'sukuk-equity-pct' },
  { key: 'bank_pct',   label: tx('Bank Debt (%)'),           share: true, max: 100, step: 1 },
  { key: 'oda_pct',    label: tx('ODA / Dev Finance (%)'),   share: true, max: 100, step: 1, tone: 'ink-amber' },
  { key: 'bank_rate',  label: tx('Bank Lending Rate (% pa)'), max: 50, step: 0.01 },
  { key: 'oda_rate',   label: tx('ODA Lending Rate (% pa)'),  max: 30, step: 0.01, tone: 'ink-amber' },
]
function syncFunding(changedKey, idx) {
  const total = (funding.equity_pct[idx] || 0) + (funding.bank_pct[idx] || 0) + (funding.oda_pct[idx] || 0)
  if (Math.abs(total - 100) > 0.1) {
    showFlash(`Funding total at month ${idx + 1} = ${total.toFixed(1)}% — should equal 100%.`, 'error')
  }
}

function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}

// ── Purchase rows ─────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  return {
    _id: _uid++,
    issuer_name: '', sukuk_structure: 'ijara',
    distribution_rate: 12, tenor_months: 60,
    distribution_frequency: 'semi_annual',
    purchase_price_pct: 100, issuer_rating: 'sovereign', currency: 'EGP',
    monthly_amounts: Array.from({ length: totalMonths.value }, () => 0),
  }
}
function restoreRow(r) {
  // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js)
  const monthly = restoreSeries(r.monthly_amounts, totalMonths.value, 0, { extend: 'default' })

  if (r === props.savedRows?.[0]) {
    if (Array.isArray(r.funding_equity_pct)) funding.equity_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_equity_pct, totalMonths.value, 30))
    if (Array.isArray(r.funding_bank_pct))   funding.bank_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_bank_pct, totalMonths.value, 60))
    if (Array.isArray(r.funding_oda_pct))    funding.oda_pct.splice(0, totalMonths.value, ...restoreSeries(r.funding_oda_pct, totalMonths.value, 10))
    if (Array.isArray(r.funding_bank_rate))  funding.bank_rate.splice(0, totalMonths.value, ...restoreSeries(r.funding_bank_rate, totalMonths.value, 18))
    if (Array.isArray(r.funding_oda_rate))   funding.oda_rate.splice(0, totalMonths.value, ...restoreSeries(r.funding_oda_rate, totalMonths.value, 8))
    if (Array.isArray(r.ecl_rate_monthly))    globalRates.ecl_rate.splice(0, totalMonths.value, ...restoreSeries(r.ecl_rate_monthly, totalMonths.value, 0.5))
    if (Array.isArray(r.custody_fee_monthly)) globalRates.custody_fee.splice(0, totalMonths.value, ...restoreSeries(r.custody_fee_monthly, totalMonths.value, 0.1))
  }
  return { ...r, _id: _uid++, monthly_amounts: monthly }
}
const rows = ref(props.savedRows?.length ? props.savedRows.map(restoreRow) : [blankRow()])
function addRow()      { rows.value.push(blankRow()) }
function scrollToPortfolio() {
  document.getElementById('sukuk-monthly-projection')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// ── Purchase monthly amount helpers ───────────────────────────────────────────
// Round 2 (as Vero, whose pages show the operation months only): nothing is lent before the operation start, so those
// months are locked here, sent as 0, and refused by the server (App\Support\OperationStart)
const operationStart = computed(() => operationStartIndex(props.study))
function beforeOperation(yr, mni) { return flatIdx(yr, mni) < operationStart.value }
function withoutMonthsBeforeOperation(list) { return (list ?? []).map((v, k) => (k < operationStart.value ? 0 : v)) }
function flatIdx(yr, mni)        { return studyMonthIndex(props.study, yr, mni) }
function monthsOf(yr)          { return studyMonthsOfYear(props.study, yr) }   // the months of calendar year `yr` in the study
function getAmt(ri, yr, mni)     { return rows.value[ri].monthly_amounts[flatIdx(yr, mni)] || 0 }
function setAmt(ri, yr, mni, v)  { rows.value[ri].monthly_amounts[flatIdx(yr, mni)] = parseFloat(String(v).replace(/,/g,'')) || 0 }
function repeatInYear(ri, yr, mni) {
  const val = getAmt(ri, yr, mni)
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

// ── Issuance rows ─────────────────────────────────────────────────────────────
function blankIssuanceRow() {
  return {
    _id: _uid++,
    tranche_name: '', sukuk_structure: 'ijara',
    rate_type: 'fixed', distribution_rate: 12,
    margin_over_cbe: parseFloat(props.gaMarginSukukIssuance?.[0] ?? 2) || 2,
    repayment_type: 'bullet', tenor_months: 60,
    distribution_frequency: 'semi_annual',
    issue_price_pct: 100, issuance_cost: 0,
    investor_rating: 'investment_grade', currency: 'EGP',
    funding_use: 'lending_portfolio',
    monthly_amounts: Array.from({ length: totalMonths.value }, () => 0),
  }
}
function restoreIssuanceRow(r) {
  // saved amounts are kept when the study's length changed, as the purchase rows (round 3: they were all set to 0)
  const monthly = restoreSeries(r.monthly_amounts, totalMonths.value, 0, { extend: 'default' })
  return { ...r, _id: _uid++, monthly_amounts: monthly }
}
const issuanceRows = ref(
  props.savedIssuanceRows?.length
    ? props.savedIssuanceRows.map(restoreIssuanceRow)
    : []
)
function addIssuanceRow()      { issuanceRows.value.push(blankIssuanceRow()) }

// A purchased or an issued tranche is removed only after the confirm box says so
const pendingRemove = ref(null)   // { tab: 'purchase' | 'issuance', index }
function askRemove(tab, index) { pendingRemove.value = { tab, index } }
function confirmRemove() {
  const p = pendingRemove.value
  if (!p) return
  ;(p.tab === 'purchase' ? rows : issuanceRows).value.splice(p.index, 1)
  pendingRemove.value = null
}

// ── Issuance monthly amount helpers ───────────────────────────────────────────
function getIssuanceAmt(ri, yr, mni)    { return issuanceRows.value[ri].monthly_amounts[flatIdx(yr, mni)] || 0 }
function setIssuanceAmt(ri, yr, mni, v) { issuanceRows.value[ri].monthly_amounts[flatIdx(yr, mni)] = parseFloat(String(v).replace(/,/g,'')) || 0 }
function repeatIssuanceInYear(ri, yr, mni) {
  const val = getIssuanceAmt(ri, yr, mni)
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) issuanceRows.value[ri].monthly_amounts[index] = val
}
function issuanceYearTotal(ri, yr) {
  let sum = 0
  for (const { index } of monthsOf(yr)) sum += issuanceRows.value[ri].monthly_amounts[index] || 0
  return sum
}
function getIssuanceAmtDisplay(ri, yr, mni) {
  const v = getIssuanceAmt(ri, yr, mni)
  return v === 0 ? '' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}
function onIssuanceAmtFocus(event, ri, yr, mni) {
  const v = getIssuanceAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : String(v)
  event.target.select()
}
function onIssuanceAmtBlur(event, ri, yr, mni) {
  setIssuanceAmt(ri, yr, mni, event.target.value)
  const v = getIssuanceAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Results ───────────────────────────────────────────────────────────────────
const results         = ref(props.savedResults         ?? [])
const issuanceResults = ref(props.savedIssuanceResults ?? [])

// tone: the line colour (pos = income, neg = cost, ink-amber = an accrual or a fee, mute = an adjustment or a count;
// none is the ink, as the old light-grey fallback); row: the row tint (a cost, a fee, a total)
const resultMetrics = [
  { key: 'new_investments',       label: tx('New Sukuk Purchases'),          note: tx('(Cash → B/S Asset)') },
  { key: 'outstanding_portfolio', label: tx('Outstanding Sukuk Portfolio'),  tone: 'ink-blue', note: tx('(B/S Asset)') },
  { key: 'distribution_income',   label: tx('Distribution Income'),          tone: 'pos', note: tx('(P&L Revenue)') },
  { key: 'accrued_distribution',  label: tx('Accrued Distribution'),         tone: 'ink-amber', note: tx('(B/S Asset — receivable)') },
  { key: 'premium_amortisation',  label: tx('Premium / Discount Amort.'),    tone: 'mute', note: tx('(P&L adj)') },
  { key: 'ecl_provision',         label: tx('ECL Provision'),                tone: 'neg', note: tx('(P&L Cost)'), row: 'cost-row' },
  { key: 'custody_fee_cost',      label: tx('Custody / Management Fee'),     tone: 'ink-amber', note: tx('(P&L Cost)'), row: 'fee-row' },
  { key: 'bank_funding_cost',     label: tx('Bank Funding Cost'),            tone: 'neg', note: tx('(P&L)') },
  { key: 'oda_funding_cost',      label: tx('ODA Funding Cost'),             tone: 'ink-amber', note: tx('(P&L)'), row: 'fee-row' },
  { key: 'net_investment_income', label: tx('Net Investment Income'),        tone: 'pos', note: tx('(Distribution − ECL − Custody − Funding)'), row: 'total-row' },
  { key: 'cash_received',         label: tx('Cash Distributions Received'),  tone: 'ink-blue', note: tx('(CF — Operating Inflow)') },
  { key: 'principal_matured',     label: tx('Principal Maturities'),         tone: 'ink-blue', note: tx('(CF — Investing Inflow)') },
  { key: 'active_tranches',       label: tx('Active Tranches (count)'),      tone: 'mute', format: 'count' },
]

const issuanceResultMetrics = [
  { key: null, label: tx('Balance Sheet — Liabilities'), section: true },
  { key: 'new_issuances',          label: tx('New Issuances (Face Value)'),       note: tx('(B/S Liability increase)') },
  { key: 'outstanding_liability',  label: tx('Outstanding Sukuk Liability'),      tone: 'ink-violet', note: tx('(B/S Liability — net of repayments)') },
  { key: 'accrued_distribution',   label: tx('Accrued Distribution (Liability)'), tone: 'ink-amber', note: tx('(B/S Liability — unpaid)') },

  { key: null, label: tx('Income Statement — Costs'), section: true },
  { key: 'distribution_cost',      label: tx('Distribution Cost'),                tone: 'neg', note: tx('(P&L — financing expense)'), row: 'cost-row' },
  { key: 'prem_disc_amortisation', label: tx('Premium / Discount Amort.'),        tone: 'mute', note: tx('(P&L adj — straight-line)') },
  { key: 'issuance_cost_expense',  label: tx('Issuance Cost (Expensed)'),         tone: 'ink-amber', note: tx('(P&L — one-time)'), row: 'fee-row' },
  { key: 'net_financing_cost',     label: tx('Net Financing Cost'),               tone: 'neg', note: tx('(Dist Cost + Prem/Disc + Issuance Cost)'), row: 'cost-row total-row' },

  { key: null, label: tx('Cash Flow — Financing'), section: true },
  { key: 'proceeds_received',      label: tx('Proceeds Received'),                tone: 'pos', note: tx('(CF Inflow ↑ — cash raised)') },
  { key: 'distribution_paid',      label: tx('Distribution Paid to Investors'),   tone: 'neg', note: tx('(CF Outflow ↓ — on payment dates)'), row: 'cost-row' },
  { key: 'principal_repaid',       label: tx('Principal Repaid'),                 tone: 'ink-amber', note: tx('(CF Outflow ↓ — at maturity/schedule)'), row: 'fee-row' },
  { key: 'issuance_cost_cash',     label: tx('Issuance Cost (Cash)'),             tone: 'neg', note: tx('(CF Outflow ↓ — month of issuance)'), row: 'cost-row' },

  { key: 'active_tranches',        label: tx('Active Tranches (count)'),          tone: 'mute', format: 'count' },
]

// ── Issuance schedule report ──────────────────────────────────────────────────
const issuanceReportOpen = ref(false)
const reportLoading      = ref(false)
const reportRows         = ref([])
const reportTrancheName  = ref('')

// The schedule is a plain fetch, so leaving the page does not cancel it: its late answer must not
// show a message (in the one layout toast) on the page the user went to.
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

async function openIssuanceReport(row) {
  reportTrancheName.value  = row.tranche_name || tx('All Tranches')
  issuanceReportOpen.value = true
  reportLoading.value      = true
  reportRows.value         = []

  try {
    const trancheId = row.id ?? 0
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/issuance-report`
              + (trancheId > 0 ? `?tranche_id=${trancheId}` : '')
    const resp = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    const data = await resp.json()
    if (pageLeft) return   // the user left this page before the answer came
    reportRows.value = data.rows ?? []
  } catch (e) {
    if (pageLeft) return
    showFlash(tx('Failed to load schedule report.'), 'error')
  } finally {
    reportLoading.value = false
  }
}

// a schedule row type: issuance (violet), payment (blue), maturity (amber); anything else reads as an accrual (grey)
function rowTypeOf(t) {
  return ['issuance', 'payment', 'maturity'].includes(t) ? t : 'accrual'
}

// ── Save & Next stream routing ────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'sukuk', props.company.id, props.study.id))

// ── Build payloads ────────────────────────────────────────────────────────────
function buildPayload() {
  return {
    rows: rows.value.map(r => ({
      issuer_name:            r.issuer_name,
      sukuk_structure:        r.sukuk_structure,
      distribution_rate:      r.distribution_rate,
      tenor_months:           r.tenor_months,
      distribution_frequency: r.distribution_frequency,
      purchase_price_pct:     r.purchase_price_pct,
      issuer_rating:          r.issuer_rating,
      currency:               r.currency,
      monthly_amounts:        withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
      ecl_rate_monthly:       [...globalRates.ecl_rate],
      custody_fee_monthly:    [...globalRates.custody_fee],
      funding_equity_pct:     [...funding.equity_pct],
      funding_bank_pct:       [...funding.bank_pct],
      funding_oda_pct:        [...funding.oda_pct],
      funding_bank_rate:      [...funding.bank_rate],
      funding_oda_rate:       [...funding.oda_rate],
    })),
  }
}

// the first message the server gave for a refused save or calculation (round 3: a tenor below 1 month, an amount
// before the operation start), if any
const firstError = (errors) => Object.values(errors ?? {}).find(m => typeof m === 'string' && m !== '') ?? null

function buildIssuancePayload() {
  return {
    rows: issuanceRows.value.map(r => ({
      tranche_name:           r.tranche_name,
      sukuk_structure:        r.sukuk_structure,
      rate_type:              r.rate_type,
      distribution_rate:      r.distribution_rate,
      margin_over_cbe:        r.margin_over_cbe,
      repayment_type:         r.repayment_type,
      tenor_months:           r.tenor_months,
      distribution_frequency: r.distribution_frequency,
      issue_price_pct:        r.issue_price_pct,
      issuance_cost:          r.issuance_cost,
      investor_rating:        r.investor_rating,
      currency:               r.currency,
      funding_use:            r.funding_use,
      monthly_amounts:        withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0 (round 3)
    })),
  }
}

// ── Purchase actions ──────────────────────────────────────────────────────────
const saving     = ref(false)
const calculating = ref(false)

function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash(tx('Sukuk purchase rows saved.')) },
      onError:   (errors) => { saving.value = false; showFlash(firstError(errors) ?? tx('Save failed.'), 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/calculate`,
    {},
    {
      preserveScroll: false, preserveState: false,
      onSuccess: () => { calculating.value = false; showFlash(tx('Purchase projection calculated.')) },
      onError:   (errors) => { calculating.value = false; showFlash(firstError(errors) ?? tx('Calculation failed.'), 'error') },
      onFinish:  () => { calculating.value = false },
    }
  )
}

// ── Issuance actions ──────────────────────────────────────────────────────────
const savingIssuance      = ref(false)
const calculatingIssuance = ref(false)

function saveIssuanceRows() {
  savingIssuance.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/save-issuance`,
    buildIssuancePayload(),
    {
      preserveScroll: true,
      onSuccess: () => { savingIssuance.value = false; showFlash(tx('Sukuk issuance rows saved.')) },
      onError:   (errors) => { savingIssuance.value = false; showFlash(firstError(errors) ?? tx('Save failed.'), 'error') },
      onFinish:  () => { savingIssuance.value = false },
    }
  )
}

function calculateIssuance() {
  calculatingIssuance.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/calculate-issuance`,
    {},
    {
      preserveScroll: false, preserveState: false,
      onSuccess: () => { calculatingIssuance.value = false; showFlash(tx('Issuance projection calculated.')) },
      onError:   (errors) => { calculatingIssuance.value = false; showFlash(firstError(errors) ?? tx('Calculation failed.'), 'error') },
      onFinish:  () => { calculatingIssuance.value = false },
    }
  )
}

// ── Save & Next ───────────────────────────────────────────────────────────────
const savingAndNext = ref(false)
// Save, Calculate (of either tab) and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || calculating.value || savingIssuance.value || calculatingIssuance.value || savingAndNext.value)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has
  // Save whichever tab is active, then navigate
  const url     = activeTab.value === 'purchase'
    ? `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk`
    : `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/save-issuance`
  const payload = activeTab.value === 'purchase' ? buildPayload() : buildIssuancePayload()

  router.post(url, payload, {
    preserveScroll: true,
    onSuccess: () => {
      leaving = true
      router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
    },
    onError: (errors) => {
      savingAndNext.value = false
      showFlash(firstError(errors) ?? tx('Save failed — please try again.'), 'error')
    },
    onFinish: () => { if (!leaving) savingAndNext.value = false },
  })
}

// ── Write-up ─────────────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref('')

// ── Format helpers ────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
.sukuk-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.sukuk-page > .card,
.sukuk-page > .note,
.sukuk-page > .empty {
  margin-bottom: 0;
}

.sukuk-page > .empty {
  max-width: none;
  align-items: center;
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
  min-width: 190px;
}

.item-col {
  min-width: 260px;
}

.product-col {
  min-width: 200px;
  max-width: 230px;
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
  min-width: 1200px;
}

.issuance-config {
  min-width: 1500px;
}

.grid-table,
.results-table {
  min-width: 100%;
}

input.name-input.inp {
  width: 100%;
  min-width: 170px;
}

input.inp.compact-number {
  width: 68px;
}

input.amt-input.inp {
  width: 140px;
  text-align: end;
}

input.cost-input.inp {
  width: 110px;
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

.action-cell {
  justify-content: flex-end;
  flex-wrap: nowrap;
}

.product-label {
  align-items: flex-start;
  flex-wrap: nowrap;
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

.cost-mark {
  margin-inline-start: 6px;
}

.ink-blue {
  color: var(--blue-ink);
}

.ink-amber {
  color: var(--amber-ink);
}

.ink-violet {
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.metric-note {
  margin-inline-start: 4px;
  opacity: .7;
}

.total-cell {
  font-weight: 700;
}

/* result rows: a cost on a light red row, a fee on a light amber row, a total with a line above it */
.cost-row {
  --row-bg: color-mix(in srgb, var(--red) 7%, var(--card));
}

.fee-row {
  --row-bg: color-mix(in srgb, var(--amber) 9%, var(--card));
}

.total-row > td {
  border-top: 1px solid var(--line-2);
  font-weight: 700;
}

.section-row > td {
  --row-bg: var(--surface-2);
  padding-block: 6px;
}

.section-row .eyebrow {
  margin: 0;
}

.issuance-note {
  margin-bottom: 0;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.schedule-wrap {
  border-radius: var(--r-sm);
}

.schedule-table {
  min-width: 760px;
}

/* the schedule row types: issuance violet, payment blue, maturity amber, accrual grey */
.type-issuance {
  --tone: var(--k4);
  --row-bg: color-mix(in srgb, var(--k4) 10%, var(--card));
  font-weight: 600;
}

.type-payment {
  --tone: var(--k1);
}

.type-maturity {
  --tone: var(--k2);
  --row-bg: color-mix(in srgb, var(--amber) 9%, var(--card));
}

.type-accrual {
  --tone: var(--faint);
}

.type-date {
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.type-badge {
  background: color-mix(in srgb, var(--tone) 15%, var(--card));
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.writeup-notes {
  width: 100%;
  min-height: 200px;
  text-align: start;
  resize: vertical;
}
</style>
