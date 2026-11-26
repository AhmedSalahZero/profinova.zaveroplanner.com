<template>
  <Head :title="`Expenses — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="expenses" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ──────────────────────────────────────────────────────── -->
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
                <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Expenses Projection</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Operating Expenses Projection</h1>
              <p class="text-sm mt-0.5" style="color:var(--mute);">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Summary pill -->
              <div v-if="allRows.length > 0"
                class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
                style="background:var(--surface-2); border:1px solid var(--line);">
                <span style="color:var(--mute);">Items: <span class="font-semibold text-white">{{ allRows.length }}</span></span>
                <span style="color:var(--mute);">Fixed (Y1 ann.): <span class="font-semibold" style="color:var(--amber-ink);">{{ fmt(fixedAnnualY1) }}</span></span>
              </div>

              <!-- Write-up -->
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
                style="background:var(--blue-soft); border:1px solid var(--line); color:var(--blue-ink);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                Write-up
              </button>

              <!-- Save -->
              <button @click="saveRows" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Save & Next → Fixed Assets -->
              <button @click="saveAndNext" :disabled="saving"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save &amp; Next
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                  </svg>
                </template>
                <span class="text-xs font-normal opacity-60 ml-0.5">Fixed Assets</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Flash -->
      <div v-if="flashMsg"
        class="mx-4 sm:mx-6 lg:mx-8 mt-4 px-4 py-3 rounded-lg text-sm font-medium flex items-center gap-2"
        :style="flashMsg.type === 'success'
          ? 'background:var(--green-soft); border:1px solid #10b981; color:var(--green-ink);'
          : 'background:var(--red-soft); border:1px solid #ef4444; color:var(--red-ink);'">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path v-if="flashMsg.type === 'success'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        {{ flashMsg.text }}
      </div>

      <!-- ── CONTENT ─────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-6">

        <!-- ── Expense Type Tabs ──────────────────────────────────────── -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1">
          <button v-for="tab in expenseTabs" :key="tab.key"
            @click="activeTab = tab.key"
            class="flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors flex-shrink-0"
            :style="activeTab === tab.key ? tab.activeStyle : 'background:var(--card); color:var(--mute); border:1px solid var(--line);'">
            <span>{{ tab.icon }}</span>
            {{ tab.label }}
            <span class="px-1.5 py-0.5 rounded-full text-xs font-bold"
              :style="activeTab === tab.key ? 'background:rgba(255,255,255,0.2);' : 'background:var(--surface-2); color:var(--mute);'">
              {{ rowsByTab(tab.key).length }}
            </span>
          </button>
        </div>

        <!-- ══════════════════════════════════════════════════════════ -->
        <!-- TAB: AS PERCENTAGE / COST PER CONTRACT                    -->
        <!-- ══════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'percentage'" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Variable Expenses</p>
              <p class="text-base font-bold text-white mt-0.5">Expenses as Percentage &amp; Cost Per Contract</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">Expenses calculated as a % or flat cost against a specific financial metric (revenue, portfolio, collection, disbursement) or per loan contract.</p>
            </div>
            <button @click="addRow('percentage')"
              class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
              style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Expense
            </button>
          </div>

          <!-- Empty state -->
          <div v-if="rowsByTab('percentage').length === 0"
            class="p-10 text-center text-sm" style="color:var(--mute);">
            No percentage-based expenses yet. Click "Add Expense" to add one.
          </div>

          <!-- Rows -->
          <div v-for="(row, ri) in rowsByTab('percentage')" :key="row._id"
            class="p-5" style="border-bottom:1px solid var(--line); position:relative; overflow:visible;"
            :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

            <!-- Row top grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 items-end">

              <!-- Expense Category -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Category</label>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null"
                  class="cell-select w-full">
                  <option :value="null">— select —</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </div>

              <!-- Expense Name -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Expense Name</label>
                <select v-model="row.expense_item_id"
                  class="cell-select w-full">
                  <option :value="null">— select —</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
              </div>

              <!-- Sub-type selector -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Basis</label>
                <select v-model="row.pct_basis"
                  class="cell-select w-full">
                  <option value="pct_revenue">% of Revenues</option>
                  <option value="pct_portfolio">% of Portfolio Outstanding</option>
                  <option value="pct_collection">% of Collection</option>
                  <option value="pct_disbursement">% of Disbursement</option>
                  <option value="cost_per_contract">Cost Per Contract</option>
                </select>
              </div>

              <!-- Rate / Amount -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">
                  {{ row.pct_basis === 'cost_per_contract' ? 'Cost per Contract' : 'Rate %' }}
                  <span class="font-normal normal-case ml-1" style="color:var(--mute);">
                    {{ row.pct_basis === 'cost_per_contract' ? study.study_currency : '%' }}
                  </span>
                </label>
                <input type="number" min="0" step="0.01" v-model.number="row.rate"
                  class="cell-input w-full"/>
              </div>

              <!-- Increase (round 2, as Vero): every 3 / 6 / 12 months from the expense start, at the rate of the year it falls in -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Increase</label>
                <select v-model="row.increase_interval" class="cell-select w-full" data-test="increase-interval">
                  <option value="annual">Every 12 months</option>
                  <option value="semi_annual">Every 6 months</option>
                  <option value="quarterly">Every 3 months</option>
                </select>
                <div v-if="increaseYears.length" class="mt-1 flex flex-wrap gap-1">
                  <label v-for="(year, k) in increaseYears" :key="year" class="flex items-center gap-1 text-xs" style="color:var(--mute);">
                    {{ year }}
                    <input type="number" min="-100" max="1000" step="0.01" v-model.number="row.increase_rates[k]"
                      class="cell-input w-16 text-center" :data-test="`increase-rate-${year}`"/>%
                  </label>
                </div>
              </div>

              <!-- Delete -->
              <div class="flex items-end justify-end">
                <button type="button" @click="removeRow(row._id)"
                  class="p-2 transition-colors" style="color:var(--ink);"
                  onmouseenter="this.style.color='var(--red-ink)'" onmouseleave="this.style.color='var(--ink)'">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Stream selectors — shown for all pct_basis types -->
            <div class="mt-3 grid grid-cols-1 lg:grid-cols-2 gap-3">
              <!-- Revenue stream selector -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">
                  Applied to Revenue Streams
                  <span class="font-normal normal-case ml-1" style="color:var(--mute);">(leave empty = all active streams)</span>
                </label>
                <div class="relative stream-dropdown" :data-id="row._id + '-stream'">
                  <div class="min-h-[36px] rounded-lg px-3 py-1.5 flex flex-wrap gap-1.5 cursor-pointer"
                    style="background:var(--surface-2); border:1px solid var(--line);"
                    @click.stop="toggleDropdown(row._id + '-stream')">
                    <span v-if="row.applied_streams.length === 0" class="text-sm leading-6" style="color:var(--mute);">All active streams</span>
                    <span v-for="sk in row.applied_streams" :key="sk"
                      class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full"
                      style="background:rgba(59,130,246,0.15); border:1px solid rgba(59,130,246,0.4); color:var(--blue-ink);">
                      {{ streamLabel(sk) }}
                      <button type="button" @click.stop="removeStream(row, sk)" style="color:var(--blue-ink);">×</button>
                    </span>
                    <svg class="w-4 h-4 ml-auto self-center flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                  </div>
                  <div v-if="openDropdown === row._id + '-stream'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); top:100%; z-index:9999;"
                    @click.stop>
                    <label v-for="sk in activeStreamKeys" :key="sk"
                      class="flex items-center gap-3 px-3 py-2 cursor-pointer transition-colors"
                      style="color:var(--ink);"
                      onmouseenter="this.style.background='var(--surface-3)'" onmouseleave="this.style.background='transparent'">
                      <input type="checkbox" :value="sk" v-model="row.applied_streams"
                        class="rounded" style="accent-color:#3b82f6;"/>
                      <span class="text-sm">{{ streamLabel(sk) }}</span>
                    </label>
                    <div v-if="activeStreamKeys.length === 0" class="px-3 py-2 text-xs" style="color:var(--mute);">No active streams in this study.</div>
                  </div>
                </div>
              </div>

              <!-- Product selector (within chosen streams) -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">
                  Applied to Products
                  <span class="font-normal normal-case ml-1" style="color:var(--mute);">(leave empty = all products of selected streams)</span>
                </label>
                <div class="relative stream-dropdown" :data-id="row._id + '-product'">
                  <div class="min-h-[36px] rounded-lg px-3 py-1.5 flex flex-wrap gap-1.5 cursor-pointer"
                    style="background:var(--surface-2); border:1px solid var(--line);"
                    @click.stop="toggleDropdown(row._id + '-product')">
                    <span v-if="row.applied_products.length === 0" class="text-sm leading-6" style="color:var(--mute);">All products</span>
                    <span v-for="pk in row.applied_products" :key="pk"
                      class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full"
                      style="background:rgba(16,185,129,0.15); border:1px solid rgba(16,185,129,0.4); color:var(--green-ink);">
                      {{ pk }}
                      <button type="button" @click.stop="removeProduct(row, pk)" style="color:var(--green-ink);">×</button>
                    </span>
                    <svg class="w-4 h-4 ml-auto self-center flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                  </div>
                  <div v-if="openDropdown === row._id + '-product'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); top:100%; z-index:9999;"
                    @click.stop>
                    <label v-for="prod in availableProductsForRow(row)" :key="prod.key"
                      class="flex items-center gap-3 px-3 py-2 cursor-pointer transition-colors"
                      style="color:var(--ink);"
                      onmouseenter="this.style.background='var(--surface-3)'" onmouseleave="this.style.background='transparent'">
                      <input type="checkbox" :value="prod.key" v-model="row.applied_products"
                        class="rounded" style="accent-color:#10b981;"/>
                      <span class="text-sm">{{ prod.label }}</span>
                      <span class="ml-auto text-xs" style="color:var(--mute);">{{ prod.stream }}</span>
                    </label>
                    <div v-if="availableProductsForRow(row).length === 0" class="px-3 py-2 text-xs" style="color:var(--mute);">No products available.</div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Date range row -->
            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Start Month</label>
                <input type="month" v-model="row.start_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">End Month</label>
                <input type="month" v-model="row.end_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Payment Policy</label>
                <button type="button" @click="openPolicyModal(row)" data-test="policy-button"
                  class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-sm transition-colors"
                  style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);"
                  onmouseenter="this.style.borderColor='#3b82f6'" onmouseleave="this.style.borderColor='var(--line)'">
                  <span class="font-medium">{{ policyLabel(row) }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════ -->
        <!-- TAB: FIXED RECURRING                                       -->
        <!-- ══════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'fixed_recurring'" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="background:var(--card); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Fixed Recurring Expenses</p>
              <p class="text-base font-bold text-white mt-0.5">Regular Monthly / Annual Costs</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">Rent, utilities, insurance, retainers — costs that recur every period at a fixed amount.</p>
            </div>
            <button @click="addRow('fixed_recurring')"
              class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
              style="background:var(--card); border:1px solid var(--line); color:var(--blue-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Expense
            </button>
          </div>

          <div v-if="rowsByTab('fixed_recurring').length === 0"
            class="p-10 text-center text-sm" style="color:var(--mute);">
            No fixed recurring expenses yet. Click "Add Expense" to add one.
          </div>

          <div v-for="(row, ri) in rowsByTab('fixed_recurring')" :key="row._id"
            class="p-5" style="border-bottom:1px solid var(--line);"
            :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 items-end">

              <!-- Category -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Category</label>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null"
                  class="cell-select w-full">
                  <option :value="null">— select —</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </div>

              <!-- Name -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Expense Name</label>
                <select v-model="row.expense_item_id"
                  class="cell-select w-full">
                  <option :value="null">— select —</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
              </div>

              <!-- Frequency -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Frequency</label>
                <select v-model="row.frequency" class="cell-select w-full">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly</option>
                  <option value="semi_annual">Semi-Annual</option>
                  <option value="annual">Annual</option>
                </select>
              </div>

              <!-- Amount -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">
                  Amount <span class="font-normal normal-case ml-1" style="color:var(--mute);">({{ study.study_currency }})</span>
                </label>
                <input type="number" min="0" step="1" v-model.number="row.amount"
                  class="cell-input w-full"/>
              </div>

              <!-- Increase (round 2, as Vero): every 3 / 6 / 12 months from the expense start, at the rate of the year it falls in -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Increase</label>
                <select v-model="row.increase_interval" class="cell-select w-full" data-test="increase-interval">
                  <option value="annual">Every 12 months</option>
                  <option value="semi_annual">Every 6 months</option>
                  <option value="quarterly">Every 3 months</option>
                </select>
                <div v-if="increaseYears.length" class="mt-1 flex flex-wrap gap-1">
                  <label v-for="(year, k) in increaseYears" :key="year" class="flex items-center gap-1 text-xs" style="color:var(--mute);">
                    {{ year }}
                    <input type="number" min="-100" max="1000" step="0.01" v-model.number="row.increase_rates[k]"
                      class="cell-input w-16 text-center" :data-test="`increase-rate-${year}`"/>%
                  </label>
                </div>
              </div>

              <!-- Delete -->
              <div class="flex items-end justify-end">
                <button type="button" @click="removeRow(row._id)"
                  class="p-2 transition-colors" style="color:var(--ink);"
                  onmouseenter="this.style.color='var(--red-ink)'" onmouseleave="this.style.color='var(--ink)'">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Date range + Est. Annual + Payment Policy -->
            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Start Month</label>
                <input type="month" v-model="row.start_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">End Month</label>
                <input type="month" v-model="row.end_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Est. Annual (Y1)</label>
                <div class="rounded-lg px-3 py-2 text-sm font-semibold" style="background:var(--green-soft); border:1px solid var(--line); color:var(--green-ink);">
                  {{ fmt(fixedAnnualCostY1(row)) }}
                </div>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Payment Policy</label>
                <button type="button" @click="openPolicyModal(row)"
                  class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-sm transition-colors"
                  style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);"
                  onmouseenter="this.style.borderColor='#3b82f6'" onmouseleave="this.style.borderColor='var(--line)'">
                  <span class="flex items-center gap-2">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--blue-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                    <span class="font-medium">{{ policyLabel(row) }}</span>
                  </span>
                  <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <!-- Subtotal -->
          <div v-if="rowsByTab('fixed_recurring').length > 0"
            class="px-6 py-3 flex items-center justify-between"
            style="background:var(--green-soft); border-top:1px solid var(--line);">
            <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Fixed Recurring Subtotal (Y1 Annual)</span>
            <span class="font-bold text-sm" style="color:var(--green-ink);">{{ fmt(tabAnnualY1('fixed_recurring')) }}</span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════ -->
        <!-- TAB: ONE TIME                                              -->
        <!-- ══════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'one_time'" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="background:var(--card); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">One-Time Expenses</p>
              <p class="text-base font-bold text-white mt-0.5">Non-Recurring &amp; Amortized Costs</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">Setup costs, launch expenses, system implementations — paid once and amortized over months.</p>
            </div>
            <button @click="addRow('one_time')"
              class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
              style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Expense
            </button>
          </div>

          <div v-if="rowsByTab('one_time').length === 0"
            class="p-10 text-center text-sm" style="color:var(--mute);">
            No one-time expenses yet. Click "Add Expense" to add one.
          </div>

          <div v-for="(row, ri) in rowsByTab('one_time')" :key="row._id"
            class="p-5" style="border-bottom:1px solid var(--line);"
            :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 items-end">

              <!-- Category -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Category</label>
                <select v-model="row.expense_category_id" @change="row.expense_item_id = null"
                  class="cell-select w-full">
                  <option :value="null">— select —</option>
                  <option v-for="cat in expenseCategories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
              </div>

              <!-- Name -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Expense Name</label>
                <select v-model="row.expense_item_id"
                  class="cell-select w-full">
                  <option :value="null">— select —</option>
                  <option v-for="item in itemsByCategory(row.expense_category_id)" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
              </div>

              <!-- Total Amount -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">
                  Total Amount <span class="font-normal normal-case ml-1" style="color:var(--mute);">({{ study.study_currency }})</span>
                </label>
                <input type="number" min="0" step="1" v-model.number="row.amount"
                  class="cell-input w-full"/>
              </div>

              <!-- Amortize Over -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Amortize Over</label>
                <div class="flex items-center gap-1">
                  <input type="number" min="1" step="1" v-model.number="row.amortization_months"
                    class="cell-input w-full"/>
                  <span class="text-xs whitespace-nowrap" style="color:var(--mute);">months</span>
                </div>
              </div>

              <!-- Monthly Charge (auto) -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Monthly Charge</label>
                <div class="rounded-lg px-3 py-2 text-sm font-semibold text-center" style="background:var(--green-soft); border:1px solid var(--line); color:var(--green-ink);">
                  {{ fmt(row.amortization_months > 0 ? row.amount / row.amortization_months : 0) }}
                </div>
              </div>

              <!-- Delete -->
              <div class="flex items-end justify-end">
                <button type="button" @click="removeRow(row._id)"
                  class="p-2 transition-colors" style="color:var(--ink);"
                  onmouseenter="this.style.color='var(--red-ink)'" onmouseleave="this.style.color='var(--ink)'">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Start date + Payment Policy -->
            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Start Month</label>
                <input type="month" v-model="row.start_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Payment Policy</label>
                <button type="button" @click="openPolicyModal(row)"
                  class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-sm transition-colors"
                  style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);"
                  onmouseenter="this.style.borderColor='#3b82f6'" onmouseleave="this.style.borderColor='var(--line)'">
                  <span class="flex items-center gap-2">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--blue-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                    <span class="font-medium">{{ policyLabel(row) }}</span>
                  </span>
                  <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <div v-if="rowsByTab('one_time').length > 0"
            class="px-6 py-3 flex items-center justify-between"
            style="background:var(--green-soft); border-top:1px solid var(--line);">
            <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">One-Time Total (full amounts)</span>
            <span class="font-bold text-sm" style="color:var(--green-ink);">{{ fmt(rowsByTab('one_time').reduce((s,r)=>s+(Number(r.amount)||0),0)) }}</span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════ -->
        <!-- TAB: PER EMPLOYEE                                          -->
        <!-- ══════════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'per_employee'" class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="background:var(--card); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Per-Employee Expenses</p>
              <p class="text-base font-bold text-white mt-0.5">Employee-Linked Benefit &amp; Allowance Costs</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">
                Medical insurance, mobile allowances, meal allowances — costs driven by headcount.
                Items sourced from Company Settings → Expenses (Employee Expense flag).
                Monthly cost = Amount × Number of Employees.
              </p>
            </div>
            <button @click="addRow('per_employee')"
              class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
              style="background:var(--blue-soft); border:1px solid #3b82f6; color:var(--blue-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Expense
            </button>
          </div>

          <!-- Info box if no employee items in settings -->
          <div v-if="employeeExpenseItems.length === 0"
            class="mx-5 mt-4 p-4 rounded-lg" style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
            <p class="text-sm font-semibold" style="color:var(--amber-ink);">No Employee Expense Items Configured</p>
            <p class="text-xs mt-1" style="color:var(--amber-ink);">
              Go to <strong>Company Settings → Costs &amp; Expenses</strong> and tick <em>Employee Expense</em> on the relevant items (e.g. Medical Insurance, Mobile Allowance) to make them available here.
            </p>
          </div>

          <div v-if="rowsByTab('per_employee').length === 0"
            class="p-10 text-center text-sm" style="color:var(--mute);">
            No per-employee expenses yet. Click "Add Expense" to add one.
          </div>

          <div v-for="(row, ri) in rowsByTab('per_employee')" :key="row._id"
            class="p-5" style="border-bottom:1px solid var(--line);"
            :style="ri % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 items-end">

              <!-- Expense Name (only employee items) -->
              <div class="lg:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Expense Name</label>
                <select v-model="row.expense_item_id"
                  class="cell-select w-full">
                  <option :value="null">— select employee expense —</option>
                  <option v-for="item in employeeExpenseItems" :key="item.id" :value="item.id">
                    {{ item.category_name }} — {{ item.name }}
                  </option>
                </select>
              </div>

              <!-- Amount per employee -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">
                  Amount / Employee
                  <span class="font-normal normal-case ml-1" style="color:var(--mute);">({{ study.study_currency }}/month)</span>
                </label>
                <input type="number" min="0" step="1" v-model.number="row.amount"
                  class="cell-input w-full"/>
              </div>

              <!-- Frequency -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Frequency</label>
                <select v-model="row.frequency" class="cell-select w-full">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly</option>
                  <option value="annual">Annual</option>
                </select>
              </div>

              <!-- Increase (round 2, as Vero): every 3 / 6 / 12 months from the expense start, at the rate of the year it falls in -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Increase</label>
                <select v-model="row.increase_interval" class="cell-select w-full" data-test="increase-interval">
                  <option value="annual">Every 12 months</option>
                  <option value="semi_annual">Every 6 months</option>
                  <option value="quarterly">Every 3 months</option>
                </select>
                <div v-if="increaseYears.length" class="mt-1 flex flex-wrap gap-1">
                  <label v-for="(year, k) in increaseYears" :key="year" class="flex items-center gap-1 text-xs" style="color:var(--mute);">
                    {{ year }}
                    <input type="number" min="-100" max="1000" step="0.01" v-model.number="row.increase_rates[k]"
                      class="cell-input w-16 text-center" :data-test="`increase-rate-${year}`"/>%
                  </label>
                </div>
              </div>

              <!-- Delete -->
              <div class="flex items-end justify-end">
                <button type="button" @click="removeRow(row._id)"
                  class="p-2 transition-colors" style="color:var(--ink);"
                  onmouseenter="this.style.color='var(--red-ink)'" onmouseleave="this.style.color='var(--ink)'">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Department + Title multi-selects -->
            <div class="mt-3 grid grid-cols-1 lg:grid-cols-2 gap-3">

              <!-- Department multi-select -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">
                  Apply to Departments
                  <span class="font-normal normal-case ml-1" style="color:var(--mute);">(leave empty = all departments)</span>
                </label>
                <div class="relative stream-dropdown" :data-id="row._id + '-dept'">
                  <div class="min-h-[36px] rounded-lg px-3 py-1.5 flex flex-wrap gap-1.5 cursor-pointer"
                    style="background:var(--surface-2); border:1px solid var(--line);"
                    @click.stop="toggleDropdown(row._id + '-dept')">
                    <span v-if="row.applied_departments.length === 0" class="text-sm leading-6" style="color:var(--mute);">All departments</span>
                    <span v-for="deptId in row.applied_departments" :key="deptId"
                      class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full"
                      style="background:rgba(168,85,247,0.15); border:1px solid rgba(168,85,247,0.4); color:var(--k4);">
                      {{ departments.find(d => d.id === deptId)?.department_name ?? deptId }}
                      <button type="button" @click.stop="removeDept(row, deptId)" style="color:var(--k4);">×</button>
                    </span>
                    <svg class="w-4 h-4 ml-auto self-center flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                  </div>
                  <div v-if="openDropdown === row._id + '-dept'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); top:100%; z-index:9999;"
                    @click.stop>
                    <label v-for="dept in departments" :key="dept.id"
                      class="flex items-center gap-3 px-3 py-2 cursor-pointer transition-colors"
                      style="color:var(--ink);"
                      onmouseenter="this.style.background='var(--surface-3)'" onmouseleave="this.style.background='transparent'">
                      <input type="checkbox" :value="dept.id" v-model="row.applied_departments"
                        class="rounded" style="accent-color:#a855f7;"/>
                      <span class="text-sm">{{ dept.department_name }}</span>
                      <span class="ml-auto text-xs" style="color:var(--mute);">{{ dept.titles?.length ?? 0 }} titles</span>
                    </label>
                    <div v-if="departments.length === 0" class="px-3 py-2 text-xs" style="color:var(--mute);">
                      No departments configured in Company Settings.
                    </div>
                  </div>
                </div>
              </div>

              <!-- Title multi-select -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">
                  Apply to Job Titles
                  <span class="font-normal normal-case ml-1" style="color:var(--mute);">(leave empty = all titles in selected depts)</span>
                </label>
                <div class="relative stream-dropdown" :data-id="row._id + '-title'">
                  <div class="min-h-[36px] rounded-lg px-3 py-1.5 flex flex-wrap gap-1.5 cursor-pointer"
                    style="background:var(--surface-2); border:1px solid var(--line);"
                    @click.stop="toggleDropdown(row._id + '-title')">
                    <span v-if="row.applied_titles.length === 0" class="text-sm leading-6" style="color:var(--mute);">All titles</span>
                    <span v-for="titleId in row.applied_titles" :key="titleId"
                      class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full"
                      style="background:rgba(20,184,166,0.15); border:1px solid rgba(20,184,166,0.4); color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">
                      {{ titlesForDepts([]).find(t => t.id === titleId)?.title_name ?? titleId }}
                      <button type="button" @click.stop="removeTitle(row, titleId)" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">×</button>
                    </span>
                    <svg class="w-4 h-4 ml-auto self-center flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                  </div>
                  <div v-if="openDropdown === row._id + '-title'"
                    class="absolute left-0 right-0 mt-1 rounded-lg shadow-xl"
                    style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5); top:100%; z-index:9999;"
                    @click.stop>
                    <label v-for="title in titlesForDepts(row.applied_departments)" :key="title.id"
                      class="flex items-center gap-3 px-3 py-2 cursor-pointer transition-colors"
                      style="color:var(--ink);"
                      onmouseenter="this.style.background='var(--surface-3)'" onmouseleave="this.style.background='transparent'">
                      <input type="checkbox" :value="title.id" v-model="row.applied_titles"
                        class="rounded" style="accent-color:#14b8a6;"/>
                      <span class="text-sm">{{ title.title_name }}</span>
                      <span class="ml-auto text-xs" style="color:var(--mute);">{{ title.dept_name }}</span>
                    </label>
                    <div v-if="titlesForDepts(row.applied_departments).length === 0" class="px-3 py-2 text-xs" style="color:var(--mute);">
                      No titles found for the selected departments.
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Note about headcount linkage -->
            <div class="mt-2 text-xs px-1" style="color:var(--mute);">
              ⓘ Monthly cost is calculated as <strong style="color:var(--mute);">Amount × Total Headcount from Manpower Projection</strong> for each month.
              Ensure the Manpower step is complete and calculated first.
            </div>

            <!-- Date range + Payment Policy -->
            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Start Month</label>
                <input type="month" v-model="row.start_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">End Month</label>
                <input type="month" v-model="row.end_date" class="cell-input w-full"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--mute);">Payment Policy</label>
                <button type="button" @click="openPolicyModal(row)"
                  class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-sm transition-colors"
                  style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);"
                  onmouseenter="this.style.borderColor='#3b82f6'" onmouseleave="this.style.borderColor='var(--line)'">
                  <span class="flex items-center gap-2">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--blue-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                    <span class="font-medium">{{ policyLabel(row) }}</span>
                  </span>
                  <svg class="w-3.5 h-3.5 flex-shrink-0" style="color:var(--mute);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <div v-if="rowsByTab('per_employee').length > 0"
            class="px-6 py-3 flex items-center justify-between"
            style="background:var(--green-soft); border-top:1px solid var(--line);">
            <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Per-Employee Items Count</span>
            <span class="font-bold text-sm" style="color:var(--green-ink);">{{ rowsByTab('per_employee').length }} items</span>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════ -->
        <!-- GRAND TOTAL SUMMARY                                        -->
        <!-- ══════════════════════════════════════════════════════════ -->
        <div class="rounded-xl p-5" style="border:1px solid var(--line); background:var(--card);">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color:var(--blue-ink);">Summary — Year 1 Fixed Costs</p>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
            <div v-for="tab in expenseTabs" :key="tab.key" class="rounded-lg p-3" style="background:var(--surface-2);">
              <p class="text-xs mb-1" style="color:var(--mute);">{{ tab.label }}</p>
              <p class="text-white font-semibold text-sm">{{ rowsByTab(tab.key).length }} items</p>
              <p class="text-xs mt-0.5" style="color:var(--amber-ink);">{{ fmt(tabAnnualY1(tab.key)) }} / yr</p>
            </div>
          </div>
          <div class="pt-4 flex items-center justify-between" style="border-top:1px solid var(--line);">
            <span class="text-sm font-medium" style="color:var(--mute);">Total Fixed Operating Expenses (Year 1, annualized)</span>
            <span class="font-bold text-xl" style="color:var(--amber-ink);">{{ fmt(fixedAnnualY1) }}</span>
          </div>
        </div>

      </div><!-- end content -->

    </div><!-- end main div -->

    <!-- ══════════════════════════════════════════════════════════════════ -->
    <!-- PAYMENT POLICY MODAL                                               -->
    <!-- ══════════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="policyModalRow && policyDraft"
        class="fixed inset-0 z-[10000] flex items-center justify-center"
        style="background:rgba(0,0,0,0.7);"
        @click.self="closePolicyModal">

        <div class="w-full max-w-md rounded-2xl shadow-2xl overflow-hidden"
          style="background:var(--surface-2); border:1px solid var(--line); max-height:90vh; display:flex; flex-direction:column;">

          <!-- Header -->
          <div class="flex items-center justify-between px-6 py-4"
            style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <p class="text-base font-bold text-white">Payment Policy &amp; Taxes</p>
              <p class="text-xs mt-0.5" style="color:var(--mute);">Expense</p>
            </div>
            <button @click="closePolicyModal" class="p-1.5 rounded-lg transition-colors"
              style="color:var(--mute);" onmouseenter="this.style.color='var(--ink)'" onmouseleave="this.style.color='var(--mute)'">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="p-4 space-y-4" style="overflow-y:auto; flex:1;">

            <!-- SELECT PRESET -->
            <div>
              <p class="text-xs font-bold uppercase tracking-widest mb-2" style="color:var(--blue-ink);">Select Preset</p>
              <div class="flex flex-wrap gap-2">
                <button v-for="p in ['cash','quarterly','semi_annual','annual','custom']" :key="p"
                  type="button"
                  @click="policyDraft.preset = p"
                  class="px-3 py-1.5 rounded-lg text-sm font-semibold transition-all"
                  :style="policyDraft.preset === p
                    ? 'background:#7c3aed; color:#fff; border:1px solid #7c3aed;'
                    : 'background:var(--card); color:var(--mute); border:1px solid var(--line);'">
                  {{ p === 'cash' ? 'Cash' : p === 'quarterly' ? 'Quarterly' : p === 'semi_annual' ? 'Semi-Annual' : p === 'annual' ? 'Annual' : 'Custom' }}
                </button>
              </div>
            </div>

            <!-- CUSTOM TRANCHES -->
            <div v-if="policyDraft.preset === 'custom'">
              <p class="text-xs font-bold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Custom Payment Tranches</p>
              <p class="text-xs mb-2" style="color:var(--mute);">3 tranches must sum to 100%. Days = days after invoice date.</p>

              <div class="space-y-2">
                <div v-for="(t, ti) in policyDraft.tranches" :key="ti"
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
                :style="tranchesValid ? 'color:var(--green-ink);' : 'color:var(--amber-ink);'">
                <span class="inline-block w-2 h-2 rounded-full flex-shrink-0"
                  :style="tranchesValid ? 'background:#22c55e;' : 'background:#f97316;'"></span>
                Tranches sum to {{ trancheSum }}%
                <span v-if="tranchesValid"> ✓</span>
                <span v-else> (must equal 100%)</span>
              </div>
            </div>

            <!-- TAXES (VAT and withholding, as Vero) -->
            <div>
              <p class="text-xs font-bold uppercase tracking-widest mb-1" style="color:var(--blue-ink);">Taxes</p>
              <p class="text-xs mb-2" style="color:var(--mute);">
                The payment policy pays the invoice with its VAT. A deductible VAT is recoverable (an asset) and the expense
                is before VAT. The withholding is kept from each payment and paid to the tax authority in January, April,
                July and October.
              </p>
              <div class="grid grid-cols-2 gap-2">
                <div>
                  <label class="block text-xs mb-1" style="color:var(--mute);" for="expense-vat-rate">VAT %</label>
                  <input id="expense-vat-rate" type="number" min="0" max="100" step="0.01" data-test="vat-rate"
                    v-model.number="policyDraft.vat_rate" class="cell-input w-full text-center"/>
                </div>
                <div>
                  <label class="block text-xs mb-1" style="color:var(--mute);" for="expense-withhold-rate">Withholding tax %</label>
                  <input id="expense-withhold-rate" type="number" min="0" max="100" step="0.01" data-test="withhold-rate"
                    v-model.number="policyDraft.withhold_tax_rate" class="cell-input w-full text-center"/>
                </div>
              </div>
              <label class="mt-2 flex items-center gap-2 text-xs" style="color:var(--mute);">
                <input type="checkbox" data-test="vat-deductible" v-model="policyDraft.is_deductible" :disabled="!(Number(policyDraft.vat_rate) > 0)"/>
                VAT is deductible (recoverable)
              </label>
            </div>

          </div>

          <!-- Footer -->
          <div class="flex items-center justify-end gap-3 px-4 py-3" style="border-top:1px solid var(--line);">
            <button @click="closePolicyModal"
              class="px-4 py-2 text-sm transition-colors" style="color:var(--mute);"
              onmouseenter="this.style.color='var(--ink)'" onmouseleave="this.style.color='var(--mute)'">
              Cancel
            </button>
            <button @click="applyPolicy"
              :disabled="(policyDraft.preset === 'custom' && !tranchesValid) || !taxesValid"
              class="px-5 py-2 text-sm font-bold rounded-lg disabled:opacity-40 transition-colors"
              style="background:#7c3aed; color:#fff; border:none;"
              onmouseenter="this.style.background='#6d28d9'" onmouseleave="this.style.background='#7c3aed'">
              Apply Policy
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ══════════════════════════════════════════════════════════════════ -->
    <!-- WRITE-UP SLIDE-OVER                                                -->
    <!-- ══════════════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="writeupOpen"
        class="fixed inset-0 z-[9998] flex"
        style="background:rgba(0,0,0,0.6);"
        @click.self="writeupOpen = false">
        <div class="ml-auto w-full max-w-2xl h-full overflow-y-auto"
          style="background:var(--card); border-left:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Write-up</p>
              <p class="text-base font-bold text-white mt-0.5">Expenses Plan Commentary</p>
            </div>
            <button @click="writeupOpen = false" class="p-2 rounded-lg transition-colors"
              style="color:var(--mute);" onmouseenter="this.style.color='var(--ink)'" onmouseleave="this.style.color='var(--mute)'">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="p-6 space-y-6">

            <!-- Summary table -->
            <div class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">
              <div class="px-4 py-3" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                <p class="text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Expense Summary</p>
              </div>
              <table class="w-full text-sm">
                <thead style="background:var(--surface-2);">
                  <tr>
                    <th class="text-left py-2 px-4 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Type</th>
                    <th class="text-right py-2 px-4 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Items</th>
                    <th class="text-right py-2 px-4 text-xs font-semibold uppercase tracking-widest" style="color:var(--blue-ink);">Annual (Y1)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="tab in expenseTabs" :key="tab.key" style="border-bottom:1px solid var(--line);">
                    <td class="py-2 px-4 text-white">{{ tab.label }}</td>
                    <td class="py-2 px-4 text-right" style="color:var(--mute);">{{ rowsByTab(tab.key).length }}</td>
                    <td class="py-2 px-4 text-right font-semibold" style="color:var(--amber-ink);">{{ fmt(tabAnnualY1(tab.key)) }}</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr style="background:var(--green-soft);">
                    <td class="py-2 px-4 font-bold text-white">TOTAL</td>
                    <td class="py-2 px-4 text-right font-bold text-white">{{ allRows.length }}</td>
                    <td class="py-2 px-4 text-right font-bold" style="color:var(--amber-ink);">{{ fmt(fixedAnnualY1) }}</td>
                  </tr>
                </tfoot>
              </table>
            </div>

            <!-- Narrative textarea -->
            <div>
              <label class="block text-xs font-semibold uppercase tracking-widest mb-2" style="color:var(--blue-ink);">Narrative / Commentary</label>
              <textarea v-model="writeupText" rows="8"
                placeholder="Describe the key expenses, cost drivers, assumptions made, and any expected changes over the study period..."
                class="w-full rounded-lg px-4 py-3 text-sm resize-y"
                style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink); outline:none;"></textarea>
            </div>

            <!-- Save -->
            <div class="flex items-center justify-end gap-3">
              <button @click="writeupOpen = false" class="px-4 py-2 text-sm transition-colors" style="color:var(--mute);">Cancel</button>
              <button @click="saveWriteup" :disabled="savingWriteup"
                class="flex items-center gap-2 px-5 py-2 text-white text-sm font-semibold rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="savingWriteup" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ savingWriteup ? 'Saving…' : 'Save Write-up' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { studyTotalMonths } from '@/Utils/studyCalendar.js'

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
  if (!s) return 'bg-gray-700 text-gray-400'
  if (s.is_calculated && !s.needs_recalculation) return 'text-white' // green handled via style
  if (s.is_saved) return 'text-white'
  return 'bg-gray-700 text-gray-400'
})
const statusLabel = computed(() => {
  const s = statusObj.value
  if (!s || (!s.is_saved && !s.is_calculated)) return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '✓ Saved'
  if (s.needs_recalculation) return '⚠ Stale'
  return 'Saved'
})

// ── Expense tabs ───────────────────────────────────────────────────────
const expenseTabs = [
  {
    key:         'percentage',
    label:       '% / Cost Per Contract',
    icon:        '📊',
    activeStyle: 'background:#1d4ed8; color:#fff; border:1px solid #3b82f6;',
  },
  {
    key:         'fixed_recurring',
    label:       'Fixed Recurring',
    icon:        '🔁',
    activeStyle: 'background:#065f46; color:#fff; border:1px solid #10b981;',
  },
  {
    key:         'one_time',
    label:       'One-Time',
    icon:        '⚡',
    activeStyle: 'background:#7c2d12; color:#fff; border:1px solid #f97316;',
  },
  {
    key:         'per_employee',
    label:       'Per Employee',
    icon:        '👤',
    activeStyle: 'background:#581c87; color:#fff; border:1px solid #a855f7;',
  },
]
const activeTab = ref('percentage')

// ── Stream labels map ──────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing:           'Leasing',
  direct_factoring:  'Direct Factoring',
  reverse_factoring: 'Reverse Factoring',
  ijara_mortgage:    'Ijara Mortgage',
  portfolio_mortgage:'Portfolio Mortgage',
  micro_finance:     'Microfinance',
  securitization:    'Securitization',
  consumer_finance:  'Consumer Finance',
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

// ── Flash ──────────────────────────────────────────────────────────────
const flashMsg = ref(null)
let flashTimer = null
function showFlash(type, text) {
  flashMsg.value = { type, text }
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => { flashMsg.value = null }, 3500)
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
      const tabLabels = { fixed_recurring: 'Fixed Expense', one_time: 'One-Time Expense', percentage: 'Variable Expense', per_employee: 'Per-Employee Expense' }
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
      showFlash('success', 'Expenses saved successfully.')
    } else {
      showFlash('error', 'Save failed. Please try again.')
    }
  } catch (e) {
    showFlash('error', 'Network error. Please try again.')
  } finally {
    saving.value = false
  }
}

async function saveRows() { await doSave() }

async function saveAndNext() {
  saving.value = true
  try {
    const payload = buildPayload()
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/expenses`,
      { method: 'POST', body: JSON.stringify({ expenses_data: payload, submit_button: 'next' }) }
    )
    const json = await res.json()
    if (json.success && json.redirect) {
      router.visit(json.redirect)
    } else {
      showFlash('error', 'Save failed. Please try again.')
    }
  } catch (e) {
    showFlash('error', 'Network error. Please try again.')
  } finally {
    saving.value = false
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
      showFlash('success', 'Write-up saved.')
    }
  } catch (e) {
    showFlash('error', 'Write-up save failed.')
  } finally {
    savingWriteup.value = false
  }
}
</script>

<style scoped>
.cell-input {
  background: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: 6px;
  padding: 7px 10px;
  color: var(--ink);
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.15s;
}
.cell-input:focus { border-color: #3b82f6; }

.cell-select {
  background: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: 6px;
  padding: 7px 10px;
  color: var(--ink);
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.15s;
  appearance: auto;
}
.cell-select:focus { border-color: #3b82f6; }

.active-dept-tab {
  background: #1d4ed8;
  color: #fff;
  border: 1px solid #3b82f6;
}
.inactive-dept-tab {
  background: var(--card);
  color: var(--mute);
  border: 1px solid var(--line);
}
</style>