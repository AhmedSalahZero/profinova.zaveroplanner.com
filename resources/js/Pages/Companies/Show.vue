<template>
  <Head :title="`${company.name} — FinVero NBFS`" />
  <ZaveroLayout legacy>
    <div class="min-h-screen fv-bg text-white">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">

            <div class="flex items-center gap-4">
              <Link :href="route('companies.index')" class="fv-back-btn">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
              </Link>
              <div class="flex items-center gap-3">
                <div class="fv-avatar-lg">{{ initials(company.name) }}</div>
                <div>
                  <div class="flex items-center gap-2">
                    <h1 class="text-xl font-bold fv-text-primary">{{ company.name }}</h1>
                    <span :class="company.is_active ? 'fv-badge-active' : 'fv-badge-inactive'" class="fv-badge">
                      {{ company.is_active ? 'Active' : 'Inactive' }}
                    </span>
                  </div>
                  <p v-if="company.trade_name" class="fv-text-muted text-sm">{{ company.trade_name }}</p>
                </div>
              </div>
            </div>

            <div class="flex items-center gap-2 sm:flex-shrink-0">
              <Link :href="route('companies.edit', company.id)"
                class="inline-flex items-center gap-2 fv-btn-secondary text-sm px-4 py-2 rounded-lg">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                Edit
              </Link>
              <button @click="confirmDelete = true"
                class="inline-flex items-center gap-2 text-sm px-4 py-2 rounded-lg fv-btn-danger">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
                Delete
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ MAIN CONTENT ══════════════════════════════════════════════════════ -->
      <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- ── Row 1: Info + Product Types ───────────────────────────────────── -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

          <!-- Company Details -->
          <div class="lg:col-span-2 fv-card">
            <h2 class="fv-card-title mb-4">Company Details</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div v-for="field in detailFields" :key="field.label" class="fv-detail-row">
                <span class="fv-detail-label">{{ field.label }}</span>
                <span class="fv-detail-value">{{ field.value || '—' }}</span>
              </div>
            </div>
          </div>

          <!-- Product Types -->
          <div class="fv-card">
            <h2 class="fv-card-title mb-4">NBFS Products</h2>
            <div v-if="company.product_types?.length" class="flex flex-wrap gap-2">
              <span v-for="pt in company.product_types" :key="pt" class="fv-tag">
                {{ formatProductType(pt) }}
              </span>
            </div>
            <p v-else class="fv-text-muted text-sm">No product types assigned.</p>
          </div>

        </div>

        <!-- ── Row 2: Parent / Subsidiaries ──────────────────────────────────── -->
        <div v-if="company.parent || company.subsidiaries?.length" class="fv-card">
          <h2 class="fv-card-title mb-4">Company Structure</h2>
          <div class="space-y-3">
            <!-- Parent -->
            <div v-if="company.parent" class="flex items-center gap-3 p-3 fv-inner-card rounded-lg">
              <div class="w-8 h-8 rounded-lg bg-blue-600/10 border border-blue-600/20 flex items-center justify-center flex-shrink-0">
                <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                </svg>
              </div>
              <div>
                <p class="text-xs fv-text-muted">Parent Company</p>
                <p class="text-sm font-semibold fv-text-primary">{{ company.parent.name }}</p>
              </div>
              <Link :href="route('companies.show', company.parent.id)" class="ml-auto fv-link text-xs">View →</Link>
            </div>

            <!-- Subsidiaries -->
            <div v-if="company.subsidiaries?.length">
              <p class="text-xs fv-text-muted uppercase tracking-wider font-semibold mb-2">Subsidiaries ({{ company.subsidiaries.length }})</p>
              <div class="space-y-2">
                <div v-for="sub in company.subsidiaries" :key="sub.id"
                  class="flex items-center gap-3 p-3 fv-inner-card rounded-lg">
                  <div class="fv-avatar-sm">{{ initials(sub.name) }}</div>
                  <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold fv-text-primary truncate">{{ sub.name }}</p>
                    <p v-if="sub.legal_structure" class="text-xs fv-text-muted">{{ sub.legal_structure }}</p>
                  </div>
                  <span :class="sub.is_active ? 'fv-badge-active' : 'fv-badge-inactive'" class="fv-badge flex-shrink-0">
                    {{ sub.is_active ? 'Active' : 'Inactive' }}
                  </span>
                  <Link :href="route('companies.show', sub.id)" class="fv-link text-xs">View →</Link>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- ── Row 3: Users ───────────────────────────────────────────────────── -->
        <div class="fv-card">
          <div class="flex items-center justify-between mb-4">
            <h2 class="fv-card-title">Users <span class="fv-text-muted font-normal text-xs ml-1">({{ company.users?.length ?? 0 }})</span></h2>
            <Link :href="route('users.create')" class="text-xs text-blue-400 hover:text-blue-300 transition-colors">+ Add User</Link>
          </div>

          <div v-if="company.users?.length" class="space-y-2">
            <div v-for="user in company.users" :key="user.id"
              class="flex items-center gap-3 p-3 fv-inner-card rounded-lg">
              <div class="fv-user-avatar flex-shrink-0">{{ initials(user.name) }}</div>
              <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold fv-text-primary truncate">{{ user.name }}</p>
                <p class="text-xs fv-text-muted truncate">{{ user.email }}{{ user.job_title ? ' · ' + user.job_title : '' }}</p>
              </div>
              <span :class="user.is_active ? 'fv-badge-active' : 'fv-badge-inactive'" class="fv-badge flex-shrink-0">
                {{ user.is_active ? 'Active' : 'Inactive' }}
              </span>
              <Link :href="route('users.edit', user.id)" class="fv-link text-xs">Edit →</Link>
            </div>
          </div>
          <p v-else class="fv-text-muted text-sm">No users assigned to this company yet.</p>
        </div>

        <!-- Notes -->
        <div v-if="company.notes" class="fv-card">
          <h2 class="fv-card-title mb-3">Internal Notes</h2>
          <p class="text-sm fv-text-muted whitespace-pre-line">{{ company.notes }}</p>
        </div>

      </div>
    </div>

    <!-- ══ DELETE CONFIRM MODAL ═════════════════════════════════════════════════ -->
    <Transition name="modal">
      <div v-if="confirmDelete" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="confirmDelete = false"></div>
        <div class="relative fv-modal z-10 w-full max-w-md rounded-xl p-6">
          <div class="flex items-center gap-4 mb-4">
            <div class="w-10 h-10 rounded-full bg-red-600/10 border border-red-600/30 flex items-center justify-center">
              <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
              </svg>
            </div>
            <div>
              <h3 class="text-base font-bold fv-text-primary">Delete Company</h3>
              <p class="fv-text-muted text-sm">This action cannot be undone.</p>
            </div>
          </div>
          <p class="fv-text-muted text-sm mb-6">
            Are you sure you want to permanently delete <span class="fv-text-primary font-semibold">{{ company.name }}</span>?
          </p>
          <div class="flex justify-end gap-3">
            <button @click="confirmDelete = false" class="fv-btn-secondary text-sm px-4 py-2 rounded-lg cursor-pointer">Cancel</button>
            <button @click="doDelete" class="bg-red-600 hover:bg-red-700 text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors cursor-pointer">
              Delete Company
            </button>
          </div>
        </div>
      </div>
    </Transition>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

const props = defineProps({
  company: Object,
})

const confirmDelete = ref(false)

function doDelete() {
  router.delete(route('companies.destroy', props.company.id))
}

function initials(name) {
  return name.split(' ').slice(0, 2).map(w => w[0]).join('').toUpperCase()
}

const productTypeMap = {
  leasing: 'Leasing', direct_factoring: 'Direct Factoring', reverse_factoring: 'Reverse Factoring',
  ijara_mortgage: 'Ijara Mortgage', portfolio_mortgage: 'Portfolio Mortgage',
  micro_finance: 'Micro Finance', consumer_finance: 'Consumer Finance',
  sukuk: 'Sukuk', securitization: 'Securitization',
}
function formatProductType(val) { return productTypeMap[val] ?? val }

const detailFields = computed(() => [
  { label: 'Legal Structure',    value: props.company.legal_structure },
  { label: 'Established Year',   value: props.company.established_year },
  { label: 'Currency',           value: props.company.currency },
  { label: 'Fiscal Year Start',  value: props.company.fiscal_year_start ? monthName(props.company.fiscal_year_start) : null },
  { label: 'Country',            value: props.company.country },
  { label: 'City',               value: props.company.city },
  { label: 'Phone',              value: props.company.phone },
  { label: 'Email',              value: props.company.email },
  { label: 'Website',            value: props.company.website },
])

function monthName(n) {
  return ['','January','February','March','April','May','June','July','August','September','October','November','December'][n] ?? n
}
</script>

<style scoped>
.fv-bg         { background-color: var(--bg); }
.fv-header-bg  { background-color: var(--surface-2); }
.fv-border     { border-color: var(--line); }
.fv-text-primary { color: var(--ink); }
.fv-text-muted   { color: var(--mute); }

.fv-back-btn {
  width: 2.25rem; height: 2.25rem;
  display: flex; align-items: center; justify-content: center;
  background-color: var(--surface-2); border: 1px solid var(--line);
  border-radius: 0.5rem; color: var(--mute);
  transition: all 0.15s ease; flex-shrink: 0; text-decoration: none;
}
.fv-back-btn:hover { border-color: #3B82F6; color: var(--blue-ink); }

/* Avatars */
.fv-avatar-lg {
  width: 3rem; height: 3rem;
  background: linear-gradient(135deg, #1d4ed8, #3b82f6);
  border-radius: 0.75rem; display: flex; align-items: center; justify-content: center;
  font-size: 0.85rem; font-weight: 700; color: white; letter-spacing: 0.05em; flex-shrink: 0;
}
.fv-avatar-sm {
  width: 2rem; height: 2rem;
  background: linear-gradient(135deg, #1d4ed8, #3b82f6);
  border-radius: 0.375rem; display: flex; align-items: center; justify-content: center;
  font-size: 0.6rem; font-weight: 700; color: white; flex-shrink: 0;
}
.fv-user-avatar {
  width: 2rem; height: 2rem;
  background: linear-gradient(135deg, #5b21b6, #7c3aed);
  border-radius: 9999px; display: flex; align-items: center; justify-content: center;
  font-size: 0.6rem; font-weight: 700; color: white;
}

/* Card */
.fv-card {
  background-color: var(--surface-2); border: 1px solid var(--line);
  border-radius: 0.875rem; padding: 1.5rem;
}
.fv-card-title { font-size: 0.8rem; font-weight: 700; color: var(--mute); text-transform: uppercase; letter-spacing: 0.08em; }
.fv-inner-card { background-color: var(--surface-2); border: 1px solid var(--line); }

/* Detail rows */
.fv-detail-row { display: flex; flex-direction: column; gap: 0.2rem; }
.fv-detail-label { font-size: 0.7rem; font-weight: 600; color: var(--faint); text-transform: uppercase; letter-spacing: 0.07em; }
.fv-detail-value { font-size: 0.875rem; color: var(--ink); }

/* Badge */
.fv-badge { font-size: 0.65rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; padding: 0.2rem 0.6rem; border-radius: 9999px; }
.fv-badge-active   { background: rgba(16,185,129,0.12); color: var(--green-ink); border: 1px solid rgba(16,185,129,0.25); }
.fv-badge-inactive { background: rgba(100,116,139,0.12); color: var(--mute); border: 1px solid color-mix(in srgb, var(--line-2) 20%, transparent); }

/* Tags */
.fv-tag { font-size: 0.7rem; font-weight: 600; background: rgba(59,130,246,0.1); color: var(--blue-ink); border: 1px solid rgba(59,130,246,0.2); padding: 0.25rem 0.625rem; border-radius: 0.375rem; }

/* Buttons */
.fv-btn-secondary {
  background-color: var(--surface-2); border: 1px solid var(--line); color: var(--mute);
  cursor: pointer; text-align: center; text-decoration: none; display: inline-flex; align-items: center;
  transition: all 0.15s ease;
}
.fv-btn-secondary:hover { border-color: #3B82F6; color: var(--blue-ink); }
.fv-btn-danger { background-color: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.25); color: var(--red-ink); cursor: pointer; transition: all 0.15s ease; }
.fv-btn-danger:hover { background-color: rgba(239,68,68,0.15); }

.fv-link { color: var(--blue-ink); text-decoration: none; transition: color 0.15s; }
.fv-link:hover { color: var(--blue-ink); }

.fv-modal { background-color: var(--blue-soft); border: 1px solid var(--line); box-shadow: 0 25px 50px rgba(0,0,0,0.6); }

.modal-enter-active, .modal-leave-active { transition: opacity 0.2s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>