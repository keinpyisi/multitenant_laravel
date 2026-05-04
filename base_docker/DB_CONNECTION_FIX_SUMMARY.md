# Database Connection Pool Exhaustion - Fix Summary

## Problem Diagnosed

**Error:** `SQLSTATE[08006] [7] connection to server at "db" (172.18.0.3), port 5432 failed: FATAL: sorry, too many clients already`

### Root Cause

1. **PostgreSQL**: `max_connections = 100` (default limit)
2. **Apache MPM Prefork**: `MaxRequestWorkers = 150` (can spawn 150 worker processes)
3. **Queue Workers**: 2 long-running processes (ascon + fuji tenants)
4. **Problem**: 150 Apache workers + 2 queue workers = 152 potential connections > 100 limit ❌

### Multi-Tenant Connection Pattern

- Each HTTP request can create tenant-specific connections (`tenant_fuji`, `tenant_ascon`, etc.)
- During high traffic, multiple Apache workers × multiple tenant connections quickly exhausts the pool
- Queue workers hold persistent connections throughout their lifetime

---

## Solutions Applied

### ✅ 1. Apache MPM Configuration (IMMEDIATE FIX)

**File:** `base_docker/apache/mpm_prefork.conf` (created)

```apache
MaxRequestWorkers       50  # Reduced from 150
MaxConnectionsPerChild  1000
```

**Formula:** `50 Apache workers + 2 queue workers + 8 safety margin = 60 < 100` ✓

**Changes:**
- Created new MPM config file
- Updated `Dockerfile` to copy this configuration

### ✅ 2. Queue Worker Connection Cleanup

**File:** `src/app/Console/Commands/System/QueueOne.php`

- Added shutdown function to cleanup connections when queue worker terminates
- Ensures connections are properly closed on worker restart/rotation

### ✅ 3. Disable Sticky Connections

**File:** `src/app/Http/Traits/DBTraits.php`

- Added `'sticky' => false` to both PostgreSQL and MySQL connection configs
- Prevents Laravel from maintaining persistent connections across requests
- Allows connections to be released back to the pool more quickly

---

## Deployment Steps

### Step 1: Rebuild Docker Containers

```bash
cd base_docker

# Stop containers
docker-compose down

# Rebuild with new configuration
docker-compose build --no-cache app

# Start containers
docker-compose up -d

# Verify Apache MPM configuration
docker exec base_app cat /etc/apache2/mods-available/mpm_prefork.conf
```

### Step 2: Restart Queue Workers

```bash
# The supervisor will automatically restart workers with new code
docker exec base_app sh -c "pkill -TERM -f 'tenants:queue'"

# Verify workers restarted
docker exec base_app ps aux | grep queue
```

### Step 3: Monitor Connections

```bash
# Use the monitoring script
cd base_docker
./monitor_db_connections.sh
```

---

## Monitoring & Verification

### Check Current Connection Count

```bash
docker exec base_app_db psql -U base -d base_app -c "
    SELECT COUNT(*) as total_connections,
           MAX(CASE WHEN state = 'active' THEN 1 ELSE 0 END) as has_active
    FROM pg_stat_activity;
"
```

### Check Apache Worker Count

```bash
docker exec base_app sh -c "ps aux | grep apache2 | grep -v grep | wc -l"
```

Should now be ≤ 50 workers instead of 150.

### Check for Idle Connections

```bash
docker exec base_app_db psql -U base -d base_app -c "
    SELECT state, COUNT(*) as count
    FROM pg_stat_activity
    WHERE datname = 'base_app'
    GROUP BY state;
"
```

---

## Additional Recommendations (Optional)

### 1. PostgreSQL Configuration Tuning

If you still experience issues, consider increasing PostgreSQL max_connections:

**File:** `base_docker/postgres_tuning.conf` (created for reference)

Update `docker-compose.yml`:

```yaml
db:
  image: postgres:17
  command: postgres -c 'max_connections=200'
  # ... rest of config
```

### 2. Connection Pooling with PgBouncer (Long-term)

For production systems with many tenants, consider adding PgBouncer:

```yaml
services:
  pgbouncer:
    image: edoburu/pgbouncer
    environment:
      - DB_HOST=db
      - DB_USER=base
      - DB_PASSWORD=base
      - POOL_MODE=transaction
      - MAX_CLIENT_CONN=1000
      - DEFAULT_POOL_SIZE=25
    depends_on:
      - db
```

Then update app to connect to pgbouncer instead of directly to PostgreSQL.

### 3. Application-Level Connection Monitoring

Add to `src/app/Providers/AppServiceProvider.php`:

```php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

public function boot()
{
    if (config('app.debug')) {
        DB::listen(function ($query) {
            $connections = count(DB::getConnections());
            if ($connections > 10) {
                Log::warning('High connection count', [
                    'count' => $connections,
                    'connections' => array_keys(DB::getConnections())
                ]);
            }
        });
    }
}
```

---

## Testing the Fix

### 1. Load Test (Optional)

```bash
# Install Apache Bench
apt-get install apache2-utils

# Test with concurrent requests
ab -n 1000 -c 50 https://localhost:8089/backend/fuji/
```

Monitor connections during the test:

```bash
./monitor_db_connections.sh
```

### 2. Verify No Connection Leaks

After running your application normally for a few hours:

```bash
# Check for connections that have been idle for more than 5 minutes
docker exec base_app_db psql -U base -d base_app -c "
    SELECT pid, usename, datname, state,
           NOW() - state_change as idle_duration
    FROM pg_stat_activity
    WHERE state = 'idle'
      AND NOW() - state_change > interval '5 minutes'
    ORDER BY state_change ASC;
"
```

If you see many long-idle connections, there may still be a leak.

---

## Files Modified/Created

### Created:
- ✅ `base_docker/apache/mpm_prefork.conf` - Apache worker limits
- ✅ `base_docker/postgres_tuning.conf` - PostgreSQL tuning reference
- ✅ `base_docker/monitor_db_connections.sh` - Connection monitoring script
- ✅ `base_docker/DB_CONNECTION_FIX_SUMMARY.md` - This file

### Modified:
- ✅ `base_docker/Dockerfile` - Added MPM config copy
- ✅ `src/app/Http/Traits/DBTraits.php` - Added `sticky: false` to connections
- ✅ `src/app/Console/Commands/System/QueueOne.php` - Added cleanup on shutdown

---

## Troubleshooting

### If you still see "too many clients already" errors:

1. **Check if Apache is still using old config:**
   ```bash
   docker exec base_app apachectl -M | grep mpm
   docker exec base_app cat /etc/apache2/mods-enabled/mpm_prefork.conf
   ```

2. **Check actual worker count:**
   ```bash
   docker exec base_app ps aux | grep apache2 | wc -l
   ```

3. **Kill idle connections manually (emergency):**
   ```bash
   docker exec base_app_db psql -U base -d base_app -c "
       SELECT pg_terminate_backend(pid)
       FROM pg_stat_activity
       WHERE datname = 'base_app'
         AND state = 'idle'
         AND NOW() - state_change > interval '10 minutes';
   "
   ```

4. **Restart everything:**
   ```bash
   cd base_docker
   docker-compose restart
   ```

---

## Expected Results After Fix

- ✅ Apache worker processes: ≤ 50 (down from 150)
- ✅ PostgreSQL connections: typically 10-30 during normal operation
- ✅ Connection pool: 40-70 connections available at peak
- ✅ No more "too many clients already" errors
- ✅ Proper cleanup of idle connections

---

## Questions?

If issues persist, gather the following diagnostics:

```bash
# 1. Current connection count and state
docker exec base_app_db psql -U base -d base_app -c "
    SELECT state, COUNT(*) FROM pg_stat_activity GROUP BY state;
"

# 2. Apache worker count
docker exec base_app ps aux | grep apache2 | wc -l

# 3. Application logs
docker logs base_app --tail=100

# 4. PostgreSQL logs
docker logs base_app_db --tail=100
```
