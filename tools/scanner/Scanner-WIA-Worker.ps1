# Isolated Windows WIA operation. Only invoked by the local bridge.
param(
    [Parameter(Mandatory=$true)][string]$WorkDirectory
)
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$request = [IO.File]::ReadAllText((Join-Path $WorkDirectory 'request.json')) | ConvertFrom-Json
Add-Type -AssemblyName System.Drawing
function Release-Com($value) {
    if ($null -ne $value -and [Runtime.InteropServices.Marshal]::IsComObject($value)) {
        [void][Runtime.InteropServices.Marshal]::ReleaseComObject($value)
    }
}
function Get-ScannerDevices {
    $manager = New-Object -ComObject WIA.DeviceManager
    try {
        $list = @()
        foreach ($info in $manager.DeviceInfos) {
            if ([int]$info.Type -eq 1) {
                $list += @{id = [string]$info.DeviceID; name = [string]$info.Properties.Item('Name').Value}
            }
            Release-Com $info
        }
        return ,$list
    } finally { Release-Com $manager }
}
# WIA_DPA_CONNECT_STATUS (1027) is optional. Honor explicit offline reports;
# some drivers do not expose it, so still require an opened scan item.
function Assert-WiaConnection($device) {
    foreach ($property in $device.Properties) {
        try {
            if ([int]$property.PropertyID -eq 1027) {
                if ([int]$property.Value -ne 1) { throw 'Driver WIA melaporkan scanner tidak terhubung.' }
                return
            }
        } finally { Release-Com $property }
    }
}
# Properties.Item expects a position or a name, NOT a WIA property ID.
# Enumerate the collection and compare PropertyID instead.
function Find-WiaProperty($owner, [int]$propertyId) {
    foreach ($property in $owner.Properties) {
        if ([int]$property.PropertyID -eq $propertyId) { return ,$property }
        Release-Com $property
    }
    return $null
}

function Find-ScanItem($items, [int]$depth = 0) {
    if ($depth -gt 4 -or $null -eq $items) { return $null }
    foreach ($candidate in $items) {
        $horizontal = $vertical = $child = $children = $null
        $keep = $false
        try {
            $horizontal = Find-WiaProperty $candidate 6147
            $vertical = Find-WiaProperty $candidate 6148
            if ($null -ne $horizontal -and $null -ne $vertical) {
                $keep = $true
                return ,$candidate
            }
            # A WIA tree may contain feeder/flatbed child items or an auto item.
            $children = $candidate.Items
            $child = Find-ScanItem $children ($depth + 1)
            if ($null -ne $child) { return ,$child }
        } finally {
            Release-Com $horizontal
            Release-Com $vertical
            Release-Com $children
            if (-not $keep) { Release-Com $candidate }
        }
    }
    return $null
}

function Get-ScanItem($device) {
    $items = $device.Items
    try {
        $item = Find-ScanItem $items
        if ($null -eq $item) {
            throw 'Scanner WIA merespons, tetapi tidak ditemukan item scan dengan properti resolusi horizontal dan vertikal.'
        }
        return ,$item
    } finally { Release-Com $items }
}

# Discover actual driver capabilities; unsupported/read-only properties stay default.
function Read-WiaCapability($owner, [int]$id) {
    $property = Find-WiaProperty $owner $id
    if ($null -eq $property) { return $null }
    $cap = $null
    try {
        $current = [int]$property.Value
        $cap = @{current=$current; kind='fixed'; values=@($current)}
        if (-not $property.IsReadOnly) {
            if ([int]$property.SubType -eq 2) {
                $vector = $property.SubTypeValues
                try {
                    $values = @()
                    for ($i = 1; $i -le [int]$vector.Count; $i++) { $values += [int]$vector.Item($i) }
                } finally { Release-Com $vector }
                if ($values.Count -gt 0) { $cap.kind='list'; $cap.values=$values }
            } elseif ([int]$property.SubType -eq 1) {
                $step = [int]$property.SubTypeStep
                if ($step -gt 0) {
                    $cap.kind='range'; $cap.min=[int]$property.SubTypeMin
                    $cap.max=[int]$property.SubTypeMax; $cap.step=$step
                }
            }
        }
        # WIA reports its nominal/default setting for list and range properties.
        if ($cap.kind -eq 'range' -or $cap.kind -eq 'list') {
            try {
                $nominal = [int]$property.SubTypeDefault
                if (Test-CapabilityValue $cap $nominal) { $cap['default'] = $nominal }
            } catch { } # Older drivers may omit default metadata; retain current value.
        }
        return $cap
    } catch {
        # Preserve the reported current value if range/list metadata is absent.
        if ($null -ne $cap) { return @{current=$current;kind='fixed';values=@($current)} }
        return $null
    } finally { Release-Com $property }
}
function Test-CapabilityValue($cap, [int]$value) {
    if ($null -eq $cap) { return $false }
    if ($cap.kind -eq 'range') {
        return ($value -ge $cap.min -and $value -le $cap.max -and (($value-$cap.min) % $cap.step) -eq 0)
    }
    return ($cap.values -contains $value)
}
# Standard physical dimensions in millimeters. F4 is explicitly 210 x 330 mm.
$script:ExtentPaperSizes = @{
    '0'=@(210,297); '1'=@(215.9,279.4); '3'=@(215.9,355.6)
    '10'=@(297,420); '11'=@(148,210); '12'=@(105,148)
    '21'=@(250,353); '22'=@(176,250); '23'=@(125,176); 'f4'=@(210,330)
}
function Get-ExtentValue($cap,[double]$mm,[int]$dpi) {
    if ($null -eq $cap -or $dpi -lt 1 -or $cap.kind -eq 'fixed') { return $null }
    $pixels = $mm * $dpi / 25.4
    if ($cap.kind -eq 'range') {
        $value = [int]($cap.min + [Math]::Round(($pixels-$cap.min)/$cap.step)*$cap.step)
    } elseif ($cap.kind -eq 'list') {
        $value = $cap.values | Sort-Object { [Math]::Abs($_-$pixels) } | Select-Object -First 1
    } else { return $null }
    # Permit at most one mm of driver rounding; never advertise unsupported sizes.
    if ($null -eq $value -or [Math]::Abs($value-$pixels) -gt ($dpi/25.4) -or -not (Test-CapabilityValue $cap $value)) { return $null }
    return [int]$value
}
function Get-ExtentPapers($item,[int]$xdpi,[int]$ydpi) {
    $x=Read-WiaCapability $item 6151
    $y=Read-WiaCapability $item 6152
    foreach ($code in $script:ExtentPaperSizes.Keys) {
        $size=$script:ExtentPaperSizes[$code]
        if ($null -ne (Get-ExtentValue $x $size[0] $xdpi) -and $null -ne (Get-ExtentValue $y $size[1] $ydpi)) { $code }
    }
}
function Set-ExtentPaper($item,[string]$code,[int]$dpi) {
    if (-not $script:ExtentPaperSizes.ContainsKey($code)) { throw 'Ukuran area scan tidak dikenal.' }
    $size=$script:ExtentPaperSizes[$code]
    $x=Get-ExtentValue (Read-WiaCapability $item 6151) $size[0] $dpi
    $y=Get-ExtentValue (Read-WiaCapability $item 6152) $size[1] $dpi
    if ($null -eq $x -or $null -eq $y) { throw 'Ukuran kertas tidak didukung pada resolusi ini. Pilih ukuran atau resolusi lain.' }
    # Keep the driver's existing origin/alignment. revalidate after each setting.
    Set-WiaSetting $item 6151 $x 'Lebar area scan'
    Set-WiaSetting $item 6152 $y 'Panjang area scan'
    $finalX=Read-WiaCapability $item 6151; $finalY=Read-WiaCapability $item 6152
    if ($null -eq $finalX -or $null -eq $finalY -or $finalX.current -ne $x -or $finalY.current -ne $y) {
        throw 'Driver mengubah area scan. Pilih ukuran kertas lain.'
    }
}
function Get-ScannerCapabilities($item) {
    $x = Read-WiaCapability $item 6147
    $y = Read-WiaCapability $item 6148
    if ($null -eq $x -or $null -eq $y) { throw 'Driver tidak melaporkan resolusi.' }
    # Keep reasonable resolutions for web uploads, including the current value.
    $candidates = @(75,100,150,200,240,300,400,600,$x.current) + @($x.values)
    $dpi = @($candidates | Where-Object { $_ -gt 0 -and $_ -le 600 -and (Test-CapabilityValue $x $_) -and (Test-CapabilityValue $y $_) } | Sort-Object -Unique)
    if ($dpi.Count -eq 0) { throw 'Tidak ada resolusi bersama yang didukung untuk SIDOKSPI (maksimal 600 DPI).' }
    return @{
        dpi=$dpi; currentDpi=$x.current
        color=(Read-WiaCapability $item 4103)
        paper=(Read-WiaCapability $item 3097)
        extentPapers=@(Get-ExtentPapers $item $x.current $y.current)
        brightness=(Read-WiaCapability $item 6154)
        contrast=(Read-WiaCapability $item 6155)
        deskew=(Read-WiaCapability $item 3107)
    }
}
function Set-WiaSetting($item, [int]$id, [int]$value, [string]$label) {
    $cap = Read-WiaCapability $item $id
    if (-not (Test-CapabilityValue $cap $value)) { throw "$label tidak didukung driver untuk konfigurasi ini." }
    $property = Find-WiaProperty $item $id
    try {
        if ([int]$property.Value -ne $value) { $property.Value = $value }
        if ([int]$property.Value -ne $value) { throw "Driver tidak menerapkan $label." }
    } finally { Release-Com $property }
}

function Scan-Page([string]$deviceId, [int]$dpi, $settings) {
    if ([string]::IsNullOrWhiteSpace($deviceId) -or $dpi -lt 1 -or $dpi -gt 600) { throw 'Invalid scanner or resolution.' }
    $manager = $device = $item = $image = $info = $horizontal = $vertical = $null
    $inputStream = $sourceImage = $rgb = $graphics = $outputStream = $encoderParams = $quality = $null
    $tempPath = Join-Path $WorkDirectory "raw.jpg"
    try {
        $manager = New-Object -ComObject WIA.DeviceManager
        foreach ($candidate in $manager.DeviceInfos) {
            if ([int]$candidate.Type -eq 1 -and [string]$candidate.DeviceID -ceq $deviceId) { $info = $candidate; break }
            Release-Com $candidate
        }
        if ($null -eq $info) { throw 'Scanner is no longer connected.' }
        $device = $info.Connect()
        Assert-WiaConnection $device
        $item = Get-ScanItem $device
        # Settings can interact; re-read each capability on this live item.
        if ($null -ne $settings) {
            if ($null -ne $settings.color) { Set-WiaSetting $item 4103 ([int]$settings.color) 'Mode warna' }
        }
        Set-WiaSetting $item 6147 $dpi 'Resolusi horizontal'
        Set-WiaSetting $item 6148 $dpi 'Resolusi vertikal'
        if ($null -ne $settings) {
            if ($null -ne $settings.brightness) { Set-WiaSetting $item 6154 ([int]$settings.brightness) 'Kecerahan' }
            if ($null -ne $settings.contrast) { Set-WiaSetting $item 6155 ([int]$settings.contrast) 'Kontras' }
            if ($null -ne $settings.deskew) { Set-WiaSetting $item 3107 ([int]$settings.deskew) 'Pelurusan otomatis' }
        }
        # This API returns one image only: request one page where feeder exposes this property.
        # Refuse a known duplex/back-only setting instead of silently dropping a side.
        foreach ($owner in @($item,$device)) {
            $handling = Find-WiaProperty $owner 3088
            if ($null -ne $handling) {
                try {
                    if (([int]$handling.Value -band 0x44) -ne 0) {
                        throw 'Driver masih dalam mode duplex atau sisi belakang saja. Pilih simplex pada pengaturan scanner sebelum memindai manual.'
                    }
                } finally { Release-Com $handling }
            }
        }
        $pageCap = Read-WiaCapability $item 3096
        if ($null -ne $pageCap) { Set-WiaSetting $item 3096 1 'Satu halaman per pemindaian' }
        if ($null -ne $settings) {
            if ($null -ne $settings.paperExtent) { Set-ExtentPaper $item ([string]$settings.paperExtent) $dpi }
            elseif ($null -ne $settings.paper) { Set-WiaSetting $item 3097 ([int]$settings.paper) 'Ukuran kertas' }
        }
        $horizontal = Find-WiaProperty $item 6147
        $vertical = Find-WiaProperty $item 6148
        if ([int]$horizontal.Value -ne $dpi -or [int]$vertical.Value -ne $dpi) { throw 'Driver mengubah resolusi. Pilih pengaturan lain.' }
        # Use only an advertised format, no automatic repeat of a physical scan.
        $jpeg = '{B96B3CAE-0728-11D3-9D7B-0000F81EF32E}'
        $bmp = '{B96B3CAB-0728-11D3-9D7B-0000F81EF32E}'
        $formats = @($item.Formats | ForEach-Object { [string]$_ })
        if ($formats -contains $jpeg) {
            $image = $item.Transfer($jpeg)
        } elseif ($formats -contains $bmp) {
            $tempPath = Join-Path $WorkDirectory 'raw.bmp'
            $image = $item.Transfer($bmp)
        } else {
            throw 'Scanner tidak menawarkan format JPEG atau BMP pada item WIA.'
        }
        $image.SaveFile($tempPath)
        # Re-encode as 24-bit RGB JPEG to match the PDF image format.
        $inputStream = [IO.File]::OpenRead($tempPath)
        $sourceImage = [Drawing.Image]::FromStream($inputStream)
        $rgb = [Drawing.Bitmap]::new($sourceImage.Width,$sourceImage.Height,[Drawing.Imaging.PixelFormat]::Format24bppRgb)
        $graphics = [Drawing.Graphics]::FromImage($rgb)
        $graphics.Clear([Drawing.Color]::White)
        $graphics.DrawImage($sourceImage,0,0,$rgb.Width,$rgb.Height)
        $outputStream = New-Object IO.MemoryStream
        $codec = [Drawing.Imaging.ImageCodecInfo]::GetImageEncoders() | Where-Object MimeType -eq 'image/jpeg' | Select-Object -First 1
        $encoderParams = [Drawing.Imaging.EncoderParameters]::new(1)
        $quality = [Drawing.Imaging.EncoderParameter]::new([Drawing.Imaging.Encoder]::Quality,[long]85)
        $encoderParams.Param[0] = $quality
        $rgb.Save($outputStream,$codec,$encoderParams)
        return ,$outputStream.ToArray()
    } finally {
        foreach ($obj in @($graphics,$rgb,$sourceImage,$inputStream,$outputStream,$encoderParams)) {
            if ($null -ne $obj) { $obj.Dispose() }
        }
        foreach ($obj in @($image,$horizontal,$vertical,$item,$device,$info,$manager)) { Release-Com $obj }
        if (Test-Path -LiteralPath $tempPath) { Remove-Item -LiteralPath $tempPath -Force }
    }
}

function Test-ScannerDevice([string]$deviceId) {
    if ([string]::IsNullOrWhiteSpace($deviceId)) { throw 'Pilih scanner terlebih dahulu.' }
    $manager = $info = $device = $item = $horizontal = $vertical = $null
    try {
        $manager = New-Object -ComObject WIA.DeviceManager
        foreach ($candidate in $manager.DeviceInfos) {
            if ([int]$candidate.Type -eq 1 -and [string]$candidate.DeviceID -ceq $deviceId) {
                $info = $candidate; break
            }
            Release-Com $candidate
        }
        if ($null -eq $info) { throw 'Scanner tidak lagi terdaftar di Windows.' }
        # Open the WIA device and its scan item. Never start a scan during a probe.
        $device = $info.Connect()
        if ($null -eq $device) { throw 'Driver tidak mengembalikan koneksi scanner.' }
        Assert-WiaConnection $device
        $item = Get-ScanItem $device
        if ($null -ne $settings) {
            if ($null -ne $settings.paperExtent) { Set-ExtentPaper $item ([string]$settings.paperExtent) $dpi }
            elseif ($null -ne $settings.paper) { Set-WiaSetting $item 3097 ([int]$settings.paper) 'Ukuran kertas' }
        }
        $horizontal = Find-WiaProperty $item 6147
        $vertical = Find-WiaProperty $item 6148
        if ($null -eq $horizontal -or $null -eq $vertical) { throw 'Properti DPI tidak tersedia pada item scanner.' }
        if ([int]$horizontal.Value -le 0 -or [int]$vertical.Value -le 0) {
            throw 'Scanner tidak mengembalikan resolusi yang valid.'
        }
        return @{ready=$true; capabilities=(Get-ScannerCapabilities $item)}
    } finally {
        foreach ($obj in @($vertical,$horizontal,$item,$device,$info,$manager)) { Release-Com $obj }
    }
}

try {
    switch ($request.operation) {
        'devices' {
            $devices = Get-ScannerDevices
            $result = @{ok=$true; devices=@($devices)}
        }
        'probe' {
            $probe = Test-ScannerDevice ([string]$request.deviceId)
            $result = @{ok=$true; ready=$probe.ready; capabilities=$probe.capabilities}
        }
        'scan' {
            [byte[]]$bytes = Scan-Page ([string]$request.deviceId) ([int]$request.dpi) $request.settings
            [IO.File]::WriteAllBytes((Join-Path $WorkDirectory 'scan.jpg'), $bytes)
            $result = @{ok=$true}
        }
        default { throw 'Invalid scanner operation.' }
    }
} catch {
    $result = @{ok=$false; error=('[' + $request.operation + '] ' + $_.Exception.Message)}
}
[IO.File]::WriteAllText((Join-Path $WorkDirectory 'result.json'), (ConvertTo-Json -InputObject $result -Depth 5 -Compress), $utf8)
