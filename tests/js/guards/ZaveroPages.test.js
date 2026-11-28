// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: every page is on the ZAVERO shell
//  Location: tests/js/guards/ZaveroPages.test.js
//
//  No page uses the old AuthenticatedLayout or the old StudyNav any more, and
//  no page is still marked <ZaveroLayout legacy>: every page inside the app is
//  fully ported. A ported page, a sign-in screen, the parts pages are built
//  from and the guest layout carry no old colours at all, and every spacing
//  helper a page uses exists.
// ════════════════════════════════════════════════════════════════════
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const ROOT = process.cwd()

function vueFiles(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name)
    if (entry.isDirectory()) return vueFiles(full)
    return entry.name.endsWith('.vue') ? [full] : []
  })
}

const read = (file) => fs.readFileSync(file, 'utf8').replace(/<!--[\s\S]*?-->/g, '')
const rel = (file) => path.relative(ROOT, file)
const templateOf = (src) => {
  const start = src.indexOf('<template>')
  return start < 0 ? '' : src.slice(start, src.lastIndexOf('</template>'))
}

const pages = vueFiles(path.join(ROOT, 'resources/js/Pages')).map((file) => {
  const src = read(file)
  const shell = src.match(/<ZaveroLayout\b([^>]*)>/)
  return { file: rel(file), src, onShell: !!shell, legacy: !!shell && /(^|\s)legacy(\s|=|$)/.test(shell[1]) }
})
const ported = pages.filter((p) => p.onShell && !p.legacy)
const legacy = pages.filter((p) => p.legacy)
// the sign-in screens are not on the shell: they sit on the guest layout, which is ported the same way
const GUEST_LAYOUT = path.join(ROOT, 'resources/js/Layouts/GuestLayout.vue')
const guest = pages.filter((p) => /<GuestLayout\b/.test(p.src))
// the parts pages are built from (a form, a write-up box, the profile forms) are on neither layout
const parts = pages.filter((p) => !p.onShell && !guest.includes(p))

// Tailwind colour utilities, with the state prefixes the old pages use (hover:, focus: …)
const COLOUR_CLASS =
  /(?<![\w:/-])((?:hover|focus|group-hover|placeholder|disabled|active):)?(text|bg|border|divide|ring|from|to|via|placeholder|accent|fill|stroke)(?:-[trblxy])?-(white|black|(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-(?:50|[1-9]00|950))(?:\/(\d+))?(?![\w-])/g
const HEX = /#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/g

describe('every page is on the ZAVERO shell', () => {
  it('no page uses the old AuthenticatedLayout', () => {
    const old = pages.filter((p) => /from\s+['"]@\/Layouts\/AuthenticatedLayout\.vue['"]/.test(p.src)).map((p) => p.file)
    expect(old).toEqual([])
  })

  it('no page uses the old study menu', () => {
    expect(pages.filter((p) => /<StudyNav\b/.test(p.src)).map((p) => p.file)).toEqual([])
  })

  // 72 pages are on the shell (two dead pages were deleted), and every one of them is fully ported
  it('finds the pages, and none of them is still marked legacy', () => {
    expect(legacy.length + ported.length).toBeGreaterThanOrEqual(72)
    expect(legacy.map((p) => p.file)).toEqual([])
  })

  // the progress of the full ports: a page joins this list when it drops "legacy"
  it('the pages already ported are not marked legacy', () => {
    const names = ported.map((p) => path.basename(p.file))
    expect(names).toEqual(expect.arrayContaining([
      'IjaraProjection.vue', 'LeasingProjection.vue', 'MicrofinanceProjection.vue',
      'PortfolioMortgageProjection.vue', 'ConsumerFinanceProjection.vue',
      'DirectFactoringProjection.vue', 'ReverseFactoringProjection.vue',
      'MicrofinanceBranchStatus.vue', 'MicrofinanceFunding.vue', 'MicrofinanceNewBranches.vue',
      'SecuritizationProjection.vue', 'SukukProjection.vue',
      'GeneralAssumptions.vue', 'ManpowerProjection.vue', 'ExpensesProjection.vue',
      'FixedAssetsGeneral.vue', 'FixedAssetsPerEmployee.vue', 'FixedAssetsNewBranches.vue',
      'OpeningBalanceStep.vue', 'FinancialResults.vue', 'EnterActuals.vue', 'VariancePage.vue', 'StudyReport.vue', 'Valuation.vue',
    ]))
    // pages whose file name other folders share are named by their path
    expect(ported.map((p) => p.file)).toEqual(expect.arrayContaining([
      'resources/js/Pages/FinancialStudies/Index.vue', 'resources/js/Pages/FinancialStudies/Create.vue',
      'resources/js/Pages/Sales/Upload.vue', 'resources/js/Pages/Revenues/Upload.vue', 'resources/js/Pages/ExpenseAnalysis/Upload.vue',
      'resources/js/Pages/FinancialStatements/Upload.vue', 'resources/js/Pages/Sales/FieldMapping.vue',
      'resources/js/Pages/Revenues/FieldMapping.vue', 'resources/js/Pages/Profitability/Mapping.vue',
      'resources/js/Pages/Revenues/Reports.vue', 'resources/js/Pages/Sales/Reports.vue', 'resources/js/Pages/ExpenseAnalysis/Reports.vue',
      'resources/js/Pages/Revenues/Dashboard.vue', 'resources/js/Pages/Sales/Dashboard.vue',
      'resources/js/Pages/ExpenseAnalysis/Dashboard.vue', 'resources/js/Pages/Profitability/Dashboard.vue',
      'resources/js/Pages/FinancialStatements/Index.vue', 'resources/js/Pages/FinancialStatements/Show.vue',
      'resources/js/Pages/FinancialStatements/Compare.vue', 'resources/js/Pages/FinancialStatements/Create.vue',
      'resources/js/Pages/Kpi/Dashboard.vue', 'resources/js/Pages/Kpi/Entry.vue', 'resources/js/Pages/Kpi/Library.vue',
      'resources/js/Pages/ExpenseAnalysis/Breakeven.vue', 'resources/js/Pages/LoanEngine/Index.vue',
      'resources/js/Pages/Tools/CreditRating.vue',
      'resources/js/Pages/Tools/CustomerCreditRating.vue', 'resources/js/Pages/Tools/DiscountCalculator.vue',
      'resources/js/Pages/Tools/ProductMix.vue',
      'resources/js/Pages/Statistica/Index.vue', 'resources/js/Pages/Statistica/Show.vue', 'resources/js/Pages/Statistica/Compare.vue',
      'resources/js/Pages/Statistica/MultivariateForcast.vue', 'resources/js/Pages/CashForecast/Index.vue', 'resources/js/Pages/Documents/DataRoom.vue',
      'resources/js/Pages/Dashboard/Index.vue', 'resources/js/Pages/Companies/Index.vue', 'resources/js/Pages/Companies/Show.vue',
      'resources/js/Pages/Companies/Create.vue', 'resources/js/Pages/Companies/Edit.vue',
      'resources/js/Pages/Users/Index.vue', 'resources/js/Pages/Users/Create.vue', 'resources/js/Pages/Users/Edit.vue',
      'resources/js/Pages/CompanySettings/Index.vue', 'resources/js/Pages/Projects/Index.vue', 'resources/js/Pages/Projects/Show.vue',
      'resources/js/Pages/Tasks/Index.vue', 'resources/js/Pages/Profile/Edit.vue',
    ]))
  })
})

describe('a fully ported page carries no old colours', () => {
  it('checks the sign-in screens and their layout too', () => {
    expect(guest.map((p) => path.basename(p.file)).sort()).toEqual([
      'ConfirmPassword.vue', 'ForgotPassword.vue', 'Login.vue', 'Register.vue', 'ResetPassword.vue', 'VerifyEmail.vue',
    ])
  })

  it('checks the parts that pages are built from too', () => {
    expect(parts.map((p) => p.file).sort()).toEqual([
      'resources/js/Pages/Companies/CompanyForm.vue', 'resources/js/Pages/FinancialStudies/StudyWriteup.vue',
      'resources/js/Pages/Profile/Partials/DeleteUserForm.vue', 'resources/js/Pages/Profile/Partials/UpdatePasswordForm.vue',
      'resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.vue', 'resources/js/Pages/Users/UserForm.vue',
    ])
  })

  const checked = [...ported, ...guest, ...parts, { file: rel(GUEST_LAYOUT), src: read(GUEST_LAYOUT) }]
  it.each(checked.map((p) => [p.file, p]))('%s', (_file, page) => {
    const template = templateOf(page.src)
    expect(template.match(COLOUR_CLASS) ?? []).toEqual([])
    expect(template.match(HEX) ?? []).toEqual([])
    expect(template).not.toMatch(/class="[^"]*(?<![\w-])in(?![\w-])/)
    // nor in its script or its own styles: colours come from the tokens
    expect(page.src.match(HEX) ?? []).toEqual([])
    expect(page.src.match(/rgba?\(/g) ?? []).toEqual([])
  })
})

// a spacing helper no stylesheet defines does nothing: .gap3 left its rows at the 10px of .row
describe('every spacing helper a page uses exists', () => {
  const UTILITIES = fs.readFileSync(path.join(ROOT, 'resources/css/zavero/utilities.css'), 'utf8')
  const HELPER = /^(?:gap|mt|mb|ms|me|ml|mr)\d$/
  const used = [...new Set(vueFiles(path.join(ROOT, 'resources/js')).flatMap((file) =>
    [...templateOf(read(file)).matchAll(/\bclass="([^"]*)"/g)].flatMap((m) => m[1].split(/\s+/)).filter((c) => HELPER.test(c))))].sort()

  it('finds the helpers the pages use', () => {
    expect(used).toEqual(expect.arrayContaining(['gap1', 'gap2', 'mb0', 'mt3']))
  })

  it.each(used)('.%s is defined', (helper) => {
    expect(UTILITIES).toMatch(new RegExp(`\\.${helper}\\{`))
  })
})
