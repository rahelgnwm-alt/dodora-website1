<?php
declare(strict_types=1);

function default_landing_photos(): array
{
    return [
        'heroMain' => 'img/hero-mother-toddler.webp',
        'routineBath' => 'img/scene-bath.webp',
        'routineLotion' => 'img/scene-lotion.webp',
        'routineHair' => 'img/scene-hair.webp',
        'routineReady' => 'img/toddler-joy.webp',
        'aboutMain' => 'img/toddler-joy.webp',
        'storyIng0' => 'img/ing-ginseng.webp',
        'storyIng1' => 'img/ing-aloe.webp',
        'storyIng2' => 'img/ing-centella.webp',
        'storyIng3' => 'img/ing-argan.webp',
    ];
}

function seed_default_products(PDO $pdo, bool $forceReset = false): void
{
    if ($forceReset) {
        $pdo->exec('DELETE FROM product_variants');
        $pdo->exec('DELETE FROM products');
    } else {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        if ($count > 0) {
            return;
        }
    }

    $jsonPath = __DIR__ . '/default_products.json';
    if (!file_exists($jsonPath)) {
        return;
    }
    $items = json_decode(file_get_contents($jsonPath) ?: '[]', true);
    if (!is_array($items)) {
        return;
    }

    $insProd = $pdo->prepare(
        'INSERT INTO products (id, handle, name, tagline, full_title, category, step, description_json, netto_json, bpom_json, images_json, sort_order)
         VALUES (:id, :handle, :name, :tagline, :full_title, :category, :step, :description_json, :netto_json, :bpom_json, :images_json, :sort_order)'
    );
    $insVar = $pdo->prepare(
        'INSERT INTO product_variants (id, product_id, title, price, compare_price, available, sort_order)
         VALUES (:id, :product_id, :title, :price, :compare_price, :available, :sort_order)'
    );

    foreach ($items as $pIdx => $p) {
        $insProd->execute([
            ':id' => (string) $p['id'],
            ':handle' => (string) $p['handle'],
            ':name' => (string) $p['name'],
            ':tagline' => (string) ($p['tagline'] ?? ''),
            ':full_title' => (string) ($p['fullTitle'] ?? ''),
            ':category' => (string) ($p['category'] ?? 'bath'),
            ':step' => (string) ($p['step'] ?? 'mandi'),
            ':description_json' => json_encode($p['description'] ?? [], JSON_UNESCAPED_UNICODE),
            ':netto_json' => json_encode($p['netto'] ?? [], JSON_UNESCAPED_UNICODE),
            ':bpom_json' => json_encode($p['bpom'] ?? [], JSON_UNESCAPED_UNICODE),
            ':images_json' => json_encode($p['images'] ?? [], JSON_UNESCAPED_UNICODE),
            ':sort_order' => $pIdx,
        ]);

        foreach (($p['variants'] ?? []) as $vIdx => $v) {
            $insVar->execute([
                ':id' => (string) $v['id'],
                ':product_id' => (string) $p['id'],
                ':title' => (string) $v['title'],
                ':price' => (int) ($v['price'] ?? 0),
                ':compare_price' => isset($v['compare']) && $v['compare'] !== null ? (int) $v['compare'] : null,
                ':available' => !empty($v['available']) ? 1 : 0,
                ':sort_order' => $vIdx,
            ]);
        }
    }
}

function seed_database(PDO $pdo): void
{
    // 1. Users
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $insUser = $pdo->prepare(
            'INSERT INTO users (id, name, email, password_hash, role, phone, address)
             VALUES (:id, :name, :email, :password_hash, :role, :phone, :address)'
        );
        $insUser->execute([
            ':id' => 'usr-admin-1',
            ':name' => 'Admin DODORA',
            ':email' => 'admin@dodora.id',
            ':password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
            ':role' => 'admin',
            ':phone' => '0811-9000-2026',
            ':address' => 'DODORA Official HQ, Jakarta, Indonesia',
        ]);
        $insUser->execute([
            ':id' => 'usr-cust-1',
            ':name' => 'Bunda Nadira',
            ':email' => 'bunda@dodora.id',
            ':password_hash' => password_hash('bunda123', PASSWORD_DEFAULT),
            ':role' => 'customer',
            ':phone' => '0812-8899-1020',
            ':address' => 'Jl. Kemang Timur No. 24, Bangka, Mampang Prapatan, Jakarta Selatan 12730',
        ]);
    }

    // 2. Products
    seed_default_products($pdo, false);

    // 3. Site Config (Landing Photos)
    $cfgCount = (int) $pdo->query('SELECT COUNT(*) FROM site_config')->fetchColumn();
    if ($cfgCount === 0) {
        $insCfg = $pdo->prepare('INSERT INTO site_config (config_key, config_value) VALUES (:k, :v)');
        foreach (default_landing_photos() as $k => $v) {
            $insCfg->execute([':k' => $k, ':v' => $v]);
        }
    }

    // 4. Orders
    $orderCount = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    if ($orderCount === 0) {
        $productsJson = file_get_contents(__DIR__ . '/default_products.json');
        $products = json_decode($productsJson ?: '[]', true) ?: [];
        $byHandle = [];
        foreach ($products as $p) {
            $byHandle[$p['handle']] = $p;
        }

        $bath = $byHandle['dodora-baby-and-kids-body-bath'] ?? $products[0];
        $shampoo = $byHandle['dodora-baby-and-kids-gentle-hair-shampoo'] ?? $products[0];
        $bundle = $byHandle['dodora-spesial-bundling-perawatan-kulit-harian-body-bath-lotion-multipurpose-balm'] ?? $products[0];

        $insOrd = $pdo->prepare(
            'INSERT INTO orders (id, customer_email, customer_name, phone, address, notes, created_at, subtotal, shipping_cost, total, courier, payment_method, tracking_number, status)
             VALUES (:id, :customer_email, :customer_name, :phone, :address, :notes, :created_at, :subtotal, :shipping_cost, :total, :courier, :payment_method, :tracking_number, :status)'
        );
        $insItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, variant_id, product_id, handle, name, variant_title, price, qty, image)
             VALUES (:order_id, :variant_id, :product_id, :handle, :name, :variant_title, :price, :qty, :image)'
        );
        $insEvt = $pdo->prepare(
            'INSERT INTO order_timeline (order_id, status, title, note, timestamp)
             VALUES (:order_id, :status, :title, :note, :timestamp)'
        );

        $sub1 = (int) $bath['variants'][0]['price'] + (int) $shampoo['variants'][0]['price'];
        $insOrd->execute([
            ':id' => 'DDR-261105-418',
            ':customer_email' => 'bunda@dodora.id',
            ':customer_name' => 'Bunda Nadira',
            ':phone' => '0812-8899-1020',
            ':address' => 'Jl. Kemang Timur No. 24, Bangka, Mampang Prapatan, Jakarta Selatan 12730',
            ':notes' => 'Tolong titip di pos sekuriti jika sedang tidur siang ya, terima kasih!',
            ':created_at' => '2026-11-05T09:15:00+07:00',
            ':subtotal' => $sub1,
            ':shipping_cost' => 12000,
            ':total' => $sub1 + 12000,
            ':courier' => 'SiCepat BEST',
            ':payment_method' => 'QRIS',
            ':tracking_number' => '004928174621',
            ':status' => 'shipped',
        ]);

        foreach ([$bath, $shampoo] as $prod) {
            $v = $prod['variants'][0];
            $insItem->execute([
                ':order_id' => 'DDR-261105-418',
                ':variant_id' => (string) $v['id'],
                ':product_id' => (string) $prod['id'],
                ':handle' => (string) $prod['handle'],
                ':name' => (string) $prod['name'],
                ':variant_title' => (string) $v['title'],
                ':price' => (int) $v['price'],
                ':qty' => 1,
                ':image' => (string) ($prod['images'][0] ?? ''),
            ]);
        }

        foreach ([
            ['confirmed', 'Pembayaran diterima & pesanan dikonfirmasi', 'Pembayaran QRIS terverifikasi otomatis.', '2026-11-05T09:16:00+07:00'],
            ['processing', 'Pesanan dikemas dengan bubble wrap aman', 'Quality check lulus oleh tim gudang DODORA Jakarta.', '2026-11-05T13:40:00+07:00'],
            ['shipped', 'Paket diserahkan ke kurir SiCepat BEST', 'Paket sedang dalam perjalanan menuju Hub Mampang, Jakarta Selatan (Resi: 004928174621).', '2026-11-06T08:20:00+07:00'],
        ] as [$st, $title, $note, $ts]) {
            $insEvt->execute([
                ':order_id' => 'DDR-261105-418',
                ':status' => $st,
                ':title' => $title,
                ':note' => $note,
                ':timestamp' => $ts,
            ]);
        }

        $sub2 = (int) $bundle['variants'][0]['price'];
        $insOrd->execute([
            ':id' => 'DDR-261021-109',
            ':customer_email' => 'bunda@dodora.id',
            ':customer_name' => 'Bunda Nadira',
            ':phone' => '0812-8899-1020',
            ':address' => 'Jl. Kemang Timur No. 24, Bangka, Mampang Prapatan, Jakarta Selatan 12730',
            ':notes' => null,
            ':created_at' => '2026-10-21T14:10:00+07:00',
            ':subtotal' => $sub2,
            ':shipping_cost' => 0,
            ':total' => $sub2,
            ':courier' => 'JNE Reguler (Gratis Ongkir)',
            ':payment_method' => 'BCA Virtual Account',
            ':tracking_number' => 'JP9938104728',
            ':status' => 'delivered',
        ]);

        $bv = $bundle['variants'][0];
        $insItem->execute([
            ':order_id' => 'DDR-261021-109',
            ':variant_id' => (string) $bv['id'],
            ':product_id' => (string) $bundle['id'],
            ':handle' => (string) $bundle['handle'],
            ':name' => (string) $bundle['name'],
            ':variant_title' => (string) $bv['title'],
            ':price' => (int) $bv['price'],
            ':qty' => 1,
            ':image' => (string) ($bundle['images'][0] ?? ''),
        ]);

        foreach ([
            ['confirmed', 'Pesanan dikonfirmasi', 'Pembayaran BCA Virtual Account berhasil diterima.', '2026-10-21T14:12:00+07:00'],
            ['processing', 'Pesanan sedang disiapkan', 'Paket bundling dikemas rapi di gudang DODORA.', '2026-10-21T16:30:00+07:00'],
            ['shipped', 'Dalam pengiriman kurir JNE', 'Paket dikirim dengan nomor resi JP9938104728.', '2026-10-22T09:05:00+07:00'],
            ['delivered', 'Paket telah diterima', 'Diterima langsung oleh Bunda Nadira.', '2026-10-23T15:22:00+07:00'],
        ] as [$st, $title, $note, $ts]) {
            $insEvt->execute([
                ':order_id' => 'DDR-261021-109',
                ':status' => $st,
                ':title' => $title,
                ':note' => $note,
                ':timestamp' => $ts,
            ]);
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/config.php';
    get_pdo();
    echo "DODORA MySQL database initialized & seeded successfully.\n";
}
