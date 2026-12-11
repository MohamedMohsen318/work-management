# apply-sprints-b7b.ps1  (سهير - السبرنتات - بند 7، الدفعة التانية)
# يعدّل StoreSprintRequest و UpdateSprintRequest بس. كل تعديل لازم يطابق مرة واحدة بالظبط، وإلا مفيش أي كتابة.
# التشغيل من جذر المشروع:  powershell -ExecutionPolicy Bypass -File .\apply-sprints-b7b.ps1
param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'

$store = 'app\Http\Requests\StoreSprintRequest.php'
$update = 'app\Http\Requests\UpdateSprintRequest.php'

$afterMethod = @'
    /** Dates of an open sprint must not overlap another open sprint of the same team (itself excluded). */
    public function after(): array
    {
        return [function ($validator): void {
            $sprint = $this->route('sprint');

            if ($sprint->status->isClosed() || $validator->errors()->hasAny(['start_date', 'end_date'])) {
                return;
            }

            // Dates the sprint already has are not re-checked, so a legacy overlap never blocks an unrelated edit.
            if ($sprint->start_date->toDateString() === $this->input('start_date') && $sprint->end_date->toDateString() === $this->input('end_date')) {
                return;
            }

            $overlap = Sprint::query()
                ->where('team_id', $sprint->team_id)
                ->whereKeyNot($sprint->getKey())
                ->acceptingTasks()
                ->where('start_date', '<=', $this->input('end_date'))
                ->where('end_date', '>=', $this->input('start_date'))
                ->exists();

            if ($overlap) {
                $validator->errors()->add('start_date', __('requests.sprint')['start_date.overlap']);
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
'@

$edits = @(
    @{ Path = $store; Old = @'
->where('team_id', $this->input('team_id'))->whereNull('deleted_at')],
'@; New = @'
->where('team_id', $this->input('team_id'))],
'@ },
    @{ Path = $store; Old = @'
'start_date' => ['required', 'date'],
'@; New = @'
'start_date' => ['required', 'date_format:Y-m-d'],
'@ },
    @{ Path = $store; Old = @'
'end_date' => ['required', 'date', 'after_or_equal:start_date'],
'@; New = @'
'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
'@ },
    @{ Path = $update; Old = @'
->where('team_id', $sprint->team_id)->ignore($sprint->id)->whereNull('deleted_at')],
'@; New = @'
->where('team_id', $sprint->team_id)->ignore($sprint->id)],
'@ },
    @{ Path = $update; Old = @'
'start_date' => ['required', 'date'],
'@; New = @'
'start_date' => ['required', 'date_format:Y-m-d'],
'@ },
    @{ Path = $update; Old = @'
'end_date' => ['required', 'date', 'after_or_equal:start_date'],
'@; New = @'
'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
'@ },
    @{ Path = $update; Old = @'
use Illuminate\Foundation\Http\FormRequest;
'@; New = @'
use App\Models\Sprint;
use Illuminate\Foundation\Http\FormRequest;
'@ },
    @{ Path = $update; Old = @'
    /** @return array<string, string> */
    public function messages(): array
'@; New = $afterMethod }
)

$files = [ordered]@{}

foreach ($e in $edits) {
    if (-not $files.Contains($e.Path)) {
        $full = Join-Path $Root $e.Path
        if (-not (Test-Path -LiteralPath $full)) { Write-Host "ملف مش موجود: $($e.Path)" -ForegroundColor Red; exit 1 }

        $bytes = [System.IO.File]::ReadAllBytes($full)
        $hasBom = ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF)
        $text = [System.Text.Encoding]::UTF8.GetString($bytes)
        if ($hasBom) { $text = $text.Substring(1) }
        $files[$e.Path] = @{ Full = $full; Text = $text; Bom = $hasBom }
    }

    $f = $files[$e.Path]
    $nl = if ($f.Text.Contains("`r`n")) { "`r`n" } else { "`n" }
    $old = ($e.Old.TrimEnd("`r", "`n")) -replace "`r?`n", $nl
    $new = ($e.New.TrimEnd("`r", "`n")) -replace "`r?`n", $nl

    $count = ([regex]::Matches($f.Text, [regex]::Escape($old))).Count
    if ($count -ne 1) {
        Write-Host "تعديل في $($e.Path) طابق $count مرة (المطلوب مرة واحدة): $($old.Split("`n")[0].Trim())" -ForegroundColor Red
        Write-Host 'مفيش أي كتابة.' -ForegroundColor Red
        exit 1
    }

    $f.Text = $f.Text.Replace($old, $new)
}

foreach ($path in $files.Keys) {
    $f = $files[$path]
    [System.IO.File]::WriteAllText($f.Full, $f.Text, (New-Object System.Text.UTF8Encoding($f.Bom)))
    Write-Host "اتعدّل: $path" -ForegroundColor Green
}
