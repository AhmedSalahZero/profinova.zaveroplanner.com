<script setup>
import { computed, onBeforeMount, onBeforeUnmount, onMounted, ref } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import LangThemeSwitch from '@/Components/Zavero/LangThemeSwitch.vue'
import SubscriptionNote from '@/Components/Zavero/SubscriptionNote.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvToast from '@/Components/Zavero/ZvToast.vue'
import { visibleAppMenuGroups } from '@/Utils/appMenu.js'
import { provideZvToast } from '@/Utils/zvToast.js'
import { enterZaveroScope, setZaveroSidebarCollapsed } from '@/Utils/zvScope.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  accent: { type: String, default: 'violet' },
})

const page = usePage()
const { t } = useI18n()
const user = computed(() => page.props.auth?.user ?? {})
const isSuperAdmin = computed(() => !!user.value?.is_super_admin)
const companyId = computed(() => user.value?.company_id ?? null)
const enabledFeatures = computed(() => page.props.enabledFeatures)
const canSeeSettings = computed(() =>
  !isSuperAdmin.value &&
  companyId.value !== null &&
  ['company_admin', 'manager'].includes(user.value?.role),
)

const activeCompanyId = computed(() => {
  if (!isSuperAdmin.value) return companyId.value
  // the super admin is "inside" a company when the address is one of that company's pages,
  // or the Dashboard opened for one company (/dashboard?company_id=5)
  const url = new URL(page.url || window.location.href, window.location.origin)
  const match = url.pathname.match(/\/companies\/(\d+)\//)
  if (match) return Number(match[1])
  const fromDashboard = Number(url.searchParams.get('company_id'))
  return url.pathname === '/dashboard' && fromDashboard > 0 ? fromDashboard : null
})
// the Dashboard tab: inside a company it opens that company's dashboard, not the super admin's one
const dashboardHref = computed(() =>
  isSuperAdmin.value && activeCompanyId.value
    ? route('dashboard', { company_id: activeCompanyId.value })
    : route('dashboard'),
)
const hasSidebar = computed(() => activeCompanyId.value !== null)
const menuGroups = computed(() =>
  visibleAppMenuGroups({
    t,
    isSuperAdmin: isSuperAdmin.value,
    enabledFeatures: enabledFeatures.value,
  }),
)

const taskBadge = ref(0)
const dark = ref(false)
const sidebarExpanded = ref(true)
let leaveScope = () => {}
const { message: toastMessage, clearToast } = provideZvToast()

const FV_INLINE_VARS = [
  '--fv-bg',
  '--fv-nav',
  '--fv-card',
  '--fv-border',
  '--fv-text',
  '--fv-muted',
  '--fv-input',
  '--fv-sidebar',
]

function clearFinveroInlineVars() {
  const root = document.documentElement
  FV_INLINE_VARS.forEach((key) => root.style.removeProperty(key))
}

function applyTheme(isDark) {
  dark.value = isDark
  document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light')
  // ZAVERO tokens come from css/zavero — do not paint FinVero --fv-* onto :root.
  clearFinveroInlineVars()
}

function toggleTheme() {
  applyTheme(!dark.value)
  localStorage.setItem('fv_theme', dark.value ? 'dark' : 'light')
}

function toggleSidebar() {
  sidebarExpanded.value = !sidebarExpanded.value
  localStorage.setItem('fv_sidebar', sidebarExpanded.value ? 'expanded' : 'collapsed')
  setZaveroSidebarCollapsed(!sidebarExpanded.value)
}

const userMenu = ref(null)
function closeUserMenu(event) {
  if (!userMenu.value?.open) return
  if (event.type === 'keydown' ? event.key === 'Escape' : !userMenu.value.contains(event.target)) userMenu.value.open = false
}

function menuHref(item) {
  return item.companyScoped === false
    ? route(item.route)
    : route(item.route, activeCompanyId.value)
}

onBeforeMount(() => {
  leaveScope = enterZaveroScope(props.accent)
  // light until the user picks dark with the button. The account theme is not read: it is 'dark' on every
  // account by the column default, and nothing updates it
  applyTheme(localStorage.getItem('fv_theme') === 'dark')
  sidebarExpanded.value = localStorage.getItem('fv_sidebar') !== 'collapsed'
  setZaveroSidebarCollapsed(!sidebarExpanded.value)
})

onMounted(() => {
  document.addEventListener('mousedown', closeUserMenu)
  document.addEventListener('keydown', closeUserMenu)
  fetch('/tasks/badge-count', { credentials: 'include' })
    .then((response) => response.json())
    .then((data) => { taskBadge.value = data.count || 0 })
    .catch(() => {})
})

onBeforeUnmount(() => {
  document.removeEventListener('mousedown', closeUserMenu)
  document.removeEventListener('keydown', closeUserMenu)
  setZaveroSidebarCollapsed(false)
  clearFinveroInlineVars()
  // the toast belongs to the page being left; Inertia mounts the next page before it calls onSuccess
  clearToast()
  leaveScope()
})
</script>

<template>
  <div class="zv-shell">
    <header class="top">
      <div class="wrap">
        <Link :href="route('dashboard')" class="brand" :aria-label="tx('ProFinova NBFS')">
          <span class="logo-pill"><img src="/images/pf-mark.png" alt="" /></span>
          <span class="brand-t">{{ tx('ProFinova') }}<small>{{ tx('NBFS') }}</small></span>
        </Link>

        <nav class="tabbar" :aria-label="t('shell.mainNav')">
          <Link :href="dashboardHref" :class="{ on: route().current('dashboard') }">
            <ZvIcon name="home" :size="15" />{{ t('nav.dashboard') }}
          </Link>
          <Link
            v-if="isSuperAdmin"
            :href="route('companies.index')"
            :class="{ on: route().current('companies.*') }"
          >
            <ZvIcon name="companies" :size="15" />{{ t('nav.companies') }}
          </Link>
          <Link
            v-if="isSuperAdmin || user.role === 'company_admin'"
            :href="route('users.index')"
            :class="{ on: route().current('users.*') }"
          >
            <ZvIcon name="users" :size="15" />{{ t('nav.users') }}
          </Link>
          <Link :href="route('tasks.index')" :class="{ on: route().current('tasks.*') }">
            <ZvIcon name="tasks" :size="15" />{{ t('nav.myTasks') }}
            <span v-if="taskBadge" class="tab-badge">{{ taskBadge }}</span>
          </Link>
        </nav>

        <div class="topr">
          <div class="vbadge"><b>{{ user.name }}</b>{{ user.email }}</div>
          <LangThemeSwitch :dark="dark" @toggle-theme="toggleTheme" />
          <details ref="userMenu" class="user-menu">
            <summary class="user-trigger" :aria-label="t('shell.account')">
              <span class="user-avatar">{{ user.name?.charAt(0)?.toUpperCase() || tx('U') }}</span>
              <ZvIcon name="chevronDown" :size="14" />
            </summary>
            <div class="user-pop">
              <div class="user-meta">
                <b>{{ user.name }}</b>
                <span>{{ user.email }}</span>
                <small v-if="isSuperAdmin">{{ t('shell.superAdmin') }}</small>
              </div>
              <Link :href="route('profile.edit')">{{ t('nav.profile') }}</Link>
              <Link v-if="canSeeSettings" :href="route('company.settings.index', companyId)">
                {{ t('shell.companySettings') }}
              </Link>
              <p v-if="isSuperAdmin" class="mute small user-hint">{{ t('shell.openCompanyHint') }}</p>
              <Link :href="route('logout')" method="post" as="button">
                <ZvIcon name="logout" :size="15" />{{ t('nav.logout') }}
              </Link>
            </div>
          </details>
        </div>
      </div>
    </header>

    <slot name="subnav" />
    <SubscriptionNote />
    <ZvToast :message="toastMessage" @clear="clearToast" />

    <div v-if="hasSidebar" class="page wrap">
      <div class="split">
        <aside class="sidenav" :aria-label="t('shell.mainNav')">
          <div class="sn-main">
            <button
              type="button"
              class="sn-toggle"
              :title="sidebarExpanded ? t('shell.collapseMenu') : t('shell.expandMenu')"
              @click="toggleSidebar"
            >
              <span class="sn-tg-t">{{ sidebarExpanded ? t('shell.collapseMenu') : t('shell.expandMenu') }}</span>
              <span class="sn-tg-ic" aria-hidden="true" />
            </button>

            <template v-for="group in menuGroups" :key="group.key">
              <p class="sn-group" :class="group.tone">{{ tx(group.label) }}</p>
              <Link
                v-for="item in group.items"
                :key="item.route"
                :href="menuHref(item)"
                :class="[group.tone, { on: route().current(item.routeMatch) }]"
                :title="sidebarExpanded ? '' : item.label"
              >
                <span class="sn-ico"><ZvIcon :name="item.icon" /></span>
                <span class="sn-t">{{ tx(item.label) }}</span>
              </Link>
            </template>
          </div>

          <Link :href="route('company.settings.index', activeCompanyId)" :class="{ on: route().current('company.settings.*') }" :title="sidebarExpanded ? '' : t('menu.settings')">
            <span class="sn-ico"><ZvIcon name="settings" /></span>
            <span class="sn-t">{{ t('menu.settings') }}</span>
          </Link>
        </aside>
        <main class="main"><slot /></main>
      </div>
    </div>
    <main v-else class="page wrap"><slot /></main>
  </div>
</template>
