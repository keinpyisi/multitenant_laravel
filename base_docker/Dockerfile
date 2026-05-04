# =============================================================================
# PHP 8.5.5-FPM + Apache (mod_proxy_fcgi) + Node 20
# PHP-FPM listens on 127.0.0.1:9000; Apache proxies .php via fcgi
# =============================================================================
FROM php:8.5.5-fpm

# Download script to install PHP extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

# Make apt more resilient (retries + prefer HTTPS mirrors)
RUN set -Eeuo pipefail; \
    if [ -f /etc/apt/sources.list ]; then \
      sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list || true; \
      sed -i 's|http://security.debian.org|https://security.debian.org|g' /etc/apt/sources.list || true; \
    fi; \
    if [ -f /etc/apt/sources.list.d/debian.sources ]; then \
      sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list.d/debian.sources || true; \
      sed -i 's|http://security.debian.org|https://security.debian.org|g' /etc/apt/sources.list.d/debian.sources || true; \
    fi; \
    printf 'Acquire::Retries "5";\nAcquire::http::Timeout "30";\nAcquire::https::Timeout "30";\n' > /etc/apt/apt.conf.d/80-retries

# Install Imagick system dependencies (libmagickwand) before PHP extensions
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libmagickwand-dev \
        libmagickcore-dev \
        ghostscript \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions (imagick via install-php-extensions for PHP 8.5 compatibility)
RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    redis \
    imagick \
    gd \
    exif \
    zip \
    bcmath \
    intl \
    opcache \
    pcntl \
    @composer

# Install Apache2, mod_proxy_fcgi, cron, openssl, curl, Node.js deps
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        apache2 \
        libapache2-mod-fcgid \
        cron \
        openssl \
        curl \
        ca-certificates \
        xz-utils \
    && rm -rf /var/lib/apt/lists/*

# Install Node.js 20.x (LTS)
RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache modules: event MPM + proxy_fcgi + rewrite + headers + ssl
# Disable prefork/worker (incompatible with event), enable event
RUN a2dismod mpm_prefork mpm_worker 2>/dev/null || true \
    && a2enmod mpm_event proxy proxy_fcgi rewrite headers ssl setenvif

# Apache needs to know where ENV vars come from when started as a service
ENV APACHE_RUN_USER=www-data \
    APACHE_RUN_GROUP=www-data \
    APACHE_LOG_DIR=/var/log/apache2 \
    APACHE_PID_FILE=/var/run/apache2/apache2.pid \
    APACHE_RUN_DIR=/var/run/apache2 \
    APACHE_LOCK_DIR=/var/lock/apache2

# Create required Apache runtime dirs
RUN mkdir -p /var/run/apache2 /var/lock/apache2

# Copy custom MPM event configuration
COPY base_docker/apache/mpm_event.conf /etc/apache2/mods-available/mpm_event.conf

# SSL Certificate Setup
RUN mkdir -p /etc/apache2/ssl \
    && openssl req -x509 -nodes -days 825 -newkey rsa:2048 \
       -keyout /etc/apache2/ssl/localhost.key.default \
       -out /etc/apache2/ssl/localhost.crt.default \
       -subj "/C=JP/ST=Tokyo/L=Tokyo/O=LocalDev/OU=Dev/CN=localhost"

# HTTP vhost (port 80) — with php-fpm proxy
COPY base_docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

# HTTPS vhost (port 443) — with php-fpm proxy
COPY base_docker/apache/default-ssl.conf /etc/apache2/sites-available/default-ssl.conf

# OPcache configuration
COPY base_docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini

# Enable SSL site
RUN a2ensite default-ssl

WORKDIR /var/www/html

# Laravel schedule (cron)
COPY base_docker/cron/laravel-schedule /etc/cron.d/laravel-schedule
RUN chmod 0644 /etc/cron.d/laravel-schedule

COPY base_docker/cron/laravel-schedule-run.sh /usr/local/bin/laravel-schedule-run.sh
RUN chmod +x /usr/local/bin/laravel-schedule-run.sh

# Entry point: starts php-fpm + cron + apache
COPY base_docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80 443

CMD ["/usr/local/bin/entrypoint.sh"]
