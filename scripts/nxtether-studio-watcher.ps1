param(
    [Parameter(Mandatory = $true)]
    [string] $SourceFolder,

    [Parameter(Mandatory = $true)]
    [string] $DestinationFolder,

    [Parameter(Mandatory = $true)]
    [string] $Ko
)

$ErrorActionPreference = 'Stop'
$processNames = @('NXTether', 'NX Tether')
$imageExtensions = @('.jpg', '.jpeg', '.png', '.tif', '.tiff', '.nef', '.nrw', '.heic')

$source = (Resolve-Path -LiteralPath $SourceFolder).Path
$destination = [System.IO.Path]::GetFullPath($DestinationFolder)
$safeKo = ($Ko -replace '[<>:"/\\|?*]', '_').Trim().TrimEnd('.')

if ([string]::IsNullOrWhiteSpace($safeKo)) {
    throw 'Nomor KO tidak valid.'
}
if (-not (Test-Path -LiteralPath $destination)) {
    New-Item -ItemType Directory -Path $destination -Force | Out-Null
}

$koFolder = Join-Path $destination $safeKo
New-Item -ItemType Directory -Path $koFolder -Force | Out-Null
$seen = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::OrdinalIgnoreCase)

Write-Host "Memantau: $source"
Write-Host "Folder KO: $koFolder"
Write-Host 'Pemindahan hanya aktif ketika proses NX Tether berjalan. Tekan Ctrl+C untuk berhenti.'

while ($true) {
    $nxtetherRunning = $false
    foreach ($name in $processNames) {
        if (Get-Process -Name $name -ErrorAction SilentlyContinue) {
            $nxtetherRunning = $true
            break
        }
    }

    if ($nxtetherRunning) {
        Get-ChildItem -LiteralPath $source -File -ErrorAction SilentlyContinue |
            Where-Object { $imageExtensions -contains $_.Extension.ToLowerInvariant() } |
            ForEach-Object {
                $file = $_
                if ($seen.Contains($file.FullName)) { return }

                # NX Tether may still be writing the capture. Wait for its size and
                # last-write timestamp to remain unchanged before moving it.
                $first = Get-Item -LiteralPath $file.FullName -ErrorAction SilentlyContinue
                if (-not $first) { return }
                Start-Sleep -Milliseconds 700
                $second = Get-Item -LiteralPath $file.FullName -ErrorAction SilentlyContinue
                if (-not $second -or $first.Length -ne $second.Length -or $first.LastWriteTimeUtc -ne $second.LastWriteTimeUtc) { return }

                $target = Join-Path $koFolder $file.Name
                if (Test-Path -LiteralPath $target) {
                    $base = [System.IO.Path]::GetFileNameWithoutExtension($file.Name)
                    $ext = $file.Extension
                    $target = Join-Path $koFolder ("{0}_{1}{2}" -f $base, (Get-Date -Format 'yyyyMMdd_HHmmss_fff'), $ext)
                }

                try {
                    Move-Item -LiteralPath $file.FullName -Destination $target -ErrorAction Stop
                    [void] $seen.Add($file.FullName)
                    Write-Host ("{0} -> {1}" -f $file.Name, $target)
                } catch {
                    Write-Warning ("Belum bisa memindahkan {0}: {1}" -f $file.Name, $_.Exception.Message)
                }
            }
    }

    Start-Sleep -Seconds 1
}
