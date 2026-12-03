<template>
  <Head :title="t('users.subtitle')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ t('users.administration') }}</p>
        <h2>{{ t('users.subtitle') }}</h2>
      </div>
      <div v-if="canManageUsers" class="actions">
        <Link :href="route('users.create')" class="btn">{{ t('users.addUser') }}</Link>
      </div>
    </div>

    <div class="us-filters">
      <div class="fld us-search">
        <label for="us-search" class="vh">{{ t('users.searchUsers') }}</label>
        <input id="us-search" v-model="search" type="search" :placeholder="t('users.searchUsers')" class="inp" />
      </div>
      <div v-if="authRole === 'super_admin'" class="fld">
        <label for="us-company" class="vh">{{ t('users.allCompanies') }}</label>
        <select id="us-company" v-model="filterCompany" class="sel">
          <option value="">{{ t('users.allCompanies') }}</option>
          <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </div>
      <div class="fld">
        <label for="us-role" class="vh">{{ t('users.allRoles') }}</label>
        <select id="us-role" v-model="filterRole" class="sel">
          <option value="">{{ t('users.allRoles') }}</option>
          <option v-for="r in roleOptions" :key="r.value" :value="r.value">{{ tx(r.label) }}</option>
        </select>
      </div>
      <div class="fld">
        <label for="us-status" class="vh">{{ t('users.allStatus') }}</label>
        <select id="us-status" v-model="filterStatus" class="sel">
          <option value="">{{ t('users.allStatus') }}</option>
          <option value="active">{{ t('common.active') }}</option>
          <option value="inactive">{{ t('common.inactive') }}</option>
        </select>
      </div>
      <span class="small mute us-count">{{ t('users.count', { n: filteredUsers.length }, filteredUsers.length) }}</span>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>

    <section class="card us-list">
      <p v-if="filteredUsers.length === 0" class="mute small tc mb0 us-empty">{{ t('users.noUsers') }}</p>
      <ul v-else>
        <li v-for="user in filteredUsers" :key="user.id" class="us-row" :class="{ 'us-off': !user.is_active }">
          <span class="us-avatar" aria-hidden="true">{{ initials(user.name) }}</span>
          <div class="us-main">
            <p class="mb0"><strong>{{ user.name }}</strong> <span v-if="!user.is_active" class="badge us-flat">{{ t('common.inactive') }}</span></p>
            <p class="small mute mb0 us-email">{{ user.email }}</p>
            <p v-if="user.job_title" class="small mute mb0">{{ user.job_title }}</p>
          </div>
          <span v-if="authRole === 'super_admin'" class="small mute us-company">{{ user.company?.name ?? '—' }}</span>
          <span :class="roleBadgeClass(user.role)">{{ roleLabel(user.role) }}</span>
          <div v-if="canManageUsers" class="us-tools">
            <button type="button" class="us-ic" :class="user.is_active ? 'us-on' : 'us-turn-on'" :aria-label="(user.is_active ? t('users.deactivate') : t('users.activate')) + ' ' + user.name" :title="user.is_active ? t('users.deactivate') : t('users.activate')" @click="toggleActive(user)">
              <svg v-if="user.is_active" viewBox="0 0 24 24" aria-hidden="true"><path d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" /></svg>
              <svg v-else viewBox="0 0 24 24" aria-hidden="true"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            </button>
            <Link :href="route('users.edit', user.id)" class="us-ic" :aria-label="t('common.edit') + ' ' + user.name" :title="t('common.edit')">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
            </Link>
            <button type="button" class="us-ic dng" :aria-label="t('common.delete') + ' ' + user.name" :title="t('common.delete')" @click="confirmDelete(user)">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
            </button>
          </div>
        </li>
      </ul>
    </section>

    <ZvModal :open="!!deleteTarget" :title="t('users.deleteUser')" @close="deleteTarget = null">
      <p class="mb0">{{ t('users.deleteConfirm') }} <strong>{{ deleteTarget?.name }}</strong>? {{ t('common.cannotUndo') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteTarget = null">{{ t('common.cancel') }}</button>
        <button type="button" class="btn btn-red" @click="doDelete">{{ t('common.delete') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const { t } = useI18n()

const props = defineProps({
  users:       Array,
  companies:   Array,
  authRole:    String,
  myCompanyId: Number,
})

// ── State ─────────────────────────────────────────────────────────────────────
const search        = ref('')
const filterCompany = ref('')
const filterRole    = ref('')
const filterStatus  = ref('')
const deleteTarget  = ref(null)

// ── Permissions ───────────────────────────────────────────────────────────────
const canManageUsers = computed(() =>
  props.authRole === 'super_admin' || props.authRole === 'company_admin'
)

// ── Filter ────────────────────────────────────────────────────────────────────
const filteredUsers = computed(() => {
  return props.users.filter(u => {
    const q = search.value.toLowerCase()
    if (q && !u.name.toLowerCase().includes(q) && !u.email.toLowerCase().includes(q)) return false
    if (filterCompany.value && u.company_id !== filterCompany.value) return false
    if (filterRole.value    && u.role !== filterRole.value) return false
    if (filterStatus.value === 'active'   && !u.is_active) return false
    if (filterStatus.value === 'inactive' &&  u.is_active) return false
    return true
  })
})

// ── Helpers ───────────────────────────────────────────────────────────────────
const roleOptions = computed(() => [
  { value: 'company_admin', label: t('roles.company_admin') },
  { value: 'manager',       label: t('roles.manager') },
  { value: 'analyst',       label: t('roles.analyst') },
  { value: 'viewer',        label: t('roles.viewer') },
])

function roleLabel(role) {
  return roleOptions.value.find(r => r.value === role)?.label ?? role
}

// the badge of a role, in the tone of the role (a viewer and an unknown role in grey)
function roleBadgeClass(role) {
  const map = {
    company_admin: 'tone-blue',
    manager:       'tone-violet',
    analyst:       'tone-amber',
    viewer:        'us-flat',
  }
  return 'badge us-role ' + (map[role] ?? map.viewer)
}

function initials(name) {
  return name.split(' ').slice(0, 2).map(w => w[0]?.toUpperCase()).join('')
}

// ── Actions ───────────────────────────────────────────────────────────────────
function toggleActive(user) {
  router.patch(route('users.toggle-active', user.id), {}, { preserveScroll: true })
}

function confirmDelete(user) {
  deleteTarget.value = user
}

function doDelete() {
  router.delete(route('users.destroy', deleteTarget.value.id), {
    onFinish: () => { deleteTarget.value = null },
  })
}
</script>

<style scoped>
.us-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s3);
  margin-bottom: var(--s4);
}

.us-search {
  flex: 1 1 240px;
  max-width: 380px;
}

.us-count {
  margin-inline-start: auto;
}

/* a select sizes to its longest option: room for the chevron */
.us-filters .sel {
  min-width: 168px;
}

.us-list {
  padding: 0;
  overflow: hidden;
}

.us-list ul {
  margin: 0;
  padding: 0;
  list-style: none;
}

.us-empty {
  padding: var(--s6) var(--s4);
}

.us-row {
  display: flex;
  align-items: center;
  gap: var(--s3);
  padding: 14px 20px;
  border-top: 1px solid var(--line);
}

.us-row:first-child {
  border-top: 0;
}

.us-row:hover {
  background: var(--surface-2);
}

.us-avatar {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-size: 13px;
  font-weight: 800;
}

.us-off .us-avatar {
  background: var(--surface-3);
  color: var(--mute);
}

.us-main {
  flex: 1;
  min-width: 0;
}

.us-email {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.us-company {
  display: none;
  width: 160px;
  flex-shrink: 0;
}

@media (min-width: 768px) {
  .us-company {
    display: block;
  }
}

.us-flat {
  background: var(--surface-3);
  color: var(--mute);
}

/* a role badge in the tone of its role */
.us-role:not(.us-flat) {
  background: color-mix(in srgb, var(--tone, var(--blue)) 13%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--blue)) 62%, var(--ink));
}

.us-tools {
  display: flex;
  flex-shrink: 0;
  gap: 4px;
}

.us-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.us-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.us-ic.us-on {
  color: var(--pos);
}

.us-ic.us-on:hover,
.us-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.us-ic.us-turn-on:hover {
  color: var(--green-ink);
}

.us-ic svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}
</style>
