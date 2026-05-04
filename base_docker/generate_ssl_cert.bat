@echo off
REM Batch file to generate SSL certificate using PowerShell

echo.
echo ===================================================
echo   SSL Certificate Generator for F-Order Docker
echo ===================================================
echo.

REM Run the PowerShell script
powershell.exe -ExecutionPolicy Bypass -File "%~dp0generate_ssl_cert.ps1"

if %errorLevel% neq 0 (
    echo.
    echo ERROR: Failed to generate certificate
    pause
    exit /b 1
)
