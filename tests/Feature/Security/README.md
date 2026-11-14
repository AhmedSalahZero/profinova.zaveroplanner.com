# FinVero NBFS — Security test suite

Run it:

```
php artisan test --group=security
```

Everything runs on the **test** database (`finvero_nbfs_test`). Your real data is never touched.
A red test starts with an id such as `[SEC-IDOR-STUDY · CRITICAL]` followed by *where*, *why it matters* and *how to fix*.

## What is inside

| File | Type | What it proves |
|---|---|---|
| `SourceCodeSecurityTest` | reads code | no command execution, no SQL built from request text, SQL names always checked against a fixed list, no mass assignment, no unescaped HTML (PHP and browser), notes cleaned before saving, no secrets, safe upload folder and size limits |
| `ConfigurationSecurityTest` | reads config | debug off by default, cookie flags, session length, bcrypt cost, `.gitignore`, no developer tools in production, security headers registered, CSRF not relaxed |
| `RouteSecurityTest` | reads route table | every route needs sign-in, every `{company}` route is membership-checked and role/module-gated, no data-changing GET links, module gate matches real routes |
| `AllRoutesCrossCompanyTest` | attacks | every company route, every verb, company B's number, as company A's admin / viewer / visitor: only 403 or 404 allowed |
| `AccessControlSecurityTest` | attacks | viewer cannot write, analyst cannot delete or change settings, switched-off modules are closed, personal tasks are private |
| `CompanyAdministrationSecurityTest` | attacks | only super admin manages companies, only company admins manage their own users, no self-promotion, 3-admin limit, profile cannot change role/company |
| `ForeignRecordsInFormsSecurityTest` | attacks | my company's address with company B's study / note number: never shown, never changed |
| `InputHandlingSecurityTest` | attacks | SQL-injection strings, script in notes, disguised uploads, oversize files, security headers on real pages |
| `AuthenticationSecurityTest` | attacks | lock-out after 5 failures, deactivated users, no email enumeration, reset tokens single-use, there is no public sign-up |
| `tests/Unit/Security/SafeHtmlTest` | unit | the note cleaner removes 23 kinds of attack and keeps formatting |
| `tests/Unit/Security/SpreadsheetFormulaSecurityTest` | unit | text starting `= + - @` is exported as text, never as a formula |
| `tests/js/security/SafeHtml.test.js` | browser | the same cleaner in the browser, identical lists to PHP, and every `v-html` / `innerHTML` goes through it |

## Findings of the first audit (all fixed in this release)

| Id | Severity | Finding | Fix |
|---|---|---|---|
| SEC-XSS | HIGH | Rich-text notes (Sales, Revenues, Expenses, Profitability dashboards and the study introduction) were saved as typed and shown as live HTML. A script planted by one user would run in every colleague's and administrator's browser. | `App\Support\SafeHtml` cleans on save; `resources/js/Utils/safeHtml.js` cleans again on display. |
| SEC-FORMULA | MEDIUM | A name starting with `=` (study, expense, customer) became a working formula in exported Excel files. | `App\Support\SafeSpreadsheetBinder`, registered in `AppServiceProvider`. |
| SEC-HDR | MEDIUM | No browser-protection headers (click-jacking, content sniffing, HTTPS enforcement). | `SecurityHeaders` middleware. |
| SEC-TASK-COMPANIES | MEDIUM | The Tasks page listed the names of **all** customer companies to every user, and a task could be linked to any company. | The list and the link are limited to the user's own company (super admin: all). |
| SEC-ENUM | LOW | The "forgot password" form said whether an email had an account. | Same answer for every address. |
| SEC-SIGNUP | MEDIUM | Anyone on the internet could create an account at `/register` on a platform that is invitation-only. | Registration routes, page and controller removed. |
| SEC-IDOR-FA | LOW | The three Fixed Assets "Calculate" buttons did not check that the study belongs to the company in the address, so a user of one company could flip the status dot of another company's study (found by the first run of the attack tests). | Each now loads the study inside the company first. |
| SEC-07 | LOW | The Expense Analysis upload had no size limit. | `max:51200`. |

## Checked and found sound (kept green so it stays that way)

* All 37 places that build SQL from variables use only names checked against a fixed list (ratchet in `SourceCodeSecurityTest`: the number may go down, never up).
* Company isolation: every `{company}` route, every verb.
* Roles, user management, super-admin screens, module switches.
* Study and note lookups scoped to the company; uploads stored on the private disk; download file names cleaned.

## Decisions for the owner (not defects, not changed)

1. **Public sign-up was open and has been removed** (SEC-SIGNUP). FinVero is not public: the super admin creates companies and company admins, and company admins create their own users. The `/register` routes, page and controller are gone, and a test keeps them gone.
2. A deactivated user who types the *correct* password gets a "deactivated" message, which confirms the password was right. Accepted for usability; change the message to the generic one if you prefer.
3. Passwords created by an administrator must be 8+ characters. Raise to 10 with letters and numbers if the board asks.
4. No `Content-Security-Policy` header yet. It is the next hardening step but needs a trial period because Vue/Inertia use inline styles.

## What these tests cannot do (honest limits)

* They test the **code and the test database**, not your live server. A real external penetration test of the live site (server patches, firewall, TLS, backups) needs an outside specialist.
* Dependency problems are not found by them. Run these now and then:
  `composer audit` and `npm audit`.

## Live-server checklist (5 minutes)

- [ ] `.env` on the server: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`
- [ ] Site opens only over https (redirect from http); certificate valid
- [ ] `composer install --no-dev --optimize-autoloader` on the server
- [ ] Database user for the app has no rights beyond its own database
- [ ] `storage/` and `.env` are not reachable by URL
- [ ] Backups run and a restore has been tried
- [ ] `composer audit` and `npm audit` show nothing high
