#!/bin/bash
# Generate a proper self-signed SSL certificate for local development
# This creates a certificate with Subject Alternative Names (SAN) for modern browsers

SSL_DIR="./ssl"
CERT_DAYS=825
HOSTNAME=$(hostname)

# Create SSL directory if it doesn't exist
mkdir -p "$SSL_DIR"

echo "=== Generating SSL Certificate for Local Development ==="
echo "Hostname: $HOSTNAME"
echo "Certificate will be valid for $CERT_DAYS days"
echo ""

# Create OpenSSL configuration file with SAN
cat > "$SSL_DIR/openssl.cnf" <<EOF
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
EOF

echo "✅ Created OpenSSL configuration"

# Generate private key
openssl genrsa -out "$SSL_DIR/localhost.key" 2048
echo "✅ Generated private key: $SSL_DIR/localhost.key"

# Generate certificate signing request (CSR)
openssl req -new -key "$SSL_DIR/localhost.key" -out "$SSL_DIR/localhost.csr" -config "$SSL_DIR/openssl.cnf"
echo "✅ Generated CSR: $SSL_DIR/localhost.csr"

# Generate self-signed certificate
openssl x509 -req -days $CERT_DAYS \
    -in "$SSL_DIR/localhost.csr" \
    -signkey "$SSL_DIR/localhost.key" \
    -out "$SSL_DIR/localhost.crt" \
    -extensions v3_req \
    -extfile "$SSL_DIR/openssl.cnf"
echo "✅ Generated certificate: $SSL_DIR/localhost.crt"

# Convert to PFX for Windows (optional, for manual import)
openssl pkcs12 -export -out "$SSL_DIR/localhost.pfx" \
    -inkey "$SSL_DIR/localhost.key" \
    -in "$SSL_DIR/localhost.crt" \
    -passout pass:
echo "✅ Generated PFX (Windows format): $SSL_DIR/localhost.pfx"

echo ""
echo "=== Certificate Details ==="
openssl x509 -in "$SSL_DIR/localhost.crt" -text -noout | grep -A 3 "Subject Alternative Name"

echo ""
echo "=== Next Steps ==="
echo "1. Run: ./install_ssl_cert_windows.ps1 (as Administrator)"
echo "2. Rebuild Docker container: docker-compose build --no-cache app"
echo "3. Restart Docker: docker-compose up -d"
echo ""
echo "Files created:"
echo "  - $SSL_DIR/localhost.key (private key)"
echo "  - $SSL_DIR/localhost.crt (certificate)"
echo "  - $SSL_DIR/localhost.pfx (Windows format)"
