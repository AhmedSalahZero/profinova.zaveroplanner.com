<template>
  <Head :title="tx('Microfinance — New Branches')" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="micro_finance" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance`" class="backlink">{{ tx('← Back to Existing Branches') }}</Link>
        <p class="eyebrow mt2">{{ tx('Microfinance — New Branches') }}</p>
        <h2>{{ tx('New Branches Planning') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
      </div>
    </div>

    <div class="nb-page">

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — NEW BRANCH OPENINGS PROJECTION REPEATER
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Section 1 — New Branches Openings Projection') }}</h3>
          <p class="mute small">
            {{ tx('Plan to open new branches at different points in time. Each row = one batch of branches opening on a given month.') }}
          </p>

          <div class="tw nomax mt3">
            <table class="nb-grid openings-grid">
              <thead>
                <tr>
                  <th class="action-col"><span class="vh">{{ tx('Remove') }}</span></th>
                  <th class="tc">{{ tx('Batch #') }}</th>
                  <th class="tc">{{ tx('# Branches') }}<br>{{ tx('Opening') }}</th>
                  <th class="tc">{{ tx('Opening Month') }}<br>{{ tx('(Construction Start)') }}</th>
                  <th class="tc">{{ tx('Operation Start') }}<br>{{ tx('Month') }}</th>
                  <th class="tc">{{ tx('ROU Rent Amount') }}<br>{{ tx('(EGP / Branch)') }}</th>
                  <th class="tc">{{ tx('ROU Duration') }}<br>{{ tx('(Months)') }}</th>
                  <th class="tc">{{ tx('Annual') }}<br>{{ tx('Increase %') }}</th>
                  <th class="tc">{{ tx('Discount') }}<br>{{ tx('Rate %') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(batch, bi) in branchOpenings" :key="bi">
                  <td class="tc">
                    <button type="button" class="xbtn" :aria-label="tx('Remove branch opening')" @click="askRemove('batch', bi)">✕</button>
                  </td>
                  <td class="tc"><span class="chip row-chip">{{ bi + 1 }}</span></td>
                  <td class="tc">
                    <input type="number" min="1" v-model.number="batch.count" data-test="batch-count"
                      class="inp compact" @focus="$event.target.select()" />
                  </td>
                  <td class="tc">
                    <input type="month" v-model="batch.start_date" :min="operationStartMonth" class="inp date-input" />
                  </td>
                  <td class="tc">
                    <input type="month" v-model="batch.operation_date" class="inp date-input" />
                  </td>
                  <td class="tc">
                    <input type="number" min="0" v-model.number="batch.rou_amount"
                      class="inp amount-input" @focus="$event.target.select()" />
                  </td>
                  <td class="tc">
                    <input type="number" min="1" v-model.number="batch.rou_duration_months"
                      class="inp compact" @focus="$event.target.select()" />
                  </td>
                  <td class="tc">
                    <CopyInput v-model="batch.rou_annual_increase_pct" input-class="compact" :min="0" step="0.01" suffix="%" :copy="false" />
                  </td>
                  <td class="tc">
                    <CopyInput v-model="batch.rou_discount_rate_pct" input-class="compact" :min="0" step="0.01" suffix="%" :copy="false" />
                  </td>
                </tr>
                <tr v-if="branchOpenings.length === 0">
                  <td colspan="9" class="empty-state">
                    {{ tx('No new branch openings planned. Click "+ Add Branch Opening" to plan.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <button type="button" class="btn btn-line sm mt3" @click="addBranchOpening">{{ tx('+ Add Branch Opening') }}</button>
        </section>

        <!-- ═══════════════════════════════════════════════════════════════════
             SECTION 2 — NEW BRANCHES PRODUCT MIX CONFIGURATION
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.productMix" @toggle="sections.productMix = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 2 — New Branches Product Mix Configuration') }}</h3>
              <p class="mute small">
                {{ tx('One row per product. Columns are relative months (Mth-0 = branch operation start). Mix % per month must total 100% across all products.') }}
              </p>
            </div>
            <div class="actions">
              <button type="button" class="btn btn-line sm" @click.stop.prevent="addNbRow">{{ tx('+ Add Product Row') }}</button>
              <span class="badge">{{ sections.productMix ? tx('Hide') : tx('Show') }}</span>
            </div>
          </summary>

          <div class="fold-body">
            <div class="tw nomax">
              <table class="nb-grid product-grid">
                <thead>
                  <tr>
                    <th class="idx">#</th>
                    <th class="product-col">{{ tx('Product') }}</th>
                    <th class="num">{{ tx('Tenor') }}<br>{{ tx('(Months)') }}</th>
                    <th class="num">{{ tx('Early Pmnt') }}<br>{{ tx('Installments') }}</th>
                    <th class="num">{{ tx('Avg Loan') }}<br>{{ tx('Amount') }}</th>
                    <th>{{ tx('Funded By') }}</th>
                    <th v-for="mo in newBranchMonths" :key="`nbph-${mo}`" class="tc month-col">{{ tx('Mth-{mo}', { mo: mo }) }}</th>
                    <th class="right action-col">{{ tx('Del') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(row, ri) in nbRows" :key="row._id">

                    <!-- Row A: Product config + Mix % -->
                    <tr class="product-config">
                      <td class="idx" rowspan="2">
                        <span class="chip row-chip">{{ ri + 1 }}</span>
                      </td>
                      <td rowspan="2">
                        <!-- a long Arabic name is written right to left, so its start shows (it was cut off) -->
                        <select v-model="row.product_name" class="sel product-select"
                          :dir="textDirection(row.product_name)" :title="row.product_name || undefined">
                          <option value="">{{ tx('-- Select Product --') }}</option>
                          <option v-for="p in mfProducts" :key="p.id" :value="p.name">{{ p.name }}</option>
                        </select>
                      </td>
                      <td class="num" rowspan="2">
                        <input type="number" min="1" max="120" v-model.number="row.tenor_months"
                          class="inp compact" @focus="$event.target.select()" @change="nbAutoFundedBy(row)" />
                      </td>
                      <td class="num" rowspan="2">
                        <input type="number" min="0" v-model.number="row.early_payment_installments_count"
                          class="inp compact" @focus="$event.target.select()" />
                      </td>
                      <td class="num" rowspan="2">
                        <input type="number" min="0" v-model.number="row.avg_loan_amount"
                          class="inp amount-input" @focus="$event.target.select()" />
                      </td>
                      <td rowspan="2">
                        <select v-model="row.funded_by" class="sel">
                          <option value="by_odas">{{ tx('By ODAs') }}</option>
                          <option value="by_bank">{{ tx('By MTLs') }}</option>
                        </select>
                      </td>
                      <!-- Row A label -->
                      <td :colspan="newBranchMonths.length + 1" class="group-label mix-label">
                        {{ tx('▸ Mix % (product contribution per month — must total 100%)') }}
                      </td>
                    </tr>

                    <!-- Row B: Mix % inputs -->
                    <tr class="product-values">
                      <td v-for="mo in newBranchMonths" :key="`nbmix-${ri}-${mo}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.1" min="0" max="100"
                              v-model.number="row.product_mix_monthly[mo]"
                              class="inp compact" @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                          </div>
                          <span class="badge" :class="Math.abs(nbColMixTotal(mo) - 100) < 0.1 ? 'b-green' : 'b-red'">
                            Σ {{ nbColMixTotal(mo).toFixed(0) }}%
                          </span>
                          <button type="button" class="cin-dots" :title="tx('Repeat to end')" @click="nbRepeatMix(ri, mo)">⋯</button>
                        </div>
                      </td>
                      <td class="right">
                        <button type="button" class="xbtn" :aria-label="tx('Remove product')" @click="askRemove('product', ri)">✕</button>
                      </td>
                    </tr>

                    <!-- Row C: Flat Rate % label -->
                    <tr class="rate-label-row">
                      <td :colspan="newBranchMonths.length + 8" class="group-label rate-label">{{ tx('▸ Flat Rate % (annual)') }}</td>
                    </tr>

                    <!-- Row D: Flat Rate % inputs -->
                    <tr class="product-values">
                      <td colspan="6"></td>
                      <td v-for="mo in newBranchMonths" :key="`nbflat-${ri}-${mo}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.01" min="0" max="100"
                              v-model.number="row.flat_rate_monthly[mo]"
                              class="inp compact" @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                          </div>
                          <button type="button" class="cin-dots" :title="tx('Repeat to end')" @click="nbRepeatFlat(ri, mo)">⋯</button>
                        </div>
                      </td>
                      <td></td>
                    </tr>

                    <!-- Row E: Setup Fee Rate % inputs (collapsible) -->
                    <tr v-if="row.showSetupFees" class="setup-row">
                      <td colspan="6" class="setup-label">
                        {{ tx('Setup Fee Rate % ({v})', { v: row.product_name || 'Product ' + (ri + 1) }) }}
                      </td>
                      <td v-for="mo in newBranchMonths" :key="`nbsfr-${ri}-${mo}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" step="0.01" min="0"
                              v-model.number="row.setup_fee_rate_monthly[mo]"
                              class="inp compact" @focus="$event.target.select()" />
                            <span class="cin-suffix">%</span>
                          </div>
                          <button type="button" class="cin-dots" :title="tx('Repeat to end')" @click="nbRepeatSetupFeeRate(ri, mo)">⋯</button>
                        </div>
                      </td>
                      <td></td>
                    </tr>

                    <!-- Row F: Setup Fee Duration inputs (collapsible) -->
                    <tr v-if="row.showSetupFees" class="setup-row">
                      <td colspan="6" class="setup-label">{{ tx('Setup Fee Duration (Months)') }}</td>
                      <td v-for="mo in newBranchMonths" :key="`nbsfd-${ri}-${mo}`" class="month-cell">
                        <div class="month-input-stack">
                          <div class="cin">
                            <input type="number" min="1" max="60"
                              v-model.number="row.setup_fee_duration_monthly[mo]"
                              class="inp compact" @focus="$event.target.select()" />
                            <span class="cin-suffix">{{ tx('m') }}</span>
                          </div>
                          <button type="button" class="cin-dots" :title="tx('Repeat to end')" @click="nbRepeatSetupFeeDur(ri, mo)">⋯</button>
                        </div>
                      </td>
                      <td></td>
                    </tr>

                    <!-- Row G: Setup Fees toggle -->
                    <tr class="setup-toggle-row">
                      <td :colspan="newBranchMonths.length + 8">
                        <button type="button" class="btn btn-line sm" @click="row.showSetupFees = !row.showSetupFees">
                          {{ row.showSetupFees ? tx('▲ Hide Setup Fees') : tx('▼ Setup Fees & Duration') }}
                        </button>
                      </td>
                    </tr>

                  </template>
                  <tr v-if="nbRows.length === 0">
                    <td :colspan="newBranchMonths.length + 8" class="empty-state">
                      {{ tx('No products configured yet. Click “+ Add Product Row” to begin.') }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — NEW BRANCHES MANPOWER HIRING
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.manpower" @toggle="sections.manpower = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 3 — New Branches Staff Hiring') }}</h3>
              <p class="mute small">
                {{ tx('Month columns are relative: Mth-0 = branch operation start month. Amounts are per branch (will be multiplied by branch count).') }}
              </p>
            </div>
            <span class="badge">{{ sections.manpower ? tx('Hide') : tx('Show') }}</span>
          </summary>

          <div class="fold-body">
            <div class="tw nomax">
              <table class="nb-grid">
                <thead>
                  <tr>
                    <th class="num">{{ tx('Initial') }}<br>{{ tx('Count') }}</th>
                    <th class="num">{{ tx('Net Salary') }}<br><span class="mute small">{{ tx('(EGP/mo)') }}</span></th>
                    <th class="position-col">{{ tx('Position Title') }}</th>
                    <th v-for="mo in newBranchMonths" :key="`mph-${mo}`" class="tc month-col">
                      {{ tx('Mth-{mo}', { mo: mo }) }}<br><span class="mute small">{{ tx('Hiring #') }}</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(pos, pi) in generalPositions" :key="pi">
                    <td class="num">
                      <input type="number" min="0" v-model.number="pos.initial_count"
                        class="inp compact" @focus="$event.target.select()" />
                    </td>
                    <td class="num">
                      <input type="number" min="0" v-model.number="pos.net_salary"
                        class="inp amount-input" @focus="$event.target.select()" placeholder="0" />
                    </td>
                    <td><span class="chip">{{ tx(pos.title) }}</span></td>
                    <td v-for="mo in newBranchMonths" :key="`mpc-${pi}-${mo}`" class="month-cell">
                      <div class="month-input-stack">
                        <input type="number" min="0"
                          v-model.number="pos.hiring[mo]" :disabled="beforeOperation(mo)" :title="beforeOperation(mo) ? beforeOperationTitle(study) : undefined"
                          class="inp compact" @focus="$event.target.select()" />
                        <button v-if="!beforeOperation(mo)" type="button" class="cin-dots" :title="tx('Repeat to end')" @click="repeatHiringNew(pos, mo)">⋯</button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — NEW BRANCHES LOAN OFFICERS HIRING
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.loanOfficers" @toggle="sections.loanOfficers = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 4 — New Branches Loan Officers Hiring & Cases') }}</h3>
              <p class="mute small">{{ tx('Per new branch. Mth-0 = operation start. Cases ramp up as officers gain experience.') }}</p>
            </div>
            <span class="badge">{{ sections.loanOfficers ? tx('Hide') : tx('Show') }}</span>
          </summary>

          <div class="fold-body officers-body">
            <!-- New LO Hiring -->
            <div>
              <h4>{{ tx('New Loan Officers Hiring (Per New Branch)') }}</h4>
              <div class="tw nomax">
                <table class="nb-grid">
                  <thead>
                    <tr>
                      <th class="num">{{ tx('Initial') }}<br>{{ tx('Count') }}</th>
                      <th class="num">{{ tx('Net Salary') }}<br><span class="mute small">{{ tx('(EGP/mo)') }}</span></th>
                      <th class="position-col">{{ tx('Position') }}</th>
                      <th v-for="mo in newBranchMonths" :key="`loh-${mo}`" class="tc month-col">
                        {{ tx('Mth-{mo}', { mo: mo }) }}<br><span class="mute small">{{ tx('Hiring #') }}</span>
                      </th>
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
                          class="inp amount-input" @focus="$event.target.select()" placeholder="0" />
                      </td>
                      <td><span class="chip m">{{ tx(pos.title) }}</span></td>
                      <td v-for="mo in newBranchMonths" :key="`loc-${pi}-${mo}`" class="month-cell">
                        <div class="month-input-stack">
                          <input type="number" min="0"
                            v-model.number="pos.hiring[mo]" :disabled="beforeOperation(mo)" :title="beforeOperation(mo) ? beforeOperationTitle(study) : undefined"
                            class="inp compact" @focus="$event.target.select()" />
                          <button v-if="!beforeOperation(mo)" type="button" class="cin-dots" :title="tx('Repeat to end')" @click="repeatLOHiring(pos, mo)">⋯</button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- New LO Cases -->
            <div>
              <h4>{{ tx('New Loan Officers Cases Projection (Per New Branch, From Operation Date)') }}</h4>
              <div class="tw nomax">
                <table class="nb-grid">
                  <thead>
                    <tr>
                      <th class="position-col">{{ tx('Position') }}</th>
                      <th v-for="mo in newBranchMonths" :key="`lch-${mo}`" class="tc month-col">
                        {{ tx('Mth-{mo}', { mo: mo }) }}<br><span class="mute small">{{ tx('Cases #') }}</span>
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi">
                      <td><span class="chip m">{{ tx(pos.title) }}</span></td>
                      <td v-for="mo in newBranchMonths" :key="`lcm-${pi}-${mo}`" class="month-cell">
                        <div class="month-input-stack">
                          <input type="number" min="0"
                            v-model.number="pos.cases[mo]" :disabled="beforeOperation(mo)" :title="beforeOperation(mo) ? beforeOperationTitle(study) : undefined"
                            class="inp compact" @focus="$event.target.select()" />
                          <button v-if="!beforeOperation(mo)" type="button" class="cin-dots" :title="tx('Repeat to end')" @click="repeatLOCases(pos, mo)">⋯</button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </details>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — NEW BRANCHES EXPENSES (per branch)
        ═══════════════════════════════════════════════════════════════════ -->
        <details class="fold" :open="sections.expenses" @toggle="sections.expenses = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('Section 5 — New Branch Expenses') }}</h3>
              <p class="mute small">{{ tx('Average expense per new branch. Will be multiplied by the number of new branches at each opening.') }}</p>
            </div>
            <div class="actions">
              <button type="button" class="btn btn-line sm" @click.stop.prevent="addNewBranchExpense">{{ tx('+ Add Expense') }}</button>
              <span class="badge">{{ sections.expenses ? tx('Hide') : tx('Show') }}</span>
            </div>
          </summary>

          <div class="fold-body">
            <div class="tw nomax">
              <table class="nb-grid expense-grid">
                <thead>
                  <tr>
                    <th class="action-col"><span class="vh">{{ tx('Remove') }}</span></th>
                    <th>{{ tx('Expense Category') }}</th>
                    <th>{{ tx('Expense Name') }}</th>
                    <th class="num">{{ tx('Monthly Amount') }}<br>{{ tx('(Per Branch)') }}</th>
                    <th>{{ tx('Payment Terms') }}</th>
                    <th class="num">{{ tx('VAT %') }}</th>
                    <th class="num">{{ tx('Withhold %') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(exp, ei) in newBranchExpenses" :key="ei">
                    <td class="tc">
                      <button type="button" class="xbtn" :aria-label="tx('Remove expense')" @click="askRemove('expense', ei)">✕</button>
                    </td>
                    <td>
                      <select v-model="exp.expense_category_id" @change="onNbExpenseCategoryChange(exp)" class="sel expense-select">
                        <option :value="null" disabled>{{ tx('— Select Category —') }}</option>
                        <option v-for="cat in branchExpenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                      </select>
                    </td>
                    <td>
                      <select v-model="exp.expense_item_id" @change="onNbExpenseItemChange(exp)" class="sel expense-select"
                        :disabled="!exp.expense_category_id">
                        <option :value="null" disabled>{{ tx('— Select Expense —') }}</option>
                        <option v-for="item in nbExpenseItemsForCategory(exp.expense_category_id)" :key="item.id" :value="item.id">
                          {{ item.name }}
                        </option>
                      </select>
                    </td>
                    <td class="num">
                      <input type="number" min="0" v-model.number="exp.monthly_amount" data-test="expense-amount"
                        class="inp amount-input" @focus="$event.target.select()" />
                    </td>
                    <td>
                      <button type="button" class="btn btn-line sm policy-button" @click="openNbPolicyModal(exp)">
                        {{ nbPolicyLabel(exp) }}
                      </button>
                    </td>
                    <td class="num">
                      <CopyInput v-model="exp.vat_rate" input-class="compact" :min="0" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <td class="num">
                      <CopyInput v-model="exp.withhold_rate" input-class="compact" :min="0" step="0.01" suffix="%" :copy="false" />
                    </td>
                  </tr>
                  <tr v-if="newBranchExpenses.length === 0">
                    <td colspan="7" class="empty-state">{{ tx('No expenses added yet.') }}</td>
                  </tr>
                  <tr v-if="branchExpenseCategories.length === 0">
                    <td colspan="7">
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
             RESULTS TABLE — NEW BRANCHES REVENUE PROJECTION
        ═══════════════════════════════════════════════════════════════════ -->
        <details v-if="results.length > 0" class="fold" :open="sections.results" @toggle="sections.results = $event.currentTarget.open">
          <summary>
            <div>
              <h3>{{ tx('New Branches Revenue Projection By Category') }}</h3>
              <p class="mute small">{{ tx('Aggregated monthly output from calculation engine — new branches only.') }}</p>
            </div>
            <span class="badge">{{ sections.results ? tx('Hide') : tx('Show') }}</span>
          </summary>

          <div class="fold-body">
            <div class="tw nomax">
              <table class="nb-grid results-grid">
                <thead>
                  <tr>
                    <th class="result-item-col">{{ tx('Item') }}</th>
                    <th v-for="(r, mi) in results" :key="mi" class="num month-col">
                      {{ monthLabel(mi) }}<br><span class="mute small">{{ yearLabel(mi) }}</span>
                    </th>
                    <th class="num total-col">{{ tx('Total') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in resultRows" :key="row.key" :class="{ sub: row.bold }">
                    <td :class="row.tone">{{ tx(row.label) }}</td>
                    <td v-for="(r, mi) in results" :key="mi" class="num" :class="row.tone || 'mute'">
                      {{ r[row.key] ? fmtNum(r[row.key]) : '—' }}
                    </td>
                    <td class="num" :class="row.tone || 'output-value'">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[row.key]) || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </details>

        <div class="toolbar">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance`" class="btn btn-line">
            {{ tx('← Existing Branches') }}
          </Link>
          <button type="button" class="btn btn-line" :disabled="busy" @click="saveData">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="busy || nbRows.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <!-- Loan Report button — shows when rows are saved -->
          <button
            v-if="nbRows.length > 0"
            type="button"
            class="btn btn-line"
            :disabled="reportLoading"
            @click="openLoanReport"
          >
            <ZvIcon name="report" :size="15" /> {{ reportLoading ? tx('Loading…') : tx('Loan Report') }}
          </button>
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/funding`" class="btn">
            {{ tx('Next: Portfolio Funding Structure →') }}
          </Link>
        </div>

    </div><!-- /body -->

    <ZvModal :open="pendingRemove !== null" :title="tx('Remove row')" @close="pendingRemove = null">
      <p class="mute">{{ removeQuestion }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="pendingRemove = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmRemove">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>

    <!-- ── PAYMENT POLICY MODAL ──────────────────────────────────────────────── -->
    <ZvModal
      :open="!!(nbPolicyModalRow && nbPolicyDraft)"
      :title="tx('Payment Policy')"
      :subtitle="tx('Expense')"
      dismiss="backdrop" @close="closeNbPolicyModal"
    >
      <template v-if="nbPolicyDraft">
        <!-- Presets -->
        <div class="policy-section">
          <p class="eyebrow">{{ tx('Select Preset') }}</p>
          <div class="actions">
            <button v-for="p in ['cash','quarterly','semi_annual','annual','custom']" :key="p"
              type="button"
              class="btn sm"
              :class="{ 'btn-line': nbPolicyDraft.preset !== p }"
              @click="nbPolicyDraft.preset = p">
              {{ p === 'cash' ? tx('Cash') : p === 'quarterly' ? tx('Quarterly') : p === 'semi_annual' ? tx('Semi-Annual') : p === 'annual' ? tx('Annual') : tx('Custom') }}
            </button>
          </div>
        </div>

        <!-- Custom tranches -->
        <div v-if="nbPolicyDraft.preset === 'custom'" class="policy-section">
          <p class="eyebrow">{{ tx('Custom Payment Tranches') }}</p>
          <p class="mute small">{{ tx('3 tranches must sum to 100%. Days = days after invoice date.') }}</p>
          <div class="tranche-list">
            <div v-for="(t, ti) in nbPolicyDraft.tranches" :key="ti" class="card tight tranche-card">
              <p class="small"><strong>{{ tx('Tranche {v}', { v: ti + 1 }) }}</strong></p>
              <div class="tranche-grid">
                <label class="fld">
                  <span>{{ tx('Percentage %') }}</span>
                  <span class="cin">
                    <input type="number" min="0" max="100" step="1" v-model.number="t.pct" class="inp wide" />
                    <span class="cin-suffix">%</span>
                  </span>
                </label>
                <label class="fld">
                  <span>{{ tx('Due in (days)') }}</span>
                  <input type="number" min="0" step="1" v-model.number="t.days" class="inp wide" />
                </label>
              </div>
            </div>
          </div>
          <!-- Validation -->
          <div class="note" :class="nbTranchesValid ? 'ok' : 'warn'">
            {{ tx('Tranches sum to {nbTrancheSum}%', { nbTrancheSum: nbTrancheSum }) }}
            <span v-if="nbTranchesValid"> ✓</span>
            <span v-else>{{ ' ' }}{{ tx('(must equal 100%)') }}</span>
          </div>
        </div>
      </template>

      <template #footer>
        <button type="button" class="btn btn-line" @click="closeNbPolicyModal">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="nbPolicyDraft?.preset === 'custom' && !nbTranchesValid" @click="applyNbPolicy">
          {{ tx('Apply Policy') }}
        </button>
      </template>
    </ZvModal>

    <!-- ══ LOAN REPORT DRAWER ═══════════════════════════════════════════ -->
    <ZvDrawer
      :open="reportOpen"
      :title="tx('All Disbursement Cohorts — Client & Funding Schedule')"
      :subtitle="tx('{n} cohort(s) · Click a row to expand its full schedule', { n: reportLoans.length })"
      :eyebrow="tx('Microfinance Loan Report — New Branches')"
      wide
      @close="reportOpen = false"
    >
      <template #actions>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches/report/export`"
          target="_blank"
          class="btn btn-line sm">
          <ZvIcon name="download" :size="15" /> {{ tx('Export to Excel') }}
        </a>
      </template>

      <p class="note">
        {{ tx('Indicative only. The ODA cost in the financial statements comes from the ODA Statement (Net CBE + ODA margin).') }}
      </p>

      <div class="legend report-legend">
        <span><i class="sw report-client"></i>{{ tx('Client Loan (Company → Borrower)') }}</span>
        <span><i class="sw report-bank"></i>{{ tx('ODA / Bank MTL (Funder → Company)') }}</span>
        <span><i class="sw report-dot report-grace"></i>{{ tx('Grace period') }}</span>
        <span><i class="sw report-dot report-disb"></i>{{ tx('Disbursement row') }}</span>
        <span><i class="sw report-dot report-early"></i>{{ tx('Early payment bundle') }}</span>
      </div>

      <div class="tw report-table-wrap">
        <table class="report-table">
          <thead>
            <tr>
              <th class="toggle-col"></th>
              <th>{{ tx('Product') }}</th>
              <th class="tc">{{ tx('Disb. Month') }}</th>
              <th class="tc">{{ tx('Tenor') }}</th>
              <th class="tc">{{ tx('Grace') }}</th>
              <th class="tc">{{ tx('# Loans') }}</th>
              <th class="num client-col">{{ tx('Total Disbursed') }}</th>
              <th class="tc interest-col">{{ tx('Flat Rate %') }}</th>
              <th class="tc interest-col">{{ tx('Dec. Rate %') }}</th>
              <th class="num interest-col">{{ tx('Client Interest') }}</th>
              <th class="tc funding-col bank">{{ tx('Funded By') }}</th>
              <th class="tc funding-col bank">{{ tx('Debt %') }}</th>
              <th class="num funding-col bank">{{ tx('Funding Principal') }}</th>
              <th class="tc funding-col bank">{{ tx('Funding Rate %') }}</th>
              <th class="num funding-col bank">{{ tx('Funding Interest') }}</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(loan, li) in reportLoans" :key="li">
              <tr class="report-summary" :class="{ expanded: expandedReportRows.has(li) }" @click="toggleReportRow(li)">
                <td class="tc dim">
                  <span class="report-caret" :class="{ open: expandedReportRows.has(li) }">›</span>
                </td>
                <td class="name-cell"><strong>{{ loan.product_name }}</strong></td>
                <td class="tc">{{ loan.disb_month_label }}</td>
                <td class="tc">
                  {{ tx('{tenor_months}m', { tenor_months: loan.tenor_months }) }}
                  <span v-if="loan.early_count > 0" class="badge early-badge">{{ tx('E{early_count}', { early_count: loan.early_count }) }}</span>
                </td>
                <td class="tc">{{ loan.grace_months > 0 ? tx('{grace_months}m', { grace_months: loan.grace_months }) : '—' }}</td>
                <td class="tc num">{{ loan.num_loans }}</td>
                <td class="num client-col">{{ fmtNum(loan.client_principal) }}</td>
                <td class="tc num interest-col">{{ loan.flat_rate_pct?.toFixed(2) }}%</td>
                <td class="tc num interest-col">{{ loan.client_rate_pct?.toFixed(2) }}%</td>
                <td class="num interest-col">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                <td class="tc funding-col bank">
                  <span class="badge" :class="loan.funded_by === 'by_odas' ? 'b-amber' : 'b-green'">
                    {{ loan.funded_by === 'by_odas' ? tx('ODA') : tx('Bank MTL') }}
                  </span>
                </td>
                <td class="tc num funding-col bank">{{ loan.debt_pct?.toFixed(0) }}%</td>
                <td class="num funding-col bank">{{ fmtNum(loan.funding_principal) }}</td>
                <td class="tc num funding-col bank">{{ loan.funding_rate_pct?.toFixed(2) }}%</td>
                <td class="num funding-col bank">{{ fmtNum(loan.funding_summary?.total_interest) }}</td>
              </tr>

              <!-- Expanded schedules -->
              <tr v-if="expandedReportRows.has(li)" class="schedule-detail">
                <td colspan="15" class="schedule-shell">
                  <div class="schedule-scroll">
                    <table class="schedule-table">
                      <thead>
                        <tr>
                          <td colspan="7" class="schedule-title client">
                            {{ tx('🏢 CLIENT LOAN — {fmtNum} EGP @ {v}% flat ({v2}% decreasing)', { fmtNum: fmtNum(loan.client_principal), v: loan.flat_rate_pct?.toFixed(2), v2: loan.client_rate_pct?.toFixed(2) }) }}
                            <span v-if="loan.early_count > 0" class="badge early-badge">
                              {{ tx('⚡ Early payment: first {early_count} installment{v} bundled at disbursement', { early_count: loan.early_count, v: loan.early_count > 1 ? 's' : '' }) }}
                            </span>
                          </td>
                          <td class="schedule-gap"></td>
                          <td colspan="6" class="schedule-title bank">
                            {{ tx('{v} — {fmtNum} EGP @ {v2}% · {v3}% of disbursement', { v: loan.funded_by === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN', fmtNum: fmtNum(loan.funding_principal), v2: loan.funding_rate_pct?.toFixed(2), v3: loan.debt_pct?.toFixed(0) }) }}
                          </td>
                        </tr>
                        <tr>
                          <th>{{ tx('Period') }}</th>
                          <th class="tc">{{ tx('Date') }}</th>
                          <th class="num">{{ tx('Opening Bal') }}</th>
                          <th class="num">{{ tx('Interest') }}</th>
                          <th class="num">{{ tx('Principal') }}</th>
                          <th class="num">{{ tx('Installment') }}</th>
                          <th class="num">{{ tx('Closing Bal') }}</th>
                          <th class="schedule-gap"></th>
                          <th>{{ tx('Period') }}</th>
                          <th class="tc">{{ tx('Date') }}</th>
                          <th class="num">{{ tx('Opening Bal') }}</th>
                          <th class="num">{{ tx('Interest') }}</th>
                          <th class="num">{{ tx('Principal') }}</th>
                          <th class="num">{{ tx('Installment') }}</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.funding_schedule?.length ?? 0))" :key="si"
                          :class="rptRowClass(loan, si)">
                          <template v-if="loan.client_schedule?.[si]">
                            <td :class="rptCellClass(loan.client_schedule[si], 'client')">
                              <template v-if="loan.client_schedule[si].is_early_bundle">{{ loan.client_schedule[si].period_label }}</template>
                              <template v-else>{{ loan.client_schedule[si].period ?? tx('D') }}</template>
                            </td>
                            <td class="tc num loan-sched-cell client">{{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}</td>
                            <td class="num loan-sched-cell client">{{ fmtNum(loan.client_schedule[si].opening_balance) }}</td>
                            <td class="num loan-sched-cell client emphasis">{{ fmtNum(loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}</td>
                            <td class="num loan-sched-cell client">{{ fmtNum(loan.client_schedule[si].principal) }}</td>
                            <td class="num loan-sched-cell client">{{ fmtNum(loan.client_schedule[si].installment) }}</td>
                            <td class="num loan-sched-cell client" :class="(loan.client_schedule[si].closing_balance ?? 0) < 1 ? 'paid' : 'mute'">{{ fmtNum(loan.client_schedule[si].closing_balance) }}</td>
                          </template>
                          <template v-else><td colspan="7" class="loan-sched-cell client loan-sched-empty"></td></template>
                          <td class="schedule-gap"></td>
                          <template v-if="loan.funding_schedule?.[si]">
                            <td :class="rptCellClass(loan.funding_schedule[si], 'bank')">{{ loan.funding_schedule[si].period ?? tx('D') }}</td>
                            <td class="tc num loan-sched-cell bank">{{ (loan.funding_schedule[si].date ?? loan.funding_schedule[si].period_end ?? '').slice(0,7) }}</td>
                            <td class="num loan-sched-cell bank">{{ fmtNum(loan.funding_schedule[si].opening_balance) }}</td>
                            <td class="num loan-sched-cell bank emphasis">{{ fmtNum(loan.funding_schedule[si].interest ?? loan.funding_schedule[si].interest_payment) }}</td>
                            <td class="num loan-sched-cell bank">{{ fmtNum(loan.funding_schedule[si].principal) }}</td>
                            <td class="num loan-sched-cell bank">{{ fmtNum(loan.funding_schedule[si].installment) }}</td>
                          </template>
                          <template v-else><td colspan="6" class="loan-sched-cell bank loan-sched-empty"></td></template>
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
import { operationStartIndex, beforeOperationTitle } from '@/Utils/studyCalendar.js'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { textDirection } from '@/Utils/textDirection.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:           Object,
  study:             Object,
  revenueStreams:    Array,
  sectionStatuses:   Object,
  branchStaffTitles: Array,
  loanOfficerTitles: Array,
  mfProducts:        Array,
  savedNewBranchConfig: Object,
  totalMonths:       { type: Number, default: 12 },
  branchExpenseCategories: { type: Array, default: () => [] },
  savedResults:      { type: Array, default: () => [] },
})

// messages go to the layout toast
const { showToast } = useZvToast()
function showFlash(msg, type = 'success') {
  showToast({ message: msg, type })
}

const sections = reactive({ productMix: true, manpower: true, loanOfficers: true, expenses: true, results: true })

// ── Results ───────────────────────────────────────────────────────────────────
const results = computed(() => props.savedResults ?? [])

// tone: the line colour (blue for the volumes, red for the provision, amber for the funding costs, grey for the
// counts; no tone is the ink); bold: a sub-total row
const resultRows = [
  { key: 'new_disbursements',     label: tx('New Disbursements'),     tone: 'ink-blue', bold: false },
  { key: 'outstanding_portfolio', label: tx('Outstanding Portfolio'), tone: 'ink-blue', bold: true  },
  { key: 'interest_income',       label: tx('Interest Income'),       tone: 'ink',      bold: false },
  { key: 'setup_fee_income',      label: tx('Setup Fee Income'),      tone: 'ink',      bold: false },
  { key: 'admin_fee_income',      label: tx('Admin Fee Income'),      tone: 'ink',      bold: false },
  { key: 'ecl_provision',         label: tx('ECL Provision'),         tone: 'neg',      bold: false },
  { key: 'bank_funding_cost',     label: tx('Bank Funding Cost'),     tone: 'ink-amber', bold: false },
  { key: 'oda_funding_cost',      label: tx('ODA Funding Cost'),      tone: 'ink-amber', bold: false },
  { key: 'principal_collected',   label: tx('Principal Collected'),   tone: 'mute',     bold: false },
  { key: 'active_contracts',      label: tx('Active Contracts'),      tone: 'mute',     bold: false },
  { key: 'new_contracts',         label: tx('New Contracts'),         tone: 'mute',     bold: false },
]

function monthLabel(mi) {
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  const startDate = new Date(props.study?.study_start_date ?? Date.now())
  const d = new Date(startDate.getFullYear(), startDate.getMonth() + mi, 1)
  return months[d.getMonth()]
}
function yearLabel(mi) {
  const startDate = new Date(props.study?.study_start_date ?? Date.now())
  const d = new Date(startDate.getFullYear(), startDate.getMonth() + mi, 1)
  return String(d.getFullYear())
}

// ── Branch openings repeater ──────────────────────────────────────────────────
const studyStartMonth = props.study?.study_start_date?.slice(0, 7) ?? ''
const branchOpenings = reactive(
  props.savedNewBranchConfig?.branch_openings?.length
    ? props.savedNewBranchConfig.branch_openings.map(b => ({ ...b }))
    : []
)

function addBranchOpening() {
  branchOpenings.push({
    count: 1,
    start_date: studyStartMonth,
    operation_date: studyStartMonth,
    rou_amount: 0,
    rou_duration_months: 12,
    rou_annual_increase_pct: 0,
    rou_discount_rate_pct: 10,
  })
}

// ── New Branches Product Mix rows ────────────────────────────────────────────────
let _nbUid = 1
function blankNbRow() {
  return {
    _id: _nbUid++,
    product_name: '',
    tenor_months: 12,
    grace_months: 0,
    early_payment_installments_count: 0,
    avg_loan_amount: 25000,
    funded_by: 'by_odas',
    product_mix_monthly: Array(24).fill(0),
    flat_rate_monthly: Array(24).fill(30),
    setup_fee_rate_monthly: Array(24).fill(1),
    setup_fee_duration_monthly: Array(24).fill(12),
    showSetupFees: false,
  }
}

function restoreNbRow(r) {
  return {
    ...r,
    _id: _nbUid++,
    product_mix_monthly: Array.isArray(r.product_mix_monthly) ? r.product_mix_monthly : Array(24).fill(0),
    flat_rate_monthly: Array.isArray(r.flat_rate_monthly) ? r.flat_rate_monthly : Array(24).fill(30),
    setup_fee_rate_monthly: Array.isArray(r.setup_fee_rate_monthly) ? r.setup_fee_rate_monthly : Array(24).fill(1),
    setup_fee_duration_monthly: Array.isArray(r.setup_fee_duration_monthly) ? r.setup_fee_duration_monthly : Array(24).fill(12),
    showSetupFees: false,
  }
}

const nbRows = ref(
  props.savedNewBranchConfig?.product_mix_config?.length
    ? props.savedNewBranchConfig.product_mix_config.map(restoreNbRow)
    : [blankNbRow()]
)

function addNbRow() { nbRows.value.push(blankNbRow()) }

// A branch opening, a product row or an expense is removed only after the confirm box says so
const pendingRemove = ref(null)   // { type: 'batch' | 'product' | 'expense', index }
const REMOVE_QUESTION = {
  batch:   tx('Remove this branch opening?'),
  product: tx('Remove this product row and its monthly rates?'),
  expense: tx('Remove this expense row?'),
}
const removeQuestion = computed(() => REMOVE_QUESTION[pendingRemove.value?.type] ?? '')
function askRemove(type, index) { pendingRemove.value = { type, index } }
function confirmRemove() {
  const p = pendingRemove.value
  if (!p) return
  if (p.type === 'batch')   branchOpenings.splice(p.index, 1)
  if (p.type === 'product') nbRows.value.splice(p.index, 1)
  if (p.type === 'expense') newBranchExpenses.splice(p.index, 1)
  pendingRemove.value = null
}

function nbAutoFundedBy(row) {
  row.funded_by = row.tenor_months > 12 ? 'by_bank' : 'by_odas'
}

function nbColMixTotal(mo) {
  return nbRows.value.reduce((s, r) => s + (parseFloat(r.product_mix_monthly[mo]) || 0), 0)
}

function nbRepeatMix(ri, mo) {
  const val = nbRows.value[ri].product_mix_monthly[mo]
  for (let m = mo + 1; m < 24; m++) nbRows.value[ri].product_mix_monthly[m] = val
}

function nbRepeatFlat(ri, mo) {
  const val = nbRows.value[ri].flat_rate_monthly[mo]
  for (let m = mo + 1; m < 24; m++) nbRows.value[ri].flat_rate_monthly[m] = val
}

function nbRepeatSetupFeeRate(ri, mo) {
  const val = nbRows.value[ri].setup_fee_rate_monthly[mo]
  for (let m = mo + 1; m < 24; m++) nbRows.value[ri].setup_fee_rate_monthly[m] = val
}

function nbRepeatSetupFeeDur(ri, mo) {
  const val = nbRows.value[ri].setup_fee_duration_monthly[mo]
  for (let m = mo + 1; m < 24; m++) nbRows.value[ri].setup_fee_duration_monthly[m] = val
}

// ── Month range for new branch grids ─────────────────────────────────────────
const newBranchMonths = Array.from({ length: 24 }, (_, i) => i)
// Round 2 (as Vero, whose new branches page shows the operation months only): no branch opens, nobody is hired and
// nothing is lent before the operation start, so those months are locked here, sent as 0, and refused by the server
// (App\Support\OperationStart)
const operationStart = computed(() => operationStartIndex(props.study))
function beforeOperation(mo) { return mo < operationStart.value }
function withoutMonthsBeforeOperation(list) { return (list ?? []).map((v, k) => (k < operationStart.value ? 0 : v)) }
// the first month a branch can open, 'YYYY-MM' (the month input's min)
const operationStartMonth = computed(() => {
  const [y, m] = String(props.study?.study_start_date ?? '').slice(0, 7).split('-').map(Number)
  if (!y || !m) return undefined
  const d = new Date(y, m - 1 + operationStart.value, 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
})

// ── General staff positions ───────────────────────────────────────────────────
const generalPositions = reactive(
  (props.branchStaffTitles?.length
    ? props.branchStaffTitles.map(t => {
        const saved = props.savedNewBranchConfig?.manpower_hiring?.find(s => s.position === t.title) ?? null
        return {
          title:         t.title,
          net_salary:    saved?.net_salary ?? 0,
          initial_count: saved?.initial_count ?? 0,
          hiring: Array.isArray(saved?.hiring_by_month) ? saved.hiring_by_month : Array(24).fill(0),
        }
      })
    : [
        { title: tx('Branch Manager'),      net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: tx('Team Leader'),         net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: tx('Senior Loan Officer'), net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: tx('Loan Officer'),        net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: tx('Accountant'),          net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: tx('Admin Assistance'),    net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: tx('Security Officer'),    net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
      ]
  )
)

const loanOfficerPositions = reactive(
  (props.loanOfficerTitles?.length
    ? props.loanOfficerTitles.map(t => {
        const savedH = props.savedNewBranchConfig?.new_loan_officers_hiring?.find(s => s.position === t.title)
        const savedC = props.savedNewBranchConfig?.new_loan_officers_cases?.find(s => s.position === t.title)
        return {
          title:         t.title,
          net_salary:    savedH?.net_salary ?? 0,
          initial_count: savedH?.initial_count ?? 0,
          hiring: Array.isArray(savedH?.hiring_by_month) ? savedH.hiring_by_month : Array(24).fill(0),
          cases:  Array.isArray(savedC?.cases_by_month)  ? savedC.cases_by_month  : Array(24).fill(0),
        }
      })
    : [
        { title: tx('Senior Loan Officer'), net_salary: 0, initial_count: 0, hiring: Array(24).fill(0), cases: Array(24).fill(0) },
        { title: tx('Loan Officer'),        net_salary: 0, initial_count: 0, hiring: Array(24).fill(0), cases: Array(24).fill(0) },
      ]
  )
)

function repeatHiringNew(pos, mo) {
  const val = pos.hiring[mo]
  for (let m = mo + 1; m < 24; m++) pos.hiring[m] = val
}
function repeatLOHiring(pos, mo) {
  const val = pos.hiring[mo]
  for (let m = mo + 1; m < 24; m++) pos.hiring[m] = val
}
function repeatLOCases(pos, mo) {
  const val = pos.cases[mo]
  for (let m = mo + 1; m < 24; m++) pos.cases[m] = val
}

// ── New branch expenses ───────────────────────────────────────────────────────
function nbRestorePaymentPolicy(e) {
  let policy = { preset: 'cash', tranches: [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}] }
  if (e.payment_policy && typeof e.payment_policy === 'object') {
    policy = e.payment_policy
  } else if (e.payment_terms && typeof e.payment_terms === 'string') {
    try { policy = JSON.parse(e.payment_terms) } catch (_) {}
  }
  return { ...e, payment_policy: policy }
}

const savedExpArr = Array.isArray(props.savedNewBranchConfig?.branch_expenses)
  ? props.savedNewBranchConfig.branch_expenses
  : (typeof props.savedNewBranchConfig?.branch_expenses === 'string'
    ? JSON.parse(props.savedNewBranchConfig.branch_expenses || '[]')
    : [])

const newBranchExpenses = reactive(
  savedExpArr.length ? savedExpArr.map(e => nbRestorePaymentPolicy(e)) : []
)

// Helper: get items for a given category_id
function nbExpenseItemsForCategory(categoryId) {
  if (!categoryId) return []
  const cat = props.branchExpenseCategories.find(c => c.id === categoryId || c.id === parseInt(categoryId))
  return cat ? cat.items : []
}
function onNbExpenseCategoryChange(exp) {
  const cat = props.branchExpenseCategories.find(c => c.id === exp.expense_category_id || c.id === parseInt(exp.expense_category_id))
  exp.expense_category = cat ? cat.name : ''
  exp.expense_item_id = null
  exp.expense_name = ''
}
function onNbExpenseItemChange(exp) {
  const items = nbExpenseItemsForCategory(exp.expense_category_id)
  const found = items.find(i => i.id === exp.expense_item_id || i.id === parseInt(exp.expense_item_id))
  exp.expense_name = found ? found.name : ''
}
function addNewBranchExpense() {
  const firstCat = props.branchExpenseCategories[0] ?? null
  newBranchExpenses.push({
    expense_category_id: firstCat ? firstCat.id : null,
    expense_category: firstCat ? firstCat.name : '',
    expense_item_id: null,
    expense_name: '',
    monthly_amount: 0,
    payment_policy: { preset: 'cash', tranches: [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}] },
    vat_rate: 0,
    withhold_rate: 0,
  })
}

// ── Payment Policy Modal (New Branch Expenses) ────────────────────────────────
const nbPolicyModalRow = ref(null)
const nbPolicyDraft    = ref(null)

function openNbPolicyModal(exp) {
  nbPolicyModalRow.value = exp
  nbPolicyDraft.value = {
    preset:   exp.payment_policy?.preset ?? 'cash',
    tranches: (exp.payment_policy?.tranches ?? [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}])
                .map(t => ({ ...t })),
  }
}
function closeNbPolicyModal() {
  nbPolicyModalRow.value = null
  nbPolicyDraft.value    = null
}
function applyNbPolicy() {
  if (!nbPolicyModalRow.value || !nbPolicyDraft.value) return
  nbPolicyModalRow.value.payment_policy = {
    preset:   nbPolicyDraft.value.preset,
    tranches: nbPolicyDraft.value.tranches.map(t => ({ pct: Number(t.pct), days: Number(t.days) })),
  }
  closeNbPolicyModal()
}
const nbTrancheSum    = computed(() => {
  if (!nbPolicyDraft.value) return 0
  return nbPolicyDraft.value.tranches.reduce((s, t) => s + (Number(t.pct) || 0), 0)
})
const nbTranchesValid = computed(() => Math.abs(nbTrancheSum.value - 100) < 0.01)
function nbPolicyLabel(exp) {
  const map = { cash: 'Cash', quarterly: 'Quarterly', semi_annual: 'Semi-Annual', annual: 'Annual', custom: 'Custom' }
  return map[exp.payment_policy?.preset ?? 'cash'] ?? 'Cash'
}


// ── Save ──────────────────────────────────────────────────────────────────────
const saving = ref(false)

function buildPayload() {
  return {
    new_branch: {
      branch_openings: branchOpenings.map(b => ({ ...b })),
      product_mix_config: nbRows.value.map(r => ({
        product_name: r.product_name,
        tenor_months: r.tenor_months,
        grace_months: 0,   // a microfinance loan has no grace period (phase 4)
        early_payment_installments_count: r.early_payment_installments_count,
        avg_loan_amount: r.avg_loan_amount,
        funded_by: r.funded_by,
        product_mix_monthly: [...r.product_mix_monthly],
        flat_rate_monthly: [...r.flat_rate_monthly],
        setup_fee_rate_monthly: [...r.setup_fee_rate_monthly],
        setup_fee_duration_monthly: [...r.setup_fee_duration_monthly],
      })),
      manpower_hiring: generalPositions.map(p => ({
        position: p.title, net_salary: p.net_salary, initial_count: p.initial_count, hiring_by_month: withoutMonthsBeforeOperation(p.hiring),
      })),
      new_loan_officers_hiring: loanOfficerPositions.map(p => ({
        position: p.title, net_salary: p.net_salary, initial_count: p.initial_count, hiring_by_month: withoutMonthsBeforeOperation(p.hiring),
      })),
      new_loan_officers_cases: loanOfficerPositions.map(p => ({
        position: p.title, cases_by_month: withoutMonthsBeforeOperation(p.cases),
      })),
      branch_expenses: newBranchExpenses.map(e => ({
        ...e,
        payment_terms: JSON.stringify(e.payment_policy ?? { preset: 'cash', tranches: [{pct:100,days:0},{pct:0,days:0},{pct:0,days:0}] }),
      })),
    },
  }
}

function saveData() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/new-branches/save`,
    buildPayload(),
    {
      preserveScroll: true,
      onSuccess: () => showFlash(tx('New branches data saved.')),
      onError: () => showFlash(tx('Save failed — please try again.'), 'error'),
      onFinish: () => { saving.value = false },
    }
  )
}

const calculating = ref(false)
// Save and Calculate are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || calculating.value)

function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/new-branches/calculate`,
    buildPayload(),
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => showFlash(tx('New branches calculation complete.')),
      onError: () => showFlash(tx('Calculation failed — please try again.'), 'error'),
      onFinish: () => { calculating.value = false },
    }
  )
}

// ── Format helper ─────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Loan Report ───────────────────────────────────────────────────────────────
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
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/new-branches/report`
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
      showFlash(tx('No disbursement cohorts found. Save the product mix first.'), 'error')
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

// a schedule row: the early payment bundle, the disbursement and a grace period stand out, the others alternate
function rptRowClass(loan, si) {
  const c = loan.client_schedule?.[si]
  const f = loan.funding_schedule?.[si]
  const rowType = c?.row_type ?? f?.row_type ?? ''
  if (c?.is_early_bundle || f?.is_early_bundle) return 'loan-sched-row is-early'
  if (rowType === 'disbursement') return 'loan-sched-row is-disbursement'
  if (rowType === 'grace')        return 'loan-sched-row is-grace'
  return si % 2 === 0 ? 'loan-sched-row' : 'loan-sched-row alternate'
}

// the period cell of one side: the early bundle in violet, the disbursement in green, a grace period in amber
function rptCellClass(row, side) {
  const rt = row?.row_type ?? ''
  const state = row?.is_early_bundle ? 'is-early' : rt === 'disbursement' ? 'is-disbursement' : rt === 'grace' ? 'is-grace' : 'period'
  return ['loan-sched-cell', side, state]
}
</script>

<style scoped>
.nb-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.nb-page > .card,
.nb-page > details.fold {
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

details.fold > summary {
  justify-content: space-between;
  align-items: center;
}

details.fold summary > div:first-child {
  flex: 1 1 380px;
}

details.fold summary h3 {
  margin: 0;
  font-size: 15px;
}

.officers-body {
  display: flex;
  flex-direction: column;
  gap: var(--s4);
}

.row-chip {
  justify-content: center;
  min-width: 26px;
  margin: 0;
  padding: 3px 7px;
}

.idx,
.action-col,
.toggle-col {
  width: 48px;
  min-width: 48px;
}

.product-col {
  min-width: 240px;
}

.position-col {
  min-width: 170px;
}

.month-col {
  min-width: 96px;
}

.result-item-col {
  min-width: 200px;
}

.total-col {
  min-width: 110px;
}

.nb-grid {
  min-width: 100%;
}

.openings-grid {
  min-width: 980px;
}

.product-grid {
  min-width: 1400px;
}

.expense-grid {
  min-width: 980px;
}

input.inp.compact {
  width: 64px;
}

input.inp.amount-input {
  width: 120px;
}

input.inp.date-input {
  width: 150px;
}

.product-select,
.expense-select,
.policy-button {
  width: 100%;
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.compact) {
  flex: none;
  width: 64px;
}

.cin {
  justify-content: center;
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

.group-label.mix-label {
  background: var(--amber-soft);
  color: var(--amber-ink);
}

.group-label.rate-label {
  background: var(--blue-soft);
  color: var(--blue-ink);
}

.rate-label-row td,
.setup-row td,
.setup-toggle-row td {
  border-top: 1px solid var(--line);
}

.setup-label {
  color: var(--amber-ink);
  font-weight: 700;
  white-space: normal;
}

/* a product's cells span several rows, so in these rows the first cell is a month, not the pinned name column */
.month-cell:first-child {
  position: static;
  box-shadow: none;
  font-weight: 400;
}

.month-cell {
  vertical-align: top;
  text-align: center;
}

.month-input-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
}

.month-input-stack .badge {
  height: 20px;
  padding-inline: 7px;
}

.ink {
  color: var(--ink);
}

.ink-blue {
  color: var(--blue-ink);
}

.ink-amber {
  color: var(--amber-ink);
}

.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.policy-section + .policy-section {
  margin-top: var(--s4);
}

.policy-section .eyebrow {
  margin: 0 0 var(--s2);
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

.report-client {
  --sw: var(--k1);
}

.report-bank {
  --sw: var(--k3);
}

.report-dot {
  border-radius: 50%;
  border-width: 2px;
}

/* row-state dots look like the tinted rows (soft fill, dark ring), apart from the solid squares */
.report-grace {
  --sw: var(--amber-soft);
  border-color: var(--amber-ink);
}

.report-disb {
  --sw: var(--green-soft);
  border-color: var(--green-ink);
}

.report-early {
  --sw: color-mix(in srgb, var(--k4) 15%, var(--card));
  border-color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.early-badge {
  margin-inline-start: 6px;
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
  text-transform: none;
  letter-spacing: 0;
}

.report-table-wrap {
  border-radius: var(--r-sm);
}

.report-table {
  min-width: 1300px;
}

.client-col {
  background: color-mix(in srgb, var(--k1) 10%, var(--row-bg, var(--card)));
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.interest-col {
  background: color-mix(in srgb, var(--k2) 10%, var(--row-bg, var(--card)));
  color: var(--amber-ink);
}

.funding-col.bank {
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
  min-width: 1100px;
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

.loan-sched-cell.period {
  color: var(--mute);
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

.loan-sched-row.is-early {
  --row-bg: color-mix(in srgb, var(--k4) 15%, var(--card));
}

.loan-sched-cell.is-disbursement,
.loan-sched-cell.paid {
  color: var(--green-ink);
  font-weight: 700;
}

.loan-sched-cell.is-grace {
  color: var(--amber-ink);
  font-weight: 700;
}

.loan-sched-cell.is-early {
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
  font-weight: 700;
}

.loan-sched-cell.loan-sched-empty {
  opacity: .55;
}

@media (max-width: 700px) {
  .tranche-grid {
    grid-template-columns: 1fr;
  }
}
</style>
