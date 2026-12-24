<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * طبقة قاعدة البيانات.
 * الإنتاج: MySQL على استضافة مشتركة. التطوير المحلي: SQLite بنفس الكود.
 * كل الاستعلامات مكتوبة بلهجة SQL مشتركة (لا دوال خاصة بـMySQL) عشان
 * نفس المسار يتجرب محلياً ويتشغل على الاستضافة.
 */

function gh_db()
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $db = gh_config('db');
    $driver = isset($db['driver']) ? $db['driver'] : 'mysql';
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($driver === 'sqlite') {
        $path = $db['path'];
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            (int) (isset($db['port']) ? $db['port'] : 3306),
            $db['name'],
            isset($db['charset']) ? $db['charset'] : 'utf8mb4'
        );
        $pdo = new PDO($dsn, $db['user'], $db['pass'], $options);
        // وضع متشدد للجلسة
        $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    }
    return $pdo;
}

function gh_db_driver()
{
    return (string) gh_config('db.driver', 'mysql');
}

/** لاحقة قفل الصف داخل المعاملة - MySQL بس عندها FOR UPDATE. */
function gh_for_update()
{
    return gh_db_driver() === 'mysql' ? ' FOR UPDATE' : '';
}

function gh_db_connected()
{
    try {
        gh_db()->query('SELECT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function gh_q($sql, array $params = [])
{
    $st = gh_db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function gh_one($sql, array $params = [])
{
    $row = gh_q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function gh_all($sql, array $params = [])
{
    return gh_q($sql, $params)->fetchAll();
}

function gh_exec($sql, array $params = [])
{
    return gh_q($sql, $params)->rowCount();
}

function gh_last_id()
{
    return (int) gh_db()->lastInsertId();
}

function gh_now()
{
    return gmdate('Y-m-d H:i:s');
}

/** تنفيذ عملية داخل معاملة مع رجوع تلقائي عند أي خطأ. */
function gh_tx(callable $fn)
{
    $pdo = gh_db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        $result = $fn($pdo);
        if ($own) {
            $pdo->commit();
        }
        return $result;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
