<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

require_once __DIR__ . '/includes/config.php';
$conn = antickets_db_connect();

$event_id = $_GET['id'] ?? 0;
if (!$event_id) {
    $first = $conn->query("SELECT id FROM events ORDER BY id LIMIT 1")->fetch_assoc();
    $event_id = $first['id'] ?? 0;
}

$stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();

if (!$event) {
    die("Event not found.");
}

$is_logged_in = isset($_SESSION['username']);
$category = strtoupper($event['category'] ?? 'MUSICAL');

// Sports and concert events each have their own seat map layout
include __DIR__ . ($category === 'SPORTS' ? '/includes/seatselection_sports.php' : '/includes/seatselection_concert.php');
ob_end_flush();