<?php
/** يستورد schema قاعدة البيانات (وبيانات تجريبية لو طُلب). يُشغّل من سطر الأوامر فقط. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
if (!defined('GH_APP')) {
    define('GH_APP', true);
}

require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/db.php';

$driver = gh_config('db.driver', 'mysql');
$file = __DIR__ . '/../database/schema.' . ($driver === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
$sql = file_get_contents($file);
if ($sql === false) {
    fwrite(STDERR, "Cannot read {$file}\n");
    exit(1);
}

$pdo = gh_db();
// شيل سطور التعليقات قبل التقسيم، وإلا أول جملة بعد التعليق بتتجاهل
$lines = preg_grep('/^\s*--/', explode("\n", $sql), PREG_GREP_INVERT);
$sql = implode("\n", $lines);
$statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql)));
$count = 0;
foreach ($statements as $stmt) {
    if ($stmt === '' || strpos($stmt, '--') === 0) {
        continue;
    }
    $pdo->exec($stmt);
    $count++;
}
echo "Applied {$count} statements from " . basename($file) . " (" . $driver . ")\n";

if (in_array('--seed', $argv, true)) {
    $seed = file_get_contents(__DIR__ . '/../database/seed_demo.sql');
    $seedLines = preg_grep('/^\s*--/', explode("\n", $seed), PREG_GREP_INVERT);
    $seed = implode("\n", $seedLines);
    foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $seed))) as $stmt) {
        if ($stmt === '' || strpos($stmt, '--') === 0) { continue; }
        $pdo->exec($stmt);
    }
    echo "Seeded demo charities\n";
}
