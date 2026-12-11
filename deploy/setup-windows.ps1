<#
.SYNOPSIS
    One-click Windows Server / Laragon setup for BPI-IPMS background scheduler & email queue worker.

.DESCRIPTION
    Registers two Windows Scheduled Tasks:
      1. BPI-IPMS-Scheduler   (runs `php artisan schedule:run` every 1 minute)
      2. BPI-IPMS-QueueWorker (starts `php artisan queue:work database ...` at system startup and restarts on failure)

.PARAMETER PhpPath
    Optional full path to php.exe. Auto-detected from PATH if omitted.

.PARAMETER Uninstall
    Removes both BPI-IPMS scheduled tasks cleanly.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\deploy\setup-windows.ps1
#>
[CmdletBinding()]
param(
    [string]$PhpPath = '',
    [switch]$Uninstall
)

$ErrorActionPreference = 'Stop'
$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$SchedulerTaskName = 'BPI-IPMS-Scheduler'
$WorkerTaskName = 'BPI-IPMS-QueueWorker'

if ($Uninstall) {
    foreach ($taskName in @($SchedulerTaskName, $WorkerTaskName)) {
        if (Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue) {
            Stop-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
            Unregister-ScheduledTask -TaskName $taskName -Confirm:$false
            Write-Host "Removed scheduled task: $taskName" -ForegroundColor Yellow
        } else {
            Write-Host "Task not found (skipped): $taskName" -ForegroundColor DarkGray
        }
    }
    exit 0
}

if ([string]::IsNullOrWhiteSpace($PhpPath)) {
    $phpCmd = Get-Command php -ErrorAction SilentlyContinue
    if ($null -eq $phpCmd) {
        Write-Error "php.exe was not found on PATH. Re-run with -PhpPath 'C:\path\to\php.exe'."
    }
    $PhpPath = $phpCmd.Source
}

if (-not (Test-Path $PhpPath)) {
    Write-Error "PHP binary not found at: $PhpPath"
}

if (-not (Test-Path (Join-Path $ProjectRoot 'artisan'))) {
    Write-Error "artisan file not found in: $ProjectRoot"
}

Write-Host "Project Root : $ProjectRoot" -ForegroundColor Cyan
Write-Host "PHP Binary   : $PhpPath" -ForegroundColor Cyan

# 1. Register 1-minute Laravel Scheduler Task
$schedulerAction = New-ScheduledTaskAction `
    -Execute $PhpPath `
    -Argument 'artisan schedule:run --no-interaction' `
    -WorkingDirectory $ProjectRoot

$schedulerTrigger = New-ScheduledTaskTrigger `
    -Once `
    -At (Get-Date).AddMinutes(1) `
    -RepetitionInterval (New-TimeSpan -Minutes 1) `
    -RepetitionDuration (New-TimeSpan -Days 3650)

$schedulerSettings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -ExecutionTimeLimit (New-TimeSpan -Minutes 5) `
    -MultipleInstances IgnoreNew

Register-ScheduledTask `
    -TaskName $SchedulerTaskName `
    -Action $schedulerAction `
    -Trigger $schedulerTrigger `
    -Settings $schedulerSettings `
    -Description 'BPI-IPMS Laravel Task Scheduler (reporting window sync, reminders, backups, audit archival)' `
    -Force | Out-Null

Write-Host "Registered task: $SchedulerTaskName (every 1 minute)" -ForegroundColor Green

# 2. Register Startup Queue Worker Task (auto-restarts on failure; --max-time=3600 recycles cleanly)
$workerArgs = 'artisan queue:work database --tries=3 --backoff=10,60,300 --sleep=3 --timeout=60 --max-time=3600'
$workerAction = New-ScheduledTaskAction `
    -Execute $PhpPath `
    -Argument $workerArgs `
    -WorkingDirectory $ProjectRoot

$workerTrigger = New-ScheduledTaskTrigger -AtStartup

$workerSettings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -RestartCount 999 `
    -RestartInterval (New-TimeSpan -Minutes 1) `
    -ExecutionTimeLimit ([TimeSpan]::Zero) `
    -MultipleInstances IgnoreNew

Register-ScheduledTask `
    -TaskName $WorkerTaskName `
    -Action $workerAction `
    -Trigger $workerTrigger `
    -Settings $workerSettings `
    -Description 'BPI-IPMS Database Queue Worker (email alerts & notifications)' `
    -Force | Out-Null

Start-ScheduledTask -TaskName $SchedulerTaskName
Start-ScheduledTask -TaskName $WorkerTaskName

Write-Host "Registered & started task: $WorkerTaskName" -ForegroundColor Green
Write-Host ""
Write-Host "Next step: run 'php artisan bpi:preflight --strict' to verify production readiness." -ForegroundColor Cyan
