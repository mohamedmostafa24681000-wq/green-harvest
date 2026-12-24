<?php
// ممنوع الوصول المباشر من المتصفح. الملف ده بيتحمّل من الكود بس.
if (!defined('GH_APP')) { http_response_code(403); exit('Forbidden'); }
/**
 * سوق المحاصيل و الطلبات.
 * قواعد المخزون: الكمية بتتحجز وقت إنشاء الطلب (pending)، و بترجع للمحصول
 * لو الطلب اترفض أو اتلغى، و بتتثبت لو الطلب اكتمل.
 */

function gh_listing_public($row, $viewer = null)
{
    $out = [
        'id'           => (int) $row['id'],
        'crop'         => $row['crop'],
        'quantity_kg'  => (float) $row['quantity_kg'],
        'remaining_kg' => (float) $row['remaining_kg'],
        'price_per_kg' => (float) $row['price_per_kg'],
        'governorate'  => $row['governorate'],
        'area'         => $row['area'],
        'description'  => $row['description'],
        'status'       => $row['status'],
        'created_at'   => $row['created_at'],
        'seller'       => [
            'id'         => (int) $row['seller_id'],
            'name'       => isset($row['seller_name']) ? gh_first_name($row['seller_name']) : '',
            'verified'   => isset($row['seller_verified']) ? (int) $row['seller_verified'] === 1 : false,
        ],
        'is_mine'      => $viewer !== null && (int) $viewer['id'] === (int) $row['seller_id'],
    ];
    return $out;
}

function gh_market_listings()
{
    gh_require_method('GET');
    $viewer = gh_current_user();
    $page = max(1, gh_int(gh_input('page'), 1));
    $perPage = min(50, max(1, gh_int(gh_input('per_page'), 12)));
    $offset = ($page - 1) * $perPage;

    $where = [];
    $params = [];

    $status = gh_text(gh_input('status', 'active'), 20);
    if ($status === 'all') {
        $where[] = "l.status <> 'closed'";
    } elseif (in_array($status, ['active', 'sold', 'closed'], true)) {
        $where[] = 'l.status = ?';
        $params[] = $status;
    } else {
        $where[] = "l.status = 'active'";
    }

    $mine = gh_int(gh_input('mine'), 0);
    if ($mine === 1) {
        if ($viewer === null) {
            gh_fail('unauthorized', 'لازم تسجّل دخولك الأول', 'Please sign in first', 401);
        }
        $where[] = 'l.seller_id = ?';
        $params[] = (int) $viewer['id'];
    }

    $crop = gh_text(gh_input('crop'), 60);
    if ($crop !== '') {
        $where[] = 'l.crop LIKE ?';
        $params[] = '%' . $crop . '%';
    }
    $gov = gh_text(gh_input('governorate'), 60);
    if ($gov !== '') {
        $where[] = 'l.governorate = ?';
        $params[] = $gov;
    }
    $q = gh_text(gh_input('q'), 80);
    if ($q !== '') {
        $where[] = '(l.crop LIKE ? OR l.description LIKE ? OR l.area LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }

    $sqlWhere = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

    $countRow = gh_one('SELECT COUNT(*) AS c FROM listings l' . $sqlWhere, $params);
    $total = $countRow ? (int) $countRow['c'] : 0;

    $rows = gh_all(
        'SELECT l.*, u.name AS seller_name, u.phone_verified AS seller_verified
         FROM listings l JOIN users u ON u.id = l.seller_id' . $sqlWhere .
        ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset,
        $params
    );

    $items = [];
    foreach ($rows as $r) {
        $items[] = gh_listing_public($r, $viewer);
    }

    gh_ok([
        'items'    => $items,
        'page'     => $page,
        'per_page' => $perPage,
        'total'    => $total,
        'has_more' => ($offset + count($items)) < $total,
    ]);
}

function gh_market_listing_view()
{
    gh_require_method('GET');
    $id = gh_int(gh_input('id'), 0);
    if ($id <= 0) {
        gh_fail('validation', 'مطلوب رقم المحصول', 'Listing id required');
    }
    $row = gh_one(
        'SELECT l.*, u.name AS seller_name, u.phone_verified AS seller_verified
         FROM listings l JOIN users u ON u.id = l.seller_id WHERE l.id = ?',
        [$id]
    );
    if ($row === null) {
        gh_fail('not_found', 'المحصول ده مش موجود', 'Listing not found', 404);
    }
    gh_ok(['listing' => gh_listing_public($row, gh_current_user())]);
}

function gh_market_listing_create()
{
    gh_require_json_post();
    $user = gh_require_role(['farmer', 'admin']);
    gh_require_verified_phone($user);
    gh_rate_hit('listing_create', gh_ip() . '|' . $user['id'], 20, 3600);

    $crop = gh_text(gh_input('crop'), 120);
    $qty = gh_num(gh_input('quantity_kg'));
    $price = gh_num(gh_input('price_per_kg'));
    $gov = gh_text(gh_input('governorate'), 80);
    $area = gh_text(gh_input('area'), 120);
    $desc = gh_text(gh_input('description'), 1000);

    $errors = [];
    if (mb_strlen($crop) < 2) {
        $errors['crop'] = 'اكتب اسم المحصول';
    }
    if ($qty === null || $qty <= 0 || $qty > 1000000) {
        $errors['quantity_kg'] = 'الكمية لازم تكون رقم أكبر من صفر';
    }
    if ($price === null || $price < 0 || $price > 1000000) {
        $errors['price_per_kg'] = 'السعر لازم يكون رقم صحيح';
    }
    if ($gov === '') {
        $errors['governorate'] = 'اختار المحافظة';
    }
    if ($area === '') {
        $errors['area'] = 'اكتب المركز أو القرية';
    }
    if ($errors) {
        gh_fail('validation', 'راجع البيانات الناقصة', 'Please check the form', 422, ['fields' => $errors]);
    }

    $now = gh_now();
    gh_exec(
        'INSERT INTO listings (seller_id, crop, quantity_kg, remaining_kg, price_per_kg, governorate, area, description, status, created_at, updated_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$user['id'], $crop, $qty, $qty, $price, $gov, $area, $desc !== '' ? $desc : null, 'active', $now, $now]
    );
    $id = gh_last_id();
    gh_audit('listing_create', ['id' => $id], $user['id']);

    $row = gh_one(
        'SELECT l.*, u.name AS seller_name, u.phone_verified AS seller_verified
         FROM listings l JOIN users u ON u.id = l.seller_id WHERE l.id = ?',
        [$id]
    );
    gh_ok(['listing' => gh_listing_public($row, $user)], 201);
}

function gh_market_listing_close()
{
    gh_require_json_post();
    $user = gh_require_user();
    $id = gh_int(gh_input('id'), 0);

    $result = gh_tx(function () use ($id, $user) {
        $row = gh_one('SELECT * FROM listings WHERE id = ?' . gh_for_update(), [$id]);
        if ($row === null) {
            gh_fail('not_found', 'المحصول ده مش موجود', 'Listing not found', 404);
        }
        if ((int) $row['seller_id'] !== (int) $user['id']) {
            gh_fail('forbidden', 'المحصول ده مش بتاعك', 'Not your listing', 403);
        }
        if ($row['status'] === 'closed') {
            return $row;
        }
        $open = gh_one(
            "SELECT COUNT(*) AS c FROM orders WHERE listing_id = ? AND status IN ('pending','accepted')",
            [$id]
        );
        if ($open && (int) $open['c'] > 0) {
            gh_fail(
                'conflict',
                'فيه طلبات مفتوحة على المحصول ده. اقفلها الأول أو استنى لحد ما تخلص.',
                'This listing has open orders',
                409,
                ['open_orders' => (int) $open['c']]
            );
        }
        gh_exec('UPDATE listings SET status = ?, updated_at = ? WHERE id = ?', ['closed', gh_now(), $id]);
        $row['status'] = 'closed';
        return $row;
    });

    gh_audit('listing_close', ['id' => $id], $user['id']);
    gh_ok(['id' => (int) $id, 'status' => $result['status']]);
}

function gh_market_order_create()
{
    gh_require_json_post();
    $user = gh_require_user();
    gh_require_verified_phone($user);

    $listingId = gh_int(gh_input('listing_id'), 0);
    $qty = gh_num(gh_input('quantity_kg'));
    $note = gh_text(gh_input('note'), 500);

    if ($listingId <= 0) {
        gh_fail('validation', 'مطلوب رقم المحصول', 'Listing id required');
    }
    if ($qty === null || $qty <= 0) {
        gh_fail('validation', 'اكتب الكمية المطلوبة', 'Quantity required');
    }
    gh_rate_hit('order_create', gh_ip() . '|' . $user['id'], 60, 3600);

    $order = gh_tx(function () use ($listingId, $qty, $note, $user) {
        $listing = gh_one('SELECT * FROM listings WHERE id = ?' . gh_for_update(), [$listingId]);
        if ($listing === null) {
            gh_fail('not_found', 'المحصول ده مش موجود', 'Listing not found', 404);
        }
        if ((int) $listing['seller_id'] === (int) $user['id']) {
            gh_fail('forbidden', 'مش ممكن تطلب محصولك', 'You cannot order your own listing', 403);
        }
        if ($listing['status'] !== 'active') {
            gh_fail('conflict', 'المحصول ده مش متاح للبيع حالياً', 'Listing is not available', 409);
        }
        $remaining = (float) $listing['remaining_kg'];
        if ($qty > $remaining + 0.0001) {
            gh_fail(
                'conflict',
                'الكمية المطلوبة أكبر من المتاح',
                'Requested quantity exceeds available stock',
                409,
                ['available_kg' => $remaining]
            );
        }

        $unit = (float) $listing['price_per_kg'];
        $total = round($qty * $unit, 2);
        $newRemaining = round($remaining - $qty, 2);
        $newStatus = $newRemaining <= 0.0001 ? 'sold' : 'active';
        $now = gh_now();

        gh_exec(
            'INSERT INTO orders (listing_id, buyer_id, seller_id, quantity_kg, unit_price, total_price, status, note, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$listingId, $user['id'], $listing['seller_id'], $qty, $unit, $total, 'pending', $note !== '' ? $note : null, $now, $now]
        );
        $orderId = gh_last_id();
        gh_exec(
            'UPDATE listings SET remaining_kg = ?, status = ?, updated_at = ? WHERE id = ?',
            [$newRemaining, $newStatus, $now, $listingId]
        );
        return ['id' => $orderId, 'total_price' => $total, 'remaining_kg' => $newRemaining];
    });

    gh_audit('order_create', ['id' => $order['id'], 'listing' => $listingId], $user['id']);
    gh_ok(['order' => $order], 201);
}

function gh_market_orders()
{
    gh_require_method('GET');
    $user = gh_require_user();
    $box = gh_text(gh_input('box', 'outgoing'), 20);
    if (!in_array($box, ['outgoing', 'incoming'], true)) {
        gh_fail('validation', 'box لازم يكون incoming أو outgoing', 'Invalid box');
    }
    $status = gh_text(gh_input('status'), 20);
    $allowed = ['pending', 'accepted', 'rejected', 'completed', 'cancelled'];

    $params = [];
    if ($box === 'incoming') {
        $sql = 'SELECT o.*, l.crop, l.area AS listing_area, u.name AS buyer_name, u.phone AS buyer_phone
                FROM orders o JOIN listings l ON l.id = o.listing_id JOIN users u ON u.id = o.buyer_id
                WHERE o.seller_id = ?';
        $params[] = (int) $user['id'];
    } else {
        $sql = 'SELECT o.*, l.crop, l.area AS listing_area, u.name AS seller_name, u.phone AS seller_phone
                FROM orders o JOIN listings l ON l.id = o.listing_id JOIN users u ON u.id = o.seller_id
                WHERE o.buyer_id = ?';
        $params[] = (int) $user['id'];
    }
    if (in_array($status, $allowed, true)) {
        $sql .= ' AND o.status = ?';
        $params[] = $status;
    }
    $sql .= ' ORDER BY o.created_at DESC, o.id DESC LIMIT 100';

    $rows = gh_all($sql, $params);
    $items = [];
    foreach ($rows as $r) {
        $partyPhone = null;
        if (in_array($r['status'], ['accepted', 'completed'], true)) {
            $partyPhone = $box === 'incoming' ? $r['buyer_phone'] : $r['seller_phone'];
        }
        $items[] = [
            'id'          => (int) $r['id'],
            'listing_id'  => (int) $r['listing_id'],
            'crop'        => $r['crop'],
            'area'        => $r['listing_area'],
            'quantity_kg' => (float) $r['quantity_kg'],
            'unit_price'  => (float) $r['unit_price'],
            'total_price' => (float) $r['total_price'],
            'status'      => $r['status'],
            'note'        => $r['note'],
            'created_at'  => $r['created_at'],
            'counterpart' => [
                'name'  => gh_first_name($box === 'incoming' ? $r['buyer_name'] : $r['seller_name']),
                'phone' => $partyPhone,
            ],
        ];
    }
    gh_ok(['box' => $box, 'items' => $items]);
}

function gh_market_order_action()
{
    gh_require_json_post();
    $user = gh_require_user();
    $orderId = gh_int(gh_input('id'), 0);
    $action = gh_text(gh_input('action'), 20);

    $map = [
        'accept'   => ['from' => ['pending'], 'to' => 'accepted', 'actor' => 'seller'],
        'reject'   => ['from' => ['pending'], 'to' => 'rejected', 'actor' => 'seller'],
        'cancel'   => ['from' => ['pending', 'accepted'], 'to' => 'cancelled', 'actor' => 'both'],
        'complete' => ['from' => ['accepted'], 'to' => 'completed', 'actor' => 'buyer'],
    ];
    if (!isset($map[$action])) {
        gh_fail('validation', 'إجراء غير معروف', 'Unknown action');
    }
    $rule = $map[$action];

    $order = gh_tx(function () use ($orderId, $rule, $action, $user) {
        $o = gh_one('SELECT * FROM orders WHERE id = ?' . gh_for_update(), [$orderId]);
        if ($o === null) {
            gh_fail('not_found', 'الطلب ده مش موجود', 'Order not found', 404);
        }
        $isSeller = (int) $o['seller_id'] === (int) $user['id'];
        $isBuyer = (int) $o['buyer_id'] === (int) $user['id'];
        if (!$isSeller && !$isBuyer) {
            gh_fail('forbidden', 'الطلب ده مش بتاعك', 'Not your order', 403);
        }
        if ($rule['actor'] === 'seller' && !$isSeller) {
            gh_fail('forbidden', 'الإجراء ده للبائع فقط', 'Seller only', 403);
        }
        if ($rule['actor'] === 'buyer' && !$isBuyer) {
            gh_fail('forbidden', 'الإجراء ده للمشتري فقط', 'Buyer only', 403);
        }
        if (!in_array($o['status'], $rule['from'], true)) {
            gh_fail(
                'conflict',
                'الطلب في حالة مش بتسمح بالإجراء ده',
                'Order state does not allow this action',
                409,
                ['status' => $o['status']]
            );
        }

        $now = gh_now();
        gh_exec('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?', [$rule['to'], $now, $orderId]);

        // رجّع الكمية للمحصول لو الطلب اتلغى أو اترفض
        if ($rule['to'] === 'rejected' || $rule['to'] === 'cancelled') {
            $listing = gh_one('SELECT * FROM listings WHERE id = ?' . gh_for_update(), [(int) $o['listing_id']]);
            if ($listing !== null && $listing['status'] !== 'closed') {
                $back = round((float) $listing['remaining_kg'] + (float) $o['quantity_kg'], 2);
                $cap = (float) $listing['quantity_kg'];
                if ($back > $cap) {
                    $back = $cap;
                }
                $status = $back > 0.0001 ? 'active' : $listing['status'];
                gh_exec(
                    'UPDATE listings SET remaining_kg = ?, status = ?, updated_at = ? WHERE id = ?',
                    [$back, $status, $now, (int) $listing['id']]
                );
            }
        }
        $o['status'] = $rule['to'];
        return $o;
    });

    gh_audit('order_' . $action, ['id' => $orderId], $user['id']);
    gh_ok(['id' => (int) $orderId, 'status' => $order['status']]);
}

/* ---------- متابعة المحصول (للمشتري) ---------- */

function gh_market_follow()
{
    gh_require_json_post();
    $user = gh_require_user();
    $id = gh_int(gh_input('listing_id'), 0);
    if ($id <= 0) {
        gh_fail('validation', 'مطلوب رقم المحصول', 'Listing id required');
    }
    $listing = gh_one('SELECT id, seller_id FROM listings WHERE id = ?', [$id]);
    if ($listing === null) {
        gh_fail('not_found', 'المحصول ده مش موجود', 'Listing not found', 404);
    }
    if ((int) $listing['seller_id'] === (int) $user['id']) {
        gh_fail('validation', 'ده محصولك إنت، مش محتاج تتابعه', 'This is your own listing', 422);
    }
    try {
        $exists = gh_one('SELECT id FROM listing_follows WHERE user_id = ? AND listing_id = ?', [(int) $user['id'], $id]);
        if ($exists === null) {
            gh_exec('INSERT INTO listing_follows (user_id, listing_id, created_at) VALUES (?,?,?)', [(int) $user['id'], $id, gh_now()]);
        }
        gh_audit('listing_follow', ['listing_id' => $id], (int) $user['id']);
    } catch (Throwable $e) {
        gh_log('follow_failed', $e->getMessage());
        gh_fail('server_error', 'مقدرناش نسجّل المتابعة. جرّب تاني.', 'Could not save the follow', 500, gh_debug() ? ['debug' => $e->getMessage()] : []);
    }
    gh_ok(['following' => true, 'listing_id' => $id]);
}

function gh_market_unfollow()
{
    gh_require_json_post();
    $user = gh_require_user();
    $id = gh_int(gh_input('listing_id'), 0);
    if ($id <= 0) {
        gh_fail('validation', 'مطلوب رقم المحصول', 'Listing id required');
    }
    gh_exec('DELETE FROM listing_follows WHERE user_id = ? AND listing_id = ?', [(int) $user['id'], $id]);
    gh_ok(['following' => false, 'listing_id' => $id]);
}

function gh_market_following()
{
    $user = gh_require_user();
    $rows = gh_all('SELECT listing_id FROM listing_follows WHERE user_id = ? ORDER BY id DESC', [(int) $user['id']]);
    gh_ok(['ids' => array_map(function ($r) { return (int) $r['listing_id']; }, $rows)]);
}
