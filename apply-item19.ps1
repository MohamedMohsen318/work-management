# apply-item19.ps1 - rich text editor: targeted edits to existing files (new files come from the zip).
# Run from the project root (the folder that contains "artisan").
# Every edit is checked first (each must match exactly once); nothing is written unless ALL of them match.
$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
if (-not (Test-Path -LiteralPath (Join-Path $root 'artisan'))) { throw 'Run this from the project root (the folder that contains artisan).' }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$files = @{}

function Edit-File {
    param([string]$Path, [string]$Old, [string]$New, [switch]$Regex)
    if (-not $files.ContainsKey($Path)) {
        $full = Join-Path $root $Path
        if (-not (Test-Path -LiteralPath $full)) { throw "Missing file: $Path" }
        $files[$Path] = [IO.File]::ReadAllText($full)
    }
    $text = $files[$Path]
    if ($text.Contains("`r`n")) {
        $Old = $Old.Replace("`r`n", "`n").Replace("`n", "`r`n")
        $New = $New.Replace("`r`n", "`n").Replace("`n", "`r`n")
    }
    if ($Regex) {
        $count = [regex]::Matches($text, $Old).Count
    } else {
        $count = 0; $i = 0
        while (($i = $text.IndexOf($Old, $i, [StringComparison]::Ordinal)) -ge 0) { $count++; $i += $Old.Length }
    }
    if ($count -ne 1) { throw "${Path}: expected exactly 1 match, found $count for: $Old" }
    if ($Regex) {
        $replacement = $New
        $block = { param($m) $replacement }.GetNewClosure()
        $text = [regex]::Replace($text, $Old, [System.Text.RegularExpressions.MatchEvaluator]$block)
    } else {
        $text = $text.Replace($Old, $New)
    }
    $files[$Path] = $text
    Write-Host "ok  $Path"
}

Edit-File -Path 'app/Http/Requests/StoreTicketRequest.php' -Old @'
use App\Models\Ticket;
'@ -New @'
use App\Models\Ticket;
use App\Support\RichText;
'@

Edit-File -Path 'app/Http/Requests/StoreTicketRequest.php' -Old @'
'needs_tech' => $this->boolean('needs_tech'),
'@ -New @'
'needs_tech' => $this->boolean('needs_tech'),
            'description' => RichText::sanitizeInput($this->input('description')),
'@

Edit-File -Path 'app/Http/Requests/UpdateTicketRequest.php' -Old @'
use App\Enums\Priority;
'@ -New @'
use App\Enums\Priority;
use App\Support\RichText;
'@

Edit-File -Path 'app/Http/Requests/UpdateTicketRequest.php' -Old @'
if ($this->has('context')) {
'@ -New @'
if ($this->has('description')) {
            $this->merge(['description' => RichText::sanitizeInput($this->input('description'))]);
        }

        if ($this->has('context')) {
'@

Edit-File -Path 'app/Services/TicketService.php' -Old @'
use App\Models\User;
'@ -New @'
use App\Models\User;
use App\Support\RichText;
'@

Edit-File -Path 'app/Services/TicketService.php' -Old @'
'description' => $data['description'],
'@ -New @'
'description' => RichText::sanitize($data['description']) ?? '',
'@

Edit-File -Path 'app/Services/TicketService.php' -Old @'
$locked->fill(Arr::only($data, ['title', 'description', 'team_id', 'category_id', 'priority', 'due_date', 'needs_tech', 'context']))->save();
'@ -New @'
            if (array_key_exists('description', $data)) {
                $data['description'] = RichText::sanitize($data['description']) ?? '';
            }

            $locked->fill(Arr::only($data, ['title', 'description', 'team_id', 'category_id', 'priority', 'due_date', 'needs_tech', 'context']))->save();
'@

Edit-File -Path 'app/Http/Requests/StoreTaskRequest.php' -Old @'
use App\Models\Task;
'@ -New @'
use App\Models\Task;
use App\Support\RichText;
'@

Edit-File -Path 'app/Http/Requests/StoreTaskRequest.php' -Old @'
'sprint_id' => $this->input('sprint_id') ?: null,
'@ -New @'
'sprint_id' => $this->input('sprint_id') ?: null,
            'description' => RichText::sanitizeInput($this->input('description')),
'@

Edit-File -Path 'app/Http/Requests/UpdateTaskRequest.php' -Old @'
use App\Enums\TaskStatus;
'@ -New @'
use App\Enums\TaskStatus;
use App\Support\RichText;
'@

Edit-File -Path 'app/Http/Requests/UpdateTaskRequest.php' -Old @'
$this->merge(['sprint_id' => $this->input('sprint_id') ?: null]);
'@ -New @'
$this->merge(['sprint_id' => $this->input('sprint_id') ?: null]);

        if ($this->has('description')) {
            $this->merge(['description' => RichText::sanitizeInput($this->input('description'))]);
        }
'@

Edit-File -Path 'app/Services/TaskService.php' -Old @'
use App\Models\User;
'@ -New @'
use App\Models\User;
use App\Support\RichText;
'@

Edit-File -Path 'app/Services/TaskService.php' -Old @'
'description' => $data['description'] ?? null,
'@ -New @'
'description' => RichText::sanitize($data['description'] ?? null),
'@

Edit-File -Path 'app/Services/TaskService.php' -Old @'
$locked->fill(Arr::only($data, ['title', 'description', 'priority', 'due_date', 'team_id']));
'@ -New @'
if (array_key_exists('description', $data)) {
                $data['description'] = RichText::sanitize($data['description']);
            }

            $locked->fill(Arr::only($data, ['title', 'description', 'priority', 'due_date', 'team_id']));
'@

Edit-File -Path 'resources/views/tickets/create.blade.php' -Old @'
<textarea id="description" name="description" rows="9" class="input @error('description') input-error @enderror">{{ old('description') }}</textarea>
'@ -New @'
<x-rich-editor name="description" :value="old('description')" :invalid="$errors->has('description')" rows="9" />
'@

Edit-File -Path 'resources/views/tickets/show.blade.php' -Regex -Old @'
<p class="text-sm leading-relaxed whitespace-pre-line">\s*\{\{ \$ticket->description \}\}\s*</p>
'@ -New @'
<x-rich-text class="text-sm leading-relaxed" :value="$ticket->description" />
'@

Edit-File -Path 'resources/views/tickets/show.blade.php' -Regex -Old @'
<textarea\s+name="description"\s+id="description"\s+rows="5"\s+class="input @error\('description'\) input-error @enderror"\s*>\{\{ old\('description', \$ticket->description\) \}\}</textarea>
'@ -New @'
<x-rich-editor name="description" :value="old('description', $ticket->description)" :invalid="$errors->has('description')" rows="5" />
'@

Edit-File -Path 'resources/views/tasks/create.blade.php' -Old @'
<textarea id="description" name="description" rows="6" class="input">{{ old('description') }}</textarea>
'@ -New @'
<x-rich-editor name="description" :value="old('description')" :invalid="$errors->has('description')" rows="6" />
'@

Edit-File -Path 'resources/views/tasks/show.blade.php' -Regex -Old @'
<p class="text-sm whitespace-pre-line">\{\{ \$task->description \?: '[^']*' \}\}</p>
'@ -New @'
<x-rich-text class="text-sm" :value="$task->description" />
'@

Edit-File -Path 'resources/js/app.js' -Old @'
import './charts';
'@ -New @'
import './charts';
import './rich-editor';
'@

foreach ($path in $files.Keys) { [IO.File]::WriteAllText((Join-Path $root $path), $files[$path], $utf8) }
Write-Host ''
Write-Host "Done: $($files.Count) files edited. Next: composer require symfony/html-sanitizer:^7.1, then the npm commands."
