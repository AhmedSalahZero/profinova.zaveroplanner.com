<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { tx } from '@/i18n/tx'

const props = defineProps({
  companyId: { type: [Number, String], required: true },
  studyId: { type: [Number, String], required: true },
  studyName: { type: String, default: '' },
  currentPage: { type: String, default: '' },
  streams: { type: Array, default: () => [] },
  statuses: { type: Object, default: () => ({}) },
})

const { t } = useI18n()

const bar = ref(null)
const salesTrigger = ref(null)
const fixedAssetsTrigger = ref(null)
const openMenu = ref(null)
const menuStyle = ref({})
const canLeft = ref(false)
const canRight = ref(false)

const studyBase = computed(
  () => `/companies/${props.companyId}/financial-studies/${props.studyId}`,
)

const allStreams = [
  { key: 'leasing', route: 'leasing' },
  { key: 'direct_factoring', route: 'direct-factoring' },
  { key: 'reverse_factoring', route: 'reverse-factoring' },
  { key: 'ijara_mortgage', route: 'ijara-mortgage' },
  { key: 'portfolio_mortgage', route: 'portfolio-mortgage' },
  { key: 'consumer_finance', route: 'consumer-finance' },
  { key: 'sukuk', route: 'sukuk' },
  { key: 'micro_finance', route: 'microfinance' },
  { key: 'securitization', route: 'securitization' },
]

const salesItems = computed(() => allStreams
  .filter((stream) => props.streams.includes(stream.key))
  .map((stream) => ({
    key: stream.key,
    label: t('studyMenu.projection', {
      stream: t(`studyMenu.streams.${stream.key}`),
    }),
    href: `${studyBase.value}/sales/${stream.route}`,
    status: props.statuses[stream.key] ?? null,
  })))

const salesKeys = computed(() => salesItems.value.map((item) => item.key))
const salesActive = computed(() => salesKeys.value.includes(props.currentPage))

const fixedAssetsItems = computed(() => [
  {
    key: 'fixed_assets_general',
    label: t('studyMenu.generalFixedAssets'),
    href: `${studyBase.value}/fixed-assets/general`,
    status: props.statuses.fixed_assets_general ?? null,
  },
  {
    key: 'fixed_assets_per_employee',
    label: t('studyMenu.fixedAssetsPerEmployee'),
    href: `${studyBase.value}/fixed-assets/per-employee`,
    status: props.statuses.fixed_assets_per_employee ?? null,
  },
  ...(props.streams.includes('micro_finance')
    ? [{
        key: 'fixed_assets_new_branches',
        label: t('studyMenu.newBranchesFixedAssets'),
        href: `${studyBase.value}/fixed-assets/new-branches`,
        status: props.statuses.fixed_assets_new_branches ?? null,
      }]
    : []),
])

const fixedAssetsActive = computed(() => [
  'fixed_assets_general',
  'fixed_assets_per_employee',
  'fixed_assets_new_branches',
].includes(props.currentPage))

function statusState(status) {
  if (status?.is_calculated && !status.needs_recalculation) return 'done'
  if (status?.needs_recalculation) return 'attn'
  if (status?.is_saved) return 'saved'
  return null
}

function statusClasses(status) {
  return stateClasses(statusState(status))
}

function stateClasses(state) {
  return state === 'saved' ? ['saved', 'info'] : state
}

function statusTitle(status) {
  const state = statusState(status)
  if (state === 'done') return tx('Calculated and up to date')
  if (state === 'attn') return tx('General Assumptions changed, recalculation needed')
  if (state === 'saved') return tx('Saved, not yet calculated')
  return ''
}

// one item of a menu
function itemTitle(status) {
  if (isStale(status)) return tx('Previously calculated, recalculate after the General Assumptions change')
  if (statusState(status) === 'attn') return tx('Needs recalculation')
  return statusTitle(status)
}

// the whole group, on its button
function groupTitle(state) {
  if (state === 'done') return tx('All projections calculated and up to date')
  if (state === 'attn') return tx('One or more projections need recalculation after the General Assumptions change')
  if (state === 'saved') return tx('Saved, calculate each projection to see results')
  return ''
}

// it was calculated, then the General Assumptions changed. A copied study was never calculated, so it is not stale.
function isStale(status) {
  return !!(status?.is_calculated && status.needs_recalculation)
}

function aggregateState(items) {
  if (items.some((item) => isStale(item.status))) return 'attn'
  if (items.length > 0 && items.every((item) => statusState(item.status) === 'done')) return 'done'
  if (items.some((item) => item.status?.is_saved)) return 'saved'
  return null
}

const salesStatus = computed(() => aggregateState(salesItems.value))
const fixedAssetsStatus = computed(() => aggregateState(fixedAssetsItems.value))

function triggerFor(menu) {
  return menu === 'sales' ? salesTrigger.value : fixedAssetsTrigger.value
}

function placeMenu() {
  if (!openMenu.value) return

  const rect = triggerFor(openMenu.value)?.getBoundingClientRect()
  if (!rect) return

  const rtl = document.documentElement.dir === 'rtl'
  const offset = rtl
    ? Math.max(8, window.innerWidth - rect.right)
    : Math.max(8, rect.left)

  menuStyle.value = {
    top: `${rect.bottom + 6}px`,
    left: 'auto',
    right: 'auto',
    [rtl ? 'right' : 'left']: `${offset}px`,
  }
}

async function toggleMenu(menu) {
  openMenu.value = openMenu.value === menu ? null : menu
  if (openMenu.value) {
    await nextTick()
    placeMenu()
  }
}

function closeMenu() {
  openMenu.value = null
}

function measure() {
  const element = bar.value
  if (!element) return

  const max = element.scrollWidth - element.clientWidth
  const position = element.scrollLeft
  if (max <= 2) {
    canLeft.value = false
    canRight.value = false
    return
  }

  const rtl = document.documentElement.dir === 'rtl'
  canLeft.value = rtl ? position > -max + 2 : position > 2
  canRight.value = rtl ? position < -2 : position < max - 2
}

function onScroll() {
  placeMenu()
  measure()
}

function nudge(direction) {
  const element = bar.value
  element?.scrollBy?.({
    left: direction * Math.max(160, element.clientWidth * 0.6),
    behavior: 'smooth',
  })
}

function onWheel(event) {
  const element = bar.value
  if (
    !element
    || element.scrollWidth <= element.clientWidth + 2
    || Math.abs(event.deltaY) <= Math.abs(event.deltaX)
  ) return

  event.preventDefault()
  element.scrollLeft += event.deltaY
}

function onOutsideClick(event) {
  if (
    openMenu.value
    && !event.target.closest?.('[data-snav-trigger], [data-snav-menu]')
  ) closeMenu()
}

function onKeydown(event) {
  if (event.key === 'Escape') closeMenu()
}

function onResize() {
  closeMenu()
  measure()
}

let resizeObserver = null

onMounted(() => {
  document.addEventListener('click', onOutsideClick)
  document.addEventListener('keydown', onKeydown)
  window.addEventListener('resize', onResize)

  bar.value
    ?.querySelector('[aria-current="page"]')
    ?.scrollIntoView?.({ inline: 'center', block: 'nearest' })

  measure()
  if (typeof ResizeObserver !== 'undefined' && bar.value) {
    resizeObserver = new ResizeObserver(measure)
    resizeObserver.observe(bar.value)
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('click', onOutsideClick)
  document.removeEventListener('keydown', onKeydown)
  window.removeEventListener('resize', onResize)
  resizeObserver?.disconnect()
})
</script>

<template>
  <nav class="snav" :aria-label="t('shell.studyNav')" data-study-nav>
    <div class="wrap snav-in">
      <span class="snav-name" :title="studyName">{{ studyName }}</span>

      <div class="snav-scroll">
        <button
          v-show="canLeft"
          type="button"
          class="snav-arrow snav-arrow-l"
          :aria-label="t('shell.scrollLeft')"
          data-nav-arrow="left"
          @click="nudge(-1)"
        >
          ‹
        </button>

        <div ref="bar" class="snav-bar" @scroll.passive="onScroll" @wheel="onWheel">
          <a
            :href="`${studyBase}/edit`"
            class="snav-i s-study"
            :class="{ on: currentPage === 'setup' }"
            :aria-current="currentPage === 'setup' ? 'page' : undefined"
            data-nav="setup"
          >
            <span
              v-if="statusState(statuses.setup)"
              class="snav-dot snav-status"
              :class="statusClasses(statuses.setup)"
              :title="statusTitle(statuses.setup)"
              :aria-label="statusTitle(statuses.setup)"
            />
            {{ t('studyMenu.studyInformation') }}
          </a>

          <a
            :href="`${studyBase}/general-assumptions`"
            class="snav-i s-study"
            :class="{ on: currentPage === 'general_assumptions' }"
            :aria-current="currentPage === 'general_assumptions' ? 'page' : undefined"
            data-nav="general_assumptions"
          >
            <span
              v-if="statusState(statuses.general_assumptions)"
              class="snav-dot snav-status"
              :class="statusClasses(statuses.general_assumptions)"
              :title="statusTitle(statuses.general_assumptions)"
              :aria-label="statusTitle(statuses.general_assumptions)"
            />
            {{ t('studyMenu.generalAssumptions') }}
          </a>

          <button
            ref="salesTrigger"
            type="button"
            class="snav-i s-data"
            :class="{ on: salesActive }"
            :aria-current="salesActive ? 'page' : undefined"
            aria-haspopup="true"
            :aria-expanded="openMenu === 'sales'"
            data-snav-trigger
            data-nav="sales"
            @click="toggleMenu('sales')"
          >
            <span class="snav-no">1</span>
            <span
              v-if="salesStatus"
              class="snav-dot snav-status"
              :class="stateClasses(salesStatus)"
              :title="groupTitle(salesStatus)"
              :aria-label="groupTitle(salesStatus)"
            />
            {{ t('studyMenu.salesProjections') }}
            <span class="snav-count">{{ salesItems.length }}</span>
            <span class="snav-caret" aria-hidden="true">▾</span>
          </button>

          <a
            :href="`${studyBase}/manpower`"
            class="snav-i s-data"
            :class="{ on: currentPage === 'manpower' }"
            :aria-current="currentPage === 'manpower' ? 'page' : undefined"
            data-nav="manpower"
          >
            <span class="snav-no">2</span>
            <span
              v-if="statusState(statuses.manpower)"
              class="snav-dot snav-status"
              :class="statusClasses(statuses.manpower)"
              :title="statusTitle(statuses.manpower)"
              :aria-label="statusTitle(statuses.manpower)"
            />
            {{ t('studyMenu.manpower') }}
          </a>

          <a
            :href="`${studyBase}/expenses`"
            class="snav-i s-data"
            :class="{ on: currentPage === 'expenses' }"
            :aria-current="currentPage === 'expenses' ? 'page' : undefined"
            data-nav="expenses"
          >
            <span class="snav-no">3</span>
            <span
              v-if="statusState(statuses.expenses)"
              class="snav-dot snav-status"
              :class="statusClasses(statuses.expenses)"
              :title="statusTitle(statuses.expenses)"
              :aria-label="statusTitle(statuses.expenses)"
            />
            {{ t('studyMenu.expenses') }}
          </a>

          <button
            ref="fixedAssetsTrigger"
            type="button"
            class="snav-i s-data"
            :class="{ on: fixedAssetsActive }"
            :aria-current="fixedAssetsActive ? 'page' : undefined"
            aria-haspopup="true"
            :aria-expanded="openMenu === 'fixed-assets'"
            data-snav-trigger
            data-nav="fixed-assets"
            @click="toggleMenu('fixed-assets')"
          >
            <span class="snav-no">4</span>
            <span
              v-if="fixedAssetsStatus"
              class="snav-dot snav-status"
              :class="stateClasses(fixedAssetsStatus)"
              :title="groupTitle(fixedAssetsStatus)"
              :aria-label="groupTitle(fixedAssetsStatus)"
            />
            {{ t('studyMenu.fixedAssets') }}
            <span class="snav-caret" aria-hidden="true">▾</span>
          </button>

          <a
            :href="`${studyBase}/opening-balance`"
            class="snav-i s-data"
            :class="{ on: currentPage === 'opening_balance' }"
            :aria-current="currentPage === 'opening_balance' ? 'page' : undefined"
            data-nav="opening_balance"
          >
            <span class="snav-no">5</span>
            <span
              v-if="statusState(statuses.opening_balance)"
              class="snav-dot snav-status"
              :class="statusClasses(statuses.opening_balance)"
              :title="statusTitle(statuses.opening_balance)"
              :aria-label="statusTitle(statuses.opening_balance)"
            />
            {{ t('studyMenu.openingBalance') }}
          </a>

          <span class="snav-sep" aria-hidden="true" />

          <a
            :href="`${studyBase}/results`"
            class="snav-i s-res"
            :class="{ on: currentPage === 'results' }"
            :aria-current="currentPage === 'results' ? 'page' : undefined"
            data-nav="results"
          >
            <span
              v-if="statusState(statuses.financial_results)"
              class="snav-dot snav-status"
              :class="statusClasses(statuses.financial_results)"
              :title="statusTitle(statuses.financial_results)"
              :aria-label="statusTitle(statuses.financial_results)"
            />
            {{ t('studyMenu.financialResults') }}
          </a>
        </div>

        <button
          v-show="canRight"
          type="button"
          class="snav-arrow snav-arrow-r"
          :aria-label="t('shell.scrollRight')"
          data-nav-arrow="right"
          @click="nudge(1)"
        >
          ›
        </button>
      </div>
    </div>

    <Teleport to="body">
      <ul
        v-if="openMenu === 'sales'"
        class="snav-menu"
        :style="menuStyle"
        role="menu"
        data-snav-menu
      >
        <li v-for="item in salesItems" :key="item.key" role="none">
          <a
            :href="item.href"
            role="menuitem"
            :class="{ on: currentPage === item.key }"
            @click="closeMenu"
          >
            <span
              class="snav-dot"
              :class="stateClasses(statusState(item.status))"
              :title="itemTitle(item.status)"
              :aria-label="statusState(item.status) ? itemTitle(item.status) : undefined"
              :aria-hidden="statusState(item.status) ? undefined : 'true'"
            />
            <span class="snav-menu-label">{{ tx(item.label) }}</span>
            <span
              v-if="isStale(item.status)"
              class="snav-recalc"
              :title="tx('Recalculation required')"
            >
              {{ tx('recalc') }}
            </span>
          </a>
        </li>
      </ul>

      <ul
        v-if="openMenu === 'fixed-assets'"
        class="snav-menu"
        :style="menuStyle"
        role="menu"
        data-snav-menu
      >
        <li v-for="item in fixedAssetsItems" :key="item.key" role="none">
          <a
            :href="item.href"
            role="menuitem"
            :class="{ on: currentPage === item.key }"
            @click="closeMenu"
          >
            <span
              class="snav-dot"
              :class="stateClasses(statusState(item.status))"
              :title="itemTitle(item.status)"
              :aria-label="statusState(item.status) ? itemTitle(item.status) : undefined"
              :aria-hidden="statusState(item.status) ? undefined : 'true'"
            />
            <span class="snav-menu-label">{{ tx(item.label) }}</span>
            <span
              v-if="isStale(item.status)"
              class="snav-recalc"
              :title="tx('Recalculation required')"
            >
              {{ tx('recalc') }}
            </span>
          </a>
        </li>
      </ul>
    </Teleport>
  </nav>
</template>
