# SIDOKSPI local scanner bridge. Run in Windows PowerShell 5.1 (STA).
param(
    [string]$AllowedOrigin = '',
    [int]$Port = 17863
)
$ErrorActionPreference = 'Stop'
if ($Port -ne 17863) { throw 'The web client uses port 17863.' }
if (-not $AllowedOrigin) {
    $AllowedOrigin = Read-Host 'Enter the exact SIDOKSPI website origin, e.g. http://sidokspi.test (no path)'
}
$uri = [Uri]$AllowedOrigin
if (-not $uri.IsAbsoluteUri -or $uri.Scheme -notin @('http','https') -or $uri.AbsolutePath -ne '/' -or $uri.Query -or $uri.Fragment -or $uri.UserInfo) {
    throw 'Use an exact HTTP or HTTPS origin without a path, query, or credentials.'
}
$AllowedOrigin = $uri.GetLeftPart([UriPartial]::Authority)
if ($uri.Scheme -eq 'http' -and $uri.Host -notmatch '^(localhost|127\.0\.0\.1|.+\.test)$') {
    throw 'Use HTTPS for the hosted website. HTTP is only allowed for localhost or .test development.'
}
if ([Threading.Thread]::CurrentThread.GetApartmentState() -ne 'STA') {
    throw 'Run using Windows PowerShell: powershell.exe -STA -File .\tools\scanner\Start-SIDOKSPI-Scanner.ps1'
}
$tokenBytes = New-Object byte[] 24
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($tokenBytes); $rng.Dispose()
$token = [Convert]::ToBase64String($tokenBytes)
$listener = New-Object Net.HttpListener
$listener.Prefixes.Add("http://127.0.0.1:$Port/")

function Send-Json($response, $status, $data) {
    $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Json -InputObject $data -Depth 5 -Compress))
    $response.StatusCode = $status
    $response.ContentType = 'application/json; charset=utf-8'
    $response.ContentLength64 = $bytes.Length
    $response.OutputStream.Write($bytes, 0, $bytes.Length)
}
# Keep the HTTP bridge responsive after slow/failed WIA calls by terminating
# only the isolated worker on timeout, never the Windows WIA service.
$workerPath = Join-Path $PSScriptRoot 'Scanner-WIA-Worker.ps1'
if (-not (Test-Path -LiteralPath $workerPath -PathType Leaf)) { throw 'Scanner WIA worker missing. Reinstall the update.' }
function Invoke-WiaWorker([string]$operation, [string]$deviceId = '', [int]$dpi = 0, [int]$timeoutMs = 12000, $settings = $null) {
    $directory = Join-Path ([IO.Path]::GetTempPath()) ('sidokspi-wia-' + [guid]::NewGuid().ToString('N'))
    $process = $null
    [void](New-Item -ItemType Directory -Path $directory)
    try {
        $data = @{operation=$operation; deviceId=$deviceId; dpi=$dpi; settings=$settings}
        [IO.File]::WriteAllText((Join-Path $directory 'request.json'), (ConvertTo-Json -InputObject $data -Compress), (New-Object Text.UTF8Encoding($false)))
        $start = New-Object Diagnostics.ProcessStartInfo
        $start.FileName = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
        $start.Arguments = '-NoProfile -NonInteractive -STA -ExecutionPolicy Bypass -File "' + $workerPath + '" -WorkDirectory "' + $directory + '"'
        $start.UseShellExecute = $false
        $start.CreateNoWindow = $true
        $process = [Diagnostics.Process]::Start($start)
        if (-not $process.WaitForExit($timeoutMs)) {
            try { $process.Kill(); [void]$process.WaitForExit(2000) } catch {}
            throw 'Scanner tidak merespons dalam batas waktu. Periksa daya, kabel, Wi-Fi, atau driver.'
        }
        $resultPath = Join-Path $directory 'result.json'
        if ($process.ExitCode -ne 0 -or -not (Test-Path -LiteralPath $resultPath -PathType Leaf)) {
            throw 'Driver scanner tidak dapat dijalankan.'
        }
        $result = [IO.File]::ReadAllText($resultPath) | ConvertFrom-Json
        if (-not $result.ok) { throw ([string]$result.error) }
        if ($operation -eq 'scan') {
            return ,([IO.File]::ReadAllBytes((Join-Path $directory 'scan.jpg')))
        }
        return $result
    } finally {
        if ($null -ne $process) {
            if (-not $process.HasExited) { try { $process.Kill(); [void]$process.WaitForExit(2000) } catch {} }
            $process.Dispose()
        }
        # Only the unique private work directory generated for this request.
        if (Test-Path -LiteralPath $directory) { Remove-Item -LiteralPath $directory -Recurse -Force -ErrorAction SilentlyContinue }
    }
}

try {
    $listener.Start()
    Write-Host "SIDOKSPI Scanner Bridge active: http://127.0.0.1:$Port/" -ForegroundColor Green
    Write-Host "Allowed website: $AllowedOrigin"
    Write-Host "Automatic scanner connection ready." -ForegroundColor Cyan
    Write-Host 'Keep this window open or minimized. Ctrl+C stops the bridge.'
    while ($listener.IsListening) {
        $ctx = $listener.GetContext()
        $request = $ctx.Request; $response = $ctx.Response
        try {
            $response.Headers['Cache-Control'] = 'no-store'
            $response.Headers['X-Content-Type-Options'] = 'nosniff'
            # Only loopback and the configured exact web origin. No wildcard CORS.
            if (-not [Net.IPAddress]::IsLoopback($request.RemoteEndPoint.Address) -or $request.Headers['Origin'] -cne $AllowedOrigin) {
                Send-Json $response 403 @{error='Origin not authorized.'}; continue
            }
            $response.Headers['Access-Control-Allow-Origin'] = $AllowedOrigin
            $response.Headers['Vary'] = 'Origin'
            if ($request.HttpMethod -eq 'OPTIONS') {
                $response.Headers['Access-Control-Allow-Methods'] = 'POST, OPTIONS'
                $response.Headers['Access-Control-Allow-Headers'] = 'Content-Type, X-SIDOKSPI-Token, X-SIDOKSPI-Client'
                $response.Headers['Access-Control-Allow-Private-Network'] = 'true'
                $response.StatusCode = 204; $response.ContentLength64 = 0; continue
            }
            # Non-simple request header prevents cross-origin HTML form submissions.
            # Only the explicitly approved browser origin can negotiate a session.
            if ($request.HttpMethod -ne 'POST' -or $request.Headers['X-SIDOKSPI-Client'] -cne 'scanner-v3') {
                Send-Json $response 403 @{error='Request not authorized.'}; continue
            }
            if ($request.Url.AbsolutePath -ne '/session' -and $request.Headers['X-SIDOKSPI-Token'] -cne $token) {
                Send-Json $response 403 @{error='Session expired. Reconnect the scanner.'}; continue
            }
            if ($request.ContentLength64 -lt 0 -or $request.ContentLength64 -gt 16384 -or $request.ContentType -notlike 'application/json*') {
                Send-Json $response 400 @{error='Invalid request.'}; continue
            }
            $reader = [IO.StreamReader]::new($request.InputStream,[Text.Encoding]::UTF8)
            try { $body = $reader.ReadToEnd() | ConvertFrom-Json } finally { $reader.Dispose() }
            switch ($request.Url.AbsolutePath) {
                '/session' { Send-Json $response 200 @{token=$token; probeSupported=$true; capabilityVersion=2}; break }
                '/devices' {
                    $result = Invoke-WiaWorker -operation 'devices' -timeoutMs 8000
                    Send-Json $response 200 @{devices=@($result.devices)}
                    break
                }
                '/probe' {
                    $result = Invoke-WiaWorker -operation 'probe' -deviceId ([string]$body.deviceId) -timeoutMs 12000
                    Send-Json $response 200 @{ready=$result.ready; capabilities=$result.capabilities}
                    break
                }
                '/scan' {
                    [byte[]]$bytes = Invoke-WiaWorker -operation 'scan' -deviceId ([string]$body.deviceId) -dpi ([int]$body.dpi) -timeoutMs 90000 -settings $body.settings
                    $response.StatusCode = 200; $response.ContentType = 'image/jpeg'
                    $response.ContentLength64 = $bytes.Length
                    $response.OutputStream.Write($bytes,0,$bytes.Length)
                    break
                }
                default { Send-Json $response 404 @{error='Unknown endpoint.'} }
            }
        } catch {
            try { Send-Json $response 500 @{error=('Scanner operation failed: ' + $_.Exception.Message)} } catch {}
        } finally { $response.Close() }
    }
} finally {
    $listener.Close()
}
