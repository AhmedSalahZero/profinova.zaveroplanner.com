<template>
  <Head :title="`Microfinance — New Branches`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="micro_finance" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            ← Back to Existing Branches
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-semibold uppercase tracking-widest text-emerald-400">Microfinance — New Branches</span>
              </div>
              <h1 class="text-2xl font-bold text-white">New Branches Planning</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>
            <div class="flex items-center gap-3 flex-wrap">
              <button @click="saveData" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>
              <button @click="calculate" :disabled="calculating || nbRows.length === 0"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Loan Report button — shows when rows are saved -->
              <button v-if="nbRows.length > 0"
                @click="openLoanReport"
                :disabled="reportLoading"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--green-soft); border:1px solid #10b981; color:var(--green-ink);">
                <svg v-if="reportLoading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                {{ reportLoading ? 'Loading…' : 'Loan Report' }}
              </button>

              <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/funding`"
                class="flex items-center gap-1.5 text-sm font-semibold px-5 py-2 rounded-lg"
                style="background:var(--card); border:1px solid #6366f1; color:var(--ink);">
                Next: Portfolio Funding →
              </Link>
            </div>
          </div>
        </div>
      </div>

      <!-- ── BODY ───────────────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Flash -->
        <div v-if="flash"
          class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:var(--green-ink);'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:var(--red-ink);'">
          {{ flash.message }}
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — NEW BRANCH OPENINGS PROJECTION REPEATER
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid #10b981;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400">
                Section 1 — New Branches Openings Projection
              </p>
              <p class="text-xs text-white mt-0.5">
                Plan to open new branches at different points in time. Each row = one batch of branches opening on a given month.
              </p>
            </div>
            <button @click="addBranchOpening"
              class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
              style="background:var(--green-soft); border:1px solid #10b981; color:var(--green-ink);">
              + Add Branch Opening
            </button>
          </div>

          <div class="p-4">
            <table class="w-full text-xs" style="min-width:700px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="px-2 py-2 text-emerald-300 w-8">✕</th>
                  <th class="px-3 py-2 text-left text-emerald-300 font-semibold" style="min-width:60px;">Batch #</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:100px;"># Branches<br>Opening</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:130px;">Opening Month<br>(Construction Start)</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:130px;">Operation Start<br>Month</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:130px;">ROU Rent Amount<br>(EGP / Branch)</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:90px;">ROU Duration<br>(Months)</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:90px;">Annual<br>Increase %</th>
                  <th class="px-3 py-2 text-center text-emerald-300 font-semibold" style="min-width:90px;">Discount<br>Rate %</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(batch, bi) in branchOpenings" :key="bi"
                  :style="bi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-2 py-2 text-center">
                    <button @click="branchOpenings.splice(bi, 1)"
                      class="text-xs px-1.5 py-0.5 rounded"
                      style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">✕</button>
                  </td>
                  <td class="px-3 py-2 text-center text-white font-semibold">{{ bi + 1 }}</td>
                  <td class="px-3 py-2 text-center">
                    <input type="number" min="1" v-model.number="batch.count"
                      class="cell-input w-16 text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-3 py-2 text-center">
                    <input type="month" v-model="batch.start_date" :min="operationStartMonth"
                      class="cell-input w-full text-center" />
                  </td>
                  <td class="px-3 py-2 text-center">
                    <input type="month" v-model="batch.operation_date"
                      class="cell-input w-full text-center" />
                  </td>
                  <td class="px-3 py-2 text-center">
                    <input type="number" min="0" v-model.number="batch.rou_amount"
                      class="cell-input w-28 text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-3 py-2 text-center">
                    <input type="number" min="1" v-model.number="batch.rou_duration_months"
                      class="cell-input w-16 text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-3 py-2 text-center">
                    <div class="flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" v-model.number="batch.rou_annual_increase_pct"
                        class="cell-input w-16 text-center" @focus="$event.target.select()" />
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                  <td class="px-3 py-2 text-center">
                    <div class="flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" v-model.number="batch.rou_discount_rate_pct"
                        class="cell-input w-16 text-center" @focus="$event.target.select()" />
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                </tr>
                <tr v-if="branchOpenings.length === 0">
                  <td colspan="9" class="px-4 py-8 text-center text-white">
                    No new branch openings planned. Click "+ Add Branch Opening" to plan.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════════════════
             SECTION 2 — NEW BRANCHES PRODUCT MIX CONFIGURATION
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid #3b82f6;">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Section 2 — New Branches Product Mix Configuration
              </p>
              <p class="text-xs text-white mt-0.5">
                One row per product. Columns are relative months (Mth-0 = branch operation start). Mix % per month must total 100% across all products.
              </p>
            </div>
            <div class="flex items-center gap-2">
              <button @click="addNbRow"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
                style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add Product Row
              </button>
              <button @click="sections.productMix = !sections.productMix"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
                {{ sections.productMix ? 'Hide' : 'Show' }}
              </button>
            </div>
          </div>

          <div v-show="sections.productMix" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1400px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="w-7 px-2 py-2 text-cyan-300">#</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:200px;">Product</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">Tenor<br>(Months)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:100px;">Early Pmnt<br>Installments</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Avg Loan<br>Amount</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:100px;">Funded By</th>
                  <th v-for="mo in newBranchMonths" :key="`nbph-${mo}`"
                    class="text-center px-1 py-2 text-cyan-300 font-semibold" style="min-width:90px;">
                    Mth-{{ mo }}
                  </th>
                  <th class="px-2 py-2 text-right text-cyan-300 font-semibold" style="min-width:60px;">Del</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in nbRows" :key="row._id">

                  <!-- Row A: Product config + Mix % -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-1 py-3 text-center" rowspan="2"
                      style="border-right:2px solid var(--line); vertical-align:middle;">
                      <span class="inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold"
                        style="background:var(--blue-soft); color:var(--blue-ink);">{{ ri + 1 }}</span>
                    </td>
                    <td class="px-1 py-1" rowspan="2" style="border-right:1px solid var(--line); vertical-align:middle;">
                      <select v-model="row.product_name" class="cell-select w-full">
                        <option value="">-- Select Product --</option>
                        <option v-for="p in mfProducts" :key="p.id" :value="p.name">{{ p.name }}</option>
                      </select>
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="2" style="vertical-align:middle;">
                      <input type="number" min="1" max="120" v-model.number="row.tenor_months"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" @change="nbAutoFundedBy(row)" />
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="2" style="vertical-align:middle;">
                      <input type="number" min="0" v-model.number="row.early_payment_installments_count"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="2" style="vertical-align:middle;">
                      <input type="number" min="0" v-model.number="row.avg_loan_amount"
                        class="cell-input w-20 text-center" @focus="$event.target.select()" />
                    </td>
                    <td class="px-1 py-1 text-center" rowspan="2" style="border-right:2px solid var(--line); vertical-align:middle;">
                      <select v-model="row.funded_by" class="cell-select">
                        <option value="by_odas">By ODAs</option>
                        <option value="by_bank">By MTLs</option>
                      </select>
                    </td>
                    <!-- Row A label -->
                    <td :colspan="newBranchMonths.length + 1" class="px-2 py-1.5" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                      <span class="text-xs font-semibold" style="color:var(--amber-ink);">&#9658; Mix % (product contribution per month — must total 100%)</span>
                    </td>
                  </tr>

                  <!-- Row B: Mix % inputs -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td v-for="mo in newBranchMonths" :key="`nbmix-${ri}-${mo}`"
                      class="px-1 py-2 text-center" style="min-width:90px; border-bottom:1px solid var(--line);">
                      <div class="flex flex-col items-center gap-1">
                        <div class="flex items-center gap-0.5">
                          <input type="number" step="0.1" min="0" max="100"
                            v-model.number="row.product_mix_monthly[mo]"
                            class="cell-input w-14 text-center"
                            style="color:var(--amber-ink); border-color:color-mix(in srgb, var(--amber-ink) 35%, var(--line));"
                            @focus="$event.target.select()" />
                          <span class="text-amber-400 text-xs font-bold">%</span>
                        </div>
                        <div class="text-xs font-semibold"
                          :style="Math.abs(nbColMixTotal(mo) - 100) < 0.1 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'">
                          Σ {{ nbColMixTotal(mo).toFixed(0) }}%
                        </div>
                        <button class="text-amber-400 hover:text-amber-200 text-xs leading-none"
                          @click="nbRepeatMix(ri, mo)" title="Repeat to end">&#8226;&#8226;&#8226;</button>
                      </div>
                    </td>
                    <td class="px-2 py-2 text-right">
                      <button @click="nbRows.splice(ri, 1)"
                        class="text-xs px-2 py-1 rounded-md"
                        style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                        ✕
                      </button>
                    </td>
                  </tr>

                  <!-- Row C: Flat Rate % label -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td :colspan="newBranchMonths.length + 8" class="px-2 py-1.5" style="background:var(--surface-2); border-bottom:1px solid var(--line); border-top:1px solid var(--line);">
                      <span class="text-xs font-semibold" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">&#9658; Flat Rate % (annual)</span>
                    </td>
                  </tr>

                  <!-- Row D: Flat Rate % inputs -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td colspan="6"></td>
                    <td v-for="mo in newBranchMonths" :key="`nbflat-${ri}-${mo}`"
                      class="px-1 py-2 text-center">
                      <div class="flex flex-col items-center gap-1">
                        <div class="flex items-center gap-0.5">
                          <input type="number" step="0.01" min="0" max="100"
                            v-model.number="row.flat_rate_monthly[mo]"
                            class="cell-input w-14 text-center"
                            style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));"
                            @focus="$event.target.select()" />
                          <span class="text-cyan-400 text-xs font-bold">%</span>
                        </div>
                        <button class="text-cyan-400 hover:text-cyan-200 text-xs leading-none"
                          @click="nbRepeatFlat(ri, mo)" title="Repeat to end">&#8226;&#8226;&#8226;</button>
                      </div>
                    </td>
                    <td></td>
                  </tr>

                  <!-- Row E: Setup Fee Rate % inputs (collapsible) -->
                  <tr v-if="row.showSetupFees" :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td colspan="6" class="px-3 py-2 text-amber-300 text-xs font-semibold sticky left-0">
                      Setup Fee Rate % ({{ row.product_name || 'Product ' + (ri + 1) }})
                    </td>
                    <td v-for="mo in newBranchMonths" :key="`nbsfr-${ri}-${mo}`" class="px-1 py-1 text-center">
                      <div class="flex flex-col items-center gap-0.5">
                        <div class="flex items-center gap-0.5">
                          <input type="number" step="0.01" min="0"
                            v-model.number="row.setup_fee_rate_monthly[mo]"
                            class="cell-input w-12 text-center"
                            @focus="$event.target.select()" />
                          <span class="text-amber-400 text-xs">%</span>
                        </div>
                        <button class="text-amber-400 text-xs leading-none"
                          @click="nbRepeatSetupFeeRate(ri, mo)" title="Repeat to end">&#8226;&#8226;&#8226;</button>
                      </div>
                    </td>
                    <td></td>
                  </tr>

                  <!-- Row F: Setup Fee Duration inputs (collapsible) -->
                  <tr v-if="row.showSetupFees" :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td colspan="6" class="px-3 py-2 text-amber-300 text-xs font-semibold sticky left-0">
                      Setup Fee Duration (Months)
                    </td>
                    <td v-for="mo in newBranchMonths" :key="`nbsfd-${ri}-${mo}`" class="px-1 py-1 text-center">
                      <div class="flex flex-col items-center gap-0.5">
                        <div class="flex items-center gap-0.5">
                          <input type="number" min="1" max="60"
                            v-model.number="row.setup_fee_duration_monthly[mo]"
                            class="cell-input w-12 text-center"
                            @focus="$event.target.select()" />
                          <span class="text-white text-xs">m</span>
                        </div>
                        <button class="text-amber-400 text-xs leading-none"
                          @click="nbRepeatSetupFeeDur(ri, mo)" title="Repeat to end">&#8226;&#8226;&#8226;</button>
                      </div>
                    </td>
                    <td></td>
                  </tr>

                  <!-- Row G: Setup Fees toggle -->
                  <tr :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td :colspan="newBranchMonths.length + 8" class="px-3 py-1">
                      <button @click="row.showSetupFees = !row.showSetupFees"
                        class="text-xs text-amber-400 hover:text-amber-200">
                        {{ row.showSetupFees ? '▲ Hide Setup Fees' : '▼ Setup Fees & Duration' }}
                      </button>
                    </td>
                  </tr>

                </template>
                <tr v-if="nbRows.length === 0">
                  <td :colspan="newBranchMonths.length + 8" class="px-4 py-8 text-center text-white">
                    No products configured yet. Click “+ Add Product Row” to begin.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — NEW BRANCHES MANPOWER HIRING
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400">
                Section 3 — New Branches Staff Hiring
              </p>
              <p class="text-xs text-white mt-0.5">
                Month columns are relative: Mth-0 = branch operation start month. Amounts are per branch (will be multiplied by branch count).
              </p>
            </div>
            <button @click="sections.manpower = !sections.manpower"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.manpower ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.manpower" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:80px;">Initial<br>Count</th>
                  <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:110px;">Net Salary<br><span class="text-white font-normal text-xs">(EGP/mo)</span></th>
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position Title</th>
                  <th v-for="mo in newBranchMonths" :key="`mph-${mo}`"
                    class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                    Mth-{{ mo }}<br><span class="text-white font-normal text-xs">Hiring #</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(pos, pi) in generalPositions" :key="pi"
                  :style="pi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="0" v-model.number="pos.initial_count"
                      class="cell-input w-14 text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="0" v-model.number="pos.net_salary"
                      class="cell-input w-24 text-center" @focus="$event.target.select()"
                      placeholder="0" />
                  </td>
                  <td class="px-3 py-2">
                    <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                      style="background:var(--blue-soft); color:var(--blue-ink);">{{ pos.title }}</span>
                  </td>
                  <td v-for="mo in newBranchMonths" :key="`mpc-${pi}-${mo}`" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-0.5">
                      <input type="number" min="0"
                        v-model.number="pos.hiring[mo]" :disabled="beforeOperation(mo)" :title="beforeOperation(mo) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(mo) }"
                        class="cell-input w-12 text-center" @focus="$event.target.select()" />
                      <button class="text-blue-400 text-xs leading-none"
                        v-if="!beforeOperation(mo)" @click="repeatHiringNew(pos, mo)">•••</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — NEW BRANCHES LOAN OFFICERS HIRING
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400">
                Section 4 — New Branches Loan Officers Hiring &amp; Cases
              </p>
              <p class="text-xs text-white mt-0.5">
                Per new branch. Mth-0 = operation start. Cases ramp up as officers gain experience.
              </p>
            </div>
            <button @click="sections.loanOfficers = !sections.loanOfficers"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.loanOfficers ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.loanOfficers" class="p-6 space-y-6">

            <!-- New LO Hiring -->
            <div>
              <p class="text-xs font-semibold text-emerald-400 mb-2">New Loan Officers Hiring (Per New Branch)</p>
              <div class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:900px;">
                  <thead>
                    <tr style="background:var(--surface-2);">
                      <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:80px;">Initial<br>Count</th>
                      <th class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:110px;">Net Salary<br><span class="text-white font-normal text-xs">(EGP/mo)</span></th>
                      <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position</th>
                      <th v-for="mo in newBranchMonths" :key="`loh-${mo}`"
                        class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                        Mth-{{ mo }}<br><span class="text-white font-normal text-xs">Hiring #</span>
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi"
                      :style="pi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                      <td class="px-2 py-2 text-center">
                        <input type="number" min="0" v-model.number="pos.initial_count"
                          class="cell-input w-14 text-center" @focus="$event.target.select()" />
                      </td>
                      <td class="px-2 py-2 text-center">
                        <input type="number" min="0" v-model.number="pos.net_salary"
                          class="cell-input w-24 text-center" @focus="$event.target.select()"
                          placeholder="0" />
                      </td>
                      <td class="px-3 py-2">
                        <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                          style="background:var(--green-soft); color:var(--green-ink);">{{ pos.title }}</span>
                      </td>
                      <td v-for="mo in newBranchMonths" :key="`loc-${pi}-${mo}`" class="px-1 py-1 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <input type="number" min="0"
                            v-model.number="pos.hiring[mo]" :disabled="beforeOperation(mo)" :title="beforeOperation(mo) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(mo) }"
                            class="cell-input w-12 text-center" @focus="$event.target.select()" />
                          <button class="text-emerald-400 text-xs leading-none"
                            v-if="!beforeOperation(mo)" @click="repeatLOHiring(pos, mo)">•••</button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- New LO Cases -->
            <div>
              <p class="text-xs font-semibold text-emerald-400 mb-2">New Loan Officers Cases Projection (Per New Branch, From Operation Date)</p>
              <div class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:900px;">
                  <thead>
                    <tr style="background:var(--surface-2);">
                      <th class="text-left px-3 py-2 text-cyan-300 font-semibold" style="min-width:160px;">Position</th>
                      <th v-for="mo in newBranchMonths" :key="`lch-${mo}`"
                        class="text-center px-2 py-2 text-cyan-300 font-semibold" style="min-width:70px;">
                        Mth-{{ mo }}<br><span class="text-white font-normal text-xs">Cases #</span>
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(pos, pi) in loanOfficerPositions" :key="pi"
                      :style="pi % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                      <td class="px-3 py-2">
                        <span class="inline-block px-3 py-1 rounded text-xs font-semibold"
                          style="background:var(--green-soft); color:var(--green-ink);">{{ pos.title }}</span>
                      </td>
                      <td v-for="mo in newBranchMonths" :key="`lcm-${pi}-${mo}`" class="px-1 py-1 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <input type="number" min="0"
                            v-model.number="pos.cases[mo]" :disabled="beforeOperation(mo)" :title="beforeOperation(mo) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(mo) }"
                            class="cell-input w-12 text-center" @focus="$event.target.select()" />
                          <button class="text-emerald-400 text-xs leading-none"
                            v-if="!beforeOperation(mo)" @click="repeatLOCases(pos, mo)">•••</button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — NEW BRANCHES EXPENSES (per branch)
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400">
                Section 5 — New Branch Expenses
              </p>
              <p class="text-xs text-white mt-0.5">
                Average expense per new branch. Will be multiplied by the number of new branches at each opening.
              </p>
            </div>
            <div class="flex items-center gap-2">
              <button @click="addNewBranchExpense"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--green-soft); border:1px solid #10b981; color:var(--green-ink);">
                + Add Expense
              </button>
              <button @click="sections.expenses = !sections.expenses"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
                {{ sections.expenses ? 'Hide' : 'Show' }}
              </button>
            </div>
          </div>
          <div v-show="sections.expenses" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:980px;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="px-2 py-2 text-cyan-300 w-8">✕</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:150px;">Expense Category</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:160px;">Expense Name</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:110px;">Monthly Amount<br>(Per Branch)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:130px;">Payment Terms</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">VAT %</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Withhold %</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(exp, ei) in newBranchExpenses" :key="ei"
                  :style="ei % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                  <td class="px-2 py-2 text-center">
                    <button @click="newBranchExpenses.splice(ei, 1)"
                      class="text-xs px-1.5 py-0.5 rounded"
                      style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">✕</button>
                  </td>
                  <td class="px-2 py-2">
                    <select v-model="exp.expense_category_id"
                      @change="onNbExpenseCategoryChange(exp)"
                      class="cell-select w-full">
                      <option :value="null" disabled>— Select Category —</option>
                      <option v-for="cat in branchExpenseCategories" :key="cat.id" :value="cat.id"
                        style="background:var(--card); color:var(--ink);">
                        {{ cat.name }}
                      </option>
                    </select>
                  </td>
                  <td class="px-2 py-2">
                    <select v-model="exp.expense_item_id"
                      @change="onNbExpenseItemChange(exp)"
                      class="cell-select w-full"
                      :disabled="!exp.expense_category_id">
                      <option :value="null" disabled>— Select Expense —</option>
                      <option v-for="item in nbExpenseItemsForCategory(exp.expense_category_id)"
                        :key="item.id" :value="item.id"
                        style="background:var(--card); color:var(--ink);">
                        {{ item.name }}
                      </option>
                    </select>
                  </td>
                  <td class="px-2 py-2 text-center">
                    <input type="number" min="0" v-model.number="exp.monthly_amount"
                      class="cell-input w-full text-center" @focus="$event.target.select()" />
                  </td>
                  <td class="px-2 py-2 text-center">
                    <button @click="openNbPolicyModal(exp)"
                      class="text-xs font-semibold px-3 py-1.5 rounded-lg w-full"
                      style="background:var(--card); border:1px solid #6366f1; color:var(--blue-ink);">
                      {{ nbPolicyLabel(exp) }}
                    </button>
                  </td>
                  <td class="px-2 py-2 text-center">
                    <div class="flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" v-model.number="exp.vat_rate"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                  <td class="px-2 py-2 text-center">
                    <div class="flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" v-model.number="exp.withhold_rate"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                      <span class="text-white text-xs">%</span>
                    </div>
                  </td>
                </tr>
                <tr v-if="newBranchExpenses.length === 0">
                  <td colspan="7" class="px-4 py-6 text-center text-white">No expenses added yet.</td>
                </tr>
                <tr v-if="branchExpenseCategories.length === 0">
                  <td colspan="7" class="px-4 py-4 text-center">
                    <span class="text-xs px-3 py-1.5 rounded-lg" style="background:rgba(251,191,36,0.1); border:1px solid rgba(251,191,36,0.3); color:var(--amber-ink);">
                      ⚠️ No branch expense items found in Company Settings → Costs & Expenses. Tag items as "Branch Expense" to populate this selector.
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Bottom navigation -->
        <div class="flex items-center justify-between pt-2 pb-8">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance`"
            class="text-sm text-cyan-400 hover:text-white">
            ← Existing Branches
          </Link>
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/funding`"
            class="flex items-center gap-1.5 text-sm font-semibold px-5 py-2.5 rounded-lg"
            style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
            Next: Portfolio Funding Structure →
          </Link>
        </div>

      </div><!-- /body -->
    </div>

    <!-- ── PAYMENT POLICY MODAL ──────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="nbPolicyModalRow && nbPolicyDraft"
        class="fixed inset-0 z-[10000] flex items-center justify-center"
        style="background:rgba(0,0,0,0.7);"
        @click.self="closeNbPolicyModal">

        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden"
          style="background:var(--surface-2); border:1px solid var(--line); max-height:90vh; display:flex; flex-direction:column;">

          <!-- Header -->
          <div class="flex items-center justify-between px-6 py-4"
            style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-base font-bold text-white">Payment Policy</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">Expense</p>
            </div>
            <button @click="closeNbPolicyModal" class="p-1.5 rounded-lg transition-colors"
              style="color:var(--mute);" onmouseenter="this.style.color='var(--ink)'" onmouseleave="this.style.color='var(--mute)'">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="p-4 space-y-4" style="overflow-y:auto; flex:1;">

            <!-- Presets -->
            <div>
              <p class="text-xs font-bold uppercase tracking-widest mb-2" style="color:var(--blue-ink);">Select Preset</p>
              <div class="flex flex-wrap gap-2">
                <button v-for="p in ['cash','quarterly','semi_annual','annual','custom']" :key="p"
                  type="button"
                  @click="nbPolicyDraft.preset = p"
                  class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-all"
                  :style="nbPolicyDraft.preset === p
                    ? 'background:#7c3aed; color:#fff; border:1px solid #7c3aed;'
                    : 'background:var(--card); color:var(--mute); border:1px solid var(--line);'">
                  {{ p === 'cash' ? 'Cash' : p === 'quarterly' ? 'Quarterly' : p === 'semi_annual' ? 'Semi-Annual' : p === 'annual' ? 'Annual' : 'Custom' }}
                </button>
              </div>
            </div>

            <!-- Custom tranches -->
            <div v-if="nbPolicyDraft.preset === 'custom'">
              <p class="text-xs font-bold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Custom Payment Tranches</p>
              <p class="text-xs mb-2" style="color:var(--mute);">3 tranches must sum to 100%. Days = days after invoice date.</p>
              <div class="space-y-2">
                <div v-for="(t, ti) in nbPolicyDraft.tranches" :key="ti"
                  class="rounded-lg p-3" style="background:var(--surface-2); border:1px solid var(--line);">
                  <p class="text-xs font-semibold mb-2" style="color:var(--mute);">Tranche {{ ti + 1 }}</p>
                  <div class="grid grid-cols-2 gap-2">
                    <div>
                      <label class="block text-xs mb-1" style="color:var(--mute);">Percentage %</label>
                      <div class="flex items-center gap-1">
                        <input type="number" min="0" max="100" step="1"
                          v-model.number="t.pct"
                          class="cell-input w-full text-center"/>
                        <span class="text-xs" style="color:var(--mute);">%</span>
                      </div>
                    </div>
                    <div>
                      <label class="block text-xs mb-1" style="color:var(--mute);">Due in (days)</label>
                      <input type="number" min="0" step="1"
                        v-model.number="t.days"
                        class="cell-input w-full text-center"/>
                    </div>
                  </div>
                </div>
              </div>
              <!-- Validation -->
              <div class="mt-2 flex items-center gap-2 text-xs font-medium"
                :style="nbTranchesValid ? 'color:var(--green-ink);' : 'color:var(--amber-ink);'">
                <span class="inline-block w-2 h-2 rounded-full flex-shrink-0"
                  :style="nbTranchesValid ? 'background:#22c55e;' : 'background:#f97316;'"></span>
                Tranches sum to {{ nbTrancheSum }}%
                <span v-if="nbTranchesValid"> ✓</span>
                <span v-else> (must equal 100%)</span>
              </div>
            </div>

          </div>

          <!-- Footer -->
          <div class="flex items-center justify-end gap-3 px-4 py-3" style="border-top:1px solid var(--line);">
            <button @click="closeNbPolicyModal"
              class="px-4 py-2 text-sm transition-colors" style="color:var(--mute);"
              onmouseenter="this.style.color='var(--ink)'" onmouseleave="this.style.color='var(--mute)'">
              Cancel
            </button>
            <button @click="applyNbPolicy"
              :disabled="nbPolicyDraft.preset === 'custom' && !nbTranchesValid"
              class="px-5 py-2 text-sm font-bold rounded-lg disabled:opacity-40 transition-colors"
              style="background:#7c3aed; color:#fff; border:none;"
              onmouseenter="this.style.background='#6d28d9'" onmouseleave="this.style.background='#7c3aed'">
              Apply Policy
            </button>
          </div>
        </div>
      </div>
    </Teleport>


        <!-- ══════════════════════════════════════════════════════════════════
             RESULTS TABLE — NEW BRANCHES REVENUE PROJECTION
        ═══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-emerald-400">New Branches Revenue Projection By Category</p>
              <p class="text-xs text-white mt-0.5">Aggregated monthly output from calculation engine — new branches only.</p>
            </div>
            <button @click="sections.results = !sections.results"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.results ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.results" class="overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1200px; border-collapse:collapse;">
              <thead>
                <tr style="background:var(--surface-2);">
                  <th class="text-left px-4 py-2.5 text-white font-semibold sticky left-0" style="background:var(--surface-2); min-width:160px;">Item</th>
                  <template v-for="(r, mi) in results" :key="mi">
                    <th class="text-right px-3 py-1 text-cyan-300 font-semibold whitespace-nowrap" style="min-width:90px;">
                      {{ monthLabel(mi) }}<br>
                      <span class="text-white font-normal text-xs">{{ yearLabel(mi) }}</span>
                    </th>
                  </template>
                  <th class="text-right px-4 py-2.5 font-semibold whitespace-nowrap" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); background:var(--surface-2); min-width:100px;">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in resultRows" :key="row.key"
                  :style="row.bold
                    ? 'background:var(--surface-2); border-top:1px solid var(--line); border-bottom:1px solid var(--line);'
                    : 'border-bottom:1px solid var(--line);'"
                  class="hover:bg-slate-800/30">
                  <td class="px-4 py-2 sticky left-0 font-medium"
                    :style="(row.bold ? 'font-weight:700; ' : '') + (row.color ? 'color:' + row.color + ';' : 'color:var(--ink);') + 'background:' + (row.bold ? 'var(--surface-2)' : 'var(--card)') + ';'">
                    {{ row.label }}
                  </td>
                  <td v-for="(r, mi) in results" :key="mi" class="px-3 py-2 text-right font-normal tabular-nums"
                    :style="(row.bold ? 'font-weight:700;' : '') + (row.color ? 'color:' + row.color : 'color:var(--mute)')">
                    {{ r[row.key] ? fmtNum(r[row.key]) : '—' }}
                  </td>
                  <td class="px-4 py-2 text-right font-normal tabular-nums"
                    :style="'color:' + (row.color || '#22d3ee') + '; background:var(--surface-2);'">
                    {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[row.key]) || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>


      <!-- ══ LOAN REPORT SLIDE PANEL ═══════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 z-50 flex justify-end"
          style="background:rgba(0,0,0,0.65);">
          <div class="absolute inset-0" @click="reportOpen = false"></div>
          <div class="relative h-full flex flex-col"
            style="width:min(98vw,1280px); background:var(--bg); border-left:2px solid var(--line); z-index:1;">

            <!-- Panel header -->
            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs text-emerald-400 font-semibold uppercase tracking-widest">Microfinance Loan Report — New Branches</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursement Cohorts — Client &amp; Funding Schedule</p>
                <p class="text-xs text-white mt-0.5">{{ reportLoans.length }} cohort(s) · Click a row to expand its full schedule</p>
                <p class="text-xs mt-1 px-2 py-1 rounded" style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);">
                  Indicative only. The ODA cost in the financial statements comes from the ODA Statement (Net CBE + ODA margin).
                </p>
              </div>
              <div class="flex items-center gap-3">
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches/report/export`"
                  target="_blank"
                  class="flex items-center gap-2 text-xs font-semibold px-4 py-2 rounded-lg"
                  style="background:var(--green-soft); border:1px solid #16a34a; color:var(--green-ink);">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                  </svg>
                  Export to Excel
                </a>
                <button @click="reportOpen = false"
                  class="flex items-center justify-center w-9 h-9 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Legend -->
            <div class="flex items-center gap-6 px-6 py-2 flex-shrink-0"
              style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <div class="flex items-center gap-2"><div class="w-3 h-3 rounded" style="background:var(--blue-soft);"></div><span class="text-xs text-white">Client Loan (Company → Borrower)</span></div>
              <div class="flex items-center gap-2"><div class="w-3 h-3 rounded" style="background:var(--green-soft);"></div><span class="text-xs text-white">ODA / Bank MTL (Funder → Company)</span></div>
              <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full bg-amber-400"></div><span class="text-xs text-white">Grace period</span></div>
              <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full bg-emerald-400"></div><span class="text-xs text-white">Disbursement row</span></div>
              <div class="flex items-center gap-2"><div class="w-2 h-2 rounded-full" style="background:#c4b5fd;"></div><span class="text-xs text-white">Early payment bundle</span></div>
            </div>

            <!-- Summary table -->
            <div class="flex-1 overflow-y-auto overflow-x-auto">
              <table class="w-full text-xs" style="min-width:960px; border-collapse:collapse;">
                <thead class="sticky top-0 z-10">
                  <tr style="background:var(--surface-2);">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Product</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Disb. Month</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Tenor</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Grace</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap"># Loans</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap" style="color:var(--mute); background:var(--surface-2);">Total Disbursed</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">Flat Rate %</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">Dec. Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--amber-ink); background:var(--card);">Client Interest</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Funded By</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Debt %</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Funding Principal</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Funding Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap" style="color:var(--green-ink); background:var(--green-soft);">Funding Interest</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">
                    <tr @click="toggleReportRow(li)" class="cursor-pointer"
                      :style="expandedReportRows.has(li)
                        ? 'background:var(--blue-soft); border-left:3px solid #3b82f6;'
                        : (li % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')"
                      style="border-bottom:1px solid var(--line);">
                      <td class="px-3 py-2 text-center text-white">
                        <svg class="w-3.5 h-3.5 inline transition-transform duration-200"
                          :style="expandedReportRows.has(li) ? 'transform:rotate(90deg)' : ''"
                          fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                      </td>
                      <td class="px-3 py-2 font-medium text-white whitespace-nowrap">{{ loan.product_name }}</td>
                      <td class="px-2 py-2 text-center text-slate-300 whitespace-nowrap">{{ loan.disb_month_label }}</td>
                      <td class="px-2 py-2 text-center text-white">
                        {{ loan.tenor_months }}m
                        <span v-if="loan.early_count > 0"
                          class="ml-1 text-xs px-1 py-0.5 rounded font-bold"
                          style="background:#3b1f6e; color:var(--k4); font-size:0.65rem; letter-spacing:0.02em;">
                          E{{ loan.early_count }}
                        </span>
                      </td>
                      <td class="px-2 py-2 text-center text-white">{{ loan.grace_months > 0 ? loan.grace_months + 'm' : '—' }}</td>
                      <td class="px-2 py-2 text-center font-normal text-cyan-300">{{ loan.num_loans }}</td>
                      <td class="px-3 py-2 text-right font-normal text-slate-300 whitespace-nowrap" style="background:color-mix(in srgb, var(--surface-2) 50%, transparent);">{{ fmtNum(loan.client_principal) }}</td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 50%, transparent); color:var(--amber-ink);">{{ loan.flat_rate_pct?.toFixed(2) }}%</td>
                      <td class="px-2 py-2 text-center font-normal whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 50%, transparent); color:var(--amber-ink);">{{ loan.client_rate_pct?.toFixed(2) }}%</td>
                      <td class="px-2 py-2 text-right font-normal whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 50%, transparent); color:var(--amber-ink);">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                      <td class="px-2 py-2 text-center whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">
                        <span class="text-xs px-1.5 py-0.5 rounded font-semibold"
                          :style="loan.funded_by === 'by_odas' ? 'background:var(--amber-soft); color:var(--amber-ink);' : 'background:var(--green-soft); color:var(--green-ink);'">
                          {{ loan.funded_by === 'by_odas' ? 'ODA' : 'Bank MTL' }}
                        </span>
                      </td>
                      <td class="px-2 py-2 text-center font-normal text-emerald-300 whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ loan.debt_pct?.toFixed(0) }}%</td>
                      <td class="px-3 py-2 text-right font-normal text-emerald-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ fmtNum(loan.funding_principal) }}</td>
                      <td class="px-2 py-2 text-center font-normal text-emerald-300 whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ loan.funding_rate_pct?.toFixed(2) }}%</td>
                      <td class="px-2 py-2 text-right font-normal text-emerald-200 whitespace-nowrap" style="background:color-mix(in srgb, var(--card) 40%, transparent);">{{ fmtNum(loan.funding_summary?.total_interest) }}</td>
                    </tr>

                    <!-- Expanded schedules -->
                    <tr v-if="expandedReportRows.has(li)"
                      style="background:var(--card); border-bottom:2px solid var(--line);">
                      <td colspan="15" class="p-0">
                        <div class="overflow-x-auto">
                          <table class="w-full text-xs" style="min-width:1100px; border-collapse:collapse;">
                            <thead>
                              <tr>
                                <td colspan="7" class="px-3 py-1.5 font-semibold text-blue-300 text-xs uppercase tracking-wider"
                                  style="background:var(--blue-soft); border-bottom:1px solid var(--line);">
                                  🏢 CLIENT LOAN — {{ fmtNum(loan.client_principal) }} EGP @ {{ loan.flat_rate_pct?.toFixed(2) }}% flat ({{ loan.client_rate_pct?.toFixed(2) }}% decreasing)
                                  <span v-if="loan.early_count > 0"
                                    style="margin-left:10px; color:var(--k4); font-size:0.65rem; font-weight:700; background:#3b1f6e; padding:2px 6px; border-radius:4px; text-transform:none; letter-spacing:0;">
                                    ⚡ Early payment: first {{ loan.early_count }} installment{{ loan.early_count > 1 ? 's' : '' }} bundled at disbursement
                                  </span>
                                </td>
                                <td class="px-2 py-1.5" style="background:var(--card); width:24px;"></td>
                                <td colspan="6" class="px-3 py-1.5 font-semibold text-emerald-300 text-xs uppercase tracking-wider"
                                  style="background:var(--green-soft); border-bottom:1px solid var(--line);">
                                  {{ loan.funded_by === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN' }} — {{ fmtNum(loan.funding_principal) }} EGP @ {{ loan.funding_rate_pct?.toFixed(2) }}% · {{ loan.debt_pct?.toFixed(0) }}% of disbursement
                                </td>
                              </tr>
                              <tr style="background:var(--surface-2);">
                                <th class="px-2 py-1.5 text-left text-white font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-white font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-blue-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-cyan-300 font-medium">Principal</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Installment</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Closing Bal</th>
                                <th style="background:var(--card); width:24px;"></th>
                                <th class="px-2 py-1.5 text-left text-white font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-white font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-emerald-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-cyan-300 font-medium">Principal</th>
                                <th class="px-2 py-1.5 text-right text-white font-medium">Installment</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.funding_schedule?.length ?? 0))" :key="si"
                                :style="rptRowStyle(loan, si)">
                                <template v-if="loan.client_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="rptCellStyle(loan.client_schedule[si], 'client')">
                                    <template v-if="loan.client_schedule[si].is_early_bundle">
                                      <span style="color:var(--k4); font-weight:700; font-size:0.7rem;">
                                        {{ loan.client_schedule[si].period_label }}
                                      </span>
                                    </template>
                                    <template v-else>
                                      {{ loan.client_schedule[si].period ?? 'D' }}
                                    </template>
                                  </td>
                                  <td class="px-2 py-1 text-center font-normal text-white" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ fmtNum(loan.client_schedule[si].opening_balance) }}</td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:var(--blue-ink); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ fmtNum(loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}</td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ fmtNum(loan.client_schedule[si].principal) }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);">{{ fmtNum(loan.client_schedule[si].installment) }}</td>
                                  <td class="px-2 py-1 text-right font-normal" style="background:color-mix(in srgb, var(--blue-soft) 40%, transparent);"
                                    :style="(loan.client_schedule[si].closing_balance ?? 0) < 1 ? 'color:var(--green-ink);' : 'color:var(--mute);'">{{ fmtNum(loan.client_schedule[si].closing_balance) }}</td>
                                </template>
                                <template v-else><td colspan="7" style="background:color-mix(in srgb, var(--blue-soft) 20%, transparent);"></td></template>
                                <td style="background:var(--card);"></td>
                                <template v-if="loan.funding_schedule?.[si]">
                                  <td class="px-2 py-1 font-normal" :style="rptCellStyle(loan.funding_schedule[si], 'funding')">{{ loan.funding_schedule[si].period ?? 'D' }}</td>
                                  <td class="px-2 py-1 text-center font-normal text-white" style="background:color-mix(in srgb, var(--green-soft) 40%, transparent);">{{ (loan.funding_schedule[si].date ?? loan.funding_schedule[si].period_end ?? '').slice(0,7) }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--green-soft) 40%, transparent);">{{ fmtNum(loan.funding_schedule[si].opening_balance) }}</td>
                                  <td class="px-2 py-1 text-right font-normal font-semibold" style="color:var(--green-ink); background:color-mix(in srgb, var(--green-soft) 40%, transparent);">{{ fmtNum(loan.funding_schedule[si].interest ?? loan.funding_schedule[si].interest_payment) }}</td>
                                  <td class="px-2 py-1 text-right font-normal" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); background:color-mix(in srgb, var(--green-soft) 40%, transparent);">{{ fmtNum(loan.funding_schedule[si].principal) }}</td>
                                  <td class="px-2 py-1 text-right font-normal text-slate-300" style="background:color-mix(in srgb, var(--green-soft) 40%, transparent);">{{ fmtNum(loan.funding_schedule[si].installment) }}</td>
                                </template>
                                <template v-else><td colspan="6" style="background:color-mix(in srgb, var(--green-soft) 20%, transparent);"></td></template>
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
          </div>
        </div>
      </transition>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { operationStartIndex, beforeOperationTitle } from '@/Utils/studyCalendar.js'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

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

const flash = ref(null)
function showFlash(msg, type = 'success') {
  flash.value = { message: msg, type }
  setTimeout(() => { flash.value = null }, 5000)
}

const sections = reactive({ productMix: true, manpower: true, loanOfficers: true, expenses: true, results: true })

// ── Results ───────────────────────────────────────────────────────────────────
const results = computed(() => props.savedResults ?? [])

const resultRows = [
  { key: 'new_disbursements',     label: 'New Disbursements',     color: '#60a5fa', bold: false },
  { key: 'outstanding_portfolio', label: 'Outstanding Portfolio', color: '#818cf8', bold: true  },
  { key: 'interest_income',       label: 'Interest Income',       color: '#e2e8f0', bold: false },
  { key: 'setup_fee_income',      label: 'Setup Fee Income',      color: '#e2e8f0', bold: false },
  { key: 'admin_fee_income',      label: 'Admin Fee Income',      color: '#e2e8f0', bold: false },
  { key: 'ecl_provision',         label: 'ECL Provision',         color: '#f87171', bold: false },
  { key: 'bank_funding_cost',     label: 'Bank Funding Cost',     color: '#fb923c', bold: false },
  { key: 'oda_funding_cost',      label: 'ODA Funding Cost',      color: '#fb923c', bold: false },
  { key: 'principal_collected',   label: 'Principal Collected',   color: '#94a3b8', bold: false },
  { key: 'active_contracts',      label: 'Active Contracts',      color: '#94a3b8', bold: false },
  { key: 'new_contracts',         label: 'New Contracts',         color: '#94a3b8', bold: false },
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
        { title: 'Branch Manager',      net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: 'Team Leader',         net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: 'Senior Loan Officer', net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: 'Loan Officer',        net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: 'Accountant',          net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: 'Admin Assistance',    net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
        { title: 'Security Officer',    net_salary: 0, initial_count: 0, hiring: Array(24).fill(0) },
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
        { title: 'Senior Loan Officer', net_salary: 0, initial_count: 0, hiring: Array(24).fill(0), cases: Array(24).fill(0) },
        { title: 'Loan Officer',        net_salary: 0, initial_count: 0, hiring: Array(24).fill(0), cases: Array(24).fill(0) },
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
      onSuccess: () => showFlash('New branches data saved.'),
      onError: () => showFlash('Save failed — please try again.', 'error'),
      onFinish: () => { saving.value = false },
    }
  )
}

const calculating = ref(false)

function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/new-branches/calculate`,
    buildPayload(),
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => showFlash('New branches calculation complete.'),
      onError: () => showFlash('Calculation failed — please try again.', 'error'),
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
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash('No disbursement cohorts found. Save the product mix first.', 'error')
      return
    }
    reportData.value = json
    expandedReportRows.value = new Set()
    reportOpen.value = true
  } catch (e) {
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
  if (c?.is_early_bundle || f?.is_early_bundle)
    return 'background:#1e0a3a; border-bottom:2px solid #6d28d9;'
  if (rowType === 'disbursement') return 'background:#0a1f0a; border-bottom:1px solid #1e3a5a;'
  if (rowType === 'grace')        return 'background:#1a180a; border-bottom:1px solid #1e3a5a;'
  return si % 2 === 0
    ? 'background:#0b1323; border-bottom:1px solid #0f2040;'
    : 'background:#08101c; border-bottom:1px solid #0f2040;'
}

function rptCellStyle(row, side) {
  const rt = row?.row_type ?? ''
  if (row?.is_early_bundle) return side === 'client'
    ? 'color:#c4b5fd; font-weight:700; background:rgba(59,31,110,0.5);'
    : 'color:#c4b5fd; font-weight:700; background:rgba(59,31,110,0.5);'
  if (rt === 'disbursement') return side === 'client'
    ? 'color:#4ade80; font-weight:600; background:rgba(13,30,56,0.4);'
    : 'color:#4ade80; font-weight:600; background:rgba(13,30,22,0.4);'
  if (rt === 'grace') return side === 'client'
    ? 'color:#fbbf24; background:rgba(13,30,56,0.4);'
    : 'color:#fbbf24; background:rgba(13,30,22,0.4);'
  return side === 'client'
    ? 'color:#94a3b8; background:rgba(13,30,56,0.4);'
    : 'color:#94a3b8; background:rgba(13,30,22,0.4);'
}
</script>

<style scoped>
.cell-input {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.75rem;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus { border-color: #3b82f6; background: var(--blue-soft); }
.cell-select {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.75rem;
  outline: none;
}
.cell-select:focus { border-color: #3b82f6; }

.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }
</style>