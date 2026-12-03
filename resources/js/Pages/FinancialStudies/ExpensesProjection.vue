<template>
  <Head :title="tx('Expenses — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="expenses" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Expenses Projection') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Operating Expenses Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <p v-if="allRows.length > 0" class="small mute mt2 mb0">
          <bdi>{{ tx('Items:') }} <b class="num">{{ allRows.length }}</b></bdi> ·
          <bdi>{{ tx('Fixed (Y1 ann.):') }} <b class="num">{{ fmt(fixedAnnualY1) }}</b></bdi>
        </p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="exp-page">

        <!-- ── Expense Type Tabs ── -->
        <div class="subtabs" role="tablist" :aria-label="tx('Expense types')">
          <button v-for="tab in expenseTabs" :key="tab.key" type="button" role="tab"
            :class="{ on: activeTab === tab.key }" :aria-selected="activeTab === tab.key"
            @click="activeTab = tab.key">
            <span aria-hidden="true">{{ tab.icon }}</span>
            {{ tx(tab.label) }}
            <span class="tab-count">{{ rowsByTab(tab.key).length }}</span>
          </button>
        </div>

        <!-- ══ TAB: AS PERCENTAGE / COST PER CONTRACT ═══════════════════════════ -->
        <section v-if="activeTab === 'percentage'" class="card">
          <div class="section-head">
            <div>
              <p class="eyebrow">{{ tx('Variable Expenses') }}</p>
              <h3>{{ tx('Expenses as Percentage & Cost Per Contract') }}</h3>
              <p class="mute small mb0">{{ tx('Expenses calculated as a % or flat cost against a specific financial metric (revenue, portfolio, collection, disbursement) or per loan contract.') }}</p>
            </div>
            <button type="button" class="btn btn-line sm" @click="addRow('percentage')">{{ tx('+ Add Expense') }}</button>
          </div>

          <p v-if="rowsByTab('percentage').length === 0" class="mute tc empty-tab">
            {{ tx('No percentage-based expenses yet. Click "Add Expense" to add one.') }}
          </p>

          <div v-for="row in rowsByTab('percentage')" :key="row._id" class="exp-row">
            <div class="exp-grid">
              <label class="fld">
                <span class="fld-label">{{ tx('Category') }}</span>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null" class="sel">
                  <option :value="null">{{ tx('— select —') }}</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Expense Name') }}</span>
                <select v-model="row.expense_item_id" class="sel">
                  <option :value="null">{{ tx('— select —') }}</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <span v-if="!row.expense_category_id" class="fld-hint">{{ tx('Choose a category first.') }}</span>
                <span v-else-if="!itemsByCategory(row.expense_category_id).length" class="fld-hint warn">{{ tx('This category has no items yet. Add one in Company Settings → Costs & Expenses.') }}</span>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Basis') }}</span>
                <select v-model="row.pct_basis" class="sel">
                  <option value="pct_revenue">{{ tx('% of Revenues') }}</option>
                  <option value="pct_portfolio">{{ tx('% of Portfolio Outstanding') }}</option>
                  <option value="pct_collection">{{ tx('% of Collection') }}</option>
                  <option value="pct_disbursement">{{ tx('% of Disbursement') }}</option>
                  <option value="cost_per_contract">{{ tx('Cost Per Contract') }}</option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">
                  {{ row.pct_basis === 'cost_per_contract' ? tx('Cost per Contract') : tx('Rate %') }}
                  <span class="unit">{{ row.pct_basis === 'cost_per_contract' ? study.study_currency : '%' }}</span>
                </span>
                <input type="number" min="0" step="0.01" v-model.number="row.rate" class="inp" />
              </label>
              <!-- Increase (round 2, as Vero): every 3 / 6 / 12 months from the expense start, at the rate of the year it falls in -->
              <div class="fld">
                <span class="fld-label">{{ tx('Increase') }}</span>
                <select v-model="row.increase_interval" class="sel" data-test="increase-interval" :aria-label="tx('Increase')">
                  <option value="annual">{{ tx('Every 12 months') }}</option>
                  <option value="semi_annual">{{ tx('Every 6 months') }}</option>
                  <option value="quarterly">{{ tx('Every 3 months') }}</option>
                </select>
                <div v-if="increaseYears.length" class="inc-rates">
                  <label v-for="(year, k) in increaseYears" :key="year" class="cin small mute">
                    {{ year }}
                    <input type="number" min="-100" max="1000" step="0.01" v-model.number="row.increase_rates[k]"
                      class="inp rate-input" :data-test="`increase-rate-${year}`" />
                    <span class="cin-suffix">%</span>
                  </label>
                </div>
              </div>
              <div class="row-end">
                <button type="button" class="xbtn" :title="tx('Remove expense')" :aria-label="tx('Remove expense')" @click="removeRow(row._id)">✕</button>
              </div>
            </div>

            <!-- Stream selectors — shown for all pct_basis types -->
            <div class="exp-grid pair mt3">
              <div class="fld">
                <span class="fld-label">
                  {{ tx('Applied to Revenue Streams') }}
                  <span class="unit">{{ tx('(leave empty = all active streams)') }}</span>
                </span>
                <div class="ms stream-dropdown" :data-id="row._id + '-stream'">
                  <div class="ms-box" @click.stop="toggleDropdown(row._id + '-stream')">
                    <span v-if="row.applied_streams.length === 0" class="mute">{{ tx('All active streams') }}</span>
                    <span v-for="sk in row.applied_streams" :key="sk" class="chip">
                      {{ streamLabel(sk) }}
                      <button type="button" :aria-label="tx('Remove {streamLabel}', { streamLabel: streamLabel(sk) })" @click.stop="removeStream(row, sk)">×</button>
                    </span>
                    <ZvIcon name="chevronDown" :size="16" class="ms-chev" />
                  </div>
                  <div v-if="openDropdown === row._id + '-stream'" class="ms-panel" @click.stop>
                    <label v-for="sk in activeStreamKeys" :key="sk" class="ms-opt">
                      <input type="checkbox" :value="sk" v-model="row.applied_streams" />
                      <span>{{ streamLabel(sk) }}</span>
                    </label>
                    <p v-if="activeStreamKeys.length === 0" class="ms-empty mute small">{{ tx('No active streams in this study.') }}</p>
                  </div>
                </div>
              </div>

              <!-- Product selector (within chosen streams) -->
              <div class="fld">
                <span class="fld-label">
                  {{ tx('Applied to Products') }}
                  <span class="unit">{{ tx('(leave empty = all products of selected streams)') }}</span>
                </span>
                <div class="ms stream-dropdown" :data-id="row._id + '-product'">
                  <div class="ms-box" @click.stop="toggleDropdown(row._id + '-product')">
                    <span v-if="row.applied_products.length === 0" class="mute">{{ tx('All products') }}</span>
                    <span v-for="pk in row.applied_products" :key="pk" class="chip m">
                      {{ productOf(pk).name }}
                      <span v-if="productOf(pk).stream" class="chip-stream">{{ productOf(pk).stream }}</span>
                      <button type="button" :aria-label="productOf(pk).stream ? tx('Remove {name} ({stream})', { name: productOf(pk).name, stream: productOf(pk).stream }) : tx('Remove {name}', { name: productOf(pk).name })" @click.stop="removeProduct(row, pk)">×</button>
                    </span>
                    <ZvIcon name="chevronDown" :size="16" class="ms-chev" />
                  </div>
                  <div v-if="openDropdown === row._id + '-product'" class="ms-panel" @click.stop>
                    <label v-for="prod in availableProductsForRow(row)" :key="prod.key" class="ms-opt">
                      <input type="checkbox" :value="prod.key" v-model="row.applied_products" />
                      <span>{{ tx(prod.label) }}</span>
                      <span class="ms-note mute small">{{ prod.stream }}</span>
                    </label>
                    <p v-if="availableProductsForRow(row).length === 0" class="ms-empty mute small">{{ tx('No products available.') }}</p>
                  </div>
                </div>
              </div>
            </div>

            <!-- Date range row -->
            <div class="exp-grid four mt3">
              <label class="fld">
                <span class="fld-label">{{ tx('Start Month') }}</span>
                <input type="month" v-model="row.start_date" class="inp" />
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('End Month') }}</span>
                <input type="month" v-model="row.end_date" class="inp" />
              </label>
              <div class="fld">
                <span class="fld-label">{{ tx('Payment Policy') }}</span>
                <button type="button" class="btn btn-line policy-btn" data-test="policy-button" @click="openPolicyModal(row)">{{ policyLabel(row) }}</button>
              </div>
            </div>
          </div>
        </section>

        <!-- ══ TAB: FIXED RECURRING ══════════════════════════════════════════════ -->
        <section v-if="activeTab === 'fixed_recurring'" class="card">
          <div class="section-head">
            <div>
              <p class="eyebrow">{{ tx('Fixed Recurring Expenses') }}</p>
              <h3>{{ tx('Regular Monthly / Annual Costs') }}</h3>
              <p class="mute small mb0">{{ tx('Rent, utilities, insurance, retainers — costs that recur every period at a fixed amount.') }}</p>
            </div>
            <button type="button" class="btn btn-line sm" @click="addRow('fixed_recurring')">{{ tx('+ Add Expense') }}</button>
          </div>

          <p v-if="rowsByTab('fixed_recurring').length === 0" class="mute tc empty-tab">
            {{ tx('No fixed recurring expenses yet. Click "Add Expense" to add one.') }}
          </p>

          <div v-for="row in rowsByTab('fixed_recurring')" :key="row._id" class="exp-row">
            <div class="exp-grid">
              <label class="fld">
                <span class="fld-label">{{ tx('Category') }}</span>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null" class="sel">
                  <option :value="null">{{ tx('— select —') }}</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Expense Name') }}</span>
                <select v-model="row.expense_item_id" class="sel">
                  <option :value="null">{{ tx('— select —') }}</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <span v-if="!row.expense_category_id" class="fld-hint">{{ tx('Choose a category first.') }}</span>
                <span v-else-if="!itemsByCategory(row.expense_category_id).length" class="fld-hint warn">{{ tx('This category has no items yet. Add one in Company Settings → Costs & Expenses.') }}</span>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Frequency') }}</span>
                <select v-model="row.frequency" class="sel">
                  <option value="monthly">{{ tx('Monthly') }}</option>
                  <option value="quarterly">{{ tx('Quarterly') }}</option>
                  <option value="semi_annual">{{ tx('Semi-Annual') }}</option>
                  <option value="annual">{{ tx('Annual') }}</option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Amount') }} <span class="unit">({{ study.study_currency }})</span></span>
                <input type="number" min="0" step="1" v-model.number="row.amount" class="inp" />
              </label>
              <!-- Increase (round 2, as Vero): every 3 / 6 / 12 months from the expense start, at the rate of the year it falls in -->
              <div class="fld">
                <span class="fld-label">{{ tx('Increase') }}</span>
                <select v-model="row.increase_interval" class="sel" data-test="increase-interval" :aria-label="tx('Increase')">
                  <option value="annual">{{ tx('Every 12 months') }}</option>
                  <option value="semi_annual">{{ tx('Every 6 months') }}</option>
                  <option value="quarterly">{{ tx('Every 3 months') }}</option>
                </select>
                <div v-if="increaseYears.length" class="inc-rates">
                  <label v-for="(year, k) in increaseYears" :key="year" class="cin small mute">
                    {{ year }}
                    <input type="number" min="-100" max="1000" step="0.01" v-model.number="row.increase_rates[k]"
                      class="inp rate-input" :data-test="`increase-rate-${year}`" />
                    <span class="cin-suffix">%</span>
                  </label>
                </div>
              </div>
              <div class="row-end">
                <button type="button" class="xbtn" :title="tx('Remove expense')" :aria-label="tx('Remove expense')" @click="removeRow(row._id)">✕</button>
              </div>
            </div>

            <!-- Date range + Est. Annual + Payment Policy -->
            <div class="exp-grid four mt3">
              <label class="fld">
                <span class="fld-label">{{ tx('Start Month') }}</span>
                <input type="month" v-model="row.start_date" class="inp" />
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('End Month') }}</span>
                <input type="month" v-model="row.end_date" class="inp" />
              </label>
              <div class="fld">
                <span class="fld-label">{{ tx('Est. Annual (Y1)') }}</span>
                <span class="calc-box num">{{ fmt(fixedAnnualCostY1(row)) }}</span>
              </div>
              <div class="fld">
                <span class="fld-label">{{ tx('Payment Policy') }}</span>
                <button type="button" class="btn btn-line policy-btn" data-test="policy-button" @click="openPolicyModal(row)">{{ policyLabel(row) }}</button>
              </div>
            </div>
          </div>

          <div v-if="rowsByTab('fixed_recurring').length > 0" class="sub-bar">
            <span>{{ tx('Fixed Recurring Subtotal (Y1 Annual)') }}</span>
            <b class="num">{{ fmt(tabAnnualY1('fixed_recurring')) }}</b>
          </div>
        </section>

        <!-- ══ TAB: ONE TIME ═════════════════════════════════════════════════════ -->
        <section v-if="activeTab === 'one_time'" class="card">
          <div class="section-head">
            <div>
              <p class="eyebrow">{{ tx('One-Time Expenses') }}</p>
              <h3>{{ tx('Non-Recurring & Amortized Costs') }}</h3>
              <p class="mute small mb0">{{ tx('Setup costs, launch expenses, system implementations — paid once and amortized over months.') }}</p>
            </div>
            <button type="button" class="btn btn-line sm" @click="addRow('one_time')">{{ tx('+ Add Expense') }}</button>
          </div>

          <p v-if="rowsByTab('one_time').length === 0" class="mute tc empty-tab">
            {{ tx('No one-time expenses yet. Click "Add Expense" to add one.') }}
          </p>

          <div v-for="row in rowsByTab('one_time')" :key="row._id" class="exp-row">
            <div class="exp-grid">
              <label class="fld">
                <span class="fld-label">{{ tx('Category') }}</span>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null" class="sel">
                  <option :value="null">{{ tx('— select —') }}</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Expense Name') }}</span>
                <select v-model="row.expense_item_id" class="sel">
                  <option :value="null">{{ tx('— select —') }}</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <span v-if="!row.expense_category_id" class="fld-hint">{{ tx('Choose a category first.') }}</span>
                <span v-else-if="!itemsByCategory(row.expense_category_id).length" class="fld-hint warn">{{ tx('This category has no items yet. Add one in Company Settings → Costs & Expenses.') }}</span>
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Total Amount') }} <span class="unit">({{ study.study_currency }})</span></span>
                <input type="number" min="0" step="1" v-model.number="row.amount" class="inp" />
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Amortize Over') }}</span>
                <span class="cin">
                  <input type="number" min="1" step="1" v-model.number="row.amortization_months" class="inp" />
                  <span class="cin-suffix">{{ tx('months') }}</span>
                </span>
              </label>
              <div class="fld">
                <span class="fld-label">{{ tx('Monthly Charge') }}</span>
                <span class="calc-box num">{{ fmt(row.amortization_months > 0 ? row.amount / row.amortization_months : 0) }}</span>
              </div>
              <div class="row-end">
                <button type="button" class="xbtn" :title="tx('Remove expense')" :aria-label="tx('Remove expense')" @click="removeRow(row._id)">✕</button>
              </div>
            </div>

            <!-- Start date + Payment Policy -->
            <div class="exp-grid four mt3">
              <label class="fld">
                <span class="fld-label">{{ tx('Start Month') }}</span>
                <input type="month" v-model="row.start_date" class="inp" />
              </label>
              <div class="fld">
                <span class="fld-label">{{ tx('Payment Policy') }}</span>
                <button type="button" class="btn btn-line policy-btn" data-test="policy-button" @click="openPolicyModal(row)">{{ policyLabel(row) }}</button>
              </div>
            </div>
          </div>

          <div v-if="rowsByTab('one_time').length > 0" class="sub-bar">
            <span>{{ tx('One-Time Total (full amounts)') }}</span>
            <b class="num">{{ fmt(rowsByTab('one_time').reduce((s,r)=>s+(Number(r.amount)||0),0)) }}</b>
          </div>
        </section>

        <!-- ══ TAB: PER EMPLOYEE ═════════════════════════════════════════════════ -->
        <section v-if="activeTab === 'per_employee'" class="card">
          <div class="section-head">
            <div>
              <p class="eyebrow">{{ tx('Per-Employee Expenses') }}</p>
              <h3>{{ tx('Employee-Linked Benefit & Allowance Costs') }}</h3>
              <p class="mute small mb0">
                {{ tx('Medical insurance, mobile allowances, meal allowances — costs driven by headcount. Items sourced from Company Settings → Expenses (Employee Expense flag). Monthly cost = Amount × Number of Employees.') }}
              </p>
            </div>
            <button type="button" class="btn btn-line sm" @click="addRow('per_employee')">{{ tx('+ Add Expense') }}</button>
          </div>

          <!-- Info box if no employee items in settings -->
          <div v-if="employeeExpenseItems.length === 0" class="note">
            <strong>{{ tx('No Employee Expense Items Configured') }}</strong><br>
            {{ tx('Go to') }} <strong>{{ tx('Company Settings → Costs & Expenses') }}</strong> {{ tx('and tick') }} <em>{{ tx('Employee Expense') }}</em> {{ tx('on the relevant items (e.g. Medical Insurance, Mobile Allowance) to make them available here.') }}
          </div>

          <p v-if="rowsByTab('per_employee').length === 0" class="mute tc empty-tab">
            {{ tx('No per-employee expenses yet. Click "Add Expense" to add one.') }}
          </p>

          <div v-for="row in rowsByTab('per_employee')" :key="row._id" class="exp-row">
            <div class="exp-grid">
              <label class="fld span2">
                <span class="fld-label">{{ tx('Expense Name') }}</span>
                <select v-model="row.expense_item_id" class="sel">
                  <option :value="null">{{ tx('— select employee expense —') }}</option>
                  <option v-for="item in employeeExpenseItems" :key="item.id" :value="item.id">
                    {{ item.category_name }} — {{ item.name }}
                  </option>
                </select>
              </label>
              <label class="fld">
                <span class="fld-label">
                  {{ tx('Amount / Employee') }}
                  <span class="unit">{{ tx('({study_currency}/month)', { study_currency: study.study_currency }) }}</span>
                </span>
                <input type="number" min="0" step="1" v-model.number="row.amount" class="inp" />
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('Frequency') }}</span>
                <select v-model="row.frequency" class="sel">
                  <option value="monthly">{{ tx('Monthly') }}</option>
                  <option value="quarterly">{{ tx('Quarterly') }}</option>
                  <option value="annual">{{ tx('Annual') }}</option>
                </select>
              </label>
              <!-- Increase (round 2, as Vero): every 3 / 6 / 12 months from the expense start, at the rate of the year it falls in -->
              <div class="fld">
                <span class="fld-label">{{ tx('Increase') }}</span>
                <select v-model="row.increase_interval" class="sel" data-test="increase-interval" :aria-label="tx('Increase')">
                  <option value="annual">{{ tx('Every 12 months') }}</option>
                  <option value="semi_annual">{{ tx('Every 6 months') }}</option>
                  <option value="quarterly">{{ tx('Every 3 months') }}</option>
                </select>
                <div v-if="increaseYears.length" class="inc-rates">
                  <label v-for="(year, k) in increaseYears" :key="year" class="cin small mute">
                    {{ year }}
                    <input type="number" min="-100" max="1000" step="0.01" v-model.number="row.increase_rates[k]"
                      class="inp rate-input" :data-test="`increase-rate-${year}`" />
                    <span class="cin-suffix">%</span>
                  </label>
                </div>
              </div>
              <div class="row-end">
                <button type="button" class="xbtn" :title="tx('Remove expense')" :aria-label="tx('Remove expense')" @click="removeRow(row._id)">✕</button>
              </div>
            </div>

            <!-- Department + Title multi-selects -->
            <div class="exp-grid pair mt3">
              <div class="fld">
                <span class="fld-label">
                  {{ tx('Apply to Departments') }}
                  <span class="unit">{{ tx('(leave empty = all departments)') }}</span>
                </span>
                <div class="ms stream-dropdown" :data-id="row._id + '-dept'">
                  <div class="ms-box" @click.stop="toggleDropdown(row._id + '-dept')">
                    <span v-if="row.applied_departments.length === 0" class="mute">{{ tx('All departments') }}</span>
                    <span v-for="deptId in row.applied_departments" :key="deptId" class="chip chip-dept">
                      {{ departments.find(d => d.id === deptId)?.department_name ?? deptId }}
                      <button type="button" :aria-label="tx('Remove department')" @click.stop="removeDept(row, deptId)">×</button>
                    </span>
                    <ZvIcon name="chevronDown" :size="16" class="ms-chev" />
                  </div>
                  <div v-if="openDropdown === row._id + '-dept'" class="ms-panel" @click.stop>
                    <label v-for="dept in departments" :key="dept.id" class="ms-opt">
                      <input type="checkbox" :value="dept.id" v-model="row.applied_departments" />
                      <span>{{ dept.department_name }}</span>
                      <span class="ms-note mute small">{{ tx('{v} titles', { v: dept.titles?.length ?? 0 }) }}</span>
                    </label>
                    <p v-if="departments.length === 0" class="ms-empty mute small">{{ tx('No departments configured in Company Settings.') }}</p>
                  </div>
                </div>
              </div>

              <div class="fld">
                <span class="fld-label">
                  {{ tx('Apply to Job Titles') }}
                  <span class="unit">{{ tx('(leave empty = all titles in selected depts)') }}</span>
                </span>
                <div class="ms stream-dropdown" :data-id="row._id + '-title'">
                  <div class="ms-box" @click.stop="toggleDropdown(row._id + '-title')">
                    <span v-if="row.applied_titles.length === 0" class="mute">{{ tx('All titles') }}</span>
                    <span v-for="titleId in row.applied_titles" :key="titleId" class="chip chip-title">
                      {{ titlesForDepts([]).find(t => t.id === titleId)?.title_name ?? titleId }}
                      <button type="button" :aria-label="tx('Remove job title')" @click.stop="removeTitle(row, titleId)">×</button>
                    </span>
                    <ZvIcon name="chevronDown" :size="16" class="ms-chev" />
                  </div>
                  <div v-if="openDropdown === row._id + '-title'" class="ms-panel" @click.stop>
                    <label v-for="title in titlesForDepts(row.applied_departments)" :key="title.id" class="ms-opt">
                      <input type="checkbox" :value="title.id" v-model="row.applied_titles" />
                      <span>{{ title.title_name }}</span>
                      <span class="ms-note mute small">{{ title.dept_name }}</span>
                    </label>
                    <p v-if="titlesForDepts(row.applied_departments).length === 0" class="ms-empty mute small">
                      {{ tx('No titles found for the selected departments.') }}
                    </p>
                  </div>
                </div>
              </div>
            </div>

            <!-- Note about headcount linkage -->
            <p class="small mute mt2 mb0">
              {{ tx('ⓘ Monthly cost is calculated as') }} <strong>{{ tx('Amount × Total Headcount from Manpower Projection') }}</strong> {{ tx('for each month. Ensure the Manpower step is complete and calculated first.') }}
            </p>

            <!-- Date range + Payment Policy -->
            <div class="exp-grid four mt3">
              <label class="fld">
                <span class="fld-label">{{ tx('Start Month') }}</span>
                <input type="month" v-model="row.start_date" class="inp" />
              </label>
              <label class="fld">
                <span class="fld-label">{{ tx('End Month') }}</span>
                <input type="month" v-model="row.end_date" class="inp" />
              </label>
              <div class="fld">
                <span class="fld-label">{{ tx('Payment Policy') }}</span>
                <button type="button" class="btn btn-line policy-btn" data-test="policy-button" @click="openPolicyModal(row)">{{ policyLabel(row) }}</button>
              </div>
            </div>
          </div>

          <div v-if="rowsByTab('per_employee').length > 0" class="sub-bar">
            <span>{{ tx('Per-Employee Items Count') }}</span>
            <b class="num">{{ tx('{n} items', { n: rowsByTab('per_employee').length }) }}</b>
          </div>
        </section>

        <!-- ══ GRAND TOTAL SUMMARY ═══════════════════════════════════════════════ -->
        <section class="card">
          <p class="eyebrow">{{ tx('Summary — Year 1 Fixed Costs') }}</p>
          <div class="tiles mt3">
            <div v-for="tab in expenseTabs" :key="tab.key" class="tile">
              <span>{{ tx(tab.label) }}</span>
              <b class="num t-sm">{{ tx('{n} items', { n: rowsByTab(tab.key).length }) }}</b>
              <span>{{ tx('{fmt} / yr', { fmt: fmt(tabAnnualY1(tab.key)) }) }}</span>
            </div>
          </div>
          <div class="sum-line">
            <span class="mute">{{ tx('Total Fixed Operating Expenses (Year 1, annualized)') }}</span>
            <b class="num">{{ fmt(fixedAnnualY1) }}</b>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="saving" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="saving" @click="saveAndNext">
            {{ tx('Save & Next') }}
            <span class="small">{{ tx('Fixed Assets') }}</span>
          </button>
        </div>

    </div>

    <!-- ══ PAYMENT POLICY DIALOG ═════════════════════════════════════════════ -->
    <ZvModal :open="!!(policyModalRow && policyDraft)" :title="tx('Payment Policy & Taxes')" :subtitle="tx('Expense')" dismiss="backdrop" @close="closePolicyModal">
      <template v-if="policyDraft">
        <!-- SELECT PRESET -->
        <h4>{{ tx('Select Preset') }}</h4>
        <div class="seg mb3" role="group" :aria-label="tx('Payment preset')">
          <button v-for="p in ['cash','quarterly','semi_annual','annual','custom']" :key="p"
            type="button" class="btn sm" :class="{ 'btn-line': policyDraft.preset !== p }" :aria-pressed="policyDraft.preset === p"
            @click="policyDraft.preset = p">{{ p === 'cash' ? tx('Cash') : p === 'quarterly' ? tx('Quarterly') : p === 'semi_annual' ? tx('Semi-Annual') : p === 'annual' ? tx('Annual') : tx('Custom') }}</button>
        </div>

        <!-- CUSTOM TRANCHES -->
        <div v-if="policyDraft.preset === 'custom'" class="mb3">
          <h4>{{ tx('Custom Payment Tranches') }}</h4>
          <p class="mute small">{{ tx('3 tranches must sum to 100%. Days = days after invoice date.') }}</p>
          <div v-for="(t, ti) in policyDraft.tranches" :key="ti" class="wellbox">
            <p class="small mute mb2">{{ tx('Tranche {v}', { v: ti + 1 }) }}</p>
            <div class="pair-grid">
              <label class="fld">
                <span>{{ tx('Percentage %') }}</span>
                <span class="cin">
                  <input type="number" min="0" max="100" step="1" v-model.number="t.pct" class="inp" :data-test="`tranche-pct-${ti}`" />
                  <span class="cin-suffix">%</span>
                </span>
              </label>
              <label class="fld">
                <span>{{ tx('Due in (days)') }}</span>
                <input type="number" min="0" step="1" v-model.number="t.days" class="inp" />
              </label>
            </div>
          </div>
          <span class="badge" :class="tranchesValid ? 'b-green' : 'b-amber'">
            {{ tx('Tranches sum to {trancheSum}%{v}', { trancheSum: trancheSum, v: tranchesValid ? ' ✓' : ' (must equal 100%)' }) }}
          </span>
        </div>

        <!-- TAXES (VAT and withholding, as Vero) -->
        <h4>{{ tx('Taxes') }}</h4>
        <p class="mute small">
          {{ tx('The payment policy pays the invoice with its VAT. A deductible VAT is recoverable (an asset) and the expense is before VAT. The withholding is kept from each payment and paid to the tax authority in January, April, July and October.') }}
        </p>
        <div class="pair-grid">
          <div class="fld">
            <label for="expense-vat-rate">{{ tx('VAT %') }}</label>
            <input id="expense-vat-rate" type="number" min="0" max="100" step="0.01" data-test="vat-rate"
              v-model.number="policyDraft.vat_rate" class="inp" />
          </div>
          <div class="fld">
            <label for="expense-withhold-rate">{{ tx('Withholding tax %') }}</label>
            <input id="expense-withhold-rate" type="number" min="0" max="100" step="0.01" data-test="withhold-rate"
              v-model.number="policyDraft.withhold_tax_rate" class="inp" />
          </div>
        </div>
        <label class="check-row small mt2">
          <input type="checkbox" data-test="vat-deductible" v-model="policyDraft.is_deductible" :disabled="!(Number(policyDraft.vat_rate) > 0)" />
          {{ tx('VAT is deductible (recoverable)') }}
        </label>
      </template>

      <template #footer>
        <button type="button" class="btn btn-line" @click="closePolicyModal">{{ tx('Cancel') }}</button>
        <button type="button" class="btn"
          :disabled="(policyDraft?.preset === 'custom' && !tranchesValid) || !taxesValid"
          @click="applyPolicy">{{ tx('Apply Policy') }}</button>
      </template>
    </ZvModal>

    <!-- ══ WRITE-UP DRAWER ═══════════════════════════════════════════════════ -->
    <ZvDrawer :open="writeupOpen" :title="tx('Expenses Plan Commentary')" :eyebrow="tx('Write-up')" @close="writeupOpen = false">
      <h4>{{ tx('Expense Summary') }}</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>{{ tx('Type') }}</th>
              <th class="num">{{ tx('Items') }}</th>
              <th class="num">{{ tx('Annual (Y1)') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="tab in expenseTabs" :key="tab.key">
              <td>{{ tx(tab.label) }}</td>
              <td class="num">{{ rowsByTab(tab.key).length }}</td>
              <td class="num">{{ fmt(tabAnnualY1(tab.key)) }}</td>
            </tr>
            <tr class="tot">
              <td>{{ tx('TOTAL') }}</td>
              <td class="num">{{ allRows.length }}</td>
              <td class="num">{{ fmt(fixedAnnualY1) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <h4>{{ tx('Narrative / Commentary') }}</h4>
      <textarea v-model="writeupText" rows="8"
        :placeholder="tx('Describe the key expenses, cost drivers, assumptions made, and any expected changes over the study period...')"
        class="pin writeup-notes"></textarea>

      <template #footer>
        <button type="button" class="btn btn-line" @click="writeupOpen = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="savingWriteup" @click="saveWriteup">
          {{ savingWriteup ? tx('Saving…') : tx('Save Write-up') }}
        </button>
      </template>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { studyTotalMonths } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

// ── Props ──────────────────────────────────────────────────────────────
const props = defineProps({
  company:          { type: Object, required: true },
  study:            { type: Object, required: true },
  expensesData:     { type: Array,  default: () => [] },
  revenueStreams:   { type: Array,  default: () => [] },  // active stream keys e.g. ['leasing','direct_factoring']
  streamProducts:   { type: Object, default: () => ({}) }, // { leasing: [{id, name},...], direct_factoring: [...] }
  expenseCategories:{ type: Array,  default: () => [] },  // [{id, name, items: [{id, name, is_employee_expense, is_branch_expense}]}]
  departments:      { type: Array,  default: () => [] },  // [{id, department_name, titles:[{id, title_name}]}]
  writeupTextSaved: { type: String, default: '' },
  sectionStatuses:  { type: Object, default: () => ({}) },
})

// ── Status badge ───────────────────────────────────────────────────────
const statusObj = computed(() => props.sectionStatuses['expenses'] ?? null)
const statusBadgeClass = computed(() => {
  const s = statusObj.value
  if (!s || (!s.is_saved && !s.is_calculated)) return 'badge b-na'
  if (s.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s.needs_recalculation) return 'badge b-amber'
  return 'badge'
})
const statusLabel = computed(() => {
  const s = statusObj.value
  if (!s || (!s.is_saved && !s.is_calculated)) return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return '✓ Saved'
  if (s.needs_recalculation) return '⚠ Stale'
  return 'Saved'
})

// ── Expense tabs ───────────────────────────────────────────────────────
const expenseTabs = [
  {
    key:         'percentage',
    label:       tx('% / Cost Per Contract'),
    icon:        '📊',
  },
  {
    key:         'fixed_recurring',
    label:       tx('Fixed Recurring'),
    icon:        '🔁',
  },
  {
    key:         'one_time',
    label:       tx('One-Time'),
    icon:        '⚡',
  },
  {
    key:         'per_employee',
    label:       tx('Per Employee'),
    icon:        '👤',
  },
]
const activeTab = ref('percentage')

// ── Stream labels map ──────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing:           'Leasing',
  direct_factoring:  tx('Direct Factoring'),
  reverse_factoring: tx('Reverse Factoring'),
  ijara_mortgage:    tx('Ijara Mortgage'),
  portfolio_mortgage:tx('Portfolio Mortgage'),
  micro_finance:     'Microfinance',
  securitization:    'Securitization',
  consumer_finance:  tx('Consumer Finance'),
  sukuk:             'Sukuk',
}
const activeStreamKeys = computed(() => props.revenueStreams.filter(s => s !== 'securitization'))
function streamLabel(key) { return STREAM_LABELS[key] ?? key }

// ── Available products for a row's selected streams ────────────────────
function availableProductsForRow(row) {
  const streams = row.applied_streams.length > 0 ? row.applied_streams : activeStreamKeys.value
  const result = []
  for (const sk of streams) {
    const products = props.streamProducts[sk] ?? []
    for (const p of products) {
      result.push({ key: `${sk}::${p.name ?? p}`, label: p.name ?? p, stream: streamLabel(sk) })
    }
  }
  return result
}
// a chosen product is kept as "stream::name" (above); its chip shows the name and the stream, as the list does.
// A product saved by its bare name shows that name.
function productOf(key) {
  const text = String(key)
  const at = text.indexOf('::')
  return at < 0 ? { name: text, stream: '' } : { name: text.slice(at + 2), stream: streamLabel(text.slice(0, at)) }
}

// ── Employee expense items only ────────────────────────────────────────
const employeeExpenseItems = computed(() => {
  const items = []
  for (const cat of props.expenseCategories) {
    for (const item of (cat.items ?? [])) {
      if (item.is_employee_expense) {
        items.push({ ...item, category_name: cat.name })
      }
    }
  }
  return items
})

// ── Titles for selected departments (per-employee filter) ──────────────
const departments = computed(() => props.departments ?? [])
function titlesForDepts(selectedDeptIds) {
  if (!selectedDeptIds || selectedDeptIds.length === 0) {
    // Return ALL non-branch titles across all departments
    return props.departments.flatMap(d =>
      (d.titles ?? []).map(t => ({ ...t, dept_name: d.department_name, dept_id: d.id }))
    )
  }
  return props.departments
    .filter(d => selectedDeptIds.includes(d.id))
    .flatMap(d => (d.titles ?? []).map(t => ({ ...t, dept_name: d.department_name, dept_id: d.id })))
}

// ── Items by category ──────────────────────────────────────────────────
function itemsByCategory(catId) {
  if (!catId) return []
  const cat = props.expenseCategories.find(c => c.id === catId)
  return cat?.items ?? []
}

// ── Increase years ─────────────────────────────────────────────────────
// The calendar years an expense can rise in: from the second year of the study to the year of its last month
const increaseYears = (() => {
  const [y, m] = (props.study.start_date || '').split('-').map(Number)
  const months = studyTotalMonths(props.study)   // to December of the last year (round 3); the same years as before
  if (!y || !m || months <= 0) return []
  const lastYear = y + Math.floor((m - 1 + months - 1) / 12)
  return Array.from({ length: lastYear - y }, (_, k) => y + 1 + k)
})()

function increaseRatesFor(existing) {
  const saved = Array.isArray(existing?.increase_rates) ? existing.increase_rates : null
  const single = Number(existing?.annual_increase_pct) || 0
  return increaseYears.map((_, k) => Number(saved ? (saved[k] ?? saved[saved.length - 1] ?? 0) : single) || 0)
}

// ── Row state ──────────────────────────────────────────────────────────
let _nextId = 1
function makeRow(tabKey, existing = null) {
  const base = {
    _id:                   _nextId++,
    tab_type:              existing?.tab_type              ?? tabKey,
    expense_category_id:   existing?.expense_category_id   ?? null,
    expense_item_id:       existing?.expense_item_id        ?? null,
    amount:                existing?.amount                 ?? 0,
    rate:                  existing?.rate                   ?? 0,
    annual_increase_pct:   existing?.annual_increase_pct    ?? 0,
    start_date:            existing?.start_date             ?? '',
    end_date:              existing?.end_date               ?? '',
    frequency:             existing?.frequency              ?? 'monthly',
    amortization_months:   existing?.amortization_months    ?? 12,
    // payment policy — applies to every type (round 2: the % tab too, as Vero)
    payment_policy: existing?.payment_policy ?? {
      preset: 'cash',
      tranches: [
        { pct: 100, days: 0 },
        { pct: 0,   days: 0 },
        { pct: 0,   days: 0 },
      ],
    },
    // increase (round 2, as Vero): every 3 / 6 / 12 months from the start, a rate per study year from the second; a row
    // saved before has one annual rate, used for every year
    increase_interval:     existing?.increase_interval      ?? 'annual',
    increase_rates:        increaseRatesFor(existing),
    // VAT and withholding (3.3, round 2): 0 % on every expense saved before
    vat_rate:              existing?.vat_rate               ?? 0,
    is_deductible:         existing?.is_deductible          ?? false,
    withhold_tax_rate:     existing?.withhold_tax_rate      ?? 0,
    // percentage-specific
    pct_basis:             existing?.pct_basis              ?? 'pct_revenue',
    applied_streams:       existing?.applied_streams        ?? [],
    applied_products:      existing?.applied_products       ?? [],
    // per-employee specific
    applied_departments:   existing?.applied_departments    ?? [],
    applied_titles:        existing?.applied_titles         ?? [],
  }
  return base
}

const allRows = reactive(
  props.expensesData.length > 0
    ? props.expensesData.map(r => makeRow(r.tab_type ?? 'fixed_recurring', r))
    : []
)

function rowsByTab(tab) { return allRows.filter(r => r.tab_type === tab) }
function addRow(tab) { allRows.push(makeRow(tab)) }
function removeRow(id) {
  const idx = allRows.findIndex(r => r._id === id)
  if (idx !== -1) allRows.splice(idx, 1)
}
function removeStream(row, sk) { row.applied_streams = row.applied_streams.filter(s => s !== sk) }
function removeProduct(row, pk) { row.applied_products = row.applied_products.filter(p => p !== pk) }
function removeDept(row, id) {
  row.applied_departments = row.applied_departments.filter(d => d !== id)
  // Clear any titles that no longer belong to remaining depts
  const validTitles = titlesForDepts(row.applied_departments).map(t => t.id)
  row.applied_titles = row.applied_titles.filter(t => validTitles.includes(t))
}
function removeTitle(row, id) { row.applied_titles = row.applied_titles.filter(t => t !== id) }

// Dropdown state
const openDropdown = ref(null)
function toggleDropdown(key) { openDropdown.value = openDropdown.value === key ? null : key }

function handleOutsideClick(e) {
  if (!e.target?.closest?.('.stream-dropdown')) {
    openDropdown.value = null
  }
}
onMounted(() => document.addEventListener('click', handleOutsideClick))
onUnmounted(() => document.removeEventListener('click', handleOutsideClick))

// ── Payment Policy Modal ───────────────────────────────────────────────────
const policyModalRow = ref(null)
const policyDraft    = ref(null)

function openPolicyModal(row) {
  policyModalRow.value = row
  policyDraft.value = {
    preset:   row.payment_policy?.preset ?? 'cash',
    tranches: (row.payment_policy?.tranches ?? [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}])
                .map(t => ({ pct: t.pct, days: t.days })),
    vat_rate:          Number(row.vat_rate) || 0,
    is_deductible:     !!row.is_deductible,
    withhold_tax_rate: Number(row.withhold_tax_rate) || 0,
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
  const vat = Number(policyDraft.value.vat_rate) || 0
  policyModalRow.value.vat_rate          = vat
  policyModalRow.value.is_deductible     = vat > 0 && !!policyDraft.value.is_deductible
  policyModalRow.value.withhold_tax_rate = Number(policyDraft.value.withhold_tax_rate) || 0
  closePolicyModal()
}

const taxesValid = computed(() => {
  if (!policyDraft.value) return true
  return [policyDraft.value.vat_rate, policyDraft.value.withhold_tax_rate]
    .every(v => { const n = Number(v) || 0; return n >= 0 && n <= 100 })
})

const trancheSum = computed(() => {
  if (!policyDraft.value) return 0
  return policyDraft.value.tranches.reduce((s, t) => s + (Number(t.pct) || 0), 0)
})

const tranchesValid = computed(() => Math.abs(trancheSum.value - 100) < 0.01)

function policyLabel(row) {
  const map = { cash: 'Cash', quarterly: 'Quarterly', semi_annual: 'Semi-Annual', annual: 'Annual', custom: 'Custom' }
  const parts = [map[row.payment_policy?.preset ?? 'cash'] ?? 'Cash']
  if (Number(row.vat_rate) > 0) parts.push(`VAT ${Number(row.vat_rate)}%${row.is_deductible ? ' deductible' : ''}`)
  if (Number(row.withhold_tax_rate) > 0) parts.push(`WHT ${Number(row.withhold_tax_rate)}%`)
  return parts.join(' · ')
}

// ── Cost helpers ───────────────────────────────────────────────────────
function fixedAnnualCostY1(row) {
  const amount = Number(row.amount) || 0
  const freq = row.frequency ?? 'monthly'
  if (freq === 'monthly')     return amount * 12
  if (freq === 'quarterly')   return amount * 4
  if (freq === 'semi_annual') return amount * 2
  return amount // annual
}

function tabAnnualY1(tab) {
  return rowsByTab(tab).reduce((sum, r) => {
    if (tab === 'fixed_recurring') return sum + fixedAnnualCostY1(r)
    if (tab === 'one_time')        return sum + (Number(r.amount) || 0)
    return sum // percentage and per_employee — can't compute without external data
  }, 0)
}

const fixedAnnualY1 = computed(() =>
  tabAnnualY1('fixed_recurring') + tabAnnualY1('one_time')
)

function fmt(n) {
  if (n == null || isNaN(n)) return '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Flash (the layout's toast) ─────────────────────────────────────────
// The toast is shared by the whole app, and a save is a plain fetch that leaving the page does not cancel: an
// answer that comes after the user left must not show its message on the next page.
const { showToast } = useZvToast()
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })
function showFlash(type, text) {
  if (pageLeft) return
  showToast({ message: text, type })
}

// ── CSRF helper ────────────────────────────────────────────────────────
function getCsrf() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return c ? decodeURIComponent(c) : ''
}

async function apiFetch(url, options = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-XSRF-TOKEN': getCsrf(),
      ...options.headers,
    },
    ...options,
  })
}

// ── Save ───────────────────────────────────────────────────────────────
const saving = ref(false)

function buildPayload() {
  return allRows.map(({ _id, ...rest }) => {
    // Embed resolved item name so Financial Results can use it as row label
    const catId  = rest.expense_category_id
    const itemId = rest.expense_item_id
    let label = null
    if (itemId) {
      for (const cat of props.expenseCategories) {
        const item = (cat.items ?? []).find(i => i.id === itemId)
        if (item) { label = item.name; break }
      }
    }
    if (!label && catId) {
      const cat = props.expenseCategories.find(c => c.id === catId)
      label = cat?.name ?? null
    }
    if (!label) {
      const tabLabels = { fixed_recurring: tx('Fixed Expense'), one_time: tx('One-Time Expense'), percentage: tx('Variable Expense'), per_employee: tx('Per-Employee Expense') }
      label = tabLabels[rest.tab_type] ?? 'Expense'
    }
    // the pages and exports that show one increase figure read annual_increase_pct: the second year's rate
    return { ...rest, annual_increase_pct: Number(rest.increase_rates?.[0]) || 0, _label: label }
  })
}

async function doSave() {
  saving.value = true
  try {
    const payload = buildPayload()
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/expenses`,
      { method: 'POST', body: JSON.stringify({ expenses_data: payload, submit_button: 'save' }) }
    )
    const json = await res.json()
    if (json.success) {
      showFlash('success', tx('Expenses saved successfully.'))
    } else {
      showFlash('error', tx('Save failed. Please try again.'))
    }
  } catch (e) {
    showFlash('error', tx('Network error. Please try again.'))
  } finally {
    saving.value = false
  }
}

async function saveRows() { await doSave() }

async function saveAndNext() {
  saving.value = true
  let leaving = false   // the save worked and the next page is loading: both buttons stay locked until it has
  try {
    const payload = buildPayload()
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/expenses`,
      { method: 'POST', body: JSON.stringify({ expenses_data: payload, submit_button: 'next' }) }
    )
    const json = await res.json()
    if (json.success && json.redirect) {
      leaving = true
      router.visit(json.redirect, { onFinish: () => { saving.value = false } })
    } else {
      showFlash('error', tx('Save failed. Please try again.'))
    }
  } catch (e) {
    showFlash('error', tx('Network error. Please try again.'))
  } finally {
    if (!leaving) saving.value = false
  }
}

// ── Write-up ───────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref(props.writeupTextSaved ?? '')
const savingWriteup = ref(false)

async function saveWriteup() {
  savingWriteup.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/writeup`,
      { method: 'POST', body: JSON.stringify({ step: 'expenses', text: writeupText.value }) }
    )
    const json = await res.json()
    if (json.success ?? res.ok) {
      writeupOpen.value = false
      showFlash('success', tx('Write-up saved.'))
    }
  } catch (e) {
    showFlash('error', tx('Write-up save failed.'))
  } finally {
    savingWriteup.value = false
  }
}
</script>

<style scoped>
.exp-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.exp-page > .card,
.exp-page > .subtabs,
.exp-page > .toolbar {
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

.tab-count {
  display: inline-block;
  min-width: 20px;
  margin-inline-start: 6px;
  padding: 0 6px;
  border-radius: 999px;
  background: var(--surface-3);
  color: var(--ink);
  font-size: 11.5px;
  font-weight: 700;
  text-align: center;
}

/* on the selected (filled) tab: a white bubble, the count in the section colour */
.subtabs button.on .tab-count {
  background: var(--card);
  color: var(--sec-ink);
}

.empty-tab {
  padding: var(--s5) 0;
}

/* one expense: its fields in a grid, a line between expenses */
.exp-row {
  padding-block: var(--s4);
  border-top: 1px solid var(--line);
}

.exp-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: var(--s3);
  align-items: start;
}

.exp-grid.pair {
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
}

.exp-grid.four {
  grid-template-columns: repeat(auto-fit, minmax(170px, 220px));
}

.exp-grid .span2 {
  grid-column: span 2;
}

@media (max-width: 600px) {
  .exp-grid .span2 {
    grid-column: auto;
  }
}

.fld-hint {
  font-size: 11px;
  color: var(--mute);
}

.fld-hint.warn {
  color: var(--amber-ink);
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

.exp-grid .inp,
.exp-grid .sel,
.pair-grid .inp {
  width: 100%;
}

.inc-rates {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 6px;
}

.inc-rates .cin {
  gap: 4px;
}

input.inp.rate-input {
  flex: 0 0 64px;
  width: 64px;
  padding: 0 6px;
  text-align: center;
}

.row-end {
  display: flex;
  align-items: flex-end;
  justify-content: flex-end;
  align-self: end;
}

/* a figure the page works out from the row */
.calc-box {
  display: flex;
  align-items: center;
  height: 34px;
  padding: 0 10px;
  border-radius: var(--r-sm);
  background: var(--green-soft);
  color: var(--green-ink);
  font-weight: 700;
}

/* the policy with its taxes ("Quarterly · VAT 14% deductible · WHT 1%") wraps instead of being cut */
.btn.policy-btn {
  justify-content: flex-start;
  width: 100%;
  height: auto;
  min-height: 36px;
  padding-block: 6px;
  border-radius: var(--r-sm);
  white-space: normal;
  text-align: start;
}

/* the multi-choice lists: chips in a box, the choices in a panel under it */
.ms {
  position: relative;
}

.ms-box {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
  min-height: 34px;
  padding: 3px 8px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--field);
  cursor: pointer;
}

.ms-box:hover {
  border-color: var(--faint);
}

.ms-box .chip {
  margin: 0;
}

.chip-stream {
  font-weight: 400;
}

.ms-chev {
  margin-inline-start: auto;
  color: var(--mute);
}

.chip-dept {
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.chip-title {
  background: color-mix(in srgb, var(--k6) 15%, var(--card));
  color: color-mix(in srgb, var(--k6) 72%, var(--ink));
}

.ms-panel {
  position: absolute;
  inset-inline: 0;
  top: calc(100% + 4px);
  z-index: 30;
  max-height: 260px;
  overflow-y: auto;
  padding: 4px 0;
  border: 1px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  box-shadow: var(--shadow-pop);
}

.ms-opt {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 7px 12px;
  color: var(--ink);
  cursor: pointer;
}

.ms-opt:hover {
  background: var(--surface-3);
}

.ms-note {
  margin-inline-start: auto;
}

.ms-empty {
  margin: 0;
  padding: 7px 12px;
}

.sub-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  margin-top: var(--s2);
  padding: 10px 14px;
  border-radius: var(--r-sm);
  background: var(--green-soft);
  color: var(--green-ink);
  font-size: 13px;
  font-weight: 600;
}

.sum-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

.sum-line b {
  color: var(--amber-ink);
  font-size: 20px;
}

.pair-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s2);
}

.check-row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.writeup-table {
  min-width: 100%;
}

.writeup-notes {
  min-height: 180px;
}
</style>
