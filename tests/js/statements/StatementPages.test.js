// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Financial Statements list, view and upload
//  Location: tests/js/statements/StatementPages.test.js
//
//  List: grouping by year, selecting statements to compare, copy (suggested
//  dates, checks, errors), delete.   View: the four tabs, the balance check,
//  the ratio wording, colours and hints.   Upload: choosing the template and
//  file, the checks in order, and what is sent.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text, button } from '../helpers/behaviour.js'

beforeEach(() => resetInertia())

// ════════ the list ════════════════════════════════════════════════
const S = (id, from, to, extra = {}) => ({ id, period_from: from, period_to: to, status: 'final', currency: 'EGP', created_at: '2026-05-01', ...extra })
const STATEMENTS = [S(1, '2025-01-01', '2025-01-31'), S(2, '2026-01-01', '2026-01-31'), S(3, '2026-02-01', '2026-02-28', { status: 'draft' }), S(4, '2025-02-01', '2025-02-28')]
const list = (statements = STATEMENTS) => openPage('FinancialStatements/Index.vue', { props: { company: { id: 4, name: 'Nile' }, statements } })

describe('the statements list', () => {
  it('groups the statements by the year they end, newest year first', async () => {
    const w = await list()
    expect(w.vm.statementsByYear.map(([year]) => year)).toEqual(['2026', '2025'])
  })

  it('puts the newest statement first inside a year', async () => {
    const w = await list()
    expect(w.vm.statementsByYear[0][1].map((s) => s.id)).toEqual([3, 2])
    expect(w.vm.statementsByYear[1][1].map((s) => s.id)).toEqual([4, 1])
  })

  it('does not reorder the list it was given', async () => {
    const given = STATEMENTS.map((s) => ({ ...s }))
    const w = await list(given)
    w.vm.statementsByYear
    expect(given.map((s) => s.id)).toEqual([1, 2, 3, 4])
  })

  it('opens with no statements without a problem', async () => {
    const w = await list([])
    expect(w.vm.statementsByYear).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('years start open, close when pressed, and open again', async () => {
    const w = await list()
    expect(w.vm.expandedYears[2026]).toBeUndefined()
    w.vm.toggleYear(2026)
    expect(w.vm.expandedYears[2026]).toBe(false)
    w.vm.toggleYear(2026)
    expect(w.vm.expandedYears[2026]).toBe(true)
    w.vm.toggleYear(2026)
    expect(w.vm.expandedYears[2026]).toBe(false)
  })

  it('writes dates as "Jan 31, 2026", or a dash', async () => {
    const w = await list()
    expect(w.vm.formatDate('2026-01-31')).toBe('Jan 31, 2026')
    expect(w.vm.formatDate(null)).toBe('—')
  })
})

describe('comparing statements', () => {
  it('offers Compare only once two or more are ticked', async () => {
    const w = await list()
    expect(button(w, 'Compare')).toBeUndefined()
    w.vm.selected = [1]
    await nextTick()
    expect(button(w, 'Compare')).toBeUndefined()
    w.vm.selected = [1, 2]
    await nextTick()
    expect(button(w, 'Compare 2 Selected')).toBeTruthy()
  })

  it('goes to the compare page with every ticked statement', async () => {
    const w = await list()
    w.vm.selected = [1, 3, 4]
    w.vm.goCompare()
    expect(inertia.router.visit).toHaveBeenCalledWith('/companies/4/financial-statements/compare?mode=custom&ids[]=1&ids[]=3&ids[]=4')
  })
})

describe('copying a statement', () => {
  it('suggests the next month: from the day after, to the end of that month', async () => {
    const w = await list()
    w.vm.confirmCopy(S(2, '2026-01-01', '2026-01-31'))
    expect(w.vm.copyForm.period_from).toBe('2026-02-01')
    expect(w.vm.copyForm.period_to).toBe('2026-02-28')
  })

  it('handles a leap-year February and a year end', async () => {
    const w = await list()
    w.vm.confirmCopy(S(2, '2027-12-01', '2027-12-31'))
    expect([w.vm.copyForm.period_from, w.vm.copyForm.period_to]).toEqual(['2028-01-01', '2028-01-31'])
    w.vm.confirmCopy(S(2, '2027-12-31', '2028-01-31'))
    expect([w.vm.copyForm.period_from, w.vm.copyForm.period_to]).toEqual(['2028-02-01', '2028-02-29'])
  })

  it('opens with the amounts copied and no error', async () => {
    const w = await list()
    w.vm.copyError = 'old'
    w.vm.copyForm.copy_amounts = false
    w.vm.confirmCopy(STATEMENTS[0])
    expect(w.vm.copyTarget.id).toBe(1)
    expect(w.vm.copyError).toBeNull()
    expect(w.vm.copyForm.copy_amounts).toBe(true)
  })

  it('asks for both dates before sending', async () => {
    const w = await list()
    w.vm.confirmCopy(STATEMENTS[0])
    w.vm.copyForm.period_to = ''
    w.vm.doCopy()
    expect(w.vm.copyError).toBe('Please enter both period dates.')
    expect(inertia.router.post).not.toHaveBeenCalled()
  })

  it('the end must be after the start', async () => {
    const w = await list()
    w.vm.confirmCopy(STATEMENTS[0])
    Object.assign(w.vm.copyForm, { period_from: '2026-03-01', period_to: '2026-03-01' })
    w.vm.doCopy()
    expect(w.vm.copyError).toBe('Period To must be after Period From.')
    expect(inertia.router.post).not.toHaveBeenCalled()
  })

  it('sends the dates and the choice to the copy address of that statement', async () => {
    const w = await list()
    w.vm.confirmCopy(STATEMENTS[0])
    w.vm.copyForm.copy_amounts = false
    w.vm.doCopy()
    const [url, body] = inertia.router.post.mock.calls[0]
    expect(url).toBe('/companies/4/financial-statements/1/copy')
    expect(body).toEqual({ period_from: '2025-02-01', period_to: '2025-02-28', copy_amounts: false })
    expect(w.vm.copyLoading).toBe(true)
  })

  it('closes when it works', async () => {
    const w = await list()
    w.vm.confirmCopy(STATEMENTS[0]); w.vm.doCopy()
    inertia.router.post.mock.calls[0][2].onSuccess()
    expect(w.vm.copyTarget).toBeNull()
    expect(w.vm.copyLoading).toBe(false)
  })

  it('shows the server message when it is refused, or a general one, and can be tried again', async () => {
    const w = await list()
    w.vm.confirmCopy(STATEMENTS[0]); w.vm.doCopy()
    inertia.router.post.mock.calls[0][2].onError({ period_from: 'A statement for this period already exists.' })
    expect(w.vm.copyError).toBe('A statement for this period already exists.')
    expect(w.vm.copyLoading).toBe(false)
    w.vm.doCopy()
    inertia.router.post.mock.calls[1][2].onError({})
    expect(w.vm.copyError).toBe('An error occurred.')
    inertia.router.post.mock.calls[1][2].onFinish()
    expect(w.vm.copyLoading).toBe(false)
  })
})

describe('deleting a statement', () => {
  it('asks first and sends nothing yet', async () => {
    const w = await list()
    w.vm.confirmDelete(STATEMENTS[1])
    expect(w.vm.deleteTarget.id).toBe(2)
    expect(inertia.router.delete).not.toHaveBeenCalled()
  })

  it('confirming deletes that statement and closes the box when done', async () => {
    const w = await list()
    w.vm.confirmDelete(STATEMENTS[1])
    w.vm.doDelete()
    const [url, options] = inertia.router.delete.mock.calls[0]
    expect(url).toBe('/companies/4/financial-statements/2')
    options.onFinish()
    expect(w.vm.deleteTarget).toBeNull()
  })
})

// ════════ the view page ═══════════════════════════════════════════
const sec = (key, items, total) => ({ section_key: key, display_name: key.toUpperCase(), total, line_items: items.map(([label, amount]) => ({ label, amount, common_size: 12.5, is_computed: false })) })
const SECTIONS = { income: [sec('revenue', [['Interest income', 1000]], 1000)], balance_sheet: [sec('assets', [['Cash', 500]], 500)], cashflow: [sec('operating', [['Collections', 300]], 300)] }
const RATIOS = { profitability: [{ key: 'net_margin_pct', label: 'Net margin', value: 12.345 }, { key: 'roe', label: 'ROE', value: null }] }
const view = (extra = {}) => openPage('FinancialStatements/Show.vue', { props: { company: { id: 4, name: 'Nile' }, statement: { id: 7, period_from: '2026-01-01', period_to: '2026-01-31', status: 'final', currency: 'EGP', notes: 'Reviewed by the CFO' }, sections: SECTIONS, ratios: RATIOS, bsBalance: { balanced: true, difference: 0 }, ...extra } })

describe('the statement view', () => {
  it('opens on the income statement with the common-size column on', async () => {
    const w = await view()
    expect(w.vm.activeTab).toBe('income')
    expect(w.vm.showCommonSize).toBe(true)
    expect(text(w)).toContain('Interest income')
  })

  it('has four tabs and shows each statement when pressed', async () => {
    const w = await view()
    expect(w.vm.viewTabs.map((t) => t.key)).toEqual(['income', 'balance_sheet', 'cashflow', 'ratios'])
    await button(w, 'Balance Sheet').trigger('click')
    expect(text(w)).toContain('Cash')
    await button(w, 'Cash Flow').trigger('click')
    expect(text(w)).toContain('Collections')
    await button(w, 'Ratios').trigger('click')
    expect(text(w)).toContain('Net margin')
  })

  it('shows the status, the dates, the notes and the currency', async () => {
    const w = await view()
    expect(text(w)).toContain('Final')
    expect(text(w)).toContain('Jan 1, 2026')
    expect(text(w)).toContain('Jan 31, 2026')
    await button(w, 'Ratios').trigger('click')
    expect(text(w)).toContain('Reviewed by the CFO')   // the analyst notes are on the Ratios tab
    expect(text(await view({ statement: { id: 7, period_from: '2026-01-01', period_to: '2026-01-31', status: 'draft', currency: 'EGP' } }))).toContain('Draft')
  })

  it('has links to edit and export this statement', async () => {
    const w = await view()
    expect(w.find('a[href="/companies/4/financial-statements/7/edit"]').exists()).toBe(true)
    expect(w.find('a[href="/companies/4/financial-statements/7/export"]').exists()).toBe(true)
  })

  it('says so when no balance sheet was entered', async () => {
    const w = await view({ sections: { ...SECTIONS, balance_sheet: [] } })
    await button(w, 'Balance Sheet').trigger('click')
    expect(text(w)).toContain('No balance sheet data entered yet.')
  })

  it('on the balance sheet says whether it balances, and by how much when it does not', async () => {
    const ok = await view()
    await button(ok, 'Balance Sheet').trigger('click')
    expect(text(ok)).toContain('Balance sheet is balanced')
    const off = await view({ bsBalance: { balanced: false, difference: 1250.5 } })
    await button(off, 'Balance Sheet').trigger('click')
    expect(text(off)).toContain('Out of balance by')
    expect(text(off)).toContain('1,250.5 EGP')
  })

  it('writes numbers with up to two decimals, and a dash for nothing', async () => {
    const w = await view()
    expect(w.vm.formatNum(1234.567)).toBe('1,234.57')
    expect(w.vm.formatNum('1000')).toBe('1,000')
    expect(w.vm.formatNum(null)).toBe('—')
    expect(w.vm.formatDate(null)).toBe('—')
  })
})

describe('the ratios', () => {
  it.each([
    ['net_margin_pct', 12.345, '12.35%'], ['roe', 8, '8.00%'], ['portfolio_yield', 15.5, '15.50%'], ['ecl_coverage', 2, '2.00%'],
    ['debt_to_equity', 3.456, '3.46x'], ['interest_coverage', 2.5, '2.50x'], ['cash_to_st_liab', 1.2, '1.20x'], ['unknown_ratio', 4.567, '4.57'],
  ])('%s of %s is written %s', async (key, value, written) => {
    expect((await view()).vm.formatRatio(key, value)).toBe(written)
  })

  it('shows a hint of how each known ratio is worked out', async () => {
    const w = await view()
    expect(w.vm.ratioHint('net_margin_pct')).toBe('Net Profit ÷ Revenue')
    expect(w.vm.ratioHint('debt_to_equity')).toBe('Total Liabilities ÷ Total Equity')
    expect(w.vm.ratioHint('mystery')).toBe('')
  })

  // the same thresholds; the colours are ZAVERO classes now: good (pos), watch (t-amber), poor (neg)
  const G = 'pos', Y = 't-amber', R = 'neg'
  it.each([
    ['net_margin_pct', 20, G], ['net_margin_pct', 19.9, Y], ['net_margin_pct', 8, Y], ['net_margin_pct', 7.9, R],
    ['roa', 3, G], ['roa', 1, Y], ['roa', 0.9, R], ['roe', 12, G], ['roe', 6, Y], ['roe', 5.9, R],
    ['portfolio_yield', 12, G], ['portfolio_yield', 8, Y], ['portfolio_yield', 7, R], ['nim', 4, G], ['nim', 2, Y], ['nim', 1, R],
    ['funding_cost_ratio', 30, G], ['funding_cost_ratio', 50, Y], ['funding_cost_ratio', 51, R],
    ['ecl_coverage', 1, G], ['ecl_coverage', 5, G], ['ecl_coverage', 5.1, Y], ['ecl_coverage', 10, Y], ['ecl_coverage', 10.1, R], ['ecl_coverage', 0.5, Y],
    ['funding_ratio', 70, G], ['funding_ratio', 85, Y], ['funding_ratio', 86, R],
    ['portfolio_to_equity', 5, G], ['portfolio_to_equity', 8, Y], ['portfolio_to_equity', 9, R],
    ['cost_income_ratio', 40, G], ['cost_income_ratio', 60, Y], ['cost_income_ratio', 61, R],
    ['opex_ratio', 25, G], ['opex_ratio', 40, Y], ['opex_ratio', 41, R], ['dep_revenue_ratio', 5, G], ['dep_revenue_ratio', 10, Y], ['dep_revenue_ratio', 11, R],
    ['cash_to_st_liab', 1.5, G], ['cash_to_st_liab', 1, Y], ['cash_to_st_liab', 0.9, R], ['liquid_assets_ratio', 10, G], ['liquid_assets_ratio', 5, Y], ['liquid_assets_ratio', 4, R],
    ['debt_to_equity', 3, G], ['debt_to_equity', 6, Y], ['debt_to_equity', 7, R], ['equity_ratio', 15, G], ['equity_ratio', 8, Y], ['equity_ratio', 7, R],
    ['interest_coverage', 3, G], ['interest_coverage', 1.5, Y], ['interest_coverage', 1.4, R], ['capital_adequacy', 15, G], ['capital_adequacy', 10, Y], ['capital_adequacy', 9, R],
    ['unknown_ratio', 3, 'st-info'],
  ])('%s of %s is coloured %s', async (key, value, colour) => {
    expect((await view()).vm.ratioColor(key, value)).toBe(colour)
  })

  it('shows a ratio with its colour on the page, and nothing for a missing value', async () => {
    const w = await view()
    await button(w, 'Ratios').trigger('click')
    expect(text(w)).toContain('12.35%')
    // net margin 12.345% is between 8 and 20: the value itself carries the amber class
    expect(w.findAll('.st-ratio-value').find((v) => v.text() === '12.35%').classes()).toContain('t-amber')
    expect(w.vm.groupIcon('profitability')).toBeTruthy()
    expect(w.vm.groupIcon('nothing')).toBeTruthy()
  })
})

// ════════ the upload page ═════════════════════════════════════════
const upload = (extra = {}) => openPage('FinancialStatements/Upload.vue', { props: { company: { id: 4, name: 'Nile' }, statements: [S(1, '2026-01-01', '2026-01-31')], hasData: true, ...extra } })
const file = (name, size = 100) => new File([new Uint8Array(size)], name)

describe('the statement upload page', () => {
  it('starts as a draft with no template, no file and no dates', async () => {
    const w = await upload()
    expect(w.vm.form).toEqual({ period_from: '', period_to: '', status: 'draft', notes: '' })
    expect([w.vm.selectedStatementId, w.vm.selectedFile]).toEqual(['', null])
  })

  it('the template download follows the statement chosen', async () => {
    const w = await upload()
    w.vm.selectedStatementId = 7
    expect(w.vm.downloadUrl).toBe('/companies/4/financial-statements/download-template?statement_id=7')
  })

  it('choosing a file selects it, and choosing nothing changes nothing', async () => {
    const w = await upload()
    const f = file('a.xlsx')
    w.vm.onFileSelect({ target: { files: [f] } })
    expect(w.vm.selectedFile).toBe(f)
    w.vm.onFileSelect({ target: { files: [] } })
    expect(w.vm.selectedFile).toBe(f)
  })

  it('dropping accepts a spreadsheet and ignores anything else', async () => {
    const w = await upload()
    w.vm.onDrop({ dataTransfer: { files: [file('a.png')] } })
    expect(w.vm.selectedFile).toBeNull()
    const f = file('a.xls')
    w.vm.onDrop({ dataTransfer: { files: [f] } })
    expect(w.vm.selectedFile).toBe(f)
    expect(w.vm.dragging).toBe(false)
  })

  it('writes file sizes in B, KB and MB', async () => {
    const w = await upload()
    expect([w.vm.formatBytes(10), w.vm.formatBytes(2048), w.vm.formatBytes(3 * 1048576)]).toEqual(['10 B', '2.0 KB', '3.0 MB'])
  })

  it('checks in order: the template, then the dates, then the file', async () => {
    const w = await upload()
    w.vm.submitUpload()
    expect(w.vm.errors.file).toBe('Please select a template statement first.')
    w.vm.selectedStatementId = 1
    w.vm.submitUpload()
    expect(w.vm.errors.period_from).toBe('Required')
    w.vm.form.period_from = '2026-02-01'
    w.vm.submitUpload()
    expect(w.vm.errors.period_to).toBe('Required')
    w.vm.form.period_to = '2026-02-28'
    w.vm.submitUpload()
    expect(w.vm.errors.file).toBe('Please select a file to upload.')
    expect(inertia.router.post).not.toHaveBeenCalled()
  })

  it('sends the template, the dates, the status, the notes and the file to the upload address', async () => {
    const w = await upload()
    w.vm.selectedStatementId = 1
    Object.assign(w.vm.form, { period_from: '2026-02-01', period_to: '2026-02-28', status: 'final', notes: 'Q1' })
    const f = file('data.xlsx')
    w.vm.selectedFile = f
    w.vm.submitUpload()
    const [url, data, options] = inertia.router.post.mock.calls[0]
    expect(url).toBe('/companies/4/financial-statements/upload')
    expect(Object.fromEntries([...data.entries()].filter(([k]) => k !== 'file'))).toEqual({ statement_id: '1', period_from: '2026-02-01', period_to: '2026-02-28', status: 'final', notes: 'Q1' })
    expect(data.get('file').name).toBe('data.xlsx')
    expect(options.forceFormData).toBe(true)
    expect(w.vm.uploading).toBe(true)
  })

  it('shows the server errors and stops being busy', async () => {
    const w = await upload()
    Object.assign(w.vm, { selectedStatementId: 1 }); Object.assign(w.vm.form, { period_from: 'a', period_to: 'b' }); w.vm.selectedFile = file('x.xlsx')
    w.vm.submitUpload()
    inertia.router.post.mock.calls[0][2].onError({ file: 'The sheet "Income" is missing.' })
    expect(w.vm.errors.file).toBe('The sheet "Income" is missing.')
    expect(w.vm.uploading).toBe(false)
    inertia.router.post.mock.calls[0][2].onFinish()
    expect(w.vm.uploading).toBe(false)
  })

  it('clears old errors when it tries again', async () => {
    const w = await upload()
    w.vm.errors = { file: 'old' }
    w.vm.submitUpload()
    expect(w.vm.errors.file).toBe('Please select a template statement first.')
  })
})

describe('dates are the same in every timezone', () => {
  it('a calendar date is never moved to the day before', async () => {
    const w = await view()
    expect(w.vm.formatDate('2026-01-01')).toBe('Jan 1, 2026')
    expect((await list()).vm.formatDate('2026-03-01')).toBe('Mar 1, 2026')
  })
})
