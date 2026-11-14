# FinVero NBFS - JavaScript tests

These tests open the real Vue screens in a pretend browser (no server needed)
and check the menu, the status dots, the Save & Next order and Arabic/English.

Run from the project folder:

    npm run test          run everything once
    npm run test:watch    keep running while you edit

How to read the result:
* green  = the rule works
* yellow ("skipped" + KNOWN ISSUE ...) = a problem we found and listed, not fixed yet.
  The same test turns green by itself the day the screen is fixed.
* red    = something that used to work is now broken.

Folders:
* helpers/    shared fakes (server, Inertia, mounting a screen)
* navigation/ study menu: tabs, links, highlight, status dots
* layout/     main menu: modules switched on/off per company
* studies/    Save & Next order across streams and wizard steps
* language/   Arabic / English
* analysis/   KPI Dashboard cards and the Financial Statement entry form (totals, balance check)
* pages/      EVERY page of the app opens in English and Arabic (pages are found automatically)
* helpers/pageProps.js   sample data for pages that need it - add one line here if a NEW page needs special data to open
* tools/      Discount Calculator, Product Mix, Credit Ratings, Loan Calculator: what each button and number does
* companies/  Company forms (module checkboxes, end date), Companies list and Company page
* users/      Users list, user form (quota, roles), create / edit
* auth/       Login, register, password and profile forms
* financial-studies/  Studies list, Setup form, General Assumptions, Valuation, Financial Results, Enter Actuals, Variance
* helpers/behaviour.js  shared tools: open a page by name, record every request, find buttons by their words
* analysis/ also holds: Sales / Revenues / Expenses / Profitability uploads, mapping, dashboards, reports, break-even
* statements/  Financial Statements pages, Compare, KPI dashboard
* guards/      RouteNames.test.js - every route name and every hand-typed address in a page must match a real route
* workspace/   Tasks, Projects (list + detail), Statistica (series list, series page, Compare, Multivariate forecast),
               Company Settings, Welcome

See TESTING.md in the project root for the full guide (what each folder covers, common mistakes the tests catch).
