#!/bin/bash
# Simple SSL Certificate Generator for F-Order Docker
# Works in Git Bash on Windows

set -e

SSL_DIR="./ssl"
CERT_DAYS=825
HOSTNAME=$(hostname)

echo "=== Generating SSL Certificate ==="
echo "Hostname: $HOSTNAME"
echo ""

# Create SSL directory
mkdir -p "$SSL_DIR"

# Create OpenSSL config
cat > "$SSL_DIR/openssl.cnf" <<EOF
[req]
default_bits = 2048
prompt = no
default_md = sha256
distinguished_name = dn
req_extensions = v3_req
x509_extensions = v3_req

[dn]
C=JP
ST=Tokyo
L=Tokyo
O=Hatchuu Development
OU=F-Order Local
CN=localhost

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
EOF

echo "[1/3] Config created"

# Generate private key
openssl genrsa -out "$SSL_DIR/localhost.key" 2048 2>/dev/null
echo "[2/3] Private key generated"

# Generate self-signed certificate directly (skip CSR step)
openssl req -new -x509 -key "$SSL_DIR/localhost.key" -out "$SSL_DIR/localhost.crt" \
    -days $CERT_DAYS -config "$SSL_DIR/openssl.cnf" -extensions v3_req 2>/dev/null
echo "[3/3] Certificate generated"

# Convert to PFX for Windows
openssl pkcs12 -export -out "$SSL_DIR/localhost.pfx" \
    -inkey "$SSL_DIR/localhost.key" -in "$SSL_DIR/localhost.crt" -passout pass: 2>/dev/null
echo "[4/4] PFX generated"

echo ""
echo "=== SUCCESS! ==="
echo ""
echo "Files created in: $SSL_DIR/"
echo "  ✓ localhost.key (private key)"
echo "  ✓ localhost.crt (certificate)"
echo "  ✓ localhost.pfx (Windows format)"
echo ""
echo "Certificate details:"
openssl x509 -in "$SSL_DIR/localhost.crt" -noout -subject -dates
echo ""
echo "=== Next Steps ==="
echo "1. Right-click: install_ssl_cert_windows.bat"
echo "   Select: 'Run as Administrator'"
echo "2. Rebuild Docker: docker-compose build --no-cache app"
echo "3. Restart: docker-compose up -d"
