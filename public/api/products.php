<?php

require_once __DIR__ . '/../../src/db.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$pdo = db();

function send_json($status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function get_input() {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?: [];
}

function validate_product($data, $is_update = false) {
    $errors = [];
    
    if (!$is_update || isset($data['name'])) {
        if (!isset($data['name']) || !is_string($data['name']) || trim($data['name']) === '') {
            $errors['name'] = 'Name is required.';
        } elseif (mb_strlen(trim($data['name'])) > 100) {
            $errors['name'] = 'Name must be 100 characters or less.';
        }
    }

    if (!$is_update || isset($data['price'])) {
        if (!isset($data['price']) || !is_numeric($data['price']) || (float)$data['price'] < 0) {
            $errors['price'] = 'Price must be a number greater than or equal to 0.';
        }
    }

    if (isset($data['stock'])) {
        if (!is_numeric($data['stock']) || (int)$data['stock'] < 0) {
            $errors['stock'] = 'Stock must be an integer greater than or equal to 0.';
        }
    }

    return $errors;
}

// 1. GET /api/products.php
if ($method === 'GET' && $id === null) {
    $stmt = $pdo->query("SELECT id, name, price, stock FROM products");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($products as &$p) {
        $p['id'] = (int)$p['id'];
        $p['price'] = (float)$p['price'];
        $p['stock'] = (int)$p['stock'];
    }
    send_json(200, $products);
}

// 2. GET /api/products.php?id=N
elseif ($method === 'GET' && $id !== null) {
    $stmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$product) {
        send_json(404, ['error' => 'not found']);
    }
    
    $product['id'] = (int)$product['id'];
    $product['price'] = (float)$product['price'];
    $product['stock'] = (int)$product['stock'];
    send_json(200, $product);
}

// 3. POST /api/products.php
elseif ($method === 'POST') {
    $data = get_input();
    $errors = validate_product($data);
    
    if (!empty($errors)) {
        send_json(422, ['error' => 'validation', 'fields' => $errors]);
    }

    $name = trim($data['name']);
    $price = (float)$data['price'];
    $stock = isset($data['stock']) ? (int)$data['stock'] : 0;

    $stmt = $pdo->prepare("INSERT INTO products (name, price, stock) VALUES (?, ?, ?)");
    $stmt->execute([$name, $price, $stock]);
    $newId = $pdo->lastInsertId();

    send_json(201, [
        'id' => (int)$newId,
        'name' => $name,
        'price' => $price,
        'stock' => $stock
    ]);
}

// 4. PUT /api/products.php?id=N
elseif ($method === 'PUT' && $id !== null) {
    $data = get_input();
    
    $stmt = $pdo->prepare("SELECT id FROM products WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        send_json(404, ['error' => 'not found']);
    }

    $errors = validate_product($data, true);
    if (!empty($errors)) {
        send_json(422, ['error' => 'validation', 'fields' => $errors]);
    }

    $updates = [];
    $params = [];
    
    if (isset($data['name'])) {
        $updates[] = "name = ?";
        $params[] = trim($data['name']);
    }
    if (isset($data['price'])) {
        $updates[] = "price = ?";
        $params[] = (float)$data['price'];
    }
    if (isset($data['stock'])) {
        $updates[] = "stock = ?";
        $params[] = (int)$data['stock'];
    }

    if (!empty($updates)) {
        $params[] = $id;
        $sql = "UPDATE products SET " . implode(", ", $updates) . " WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }

    $stmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $product['id'] = (int)$product['id'];
    $product['price'] = (float)$product['price'];
    $product['stock'] = (int)$product['stock'];
    send_json(200, $product);
}

// 5. DELETE /api/products.php?id=N
elseif ($method === 'DELETE' && $id !== null) {
    $stmt = $pdo->prepare("SELECT id FROM products WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        send_json(404, ['error' => 'not found']);
    }

    $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
    $stmt->execute([$id]);

    send_json(200, ['deleted' => true]);
}

else {
    send_json(405, ['error' => 'method not allowed']);
}
