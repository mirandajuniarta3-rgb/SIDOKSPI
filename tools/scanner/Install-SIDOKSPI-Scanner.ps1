# Install per-user auto-start on Windows. No elevated privileges or firewall changes.
[CmdletBinding()]
param([string]$AllowedOrigin = '')
$ErrorActionPreference = 'Stop'
if (-not $AllowedOrigin) {
    $AllowedOrigin = Read-Host 'Enter the exact SIDOKSPI website origin (e.g. http://sidokspi.test)'
}
$uri = [Uri]$AllowedOrigin
if (-not $uri.IsAbsoluteUri -or $uri.Scheme -notin @('http','https') -or $uri.AbsolutePath -ne '/' -or $uri.Query -or $uri.Fragment -or $uri.UserInfo) {
    throw 'Enter an HTTP or HTTPS origin without a path, query, or credentials.'
}
if ($uri.Scheme -eq 'http' -and $uri.Host -notmatch '^(localhost|127\.0\.0\.1|.+\.test)$') {
    throw 'Use HTTPS for the hosted website.'
}
$AllowedOrigin = $uri.GetLeftPart([UriPartial]::Authority)
$scriptPath = Join-Path $PSScriptRoot 'Start-SIDOKSPI-Scanner.ps1'
if (-not (Test-Path -LiteralPath $scriptPath -PathType Leaf)) { throw 'Scanner Bridge file not found.' }
# Check before installing, so an old bridge is not mistaken for the new one.
if (Get-NetTCPConnection -LocalPort 17863 -State Listen -ErrorAction SilentlyContinue) {
    throw 'A bridge is already running. Close its window (Ctrl+C), then run this installer again.'
}
$powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$arguments = '-NoProfile -STA -ExecutionPolicy Bypass -File "' + $scriptPath + '" -AllowedOrigin "' + $AllowedOrigin + '"'
$startup = [Environment]::GetFolderPath('Startup')
$shortcutPath = Join-Path $startup 'SIDOKSPI Scanner Bridge.lnk'
$wsh = New-Object -ComObject WScript.Shell
$shortcut = $wsh.CreateShortcut($shortcutPath)
$shortcut.TargetPath = $powershell
$shortcut.Arguments = $arguments
$shortcut.WorkingDirectory = $PSScriptRoot
$shortcut.WindowStyle = 7
$shortcut.Description = 'SIDOKSPI physical scanner bridge'
$shortcut.Save()
Start-Process -FilePath $powershell -ArgumentList $arguments -WindowStyle Minimized
Write-Host 'Scanner Bridge configured to start automatically when you sign in to Windows.' -ForegroundColor Green
Write-Host "Allowed website: $AllowedOrigin"
Write-Host 'Open SIDOKSPI and select Scan Berkas. No manual token is needed.'
Write-Host 'A local-network permission prompt may appear in the browser. Approve only your SIDOKSPI website.'
Write-Host 'If a connection fails, inspect the minimized Scanner Bridge window.'
