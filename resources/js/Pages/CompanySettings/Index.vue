<template>
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <p class="eyebrow">Settings</p>
        <h2>Company Settings</h2>
        <p class="lead mb0">{{ company.trade_name || company.legal_name }}</p>
      </div>
      <div class="actions">
        <button type="button" class="btn btn-line" @click="seedDefaults">↻ Seed FRA Defaults</button>
      </div>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>

    <nav class="subtabs" aria-label="Settings">
      <button v-for="tab in tabs" :key="tab.key" type="button" :class="{ on: activeTab === tab.key }" :aria-pressed="String(activeTab === tab.key)" @click="activeTab = tab.key">{{ tab.label }}</button>
    </nav>

    <section v-if="activeTab === 'leasing'" class="cg-tab">
      <div>
        <h3 class="mb0">Leasing Products</h3>
        <p class="small mute mb0">FRA-regulated asset categories for leasing financing</p>
      </div>
      <div class="card">
        <p v-if="leasingProducts.length === 0" class="small mute tc cg-empty">No products yet. Click "Seed FRA Defaults" to load the standard FRA list.</p>
        <ul v-else class="cg-list">
          <li v-for="item in leasingProducts" :key="item.id" class="cg-item">
            <template v-if="editingLeasing === item.id">
              <input v-model="leasingEditName" class="inp cg-grow" aria-label="Product name" @keyup.enter="saveLeasingProduct(item)" />
              <button type="button" class="btn sm" @click="saveLeasingProduct(item)">Save</button>
              <button type="button" class="btn btn-line sm" @click="editingLeasing = null">Cancel</button>
            </template>
            <template v-else>
              <span class="cg-grow">{{ item.name }} <span v-if="item.is_default" class="badge cg-tone tone-blue">FRA</span></span>
              <button type="button" class="cg-ic" :aria-label="'Edit ' + item.name" @click="editingLeasing = item.id; leasingEditName = item.name">✎</button>
              <button type="button" class="cg-ic dng" :aria-label="'Remove ' + item.name" @click="removeLeasingProduct(item)">✕</button>
            </template>
          </li>
        </ul>
        <div v-if="addingLeasing" class="row gap2 cg-add">
          <input v-model="leasingNewName" class="inp cg-grow" placeholder="Product name" aria-label="New product name" @keyup.enter="submitLeasingProduct" />
          <button type="button" class="btn sm" @click="submitLeasingProduct">Add</button>
          <button type="button" class="btn btn-line sm" @click="addingLeasing = false">Cancel</button>
        </div>
        <button v-else type="button" class="btn btn-line sm cg-full" @click="addingLeasing = true">+ Add Product</button>
      </div>
    </section>

    <section v-if="activeTab === 'consumer'" class="cg-tab">
      <div>
        <h3 class="mb0">Consumer Finance Products</h3>
        <p class="small mute mb0">Products offered under consumer finance licenses</p>
      </div>
      <div class="card">
        <p v-if="consumerProducts.length === 0" class="small mute tc cg-empty">No products yet.</p>
        <ul v-else class="cg-list">
          <li v-for="item in consumerProducts" :key="item.id" class="cg-item">
            <template v-if="editingConsumer === item.id">
              <input v-model="consumerEditName" class="inp cg-grow" aria-label="Product name" @keyup.enter="saveConsumerProduct(item)" />
              <button type="button" class="btn sm" @click="saveConsumerProduct(item)">Save</button>
              <button type="button" class="btn btn-line sm" @click="editingConsumer = null">Cancel</button>
            </template>
            <template v-else>
              <span class="cg-grow">{{ item.name }} </span>
              <button type="button" class="cg-ic" :aria-label="'Edit ' + item.name" @click="editingConsumer = item.id; consumerEditName = item.name">✎</button>
              <button type="button" class="cg-ic dng" :aria-label="'Remove ' + item.name" @click="removeConsumerProduct(item)">✕</button>
            </template>
          </li>
        </ul>
        <div v-if="addingConsumer" class="row gap2 cg-add">
          <input v-model="consumerNewName" class="inp cg-grow" placeholder="Product name" aria-label="New product name" @keyup.enter="submitConsumerProduct" />
          <button type="button" class="btn sm" @click="submitConsumerProduct">Add</button>
          <button type="button" class="btn btn-line sm" @click="addingConsumer = false">Cancel</button>
        </div>
        <button v-else type="button" class="btn btn-line sm cg-full" @click="addingConsumer = true">+ Add Product</button>
      </div>
    </section>

    <section v-if="activeTab === 'microfinance'" class="cg-tab">
      <div>
        <h3 class="mb0">Microfinance Products</h3>
        <p class="small mute mb0">Products offered under microfinance licenses</p>
      </div>
      <div class="card">
        <p v-if="microfinanceProducts.length === 0" class="small mute tc cg-empty">No products yet.</p>
        <ul v-else class="cg-list">
          <li v-for="item in microfinanceProducts" :key="item.id" class="cg-item">
            <template v-if="editingMicro === item.id">
              <input v-model="microEditName" class="inp cg-grow" aria-label="Product name" @keyup.enter="saveMicrofinanceProduct(item)" />
              <button type="button" class="btn sm" @click="saveMicrofinanceProduct(item)">Save</button>
              <button type="button" class="btn btn-line sm" @click="editingMicro = null">Cancel</button>
            </template>
            <template v-else>
              <span class="cg-grow">{{ item.name }} </span>
              <button type="button" class="cg-ic" :aria-label="'Edit ' + item.name" @click="editingMicro = item.id; microEditName = item.name">✎</button>
              <button type="button" class="cg-ic dng" :aria-label="'Remove ' + item.name" @click="removeMicrofinanceProduct(item)">✕</button>
            </template>
          </li>
        </ul>
        <div v-if="addingMicro" class="row gap2 cg-add">
          <input v-model="microNewName" class="inp cg-grow" placeholder="Product name" aria-label="New product name" @keyup.enter="submitMicrofinanceProduct" />
          <button type="button" class="btn sm" @click="submitMicrofinanceProduct">Add</button>
          <button type="button" class="btn btn-line sm" @click="addingMicro = false">Cancel</button>
        </div>
        <button v-else type="button" class="btn btn-line sm cg-full" @click="addingMicro = true">+ Add Product</button>
      </div>
    </section>

    <section v-if="activeTab === 'manpower'" class="cg-tab">
      <div>
        <h3 class="mb0">Manpower Structure</h3>
        <p class="small mute mb0">Define HQ departments and their titles, plus branch staff titles</p>
      </div>
      <div class="cg-two">
        <div class="card">
          <h3>HQ Departments</h3>
          <ul class="cg-list">
            <li v-for="dept in departments" :key="dept.id" class="cg-item cg-dept">
              <div v-if="editingDept === dept.id" class="row gap2 cg-line">
                <input v-model="deptEdit.department_name" class="inp cg-grow" placeholder="Department name" aria-label="Department name" />
                <select v-model="deptEdit.cost_center" class="sel" aria-label="Cost center"><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
                <button type="button" class="btn sm" @click="saveDept(dept)">Save</button>
                <button type="button" class="btn btn-line sm" @click="editingDept = null">Cancel</button>
              </div>
              <div v-else class="row gap2 cg-line">
                <strong class="cg-grow">{{ dept.department_name }}</strong>
                <span class="badge cg-flat">{{ ccLabel(dept.cost_center) }}</span>
                <button type="button" class="cg-ic" :aria-label="'Edit ' + dept.department_name" @click="startEditDept(dept)">✎</button>
                <button type="button" class="cg-ic dng" :aria-label="'Remove ' + dept.department_name" @click="removeDept(dept)">✕</button>
              </div>
              <ul class="cg-titles">
                <li v-for="title in dept.titles" :key="title.id" class="row gap2">
                  <template v-if="editingTitle === title.id">
                    <input v-model="titleEdit.title_name" class="inp cg-grow" aria-label="Title name" />
                    <select v-model="titleEdit.cost_center" class="sel" aria-label="Cost center"><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
                    <button type="button" class="btn sm" @click="saveTitle(title)">Save</button>
                    <button type="button" class="btn btn-line sm" @click="editingTitle = null">Cancel</button>
                  </template>
                  <template v-else>
                    <span class="small cg-grow">• {{ title.title_name }}</span>
                    <span class="badge cg-flat">{{ ccLabel(title.cost_center) }}</span>
                    <button type="button" class="cg-ic" :aria-label="'Edit ' + title.title_name" @click="startEditTitle(title)">✎</button>
                    <button type="button" class="cg-ic dng" :aria-label="'Remove ' + title.title_name" @click="removeTitle(title)">✕</button>
                  </template>
                </li>
                <li v-if="addingTitleToDept === dept.id" class="row gap2">
                  <input v-model="newTitle.title_name" class="inp cg-grow" placeholder="Title name" aria-label="New title name" />
                  <select v-model="newTitle.cost_center" class="sel" aria-label="Cost center"><option value="" disabled>Cost center</option><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
                  <button type="button" class="btn sm" @click="submitTitle(dept.id, false)">Add</button>
                  <button type="button" class="btn btn-line sm" @click="addingTitleToDept = null">Cancel</button>
                </li>
                <li v-else><button type="button" class="cg-link" @click="startAddTitle(dept.id)">+ Add Title</button></li>
              </ul>
            </li>
          </ul>
          <div v-if="addingDept" class="row gap2 cg-add">
            <input v-model="newDept.department_name" class="inp cg-grow" placeholder="Department name" aria-label="New department name" />
            <select v-model="newDept.cost_center" class="sel" aria-label="Cost center"><option value="" disabled>Cost center</option><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
            <button type="button" class="btn sm" @click="submitDept">Add</button>
            <button type="button" class="btn btn-line sm" @click="addingDept = false">Cancel</button>
          </div>
          <button v-else type="button" class="btn btn-line sm cg-full" @click="addingDept = true">+ Add Department</button>
        </div>

        <div class="card">
          <h3 class="mb0">Branch Staff Titles</h3>
          <p class="small mute">Titles used for branch employees (shared across all branches)</p>
          <ul class="cg-list">
            <li v-for="title in branchTitles" :key="title.id" class="cg-item">
              <template v-if="editingTitle === title.id">
                <input v-model="titleEdit.title_name" class="inp cg-grow" aria-label="Title name" />
                <select v-model="titleEdit.cost_center" class="sel" aria-label="Cost center"><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
                <button type="button" class="btn sm" @click="saveTitle(title)">Save</button>
                <button type="button" class="btn btn-line sm" @click="editingTitle = null">Cancel</button>
              </template>
              <template v-else>
                <span class="cg-grow">{{ title.title_name }}</span>
                <span class="badge cg-flat">{{ ccLabel(title.cost_center) }}</span>
                <button type="button" class="cg-ic" :aria-label="'Edit ' + title.title_name" @click="startEditTitle(title)">✎</button>
                <button type="button" class="cg-ic dng" :aria-label="'Remove ' + title.title_name" @click="removeTitle(title)">✕</button>
              </template>
            </li>
          </ul>
          <div v-if="addingBranchTitle" class="row gap2 cg-add">
            <input v-model="newBranchTitle.title_name" class="inp cg-grow" placeholder="Title name" aria-label="New branch title name" />
            <select v-model="newBranchTitle.cost_center" class="sel" aria-label="Cost center"><option value="" disabled>Cost center</option><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
            <button type="button" class="btn sm" @click="submitBranchTitle">Add</button>
            <button type="button" class="btn btn-line sm" @click="addingBranchTitle = false">Cancel</button>
          </div>
          <button v-else type="button" class="btn btn-line sm cg-full" @click="addingBranchTitle = true">+ Add Branch Title</button>
        </div>
      </div>
    </section>

    <section v-if="activeTab === 'expenses'" class="cg-tab">
      <div>
        <h3 class="mb0">Costs &amp; Expenses</h3>
        <p class="small mute mb0">Define expense categories and their line items. CoA code enables accounting system integration. Tick <strong class="cg-violet">Employee Expense</strong> if the item appears in the employee expense projection, and/or <strong class="t-amber">Branch Expense</strong> if it appears in the branch expense projection. An item can be both.</p>
      </div>
      <div v-for="cat in expenseCategories" :key="cat.id" class="card">
        <div class="row gap2 cg-cat-head">
          <template v-if="editingCat === cat.id">
            <input v-model="catEdit.category_name" class="inp cg-grow" aria-label="Category name" />
            <select v-model="catEdit.cost_center" class="sel" aria-label="Cost center"><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
            <button type="button" class="btn sm" @click="saveCat(cat)">Save</button>
            <button type="button" class="btn btn-line sm" @click="editingCat = null">Cancel</button>
          </template>
          <template v-else>
            <i class="cg-dot" aria-hidden="true"></i>
            <strong class="cg-grow">{{ cat.category_name }}</strong>
            <span class="badge cg-flat">{{ ccLabel(cat.cost_center) }}</span>
            <button type="button" class="cg-ic" :aria-label="'Edit ' + cat.category_name" @click="startEditCat(cat)">✎</button>
            <button type="button" class="cg-ic dng" :aria-label="'Remove ' + cat.category_name" @click="removeCat(cat)">✕</button>
          </template>
        </div>
        <div v-if="cat.items.length" class="tw nomax cg-table">
          <table>
            <thead>
              <tr>
                <th>Item Name</th>
                <th>CoA Code</th>
                <th class="tc">Employee Expense</th>
                <th class="tc">Branch Expense</th>
                <th><span class="vh">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in cat.items" :key="item.id">
                <td class="name-cell">
                  <input v-if="editingItem === item.id" v-model="itemEdit.item_name" class="inp" aria-label="Item name" />
                  <span v-else :class="{ 'cg-off': !item.is_active }">{{ item.item_name }}</span>
                </td>
                <td>
                  <input v-if="editingItem === item.id" v-model="itemEdit.coa_code" class="inp" placeholder="CoA code" aria-label="CoA code" />
                  <code v-else-if="item.coa_code" class="cg-code">{{ item.coa_code }}</code>
                </td>
                <td class="tc">
                  <input v-if="editingItem === item.id" v-model="itemEdit.is_employee_expense" type="checkbox" class="cg-check tone-violet" aria-label="Employee expense" />
                  <span v-else-if="item.is_employee_expense" class="badge cg-tone tone-violet" aria-label="Employee expense">✓</span>
                  <span v-else class="mute">—</span>
                </td>
                <td class="tc">
                  <input v-if="editingItem === item.id" v-model="itemEdit.is_branch_expense" type="checkbox" class="cg-check tone-amber" aria-label="Branch expense" />
                  <span v-else-if="item.is_branch_expense" class="badge cg-tone tone-amber" aria-label="Branch expense">✓</span>
                  <span v-else class="mute">—</span>
                </td>
                <td>
                  <div v-if="editingItem === item.id" class="row gap2 cg-end">
                    <button type="button" class="btn sm" @click="saveItem(item)">Save</button>
                    <button type="button" class="btn btn-line sm" @click="editingItem = null">Cancel</button>
                  </div>
                  <div v-else class="row gap2 cg-end">
                    <button type="button" class="cg-ic" :aria-label="'Edit ' + item.item_name" @click="startEditItem(item)">✎</button>
                    <button type="button" class="cg-ic dng" :aria-label="'Remove ' + item.item_name" @click="removeItem(item)">✕</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="addingItemToCat === cat.id" class="row gap2 cg-add">
          <input v-model="newItem.item_name" class="inp cg-grow" placeholder="Expense item name" aria-label="New expense item name" />
          <input v-model="newItem.coa_code" class="inp cg-code-inp" placeholder="CoA code (optional)" aria-label="CoA code" />
          <label class="row gap2 small cg-violet"><input v-model="newItem.is_employee_expense" type="checkbox" class="cg-check tone-violet" /> Employee</label>
          <label class="row gap2 small t-amber"><input v-model="newItem.is_branch_expense" type="checkbox" class="cg-check tone-amber" /> Branch</label>
          <button type="button" class="btn sm" @click="submitItem(cat.id)">Add</button>
          <button type="button" class="btn btn-line sm" @click="addingItemToCat = null">Cancel</button>
        </div>
        <button v-else type="button" class="cg-link" @click="startAddItem(cat.id)">+ Add Item</button>
      </div>
      <div v-if="addingCat" class="card">
        <div class="row gap2">
          <input v-model="newCat.category_name" class="inp cg-grow" placeholder="Category name" aria-label="New category name" />
          <select v-model="newCat.cost_center" class="sel" aria-label="Cost center"><option value="" disabled>Cost center</option><option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option></select>
          <button type="button" class="btn sm" @click="submitCat">Add Category</button>
          <button type="button" class="btn btn-line sm" @click="addingCat = false">Cancel</button>
        </div>
      </div>
      <button v-else type="button" class="btn btn-line sm cg-full" @click="addingCat = true">+ Add Expense Category</button>
    </section>

    <section v-if="activeTab === 'fixed-assets'" class="cg-tab">
      <div>
        <h3 class="mb0">Fixed Assets Settings</h3>
        <p class="small mute mb0">All assets are General by default. Tick <strong class="cg-violet">Employee Asset</strong> if it appears in employee FA projection, and/or <strong class="t-amber">Branch Asset</strong> if it appears in branch FA projection. An asset can be both.</p>
      </div>
      <div class="card">
        <div class="tw nomax cg-table">
          <table>
            <thead>
              <tr>
                <th>Asset Name</th>
                <th class="tc">Employee Asset</th>
                <th class="tc">Branch Asset</th>
                <th>Active</th>
                <th><span class="vh">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="asset in fixedAssets" :key="asset.id">
                <td class="name-cell">
                  <input v-if="editingAsset === asset.id" v-model="assetEdit.asset_name" class="inp" aria-label="Asset name" />
                  <span v-else>{{ asset.asset_name }}</span>
                </td>
                <td class="tc">
                  <input v-if="editingAsset === asset.id" v-model="assetEdit.is_employee_asset" type="checkbox" class="cg-check tone-violet" aria-label="Employee asset" />
                  <span v-else-if="asset.is_employee_asset" class="badge cg-tone tone-violet" aria-label="Employee asset">✓</span>
                  <span v-else class="mute">—</span>
                </td>
                <td class="tc">
                  <input v-if="editingAsset === asset.id" v-model="assetEdit.is_branch_asset" type="checkbox" class="cg-check tone-amber" aria-label="Branch asset" />
                  <span v-else-if="asset.is_branch_asset" class="badge cg-tone tone-amber" aria-label="Branch asset">✓</span>
                  <span v-else class="mute">—</span>
                </td>
                <td><span :class="asset.is_active ? 'pos' : 'mute'">{{ asset.is_active ? 'Active' : 'Inactive' }}</span></td>
                <td>
                  <div v-if="editingAsset === asset.id" class="row gap2 cg-end">
                    <button type="button" class="btn sm" @click="saveAsset(asset)">Save</button>
                    <button type="button" class="btn btn-line sm" @click="editingAsset = null">Cancel</button>
                  </div>
                  <div v-else class="row gap2 cg-end">
                    <button type="button" class="cg-ic" :aria-label="'Edit ' + asset.asset_name" @click="startEditAsset(asset)">✎</button>
                    <button type="button" class="cg-ic dng" :aria-label="'Remove ' + asset.asset_name" @click="removeAsset(asset)">✕</button>
                  </div>
                </td>
              </tr>
              <tr v-if="addingAsset">
                <td><input v-model="newAsset.asset_name" class="inp" placeholder="Asset name" aria-label="New asset name" /></td>
                <td class="tc"><input v-model="newAsset.is_employee_asset" type="checkbox" class="cg-check tone-violet" aria-label="Employee asset" /></td>
                <td class="tc"><input v-model="newAsset.is_branch_asset" type="checkbox" class="cg-check tone-amber" aria-label="Branch asset" /></td>
                <td></td>
                <td>
                  <div class="row gap2 cg-end">
                    <button type="button" class="btn sm" @click="submitAsset">Add</button>
                    <button type="button" class="btn btn-line sm" @click="addingAsset = false">Cancel</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <button v-if="!addingAsset" type="button" class="btn btn-line sm cg-full cg-after" @click="addingAsset = true">+ Add Fixed Asset</button>
      </div>
    </section>

    <section v-if="activeTab === 'branches'" class="cg-tab">
      <div>
        <h3 class="mb0">Microfinance Branches</h3>
        <p class="small mute mb0">Microfinance lending branches. Category changes are tracked with history. Start date is used in financial planning.</p>
      </div>
      <div class="card">
        <div class="tw nomax cg-table">
          <table>
            <thead>
              <tr>
                <th>Branch Name</th>
                <th>Location</th>
                <th>Start Date</th>
                <th>Category</th>
                <th>Status</th>
                <th><span class="vh">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <template v-for="branch in branches" :key="branch.id">
                <tr>
                  <td class="name-cell">
                    <input v-if="editingBranch === branch.id" v-model="branchEdit.branch_name" class="inp" aria-label="Branch name" />
                    <strong v-else>{{ branch.branch_name }}</strong>
                  </td>
                  <td>
                    <input v-if="editingBranch === branch.id" v-model="branchEdit.location" class="inp" aria-label="Location" />
                    <span v-else class="small mute">{{ branch.location || '—' }}</span>
                  </td>
                  <td>
                    <input v-if="editingBranch === branch.id" v-model="branchEdit.start_date" type="date" class="inp" aria-label="Start date" />
                    <span v-else class="small mute num">{{ branch.start_date ? branch.start_date.substring(0, 10) : '—' }}</span>
                  </td>
                  <td>
                    <div v-if="editingBranch === branch.id" class="cg-stack">
                      <select v-model="branchEdit.category" class="sel" aria-label="Category">
                        <option v-for="cat in ['A', 'B', 'C', 'D', 'E']" :key="cat" :value="cat">{{ cat }}</option>
                      </select>
                      <input v-model="branchEdit.effective_from" type="date" class="inp" aria-label="Category effective from" />
                    </div>
                    <span v-else class="cg-cat">{{ branch.category }}</span>
                  </td>
                  <td><span :class="branch.is_active ? 'pos' : 'mute'">{{ branch.is_active ? 'Active' : 'Inactive' }}</span></td>
                  <td>
                    <div v-if="editingBranch === branch.id" class="row gap2 cg-end">
                      <button type="button" class="btn sm" @click="saveBranch(branch)">Save</button>
                      <button type="button" class="btn btn-line sm" @click="editingBranch = null">Cancel</button>
                    </div>
                    <div v-else class="row gap2 cg-end">
                      <button type="button" class="cg-ic" :aria-label="'History of ' + branch.branch_name" :aria-expanded="String(showingHistory === branch.id)" title="History" @click="toggleBranchHistory(branch.id)">⟳</button>
                      <button type="button" class="cg-ic" :aria-label="'Edit ' + branch.branch_name" @click="startEditBranch(branch)">✎</button>
                      <button type="button" class="cg-ic dng" :aria-label="'Remove ' + branch.branch_name" @click="removeBranch(branch)">✕</button>
                    </div>
                  </td>
                </tr>
                <tr v-if="showingHistory === branch.id" class="cg-history">
                  <td colspan="6">
                    <p class="small mute mb0"><strong>Category History</strong></p>
                    <p v-for="h in branch.category_history" :key="h.id" class="row gap3 small mb0"><span class="cg-cat">{{ h.category }}</span><span>Effective: {{ h.effective_from }}</span><span class="mute">by {{ h.changed_by || 'System' }}</span></p>
                    <p v-if="!branch.category_history?.length" class="small mute mb0">No history recorded.</p>
                  </td>
                </tr>
              </template>
              <tr v-if="addingBranch">
                <td><input v-model="newBranch.branch_name" class="inp" placeholder="Branch name" aria-label="New branch name" /></td>
                <td><input v-model="newBranch.location" class="inp" placeholder="Location" aria-label="Location" /></td>
                <td><input v-model="newBranch.start_date" type="date" class="inp" aria-label="Start date" /></td>
                <td>
                  <select v-model="newBranch.category" class="sel" aria-label="Category">
                    <option v-for="cat in ['A', 'B', 'C', 'D', 'E']" :key="cat" :value="cat">{{ cat }}</option>
                  </select>
                </td>
                <td></td>
                <td>
                  <div class="row gap2 cg-end">
                    <button type="button" class="btn sm" @click="submitBranch">Add</button>
                    <button type="button" class="btn btn-line sm" @click="addingBranch = false">Cancel</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <button v-if="!addingBranch" type="button" class="btn btn-line sm cg-full cg-after" @click="addingBranch = true">+ Add Branch</button>
      </div>
    </section>

    <section v-if="activeTab === 'credit-rating'" class="cg-tab">
      <div>
        <h3 class="mb0">Customer Credit Rating Settings</h3>
        <p class="small mute mb0">Configure the default KPI thresholds used in customer credit assessments, and customise the scorecard criterion weights per product.</p>
      </div>

      <div class="card">
        <div class="row cg-card-head">
          <div>
            <h3 class="mb0">KPI Policy Thresholds</h3>
            <p class="small mute mb0">Default values loaded into every new assessment. Analysts can override per session.</p>
          </div>
          <button type="button" class="btn sm" :disabled="savingKpis" @click="saveKpiSettings">{{ kpiSaved ? '✓ Saved' : savingKpis ? 'Saving…' : 'Save KPI Defaults' }}</button>
        </div>
        <div class="tw nomax cg-table">
          <table>
            <thead>
              <tr>
                <th>KPI Label</th>
                <th>Operator</th>
                <th>Threshold</th>
                <th>Unit</th>
                <th class="tc">Active</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="kpi in kpiSettings" :key="kpi.kpi_key">
                <td><input v-model="kpi.kpi_label" class="inp" :aria-label="'Label of ' + kpi.kpi_key" /></td>
                <td>
                  <select v-model="kpi.threshold_operator" class="sel" :aria-label="'Operator of ' + kpi.kpi_label">
                    <option value="gte">≥ (min)</option>
                    <option value="lte">≤ (max)</option>
                  </select>
                </td>
                <td><input v-model.number="kpi.threshold_value" type="number" step="0.01" class="inp" :aria-label="'Threshold of ' + kpi.kpi_label" /></td>
                <td><input v-model="kpi.unit" class="inp" placeholder="x / % / score" :aria-label="'Unit of ' + kpi.kpi_label" /></td>
                <td class="tc"><input v-model="kpi.is_active" type="checkbox" class="cg-check tone-blue" :aria-label="kpi.kpi_label + ' is active'" /></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3 class="mb0">Scorecard Criterion Weights</h3>
        <p class="small mute">Customise how much each criterion contributes to the total score. All weights must sum to 100%.</p>
        <div class="cg-products" role="group" aria-label="Product">
          <button v-for="p in creditRatingProducts" :key="p.key" type="button" class="btn sm" :class="{ 'btn-line': selectedWeightProduct !== p.key }" :aria-pressed="String(selectedWeightProduct === p.key)" @click="onProductChange(p.key)">{{ p.label }}</button>
        </div>

        <template v-if="selectedWeightProduct">
          <div class="row cg-card-head">
            <p class="mb0 cg-total" :class="weightTotalOk ? 'pos' : 't-amber'">Total: {{ weightTotal.toFixed(1) }}%<span v-if="weightTotalOk"> ✓ Balanced</span><span v-else> — must equal 100%</span></p>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm" @click="distributeWeightsEvenly">Distribute Evenly</button>
              <button type="button" class="btn sm" :disabled="savingWeights || !weightTotalOk" @click="saveWeights">{{ weightsSaved ? '✓ Saved' : savingWeights ? 'Saving…' : 'Save Weights' }}</button>
            </div>
          </div>
          <div class="tw nomax cg-table">
            <table>
              <thead>
                <tr>
                  <th>Criterion</th>
                  <th>Layer</th>
                  <th>Weight %</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in currentCriteria" :key="c.key">
                  <td class="name-cell">{{ c.label }}</td>
                  <td><span class="badge cg-tone" :class="c.layer === 'universal' ? 'tone-blue' : 'tone-violet'">{{ c.layer }}</span></td>
                  <td>
                    <div class="row gap2">
                      <input v-model.number="productWeights[c.key]" type="number" step="0.5" min="0" max="100" class="inp cg-weight" :aria-label="'Weight of ' + c.label" />
                      <span class="small mute">%</span>
                      <span class="cg-meter"><span :style="{ width: Math.min(productWeights[c.key] || 0, 100) + '%' }"></span></span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        <p v-else class="small mute tc cg-empty">Select a product above to configure its scorecard weights.</p>
      </div>
    </section>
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
// the badge of an asset type: general in grey, employee in violet, branch in amber
const assetTypeBadge = (t) => ({ general: 'badge cg-flat', employee: 'badge cg-tone tone-violet', branch: 'badge cg-tone tone-amber' }[t])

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
.cg-tab {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.cg-tab .card {
  margin-bottom: 0;
}

.cg-empty {
  padding: var(--s5) 0;
}

.cg-list {
  display: grid;
  gap: var(--s2);
  margin: 0 0 var(--s3);
  padding: 0;
  list-style: none;
}

.cg-item {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s2);
  padding: 8px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.cg-dept {
  display: block;
}

.cg-line {
  margin-bottom: 6px;
}

.cg-grow {
  flex: 1 1 160px;
  min-width: 0;
}

.cg-titles {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0 0 0 14px;
  border-inline-start: 2px solid var(--line-2);
  list-style: none;
}

.cg-add {
  flex-wrap: wrap;
  margin-top: var(--s2);
}

.cg-full {
  width: 100%;
  justify-content: center;
}

.cg-after {
  margin-top: var(--s3);
}

.cg-two {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: var(--s4);
}

.cg-flat {
  background: var(--surface-3);
  color: var(--mute);
}

/* a badge or a box in its tone */
.cg-tone {
  background: color-mix(in srgb, var(--tone, var(--blue)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--blue)) 62%, var(--ink));
}

.cg-check {
  width: 16px;
  height: 16px;
  accent-color: var(--tone, var(--blue));
  cursor: pointer;
}

.cg-violet {
  color: color-mix(in srgb, var(--k4) 70%, var(--ink));
}

.cg-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.cg-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.cg-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.cg-link {
  margin-top: var(--s2);
  padding: 0;
  border: 0;
  background: none;
  color: var(--blue-ink);
  font: inherit;
  font-size: 12.5px;
  cursor: pointer;
}

.cg-link:hover {
  text-decoration: underline;
}

.cg-cat-head {
  margin-bottom: var(--s3);
}

.cg-dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--blue);
}

.cg-table td .inp,
.cg-table td .sel {
  width: 100%;
  min-width: 90px;
}

.cg-end {
  justify-content: flex-end;
  flex-wrap: nowrap;
}

.cg-off {
  color: var(--mute);
  text-decoration: line-through;
}

.cg-code {
  padding: 1px 6px;
  border-radius: 4px;
  background: var(--surface-3);
  color: var(--mute);
  font-size: 12px;
}

.cg-code-inp {
  width: 160px;
}

.cg-stack {
  display: grid;
  gap: 4px;
}

.cg-cat {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-size: 12px;
  font-weight: 700;
}

.cg-history td {
  --row-bg: var(--surface-2);
}

.cg-card-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.cg-products {
  display: flex;
  flex-wrap: wrap;
  gap: var(--s2);
  margin-bottom: var(--s4);
}

.cg-total {
  font-weight: 600;
}

.cg-table td .cg-weight.inp {
  width: 84px;
  min-width: 84px;
}

.cg-meter {
  overflow: hidden;
  flex: 1;
  max-width: 96px;
  height: 6px;
  border-radius: 999px;
  background: var(--surface-3);
}

.cg-meter > span {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--blue);
}
</style>
