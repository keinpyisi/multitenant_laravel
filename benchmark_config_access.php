<?php
/**
 * Benchmark: File vs Redis for config-like data access
 * Run: php benchmark_config_access.php
 */

// Simulate config data
$config = array_fill(0, 100, ['key' => 'value', 'nested' => ['data' => 'test']]);

// Test 1: File-based
$file = '/tmp/config_cache.php';
file_put_contents($file, '<?php return ' . var_export($config, true) . ';');

$start = microtime(true);
for ($i = 0; $i < 1000; $i++) {
    $data = include $file;
}
$fileTime = (microtime(true) - $start) * 1000;

// Test 2: Redis-based
$redis = new Redis();
$redis->connect('127.0.0.1', 6379);
$redis->set('benchmark:config', serialize($config));

$start = microtime(true);
for ($i = 0; $i < 1000; $i++) {
    $data = unserialize($redis->get('benchmark:config'));
}
$redisTime = (microtime(true) - $start) * 1000;

// Results
echo "1000 iterations:\n";
echo "File-based:  " . round($fileTime, 2) . "ms (" . round($fileTime/1000, 4) . "ms per read)\n";
echo "Redis-based: " . round($redisTime, 2) . "ms (" . round($redisTime/1000, 4) . "ms per read)\n";
echo "File is " . round($redisTime/$fileTime, 1) . "x faster\n";

// Cleanup
unlink($file);
$redis->del('benchmark:config');
