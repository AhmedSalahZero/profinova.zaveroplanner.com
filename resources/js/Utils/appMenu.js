export function appMenuGroups(t) {
  return [
    {
      key: 'analysis',
      label: t('menu.analysis'),
      tone: '',
      items: [
        { label: t('menu.originationAnalysis'), route: 'company.sales.index', routeMatch: 'company.sales.*', featureKey: 'sales_analysis', icon: 'analysis' },
        { label: t('menu.revenuesAnalysis'), route: 'company.revenues.index', routeMatch: 'company.revenues.*', featureKey: 'revenues_analysis', icon: 'revenue' },
        { label: t('menu.expensesAnalysis'), route: 'company.expenses.index', routeMatch: 'company.expenses.*', featureKey: 'expenses_analysis', icon: 'wallet' },
        { label: t('menu.profitability'), route: 'company.profitability.index', routeMatch: 'company.profitability.*', featureKey: 'expenses_analysis', icon: 'trend' },
        { label: t('menu.financialStatements'), route: 'company.financial-statements.index', routeMatch: 'company.financial-statements.*', featureKey: 'financial_statements', icon: 'report' },
        { label: t('menu.kpis'), route: 'company.kpis.index', routeMatch: 'company.kpis.*', featureKey: 'financial_statements', icon: 'kpi' },
      ],
    },
    {
      key: 'planning',
      label: t('menu.planning'),
      tone: 'sn-g1',
      items: [
        { label: t('menu.financialStudies'), route: 'company.financial-studies.index', routeMatch: 'company.financial-studies.*', featureKey: 'financial_studies', icon: 'planning' },
        { label: t('menu.projectsTasks'), route: 'company.projects.index', routeMatch: 'company.projects.*', featureKey: 'projects_tasks', icon: 'project' },
        { label: t('menu.statistica'), route: 'company.statistica.index', routeMatch: 'company.statistica.*', featureKey: 'statistica', icon: 'chart' },
      ],
    },
    {
      key: 'tools',
      label: t('menu.tools'),
      tone: 'sn-g2',
      items: [
        { label: t('menu.loanCalculator'), route: 'loan-engine.index', routeMatch: 'loan-engine.*', featureKey: 'loan_calculator', icon: 'calculator', companyScoped: false },
        { label: t('menu.discountCalculator'), route: 'discount-calculator.index', routeMatch: 'discount-calculator.*', featureKey: 'discount_calculator', icon: 'calculator', companyScoped: false },
        { label: t('menu.productMix'), route: 'product-mix.index', routeMatch: 'product-mix.*', featureKey: 'product_mix', icon: 'mix', companyScoped: false },
        { label: t('menu.creditRating'), route: 'company.credit-rating.index', routeMatch: 'company.credit-rating.*', featureKey: 'credit_rating', icon: 'credit' },
        { label: t('menu.customerCredit'), route: 'company.customer-credit.index', routeMatch: 'company.customer-credit.*', featureKey: 'customer_credit', icon: 'customer' },
      ],
    },
  ]
}

export function visibleAppMenuGroups({ t, isSuperAdmin, enabledFeatures }) {
  const enabled = Array.isArray(enabledFeatures) ? enabledFeatures : null
  const canUse = (featureKey) =>
    isSuperAdmin || enabled === null || enabled.includes(featureKey)

  return appMenuGroups(t)
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => canUse(item.featureKey)),
    }))
    .filter((group) => group.items.length > 0)
}
