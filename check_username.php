<?php
header('Content-Type: application/json; charset=utf-8');

define('ANTICKETS_LAZY_DB', true);
require_once __DIR__ . '/includes/config.php';
$conn = antickets_db_connect(false);
if (!$conn || $conn->connect_error) {
    echo json_encode(['exists' => false, 'error' => 'DB error']);
    exit;
}

$field = $_GET['field'] ?? 'username';
$value = trim($_GET['value'] ?? '');

if (!in_array($field, ['username', 'email'], true) || $value === '') {
    echo json_encode(['exists' => false]);
    exit;
}

$stmt = $conn->prepare("SELECT id FROM login WHERE $field = ? LIMIT 1");
$stmt->bind_param("s", $value);
$stmt->execute();
$stmt->store_result();
$exists = $stmt->num_rows > 0;
$stmt->close();
$conn->close();

echo json_encode(['exists' => $exists]);
