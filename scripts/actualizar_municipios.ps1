$ErrorActionPreference = 'Stop'

$destination = Join-Path $PSScriptRoot '..\app\Config\municipios'
New-Item -ItemType Directory -Path $destination -Force | Out-Null
$utf8 = New-Object System.Text.UTF8Encoding($false)

foreach ($number in 1..32) {
    $state = '{0:D2}' -f $number
    $url = "https://gaia.inegi.org.mx/wscatgeo/v2/mgem/$state"
    $response = Invoke-RestMethod -Uri $url -TimeoutSec 30
    $items = @()
    $codes = @{}

    foreach ($row in $response.datos) {
        $code = [string]$row.cvegeo
        $name = [string]$row.nomgeo
        if ($code -notmatch "^$state[0-9]{3}$" -or [string]::IsNullOrWhiteSpace($name) -or $codes.ContainsKey($code)) {
            throw "Catálogo inválido para la entidad $state."
        }
        $codes[$code] = $true
        $items += [ordered]@{ cvegeo = $code; nomgeo = $name }
    }

    if ($items.Count -eq 0) {
        throw "El catálogo de la entidad $state está vacío."
    }

    $json = ConvertTo-Json -InputObject ([ordered]@{ datos = $items }) -Depth 4 -Compress
    $path = Join-Path $destination "$state.json"
    [System.IO.File]::WriteAllText($path, $json, $utf8)
    Write-Output "$state`: $($items.Count) municipios"
}
