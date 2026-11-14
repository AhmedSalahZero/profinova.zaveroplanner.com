# FinVero NBFS - How the tests work

Last updated: 14 Nov 2026. State at that date: PHP 2,157 tests passed, JavaScript 1,970 tests passed.

## Run everything (Windows, from D:\My Projects\finvero-nbfs)

    php artisan test          the PHP tests (calculations, pages, permissions)
    npm run test              the JavaScript tests (every page, buttons, calculations on screen)

Run one file only:

    php artisan test tests/Unit/Guards/CodeGuardsTest.php
    npx vitest run tests/js/workspace/TasksPage.test.js

Run tests whose name contains a word:

    php artisan test --filter=Securitization
    npx vitest run -t "Save & Next"

Keep `npm run dev` running only when you use the website. Tests do not need it.

## How to read the result
* green tick  = the rule works
* yellow / "incomplete" / "skipped" / "KNOWN ISSUE" = a problem we found and listed, not fixed yet.
  The same test turns green by itself the day the problem is fixed.
* red FAILED  = something that worked before is now broken, OR a real FinVero bug was found.
  Copy the whole red block and send it to Claude.

Tests use their own database (`finvero_nbfs_test`). Your real data in `finvero_nbfs` is never touched.

Harmless noise you may see (not failures):
* "Imagick was compiled against ImageMagick version ..." - a mismatch inside Herd/PHP, not the app.
* "[Vue warn]: Plugin has already been applied to target app" - how the test setup mounts pages.
* "--localstorage-file was provided without a valid path" - a Node message.

## Where things are

PHP (php artisan test)
* tests/Unit/LoanEngine            LoanEngine rules (interest, grace, corridor, intervals)
* tests/Unit/Guards                files-only checks that stop old mistakes returning
* tests/Feature/Studies            each study page: save, calculate, stale status, reports,
                                   and the study "Sales" address (SalesStepRedirectTest)
* tests/Feature/FinancialResults   income statement, balance sheet, cash flow, tax, ECL, profit distribution
* tests/Feature/Securitization     sale of a cohort to an SPV
* tests/Feature/Analysis           sales, revenues, expenses, profitability, financial statements, KPIs
* tests/Feature/Tools              calculators and credit rating
* tests/Feature/Access, Auth, Companies   roles, sign-in, company modules (feature gating)
* tests/Feature/RoutesAndWiringTest.php   every route points to a real method; removed pages have no routes
* tests/Concerns                   shared helpers that build test companies and studies

JavaScript (npm run test) - these open the real Vue pages in a pretend browser, no server needed
* tests/js/pages            EVERY page of the app opens in English and Arabic (pages are found automatically)
* tests/js/guards           RouteNames.test.js: every route('name') and every hand-typed address in a page
                            matches a real route, with the right parameter spelling
* tests/js/navigation, layout, studies, language   study menu and status dots, main menu, Save & Next order, Arabic/English
* tests/js/tools            Discount Calculator, Product Mix, Credit Ratings, Loan Calculator
* tests/js/companies, users, auth    forms, lists, quota and roles, login / register / profile
* tests/js/financial-studies   studies list, Setup, General Assumptions, Valuation, Financial Results,
                            Enter Actuals, Variance, Study Report, write-up boxes
* tests/js/analysis         Sales, Revenues, Expenses, Profitability: upload, mapping, dashboards, reports, break-even
* tests/js/statements       Financial Statements, Compare, KPI dashboard
* tests/js/workspace        Tasks, Projects (list and detail), Statistica (4 pages), Company Settings, Welcome
* tests/js/helpers          shared fakes. behaviour.js opens a page by name, records every request,
                            finds buttons by their words. pageProps.js holds sample data for pages that need it.

## What the JavaScript tests check on a page
For each page they press the buttons and read the numbers, not just "does it open":
* the right request goes to the right address (and nothing is sent when a required box is empty)
* a request the server REFUSES does not look like a success (no "saved" message, window stays open)
* totals, ratios, filters, searches, date arithmetic and chart positions come out right
* the page does not crash on empty data, one data point, zeros or missing fields

## Mistakes the tests keep catching (check these first when you build a page)
1. `fetch` does not fail on a 403/422/500 answer. Always check `res.ok` before showing success.
2. Dates: `new Date('2026-03-01')` and `toISOString()` work in UTC and shift the day for users in
   Cairo or New York. Show dates with `timeZone: 'UTC'`; take "today" from local date parts;
   add days or months with the `setUTC...` functions, or with calendar days (not 24-hour blocks).
3. A plain `ref` inside `v-for` becomes a list, not one element.
4. A JavaScript object sorts whole-number keys first: do not rely on key order for ordered data.
5. Column names: use the real ones (for example `currency`, `category_name`, `item_name`), not guessed ones.
6. Route names: `company.*` prefix, parameter spelling as in routes/web.php. Never a hand-typed address
   that has no route (the RouteNames guard fails and names it).
7. Charts: line, forecast, band and tooltip must use ONE shared scale.

## Removed from the app (Nov 2026) - do not look for them
Data Room, Cash Forecast, the old COGS step page, the old single Sales Projection page and
resources/js/ziggy.js. The study address `/financial-studies/{study}/sales` stays and sends the user to the
first sales page of the study (this is what the study card "Continue" button uses).
The old database migrations were left in place on purpose.

## Adding a test
Describe the business rule in plain words to Claude. Claude writes the test, places it in the right
folder and sends a zip. A good test names the rule, e.g. "collection fee starts the month after the sale".

## After any change to FinVero
Run `php artisan test` and `npm run test`. If both are green, the change did not break anything covered above.

## If a new page makes tests/js/pages fail
The "every page opens" test finds new pages by itself. If a brand new page needs special data to open,
the failure names the page and the missing field. Send it to Claude, or add one line for that page in
tests/js/helpers/pageProps.js. A crash that is NOT about missing sample data is a real bug in the page.
(The Login page needs the file public\images\finvero-logo12.png, which exists on your computer.)

## If a date test fails only on your computer or only on another one
Date tests depend on the computer's time zone. Run the test again and send the red block with your
time zone (Cairo is the normal case). It usually means a date is shown a day early or late.

## Security tests (Nov 2026)
Run only these with `php artisan test --group=security` (and `npm run test -- security` for the browser part).
They read the code and configuration, and attack the app as other users (another company, a viewer, a stranger).
A red test says "[SEC-xx - SEVERITY]", where, why it matters and how to fix. Full list, the findings fixed and a
live-server checklist are in tests/Feature/Security/README.md. Run `composer audit` and `npm audit` now and then.
