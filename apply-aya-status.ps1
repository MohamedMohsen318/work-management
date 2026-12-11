# Tasks area (Aya): status line and handoff for the permission-matrix delivery
# Run from the project root:  powershell -ExecutionPolicy Bypass -File .\apply-aya-status.ps1 [-DryRun]
# Idempotent: an edit that is already in place is skipped. Every other edit must match exactly once; if any does not,
# NOTHING is written. -DryRun prints what would happen and writes nothing.
param([switch]$DryRun)
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function ConvertTo-Eol([string]$s, [string]$eol) { return ($s -replace "`r`n", "`n") -replace "`n", $eol }
function Get-Count([string]$text, [string]$needle) { if ($needle.Length -eq 0) { return 0 }; return ([regex]::Matches($text, [regex]::Escape($needle))).Count }

$required = @()
foreach ($r in $required) {
    if (-not (Test-Path (Join-Path (Get-Location) $r))) { Write-Host "STOPPED: $r is missing. Unzip the delivery zip at the project root first. Nothing was written."; exit 1 }
}

$edits = @(
    @{ File = 'docs\status.md'; Regex = $true; Old = @'
^آخر تحديث:[^\r\n]*
'@; New = @'
آخر تحديث: 11 ديسمبر 2026
'@ },
    @{ File = 'docs\status.md'; Regex = $true; Old = @'
^آية \| المهام \|[^\r\n]*
'@; New = @'
آية | المهام | بنود Y-1 وY-2 وY-3 اتكتبت (52 خلية في مصفوفة الصلاحيات) وما اتشغّلتش عندي: نطاق المهام بالفريق والمشاركة (404 برا النطاق، 403 جوه، العميل برا)، وsprint_id للمديرين بس. السجل في docs/handoff/tasks.md | تشغيل php vendor\bin\\phpunit --group matrix عندكم وإرجاع أي fail
'@ },
    @{ File = 'docs\handoff\tasks.md'; Regex = $false; Old = @'
## أول أمر لما نكمل
'@; New = @'
## صلاحيات المهام: خلايا المصفوفة الـ52 (Y-1 وY-2 وY-3)
**الحالة:** مكتوب ومتأكد منه بالقراءة و`php -l` بس. ما اتشغّلش عندي (مفيش vendor/MySQL).

- **القاعدة (مكان واحد):** `Task::scopeVisibleTo($user)` و`Task::canBeSeenBy($user)`. أدمن/مدير: الكل. عضو: فريقه + اللي هو منشئه أو مسؤول عنه (مفيش متابعين للمهام). عميل (`stakeholder`): ولا مهمة. اختبار بيتأكد إن الاتنين دايمًا متفقين.
- **404 خارج النطاق:** `Task::resolveRouteBinding` بيطبّق القاعدة على أي route فيه `{task}` (show، update، destroy، complete، comments، reminders، checklist، attachments، links، وكمان `tasks.stalled.move`). نفس الحاجة لـ`ChecklistItem` (`{item}`). الـ404 بييجي قبل الـPolicy وقبل الـFormRequest فمفيش تسريب.
- **403 داخل النطاق:** `TaskPolicy` زي ما هو (تعديل: منشئ/مسؤول/مدير، حذف: مدير). `viewAny` بقت `canWork()` فالعميل بياخد 403 على `tasks.index` والـworkload والـstalled، **و`backlog.index`** (ده من خلايا سهير S-2، بتخضر لوحدها). `view` و`comment` و`remind` بقوا بيعتمدوا على `canBeSeenBy`.
- **على الاستعلام مش على الصفحة:** `tasks.index` (الصفوف والفلاتر)، العدادات (`TaskStatsService` الجديدة بدل `StatsService::tasks()` في الصفحة دي بس)، كارت الـBacklog وكارت الصحة وجدول التوزيع (`TaskInsightService::forViewer($user)`)، وقايمة المتوقفة.
- **Y-3 (T-06):** `UpdateTaskRequest::authorize` بيرفض (403) لو غير المدير بعت `sprint_id` مختلف عن اللي في المهمة (بما فيها الإخراج للـBacklog). باقي الحقول مسموحة، وإرسال نفس السبرنت مسموح. الـselect في صفحة المهمة بقى `disabled` لغير المديرين.
- **إصلاح باج لقيته:** `UpdateTaskRequest::prepareForValidation` كان بيدمج `sprint_id = null` حتى لو الحقل ما اتبعتش، فأي تعديل للعنوان لعضو كان بيشيل المهمة من السبرنت ويسجّل `moved_to_backlog`. دلوقتي بيطبّع الحقل لو اتبعت بس. (كان لازم نصلحه عشان Y-3 ما يرفضش تعديل عادي.)
- **الاختبارات القديمة اللي اتغيّرت** (بتدخل بعضو عادي وتشوف مهام فريق تاني، أو بتتوقع إن العميل يفتح صفحة مهام): `TaskTest` (اتنين)، `DraftTaskTest` (واحد)، `RichTextFlowTest` (اتنين، ملف مش بتاعي بس لازم يفضل أخضر)، `StalledTaskMoveTest` (العميل 404 بدل 403)، `TaskWidgetsTest` (التوزيع بفريق العضو، والعميل 403). كلهم في `apply-aya.ps1`.
- **اللي برا ملفاتي (محتاج صاحبه):** (1) تعليقات ومرفقات وروابط المهمة بـ`{attachment}` و`{comment}` و`{link}` (الـbinding في موديلات مشتركة مع أمل)، فاليوم بترجع 403 مش 404 لمهمة برا النطاق (مفيش خلية في المصفوفة عليها لسه). (2) البحث والـOverview والتقارير والإشعارات والـLookupService (أسماء المستخدمين والسبرنتات في الفلاتر) لسه بتشوف مهام كل الفرق. (3) `OpenDecisionsTest` (خريطة الانتقالات) و`UploadLimitsTest` (الحد التراكمي وسقف الطلب) لسه incomplete في ملفات نور رغم إن الكود جاهز عندي (item5 وattachments)؛ لازم نور تفعّلهم.

## أول أمر لما نكمل
'@ }
)

$work = [ordered]@{}
$eols = @{}
$applied = 0; $skipped = 0; $i = 0
foreach ($e in $edits) {
    $i++
    $path = Join-Path (Get-Location) $e.File
    if (-not (Test-Path $path)) { Write-Host "STOPPED: file not found: $($e.File). Nothing was written."; exit 1 }
    if (-not $work.Contains($path)) {
        $raw = [System.IO.File]::ReadAllText($path, $utf8)
        $work[$path] = $raw
        $eols[$path] = $(if ($raw.Contains("`r`n")) { "`r`n" } else { "`n" })
    }
    $text = $work[$path]
    if ($e.Regex) {
        $rx = New-Object System.Text.RegularExpressions.Regex($e.Old, [System.Text.RegularExpressions.RegexOptions]::Multiline)
        $ms = $rx.Matches($text)
        if ($ms.Count -ne 1) { Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 regex match, found $($ms.Count). Nothing was written."; exit 1 }
        $m = $ms[0]
        $rep = $e.New
        for ($g = 1; $g -lt $m.Groups.Count; $g++) { $rep = $rep.Replace('{' + $g + '}', $m.Groups[$g].Value) }
        $rep = ConvertTo-Eol $rep $eols[$path]
        $out = $text.Substring(0, $m.Index) + $rep + $text.Substring($m.Index + $m.Length)
        if ($out -ceq $text) { $skipped++; Write-Host "  [$i] already applied: $($e.File)" } else { $work[$path] = $out; $applied++; Write-Host "  [$i] will apply:     $($e.File)" }
        continue
    }
    $old = ConvertTo-Eol $e.Old $eols[$path]
    $new = ConvertTo-Eol $e.New $eols[$path]
    if ((Get-Count $text $new) -eq 1) { $skipped++; Write-Host "  [$i] already applied: $($e.File)"; continue }
    $count = Get-Count $text $old
    if ($count -ne 1) { Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 match, found $count. Nothing was written."; exit 1 }
    $work[$path] = $text.Replace($old, $new)
    $applied++
    Write-Host "  [$i] will apply:     $($e.File)"
}

if ($DryRun) { Write-Host "DRY RUN: $applied edit(s) would be applied, $skipped already in place. Nothing was written."; exit 0 }
if ($applied -gt 0) { foreach ($path in $work.Keys) { [System.IO.File]::WriteAllText($path, $work[$path], $utf8) } }
Write-Host "OK: $applied edit(s) applied, $skipped already in place."
