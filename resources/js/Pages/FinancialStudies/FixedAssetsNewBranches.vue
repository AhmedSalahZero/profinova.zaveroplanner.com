<template>
  <Head :title="`Fixed Assets (New Branches) — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="fixed_assets_new_branches" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ── -->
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
                <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--green-ink);">Fixed Assets</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Fixed Assets — New Branches</h1>
              <p class="text-sm mt-0.5" style="color:var(--mute);">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Summary pill -->
              <div v-if="assets.length > 0"
                class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
                style="background:var(--card); border:1px solid var(--line);">
                <span style="color:var(--mute);">Assets: <span class="font-semibold text-white">{{ assets.length }}</span></span>
                <span style="color:var(--mute);">Branches: <span class="font-semibold" style="color:var(--green-ink);">{{ newBranchMonths.length }}</span></span>
              </div>

              <!-- Write-up -->
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
                style="background:var(--card); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                Write-up
              </button>

              <!-- Save -->
              <button @click="saveRows" :disabled="saving || calculating || !hasNewBranches"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Calculate -->
              <button @click="calculate" :disabled="calculating || saving || assets.length === 0 || !hasNewBranches"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--green-soft);">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Save & Next → Opening Balance -->
              <button @click="saveAndNext" :disabled="saving || calculating"
                class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save & Next
                  <span style="color:var(--blue-ink);">›</span>
                  <span class="text-xs" style="color:var(--blue-ink);">Opening Balance</span>
                </template>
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
        {{ flashMsg.text }}
      </div>

      <!-- NO NEW BRANCHES — locked panel -->
      <div v-if="!hasNewBranches"
        class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-8 rounded-xl text-center"
        style="background:var(--surface-2); border:1px solid var(--line);">
        <div class="text-5xl mb-4">🏪</div>
        <p class="font-semibold text-white text-lg mb-2">No New Branches Planned</p>
        <p class="text-sm mb-4" style="color:var(--faint);">
          This section is only active when new branches are configured in the <strong>Microfinance Branches</strong> projection page.
          Set up new branch opening dates there first, then come back here to define the assets purchased for each branch.
        </p>
        <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`"
          class="inline-flex items-center gap-2 px-5 py-2 rounded-lg text-sm font-semibold text-white"
          style="background:var(--green-soft);">
          Go to Microfinance New Branches →
        </Link>
      </div>

      <!-- Info banner — no branch assets in settings -->
      <div v-if="hasNewBranches && branchAssetSettings.length === 0"
        class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-5 rounded-xl"
        style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
        <div class="flex items-start gap-3">
          <svg class="w-5 h-5 mt-0.5 flex-shrink-0" style="color:var(--amber-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <div>
            <p class="font-semibold" style="color:var(--amber-ink);">No Branch Fixed Assets Configured</p>
            <p class="text-sm mt-1" style="color:var(--amber-ink);">
              Go to <strong>Company Settings → Fixed Assets</strong> and tag assets as <strong>Branch Assets</strong> first.
            </p>
          </div>
        </div>
      </div>

      <!-- Info about logic -->
      <div v-if="hasNewBranches" class="mx-4 sm:mx-6 lg:mx-8 mt-4 p-4 rounded-lg"
        style="background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line));">
        <div class="flex items-start gap-3">
          <svg class="w-4 h-4 mt-0.5 flex-shrink-0" style="color:var(--green-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          <p class="text-xs" style="color:var(--green-ink);">
            <strong style="color:var(--green-ink);">Logic:</strong> Branch assets are purchased at the <strong>branch opening date</strong> as configured in the Microfinance Branches plan.
            Each asset defined here will be acquired once per new branch, on the branch's start date.
            New branch opening months detected: <strong>{{ newBranchMonths.join(', ') || 'none' }}</strong>
          </p>
        </div>
      </div>

      <!-- ── CONTENT ── -->
      <div v-if="hasNewBranches" class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-5">

        <!-- Add button -->
        <div class="flex items-center justify-between">
          <p class="text-sm" style="color:var(--mute);">Define assets purchased for each new branch at its opening date.</p>
          <button @click="addAsset"
            class="flex items-center gap-2 text-white text-sm font-semibold px-4 py-2 rounded-lg"
            style="background:var(--card); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line));">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Add Asset
          </button>
        </div>

        <!-- Empty state -->
        <div v-if="assets.length === 0"
          class="rounded-xl p-16 text-center"
          style="background:var(--card); border:1px solid var(--line);">
          <div class="text-5xl mb-3">🏪</div>
          <p class="text-sm" style="color:var(--faint);">No branch assets yet. Click "Add Asset" to begin.</p>
        </div>

        <!-- ── Asset Cards ── -->
        <div v-for="(asset, idx) in assets" :key="asset._uid"
          class="rounded-xl overflow-visible"
          style="background:var(--surface-2); border:1px solid var(--line);">

          <!-- Card header -->
          <div class="px-5 py-3 flex items-center justify-between" style="border-bottom:1px solid var(--line);">
            <div class="flex items-center gap-3">
              <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--green-ink);">Asset #{{ idx + 1 }}</span>
              <span v-if="asset.asset_name" class="text-white text-sm font-medium">— {{ asset.asset_name }}</span>
              <span v-if="asset.unit_amount > 0"
                class="text-xs px-2 py-0.5 rounded-full"
                style="background:var(--card); border:1px solid var(--line); color:var(--green-ink);">
                {{ fmt(asset.unit_amount) }} / branch
              </span>
            </div>
            <button @click="removeAsset(idx)" class="transition-colors p-1" style="color:var(--faint);" onmouseover="this.style.color='var(--red-ink)'" onmouseout="this.style.color='var(--faint)'">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
              </svg>
            </button>
          </div>

          <div class="p-5 space-y-4">

            <!-- ROW 1: Core fields — no start/end date (uses branch opening date) -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-8 gap-4 items-end">

              <!-- Asset Name -->
              <div class="xl:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Asset Name</label>
                <select v-model="asset.asset_name"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option value="">— Select Asset —</option>
                  <option v-for="a in branchAssetSettings" :key="a.id" :value="a.asset_name">{{ a.asset_name }}</option>
                </select>
              </div>

              <!-- Count per branch -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Count / Branch</label>
                <input type="number" min="0" step="1" v-model.number="asset.count"
                  @input="calcTotal(asset)"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>

              <!-- Unit Amount -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Unit Amount</label>
                <input type="number" min="0" step="0.01" v-model.number="asset.unit_amount"
                  @input="calcTotal(asset)"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>

              <!-- Unit Amount Annual Increase % -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Unit Amt. Inc. %</label>
                <div class="flex items-center gap-1">
                  <input type="number" min="0" max="100" step="0.1" v-model.number="asset.unit_amount_increase_pct"
                    class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                    style="background:var(--card); border:1px solid var(--line);" placeholder="0"/>
                  <span style="color:var(--mute);" class="text-sm">%</span>
                </div>
              </div>

              <!-- Total per branch (auto) -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Total / Branch</label>
                <div class="rounded-lg px-3 py-2 font-semibold text-sm flex items-center justify-between"
                  style="background:var(--card); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--line);">
                  {{ fmt(asset.total) }}
                </div>
              </div>

              <!-- Depreciation Duration -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Dep. Duration</label>
                <select v-model.number="asset.depreciation_duration"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option :value="0">No Depreciation</option>
                  <option v-for="y in 20" :key="y" :value="y">{{ y }} Year{{ y > 1 ? 's' : '' }}</option>
                </select>
              </div>

              <!-- Payment Term -->
              <div class="xl:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Payment</label>
                <div class="flex items-center gap-2">
                  <select v-model="asset.payment_term" @change="onPaymentTermChange(asset)"
                    class="flex-1 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                    style="background:var(--card); border:1px solid var(--line);">
                    <option value="cash">Cash</option>
                    <option value="installment">Installment</option>
                    <option value="customize">Customize</option>
                  </select>
                  <button v-if="asset.payment_term !== 'cash'"
                    @click="openPaymentModal(idx)"
                    class="flex-shrink-0 w-9 h-9 flex items-center justify-center rounded-lg transition-colors"
                    :style="hasPaymentConfig(asset)
                      ? 'background:var(--card); border:1px solid #16a34a; color:var(--line);'
                      : 'background:var(--card); border:1px solid var(--line); color:var(--line);'">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- ROW 2: Dep split + Allocation -->
            <div class="pt-4 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 items-end" style="border-top:1px solid var(--line);">

              <!-- Admin Dep % -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Admin Dep. %</label>
                <div class="flex items-center gap-1">
                  <input type="number" min="0" max="100" step="0.1" v-model.number="asset.admin_dep_pct"
                    @input="syncCosDep(asset)"
                    class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <span style="color:var(--mute);" class="text-sm">%</span>
                </div>
              </div>

              <!-- Cost of Service Dep % -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Cost of Service Dep. %</label>
                <div class="rounded-lg px-3 py-2 font-semibold text-sm flex items-center justify-between"
                  style="background:var(--card); border:1px solid var(--line); color:var(--green-ink);">
                  {{ asset.cos_dep_pct.toFixed(1) }}
                  <span style="color:var(--faint);" class="text-xs font-normal">%</span>
                </div>
              </div>

              <!-- CoS Dep Allocation -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">CoS Dep. Allocation</label>
                <button @click="openAllocModal(idx)"
                  class="w-full flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                  :style="asset.product_allocation && asset.product_allocation.length > 0
                    ? 'background:var(--card); border:1px solid var(--line); color:var(--green-ink);'
                    : 'background:var(--card); border:1px solid var(--line); color:var(--mute);'">
                  <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                  </svg>
                  {{ asset.product_allocation && asset.product_allocation.length > 0
                    ? (asset.alloc_mode === 'revenue' ? 'By Revenue % ✓' : 'Manual ✓')
                    : 'Allocate' }}
                </button>
              </div>

              <!-- Replacement Cost % -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Replacement Cost %</label>
                <div class="flex items-center gap-1">
                  <input type="number" min="0" max="100" step="0.1" v-model.number="asset.replacement_cost_pct"
                    class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <span style="color:var(--mute);" class="text-sm">%</span>
                </div>
              </div>

              <!-- Replacement Interval -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Replacement Interval</label>
                <select v-model="asset.replacement_interval"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option value="1y">1 Year</option>
                  <option value="2y">2 Years</option>
                  <option value="3y">3 Years</option>
                  <option value="4y">4 Years</option>
                  <option value="5y">5 Years</option>
                </select>
              </div>
            </div>

          </div><!-- /card body -->
        </div><!-- /v-for -->

        <!-- Summary: new branch months + total CAPEX -->
        <div v-if="assets.length > 0"
          class="rounded-xl p-5"
          style="background:var(--card); border:1px solid var(--line);">
          <p class="text-xs font-semibold uppercase tracking-widest mb-4" style="color:var(--ink);">Branch CAPEX Summary</p>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
            <div class="rounded-lg p-3" style="background:var(--card);">
              <p class="text-xs mb-1" style="color:var(--ink);">Asset Types</p>
              <p class="font-semibold text-sm text-white">{{ assets.length }}</p>
            </div>
            <div class="rounded-lg p-3" style="background:var(--card);">
              <p class="text-xs mb-1" style="color:var(--ink);">New Branch Openings</p>
              <p class="font-semibold text-sm" style="color:var(--green-ink);">{{ newBranchMonths.length }}</p>
            </div>
            <div class="rounded-lg p-3" style="background:var(--card);">
              <p class="text-xs mb-1" style="color:var(--ink);">CAPEX / Branch</p>
              <p class="font-semibold text-sm" style="color:var(--green-ink);">{{ fmt(capexPerBranch) }}</p>
            </div>
            <div class="rounded-lg p-3" style="background:var(--card);">
              <p class="text-xs mb-1" style="color:var(--ink);">Total CAPEX (all branches)</p>
              <p class="font-semibold text-sm" style="color:var(--green-ink);">{{ fmt(totalCapex) }}</p>
            </div>
          </div>
          <div class="pt-4 flex items-center justify-between" style="border-top:1px solid var(--line);">
            <span class="text-sm font-medium" style="color:var(--ink);">Total Investment — New Branch Fixed Assets</span>
            <span class="font-bold text-xl" style="color:var(--green-ink);">{{ fmt(totalCapex) }}</span>
          </div>
        </div>

      </div><!-- /content -->

    </div><!-- /page -->

    <!-- ═══════════════════════════════════════════════════════════ -->
    <!--  MODAL: CoS Dep Allocation                                  -->
    <!-- ═══════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="allocModal.open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm px-4"
        @click.self="allocModal.open = false">
        <div class="rounded-2xl w-full max-w-xl shadow-2xl overflow-hidden"
          style="background:var(--card); border:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <h3 class="text-white font-semibold text-lg">Allocate CoS Depreciation</h3>
              <p class="text-xs mt-0.5" style="color:var(--mute);">
                Distribute <span style="color:var(--green-ink);" class="font-semibold">CoS Dep. {{ allocModal.cosDep }}%</span> across revenue streams
              </p>
            </div>
            <button @click="allocModal.open = false" style="color:var(--mute);">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <div class="px-6 py-3 flex items-center gap-3" style="border-bottom:1px solid var(--line);">
            <button @click="setAllocMode('revenue')"
              :style="allocModal.mode === 'revenue' ? 'background:var(--card); border:1px solid var(--line); color:var(--green-ink);' : 'background:var(--card); border:1px solid var(--line); color:var(--mute);'"
              class="flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm font-medium">
              <span class="w-4 h-4 rounded-full border-2 flex items-center justify-center flex-shrink-0"
                :style="allocModal.mode === 'revenue' ? 'border-color:#34d399;' : 'border-color:var(--line);'">
                <span v-if="allocModal.mode === 'revenue'" class="w-2 h-2 rounded-full" style="background:#34d399;"></span>
              </span>
              By Revenue %
            </button>
            <button @click="setAllocMode('manual')"
              :style="allocModal.mode === 'manual' ? 'background:var(--card); border:1px solid var(--line); color:var(--green-ink);' : 'background:var(--card); border:1px solid var(--line); color:var(--mute);'"
              class="flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm font-medium">
              <span class="w-4 h-4 rounded-full border-2 flex items-center justify-center flex-shrink-0"
                :style="allocModal.mode === 'manual' ? 'border-color:var(--line);' : 'border-color:var(--line);'">
                <span v-if="allocModal.mode === 'manual'" class="w-2 h-2 rounded-full" style="background:#6ee7b7;"></span>
              </span>
              Manual
            </button>
          </div>

          <div v-if="products.length === 0" class="p-10 text-center text-sm" style="color:var(--faint);">No revenue streams selected.</div>
          <div v-else class="px-6 pt-4 pb-2">
            <div class="space-y-2 max-h-64 overflow-y-auto">
              <div v-for="(row, pi) in allocModal.rows" :key="pi"
                class="grid grid-cols-2 gap-4 items-center pb-2" style="border-bottom:1px solid var(--line);">
                <div class="rounded-lg px-3 py-2 text-sm font-medium"
                  style="background:var(--card); border:1px solid var(--line); color:var(--green-ink);">
                  {{ row.product_name }}
                </div>
                <div class="flex justify-end">
                  <input type="number" min="0" max="100" step="0.01"
                    v-model.number="row.pct"
                    :readonly="allocModal.mode === 'revenue'"
                    :style="allocModal.mode === 'revenue'
                      ? 'background:var(--card); border:1px solid var(--line); color:var(--green-ink); cursor:not-allowed;'
                      : 'background:var(--card); border:1px solid var(--line); color:white;'"
                    class="w-28 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"/>
                </div>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-4 items-center mt-3 pt-3" style="border-top:1px solid var(--line);">
              <div class="rounded-lg px-3 py-2 text-sm font-bold"
                style="background:#06403020; border:1px solid var(--line); color:var(--green-ink);">Total</div>
              <div class="flex justify-end">
                <div :style="allocTotal === 100
                    ? 'background:var(--card); border:1px solid var(--line); color:var(--green-ink);'
                    : 'background:var(--card); border:1px solid var(--line); color:var(--red-ink);'"
                  class="w-28 rounded-lg px-3 py-2 text-sm text-right font-bold">
                  {{ allocTotal.toFixed(2) }}%
                </div>
              </div>
            </div>
          </div>

          <div class="px-6 py-4 flex justify-end gap-3" style="border-top:1px solid var(--line);">
            <button @click="allocModal.open = false"
              class="px-4 py-2 rounded-lg text-sm"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);">Cancel</button>
            <button @click="saveAlloc" :disabled="allocTotal !== 100"
              class="px-5 py-2 rounded-lg text-sm font-semibold text-white disabled:opacity-40"
              style="background:var(--green-soft);">Save Allocation</button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ═══════════════════════════════════════════════════════════ -->
    <!--  MODAL: Payment Terms                                        -->
    <!-- ═══════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="payModal.open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm px-4"
        @click.self="payModal.open = false">
        <div class="rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden"
          style="background:var(--card); border:1px solid var(--line);">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <h3 class="text-white font-semibold text-lg">
              {{ assets[payModal.assetIdx]?.payment_term === 'installment' ? 'Installment' : 'Custom' }} Payment
            </h3>
            <button @click="payModal.open = false" style="color:var(--mute);">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>

          <!-- Installment config -->
          <div v-if="assets[payModal.assetIdx]?.payment_term === 'installment'" class="p-6 space-y-4">
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Reservation %</label>
                <input type="number" min="0" max="100" step="1" v-model.number="payModal.form.reservation_pct"
                  @input="calcPayRemaining"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Contractual %</label>
                <input type="number" min="0" max="100" step="1" v-model.number="payModal.form.contractual_pct"
                  @input="calcPayRemaining"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">After Months</label>
                <input type="number" min="0" step="1" v-model.number="payModal.form.after_months"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Grace Period (Months)</label>
                <input type="number" min="0" step="1" v-model.number="payModal.form.grace_period"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Installment Count</label>
                <input type="number" min="1" step="1" v-model.number="payModal.form.count"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--green-ink);">Interval</label>
                <select v-model="payModal.form.interval"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly</option>
                  <option value="semi-annual">Semi-Annual</option>
                  <option value="annual">Annual</option>
                </select>
              </div>
            </div>
            <div class="rounded-lg px-4 py-2 text-sm" style="background:var(--card); border:1px solid var(--line);">
              Remaining: <span :style="payModal.remaining < 0 ? 'color:var(--red-ink);' : 'color:var(--green-ink);'" class="font-bold">{{ payModal.remaining.toFixed(1) }}%</span>
            </div>
          </div>

          <!-- Custom tranches -->
          <div v-else class="p-6 space-y-3">
            <div v-for="(t, ti) in payModal.tranches" :key="ti"
              class="grid grid-cols-3 gap-3 items-end">
              <div>
                <label class="block text-xs mb-1" style="color:var(--mute);">Tranche {{ ti + 1 }} %</label>
                <input type="number" min="0" max="100" step="1" v-model.number="t.rate"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs mb-1" style="color:var(--mute);">Days</label>
                <input type="number" min="0" step="1" v-model.number="t.days"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>
              <div>
                <label class="block text-xs mb-1" style="color:var(--mute);">Basis</label>
                <select v-model="t.basis"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option value="execution">Execution</option>
                  <option value="delivery">Delivery</option>
                </select>
              </div>
            </div>
            <div class="text-sm" style="color:var(--mute);">
              Total: <span :style="customPayTotal === 100 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'" class="font-bold">{{ customPayTotal }}%</span>
            </div>
          </div>

          <div class="px-6 py-4 flex justify-end gap-3" style="border-top:1px solid var(--line);">
            <button @click="payModal.open = false"
              class="px-4 py-2 rounded-lg text-sm"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);">Cancel</button>
            <button @click="savePayConfig"
              class="px-5 py-2 rounded-lg text-sm font-semibold text-white"
              style="background:var(--card);">Save</button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ═══════════════════════════════════════════════════════════ -->
    <!--  WRITE-UP PANEL                                              -->
    <!-- ═══════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="writeupOpen"
        class="fixed inset-0 z-[9999] flex"
        style="background:rgba(0,0,0,0.6);"
        @click.self="writeupOpen = false">
        <div class="ml-auto w-full max-w-2xl h-full overflow-y-auto flex flex-col"
          style="background:var(--card); border-left:1px solid var(--line);">
          <div class="flex items-center justify-between px-6 py-4 sticky top-0 z-10" style="background:var(--card); border-bottom:1px solid var(--line);">
            <div>
              <h3 class="text-white font-semibold text-lg">🏪 New Branch Assets Write-up</h3>
              <p class="text-xs mt-0.5" style="color:var(--mute);">{{ study.name }}</p>
            </div>
            <button @click="writeupOpen = false" style="color:var(--mute);">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <div class="p-6 flex-1 space-y-6">
            <!-- Branch opening dates -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--green-ink);">New Branch Opening Dates</p>
              <div v-if="newBranchMonths.length > 0" class="flex flex-wrap gap-2">
                <span v-for="m in newBranchMonths" :key="m"
                  class="text-xs px-3 py-1 rounded-full"
                  style="background:var(--card); border:1px solid var(--line); color:var(--green-ink);">
                  {{ m }}
                </span>
              </div>
              <p v-else class="text-sm" style="color:var(--faint);">No branch opening dates found.</p>
            </div>

            <!-- Asset summary -->
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--green-ink);">Asset Summary (per branch)</p>
              <div class="rounded-lg overflow-hidden" style="border:1px solid var(--line);">
                <table class="w-full text-sm">
                  <thead>
                    <tr style="background:var(--card);">
                      <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Asset</th>
                      <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Count</th>
                      <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Total / Branch</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(asset, i) in assets" :key="i" style="border-top:1px solid var(--line);">
                      <td class="px-4 py-2 text-white">{{ asset.asset_name || '(unnamed)' }}</td>
                      <td class="px-4 py-2 text-right" style="color:var(--mute);">{{ asset.count }}</td>
                      <td class="px-4 py-2 text-right" style="color:var(--green-ink);">{{ fmt(asset.total) }}</td>
                    </tr>
                    <tr v-if="assets.length > 0" style="border-top:1px solid var(--line); background:var(--card);">
                      <td class="px-4 py-2 font-bold text-white" colspan="2">CAPEX / Branch</td>
                      <td class="px-4 py-2 text-right font-bold" style="color:var(--green-ink);">{{ fmt(capexPerBranch) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold uppercase tracking-widest mb-2" style="color:var(--green-ink);">Narrative</label>
              <textarea v-model="writeupText" rows="6"
                class="w-full rounded-lg px-4 py-3 text-sm resize-none focus:outline-none"
                style="background:var(--card); border:1px solid var(--line); color:var(--ink);"
                placeholder="Describe the branch asset standard kit, procurement timeline, and investment rationale per branch…"/>
            </div>
          </div>
          <div class="px-6 py-4 flex justify-end gap-3 sticky bottom-0" style="background:var(--card); border-top:1px solid var(--line);">
            <button @click="writeupOpen = false"
              class="px-4 py-2 rounded-lg text-sm"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);">Close</button>
            <button @click="saveWriteup" :disabled="savingWriteup"
              class="px-5 py-2 rounded-lg text-sm font-semibold text-white disabled:opacity-50"
              style="background:var(--card);">
              {{ savingWriteup ? 'Saving…' : 'Save Write-up' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

const props = defineProps({
  company:             Object,
  study:               Object,
  products:            Array,
  sectionStatuses:     { type: Object, default: () => ({}) },
  revenueStreams:      { type: Array, default: () => [] },
  branchAssetSettings: { type: Array, default: () => [] },
  newBranchMonths:     { type: Array, default: () => [] },  // array of 'YYYY-MM' strings
  savedAssets:         { type: Array, default: () => [] },
  writeupText:         { type: String, default: '' },
})

// ── Whether there are new branches ────────────────────────────
const hasNewBranches = computed(() => props.newBranchMonths && props.newBranchMonths.length > 0)

// ── Status badge ──────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_new_branches
  if (s?.is_calculated && !s?.needs_recalculation) return 'text-xs px-2 py-0.5 rounded-full font-medium bg-green-900/40 border border-green-700/50 text-green-300'
  if (s?.needs_recalculation) return 'text-xs px-2 py-0.5 rounded-full font-medium bg-amber-900/40 border border-amber-700/50 text-amber-300'
  if (s?.is_saved) return 'text-xs px-2 py-0.5 rounded-full font-medium bg-blue-900/40 border border-blue-700/50 text-blue-300'
  return 'text-xs px-2 py-0.5 rounded-full font-medium bg-[#0C1829] border border-blue-700/50 text-gray-500'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_new_branches
  if (s?.is_calculated && !s?.needs_recalculation) return '● Calculated'
  if (s?.needs_recalculation) return '● Stale'
  if (s?.is_saved) return '● Saved'
  return '○ Not started'
})

function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Assets ────────────────────────────────────────────────────
let _uid = 0
function newAsset() {
  return {
    _uid: ++_uid,
    asset_name: '',
    count: 1,
    unit_amount: 0,
    unit_amount_increase_pct: 0,
    total: 0,
    depreciation_duration: 5,
    admin_dep_pct: 0,
    cos_dep_pct: 100,
    product_allocation: [],
    alloc_mode: 'revenue',
    replacement_cost_pct: 0,
    replacement_interval: '5y',
    payment_term: 'cash',
    installment_config: null,
    custom_payment: null,
  }
}

const assets = reactive(
  (props.savedAssets || []).map(a => ({ _uid: ++_uid, ...a }))
)

function addAsset() { assets.push(newAsset()) }
function removeAsset(idx) { assets.splice(idx, 1) }

function calcTotal(asset) {
  asset.total = (asset.count || 0) * (asset.unit_amount || 0)
}
function syncCosDep(asset) {
  asset.cos_dep_pct = Math.max(0, 100 - (asset.admin_dep_pct || 0))
}
function onPaymentTermChange(asset) {
  asset.installment_config = null
  asset.custom_payment = null
}
function hasPaymentConfig(asset) {
  return (asset.payment_term === 'installment' && asset.installment_config?.count)
      || (asset.payment_term === 'customize' && asset.custom_payment?.tranches?.some(t => t.rate > 0))
}

// ── Payment modal ─────────────────────────────────────────────
const payModal = reactive({
  open: false, assetIdx: null, remaining: 100,
  form: { reservation_pct: 0, contractual_pct: 0, after_months: 0, grace_period: 0, count: 1, interval: 'monthly' },
  tranches: [],
})
const customPayTotal = computed(() => payModal.tranches.reduce((s, t) => s + (t.rate || 0), 0))

function calcPayRemaining() {
  payModal.remaining = parseFloat((100 - (payModal.form.reservation_pct || 0) - (payModal.form.contractual_pct || 0)).toFixed(2))
}
function openPaymentModal(idx) {
  payModal.assetIdx = idx
  const asset = assets[idx]
  if (asset.payment_term === 'installment') {
    const e = asset.installment_config || {}
    payModal.form = {
      reservation_pct: e.reservation_pct || 0,
      contractual_pct: e.contractual_pct || 0,
      after_months:    e.after_months    || 0,
      grace_period:    e.grace_period    || 0,
      count:           e.count           || 1,
      interval:        e.interval        || 'monthly',
    }
    calcPayRemaining()
  } else {
    const ex = asset.custom_payment?.tranches || []
    payModal.tranches = Array.from({ length: 5 }, (_, i) => ({
      rate:  ex[i]?.rate  || 0,
      days:  ex[i]?.days  || 0,
      basis: ex[i]?.basis || 'execution',
    }))
  }
  payModal.open = true
}
function savePayConfig() {
  const asset = assets[payModal.assetIdx]
  if (asset.payment_term === 'installment') {
    asset.installment_config = { ...payModal.form }
  } else {
    asset.custom_payment = { tranches: payModal.tranches.map(t => ({ ...t })) }
  }
  payModal.open = false
}

// ── Totals ────────────────────────────────────────────────────
const capexPerBranch = computed(() => assets.reduce((s, a) => s + (a.total || 0), 0))
const totalCapex     = computed(() => capexPerBranch.value * (props.newBranchMonths?.length || 0))

// ── Allocation modal ──────────────────────────────────────────
const allocModal = reactive({ open: false, assetIdx: null, mode: 'revenue', cosDep: 100, rows: [] })
const allocTotal = computed(() => allocModal.rows.reduce((s, r) => s + (Number(r.pct) || 0), 0))

function applyRevenueMode() {
  const n = allocModal.rows.length
  if (!n) return
  const base = parseFloat((100 / n).toFixed(2))
  const rem  = parseFloat((100 - base * (n - 1)).toFixed(2))
  allocModal.rows.forEach((r, i) => { r.pct = i === n - 1 ? rem : base })
}
function setAllocMode(mode) {
  allocModal.mode = mode
  if (mode === 'revenue') applyRevenueMode()
}
function openAllocModal(idx) {
  allocModal.assetIdx = idx
  allocModal.cosDep = assets[idx].cos_dep_pct ?? 100
  const existing = assets[idx].product_allocation || []
  const savedMode = assets[idx].alloc_mode || 'revenue'
  allocModal.rows = props.products.map(p => {
    const found = existing.find(e => e.product_name === (p.name || p))
    return { product_name: (p.name || p), pct: found ? found.pct : 0 }
  })
  allocModal.mode = savedMode
  if (existing.length === 0) applyRevenueMode()
  allocModal.open = true
}
function saveAlloc() {
  assets[allocModal.assetIdx].product_allocation = allocModal.rows.map(r => ({ ...r }))
  assets[allocModal.assetIdx].alloc_mode = allocModal.mode
  allocModal.open = false
}

// ── Save / Calculate ──────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)
const flashMsg    = ref(null)

function showFlash(text, type = 'success') {
  flashMsg.value = { text, type }
  setTimeout(() => { flashMsg.value = null }, 3000)
}
function csrfToken() {
  const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='))
  return c ? decodeURIComponent(c.split('=')[1]) : ''
}
async function apiFetch(url, options = {}) {
  return fetch(url, {
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': csrfToken(), ...options.headers },
    ...options,
  })
}

async function saveRows() {
  saving.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash('Saved successfully.')
    else showFlash(json.message || 'Save failed.', 'error')
  } catch (e) { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}

async function calculate() {
  calculating.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches/calculate`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) showFlash('Calculated successfully.')
    else showFlash(json.message || 'Calculation failed.', 'error')
  } catch (e) { showFlash('Calculation failed.', 'error') }
  finally { calculating.value = false }
}

async function saveAndNext() {
  saving.value = true
  try {
    const payload = assets.map(({ _uid, ...rest }) => rest)
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      router.visit(`/companies/${props.company.id}/financial-studies/${props.study.id}/opening-balance`)
    } else showFlash(json.message || 'Save failed.', 'error')
  } catch (e) { showFlash('Save failed.', 'error') }
  finally { saving.value = false }
}

// ── Write-up ──────────────────────────────────────────────────
const writeupOpen   = ref(false)
const writeupText   = ref(props.writeupText || '')
const savingWriteup = ref(false)

async function saveWriteup() {
  savingWriteup.value = true
  try {
    await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/writeup`,
      { method: 'POST', body: JSON.stringify({ step: 'fixed_assets_new_branches', text: writeupText.value }) }
    )
    writeupOpen.value = false
    showFlash('Write-up saved.')
  } catch (e) { showFlash('Write-up save failed.', 'error') }
  finally { savingWriteup.value = false }
}
</script>