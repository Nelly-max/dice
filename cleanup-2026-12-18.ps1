# Smart Market website (smartmarket-claude): unused and copy files.
# Moves each file below into _to_delete\ (same folder layout), so nothing is lost until you empty it.
# Run from PowerShell:  powershell -ExecutionPolicy Bypass -File .\cleanup-2026-12-18.ps1
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$files = @(
    @('resources\views\CookingGas\order\order.blade.php', 'stub, nothing includes it'),
    @('resources\views\shop\feature-row.blade.php', 'marked "safe to delete", nothing includes it'),
    @('resources\views\FarmMarket\partials\info-bar.blade.php', 'nothing includes it'),
    @('resources\views\GlamRoom\partials\info-bar.blade.php', 'nothing includes it'),
    @('resources\views\LiquorHub\partials\info-bar.blade.php', 'nothing includes it'),
    @('resources\views\HomeMarket\partials\search.blade.php', 'copy of the gas search results, nothing includes it'),
    @('resources\views\FarmMarket\partials\search.blade.php', 'copy of the gas search results, nothing includes it'),
    @('resources\views\GlamRoom\partials\search.blade.php', 'copy of the gas search results, nothing includes it'),
    @('resources\views\LiquorHub\partials\search.blade.php', 'copy of the gas search results, nothing includes it'),
    @('resources\views\shop\item-unavailable.blade.php', 'the page now redirects instead'),
    @('resources\views\layouts\toast.blade.php', 'no page uses this layout'),
    @('resources\views\modals\hub.blade.php', 'nothing includes it'),
    @('resources\views\layouts\modal.blade.php', 'only used by modals/hub'),
    @('resources\views\partials\nav.blade.php', 'nothing includes it (each shop has its own nav)'),
    @('resources\js\auth.js', 'not in vite.config.js and not loaded by any page'),
    @('app\Providers\RouteServiceProvider.php', 'Laravel 12 does not load it (bootstrap/providers.php)'),
    @('app\Http\Middleware\VerifyCsrfToken.php', 'Laravel 12 uses validateCsrfTokens in bootstrap/app.php'),
    @('app\Events\DeliveryRequestCreated.php', 'never fired or listened to'),
    @('cleanup-unused.ps1', 'the earlier clean-up script, already run'),
    @('.phpunit.result.cache', 'test-run cache')
)
foreach ($f in $files) {
    $path = $f[0]
    if (Test-Path -LiteralPath $path) {
        $dest = Join-Path '_to_delete' $path
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $dest) | Out-Null
        Move-Item -LiteralPath $path -Destination $dest -Force
        Write-Host ('moved   ' + $path + '   (' + $f[1] + ')')
    } else {
        Write-Host ('skipped ' + $path + '   (already gone)')
    }
}
Write-Host ''
Write-Host 'Done. Check the app/site, then delete the _to_delete folder.'
