<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** فحص سريع للحالة: قاعدة البيانات + الجداول + الخدمات. */

function gh_health()
{
    gh_require_method('GET');
    $db = false;
    $tables = [];
    try {
        $db = gh_db_connected();
        if ($db) {
            $rows = gh_all("SELECT name FROM sqlite_master WHERE type='table'");
            foreach ($rows as $r) {
                $tables[] = $r['name'];
            }
        }
    } catch (Throwable $e) {
        if (gh_db_driver() === 'mysql') {
            try {
                $rows = gh_all('SHOW TABLES');
                foreach ($rows as $r) {
                    $tables[] = array_values($r)[0];
                }
                $db = true;
            } catch (Throwable $e2) {
                gh_log('health_tables_failed', $e2->getMessage());
            }
        }
    }

    $expected = ['users', 'sessions', 'otp_codes', 'rate_limits', 'listings', 'orders', 'charities', 'donations', 'diagnoses', 'chat_messages', 'weather_subscriptions', 'audit_log', 'listing_follows'];
    $missing = array_values(array_diff($expected, $tables));

    gh_ok([
        'php'            => PHP_VERSION,
        'database'       => ['connected' => $db, 'driver' => gh_db_driver(), 'missing_tables' => $missing],
        'features'       => gh_meta()['features'],
        'time_utc'       => gh_now(),
    ]);
}
