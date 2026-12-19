<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/seed.php';

header('Content-Type: application/json; charset=utf-8');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function set_app_cookie(string $name, string $value, int $ttlSeconds): void
{
    $expires = $ttlSeconds > 0 ? time() + $ttlSeconds : time() - 3600;
    setcookie($name, $value, [
        'expires' => $expires,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function get_session_user(PDO $pdo): ?array
{
    $token = $_COOKIE['dodora_session'] ?? '';
    if ($token === '') {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.email, u.role, u.phone, u.address
         FROM user_sessions s
         JOIN users u ON u.id = s.user_id
         WHERE s.token = :t AND s.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([':t' => $token]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function require_auth(PDO $pdo): array
{
    $user = get_session_user($pdo);
    if (!$user) {
        json_out(['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
    }
    return $user;
}

function require_admin(PDO $pdo): array
{
    $user = require_auth($pdo);
    if (($user['role'] ?? '') !== 'admin') {
        json_out(['ok' => false, 'message' => 'Akses khusus admin.'], 403);
    }
    return $user;
}

function get_or_create_cart_token(bool $createIfMissing = true): string
{
    $token = $_COOKIE['dodora_cart'] ?? '';
    if ($token !== '' && preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        return $token;
    }
    if (!$createIfMissing) {
        return '';
    }
    $token = bin2hex(random_bytes(24));
    $_COOKIE['dodora_cart'] = $token;
    set_app_cookie('dodora_cart', $token, 60 * 60 * 24 * 30);
    return $token;
}

function fetch_all_products(PDO $pdo): array
{
    $rows = $pdo->query('SELECT * FROM products ORDER BY sort_order ASC, created_at DESC')->fetchAll();
    $varRows = $pdo->query('SELECT * FROM product_variants ORDER BY sort_order ASC')->fetchAll();

    $varsByProd = [];
    foreach ($varRows as $v) {
        $varsByProd[$v['product_id']][] = [
            'id' => $v['id'],
            'title' => $v['title'],
            'price' => (int) $v['price'],
            'compare' => $v['compare_price'] !== null ? (int) $v['compare_price'] : null,
            'available' => ((int) $v['available']) === 1,
        ];
    }

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => $r['id'],
            'handle' => $r['handle'],
            'name' => $r['name'],
            'tagline' => $r['tagline'],
            'fullTitle' => $r['full_title'],
            'category' => $r['category'],
            'step' => $r['step'],
            'description' => json_decode($r['description_json'], true) ?: [],
            'netto' => json_decode($r['netto_json'], true) ?: [],
            'bpom' => json_decode($r['bpom_json'], true) ?: [],
            'variants' => $varsByProd[$r['id']] ?? [],
            'images' => json_decode($r['images_json'], true) ?: [],
        ];
    }
    return $out;
}

function fetch_orders(PDO $pdo, ?string $emailFilter = null): array
{
    if ($emailFilter !== null) {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE LOWER(customer_email) = LOWER(:email) ORDER BY created_at DESC');
        $stmt->execute([':email' => $emailFilter]);
        $orders = $stmt->fetchAll();
    } else {
        $orders = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC')->fetchAll();
    }

    if (!$orders) {
        return [];
    }

    $itemsByOrder = [];
    $timelineByOrder = [];

    foreach ($pdo->query('SELECT * FROM order_items ORDER BY id ASC')->fetchAll() as $it) {
        $itemsByOrder[$it['order_id']][] = [
            'variantId' => $it['variant_id'],
            'productId' => $it['product_id'],
            'handle' => $it['handle'],
            'name' => $it['name'],
            'variantTitle' => $it['variant_title'],
            'price' => (int) $it['price'],
            'qty' => (int) $it['qty'],
            'image' => $it['image'],
        ];
    }

    foreach ($pdo->query('SELECT * FROM order_timeline ORDER BY id ASC')->fetchAll() as $ev) {
        $timelineByOrder[$ev['order_id']][] = [
            'status' => $ev['status'],
            'title' => $ev['title'],
            'note' => $ev['note'],
            'timestamp' => $ev['timestamp'],
        ];
    }

    $out = [];
    foreach ($orders as $o) {
        $out[] = [
            'id' => $o['id'],
            'customerEmail' => $o['customer_email'],
            'customerName' => $o['customer_name'],
            'phone' => $o['phone'],
            'address' => $o['address'],
            'notes' => $o['notes'] !== null ? $o['notes'] : null,
            'createdAt' => $o['created_at'],
            'items' => $itemsByOrder[$o['id']] ?? [],
            'subtotal' => (int) $o['subtotal'],
            'shippingCost' => (int) $o['shipping_cost'],
            'total' => (int) $o['total'],
            'courier' => $o['courier'],
            'paymentMethod' => $o['payment_method'],
            'trackingNumber' => $o['tracking_number'],
            'status' => $o['status'],
            'timeline' => $timelineByOrder[$o['id']] ?? [],
        ];
    }
    return $out;
}

function fetch_cart(PDO $pdo, string $cartToken): array
{
    if ($cartToken === '') {
        return [];
    }
    $stmt = $pdo->prepare('SELECT * FROM cart_items WHERE cart_token = :t ORDER BY id ASC');
    $stmt->execute([':t' => $cartToken]);
    $rows = $stmt->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'variantId' => $r['variant_id'],
            'productId' => $r['product_id'],
            'handle' => $r['handle'],
            'name' => $r['name'],
            'variantTitle' => $r['variant_title'],
            'price' => (int) $r['price'],
            'qty' => (int) $r['qty'],
            'image' => $r['image'],
        ];
    }
    return $out;
}

function slugify_handle(string $input): string
{
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $input) ?? '', '-'));
    return $slug !== '' ? $slug : 'produk-dodora';
}

try {
    $pdo = get_pdo();
} catch (Throwable $e) {
    json_out(['ok' => false, 'message' => 'Gagal terhubung ke database MySQL: ' . $e->getMessage()], 500);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Strip prefix up to /api
$apiPos = strpos($uriPath, '/api');
$route = $apiPos !== false ? substr($uriPath, $apiPos + 4) : $uriPath;
$route = '/' . ltrim($route, '/');
if ($route !== '/') {
    $route = rtrim($route, '/');
}

// ── Health ──
if ($route === '/health' && $method === 'GET') {
    json_out(['ok' => true, 'database' => DB_NAME]);
}

// ── Auth ──
if ($route === '/auth/me' && $method === 'GET') {
    json_out(['ok' => true, 'user' => get_session_user($pdo)]);
}

if ($route === '/auth/login' && $method === 'POST') {
    $body = read_json_body();
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $password = (string) ($body['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_out(['ok' => false, 'message' => 'Email atau kata sandi belum sesuai.'], 401);
    }

    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 14);
    $pdo->prepare('INSERT INTO user_sessions (token, user_id, expires_at) VALUES (:t, :uid, :exp)')
        ->execute([':t' => $token, ':uid' => $user['id'], ':exp' => $expiresAt]);

    set_app_cookie('dodora_session', $token, 60 * 60 * 24 * 14);
    unset($user['password_hash'], $user['created_at']);
    json_out(['ok' => true, 'user' => $user]);
}

if ($route === '/auth/register' && $method === 'POST') {
    $body = read_json_body();
    $name = trim((string) ($body['name'] ?? ''));
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $password = (string) ($body['password'] ?? '');
    $phone = trim((string) ($body['phone'] ?? ''));
    $address = trim((string) ($body['address'] ?? ''));

    if ($name === '' || $email === '' || strlen($password) < 6) {
        json_out(['ok' => false, 'message' => 'Lengkapi nama, email, dan kata sandi (minimal 6 karakter).'], 400);
    }

    $chk = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1');
    $chk->execute([':email' => $email]);
    if ($chk->fetch()) {
        json_out(['ok' => false, 'message' => 'Email ini sudah terdaftar. Silakan masuk.'], 409);
    }

    $id = 'usr-' . base_convert((string) (int) (microtime(true) * 1000), 10, 36);
    $pdo->prepare(
        'INSERT INTO users (id, name, email, password_hash, role, phone, address)
         VALUES (:id, :name, :email, :hash, :role, :phone, :address)'
    )->execute([
        ':id' => $id,
        ':name' => $name,
        ':email' => $email,
        ':hash' => password_hash($password, PASSWORD_DEFAULT),
        ':role' => 'customer',
        ':phone' => $phone,
        ':address' => $address,
    ]);

    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 14);
    $pdo->prepare('INSERT INTO user_sessions (token, user_id, expires_at) VALUES (:t, :uid, :exp)')
        ->execute([':t' => $token, ':uid' => $id, ':exp' => $expiresAt]);
    set_app_cookie('dodora_session', $token, 60 * 60 * 24 * 14);

    json_out([
        'ok' => true,
        'user' => [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'role' => 'customer',
            'phone' => $phone,
            'address' => $address,
        ],
    ], 201);
}

if ($route === '/auth/profile' && ($method === 'POST' || $method === 'PUT')) {
    $user = require_auth($pdo);
    $body = read_json_body();
    $name = trim((string) ($body['name'] ?? '')) ?: $user['name'];
    $phone = trim((string) ($body['phone'] ?? ''));
    $address = trim((string) ($body['address'] ?? ''));

    $pdo->prepare('UPDATE users SET name = :name, phone = :phone, address = :address WHERE id = :id')
        ->execute([':name' => $name, ':phone' => $phone, ':address' => $address, ':id' => $user['id']]);

    $user['name'] = $name;
    $user['phone'] = $phone;
    $user['address'] = $address;
    json_out(['ok' => true, 'user' => $user]);
}

if ($route === '/auth/logout' && $method === 'POST') {
    $token = $_COOKIE['dodora_session'] ?? '';
    if ($token !== '') {
        $pdo->prepare('DELETE FROM user_sessions WHERE token = :t')->execute([':t' => $token]);
    }
    set_app_cookie('dodora_session', '', -1);
    json_out(['ok' => true]);
}

// ── Products ──
if ($route === '/products' && $method === 'GET') {
    json_out(['ok' => true, 'products' => fetch_all_products($pdo)]);
}

if ($route === '/products' && $method === 'POST') {
    require_admin($pdo);
    $draft = read_json_body();
    $name = trim((string) ($draft['name'] ?? ''));
    if ($name === '') {
        json_out(['ok' => false, 'message' => 'Nama produk wajib diisi.'], 400);
    }

    $existingId = !empty($draft['id']) ? trim((string) $draft['id']) : '';
    $existing = null;
    if ($existingId !== '') {
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $existingId]);
        $existing = $stmt->fetch();
    }

    $id = $existing ? $existing['id'] : ('prd-' . base_convert((string) (int) (microtime(true) * 1000), 10, 36));
    $handle = $existing ? $existing['handle'] : slugify_handle('dodora-' . $name);

    if (!$existing) {
        $base = $handle;
        $n = 2;
        $chkHandle = $pdo->prepare('SELECT id FROM products WHERE handle = :h LIMIT 1');
        while (true) {
            $chkHandle->execute([':h' => $handle]);
            if (!$chkHandle->fetch()) {
                break;
            }
            $handle = $base . '-' . $n++;
        }
    }

    $tagline = trim((string) ($draft['tagline'] ?? '')) ?: 'Perawatan lembut untuk Si Kecil';
    $fullTitle = trim((string) ($draft['fullTitle'] ?? '')) ?: ('DODORA ' . $name);
    $category = in_array($draft['category'] ?? '', ['bath', 'hair', 'skin', 'bundle'], true) ? $draft['category'] : 'bath';
    $step = in_array($draft['step'] ?? '', ['mandi', 'lembap', 'rambut', 'bundle'], true) ? $draft['step'] : 'mandi';

    $description = array_values(array_filter(array_map(fn($x) => trim((string) $x), (array) ($draft['description'] ?? []))));
    $netto = array_values(array_filter(array_map(fn($x) => trim((string) $x), (array) ($draft['netto'] ?? []))));
    $bpom = array_values(array_filter(array_map(fn($x) => trim((string) $x), (array) ($draft['bpom'] ?? []))));
    $images = array_values(array_filter(array_map(fn($x) => trim((string) $x), (array) ($draft['images'] ?? []))));
    if (!$images) {
        $images = ['img/scene-bath.webp'];
    }

    $rawVariants = (array) ($draft['variants'] ?? []);
    $variants = [];
    if (count($rawVariants) > 0) {
        foreach ($rawVariants as $idx => $v) {
            $price = max(0, (int) round((float) ($v['price'] ?? 0)));
            $compare = isset($v['compare']) && (int) $v['compare'] > $price ? (int) round((float) $v['compare']) : null;
            $variants[] = [
                'id' => !empty($v['id']) ? (string) $v['id'] : ($id . '-v' . ($idx + 1)),
                'title' => trim((string) ($v['title'] ?? '')) ?: 'Satuan',
                'price' => $price,
                'compare' => $compare,
                'available' => !isset($v['available']) || (bool) $v['available'],
            ];
        }
    } else {
        $variants[] = [
            'id' => $id . '-v1',
            'title' => 'Satuan',
            'price' => 99000,
            'compare' => null,
            'available' => true,
        ];
    }

    $pdo->beginTransaction();
    try {
        if ($existing) {
            $pdo->prepare(
                'UPDATE products
                 SET name = :name, tagline = :tagline, full_title = :full_title, category = :category, step = :step,
                     description_json = :description_json, netto_json = :netto_json, bpom_json = :bpom_json, images_json = :images_json
                 WHERE id = :id'
            )->execute([
                ':id' => $id,
                ':name' => $name,
                ':tagline' => $tagline,
                ':full_title' => $fullTitle,
                ':category' => $category,
                ':step' => $step,
                ':description_json' => json_encode($description, JSON_UNESCAPED_UNICODE),
                ':netto_json' => json_encode($netto, JSON_UNESCAPED_UNICODE),
                ':bpom_json' => json_encode($bpom, JSON_UNESCAPED_UNICODE),
                ':images_json' => json_encode($images, JSON_UNESCAPED_UNICODE),
            ]);
            $pdo->prepare('DELETE FROM product_variants WHERE product_id = :pid')->execute([':pid' => $id]);
        } else {
            // Put newly created products at top
            $minSort = (int) $pdo->query('SELECT COALESCE(MIN(sort_order), 0) FROM products')->fetchColumn();
            $pdo->prepare(
                'INSERT INTO products (id, handle, name, tagline, full_title, category, step, description_json, netto_json, bpom_json, images_json, sort_order)
                 VALUES (:id, :handle, :name, :tagline, :full_title, :category, :step, :description_json, :netto_json, :bpom_json, :images_json, :sort_order)'
            )->execute([
                ':id' => $id,
                ':handle' => $handle,
                ':name' => $name,
                ':tagline' => $tagline,
                ':full_title' => $fullTitle,
                ':category' => $category,
                ':step' => $step,
                ':description_json' => json_encode($description, JSON_UNESCAPED_UNICODE),
                ':netto_json' => json_encode($netto, JSON_UNESCAPED_UNICODE),
                ':bpom_json' => json_encode($bpom, JSON_UNESCAPED_UNICODE),
                ':images_json' => json_encode($images, JSON_UNESCAPED_UNICODE),
                ':sort_order' => $minSort - 1,
            ]);
        }

        $insVar = $pdo->prepare(
            'INSERT INTO product_variants (id, product_id, title, price, compare_price, available, sort_order)
             VALUES (:id, :pid, :title, :price, :compare_price, :available, :sort_order)'
        );
        foreach ($variants as $idx => $v) {
            $insVar->execute([
                ':id' => $v['id'],
                ':pid' => $id,
                ':title' => $v['title'],
                ':price' => $v['price'],
                ':compare_price' => $v['compare'],
                ':available' => $v['available'] ? 1 : 0,
                ':sort_order' => $idx,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'Gagal menyimpan produk: ' . $e->getMessage()], 500);
    }

    $saved = [
        'id' => $id,
        'handle' => $handle,
        'name' => $name,
        'tagline' => $tagline,
        'fullTitle' => $fullTitle,
        'category' => $category,
        'step' => $step,
        'description' => $description,
        'netto' => $netto,
        'bpom' => $bpom,
        'variants' => $variants,
        'images' => $images,
    ];
    json_out(['ok' => true, 'product' => $saved, 'products' => fetch_all_products($pdo)]);
}

if ($route === '/products' && $method === 'DELETE') {
    require_admin($pdo);
    $id = trim((string) ($_GET['id'] ?? ''));
    if ($id === '') {
        json_out(['ok' => false, 'message' => 'ID produk tidak ditemukan.'], 400);
    }
    $pdo->prepare('DELETE FROM products WHERE id = :id')->execute([':id' => $id]);
    json_out(['ok' => true, 'products' => fetch_all_products($pdo)]);
}

if ($route === '/products/reset' && $method === 'POST') {
    require_admin($pdo);
    seed_default_products($pdo, true);
    json_out(['ok' => true, 'products' => fetch_all_products($pdo)]);
}

// ── Orders ──
if ($route === '/orders' && $method === 'GET') {
    $user = get_session_user($pdo);
    if (!$user) {
        json_out(['ok' => true, 'orders' => []]);
    }
    $orders = $user['role'] === 'admin' ? fetch_orders($pdo, null) : fetch_orders($pdo, $user['email']);
    json_out(['ok' => true, 'orders' => $orders]);
}

if ($route === '/orders' && $method === 'POST') {
    $body = read_json_body();
    $customerEmail = strtolower(trim((string) ($body['customerEmail'] ?? '')));
    $customerName = trim((string) ($body['customerName'] ?? ''));
    $phone = trim((string) ($body['phone'] ?? ''));
    $address = trim((string) ($body['address'] ?? ''));
    $notes = trim((string) ($body['notes'] ?? ''));
    $courier = trim((string) ($body['courier'] ?? ''));
    $shippingCost = max(0, (int) ($body['shippingCost'] ?? 0));
    $paymentMethod = trim((string) ($body['paymentMethod'] ?? ''));
    $items = (array) ($body['items'] ?? []);

    if ($customerEmail === '' || $customerName === '' || $phone === '' || $address === '' || !$items) {
        json_out(['ok' => false, 'message' => 'Data pesanan belum lengkap.'], 400);
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $id = 'DDR-' . $now->format('ymd') . '-' . random_int(100, 999);
    $resi = 'DDR' . random_int(100000000, 999999999);
    $subtotal = 0;
    foreach ($items as $it) {
        $subtotal += ((int) ($it['price'] ?? 0)) * ((int) ($it['qty'] ?? 1));
    }
    $total = $subtotal + $shippingCost;
    $createdAt = $now->format(DATE_ATOM);

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO orders (id, customer_email, customer_name, phone, address, notes, created_at, subtotal, shipping_cost, total, courier, payment_method, tracking_number, status)
             VALUES (:id, :email, :name, :phone, :address, :notes, :created_at, :subtotal, :shipping_cost, :total, :courier, :payment_method, :resi, :status)'
        )->execute([
            ':id' => $id,
            ':email' => $customerEmail,
            ':name' => $customerName,
            ':phone' => $phone,
            ':address' => $address,
            ':notes' => $notes !== '' ? $notes : null,
            ':created_at' => $createdAt,
            ':subtotal' => $subtotal,
            ':shipping_cost' => $shippingCost,
            ':total' => $total,
            ':courier' => $courier,
            ':payment_method' => $paymentMethod,
            ':resi' => $resi,
            ':status' => 'confirmed',
        ]);

        $insItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, variant_id, product_id, handle, name, variant_title, price, qty, image)
             VALUES (:order_id, :variant_id, :product_id, :handle, :name, :variant_title, :price, :qty, :image)'
        );
        foreach ($items as $it) {
            $insItem->execute([
                ':order_id' => $id,
                ':variant_id' => (string) ($it['variantId'] ?? ''),
                ':product_id' => (string) ($it['productId'] ?? ''),
                ':handle' => (string) ($it['handle'] ?? ''),
                ':name' => (string) ($it['name'] ?? ''),
                ':variant_title' => (string) ($it['variantTitle'] ?? ''),
                ':price' => (int) ($it['price'] ?? 0),
                ':qty' => max(1, (int) ($it['qty'] ?? 1)),
                ':image' => (string) ($it['image'] ?? ''),
            ]);
        }

        $pdo->prepare(
            'INSERT INTO order_timeline (order_id, status, title, note, timestamp)
             VALUES (:order_id, :status, :title, :note, :timestamp)'
        )->execute([
            ':order_id' => $id,
            ':status' => 'confirmed',
            ':title' => 'Pesanan berhasil dibuat & dikonfirmasi',
            ':note' => "Metode pembayaran {$paymentMethod} tercatat. Menunggu pengemasan gudang DODORA.",
            ':timestamp' => $createdAt,
        ]);

        // Also clear cart in MySQL if cart cookie exists
        $cartToken = get_or_create_cart_token(false);
        if ($cartToken !== '') {
            $pdo->prepare('DELETE FROM cart_items WHERE cart_token = :t')->execute([':t' => $cartToken]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'Gagal membuat pesanan: ' . $e->getMessage()], 500);
    }

    $created = [
        'id' => $id,
        'customerEmail' => $customerEmail,
        'customerName' => $customerName,
        'phone' => $phone,
        'address' => $address,
        'notes' => $notes !== '' ? $notes : null,
        'createdAt' => $createdAt,
        'items' => $items,
        'subtotal' => $subtotal,
        'shippingCost' => $shippingCost,
        'total' => $total,
        'courier' => $courier,
        'paymentMethod' => $paymentMethod,
        'trackingNumber' => $resi,
        'status' => 'confirmed',
        'timeline' => [[
            'status' => 'confirmed',
            'title' => 'Pesanan berhasil dibuat & dikonfirmasi',
            'note' => "Metode pembayaran {$paymentMethod} tercatat. Menunggu pengemasan gudang DODORA.",
            'timestamp' => $createdAt,
        ]],
    ];
    json_out(['ok' => true, 'order' => $created], 201);
}

if ($route === '/orders/status' && ($method === 'PATCH' || $method === 'POST')) {
    $user = require_auth($pdo);
    $body = read_json_body();
    $orderId = trim((string) ($body['orderId'] ?? ''));
    $status = trim((string) ($body['status'] ?? ''));
    $trackingNumber = trim((string) ($body['trackingNumber'] ?? ''));
    $customNote = trim((string) ($body['customNote'] ?? ''));

    $allowedStatuses = ['confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
    if ($orderId === '' || !in_array($status, $allowedStatuses, true)) {
        json_out(['ok' => false, 'message' => 'Status pesanan tidak valid.'], 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $orderId]);
    $ord = $stmt->fetch();
    if (!$ord) {
        json_out(['ok' => false, 'message' => 'Pesanan tidak ditemukan.'], 404);
    }

    if ($user['role'] !== 'admin') {
        $isOwner = strtolower($ord['customer_email']) === strtolower($user['email']);
        if (!$isOwner || $status !== 'delivered') {
            json_out(['ok' => false, 'message' => 'Tidak memiliki izin memperbarui status pesanan ini.'], 403);
        }
    }

    $nextResi = $trackingNumber !== '' ? $trackingNumber : $ord['tracking_number'];
    $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format(DATE_ATOM);

    $defaultTitles = [
        'confirmed' => 'Pesanan dikonfirmasi oleh Admin DODORA',
        'processing' => 'Pesanan sedang dikemas di gudang DODORA',
        'shipped' => 'Paket telah diserahkan ke kurir pengiriman',
        'delivered' => 'Paket telah tiba di alamat tujuan',
        'cancelled' => 'Pesanan dibatalkan',
    ];
    $statusLabels = [
        'confirmed' => 'Pesanan Dikonfirmasi',
        'processing' => 'Sedang Dikemas',
        'shipped' => 'Dalam Pengiriman',
        'delivered' => 'Pesanan Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    $note = $customNote !== ''
        ? $customNote
        : ($status === 'shipped'
            ? "Nomor resi pengiriman: {$nextResi} ({$ord['courier']})."
            : $statusLabels[$status]);

    $pdo->prepare('UPDATE orders SET status = :st, tracking_number = :resi WHERE id = :id')
        ->execute([':st' => $status, ':resi' => $nextResi, ':id' => $orderId]);

    $pdo->prepare(
        'INSERT INTO order_timeline (order_id, status, title, note, timestamp)
         VALUES (:order_id, :status, :title, :note, :timestamp)'
    )->execute([
        ':order_id' => $orderId,
        ':status' => $status,
        ':title' => $defaultTitles[$status],
        ':note' => $note,
        ':timestamp' => $now,
    ]);

    $orders = $user['role'] === 'admin' ? fetch_orders($pdo, null) : fetch_orders($pdo, $user['email']);
    json_out(['ok' => true, 'orders' => $orders]);
}

// ── Cart ──
if ($route === '/cart' && $method === 'GET') {
    $token = get_or_create_cart_token(true);
    json_out(['ok' => true, 'items' => fetch_cart($pdo, $token)]);
}

if ($route === '/cart/add' && $method === 'POST') {
    $token = get_or_create_cart_token(true);
    $body = read_json_body();
    $variantId = trim((string) ($body['variantId'] ?? ''));
    $qty = max(1, (int) ($body['qty'] ?? 1));
    if ($variantId === '') {
        json_out(['ok' => false, 'message' => 'Varian tidak valid.'], 400);
    }

    $chk = $pdo->prepare('SELECT qty FROM cart_items WHERE cart_token = :t AND variant_id = :vid LIMIT 1');
    $chk->execute([':t' => $token, ':vid' => $variantId]);
    $cur = $chk->fetch();
    $nextQty = ($cur ? (int) $cur['qty'] : 0) + $qty;
    if ($nextQty > 20) {
        json_out(['ok' => false, 'message' => 'Maksimal 20 pcs per produk dalam satu pesanan.'], 400);
    }

    if ($cur) {
        $pdo->prepare('UPDATE cart_items SET qty = :qty WHERE cart_token = :t AND variant_id = :vid')
            ->execute([':qty' => $nextQty, ':t' => $token, ':vid' => $variantId]);
    } else {
        $pdo->prepare(
            'INSERT INTO cart_items (cart_token, variant_id, product_id, handle, name, variant_title, price, qty, image)
             VALUES (:t, :vid, :pid, :handle, :name, :vtitle, :price, :qty, :image)'
        )->execute([
            ':t' => $token,
            ':vid' => $variantId,
            ':pid' => (string) ($body['productId'] ?? ''),
            ':handle' => (string) ($body['handle'] ?? ''),
            ':name' => (string) ($body['name'] ?? ''),
            ':vtitle' => (string) ($body['variantTitle'] ?? ''),
            ':price' => (int) ($body['price'] ?? 0),
            ':qty' => $qty,
            ':image' => (string) ($body['image'] ?? ''),
        ]);
    }

    json_out(['ok' => true, 'items' => fetch_cart($pdo, $token)]);
}

if ($route === '/cart/qty' && ($method === 'PUT' || $method === 'PATCH')) {
    $token = get_or_create_cart_token(true);
    $body = read_json_body();
    $variantId = trim((string) ($body['variantId'] ?? ''));
    $qty = (int) ($body['qty'] ?? 0);

    if ($qty <= 0) {
        $pdo->prepare('DELETE FROM cart_items WHERE cart_token = :t AND variant_id = :vid')
            ->execute([':t' => $token, ':vid' => $variantId]);
    } else {
        $pdo->prepare('UPDATE cart_items SET qty = :qty WHERE cart_token = :t AND variant_id = :vid')
            ->execute([':qty' => min(20, $qty), ':t' => $token, ':vid' => $variantId]);
    }
    json_out(['ok' => true, 'items' => fetch_cart($pdo, $token)]);
}

if ($route === '/cart/item' && $method === 'DELETE') {
    $token = get_or_create_cart_token(true);
    $variantId = trim((string) ($_GET['variantId'] ?? ''));
    $pdo->prepare('DELETE FROM cart_items WHERE cart_token = :t AND variant_id = :vid')
        ->execute([':t' => $token, ':vid' => $variantId]);
    json_out(['ok' => true, 'items' => fetch_cart($pdo, $token)]);
}

if ($route === '/cart' && $method === 'DELETE') {
    $token = get_or_create_cart_token(false);
    if ($token !== '') {
        $pdo->prepare('DELETE FROM cart_items WHERE cart_token = :t')->execute([':t' => $token]);
    }
    json_out(['ok' => true, 'items' => []]);
}

// ── Site Config (Landing Photos) ──
if ($route === '/site-config' && $method === 'GET') {
    $defaults = default_landing_photos();
    $rows = $pdo->query('SELECT config_key, config_value FROM site_config')->fetchAll();
    foreach ($rows as $r) {
        if (array_key_exists($r['config_key'], $defaults)) {
            $defaults[$r['config_key']] = $r['config_value'];
        }
    }
    json_out(['ok' => true, 'photos' => $defaults]);
}

if ($route === '/site-config' && ($method === 'PUT' || $method === 'POST')) {
    require_admin($pdo);
    $body = read_json_body();
    $key = trim((string) ($body['key'] ?? ''));
    $src = trim((string) ($body['src'] ?? ''));
    $defaults = default_landing_photos();
    if (!array_key_exists($key, $defaults) || $src === '') {
        json_out(['ok' => false, 'message' => 'Key atau sumber foto tidak valid.'], 400);
    }

    $pdo->prepare(
        'INSERT INTO site_config (config_key, config_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)'
    )->execute([':k' => $key, ':v' => $src]);

    $rows = $pdo->query('SELECT config_key, config_value FROM site_config')->fetchAll();
    foreach ($rows as $r) {
        if (array_key_exists($r['config_key'], $defaults)) {
            $defaults[$r['config_key']] = $r['config_value'];
        }
    }
    json_out(['ok' => true, 'photos' => $defaults]);
}

if ($route === '/site-config/reset' && $method === 'POST') {
    require_admin($pdo);
    $body = read_json_body();
    $key = isset($body['key']) ? trim((string) $body['key']) : '';
    $defaults = default_landing_photos();

    if ($key !== '' && array_key_exists($key, $defaults)) {
        $pdo->prepare(
            'INSERT INTO site_config (config_key, config_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)'
        )->execute([':k' => $key, ':v' => $defaults[$key]]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO site_config (config_key, config_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)'
        );
        foreach ($defaults as $k => $v) {
            $stmt->execute([':k' => $k, ':v' => $v]);
        }
    }

    $rows = $pdo->query('SELECT config_key, config_value FROM site_config')->fetchAll();
    foreach ($rows as $r) {
        if (array_key_exists($r['config_key'], $defaults)) {
            $defaults[$r['config_key']] = $r['config_value'];
        }
    }
    json_out(['ok' => true, 'photos' => $defaults]);
}

json_out(['ok' => false, 'message' => 'Endpoint tidak ditemukan: ' . $method . ' ' . $route], 404);
