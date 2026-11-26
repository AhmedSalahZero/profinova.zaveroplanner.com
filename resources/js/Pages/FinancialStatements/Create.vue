<template>
  <Head :title="`${isEditing ? 'Edit' : 'New'} Financial Statement — ${company.name}`" />
  <ZaveroLayout legacy>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink);">

      <!-- HEADER -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <Link :href="`/companies/${company.id}/financial-statements`"
            class="flex items-center gap-2 text-sm mb-3 w-fit transition-colors"
            style="color:var(--mute);"
            @mouseover="$event.currentTarget.style.color='var(--ink)'"
            @mouseout="$event.currentTarget.style.color='var(--mute)'">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Statements
          </Link>
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <h1 class="text-2xl font-bold text-white">
                {{ isEditing ? '✏️ Edit Financial Statement' : '📄 New Financial Statement' }}
              </h1>
              <p class="text-sm mt-0.5" style="color:var(--mute);">{{ company.name }} · {{ company.currency }}</p>
            </div>
            <!-- Tab progress -->
            <div class="hidden md:flex items-center gap-2 text-xs">
              <span v-for="tab in tabs" :key="tab.key"
                :class="['flex items-center gap-1.5 px-3 py-1.5 rounded-full font-medium transition-colors cursor-pointer']"
                :style="activeTab === tab.key
                  ? 'background:#1d4ed8; color:#fff;'
                  : completedTabs.includes(tab.key)
                    ? 'background:var(--green-soft); color:var(--green-ink);'
                    : 'background:var(--card); color:var(--faint);'"
                @click="activeTab = tab.key">
                <span v-if="completedTabs.includes(tab.key) && activeTab !== tab.key">✓</span>
                {{ tab.label }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <!-- Flash -->
        <div v-if="flash" class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm mb-6"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:var(--green-ink);'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:var(--red-ink);'">
          {{ flash.message }}
        </div>

        <!-- PERIOD & STATUS -->
        <div class="rounded-xl p-6 mb-6" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color:var(--blue-ink);">Statement Period</p>
          <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
              <label class="block text-xs mb-1.5" style="color:var(--mute);">From *</label>
              <input v-model="form.period_from" type="date"
                class="w-full rounded-lg px-3 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                style="background:var(--card); border:1px solid var(--line);"
                :style="errors.period_from ? 'border-color:#ef4444;' : ''"/>
              <p v-if="errors.period_from" class="text-xs mt-1" style="color:var(--red-ink);">{{ errors.period_from }}</p>
            </div>
            <div>
              <label class="block text-xs mb-1.5" style="color:var(--mute);">To *</label>
              <input v-model="form.period_to" type="date"
                class="w-full rounded-lg px-3 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                style="background:var(--card); border:1px solid var(--line);"
                :style="errors.period_to ? 'border-color:#ef4444;' : ''"/>
              <p v-if="errors.period_to" class="text-xs mt-1" style="color:var(--red-ink);">{{ errors.period_to }}</p>
            </div>
            <div>
              <label class="block text-xs mb-1.5" style="color:var(--mute);">Status</label>
              <select v-model="form.status"
                class="w-full rounded-lg px-3 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                style="background:var(--card); border:1px solid var(--line);">
                <option value="draft">Draft</option>
                <option value="final">Final</option>
              </select>
            </div>
            <div>
              <label class="block text-xs mb-1.5" style="color:var(--mute);">Notes (optional)</label>
              <input v-model="form.notes" type="text" placeholder="e.g. Audited, Unaudited…"
                class="w-full rounded-lg px-3 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                style="background:var(--card); border:1px solid var(--line);"/>
            </div>
          </div>
        </div>

        <!-- TABS -->
        <div class="flex gap-1 rounded-xl p-1 mb-6" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <button v-for="tab in tabs" :key="tab.key"
            @click="activeTab = tab.key"
            class="flex-1 flex items-center justify-center gap-2 py-2.5 text-sm font-medium rounded-lg transition-colors"
            :style="activeTab === tab.key
              ? 'background:#1d4ed8; color:#fff;'
              : 'color:var(--mute);'"
            @mouseover="activeTab !== tab.key && ($event.currentTarget.style.color='var(--ink)')"
            @mouseout="activeTab !== tab.key && ($event.currentTarget.style.color='var(--mute)')">
            <span>{{ tab.icon }}</span>
            <span>{{ tab.label }}</span>
            <span v-if="completedTabs.includes(tab.key) && activeTab !== tab.key"
              class="w-4 h-4 rounded-full flex items-center justify-center text-xs"
              style="background:var(--green-soft); color:var(--green-ink);">✓</span>
          </button>
        </div>

        <!-- ══════════════════════════════════════════
             INCOME STATEMENT TAB
        ══════════════════════════════════════════ -->
        <div v-show="activeTab === 'income'">
          <div class="space-y-4">
            <div v-for="section in incomeSections" :key="section.key"
              class="rounded-xl overflow-hidden"
              :style="section.computed
                ? 'border:1px solid var(--line); background:var(--card);'
                : 'border:1px solid var(--line); background:var(--card);'">
              <div class="flex items-center justify-between px-5 py-3"
                :style="section.computed ? 'background:rgba(30,58,138,0.3);' : 'background:color-mix(in srgb, var(--surface-2) 80%, transparent);'">
                <div class="flex items-center gap-3">
                  <span v-if="section.computed"
                    class="text-xs px-2 py-0.5 rounded font-semibold uppercase tracking-wide"
                    style="background:#1d4ed8; color:var(--blue-ink);">Auto</span>
                  <h3 class="font-semibold text-sm" :style="section.computed ? 'color:var(--blue-ink);' : 'color:var(--ink);'">
                    {{ section.label }}
                  </h3>
                </div>
                <div class="flex items-center gap-3">
                  <span class="text-sm font-bold" :style="section.computed ? 'color:var(--blue-ink);' : 'color:var(--green-ink);'">
                    {{ fmt(getSectionTotal('income', section.key)) }} {{ company.currency }}
                  </span>
                  <button v-if="!section.computed" @click="addLineItem('income', section.key)"
                    class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                    style="background:var(--card); border:1px solid var(--line); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#1d4ed8'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    + Add Row
                  </button>
                </div>
              </div>
              <div v-if="section.computed" class="px-5 py-2 text-xs italic" style="color:var(--blue-ink);">
                Auto-calculated: {{ computedFormula(section) }}
              </div>
              <div v-else class="px-5 py-3">
                <div v-if="!getSectionItems('income', section.key).length"
                  class="text-center py-4 text-sm" style="color:var(--faint);">
                  No rows yet — click "+ Add Row"
                </div>
                <div v-for="(item, idx) in getSectionItems('income', section.key)" :key="idx"
                  class="flex items-center gap-3 mb-2">
                  <input v-model="item.label" type="text"
                    placeholder="Description (e.g. Interest Income — Leasing)"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--faint);">{{ company.currency }}</span>
                    <input v-model.number="item.amount" type="number" min="0" step="0.01" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-white text-right w-44 focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="removeLineItem('income', section.key, idx)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--ink)'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
          <div class="flex justify-end mt-6">
            <button @click="activeTab = 'balance_sheet'"
              class="flex items-center gap-2 text-sm font-medium px-6 py-2.5 rounded-lg transition-colors"
              style="background:#1d4ed8; color:#fff;"
              @mouseover="$event.currentTarget.style.background='#1e40af'"
              @mouseout="$event.currentTarget.style.background='#1d4ed8'">
              Next: Balance Sheet
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
              </svg>
            </button>
          </div>
        </div>

        <!-- ══════════════════════════════════════════
             BALANCE SHEET TAB
        ══════════════════════════════════════════ -->
        <div v-show="activeTab === 'balance_sheet'">

          <!-- Balance check -->
          <div v-if="bsCheckDiff !== null" class="flex items-center gap-3 px-4 py-3 rounded-lg mb-5 text-sm"
            :style="bsCheckDiff < 1
              ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3); color:var(--green-ink);'
              : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);'">
            <span>{{ bsCheckDiff < 1 ? '✅' : '⚠️' }}</span>
            <span v-if="bsCheckDiff < 1">Balance sheet is balanced — Total Assets = Total Liabilities & Equity</span>
            <span v-else>Out of balance by <strong>{{ fmt(bsCheckDiff) }} {{ company.currency }}</strong>. Total Assets must equal Total Liabilities + Equity.</span>
          </div>

          <!-- ════════ ASSETS ════════ -->
          <div class="rounded-xl overflow-visible mb-4" style="background:var(--card); border:1px solid var(--line);">
            <div class="flex items-center justify-between px-6 py-3" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <span class="text-sm font-bold text-white">📦 ASSETS</span>
              <span class="text-sm font-bold" style="color:var(--green-ink);">{{ fmt(totalAssets) }} {{ company.currency }}</span>
            </div>

            <!-- 1. FIXED ASSETS -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--blue-ink);">Fixed Assets</span>
                <div class="flex items-center gap-3">
                  <span class="text-xs" style="color:var(--mute);">Net FA: {{ fmt(totalNetFA) }} {{ company.currency }}</span>
                  <button @click="addFixedAsset"
                    class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                    style="background:var(--card); border:1px solid #3b82f6; color:var(--blue-ink);">+ Add Asset</button>
                </div>
              </div>
              <div class="px-6 py-4">
                <div v-if="!fixedAssets.length" class="text-center py-4 text-sm" style="color:var(--faint);">
                  No fixed assets yet — click + Add Asset
                </div>
                <div v-for="(fa, idx) in fixedAssets" :key="idx"
                  class="rounded-xl p-4 mb-3" style="background:var(--card); border:1px solid var(--line);">
                  <!-- Name row -->
                  <div class="flex items-center gap-3 mb-3">
                    <input v-model="fa.label" type="text" placeholder="Asset name (e.g. Computers, Vehicles)"
                      class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--surface-2); border:1px solid var(--line);"/>
                    <button @click="fixedAssets.splice(idx, 1)"
                      class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                      style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                      @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                      @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </div>
                  <!-- 4-field grid (side by side like OB) -->
                  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div>
                      <label class="block text-xs mb-1" style="color:var(--mute);">Gross Fixed Assets</label>
                      <input v-model.number="fa.gross_amount" type="number" min="0" placeholder="0"
                        class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                    <div>
                      <label class="block text-xs mb-1" style="color:var(--mute);">Accumulated Dep.</label>
                      <input v-model.number="fa.accum_dep" type="number" min="0" placeholder="0"
                        class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                    <div>
                      <label class="block text-xs mb-1" style="color:var(--mute);">Monthly Dep. Amount</label>
                      <input v-model.number="fa.monthly_dep" type="number" min="0" placeholder="0"
                        class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                    <div>
                      <label class="block text-xs mb-1" style="color:var(--mute);">Remaining Dep. Months</label>
                      <input v-model.number="fa.dep_months_remaining" type="number" min="0" placeholder="0"
                        class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                  </div>
                  <div class="mt-2 flex items-center justify-between">
                    <span class="text-xs" style="color:var(--mute);">
                      Net Fixed Assets: <span class="text-white font-semibold ml-1">{{ fmt((fa.gross_amount||0)-(fa.accum_dep||0)) }}</span>
                    </span>
                  </div>
                </div>
                <div v-if="fixedAssets.length" class="flex justify-end mt-1">
                  <span class="text-xs" style="color:var(--mute);">Total Net Fixed Assets: <span class="font-bold text-white ml-1">{{ fmt(totalNetFA) }}</span></span>
                </div>
              </div>
            </div>

            <!-- 2. LONG-TERM INVESTMENTS -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--k4);">Long-Term Investments</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--blue-soft); color:var(--blue-ink);">Affects B/S & P&L</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(ltInvestments)) }} {{ company.currency }}</span>
                  <button @click="addLtInvestment"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--card); border:1px solid #7c3aed; color:var(--k4);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!ltInvestments.length" class="text-center py-3 text-sm" style="color:var(--faint);">No long-term investments yet</div>
                <div v-for="(row, idx) in ltInvestments" :key="idx"
                  class="rounded-xl p-4 mb-3 mt-3" style="background:var(--surface-2); border:1px solid color-mix(in srgb, var(--k4) 35%, var(--line));">
                  <div class="flex items-center gap-3 mb-3">
                    <input v-model="row.label" type="text" placeholder="Investment name (e.g. Equity in XYZ Co.)"
                      class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-purple-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                    <div class="relative">
                      <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                      <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                        class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-purple-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                    <button @click="ltInvestments.splice(idx, 1)"
                      class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                      style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                      @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                      @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </div>
                  <div class="flex items-center gap-2">
                    <button @click="openModal('settlement', 'lt_investments', idx)"
                      :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                      :style="row.settlement_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                      📅 Settlement Schedule
                      <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                    </button>
                    <button @click="openModal('dividends', 'lt_investments', idx)"
                      :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.dividends_schedule?.length ? 'text-amber-300' : 'text-slate-400']"
                      :style="row.dividends_schedule?.length ? 'background:rgba(217,119,6,0.1); border-color:#d97706;' : 'background:transparent; border-color:var(--line);'">
                      💰 Dividends Schedule
                      <span v-if="row.dividends_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.dividends_schedule)) }})</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- 3. OTHER LONG-TERM ASSETS -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--mute);">Other Long-Term Assets</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--green-soft); color:var(--green-ink);">Affects B/S</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(otherLtAssets)) }} {{ company.currency }}</span>
                  <button @click="addOtherLtAsset"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!otherLtAssets.length" class="text-center py-3 text-sm" style="color:var(--faint);">No other long-term assets</div>
                <div v-for="(row, idx) in otherLtAssets" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                  <input v-model="row.label" type="text" placeholder="e.g. Long-term Deposits, Goodwill"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="openModal('settlement', 'other_lt_assets', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="row.settlement_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Settlement
                    <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                  <button @click="otherLtAssets.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- 4. RIGHT OF USE ASSETS -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--amber-ink);">Right of Use Assets (IFRS 16)</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--amber-soft); color:var(--amber-ink);">Affects B/S</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(rouAssets)) }} {{ company.currency }}</span>
                  <button @click="addRouAsset"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--amber-soft); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!rouAssets.length" class="text-center py-3 text-sm" style="color:var(--faint);">No right-of-use assets</div>
                <div v-for="(row, idx) in rouAssets" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                  <input v-model="row.label" type="text" placeholder="e.g. Office Lease — Cairo HQ"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-amber-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="openModal('settlement', 'rou_assets', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-amber-300' : 'text-slate-400']"
                    :style="row.settlement_schedule?.length ? 'background:rgba(217,119,6,0.1); border-color:#d97706;' : 'background:transparent; border-color:var(--line);'">
                    📅 Settlement
                    <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                  <button @click="rouAssets.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- 5. PORTFOLIO OUTSTANDING -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="px-6 py-3" style="background:var(--card);">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">Portfolio Outstanding</span>
                <p class="text-xs mt-0.5" style="color:var(--mute);">Enter gross outstanding per bucket. ECL Reserve is deducted from Total Assets automatically.</p>
              </div>
              <!-- Performing -->
              <div class="px-6 py-4" style="border-top:1px solid var(--line);">
                <p class="text-xs font-semibold uppercase tracking-wide mb-3" style="color:var(--green-ink);">Performing Portfolio</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--mute);">Outstanding Amount</label>
                    <input v-model.number="portfolio.performing.amount" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-green-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--mute);">
                      ECL Amount
                      <span class="ml-1 font-normal" style="color:var(--green-ink);" title="Enter as positive — auto-deducted from Total Assets">↓ auto-deducted</span>
                    </label>
                    <input v-model.number="portfolio.performing.ecl_amount" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-green-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--mute);">ECL Rate (%)</label>
                    <input v-model.number="portfolio.performing.ecl_rate" type="number" min="0" step="0.01" placeholder="0.00"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-green-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <button @click="openModal('settlement', 'portfolio_performing', 'principal')"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.performing.principal_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="portfolio.performing.principal_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Principal Collections
                    <span v-if="portfolio.performing.principal_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.performing.principal_schedule)) }})</span>
                  </button>
                  <button @click="openModal('settlement', 'portfolio_performing', 'interest')"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.performing.interest_schedule?.length ? 'text-amber-300' : 'text-slate-400']"
                    :style="portfolio.performing.interest_schedule?.length ? 'background:rgba(217,119,6,0.1); border-color:#d97706;' : 'background:transparent; border-color:var(--line);'">
                    💰 Interest Collections
                    <span v-if="portfolio.performing.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.performing.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
              <!-- Non-Performing -->
              <div class="px-6 py-4" style="border-top:1px solid var(--line);">
                <p class="text-xs font-semibold uppercase tracking-wide mb-3" style="color:var(--red-ink);">Non-Performing Portfolio</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--mute);">Outstanding Amount</label>
                    <input v-model.number="portfolio.non_performing.amount" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-red-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--mute);">
                      ECL Amount
                      <span class="ml-1 font-normal" style="color:var(--red-ink);" title="Enter as positive — auto-deducted from Total Assets">↓ auto-deducted</span>
                    </label>
                    <input v-model.number="portfolio.non_performing.ecl_amount" type="number" min="0" placeholder="0"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-red-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <div>
                    <label class="block text-xs mb-1" style="color:var(--mute);">ECL Rate (%)</label>
                    <input v-model.number="portfolio.non_performing.ecl_rate" type="number" min="0" step="0.01" placeholder="0.00"
                      class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-red-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <button @click="openModal('settlement', 'portfolio_non_performing', 'principal')"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.non_performing.principal_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="portfolio.non_performing.principal_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Principal Collections
                    <span v-if="portfolio.non_performing.principal_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.non_performing.principal_schedule)) }})</span>
                  </button>
                  <button @click="openModal('settlement', 'portfolio_non_performing', 'interest')"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', portfolio.non_performing.interest_schedule?.length ? 'text-amber-300' : 'text-slate-400']"
                    :style="portfolio.non_performing.interest_schedule?.length ? 'background:rgba(217,119,6,0.1); border-color:#d97706;' : 'background:transparent; border-color:var(--line);'">
                    💰 Interest Collections
                    <span v-if="portfolio.non_performing.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(portfolio.non_performing.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
            </div>

            <!-- 6. OTHER DEBTORS -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--mute);">Other Debtors</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--green-soft); color:var(--green-ink);">Affects B/S</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(otherDebtors)) }} {{ company.currency }}</span>
                  <button @click="addOtherDebtor"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!otherDebtors.length" class="text-center py-3 text-sm" style="color:var(--faint);">No other debtors</div>
                <div v-for="(row, idx) in otherDebtors" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                  <input v-model="row.label" type="text" placeholder="e.g. Staff Loans, Prepayments"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="openModal('settlement', 'other_debtors', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="row.settlement_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Settlement
                    <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                  <button @click="otherDebtors.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- 7. CASH & BANKS -->
            <div>
              <div class="px-6 py-3" style="background:var(--card);">
                <span class="text-xs font-semibold uppercase tracking-wide" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">Cash &amp; Banks</span>
              </div>
              <div class="px-6 py-4">
                <div class="flex items-center gap-3">
                  <span class="flex-1 text-sm" style="color:var(--ink);">Cash &amp; Bank Balances</span>
                  <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="cashBanks" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2.5 text-sm text-right text-white w-44 focus:outline-none focus:ring-1 focus:ring-sky-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                </div>
              </div>
            </div>

            <!-- Assets total footer -->
            <div class="flex justify-end px-6 py-3" style="border-top:2px solid var(--line); background:var(--surface-2);">
              <span class="text-xs" style="color:var(--mute);">
                Total Assets: <span class="font-bold ml-1 text-sm text-white">{{ fmt(totalAssets) }} {{ company.currency }}</span>
              </span>
            </div>
          </div>

          <!-- ════════ LIABILITIES ════════ -->
          <div class="rounded-xl overflow-visible mb-4 mt-4" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
            <div class="flex items-center justify-between px-6 py-3" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <span class="text-sm font-bold text-white">⚖️ LIABILITIES</span>
              <span class="text-sm font-bold" style="color:var(--red-ink);">{{ fmt(totalLiabilities) }} {{ company.currency }}</span>
            </div>

            <!-- Portfolio Funding Loans -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">Portfolio Funding Loans</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--blue-soft); color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">Affects B/S & P&L</span>
                </div>
              </div>
              <div class="px-6 py-4">
                <div class="flex items-center gap-3 mb-3">
                  <span class="flex-1 text-sm" style="color:var(--ink);">Bank Loans to Portfolio (Outstanding)</span>
                  <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="fundingLoans.amount" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-44 focus:outline-none focus:ring-1 focus:ring-sky-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <button @click="openModal('settlement', 'funding_loans', 'principal')"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', fundingLoans.principal_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="fundingLoans.principal_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Principal Repayment Schedule
                    <span v-if="fundingLoans.principal_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(fundingLoans.principal_schedule)) }})</span>
                  </button>
                  <button @click="openModal('settlement', 'funding_loans', 'interest')"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', fundingLoans.interest_schedule?.length ? 'text-amber-300' : 'text-slate-400']"
                    :style="fundingLoans.interest_schedule?.length ? 'background:rgba(217,119,6,0.1); border-color:#d97706;' : 'background:transparent; border-color:var(--line);'">
                    💰 Interest Payment Schedule
                    <span v-if="fundingLoans.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(fundingLoans.interest_schedule)) }})</span>
                  </button>
                </div>
              </div>
            </div>

            <!-- Lease Rent Liabilities -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--amber-ink);">Lease Rent Liabilities (IFRS 16)</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--amber-soft); color:var(--amber-ink);">Affects B/S & P&L</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(leaseRentLiabilities)) }} {{ company.currency }}</span>
                  <button @click="addLeaseRentLiability"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--amber-soft); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!leaseRentLiabilities.length" class="text-center py-3 text-sm" style="color:var(--faint);">No lease rent liabilities</div>
                <div v-for="(row, idx) in leaseRentLiabilities" :key="idx"
                  class="rounded-xl p-4 mb-3 mt-3" style="background:var(--surface-2); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                  <div class="flex items-center gap-3 mb-3">
                    <input v-model="row.label" type="text" placeholder="Lease name (e.g. HQ Office Lease)"
                      class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-amber-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                    <div class="relative">
                      <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                      <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                        class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-amber-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                    <button @click="leaseRentLiabilities.splice(idx, 1)"
                      class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                      style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                      @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                      @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </div>
                  <div class="flex items-center gap-2">
                    <button @click="openModal('settlement', 'lease_rent_liabilities', idx)"
                      :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.rent_schedule?.length ? 'text-amber-300' : 'text-slate-400']"
                      :style="row.rent_schedule?.length ? 'background:rgba(217,119,6,0.1); border-color:#d97706;' : 'background:transparent; border-color:var(--line);'">
                      📅 Rent Payment Schedule
                      <span v-if="row.rent_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.rent_schedule)) }})</span>
                    </button>
                    <button @click="openModal('interest', 'lease_rent_liabilities', idx)"
                      :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.interest_schedule?.length ? 'text-purple-300' : 'text-slate-400']"
                      :style="row.interest_schedule?.length ? 'background:rgba(109,40,217,0.1); border-color:#7c3aed;' : 'background:transparent; border-color:var(--line);'">
                      💰 Interest Payment Schedule
                      <span v-if="row.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- Other Creditors -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--mute);">Other Creditors & Accruals</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--green-soft); color:var(--green-ink);">Affects B/S</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(otherCreditors)) }} {{ company.currency }}</span>
                  <button @click="addOtherCreditor"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!otherCreditors.length" class="text-center py-3 text-sm" style="color:var(--faint);">No other creditors</div>
                <div v-for="(row, idx) in otherCreditors" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                  <input v-model="row.label" type="text" placeholder="e.g. Accrued Expenses, Tax Payable"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="openModal('settlement', 'other_creditors', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="row.settlement_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Settlement
                    <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                  <button @click="otherCreditors.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- Long-Term Bank Loans -->
            <div style="border-bottom:1px solid var(--line);">
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--blue-ink);">Long-Term Bank Loans</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--blue-soft); color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">Affects B/S & P&L</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(ltBankLoans)) }} {{ company.currency }}</span>
                  <button @click="addLtBankLoan"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--blue-soft); border:1px solid #1d4ed8; color:var(--blue-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!ltBankLoans.length" class="text-center py-3 text-sm" style="color:var(--faint);">No long-term bank loans</div>
                <div v-for="(row, idx) in ltBankLoans" :key="idx"
                  class="rounded-xl p-4 mb-3 mt-3" style="background:var(--surface-2); border:1px solid #1d4ed8;">
                  <div class="flex items-center gap-3 mb-3">
                    <input v-model="row.label" type="text" placeholder="Loan name (e.g. Bank Misr Term Loan)"
                      class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                    <div class="relative">
                      <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                      <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                        class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-blue-500"
                        style="background:var(--card); border:1px solid var(--line);"/>
                    </div>
                    <button @click="ltBankLoans.splice(idx, 1)"
                      class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                      style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                      @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                      @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </div>
                  <div class="flex items-center gap-2">
                    <button @click="openModal('installment', 'lt_bank_loans', idx)"
                      :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.installment_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                      :style="row.installment_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                      📅 Installment Payment Schedule
                      <span v-if="row.installment_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.installment_schedule)) }})</span>
                    </button>
                    <button @click="openModal('interest', 'lt_bank_loans', idx)"
                      :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.interest_schedule?.length ? 'text-purple-300' : 'text-slate-400']"
                      :style="row.interest_schedule?.length ? 'background:rgba(109,40,217,0.1); border-color:#7c3aed;' : 'background:transparent; border-color:var(--line);'">
                      💰 Interest Payment Schedule
                      <span v-if="row.interest_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.interest_schedule)) }})</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- Other Long-Term Liabilities -->
            <div>
              <div class="flex items-center justify-between px-6 py-3" style="background:var(--card);">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold uppercase tracking-wide" style="color:var(--mute);">Other Long-Term Liabilities</span>
                  <span class="text-xs rounded-full px-2 py-0.5" style="background:var(--green-soft); color:var(--green-ink);">Affects B/S</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs" style="color:var(--mute);">{{ fmt(sectionTotal(otherLtLiabilities)) }} {{ company.currency }}</span>
                  <button @click="addOtherLtLiability"
                    class="text-xs px-2.5 py-1 rounded-lg"
                    style="background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);">+ Add</button>
                </div>
              </div>
              <div class="px-6 pb-4">
                <div v-if="!otherLtLiabilities.length" class="text-center py-3 text-sm" style="color:var(--faint);">No other long-term liabilities</div>
                <div v-for="(row, idx) in otherLtLiabilities" :key="idx" class="flex items-center gap-3 mt-3 mb-1">
                  <input v-model="row.label" type="text" placeholder="e.g. Deferred Tax Liability"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-2 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                    <input v-model.number="row.amount" type="number" min="0" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-right text-white w-40 focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="openModal('settlement', 'other_lt_liabilities', idx)"
                    :class="['text-xs px-3 py-1.5 rounded-lg border transition-colors', row.settlement_schedule?.length ? 'text-cyan-300' : 'text-slate-400']"
                    :style="row.settlement_schedule?.length ? 'background:rgba(8,145,178,0.1); border-color:color-mix(in srgb, var(--cyan) 35%, var(--line));' : 'background:transparent; border-color:var(--line);'">
                    📅 Settlement
                    <span v-if="row.settlement_schedule?.length" class="ml-1 opacity-70">({{ fmt(scheduleTotal(row.settlement_schedule)) }})</span>
                  </button>
                  <button @click="otherLtLiabilities.splice(idx, 1)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- Liabilities footer -->
            <div class="flex justify-end px-6 py-3" style="border-top:2px solid var(--line); background:var(--surface-2);">
              <span class="text-xs" style="color:var(--mute);">Total Liabilities: <span class="font-bold ml-1 text-sm" style="color:var(--red-ink);">{{ fmt(totalLiabilities) }} {{ company.currency }}</span></span>
            </div>
          </div>

          <!-- ════════ SHAREHOLDERS' EQUITY ════════ -->
          <div class="rounded-xl overflow-visible mb-4" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
            <div class="flex items-center justify-between px-6 py-3" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
              <span class="text-sm font-bold text-white">🏛 SHAREHOLDERS' EQUITY</span>
              <span class="text-sm font-bold" style="color:var(--blue-ink);">{{ fmt(totalEquity) }} {{ company.currency }}</span>
            </div>
            <div class="px-6 py-4 space-y-3">
              <div class="flex items-center gap-3">
                <div class="flex-1">
                  <span class="text-sm" style="color:var(--ink);">Paid-up Capital</span>
                  <p class="text-xs mt-0.5" style="color:var(--mute);">Registered share capital as per Commercial Register</p>
                </div>
                <div class="relative">
                  <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                  <input v-model.number="equityData.paid_up_capital" type="number" min="0" placeholder="0"
                    class="rounded-lg pl-10 pr-3 py-2.5 text-sm text-right text-white w-48 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <div class="flex-1">
                  <span class="text-sm" style="color:var(--ink);">Legal Reserve (Carried Forward)</span>
                  <p class="text-xs mt-0.5" style="color:var(--mute);">Pre-existing balance from prior periods</p>
                </div>
                <div class="relative">
                  <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                  <input v-model.number="equityData.legal_reserve" type="number" min="0" placeholder="0"
                    class="rounded-lg pl-10 pr-3 py-2.5 text-sm text-right text-white w-48 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <div class="flex-1">
                  <span class="text-sm" style="color:var(--ink);">FRA Reserve</span>
                  <p class="text-xs mt-0.5" style="color:var(--mute);">Financial Regulatory Authority required reserve</p>
                </div>
                <div class="relative">
                  <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                  <input v-model.number="equityData.fra_reserve" type="number" min="0" placeholder="0"
                    class="rounded-lg pl-10 pr-3 py-2.5 text-sm text-right text-white w-48 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <div class="flex-1">
                  <span class="text-sm" style="color:var(--ink);">General Reserve</span>
                  <p class="text-xs mt-0.5" style="color:var(--mute);">Board-approved discretionary reserve</p>
                </div>
                <div class="relative">
                  <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                  <input v-model.number="equityData.general_reserve" type="number" min="0" placeholder="0"
                    class="rounded-lg pl-10 pr-3 py-2.5 text-sm text-right text-white w-48 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <div class="flex-1">
                  <span class="text-sm" style="color:var(--ink);">Retained Earnings (Carried Forward)</span>
                  <p class="text-xs mt-0.5" style="color:var(--mute);">Cumulative profits from prior periods (can be negative)</p>
                </div>
                <div class="relative">
                  <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">{{ company.currency }}</span>
                  <input v-model.number="equityData.retained_earnings" type="number" placeholder="0"
                    class="rounded-lg pl-10 pr-3 py-2.5 text-sm text-right text-white w-48 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                </div>
              </div>
            </div>
            <div class="flex justify-end px-6 py-3" style="border-top:1px solid var(--line); background:var(--surface-2);">
              <span class="text-xs" style="color:var(--mute);">Total Equity: <span class="font-bold ml-1 text-sm" style="color:var(--blue-ink);">{{ fmt(totalEquity) }} {{ company.currency }}</span></span>
            </div>
          </div>

          <!-- Balance Check pill -->
          <div class="flex items-center justify-between px-5 py-4 rounded-xl mb-4"
            :style="(bsCheckDiff ?? 1) < 1
              ? 'background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3);'
              : 'background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.3);'">
            <div class="flex items-center gap-3">
              <span class="text-xl">{{ (bsCheckDiff ?? 1) < 1 ? '✅' : '⚠️' }}</span>
              <div>
                <p class="text-sm font-semibold" :style="(bsCheckDiff ?? 1) < 1 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'">
                  {{ (bsCheckDiff ?? 1) < 1 ? 'Balance sheet is balanced' : 'Balance sheet does not balance' }}
                </p>
                <p class="text-xs mt-0.5" :style="(bsCheckDiff ?? 1) < 1 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'">
                  <template v-if="(bsCheckDiff ?? 1) < 1">Total Assets = Total Liabilities + Equity</template>
                  <template v-else>Difference: {{ fmt(bsCheckDiff) }} {{ company.currency }} — please check your figures</template>
                </p>
              </div>
            </div>
            <div class="text-right text-xs space-y-0.5">
              <div style="color:var(--mute);">Assets: <span class="text-white font-semibold">{{ fmt(totalAssets) }}</span></div>
              <div style="color:var(--mute);">L + E: <span class="font-semibold" :style="(bsCheckDiff ?? 1) < 1 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'">{{ fmt(totalLiabilities + totalEquity) }}</span></div>
            </div>
          </div>

          <div class="flex justify-between mt-2">
            <button @click="activeTab = 'income'"
              class="flex items-center gap-2 text-sm font-medium px-6 py-2.5 rounded-lg transition-colors"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);"
              @mouseover="$event.currentTarget.style.color='var(--ink)'"
              @mouseout="$event.currentTarget.style.color='var(--mute)'">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
              </svg>
              Back
            </button>
            <button @click="activeTab = 'cashflow'"
              class="flex items-center gap-2 text-sm font-medium px-6 py-2.5 rounded-lg transition-colors"
              style="background:#1d4ed8; color:#fff;"
              @mouseover="$event.currentTarget.style.background='#1e40af'"
              @mouseout="$event.currentTarget.style.background='#1d4ed8'">
              Next: Cash Flow
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
              </svg>
            </button>
          </div>
        </div>

        <!-- ══════════════════════════════════════════
             CASH FLOW TAB
        ══════════════════════════════════════════ -->
        <div v-show="activeTab === 'cashflow'">
          <div class="space-y-4">
            <div v-for="section in cashflowSections" :key="section.key"
              class="rounded-xl overflow-hidden"
              :style="section.computed
                ? 'border:1px solid rgba(59,130,246,0.3); background:rgba(30,58,138,0.15);'
                : 'border:1px solid var(--line); background:var(--card);'">
              <div class="flex items-center justify-between px-5 py-3"
                :style="section.computed ? 'background:rgba(30,58,138,0.3);' : 'background:color-mix(in srgb, var(--surface-2) 80%, transparent);'">
                <div class="flex items-center gap-3">
                  <span v-if="section.computed"
                    class="text-xs px-2 py-0.5 rounded font-semibold uppercase tracking-wide"
                    style="background:#1d4ed8; color:var(--blue-ink);">Auto</span>
                  <h3 class="font-semibold text-sm" :style="section.computed ? 'color:var(--blue-ink);' : 'color:var(--ink);'">{{ section.label }}</h3>
                </div>
                <div class="flex items-center gap-3">
                  <span class="text-sm font-bold" :style="section.computed ? 'color:var(--blue-ink);' : 'color:var(--green-ink);'">
                    {{ fmt(getSectionTotal('cashflow', section.key)) }} {{ company.currency }}
                  </span>
                  <button v-if="!section.computed" @click="addLineItem('cashflow', section.key)"
                    class="text-xs px-2.5 py-1 rounded-lg transition-colors"
                    style="background:var(--card); border:1px solid var(--line); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#1d4ed8'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    + Add Row
                  </button>
                </div>
              </div>
              <div v-if="section.computed" class="px-5 py-2 text-xs italic" style="color:var(--blue-ink);">
                Auto-calculated: {{ computedFormula(section) }}
              </div>
              <div v-else class="px-5 py-3">
                <div v-if="!getSectionItems('cashflow', section.key).length"
                  class="text-center py-4 text-sm" style="color:var(--faint);">No rows yet — click "+ Add Row"</div>
                <div v-for="(item, idx) in getSectionItems('cashflow', section.key)" :key="idx"
                  class="flex items-center gap-3 mb-2">
                  <input v-model="item.label" type="text"
                    placeholder="Description (e.g. Collections from Customers)"
                    class="flex-1 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:ring-1 focus:ring-blue-500"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--faint);">{{ company.currency }}</span>
                    <input v-model.number="item.amount" type="number" step="0.01" placeholder="0"
                      class="rounded-lg pl-10 pr-3 py-2 text-sm text-white text-right w-44 focus:outline-none focus:ring-1 focus:ring-blue-500"
                      style="background:var(--card); border:1px solid var(--line);"/>
                  </div>
                  <button @click="removeLineItem('cashflow', section.key, idx)"
                    class="w-8 h-8 flex items-center justify-center rounded-lg flex-shrink-0 transition-colors"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); color:var(--mute);"
                    @mouseover="$event.currentTarget.style.background='#7f1d1d'; $event.currentTarget.style.color='#fff'"
                    @mouseout="$event.currentTarget.style.background='var(--card)'; $event.currentTarget.style.color='var(--mute)'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
          <div class="flex justify-between mt-6">
            <button @click="activeTab = 'balance_sheet'"
              class="flex items-center gap-2 text-sm font-medium px-6 py-2.5 rounded-lg transition-colors"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);"
              @mouseover="$event.currentTarget.style.color='var(--ink)'"
              @mouseout="$event.currentTarget.style.color='var(--mute)'">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
              </svg>
              Back
            </button>
            <button @click="submitForm" :disabled="saving"
              class="flex items-center gap-2 text-sm font-semibold px-8 py-2.5 rounded-lg transition-colors disabled:opacity-50"
              style="background:var(--green-soft); color:var(--ink);"
              @mouseover="!saving && ($event.currentTarget.style.background='var(--green-soft)')"
              @mouseout="!saving && ($event.currentTarget.style.background='var(--green-soft)')">
              <svg v-if="!saving" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
              </svg>
              <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ saving ? 'Saving...' : (isEditing ? 'Update Statement' : 'Save Statement') }}
            </button>
          </div>
        </div>

      </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         SCHEDULE MODAL — mirrors OB modal exactly
    ══════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="modal.open"
        class="fixed inset-0 flex items-center justify-center"
        style="background:rgba(0,0,0,0.7); z-index:9999;">
        <div class="rounded-2xl shadow-2xl w-full max-w-2xl mx-4 max-h-[80vh] flex flex-col"
          style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <!-- Header -->
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-base font-bold text-white">{{ modal.title }}</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">
                Balance: <span class="text-white font-semibold">{{ fmt(modal.rowAmount) }} {{ company.currency }}</span>
                &nbsp;·&nbsp;
                Scheduled: <span class="font-semibold"
                  :style="scheduledMatchesBalance ? 'color:var(--green-ink);' : 'color:var(--amber-ink);'">
                  {{ fmt(modalScheduledTotal) }} {{ company.currency }}
                </span>
              </p>
            </div>
            <button @click="modal.open = false"
              class="w-8 h-8 flex items-center justify-center rounded-lg"
              style="background:var(--surface-3); color:var(--mute);">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <!-- Month grid -->
          <div class="overflow-y-auto flex-1 px-6 py-4">
            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
              <div v-for="(slot, i) in modal.slots" :key="i">
                <label class="block text-xs mb-1" style="color:var(--mute);">{{ slot.display ?? slot.month }}</label>
                <input v-model.number="slot.amount" type="number" min="0" placeholder="0"
                  class="w-full rounded-lg px-3 py-2 text-sm text-right text-white focus:outline-none focus:ring-1 focus:ring-cyan-500"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
            </div>
          </div>
          <!-- Footer -->
          <div class="flex items-center justify-between px-6 py-4" style="border-top:1px solid var(--line);">
            <button @click="clearModal"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:transparent; border:1px solid var(--line); color:var(--mute);">
              Clear All
            </button>
            <div class="flex items-center gap-3">
              <button @click="modal.open = false"
                class="text-sm px-4 py-2 rounded-lg"
                style="background:var(--surface-3); color:var(--mute);">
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

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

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
  { key: 'income',        label: 'Income Statement', icon: '📊' },
  { key: 'balance_sheet', label: 'Balance Sheet',    icon: '⚖️' },
  { key: 'cashflow',      label: 'Cash Flow',        icon: '💧' },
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
    title = `${row.label||'ROU Asset'} — Settlement Schedule`
  } else if (section === 'portfolio_performing') {
    schedKey  = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal' ? (portfolio.value.performing.amount||0) : 0
    row   = portfolio.value.performing
    title = `Performing Portfolio — ${idx === 'principal' ? 'Principal Collections' : 'Interest Collections'}`
  } else if (section === 'portfolio_non_performing') {
    schedKey  = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal' ? (portfolio.value.non_performing.amount||0) : 0
    row   = portfolio.value.non_performing
    title = `Non-Performing Portfolio — ${idx === 'principal' ? 'Principal Collections' : 'Interest Collections'}`
  } else if (section === 'other_debtors') {
    row = otherDebtors.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||'Debtor'} — Settlement Schedule`
  } else if (section === 'funding_loans') {
    schedKey  = idx === 'principal' ? 'principal_schedule' : 'interest_schedule'
    rowAmount = idx === 'principal' ? (fundingLoans.value.amount||0) : 0
    row   = fundingLoans.value
    title = `Portfolio Funding Loans — ${idx === 'principal' ? 'Principal Repayments' : 'Interest Payments'}`
  } else if (section === 'lease_rent_liabilities') {
    row = leaseRentLiabilities.value[idx]
    schedKey  = type === 'interest' ? 'interest_schedule' : 'rent_schedule'
    rowAmount = row.amount||0
    title     = `${row.label||'Lease'} — ${type === 'interest' ? 'Interest Schedule' : 'Rent Payment Schedule'}`
  } else if (section === 'other_creditors') {
    row = otherCreditors.value[idx]; schedKey = 'settlement_schedule'; rowAmount = row.amount||0
    title = `${row.label||'Creditor'} — Settlement Schedule`
  } else if (section === 'lt_bank_loans') {
    row = ltBankLoans.value[idx]
    schedKey  = type === 'interest' ? 'interest_schedule' : 'installment_schedule'
    rowAmount = row.amount||0
    title     = `${row.label||'Loan'} — ${type === 'interest' ? 'Interest Schedule' : 'Installment Schedule'}`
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
    line_items: [{ label: 'Performing Portfolio', amount: parseFloat(p.performing.amount)||0 }],
    schedule_data: {
      ecl_amount: p.performing.ecl_amount||0, ecl_rate: p.performing.ecl_rate||0,
      principal_schedule: p.performing.principal_schedule||[],
      interest_schedule:  p.performing.interest_schedule||[],
    },
  }
  bs['portfolio_non_performing'] = {
    line_items: [{ label: 'Non-Performing Portfolio', amount: parseFloat(p.non_performing.amount)||0 }],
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
    line_items: [{ label: 'Cash & Banks', amount: parseFloat(cashBanks.value)||0 }],
    schedule_data: {},
  }

  bs['funding_loans'] = {
    line_items: [{ label: 'Portfolio Funding Loans', amount: parseFloat(fundingLoans.value.amount)||0 }],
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
  const eqLabels = { paid_up_capital:'Paid-up Capital', legal_reserve:'Legal Reserve', fra_reserve:'FRA Reserve', general_reserve:'General Reserve', retained_earnings:'Retained Earnings' }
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
  if (form.value.period_to <= form.value.period_from) { errors.value.period_to = 'Must be after the start date'; return }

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