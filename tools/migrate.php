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
    // الصفوف التجريبية بتتزرع مرة واحدة بس: لو موجودة، منزرعش تاني (كانت بتتكرر مع كل تشغيل).
    $existing = (int) $pdo->query('SELECT COUNT(*) FROM charities WHERE is_demo = 1')->fetchColumn();
    if ($existing > 0) {
        echo "Demo charities already present ({$existing} rows), skipping seed\n";
    } else {
        $seed = file_get_contents(__DIR__ . '/../database/seed_demo.sql');
        $seedLines = preg_grep('/^\s*--/', explode("\n", $seed), PREG_GREP_INVERT);
        $seed = implode("\n", $seedLines);
        foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $seed))) as $stmt) {
            if ($stmt === '' || strpos($stmt, '--') === 0) { continue; }
            $pdo->exec($stmt);
        }
        echo "Seeded demo charities\n";
    }
}

// تنظيف التكرار: صف واحد بس لكل اسم تجريبي (الأقدم)، و الباقي بيتشال.
$dupes = $pdo->query('SELECT id, name FROM charities WHERE is_demo = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$seen = [];
$remove = [];
foreach ($dupes as $row) {
    $key = (string) $row['name'];
    if (isset($seen[$key])) {
        $remove[] = (int) $row['id'];
    } else {
        $seen[$key] = true;
    }
}
if ($remove) {
    $del = $pdo->prepare('DELETE FROM charities WHERE id = ?');
    foreach ($remove as $id) { $del->execute([$id]); }
    echo "Removed " . count($remove) . " duplicate demo charity rows\n";
}

// أي صف مش تجريبي و مش موثّق و مفيش له مصدر رسمي: مش بيتعرض.
$bad = $pdo->query("SELECT id FROM charities WHERE is_demo = 0 AND (verified = 0 OR source_url IS NULL OR source_url = '')")->fetchAll(PDO::FETCH_COLUMN);
if ($bad) {
    $del2 = $pdo->prepare('DELETE FROM charities WHERE id = ?');
    foreach ($bad as $id) { $del2->execute([(int) $id]); }
    echo "Removed " . count($bad) . " unverified charity rows with no source\n";
}
