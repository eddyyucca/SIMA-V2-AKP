<#
.SYNOPSIS
  Mencopot SIMA Asset Agent: melapor ke server bahwa agent dicopot, lalu menghapus Scheduled Task. File agent
  (config.json, agent.log) TIDAK dihapus otomatis - hapus manual folder ini kalau memang ingin bersih total.
#>
param([string]$TaskName = 'SIMA Asset Agent')

$ErrorActionPreference = 'Stop'
# uninstall-report v11

# Laporan ke server (log peristiwa "di-uninstall"). Gagal/tanpa internet TIDAK menghalangi pencopotan; server tetap
# melihatnya sebagai agent yang berhenti lapor.
try {
    $cfgPath = Join-Path $PSScriptRoot 'config.json'
    if (Test-Path -LiteralPath $cfgPath) {
        $cfg = Get-Content -Raw -LiteralPath $cfgPath | ConvertFrom-Json
        $ver = $null
        $m = Select-String -Path (Join-Path $PSScriptRoot 'agent-update.ps1') -Pattern '^\$AgentVersion\s*=\s*(\d+)' -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($m) { $ver = [int]$m.Matches[0].Groups[1].Value }
        $payload = @{ type = 'uninstalled'; occurred_at = (Get-Date).ToString('o'); by = "$env:USERDOMAIN\$env:USERNAME"; hostname = $env:COMPUTERNAME }
        if ($ver) { $payload.agent_version = $ver }
        Invoke-RestMethod -Uri "$($cfg.simaUrl.TrimEnd('/'))/api/agent/v1/events" -Method Post `
            -Headers @{ Authorization = "Bearer $($cfg.token)" } `
            -Body ([Text.Encoding]::UTF8.GetBytes(($payload | ConvertTo-Json))) -ContentType 'application/json; charset=utf-8' -TimeoutSec 8 | Out-Null
    }
} catch {
    try { Add-Content -LiteralPath (Join-Path $PSScriptRoot 'agent.log') -Value ("{0:yyyy-MM-dd HH:mm:ss}  UNINSTALL tidak terlapor ke server: {1}" -f (Get-Date), $_.Exception.Message) -Encoding utf8 } catch { }
}

if (Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue) {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
    Write-Host "Task '$TaskName' dihapus." -ForegroundColor Green
} else {
    Write-Host "Task '$TaskName' tidak ditemukan (mungkin sudah dilepas)." -ForegroundColor Yellow
}
