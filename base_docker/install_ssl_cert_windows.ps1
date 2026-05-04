# PowerShell script to install SSL certificate to Windows Trusted Root Certificate Authorities
# Must be run as Administrator

# Check if running as Administrator
$isAdmin = ([Security.Principal.WindowsPrincipal] [Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)

if (-not $isAdmin) {
    Write-Host "❌ ERROR: This script must be run as Administrator!" -ForegroundColor Red
    Write-Host ""
    Write-Host "Right-click PowerShell and select 'Run as Administrator', then run this script again." -ForegroundColor Yellow
    Read-Host "Press Enter to exit"
    exit 1
}

$certPath = Join-Path $PSScriptRoot "ssl\localhost.crt"

if (-not (Test-Path $certPath)) {
    Write-Host "❌ ERROR: Certificate not found at: $certPath" -ForegroundColor Red
    Write-Host ""
    Write-Host "Please run './generate_ssl_cert.sh' first to generate the certificate." -ForegroundColor Yellow
    Read-Host "Press Enter to exit"
    exit 1
}

Write-Host "=== Installing SSL Certificate to Windows Trust Store ===" -ForegroundColor Cyan
Write-Host ""
Write-Host "Certificate: $certPath" -ForegroundColor White

# Check if certificate is already installed
$existingCerts = Get-ChildItem -Path Cert:\LocalMachine\Root | Where-Object { $_.Subject -like "*localhost*" -and $_.Issuer -like "*localhost*" }

if ($existingCerts) {
    Write-Host ""
    Write-Host "⚠️  Found existing localhost certificates:" -ForegroundColor Yellow
    foreach ($cert in $existingCerts) {
        Write-Host "   Thumbprint: $($cert.Thumbprint)" -ForegroundColor Gray
        Write-Host "   Subject: $($cert.Subject)" -ForegroundColor Gray
        Write-Host "   Expires: $($cert.NotAfter)" -ForegroundColor Gray
        Write-Host ""
    }

    $response = Read-Host "Remove existing certificates first? (y/n)"
    if ($response -eq 'y' -or $response -eq 'Y') {
        foreach ($cert in $existingCerts) {
            Remove-Item -Path "Cert:\LocalMachine\Root\$($cert.Thumbprint)" -Force
            Write-Host "✅ Removed certificate: $($cert.Thumbprint)" -ForegroundColor Green
        }
    }
}

# Import the new certificate
try {
    $cert = New-Object System.Security.Cryptography.X509Certificates.X509Certificate2
    $cert.Import($certPath)

    $store = New-Object System.Security.Cryptography.X509Certificates.X509Store("Root", "LocalMachine")
    $store.Open("ReadWrite")
    $store.Add($cert)
    $store.Close()

    Write-Host ""
    Write-Host "✅ Certificate installed successfully!" -ForegroundColor Green
    Write-Host ""
    Write-Host "Certificate Details:" -ForegroundColor Cyan
    Write-Host "  Subject: $($cert.Subject)" -ForegroundColor White
    Write-Host "  Thumbprint: $($cert.Thumbprint)" -ForegroundColor White
    Write-Host "  Valid from: $($cert.NotBefore)" -ForegroundColor White
    Write-Host "  Valid until: $($cert.NotAfter)" -ForegroundColor White

    Write-Host ""
    Write-Host "=== Next Steps ===" -ForegroundColor Cyan
    Write-Host "1. Rebuild Docker container:" -ForegroundColor White
    Write-Host "   cd f_order_docker" -ForegroundColor Gray
    Write-Host "   docker-compose build --no-cache app" -ForegroundColor Gray
    Write-Host ""
    Write-Host "2. Restart Docker services:" -ForegroundColor White
    Write-Host "   docker-compose up -d" -ForegroundColor Gray
    Write-Host ""
    Write-Host "3. Close and reopen your browser" -ForegroundColor White
    Write-Host ""
    Write-Host "4. Access: https://localhost:8070/" -ForegroundColor White
    Write-Host ""
    Write-Host "The 'Not Secure' warning should be gone! ✨" -ForegroundColor Green

} catch {
    Write-Host ""
    Write-Host "❌ ERROR: Failed to install certificate" -ForegroundColor Red
    Write-Host $_.Exception.Message -ForegroundColor Red
    Read-Host "Press Enter to exit"
    exit 1
}

Write-Host ""
Read-Host "Press Enter to exit"
