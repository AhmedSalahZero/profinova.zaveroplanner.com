<script setup>
import { ref, computed, onMounted } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { setLocale } from '@/i18n/index.js'
import Dropdown from '@/Components/Dropdown.vue'
import DropdownLink from '@/Components/DropdownLink.vue'
import SubscriptionAlert from '@/Components/SubscriptionAlert.vue'

const { t, locale } = useI18n()

const page         = usePage()
const user         = computed(() => page.props.auth.user)
const isSuperAdmin = computed(() => user.value?.is_super_admin)
const companyId    = computed(() => user.value?.company_id ?? null)
const canSeeSettings = computed(() =>
    !isSuperAdmin.value && companyId.value !== null &&
    ['company_admin', 'manager'].includes(user.value?.role)
)

// ── Enabled features (shared prop from HandleInertiaRequests) ─────────────
// Falls back to all-enabled if the prop is absent (super admin, legacy companies)
const enabledFeatures = computed(() => {
    const ef = page.props.enabledFeatures
    if (!ef || !Array.isArray(ef)) return null   // null = all enabled
    return ef
})

function hasFeature(key) {
    if (isSuperAdmin.value) return true            // super admin sees everything
    if (enabledFeatures.value === null) return true // null = all enabled (legacy)
    return enabledFeatures.value.includes(key)
}

// ── Sidebar ───────────────────────────────────────────────────────────────
const sidebarExpanded  = ref(true)
const showingMobileMenu = ref(false)
const showMobileSidebar = ref(false)

const activeCompanyId = computed(() => {
    if (!isSuperAdmin.value) return companyId.value
    const match = window.location.pathname.match(/\/companies\/(\d+)\//)
    return match ? parseInt(match[1]) : null
})

const hasSidebar = computed(() => activeCompanyId.value !== null)

// ── Task badge ─────────────────────────────────────────────────────────────
const taskBadge = ref(0)
const isDark    = ref(true)

onMounted(() => {
    fetch('/tasks/badge-count', { credentials: 'include' })
        .then(r => r.json())
        .then(d => { taskBadge.value = d.count || 0 })
        .catch(() => {})

    const savedTheme = user.value?.theme || localStorage.getItem('fv_theme') || 'dark'
    applyTheme(savedTheme !== 'light')

    const saved = localStorage.getItem('fv_sidebar')
    if (saved !== null) sidebarExpanded.value = saved === 'expanded'
})

function applyTheme(dark) {
    isDark.value = dark
    const root = document.documentElement
    if (dark) {
        root.setAttribute('data-theme', 'dark')
        root.style.setProperty('--fv-bg',      '#0c203d')
        root.style.setProperty('--fv-nav',     '#0C1829')
        root.style.setProperty('--fv-card',    '#0C1829')
        root.style.setProperty('--fv-border',  'rgba(162, 244, 253, 0.5)')
        root.style.setProperty('--fv-text',    '#E2E8F0')
        root.style.setProperty('--fv-muted',   '#ffffff')
        root.style.setProperty('--fv-input',   '#162032')
        root.style.setProperty('--fv-sidebar', '#0B1A30')
    } else {
        root.setAttribute('data-theme', 'light')
        root.style.setProperty('--fv-bg',      '#F0F4F8')
        root.style.setProperty('--fv-nav',     '#ffffff')
        root.style.setProperty('--fv-card',    '#ffffff')
        root.style.setProperty('--fv-border',  '#e2e8f0')
        root.style.setProperty('--fv-text',    '#0f172a')
        root.style.setProperty('--fv-muted',   '#64748b')
        root.style.setProperty('--fv-input',   '#f8fafc')
        root.style.setProperty('--fv-sidebar', '#f1f5f9')
    }
}

function toggleTheme() {
    const newDark = !isDark.value
    applyTheme(newDark)
    localStorage.setItem('fv_theme', newDark ? 'dark' : 'light')
}

function toggleLocale() {
    const newLocale = locale.value === 'en' ? 'ar' : 'en'
    setLocale(newLocale)
}

function toggleSidebar() {
    sidebarExpanded.value = !sidebarExpanded.value
    localStorage.setItem('fv_sidebar', sidebarExpanded.value ? 'expanded' : 'collapsed')
}

// ── Nav modules — each has a featureKey so we can gate visibility ──────────
const allAnalysisModules = computed(() => [
    {
        label: t('menu.originationAnalysis'),
        route: 'company.sales.index',
        routeMatch: 'company.sales.*',
        featureKey: 'sales_analysis',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>`
    },
    {
        label: t('menu.revenuesAnalysis'),
        route: 'company.revenues.index',
        routeMatch: 'company.revenues.*',
        featureKey: 'revenues_analysis',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>`
    },
    {
        label: t('menu.expensesAnalysis'),
        route: 'company.expenses.index',
        routeMatch: 'company.expenses.*',
        featureKey: 'expenses_analysis',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>`
    },
    {
        label: t('menu.profitability'),
        route: 'company.profitability.index',
        routeMatch: 'company.profitability.*',
        featureKey: 'expenses_analysis',   // same gate as Expenses Analysis (they are one feature)
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>`
    },
    {
        label: t('menu.financialStatements'),
        route: 'company.financial-statements.index',
        routeMatch: 'company.financial-statements.*',
        featureKey: 'financial_statements',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>`
    },
    {
        label: t('menu.kpis'),
        route: 'company.kpis.index',
        routeMatch: 'company.kpis.*',
        featureKey: 'financial_statements', // same gate as Financial Statements (they are one feature)
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>`
    },
])

const allPlanningModules = computed(() => [
    {
        label: t('menu.financialStudies'),
        route: 'company.financial-studies.index',
        routeMatch: 'company.financial-studies.*',
        featureKey: 'financial_studies',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M4 19h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>`
    },
    {
        label: t('menu.projectsTasks'),
        route: 'company.projects.index',
        routeMatch: 'company.projects.*',
        featureKey: 'projects_tasks',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7l2 2 4-4"/>`
    },
    {
        label: t('menu.statistica'),
        route: 'company.statistica.index',
        routeMatch: 'company.statistica.*',
        featureKey: 'statistica',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>`
    },
])

// Filtered versions — only show items whose featureKey is enabled
const analysisModules  = computed(() => allAnalysisModules.value.filter(m => hasFeature(m.featureKey)))
const planningModules  = computed(() => allPlanningModules.value.filter(m => hasFeature(m.featureKey)))

// Tool visibility
const showLoanCalc       = computed(() => hasFeature('loan_calculator'))
const showDiscountCalc   = computed(() => hasFeature('discount_calculator'))
const showProductMix     = computed(() => hasFeature('product_mix'))
const showCreditRating   = computed(() => hasFeature('credit_rating'))
const showCustomerCredit = computed(() => hasFeature('customer_credit'))

// Whether the Tools group has anything to show (to hide the group header when all tools are off)
const hasAnyTool = computed(() =>
    showLoanCalc.value || showDiscountCalc.value || showProductMix.value ||
    showCreditRating.value || showCustomerCredit.value
)
</script>

<template>
    <div>
        <div class="min-h-screen transition-colors duration-300" style="background-color: var(--fv-bg, #0B1120);">

            <!-- ══════════════════════════════════════════════════════
                 TOP NAVIGATION BAR
            ═════════════════════════════════════════════════════════ -->
            <nav class="border-b sticky top-0 transition-colors duration-300"
                style="z-index:10000; background-color: var(--fv-nav, #0d1426); border-color: var(--fv-border, #2d4163);">

                <div class="mx-auto max-w-full px-4 sm:px-6">
                    <div class="flex h-16 items-center justify-between">

                        <!-- LEFT: Logo + Nav Links -->
                        <div class="flex items-center gap-4">

                            <!-- Sidebar toggle (only when inside a company) -->
                            <button v-if="hasSidebar" @click="toggleSidebar"
                                class="fv-icon-btn hidden lg:flex" title="Toggle sidebar">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                                </svg>
                            </button>

                            <!-- Logo / Brand -->
                            <Link :href="route('dashboard')" class="flex items-center gap-2 flex-shrink-0">
                                <div class="fv-logo-mark">
                                    <svg viewBox="0 0 28 28" fill="none" class="w-full h-full">
                                        <rect width="28" height="28" rx="7" fill="#2563eb"/>
                                        <path d="M7 20L12 9l5 7 3-4 3 8" stroke="white" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </div>
                                <div class="hidden sm:block">
                                    <span class="text-base font-extrabold tracking-tight" style="color: #E2E8F0;">Pro</span><span class="text-base font-extrabold tracking-tight text-blue-500">Finova</span>
                                    <span class="text-xs font-semibold ml-1.5 px-1.5 py-0.5 rounded" style="background:rgba(59,130,246,0.12); color:#60a5fa;">NBFS</span>
                                </div>
                            </Link>

                            <!-- Divider -->
                            <div class="hidden lg:block w-px h-6" style="background-color: var(--fv-border, #2d4163);"></div>

                            <!-- Desktop Nav Links -->
                            <div class="hidden lg:flex items-center gap-0.5">
                                <Link :href="route('dashboard')" class="fv-nav-link"
                                    :class="route().current('dashboard') ? 'fv-nav-active' : ''">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                                    </svg>
                                    {{ t('nav.dashboard') }}
                                </Link>
                                <Link v-if="isSuperAdmin" :href="route('companies.index')" class="fv-nav-link"
                                    :class="route().current('companies.*') ? 'fv-nav-active' : ''">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 00-1-1h-2a1 1 0 00-1 1v5m4 0H9" />
                                    </svg>
                                    {{ t('nav.companies') }}
                                </Link>
                                <Link v-if="isSuperAdmin || user?.role === 'company_admin'" :href="route('users.index')" class="fv-nav-link"
                                    :class="route().current('users.*') ? 'fv-nav-active' : ''">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                    </svg>
                                    {{ t('nav.users') }}
                                </Link>
                            </div>
                        </div>

                        <!-- RIGHT: Actions + User Menu -->
                        <div class="hidden sm:flex items-center gap-2">

                            <!-- Theme Toggle -->
                            <button @click="toggleTheme" class="fv-icon-btn" :title="isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode'">
                                <svg v-if="isDark" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M12 8a4 4 0 100 8 4 4 0 000-8z" />
                                </svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                                </svg>
                            </button>

                            <!-- Language Toggle -->
                            <button @click="toggleLocale" class="fv-lang-btn"
                                :title="locale === 'en' ? 'Switch to Arabic' : 'التبديل إلى الإنجليزية'">
                                <span class="fv-lang-active">{{ locale === 'en' ? 'EN' : 'ع' }}</span>
                                <span class="fv-lang-divider">/</span>
                                <span class="fv-lang-inactive">{{ locale === 'en' ? 'ع' : 'EN' }}</span>
                            </button>

                            <!-- My Tasks -->
                            <Link :href="route('tasks.index')" class="fv-tasks-btn">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                                </svg>
                                {{ t('nav.myTasks') }}
                                <span v-if="taskBadge > 0" class="fv-badge">{{ taskBadge }}</span>
                            </Link>

                            <!-- User Dropdown -->
                            <Dropdown align="right" width="48">
                                <template #trigger>
                                    <button type="button" class="fv-user-btn">
                                        <span class="fv-user-avatar">{{ user.name.charAt(0).toUpperCase() }}</span>
                                        <span class="hidden md:block text-sm font-medium" style="color: #E2E8F0;">{{ user.name }}</span>
                                        <svg class="h-3.5 w-3.5" style="color: #3B82F6;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </template>
                                <template #content>
                                    <div class="px-4 py-2.5 border-b" style="border-color: var(--fv-border, #2d4163);">
                                        <p class="text-xs mb-0.75 font-bold" style="color: #000080;">{{ user.name }}</p>
                                        <p class="text-xs mt-0.75 mb-0.75 break-words"  style="color: #000080 ;">{{ user.email }}</p>
                                        <span v-if="isSuperAdmin" class="inline-block mt-1 text-xs font-semibold px-1.5 py-0.5 rounded" style="background:rgba(59,130,246,0.15);color:#000080;">Super Admin</span>
                                    </div>
                                    <DropdownLink :href="route('profile.edit')">{{ t('nav.profile') }}</DropdownLink>
                                    <DropdownLink v-if="canSeeSettings" :href="route('company.settings.index', companyId)">
                                        <span class="flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                            Company Settings
                                        </span>
                                    </DropdownLink>
                                    <div v-if="isSuperAdmin" class="px-4 py-1.5">
                                        <p class="text-xs" style="color: #000080;">⚙ Open a company to access its settings</p>
                                    </div>
                                    <DropdownLink :href="route('logout')" method="post" as="button">{{ t('nav.logout') }}</DropdownLink>
                                </template>
                            </Dropdown>
                        </div>

                        <!-- Mobile: theme + hamburger -->
                        <div class="flex items-center gap-2 sm:hidden">
                            <button @click="toggleTheme" class="fv-icon-btn">
                                <svg v-if="isDark" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M12 8a4 4 0 100 8 4 4 0 000-8z" />
                                </svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                                </svg>
                            </button>
                            <button @click="showingMobileMenu = !showingMobileMenu" class="fv-icon-btn">
                                <svg class="h-5 w-5" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                    <path :class="{ hidden: showingMobileMenu, 'inline-flex': !showingMobileMenu }" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                    <path :class="{ hidden: !showingMobileMenu, 'inline-flex': showingMobileMenu }" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                    </div>
                </div>

                <!-- Mobile Menu -->
                <div v-show="showingMobileMenu" class="sm:hidden border-t" style="border-color: var(--fv-border, #2d4163);">
                    <div class="px-4 py-3 space-y-1">
                        <Link :href="route('dashboard')" class="fv-mobile-link" :class="route().current('dashboard') ? 'fv-mobile-link-active' : ''">{{ t('nav.dashboard') }}</Link>
                        <Link v-if="isSuperAdmin" :href="route('companies.index')" class="fv-mobile-link" :class="route().current('companies.*') ? 'fv-mobile-link-active' : ''">{{ t('nav.companies') }}</Link>
                        <Link v-if="isSuperAdmin || user?.role === 'company_admin'" :href="route('users.index')" class="fv-mobile-link" :class="route().current('users.*') ? 'fv-mobile-link-active' : ''">{{ t('nav.users') }}</Link>
                        <Link :href="route('tasks.index')" class="fv-mobile-link" style="color: #E2E8F0 !important;">
                            {{ t('nav.myTasks') }} <span v-if="taskBadge > 0" class="fv-badge ml-1">{{ taskBadge }}</span>
                        </Link>
                        <!-- Mobile module links when inside a company -->
                        <template v-if="hasSidebar">
                            <template v-if="analysisModules.length > 0">
                                <div class="pt-2 pb-1 px-3 text-xs font-semibold uppercase tracking-widest" style="color: #3B82F6;">{{ t('menu.analysis') }}</div>
                                <Link v-for="m in analysisModules" :key="m.route"
                                    :href="route(m.route, activeCompanyId)"
                                    class="fv-mobile-link">{{ m.label }}</Link>
                            </template>
                            <template v-if="planningModules.length > 0">
                                <div class="pt-2 pb-1 px-3 text-xs font-semibold uppercase tracking-widest" style="color: #3B82F6;">{{ t('menu.planning') }}</div>
                                <Link v-for="m in planningModules" :key="m.route"
                                    :href="route(m.route, activeCompanyId)"
                                    class="fv-mobile-link">{{ m.label }}</Link>
                            </template>
                            <template v-if="hasAnyTool">
                                <div class="pt-2 pb-1 px-3 text-xs font-semibold uppercase tracking-widest" style="color: #3B82F6;">{{ t('menu.tools') }}</div>
                                <Link v-if="showLoanCalc"       :href="route('loan-engine.index')"                             class="fv-mobile-link" :class="route().current('loan-engine.*') ? 'fv-mobile-link-active' : ''">{{ t('menu.loanCalculator') }}</Link>
                                <Link v-if="showDiscountCalc"   :href="route('discount-calculator.index')"                    class="fv-mobile-link" :class="route().current('discount-calculator.*') ? 'fv-mobile-link-active' : ''">{{ t('menu.discountCalculator') }}</Link>
                                <Link v-if="showProductMix"     :href="route('product-mix.index')"                            class="fv-mobile-link" :class="route().current('product-mix.*') ? 'fv-mobile-link-active' : ''">{{ t('menu.productMix') }}</Link>
                                <Link v-if="showCreditRating"   :href="route('company.credit-rating.index', activeCompanyId)" class="fv-mobile-link" :class="route().current('company.credit-rating.*') ? 'fv-mobile-link-active' : ''">{{ t('menu.creditRating') }}</Link>
                                <Link v-if="showCustomerCredit" :href="route('company.customer-credit.index', activeCompanyId)" class="fv-mobile-link" :class="route().current('company.customer-credit.*') ? 'fv-mobile-link-active' : ''">{{ t('menu.customerCredit') }}</Link>
                            </template>
                            <div class="border-t my-1" style="border-color: var(--fv-border);"></div>
                            <Link :href="route('company.settings.index', activeCompanyId)" class="fv-mobile-link">⚙ {{ t('menu.settings') }}</Link>
                        </template>
                    </div>
                    <div class="px-4 py-3 border-t space-y-1" style="border-color: var(--fv-border, #2d4163);">
                        <p class="text-sm font-semibold px-3" style="color: #E2E8F0;">{{ user.name }}</p>
                        <p class="text-xs px-3 mb-2" style="color: #3B82F6;">{{ user.email }}</p>
                        <Link :href="route('profile.edit')" class="fv-mobile-link">{{ t('nav.profile') }}</Link>
                        <Link :href="route('logout')" method="post" as="button" class="fv-mobile-link w-full text-left">{{ t('nav.logout') }}</Link>
                    </div>
                </div>

            </nav>

            <SubscriptionAlert />

            <!-- ══════════════════════════════════════════════════════
                 BODY: Sidebar + Page Content
            ═════════════════════════════════════════════════════════ -->
            <div class="flex" style="min-height: calc(100vh - 4rem);">

                <!-- ── SIDEBAR ─────────────────────────────────────── -->
                <aside v-if="hasSidebar"
                    :class="['fv-sidebar hidden lg:flex flex-col sticky top-16 h-[calc(100vh-4rem)] transition-all duration-300 ease-in-out flex-shrink-0',
                        sidebarExpanded ? 'w-56' : 'w-[60px]']"
                    style="background-color: var(--fv-sidebar, #151f30); border-right: 1px solid var(--fv-border, #2d4163);">

                    <div class="flex-1 overflow-y-auto py-4 flex flex-col gap-0.5 px-2">

                        <!-- ── ANALYSIS GROUP ──────────────────────── -->
                        <template v-if="analysisModules.length > 0">
                            <div v-if="sidebarExpanded"
                                class="px-3 pt-1 pb-2 text-xs font-bold uppercase tracking-widest"
                                style="color: #3B82F6;">
                                {{ t('menu.analysis') }}
                            </div>
                            <div v-else class="h-px mx-2 mb-2 mt-1" style="background: var(--fv-border);"></div>

                            <Link v-for="mod in analysisModules" :key="mod.route"
                                :href="route(mod.route, activeCompanyId)"
                                :title="!sidebarExpanded ? mod.label : ''"
                                :class="['fv-sidebar-link', route().current(mod.routeMatch) ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" v-html="mod.icon"></svg>
                                <span v-if="sidebarExpanded" class="truncate">{{ mod.label }}</span>
                            </Link>
                        </template>

                        <!-- Divider before Planning -->
                        <div v-if="analysisModules.length > 0 && planningModules.length > 0"
                            class="my-3 mx-2 h-px" style="background: var(--fv-border, #2d4163);"></div>

                        <!-- ── PLANNING GROUP ───────────────────────── -->
                        <template v-if="planningModules.length > 0">
                            <div v-if="sidebarExpanded"
                                class="px-3 pb-2 text-xs font-bold uppercase tracking-widest"
                                style="color: #3B82F6;">
                                {{ t('menu.planning') }}
                            </div>

                            <Link v-for="mod in planningModules" :key="mod.route"
                                :href="route(mod.route, activeCompanyId)"
                                :title="!sidebarExpanded ? mod.label : ''"
                                :class="['fv-sidebar-link', route().current(mod.routeMatch) ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" v-html="mod.icon"></svg>
                                <span v-if="sidebarExpanded" class="truncate">{{ mod.label }}</span>
                            </Link>
                        </template>

                        <!-- Divider before Tools -->
                        <div v-if="hasAnyTool"
                            class="my-3 mx-2 h-px" style="background: var(--fv-border, #2d4163);"></div>

                        <!-- ── TOOLS GROUP ──────────────────────────── -->
                        <template v-if="hasAnyTool">
                            <div v-if="sidebarExpanded"
                                class="px-3 pb-2 text-xs font-bold uppercase tracking-widest"
                                style="color: #3B82F6;">
                                {{ t('menu.tools') }}
                            </div>
                            <div v-else class="h-px mx-2 mb-2" style="background: var(--fv-border);"></div>

                            <!-- Loan Calculator -->
                            <Link v-if="showLoanCalc"
                                :href="route('loan-engine.index')"
                                :title="!sidebarExpanded ? t('menu.loanCalculator') : ''"
                                :class="['fv-sidebar-link', route().current('loan-engine.*') ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M9 7H7a2 2 0 00-2 2v9a2 2 0 002 2h10a2 2 0 002-2V9a2 2 0 00-2-2h-2M9 7V5a2 2 0 012-2h2a2 2 0 012 2v2M9 7h6M9 12h.01M12 12h.01M15 12h.01M9 15h.01M12 15h.01M15 15h.01"/>
                                </svg>
                                <span v-if="sidebarExpanded">{{ t('menu.loanCalculator') }}</span>
                            </Link>

                            <!-- Discount Calculator -->
                            <Link v-if="showDiscountCalc"
                                :href="route('discount-calculator.index')"
                                :title="!sidebarExpanded ? t('menu.discountCalculator') : ''"
                                :class="['fv-sidebar-link', route().current('discount-calculator.*') ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M7 7h.01M17 17h.01M6.5 17.5l11-11M12 3a9 9 0 100 18A9 9 0 0012 3z"/>
                                </svg>
                                <span v-if="sidebarExpanded">{{ t('menu.discountCalculator') }}</span>
                            </Link>

                            <!-- Best Product Mix -->
                            <Link v-if="showProductMix"
                                :href="route('product-mix.index')"
                                :title="!sidebarExpanded ? t('menu.productMix') : ''"
                                :class="['fv-sidebar-link', route().current('product-mix.*') ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
                                </svg>
                                <span v-if="sidebarExpanded">{{ t('menu.productMix') }}</span>
                            </Link>

                            <!-- Portfolio Credit Rating -->
                            <Link v-if="showCreditRating"
                                :href="route('company.credit-rating.index', activeCompanyId)"
                                :title="!sidebarExpanded ? t('menu.creditRating') : ''"
                                :class="['fv-sidebar-link', route().current('company.credit-rating.*') ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                </svg>
                                <span v-if="sidebarExpanded">{{ t('menu.creditRating') }}</span>
                            </Link>

                            <!-- Customer Credit Rating -->
                            <Link v-if="showCustomerCredit"
                                :href="route('company.customer-credit.index', activeCompanyId)"
                                :title="!sidebarExpanded ? t('menu.customerCredit') : ''"
                                :class="['fv-sidebar-link', route().current('company.customer-credit.*') ? 'fv-sidebar-active' : '',
                                    sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                                <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                                <span v-if="sidebarExpanded">{{ t('menu.customerCredit') }}</span>
                            </Link>
                        </template>

                    </div>

                    <!-- ── SETTINGS — pinned to bottom ────────────── -->
                    <div class="py-3 px-2 border-t" style="border-color: var(--fv-border, #2d4163);">
                        <Link
                            :href="route('company.settings.index', activeCompanyId)"
                            :title="!sidebarExpanded ? t('menu.settings') : ''"
                            :class="['fv-sidebar-link fv-sidebar-settings', route().current('company.settings.*') ? 'fv-sidebar-active' : '',
                                sidebarExpanded ? 'px-3' : 'px-0 justify-center']">
                            <svg class="flex-shrink-0 w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span v-if="sidebarExpanded">{{ t('menu.settings') }}</span>
                        </Link>
                    </div>

                </aside>

                <!-- ── PAGE CONTENT ────────────────────────────────── -->
                <main class="flex-1 min-w-0">
                    <slot />
                </main>

            </div>

        </div>
    </div>
</template>

<style>
/* ═══════════════════════════════════════════════════════════════════
   FINVERO GLOBAL DESIGN SYSTEM
   Nav text      : slate-200 (#E2E8F0)  — default readable
   Hover text    : cyan-400  (#22d3ee)  — clear feedback
   Active sidebar: yellow    (#facc15)  — unmissable, warm, relaxed
   Active topnav : cyan-300  (#67e8f9)  — subtler for horizontal bar
═══════════════════════════════════════════════════════════════════ */

.fv-bg          { background-color: var(--fv-bg,     #3e6fc4); }
.fv-header-bg   { background-color: var(--fv-nav,    #1a2438); }
.fv-card-bg     { background-color: var(--fv-card,   #1e2d45); }
.fv-border      { border-color:     var(--fv-border, #2d4163); }
.fv-text-primary{ color: var(--fv-text,  #E2E8F0); }
.fv-text-muted  { color: var(--fv-muted, #7fa8c9); }

.fv-input {
    background-color: var(--fv-input, #162032);
    border: 1px solid var(--fv-border, #2d4163);
    color: var(--fv-text, #E2E8F0);
    outline: none;
    transition: border-color 0.15s ease;
}
.fv-input:focus { border-color: #3B82F6; }
.fv-input::placeholder { color: var(--fv-muted, #7fa8c9); }

.fv-btn-secondary {
    background-color: var(--fv-card, #1e2d45);
    border: 1px solid var(--fv-border, #2d4163);
    color: var(--fv-text, #E2E8F0);
    cursor: pointer;
    transition: all 0.15s ease;
}
.fv-btn-secondary:hover { border-color: #3B82F6; color: #60a5fa; }

.fv-avatar {
    width: 2.5rem; height: 2.5rem; border-radius: 0.5rem;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg, #3B82F6, #1d4ed8);
    color: white; font-size: 1rem; font-weight: 700; flex-shrink: 0;
}

.fv-nav-link {
    display: flex; align-items: center; gap: 0.375rem;
    padding: 0.375rem 0.75rem; border-radius: 0.5rem;
    font-size: 0.8125rem; font-weight: 500;
    color: #E2E8F0;
    transition: all 0.15s ease; text-decoration: none; white-space: nowrap;
}
.fv-nav-link:hover { color: #22d3ee; background-color: rgba(34,211,238,0.08); }
.fv-nav-active { color: #67e8f9 !important; background-color: rgba(34,211,238,0.10) !important; font-weight: 600; }

.fv-sidebar-link {
    display: flex; align-items: center; gap: 0.625rem;
    padding-top: 0.5rem; padding-bottom: 0.5rem;
    border-radius: 0.5rem;
    font-size: 0.8125rem; font-weight: 500;
    color: #ffffff;
    text-decoration: none;
    transition: all 0.15s ease;
    white-space: nowrap; overflow: hidden;
    border-left: 3px solid transparent;
}
.fv-sidebar-link:hover {
    color: #0fe29c;
    background-color: rgba(34,211,238,0.07);
}

.fv-sidebar-active {
    color: #facc15 !important;
    background-color: rgba(250,204,21,0.10) !important;
    border-left: 3px solid #facc15 !important;
    font-weight: 700;
}

.fv-sidebar-settings:hover {
    color: #c4b5fd !important;
    background-color: rgba(167,139,250,0.08) !important;
}
.fv-sidebar-active.fv-sidebar-settings {
    color: #facc15 !important;
    background-color: rgba(250,204,21,0.10) !important;
    border-left: 3px solid #facc15 !important;
}

.fv-mobile-link {
    display: block; padding: 0.5rem 0.75rem; border-radius: 0.5rem;
    font-size: 0.875rem; font-weight: 500;
    color: #E2E8F0; text-decoration: none;
    transition: all 0.15s ease; cursor: pointer;
    background: transparent; border: none;
}
.fv-mobile-link:hover { color: #22d3ee; background-color: rgba(34,211,238,0.07); }
.fv-mobile-link-active { color: #facc15 !important; background-color: rgba(250,204,21,0.08) !important; }

.fv-icon-btn {
    width: 2.25rem; height: 2.25rem;
    display: flex; align-items: center; justify-content: center;
    border-radius: 0.5rem;
    border: 1px solid var(--fv-border, #2d4163);
    background-color: var(--fv-card, #1e2d45);
    color: #E2E8F0;
    transition: all 0.15s ease; cursor: pointer;
}
.fv-icon-btn:hover { color: #22d3ee; border-color: #22d3ee; }

.fv-tasks-btn {
    display: flex; align-items: center; gap: 0.375rem;
    font-size: 0.8125rem; font-weight: 600;
    padding: 0.375rem 0.75rem; border-radius: 0.5rem;
    color: #E2E8F0; text-decoration: none;
    transition: all 0.15s ease; position: relative;
}
.fv-tasks-btn:hover { color: #22d3ee; background-color: rgba(34,211,238,0.07); }

.fv-badge {
    background-color: #ef4444; color: white;
    font-size: 0.6rem; font-weight: 700;
    padding: 0.1rem 0.4rem; border-radius: 9999px; line-height: 1.4;
}

.fv-lang-btn {
    display: flex; align-items: center; gap: 0.2rem;
    padding: 0.375rem 0.625rem; border-radius: 0.5rem;
    border: 1px solid var(--fv-border, #2d4163);
    background-color: var(--fv-card, #1e2d45);
    font-size: 0.7rem; font-weight: 700; letter-spacing: 0.05em;
    cursor: pointer; transition: all 0.15s ease; color: #E2E8F0;
}
.fv-lang-btn:hover { border-color: #22d3ee; color: #22d3ee; }
.fv-lang-active   { color: #22d3ee; }
.fv-lang-divider  { color: #2d4163; }
.fv-lang-inactive { color: #7fa8c9; }

.fv-logo-mark { width: 2rem; height: 2rem; flex-shrink: 0; }

.fv-user-btn {
    display: inline-flex; align-items: center; gap: 0.5rem;
    padding: 0.375rem 0.75rem; border-radius: 0.5rem;
    border: 1px solid var(--fv-border, #2d4163);
    background-color: var(--fv-card, #1e2d45);
    cursor: pointer; transition: all 0.15s ease;
}
.fv-user-btn:hover { border-color: #22d3ee; }
.fv-user-avatar {
    width: 1.5rem; height: 1.5rem; border-radius: 9999px;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg, #3B82F6, #1d4ed8);
    color: white; font-size: 0.65rem; font-weight: 700; flex-shrink: 0;
}

/* ══ LIGHT MODE OVERRIDES ══════════════════════════════════════════════ */
[data-theme="light"] .fv-nav-link { color: #1e3a5f; }
[data-theme="light"] .fv-nav-link:hover { color: #1d4ed8; background-color: rgba(59,130,246,0.08); }
[data-theme="light"] .fv-nav-active { color: #1d4ed8 !important; background-color: rgba(59,130,246,0.12) !important; }
[data-theme="light"] .fv-sidebar-link { color: #1e3a5f; }
[data-theme="light"] .fv-sidebar-link:hover { color: #1d4ed8; background-color: rgba(59,130,246,0.08); }
[data-theme="light"] .fv-sidebar-active { color: #1d4ed8 !important; background-color: rgba(59,130,246,0.10) !important; border-left: 3px solid #1d4ed8 !important; }
[data-theme="light"] .fv-sidebar-settings:hover { color: #7c3aed !important; background-color: rgba(124,58,237,0.08) !important; }
[data-theme="light"] .fv-sidebar-active.fv-sidebar-settings { color: #1d4ed8 !important; background-color: rgba(59,130,246,0.10) !important; border-left: 3px solid #1d4ed8 !important; }
[data-theme="light"] .fv-mobile-link { color: #1e3a5f; }
[data-theme="light"] .fv-mobile-link:hover { color: #1d4ed8; background-color: rgba(59,130,246,0.08); }
[data-theme="light"] .fv-mobile-link-active { color: #1d4ed8 !important; background-color: rgba(59,130,246,0.10) !important; }
[data-theme="light"] .fv-icon-btn { color: #1e3a5f; background-color: #ffffff; border-color: #cbd5e1; }
[data-theme="light"] .fv-icon-btn:hover { color: #1d4ed8; border-color: #3B82F6; }
[data-theme="light"] .fv-tasks-btn { color: #1e3a5f; }
[data-theme="light"] .fv-tasks-btn:hover { color: #1d4ed8; background-color: rgba(59,130,246,0.08); }
[data-theme="light"] .fv-lang-btn { color: #1e3a5f; background-color: #ffffff; border-color: #cbd5e1; }
[data-theme="light"] .fv-lang-btn:hover { border-color: #3B82F6; color: #1d4ed8; }
[data-theme="light"] .fv-lang-active   { color: #1d4ed8; }
[data-theme="light"] .fv-lang-divider  { color: #94a3b8; }
[data-theme="light"] .fv-lang-inactive { color: #64748b; }
[data-theme="light"] .fv-user-btn { background-color: #ffffff; border-color: #cbd5e1; }
[data-theme="light"] .fv-user-btn:hover { border-color: #3B82F6; }
[data-theme="light"] .fv-text-primary { color: #0f172a; }
[data-theme="light"] .fv-text-muted   { color: #64748b; }
</style>