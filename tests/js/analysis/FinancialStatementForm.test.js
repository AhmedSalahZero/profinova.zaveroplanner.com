// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Financial Statement entry form
//  Location: tests/js/analysis/FinancialStatementForm.test.js
//
//  Opens the real "new statement" screen, types figures the way a user would
//  (through the screen's own fields) and checks the totals and the balance
//  message the user sees: net fixed assets, the credit-loss reserve taken off
//  the portfolio, total assets, liabilities, equity, and the computed income
//  lines (net profit = revenue - expenses).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import Create from '@/Pages/FinancialStatements/Create.vue'

const Shell = defineComponent({ name: 'AuthenticatedLayout', render() { return h('div', this.$slots.default?.()) } })

const INCOME = [
  { key: 'revenue',    label: 'Revenue',    computed: false },
  { key: 'expenses',   label: 'Expenses',   computed: false },
  { key: 'tax',        label: 'Tax',        computed: false },
  { key: 'net_profit', label: 'Net Profit', computed: true, from: [{ key: 'revenue', sign: 1 }, { key: 'expenses', sign: -1 }, { key: 'tax', sign: -1 }] },
]
const CASHFLOW = [
  { key: 'cf_in',  label: 'Cash In',  computed: false },
  { key: 'cf_out', label: 'Cash Out', computed: false },
  { key: 'cf_net', label: 'Net Cash', computed: true, from: [{ key: 'cf_in', sign: 1 }, { key: 'cf_out', sign: -1 }] },
]

function open(extra = {}) {
  return mount(Create, {
    props: {
      company: { id: 7, name: 'Nile Finance', currency: 'EGP' },
      incomeSections: INCOME, balanceSections: [], cashflowSections: CASHFLOW,
      ...extra,
    },
    global: { stubs: { AuthenticatedLayout: Shell, ZaveroLayout: Shell }, config: { warnHandler: () => {} } },
  })
}

// Put figures into the form's own fields (the same data the typed boxes edit).
async function fill(w, data) {
  const vm = w.vm
  if ('cash' in data) vm.cashBanks = data.cash
  if ('fixedAssets' in data) vm.fixedAssets = data.fixedAssets
  if ('performing' in data) Object.assign(vm.portfolio.performing, data.performing)
  if ('nonPerforming' in data) Object.assign(vm.portfolio.non_performing, data.nonPerforming)
  if ('funding' in data) vm.fundingLoans.amount = data.funding
  if ('creditors' in data) vm.otherCreditors = data.creditors
  if ('ltLoans' in data) vm.ltBankLoans = data.ltLoans
  if ('equity' in data) Object.assign(vm.equityData, data.equity)
  await nextTick()
}

beforeEach(() => resetInertia())

describe('the balance sheet totals', () => {
  it('start at zero and show no balance message while nothing is typed', () => {
    const w = open()
    expect(w.vm.totalAssets).toBe(0)
    expect(w.vm.totalLiabilities).toBe(0)
    expect(w.vm.totalEquity).toBe(0)
    expect(w.vm.bsCheckDiff).toBeNull()
    expect(w.text()).not.toContain('Balance sheet is balanced — Total Assets')
  })

  it('net fixed assets are cost less accumulated depreciation', async () => {
    const w = open()
    await fill(w, { fixedAssets: [{ gross_amount: 1000, accum_dep: 300 }, { gross_amount: '500', accum_dep: '100' }] })
    expect(w.vm.totalNetFA).toBe(1100)
    expect(w.vm.totalAssets).toBe(1100)
  })

  it('the credit-loss reserve is taken off the portfolio, never added', async () => {
    const w = open()
    await fill(w, { performing: { amount: 1000, ecl_amount: 50 }, nonPerforming: { amount: 200, ecl_amount: 100 } })
    expect(w.vm.totalAssets).toBe(1000 + 200 - 50 - 100)
  })

  it('total assets add every asset line and cash', async () => {
    const w = open()
    await fill(w, {
      cash: 400,
      fixedAssets: [{ gross_amount: 1000, accum_dep: 200 }],
      performing: { amount: 3000, ecl_amount: 90 },
    })
    w.vm.otherDebtors = [{ label: 'Rent deposit', amount: 60 }]
    w.vm.ltInvestments = [{ label: 'Shares', amount: 150 }]
    await nextTick()
    expect(w.vm.totalAssets).toBe(800 + 150 + 3000 - 90 + 60 + 400)
  })

  it('total liabilities add funding, creditors and loans', async () => {
    const w = open()
    await fill(w, { funding: 2000, creditors: [{ label: 'Supplier', amount: 100 }, { label: 'Tax', amount: 50 }], ltLoans: [{ label: 'Bank', amount: 700 }] })
    expect(w.vm.totalLiabilities).toBe(2850)
  })

  it('total equity adds capital, the three reserves and retained earnings', async () => {
    const w = open()
    await fill(w, { equity: { paid_up_capital: 1000, legal_reserve: 100, fra_reserve: 20, general_reserve: 30, retained_earnings: 250 } })
    expect(w.vm.totalEquity).toBe(1400)
  })

  it('text typed in the boxes is read as numbers and empty boxes count as zero', async () => {
    const w = open()
    await fill(w, { cash: '250', funding: '', equity: { paid_up_capital: '250', legal_reserve: '', fra_reserve: null, general_reserve: undefined, retained_earnings: 'abc' } })
    expect(w.vm.totalAssets).toBe(250)
    expect(w.vm.totalLiabilities).toBe(0)
    expect(w.vm.totalEquity).toBe(250)
    expect(w.vm.bsCheckDiff).toBe(0)
  })
})

describe('the balance check message', () => {
  it('says the sheet is balanced when assets equal liabilities plus equity', async () => {
    const w = open()
    await fill(w, { cash: 1000, funding: 600, equity: { paid_up_capital: 400 } })
    expect(w.vm.bsCheckDiff).toBe(0)
    expect(w.text()).toContain('Balance sheet is balanced')
  })

  it('names the size of the gap when it does not balance', async () => {
    const w = open()
    await fill(w, { cash: 1000, funding: 600, equity: { paid_up_capital: 300 } })
    expect(w.vm.bsCheckDiff).toBe(100)
    expect(w.text()).toContain('Out of balance by 100 EGP')
  })

  it('treats a gap smaller than one pound as balanced', async () => {
    const w = open()
    await fill(w, { cash: 1000.4, funding: 600, equity: { paid_up_capital: 400 } })
    expect(w.text()).toContain('Balance sheet is balanced')
  })

  it('does not call a sheet balanced when the credit-loss reserve is forgotten', async () => {
    const w = open()
    // assets 1000 - reserve 100 = 900 ; funded by 1000 -> gap of 100
    await fill(w, { performing: { amount: 1000, ecl_amount: 100 }, funding: 500, equity: { paid_up_capital: 500 } })
    expect(w.vm.bsCheckDiff).toBe(100)
    expect(w.text()).toContain('Out of balance by 100')
  })
})

describe('the income statement and cash flow lines', () => {
  const setLines = async (w, type, key, amounts) => {
    w.vm.lineItems[type][key] = amounts.map((amount, i) => ({ label: `line ${i}`, amount }))
    await nextTick()
  }

  it('a section total is the sum of its lines', async () => {
    const w = open()
    await setLines(w, 'income', 'revenue', [1000, '250', 50])
    expect(w.vm.getSectionTotal('income', 'revenue')).toBe(1300)
  })

  it('a computed line follows its formula: net profit = revenue - expenses - tax', async () => {
    const w = open()
    await setLines(w, 'income', 'revenue', [1000])
    await setLines(w, 'income', 'expenses', [400])
    await setLines(w, 'income', 'tax', [100])
    expect(w.vm.getSectionTotal('income', 'net_profit')).toBe(500)
  })

  it('a loss gives a negative net profit', async () => {
    const w = open()
    await setLines(w, 'income', 'revenue', [100])
    await setLines(w, 'income', 'expenses', [300])
    await setLines(w, 'income', 'tax', [0])
    expect(w.vm.getSectionTotal('income', 'net_profit')).toBe(-200)
  })

  it('the cash flow net line follows its own formula', async () => {
    const w = open()
    await setLines(w, 'cashflow', 'cf_in', [900])
    await setLines(w, 'cashflow', 'cf_out', [350])
    expect(w.vm.getSectionTotal('cashflow', 'cf_net')).toBe(550)
  })

  it('a line with no amount counts as zero', async () => {
    const w = open()
    await setLines(w, 'income', 'revenue', [500, '', null])
    expect(w.vm.getSectionTotal('income', 'revenue')).toBe(500)
  })

  it('the balance sheet totals are available to income formulas', async () => {
    const w = open()
    await fill(w, { cash: 800, funding: 300, equity: { paid_up_capital: 500 } })
    expect(w.vm.allTotals.total_assets).toBe(800)
    expect(w.vm.allTotals.total_liabilities_equity).toBe(800)
  })
})

describe('the tabs show what has been filled in', () => {
  it('marks only the tabs that have figures as completed', async () => {
    const w = open()
    expect(w.vm.completedTabs).toEqual([])
    w.vm.lineItems.income.revenue = [{ label: 'Interest', amount: 10 }]
    await fill(w, { cash: 5 })
    expect(w.vm.completedTabs).toEqual(['income', 'balance_sheet'])
  })
})

describe('the figures are written the way the user reads them', () => {
  it('uses thousands separators and no decimals', () => {
    expect(open().vm.fmt(1234567.8)).toBe('1,234,568')
  })

  it('prints a dash for a missing or non numeric figure', () => {
    const w = open()
    expect(w.vm.fmt(null)).toBe('—')
    expect(w.vm.fmt(undefined)).toBe('—')
    expect(w.vm.fmt('abc')).toBe('—')
  })
})
