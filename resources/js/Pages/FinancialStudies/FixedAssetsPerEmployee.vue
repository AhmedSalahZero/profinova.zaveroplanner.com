<template>
  <Head :title="`Fixed Assets (Per Employee) — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="fixed_assets_per_employee" :streams="revenueStreams" :statuses="sectionStatuses" />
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
                <span class="text-xs font-semibold uppercase tracking-widest" style="color:var(--k4);">Fixed Assets</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Fixed Assets Per Employee</h1>
              <p class="text-sm mt-0.5" style="color:var(--mute);">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Summary pill -->
              <div v-if="assets.length > 0"
                class="hidden md:flex items-center gap-4 rounded-lg px-4 py-2 text-xs"
                style="background:var(--card); border:1px solid var(--line);">
                <span style="color:var(--mute);">Assets: <span class="font-semibold text-white">{{ assets.length }}</span></span>
              </div>

              <!-- Write-up -->
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
                style="background:var(--card); border:1px solid var(--line); color:var(--k4);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                Write-up
              </button>

              <!-- Save -->
              <button @click="saveRows" :disabled="saving || calculating"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Calculate -->
              <button @click="calculate" :disabled="calculating || saving || assets.length === 0"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#5b21b6;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Save & Next -->
              <button @click="saveAndNext" :disabled="saving || calculating"
                class="flex items-center gap-2 text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save & Next
                  <span style="color:var(--blue-ink);">›</span>
                  <span class="text-xs" style="color:var(--blue-ink);">Branch Assets</span>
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
          ? 'background:var(--card); border:1px solid var(--line); color:var(--green-ink);'
          : 'background:var(--card); border:1px solid var(--line); color:var(--red-ink);'">
        {{ flashMsg.text }}
      </div>

      <!-- Info banner — no employee assets -->
      <div v-if="employeeAssetSettings.length === 0"
        class="mx-4 sm:mx-6 lg:mx-8 mt-6 p-5 rounded-xl"
        style="background:var(--card); border:1px solid color-mix(in srgb, var(--amber-ink) 35%, var(--line));">
        <div class="flex items-start gap-3">
          <svg class="w-5 h-5 mt-0.5 flex-shrink-0" style="color:var(--amber-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          <div>
            <p class="font-semibold" style="color:var(--amber-ink);">No Employee Fixed Assets Configured</p>
            <p class="text-sm mt-1" style="color:var(--amber-ink);">
              Go to <strong>Company Settings → Fixed Assets</strong> and tag assets as <strong>Employee Assets</strong> first.
            </p>
          </div>
        </div>
      </div>

      <!-- Info about logic -->
      <div class="mx-4 sm:mx-6 lg:mx-8 mt-4 p-4 rounded-lg"
        style="background:var(--card); border:1px solid var(--line);">
        <div class="flex items-start gap-3">
          <svg class="w-4 h-4 mt-0.5 flex-shrink-0" style="color:var(--blue-ink);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          <p class="text-xs" style="color:var(--blue-ink);">
            <strong style="color:var(--blue-ink);">Logic:</strong> Employee assets are purchased when a new hire joins. The purchase date equals the hiring start date from the <strong>Manpower Projection</strong> or <strong>Microfinance Branches</strong> plan — not a fixed date you enter here. Define the asset, which departments/titles receive it, cost, and depreciation.
          </p>
        </div>
      </div>

      <!-- ── CONTENT ── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-6 space-y-5">

        <!-- Add button -->
        <div class="flex items-center justify-between">
          <p class="text-sm" style="color:var(--mute);">Define per-employee assets — purchased at each new employee's start date.</p>
          <button @click="addAsset"
            class="flex items-center gap-2 text-white text-sm font-semibold px-4 py-2 rounded-lg"
            style="background:var(--card);">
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
          <div class="text-5xl mb-3">👤</div>
          <p class="text-sm" style="color:var(--faint);">No employee assets yet. Click "Add Asset" to begin.</p>
        </div>

        <!-- ── Asset Cards ── -->
        <div v-for="(asset, idx) in assets" :key="asset._uid"
          class="rounded-xl overflow-visible"
          style="background:var(--card); border:1px solid var(--line);">

          <!-- Card header -->
          <div class="px-5 py-3 flex items-center justify-between" style="border-bottom:1px solid var(--line);">
            <div class="flex items-center gap-3">
              <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--k4);">Asset #{{ idx + 1 }}</span>
              <span v-if="asset.asset_name" class="text-white text-sm font-medium">— {{ asset.asset_name }}</span>
              <span v-if="asset.unit_amount > 0"
                class="text-xs px-2 py-0.5 rounded-full"
                style="background:var(--card); border:1px solid var(--line); color:var(--k4);">
                {{ fmt(asset.unit_amount) }} / employee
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

            <!-- ROW 1: Core fields — no start/end date -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-8 gap-4 items-end">

              <!-- Asset Name -->
              <div class="xl:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Asset Name</label>
                <select v-model="asset.asset_name"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option value="">— Select Asset —</option>
                  <option v-for="a in employeeAssetSettings" :key="a.id" :value="a.asset_name">{{ a.asset_name }}</option>
                </select>
              </div>

              <!-- Unit Amount (per employee) -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Unit Amount / Employee</label>
                <input type="number" min="0" step="0.01" v-model.number="asset.unit_amount"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);"/>
              </div>

              <!-- Unit Amount Annual Increase % -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Unit Amt. Inc. %</label>
                <div class="flex items-center gap-1">
                  <input type="number" min="0" max="100" step="0.1" v-model.number="asset.unit_amount_increase_pct"
                    class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                    style="background:var(--card); border:1px solid var(--line);" placeholder="0"/>
                  <span style="color:var(--mute);" class="text-sm">%</span>
                </div>
              </div>

              <!-- Depreciation Duration -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Dep. Duration</label>
                <select v-model.number="asset.depreciation_duration"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option :value="0">No Depreciation</option>
                  <option v-for="y in 20" :key="y" :value="y">{{ y }} Year{{ y > 1 ? 's' : '' }}</option>
                </select>
              </div>

              <!-- Replacement Cost % (phase 6: the % of the asset's gross bought again every interval, as Vero) -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Replacement Cost %</label>
                <div class="flex items-center gap-1">
                  <input type="number" min="0" max="100" step="0.1" v-model.number="asset.replacement_cost_pct" data-test="replacement-cost"
                    class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                    style="background:var(--card); border:1px solid var(--line);"/>
                  <span style="color:var(--mute);" class="text-sm">%</span>
                </div>
              </div>

              <!-- Replacement Interval -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Replacement Interval</label>
                <select v-model="asset.replacement_interval" data-test="replacement-interval"
                  class="w-full rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:ring-1"
                  style="background:var(--card); border:1px solid var(--line);">
                  <option value="1y">1 Year</option>
                  <option value="2y">2 Years</option>
                  <option value="3y">3 Years</option>
                  <option value="4y">4 Years</option>
                  <option value="5y">5 Years</option>
                </select>
              </div>

              <!-- Admin Dep % -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Admin Dep. %</label>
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
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">Cost of Service Dep. %</label>
                <div class="rounded-lg px-3 py-2 font-semibold text-sm flex items-center justify-between"
                  style="background:var(--card); border:1px solid color-mix(in srgb, var(--k4) 35%, var(--line)); color:var(--k4);">
                  {{ asset.cos_dep_pct.toFixed(1) }}
                  <span style="color:var(--faint);" class="text-xs font-normal">%</span>
                </div>
              </div>

              <!-- CoS Dep Allocation -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">CoS Dep. Allocation</label>
                <button @click="openAllocModal(idx)"
                  class="w-full flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                  :style="asset.product_allocation && asset.product_allocation.length > 0
                    ? 'background:var(--card); border:1px solid #7c3aed60; color:var(--k4);'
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
            </div>

            <!-- ROW 2: Department & Title selectors (multi-select pills) -->
            <div class="pt-4 grid grid-cols-1 md:grid-cols-2 gap-4" style="border-top:1px solid var(--line);">

              <!-- Apply to Departments -->
              <div class="relative" data-dropdown>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">
                  Apply to Departments
                  <span class="ml-1 font-normal normal-case" style="color:var(--mute);">(leave empty = all departments)</span>
                </label>
                <div class="min-h-[40px] rounded-lg px-3 py-2 flex flex-wrap gap-1.5 cursor-pointer"
                  style="background:var(--card); border:1px solid var(--line);"
                  @click.stop="toggleDeptDropdown(idx, $event)">
                  <span v-for="deptId in asset.applied_departments" :key="deptId"
                    class="flex items-center gap-1 text-xs px-2 py-0.5 rounded-full font-medium"
                    style="background:var(--card); border:1px solid #7c3aed; color:var(--k4);">
                    {{ getDeptName(deptId) }}
                    <button @click.stop="removeDept(asset, deptId)"
                      class="text-purple-400 hover:text-white ml-0.5">×</button>
                  </span>
                  <span v-if="asset.applied_departments.length === 0" style="color:var(--faint);" class="text-xs py-0.5">All departments</span>
                </div>
                <!-- Dept dropdown — teleported to body to escape any overflow clipping -->
                <Teleport to="body">
                  <div v-if="deptDropdownOpen === idx"
                    data-dropdown
                    class="rounded-lg shadow-2xl overflow-auto max-h-48"
                    style="position:fixed; z-index:99999; background:var(--surface-2); border:1px solid var(--line); min-width:220px;"
                    :style="deptDropdownStyle">
                    <div v-if="departments.length === 0"
                      class="px-4 py-3 text-xs" style="color:var(--faint);">No departments configured</div>
                    <div v-for="dept in departments" :key="dept.id"
                      @click.stop="toggleDept(asset, dept.id)"
                      class="flex items-center gap-2 px-4 py-2 cursor-pointer text-sm"
                      :style="asset.applied_departments.includes(dept.id)
                        ? 'background:var(--card); color:var(--k4);'
                        : 'color:var(--mute);'"
                      onmouseover="if(!this.style.background.includes('2e1065')) this.style.background='var(--blue-soft)'"
                      onmouseout="if(!this.style.background.includes('2e1065')) this.style.background='transparent'">
                      <span :style="asset.applied_departments.includes(dept.id) ? 'color:var(--k4);' : 'color:var(--faint);'">✓</span>
                      {{ dept.name }}
                    </div>
                  </div>
                </Teleport>
              </div>

              <!-- Apply to Job Titles -->
              <div class="relative" data-dropdown>
                <label class="block text-xs font-semibold uppercase tracking-widest mb-1" style="color:var(--k4);">
                  Apply to Job Titles
                  <span class="ml-1 font-normal normal-case" style="color:var(--mute);">(leave empty = all titles)</span>
                </label>
                <div class="min-h-[40px] rounded-lg px-3 py-2 flex flex-wrap gap-1.5 cursor-pointer"
                  style="background:var(--blue-soft); border:1px solid var(--line);"
                  @click.stop="toggleTitleDropdown(idx, $event)">
                  <span v-for="titleId in asset.applied_titles" :key="titleId"
                    class="flex items-center gap-1 text-xs px-2 py-0.5 rounded-full font-medium"
                    style="background:var(--card); border:1px solid color-mix(in srgb, var(--cyan) 35%, var(--line)); color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">
                    {{ getTitleName(titleId) }}
                    <button @click.stop="removeTitle(asset, titleId)"
                      class="text-teal-400 hover:text-white ml-0.5">×</button>
                  </span>
                  <span v-if="asset.applied_titles.length === 0" style="color:var(--faint);" class="text-xs py-0.5">All titles</span>
                </div>
                <!-- Title dropdown — teleported to body to escape any overflow clipping -->
                <Teleport to="body">
                  <div v-if="titleDropdownOpen === idx"
                    data-dropdown
                    class="rounded-lg shadow-2xl overflow-auto max-h-48"
                    style="position:fixed; z-index:99999; background:var(--card); border:1px solid var(--line); min-width:220px;"
                    :style="titleDropdownStyle">
                    <div v-if="filteredTitles(asset).length === 0"
                      class="px-4 py-3 text-xs" style="color:var(--faint);">
                      {{ asset.applied_departments.length > 0 ? 'No titles in selected departments' : 'No titles configured' }}
                    </div>
                    <div v-for="title in filteredTitles(asset)" :key="title.id"
                      @click.stop="toggleTitle(asset, title.id)"
                      class="flex items-center gap-2 px-4 py-2 cursor-pointer text-sm"
                      :style="asset.applied_titles.includes(title.id)
                        ? 'background:var(--cyan-soft); color:color-mix(in srgb, var(--cyan) 72%, var(--ink));'
                        : 'color:var(--mute);'"
                      onmouseover="if(!this.style.background.includes('134e4a')) this.style.background='var(--blue-soft)'"
                      onmouseout="if(!this.style.background.includes('134e4a')) this.style.background='transparent'">
                      <span :style="asset.applied_titles.includes(title.id) ? 'color:var(--green-ink);' : 'color:var(--faint);'">✓</span>
                      <span>{{ title.title_name }}</span>
                      <span class="ml-auto text-xs" style="color:var(--faint);">{{ getDeptName(title.manpower_department_id) }}</span>
                    </div>
                  </div>
                </Teleport>
              </div>
            </div>

          </div><!-- /card body -->
        </div><!-- /v-for -->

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
                Distribute <span style="color:var(--k4);" class="font-semibold">CoS Dep. {{ allocModal.cosDep }}%</span> across revenue streams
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
              :style="allocModal.mode === 'revenue' ? 'background:var(--green-soft); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);' : 'background:var(--blue-soft); border:1px solid var(--line); color:var(--mute);'"
              class="flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm font-medium transition-colors">
              <span class="w-4 h-4 rounded-full border-2 flex items-center justify-center flex-shrink-0"
                :style="allocModal.mode === 'revenue' ? 'border-color:#34d399;' : 'border-color:var(--line);'">
                <span v-if="allocModal.mode === 'revenue'" class="w-2 h-2 rounded-full" style="background:#34d399;"></span>
              </span>
              By Revenue %
            </button>
            <button @click="setAllocMode('manual')"
              :style="allocModal.mode === 'manual' ? 'background:color-mix(in srgb, var(--k4) 14%, var(--card)); border:1px solid #7c3aed; color:var(--k4);' : 'background:var(--blue-soft); border:1px solid var(--line); color:var(--mute);'"
              class="flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm font-medium transition-colors">
              <span class="w-4 h-4 rounded-full border-2 flex items-center justify-center flex-shrink-0"
                :style="allocModal.mode === 'manual' ? 'border-color:#a78bfa;' : 'border-color:var(--line);'">
                <span v-if="allocModal.mode === 'manual'" class="w-2 h-2 rounded-full" style="background:#a78bfa;"></span>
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
                  style="background:var(--card); border:1px solid #7c3aed40; color:var(--k4);">
                  {{ row.product_name }}
                </div>
                <div class="flex justify-end">
                  <input type="number" min="0" max="100" step="0.01"
                    v-model.number="row.pct"
                    :readonly="allocModal.mode === 'revenue'"
                    :style="allocModal.mode === 'revenue'
                      ? 'background:var(--card); border:1px solid #7c3aed40; color:var(--k4); cursor:not-allowed;'
                      : 'background:var(--card); border:1px solid var(--line); color:white;'"
                    class="w-28 rounded-lg px-3 py-2 text-sm text-right focus:outline-none"/>
                </div>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-4 items-center mt-3 pt-3" style="border-top:1px solid var(--line);">
              <div class="rounded-lg px-3 py-2 text-sm font-bold"
                style="background:#2e106520; border:1px solid #7c3aed40; color:var(--k4);">Total</div>
              <div class="flex justify-end">
                <div :style="allocTotal === 100
                    ? 'background:var(--card); border:1px solid color-mix(in srgb, var(--green-ink) 35%, var(--line)); color:var(--green-ink);'
                    : 'background:var(--card); border:1px solid #dc2626; color:var(--red-ink);'"
                  class="w-28 rounded-lg px-3 py-2 text-sm text-right font-bold">
                  {{ allocTotal.toFixed(2) }}%
                </div>
              </div>
            </div>
          </div>

          <div class="px-6 py-4 flex justify-end gap-3" style="border-top:1px solid var(--line);">
            <button @click="allocModal.open = false"
              class="px-4 py-2 rounded-lg text-sm"
              style="background:var(--blue-soft); border:1px solid var(--line); color:var(--mute);">Cancel</button>
            <button @click="saveAlloc" :disabled="allocTotal !== 100"
              class="px-5 py-2 rounded-lg text-sm font-semibold text-white disabled:opacity-40"
              style="background:#5b21b6;">Save Allocation</button>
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
          <div class="flex items-center justify-between px-6 py-4 sticky top-0 z-10" style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div>
              <h3 class="text-white font-semibold text-lg">👤 Per-Employee Assets Write-up</h3>
              <p class="text-xs mt-0.5" style="color:var(--mute);">{{ study.name }}</p>
            </div>
            <button @click="writeupOpen = false" style="color:var(--mute);">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <div class="p-6 flex-1 space-y-6">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest mb-3" style="color:var(--k4);">Asset Summary</p>
              <div class="rounded-lg overflow-hidden" style="border:1px solid var(--line);">
                <table class="w-full text-sm">
                  <thead>
                    <tr style="background:var(--blue-soft);">
                      <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Asset</th>
                      <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Cost / Employee</th>
                      <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-widest" style="color:var(--mute);">Dep. Years</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(asset, i) in assets" :key="i" style="border-top:1px solid var(--line);">
                      <td class="px-4 py-2 text-white">{{ asset.asset_name || '(unnamed)' }}</td>
                      <td class="px-4 py-2 text-right" style="color:var(--k4);">{{ fmt(asset.unit_amount) }}</td>
                      <td class="px-4 py-2 text-right" style="color:var(--mute);">{{ asset.depreciation_duration || '—' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
            <div>
              <label class="block text-xs font-semibold uppercase tracking-widest mb-2" style="color:var(--k4);">Narrative</label>
              <textarea v-model="writeupText" rows="8"
                class="w-full rounded-lg px-4 py-3 text-sm resize-none focus:outline-none"
                style="background:var(--card); border:1px solid var(--line); color:var(--ink);"
                placeholder="Describe the employee asset policy, coverage by department/title, and procurement approach…"/>
            </div>
          </div>
          <div class="px-6 py-4 flex justify-end gap-3 sticky bottom-0" style="background:var(--surface-2); border-top:1px solid var(--line);">
            <button @click="writeupOpen = false"
              class="px-4 py-2 rounded-lg text-sm"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);">Close</button>
            <button @click="saveWriteup" :disabled="savingWriteup"
              class="px-5 py-2 rounded-lg text-sm font-semibold text-white disabled:opacity-50"
              style="background:#5b21b6;">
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
  company:               Object,
  study:                 Object,
  products:              Array,
  sectionStatuses:       { type: Object, default: () => ({}) },
  revenueStreams:        { type: Array, default: () => [] },
  employeeAssetSettings: { type: Array, default: () => [] },
  departments:           { type: Array, default: () => [] },
  allTitles:             { type: Array, default: () => [] },
  savedAssets:           { type: Array, default: () => [] },
  writeupText:           { type: String, default: '' },
})

// ── Status badge ──────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_per_employee
  if (s?.is_calculated && !s?.needs_recalculation) return 'text-xs px-2 py-0.5 rounded-full font-medium bg-green-900/40 border border-green-700/50 text-green-300'
  if (s?.needs_recalculation) return 'text-xs px-2 py-0.5 rounded-full font-medium bg-amber-900/40 border border-amber-700/50 text-amber-300'
  if (s?.is_saved) return 'text-xs px-2 py-0.5 rounded-full font-medium bg-blue-900/40 border border-blue-700/50 text-blue-300'
  return 'text-xs px-2 py-0.5 rounded-full font-medium bg-[#0C1829] border border-blue-700/50 text-gray-500'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.fixed_assets_per_employee
  if (s?.is_calculated && !s?.needs_recalculation) return '● Calculated'
  if (s?.needs_recalculation) return '● Stale'
  if (s?.is_saved) return '● Saved'
  return '○ Not started'
})

function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Lookup helpers ────────────────────────────────────────────
function getDeptName(id) {
  return props.departments.find(d => d.id === id)?.name || `Dept ${id}`
}
function getTitleName(id) {
  return props.allTitles.find(t => t.id === id)?.title_name || `Title ${id}`
}
function filteredTitles(asset) {
  if (asset.applied_departments.length === 0) return props.allTitles
  return props.allTitles.filter(t => asset.applied_departments.includes(t.manpower_department_id))
}

// ── Dropdown state ────────────────────────────────────────────
const deptDropdownOpen  = ref(null)
const titleDropdownOpen = ref(null)
const deptDropdownStyle  = ref({})
const titleDropdownStyle = ref({})

function calcDropdownStyle(rect) {
  const dropdownH = 192 // max-h-48 = 12rem = 192px
  const viewH = window.innerHeight
  const spaceBelow = viewH - rect.bottom
  const spaceAbove = rect.top
  const openUpward = spaceBelow < dropdownH + 8 && spaceAbove > spaceBelow
  return {
    left:   rect.left + 'px',
    width:  rect.width + 'px',
    ...(openUpward
      ? { bottom: (viewH - rect.top + 4) + 'px', top: 'auto' }
      : { top: (rect.bottom + 4) + 'px', bottom: 'auto' }
    ),
  }
}

function toggleDeptDropdown(idx, event) {
  titleDropdownOpen.value = null
  if (deptDropdownOpen.value === idx) {
    deptDropdownOpen.value = null
    return
  }
  const rect = event.currentTarget.getBoundingClientRect()
  deptDropdownStyle.value = calcDropdownStyle(rect)
  deptDropdownOpen.value = idx
}
function toggleTitleDropdown(idx, event) {
  deptDropdownOpen.value = null
  if (titleDropdownOpen.value === idx) {
    titleDropdownOpen.value = null
    return
  }
  const rect = event.currentTarget.getBoundingClientRect()
  titleDropdownStyle.value = calcDropdownStyle(rect)
  titleDropdownOpen.value = idx
}

// Close dropdowns on outside click
if (typeof window !== 'undefined') {
  window.addEventListener('click', (e) => {
    if (!e.target.closest('[data-dropdown]')) {
      deptDropdownOpen.value = null
      titleDropdownOpen.value = null
    }
  })
}

function toggleDept(asset, deptId) {
  const i = asset.applied_departments.indexOf(deptId)
  if (i === -1) {
    asset.applied_departments.push(deptId)
  } else {
    asset.applied_departments.splice(i, 1)
    // Remove titles that belong to this dept
    asset.applied_titles = asset.applied_titles.filter(tid => {
      const title = props.allTitles.find(t => t.id === tid)
      return title && title.manpower_department_id !== deptId
    })
  }
}
function removeDept(asset, deptId) {
  toggleDept(asset, deptId)
}
function toggleTitle(asset, titleId) {
  const i = asset.applied_titles.indexOf(titleId)
  if (i === -1) asset.applied_titles.push(titleId)
  else asset.applied_titles.splice(i, 1)
}
function removeTitle(asset, titleId) {
  toggleTitle(asset, titleId)
}

// ── Assets ────────────────────────────────────────────────────
let _uid = 0
function newAsset() {
  return {
    _uid: ++_uid,
    asset_name: '',
    unit_amount: 0,
    unit_amount_increase_pct: 0,
    depreciation_duration: 3,
    admin_dep_pct: 0,
    cos_dep_pct: 100,
    product_allocation: [],
    alloc_mode: 'revenue',
    applied_departments: [],
    applied_titles: [],
    replacement_cost_pct: 0,
    replacement_interval: '5y',
  }
}

const assets = reactive(
  (props.savedAssets || []).map(a => ({ _uid: ++_uid, replacement_cost_pct: 0, replacement_interval: '5y', ...a, applied_departments: a.applied_departments || [], applied_titles: a.applied_titles || [] }))
)

function addAsset() { assets.push(newAsset()) }
function removeAsset(idx) { assets.splice(idx, 1) }

function syncCosDep(asset) {
  asset.cos_dep_pct = Math.max(0, 100 - (asset.admin_dep_pct || 0))
}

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
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee/save`,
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
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee/calculate`,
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
      `/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/per-employee/save`,
      { method: 'POST', body: JSON.stringify({ assets_data: payload }) }
    )
    const json = await res.json()
    if (json.success) {
      router.visit(`/companies/${props.company.id}/financial-studies/${props.study.id}/fixed-assets/new-branches`)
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
      { method: 'POST', body: JSON.stringify({ step: 'fixed_assets_per_employee', text: writeupText.value }) }
    )
    writeupOpen.value = false
    showFlash('Write-up saved.')
  } catch (e) { showFlash('Write-up save failed.', 'error') }
  finally { savingWriteup.value = false }
}
</script>