<template>
  <ZaveroLayout legacy>
    <div class="max-w-7xl mx-auto px-4 py-8">

      <!-- Header -->
      <div class="flex items-center justify-between mb-8">
        <div>
          <h1 class="text-2xl font-bold text-white">Company Settings</h1>
          <p class="text-cyan-400 text-base mt-1">{{ company.trade_name || company.legal_name }}</p>
        </div>
        <button @click="seedDefaults" class="btn-secondary text-sm flex items-center gap-2">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
          </svg>
          Seed FRA Defaults
        </button>
      </div>

      <!-- Flash -->
      <div v-if="$page.props.flash?.success" class="mb-6 px-4 py-3 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-sm">
        {{ $page.props.flash.success }}
      </div>

      <!-- Tab Navigation -->
      <div class="flex gap-1 mb-6 bg-[#0C1829] p-1 rounded-xl overflow-x-auto">
        <button v-for="tab in tabs" :key="tab.key"
          @click="activeTab = tab.key"
          :class="['px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all',
            activeTab === tab.key ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white hover:bg-slate-700']">
          {{ tab.label }}
        </button>
      </div>

      <!-- ══ TAB: LEASING PRODUCTS ══ -->
      <div v-if="activeTab === 'leasing'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Leasing Products</h2>
          <p class="text-slate-400 text-sm mt-1">FRA-regulated asset categories for leasing financing</p>
        </div>
        <div class="card">
          <!-- List -->
          <div class="space-y-2 mb-4">
            <div v-if="leasingProducts.length === 0" class="text-slate-500 text-sm py-4 text-center">
              No products yet. Click "Seed FRA Defaults" to load the standard FRA list.
            </div>
            <div v-for="item in leasingProducts" :key="item.id"
              class="flex items-center gap-2 bg-[#0C1829] border-b border-[#1490A8] rounded-lg px-3 py-2">
              <div v-if="editingLeasing === item.id" class="flex gap-2 flex-1">
                <input v-model="leasingEditName" class="input-sm flex-1" @keyup.enter="saveLeasingProduct(item)" />
                <button @click="saveLeasingProduct(item)" class="btn-xs btn-primary">✓</button>
                <button @click="editingLeasing = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <template v-else>
                <span class="flex-1 text-sm text-slate-300">
                  {{ item.name }}
                  <span v-if="item.is_default" class="ml-2 text-xs text-blue-400 bg-blue-900/30 px-1.5 py-0.5 rounded">FRA</span>
                </span>
                <button @click="editingLeasing = item.id; leasingEditName = item.name" class="icon-btn">✎</button>
                <button @click="removeLeasingProduct(item)" class="icon-btn text-red-400">✕</button>
              </template>
            </div>
          </div>
          <!-- Add -->
          <div v-if="addingLeasing" class="flex gap-2">
            <input v-model="leasingNewName" class="input-sm flex-1" placeholder="Product name" @keyup.enter="submitLeasingProduct" />
            <button @click="submitLeasingProduct" class="btn-sm btn-primary">Add</button>
            <button @click="addingLeasing = false" class="btn-sm btn-ghost">✕</button>
          </div>
          <button v-else @click="addingLeasing = true" class="btn-sm btn-outline w-full">+ Add Product</button>
        </div>
      </div>

      <!-- ══ TAB: CONSUMER FINANCE ══ -->
      <div v-if="activeTab === 'consumer'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Consumer Finance Products</h2>
          <p class="text-slate-400 text-sm mt-1">Products offered under consumer finance licenses</p>
        </div>
        <div class="card">
          <div class="space-y-2 mb-4">
            <div v-if="consumerProducts.length === 0" class="text-slate-500 text-sm py-4 text-center">No products yet.</div>
            <div v-for="item in consumerProducts" :key="item.id"
              class="flex items-center gap-2 bg-[#0C1829] border-b border-[#1490A8] rounded-lg px-3 py-2">
              <div v-if="editingConsumer === item.id" class="flex gap-2 flex-1">
                <input v-model="consumerEditName" class="input-sm flex-1" @keyup.enter="saveConsumerProduct(item)" />
                <button @click="saveConsumerProduct(item)" class="btn-xs btn-primary">✓</button>
                <button @click="editingConsumer = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <template v-else>
                <span class="flex-1 text-sm text-slate-300">{{ item.name }}</span>
                <button @click="editingConsumer = item.id; consumerEditName = item.name" class="icon-btn">✎</button>
                <button @click="removeConsumerProduct(item)" class="icon-btn text-red-400">✕</button>
              </template>
            </div>
          </div>
          <div v-if="addingConsumer" class="flex gap-2">
            <input v-model="consumerNewName" class="input-sm flex-1" placeholder="Product name" @keyup.enter="submitConsumerProduct" />
            <button @click="submitConsumerProduct" class="btn-sm btn-primary">Add</button>
            <button @click="addingConsumer = false" class="btn-sm btn-ghost">✕</button>
          </div>
          <button v-else @click="addingConsumer = true" class="btn-sm btn-outline w-full">+ Add Product</button>
        </div>
      </div>

      <!-- ══ TAB: MICROFINANCE ══ -->
      <div v-if="activeTab === 'microfinance'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Microfinance Products</h2>
          <p class="text-slate-400 text-sm mt-1">Products offered under microfinance licenses</p>
        </div>
        <div class="card">
          <div class="space-y-2 mb-4">
            <div v-if="microfinanceProducts.length === 0" class="text-slate-500 text-sm py-4 text-center">No products yet.</div>
            <div v-for="item in microfinanceProducts" :key="item.id"
              class="flex items-center gap-2 bg-[#0C1829] border-b border-[#1490A8] rounded-lg px-3 py-2">
              <div v-if="editingMicro === item.id" class="flex gap-2 flex-1">
                <input v-model="microEditName" class="input-sm flex-1" @keyup.enter="saveMicrofinanceProduct(item)" />
                <button @click="saveMicrofinanceProduct(item)" class="btn-xs btn-primary">✓</button>
                <button @click="editingMicro = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <template v-else>
                <span class="flex-1 text-sm text-slate-300">{{ item.name }}</span>
                <button @click="editingMicro = item.id; microEditName = item.name" class="icon-btn">✎</button>
                <button @click="removeMicrofinanceProduct(item)" class="icon-btn text-red-400">✕</button>
              </template>
            </div>
          </div>
          <div v-if="addingMicro" class="flex gap-2">
            <input v-model="microNewName" class="input-sm flex-1" placeholder="Product name" @keyup.enter="submitMicrofinanceProduct" />
            <button @click="submitMicrofinanceProduct" class="btn-sm btn-primary">Add</button>
            <button @click="addingMicro = false" class="btn-sm btn-ghost">✕</button>
          </div>
          <button v-else @click="addingMicro = true" class="btn-sm btn-outline w-full">+ Add Product</button>
        </div>
      </div>

      <!-- ══ TAB: MANPOWER STRUCTURE ══ -->
      <div v-if="activeTab === 'manpower'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Manpower Structure</h2>
          <p class="text-slate-400 text-sm mt-1">Define HQ departments and their titles, plus branch staff titles</p>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

          <!-- HQ Departments -->
          <div class="card">
            <h3 class="text-white font-semibold mb-4">HQ Departments</h3>
            <div class="space-y-3 mb-4">
              <div v-for="dept in departments" :key="dept.id" class="bg-[#0C1829] border-b border-[#1490A8] rounded-lg p-3">
                <!-- Department row -->
                <div v-if="editingDept === dept.id" class="flex gap-2 mb-2">
                  <input v-model="deptEdit.department_name" class="input-sm flex-1" placeholder="Department name" />
                  <select v-model="deptEdit.cost_center" class="input-sm">
                    <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                  </select>
                  <button @click="saveDept(dept)" class="btn-xs btn-primary">✓</button>
                  <button @click="editingDept = null" class="btn-xs btn-ghost">✕</button>
                </div>
                <div v-else class="flex items-center gap-2 mb-2">
                  <span class="text-white text-sm font-medium flex-1">{{ dept.department_name }}</span>
                  <span class="badge-cc">{{ ccLabel(dept.cost_center) }}</span>
                  <button @click="startEditDept(dept)" class="icon-btn">✎</button>
                  <button @click="removeDept(dept)" class="icon-btn text-red-400">✕</button>
                </div>
                <!-- Titles under dept -->
                <div class="pl-3 border-l border-[#1490A8] space-y-1">
                  <div v-for="title in dept.titles" :key="title.id" class="flex items-center gap-2">
                    <div v-if="editingTitle === title.id" class="flex gap-2 flex-1">
                      <input v-model="titleEdit.title_name" class="input-xs flex-1" />
                      <select v-model="titleEdit.cost_center" class="input-xs">
                        <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                      </select>
                      <button @click="saveTitle(title)" class="btn-xs btn-primary">✓</button>
                      <button @click="editingTitle = null" class="btn-xs btn-ghost">✕</button>
                    </div>
                    <template v-else>
                      <span class="text-white text-xs flex-1">• {{ title.title_name }}</span>
                      <span class="badge-cc-xs">{{ ccLabel(title.cost_center) }}</span>
                      <button @click="startEditTitle(title)" class="icon-btn-xs">✎</button>
                      <button @click="removeTitle(title)" class="icon-btn-xs text-red-400">✕</button>
                    </template>
                  </div>
                  <div v-if="addingTitleToDept === dept.id" class="flex gap-2 mt-1">
                    <input v-model="newTitle.title_name" class="input-xs flex-1" placeholder="Title name" />
                    <select v-model="newTitle.cost_center" class="input-xs">
                      <option value="" disabled>Cost center</option>
                      <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                    </select>
                    <button @click="submitTitle(dept.id, false)" class="btn-xs btn-primary">Add</button>
                    <button @click="addingTitleToDept = null" class="btn-xs btn-ghost">✕</button>
                  </div>
                  <button v-else @click="startAddTitle(dept.id)" class="text-xs text-blue-400 hover:text-blue-300 mt-1">+ Add Title</button>
                </div>
              </div>
            </div>
            <div v-if="addingDept" class="flex gap-2">
              <input v-model="newDept.department_name" class="input-sm flex-1" placeholder="Department name" />
              <select v-model="newDept.cost_center" class="input-sm">
                <option value="" disabled>Cost center</option>
                <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
              </select>
              <button @click="submitDept" class="btn-sm btn-primary">Add</button>
              <button @click="addingDept = false" class="btn-sm btn-ghost">✕</button>
            </div>
            <button v-else @click="addingDept = true" class="btn-sm btn-outline w-full mt-2">+ Add Department</button>
          </div>

          <!-- Branch Titles -->
          <div class="card">
            <h3 class="text-white font-semibold mb-1">Branch Staff Titles</h3>
            <p class="text-slate-400 text-xs mb-4">Titles used for branch employees (shared across all branches)</p>
            <div class="space-y-2 mb-4">
              <div v-for="title in branchTitles" :key="title.id"
                class="flex items-center gap-2 bg-[#0C1829] border-b border-[#1490A8]  rounded-lg px-3 py-2">
                <div v-if="editingTitle === title.id" class="flex gap-2 flex-1">
                  <input v-model="titleEdit.title_name" class="input-xs flex-1" />
                  <select v-model="titleEdit.cost_center" class="input-xs">
                    <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                  </select>
                  <button @click="saveTitle(title)" class="btn-xs btn-primary">✓</button>
                  <button @click="editingTitle = null" class="btn-xs btn-ghost">✕</button>
                </div>
                <template v-else>
                  <span class="text-slate-300 text-sm flex-1">{{ title.title_name }}</span>
                  <span class="badge-cc-xs">{{ ccLabel(title.cost_center) }}</span>
                  <button @click="startEditTitle(title)" class="icon-btn-xs">✎</button>
                  <button @click="removeTitle(title)" class="icon-btn-xs text-red-400">✕</button>
                </template>
              </div>
            </div>
            <div v-if="addingBranchTitle" class="flex gap-2">
              <input v-model="newBranchTitle.title_name" class="input-sm flex-1" placeholder="Title name" />
              <select v-model="newBranchTitle.cost_center" class="input-sm">
                <option value="" disabled>Cost center</option>
                <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
              </select>
              <button @click="submitBranchTitle" class="btn-sm btn-primary">Add</button>
              <button @click="addingBranchTitle = false" class="btn-sm btn-ghost">✕</button>
            </div>
            <button v-else @click="addingBranchTitle = true" class="btn-sm btn-outline w-full mt-2">+ Add Branch Title</button>
          </div>
        </div>
      </div>

      <!-- ══ TAB: COSTS & EXPENSES ══ -->
      <div v-if="activeTab === 'expenses'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Costs & Expenses</h2>
          <p class="text-slate-400 text-sm mt-1">
            Define expense categories and their line items. CoA code enables accounting system integration.
            Tick <span class="text-purple-300 font-medium">Employee Expense</span> if the item appears in the employee expense projection,
            and/or <span class="text-amber-300 font-medium">Branch Expense</span> if it appears in the branch expense projection. An item can be both.
          </p>
        </div>
        <div class="space-y-4">
          <div v-for="cat in expenseCategories" :key="cat.id" class="card">
            <!-- Category header -->
            <div class="flex items-center gap-3 mb-3">
              <div v-if="editingCat === cat.id" class="flex gap-2 flex-1">
                <input v-model="catEdit.category_name" class="input-sm flex-1" />
                <select v-model="catEdit.cost_center" class="input-sm">
                  <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                </select>
                <button @click="saveCat(cat)" class="btn-xs btn-primary">✓</button>
                <button @click="editingCat = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <template v-else>
                <div class="w-2 h-2 rounded-full bg-blue-500 mt-0.5"></div>
                <span class="text-white font-semibold flex-1">{{ cat.category_name }}</span>
                <span class="badge-cc">{{ ccLabel(cat.cost_center) }}</span>
                <button @click="startEditCat(cat)" class="icon-btn">✎</button>
                <button @click="removeCat(cat)" class="icon-btn text-red-400">✕</button>
              </template>
            </div>
            <!-- Items -->
            <div class="pl-5 border-l border-[#1490A8] mt-2">
              <table v-if="cat.items.length" class="w-full text-sm mb-2">
                <thead>
                  <tr class="text-cyan-400 text-sm border-b border-blue-400/50">
                    <th class="text-left pb-1 pr-3 font-medium">Item Name</th>
                    <th class="text-left pb-1 pr-3 font-medium w-28">CoA Code</th>
                    <th class="text-center pb-1 pr-3 font-medium w-28">Employee<br>Expense</th>
                    <th class="text-center pb-1 pr-3 font-medium w-28">Branch<br>Expense</th>
                    <th class="pb-1 w-16"></th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-700/30">
                  <tr v-for="item in cat.items" :key="item.id">
                    <!-- Name -->
                    <td class="py-1.5 pr-3">
                      <input v-if="editingItem === item.id" v-model="itemEdit.item_name" class="input-xs w-full" />
                      <span v-else :class="['text-sm', item.is_active ? 'text-slate-300' : 'text-slate-500 line-through']">{{ item.item_name }}</span>
                    </td>
                    <!-- CoA Code -->
                    <td class="py-1.5 pr-3">
                      <input v-if="editingItem === item.id" v-model="itemEdit.coa_code" class="input-xs w-full" placeholder="CoA code" />
                      <span v-else-if="item.coa_code" class="text-xs text-slate-500 font-mono bg-[#0C1829] border-b border-[#1490A8] px-2 py-0.5 rounded">{{ item.coa_code }}</span>
                    </td>
                    <!-- Employee Expense -->
                    <td class="py-1.5 pr-3 text-center">
                      <input v-if="editingItem === item.id"
                        type="checkbox" v-model="itemEdit.is_employee_expense"
                        class="w-4 h-4 cursor-pointer" style="accent-color:#a855f7;"
                      />
                      <span v-else>
                        <span v-if="item.is_employee_expense" class="text-xs px-2 py-0.5 rounded-full bg-purple-900/40 text-purple-300 font-semibold">✓</span>
                        <span v-else class="text-slate-600 text-xs">—</span>
                      </span>
                    </td>
                    <!-- Branch Expense -->
                    <td class="py-1.5 pr-3 text-center">
                      <input v-if="editingItem === item.id"
                        type="checkbox" v-model="itemEdit.is_branch_expense"
                        class="w-4 h-4 cursor-pointer" style="accent-color:#f59e0b;"
                      />
                      <span v-else>
                        <span v-if="item.is_branch_expense" class="text-xs px-2 py-0.5 rounded-full bg-amber-900/40 text-amber-300 font-semibold">✓</span>
                        <span v-else class="text-slate-600 text-xs">—</span>
                      </span>
                    </td>
                    <!-- Actions -->
                    <td class="py-1.5">
                      <div v-if="editingItem === item.id" class="flex gap-1 justify-end">
                        <button @click="saveItem(item)" class="btn-xs btn-primary">✓</button>
                        <button @click="editingItem = null" class="btn-xs btn-ghost">✕</button>
                      </div>
                      <div v-else class="flex gap-1 justify-end">
                        <button @click="startEditItem(item)" class="icon-btn-xs">✎</button>
                        <button @click="removeItem(item)" class="icon-btn-xs text-red-400">✕</button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
              <!-- Add new item row -->
              <div v-if="addingItemToCat === cat.id" class="flex flex-wrap gap-2 mt-2 items-center">
                <input v-model="newItem.item_name" class="input-xs flex-1 min-w-40" placeholder="Expense item name" />
                <input v-model="newItem.coa_code" class="input-xs w-28" placeholder="CoA code (optional)" />
                <label class="flex items-center gap-1.5 text-xs text-purple-300 cursor-pointer select-none">
                  <input type="checkbox" v-model="newItem.is_employee_expense" class="w-3.5 h-3.5" style="accent-color:#a855f7;" />
                  Employee
                </label>
                <label class="flex items-center gap-1.5 text-xs text-amber-300 cursor-pointer select-none">
                  <input type="checkbox" v-model="newItem.is_branch_expense" class="w-3.5 h-3.5" style="accent-color:#f59e0b;" />
                  Branch
                </label>
                <button @click="submitItem(cat.id)" class="btn-xs btn-primary">Add</button>
                <button @click="addingItemToCat = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <button v-else @click="startAddItem(cat.id)" class="text-xs text-blue-400 hover:text-blue-300 mt-1">+ Add Item</button>
            </div>
          </div>
          <div v-if="addingCat" class="card">
            <div class="flex gap-2">
              <input v-model="newCat.category_name" class="input-sm flex-1" placeholder="Category name" />
              <select v-model="newCat.cost_center" class="input-sm">
                <option value="" disabled>Cost center</option>
                <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
              </select>
              <button @click="submitCat" class="btn-sm btn-primary">Add Category</button>
              <button @click="addingCat = false" class="btn-sm btn-ghost">✕</button>
            </div>
          </div>
          <button v-else @click="addingCat = true" class="btn-sm btn-outline w-full">+ Add Expense Category</button>
        </div>
      </div>

      <!-- ══ TAB: FIXED ASSETS ══ -->
      <div v-if="activeTab === 'fixed-assets'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Fixed Assets Settings</h2>
          <p class="text-slate-400 text-sm mt-1">
            All assets are General by default. Tick <span class="text-purple-300 font-medium">Employee Asset</span> if it appears in employee FA projection,
            and/or <span class="text-amber-300 font-medium">Branch Asset</span> if it appears in branch FA projection. An asset can be both.
          </p>
        </div>
        <div class="card">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-cyan-400 text-sm border-b border-cyan-400">
                <th class="text-left pb-2 pr-4">Asset Name</th>
                <th class="text-center pb-2 pr-4">Employee Asset</th>
                <th class="text-center pb-2 pr-4">Branch Asset</th>
                <th class="text-left pb-2 pr-4">Active</th>
                <th class="pb-2"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-700/50">
              <tr v-for="asset in fixedAssets" :key="asset.id">
                <!-- Name -->
                <td class="py-2 pr-4">
                  <input v-if="editingAsset === asset.id" v-model="assetEdit.asset_name" class="input-xs w-full" />
                  <span v-else class="text-slate-300">{{ asset.asset_name }}</span>
                </td>
                <!-- Employee Asset checkbox -->
                <td class="py-2 pr-4 text-center">
                  <input
                    v-if="editingAsset === asset.id"
                    type="checkbox" v-model="assetEdit.is_employee_asset"
                    class="w-4 h-4 accent-purple-500 cursor-pointer"
                  />
                  <span v-else>
                    <span v-if="asset.is_employee_asset" class="text-xs px-2 py-0.5 rounded-full bg-purple-900/40 text-purple-300 font-semibold">✓</span>
                    <span v-else class="text-slate-600 text-xs">—</span>
                  </span>
                </td>
                <!-- Branch Asset checkbox -->
                <td class="py-2 pr-4 text-center">
                  <input
                    v-if="editingAsset === asset.id"
                    type="checkbox" v-model="assetEdit.is_branch_asset"
                    class="w-4 h-4 accent-amber-500 cursor-pointer"
                  />
                  <span v-else>
                    <span v-if="asset.is_branch_asset" class="text-xs px-2 py-0.5 rounded-full bg-amber-900/40 text-amber-300 font-semibold">✓</span>
                    <span v-else class="text-slate-600 text-xs">—</span>
                  </span>
                </td>
                <!-- Active -->
                <td class="py-2 pr-4">
                  <span :class="asset.is_active ? 'text-emerald-400' : 'text-slate-500'">
                    {{ asset.is_active ? 'Active' : 'Inactive' }}
                  </span>
                </td>
                <!-- Actions -->
                <td class="py-2">
                  <div v-if="editingAsset === asset.id" class="flex gap-1 justify-end">
                    <button @click="saveAsset(asset)" class="btn-xs btn-primary">✓</button>
                    <button @click="editingAsset = null" class="btn-xs btn-ghost">✕</button>
                  </div>
                  <div v-else class="flex gap-1 justify-end">
                    <button @click="startEditAsset(asset)" class="icon-btn">✎</button>
                    <button @click="removeAsset(asset)" class="icon-btn text-red-400">✕</button>
                  </div>
                </td>
              </tr>

              <!-- Add new row -->
              <tr v-if="addingAsset">
                <td class="py-2 pr-4">
                  <input v-model="newAsset.asset_name" class="input-xs w-full" placeholder="Asset name" />
                </td>
                <td class="py-2 pr-4 text-center">
                  <input type="checkbox" v-model="newAsset.is_employee_asset" class="w-4 h-4 accent-purple-500 cursor-pointer" />
                </td>
                <td class="py-2 pr-4 text-center">
                  <input type="checkbox" v-model="newAsset.is_branch_asset" class="w-4 h-4 accent-amber-500 cursor-pointer" />
                </td>
                <td></td>
                <td class="py-2">
                  <div class="flex gap-1 justify-end">
                    <button @click="submitAsset" class="btn-xs btn-primary">Add</button>
                    <button @click="addingAsset = false" class="btn-xs btn-ghost">✕</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          <button v-if="!addingAsset" @click="addingAsset = true" class="btn-sm btn-outline mt-4 w-full">+ Add Fixed Asset</button>
        </div>
      </div>

      <!-- ══ TAB: BRANCHES ══ -->
      <div v-if="activeTab === 'branches'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Microfinance Branches</h2>
          <p class="text-slate-400 text-sm mt-1">Microfinance lending branches. Category changes are tracked with history. Start date is used in financial planning.</p>
        </div>
        <div class="card">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-cyan-400 text-sm border-b border-cyan-400 text-left">
                <th class="pb-2 pr-4">Branch Name</th>
                <th class="pb-2 pr-4">Location</th>
                <th class="pb-2 pr-4">Start Date</th>
                <th class="pb-2 pr-4">Category</th>
                <th class="pb-2 pr-4">Status</th>
                <th class="pb-2"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-700/50">
              <template v-for="branch in branches" :key="branch.id">
                <tr>
                  <td class="py-2 pr-4">
                    <input v-if="editingBranch === branch.id" v-model="branchEdit.branch_name" class="input-xs w-full" />
                    <span v-else class="text-slate-300 font-medium">{{ branch.branch_name }}</span>
                  </td>
                  <td class="py-2 pr-4">
                    <input v-if="editingBranch === branch.id" v-model="branchEdit.location" class="input-xs w-full" />
                    <span v-else class="text-slate-400 text-xs">{{ branch.location || '—' }}</span>
                  </td>
                  <td class="py-2 pr-4">
                    <input v-if="editingBranch === branch.id" v-model="branchEdit.start_date" type="date" class="input-xs w-full" />
                    <span v-else class="text-slate-400 text-xs">{{ branch.start_date ? branch.start_date.substring(0,10) : '—' }}</span>
                  </td>
                  <td class="py-2 pr-4">
                    <div v-if="editingBranch === branch.id" class="space-y-1">
                      <select v-model="branchEdit.category" class="input-xs">
                        <option v-for="cat in ['A','B','C','D','E']" :key="cat" :value="cat">{{ cat }}</option>
                      </select>
                      <input v-model="branchEdit.effective_from" type="date" class="input-xs w-full" />
                    </div>
                    <span v-else class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-blue-600/20 text-blue-400 font-bold text-xs">{{ branch.category }}</span>
                  </td>
                  <td class="py-2 pr-4">
                    <span :class="branch.is_active ? 'text-emerald-400' : 'text-slate-500'">{{ branch.is_active ? 'Active' : 'Inactive' }}</span>
                  </td>
                  <td class="py-2">
                    <div v-if="editingBranch === branch.id" class="flex gap-1 justify-end">
                      <button @click="saveBranch(branch)" class="btn-xs btn-primary">✓</button>
                      <button @click="editingBranch = null" class="btn-xs btn-ghost">✕</button>
                    </div>
                    <div v-else class="flex gap-1 justify-end">
                      <button @click="toggleBranchHistory(branch.id)" class="icon-btn text-slate-400" title="History">⟳</button>
                      <button @click="startEditBranch(branch)" class="icon-btn">✎</button>
                      <button @click="removeBranch(branch)" class="icon-btn text-red-400">✕</button>
                    </div>
                  </td>
                </tr>
                <tr v-if="showingHistory === branch.id">
                  <td colspan="5" class="pb-3 pt-0">
                    <div class="bg-[#0C1829] rounded-lg p-3 ml-4">
                      <p class="text-slate-400 text-xs font-medium mb-2">Category History</p>
                      <div v-for="h in branch.category_history" :key="h.id" class="flex gap-4 text-xs text-slate-300 mb-1">
                        <span class="w-6 h-6 flex items-center justify-center rounded-full bg-blue-900/50 text-blue-400 font-bold">{{ h.category }}</span>
                        <span>Effective: {{ h.effective_from }}</span>
                        <span class="text-slate-500">by {{ h.changed_by || 'System' }}</span>
                      </div>
                      <p v-if="!branch.category_history?.length" class="text-slate-500 text-xs">No history recorded.</p>
                    </div>
                  </td>
                </tr>
              </template>
             <tr v-if="addingBranch">
                <td class="py-2 pr-4"><input v-model="newBranch.branch_name" class="input-xs w-full" placeholder="Branch name" /></td>
                <td class="py-2 pr-4"><input v-model="newBranch.location" class="input-xs w-full" placeholder="Location" /></td>
                <td class="py-2 pr-4"><input v-model="newBranch.start_date" type="date" class="input-xs w-full" /></td>
                <td class="py-2 pr-4">
                  <select v-model="newBranch.category" class="input-xs">
                    <option v-for="cat in ['A','B','C','D','E']" :key="cat" :value="cat">{{ cat }}</option>
                  </select>
                </td>
                <td></td>
                <td class="py-2">
                  <div class="flex gap-1 justify-end">
                    <button @click="submitBranch" class="btn-xs btn-primary">Add</button>
                    <button @click="addingBranch = false" class="btn-xs btn-ghost">✕</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          <button v-if="!addingBranch" @click="addingBranch = true" class="btn-sm btn-outline mt-4 w-full">+ Add Branch</button>
        </div>
      </div>

      <!-- ══ TAB: CREDIT RATING ══ -->
      <div v-if="activeTab === 'credit-rating'">
        <div class="mb-6">
          <h2 class="text-lg font-semibold text-white">Customer Credit Rating Settings</h2>
          <p class="text-slate-400 text-sm mt-1">
            Configure the default KPI thresholds used in customer credit assessments, and customise the scorecard criterion weights per product.
          </p>
        </div>

        <!-- ── Section 1: KPI Thresholds ── -->
        <div class="card mb-6">
          <div class="flex items-center justify-between mb-4">
            <div>
              <h3 class="text-white font-semibold">KPI Policy Thresholds</h3>
              <p class="text-slate-400 text-xs mt-0.5">Default values loaded into every new assessment. Analysts can override per session.</p>
            </div>
            <button @click="saveKpiSettings" :disabled="savingKpis"
              class="btn-sm btn-primary flex items-center gap-2">
              <span v-if="kpiSaved" class="text-emerald-300">✓ Saved</span>
              <span v-else>{{ savingKpis ? 'Saving…' : 'Save KPI Defaults' }}</span>
            </button>
          </div>

          <table class="w-full text-sm">
            <thead>
              <tr class="text-cyan-400 text-sm border-b border-cyan-400 text-left">
                <th class="pb-2 pr-4 font-medium">KPI Label</th>
                <th class="pb-2 pr-4 font-medium w-24">Operator</th>
                <th class="pb-2 pr-4 font-medium w-32">Threshold</th>
                <th class="pb-2 pr-4 font-medium w-24">Unit</th>
                <th class="pb-2 w-20 text-center font-medium">Active</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-700/30">
              <tr v-for="kpi in kpiSettings" :key="kpi.kpi_key">
                <td class="py-2 pr-4">
                  <input v-model="kpi.kpi_label" class="input-xs w-full" />
                </td>
                <td class="py-2 pr-4">
                  <select v-model="kpi.threshold_operator" class="input-xs w-full">
                    <option value="gte">≥ (min)</option>
                    <option value="lte">≤ (max)</option>
                  </select>
                </td>
                <td class="py-2 pr-4">
                  <input v-model.number="kpi.threshold_value" type="number" step="0.01" class="input-xs w-full" />
                </td>
                <td class="py-2 pr-4">
                  <input v-model="kpi.unit" class="input-xs w-full" placeholder="x / % / score" />
                </td>
                <td class="py-2 text-center">
                  <input type="checkbox" v-model="kpi.is_active" class="w-4 h-4 cursor-pointer" style="accent-color:#3b82f6;" />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- ── Section 2: Scorecard Weights ── -->
        <div class="card">
          <div class="mb-4">
            <h3 class="text-white font-semibold">Scorecard Criterion Weights</h3>
            <p class="text-slate-400 text-xs mt-0.5">Customise how much each criterion contributes to the total score. All weights must sum to 100%.</p>
          </div>

          <!-- Product selector -->
          <div class="flex flex-wrap gap-2 mb-5">
            <button v-for="p in creditRatingProducts" :key="p.key"
              @click="onProductChange(p.key)"
              :class="['px-3 py-1.5 rounded-lg text-xs font-medium border transition-all',
                selectedWeightProduct === p.key
                  ? 'bg-blue-600 border-blue-500 text-white'
                  : 'border-slate-700 text-slate-400 hover:border-blue-500 hover:text-blue-300']">
              {{ p.label }}
            </button>
          </div>

          <template v-if="selectedWeightProduct">
            <!-- Weight total indicator -->
            <div class="flex items-center justify-between mb-3">
              <div :class="['text-sm font-medium', weightTotalOk ? 'text-emerald-400' : 'text-amber-400']">
                Total: {{ weightTotal.toFixed(1) }}%
                <span v-if="weightTotalOk"> ✓ Balanced</span>
                <span v-else> — must equal 100%</span>
              </div>
              <div class="flex gap-2">
                <button @click="distributeWeightsEvenly" class="btn-xs btn-ghost">Distribute Evenly</button>
                <button @click="saveWeights" :disabled="savingWeights || !weightTotalOk"
                  class="btn-xs btn-primary">
                  <span v-if="weightsSaved" class="text-emerald-300">✓ Saved</span>
                  <span v-else>{{ savingWeights ? 'Saving…' : 'Save Weights' }}</span>
                </button>
              </div>
            </div>

            <!-- Criteria table -->
            <table class="w-full text-sm">
              <thead>
                <tr class="text-slate-400 border-b border-slate-700 text-xs text-left">
                  <th class="pb-2 pr-4 font-medium">Criterion</th>
                  <th class="pb-2 pr-4 font-medium w-20">Layer</th>
                  <th class="pb-2 font-medium w-32">Weight %</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-700/30">
                <tr v-for="c in currentCriteria" :key="c.key">
                  <td class="py-2 pr-4 text-slate-300 text-sm">{{ c.label }}</td>
                  <td class="py-2 pr-4">
                    <span :class="['text-xs px-2 py-0.5 rounded-full',
                      c.layer === 'universal'
                        ? 'bg-blue-900/40 text-blue-300'
                        : 'bg-purple-900/40 text-purple-300']">
                      {{ c.layer }}
                    </span>
                  </td>
                  <td class="py-2">
                    <div class="flex items-center gap-2">
                      <input v-model.number="productWeights[c.key]"
                        type="number" step="0.5" min="0" max="100"
                        class="input-xs w-20" />
                      <span class="text-slate-500 text-xs">%</span>
                      <!-- Visual bar -->
                      <div class="flex-1 bg-slate-700 rounded-full h-1.5 max-w-24">
                        <div class="h-1.5 rounded-full transition-all"
                          :style="{ width: Math.min(productWeights[c.key] || 0, 100) + '%', background: '#3b82f6' }"/>
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </template>

          <div v-else class="text-center text-slate-500 py-10 text-sm">
            Select a product above to configure its scorecard weights.
          </div>
        </div>
      </div>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

const props = defineProps({
  company: Object,
  leasingProducts: Array,
  consumerProducts: Array,
  microfinanceProducts: Array,
  departments: Array,
  branchTitles: Array,
  expenseCategories: Array,
  fixedAssets: Array,
  branches: Array,
  costCenters: Array,
  defaultLeasingProducts: Array,
  customerCreditWeights: { type: Object, default: () => ({}) },
  customerCreditKpis:    { type: Array,  default: () => [] },
})

const tabs = [
  { key: 'leasing',        label: 'Leasing Products' },
  { key: 'consumer',       label: 'Consumer Finance' },
  { key: 'microfinance',   label: 'Microfinance' },
  { key: 'manpower',       label: 'Manpower Structure' },
  { key: 'expenses',       label: 'Costs & Expenses' },
  { key: 'fixed-assets',   label: 'Fixed Assets' },
  { key: 'branches',       label: 'Microfinance Branches' },
  { key: 'credit-rating',  label: 'Credit Rating' },
]
const activeTab = ref('leasing')

const ccLabel = (val) => ({ cost_of_service: 'Cost of Service', opex: 'OPEX', sales_marketing: 'Sales & Mktg', admin_general: 'Admin & Gen' }[val] || val)
const assetTypeLabel = (t) => ({ general: 'General', employee: 'Employee Asset', branch: 'Branch Asset' }[t] || t)
const assetTypeBadge = (t) => ({ general: 'text-xs px-2 py-0.5 rounded-full bg-slate-700 text-slate-300', employee: 'text-xs px-2 py-0.5 rounded-full bg-purple-900/40 text-purple-300', branch: 'text-xs px-2 py-0.5 rounded-full bg-amber-900/40 text-amber-300' }[t])

const cid = props.company.id
const go = (method, url, data = {}) => router[method](url, data, { preserveScroll: true })

// ── Seed ──────────────────────────────────────────────────────────────
const seedDefaults = () => go('post', route('company.settings.seed-defaults', cid))

// ── Leasing ───────────────────────────────────────────────────────────
const addingLeasing   = ref(false)
const leasingNewName  = ref('')
const editingLeasing  = ref(null)
const leasingEditName = ref('')
const submitLeasingProduct  = () => { if (!leasingNewName.value.trim()) return; go('post', route('company.settings.leasing.store', cid), { name: leasingNewName.value }); leasingNewName.value = ''; addingLeasing.value = false }
const saveLeasingProduct    = (item) => { go('put', route('company.settings.leasing.update', [cid, item.id]), { name: leasingEditName.value }); editingLeasing.value = null }
const removeLeasingProduct  = (item) => go('delete', route('company.settings.leasing.destroy', [cid, item.id]))

// ── Consumer ──────────────────────────────────────────────────────────
const addingConsumer   = ref(false)
const consumerNewName  = ref('')
const editingConsumer  = ref(null)
const consumerEditName = ref('')
const submitConsumerProduct = () => { if (!consumerNewName.value.trim()) return; go('post', route('company.settings.consumer.store', cid), { name: consumerNewName.value }); consumerNewName.value = ''; addingConsumer.value = false }
const saveConsumerProduct   = (item) => { go('put', route('company.settings.consumer.update', [cid, item.id]), { name: consumerEditName.value }); editingConsumer.value = null }
const removeConsumerProduct = (item) => go('delete', route('company.settings.consumer.destroy', [cid, item.id]))

// ── Microfinance ──────────────────────────────────────────────────────
const addingMicro   = ref(false)
const microNewName  = ref('')
const editingMicro  = ref(null)
const microEditName = ref('')
const submitMicrofinanceProduct = () => { if (!microNewName.value.trim()) return; go('post', route('company.settings.microfinance.store', cid), { name: microNewName.value }); microNewName.value = ''; addingMicro.value = false }
const saveMicrofinanceProduct   = (item) => { go('put', route('company.settings.microfinance.update', [cid, item.id]), { name: microEditName.value }); editingMicro.value = null }
const removeMicrofinanceProduct = (item) => go('delete', route('company.settings.microfinance.destroy', [cid, item.id]))

// ── Departments ───────────────────────────────────────────────────────
const addingDept  = ref(false)
const newDept     = reactive({ department_name: '', cost_center: '' })
const editingDept = ref(null)
const deptEdit    = reactive({ department_name: '', cost_center: '' })
const submitDept    = () => { go('post', route('company.settings.departments.store', cid), { ...newDept }); newDept.department_name = ''; newDept.cost_center = ''; addingDept.value = false }
const startEditDept = (d) => { editingDept.value = d.id; deptEdit.department_name = d.department_name; deptEdit.cost_center = d.cost_center }
const saveDept      = (d) => { go('put', route('company.settings.departments.update', [cid, d.id]), { ...deptEdit }); editingDept.value = null }
const removeDept    = (d) => go('delete', route('company.settings.departments.destroy', [cid, d.id]))

// ── Titles ────────────────────────────────────────────────────────────
const addingTitleToDept = ref(null)
const addingBranchTitle = ref(false)
const newTitle          = reactive({ title_name: '', cost_center: '' })
const newBranchTitle    = reactive({ title_name: '', cost_center: '' })
const editingTitle      = ref(null)
const titleEdit         = reactive({ title_name: '', cost_center: '' })
const startAddTitle    = (deptId) => { addingTitleToDept.value = deptId; newTitle.title_name = ''; newTitle.cost_center = '' }
const submitTitle      = (deptId, isBranch) => { go('post', route('company.settings.titles.store', cid), { title_name: newTitle.title_name, cost_center: newTitle.cost_center, manpower_department_id: deptId, is_branch_title: isBranch }); addingTitleToDept.value = null }
const submitBranchTitle = () => { go('post', route('company.settings.titles.store', cid), { ...newBranchTitle, is_branch_title: true }); addingBranchTitle.value = false }
const startEditTitle   = (t) => { editingTitle.value = t.id; titleEdit.title_name = t.title_name; titleEdit.cost_center = t.cost_center }
const saveTitle        = (t) => { go('put', route('company.settings.titles.update', [cid, t.id]), { ...titleEdit }); editingTitle.value = null }
const removeTitle      = (t) => go('delete', route('company.settings.titles.destroy', [cid, t.id]))

// ── Expense Categories ────────────────────────────────────────────────
const addingCat  = ref(false)
const newCat     = reactive({ category_name: '', cost_center: '' })
const editingCat = ref(null)
const catEdit    = reactive({ category_name: '', cost_center: '' })
const submitCat    = () => { go('post', route('company.settings.expense-categories.store', cid), { ...newCat }); addingCat.value = false }
const startEditCat = (c) => { editingCat.value = c.id; catEdit.category_name = c.category_name; catEdit.cost_center = c.cost_center }
const saveCat      = (c) => { go('put', route('company.settings.expense-categories.update', [cid, c.id]), { ...catEdit }); editingCat.value = null }
const removeCat    = (c) => go('delete', route('company.settings.expense-categories.destroy', [cid, c.id]))

// ── Expense Items ─────────────────────────────────────────────────────
const addingItemToCat = ref(null)
const newItem         = reactive({ item_name: '', coa_code: '', is_employee_expense: false, is_branch_expense: false })
const editingItem     = ref(null)
const itemEdit        = reactive({ item_name: '', coa_code: '', is_employee_expense: false, is_branch_expense: false })
const startAddItem  = (catId) => { addingItemToCat.value = catId; newItem.item_name = ''; newItem.coa_code = ''; newItem.is_employee_expense = false; newItem.is_branch_expense = false }
const submitItem    = (catId) => { go('post', route('company.settings.expense-items.store', [cid, catId]), { ...newItem }); addingItemToCat.value = null }
const startEditItem = (i) => { editingItem.value = i.id; itemEdit.item_name = i.item_name; itemEdit.coa_code = i.coa_code || ''; itemEdit.is_employee_expense = !!i.is_employee_expense; itemEdit.is_branch_expense = !!i.is_branch_expense }
const saveItem      = (i) => { go('put', route('company.settings.expense-items.update', [cid, i.id]), { ...itemEdit }); editingItem.value = null }
const removeItem    = (i) => go('delete', route('company.settings.expense-items.destroy', [cid, i.id]))

// ── Fixed Assets ──────────────────────────────────────────────────────
const addingAsset  = ref(false)
const newAsset     = reactive({ asset_name: '', is_employee_asset: false, is_branch_asset: false })
const editingAsset = ref(null)
const assetEdit    = reactive({ asset_name: '', is_employee_asset: false, is_branch_asset: false })
const submitAsset    = () => { go('post', route('company.settings.fixed-assets.store', cid), { ...newAsset }); addingAsset.value = false }
const startEditAsset = (a) => { editingAsset.value = a.id; assetEdit.asset_name = a.asset_name; assetEdit.is_employee_asset = !!a.is_employee_asset; assetEdit.is_branch_asset = !!a.is_branch_asset }
const saveAsset      = (a) => { go('put', route('company.settings.fixed-assets.update', [cid, a.id]), { ...assetEdit }); editingAsset.value = null }
const removeAsset    = (a) => go('delete', route('company.settings.fixed-assets.destroy', [cid, a.id]))

// ── Branches ──────────────────────────────────────────────────────────
const addingBranch   = ref(false)
const newBranch  = reactive({ branch_name: '', location: '', start_date: '', category: 'A' })
const editingBranch  = ref(null)
const branchEdit = reactive({ branch_name: '', location: '', start_date: '', category: 'A', effective_from: '', is_active: true })
const showingHistory = ref(null)
const submitBranch    = () => { go('post', route('company.settings.branches.store', cid), { ...newBranch }); addingBranch.value = false }
const startEditBranch = (b) => { editingBranch.value = b.id; Object.assign(branchEdit, { branch_name: b.branch_name, location: b.location || '', start_date: b.start_date ? b.start_date.substring(0,10) : '', category: b.category, effective_from: '', is_active: b.is_active }) }
const saveBranch      = (b) => { go('put', route('company.settings.branches.update', [cid, b.id]), { ...branchEdit }); editingBranch.value = null }
const removeBranch    = (b) => go('delete', route('company.settings.branches.destroy', [cid, b.id]))
const toggleBranchHistory = (id) => { showingHistory.value = showingHistory.value === id ? null : id }

// ── Customer Credit Rating ─────────────────────────────────────────────

// KPI thresholds — editable local copy
const kpiSettings = ref(
  props.customerCreditKpis.length
    ? props.customerCreditKpis.map(k => ({ ...k }))
    : [
        { kpi_key: 'current_ratio',      kpi_label: 'Current Ratio',              threshold_operator: 'gte', threshold_value: 1.5,  unit: 'x',     is_active: true },
        { kpi_key: 'debt_to_equity',     kpi_label: 'Debt-to-Equity Ratio',       threshold_operator: 'lte', threshold_value: 3.0,  unit: 'x',     is_active: true },
        { kpi_key: 'net_profit_margin',  kpi_label: 'Net Profit Margin',          threshold_operator: 'gte', threshold_value: 5.0,  unit: '%',     is_active: true },
        { kpi_key: 'dscr',               kpi_label: 'Debt Service Coverage Ratio',threshold_operator: 'gte', threshold_value: 1.25, unit: 'x',     is_active: true },
        { kpi_key: 'cbe_status',         kpi_label: 'CBE I-Score',                threshold_operator: 'gte', threshold_value: 600,  unit: 'score', is_active: true },
        { kpi_key: 'years_in_business',  kpi_label: 'Years in Business',          threshold_operator: 'gte', threshold_value: 2.0,  unit: 'years', is_active: true },
        { kpi_key: 'collateral_coverage',kpi_label: 'Collateral Coverage Ratio',  threshold_operator: 'gte', threshold_value: 1.2,  unit: 'x',     is_active: true },
        { kpi_key: 'loan_to_income',     kpi_label: 'Loan-to-Income Ratio',       threshold_operator: 'lte', threshold_value: 40.0, unit: '%',     is_active: true },
      ]
)
const savingKpis   = ref(false)
const kpiSaved     = ref(false)

const saveKpiSettings = () => {
  savingKpis.value = true
  router.post(
    route('company.settings.customer-credit.kpis', cid),
    { kpis: kpiSettings.value },
    {
      preserveScroll: true,
      onSuccess: () => { kpiSaved.value = true; setTimeout(() => { kpiSaved.value = false }, 2500) },
      onFinish:  () => { savingKpis.value = false },
    }
  )
}

// Scorecard weights — per product
const selectedWeightProduct = ref('')
const productWeights        = ref({})
const savingWeights         = ref(false)
const weightsSaved          = ref(false)

// All products the tool supports
const creditRatingProducts = [
  { key: 'leasing',           label: 'Leasing' },
  { key: 'ijara_mortgage',    label: 'Ijara Mortgage' },
  { key: 'direct_factoring',  label: 'Direct Factoring' },
  { key: 'reverse_factoring', label: 'Reverse Factoring' },
  { key: 'portfolio_mortgage',label: 'Portfolio Mortgage' },
  { key: 'micro_finance',     label: 'Microfinance' },
  { key: 'consumer_finance',  label: 'Consumer Finance' },
  { key: 'sukuk',             label: 'Sukuk' },
  { key: 'securitization',    label: 'Securitization' },
]

// Universal criteria keys (must match controller)
const universalKeys = [
  { key: 'repayment_history', label: 'Repayment History',        layer: 'universal' },
  { key: 'legal_status',      label: 'Legal & Regulatory Status', layer: 'universal' },
  { key: 'management_quality',label: 'Management Quality',        layer: 'universal' },
  { key: 'financial_health',  label: 'Financial Health',          layer: 'universal' },
  { key: 'collateral',        label: 'Collateral / Guarantee',    layer: 'universal' },
]

// Product-specific criteria keys
const productSpecificKeys = {
  leasing:            [
    { key: 'asset_type_liquidity',   label: 'Asset Type & Liquidity',       layer: 'product' },
    { key: 'asset_condition',        label: 'Asset Condition',               layer: 'product' },
    { key: 'ltv_ratio',              label: 'LTV Ratio',                     layer: 'product' },
    { key: 'asset_age',              label: 'Asset Age',                     layer: 'product' },
    { key: 'client_business_strength',label:'Client Business Strength',      layer: 'product' },
  ],
  ijara_mortgage:     [
    { key: 'property_valuation',  label: 'Property Valuation',               layer: 'product' },
    { key: 'location_grade',      label: 'Location Grade',                   layer: 'product' },
    { key: 'rental_yield',        label: 'Rental Yield',                     layer: 'product' },
    { key: 'title_clarity',       label: 'Title Clarity',                    layer: 'product' },
    { key: 'borrower_income',     label: 'Borrower Income Stability',        layer: 'product' },
  ],
  direct_factoring:   [
    { key: 'seller_strength',         label: 'Seller Business Strength',     layer: 'product' },
    { key: 'invoice_diversification', label: 'Invoice Diversification',      layer: 'product' },
    { key: 'buyer_quality',           label: 'Buyer Creditworthiness',       layer: 'product' },
    { key: 'invoice_validity',        label: 'Invoice Validity',             layer: 'product' },
    { key: 'sector_risk',             label: 'Sector Risk',                  layer: 'product' },
  ],
  reverse_factoring:  [
    { key: 'anchor_creditworthiness', label: 'Anchor Buyer Creditworthiness',layer: 'product' },
    { key: 'supplier_concentration',  label: 'Supplier Concentration',       layer: 'product' },
    { key: 'payment_terms',           label: 'Payment Terms & History',      layer: 'product' },
    { key: 'anchor_sector',           label: 'Anchor Sector Outlook',        layer: 'product' },
    { key: 'program_structure',       label: 'Program Structure',            layer: 'product' },
  ],
  portfolio_mortgage: [
    { key: 'borrower_income',      label: 'Borrower Income',                 layer: 'product' },
    { key: 'employment_stability', label: 'Employment Stability',            layer: 'product' },
    { key: 'debt_to_income',       label: 'Debt-to-Income Ratio',            layer: 'product' },
    { key: 'property_value',       label: 'Property Value & Title',          layer: 'product' },
    { key: 'down_payment',         label: 'Down Payment %',                  layer: 'product' },
  ],
  micro_finance:      [
    { key: 'business_activity',  label: 'Business Activity Type',            layer: 'product' },
    { key: 'household_income',   label: 'Household Income',                  layer: 'product' },
    { key: 'guarantor_quality',  label: 'Guarantor Quality',                 layer: 'product' },
    { key: 'group_solidarity',   label: 'Group Solidarity',                  layer: 'product' },
    { key: 'loan_utilization',   label: 'Loan Utilization Purpose',          layer: 'product' },
  ],
  consumer_finance:   [
    { key: 'employment_status',  label: 'Employment Status',                 layer: 'product' },
    { key: 'net_monthly_income', label: 'Net Monthly Income',                layer: 'product' },
    { key: 'debt_to_income',     label: 'Debt-to-Income Ratio',              layer: 'product' },
    { key: 'social_stability',   label: 'Social Stability',                  layer: 'product' },
    { key: 'purpose_of_loan',    label: 'Purpose of Loan',                   layer: 'product' },
  ],
  sukuk:              [
    { key: 'project_feasibility', label: 'Project Feasibility',              layer: 'product' },
    { key: 'spv_structure',       label: 'SPV Structure Quality',            layer: 'product' },
    { key: 'asset_backing',       label: 'Asset Backing Quality',            layer: 'product' },
    { key: 'cash_flow_coverage',  label: 'Cash Flow Coverage',               layer: 'product' },
    { key: 'sponsor_strength',    label: 'Sponsor / Issuer Strength',        layer: 'product' },
  ],
  securitization:     [
    { key: 'pool_quality',          label: 'Pool Asset Quality',             layer: 'product' },
    { key: 'overcollateralization', label: 'Overcollateralization Level',    layer: 'product' },
    { key: 'servicer_quality',      label: 'Servicer Capability',            layer: 'product' },
    { key: 'cash_flow_coverage',    label: 'Cash Flow Coverage',             layer: 'product' },
    { key: 'legal_structure',       label: 'Legal Structure Soundness',      layer: 'product' },
  ],
}

// Load weights for selected product (from DB or equal defaults)
const loadWeightsForProduct = (pt) => {
  if (!pt) return
  const savedForProduct = props.customerCreditWeights[pt] ?? []
  const allCriteria = [...universalKeys, ...(productSpecificKeys[pt] ?? [])]
  const defaultW    = allCriteria.length > 0 ? parseFloat((100 / allCriteria.length).toFixed(2)) : 10
  const map = {}
  savedForProduct.forEach(r => { map[r.criterion_key] = parseFloat(r.weight) })
  productWeights.value = {}
  allCriteria.forEach(c => {
    productWeights.value[c.key] = map[c.key] ?? defaultW
  })
}

const onProductChange = (pt) => {
  selectedWeightProduct.value = pt
  loadWeightsForProduct(pt)
}

const currentCriteria = computed(() => [
  ...universalKeys,
  ...(productSpecificKeys[selectedWeightProduct.value] ?? []),
])

const weightTotal = computed(() =>
  Object.values(productWeights.value).reduce((s, v) => s + parseFloat(v || 0), 0)
)
const weightTotalOk = computed(() => Math.abs(weightTotal.value - 100) < 0.5)

const distributeWeightsEvenly = () => {
  const keys = currentCriteria.value.map(c => c.key)
  const even = parseFloat((100 / keys.length).toFixed(2))
  keys.forEach(k => { productWeights.value[k] = even })
}

const saveWeights = () => {
  if (!selectedWeightProduct.value) return
  savingWeights.value = true
  const weights = currentCriteria.value.map(c => ({
    key:    c.key,
    layer:  c.layer,
    weight: parseFloat(productWeights.value[c.key] || 0),
  }))
  router.post(
    route('company.settings.customer-credit.weights', cid),
    { product_type: selectedWeightProduct.value, weights },
    {
      preserveScroll: true,
      onSuccess: () => { weightsSaved.value = true; setTimeout(() => { weightsSaved.value = false }, 2500) },
      onFinish:  () => { savingWeights.value = false },
    }
  )
}

</script>

<style scoped>
.card        { background: var(--card); border:1px solid var(--line); border-radius: 0.75rem; padding: 1.25rem; margin-bottom: 1rem; }
.input-sm    { background:var(--card); border:1px solid var(--line); color:var(--ink); font-size:0.875rem; border-radius:0.5rem; padding:0.375rem 0.75rem; outline:none; }
.input-sm:focus { border-color:#3b82f6; }
.input-xs    { background:var(--card); border:1px solid var(--line); color:var(--ink); font-size:0.75rem; border-radius:0.375rem; padding:0.25rem 0.5rem; outline:none; }
.input-xs:focus { border-color:#3b82f6; }
.btn-primary  { background:#2563eb; color:#ffffff; border-radius:0.5rem; font-weight:500; transition:background 0.15s; }
.btn-primary:hover { background:#1d4ed8; }
.btn-secondary { background:var(--card); color:var(--ink);border:1px solid var(--line); border-radius:0.5rem; font-weight:500; padding:0.5rem 1rem; transition:background 0.15s; }
.btn-secondary:hover { background:var(--surface-3); }
.btn-outline  { border:1px solid var(--line); color:var(--mute); border-radius:0.5rem; font-weight:500; transition:all 0.15s; }
.btn-outline:hover { border-color:#3b82f6; color:var(--blue-ink); }
.btn-ghost    { background:color-mix(in srgb, var(--surface-3) 50%, transparent); color:var(--mute); border-radius:0.5rem; font-weight:500; transition:background 0.15s; }
.btn-ghost:hover { background:var(--surface-3); }
.btn-sm  { padding:0.375rem 0.75rem; font-size:0.875rem; }
.btn-xs  { padding:0.25rem 0.5rem; font-size:0.75rem; }
.icon-btn    { color:var(--mute); font-size:0.875rem; padding:0 0.25rem; transition:color 0.15s; }
.icon-btn:hover { color:var(--ink); }
.icon-btn-xs { color:var(--mute); font-size:0.75rem; padding:0 0.25rem; transition:color 0.15s; }
.icon-btn-xs:hover { color:var(--ink); }
.badge-cc    { font-size:0.7rem; padding:0.15rem 0.5rem; border-radius:9999px; background:var(--card); color:var(--blue-ink); }
.badge-cc-xs { font-size:0.65rem; padding:0.1rem 0.4rem; border-radius:9999px; background:var(--card); color:var(--mute); }
</style>