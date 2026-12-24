<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/** الجمعيات: عرض + أقرب جمعية. بيانات حقيقية بس بعد التحقق. */

function gh_charity_public($row)
{
    return [
        'id'              => (int) $row['id'],
        'name'            => $row['name'],
        'description'     => $row['description'],
        'governorate'     => $row['governorate'],
        'area'            => $row['area'],
        'address'         => $row['address'],
        'lat'             => $row['lat'] === null ? null : (float) $row['lat'],
        'lng'             => $row['lng'] === null ? null : (float) $row['lng'],
        'phone'           => $row['phone'],
        'website'         => $row['website'],
        'accepts_produce' => (int) $row['accepts_produce'] === 1,
        'verified'        => (int) $row['verified'] === 1,
        'is_demo'         => (int) $row['is_demo'] === 1,
        'source_url'      => $row['source_url'],
    ];
}

function gh_charities_list()
{
    gh_require_method('GET');
    $rows = gh_all(
        'SELECT * FROM charities ORDER BY verified DESC, accepts_produce DESC, id ASC'
    );
    $items = [];
    foreach ($rows as $r) {
        $items[] = gh_charity_public($r);
    }
    gh_ok(['items' => $items, 'total' => count($items)]);
}

/** المسافة بالكيلومتر بين نقطتين (Haversine). */
function gh_distance_km($lat1, $lng1, $lat2, $lng2)
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

function gh_charities_nearest()
{
    gh_require_method('GET');
    $lat = gh_num(gh_input('lat'));
    $lng = gh_num(gh_input('lng'));
    if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
        gh_fail('validation', 'مطلوب إحداثيات صحيحة', 'Valid lat/lng required', 422);
    }
    $limit = min(20, max(1, gh_int(gh_input('limit'), 5)));

    $rows = gh_all('SELECT * FROM charities WHERE lat IS NOT NULL AND lng IS NOT NULL');
    $scored = [];
    foreach ($rows as $r) {
        $d = gh_distance_km((float) $lat, (float) $lng, (float) $r['lat'], (float) $r['lng']);
        $item = gh_charity_public($r);
        $item['distance_km'] = round($d, 2);
        $scored[] = $item;
    }
    usort($scored, function ($a, $b) {
        return $a['distance_km'] <=> $b['distance_km'];
    });
    gh_ok(['items' => array_slice($scored, 0, $limit), 'total' => count($scored)]);
}

function gh_donations_create()
{
    gh_require_json_post();
    $user = gh_require_user();
    gh_require_role(['farmer', 'admin']);
    gh_rate_hit('donation_create', gh_ip() . '|' . $user['id'], 20, 3600);

    $crop = gh_text(gh_input('crop'), 120);
    $qty = gh_text(gh_input('quantity'), 60);
    $area = gh_text(gh_input('area'), 120);
    $note = gh_text(gh_input('note'), 500);
    $charityId = gh_int(gh_input('charity_id'), 0);

    $errors = [];
    if (mb_strlen($crop) < 2) {
        $errors['crop'] = 'اكتب نوع المحصول';
    }
    if (mb_strlen($qty) < 1) {
        $errors['quantity'] = 'اكتب الكمية التقريبية';
    }
    if (mb_strlen($area) < 2) {
        $errors['area'] = 'اكتب المنطقة';
    }
    if ($errors) {
        gh_fail('validation', 'راجع البيانات', 'Please check the form', 422, ['fields' => $errors]);
    }
    if ($charityId > 0) {
        $ch = gh_one('SELECT id, verified, is_demo FROM charities WHERE id = ?', [$charityId]);
        if ($ch === null) {
            gh_fail('not_found', 'الجمعية مش موجودة', 'Charity not found', 404);
        }
        if ((int) $ch['verified'] !== 1) {
            gh_fail(
                'conflict',
                'الجمعية دي لسه مش متحققة، فمش بنوجّه طلبات تبرع ليها.',
                'That charity is not verified yet',
                409
            );
        }
    }

    gh_exec(
        'INSERT INTO donations (user_id, charity_id, crop, quantity, area, note, status, created_at)
         VALUES (?,?,?,?,?,?,?,?)',
        [(int) $user['id'], $charityId > 0 ? $charityId : null, $crop, $qty, $area, $note !== '' ? $note : null, 'open', gh_now()]
    );
    $id = gh_last_id();
    gh_audit('donation_create', ['id' => $id], (int) $user['id']);
    gh_ok(['donation' => ['id' => $id, 'status' => 'open']], 201);
}

function gh_donations_mine()
{
    gh_require_method('GET');
    $user = gh_require_role(['farmer', 'admin']);
    $rows = gh_all(
        'SELECT d.*, c.name AS charity_name FROM donations d LEFT JOIN charities c ON c.id = d.charity_id
         WHERE d.user_id = ? ORDER BY d.created_at DESC LIMIT 50',
        [(int) $user['id']]
    );
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'id'           => (int) $r['id'],
            'crop'         => $r['crop'],
            'quantity'     => $r['quantity'],
            'area'         => $r['area'],
            'note'         => $r['note'],
            'status'       => $r['status'],
            'charity_name' => $r['charity_name'],
            'created_at'   => $r['created_at'],
        ];
    }
    gh_ok(['items' => $items]);
}
