#!/bin/bash
# Database Connection Monitoring Script
# Run this to monitor PostgreSQL connections in real-time

echo "=== PostgreSQL Connection Monitor ==="
echo "Press Ctrl+C to stop"
echo ""

while true; do
    clear
    echo "=== Connection Statistics ($(date)) ==="
    echo ""

    # Show max connections
    echo "Max Connections:"
    docker exec base_app_db psql -U base -d base_app -c "SHOW max_connections;" -t
    echo ""

    # Show total connections
    echo "Current Total Connections:"
    docker exec base_app_db psql -U base -d base_app -c "SELECT COUNT(*) FROM pg_stat_activity;" -t
    echo ""

    # Show connections by state
    echo "Connections by State:"
    docker exec base_app_db psql -U base -d base_app -c "
        SELECT state, COUNT(*) as count
        FROM pg_stat_activity
        GROUP BY state
        ORDER BY count DESC;
    "
    echo ""

    # Show connections by database
    echo "Connections by Database:"
    docker exec base_app_db psql -U base -d base_app -c "
        SELECT datname, COUNT(*) as count
        FROM pg_stat_activity
        WHERE datname IS NOT NULL
        GROUP BY datname
        ORDER BY count DESC;
    "
    echo ""

    # Show oldest idle connections
    echo "Oldest Idle Connections (top 5):"
    docker exec base_app_db psql -U base -d base_app -c "
        SELECT pid, usename, datname, state,
               NOW() - state_change as idle_duration,
               NOW() - query_start as query_age
        FROM pg_stat_activity
        WHERE state = 'idle'
          AND datname IS NOT NULL
        ORDER BY state_change ASC
        LIMIT 5;
    "
    echo ""

    # Show Apache processes
    echo "Apache Worker Processes:"
    docker exec base_app sh -c "ps aux | grep apache2 | grep -v grep | wc -l"
    echo ""

    # Show queue workers
    echo "Queue Worker Processes:"
    docker exec base_app sh -c "ps aux | grep 'queue' | grep -v grep"
    echo ""

    echo "Refreshing in 5 seconds..."
    sleep 5
done
