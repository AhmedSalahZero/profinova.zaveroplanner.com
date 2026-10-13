<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\KpiDefinition;

/**
 * NBFS-Specific KPI Definition Seeder
 *
 * All auto_fs KPIs use fs_mapping keys verified directly from
 * FinancialStatementController::calculateAndSaveRatios() and balanceSections().
 *
 * Key groups:
 *   Financial — Income Statement totals + NBFS portfolio/ratio metrics
 *   Non-Financial — Operational metrics entered manually
 *
 * Removed from generic InvestaWatch seeder (not applicable to NBFS):
 *   DSO, DIO, DPO, Units Sold, Market Share %, Current Ratio (no current assets split),
 *   Quick Ratio, Operating Cash Flow, Free Cash Flow (not in FS module), NPS Score
 *
 * Run with:
 *   php artisan db:seed --class=KpiDefinitionSeeder
 *
 * Safe to run multiple times — uses firstOrCreate on (company_id=null, name).
 */
class KpiDefinitionSeeder extends Seeder
{
    public function run(): void
    {
        $kpis = [

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — Income Statement
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Revenue',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'sales_revenue',       // FS key: sales_revenue (Income Statement)
                'higher_is_better' => true,
                'sort_order'       => 1,
                'description'      => 'Total interest income, admin fees, and other revenue from NBFS operations.',
            ],
            [
                'name'             => 'Cost of Service',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'cogs',                // FS key: cogs (bank funding cost + ECL)
                'higher_is_better' => false,
                'sort_order'       => 2,
                'description'      => 'Bank funding cost plus ECL provisions.',
            ],
            [
                'name'             => 'Gross Profit',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'gross_profit',
                'higher_is_better' => true,
                'sort_order'       => 3,
                'description'      => 'Revenue minus funding cost and ECL.',
            ],
            [
                'name'             => 'Gross Margin %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'gross_margin_pct',    // Ratio key from calculateAndSaveRatios()
                'higher_is_better' => true,
                'sort_order'       => 4,
                'description'      => 'Gross Profit ÷ Revenue. NBFS benchmark: > 40%.',
            ],
            [
                'name'             => 'EBITDA',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'ebitda',
                'higher_is_better' => true,
                'sort_order'       => 5,
                'description'      => 'Earnings before interest, tax, depreciation and amortisation.',
            ],
            [
                'name'             => 'EBITDA Margin %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'ebitda_margin_pct',
                'higher_is_better' => true,
                'sort_order'       => 6,
                'description'      => 'EBITDA ÷ Revenue. NBFS benchmark: > 30%.',
            ],
            [
                'name'             => 'Net Profit',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'net_profit',
                'higher_is_better' => true,
                'sort_order'       => 7,
                'description'      => 'Bottom-line profit after tax.',
            ],
            [
                'name'             => 'Net Profit Margin %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'net_margin_pct',
                'higher_is_better' => true,
                'sort_order'       => 8,
                'description'      => 'Net Profit ÷ Revenue. NBFS benchmark: > 15%.',
            ],

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — Balance Sheet Stocks
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Total Assets',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'total_assets',
                'higher_is_better' => true,
                'sort_order'       => 9,
                'description'      => 'Total assets on the balance sheet.',
            ],
            [
                'name'             => 'Net Loan Portfolio',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'net_portfolio',        // FS key: net_portfolio (performing + NP - ECL)
                'higher_is_better' => true,
                'sort_order'       => 10,
                'description'      => 'Gross portfolio minus ECL reserve.',
            ],
            [
                'name'             => 'Cash & Banks',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'cash_banks',
                'higher_is_better' => true,
                'sort_order'       => 11,
                'description'      => 'Cash and bank balances.',
            ],
            [
                'name'             => 'Total Equity',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'total_equity',
                'higher_is_better' => true,
                'sort_order'       => 12,
                'description'      => 'Shareholders equity including retained earnings.',
            ],
            [
                'name'             => 'Funding Loans',
                'category'         => 'financial',
                'unit'             => 'currency',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'funding_loans',
                'higher_is_better' => false,
                'sort_order'       => 13,
                'description'      => 'Outstanding portfolio funding loan balance.',
            ],

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — NBFS Portfolio Quality Ratios
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Net Interest Margin (NIM) %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'nim',                  // Ratio key: nim
                'higher_is_better' => true,
                'sort_order'       => 14,
                'description'      => 'Gross Profit ÷ Total Portfolio. NBFS benchmark: > 4%.',
            ],
            [
                'name'             => 'Portfolio Yield %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'portfolio_yield',
                'higher_is_better' => true,
                'sort_order'       => 15,
                'description'      => 'Revenue ÷ Total Portfolio. Measures pricing effectiveness.',
            ],
            [
                'name'             => 'ECL Reserve Coverage %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'ecl_coverage',
                'higher_is_better' => true,
                'sort_order'       => 16,
                'description'      => 'ECL Reserve ÷ Total Portfolio. NBFS benchmark: 2–8% depending on product mix.',
            ],
            [
                'name'             => 'Funding Cost / Revenue %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'funding_cost_ratio',
                'higher_is_better' => false,
                'sort_order'       => 17,
                'description'      => 'Bank funding cost as % of revenue. Lower is better.',
            ],
            [
                'name'             => 'Funding Ratio %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'funding_ratio',
                'higher_is_better' => false,
                'sort_order'       => 18,
                'description'      => 'Funding Loans ÷ Portfolio. Shows leverage on portfolio.',
            ],

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — Profitability Ratios
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Return on Equity (ROE) %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'roe',
                'higher_is_better' => true,
                'sort_order'       => 19,
                'description'      => 'Net Profit ÷ Total Equity. NBFS benchmark: > 15%.',
            ],
            [
                'name'             => 'Return on Assets (ROA) %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'roa',
                'higher_is_better' => true,
                'sort_order'       => 20,
                'description'      => 'Net Profit ÷ Total Assets. NBFS benchmark: > 3%.',
            ],

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — Efficiency Ratios
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Cost-to-Income Ratio %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'cost_income_ratio',
                'higher_is_better' => false,
                'sort_order'       => 21,
                'description'      => '(OpEx + Depreciation) ÷ Revenue. NBFS benchmark: < 60%.',
            ],
            [
                'name'             => 'OpEx / Revenue %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'opex_ratio',
                'higher_is_better' => false,
                'sort_order'       => 22,
                'description'      => 'Operating expenses (excl. depreciation) as % of revenue.',
            ],
            [
                'name'             => 'Depreciation / Revenue %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'dep_revenue_ratio',
                'higher_is_better' => false,
                'sort_order'       => 23,
                'description'      => 'Depreciation charge as % of revenue.',
            ],

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — Leverage & Capital
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Debt-to-Equity',
                'category'         => 'financial',
                'unit'             => 'ratio',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'debt_to_equity',
                'higher_is_better' => false,
                'sort_order'       => 24,
                'description'      => 'Total Liabilities ÷ Equity. NBFS benchmark: < 4x.',
            ],
            [
                'name'             => 'Capital Adequacy (Equity/Portfolio) %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'capital_adequacy',
                'higher_is_better' => true,
                'sort_order'       => 25,
                'description'      => 'Equity ÷ Total Portfolio. FRA minimum typically 10%.',
            ],
            [
                'name'             => 'Equity Ratio %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'equity_ratio',
                'higher_is_better' => true,
                'sort_order'       => 26,
                'description'      => 'Equity ÷ Total Assets.',
            ],
            [
                'name'             => 'Interest Coverage Ratio',
                'category'         => 'financial',
                'unit'             => 'ratio',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'interest_coverage',
                'higher_is_better' => true,
                'sort_order'       => 27,
                'description'      => 'EBIT ÷ Finance Cost. Shows ability to service debt. Benchmark: > 2x.',
            ],
            [
                'name'             => 'Portfolio-to-Equity',
                'category'         => 'financial',
                'unit'             => 'ratio',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'portfolio_to_equity',
                'higher_is_better' => false,
                'sort_order'       => 28,
                'description'      => 'Total Portfolio ÷ Equity. Regulatory leverage measure.',
            ],

            // ══════════════════════════════════════════════════════════════
            // FINANCIAL — Liquidity
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Cash / ST Liabilities',
                'category'         => 'financial',
                'unit'             => 'ratio',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'cash_to_st_liab',
                'higher_is_better' => true,
                'sort_order'       => 29,
                'description'      => 'Cash & Banks ÷ Other Creditors (short-term liabilities).',
            ],
            [
                'name'             => 'Liquid Assets / Total Assets %',
                'category'         => 'financial',
                'unit'             => 'percentage',
                'source'           => 'auto_fs',
                'fs_mapping'       => 'liquid_assets_ratio',
                'higher_is_better' => true,
                'sort_order'       => 30,
                'description'      => 'Cash & Banks ÷ Total Assets.',
            ],

            // ══════════════════════════════════════════════════════════════
            // NON-FINANCIAL — Operational (all manual entry)
            // ══════════════════════════════════════════════════════════════

            [
                'name'             => 'Headcount',
                'category'         => 'non_financial',
                'unit'             => 'number',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 31,
                'description'      => 'Total number of employees.',
            ],
            [
                'name'             => 'Customer Count',
                'category'         => 'non_financial',
                'unit'             => 'number',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 32,
                'description'      => 'Total active customers / borrowers.',
            ],
            [
                'name'             => 'New Clients This Period',
                'category'         => 'non_financial',
                'unit'             => 'number',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 33,
                'description'      => 'New customer/borrower acquisitions in the period.',
            ],
            [
                'name'             => 'Active Branches',
                'category'         => 'non_financial',
                'unit'             => 'number',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 34,
                'description'      => 'Number of operating branches.',
            ],
            [
                'name'             => 'Loan Officers Count',
                'category'         => 'non_financial',
                'unit'             => 'number',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 35,
                'description'      => 'Number of active loan/credit officers.',
            ],
            [
                'name'             => 'Average Ticket Size',
                'category'         => 'non_financial',
                'unit'             => 'currency',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 36,
                'description'      => 'Average disbursement/deal size per transaction.',
            ],
            [
                'name'             => 'Collection Rate %',
                'category'         => 'non_financial',
                'unit'             => 'percentage',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 37,
                'description'      => 'Principal collected ÷ Principal due. Benchmark: > 95%.',
            ],
            [
                'name'             => 'NPL Count',
                'category'         => 'non_financial',
                'unit'             => 'number',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => false,
                'sort_order'       => 38,
                'description'      => 'Number of non-performing loans in the portfolio.',
            ],
            [
                'name'             => 'NPL Ratio %',
                'category'         => 'non_financial',
                'unit'             => 'percentage',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => false,
                'sort_order'       => 39,
                'description'      => 'Non-performing portfolio ÷ Total portfolio. Benchmark: < 5%.',
            ],
            [
                'name'             => 'Employee Turnover %',
                'category'         => 'non_financial',
                'unit'             => 'percentage',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => false,
                'sort_order'       => 40,
                'description'      => 'Staff exits ÷ average headcount. Lower is better.',
            ],
            [
                'name'             => 'Revenue per Employee',
                'category'         => 'non_financial',
                'unit'             => 'currency',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 41,
                'description'      => 'Total revenue ÷ headcount. Productivity indicator.',
            ],
            [
                'name'             => 'Disbursements This Period',
                'category'         => 'non_financial',
                'unit'             => 'currency',
                'source'           => 'manual',
                'fs_mapping'       => null,
                'higher_is_better' => true,
                'sort_order'       => 42,
                'description'      => 'Total new disbursements / deals executed in the period.',
            ],
        ];

        foreach ($kpis as $kpi) {
            KpiDefinition::firstOrCreate(
                [
                    'company_id' => null,   // Global — visible to all companies
                    'name'       => $kpi['name'],
                ],
                array_merge($kpi, [
                    'company_id'  => null,
                    'is_active'   => true,
                ])
            );
        }
    }
}