# apply-nour.ps1: QA changes to EXISTING files (tests and QA docs only; no application code).
#
# Safe by design:
#   - every edit must match EXACTLY ONCE, otherwise NOTHING is written (in any file) and the script says which edit failed;
#   - idempotent: an edit whose new text is already there is reported as "already applied" and skipped, so a second run is harmless;
#   - -DryRun shows what would happen and writes nothing.
# Run it from the project root (the folder that holds composer.json), after unzipping nour-signoff.zip there:
#     powershell -ExecutionPolicy Bypass -File apply-nour.ps1 -DryRun
#     powershell -ExecutionPolicy Bypass -File apply-nour.ps1
# Line endings (LF or CRLF) of every file are kept. Files are read and written as UTF-8 without BOM.
# This file is saved as UTF-8 with a BOM on purpose, so Windows PowerShell reads it correctly.

param(
    [string]$Root = (Get-Location).Path,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$edits = New-Object System.Collections.ArrayList

function Add-Edit([string]$File, [string]$Name, [string]$Old, [string]$New) {
    [void]$script:edits.Add(@{ File = $File; Name = $Name; Old = $Old; New = $New })
}

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'matrix cell: collect pending' @'
        $this->assertAnswer(
            $response,
            "{$method} {$action} as {$role}",
'@ @'
        $pending = $this->assertAnswer(
            $response,
            "{$method} {$action} as {$role}",
'@

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'matrix cell: report pending' @'
            $method === 'GET',
        );
    }

'@ @'
            $method === 'GET',
        );

        if ($pending !== null) {
            $this->markTestIncomplete($pending);
        }
    }

'@

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'export: keep a list of pending routes' @'
        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);
'@ @'
        // One incomplete must not hide the routes after it: collect, and report at the end (a failure still stops at once).
        $pending = [];

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);
'@

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'export: personal achievement report and collecting' @'
            $this->assertAnswer(
                $response,
                "GET {$name} as {$role}",
                PermissionActions::outcome(PermissionActions::exportKind(), $role),
                PermissionActions::legacyOutcome($role, str_contains($name, 'achievement') ? ['admin'] : ['admin', 'pm', 'creator', 'assignee', 'teammate', 'outsider', 'stakeholder']),
                'T-05',
                false,
            );
        }
    }

'@ @'
            // The achievement report is personal (UserPolicy::viewAchievement): its owner or an admin, nobody else, and
            // the URL above is the assignee's. Today and in the target alike, so it is never "incomplete".
            $personal = str_contains($name, 'achievement');
            $personalAnswer = in_array($role, ['admin', 'assignee'], true) ? PermissionActions::ALLOW : PermissionActions::FORBIDDEN;

            $message = $this->assertAnswer(
                $response,
                "GET {$name} as {$role}",
                $personal ? $personalAnswer : PermissionActions::outcome(PermissionActions::exportKind(), $role),
                $personal ? $personalAnswer : PermissionActions::legacyOutcome($role, ['admin', 'pm', 'creator', 'assignee', 'teammate', 'outsider', 'stakeholder']),
                'T-05',
                false,
            );

            if ($message !== null) {
                $pending[] = $message;
            }
        }

        if ($pending !== []) {
            $this->markTestIncomplete(implode(' | ', $pending));
        }
    }

'@

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'assertAnswer returns the pending message' @'
string $ids, bool $mustRender): void

'@ @'
string $ids, bool $mustRender): ?string

'@

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'assertAnswer: pass returns null' @'
            $this->assertTrue(true);

            return;
        }

'@ @'
            $this->assertTrue(true);

            return null;
        }

'@

Add-Edit 'tests/Feature/Qa/PermissionMatrixTest.php' 'assertAnswer: incomplete is returned, not thrown' @'
            $this->markTestIncomplete("Waiting for {$ids}: target is {$target}, today's code still answers {$actual}. {$what}");

'@ @'
            return "Waiting for {$ids}: target is {$target}, today's code still answers {$actual}. {$what}";

'@

Add-Edit 'tests/Feature/Qa/OpenDecisionsTest.php' 'close the task transition placeholder' @'
    /**
     * OPEN (owner: tasks). Tickets have a transition map (TicketStatus::allowedTransitions) and the tests prove it;
     * TaskStatus has none, so tasks.update accepts any status from any status (a completed task can jump to
     * "to do", a cancelled one can come back, "blocked" skips review).
     *
     * When decided: for every pair (from, to) not in the map, PUT tasks.update with status=to and expect no change
     * plus an error flash; for every pair in the map expect the change, the history and completed_at / blocked_at.
     */
    public function test_task_status_follows_a_transition_map(): void
    {
        $this->markTestIncomplete('TaskStatus has no transition map yet (decision needed from the tasks owner).');
    }


'@ @'
    // CLOSED: the task transition map exists (TaskStatus::allowedTransitions, enforced in TaskService::applyStatus) and
    // is covered by tests/Unit/TaskStatusTransitionsTest.php and DraftTaskTest.


'@

Add-Edit 'tests/Feature/Qa/OpenDecisionsTest.php' 'close the reports-by-role placeholder' @'
    /**
     * OPEN (owner: reports). The view-reports gate returns true for every signed-in user, stakeholders included.
     * PermissionMatrixTest pins that as today's behaviour. If reports become role-restricted, change the roles in
     * PermissionActions (reports.*) and add a test that a stakeholder gets 403 on the CSV export as well.
     */
    public function test_reports_are_restricted_by_role(): void
    {
        $this->markTestIncomplete('view-reports is open to every signed-in user by decision; revisit with the reports owner.');
    }


'@ @'
    // CLOSED: decision D-3 is taken. Role and team limits on reports are the matrix cells reports.* and the export
    // test in PermissionMatrixTest (waiting for T-05).


'@

Add-Edit 'tests/Feature/Qa/OpenDecisionsTest.php' 'close the CSV placeholder' @'
    /**
     * KNOWN GAP (owner: reports, finding S-04). reports.tickets.export writes titles, team and category names with
     * fputcsv as they are, so a ticket titled `=HYPERLINK("https://evil.example","click")` becomes a live formula
     * when the CSV is opened in Excel. The XLSX exporter already keeps such text as text; the CSV does not.
     * The backlog says the CSV layout must not change, so the fix has to be limited to cells that start with
     * = + - @ (tab or carriage return too).
     *
     * When fixed: create a ticket titled `=1+1`, GET reports.tickets.export, parse the CSV and expect the cell NOT
     * to start with `=` (typically prefixed with a single quote), while normal titles stay byte for byte unchanged.
     */
    public function test_the_csv_export_does_not_turn_titles_into_formulas(): void
    {
        $this->markTestIncomplete('CSV export does not neutralise cells starting with = + - @ (security-review.md S-04).');
    }


'@ @'
    // CLOSED: finding S-04 is fixed (App\Services\Reports\CsvRow) and covered by tests/Feature/Reports/CsvFormulaTest.php.


'@

Add-Edit 'tests/Feature/Qa/OpenDecisionsTest.php' 'registration placeholder: decision taken' @'
$this->markTestIncomplete('Open registration plus universal read access is a product decision (see security-review.md S-01).');
'@ @'
$this->markTestIncomplete('D-2 is decided (invitation only, clients created by the admin) but not built: /register is still open (security-review.md S-01).');
'@

Add-Edit 'tests/Feature/Qa/UploadLimitsTest.php' 'cumulative limit: tickets only' @'
$this->markTestIncomplete('Cumulative per-item limit is not built yet and the rule is undecided (per file or in total?).');
'@ @'
$this->markTestIncomplete('TICKETS only: no cumulative limit yet. Tasks have it (TaskAttachmentGuard: 10 files, 50 MB in total, TaskAttachmentLimitTest).');
'@

Add-Edit 'tests/Feature/Qa/UploadLimitsTest.php' 'request ceiling: tickets only' @'
$this->markTestIncomplete('Whole-request size ceiling is not built yet.');
'@ @'
$this->markTestIncomplete('TICKETS only: 10 files of 50 MB still pass validation. For tasks the 50 MB total already caps a request.');
'@

Add-Edit 'docs/qa/security-review.md' 'S-02 row' @'
| S-02 | Medium | سقف الرفع: مفيش حد تراكمي ولا إجمالي طلب ولا حد للتخزين | مفتوح | أمل وآية |
'@ @'
| S-02 | Medium | سقف الرفع: المهام اتقفلت (10 ملفات و50MB مجموع)، التذاكر لسه من غير حد تراكمي ولا إجمالي طلب | مفتوح للتذاكر | أمل |
'@

Add-Edit 'docs/qa/security-review.md' 'S-04 row' @'
| S-04 | Medium | CSV formula injection في تصدير التقارير | مفتوح | منة |
'@ @'
| S-04 | Medium | CSV formula injection في تصدير التقارير | **اتصلّح** (`CsvRow` + `CsvFormulaTest`) | منة |
'@

Add-Edit 'docs/qa/security-review.md' 'S-09 row' @'
| S-09 | Low | `TaskStatus` من غير خريطة انتقالات (سلامة بيانات) | مفتوح | آية |
'@ @'
| S-09 | Low | `TaskStatus` من غير خريطة انتقالات (سلامة بيانات) | **اتصلّح** (`allowedTransitions` + `TaskStatusTransitionsTest`) | آية |
'@

Add-Edit 'docs/handoff/qa.md' 'handoff: triage section' @'
## 7) نقطة الوقوف

'@ @'
## 6-ب) تحديث بعد snapshot 0812 (Laravel 12.77.0)
- النتيجة: 1280 اختبار، 7347 assertion، صفر فشل، 139 incomplete، 1 risky. الـ139 = 133 خلية ماتريكس مستنية T-01..T-06 + 6 placeholders. ولا بند من T-01..T-06 اتسلّم لسه.
- التصنيف الكامل في `docs/qa/incomplete-triage.md`، والتوقيع في `docs/qa/qa-signoff.md`، وفحص الاعتمادات في `docs/qa/dependency-audit.md` (**`composer audit` ما اتشغّلش عندي: packagist محجوب**).
- اتقفل: S-04 (CSV)، S-09/T-07 (خريطة انتقالات المهام)، وحد المرفقات التراكمي للمهام (جزء من S-02).
- عيب في اختباري اتصلّح (`apply-nour.ps1`): اختبار التصدير كان بيقف عند أول incomplete فمايشوفش routes بعده، وتقرير الإنجاز (شخصي) كان بياخد هدف المديرين غلط.
- الـrisky: ماعرفتش أحدده من غير تشغيل (مفيش اختبار من غير assertion في الفحص الثابت). محتاجة اسمه من الفريق.

## 7) نقطة الوقوف

'@


$problems = @()
$results = [ordered]@{}   # file -> @{ Text; Crlf; Changed }
$applied = 0
$already = 0

foreach ($edit in $edits) {
    $rel = $edit.File
    $path = Join-Path $Root ($rel.Replace('/', '\'))

    if (-not $results.Contains($rel)) {
        if (-not (Test-Path -LiteralPath $path)) {
            $problems += "$rel was not found (run the script from the project root)"
            $results[$rel] = $null
            continue
        }
        $raw = [System.IO.File]::ReadAllText($path, $utf8)
        $results[$rel] = @{ Text = $raw.Replace("`r`n", "`n"); Crlf = $raw.Contains("`r`n"); Changed = $false; Path = $path }
    }

    if ($null -eq $results[$rel]) { continue }

    $state = $results[$rel]
    $old = $edit.Old.Replace("`r`n", "`n")
    $new = $edit.New.Replace("`r`n", "`n")
    $newHits = [regex]::Matches($state.Text, [regex]::Escape($new)).Count
    $oldHits = [regex]::Matches($state.Text, [regex]::Escape($old)).Count

    if ($newHits -eq 1) {
        Write-Host ("  already applied : {0}  [{1}]" -f $edit.Name, $rel)
        $already++
    }
    elseif ($oldHits -eq 1 -and $newHits -eq 0) {
        $state.Text = $state.Text.Replace($old, $new)
        $state.Changed = $true
        Write-Host ("  will apply      : {0}  [{1}]" -f $edit.Name, $rel)
        $applied++
    }
    else {
        $problems += "'$($edit.Name)' in $rel matched old=$oldHits, new=$newHits times (old must match exactly once, or new must already be there)"
    }
}

if ($problems.Count -gt 0) {
    Write-Host 'STOPPED: nothing was written.' -ForegroundColor Red
    $problems | ForEach-Object { Write-Host " - $_" -ForegroundColor Red }
    exit 1
}

if ($DryRun) {
    Write-Host ("DRY RUN: {0} edit(s) would be applied, {1} already applied. Nothing was written." -f $applied, $already) -ForegroundColor Yellow
    exit 0
}

foreach ($rel in $results.Keys) {
    $state = $results[$rel]
    if ($state.Changed) {
        $text = if ($state.Crlf) { $state.Text.Replace("`n", "`r`n") } else { $state.Text }
        [System.IO.File]::WriteAllText($state.Path, $text, $utf8)
    }
}

Write-Host ("Done: {0} edit(s) applied, {1} already applied." -f $applied, $already) -ForegroundColor Green
