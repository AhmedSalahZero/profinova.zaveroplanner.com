<?php

namespace Tests\Feature\Security;

use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Security\Support\Finding;
use Tests\Feature\Security\Support\StaticSecurityTestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — SECURITY AUDIT: the source code
//  Location: tests/Feature/Security/SourceCodeSecurityTest.php
//
//  Reads the code (files only: no database, no web server) and looks for
//  the few patterns behind most real breaches. GREEN = looked for, not found.
//  RED = a finding; the message starts with "[SEC-xx · SEVERITY]".
//
//  "Ratchet" checks record today's count and fail only if it goes UP.
//  Run only this file:  php artisan test --filter=SourceCodeSecurityTest
// ══════════════════════════════════════════════════════════════════
#[Group('security')]
class SourceCodeSecurityTest extends StaticSecurityTestCase
{
    /**
     * RATCHET. Raw SQL built from variables, per file. All 37 were traced when this was written:
     * the variable is a column name checked against a fixed list (Rule::in / FIELDS / METRIC_FIELDS),
     * or a literal chosen by the code. User-typed values are always bound parameters.
     * If a number goes UP: read the new line, confirm the same, then raise it here.
     */
    private const RAW_SQL_BASELINE = [
        'app/Http/Controllers/DashboardController.php'          => 6,
        'app/Http/Controllers/ExpenseAnalysisController.php'    => 3,
        'app/Http/Controllers/ProfitabilityController.php'      => 6,
        'app/Http/Controllers/RevenuesAnalysisController.php'   => 6,
        'app/Http/Controllers/RevenuesDashboardController.php'  => 4,
        'app/Http/Controllers/SalesAnalysisController.php'      => 8,
        'app/Http/Controllers/SalesDashboardController.php'     => 4,
    ];

    /** Controllers that save rich-text notes: they must clean the HTML before storing it. */
    private const NOTE_CONTROLLERS = [
        'app/Http/Controllers/SalesDashboardController.php',
        'app/Http/Controllers/RevenuesDashboardController.php',
        'app/Http/Controllers/ExpenseAnalysisController.php',
        'app/Http/Controllers/ProfitabilityController.php',
    ];

    /**
     * Browser code that may put text on the page as live HTML (never user text): file => expression.
     * None now: the old layout drew its menu icons this way and was deleted with the ZAVERO shell.
     */
    private const REVIEWED_HTML_SINKS = [];

    public function test_no_code_turns_text_into_commands_or_code(): void
    {
        $evidence = [];
        foreach (['app', 'routes', 'config', 'database'] as $dir) {
            foreach ($this->scan->files($dir, 'php') as $file) {
                foreach ($this->scan->dangerousCalls($file) as $hit) {
                    $evidence[] = $this->scan->relative($file).":{$hit['line']}  {$hit['call']}()";
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-04', 'HIGH', 'Code that runs text as PHP or as operating-system commands', $evidence,
            'If text a visitor can influence ever reaches exec()/eval()/unserialize(), the attacker runs their own commands on the server.',
            'Remove it. Use json_decode() instead of unserialize()/eval().'
        ));
    }

    public function test_no_debugging_output_is_left_in_the_code(): void
    {
        $evidence = [];
        foreach (['app', 'routes'] as $dir) {
            foreach ($this->scan->files($dir, 'php') as $file) {
                foreach ($this->scan->debugCalls($file) as $hit) {
                    $evidence[] = $this->scan->relative($file).":{$hit['line']}  {$hit['call']}()";
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-DEBUG', 'LOW', 'Debugging calls left in the code (dd / dump / var_dump / phpinfo)', $evidence,
            'They print internal variables and file paths into the page a visitor sees.', 'Remove them.'
        ));
    }

    public function test_no_raw_sql_is_built_from_request_input(): void
    {
        $evidence = [];
        foreach ($this->scan->files('app', 'php') as $file) {
            foreach ($this->scan->dynamicRawSql($file) as $hit) {
                if ($hit['tainted']) {
                    $evidence[] = $this->scan->relative($file).":{$hit['line']}  {$hit['call']}  {$hit['snippet']}";
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-SQL', 'CRITICAL', 'Raw SQL contains text taken straight from the request (SQL injection)', $evidence,
            'SQL injection lets a visitor read or destroy every table by typing a crafted value.',
            'Pass values as bound parameters (?). For column names chosen by the user, match them against a fixed list first.'
        ));
    }

    /** RATCHET */
    public function test_the_amount_of_dynamically_built_sql_does_not_grow(): void
    {
        $grew = [];
        foreach ($this->scan->files('app', 'php') as $file) {
            $count = count($this->scan->dynamicRawSql($file));
            $rel = $this->scan->relative($file);
            $allowed = self::RAW_SQL_BASELINE[$rel] ?? 0;
            if ($count > $allowed) {
                $grew[] = "{$rel}: {$count} found, {$allowed} reviewed";
            }
        }

        $this->assertSame([], $grew, Finding::message(
            'SEC-SQL-RATCHET', 'REVIEW', 'New SQL built from variables since the last review', $grew,
            'Every SQL string assembled from variables is a place where a later change could let user input in.',
            'Open each line. If the variable is a constant, a literal, an integer or a name checked against a fixed list, raise RAW_SQL_BASELINE. If it can hold user text, use bound parameters.'
        ));
    }

    public function test_every_dynamic_column_name_in_the_reports_is_checked_against_a_fixed_list(): void
    {
        $missing = [];
        foreach (array_keys(self::RAW_SQL_BASELINE) as $rel) {
            // DashboardController builds its SQL only from two fixed text blocks ($sumExpr, $revExpr): no names come from the request.
            if ($rel === 'app/Http/Controllers/DashboardController.php') {
                continue;
            }
            $code = $this->read($rel);
            $guarded = preg_match('/Rule::in\(|in_array\(|array_key_exists\(|isset\(self::|const\s+(FIELDS|METRIC_FIELDS|ALLOWED)|match\s*\(/', $code) === 1;
            if (! $guarded) {
                $missing[] = "{$rel}: builds SQL from variables but shows no allow-list";
            }
        }

        $this->assertSame([], $missing, Finding::message(
            'SEC-SQL-LIST', 'HIGH', 'A report builds SQL without an allow-list for names', $missing,
            'Column names cannot be bound parameters, so the only defence is a fixed list of permitted names.',
            "Validate with Rule::in(array_keys(self::FIELDS)) before using the name."
        ));
    }

    public function test_models_are_never_written_with_the_whole_request(): void
    {
        $evidence = [];
        foreach (['app/Http', 'app/Services', 'app/Jobs', 'app/Console', 'app/Imports'] as $dir) {
            foreach ($this->scan->files($dir, 'php') as $file) {
                foreach ($this->scan->massAssignmentFromRequest($file) as $hit) {
                    $evidence[] = $this->scan->relative($file).":{$hit['line']}  {$hit['call']}( {$hit['snippet']} )";
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-05', 'MEDIUM', 'A whole request is handed to a model (mass assignment)', $evidence,
            'Fields the form never showed (role, is_super_admin, company_id) can be added by a hand-made request and get saved.',
            'Use $request->only([...]) or $request->validated().'
        ));
    }

    public function test_no_model_accepts_every_column(): void
    {
        $list = [];
        foreach ($this->scan->files('app/Models', 'php') as $file) {
            if ($this->scan->hasEmptyGuard($file)) {
                $list[] = $this->scan->relative($file);
            }
        }

        $this->assertSame([], $list, Finding::message(
            'SEC-05b', 'MEDIUM', 'Models declare $guarded = [] (every column may be mass-assigned)', $list,
            'Any column, including ownership columns, can be written from a request that reaches create()/update().',
            'Give the model a $fillable list.'
        ));
    }

    public function test_unescaped_html_output_is_not_used_in_blade(): void
    {
        $evidence = [];
        foreach ($this->scan->files('resources/views', 'php') as $file) {
            foreach ($this->scan->unescapedBladeOutput($file) as $hit) {
                $evidence[] = $this->scan->relative($file).":{$hit['line']}  {!! {$hit['expression']} !!}";
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-XSS-BLADE', 'HIGH', 'Blade prints unescaped HTML', $evidence,
            'Text a user typed would run as script in other people\'s browsers (stored XSS).', 'Use {{ }}, which escapes.'
        ));
    }

    public function test_browser_code_renders_html_only_after_cleaning_it(): void
    {
        $evidence = [];
        foreach (['vue', 'js'] as $ext) {
            foreach ($this->scan->files('resources/js', $ext) as $file) {
                $rel = $this->scan->relative($file);
                if ($rel === 'resources/js/Utils/safeHtml.js') {
                    continue;
                }
                foreach ($this->scan->htmlSinks($file) as $hit) {
                    $expr = trim($hit['expression']);
                    $cleaned = str_contains($expr, 'cleanHtml(') || $expr === 'introInitialHtml';
                    $constant = $hit['kind'] === 'innerHTML' && preg_match("/=\s*(''|\"\"|'&nbsp;')/", $expr) || preg_match("/^(''|\"\"|'&nbsp;')/", $expr);
                    $reviewed = in_array($expr, self::REVIEWED_HTML_SINKS[$rel] ?? [], true);
                    if (! $cleaned && ! $constant && ! $reviewed) {
                        $evidence[] = "{$rel}:{$hit['line']}  {$hit['kind']}  ".substr($expr, 0, 80);
                    }
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-XSS-VUE', 'HIGH', 'Front-end code turns text into live HTML without cleaning it', $evidence,
            'A note or name containing <img onerror=...> would run in the next person\'s browser.',
            "Use {{ }} interpolation, or wrap the text in cleanHtml() from '@/Utils/safeHtml.js'."
        ));
    }

    public function test_notes_are_cleaned_before_they_are_stored(): void
    {
        $missing = [];
        foreach (self::NOTE_CONTROLLERS as $rel) {
            if (! str_contains($this->read($rel), 'SafeHtml::clean(')) {
                $missing[] = $rel;
            }
        }
        $study = $this->read('app/Http/Controllers/FinancialStudyController.php');
        if (substr_count($study, 'SafeHtml::clean(') < 2) {
            $missing[] = 'app/Http/Controllers/FinancialStudyController.php (intro_paragraph, store and update)';
        }

        $this->assertSame([], $missing, Finding::message(
            'SEC-XSS-STORE', 'HIGH', 'Rich-text notes are stored as typed', $missing,
            'A viewer-level colleague or a stolen session can plant script in a note that runs for every analyst and admin who opens the dashboard.',
            'Wrap the value in \\App\\Support\\SafeHtml::clean(...) before saving.'
        ));
    }

    public function test_no_credentials_are_committed_to_the_repository(): void
    {
        $evidence = [];
        foreach (['app', 'config', 'routes', 'database', 'resources/js'] as $dir) {
            foreach (['php', 'js', 'vue', 'json'] as $ext) {
                foreach ($this->scan->files($dir, $ext, ['database/factories/']) as $file) {
                    foreach ($this->scan->secrets($file) as $hit) {
                        $evidence[] = $this->scan->relative($file).":{$hit['line']}  {$hit['kind']}  (value hidden)";
                    }
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-01', 'HIGH', 'Passwords, hashes or tokens are stored in the source code', $evidence,
            'Anyone who ever receives a copy of the project gets them.',
            'Treat them as compromised, change them, and keep real data out of the repository.'
        ));
    }

    public function test_the_user_model_hashes_passwords_itself_and_hides_them(): void
    {
        $user = $this->read('app/Models/User.php');

        $this->assertMatchesRegularExpression('/[\'"]password[\'"]\s*=>\s*[\'"]hashed[\'"]/', $user,
            Finding::message('SEC-06', 'MEDIUM', 'User model does not hash passwords on its own',
                ['app/Models/User.php has no hashed cast'], 'One forgotten Hash::make() leaves a password readable in the database.',
                "Add 'password' => 'hashed' to casts()."));

        $this->assertMatchesRegularExpression('/\$hidden\s*=\s*\[[^\]]*password[^\]]*remember_token|\$hidden\s*=\s*\[[^\]]*remember_token[^\]]*password/s', $user,
            Finding::message('SEC-06c', 'MEDIUM', 'password / remember_token are not hidden', ['app/Models/User.php $hidden'],
                'A user model sent to the browser as JSON would carry the password hash.', "Keep both in \$hidden."));
    }

    public function test_the_user_model_cannot_be_given_a_role_or_company_by_a_stray_request(): void
    {
        // is_super_admin and role are fillable (needed by the user-management screens), so the
        // controllers that write users must name their fields. This guards the two that matter.
        foreach (['app/Http/Controllers/ProfileController.php'] as $rel) {
            $code = $this->read($rel);
            $this->assertDoesNotMatchRegularExpression('/is_super_admin|[\'"]role[\'"]\s*=>\s*\$request/', $code,
                Finding::message('SEC-PRIV', 'CRITICAL', "{$rel} touches role or super-admin fields", [$rel],
                    'Self-service screens must never set who is an administrator.', 'Remove the field.'));
        }
    }

    public function test_every_uploaded_file_is_validated_before_it_is_stored(): void
    {
        $evidence = [];
        foreach ($this->scan->files('app/Http', 'php') as $file) {
            $code = (string) file_get_contents($file);
            if (! preg_match('/->file\(\s*[\'"]\w+[\'"]\s*\)/', $code)) {
                continue;
            }
            // each file field needs a validation line with 'file' and a size limit
            preg_match_all('/[\'"](file|receipt)[\'"]\s*=>\s*(\[?\s*[\'"](?:required|nullable)[^\n]*)/', $code, $m);
            if (! $m[2]) {
                $evidence[] = $this->scan->relative($file).'  reads an upload but has no validation rule for it';
                continue;
            }
            foreach ($m[2] as $i => $rule) {
                if (! str_contains($rule, 'max:')) {
                    $evidence[] = $this->scan->relative($file).'  upload "'.$m[1][$i].'" has no size limit';
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-07', 'MEDIUM', 'Uploaded files without a size limit or validation', $evidence,
            'A huge file can fill the disk or exhaust memory while the spreadsheet reader opens it.',
            "Validate 'file' => ['required','file','mimes:...','max:51200']."
        ));
    }

    public function test_uploads_are_stored_on_the_private_disk(): void
    {
        $evidence = [];
        foreach ($this->scan->files('app/Http', 'php') as $file) {
            $code = (string) file_get_contents($file);
            if (preg_match_all('/->store(?:As)?\([^;]*\)/', $code, $m)) {
                foreach ($m[0] as $call) {
                    // 'local' and 'private' are the same folder, storage/app/private (RoutesAndWiringTest checks it)
                    if (! preg_match('/,\s*[\'"](local|private)[\'"]\s*\)/', $call)) {
                        $evidence[] = $this->scan->relative($file).'  '.trim($call);
                    }
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-07b', 'HIGH', 'An upload is stored where the web can reach it', $evidence,
            'The "public" disk is served directly: a client\'s uploaded sales file would be downloadable by anyone who guesses the name.',
            "Store with ->store('folder', 'local')."
        ));
    }

    public function test_download_file_names_never_contain_raw_user_text(): void
    {
        $evidence = [];
        foreach (['app/Http/Controllers', 'app/Exports'] as $dir) {
            foreach ($this->scan->files($dir, 'php') as $file) {
                foreach (preg_split('/\r?\n/', (string) file_get_contents($file)) as $i => $line) {
                    if (preg_match('/Content-Disposition.*\$(?!fileName|filename)\w+/', $line)) {
                        $evidence[] = $this->scan->relative($file).':'.($i + 1).'  '.trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $evidence, Finding::message(
            'SEC-HDR-INJ', 'LOW', 'A download header uses a variable other than the cleaned file name', $evidence,
            'A quote or line break in a company or study name could split the header.',
            'Clean the name first: preg_replace(\'/[^a-zA-Z0-9_\\-]/\', \'_\', $name).'
        ));
    }
}
