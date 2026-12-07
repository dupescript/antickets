<?php
header('Content-Type: application/json; charset=utf-8');

$conn = new mysqli("localhost", "root", "", "user");
if ($conn->connect_error) {
    echo json_encode(['exists' => false, 'error' => 'DB error']);
    exit;
}
$conn->set_charset("utf8mb4");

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
