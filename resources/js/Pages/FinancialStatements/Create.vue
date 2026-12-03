<template>
  <Head :title="tx('{v} Financial Statement — {name}', { v: isEditing ? 'Edit' : 'New', name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-statements`" class="backlink">{{ tx('← Back to Statements') }}</Link>
        <p class="eyebrow mt2">{{ tx('Financial Statements') }}</p>
        <h2>{{ isEditing ? tx('✏️ Edit Financial Statement') : tx('📄 New Financial Statement') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ company.currency }}</p>
      </div>
      <!-- where the user is, and what is filled in -->
      <nav class="actions fs-progress" :aria-label="tx('Progress')">
        <button v-for="tab in tabs" :key="tab.key" type="button" :class="{ on: activeTab === tab.key, done: completedTabs.includes(tab.key) && activeTab !== tab.key }" @click="activeTab = tab.key">
          <span v-if="completedTabs.includes(tab.key) && activeTab !== tab.key" aria-hidden="true">✓</span>
          {{ tx(tab.label) }}
        </button>
      </nav>
    </div>

    <p v-if="flash" class="note" :class="flash.type === 'success' ? 'ok' : 'bad'">{{ tx(flash.message) }}</p>

    <!-- the period and the status -->
    <section class="card fs-period">
      <h3>{{ tx('Statement Period') }}</h3>
      <div class="fs-grid4">
        <div class="fld">
          <label class="fld-label" for="fs-from">{{ tx('From *') }}</label>
          <input id="fs-from" v-model="form.period_from" type="date" class="inp" :aria-invalid="String(!!errors.period_from)" :aria-describedby="errors.period_from ? 'fs-from-error' : undefined" />
          <p v-if="errors.period_from" id="fs-from-error" class="small neg mb0">{{ errors.period_from }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="fs-to">{{ tx('To *') }}</label>
          <input id="fs-to" v-model="form.period_to" type="date" class="inp" :aria-invalid="String(!!errors.period_to)" :aria-describedby="errors.period_to ? 'fs-to-error' : undefined" />
          <p v-if="errors.period_to" id="fs-to-error" class="small neg mb0">{{ errors.period_to }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="fs-status">{{ tx('Status') }}</label>
          <select id="fs-status" v-model="form.status" class="sel">
            <option value="draft">{{ tx('Draft') }}</option>
            <option value="final">{{ tx('Final') }}</option>
          </select>
        </div>
        <div class="fld">
          <label class="fld-label" for="fs-notes">{{ tx('Notes (optional)') }}</label>
          <input id="fs-notes" v-model="form.notes" type="text" class="inp" :placeholder="tx('e.g. Audited, Unaudited…')" />
        </div>
      </div>
    </section>

    <!-- the three statements -->
    <nav class="subtabs" :aria-label="tx('Statements')">
      <button v-for="tab in tabs" :key="tab.key" type="button" :class="{ on: activeTab === tab.key }" :aria-pressed="String(activeTab === tab.key)" @click="activeTab = tab.key">
        {{ tab.icon }} {{ tx(tab.label) }}
        <span v-if="completedTabs.includes(tab.key) && activeTab !== tab.key" class="fs-done" :aria-label="tx('filled in')">✓</span>
      </button>
    </nav>

    <!-- ══════════ INCOME STATEMENT ══════════ -->
    <div v-show="activeTab === 'income'">
      <section v-for="section in incomeSections" :key="section.key" class="card fs-sec" :class="{ 'fs-auto': section.computed }">
        <div class="row fs-sec-head">
          <h3 class="mb0"><span v-if="section.computed" class="badge fs-auto-badge">{{ tx('Auto') }}</span>{{ tx(section.label) }}</h3>
          <div class="row gap2">
            <span class="fs-sec-total" :class="section.computed ? 'st-auto' : 'pos'">{{ fmt(getSectionTotal('income', section.key)) }} {{ company.currency }}</span>
            <button v-if="!section.computed" type="button" class="btn btn-line sm" @click="addLineItem('income', section.key)">{{ tx('+ Add Row') }}</button>
          </div>
        </div>
        <p v-if="section.computed" class="small st-auto fs-formula mb0"><i>{{ tx('Auto-calculated: {computedFormula}', { computedFormula: computedFormula(section) }) }}</i></p>
        <template v-else>
          <p v-if="!getSectionItems('income', section.key).length" class="mute small tc fs-empty mb0">{{ tx('No rows yet — click "+ Add Row"') }}</p>
          <div v-for="(item, idx) in getSectionItems('income', section.key)" :key="idx" class="fs-line">
            <input v-model="item.label" type="text" class="inp fs-label" :placeholder="tx('Description (e.g. Interest Income — Leasing)')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="item.amount" type="number" min="0" step="0.01" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="removeLineItem('income', section.key, idx)">✕</button>
          </div>
        </template>
      </section>
      <div class="row fs-nav end-only">
        <button type="button" class="btn" @click="activeTab = 'balance_sheet'">{{ tx('Next: Balance Sheet →') }}</button>
      </div>
    </div>

    <!-- ══════════ BALANCE SHEET ══════════ -->
    <div v-show="activeTab === 'balance_sheet'">

      <p v-if="bsCheckDiff !== null" class="note fs-balance" :class="bsCheckDiff < 1 ? 'ok' : 'bad'">
        <span aria-hidden="true">{{ bsCheckDiff < 1 ? '✅' : '⚠️' }}</span>
        <span v-if="bsCheckDiff < 1">{{ tx('Balance sheet is balanced — Total Assets = Total Liabilities & Equity') }}</span>
        <span v-else>{{ tx('Out of balance by') }} <strong>{{ fmt(bsCheckDiff) }} {{ company.currency }}</strong>{{ tx('. Total Assets must equal Total Liabilities + Equity.') }}</span>
      </p>

      <!-- ════ ASSETS ════ -->
      <section class="card fs-block">
        <div class="row fs-block-head"><span>{{ tx('📦 ASSETS') }}</span> <span class="pos">{{ fmt(totalAssets) }} {{ company.currency }}</span></div>

        <!-- 1. fixed assets -->
        <div class="fs-sub tone-blue">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Fixed Assets') }}</span>
            <div class="row gap2">
              <span class="mute small">{{ tx('Net FA: {fmt} {currency}', { fmt: fmt(totalNetFA), currency: company.currency }) }}</span>
              <button type="button" class="btn btn-line sm" @click="addFixedAsset">{{ tx('+ Add Asset') }}</button>
            </div>
          </div>
          <p v-if="!fixedAssets.length" class="mute small tc mb0">{{ tx('No fixed assets yet — click + Add Asset') }}</p>
          <div v-for="(fa, idx) in fixedAssets" :key="idx" class="fs-item">
            <div class="fs-line">
              <input v-model="fa.label" type="text" class="inp fs-label" :placeholder="tx('Asset name (e.g. Computers, Vehicles)')" :aria-label="tx('Asset name')" />
              <button type="button" class="fs-x" :aria-label="tx('Remove asset')" :title="tx('Remove asset')" @click="fixedAssets.splice(idx, 1)">✕</button>
            </div>
            <div class="fs-grid4">
              <div class="fld"><label class="fld-label" :for="`fa-${idx}-gross`">{{ tx('Gross Fixed Assets') }}</label><input :id="`fa-${idx}-gross`" v-model.number="fa.gross_amount" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" :for="`fa-${idx}-dep`">{{ tx('Accumulated Dep.') }}</label><input :id="`fa-${idx}-dep`" v-model.number="fa.accum_dep" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" :for="`fa-${idx}-monthly`">{{ tx('Monthly Dep. Amount') }}</label><input :id="`fa-${idx}-monthly`" v-model.number="fa.monthly_dep" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" :for="`fa-${idx}-months`">{{ tx('Remaining Dep. Months') }}</label><input :id="`fa-${idx}-months`" v-model.number="fa.dep_months_remaining" type="number" min="0" class="inp" placeholder="0" /></div>
            </div>
            <p class="mute small mb0 mt2">{{ tx('Net Fixed Assets:') }} <strong class="fs-ink">{{ fmt((fa.gross_amount||0)-(fa.accum_dep||0)) }}</strong></p>
          </div>
          <p v-if="fixedAssets.length" class="mute small right mb0">{{ tx('Total Net Fixed Assets:') }} <strong class="fs-ink">{{ fmt(totalNetFA) }}</strong></p>
        </div>

        <!-- 2. long-term investments -->
        <div class="fs-sub tone-violet">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Long-Term Investments') }} <span class="badge">{{ tx('Affects B/S & P&L') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(ltInvestments)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addLtInvestment">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!ltInvestments.length" class="mute small tc mb0">{{ tx('No long-term investments yet') }}</p>
          <div v-for="(row, idx) in ltInvestments" :key="idx" class="fs-item">
            <div class="fs-line">
              <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('Investment name (e.g. Equity in XYZ Co.)')" :aria-label="tx('Investment name')" />
              <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
              <button type="button" class="fs-x" :aria-label="tx('Remove investment')" :title="tx('Remove investment')" @click="ltInvestments.splice(idx, 1)">✕</button>
            </div>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: row.settlement_schedule?.length }" @click="openModal('settlement', 'lt_investments', idx)">{{ tx('📅 Settlement Schedule') }} <span v-if="row.settlement_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span></button>
              <button type="button" class="btn btn-line sm fs-sched tone-amber" :class="{ on: row.dividends_schedule?.length }" @click="openModal('dividends', 'lt_investments', idx)">{{ tx('💰 Dividends Schedule') }} <span v-if="row.dividends_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.dividends_schedule)) }})</span></button>
            </div>
          </div>
        </div>

        <!-- 3. other long-term assets -->
        <div class="fs-sub">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Other Long-Term Assets') }} <span class="badge b-green">{{ tx('Affects B/S') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(otherLtAssets)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addOtherLtAsset">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!otherLtAssets.length" class="mute small tc mb0">{{ tx('No other long-term assets') }}</p>
          <div v-for="(row, idx) in otherLtAssets" :key="idx" class="fs-line">
            <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('e.g. Long-term Deposits, Goodwill')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: row.settlement_schedule?.length }" @click="openModal('settlement', 'other_lt_assets', idx)">{{ tx('📅 Settlement') }} <span v-if="row.settlement_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span></button>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="otherLtAssets.splice(idx, 1)">✕</button>
          </div>
        </div>

        <!-- 4. right of use assets -->
        <div class="fs-sub tone-amber">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Right of Use Assets (IFRS 16)') }} <span class="badge b-amber">{{ tx('Affects B/S') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(rouAssets)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addRouAsset">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!rouAssets.length" class="mute small tc mb0">{{ tx('No right-of-use assets') }}</p>
          <div v-for="(row, idx) in rouAssets" :key="idx" class="fs-line">
            <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('e.g. Office Lease — Cairo HQ')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="btn btn-line sm fs-sched tone-amber" :class="{ on: row.settlement_schedule?.length }" @click="openModal('settlement', 'rou_assets', idx)">{{ tx('📅 Settlement') }} <span v-if="row.settlement_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span></button>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="rouAssets.splice(idx, 1)">✕</button>
          </div>
        </div>

        <!-- 5. portfolio outstanding -->
        <div class="fs-sub tone-cyan">
          <div class="fs-sub-head">
            <span class="fs-sub-title">{{ tx('Portfolio Outstanding') }}</span>
            <p class="mute small mb0">{{ tx('Enter gross outstanding per bucket. ECL Reserve is deducted from Total Assets automatically.') }}</p>
          </div>
          <div class="fs-bucket tone-green">
            <p class="fs-bucket-title">{{ tx('Performing Portfolio') }}</p>
            <div class="fs-grid3">
              <div class="fld"><label class="fld-label" for="pf-amount">{{ tx('Outstanding Amount') }}</label><input id="pf-amount" v-model.number="portfolio.performing.amount" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" for="pf-ecl">{{ tx('ECL Amount') }} <span class="fs-hint" :title="tx('Enter as positive — auto-deducted from Total Assets')">{{ tx('↓ auto-deducted') }}</span></label><input id="pf-ecl" v-model.number="portfolio.performing.ecl_amount" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" for="pf-rate">{{ tx('ECL Rate (%)') }}</label><input id="pf-rate" v-model.number="portfolio.performing.ecl_rate" type="number" min="0" step="0.01" class="inp" placeholder="0.00" /></div>
            </div>
            <div class="row gap2 mt2">
              <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: portfolio.performing.principal_schedule?.length }" @click="openModal('settlement', 'portfolio_performing', 'principal')">{{ tx('📅 Principal Collections') }} <span v-if="portfolio.performing.principal_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(portfolio.performing.principal_schedule)) }})</span></button>
              <button type="button" class="btn btn-line sm fs-sched tone-amber" :class="{ on: portfolio.performing.interest_schedule?.length }" @click="openModal('settlement', 'portfolio_performing', 'interest')">{{ tx('💰 Interest Collections') }} <span v-if="portfolio.performing.interest_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(portfolio.performing.interest_schedule)) }})</span></button>
            </div>
          </div>
          <div class="fs-bucket tone-red">
            <p class="fs-bucket-title">{{ tx('Non-Performing Portfolio') }}</p>
            <div class="fs-grid3">
              <div class="fld"><label class="fld-label" for="npl-amount">{{ tx('Outstanding Amount') }}</label><input id="npl-amount" v-model.number="portfolio.non_performing.amount" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" for="npl-ecl">{{ tx('ECL Amount') }} <span class="fs-hint" :title="tx('Enter as positive — auto-deducted from Total Assets')">{{ tx('↓ auto-deducted') }}</span></label><input id="npl-ecl" v-model.number="portfolio.non_performing.ecl_amount" type="number" min="0" class="inp" placeholder="0" /></div>
              <div class="fld"><label class="fld-label" for="npl-rate">{{ tx('ECL Rate (%)') }}</label><input id="npl-rate" v-model.number="portfolio.non_performing.ecl_rate" type="number" min="0" step="0.01" class="inp" placeholder="0.00" /></div>
            </div>
            <div class="row gap2 mt2">
              <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: portfolio.non_performing.principal_schedule?.length }" @click="openModal('settlement', 'portfolio_non_performing', 'principal')">{{ tx('📅 Principal Collections') }} <span v-if="portfolio.non_performing.principal_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(portfolio.non_performing.principal_schedule)) }})</span></button>
              <button type="button" class="btn btn-line sm fs-sched tone-amber" :class="{ on: portfolio.non_performing.interest_schedule?.length }" @click="openModal('settlement', 'portfolio_non_performing', 'interest')">{{ tx('💰 Interest Collections') }} <span v-if="portfolio.non_performing.interest_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(portfolio.non_performing.interest_schedule)) }})</span></button>
            </div>
          </div>
        </div>

        <!-- 6. other debtors -->
        <div class="fs-sub">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Other Debtors') }} <span class="badge b-green">{{ tx('Affects B/S') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(otherDebtors)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addOtherDebtor">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!otherDebtors.length" class="mute small tc mb0">{{ tx('No other debtors') }}</p>
          <div v-for="(row, idx) in otherDebtors" :key="idx" class="fs-line">
            <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('e.g. Staff Loans, Prepayments')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: row.settlement_schedule?.length }" @click="openModal('settlement', 'other_debtors', idx)">{{ tx('📅 Settlement') }} <span v-if="row.settlement_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span></button>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="otherDebtors.splice(idx, 1)">✕</button>
          </div>
        </div>

        <!-- 7. cash and banks -->
        <div class="fs-sub tone-cyan">
          <div class="fs-sub-head"><span class="fs-sub-title">{{ tx('Cash & Banks') }}</span></div>
          <div class="fs-line">
            <label class="fs-label fs-ink" for="fs-cash">{{ tx('Cash & Bank Balances') }}</label>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="fs-cash" v-model.number="cashBanks" type="number" min="0" class="inp" placeholder="0" /></span>
          </div>
        </div>

        <div class="fs-block-foot">{{ tx('Total Assets:') }} <strong class="fs-ink">{{ fmt(totalAssets) }} {{ company.currency }}</strong></div>
      </section>

      <!-- ════ LIABILITIES ════ -->
      <section class="card fs-block">
        <div class="row fs-block-head"><span>{{ tx('⚖️ LIABILITIES') }}</span> <span class="neg">{{ fmt(totalLiabilities) }} {{ company.currency }}</span></div>

        <!-- portfolio funding loans -->
        <div class="fs-sub tone-cyan">
          <div class="fs-sub-head"><span class="fs-sub-title">{{ tx('Portfolio Funding Loans') }} <span class="badge">{{ tx('Affects B/S & P&L') }}</span></span></div>
          <div class="fs-line">
            <label class="fs-label fs-ink" for="fs-funding">{{ tx('Bank Loans to Portfolio (Outstanding)') }}</label>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="fs-funding" v-model.number="fundingLoans.amount" type="number" min="0" class="inp" placeholder="0" /></span>
          </div>
          <div class="row gap2">
            <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: fundingLoans.principal_schedule?.length }" @click="openModal('settlement', 'funding_loans', 'principal')">{{ tx('📅 Principal Repayment Schedule') }} <span v-if="fundingLoans.principal_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(fundingLoans.principal_schedule)) }})</span></button>
            <button type="button" class="btn btn-line sm fs-sched tone-amber" :class="{ on: fundingLoans.interest_schedule?.length }" @click="openModal('settlement', 'funding_loans', 'interest')">{{ tx('💰 Interest Payment Schedule') }} <span v-if="fundingLoans.interest_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(fundingLoans.interest_schedule)) }})</span></button>
          </div>
        </div>

        <!-- lease rent liabilities -->
        <div class="fs-sub tone-amber">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Lease Rent Liabilities (IFRS 16)') }} <span class="badge b-amber">{{ tx('Affects B/S & P&L') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(leaseRentLiabilities)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addLeaseRentLiability">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!leaseRentLiabilities.length" class="mute small tc mb0">{{ tx('No lease rent liabilities') }}</p>
          <div v-for="(row, idx) in leaseRentLiabilities" :key="idx" class="fs-item">
            <div class="fs-line">
              <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('Lease name (e.g. HQ Office Lease)')" :aria-label="tx('Lease name')" />
              <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
              <button type="button" class="fs-x" :aria-label="tx('Remove lease')" :title="tx('Remove lease')" @click="leaseRentLiabilities.splice(idx, 1)">✕</button>
            </div>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm fs-sched tone-amber" :class="{ on: row.rent_schedule?.length }" @click="openModal('settlement', 'lease_rent_liabilities', idx)">{{ tx('📅 Rent Payment Schedule') }} <span v-if="row.rent_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.rent_schedule)) }})</span></button>
              <button type="button" class="btn btn-line sm fs-sched tone-violet" :class="{ on: row.interest_schedule?.length }" @click="openModal('interest', 'lease_rent_liabilities', idx)">{{ tx('💰 Interest Payment Schedule') }} <span v-if="row.interest_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span></button>
            </div>
          </div>
        </div>

        <!-- other creditors -->
        <div class="fs-sub">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Other Creditors & Accruals') }} <span class="badge b-green">{{ tx('Affects B/S') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(otherCreditors)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addOtherCreditor">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!otherCreditors.length" class="mute small tc mb0">{{ tx('No other creditors') }}</p>
          <div v-for="(row, idx) in otherCreditors" :key="idx" class="fs-line">
            <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('e.g. Accrued Expenses, Tax Payable')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: row.settlement_schedule?.length }" @click="openModal('settlement', 'other_creditors', idx)">{{ tx('📅 Settlement') }} <span v-if="row.settlement_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span></button>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="otherCreditors.splice(idx, 1)">✕</button>
          </div>
        </div>

        <!-- long-term bank loans -->
        <div class="fs-sub tone-blue">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Long-Term Bank Loans') }} <span class="badge">{{ tx('Affects B/S & P&L') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(ltBankLoans)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addLtBankLoan">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!ltBankLoans.length" class="mute small tc mb0">{{ tx('No long-term bank loans') }}</p>
          <div v-for="(row, idx) in ltBankLoans" :key="idx" class="fs-item">
            <div class="fs-line">
              <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('Loan name (e.g. Bank Misr Term Loan)')" :aria-label="tx('Loan name')" />
              <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
              <button type="button" class="fs-x" :aria-label="tx('Remove loan')" :title="tx('Remove loan')" @click="ltBankLoans.splice(idx, 1)">✕</button>
            </div>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: row.installment_schedule?.length }" @click="openModal('installment', 'lt_bank_loans', idx)">{{ tx('📅 Installment Payment Schedule') }} <span v-if="row.installment_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.installment_schedule)) }})</span></button>
              <button type="button" class="btn btn-line sm fs-sched tone-violet" :class="{ on: row.interest_schedule?.length }" @click="openModal('interest', 'lt_bank_loans', idx)">{{ tx('💰 Interest Payment Schedule') }} <span v-if="row.interest_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span></button>
            </div>
          </div>
        </div>

        <!-- other long-term liabilities -->
        <div class="fs-sub">
          <div class="row fs-sub-head">
            <span class="fs-sub-title">{{ tx('Other Long-Term Liabilities') }} <span class="badge b-green">{{ tx('Affects B/S') }}</span></span>
            <div class="row gap2">
              <span class="mute small">{{ fmt(sectionTotal(otherLtLiabilities)) }} {{ company.currency }}</span>
              <button type="button" class="btn btn-line sm" @click="addOtherLtLiability">{{ tx('+ Add') }}</button>
            </div>
          </div>
          <p v-if="!otherLtLiabilities.length" class="mute small tc mb0">{{ tx('No other long-term liabilities') }}</p>
          <div v-for="(row, idx) in otherLtLiabilities" :key="idx" class="fs-line">
            <input v-model="row.label" type="text" class="inp fs-label" :placeholder="tx('e.g. Deferred Tax Liability')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="row.amount" type="number" min="0" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="btn btn-line sm fs-sched tone-cyan" :class="{ on: row.settlement_schedule?.length }" @click="openModal('settlement', 'other_lt_liabilities', idx)">{{ tx('📅 Settlement') }} <span v-if="row.settlement_schedule?.length" class="fs-sched-total">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span></button>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="otherLtLiabilities.splice(idx, 1)">✕</button>
          </div>
        </div>

        <div class="fs-block-foot">{{ tx('Total Liabilities:') }} <strong class="neg">{{ fmt(totalLiabilities) }} {{ company.currency }}</strong></div>
      </section>

      <!-- ════ SHAREHOLDERS' EQUITY ════ -->
      <section class="card fs-block">
        <div class="row fs-block-head"><span>{{ tx('🏛 SHAREHOLDERS\' EQUITY') }}</span> <span class="st-auto">{{ fmt(totalEquity) }} {{ company.currency }}</span></div>
        <div class="fs-sub">
          <div class="fs-eq">
            <div><label class="fs-ink" for="eq-capital">{{ tx('Paid-up Capital') }}</label><p class="mute small mb0">{{ tx('Registered share capital as per Commercial Register') }}</p></div>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="eq-capital" v-model.number="equityData.paid_up_capital" type="number" min="0" class="inp" placeholder="0" /></span>
          </div>
          <div class="fs-eq">
            <div><label class="fs-ink" for="eq-legal">{{ tx('Legal Reserve (Carried Forward)') }}</label><p class="mute small mb0">{{ tx('Pre-existing balance from prior periods') }}</p></div>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="eq-legal" v-model.number="equityData.legal_reserve" type="number" min="0" class="inp" placeholder="0" /></span>
          </div>
          <div class="fs-eq">
            <div><label class="fs-ink" for="eq-fra">{{ tx('FRA Reserve') }}</label><p class="mute small mb0">{{ tx('Financial Regulatory Authority required reserve') }}</p></div>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="eq-fra" v-model.number="equityData.fra_reserve" type="number" min="0" class="inp" placeholder="0" /></span>
          </div>
          <div class="fs-eq">
            <div><label class="fs-ink" for="eq-general">{{ tx('General Reserve') }}</label><p class="mute small mb0">{{ tx('Board-approved discretionary reserve') }}</p></div>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="eq-general" v-model.number="equityData.general_reserve" type="number" min="0" class="inp" placeholder="0" /></span>
          </div>
          <div class="fs-eq">
            <div><label class="fs-ink" for="eq-retained">{{ tx('Retained Earnings (Carried Forward)') }}</label><p class="mute small mb0">{{ tx('Cumulative profits from prior periods (can be negative)') }}</p></div>
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input id="eq-retained" v-model.number="equityData.retained_earnings" type="number" class="inp" placeholder="0" /></span>
          </div>
        </div>
        <div class="fs-block-foot">{{ tx('Total Equity:') }} <strong class="st-auto">{{ fmt(totalEquity) }} {{ company.currency }}</strong></div>
      </section>

      <!-- the balance check -->
      <div class="note fs-check" :class="(bsCheckDiff ?? 1) < 1 ? 'ok' : 'bad'">
        <div class="row gap2">
          <span class="fs-check-icon" aria-hidden="true">{{ (bsCheckDiff ?? 1) < 1 ? '✅' : '⚠️' }}</span>
          <div>
            <strong>{{ (bsCheckDiff ?? 1) < 1 ? tx('Balance sheet is balanced') : tx('Balance sheet does not balance') }}</strong>
            <p class="small mb0">
              <template v-if="(bsCheckDiff ?? 1) < 1">{{ tx('Total Assets = Total Liabilities + Equity') }}</template>
              <template v-else>{{ tx('Difference: {fmt} {currency} — please check your figures', { fmt: fmt(bsCheckDiff), currency: company.currency }) }}</template>
            </p>
          </div>
        </div>
        <div class="small fs-check-figs">
          <div>{{ tx('Assets:') }} <strong>{{ fmt(totalAssets) }}</strong></div>
          <div>{{ tx('L + E:') }} <strong>{{ fmt(totalLiabilities + totalEquity) }}</strong></div>
        </div>
      </div>

      <div class="row fs-nav">
        <button type="button" class="btn btn-line" @click="activeTab = 'income'">{{ tx('← Back') }}</button>
        <button type="button" class="btn" @click="activeTab = 'cashflow'">{{ tx('Next: Cash Flow →') }}</button>
      </div>
    </div>

    <!-- ══════════ CASH FLOW ══════════ -->
    <div v-show="activeTab === 'cashflow'">
      <section v-for="section in cashflowSections" :key="section.key" class="card fs-sec" :class="{ 'fs-auto': section.computed }">
        <div class="row fs-sec-head">
          <h3 class="mb0"><span v-if="section.computed" class="badge fs-auto-badge">{{ tx('Auto') }}</span>{{ tx(section.label) }}</h3>
          <div class="row gap2">
            <span class="fs-sec-total" :class="section.computed ? 'st-auto' : 'pos'">{{ fmt(getSectionTotal('cashflow', section.key)) }} {{ company.currency }}</span>
            <button v-if="!section.computed" type="button" class="btn btn-line sm" @click="addLineItem('cashflow', section.key)">{{ tx('+ Add Row') }}</button>
          </div>
        </div>
        <p v-if="section.computed" class="small st-auto fs-formula mb0"><i>{{ tx('Auto-calculated: {computedFormula}', { computedFormula: computedFormula(section) }) }}</i></p>
        <template v-else>
          <p v-if="!getSectionItems('cashflow', section.key).length" class="mute small tc fs-empty mb0">{{ tx('No rows yet — click "+ Add Row"') }}</p>
          <div v-for="(item, idx) in getSectionItems('cashflow', section.key)" :key="idx" class="fs-line">
            <input v-model="item.label" type="text" class="inp fs-label" :placeholder="tx('Description (e.g. Collections from Customers)')" :aria-label="tx('Description')" />
            <span class="fs-amt"><span class="fs-cur" aria-hidden="true">{{ company.currency }}</span><input v-model.number="item.amount" type="number" step="0.01" class="inp" placeholder="0" :aria-label="tx('Amount ({currency})', { currency: company.currency })" /></span>
            <button type="button" class="fs-x" :aria-label="tx('Remove row')" :title="tx('Remove row')" @click="removeLineItem('cashflow', section.key, idx)">✕</button>
          </div>
        </template>
      </section>
      <div class="row fs-nav">
        <button type="button" class="btn btn-line" @click="activeTab = 'balance_sheet'">{{ tx('← Back') }}</button>
        <button type="button" class="btn" :disabled="saving" @click="submitForm">{{ saving ? tx('Saving...') : (isEditing ? tx('Update Statement') : tx('Save Statement')) }}</button>
      </div>
    </div>

    <!-- the schedule of one balance -->
    <ZvModal :open="modal.open" :title="tx(modal.title)" wide dismiss="none" @close="modal.open = false">
      <p class="small mute">
        {{ tx('Balance:') }} <strong class="fs-ink">{{ fmt(modal.rowAmount) }} {{ company.currency }}</strong>
        {{ tx('· Scheduled:') }} <strong class="fs-scheduled" :class="scheduledMatchesBalance ? 'pos' : 't-amber'">{{ fmt(modalScheduledTotal) }} {{ company.currency }}</strong>
      </p>
      <div class="fs-months">
        <div v-for="(slot, i) in modal.slots" :key="i" class="fld">
          <label class="fld-label" :for="`fs-slot-${i}`">{{ slot.display ?? slot.month }}</label>
          <input :id="`fs-slot-${i}`" v-model.number="slot.amount" type="number" min="0" class="inp" placeholder="0" />
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line sm fs-clear" @click="clearModal">{{ tx('Clear All') }}</button>
        <button type="button" class="btn btn-line" @click="modal.open = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="saveModal">{{ tx('Save Schedule') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:          Object,
  statement:        Object,   // present when editing
  existingSections: Array,    // present when editing — includes schedule_data
  incomeSections:   Array,
  balanceSections:  Array,
  cashflowSections: Array,
})

const isEditing = computed(() => !!props.statement)
const saving    = ref(false)
const errors    = ref({})
const flash     = ref(null)
const activeTab = ref('income')

const tabs = [
  { key: 'income',        label: tx('Income Statement'), icon: '📊' },
  { key: 'balance_sheet', label: tx('Balance Sheet'),    icon: '⚖️' },
  { key: 'cashflow',      label: tx('Cash Flow'),        icon: '💧' },
]

// ── FORM HEADER ──
const form = ref({
  period_from: props.statement?.period_from ?? '',
  period_to:   props.statement?.period_to   ?? '',
  status:      props.statement?.status      ?? 'draft',
  notes:       props.statement?.notes       ?? '',
})

// ── INCOME & CASHFLOW LINE ITEMS (simple label/amount arrays) ──
const lineItems = ref({ income: {}, cashflow: {} })

function initSimpleSections() {
  props.incomeSections?.forEach(s => { if (!s.computed) lineItems.value.income[s.key] = [] })
  props.cashflowSections?.forEach(s => { if (!s.computed) lineItems.value.cashflow[s.key] = [] })
}

// ── BALANCE SHEET STATE (structured like OB) ──
const fixedAssets         = ref([])
const ltInvestments       = ref([])
const otherLtAssets       = ref([])
const rouAssets           = ref([])
const portfolio           = ref({
  performing:     { amount: 0, ecl_amount: 0, ecl_rate: 0, principal_schedule: [], interest_schedule: [] },
  non_performing: { amount: 0, ecl_amount: 0, ecl_rate: 0, principal_schedule: [], interest_schedule: [] },
})
const otherDebtors        = ref([])
const cashBanks           = ref(0)
const fundingLoans        = ref({ amount: 0, principal_schedule: [], interest_schedule: [] })
const leaseRentLiabilities= ref([])
const otherCreditors      = ref([])
const ltBankLoans         = ref([])
const otherLtLiabilities  = ref([])
const equityData          = ref({ paid_up_capital: 0, legal_reserve: 0, fra_reserve: 0, general_reserve: 0, retained_earnings: 0 })

// ── ADD FUNCTIONS ──
function addFixedAsset()          { fixedAssets.value.push({ label: '', gross_amount: 0, accum_dep: 0, monthly_dep: 0, dep_months_remaining: 0 }) }
function addLtInvestment()        { ltInvestments.value.push({ label: '', amount: 0, settlement_schedule: [], dividends_schedule: [] }) }
function addOtherLtAsset()        { otherLtAssets.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addRouAsset()            { rouAssets.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addOtherDebtor()         { otherDebtors.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addLeaseRentLiability()  { leaseRentLiabilities.value.push({ label: '', amount: 0, rent_schedule: [], interest_schedule: [] }) }
function addOtherCreditor()       { otherCreditors.value.push({ label: '', amount: 0, settlement_schedule: [] }) }
function addLtBankLoan()          { ltBankLoans.value.push({ label: '', amount: 0, installment_schedule: [], interest_schedule: [] }) }
function addOtherLtLiability()    { otherLtLiabilities.value.push({ label: '', amount: 0, settlement_schedule: [] }) }

// ── POPULATE FROM EXISTING (edit mode) ──
function populateFromExisting() {
  if (!props.existingSections) return
  props.existingSections.forEach(sec => {
    const sd = sec.schedule_data ?? {}
    if (sec.statement_type === 'income' || sec.statement_type === 'cashflow') {
      if (!sec.is_computed && sec.line_items?.length) {
        lineItems.value[sec.statement_type][sec.section_key] = sec.line_items.map(li => ({
          id: li.id, label: li.label, amount: li.amount,
        }))
      }
      return
    }
    // Balance sheet sections
    switch (sec.section_key) {
      case 'gross_fixed_assets':
      case 'accumulated_depreciation':
        // FA rows stored as line items with extra fields in schedule_data
        if (sec.line_items?.length) {
          sec.line_items.forEach((li, i) => {
            const extra = (sd.rows ?? [])[i] ?? {}
            if (!fixedAssets.value[i]) fixedAssets.value[i] = {}
            Object.assign(fixedAssets.value[i], {
              label:               li.label,
              gross_amount:        sec.section_key === 'gross_fixed_assets'       ? li.amount : (fixedAssets.value[i]?.gross_amount ?? 0),
              accum_dep:           sec.section_key === 'accumulated_depreciation'  ? li.amount : (fixedAssets.value[i]?.accum_dep    ?? 0),
              monthly_dep:         extra.monthly_dep         ?? fixedAssets.value[i]?.monthly_dep         ?? 0,
              dep_months_remaining:extra.dep_months_remaining ?? fixedAssets.value[i]?.dep_months_remaining ?? 0,
            })
          })
        }
        break
      case 'lt_investments':
        ltInvestments.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          settlement_schedule: (sd.rows?.[i]?.settlement_schedule) ?? [],
          dividends_schedule:  (sd.rows?.[i]?.dividends_schedule)  ?? [],
        })) ?? []
        break
      case 'other_lt_assets':
        otherLtAssets.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          settlement_schedule: (sd.rows?.[i]?.settlement_schedule) ?? [],
        })) ?? []
        break
      case 'rou_assets':
        rouAssets.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          settlement_schedule: (sd.rows?.[i]?.settlement_schedule) ?? [],
        })) ?? []
        break
      case 'portfolio_performing':
        if (sec.line_items?.[0]) {
          portfolio.value.performing.amount   = sec.line_items[0].amount
          portfolio.value.performing.ecl_amount = sd.ecl_amount ?? 0
          portfolio.value.performing.ecl_rate   = sd.ecl_rate   ?? 0
          portfolio.value.performing.principal_schedule = sd.principal_schedule ?? []
          portfolio.value.performing.interest_schedule  = sd.interest_schedule  ?? []
        }
        break
      case 'portfolio_non_performing':
        if (sec.line_items?.[0]) {
          portfolio.value.non_performing.amount   = sec.line_items[0].amount
          portfolio.value.non_performing.ecl_amount = sd.ecl_amount ?? 0
          portfolio.value.non_performing.ecl_rate   = sd.ecl_rate   ?? 0
          portfolio.value.non_performing.principal_schedule = sd.principal_schedule ?? []
          portfolio.value.non_performing.interest_schedule  = sd.interest_schedule  ?? []
        }
        break
      case 'other_debtors':
        otherDebtors.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          settlement_schedule: (sd.rows?.[i]?.settlement_schedule) ?? [],
        })) ?? []
        break
      case 'cash_banks':
        cashBanks.value = sec.line_items?.[0]?.amount ?? 0
        break
      case 'funding_loans':
        fundingLoans.value.amount             = sec.line_items?.[0]?.amount ?? 0
        fundingLoans.value.principal_schedule = sd.principal_schedule ?? []
        fundingLoans.value.interest_schedule  = sd.interest_schedule  ?? []
        break
      case 'lease_rent_liabilities':
        leaseRentLiabilities.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          rent_schedule:     (sd.rows?.[i]?.rent_schedule)     ?? [],
          interest_schedule: (sd.rows?.[i]?.interest_schedule) ?? [],
        })) ?? []
        break
      case 'other_creditors':
        otherCreditors.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          settlement_schedule: (sd.rows?.[i]?.settlement_schedule) ?? [],
        })) ?? []
        break
      case 'lt_bank_loans':
        ltBankLoans.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          installment_schedule: (sd.rows?.[i]?.installment_schedule) ?? [],
          interest_schedule:    (sd.rows?.[i]?.interest_schedule)    ?? [],
        })) ?? []
        break
      case 'other_lt_liabilities':
        otherLtLiabilities.value = sec.line_items?.map((li, i) => ({
          label: li.label, amount: li.amount,
          settlement_schedule: (sd.rows?.[i]?.settlement_schedule) ?? [],
        })) ?? []
        break
      case 'paid_up_capital':    equityData.value.paid_up_capital   = sec.line_items?.[0]?.amount ?? 0; break
      case 'legal_reserve':      equityData.value.legal_reserve     = sec.line_items?.[0]?.amount ?? 0; break
      case 'fra_reserve':        equityData.value.fra_reserve       = sec.line_items?.[0]?.amount ?? 0; break
      case 'general_reserve':    equityData.value.general_reserve   = sec.line_items?.[0]?.amount ?? 0; break
      case 'retained_earnings':  equityData.value.retained_earnings = sec.line_items?.[0]?.amount ?? 0; break
    }
  })
}

initSimpleSections()
populateFromExisting()

// ── INCOME/CASHFLOW HELPERS ──
function getSectionItems(type, key) { return lineItems.value[type]?.[key] ?? [] }
function addLineItem(type, key) {
  if (!lineItems.value[type][key]) lineItems.value[type][key] = []
  lineItems.value[type][key].push({ label: '', amount: 0 })
}
function removeLineItem(type, key, idx) { lineItems.value[type][key].splice(idx, 1) }

// ── TOTALS ──
const totalNetFA = computed(() =>
  fixedAssets.value.reduce((s, fa) => s + ((parseFloat(fa.gross_amount)||0) - (parseFloat(fa.accum_dep)||0)), 0)
)
const totalAssets = computed(() =>
  totalNetFA.value +
  sectionTotal(ltInvestments.value) +
  sectionTotal(otherLtAssets.value) +
  sectionTotal(rouAssets.value) +
  (parseFloat(portfolio.value.performing.amount)||0) +
  (parseFloat(portfolio.value.non_performing.amount)||0) -
  (parseFloat(portfolio.value.performing.ecl_amount)||0) -
  (parseFloat(portfolio.value.non_performing.ecl_amount)||0) +
  sectionTotal(otherDebtors.value) +
  (parseFloat(cashBanks.value)||0)
)
const totalLiabilities = computed(() =>
  (parseFloat(fundingLoans.value.amount)||0) +
  sectionTotal(leaseRentLiabilities.value) +
  sectionTotal(otherCreditors.value) +
  sectionTotal(ltBankLoans.value) +
  sectionTotal(otherLtLiabilities.value)
)
const totalEquity = computed(() =>
  (parseFloat(equityData.value.paid_up_capital)||0) +
  (parseFloat(equityData.value.legal_reserve)||0) +
  (parseFloat(equityData.value.fra_reserve)||0) +
  (parseFloat(equityData.value.general_reserve)||0) +
  (parseFloat(equityData.value.retained_earnings)||0)
)
const bsCheckDiff = computed(() => {
  const ta  = totalAssets.value
  const tle = totalLiabilities.value + totalEquity.value
  if (ta === 0 && tle === 0) return null
  return Math.abs(ta - tle)
})

// income/cashflow computed totals
const allTotals = computed(() => {
  const t = {}
  const allSecs = [
    ...props.incomeSections.map(s => ({ ...s, type: 'income' })),
    ...props.cashflowSections.map(s => ({ ...s, type: 'cashflow' })),
  ]
  allSecs.forEach(s => {
    if (!s.computed) {
      const items = lineItems.value[s.type]?.[s.key] ?? []
      t[s.key] = items.reduce((sum, li) => sum + (parseFloat(li.amount)||0), 0)
    }
  })
  for (let pass = 0; pass < 5; pass++) {
    allSecs.forEach(s => {
      if (s.computed && s.from) {
        let result = 0, allResolved = true
        s.from.forEach(p => { if (t[p.key] === undefined) { allResolved = false; return } result += t[p.key] * p.sign })
        if (allResolved) t[s.key] = result
      }
    })
  }
  // Also inject BS totals for formula use
  t['total_assets']            = totalAssets.value
  t['total_liabilities']       = totalLiabilities.value
  t['total_equity']            = totalEquity.value
  t['total_liabilities_equity']= totalLiabilities.value + totalEquity.value
  return t
})
function getSectionTotal(type, key) { return allTotals.value[key] ?? 0 }

const completedTabs = computed(() => {
  const done = []
  if (props.incomeSections.some(s => !s.computed && (lineItems.value.income[s.key]?.length ?? 0) > 0)) done.push('income')
  if (fixedAssets.value.length || ltInvestments.value.length || rouAssets.value.length ||
      portfolio.value.performing.amount > 0 || portfolio.value.non_performing.amount > 0 ||
      cashBanks.value > 0 || fundingLoans.value.amount > 0 || equityData.value.paid_up_capital > 0)
    done.push('balance_sheet')
  if (props.cashflowSections.some(s => !s.computed && (lineItems.value.cashflow[s.key]?.length ?? 0) > 0)) done.push('cashflow')
  return done
})

function computedFormula(section) {
  if (!section.from) return ''
  return section.from.map(p => `${p.sign > 0 ? '+' : '−'} ${p.key.replace(/_/g,' ')}`).join('  ').replace(/^\+ /, '')
}

// ── HELPERS ──
function sectionTotal(arr) { return (arr||[]).reduce((s,r) => s + (parseFloat(r.amount)||0), 0) }
function scheduleTotal(sched) { return (sched||[]).reduce((s,sl) => s + (parseFloat(sl.amount)||0), 0) }

// ── MONTH SLOTS — use period_to + 12 months forward ──
function buildMonthSlots() {
  const slots = []
  const base  = form.value.period_to ? new Date(form.value.period_to) : new Date()
  base.setDate(1)
  base.setMonth(base.getMonth() + 1)
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  for (let i = 0; i < 12; i++) {
    const d    = new Date(base)
    d.setMonth(d.getMonth() + i)
    const yyyy = d.getFullYear()
    const mm   = String(d.getMonth() + 1).padStart(2, '0')
    slots.push({ month: `${yyyy}-${mm}`, display: months[d.getMonth()] + ' ' + yyyy, amount: 0 })
  }
  return slots
}

// ── MODAL SYSTEM (mirrors OB openModal exactly) ──
const modal = ref({
  open: false, title: '', rowAmount: 0, slots: [],
  _section: '', _idx: null, _schedKey: '',
})
const modalScheduledTotal  = computed(() => (modal.value.slots||[]).reduce((s,sl) => s + (parseFloat(sl.amount)||0), 0))
const scheduledMatchesBalance = computed(() => Math.abs(modalScheduledTotal.value - (modal.value.rowAmount||0)) < 1)

function openModal(type, section, idx) {
  let row, schedKey, rowAmount, title

  if (section === 'lt_investments') {
    row = ltInvestments.value[idx]
    schedKey  = type === 'dividends' ? 'dividends_schedule' : 'settlement_schedule'
    rowAmount = row.amount || 0
    title     = `${row.label||'Investment'} — ${type === 'dividends' ? 'Dividends' : 'Settlement'} Schedule`
  } else if (section === 'other_lt_assets') {
    row = otherLtAssets.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||'Asset'} — Settlement Schedule`
  } else if (section === 'rou_assets') {
    row = rouAssets.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||tx('ROU Asset')} — Settlement Schedule`
  } else if (section === 'portfolio_performing') {
    schedKey  = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal' ? (portfolio.value.performing.amount||0) : 0
    row   = portfolio.value.performing
    title = `Performing Portfolio — ${idx === 'principal' ? tx('Principal Collections') : tx('Interest Collections')}`
  } else if (section === 'portfolio_non_performing') {
    schedKey  = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal' ? (portfolio.value.non_performing.amount||0) : 0
    row   = portfolio.value.non_performing
    title = `Non-Performing Portfolio — ${idx === 'principal' ? tx('Principal Collections') : tx('Interest Collections')}`
  } else if (section === 'other_debtors') {
    row = otherDebtors.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||'Debtor'} — Settlement Schedule`
  } else if (section === 'funding_loans') {
    schedKey  = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal' ? (fundingLoans.value.amount||0) : 0
    row   = fundingLoans.value
    title = `Portfolio Funding Loans — ${idx === 'principal' ? tx('Principal Repayments') : tx('Interest Payments')}`
  } else if (section === 'lease_rent_liabilities') {
    row = leaseRentLiabilities.value[idx]
    schedKey  = type === 'interest' ? 'interest_schedule' : 'rent_schedule'
    rowAmount = row.amount||0
    title     = `${row.label||'Lease'} — ${type === 'interest' ? tx('Interest Schedule') : tx('Rent Payment Schedule')}`
  } else if (section === 'other_creditors') {
    row = otherCreditors.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||'Creditor'} — Settlement Schedule`
  } else if (section === 'lt_bank_loans') {
    row = ltBankLoans.value[idx]
    schedKey  = type === 'interest' ? 'interest_schedule' : 'installment_schedule'
    rowAmount = row.amount||0
    title     = `${row.label||'Loan'} — ${type === 'interest' ? tx('Interest Schedule') : tx('Installment Schedule')}`
  } else if (section === 'other_lt_liabilities') {
    row = otherLtLiabilities.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||'Liability'} — Settlement Schedule`
  } else { return }

  const slots    = buildMonthSlots()
  const existing = row[schedKey] || []
  existing.forEach(s => { const sl = slots.find(x => x.month === s.month); if (sl) sl.amount = s.amount })

  modal.value = { open: true, title, rowAmount, slots, _section: section, _idx: idx, _schedKey: schedKey }
}

function saveModal() {
  const { _section, _idx, _schedKey, slots } = modal.value
  const nonZero = slots.filter(sl => (parseFloat(sl.amount)||0) > 0)
    .map(sl => ({ month: sl.month, amount: parseFloat(sl.amount) }))

  function wb(row) { row[_schedKey] = nonZero }

  if      (_section === 'lt_investments')          wb(ltInvestments.value[_idx])
  else if (_section === 'other_lt_assets')          wb(otherLtAssets.value[_idx])
  else if (_section === 'rou_assets')               wb(rouAssets.value[_idx])
  else if (_section === 'portfolio_performing')     wb(portfolio.value.performing)
  else if (_section === 'portfolio_non_performing') wb(portfolio.value.non_performing)
  else if (_section === 'other_debtors')            wb(otherDebtors.value[_idx])
  else if (_section === 'funding_loans')            wb(fundingLoans.value)
  else if (_section === 'lease_rent_liabilities')   wb(leaseRentLiabilities.value[_idx])
  else if (_section === 'other_creditors')          wb(otherCreditors.value[_idx])
  else if (_section === 'lt_bank_loans')            wb(ltBankLoans.value[_idx])
  else if (_section === 'other_lt_liabilities')     wb(otherLtLiabilities.value[_idx])

  modal.value.open = false
}

function clearModal() { modal.value.slots.forEach(sl => { sl.amount = 0 }) }

// ── BUILD BS PAYLOAD for controller ──
// Converts the structured BS state into the sections[key]{line_items, schedule_data} format
function buildBsPayload() {
  const bs = {}

  // Fixed assets: gross in gross_fixed_assets, accum in accumulated_depreciation
  // schedule_data.rows stores the extra fields per row
  const faRows = fixedAssets.value.filter(fa => fa.label)
  bs['gross_fixed_assets'] = {
    line_items: faRows.map(fa => ({ label: fa.label, amount: parseFloat(fa.gross_amount)||0 })),
    schedule_data: { rows: faRows.map(fa => ({ monthly_dep: fa.monthly_dep||0, dep_months_remaining: fa.dep_months_remaining||0 })) },
  }
  bs['accumulated_depreciation'] = {
    line_items: faRows.map(fa => ({ label: fa.label, amount: parseFloat(fa.accum_dep)||0 })),
    schedule_data: {},
  }

  bs['lt_investments'] = {
    line_items: ltInvestments.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: ltInvestments.value.map(r => ({ settlement_schedule: r.settlement_schedule||[], dividends_schedule: r.dividends_schedule||[] })) },
  }
  bs['other_lt_assets'] = {
    line_items: otherLtAssets.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: otherLtAssets.value.map(r => ({ settlement_schedule: r.settlement_schedule||[] })) },
  }
  bs['rou_assets'] = {
    line_items: rouAssets.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: rouAssets.value.map(r => ({ settlement_schedule: r.settlement_schedule||[] })) },
  }

  const p = portfolio.value
  bs['portfolio_performing'] = {
    line_items: [{ label: tx('Performing Portfolio'), amount: parseFloat(p.performing.amount)||0 }],
    schedule_data: {
      ecl_amount: p.performing.ecl_amount||0, ecl_rate: p.performing.ecl_rate||0,
      principal_schedule: p.performing.principal_schedule||[],
      interest_schedule:  p.performing.interest_schedule||[],
    },
  }
  bs['portfolio_non_performing'] = {
    line_items: [{ label: tx('Non-Performing Portfolio'), amount: parseFloat(p.non_performing.amount)||0 }],
    schedule_data: {
      ecl_amount: p.non_performing.ecl_amount||0, ecl_rate: p.non_performing.ecl_rate||0,
      principal_schedule: p.non_performing.principal_schedule||[],
      interest_schedule:  p.non_performing.interest_schedule||[],
    },
  }
  bs['other_debtors'] = {
    line_items: otherDebtors.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: otherDebtors.value.map(r => ({ settlement_schedule: r.settlement_schedule||[] })) },
  }
  bs['cash_banks'] = {
    line_items: [{ label: tx('Cash & Banks'), amount: parseFloat(cashBanks.value)||0 }],
    schedule_data: {},
  }

  bs['funding_loans'] = {
    line_items: [{ label: tx('Portfolio Funding Loans'), amount: parseFloat(fundingLoans.value.amount)||0 }],
    schedule_data: { principal_schedule: fundingLoans.value.principal_schedule||[], interest_schedule: fundingLoans.value.interest_schedule||[] },
  }
  bs['lease_rent_liabilities'] = {
    line_items: leaseRentLiabilities.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: leaseRentLiabilities.value.map(r => ({ rent_schedule: r.rent_schedule||[], interest_schedule: r.interest_schedule||[] })) },
  }
  bs['other_creditors'] = {
    line_items: otherCreditors.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: otherCreditors.value.map(r => ({ settlement_schedule: r.settlement_schedule||[] })) },
  }
  bs['lt_bank_loans'] = {
    line_items: ltBankLoans.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: ltBankLoans.value.map(r => ({ installment_schedule: r.installment_schedule||[], interest_schedule: r.interest_schedule||[] })) },
  }
  bs['other_lt_liabilities'] = {
    line_items: otherLtLiabilities.value.map(r => ({ label: r.label, amount: parseFloat(r.amount)||0 })),
    schedule_data: { rows: otherLtLiabilities.value.map(r => ({ settlement_schedule: r.settlement_schedule||[] })) },
  }

  const eq = equityData.value
  const eqKeys = ['paid_up_capital','legal_reserve','fra_reserve','general_reserve','retained_earnings']
  const eqLabels = { paid_up_capital:tx('Paid-up Capital'), legal_reserve:tx('Legal Reserve'), fra_reserve:tx('FRA Reserve'), general_reserve:tx('General Reserve'), retained_earnings:tx('Retained Earnings') }
  eqKeys.forEach(k => {
    bs[k] = { line_items: [{ label: eqLabels[k], amount: parseFloat(eq[k])||0 }], schedule_data: {} }
  })

  return bs
}

// ── SUBMIT ──
function submitForm() {
  errors.value = {}
  if (!form.value.period_from) { errors.value.period_from = 'Required'; return }
  if (!form.value.period_to)   { errors.value.period_to   = 'Required'; return }
  if (form.value.period_to <= form.value.period_from) { errors.value.period_to = tx('Must be after the start date'); return }

  saving.value = true

  const sectionsPayload = {}
  // Income & Cashflow
  Object.entries(lineItems.value.income).forEach(([key, items]) => { sectionsPayload[key] = { line_items: items } })
  Object.entries(lineItems.value.cashflow).forEach(([key, items]) => { sectionsPayload[key] = { line_items: items } })
  // Balance Sheet
  Object.assign(sectionsPayload, buildBsPayload())

  const payload = { ...form.value, sections: sectionsPayload }
  const url    = isEditing.value
    ? `/companies/${props.company.id}/financial-statements/${props.statement.id}`
    : `/companies/${props.company.id}/financial-statements`
  const method = isEditing.value ? 'put' : 'post'

  router[method](url, payload, {
    onError:  e  => { errors.value = e; saving.value = false },
    onFinish: () => { saving.value = false },
  })
}

// ── FORMAT ──
function fmt(val) {
  if (val === null || val === undefined) return '—'
  const n = parseFloat(val)
  if (isNaN(n)) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>
<style scoped>
/* the progress pills in the page head */
.fs-progress {
  gap: 6px;
}

.fs-progress button {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 12px;
  border: 1.5px solid var(--line-2);
  border-radius: 999px;
  background: var(--card);
  color: var(--mute);
  font: inherit;
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
}

.fs-progress button.done {
  border-color: transparent;
  background: var(--green-soft);
  color: var(--green-ink);
}

.fs-progress button.on {
  border-color: var(--sec-btn);
  background: var(--sec-btn);
  color: white;
}

.fs-done {
  display: inline-grid;
  place-items: center;
  width: 16px;
  height: 16px;
  margin-inline-start: 6px;
  border-radius: 50%;
  background: var(--green-soft);
  color: var(--green-ink);
  font-size: 10px;
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.inp[aria-invalid="true"] {
  border-color: var(--red);
}

.fs-grid4,
.fs-grid3 {
  display: grid;
  gap: var(--s3);
}

.fs-grid4 {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
}

.fs-grid3 {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
}

/* an income or cash flow section */
.fs-sec-head,
.fs-sub-head.row {
  justify-content: space-between;
}

.fs-sec.fs-auto {
  background: color-mix(in srgb, var(--blue) 5%, var(--card));
}

.fs-auto-badge {
  height: 18px;
  margin-inline-end: 8px;
  padding: 0 6px;
  font-size: 10.5px;
  text-transform: uppercase;
  vertical-align: .1em;
}

.fs-sec-total {
  font-weight: 700;
}

.fs-formula,
.fs-empty {
  margin-top: var(--s2);
}

.st-auto {
  color: var(--blue-ink);
}

/* a row: a label, an amount after its currency, actions */
.fs-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2);
  margin-top: var(--s2);
}

.fs-label {
  flex: 1 1 220px;
  min-width: 0;
}

.fs-amt {
  position: relative;
  display: inline-flex;
  flex: none;
}

.fs-amt .inp {
  width: 176px;
  padding-inline-start: 42px;
  text-align: end;
}

.fs-cur {
  position: absolute;
  inset-inline-start: 10px;
  top: 50%;
  color: var(--mute);
  font-size: 11.5px;
  transform: translateY(-50%);
  pointer-events: none;
}

.fs-x {
  display: inline-grid;
  flex: none;
  place-items: center;
  width: 32px;
  height: 32px;
  padding: 0;
  border: 1.5px solid var(--line-2);
  border-radius: 8px;
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.fs-x:hover,
.fs-x:focus-visible {
  border-color: var(--red);
  background: var(--red-soft);
  color: var(--red-ink);
}

.fs-ink {
  color: var(--ink);
}

/* the balance sheet: three cards, each in parts */
.fs-block {
  padding: 0;
  overflow: hidden;
}

.fs-block-head {
  justify-content: space-between;
  padding: 12px 20px;
  border-bottom: 1px solid var(--line);
  background: var(--surface-2);
  font-weight: 800;
}

.fs-block-foot {
  padding: 10px 20px;
  border-top: 2px solid var(--line);
  background: var(--surface-2);
  color: var(--mute);
  font-size: 12.5px;
  text-align: end;
}

.fs-sub {
  padding: 14px 20px;
  border-bottom: 1px solid var(--line);
}

.fs-sub:last-of-type {
  border-bottom: 0;
}

.fs-sub-head {
  margin-bottom: var(--s2);
}

.fs-sub-title {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .04em;
  text-transform: uppercase;
}

.fs-sub-title .badge {
  letter-spacing: 0;
  text-transform: none;
}

.fs-item {
  margin-top: var(--s3);
  padding: 12px 14px;
  border: 1px solid color-mix(in srgb, var(--tone, var(--faint)) 35%, var(--line));
  border-radius: var(--r-md);
  background: var(--surface-2);
}

.fs-item > .fs-line:first-child {
  margin-top: 0;
  margin-bottom: var(--s2);
}

.fs-bucket {
  margin-top: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.fs-bucket-title {
  margin: 0 0 var(--s2);
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .04em;
  text-transform: uppercase;
}

.fs-hint {
  color: color-mix(in srgb, var(--tone, var(--mute)) 72%, var(--ink));
  font-weight: 500;
}

/* a schedule button: in its tone once a schedule is set */
.fs-sched.on {
  border-color: color-mix(in srgb, var(--tone, var(--faint)) 45%, var(--line));
  background: color-mix(in srgb, var(--tone, var(--faint)) 10%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--faint)) 70%, var(--ink));
}

.fs-sched-total {
  opacity: .8;
}

.fs-eq {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  padding: 8px 0;
}

/* the balance check under the three cards */
.fs-check {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
}

.fs-check-icon {
  font-size: 20px;
}

.fs-check-figs {
  text-align: end;
}

.fs-nav {
  justify-content: space-between;
  margin-top: var(--s4);
}

.fs-nav.end-only {
  justify-content: flex-end;
}

/* the schedule editor */
.fs-months {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: var(--s3);
}

.fs-clear {
  margin-inline-end: auto;
}
</style>
