<template>
  <Head :title="`Sukuk Projection — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="sukuk" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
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
                <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">
                  📜 Sukuk
                </span>
                <!-- Purchase status badge -->
                <span :class="statusBadgeClass('sukuk')"
                  class="text-xs px-2 py-0.5 rounded-full font-medium">
                  Purchase: {{ statusLabel('sukuk') }}
                </span>
                <!-- Issuance status badge -->
                <span :class="statusBadgeClass('sukuk_issuance')"
                  class="text-xs px-2 py-0.5 rounded-full font-medium">
                  Issuance: {{ statusLabel('sukuk_issuance') }}
                </span>
              </div>
              <h1 class="text-2xl font-bold text-white">Sukuk Projection</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>

            <!-- Header action buttons — context-sensitive to active tab -->
            <div class="flex items-center gap-3 flex-wrap">
              <!-- Write-up -->
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                Write-up
              </button>

              <!-- Purchase tab buttons -->
              <template v-if="activeTab === 'purchase'">
                <button @click="saveRows" :disabled="saving || savingAndNext"
                  class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                  style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                  <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                  </svg>
                  {{ saving ? 'Saving…' : 'Save' }}
                </button>
                <button @click="calculate" :disabled="calculating || rows.length === 0"
                  class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                  style="background:#1d4ed8;">
                  <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                  </svg>
                  {{ calculating ? 'Calculating…' : 'Calculate' }}
                </button>
              </template>

              <!-- Issuance tab buttons -->
              <template v-else>
                <button @click="saveIssuanceRows" :disabled="savingIssuance"
                  class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                  style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                  <svg v-if="savingIssuance" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                  </svg>
                  {{ savingIssuance ? 'Saving…' : 'Save' }}
                </button>
                <button @click="calculateIssuance" :disabled="calculatingIssuance || issuanceRows.length === 0"
                  class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                  style="background:#7c3aed;">
                  <svg v-if="calculatingIssuance" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                  </svg>
                  {{ calculatingIssuance ? 'Calculating…' : 'Calculate' }}
                </button>
              </template>

              <!-- Save & Next (always shown) -->
              <button v-if="nextStream"
                @click="saveAndNext"
                :disabled="savingAndNext || saving || savingIssuance"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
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
                <span class="text-xs font-normal opacity-60 ml-0.5">{{ nextStream.label }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- ── TAB BAR ────────────────────────────────────────────────────── -->
        <div class="w-full px-4 sm:px-6 lg:px-8 flex gap-0" style="border-top:1px solid var(--line);">
          <button
            @click="activeTab = 'purchase'"
            class="px-6 py-3 text-sm font-semibold transition-colors"
            :style="activeTab === 'purchase'
              ? 'color:var(--blue-ink); border-bottom:2px solid #6366f1;'
              : 'color:var(--mute); border-bottom:2px solid transparent;'">
            📥 Purchased Sukuk
          </button>
          <button
            @click="activeTab = 'issuance'"
            class="px-6 py-3 text-sm font-semibold transition-colors"
            :style="activeTab === 'issuance'
              ? 'color:var(--k4); border-bottom:2px solid #7c3aed;'
              : 'color:var(--mute); border-bottom:2px solid transparent;'">
            📤 Issued Sukuk
          </button>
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
             TAB 1 — PURCHASED SUKUK (original content, zero changes)
        ═══════════════════════════════════════════════════════════════════ -->
        <template v-if="activeTab === 'purchase'">

          <!-- SECTION 1 — Portfolio Configuration -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Sukuk Portfolio Configuration</p>
                <p class="text-xs text-white mt-0.5">Each row = one Sukuk tranche. Click <strong class="text-cyan-400">Portfolio ▾</strong> to enter monthly investment amounts.</p>
              </div>
              <button @click="addRow"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add Tranche
              </button>
            </div>

            <div class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:1200px;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="w-7 px-2 py-2 text-cyan-300">#</th>
                    <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:140px;">Issuer / Tranche<br>Name</th>
                    <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:130px;">Sukuk<br>Structure</th>
                    <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">Distribution<br>Rate (% pa)</th>
                    <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:75px;">Tenor<br>(Months)</th>
                    <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Distribution<br>Frequency</th>
                    <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:75px;">Purchase<br>Price (%par)</th>
                    <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">Issuer<br>Rating</th>
                    <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:75px;">Currency</th>
                    <th class="px-2 py-2 text-right text-cyan-300 font-semibold" style="min-width:100px;">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="row._id"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-2 py-2 text-center">
                      <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                        style="background:var(--blue-soft); color:var(--blue-ink);">{{ ri + 1 }}</span>
                    </td>
                    <td class="px-2 py-2">
                      <input type="text" v-model="row.issuer_name" class="cell-input w-full" placeholder="e.g. Government Sukuk T1" />
                    </td>
                    <td class="px-2 py-2">
                      <select v-model="row.sukuk_structure" class="cell-select w-full">
                        <option value="ijara">Ijara (Lease-back)</option>
                        <option value="murabaha">Murabaha (Cost+Markup)</option>
                        <option value="musharaka">Musharaka (Profit-Share)</option>
                        <option value="mudaraba">Mudaraba (Silent Partner)</option>
                        <option value="wakala">Wakala (Agency)</option>
                      </select>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" step="0.01" min="0" max="50" v-model.number="row.distribution_rate"
                          class="cell-input w-14 text-center" @focus="$event.target.select()" />
                        <span class="text-white">%</span>
                      </div>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                        class="cell-input w-14 text-center" @focus="$event.target.select()" />
                    </td>
                    <td class="px-2 py-2 text-center">
                      <select v-model="row.distribution_frequency" class="cell-select">
                        <option value="monthly">Monthly</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="semi_annual">Semi-Annual</option>
                        <option value="annual">Annual</option>
                        <option value="at_maturity">At Maturity</option>
                      </select>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" step="0.01" min="50" max="150" v-model.number="row.purchase_price_pct"
                          class="cell-input w-14 text-center" @focus="$event.target.select()" />
                        <span class="text-white">%</span>
                      </div>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <select v-model="row.issuer_rating" class="cell-select">
                        <option value="aaa">AAA</option>
                        <option value="aa">AA</option>
                        <option value="a">A</option>
                        <option value="bbb">BBB</option>
                        <option value="sovereign">Sovereign</option>
                        <option value="unrated">Unrated</option>
                      </select>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <select v-model="row.currency" class="cell-select">
                        <option value="EGP">EGP</option>
                        <option value="USD">USD</option>
                        <option value="EUR">EUR</option>
                        <option value="SAR">SAR</option>
                      </select>
                    </td>
                    <td class="px-2 py-2 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <button @click="scrollToPortfolio"
                          class="text-xs px-2 py-1 rounded font-semibold"
                          style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                          Portfolio ▾
                        </button>
                        <button @click="removeRow(ri)"
                          class="text-xs px-2 py-1 rounded"
                          style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                          ✕
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
              <div v-if="rows.length === 0" class="text-center py-10 text-white">
                No tranches added yet. Click <strong class="text-indigo-400">Add Tranche</strong> to begin.
              </div>
            </div>
          </div>

          <!-- SECTION 2 — Monthly Investment Amounts -->
          <div id="sukuk-monthly-projection" class="rounded-xl overflow-hidden"
            style="background:var(--card); border:1px solid #6366f1;">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">
                  Sukuk Monthly Investment Amounts (Face Value EGP)
                </p>
                <p class="text-xs text-white mt-0.5">
                  New face value purchased each month per tranche.
                </p>
              </div>
            </div>
            <div class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:1000px;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 font-semibold sticky left-0 z-10"
                      style="background:var(--surface-2); min-width:190px; color:var(--blue-ink);">Sukuk Tranche</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`"
                        class="text-center px-1 py-2 text-cyan-300 font-semibold"
                        style="min-width:110px;">
                        {{ calMonth(yr, mn).name }}<br><span class="text-white font-normal">{{ calMonth(yr, mn).year }}</span>
                      </th>
                      <th class="text-center px-2 py-2 font-semibold"
                        style="min-width:100px; color:var(--green-ink); background:var(--green-soft); border-left:1px solid var(--line);">
                        {{ yr }}<br><span class="font-normal" style="color:var(--green-ink);">Total</span>
                      </th>
                    </template>
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:110px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                      Grand<br><span class="font-normal" style="color:var(--amber-ink);">Total</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="row._id"
                    :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <td class="px-2 py-3 text-left font-medium sticky left-0 z-10"
                      style="min-width:190px; max-width:210px; vertical-align:middle;"
                      :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                      <div class="flex items-start gap-2">
                        <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold flex-shrink-0 mt-0.5"
                          style="background:var(--blue-soft); color:var(--blue-ink);">{{ ri + 1 }}</span>
                        <div class="text-xs leading-tight">
                          <p class="text-white font-semibold">{{ row.issuer_name || 'Unnamed Tranche' }}</p>
                          <p class="text-white">{{ sukukStructureLabel(row.sukuk_structure) }}</p>
                          <p class="text-white">{{ row.distribution_rate }}% pa · {{ row.tenor_months }}M</p>
                        </div>
                      </div>
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`"
                        class="px-1 py-2 text-center align-top">
                        <div class="flex flex-col items-center gap-1">
                          <input type="text"
                            :value="getAmtDisplay(ri, yr, mni)" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                            @focus="onAmtFocus($event, ri, yr, mni)"
                            @blur="onAmtBlur($event, ri, yr, mni)"
                            @keydown.enter="$event.target.blur()"
                            class="amt-input" placeholder="0" />
                          <button v-if="!beforeOperation(yr, mni)" @click="repeatInYear(ri, yr, mni)"
                            class="text-indigo-400 hover:text-indigo-200 font-bold"
                            style="font-size:1rem; line-height:1.2;" title="Repeat this value for the rest of the year">
                            •••
                          </button>
                        </div>
                      </td>
                      <td class="px-2 py-2 text-center font-normal "
                        style="background:var(--green-soft); border-left:1px solid var(--line); color:var(--green-ink); vertical-align:middle;">
                        {{ fmtNum(yearTotal(ri, yr)) }}
                      </td>
                    </template>
                    <td class="px-2 py-2 text-center font-normal"
                      style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink); vertical-align:middle;">
                      {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- SECTION 3 — Custody Fee & ECL Rate -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Custody Fee &amp; ECL Rate</p>
                <p class="text-xs text-white mt-0.5">Annual % applied to the outstanding Sukuk portfolio.</p>
              </div>
              <button @click="sections.ecl = !sections.ecl"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
                {{ sections.ecl ? 'Hide' : 'Show' }}
              </button>
            </div>
            <div v-show="sections.ecl" class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:900px;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 font-semibold w-64" style="color:var(--blue-ink);">Item</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`re-${yr}-${mn}`"
                        class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[64px] text-xs">
                        {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                      </th>
                    </template>
                  </tr>
                </thead>
                <tbody>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 font-medium">
                      <span style="color:var(--amber-ink);">Custody / Management Fee (% pa)</span>
                      <span class="ml-2 text-xs" style="color:var(--red-ink);">↓ cost</span>
                    </td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`cust-${yr}-${mn}`" class="px-1 py-2 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0" max="5"
                              v-model.number="globalRates.custody_fee[flatIdx(yr, mni)]"
                              class="cell-input w-12 text-center" style="border-color:color-mix(in srgb, var(--amber-ink) 35%, var(--line));"
                              @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillGlobalFrom('custody_fee', flatIdx(yr, mni))"
                            class="font-bold" style="color:var(--amber-ink); font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 font-medium">
                      <span class="text-white">ECL Rate — IFRS 9 Provision (% pa)</span>
                      <span class="ml-2 text-xs" style="color:var(--red-ink);">↓ cost</span>
                    </td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ecl-${yr}-${mn}`" class="px-1 py-2 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0" max="20"
                              v-model.number="globalRates.ecl_rate[flatIdx(yr, mni)]"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillGlobalFrom('ecl_rate', flatIdx(yr, mni))"
                            class="text-indigo-400 font-bold" style="font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- SECTION 4 — Portfolio Funding Structure -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid var(--line);">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Sukuk Portfolio Funding Structure</p>
                <p class="text-xs text-white mt-0.5">How the company funds its Sukuk purchases. Equity + Bank + ODA must total 100%.</p>
              </div>
              <button @click="sections.funding = !sections.funding"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
                {{ sections.funding ? 'Hide' : 'Show' }}
              </button>
            </div>
            <div v-show="sections.funding" class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:900px;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 font-semibold w-72" style="color:var(--blue-ink);">Funding Item</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`rf-${yr}-${mn}`"
                        class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[72px] text-xs">
                        {{ calMonth(yr, mn).name }}<br><span class="text-white">{{ calMonth(yr, mn).year }}</span>
                      </th>
                    </template>
                  </tr>
                </thead>
                <tbody>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 text-white font-medium">Equity (%)</td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`eq-${yr}-${mn}`" class="px-1 py-1.5 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="1" min="0" max="100"
                              v-model.number="funding.equity_pct[flatIdx(yr, mni)]"
                              @change="syncFunding('equity_pct', flatIdx(yr, mni))"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillFundingFrom('equity_pct', flatIdx(yr, mni))"
                            class="text-indigo-400 font-bold" style="font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 text-white font-medium">Bank Debt (%)</td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`bk-${yr}-${mn}`" class="px-1 py-1.5 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="1" min="0" max="100"
                              v-model.number="funding.bank_pct[flatIdx(yr, mni)]"
                              @change="syncFunding('bank_pct', flatIdx(yr, mni))"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillFundingFrom('bank_pct', flatIdx(yr, mni))"
                            class="text-indigo-400 font-bold" style="font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 font-medium" style="color:var(--amber-ink);">ODA / Dev Finance (%)</td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`od-${yr}-${mn}`" class="px-1 py-1.5 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="1" min="0" max="100"
                              v-model.number="funding.oda_pct[flatIdx(yr, mni)]"
                              @change="syncFunding('oda_pct', flatIdx(yr, mni))"
                              class="cell-input w-12 text-center" style="border-color:color-mix(in srgb, var(--amber-ink) 35%, var(--line));" @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillFundingFrom('oda_pct', flatIdx(yr, mni))"
                            class="font-bold" style="color:var(--amber-ink); font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 text-white font-medium">Bank Lending Rate (% pa)</td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`br-${yr}-${mn}`" class="px-1 py-1.5 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0" max="50"
                              v-model.number="funding.bank_rate[flatIdx(yr, mni)]"
                              class="cell-input w-12 text-center" @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillFundingFrom('bank_rate', flatIdx(yr, mni))"
                            class="text-indigo-400 font-bold" style="font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                  <tr style="background:var(--surface-2);">
                    <td class="px-3 py-2 font-medium" style="color:var(--amber-ink);">ODA Lending Rate (% pa)</td>
                    <template v-for="(yr, yri) in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`or-${yr}-${mn}`" class="px-1 py-1.5 text-center">
                        <div class="flex flex-col items-center gap-0.5">
                          <div class="inline-flex items-center gap-0.5">
                            <input type="number" step="0.01" min="0" max="30"
                              v-model.number="funding.oda_rate[flatIdx(yr, mni)]"
                              class="cell-input w-12 text-center" style="border-color:color-mix(in srgb, var(--amber-ink) 35%, var(--line));" @focus="$event.target.select()" />
                            <span class="text-white">%</span>
                          </div>
                          <button @click="fillFundingFrom('oda_rate', flatIdx(yr, mni))"
                            class="font-bold" style="color:var(--amber-ink); font-size:0.9rem;">•••</button>
                        </div>
                      </td>
                    </template>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- SECTION 5 — Purchase Results -->
          <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
            style="background:var(--card); border:1px solid #6366f1;">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Sukuk Purchase Projection By Month</p>
                <p class="text-xs text-white mt-0.5">Calculated results — Income Statement, Balance Sheet, and Cash Flow items.</p>
              </div>
              <button @click="sections.results = !sections.results"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
                {{ sections.results ? 'Hide' : 'Show' }}
              </button>
            </div>
            <div v-show="sections.results" class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:900px;">
                <thead>
                  <tr style="background:var(--surface-2);">
                    <th class="text-left px-3 py-2 font-semibold sticky left-0 z-10 w-64"
                      style="background:var(--surface-2); color:var(--blue-ink);">Item</th>
                    <th v-for="r in results" :key="r.month"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[80px]">
                      {{ r.month?.slice(0,7) }}
                    </th>
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:100px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                      Total
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="metric in resultMetrics" :key="metric.key"
                    :style="metric.style || (resultMetrics.indexOf(metric) % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')">
                    <td class="px-3 py-2 sticky left-0 z-10 font-medium"
                      :style="(resultMetrics.indexOf(metric) % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);') + '; color:' + (metric.color || '#e2e8f0') + ';'">
                      {{ metric.label }}
                      <span v-if="metric.note" class="text-xs ml-1 font-normal opacity-60">{{ metric.note }}</span>
                    </td>
                    <td v-for="r in results" :key="r.month"
                      class="px-2 py-2 text-center font-normal"
                      :style="'color:' + (metric.color || '#e2e8f0') + ';'">
                      {{ metric.format === 'count' ? (r[metric.key] ?? '—') : fmtNum(r[metric.key]) }}
                    </td>
                    <td class="px-2 py-2 text-center font-normal"
                      style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));"
                      :style="'color:' + (metric.totalColor || metric.color || '#f59e0b') + ';'">
                      {{ metric.format === 'count'
                          ? Math.round(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0) / results.length)
                          : fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
          <div v-else-if="rows.length > 0"
            class="rounded-xl px-6 py-10 text-center"
            style="background:var(--card); border:1px dashed var(--line);">
            <p class="text-white text-sm">Save your rows first, then click <strong class="text-white">Calculate</strong> to see the Sukuk Purchase Projection.</p>
          </div>

        </template><!-- end purchase tab -->

        <!-- ══════════════════════════════════════════════════════════════════
             TAB 2 — ISSUED SUKUK
        ═══════════════════════════════════════════════════════════════════ -->
        <template v-else>

          <!-- INFO BANNER -->
          <div class="rounded-xl px-5 py-4 text-sm"
            style="background:rgba(124,58,237,0.08); border:1px solid rgba(124,58,237,0.3); color:var(--k4);">
            <strong>📤 Issued Sukuk</strong> — Model tranches the company raises from investors.
            Distribution payments are a <strong>cost</strong> (P&L), outstanding balance is a
            <strong>liability</strong> (B/S), and proceeds from issuance are a
            <strong>financing inflow</strong> (CF).
          </div>

          <!-- SECTION 1 — Issuance Configuration -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid #7c3aed;">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">Issued Sukuk Tranche Configuration</p>
                <p class="text-xs text-white mt-0.5">Each row = one Sukuk tranche the company issues to investors.</p>
              </div>
              <button @click="addIssuanceRow"
                class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
                style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); border:1px solid #7c3aed; color:var(--k4);">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add Tranche
              </button>
            </div>

            <div class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:1400px;">
                <thead>
                  <tr style="background:color-mix(in srgb, var(--k4) 14%, var(--card));">
                    <th class="w-7 px-2 py-2 text-purple-300">#</th>
                    <th class="px-2 py-2 text-left text-purple-300 font-semibold" style="min-width:130px;">Tranche Name</th>
                    <th class="px-2 py-2 text-left text-purple-300 font-semibold" style="min-width:110px;">Structure</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:80px;">Rate Type</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:75px;">Fixed Rate<br>(% pa)</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:75px;">CBE Margin<br>(% pa)</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:85px;">Repayment</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:70px;">Tenor<br>(Months)</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:90px;">Dist.<br>Frequency</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:75px;">Issue Price<br>(%par)</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:90px;">Issuance Cost<br>(EGP)</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:85px;">Use of<br>Proceeds</th>
                    <th class="px-2 py-2 text-center text-purple-300 font-semibold" style="min-width:75px;">Currency</th>
                    <th class="px-2 py-2 text-right text-purple-300 font-semibold" style="min-width:110px;">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in issuanceRows" :key="row._id"
                    :style="ri % 2 === 0 ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card));' : 'background:color-mix(in srgb, var(--k4) 14%, var(--card));'">

                    <td class="px-2 py-2 text-center">
                      <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                        style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); color:var(--k4);">{{ ri + 1 }}</span>
                    </td>

                    <td class="px-2 py-2">
                      <input type="text" v-model="row.tranche_name"
                        class="cell-input-purple w-full" placeholder="e.g. Series A 2026" />
                    </td>

                    <td class="px-2 py-2">
                      <select v-model="row.sukuk_structure" class="cell-select-purple w-full">
                        <option value="ijara">Ijara</option>
                        <option value="murabaha">Murabaha</option>
                        <option value="musharaka">Musharaka</option>
                        <option value="wakala">Wakala</option>
                      </select>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <select v-model="row.rate_type" class="cell-select-purple">
                        <option value="fixed">Fixed</option>
                        <option value="variable">Variable (CBE)</option>
                      </select>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" step="0.01" min="0" max="50"
                          v-model.number="row.distribution_rate"
                          :disabled="row.rate_type === 'variable'"
                          class="cell-input-purple w-14 text-center disabled:opacity-40"
                          @focus="$event.target.select()" />
                        <span class="text-white">%</span>
                      </div>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" step="0.01" min="0" max="20"
                          v-model.number="row.margin_over_cbe"
                          :disabled="row.rate_type === 'fixed'"
                          class="cell-input-purple w-14 text-center disabled:opacity-40"
                          @focus="$event.target.select()" />
                        <span class="text-white">%</span>
                      </div>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <select v-model="row.repayment_type" class="cell-select-purple">
                        <option value="bullet">Bullet</option>
                        <option value="amortising">Amortising</option>
                      </select>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                        class="cell-input-purple w-14 text-center" @focus="$event.target.select()" />
                    </td>

                    <td class="px-2 py-2 text-center">
                      <select v-model="row.distribution_frequency" class="cell-select-purple">
                        <option value="monthly">Monthly</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="semi_annual">Semi-Annual</option>
                        <option value="annual">Annual</option>
                        <option value="at_maturity">At Maturity</option>
                      </select>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <div class="inline-flex items-center gap-0.5">
                        <input type="number" step="0.01" min="50" max="150"
                          v-model.number="row.issue_price_pct"
                          class="cell-input-purple w-14 text-center" @focus="$event.target.select()" />
                        <span class="text-white">%</span>
                      </div>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <input type="text"
                        :value="fmtNum(row.issuance_cost)"
                        @focus="e => { e.target.value = row.issuance_cost || ''; e.target.select() }"
                        @blur="e => { row.issuance_cost = parseFloat(String(e.target.value).replace(/,/g,'')) || 0; e.target.value = fmtNum(row.issuance_cost) }"
                        class="cell-input-purple w-24 text-right" placeholder="0" />
                    </td>

                    <td class="px-2 py-2 text-center">
                      <select v-model="row.funding_use" class="cell-select-purple">
                        <option value="lending_portfolio">Lending Portfolio</option>
                        <option value="general_cash">General Cash</option>
                      </select>
                    </td>

                    <td class="px-2 py-2 text-center">
                      <select v-model="row.currency" class="cell-select-purple">
                        <option value="EGP">EGP</option>
                        <option value="USD">USD</option>
                        <option value="EUR">EUR</option>
                        <option value="SAR">SAR</option>
                      </select>
                    </td>

                    <td class="px-2 py-2 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <button @click="openIssuanceReport(row)"
                          class="text-xs px-2 py-1 rounded font-semibold"
                          style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); border:1px solid #7c3aed; color:var(--k4);">
                          Schedule ▾
                        </button>
                        <button @click="removeIssuanceRow(ri)"
                          class="text-xs px-2 py-1 rounded"
                          style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                          ✕
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
              <div v-if="issuanceRows.length === 0" class="text-center py-10 text-white">
                No tranches added yet. Click <strong style="color:var(--k4);">Add Tranche</strong> to begin.
              </div>
            </div>
          </div>

          <!-- SECTION 2 — Monthly Issuance Amounts -->
          <div id="sukuk-issuance-monthly" class="rounded-xl overflow-hidden"
            style="background:var(--card); border:1px solid #7c3aed;">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">
                  Monthly Issuance Amounts (Face Value EGP)
                </p>
                <p class="text-xs text-white mt-0.5">
                  Face value raised from investors each month per tranche.
                  Use <strong class="text-purple-300">•••</strong> to repeat across the rest of the year.
                </p>
              </div>
            </div>
            <div class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:1000px;">
                <thead>
                  <tr style="background:color-mix(in srgb, var(--k4) 14%, var(--card));">
                    <th class="text-left px-3 py-2 font-semibold sticky left-0 z-10"
                      style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); min-width:200px; color:var(--k4);">Issued Tranche</th>
                    <template v-for="yr in studyYears" :key="yr">
                      <th v-for="{ mn } in monthsOf(yr)" :key="`ih-${yr}-${mn}`"
                        class="text-center px-1 py-2 font-semibold"
                        style="min-width:110px; color:var(--k4);">
                        {{ calMonth(yr, mn).name }}<br><span style="color:var(--mute); font-weight:400;">{{ calMonth(yr, mn).year }}</span>
                      </th>
                      <th class="text-center px-2 py-2 font-semibold"
                        style="min-width:100px; color:var(--green-ink); background:var(--green-soft); border-left:1px solid var(--line);">
                        {{ yr }}<br><span class="font-normal" style="color:var(--green-ink);">Total</span>
                      </th>
                    </template>
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:110px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                      Grand<br><span class="font-normal" style="color:var(--amber-ink);">Total</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in issuanceRows" :key="row._id"
                    :style="ri % 2 === 0 ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card));' : 'background:color-mix(in srgb, var(--k4) 14%, var(--card));'">
                    <td class="px-2 py-3 text-left font-medium sticky left-0 z-10"
                      style="min-width:200px; vertical-align:middle;"
                      :style="ri % 2 === 0 ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card));' : 'background:color-mix(in srgb, var(--k4) 14%, var(--card));'">
                      <div class="flex items-start gap-2">
                        <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold flex-shrink-0 mt-0.5"
                          style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); color:var(--k4);">{{ ri + 1 }}</span>
                        <div class="text-xs leading-tight">
                          <p class="font-semibold" style="color:var(--ink);">{{ row.tranche_name || 'Unnamed Tranche' }}</p>
                          <p class="text-white">{{ sukukStructureLabel(row.sukuk_structure) }} ·
                            {{ row.rate_type === 'fixed' ? row.distribution_rate + '% pa' : 'CBE+' + row.margin_over_cbe + '%' }}
                          </p>
                          <p class="text-white">{{ row.repayment_type }} · {{ row.tenor_months }}M</p>
                        </div>
                      </div>
                    </td>
                    <template v-for="yr in studyYears" :key="yr">
                      <td v-for="{ mn, mni } in monthsOf(yr)" :key="`ic-${ri}-${yr}-${mn}`"
                        class="px-1 py-2 text-center align-top">
                        <div class="flex flex-col items-center gap-1">
                          <!-- nothing is issued before the operation start (round 3, as the purchase tab) -->
                          <input type="text"
                            :value="getIssuanceAmtDisplay(ri, yr, mni)"
                            :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                            @focus="onIssuanceAmtFocus($event, ri, yr, mni)"
                            @blur="onIssuanceAmtBlur($event, ri, yr, mni)"
                            @keydown.enter="$event.target.blur()"
                            class="amt-input-purple" placeholder="0" />
                          <button v-if="!beforeOperation(yr, mni)" @click="repeatIssuanceInYear(ri, yr, mni)"
                            class="font-bold" style="color:var(--k4); font-size:1rem; line-height:1.2;"
                            title="Repeat this value for the rest of the year">
                            •••
                          </button>
                        </div>
                      </td>
                      <td class="px-2 py-2 text-center font-normal "
                        style="background:var(--green-soft); border-left:1px solid var(--line); color:var(--green-ink); vertical-align:middle;">
                        {{ fmtNum(issuanceYearTotal(ri, yr)) }}
                      </td>
                    </template>
                    <td class="px-2 py-2 text-center font-normal "
                      style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line)); color:var(--amber-ink); vertical-align:middle;">
                      {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- SECTION 3 — Issuance Results -->
          <div v-if="issuanceResults.length > 0" class="rounded-xl overflow-hidden"
            style="background:var(--card); border:1px solid #7c3aed;">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">Sukuk Issuance Projection By Month</p>
                <p class="text-xs text-white mt-0.5">Calculated results — P&L cost, B/S liability, and CF financing items.</p>
              </div>
              <button @click="sections.issuanceResults = !sections.issuanceResults"
                class="text-xs px-3 py-1.5 rounded-lg"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
                {{ sections.issuanceResults ? 'Hide' : 'Show' }}
              </button>
            </div>
            <div v-show="sections.issuanceResults" class="p-4 overflow-x-auto">
              <table class="w-full text-xs" style="min-width:900px;">
                <thead>
                  <tr style="background:color-mix(in srgb, var(--k4) 14%, var(--card));">
                    <th class="text-left px-3 py-2 font-semibold sticky left-0 z-10 w-72"
                      style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); color:var(--k4);">Item</th>
                    <th v-for="r in issuanceResults" :key="r.month"
                      class="text-center px-1 py-2 font-semibold min-w-[80px]"
                      style="color:var(--k4);">
                      {{ r.month?.slice(0,7) }}
                    </th>
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:100px; color:var(--amber-ink); background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
                      Total
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="metric in issuanceResultMetrics" :key="metric.key"
                    :style="metric.style || (issuanceResultMetrics.indexOf(metric) % 2 === 0 ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card));' : 'background:color-mix(in srgb, var(--k4) 14%, var(--card));')">
                    <td class="px-3 py-2 sticky left-0 z-10 font-medium"
                      :style="(issuanceResultMetrics.indexOf(metric) % 2 === 0 ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card));' : 'background:color-mix(in srgb, var(--k4) 14%, var(--card));')
                              + '; color:' + (metric.color || '#e2e8f0') + ';'">
                      <span v-if="metric.section" class="text-xs font-bold uppercase tracking-widest opacity-60">
                        — {{ metric.label }}
                      </span>
                      <template v-else>
                        {{ metric.label }}
                        <span v-if="metric.note" class="text-xs ml-1 font-normal opacity-60">{{ metric.note }}</span>
                      </template>
                    </td>
                    <template v-if="!metric.section">
                      <td v-for="r in issuanceResults" :key="r.month"
                        class="px-2 py-2 text-center font-normal"
                        :style="'color:' + (metric.color || '#e2e8f0') + ';'">
                        {{ metric.format === 'count' ? (r[metric.key] ?? '—') : fmtNum(r[metric.key]) }}
                      </td>
                      <td class="px-2 py-2 text-center font-normal "
                        style="background:var(--card); border-left:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));"
                        :style="'color:' + (metric.totalColor || metric.color || '#f59e0b') + ';'">
                        {{ metric.format === 'count'
                            ? Math.round(issuanceResults.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0) / issuanceResults.length)
                            : fmtNum(issuanceResults.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                      </td>
                    </template>
                    <template v-else>
                      <td :colspan="issuanceResults.length + 1" style="background:var(--card);"></td>
                    </template>
                  </tr>
                </tbody>
              </table>
              <!-- Accounting note -->
              <div class="mt-4 rounded-lg px-4 py-3 text-xs"
                style="background:rgba(124,58,237,0.08); border:1px solid rgba(124,58,237,0.2); color:var(--k4);">
                <strong>📋 Accounting Note:</strong>
                <strong>P&L</strong>: Distribution Cost + Premium/Discount Amortisation + Issuance Cost = Net Financing Cost (expense).
                <strong>B/S</strong>: Outstanding Liability = total face value raised minus principal repaid to date. Accrued Distribution = unpaid distribution (B/S liability).
                <strong>CF (Financing)</strong>: Proceeds Received (inflow ↑) · Distribution Paid (outflow ↓) · Principal Repaid (outflow ↓) · Issuance Cost Cash (outflow ↓).
              </div>
            </div>
          </div>
          <div v-else-if="issuanceRows.length > 0"
            class="rounded-xl px-6 py-10 text-center"
            style="background:var(--card); border:1px dashed var(--line);">
            <p class="text-white text-sm">Save your rows first, then click <strong class="text-purple-300">Calculate</strong> to see the Sukuk Issuance Projection.</p>
          </div>

        </template><!-- end issuance tab -->

      </div><!-- /body -->

      <!-- ══ ISSUANCE SCHEDULE REPORT SLIDE-OVER ═════════════════════════════ -->
      <transition name="slide">
        <div v-if="issuanceReportOpen" class="fixed inset-0 flex justify-end"
          style="background:rgba(0,0,0,0.6); z-index:9999;" @click.self="issuanceReportOpen = false">
          <div class="h-full w-full max-w-3xl flex flex-col" style="background:var(--card); border-left:1px solid #7c3aed;">

            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">Issuance Schedule Report</p>
                <p class="text-sm font-bold text-white mt-0.5">{{ reportTrancheName }}</p>
              </div>
              <div class="flex items-center gap-3">
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/sukuk/issuance-report/export`"
                  target="_blank"
                  class="text-xs px-3 py-1.5 rounded-lg font-semibold"
                  style="background:color-mix(in srgb, var(--k4) 14%, var(--card)); border:1px solid #7c3aed; color:var(--k4);">
                  Export XLSX
                </a>
                <button @click="issuanceReportOpen = false" class="text-white hover:text-white">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <div class="flex-1 overflow-y-auto px-6 pt-5 pb-6">
              <div v-if="reportLoading" class="text-center py-12 text-white">Loading schedule…</div>
              <div v-else-if="reportRows.length === 0" class="text-center py-12 text-white">
                No schedule data. Calculate issuance first.
              </div>
              <div v-else class="overflow-x-auto">
                <table class="w-full text-xs" style="min-width:800px;">
                  <thead>
                    <tr style="background:color-mix(in srgb, var(--k4) 14%, var(--card));">
                      <th class="text-left px-3 py-2 text-purple-300 font-semibold" style="min-width:80px;">Date</th>
                      <th class="text-left px-3 py-2 text-purple-300 font-semibold" style="min-width:70px;">Type</th>
                      <th class="text-right px-3 py-2 text-purple-300 font-semibold" style="min-width:100px;">Opening Bal</th>
                      <th class="text-right px-3 py-2 text-purple-300 font-semibold" style="min-width:100px;">Proceeds</th>
                      <th class="text-right px-3 py-2 text-purple-300 font-semibold" style="min-width:100px;">Dist. Cost</th>
                      <th class="text-right px-3 py-2 text-purple-300 font-semibold" style="min-width:100px;">Principal</th>
                      <th class="text-right px-3 py-2 text-purple-300 font-semibold" style="min-width:90px;">Prem/Disc</th>
                      <th class="text-right px-3 py-2 text-purple-300 font-semibold" style="min-width:100px;">Closing Bal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(r, ri) in reportRows" :key="ri"
                      :style="r.row_type === 'issuance' ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card)); font-weight:600;'
                             : r.row_type === 'maturity' ? 'background:var(--card);'
                             : r.row_type === 'payment'  ? 'background:var(--surface-2);'
                             : (ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);')">
                      <td class="px-3 py-2" :style="'color:' + rowTypeColor(r.row_type) + ';'">
                        {{ r.date?.slice(0,7) }}
                      </td>
                      <td class="px-3 py-2">
                        <span class="px-1.5 py-0.5 rounded text-xs font-semibold"
                          :style="rowTypeBadge(r.row_type)">
                          {{ r.row_type }}
                        </span>
                      </td>
                      <td class="px-3 py-2 text-right font-normal text-slate-300">{{ fmtNum(r.opening_balance) }}</td>
                      <td class="px-3 py-2 text-right font-normal" style="color:var(--green-ink);">
                        {{ r.proceeds > 0 ? fmtNum(r.proceeds) : '—' }}
                      </td>
                      <td class="px-3 py-2 text-right font-normal" style="color:var(--red-ink);">
                        {{ r.distribution_cost > 0 ? fmtNum(r.distribution_cost) : '—' }}
                      </td>
                      <td class="px-3 py-2 text-right font-normal" style="color:var(--amber-ink);">
                        {{ r.principal_repaid > 0 ? fmtNum(r.principal_repaid) : '—' }}
                      </td>
                      <td class="px-3 py-2 text-right font-normal text-white">
                        {{ fmtNum(r.prem_disc_amort) }}
                      </td>
                      <td class="px-3 py-2 text-right font-normal text-white font-semibold">{{ fmtNum(r.closing_balance) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </transition>

      <!-- ══ WRITE-UP SLIDE PANEL ══════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="writeupOpen" class="fixed inset-0 flex justify-end"
          style="background:rgba(0,0,0,0.5); z-index:9999;" @click.self="writeupOpen = false">
          <div class="h-full w-full max-w-lg flex flex-col" style="background:var(--card); border-left:1px solid var(--line);">
            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Write-up</p>
                <p class="text-sm font-bold text-white mt-0.5">Sukuk Projection</p>
              </div>
              <button @click="writeupOpen = false" class="text-white hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>
            <div class="px-6 pt-5 pb-3 overflow-y-auto flex-1">
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--blue-ink);">Narrative Notes</p>
              <textarea v-model="writeupText" rows="10"
                placeholder="Add commentary about the Sukuk portfolio strategy, issuance rationale, credit quality, Sharia compliance approach…"
                class="w-full rounded-lg px-3 py-2 text-sm resize-y"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink); outline:none;">
              </textarea>
            </div>
            <div class="px-6 py-4" style="border-top:1px solid var(--line);">
              <button @click="writeupOpen = false"
                class="w-full text-white text-sm font-semibold py-2 rounded-lg"
                style="background:#4f46e5;">Done</button>
            </div>
          </div>
        </div>
      </transition>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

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

// ── Flash ─────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(message, type = 'success') {
  flash.value = { message, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Active tab ─────────────────────────────────────────────────────────────────
const activeTab = ref('purchase') // 'purchase' | 'issuance'

// ── Status badges (per section key) ───────────────────────────────────────────
function statusBadgeClass(key) {
  const s = props.sectionStatuses?.[key]
  if (!s)                                        return 'bg-slate-700 text-white'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation)                     return 'bg-amber-900 text-amber-300'
  if (s.is_saved)                                return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-white'
}
function statusLabel(key) {
  const s = props.sectionStatuses?.[key]
  if (!s)                                        return 'Not Started'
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
function removeRow(i)  { rows.value.splice(i, 1) }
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
function removeIssuanceRow(i)  { issuanceRows.value.splice(i, 1) }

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

const resultMetrics = [
  { key: 'new_investments',       label: 'New Sukuk Purchases',          color: '#e2e8f0', note: '(Cash → B/S Asset)' },
  { key: 'outstanding_portfolio', label: 'Outstanding Sukuk Portfolio',  color: '#a5b4fc', note: '(B/S Asset)' },
  { key: 'distribution_income',   label: 'Distribution Income',          color: '#34d399', note: '(P&L Revenue)' },
  { key: 'accrued_distribution',  label: 'Accrued Distribution',         color: '#fbbf24', note: '(B/S Asset — receivable)' },
  { key: 'premium_amortisation',  label: 'Premium / Discount Amort.',    color: '#94a3b8', note: '(P&L adj)' },
  { key: 'ecl_provision',         label: 'ECL Provision',                color: '#f87171', note: '(P&L Cost)', style: 'background:#1a0a0a;' },
  { key: 'custody_fee_cost',      label: 'Custody / Management Fee',     color: '#fbbf24', note: '(P&L Cost)', style: 'background:#1a1400;' },
  { key: 'bank_funding_cost',     label: 'Bank Funding Cost',            color: '#f87171', note: '(P&L)' },
  { key: 'oda_funding_cost',      label: 'ODA Funding Cost',             color: '#fbbf24', note: '(P&L)', style: 'background:#1a1400;' },
  { key: 'net_investment_income', label: 'Net Investment Income',        color: '#34d399', note: '(Distribution − ECL − Custody − Funding)', style: 'background:#0a1f0a; border-top:1px solid #166534;' },
  { key: 'cash_received',         label: 'Cash Distributions Received',  color: '#60a5fa', note: '(CF — Operating Inflow)' },
  { key: 'principal_matured',     label: 'Principal Maturities',         color: '#93c5fd', note: '(CF — Investing Inflow)' },
  { key: 'active_tranches',       label: 'Active Tranches (count)',       color: '#94a3b8', format: 'count' },
]

const issuanceResultMetrics = [
  { key: null, label: 'Balance Sheet — Liabilities', color: '#64748b', section: true },
  { key: 'new_issuances',          label: 'New Issuances (Face Value)',     color: '#e2e8f0', note: '(B/S Liability increase)' },
  { key: 'outstanding_liability',  label: 'Outstanding Sukuk Liability',   color: '#c4b5fd', note: '(B/S Liability — net of repayments)' },
  { key: 'accrued_distribution',   label: 'Accrued Distribution (Liability)', color: '#fbbf24', note: '(B/S Liability — unpaid)' },

  { key: null, label: 'Income Statement — Costs', color: '#64748b', section: true },
  { key: 'distribution_cost',      label: 'Distribution Cost',             color: '#f87171', note: '(P&L — financing expense)', style: 'background:#1a0a0a;' },
  { key: 'prem_disc_amortisation', label: 'Premium / Discount Amort.',     color: '#94a3b8', note: '(P&L adj — straight-line)' },
  { key: 'issuance_cost_expense',  label: 'Issuance Cost (Expensed)',       color: '#fbbf24', note: '(P&L — one-time)', style: 'background:#1a1400;' },
  { key: 'net_financing_cost',     label: 'Net Financing Cost',            color: '#f87171', note: '(Dist Cost + Prem/Disc + Issuance Cost)', style: 'background:#1a0a0a; border-top:1px solid #7f1d1d;' },

  { key: null, label: 'Cash Flow — Financing', color: '#64748b', section: true },
  { key: 'proceeds_received',      label: 'Proceeds Received',             color: '#34d399', note: '(CF Inflow ↑ — cash raised)' },
  { key: 'distribution_paid',      label: 'Distribution Paid to Investors',color: '#f87171', note: '(CF Outflow ↓ — on payment dates)', style: 'background:#1a0a0a;' },
  { key: 'principal_repaid',       label: 'Principal Repaid',              color: '#f59e0b', note: '(CF Outflow ↓ — at maturity/schedule)', style: 'background:#1a1400;' },
  { key: 'issuance_cost_cash',     label: 'Issuance Cost (Cash)',          color: '#f87171', note: '(CF Outflow ↓ — month of issuance)', style: 'background:#1a0a0a;' },

  { key: 'active_tranches',        label: 'Active Tranches (count)',       color: '#94a3b8', format: 'count' },
]

// ── Issuance schedule report ──────────────────────────────────────────────────
const issuanceReportOpen = ref(false)
const reportLoading      = ref(false)
const reportRows         = ref([])
const reportTrancheName  = ref('')

async function openIssuanceReport(row) {
  reportTrancheName.value  = row.tranche_name || 'All Tranches'
  issuanceReportOpen.value = true
  reportLoading.value      = true
  reportRows.value         = []

  try {
    const trancheId = row.id ?? 0
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/issuance-report`
              + (trancheId > 0 ? `?tranche_id=${trancheId}` : '')
    const resp = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    const data = await resp.json()
    reportRows.value = data.rows ?? []
  } catch (e) {
    showFlash('Failed to load schedule report.', 'error')
  } finally {
    reportLoading.value = false
  }
}

function rowTypeColor(t) {
  return { issuance: '#c4b5fd', payment: '#60a5fa', maturity: '#f59e0b', accrual: '#94a3b8' }[t] ?? '#94a3b8'
}
function rowTypeBadge(t) {
  const map = {
    issuance: 'background:#2e1065; color:#c4b5fd; border:1px solid #7c3aed;',
    payment:  'background:#0c1a2e; color:#60a5fa; border:1px solid #1d4ed8;',
    maturity: 'background:#1a1400; color:#f59e0b; border:1px solid #78350f;',
    accrual:  'background:#0C1829; color:#94a3b8; border:1px solid #334155;',
  }
  return map[t] ?? map.accrual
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
      onSuccess: () => { saving.value = false; showFlash('Sukuk purchase rows saved.') },
      onError:   (errors) => { saving.value = false; showFlash(firstError(errors) ?? 'Save failed.', 'error') },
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
      onSuccess: () => { calculating.value = false; showFlash('Purchase projection calculated.') },
      onError:   (errors) => { calculating.value = false; showFlash(firstError(errors) ?? 'Calculation failed.', 'error') },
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
      onSuccess: () => { savingIssuance.value = false; showFlash('Sukuk issuance rows saved.') },
      onError:   (errors) => { savingIssuance.value = false; showFlash(firstError(errors) ?? 'Save failed.', 'error') },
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
      onSuccess: () => { calculatingIssuance.value = false; showFlash('Issuance projection calculated.') },
      onError:   (errors) => { calculatingIssuance.value = false; showFlash(firstError(errors) ?? 'Calculation failed.', 'error') },
      onFinish:  () => { calculatingIssuance.value = false },
    }
  )
}

// ── Save & Next ───────────────────────────────────────────────────────────────
const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  // Save whichever tab is active, then navigate
  const url     = activeTab.value === 'purchase'
    ? `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk`
    : `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/sukuk/save-issuance`
  const payload = activeTab.value === 'purchase' ? buildPayload() : buildIssuancePayload()

  router.post(url, payload, {
    preserveScroll: true,
    onSuccess: () => {
      savingAndNext.value = false
      router.visit(nextStream.value.url)
    },
    onError: (errors) => {
      savingAndNext.value = false
      showFlash(firstError(errors) ?? 'Save failed — please try again.', 'error')
    },
    onFinish: () => { savingAndNext.value = false },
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
/* ── Purchase tab cell styles ─────────────────────────────────────────────── */
.cell-select {
  background: var(--blue-soft); border: 1px solid #4338ca; color: var(--ink);
  border-radius: 6px; padding: 3px 6px; font-size: 0.7rem; outline: none; cursor: pointer;
}
.cell-select:focus    { border-color: #6366f1; }
.cell-select:disabled { opacity: 0.35; cursor: not-allowed; }

.cell-input {
  background: var(--blue-soft); border: 1px solid #4338ca; color: var(--ink);
  border-radius: 6px; padding: 3px 6px; font-size: 0.7rem; outline: none;
}
.cell-input:focus    { border-color: #6366f1; }
.cell-input:disabled { opacity: 0.35; cursor: not-allowed; }

.amt-input {
  background: var(--blue-soft); border: 1px solid #4338ca; color: var(--ink);
  border-radius: 6px; padding: 4px 6px; font-size: 0.72rem; outline: none;
  text-align: right; width: 88px; transition: width 0.15s ease, border-color 0.15s ease;
  -moz-appearance: textfield;
}
.amt-input:focus { border-color: #6366f1; width: 130px; }
.amt-input::placeholder { color: var(--faint); }
.amt-input::-webkit-outer-spin-button,
.amt-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

/* ── Issuance tab cell styles (purple theme) ──────────────────────────────── */
.cell-select-purple {
  background: color-mix(in srgb, var(--k4) 14%, var(--card)); border: 1px solid #7c3aed; color: var(--ink);
  border-radius: 6px; padding: 3px 6px; font-size: 0.7rem; outline: none; cursor: pointer;
}
.cell-select-purple:focus    { border-color: #a78bfa; }
.cell-select-purple:disabled { opacity: 0.35; cursor: not-allowed; }
.cell-select-purple option   { background: color-mix(in srgb, var(--k4) 14%, var(--card)); color: var(--ink); }

.cell-input-purple {
  background: color-mix(in srgb, var(--k4) 14%, var(--card)); border: 1px solid #7c3aed; color: var(--ink);
  border-radius: 6px; padding: 3px 6px; font-size: 0.7rem; outline: none;
}
.cell-input-purple:focus    { border-color: #a78bfa; }
.cell-input-purple:disabled { opacity: 0.35; cursor: not-allowed; }

.amt-input-purple {
  background: color-mix(in srgb, var(--k4) 14%, var(--card)); border: 1px solid #7c3aed; color: var(--ink);
  border-radius: 6px; padding: 4px 6px; font-size: 0.72rem; outline: none;
  text-align: right; width: 88px; transition: width 0.15s ease, border-color 0.15s ease;
  -moz-appearance: textfield;
}
.amt-input-purple:focus { border-color: #a78bfa; width: 130px; }
.amt-input-purple::placeholder { color: var(--k4); }
.amt-input-purple::-webkit-outer-spin-button,
.amt-input-purple::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

/* ── Slide transition ─────────────────────────────────────────────────────── */
.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }

/* ── Spinner ──────────────────────────────────────────────────────────────── */
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; }
input[type="number"] { -moz-appearance: textfield; }
</style>