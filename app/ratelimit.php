<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** حد بسيط لعدد المحاولات في نافذة زمنية، مخزّن في قاعدة البيانات. */

function gh_rate_key($extra = '')
{
    return hash('sha256', gh_ip() . '|' . $extra);
}

function gh_ip()
{
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        return (string) $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

/**
 * يرجع true لو مسموح، false لو تعدّى الحد.
 * $limit عدد المحاولات، $window ثواني.
 */
function gh_rate_hit($bucket, $key, $limit, $window)
{
    $now = time();
    $windowStart = $now - ($now % max(1, (int) $window));
    $keyHash = hash('sha256', (string) $key);
    try {
        $row = gh_one(
            'SELECT hits FROM rate_limits WHERE bucket = ? AND key_hash = ? AND window_start = ?',
            [$bucket, $keyHash, $windowStart]
        );
        if ($row === null) {
            gh_exec(
                'INSERT INTO rate_limits (bucket, key_hash, window_start, hits) VALUES (?,?,?,1)',
                [$bucket, $keyHash, $windowStart]
            );
            return true;
        }
        if ((int) $row['hits'] >= $limit) {
            return false;
        }
        gh_exec(
            'UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ? AND key_hash = ? AND window_start = ?',
            [$bucket, $keyHash, $windowStart]
        );
        return true;
    } catch (Throwable $e) {
        // لو الجدول مش موجود ما نوقفش الموقع؛ نسجّل و نكمل
        gh_log('ratelimit_failed', $e->getMessage());
        return true;
    }
}

function gh_rate_reset($bucket, $key)
{
    try {
        gh_exec('DELETE FROM rate_limits WHERE bucket = ? AND key_hash = ?', [$bucket, hash('sha256', (string) $key)]);
    } catch (Throwable $e) {
        // تجاهل
    }
}

function gh_log($tag, $message)
{
    $line = sprintf("[%s] %s: %s\n", gmdate('c'), $tag, is_string($message) ? $message : json_encode($message, JSON_UNESCAPED_UNICODE));
    @file_put_contents(__DIR__ . '/../storage/logs/app.log', $line, FILE_APPEND);
}

function gh_audit($action, $meta = null, $userId = null)
{
    try {
        gh_exec(
            'INSERT INTO audit_log (user_id, action, ip, meta, created_at) VALUES (?,?,?,?,?)',
            [$userId, $action, gh_ip(), $meta === null ? null : gh_text(is_array($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : $meta, 500), gh_now()]
        );
    } catch (Throwable $e) {
        gh_log('audit_failed', $e->getMessage());
    }
}
