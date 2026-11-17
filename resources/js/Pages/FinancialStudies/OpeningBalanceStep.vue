<template>
  <Head :title="`Opening Balance — ${study.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:#0c203d; color:#e2e8f0; position:relative; z-index:1;">

      <!-- ── STUDY NAV ── -->
      <StudyNav
        :company-id="company.id"
        :study-id="study.id"
        current-page="opening_balance"
        :streams="revenueStreams"
        :statuses="sectionStatuses"
      />

      <!-- ── HEADER ── -->
      <div style="background:#0c203d; border-bottom:1px solid #1490A8;">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="`/companies/${company.id}/financial-studies`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Studies
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-semibold uppercase tracking-widest" style="color:#60a5fa;">Opening Balance Sheet</span>
                <span :class="[
                  'text-xs px-2 py-0.5 rounded-full font-medium',
                  isBalanced ? 'bg-green-900/60 text-green-300' : 'bg-amber-900/60 text-amber-300'
                ]">{{ isBalanced ? '✓ Balanced' : '⚠ Not Balanced' }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Opening Balance Sheet</h1>
              <p class="text-sm mt-0.5" style="color:#94a3b8;">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Balance indicator pill -->
              <div class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
                style="background:#0f172a; border:1px solid #1e3a5f;">
                <span style="color:#94a3b8;">Total Assets: <span class="font-semibold text-white">{{ fmt(totalAssets) }}</span></span>
                <span style="color:#94a3b8;">L + E: <span class="font-semibold" :style="isBalanced ? 'color:#34d399' : 'color:#f87171'">{{ fmt(totalLiabilitiesPlusEquity) }}</span></span>
              </div>

              <!-- Save -->
              <button @click="save" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#0C1829; border:1px solid #475569; color:#94a3b8;">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Save & Next → Financial Results -->
              <button @click="saveAndNext" :disabled="saving || savingAndNext"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#1e3a5f; border:1px solid #6366f1; color:#a5b4fc;">
                <svg v-if="savingAndNext" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save &amp; Next
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                  </svg>
                </template>
                <span class="text-xs font-normal opacity-60 ml-0.5">Financial Results</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ── BODY ── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Flash -->
        <div v-if="flash" class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:#34d399;'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:#f87171;'">
          {{ flash.message }}
        </div>

        <!-- ── AS OF DATE + NOTES ── -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-3" style="border-bottom:1px solid #334155; background:#0f172a;">
            <span class="text-xs font-bold uppercase tracking-widest" style="color:#60a5fa;">Opening Balance Details</span>
          </div>
          <div class="px-6 py-4 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs mb-1.5" style="color:#94a3b8;">As of Date</label>
              <input v-model="form.as_of_date" type="date"
                class="w-full rounded-lg px-3 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                style="background:#0f172a; border:1px solid #334155;"/>
            </div>
            <div>
              <label class="block text-xs mb-1.5" style="color:#94a3b8;">Notes (optional)</label>
              <input v-model="form.notes" type="text" placeholder="e.g. Audited figures, management accounts…"
                class="w-full rounded-lg px-3 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                style="background:#0f172a; border:1px solid #334155;"/>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             ASSETS
        ═════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-visible" style="background:#0C1829; border:1px solid #1490A8;">
          <!-- Card header -->
          <div class="flex items-center justify-between px-6 py-3" style="background:#0c1525; border-bottom:1px solid #334155;">
            <span class="text-sm font-bold text-white">📦 ASSETS</span>
            <span class="text-sm font-bold" style="color:#34d399;">{{ fmt(totalAssets) }}</span>
          </div>

          <!-- ── 1. FIXED ASSETS ── -->
          <section-block label="Fixed Assets" color="#60a5fa" :total="totalNetFA">
            <div class="px-6 py-4">
              <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#60a5fa;">Fixed Assets</span>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:#94a3b8;">Net FA: {{ fmt(totalNetFA) }}</span>
                  <button @click="addFixedAsset"
                    class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                    style="background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;">+ Add Asset</button>
                </div>
              </div>

              <div v-if="!fixedAssets.length" class="text-center py-4 text-sm" style="color:#475569;">
                No fixed assets yet — click + Add Asset
              </div>

              <div v-for="(fa, idx) in fixedAssets" :key="idx"
                class="rounded-xl p-4 mb-3" style="background:#0f172a; border:1px solid #1e3a5f;">
                <!-- Name row -->
                <div class="flex items-center gap-3 mb-3">
                  <!-- Selector from company fixed assets -->
                  <select v-model="fa.label"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:#0c1525; border:1px solid #334155;">
                    <option value="">— Select Fixed Asset —</option>
                    <option v-for="opt in fixedAssetOptions" :key="opt" :value="opt">{{ opt }}</option>
                    <option value="__custom__">Other (enter manually)</option>
                  </select>
                  <input v-if="fa.label === '__custom__'" v-model="fa.custom_label" type="text"
                    placeholder="Enter asset name…"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:#0c1525; border:1px solid #334155;"/>
                  <button @click="fixedAssets.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg transition-colors flex-shrink-0"
                    style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <!-- Fields grid -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                  <div>
                    <label class="block text-xs mb-1" style="color:#64748b;">Gross Fixed Assets</label>
                    <input v-model.number="fa.gross_amount" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:#0c1525; border:1px solid #334155;"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:#64748b;">Accumulated Dep.</label>
                    <input v-model.number="fa.accum_dep" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:#0c1525; border:1px solid #334155;"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:#64748b;">Monthly Dep. Amount</label>
                    <input v-model.number="fa.monthly_dep" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:#0c1525; border:1px solid #334155;"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:#64748b;">Remaining Dep. Months</label>
                    <input v-model.number="fa.dep_months_remaining" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:#0c1525; border:1px solid #334155;"/>
                  </div>
                </div>
                <div class="mt-2 flex items-center justify-between">
                  <span class="text-xs" style="color:#64748b;">
                    Net Fixed Assets:
                    <span class="text-white font-semibold ml-1">{{ fmt((fa.gross_amount || 0) - (fa.accum_dep || 0)) }}</span>
                  </span>
                </div>
              </div>

              <div v-if="fixedAssets.length" class="flex justify-end mt-1">
                <span class="text-xs" style="color:#64748b;">Total Net Fixed Assets:
                  <span class="font-bold text-white ml-1">{{ fmt(totalNetFA) }}</span>
                </span>
              </div>
            </div>
          </section-block>

          <!-- ── 2. LONG-TERM INVESTMENTS ── -->
          <div style="border-top:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#a78bfa;">Long-Term Investments</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#1e1b4b; color:#a5b4fc;">Affects B/S & P&L</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(ltInvestments)) }}</span>
                <button @click="addLtInvestment"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#2e1065; border:1px solid #7c3aed; color:#c4b5fd;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!ltInvestments.length" class="text-center py-3 text-sm" style="color:#475569;">No long-term investments yet</div>
              <div v-for="(row, idx) in ltInvestments" :key="idx"
                class="rounded-xl p-4 mb-3 mt-3" style="background:#0c1525; border:1px solid #2e1065;">
                <div class="flex items-center gap-3 mb-3">
                  <input v-model="row.label" type="text" placeholder="Investment name (e.g. Equity in XYZ Co.)"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-purple-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                  <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                    class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-purple-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                  <button @click="ltInvestments.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                    style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <!-- Two schedule buttons -->
                <div class="flex items-center gap-2">
                  <button @click="openModal('settlement', 'lt_investments', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-white']"
                    :style="row.settlement_schedule?.length
                      ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                      : 'background:transparent; border-color:#334155;'">
                    📅 Settlement Schedule
                    <span v-if="row.settlement_schedule?.length" class="ml-1 text-xs opacity-70">
                      ({{ fmt(scheduleTotal(row.settlement_schedule)) }})
                    </span>
                  </button>
                  <button @click="openModal('dividends', 'lt_investments', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.dividends_schedule?.length ? 'text-amber-300' : 'text-white']"
                    :style="row.dividends_schedule?.length
                      ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                      : 'background:transparent; border-color:#334155;'">
                    💰 Dividends Schedule
                    <span v-if="row.dividends_schedule?.length" class="ml-1 text-xs opacity-70">
                      ({{ fmt(scheduleTotal(row.dividends_schedule)) }})
                    </span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- ── 3. OTHER LONG-TERM ASSETS ── -->
          <div style="border-top:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#94a3b8;">Other Long-Term Assets</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#0f2a1e; color:#6ee7b7;">Affects B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(otherLtAssets)) }}</span>
                <button @click="addOtherLtAsset"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#0f2a1e; border:1px solid #065f46; color:#34d399;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherLtAssets.length" class="text-center py-3 text-sm" style="color:#475569;">No other long-term assets</div>
              <div v-for="(row, idx) in otherLtAssets" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Long-term Deposits, Goodwill"
                  class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <button @click="openModal('settlement', 'other_lt_assets', idx)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="row.settlement_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 text-xs opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherLtAssets.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                  style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- ── 4. RIGHT OF USE ASSETS ── -->
          <div style="border-top:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#f59e0b;">Right of Use Assets (IFRS 16)</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#451a03; color:#fcd34d;">Affects B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(rouAssets)) }}</span>
                <button @click="addRouAsset"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#451a03; border:1px solid #92400e; color:#fcd34d;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!rouAssets.length" class="text-center py-3 text-sm" style="color:#475569;">No right-of-use assets</div>
              <div v-for="(row, idx) in rouAssets" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Office Lease — Cairo HQ"
                  class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <button @click="openModal('settlement', 'rou_assets', idx)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-amber-300' : 'text-white']"
                  :style="row.settlement_schedule?.length
                    ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 text-xs opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="rouAssets.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                  style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- ── 5. PORTFOLIO OUTSTANDING ── -->
          <div style="border-top:1px solid #334155;">
            <div class="px-6 py-3" style="background:#0f172a;">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:#38bdf8;">Portfolio Outstanding</span>
              <p class="text-xs mt-0.5" style="color:#64748b;">CBE corridor changes generate a gain/loss settled in the month of change</p>
            </div>

            <!-- Performing -->
            <div class="px-6 py-4" style="border-top:1px solid #1e3a5f;">
              <p class="text-xs font-semibold uppercase tracking-wide mb-3" style="color:#34d399;">Performing Portfolio</p>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                <div>
                  <label class="block text-xs mb-1" style="color:#64748b;">Outstanding Amount</label>
                  <input v-model.number="portfolio.performing.amount" type="number" min="0" placeholder="0"
                    class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-green-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                </div>
                <div>
                  <label class="block text-xs mb-1" style="color:#64748b;">
                    ECL Amount
                    <span class="ml-1 font-normal" style="color:#4ade80;" title="Enter as a positive number — automatically deducted from Total Assets">↓ auto-deducted</span>
                  </label>
                  <input v-model.number="portfolio.performing.ecl_amount" type="number" min="0" placeholder="0"
                    class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-green-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                </div>
                <div>
                  <label class="block text-xs mb-1" style="color:#64748b;">ECL Rate (%)</label>
                  <input v-model.number="portfolio.performing.ecl_rate" type="number" min="0" step="0.01" placeholder="0.00"
                    class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-green-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                </div>
              </div>
              <div class="flex items-center gap-2">
                <button @click="openModal('settlement', 'portfolio_performing', 'principal')"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.performing.principal_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="portfolio.performing.principal_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Principal Collections
                  <span v-if="portfolio.performing.principal_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.performing.principal_schedule)) }})</span>
                </button>
                <button @click="openModal('settlement', 'portfolio_performing', 'interest')"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.performing.interest_schedule?.length ? 'text-amber-300' : 'text-white']"
                  :style="portfolio.performing.interest_schedule?.length
                    ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                    : 'background:transparent; border-color:#334155;'">
                  💰 Interest Collections
                  <span v-if="portfolio.performing.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.performing.interest_schedule)) }})</span>
                </button>
              </div>
            </div>

            <!-- Non-Performing -->
            <div class="px-6 py-4" style="border-top:1px solid #334155;">
              <p class="text-xs font-semibold uppercase tracking-wide mb-3" style="color:#f87171;">Non-Performing Portfolio</p>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                <div>
                  <label class="block text-xs mb-1" style="color:#64748b;">Outstanding Amount</label>
                  <input v-model.number="portfolio.non_performing.amount" type="number" min="0" placeholder="0"
                    class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-red-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                </div>
                <div>
                  <label class="block text-xs mb-1" style="color:#64748b;">
                    ECL Amount
                    <span class="ml-1 font-normal" style="color:#f87171;" title="Enter as a positive number — automatically deducted from Total Assets">↓ auto-deducted</span>
                  </label>
                  <input v-model.number="portfolio.non_performing.ecl_amount" type="number" min="0" placeholder="0"
                    class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-red-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                </div>
                <div>
                  <label class="block text-xs mb-1" style="color:#64748b;">ECL Rate (%)</label>
                  <input v-model.number="portfolio.non_performing.ecl_rate" type="number" min="0" step="0.01" placeholder="0.00"
                    class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-red-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                </div>
              </div>
              <div class="flex items-center gap-2">
                <button @click="openModal('settlement', 'portfolio_non_performing', 'principal')"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.non_performing.principal_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="portfolio.non_performing.principal_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Principal Collections
                  <span v-if="portfolio.non_performing.principal_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.non_performing.principal_schedule)) }})</span>
                </button>
                <button @click="openModal('settlement', 'portfolio_non_performing', 'interest')"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.non_performing.interest_schedule?.length ? 'text-amber-300' : 'text-white']"
                  :style="portfolio.non_performing.interest_schedule?.length
                    ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                    : 'background:transparent; border-color:#334155;'">
                  💰 Interest Collections
                  <span v-if="portfolio.non_performing.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.non_performing.interest_schedule)) }})</span>
                </button>
              </div>
            </div>
          </div>

          <!-- ── 6. OTHER DEBTORS ── -->
          <div style="border-top:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#94a3b8;">Other Debtors</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#0f2a1e; color:#6ee7b7;">Affects B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(otherDebtors)) }}</span>
                <button @click="addOtherDebtor"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#0f2a1e; border:1px solid #065f46; color:#34d399;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherDebtors.length" class="text-center py-3 text-sm" style="color:#475569;">No other debtors</div>
              <div v-for="(row, idx) in otherDebtors" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Staff Loans, Prepayments"
                  class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <button @click="openModal('settlement', 'other_debtors', idx)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="row.settlement_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 text-xs opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherDebtors.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                  style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- ── 7. CASH & BANKS ── -->
          <div style="border-top:1px solid #334155;">
            <div class="px-6 py-3" style="background:#0f172a;">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:#38bdf8;">Cash &amp; Banks</span>
              <span class="text-xs ml-2" style="color:#64748b;">— seeds opening cash balance in Cash Flow Statement</span>
            </div>
            <div class="px-6 py-4">
              <div class="flex items-center gap-3">
                <span class="flex-1 text-sm" style="color:#cbd5e1;">Cash &amp; Bank Balances</span>
                <input v-model.number="form.cash_bank" type="number" min="0" placeholder="0"
                  class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-sky-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
              </div>
            </div>
          </div>

          <!-- Assets total footer -->
          <div class="flex justify-end px-6 py-3" style="border-top:1px solid #334155; background:#0c1525;">
            <span class="text-xs" style="color:#94a3b8;">
              Total Assets: <span class="text-white font-bold ml-1 text-sm">{{ fmt(totalAssets) }}</span>
            </span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             LIABILITIES
        ═════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-visible" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-3" style="background:#0c1525; border-bottom:1px solid #334155;">
            <span class="text-sm font-bold text-white">⚖️ LIABILITIES</span>
            <span class="text-sm font-bold" style="color:#f87171;">{{ fmt(totalLiabilities) }}</span>
          </div>

          <!-- ── ODAs ── -->
          <div style="border-bottom:1px solid #334155;">
            <div class="px-6 py-3" style="background:#0f172a;">
              <span class="text-xs font-semibold uppercase tracking-wide" style="color:#fb923c;">ODA Facilities</span>
              <span class="text-xs ml-2" style="color:#64748b;">— interest from General Assumptions ODA rate</span>
            </div>
            <div class="px-6 py-4">
              <div class="flex items-center gap-3">
                <span class="flex-1 text-sm" style="color:#cbd5e1;">ODA Outstanding Balance</span>
                <input v-model.number="liabilities.oda_amount" type="number" min="0" placeholder="0"
                  class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-orange-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
              </div>
            </div>
          </div>

          <!-- ── PORTFOLIO LOANS OUTSTANDING ── -->
          <div style="border-bottom:1px solid #334155;">
            <div class="px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#38bdf8;">Portfolio Loans Outstanding</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#0c2a4a; color:#7dd3fc;">Affects B/S & P&L</span>
              </div>
            </div>
            <div class="px-6 py-4">
              <div class="flex items-center gap-3 mb-3">
                <span class="flex-1 text-sm" style="color:#cbd5e1;">Bank Loans to Portfolio (Outstanding)</span>
                <input v-model.number="liabilities.portfolio_loans_amount" type="number" min="0" placeholder="0"
                  class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-sky-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
              </div>
              <div class="flex items-center gap-2">
                <button @click="openModal('settlement', 'portfolio_loans', 'principal')"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', liabilities.portfolio_loans_principal_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="liabilities.portfolio_loans_principal_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Principal Repayment Schedule
                  <span v-if="liabilities.portfolio_loans_principal_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(liabilities.portfolio_loans_principal_schedule)) }})</span>
                </button>
                <button @click="openModal('settlement', 'portfolio_loans', 'interest')"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', liabilities.portfolio_loans_interest_schedule?.length ? 'text-amber-300' : 'text-white']"
                  :style="liabilities.portfolio_loans_interest_schedule?.length
                    ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                    : 'background:transparent; border-color:#334155;'">
                  💰 Interest Payment Schedule
                  <span v-if="liabilities.portfolio_loans_interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(liabilities.portfolio_loans_interest_schedule)) }})</span>
                </button>
              </div>
            </div>
          </div>

          <!-- ── LEASE RENT LIABILITY ── -->
          <div style="border-bottom:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#f59e0b;">Lease Rent Liabilities (IFRS 16)</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#451a03; color:#fcd34d;">Affects B/S & P&L</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(leaseRentLiabilities)) }}</span>
                <button @click="addLeaseRentLiability"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#451a03; border:1px solid #92400e; color:#fcd34d;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!leaseRentLiabilities.length" class="text-center py-3 text-sm" style="color:#475569;">No lease rent liabilities</div>
              <div v-for="(row, idx) in leaseRentLiabilities" :key="idx"
                class="rounded-xl p-4 mb-3 mt-3" style="background:#0c1525; border:1px solid #92400e;">
                <div class="flex items-center gap-3 mb-3">
                  <input v-model="row.label" type="text" placeholder="Lease name (e.g. HQ Office Lease)"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                  <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                    class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                  <button @click="leaseRentLiabilities.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                    style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <div class="flex items-center gap-2">
                  <button @click="openModal('settlement', 'lease_rent_liabilities', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.rent_schedule?.length ? 'text-amber-300' : 'text-white']"
                    :style="row.rent_schedule?.length
                      ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                      : 'background:transparent; border-color:#334155;'">
                    📅 Rent Payment Schedule
                    <span v-if="row.rent_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.rent_schedule)) }})</span>
                  </button>
                  <button @click="openModal('interest', 'lease_rent_liabilities', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.interest_schedule?.length ? 'text-purple-300' : 'text-white']"
                    :style="row.interest_schedule?.length
                      ? 'background:rgba(109,40,217,0.1); border-color:#7c3aed;'
                      : 'background:transparent; border-color:#334155;'">
                    💰 Interest Payment Schedule
                    <span v-if="row.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- ── OTHER CREDITORS ── -->
          <div style="border-bottom:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#94a3b8;">Other Creditors</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#0f2a1e; color:#6ee7b7;">Affects B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(otherCreditors)) }}</span>
                <button @click="addOtherCreditor"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#0f2a1e; border:1px solid #065f46; color:#34d399;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherCreditors.length" class="text-center py-3 text-sm" style="color:#475569;">No other creditors</div>
              <div v-for="(row, idx) in otherCreditors" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Accrued Expenses, Tax Payable"
                  class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <button @click="openModal('settlement', 'other_creditors', idx)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="row.settlement_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 text-xs opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherCreditors.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                  style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- ── LONG-TERM BANK LOANS (for Fixed Assets) ── -->
          <div style="border-bottom:1px solid #334155;">
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#60a5fa;">Long-Term Bank Loans</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#0c2a4a; color:#7dd3fc;">For Fixed Assets · Affects B/S & P&L</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(ltBankLoans)) }}</span>
                <button @click="addLtBankLoan"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#0c2a4a; border:1px solid #1d4ed8; color:#93c5fd;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!ltBankLoans.length" class="text-center py-3 text-sm" style="color:#475569;">No long-term bank loans</div>
              <div v-for="(row, idx) in ltBankLoans" :key="idx"
                class="rounded-xl p-4 mb-3 mt-3" style="background:#0c1525; border:1px solid #1d4ed8;">
                <div class="flex items-center gap-3 mb-3">
                  <input v-model="row.label" type="text" placeholder="Loan name (e.g. Bank Misr Term Loan)"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                  <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                    class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:#0f172a; border:1px solid #334155;"/>
                  <button @click="ltBankLoans.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                    style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
                <div class="flex items-center gap-2">
                  <button @click="openModal('installment', 'lt_bank_loans', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.installment_schedule?.length ? 'text-cyan-300' : 'text-white']"
                    :style="row.installment_schedule?.length
                      ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                      : 'background:transparent; border-color:#334155;'">
                    📅 Installment Payment Schedule
                    <span v-if="row.installment_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.installment_schedule)) }})</span>
                  </button>
                  <button @click="openModal('interest', 'lt_bank_loans', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.interest_schedule?.length ? 'text-purple-300' : 'text-white']"
                    :style="row.interest_schedule?.length
                      ? 'background:rgba(109,40,217,0.1); border-color:#7c3aed;'
                      : 'background:transparent; border-color:#334155;'">
                    💰 Interest Payment Schedule
                    <span v-if="row.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- ── OTHER LONG-TERM LIABILITIES ── -->
          <div>
            <div class="flex items-center justify-between px-6 py-3" style="background:#0f172a;">
              <div class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:#94a3b8;">Other Long-Term Liabilities</span>
                <span class="text-xs rounded-full px-2 py-0.5" style="background:#0f2a1e; color:#6ee7b7;">Affects B/S</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs" style="color:#94a3b8;">{{ fmt(sectionTotal(otherLtLiabilities)) }}</span>
                <button @click="addOtherLtLiability"
                  class="text-xs px-2.5 py-1 rounded-lg"
                  style="background:#0f2a1e; border:1px solid #065f46; color:#34d399;">+ Add</button>
              </div>
            </div>
            <div class="px-6 pb-4">
              <div v-if="!otherLtLiabilities.length" class="text-center py-3 text-sm" style="color:#475569;">No other long-term liabilities</div>
              <div v-for="(row, idx) in otherLtLiabilities" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                <input v-model="row.label" type="text" placeholder="e.g. Deferred Tax Liability"
                  class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                  class="w-40 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <button @click="openModal('settlement', 'other_lt_liabilities', idx)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-white']"
                  :style="row.settlement_schedule?.length
                    ? 'background:rgba(8,145,178,0.1); border-color:#0e7490;'
                    : 'background:transparent; border-color:#334155;'">
                  📅 Settlement
                  <span v-if="row.settlement_schedule?.length" class="ml-1 text-xs opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                </button>
                <button @click="otherLtLiabilities.splice(idx, 1)"
                  class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0"
                  style="background:#0C1829; border:1px solid #1490A8; color:#94a3b8;"
                  @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                  @mouseleave="$event.currentTarget.style.background='#0C1829'; $event.currentTarget.style.color='#94a3b8'">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- Liabilities total footer -->
          <div class="flex justify-end px-6 py-3" style="border-top:1px solid #334155; background:#0c1525;">
            <span class="text-xs" style="color:#94a3b8;">
              Total Liabilities: <span class="font-bold ml-1 text-sm" style="color:#f87171;">{{ fmt(totalLiabilities) }}</span>
            </span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════
             SHAREHOLDERS' EQUITY
        ═════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-visible" style="background:#0C1829; border:1px solid #1490A8;">
          <div class="flex items-center justify-between px-6 py-3" style="background:#0c1525; border-bottom:1px solid #334155;">
            <span class="text-sm font-bold text-white">🏛 SHAREHOLDERS' EQUITY</span>
            <span class="text-sm font-bold" style="color:#818cf8;">{{ fmt(totalEquity) }}</span>
          </div>

          <div class="px-6 py-4 space-y-3">
            <!-- Paid-up Capital -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm" style="color:#cbd5e1;">Paid-up Capital</span>
                <p class="text-xs mt-0.5" style="color:#64748b;">Seeds initial equity in Balance Sheet · used for Legal Reserve cap</p>
              </div>
              <input v-model.number="equity.paid_up_capital" type="number" min="0" placeholder="0"
                class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-indigo-500"
                style="background:#0f172a; border:1px solid #334155;"/>
            </div>

            <!-- Legal Reserve -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm" style="color:#cbd5e1;">Legal Reserve (Carried Forward)</span>
                <p class="text-xs mt-0.5" style="color:#64748b;">Pre-existing balance · study adds 5% of annual profit until 50% of paid-up capital</p>
              </div>
              <input v-model.number="equity.legal_reserve" type="number" min="0" placeholder="0"
                class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-indigo-500"
                style="background:#0f172a; border:1px solid #334155;"/>
            </div>

            <!-- FRA Reserve -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm" style="color:#cbd5e1;">FRA Reserve</span>
                <p class="text-xs mt-0.5" style="color:#64748b;">Financial Regulatory Authority required reserve</p>
              </div>
              <input v-model.number="equity.fra_reserve" type="number" min="0" placeholder="0"
                class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-indigo-500"
                style="background:#0f172a; border:1px solid #334155;"/>
            </div>

            <!-- General Reserve -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm" style="color:#cbd5e1;">General Reserve</span>
                <p class="text-xs mt-0.5" style="color:#64748b;">Board-approved discretionary reserve</p>
              </div>
              <input v-model.number="equity.general_reserve" type="number" min="0" placeholder="0"
                class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-indigo-500"
                style="background:#0f172a; border:1px solid #334155;"/>
            </div>

            <!-- Retained Earnings -->
            <div class="flex items-center gap-3">
              <div class="flex-1">
                <span class="text-sm" style="color:#cbd5e1;">Retained Earnings (Carried Forward)</span>
                <p class="text-xs mt-0.5" style="color:#64748b;">Cumulative profits from prior periods</p>
              </div>
              <div class="flex items-center gap-2">
                <input v-model.number="equity.retained_earnings" type="number" placeholder="0"
                  class="w-44 rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-indigo-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
                <button @click="openModal('dividends', 'retained_earnings', 0)"
                  :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors whitespace-nowrap',
                    equity.retained_earnings_dividend_schedule?.length ? 'text-amber-300' : 'text-white']"
                  :style="equity.retained_earnings_dividend_schedule?.length
                    ? 'background:rgba(217,119,6,0.1); border-color:#d97706;'
                    : 'background:transparent; border-color:#334155;'">
                  💰 Dividend Distribution
                  <span v-if="equity.retained_earnings_dividend_schedule?.length" class="ml-1 opacity-70">
                    ({{ fmt(scheduleTotal(equity.retained_earnings_dividend_schedule)) }})
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- Equity total footer -->
          <div class="flex justify-end px-6 py-3" style="border-top:1px solid #334155; background:#0c1525;">
            <span class="text-xs" style="color:#94a3b8;">
              Total Equity: <span class="font-bold ml-1 text-sm" style="color:#818cf8;">{{ fmt(totalEquity) }}</span>
            </span>
          </div>
        </div>

        <!-- ── BALANCE CHECK ── -->
        <div :class="['rounded-xl px-6 py-4 flex items-center justify-between']"
          :style="isBalanced
            ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3);'
            : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3);'">
          <div class="flex items-center gap-3">
            <span class="text-xl">{{ isBalanced ? '✅' : '⚠️' }}</span>
            <div>
              <p class="text-sm font-semibold" :style="isBalanced ? 'color:#34d399;' : 'color:#f87171;'">
                {{ isBalanced ? 'Balance sheet is balanced' : 'Balance sheet does not balance' }}
              </p>
              <p class="text-xs mt-0.5" :style="isBalanced ? 'color:rgba(52,211,153,0.6);' : 'color:rgba(248,113,113,0.6);'">
                <template v-if="isBalanced">Total Assets = Total Liabilities + Equity</template>
                <template v-else>Difference: {{ fmt(Math.abs(balanceDiff)) }} — please check your figures</template>
              </p>
            </div>
          </div>
          <div class="text-right text-xs space-y-0.5">
            <div style="color:#94a3b8;">Assets: <span class="text-white font-semibold">{{ fmt(totalAssets) }}</span></div>
            <div style="color:#94a3b8;">Liabilities + Equity: <span class="font-semibold" :style="isBalanced ? 'color:#34d399;' : 'color:#f87171;'">{{ fmt(totalLiabilitiesPlusEquity) }}</span></div>
          </div>
        </div>

        <!-- Save error -->
        <div v-if="saveError" class="rounded-lg px-4 py-3 text-sm" style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:#f87171;">
          ⚠ {{ saveError }}
        </div>

      </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════
         SCHEDULE MODAL
    ═════════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="modal.open"
        class="fixed inset-0 flex items-center justify-center"
        style="background:rgba(0,0,0,0.7); z-index:9999;">
        <div class="rounded-2xl shadow-2xl w-full max-w-2xl mx-4 max-h-[80vh] flex flex-col"
          style="background:#0C1829; border:1px solid #1490A8;">

          <!-- Modal header -->
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-base font-bold text-white">{{ modal.title }}</p>
              <p class="text-xs mt-0.5" style="color:#94a3b8;">
                Opening balance: <span class="text-white font-semibold">{{ fmt(modal.rowAmount) }}</span>
                &nbsp;·&nbsp;
                Scheduled: <span :style="scheduledMatchesBalance ? 'color:#34d399;' : 'color:#f59e0b;'" class="font-semibold">{{ fmt(modalScheduledTotal) }}</span>
              </p>
            </div>
            <button @click="modal.open = false" class="w-8 h-8 flex items-center justify-center rounded-lg"
              style="background:#334155; color:#94a3b8;">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <!-- Month grid -->
          <div class="overflow-y-auto flex-1 px-6 py-4">
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
              <div v-for="(slot, i) in modal.slots" :key="i">
                <label class="block text-xs mb-1" style="color:#64748b;">{{ slot.display ?? slot.month }}</label>
                <input v-model.number="slot.amount" type="number" min="0" placeholder="0"
                  class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-cyan-500"
                  style="background:#0f172a; border:1px solid #334155;"/>
              </div>
            </div>
          </div>

          <!-- Modal footer -->
          <div class="flex items-center justify-between px-6 py-4" style="border-top:1px solid #334155;">
            <button @click="clearModal"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:transparent; border:1px solid #334155; color:#94a3b8;">
              Clear All
            </button>
            <div class="flex items-center gap-3">
              <button @click="modal.open = false"
                class="text-sm px-4 py-2 rounded-lg"
                style="background:#334155; color:#94a3b8;">
                Cancel
              </button>
              <button @click="saveModal"
                class="text-sm font-semibold px-5 py-2 rounded-lg text-white"
                style="background:#1d4ed8;">
                Save Schedule
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import StudyNav from '@/Components/Study/StudyNav.vue'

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
const flash         = ref(null)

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
    title = `${row.label || 'ROU Asset'} — Settlement Schedule`

  } else if (section === 'portfolio_performing') {
    // idx = 'principal' | 'interest'
    schedKey = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal'
      ? (portfolio.value.performing.amount || 0)
      : 0
    row = portfolio.value.performing
    title = `Performing Portfolio — ${idx === 'principal' ? 'Principal Collections' : 'Interest Collections'}`

  } else if (section === 'portfolio_non_performing') {
    schedKey = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal'
      ? (portfolio.value.non_performing.amount || 0)
      : 0
    row = portfolio.value.non_performing
    title = `Non-Performing Portfolio — ${idx === 'principal' ? 'Principal Collections' : 'Interest Collections'}`

  } else if (section === 'other_debtors') {
    row = otherDebtors.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Debtor'} — Settlement Schedule`

  } else if (section === 'portfolio_loans') {
    schedKey = idx === 'principal' ? 'portfolio_loans_principal_schedule' : 'portfolio_loans_interest_schedule'
    rowAmount = idx === 'principal' ? (liabilities.value.portfolio_loans_amount || 0) : 0
    row = liabilities.value
    title = `Portfolio Loans — ${idx === 'principal' ? 'Principal Repayments' : 'Interest Payments'}`

  } else if (section === 'lease_rent_liabilities') {
    row = leaseRentLiabilities.value[idx]
    schedKey = type === 'interest' ? 'interest_schedule' : 'rent_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Lease'} — ${type === 'interest' ? 'Interest Schedule' : 'Rent Payment Schedule'}`

  } else if (section === 'other_creditors') {
    row = otherCreditors.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Creditor'} — Settlement Schedule`

  } else if (section === 'lt_bank_loans') {
    row = ltBankLoans.value[idx]
    schedKey = type === 'interest' ? 'interest_schedule' : 'installment_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Loan'} — ${type === 'interest' ? 'Interest Schedule' : 'Installment Schedule'}`

  } else if (section === 'other_lt_liabilities') {
    row = otherLtLiabilities.value[idx]
    schedKey = 'settlement_schedule'
    rowAmount = row.amount || 0
    title = `${row.label || 'Liability'} — Settlement Schedule`

  } else if (section === 'retained_earnings') {
    row = equity.value
    schedKey = 'retained_earnings_dividend_schedule'
    rowAmount = equity.value.retained_earnings || 0
    title = 'Retained Earnings — Dividend Distribution Schedule'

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
    flash.value = { type: 'success', message: 'Opening balance saved successfully.' }
    setTimeout(() => { flash.value = null }, 3000)
  } catch (e) {
    saveError.value = e.message
  } finally {
    saving.value = false
  }
}

async function saveAndNext() {
  savingAndNext.value = true
  saveError.value     = ''
  try {
    const data = await doSave()
    window.location.href = data.redirect ||
      `/companies/${props.company.id}/financial-studies/${props.study.id}/results`
  } catch (e) {
    saveError.value = e.message
  } finally {
    savingAndNext.value = false
  }
}
</script>