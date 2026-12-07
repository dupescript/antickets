<?php
ob_start();
session_start();

$conn = new mysqli("localhost", "root", "", "user");
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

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
include __DIR__ . ($category === 'SPORTS' ? '/seatselection_sports.php' : '/seatselection_concert.php');
ob_end_flush();