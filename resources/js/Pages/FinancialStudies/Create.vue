<template>
  <Head :title="study?.id ? `Edit Study — ${form.name}` : `New Financial Study — ${company.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar v-if="study?.id" :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="setup" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ── -->
      <div style="background:var(--bg); border-bottom:1px solid rgba(34, 211, 238, 0.5);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5">

          <!-- Back link -->
          <Link :href="`/companies/${company.id}/financial-studies`"
            class="flex items-center gap-2 text-sm text-white hover:text-cyan-400 transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Studies
          </Link>

          <!-- Title + action buttons -->
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <h1 class="text-2xl font-bold text-white">
                {{ study?.id ? 'Edit Study Setup' : 'New Study — Setup & Revenue Streams' }}
              </h1>
              <p class="text-sm mt-0.5" style="color:var(--mute);">
                {{ company.name }}
              </p>
            </div>
            <div class="flex items-center gap-3">
              <button type="button" @click="submitForm('save')" :disabled="processing"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg transition-colors disabled:opacity-50"
                style="background:var(--card); border:1px solid #3b82f6; color:var(--ink);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
                </svg>
                Save & Exit
              </button>
              <button type="button" @click="submitForm('next')" :disabled="processing"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ processing ? 'Saving…' : 'Save & Next →' }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ── FORM ── -->
      <form @submit.prevent>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-7 space-y-6">

          <!-- ═══════════════════════════════════════
               SECTION 1 — STUDY INFO
          ════════════════════════════════════════ -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid  var(--line);">
            <div class="px-6 py-4" style="border-bottom:1px solid var(--line);">
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--amber-ink);">Study Info</p>
            </div>
            <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">

              <!-- Study Name -->
              <div class="lg:col-span-2">
                <label class="field-label">Study Name <span class="text-red-400">*</span></label>
                <input v-model="form.name" type="text" placeholder="e.g. 5-Year Leasing Plan 2026–2030"
                  :class="inputClass(errors.name)" />
                <p v-if="errors.name" class="mt-1 text-xs text-red-400">{{ errors.name }}</p>
              </div>

              <!-- Study Currency -->
              <div>
                <label class="field-label">Study Currency <span class="text-red-400">*</span></label>
                <select v-model="form.study_currency" :class="inputClass(errors.study_currency)">
                  <option v-for="(label, code) in currencies" :key="code" :value="code">{{ label }}</option>
                </select>
                <p v-if="errors.study_currency" class="mt-1 text-xs text-red-400">{{ errors.study_currency }}</p>
              </div>

              <!-- Start Date -->
              <div>
                <label class="field-label">Study Start Date <span class="text-red-400">*</span></label>
                <input type="month" v-model="form.start_date" @change="recalcEndDate"
                  :class="inputClass(errors.start_date)" />
                <p v-if="errors.start_date" class="mt-1 text-xs text-red-400">{{ errors.start_date }}</p>
              </div>

              <!-- Duration -->
              <div>
                <label class="field-label">Duration (Years) <span class="text-red-400">*</span></label>

                <!-- Annual plan: locked to 1 year -->
                <div v-if="isAnnual"
                  class="w-full rounded-lg px-4 py-2.5 text-sm flex items-center gap-2"
                  style="background:var(--card); border:1px solid  var(--line); color:var(--mute); cursor:not-allowed;">
                  <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                  </svg>
                  1 year <span class="text-xs ml-1">(Annual Plan)</span>
                </div>

                <!-- Multi-year plan: full dropdown 2–20 -->
                <select v-else v-model="form.duration_years" @change="recalcEndDate"
                  :class="inputClass(errors.duration_years)">
                  <option value="">Select</option>
                  <option v-for="v in 19" :key="v+1" :value="v+1">{{ v+1 }} years</option>
                </select>

                <p v-if="errors.duration_years" class="mt-1 text-xs text-red-400">{{ errors.duration_years }}</p>
              </div>

              <!-- Operation Start (phase 6, as Vero): optional, inside the study -->
              <div>
                <label class="field-label">Operation Start <span class="text-xs font-normal normal-case" style="color:var(--mute);">(optional — empty = study start)</span></label>
                <input type="month" v-model="form.operation_start_date" data-test="operation-start"
                  :min="form.start_date || undefined" :class="inputClass(errors.operation_start_date)" />
                <p class="mt-1 text-xs" style="color:var(--mute);">Before it there is no minimum cash to hold, and assets bought before it depreciate from it.</p>
                <p v-if="errors.operation_start_date" class="mt-1 text-xs text-red-400">{{ errors.operation_start_date }}</p>
              </div>

              <!-- End Date (auto-calculated) -->
              <div>
                <label class="field-label">Study End Date <span class="text-xs font-normal normal-case" style="color:var(--mute);">(auto-calculated)</span></label>
                <input type="text" :value="computedEndDate || '—'" readonly
                  class="w-full rounded-lg px-4 py-2.5 text-sm cursor-not-allowed"
                  style="background:var(--card); border:1px solid  var(--line); color:var(--mute);" />
              </div>

            </div>
          </div>

          <!-- ═══════════════════════════════════════
               SECTION 2 — TAX & PAYROLL RATES
          ════════════════════════════════════════ -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid  var(--line);">
            <div class="px-6 py-4" style="border-bottom:1px solid var(--line);">
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--amber-ink);">Tax & Payroll Rates</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">These rates apply globally across all projections in this study.</p>
            </div>
            <div class="p-6 grid grid-cols-1 sm:grid-cols-3 gap-5">

              <!-- Corporate Tax -->
              <div>
                <label class="field-label">Corporate Tax Rate % <span class="text-red-400">*</span></label>
                <div class="relative">
                  <input type="number" step="0.01" min="0" max="100" v-model="form.corporate_tax_rate"
                    placeholder="22.5" :class="inputClass(errors.corporate_tax_rate)" />
                  <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm" style="color:var(--mute);">%</span>
                </div>
                <p v-if="errors.corporate_tax_rate" class="mt-1 text-xs text-red-400">{{ errors.corporate_tax_rate }}</p>
                <p class="mt-1 text-xs" style="color:var(--mute);">Egypt standard: 22.5%</p>
              </div>

              <!-- Salary Tax -->
              <div>
                <label class="field-label">Salary Tax Rate % <span class="text-red-400">*</span></label>
                <div class="relative">
                  <input type="number" step="0.01" min="0" max="100" v-model="form.salary_tax_rate"
                    placeholder="10" :class="inputClass(errors.salary_tax_rate)" />
                  <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm" style="color:var(--mute);">%</span>
                </div>
                <p v-if="errors.salary_tax_rate" class="mt-1 text-xs text-red-400">{{ errors.salary_tax_rate }}</p>
                <p class="mt-1 text-xs" style="color:var(--mute);">Avg effective payroll tax</p>
              </div>

              <!-- Social Insurance -->
              <div>
                <label class="field-label">Social Insurance Rate % <span class="text-red-400">*</span></label>
                <div class="relative">
                  <input type="number" step="0.01" min="0" max="100" v-model="form.social_insurance_rate"
                    placeholder="26" :class="inputClass(errors.social_insurance_rate)" />
                  <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm" style="color:var(--mute);">%</span>
                </div>
                <p v-if="errors.social_insurance_rate" class="mt-1 text-xs text-red-400">{{ errors.social_insurance_rate }}</p>
                <p class="mt-1 text-xs" style="color:var(--mute);">Employer contribution (Egypt ~26%)</p>
              </div>

            </div>
          </div>

          <!-- ═══════════════════════════════════════
               SECTION 3 — VALUATION MULTIPLIERS
               (only shown when duration > 2 years)
          ════════════════════════════════════════ -->
          <transition
            enter-active-class="transition-all duration-300 ease-out"
            enter-from-class="opacity-0 -translate-y-2"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition-all duration-200 ease-in"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 -translate-y-2">

            <div v-if="form.duration_years > 2"
              class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid  var(--line);">
              <div class="px-6 py-4 flex items-start justify-between gap-4" style="border-bottom:1px solid var(--line);">
                <div>
                  <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">Valuation Multipliers & Discount Rate</p>
                  <p class="text-xs mt-0.5" style="color:var(--mute);">Used to calculate terminal value and weighted valuation. Weights must sum to 100%.</p>
                </div>
                <!-- Weight sum indicator -->
                <div :class="[
                  'flex-shrink-0 text-xs font-bold px-3 py-1.5 rounded-lg',
                  weightsValid ? 'text-emerald-300' : 'text-amber-300'
                ]" :style="weightsValid ? 'background:rgba(16,185,129,0.15);border:1px solid rgba(16,185,129,0.3);' : 'background:rgba(245,158,11,0.15);border:1px solid rgba(245,158,11,0.3);'">
                  Weights: {{ totalWeight + dcfWeight }}% / 100%
                  <span class="font-normal opacity-75 ml-1">(DCF auto: {{ dcfWeight }}%)</span>
                </div>
              </div>

              <div class="p-6 space-y-5">

                <!-- Three multiplier rows -->
                <div v-for="m in multipliers" :key="m.key"
                  class="rounded-lg p-4 grid grid-cols-1 sm:grid-cols-3 gap-4 items-end"
                  style="background:var(--card); border:1px solid  var(--line);">

                  <!-- Label -->
                  <div class="sm:col-span-3 flex items-center gap-2">
                    <span class="text-sm font-semibold text-white">{{ m.label }}</span>
                    <span class="text-xs px-2 py-0.5 rounded-full" :style="m.badgeStyle">{{ m.badge }}</span>
                  </div>

                  <!-- Multiplier value -->
                  <div>
                    <label class="field-label">{{ m.multiplierLabel }} <span class="text-red-400">*</span></label>
                    <div class="relative">
                      <input type="number" step="0.1" min="0" v-model="form[m.key]"
                        :placeholder="m.placeholder"
                        :class="inputClass(errors[m.key])" />
                      <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">x</span>
                    </div>
                    <p v-if="errors[m.key]" class="mt-1 text-xs text-red-400">{{ errors[m.key] }}</p>
                  </div>

                  <!-- Weight -->
                  <div>
                    <label class="field-label">Weight % <span class="text-red-400">*</span></label>
                    <div class="relative">
                      <input type="number" step="1" min="0" max="100" v-model="form[m.weightKey]"
                        placeholder="33"
                        :class="inputClass(errors[m.weightKey])" />
                      <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">%</span>
                    </div>
                    <p v-if="errors[m.weightKey]" class="mt-1 text-xs text-red-400">{{ errors[m.weightKey] }}</p>
                  </div>

                  <!-- Hint -->
                  <div class="text-xs" style="color:var(--mute);">
                    <p>{{ m.hint }}</p>
                  </div>
                </div>

                <!-- Weights > 100 warning -->
                <div v-if="!weightsValid && totalWeight > 0"
                  class="flex items-center gap-2 rounded-lg px-4 py-3 text-xs"
                  style="background:rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.3); color:var(--amber-ink);">
                  ⚠️ Multiplier weights exceed 100%. Reduce them so DCF gets at least 0%.
                </div>

                <!-- Discount rate row -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 pt-2">
                  <div>
                    <label class="field-label">Cost of Equity % <span class="text-red-400">*</span></label>
                    <div class="relative">
                      <input type="number" step="0.1" min="0" max="100" v-model="form.cost_of_equity_pct"
                        placeholder="e.g. 20"
                        :class="inputClass(errors.cost_of_equity_pct)" />
                      <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">%</span>
                    </div>
                    <p v-if="errors.cost_of_equity_pct" class="mt-1 text-xs text-red-400">{{ errors.cost_of_equity_pct }}</p>
                    <p class="mt-1 text-xs" style="color:var(--mute);">Required return on equity (CAPM or investor hurdle rate)</p>
                  </div>

                  <!-- DCF Weight — auto-calculated -->
                  <div>
                    <label class="field-label">
                      DCF Weight %
                      <span class="ml-1 px-1.5 py-0.5 rounded text-xs font-normal normal-case"
                        style="background:rgba(99,102,241,0.2); border:1px solid rgba(99,102,241,0.4); color:var(--blue-ink);">auto</span>
                    </label>
                    <div class="relative">
                      <div class="w-full rounded-lg px-4 py-2.5 text-sm flex items-center justify-between"
                        :style="dcfWeight === 0
                          ? 'background:var(--card); border:1px solid #ef4444; color:var(--red-ink);'
                          : 'background:var(--card); border:1px solid #4f46e5; color:var(--blue-ink);'">
                        <span class="font-semibold text-base">{{ dcfWeight }}%</span>
                        <span class="text-xs opacity-60">= 100 − {{ totalWeight }}</span>
                      </div>
                    </div>
                    <p class="mt-1 text-xs" style="color:var(--mute);">Remainder after multiplier weights — used in Valuation Dashboard</p>
                  </div>

                  <div>
                    <label class="field-label">Perpetual Growth Rate % <span class="text-red-400">*</span></label>
                    <div class="relative">
                      <input type="number" step="0.1" min="0" max="15" v-model="form.perpetual_growth_rate_pct"
                        placeholder="e.g. 4"
                        :class="inputClass(errors.perpetual_growth_rate_pct)" />
                      <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs" style="color:var(--mute);">%</span>
                    </div>
                    <p v-if="errors.perpetual_growth_rate_pct" class="mt-1 text-xs text-red-400">{{ errors.perpetual_growth_rate_pct }}</p>
                    <p class="mt-1 text-xs" style="color:var(--mute);">Recommended 2.5% – 5% (terminal growth assumption)</p>
                  </div>
                </div>

              </div>
            </div>
          </transition>

          <!-- Info note when duration ≤ 2 years -->
          <div v-if="form.duration_years && form.duration_years <= 2"
            class="flex items-start gap-3 rounded-xl px-5 py-4"
            style="background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3);">
            <span class="text-lg flex-shrink-0">ℹ️</span>
            <p class="text-sm" style="color:var(--amber-ink);">
              <strong>Valuation Multipliers & Discount Rate</strong> are not applicable for studies of 1–2 years.
              Terminal Value and Weighted Valuation will be hidden in Results.
            </p>
          </div>

          <!-- ═══════════════════════════════════════
               SECTION 4 — REVENUE STREAMS
          ════════════════════════════════════════ -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid  var(--line);">
            <div class="px-6 py-4" style="border-bottom:1px solid var(--line);">
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--amber-ink);">Revenue Streams <span class="text-red-400">*</span></p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">Select all NBFS product types this study will project. At least one required.</p>
            </div>

            <div class="p-6">
              <p v-if="errors.revenue_streams" class="mb-4 text-xs text-red-400 flex items-center gap-1">
                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                {{ errors.revenue_streams }}
              </p>

              <!-- Non-microfinance streams (2-column grid) -->
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                <label v-for="stream in nonMicroStreams" :key="stream.key"
                  class="flex items-center gap-4 rounded-xl p-4 cursor-pointer transition-all"
                  :style="form.revenue_streams.includes(stream.key)
                    ? 'background:rgba(59,130,246,0.15); border:1px solid #3b82f6;'
                    : 'background:var(--card); border:1px solid  var(--line);'">
                  <input type="checkbox" v-model="form.revenue_streams" :value="stream.key"
                    class="w-4 h-4 rounded flex-shrink-0" style="accent-color:#facc15;" />
                  <div class="flex items-center gap-3 min-w-0">
                    <span class="text-xl flex-shrink-0">{{ stream.icon }}</span>
                    <div>
                      <p class="text-sm font-semibold text-white">{{ stream.label }}</p>
                      <p class="text-xs mt-0.5" style="color:var(--mute);">{{ stream.desc }}</p>
                    </div>
                  </div>
                </label>
              </div>

              <!-- Microfinance (special — full-width, expandable) -->
              <div class="rounded-xl overflow-hidden"
                :style="form.revenue_streams.includes('micro_finance')
                  ? 'border:1px solid #8b5cf6; background:rgba(139,92,246,0.08);'
                  : 'border:1px solid var(--line); background:var(--surface-2);'">

                <!-- Microfinance toggle row -->
                <label class="flex items-center gap-4 p-4 cursor-pointer">
                  <input type="checkbox" v-model="form.revenue_streams" value="micro_finance"
                    class="w-4 h-4 rounded flex-shrink-0" style="accent-color:#8b5cf6;" />
                  <div class="flex items-center gap-3 flex-1 min-w-0">
                    <span class="text-xl">🏘️</span>
                    <div>
                      <p class="text-sm font-semibold text-white">Microfinance</p>
                      <p class="text-xs mt-0.5" style="color:var(--mute);">Small loan products delivered through branch network</p>
                    </div>
                  </div>
                  <!-- Purple badge -->
                  <span v-if="form.revenue_streams.includes('micro_finance')"
                    class="flex-shrink-0 text-xs font-semibold px-2.5 py-1 rounded-full"
                    style="background:rgba(139,92,246,0.25); color:var(--k4); border:1px solid rgba(139,92,246,0.4);">
                    Selected
                  </span>
                </label>

                <!-- Microfinance options — show only when selected -->
                <transition
                  enter-active-class="transition-all duration-300 ease-out"
                  enter-from-class="opacity-0 max-h-0"
                  enter-to-class="opacity-100 max-h-[600px]"
                  leave-active-class="transition-all duration-200 ease-in"
                  leave-from-class="opacity-100 max-h-[600px]"
                  leave-to-class="opacity-0 max-h-0">

                  <div v-if="form.revenue_streams.includes('micro_finance')"
                    class="px-5 pb-5" style="border-top:1px solid rgba(139,92,246,0.3);">

                    <p class="text-xs font-semibold uppercase tracking-widest mt-4 mb-3" style="color:var(--k4);">
                      How to project Microfinance revenue?
                    </p>

                    <!-- Mode selection cards -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
                      <label v-for="mode in microModes" :key="mode.value"
                        class="flex flex-col gap-2 p-3.5 rounded-lg cursor-pointer transition-all"
                        :style="form.micro_mode === mode.value
                          ? 'background:rgba(139,92,246,0.2); border:1px solid #8b5cf6;'
                          : 'background:var(--card); border:1px solid  var(--line);'">
                        <input type="radio" v-model="form.micro_mode" :value="mode.value" class="sr-only" />
                        <div class="flex items-center gap-2">
                          <span class="text-lg">{{ mode.icon }}</span>
                          <span class="text-sm font-semibold text-white">{{ mode.label }}</span>
                        </div>
                        <p class="text-xs" style="color:var(--mute);">{{ mode.desc }}</p>
                      </label>
                    </div>

                    <!-- By Branches — branch selector -->
                    <div v-if="form.micro_mode === 'by_branch'">
                      <div class="flex items-center justify-between mb-2">
                        <label class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">
                          Select Branches for this Study
                        </label>
                        <div class="flex gap-2">
                          <button type="button" @click="selectAllBranches"
                            class="text-xs px-2.5 py-1 rounded transition-colors"
                            style="background:var(--card); color:var(--mute); border:1px solid var(--line);">
                            All
                          </button>
                          <button type="button" @click="form.micro_branches = []"
                            class="text-xs px-2.5 py-1 rounded transition-colors"
                            style="background:var(--card); color:var(--mute); border:1px solid var(--line);">
                            None
                          </button>
                        </div>
                      </div>

                      <!-- No branches available message -->
                      <div v-if="eligibleBranches.length === 0"
                        class="flex items-center gap-3 rounded-lg px-4 py-3"
                        style="background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3);">
                        <span class="text-base">⚠️</span>
                        <p class="text-xs" style="color:var(--amber-ink);">
                          No branches found that opened before the study start date
                          <strong>({{ form.start_date || 'not set yet' }})</strong>.
                          Please add branches in Company Settings → Microfinance Branches first,
                          with a start date before the study period begins.
                        </p>
                      </div>

                      <!-- Branch checkboxes -->
                      <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label v-for="branch in eligibleBranches" :key="branch.id"
                          class="flex items-center gap-3 px-4 py-2.5 rounded-lg cursor-pointer transition-all"
                          :style="form.micro_branches.includes(branch.id)
                            ? 'background:rgba(139,92,246,0.15); border:1px solid rgba(139,92,246,0.5);'
                            : 'background:var(--card); border:1px solid  var(--line);'">
                          <input type="checkbox" v-model="form.micro_branches" :value="branch.id"
                            class="w-4 h-4 rounded flex-shrink-0" style="accent-color:#8b5cf6;" />
                          <div class="min-w-0">
                            <p class="text-sm font-medium text-white truncate">{{ branch.name }}</p>
                            <p class="text-xs" style="color:var(--mute);">
                              Opened: {{ formatBranchDate(branch.start_date) }}
                            </p>
                          </div>
                        </label>
                      </div>

                      <p v-if="errors.micro_branches" class="mt-2 text-xs text-red-400">
                        {{ errors.micro_branches }}
                      </p>
                    </div>

                    <!-- By Category info note -->
                    <div v-if="form.micro_mode === 'by_category'"
                      class="flex items-start gap-3 rounded-lg px-4 py-3"
                      style="background:rgba(139,92,246,0.1); border:1px solid rgba(139,92,246,0.3);">
                      <span class="text-base flex-shrink-0">ℹ️</span>
                      <p class="text-xs" style="color:var(--k4);">
                        Revenue will be projected by <strong>microfinance product category</strong>
                        (e.g. Nano, Micro, Small). Categories are pulled from your company's Microfinance Products settings.
                        You'll configure amounts in the next step.
                      </p>
                    </div>

                    <!-- All Branches info note -->
                    <div v-if="form.micro_mode === 'all_branches'"
                      class="flex items-start gap-3 rounded-lg px-4 py-3"
                      style="background:rgba(139,92,246,0.1); border:1px solid rgba(139,92,246,0.3);">
                      <span class="text-base flex-shrink-0">ℹ️</span>
                      <p class="text-xs" style="color:var(--k4);">
                        Revenue will be projected as a <strong>single consolidated portfolio</strong> across all
                        {{ eligibleBranches.length > 0 ? eligibleBranches.length : '' }} branches that were open
                        before the study start date. No branch-level breakdown in results.
                      </p>
                    </div>

                  </div>
                </transition>
              </div>

            </div>
          </div>

          <!-- ═══════════════════════════════════════
               SECTION 5 — INTRODUCTION (collapsible)
          ════════════════════════════════════════ -->
          <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid  var(--line);">
            <button type="button" @click="showIntro = !showIntro"
              class="w-full px-6 py-4 flex items-center justify-between transition-colors"
              style="border-bottom:1px solid var(--line);"
              :style="showIntro ? 'background:rgba(59,130,246,0.05);' : ''">
              <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-left" style="color:var(--amber-ink);">
                  Study Introduction
                  <span class="ml-2 text-xs font-normal normal-case" style="color:var(--mute);">(optional)</span>
                </p>
                <p v-if="!showIntro" class="text-xs mt-0.5 text-left" style="color:var(--mute);">
                  Add a background paragraph about this study — appears on the cover page of the report.
                </p>
              </div>
              <svg :class="['w-4 h-4 transition-transform flex-shrink-0', showIntro ? 'rotate-180' : '']"
                style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
              </svg>
            </button>
            <div v-show="showIntro" class="p-6">
              <div ref="introEditorEl" contenteditable="true"
                @input="form.intro_paragraph = $event.target.innerHTML"
                v-html="introInitialHtml"
                class="min-h-[140px] rounded-lg px-5 py-4 text-white text-sm leading-relaxed focus:outline-none"
                style="background:var(--card); border:1px solid  var(--line); focus-ring-color:#facc15;"
                data-placeholder="Write a brief introduction about this study, the company's background, the purpose of the plan, and key assumptions...">
              </div>
            </div>
          </div>

          <!-- ── BOTTOM ACTION BAR ── -->
          <div class="flex items-center justify-between rounded-xl px-6 py-4"
            style="background:var(--card); border:1px solid  var(--line);">
            <div>
              <p v-if="hasErrors" class="text-sm text-red-400 flex items-center gap-2">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                {{ errors._general || 'Please fix the errors highlighted above.' }}
              </p>
              <p v-else class="text-xs" style="color:var(--mute);">
                All fields marked <span class="text-red-400">*</span> are required
              </p>
            </div>
            <div class="flex items-center gap-3">
              <button type="button" @click="submitForm('save')" :disabled="processing"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg transition-colors disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                Save & Exit
              </button>
              <button type="button" @click="submitForm('next')" :disabled="processing"
                class="flex items-center gap-2 text-white text-sm font-medium px-5 py-2 rounded-lg transition-colors disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ processing ? 'Saving…' : 'Save & Next →' }}
              </button>
            </div>
          </div>

        </div>
      </form>
    </div>
  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { studyEndLabel } from '@/Utils/studyCalendar.js'
import { ref, computed, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

// ── Props ──────────────────────────────────────────────
const props = defineProps({
  company:         { type: Object, required: true },
  study:           { type: Object, default: null },
  study_type:      { type: String, default: 'annual' },
  branches:        { type: Array,  default: () => [] },
  currencies:      { type: Object, default: () => ({}) },
  sectionStatuses: { type: Object, default: () => ({}) },
  revenueStreams:   { type: Array,  default: () => [] },
})

// ── Is Annual Plan? ──────────────────────────────────────
const isAnnual = computed(() => (props.study?.study_type ?? props.study_type ?? 'annual') === 'annual')

// ── NBFS Revenue streams ────────────────────────────────
const nonMicroStreams = [
  {
    key:  'leasing',
    icon: '🏗️',
    label: 'Leasing',
    desc:  'Equipment & asset finance via lease contracts',
  },
  {
    key:  'direct_factoring',
    icon: '📄',
    label: 'Direct Factoring',
    desc:  'Purchase of receivables from the seller',
  },
  {
    key:  'reverse_factoring',
    icon: '🔄',
    label: 'Reverse Factoring',
    desc:  'Supplier finance initiated by the buyer',
  },
  {
    key:  'ijara_mortgage',
    icon: '🕌',
    label: 'Ijara Mortgage',
    desc:  'Sharia-compliant lease-to-own real estate',
  },
  {
    key:  'portfolio_mortgage',
    icon: '🏠',
    label: 'Portfolio Mortgage',
    desc:  'Conventional mortgage loan portfolio',
  },
  {
    key:  'consumer_finance',
    icon: '💳',
    label: 'Consumer Finance',
    desc:  'Retail loans for durable goods & personal use',
  },
  {
    key:  'sukuk',
    icon: '📜',
    label: 'Sukuk',
    desc:  'Islamic bonds / Sharia-compliant securities',
  },
  {
    key:  'securitization',
    icon: '📦',
    label: 'Securitization',
    desc:  'Asset-backed securities from receivables pool',
  },
]

// Microfinance projection modes
const microModes = [
  {
    value: 'all_branches',
    icon:  '🏢',
    label: 'All Branches',
    desc:  'Consolidated projection — all branches treated as one portfolio',
  },
  {
    value: 'by_branch',
    icon:  '📍',
    label: 'By Branch',
    desc:  'Each branch gets its own projection (select which branches below)',
  },
  {
    value: 'by_category',
    icon:  '🗂️',
    label: 'By Category',
    desc:  'Projection by product category regardless of branch',
  },
]

// Multiplier definitions
const multipliers = [
  {
    key:             'revenues_multiplier',
    weightKey:       'revenues_multiplier_weight',
    label:           'Revenue Multiplier',
    badge:           'EV / Revenue',
    badgeStyle:      'background:rgba(16,185,129,0.15); border:1px solid rgba(16,185,129,0.3); color:#6ee7b7;',
    multiplierLabel: 'Revenue Multiple (x)',
    placeholder:     '3.0',
    hint:            'Typical NBFS range: 2x – 5x annual revenues',
  },
  {
    key:             'ebitda_multiplier',
    weightKey:       'ebitda_multiplier_weight',
    label:           'EBITDA Multiplier',
    badge:           'EV / EBITDA',
    badgeStyle:      'background:rgba(59,130,246,0.15); border:1px solid rgba(59,130,246,0.3); color:#93c5fd;',
    multiplierLabel: 'EBITDA Multiple (x)',
    placeholder:     '7.0',
    hint:            'Typical NBFS range: 5x – 10x EBITDA',
  },
  {
    key:             'equity_multiplier',
    weightKey:       'equity_multiplier_weight',
    label:           'Shareholders Equity Multiplier',
    badge:           'P / BV',
    badgeStyle:      'background:rgba(139,92,246,0.15); border:1px solid rgba(139,92,246,0.3); color:#c4b5fd;',
    multiplierLabel: 'P/BV Multiple (x)',
    placeholder:     '1.5',
    hint:            'Price-to-Book Value — common for financial institutions',
  },
]

// ── Restore saved data for edit mode ──────────────────
const savedAssumptions = (() => {
  try { return JSON.parse(props.study?.general_assumptions ?? '{}') }
  catch { return {} }
})()

const savedStreams = (() => {
  try {
    const p = JSON.parse(props.study?.products ?? '[]')
    return Array.isArray(p) ? p : []
  } catch { return [] }
})()

// ── Form ───────────────────────────────────────────────
const form = useForm({
  // Study type — passed from Index modal choice, stored in DB
  study_type:        props.study?.study_type ?? props.study_type ?? 'annual',

  // Study info
  name:              props.study?.name               ?? '',
  study_currency:    props.study?.study_currency     ?? 'EGP',
  start_date:        props.study?.study_start_date
                       ? props.study.study_start_date.slice(0, 7)
                       : '',
  duration_years:    props.study?.duration_years     ?? '',
  operation_start_date: props.study?.operation_start_date
                       ? props.study.operation_start_date.slice(0, 7)
                       : '',

  // Tax & payroll
  corporate_tax_rate:    props.study?.corporate_tax_rate    ?? 22.5,
  salary_tax_rate:       savedAssumptions.salary_tax_rate   ?? 10,
  social_insurance_rate: savedAssumptions.social_insurance_rate ?? 26,

  // Valuation multipliers
  revenues_multiplier:        savedAssumptions.revenues_multiplier         ?? 3,
  revenues_multiplier_weight: savedAssumptions.revenues_multiplier_weight  ?? 33,
  ebitda_multiplier:          savedAssumptions.ebitda_multiplier           ?? 7,
  ebitda_multiplier_weight:   savedAssumptions.ebitda_multiplier_weight    ?? 34,
  equity_multiplier:          savedAssumptions.equity_multiplier           ?? 1.5,
  equity_multiplier_weight:   savedAssumptions.equity_multiplier_weight    ?? 33,

  // Discount rates
  cost_of_equity_pct:      savedAssumptions.cost_of_equity_pct       ?? 20,
  perpetual_growth_rate_pct: props.study?.perpetual_growth_rate_pct  ?? 4,
  dcf_weight:              savedAssumptions.dcf_weight                ?? null, // auto-computed on save

  // Revenue streams
  revenue_streams: savedStreams.length ? savedStreams : [],

  // Microfinance options
  micro_mode:     savedAssumptions.micro_mode     ?? 'all_branches',
  micro_branches: savedAssumptions.micro_branches ?? [],

  // Intro paragraph
  intro_paragraph: savedAssumptions.intro_paragraph ?? '',

  // Submit control
  submit_button: 'save',
})

// ── UI state ───────────────────────────────────────────
// The editor is filled ONCE with the saved text (cleaned of anything that could run);
// typing then changes form.intro_paragraph without re-filling the box.
const introInitialHtml = cleanHtml(savedAssumptions.intro_paragraph ?? '')
const showIntro       = ref(false)
const processing      = ref(false)
const errors          = ref({})
const computedEndDate = ref('')

const hasErrors = computed(() => Object.keys(errors.value).length > 0)

// ── Weights computed ───────────────────────────────────
const totalWeight = computed(() =>
  (Number(form.revenues_multiplier_weight) || 0) +
  (Number(form.ebitda_multiplier_weight)   || 0) +
  (Number(form.equity_multiplier_weight)   || 0)
)
// DCF weight is auto-calculated as the remainder so all 4 methods always sum to 100%
const dcfWeight = computed(() => Math.max(0, 100 - totalWeight.value))
const weightsValid = computed(() => totalWeight.value <= 100)

// ── Eligible branches (opened before study start date) ─
const eligibleBranches = computed(() => {
  if (!form.start_date) return props.branches
  const studyStart = new Date(form.start_date + '-01')
  return props.branches.filter(b => {
    if (!b.start_date) return true          // no start_date — always include
    return new Date(b.start_date) < studyStart
  })
})

function selectAllBranches() {
  form.micro_branches = eligibleBranches.value.map(b => b.id)
}

function formatBranchDate(dateStr) {
  if (!dateStr) return 'N/A'
  const d = new Date(dateStr)
  return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short' })
}

// ── End date calculator ────────────────────────────────
// Round 3 (the user's decision, as Vero): a study ends in December of its last year, e.g. "December 2027" for July 2026
// and 1 year (it showed "June 2027"); App\Support\StudyPeriod saves the same end.
function recalcEndDate() {
  if (!form.start_date || !form.duration_years) { computedEndDate.value = ''; return }
  computedEndDate.value = studyEndLabel(form.start_date, parseInt(form.duration_years))
}
watch(() => [form.start_date, form.duration_years], recalcEndDate, { immediate: true })

// ── Annual auto-sets duration = 1 ──────────────────────
watch(isAnnual, (annual) => {
  if (annual) {
    form.duration_years = 1
    recalcEndDate()
  }
}, { immediate: true })

// Clear discount-rate fields when duration drops to ≤ 2
watch(() => form.duration_years, val => {
  if (val && val <= 2) {
    form.cost_of_equity_pct       = ''
    form.perpetual_growth_rate_pct = ''
  }
})

// Auto-select all eligible branches when mode switches to by_branch
watch(() => form.micro_mode, val => {
  if (val === 'by_branch' && form.micro_branches.length === 0) {
    selectAllBranches()
  }
})

// Re-filter selected branches when start_date changes
watch(() => form.start_date, () => {
  if (form.micro_mode === 'by_branch') {
    const eligibleIds = eligibleBranches.value.map(b => b.id)
    form.micro_branches = form.micro_branches.filter(id => eligibleIds.includes(id))
  }
})

// ── Input class helper ─────────────────────────────────
function inputClass(hasError) {
  return [
    'w-full rounded-lg px-4 py-2.5 text-white text-sm focus:outline-none transition-colors',
    hasError
      ? 'border border-red-500 focus:ring-2 focus:ring-red-500'
      : 'border focus:ring-2 focus:ring-blue-500',
  ].join(' ') + (hasError
    ? ' ' : ' ')
  // Inline style is applied via :style below — use a flat class string here
}

// Simpler version that returns a string for normal use
function ic(hasError) {
  return 'w-full rounded-lg px-4 py-2.5 text-sm focus:outline-none transition-colors ' +
    (hasError
      ? 'border border-red-500'
      : 'border border-slate-600')
}

// ── Form submission ────────────────────────────────────
function submitForm(button) {
  form.submit_button = button
  form.dcf_weight    = dcfWeight.value   // always sync auto-computed value
  processing.value   = true
  errors.value       = {}

  const isEdit = !!props.study?.id
  const url    = isEdit
    ? `/companies/${props.company.id}/financial-studies/${props.study.id}`
    : `/companies/${props.company.id}/financial-studies`
  const method = isEdit ? 'put' : 'post'

  form[method](url, {
    preserveScroll: true,
    onError:  (errs) => { errors.value = errs; processing.value = false },
    onSuccess: ()   => { processing.value = false },
    onFinish:  ()   => { processing.value = false },
  })
}

// ── Currencies ─────────────────────────────────────────
const currencies = {
  EGP: 'EGP — Egyptian Pound',
  USD: 'USD — US Dollar',
  EUR: 'EUR — Euro',
  GBP: 'GBP — British Pound',
  SAR: 'SAR — Saudi Riyal',
  AED: 'AED — UAE Dirham',
}
</script>

<style scoped>
.field-label {
  display: block;
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--ink);
  margin-bottom: 0.5rem;
}

/* Input base style using inline styles isn't possible for :focus,
   so we define it here globally for this page */
input[type="text"],
input[type="number"],
input[type="month"],
select,
textarea {
  background: var(--surface-2);
  border-color: var(--line);
  color: var(--ink);
}
input[type="text"]:focus,
input[type="number"]:focus,
input[type="month"]:focus,
select:focus {
  outline: none;
  border-color: #3b82f6;
  box-shadow: 0 0 0 2px rgba(59,130,246,0.2);
}
select option {
  background: var(--card);
  color: var(--ink);
}
input[type="month"]::-webkit-calendar-picker-indicator {
  filter: invert(0.5);
}

[contenteditable]:empty:before {
  content: attr(data-placeholder);
  color: var(--faint);
  pointer-events: none;
}
[contenteditable]:focus {
  outline: none;
  border-color: #3b82f6 !important;
  box-shadow: 0 0 0 2px rgba(59,130,246,0.2);
}
</style>