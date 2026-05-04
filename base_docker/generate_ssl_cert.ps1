# PowerShell script to generate SSL certificate for local development
# Generates a proper self-signed certificate with Subject Alternative Names (SAN)

$ErrorActionPreference = "Stop"

$SSL_DIR = Join-Path $PSScriptRoot "ssl"
$CERT_DAYS = 825
$HOSTNAME = $env:COMPUTERNAME

Write-Host "=== Generating SSL Certificate for Local Development ===" -ForegroundColor Cyan
Write-Host "Hostname: $HOSTNAME" -ForegroundColor White
Write-Host "Certificate will be valid for $CERT_DAYS days" -ForegroundColor White
Write-Host ""

# Create SSL directory if it doesn't exist
if (-not (Test-Path $SSL_DIR)) {
    New-Item -ItemType Directory -Path $SSL_DIR | Out-Null
    Write-Host "Created directory: $SSL_DIR" -ForegroundColor Green
}

# Create OpenSSL configuration file with SAN
$opensslConfig = @"
[req]
default_bits = 2048
prompt = no
default_md = sha256
distinguished_name = dn
req_extensions = v3_req

[dn]
C=JP
ST=Tokyo
L=Tokyo
O=Hatchuu Development
OU=F-Order Local
CN=localhost
emailAddress=dev@hatchuu.local

[v3_req]
subjectAltName = @alt_names
keyUsage = digitalSignature, nonRepudiation, keyEncipherment, dataEncipherment
extendedKeyUsage = serverAuth

[alt_names]
DNS.1 = localhost
DNS.2 = *.localhost
DNS.3 = $HOSTNAME
DNS.4 = *.local
IP.1 = 127.0.0.1
IP.2 = ::1
"@

$configFile = Join-Path $SSL_DIR "openssl.cnf"
$opensslConfig | Out-File -FilePath $configFile -Encoding ASCII -Force
Write-Host "[1/4] Created OpenSSL configuration" -ForegroundColor Green

# Check if OpenSSL is available
$opensslPath = $null
$possiblePaths = @(
    "C:\Program Files\Git\usr\bin\openssl.exe",
    "C:\Program Files\OpenSSL-Win64\bin\openssl.exe",
    "C:\Program Files (x86)\OpenSSL-Win32\bin\openssl.exe",
    "openssl.exe"
)

foreach ($path in $possiblePaths) {
    if (Get-Command $path -ErrorAction SilentlyContinue) {
        $opensslPath = $path
        break
    }
}

if (-not $opensslPath) {
    Write-Host ""
    Write-Host "ERROR: OpenSSL not found!" -ForegroundColor Red
    Write-Host ""
    Write-Host "OpenSSL is required to generate certificates." -ForegroundColor Yellow
    Write-Host ""
    Write-Host "Please install Git for Windows (includes OpenSSL):" -ForegroundColor White
    Write-Host "https://git-scm.com/download/win" -ForegroundColor Cyan
    Write-Host ""
    Write-Host "Or install OpenSSL directly:" -ForegroundColor White
    Write-Host "https://slproweb.com/products/Win32OpenSSL.html" -ForegroundColor Cyan
    Write-Host ""
    Read-Host "Press Enter to exit"
    exit 1
}

Write-Host "Using OpenSSL: $opensslPath" -ForegroundColor Gray
Write-Host ""

# File paths
$keyFile = Join-Path $SSL_DIR "localhost.key"
$csrFile = Join-Path $SSL_DIR "localhost.csr"
$crtFile = Join-Path $SSL_DIR "localhost.crt"
$pfxFile = Join-Path $SSL_DIR "localhost.pfx"

try {
    # Generate private key
    Write-Host "[2/4] Generating private key..." -ForegroundColor Yellow
    & $opensslPath genrsa -out $keyFile 2048 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Failed to generate private key" }
    Write-Host "     Generated: $keyFile" -ForegroundColor Green

    # Generate certificate signing request (CSR)
    Write-Host "[3/4] Generating certificate signing request..." -ForegroundColor Yellow
    & $opensslPath req -new -key $keyFile -out $csrFile -config $configFile 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Failed to generate CSR" }
    Write-Host "     Generated: $csrFile" -ForegroundColor Green

    # Generate self-signed certificate
    Write-Host "[4/4] Generating self-signed certificate..." -ForegroundColor Yellow
    & $opensslPath x509 -req -days $CERT_DAYS -in $csrFile -signkey $keyFile -out $crtFile -extensions v3_req -extfile $configFile 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Failed to generate certificate" }
    Write-Host "     Generated: $crtFile" -ForegroundColor Green

    # Convert to PFX for Windows (with empty password)
    Write-Host ""
    Write-Host "Converting to Windows format (PFX)..." -ForegroundColor Yellow
    & $opensslPath pkcs12 -export -out $pfxFile -inkey $keyFile -in $crtFile -passout pass: 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Failed to generate PFX" }
    Write-Host "     Generated: $pfxFile" -ForegroundColor Green

    Write-Host ""
    Write-Host "=== Certificate Details ===" -ForegroundColor Cyan
    $certDetails = & $opensslPath x509 -in $crtFile -text -noout 2>&1 | Select-String -Pattern "Subject Alternative Name" -Context 0,3
    if ($certDetails) {
        $certDetails | ForEach-Object { Write-Host $_.Line -ForegroundColor Gray }
    }

    Write-Host ""
    Write-Host "=== SUCCESS! ===" -ForegroundColor Green
    Write-Host ""
    Write-Host "Files created in: $SSL_DIR" -ForegroundColor White
    Write-Host "  - localhost.key (private key)" -ForegroundColor Gray
    Write-Host "  - localhost.crt (certificate)" -ForegroundColor Gray
    Write-Host "  - localhost.pfx (Windows format)" -ForegroundColor Gray
    Write-Host "  - localhost.csr (certificate request)" -ForegroundColor Gray
    Write-Host "  - openssl.cnf (configuration)" -ForegroundColor Gray

    Write-Host ""
    Write-Host "=== Next Steps ===" -ForegroundColor Cyan
    Write-Host "1. Install certificate to Windows:" -ForegroundColor White
    Write-Host "   Right-click: install_ssl_cert_windows.bat" -ForegroundColor Yellow
    Write-Host "   Select: 'Run as Administrator'" -ForegroundColor Yellow
    Write-Host ""
    Write-Host "2. Rebuild Docker container:" -ForegroundColor White
    Write-Host "   docker-compose build --no-cache app" -ForegroundColor Yellow
    Write-Host ""
    Write-Host "3. Restart Docker:" -ForegroundColor White
    Write-Host "   docker-compose up -d" -ForegroundColor Yellow
    Write-Host ""

} catch {
    Write-Host ""
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host ""
    Write-Host "Debug Information:" -ForegroundColor Yellow
    Write-Host "  OpenSSL Path: $opensslPath" -ForegroundColor Gray
    Write-Host "  SSL Directory: $SSL_DIR" -ForegroundColor Gray
    Write-Host "  Exit Code: $LASTEXITCODE" -ForegroundColor Gray
    Write-Host ""
    Read-Host "Press Enter to exit"
    exit 1
}

Read-Host "Press Enter to exit"
