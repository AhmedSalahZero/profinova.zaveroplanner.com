<template>
  <Head :title="tx('Opening Balance — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="opening_balance" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Opening Balance Sheet') }}</p>
          <span class="badge" :class="isBalanced ? 'b-green' : 'b-amber'">{{ isBalanced ? tx('✓ Balanced') : tx('⚠ Not Balanced') }}</span>
        </div>
        <h2>{{ tx('Opening Balance Sheet') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <p class="small mute mt2 mb0">
          <bdi>{{ tx('Total Assets:') }} <b class="num">{{ fmt(totalAssets) }}</b></bdi> ·
          <bdi>{{ tx('L + E:') }} <b class="num" :class="isBalanced ? 'ok-text' : 'bad-text'">{{ fmt(totalLiabilitiesPlusEquity) }}</b></bdi>
        </p>
      </div>
    </div>

    <div class="ob-page">

        <!-- ── AS OF DATE + NOTES ── -->
        <section class="card">
          <p class="eyebrow">{{ tx('Opening Balance Details') }}</p>
          <div class="ob-grid wide-cols mt2">
            <label class="fld">
              <span class="fld-label">{{ tx('As of Date') }}</span>
              <input v-model="form.as_of_date" type="date" class="inp" />
            </label>
            <label class="fld">
              <span class="fld-label">{{ tx('Notes (optional)') }}</span>
              <input v-model="form.notes" type="text" :placeholder="tx('e.g. Audited figures, management accounts…')" class="inp" />
            </label>
          </div>
        </section>

        <!-- ══ ASSETS ═══════════════════════════════════════════════════════════ -->
        <section class="card ob-card">
          <div class="ob-card-head">
            <h3 class="mb0">{{ tx('📦 ASSETS') }}</h3>
            <b class="num ok-text">{{ fmt(totalAssets) }}</b>
          </div>

          <!-- ── 1. FIXED ASSETS ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <p class="eyebrow mb0">{{ tx('Fixed Assets') }}</p>
              <div class="row gap2">
                <span class="small mute">{{ tx('Net FA:') }} <b class="num">{{ fmt(totalNetFA) }}</b></span>
                <button type="button" class="btn btn-line sm" @click="addFixedAsset">{{ tx('+ Add Asset') }}</button>
              </div>
            </div>
            <p v-if="!fixedAssets.length" class="mute small tc">{{ tx('No fixed assets yet — click + Add Asset') }}</p>
            <div v-for="(fa, idx) in fixedAssets" :key="idx" class="ob-item">
              <div class="ob-line">
                <!-- Selector from company fixed assets -->
                <select v-model="fa.label" class="sel ob-label" :aria-label="tx('Fixed asset')">
                  <option value="">{{ tx('— Select Fixed Asset —') }}</option>
                  <option v-for="opt in fixedAssetOptions" :key="opt" :value="opt">{{ opt }}</option>
                  <option value="__custom__">{{ tx('Other (enter manually)') }}</option>
                </select>
                <input v-if="fa.label === '__custom__'" v-model="fa.custom_label" type="text" :placeholder="tx('Enter asset name…')" class="inp ob-label" />
                <button type="button" class="xbtn" :aria-label="tx('Remove asset')" :title="tx('Remove asset')" @click="fixedAssets.splice(idx, 1)">✕</button>
              </div>
              <div class="ob-grid">
                <label class="fld">
                  <span class="fld-label">{{ tx('Gross Fixed Assets') }}</span>
                  <input v-model.number="fa.gross_amount" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('Accumulated Dep.') }}</span>
                  <input v-model.number="fa.accum_dep" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('Monthly Dep. Amount') }}</span>
                  <input v-model.number="fa.monthly_dep" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('Remaining Dep. Months') }}</span>
                  <input v-model.number="fa.dep_months_remaining" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
              </div>
              <p class="small mute mt2 mb0">
                {{ tx('Net Fixed Assets:') }} <b class="num">{{ fmt((fa.gross_amount || 0) - (fa.accum_dep || 0)) }}</b>
              </p>
            </div>
            <p v-if="fixedAssets.length" class="small mute ob-total mb0">
              {{ tx('Total Net Fixed Assets:') }} <b class="num">{{ fmt(totalNetFA) }}</b>
            </p>
          </div>

          <!-- ── Long-Term Investments ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Long-Term Investments') }}</p>
                <span class="badge ">{{ tx('Affects B/S & P&L') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(ltInvestments)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addLtInvestment">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!ltInvestments.length" class="mute small tc">{{ tx('No long-term investments yet') }}</p>
            <div v-for="(row, idx) in ltInvestments" :key="idx" class="ob-item">
              <div class="ob-line">
                <input v-model="row.label" type="text" :placeholder="tx('Investment name (e.g. Equity in XYZ Co.)')" class="inp ob-label" />
                <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
                <button type="button" class="xbtn" :aria-label="tx('Remove investment')" :title="tx('Remove investment')" @click="ltInvestments.splice(idx, 1)">✕</button>
              </div>
              <div class="row gap2">
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.settlement_schedule?.length }" @click="openModal('settlement', 'lt_investments', idx)">
                    {{ tx('📅 Settlement Schedule') }}
                    <span v-if="row.settlement_schedule?.length" class="small">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.dividends_schedule?.length }" @click="openModal('dividends', 'lt_investments', idx)">
                    {{ tx('💰 Dividends Schedule') }}
                    <span v-if="row.dividends_schedule?.length" class="small">({{ fmt(scheduleTotal(row.dividends_schedule)) }})</span>
                  </button>
              </div>
            </div>
          </div>


          <!-- ── Other Long-Term Assets ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Other Long-Term Assets') }}</p>
                <span class="badge b-green">{{ tx('Affects B/S') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(otherLtAssets)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addOtherLtAsset">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!otherLtAssets.length" class="mute small tc">{{ tx('No other long-term assets') }}</p>
            <div v-for="(row, idx) in otherLtAssets" :key="idx" class="ob-line">
              <input v-model="row.label" type="text" :placeholder="tx('e.g. Long-term Deposits, Goodwill')" class="inp ob-label" />
              <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.settlement_schedule?.length }" @click="openModal('settlement', 'other_lt_assets', idx)">
                    {{ tx('📅 Settlement') }}
                    <span v-if="row.settlement_schedule?.length" class="small">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
              <button type="button" class="xbtn" :aria-label="tx('Remove asset')" :title="tx('Remove asset')" @click="otherLtAssets.splice(idx, 1)">✕</button>
            </div>
          </div>


          <!-- ── Right of Use Assets (IFRS 16) ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Right of Use Assets (IFRS 16)') }}</p>
                <span class="badge b-amber">{{ tx('Affects B/S') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(rouAssets)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addRouAsset">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!rouAssets.length" class="mute small tc">{{ tx('No right-of-use assets') }}</p>
            <div v-for="(row, idx) in rouAssets" :key="idx" class="ob-line">
              <input v-model="row.label" type="text" :placeholder="tx('e.g. Office Lease — Cairo HQ')" class="inp ob-label" />
              <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.settlement_schedule?.length }" @click="openModal('settlement', 'rou_assets', idx)">
                    {{ tx('📅 Settlement') }}
                    <span v-if="row.settlement_schedule?.length" class="small">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
              <button type="button" class="xbtn" :aria-label="tx('Remove asset')" :title="tx('Remove asset')" @click="rouAssets.splice(idx, 1)">✕</button>
            </div>
          </div>

          <!-- ── 5. PORTFOLIO OUTSTANDING ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div>
                <p class="eyebrow mb0">{{ tx('Portfolio Outstanding') }}</p>
                <p class="mute small mb0">{{ tx('CBE corridor changes generate a gain/loss settled in the month of change') }}</p>
              </div>
            </div>

            <div class="ob-sub">
              <p class="ob-sub-title ok-text">{{ tx('Performing Portfolio') }}</p>
              <div class="ob-grid">
                <label class="fld">
                  <span class="fld-label">{{ tx('Outstanding Amount') }}</span>
                  <input v-model.number="portfolio.performing.amount" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('ECL Amount') }} <span class="unit" :title="tx('Enter as a positive number — automatically deducted from Total Assets')">{{ tx('↓ auto-deducted') }}</span></span>
                  <input v-model.number="portfolio.performing.ecl_amount" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('ECL Rate (%)') }}</span>
                  <input v-model.number="portfolio.performing.ecl_rate" type="number" min="0" step="0.01" placeholder="0.00" class="inp num-in" />
                </label>
              </div>
              <div class="row gap2 mt2">
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': portfolio.performing.principal_schedule?.length }" @click="openModal('settlement', 'portfolio_performing', 'principal')">
                    {{ tx('📅 Principal Collections') }}
                    <span v-if="portfolio.performing.principal_schedule?.length" class="small">({{ fmt(scheduleTotal(portfolio.performing.principal_schedule)) }})</span>
                  </button>
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': portfolio.performing.interest_schedule?.length }" @click="openModal('settlement', 'portfolio_performing', 'interest')">
                    {{ tx('💰 Interest Collections') }}
                    <span v-if="portfolio.performing.interest_schedule?.length" class="small">({{ fmt(scheduleTotal(portfolio.performing.interest_schedule)) }})</span>
                  </button>
              </div>
            </div>

            <div class="ob-sub">
              <p class="ob-sub-title bad-text">{{ tx('Non-Performing Portfolio') }}</p>
              <div class="ob-grid">
                <label class="fld">
                  <span class="fld-label">{{ tx('Outstanding Amount') }}</span>
                  <input v-model.number="portfolio.non_performing.amount" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('ECL Amount') }} <span class="unit" :title="tx('Enter as a positive number — automatically deducted from Total Assets')">{{ tx('↓ auto-deducted') }}</span></span>
                  <input v-model.number="portfolio.non_performing.ecl_amount" type="number" min="0" placeholder="0" class="inp num-in" />
                </label>
                <label class="fld">
                  <span class="fld-label">{{ tx('ECL Rate (%)') }}</span>
                  <input v-model.number="portfolio.non_performing.ecl_rate" type="number" min="0" step="0.01" placeholder="0.00" class="inp num-in" />
                </label>
              </div>
              <div class="row gap2 mt2">
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': portfolio.non_performing.principal_schedule?.length }" @click="openModal('settlement', 'portfolio_non_performing', 'principal')">
                    {{ tx('📅 Principal Collections') }}
                    <span v-if="portfolio.non_performing.principal_schedule?.length" class="small">({{ fmt(scheduleTotal(portfolio.non_performing.principal_schedule)) }})</span>
                  </button>
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': portfolio.non_performing.interest_schedule?.length }" @click="openModal('settlement', 'portfolio_non_performing', 'interest')">
                    {{ tx('💰 Interest Collections') }}
                    <span v-if="portfolio.non_performing.interest_schedule?.length" class="small">({{ fmt(scheduleTotal(portfolio.non_performing.interest_schedule)) }})</span>
                  </button>
              </div>
            </div>
          </div>

          <!-- ── Other Debtors ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Other Debtors') }}</p>
                <span class="badge b-green">{{ tx('Affects B/S') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(otherDebtors)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addOtherDebtor">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!otherDebtors.length" class="mute small tc">{{ tx('No other debtors') }}</p>
            <div v-for="(row, idx) in otherDebtors" :key="idx" class="ob-line">
              <input v-model="row.label" type="text" :placeholder="tx('e.g. Staff Loans, Prepayments')" class="inp ob-label" />
              <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.settlement_schedule?.length }" @click="openModal('settlement', 'other_debtors', idx)">
                    {{ tx('📅 Settlement') }}
                    <span v-if="row.settlement_schedule?.length" class="small">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
              <button type="button" class="xbtn" :aria-label="tx('Remove debtor')" :title="tx('Remove debtor')" @click="otherDebtors.splice(idx, 1)">✕</button>
            </div>
          </div>

          <!-- ── 7. CASH & BANKS ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <p class="eyebrow mb0">{{ tx('Cash & Banks') }} <span class="mute small ob-hint">{{ tx('— seeds opening cash balance in Cash Flow Statement') }}</span></p>
            </div>
            <div class="ob-line">
                <span class="ob-label-text">{{ tx('Cash & Bank Balances') }}</span>
                <input v-model.number="form.cash_bank" type="number" min="0" placeholder="0" class="inp ob-amount" data-test="cash-bank" />
              </div>
          </div>

          <p class="ob-foot small mute mb0">{{ tx('Total Assets:') }} <b class="num">{{ fmt(totalAssets) }}</b></p>
        </section>

        <!-- ══ LIABILITIES ══════════════════════════════════════════════════════ -->
        <section class="card ob-card">
          <div class="ob-card-head">
            <h3 class="mb0">{{ tx('⚖️ LIABILITIES') }}</h3>
            <b class="num bad-text">{{ fmt(totalLiabilities) }}</b>
          </div>

          <!-- ── ODAs ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <p class="eyebrow mb0">{{ tx('ODA Facilities') }} <span class="mute small ob-hint">{{ tx('— interest from General Assumptions ODA rate') }}</span></p>
            </div>
            <div class="ob-line">
                <span class="ob-label-text">{{ tx('ODA Outstanding Balance') }}</span>
                <input v-model.number="liabilities.oda_amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              </div>
          </div>

          <!-- ── PORTFOLIO LOANS OUTSTANDING ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Portfolio Loans Outstanding') }}</p>
                <span class="badge">{{ tx('Affects B/S & P&L') }}</span>
              </div>
            </div>
            <div class="ob-line">
                <span class="ob-label-text">{{ tx('Bank Loans to Portfolio (Outstanding)') }}</span>
                <input v-model.number="liabilities.portfolio_loans_amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              </div>
            <div class="row gap2 mt2">
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': liabilities.portfolio_loans_principal_schedule?.length }" @click="openModal('settlement', 'portfolio_loans', 'principal')">
                    {{ tx('📅 Principal Repayment Schedule') }}
                    <span v-if="liabilities.portfolio_loans_principal_schedule?.length" class="small">({{ fmt(scheduleTotal(liabilities.portfolio_loans_principal_schedule)) }})</span>
                  </button>
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': liabilities.portfolio_loans_interest_schedule?.length }" @click="openModal('settlement', 'portfolio_loans', 'interest')">
                    {{ tx('💰 Interest Payment Schedule') }}
                    <span v-if="liabilities.portfolio_loans_interest_schedule?.length" class="small">({{ fmt(scheduleTotal(liabilities.portfolio_loans_interest_schedule)) }})</span>
                  </button>
            </div>
          </div>

          <!-- ── Lease Rent Liabilities (IFRS 16) ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Lease Rent Liabilities (IFRS 16)') }}</p>
                <span class="badge b-amber">{{ tx('Affects B/S & P&L') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(leaseRentLiabilities)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addLeaseRentLiability">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!leaseRentLiabilities.length" class="mute small tc">{{ tx('No lease rent liabilities') }}</p>
            <div v-for="(row, idx) in leaseRentLiabilities" :key="idx" class="ob-item">
              <div class="ob-line">
                <input v-model="row.label" type="text" :placeholder="tx('Lease name (e.g. HQ Office Lease)')" class="inp ob-label" />
                <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
                <button type="button" class="xbtn" :aria-label="tx('Remove lease')" :title="tx('Remove lease')" @click="leaseRentLiabilities.splice(idx, 1)">✕</button>
              </div>
              <div class="row gap2">
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.rent_schedule?.length }" @click="openModal('settlement', 'lease_rent_liabilities', idx)">
                    {{ tx('📅 Rent Payment Schedule') }}
                    <span v-if="row.rent_schedule?.length" class="small">({{ fmt(scheduleTotal(row.rent_schedule)) }})</span>
                  </button>
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.interest_schedule?.length }" @click="openModal('interest', 'lease_rent_liabilities', idx)">
                    {{ tx('💰 Interest Payment Schedule') }}
                    <span v-if="row.interest_schedule?.length" class="small">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                  </button>
              </div>
            </div>
          </div>


          <!-- ── Other Creditors ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Other Creditors') }}</p>
                <span class="badge b-green">{{ tx('Affects B/S') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(otherCreditors)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addOtherCreditor">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!otherCreditors.length" class="mute small tc">{{ tx('No other creditors') }}</p>
            <div v-for="(row, idx) in otherCreditors" :key="idx" class="ob-line">
              <input v-model="row.label" type="text" :placeholder="tx('e.g. Accrued Expenses, Tax Payable')" class="inp ob-label" />
              <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.settlement_schedule?.length }" @click="openModal('settlement', 'other_creditors', idx)">
                    {{ tx('📅 Settlement') }}
                    <span v-if="row.settlement_schedule?.length" class="small">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
              <button type="button" class="xbtn" :aria-label="tx('Remove creditor')" :title="tx('Remove creditor')" @click="otherCreditors.splice(idx, 1)">✕</button>
            </div>
          </div>


          <!-- ── Long-Term Bank Loans ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Long-Term Bank Loans') }}</p>
                <span class="badge ">{{ tx('For Fixed Assets · Affects B/S & P&L') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(ltBankLoans)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addLtBankLoan">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!ltBankLoans.length" class="mute small tc">{{ tx('No long-term bank loans') }}</p>
            <div v-for="(row, idx) in ltBankLoans" :key="idx" class="ob-item">
              <div class="ob-line">
                <input v-model="row.label" type="text" :placeholder="tx('Loan name (e.g. Bank Misr Term Loan)')" class="inp ob-label" />
                <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
                <button type="button" class="xbtn" :aria-label="tx('Remove loan')" :title="tx('Remove loan')" @click="ltBankLoans.splice(idx, 1)">✕</button>
              </div>
              <div class="row gap2">
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.installment_schedule?.length }" @click="openModal('installment', 'lt_bank_loans', idx)">
                    {{ tx('📅 Installment Payment Schedule') }}
                    <span v-if="row.installment_schedule?.length" class="small">({{ fmt(scheduleTotal(row.installment_schedule)) }})</span>
                  </button>
                <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.interest_schedule?.length }" @click="openModal('interest', 'lt_bank_loans', idx)">
                    {{ tx('💰 Interest Payment Schedule') }}
                    <span v-if="row.interest_schedule?.length" class="small">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                  </button>
              </div>
            </div>
          </div>


          <!-- ── Other Long-Term Liabilities ── -->
          <div class="ob-sec">
            <div class="ob-sec-head">
              <div class="row gap2">
                <p class="eyebrow mb0">{{ tx('Other Long-Term Liabilities') }}</p>
                <span class="badge b-green">{{ tx('Affects B/S') }}</span>
              </div>
              <div class="row gap2">
                <span class="small mute num">{{ fmt(sectionTotal(otherLtLiabilities)) }}</span>
                <button type="button" class="btn btn-line sm" @click="addOtherLtLiability">{{ tx('+ Add') }}</button>
              </div>
            </div>
            <p v-if="!otherLtLiabilities.length" class="mute small tc">{{ tx('No other long-term liabilities') }}</p>
            <div v-for="(row, idx) in otherLtLiabilities" :key="idx" class="ob-line">
              <input v-model="row.label" type="text" :placeholder="tx('e.g. Deferred Tax Liability')" class="inp ob-label" />
              <input v-model.number="row.amount" type="number" min="0" placeholder="0" class="inp ob-amount" />
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': row.settlement_schedule?.length }" @click="openModal('settlement', 'other_lt_liabilities', idx)">
                    {{ tx('📅 Settlement') }}
                    <span v-if="row.settlement_schedule?.length" class="small">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
              <button type="button" class="xbtn" :aria-label="tx('Remove liability')" :title="tx('Remove liability')" @click="otherLtLiabilities.splice(idx, 1)">✕</button>
            </div>
          </div>

          <p class="ob-foot small mute mb0">{{ tx('Total Liabilities:') }} <b class="num bad-text">{{ fmt(totalLiabilities) }}</b></p>
        </section>

        <!-- ══ SHAREHOLDERS' EQUITY ═════════════════════════════════════════════ -->
        <section class="card ob-card">
          <div class="ob-card-head">
            <h3 class="mb0">{{ tx('🏛 SHAREHOLDERS\' EQUITY') }}</h3>
            <b class="num">{{ fmt(totalEquity) }}</b>
          </div>
          <div class="ob-sec">
            <div class="ob-line">
              <div class="ob-label-text">
                {{ tx('Paid-up Capital') }}
                <p class="mute small mb0">{{ tx('Seeds initial equity in Balance Sheet · used for Legal Reserve cap') }}</p>
              </div>
              <input v-model.number="equity.paid_up_capital" type="number" min="0" placeholder="0" class="inp ob-amount" />
            </div>
            <div class="ob-line">
              <div class="ob-label-text">
                {{ tx('Legal Reserve (Carried Forward)') }}
                <p class="mute small mb0">{{ tx('Pre-existing balance · study adds 5% of annual profit until 50% of paid-up capital') }}</p>
              </div>
              <input v-model.number="equity.legal_reserve" type="number" min="0" placeholder="0" class="inp ob-amount" />
            </div>
            <div class="ob-line">
              <div class="ob-label-text">
                {{ tx('FRA Reserve') }}
                <p class="mute small mb0">{{ tx('Financial Regulatory Authority required reserve') }}</p>
              </div>
              <input v-model.number="equity.fra_reserve" type="number" min="0" placeholder="0" class="inp ob-amount" />
            </div>
            <div class="ob-line">
              <div class="ob-label-text">
                {{ tx('General Reserve') }}
                <p class="mute small mb0">{{ tx('Board-approved discretionary reserve') }}</p>
              </div>
              <input v-model.number="equity.general_reserve" type="number" min="0" placeholder="0" class="inp ob-amount" />
            </div>
            <div class="ob-line">
              <div class="ob-label-text">
                {{ tx('Retained Earnings (Carried Forward)') }}
                <p class="mute small mb0">{{ tx('Cumulative profits from prior periods') }}</p>
              </div>
              <input v-model.number="equity.retained_earnings" type="number" placeholder="0" class="inp ob-amount" />
              <button type="button" class="btn btn-line sm sched-btn" :class="{ 'is-set': equity.retained_earnings_dividend_schedule?.length }" @click="openModal('dividends', 'retained_earnings', 0)">
                    {{ tx('💰 Dividend Distribution') }}
                    <span v-if="equity.retained_earnings_dividend_schedule?.length" class="small">({{ fmt(scheduleTotal(equity.retained_earnings_dividend_schedule)) }})</span>
                  </button>
            </div>
          </div>
          <p class="ob-foot small mute mb0">{{ tx('Total Equity:') }} <b class="num">{{ fmt(totalEquity) }}</b></p>
        </section>

        <!-- ── BALANCE CHECK ── -->
        <div class="note ob-check" :class="isBalanced ? 'ok' : 'bad'">
          <div>
            <strong>{{ isBalanced ? tx('✅ Balance sheet is balanced') : tx('⚠️ Balance sheet does not balance') }}</strong><br>
            <template v-if="isBalanced">{{ tx('Total Assets = Total Liabilities + Equity') }}</template>
            <template v-else>{{ tx('Difference: {fmt} — please check your figures', { fmt: fmt(Math.abs(balanceDiff)) }) }}</template>
          </div>
          <div class="ob-check-sums small">
            <div>{{ tx('Assets:') }} <b class="num">{{ fmt(totalAssets) }}</b></div>
            <div>{{ tx('Liabilities + Equity:') }} <b class="num">{{ fmt(totalLiabilitiesPlusEquity) }}</b></div>
          </div>
        </div>

        <!-- Save error -->
        <div v-if="saveError" class="note bad" data-test="save-error">⚠ {{ saveError }}</div>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="saving || savingAndNext" @click="save">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="saving || savingAndNext" @click="saveAndNext">
            {{ tx('Save & Next ›') }} <span class="small">{{ tx('Financial Results') }}</span>
          </button>
        </div>

    </div>

    <!-- ══ SCHEDULE DIALOG ═══════════════════════════════════════════════════ -->
    <ZvModal :open="modal.open" :title="modal.title || tx('Schedule')" wide dismiss="none" @close="modal.open = false">
      <p class="row gap2 mb3">
        <span class="badge">{{ tx('Opening balance: {fmt}', { fmt: fmt(modal.rowAmount) }) }}</span>
        <span class="badge" :class="scheduledMatchesBalance ? 'b-green' : 'b-amber'">{{ tx('Scheduled: {fmt}', { fmt: fmt(modalScheduledTotal) }) }}</span>
      </p>
      <div class="ob-months">
        <label v-for="(slot, i) in modal.slots" :key="i" class="fld">
          <span class="fld-label">{{ slot.display ?? slot.month }}</span>
          <input v-model.number="slot.amount" type="number" min="0" placeholder="0" data-test="schedule-month" class="inp num-in" />
        </label>
      </div>

      <template #footer>
        <button type="button" class="btn btn-line sm ob-clear" @click="clearModal">{{ tx('Clear All') }}</button>
        <button type="button" class="btn btn-line" @click="modal.open = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="saveModal">{{ tx('Save Schedule') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, onBeforeUnmount, onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { tx } from '@/i18n/tx'

// ── Props ──────────────────────────────────────────────────────────────────
const props = defineProps({
  company:            { type: Object, required: true },
  study:              { type: Object, required: true },
  studyMonths:        { type: Array,  default: () => [] },
  savedData:          { type: Object, default: null },
  fixedAssetOptions:  { type: Array,  default: () => [] }, // from company settings
  revenueStreams:     { type: Array,  default: () => [] }, // active streams for nav dropdown
  sectionStatuses:    { type: Object, default: () => ({}) }, // status dots for nav
})

// ── State ──────────────────────────────────────────────────────────────────
const saving        = ref(false)
const savingAndNext = ref(false)
const saveError     = ref('')

// the layout's toast: shared by the whole app, so an answer that comes after the user left the page is dropped
const { showToast } = useZvToast()
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

// ── Form header ────────────────────────────────────────────────────────────
const form = ref({
  as_of_date: props.savedData?.as_of_date ?? '',
  notes:      props.savedData?.notes ?? '',
  cash_bank:  props.savedData?.cash_bank ?? 0,
})

// ── ASSETS ────────────────────────────────────────────────────────────────

const fixedAssets = ref(
  (props.savedData?.fixed_assets ?? []).map(fa => ({ ...fa }))
)

const ltInvestments = ref(
  (props.savedData?.lt_investments ?? []).map(r => ({ ...r }))
)

const otherLtAssets = ref(
  (props.savedData?.other_lt_assets ?? []).map(r => ({ ...r }))
)

const rouAssets = ref(
  (props.savedData?.rou_assets ?? []).map(r => ({ ...r }))
)

const portfolio = ref({
  performing: {
    amount:             props.savedData?.portfolio?.performing?.amount             ?? 0,
    ecl_amount:         props.savedData?.portfolio?.performing?.ecl_amount         ?? 0,
    ecl_rate:           props.savedData?.portfolio?.performing?.ecl_rate           ?? 0,
    principal_schedule: props.savedData?.portfolio?.performing?.principal_schedule ?? [],
    interest_schedule:  props.savedData?.portfolio?.performing?.interest_schedule  ?? [],
  },
  non_performing: {
    amount:             props.savedData?.portfolio?.non_performing?.amount             ?? 0,
    ecl_amount:         props.savedData?.portfolio?.non_performing?.ecl_amount         ?? 0,
    ecl_rate:           props.savedData?.portfolio?.non_performing?.ecl_rate           ?? 0,
    principal_schedule: props.savedData?.portfolio?.non_performing?.principal_schedule ?? [],
    interest_schedule:  props.savedData?.portfolio?.non_performing?.interest_schedule  ?? [],
  },
})

const otherDebtors = ref(
  (props.savedData?.other_debtors ?? []).map(r => ({ ...r }))
)

// ── LIABILITIES ───────────────────────────────────────────────────────────

const liabilities = ref({
  oda_amount:                          props.savedData?.liabilities?.oda_amount ?? 0,
  portfolio_loans_amount:              props.savedData?.liabilities?.portfolio_loans_amount ?? 0,
  portfolio_loans_principal_schedule:  props.savedData?.liabilities?.portfolio_loans_principal_schedule ?? [],
  portfolio_loans_interest_schedule:   props.savedData?.liabilities?.portfolio_loans_interest_schedule ?? [],
})

const leaseRentLiabilities = ref(
  (props.savedData?.lease_rent_liabilities ?? []).map(r => ({ ...r }))
)

const otherCreditors = ref(
  (props.savedData?.other_creditors ?? []).map(r => ({ ...r }))
)

const ltBankLoans = ref(
  (props.savedData?.lt_bank_loans ?? []).map(r => ({ ...r }))
)

const otherLtLiabilities = ref(
  (props.savedData?.other_lt_liabilities ?? []).map(r => ({ ...r }))
)

// ── EQUITY ────────────────────────────────────────────────────────────────

const equity = ref({
  paid_up_capital:                    props.savedData?.equity?.paid_up_capital    ?? 0,
  legal_reserve:                      props.savedData?.equity?.legal_reserve       ?? 0,
  fra_reserve:                        props.savedData?.equity?.fra_reserve         ?? 0,
  general_reserve:                    props.savedData?.equity?.general_reserve     ?? 0,
  retained_earnings:                  props.savedData?.equity?.retained_earnings   ?? 0,
  retained_earnings_dividend_schedule: props.savedData?.equity?.retained_earnings_dividend_schedule ?? [],
})

// ── Adders ────────────────────────────────────────────────────────────────

function addFixedAsset() {
  fixedAssets.value.push({ label: '', custom_label: '', gross_amount: 0, accum_dep: 0, monthly_dep: 0, dep_months_remaining: 0 })
}
function addLtInvestment() {
  ltInvestments.value.push({ label: '', amount: 0, settlement_schedule: [], dividends_schedule: [] })
}
function addOtherLtAsset() {
  otherLtAssets.value.push({ label: '', amount: 0, settlement_schedule: [] })
}
function addRouAsset() {
  rouAssets.value.push({ label: '', amount: 0, settlement_schedule: [] })
}
function addOtherDebtor() {
  otherDebtors.value.push({ label: '', amount: 0, settlement_schedule: [] })
}
function addLeaseRentLiability() {
  leaseRentLiabilities.value.push({ label: '', amount: 0, rent_schedule: [], interest_schedule: [] })
}
function addOtherCreditor() {
  otherCreditors.value.push({ label: '', amount: 0, settlement_schedule: [] })
}
function addLtBankLoan() {
  ltBankLoans.value.push({ label: '', amount: 0, installment_schedule: [], interest_schedule: [] })
}
function addOtherLtLiability() {
  otherLtLiabilities.value.push({ label: '', amount: 0, settlement_schedule: [] })
}

// ── Helpers ───────────────────────────────────────────────────────────────

function sectionTotal(arr) {
  return (arr || []).reduce((s, r) => s + (parseFloat(r.amount) || 0), 0)
}

function scheduleTotal(schedule) {
  return (schedule || []).reduce((s, sl) => s + (parseFloat(sl.amount) || 0), 0)
}

function fmt(val) {
  if (val === null || val === undefined) return '—'
  const n = parseFloat(val)
  if (isNaN(n)) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function buildMonthSlots() {
  // studyMonths are now YYYY-MM strings (e.g. "2025-01").
  // We store YYYY-MM as the key but display a human label like "Jan 2025".
  return props.studyMonths.map(m => {
    const [year, mon] = m.split('-')
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
    const label = (months[parseInt(mon) - 1] ?? mon) + ' ' + year
    return { month: m, display: label, amount: 0 }
  })
}

// ── Computed totals ───────────────────────────────────────────────────────

const totalNetFA = computed(() =>
  fixedAssets.value.reduce((s, fa) =>
    s + ((parseFloat(fa.gross_amount) || 0) - (parseFloat(fa.accum_dep) || 0)), 0)
)


const totalAssets = computed(() =>
  totalNetFA.value +
  sectionTotal(ltInvestments.value) +
  sectionTotal(otherLtAssets.value) +
  sectionTotal(rouAssets.value) +
  (parseFloat(portfolio.value.performing.amount) || 0) +
  (parseFloat(portfolio.value.non_performing.amount) || 0) -
  // ECL reserve is a contra-asset — deducted from portfolio outstanding on the B/S
  (parseFloat(portfolio.value.performing.ecl_amount) || 0) -
  (parseFloat(portfolio.value.non_performing.ecl_amount) || 0) +
  sectionTotal(otherDebtors.value) +
  (parseFloat(form.value.cash_bank) || 0)
)

const totalLiabilities = computed(() =>
  (parseFloat(liabilities.value.oda_amount) || 0) +
  (parseFloat(liabilities.value.portfolio_loans_amount) || 0) +
  sectionTotal(leaseRentLiabilities.value) +
  sectionTotal(otherCreditors.value) +
  sectionTotal(ltBankLoans.value) +
  sectionTotal(otherLtLiabilities.value)
)

const totalEquity = computed(() =>
  (parseFloat(equity.value.paid_up_capital)   || 0) +
  (parseFloat(equity.value.legal_reserve)     || 0) +
  (parseFloat(equity.value.fra_reserve)       || 0) +
  (parseFloat(equity.value.general_reserve)   || 0) +
  (parseFloat(equity.value.retained_earnings) || 0)
)

const totalLiabilitiesPlusEquity = computed(() =>
  totalLiabilities.value + totalEquity.value
)

const balanceDiff = computed(() =>
  totalAssets.value - totalLiabilitiesPlusEquity.value
)

const isBalanced = computed(() => Math.abs(balanceDiff.value) < 1)

// ── MODAL SYSTEM ──────────────────────────────────────────────────────────
// modal.context: { type, section, idx, scheduleKey }

const modal = ref({
  open:       false,
  title:      '',
  rowAmount:  0,
  slots:      [],
  // internal routing
  _type:      '',   // 'settlement' | 'dividends' | 'interest' | 'installment'
  _section:   '',   // string key
  _idx:       null, // number or string
  _schedKey:  '',   // schedule property name on the row
})

const modalScheduledTotal = computed(() =>
  (modal.value.slots || []).reduce((s, sl) => s + (parseFloat(sl.amount) || 0), 0)
)

const scheduledMatchesBalance = computed(() =>
  Math.abs(modalScheduledTotal.value - (modal.value.rowAmount || 0)) < 1
)

function openModal(type, section, idx) {
  // Determine the schedule key and amount from context
  let row, schedKey, rowAmount, title

  if (section === 'lt_investments') {
    row = ltInvestments.value[idx]
    schedKey = type === 'dividends' ? 'dividends_schedule' : 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Investment'} — ${type === 'dividends' ? 'Dividends' : 'Settlement'} Schedule`

  } else if (section === 'other_lt_assets') {
    row = otherLtAssets.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Asset'} — Settlement Schedule`

  } else if (section === 'rou_assets') {
    row = rouAssets.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || tx('ROU Asset')} — Settlement Schedule`

  } else if (section === 'portfolio_performing') {
    // idx = 'principal' | 'interest'
    schedKey = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal'
      ? (portfolio.value.performing.amount || 0)
      : 0
    row = portfolio.value.performing
    title = `Performing Portfolio — ${idx === 'principal' ? tx('Principal Collections') : tx('Interest Collections')}`

  } else if (section === 'portfolio_non_performing') {
    schedKey = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal'
      ? (portfolio.value.non_performing.amount || 0)
      : 0
    row = portfolio.value.non_performing
    title = `Non-Performing Portfolio — ${idx === 'principal' ? tx('Principal Collections') : tx('Interest Collections')}`

  } else if (section === 'other_debtors') {
    row = otherDebtors.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Debtor'} — Settlement Schedule`

  } else if (section === 'portfolio_loans') {
    schedKey = idx === 'principal' ? 'portfolio_loans_principal_schedule' : 'portfolio_loans_interest_schedule'
    rowAmount = idx === 'principal' ? (liabilities.value.portfolio_loans_amount || 0) : 0
    row = liabilities.value
    title = `Portfolio Loans — ${idx === 'principal' ? tx('Principal Repayments') : tx('Interest Payments')}`

  } else if (section === 'lease_rent_liabilities') {
    row = leaseRentLiabilities.value[idx]
    schedKey = type === 'interest' ? 'interest_schedule' : 'rent_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Lease'} — ${type === 'interest' ? tx('Interest Schedule') : tx('Rent Payment Schedule')}`

  } else if (section === 'other_creditors') {
    row = otherCreditors.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Creditor'} — Settlement Schedule`

  } else if (section === 'lt_bank_loans') {
    row = ltBankLoans.value[idx]
    schedKey = type === 'interest' ? 'interest_schedule' : 'installment_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Loan'} — ${type === 'interest' ? tx('Interest Schedule') : tx('Installment Schedule')}`

  } else if (section === 'other_lt_liabilities') {
    row = otherLtLiabilities.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Liability'} — Settlement Schedule`

  } else if (section === 'retained_earnings') {
    row = equity.value
    schedKey = 'retained_earnings_dividend_schedule'
    rowAmount = equity.value.retained_earnings || 0
    title = tx('Retained Earnings — Dividend Distribution Schedule')

  } else {
    return
  }

  // Build month slots and restore existing values
  const slots = buildMonthSlots()
  const existing = row[schedKey] || []
  existing.forEach(s => {
    const slot = slots.find(sl => sl.month === s.month)
    if (slot) slot.amount = s.amount
  })

  modal.value = {
    open:      true,
    title,
    rowAmount,
    slots,
    _section:  section,
    _idx:      idx,
    _schedKey: schedKey,
  }
}

function saveModal() {
  const { _section, _idx, _schedKey, slots } = modal.value
  const nonZero = slots
    .filter(sl => (parseFloat(sl.amount) || 0) > 0)
    .map(sl => ({ month: sl.month, amount: parseFloat(sl.amount) }))

  // Write back to the correct reactive object
  function writeBack(row) {
    row[_schedKey] = nonZero
  }

  if (_section === 'lt_investments')         writeBack(ltInvestments.value[_idx])
  else if (_section === 'other_lt_assets')   writeBack(otherLtAssets.value[_idx])
  else if (_section === 'rou_assets')        writeBack(rouAssets.value[_idx])
  else if (_section === 'portfolio_performing')    writeBack(portfolio.value.performing)
  else if (_section === 'portfolio_non_performing') writeBack(portfolio.value.non_performing)
  else if (_section === 'other_debtors')     writeBack(otherDebtors.value[_idx])
  else if (_section === 'portfolio_loans')   writeBack(liabilities.value)
  else if (_section === 'lease_rent_liabilities') writeBack(leaseRentLiabilities.value[_idx])
  else if (_section === 'other_creditors')   writeBack(otherCreditors.value[_idx])
  else if (_section === 'lt_bank_loans')     writeBack(ltBankLoans.value[_idx])
  else if (_section === 'other_lt_liabilities') writeBack(otherLtLiabilities.value[_idx])
  else if (_section === 'retained_earnings') writeBack(equity.value)

  modal.value.open = false
}

function clearModal() {
  modal.value.slots.forEach(sl => { sl.amount = 0 })
}

// ── Build payload ─────────────────────────────────────────────────────────

function buildPayload() {
  return {
    as_of_date:           form.value.as_of_date || null,
    notes:                form.value.notes || null,
    cash_bank:            parseFloat(form.value.cash_bank) || 0,
    // Assets
    fixed_assets:         fixedAssets.value.map(fa => ({
      label:               fa.label === '__custom__' ? (fa.custom_label || '') : fa.label,
      gross_amount:        parseFloat(fa.gross_amount) || 0,
      accum_dep:           parseFloat(fa.accum_dep) || 0,
      monthly_dep:         parseFloat(fa.monthly_dep) || 0,
      dep_months_remaining: parseInt(fa.dep_months_remaining) || 0,
    })),
    lt_investments:       ltInvestments.value,
    other_lt_assets:      otherLtAssets.value,
    rou_assets:           rouAssets.value,
    portfolio:            portfolio.value,
    other_debtors:        otherDebtors.value,
    // Liabilities
    liabilities:          liabilities.value,
    lease_rent_liabilities: leaseRentLiabilities.value,
    other_creditors:      otherCreditors.value,
    lt_bank_loans:        ltBankLoans.value,
    other_lt_liabilities: otherLtLiabilities.value,
    // Equity
    equity:               equity.value,
    // Computed totals (for storage)
    totals: {
      total_assets:               totalAssets.value,
      total_liabilities:          totalLiabilities.value,
      total_equity:               totalEquity.value,
      total_net_fa:               totalNetFA.value,
    },
    is_balanced: isBalanced.value,
  }
}

// ── Save ──────────────────────────────────────────────────────────────────

async function doSave() {
  const xsrfCookie = document.cookie.split(';')
    .map(c => c.trim())
    .find(c => c.startsWith('XSRF-TOKEN='))
  const xsrfToken = xsrfCookie
    ? decodeURIComponent(xsrfCookie.split('=').slice(1).join('='))
    : ''

  const res = await fetch(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/opening-balance`,
    {
      method: 'POST',
      headers: {
        'Content-Type':     'application/json',
        'Accept':           'application/json',
        'X-XSRF-TOKEN':     xsrfToken,
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify(buildPayload()),
    }
  )

  const data = await res.json().catch(() => ({}))
  if (!res.ok || !data.success) {
    throw new Error(data.message || `Server error (${res.status})`)
  }
  return data
}

async function save() {
  saving.value   = true
  saveError.value = ''
  try {
    await doSave()
    if (!pageLeft) showToast({ message: tx('Opening balance saved successfully.'), type: 'success' })
  } catch (e) {
    saveError.value = e.message
  } finally {
    saving.value = false
  }
}

let unlockTimer = null
function unlock() {
  clearTimeout(unlockTimer)
  savingAndNext.value = false
}
// Back can show this page again as it was left (the browser's page cache), with its buttons locked
function onPageShow(event) {
  if (event.persisted) unlock()
}
onMounted(() => window.addEventListener('pageshow', onPageShow))
onBeforeUnmount(() => {
  clearTimeout(unlockTimer)
  window.removeEventListener('pageshow', onPageShow)
})

async function saveAndNext() {
  savingAndNext.value = true
  saveError.value     = ''
  let leaving = false   // the save worked and the browser is loading the next page: both buttons stay locked
  try {
    const data = await doSave()
    leaving = true
    window.location.href = data.redirect ||
      `/companies/${props.company.id}/financial-studies/${props.study.id}/results`
    // a load the user stopped leaves them on this page, and nothing reports it: do not stay locked for good
    unlockTimer = setTimeout(unlock, 10000)
  } catch (e) {
    saveError.value = e.message
  } finally {
    if (!leaving) savingAndNext.value = false
  }
}
</script>

<style scoped>
.ob-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.ob-page > .card,
.ob-page > .note,
.ob-page > .toolbar {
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

.ok-text {
  color: var(--green-ink);
}

.bad-text {
  color: var(--red-ink);
}

/* a statement card (assets, liabilities, equity): its title, its parts under lines, its total at the end */
.ob-card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s2);
}

.ob-card-head b {
  font-size: 16px;
}

.ob-sec {
  padding-block: var(--s3);
  border-top: 1px solid var(--line);
}

.ob-sec-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s2);
  margin-bottom: var(--s2);
}

.ob-hint {
  margin-inline-start: 6px;
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
}

.ob-item {
  margin-top: var(--s2);
  padding: var(--s3);
  border: 1px solid var(--line);
  border-radius: var(--r-md);
  background: var(--surface-2);
}

.ob-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2);
  margin-top: var(--s2);
}

.ob-item > .ob-line:first-child {
  margin-top: 0;
  margin-bottom: var(--s2);
}

.ob-label,
.ob-label-text {
  flex: 1 1 220px;
  min-width: 0;
}

.ob-label-text {
  font-size: 13.5px;
}

input.inp.ob-amount {
  flex: 0 0 176px;
  width: 176px;
  text-align: end;
}

input.inp.num-in {
  width: 100%;
  text-align: end;
}

.ob-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: var(--s3);
}

.ob-grid.wide-cols {
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
}

.ob-grid .inp {
  width: 100%;
}

.fld-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--ink);
}

.unit {
  margin-inline-start: 4px;
  color: var(--mute);
  font-weight: 500;
}

.ob-sub {
  margin-top: var(--s3);
  padding-top: var(--s3);
  border-top: 1px dashed var(--line);
}

.ob-sub-title {
  margin-bottom: var(--s2);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .06em;
  text-transform: uppercase;
}

/* a schedule button that already has a schedule */
.btn.sched-btn.is-set {
  border-color: var(--sec);
  background: var(--sec-soft);
  color: var(--sec-ink);
}

.ob-total,
.ob-foot {
  margin-top: var(--s2);
  text-align: end;
}

.ob-foot {
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.ob-check {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
}

.ob-check-sums {
  text-align: end;
}

.ob-months {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: var(--s3);
}

.btn.ob-clear {
  margin-inline-end: auto;
}
</style>
