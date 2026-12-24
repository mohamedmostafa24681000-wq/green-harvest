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


// سوق تجريبي: بائع واحد و صف واحد لكل محصول. بيتزرع مرة واحدة بس (idempotent).
$demoSellerPhone = '01000000001';
$demoCrops = [
    ['بطاطس', 260, 12.5, 'الفيوم', 'طامية', 'بطاطس نيلية، حجم وسط، متاحة للاستلام فوراً.'],
    ['فلفل ألوان', 90, 18.0, 'البحيرة', 'إيتاي البارود', 'فلفل ألوان (أحمر و أصفر)، مقطوف الصبح.'],
    ['بصل أحمر', 400, 9.0, 'الدقهلية', 'شربين', 'بصل أحمر مجفف في الشمس، معبأ في شوالات.'],
    ['ورقيات (سبانخ)', 70, 7.0, 'الغربية', 'كفر الزيات', 'سبانخ و جرجير، مربوطة، بتتوصل نفس اليوم.'],
];
try {
    $q = $pdo->prepare('SELECT id FROM users WHERE phone = ?');
    $q->execute([$demoSellerPhone]);
    $demoSellerId = $q->fetchColumn();
    if (!$demoSellerId) {
        $now = date('Y-m-d H:i:s');
        $ins = $pdo->prepare('INSERT INTO users (name, phone, email, password_hash, role, phone_verified, email_verified, is_active, created_at, updated_at)
                              VALUES (?,?,?,?,?,?,?,?,?,?)');
        // كلمة سر عشوائية غير محفوظة: الحساب ده للعرض بس و محدش يقدر يدخل بيه.
        $ins->execute(['مزرعة النموذج (بيانات تجريبية)', $demoSellerPhone, null,
            password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'farmer', 0, 0, 1, $now, $now]);
        $q->execute([$demoSellerPhone]);
        $demoSellerId = $q->fetchColumn();
        echo "Created demo seller (id {$demoSellerId})\n";
    }
    $added = 0;
    foreach ($demoCrops as $row) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM listings WHERE crop = ? AND status = 'active'");
        $chk->execute([$row[0]]);
        if ((int) $chk->fetchColumn() > 0) {
            continue;
        }
        $now = date('Y-m-d H:i:s');
        $ins = $pdo->prepare('INSERT INTO listings (seller_id, crop, quantity_kg, remaining_kg, price_per_kg, governorate, area, description, status, created_at, updated_at)
                              VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $ins->execute([(int) $demoSellerId, $row[0], $row[1], $row[1], $row[2], $row[3], $row[4], $row[5], 'active', $now, $now]);
        $added++;
    }
    if ($added) {
        echo "Seeded {$added} demo listings\n";
    }
} catch (Throwable $e) {
    echo 'Demo market seed skipped: ' . $e->getMessage() . "\n";
}

// صفوف مكررة بالحرف في السوق (نفس البائع و نفس المحصول و السعر و الكمية) بتتقفل، الأقدم بس اللي بيفضل.
try {
    $dupes = $pdo->query("SELECT id, seller_id, crop, quantity_kg, price_per_kg, area FROM listings WHERE status = 'active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $seen = [];
    $closeIds = [];
    foreach ($dupes as $row) {
        $key = $row['seller_id'] . '|' . $row['crop'] . '|' . $row['quantity_kg'] . '|' . $row['price_per_kg'] . '|' . $row['area'];
        if (isset($seen[$key])) {
            $open = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE listing_id = ? AND status IN ('pending','accepted')");
            $open->execute([(int) $row['id']]);
            if ((int) $open->fetchColumn() === 0) {
                $closeIds[] = (int) $row['id'];
            }
        } else {
            $seen[$key] = true;
        }
    }
    if ($closeIds) {
        $upd = $pdo->prepare("UPDATE listings SET status = 'closed', updated_at = ? WHERE id = ?");
        foreach ($closeIds as $id) { $upd->execute([date('Y-m-d H:i:s'), $id]); }
        echo 'Closed ' . count($closeIds) . " duplicate listings\n";
    }
} catch (Throwable $e) {
    echo 'Duplicate listing cleanup skipped: ' . $e->getMessage() . "\n";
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
