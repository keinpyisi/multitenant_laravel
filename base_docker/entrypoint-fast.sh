#!/bin/bash
set -e

# Laravel tree (prefer single Docker volume app_code; optional legacy host bind at /var/www/src_host)
SRC_HOST="/var/www/src_host"
TARGET="/var/www/html"

# Legacy: host bind ../src at /var/www/src_host + nested volumes. Prefer: docker compose --profile sync run --rm app-code-sync
if [ -f "$SRC_HOST/artisan" ]; then
    echo "Legacy mode: syncing from $SRC_HOST to $TARGET..."
    SYNC_ITEMS=(".env" "public" "tenant" "storage" "vendor")
    for item in "${SYNC_ITEMS[@]}"; do
        if [ -e "$SRC_HOST/$item" ]; then
            echo "Syncing $item..."
            if [ -d "$SRC_HOST/$item" ]; then
                mkdir -p "$TARGET/$item"
                if ! [ "$SRC_HOST/$item" -ef "$TARGET/$item" ]; then
                    cp -rnu "$SRC_HOST/$item/." "$TARGET/$item/" || true
                else
                    echo "$item is already bind mounted to target, skipping sync"
                fi
            else
                if ! [ "$SRC_HOST/$item" -ef "$TARGET/$item" ]; then
                    cp -nu "$SRC_HOST/$item" "$TARGET/" || true
                else
                    echo "$item is already bind mounted to target, skipping sync"
                fi
            fi
        else
            echo "Warning: $item not found in $SRC_HOST"
        fi
    done
else
    echo "Using app_code volume only (no /var/www/src_host bind). Run app-code-sync after code changes."
fi

# Ensure bootstrap/cache exists
mkdir -p "$TARGET/bootstrap/cache"

# Ensure storage subdirectories exist
mkdir -p "$TARGET/storage/app" "$TARGET/storage/framework/cache" "$TARGET/storage/framework/sessions" "$TARGET/storage/framework/views" "$TARGET/storage/logs"
mkdir -p "$TARGET/tenant" "$TARGET/public"

# Ensure permissions
echo "Setting permissions..."
chown -R www-data:www-data "$TARGET/storage" "$TARGET/bootstrap/cache" "$TARGET/tenant" "$TARGET/public"


# Run npm build if package.json exists (unless explicitly skipped)
if [ -f "$TARGET/package.json" ]; then
    if [ "${FAST_SKIP_BUILD:-false}" = "true" ]; then
        echo "FAST_SKIP_BUILD=true, skipping npm install/build"
    else
        echo "Running npm run build..."
        # Ensure node_modules is present before building (already synced above)
        npm install --no-audit --no-fund
        # Keep Vite build inside container memory limits (default tuned for 2GB container).
        export NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=1792}"
        echo "Using NODE_OPTIONS=$NODE_OPTIONS"
        npm run build
    fi
fi

# Final sync for public folder to capture build artifacts.
# Skip when build is disabled, because no new assets are expected.
if [ "${FAST_SKIP_BUILD:-false}" = "true" ]; then
    echo "FAST_SKIP_BUILD=true, skipping public back-sync"
else
    if [ -f "$SRC_HOST/artisan" ] && [ -w "$SRC_HOST/public" ]; then
        echo "Performing final sync for public folder to host..."
        cp -ru "$TARGET/public/." "$SRC_HOST/public/" || true
    else
        echo "Skipping public back-sync (no legacy src_host bind or not writable)."
    fi
fi

# Start queue-supervisor in background
if [ -f "$TARGET/artisan" ]; then
    echo "Starting tenants:queue-supervisor..."
    php "$TARGET/artisan" tenants:queue-supervisor >/dev/null 2>&1 &
fi

echo "Fast sync complete. Starting Apache..."
exec apache2-foreground
