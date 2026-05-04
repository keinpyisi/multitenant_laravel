@echo off
REM Batch file to run PowerShell script as Administrator

echo Checking for Administrator privileges...
net session >nul 2>&1
if %errorLevel% == 0 (
    echo Running as Administrator - OK
    echo.
    powershell.exe -ExecutionPolicy Bypass -File "%~dp0install_ssl_cert_windows.ps1"
) else (
    echo This script requires Administrator privileges.
    echo Right-click this file and select "Run as Administrator"
    echo.
    pause
    exit /b 1
)
