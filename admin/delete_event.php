<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !antickets_verify_csrf()) {
    header("Location: eventmanagement.php");
    exit();
}

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

$event_id = isset($_POST['id']) ? intval($_POST['id']) : 0;

if ($event_id > 0 && $conn && !$conn->connect_error) {
    // 1. Fetch image filename to delete file from disk
    $stmt = $conn->prepare("SELECT image FROM events WHERE id = ?");
    $stmt->bind_param("i", $event_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $imgPath = !empty($row['image']) ? __DIR__ . '/../uploads/' . basename($row['image']) : '';
        if ($imgPath !== '' && file_exists($imgPath)) {
            unlink($imgPath); // Delete image file
        }
    }
    $stmt->close();

    // 2. Delete event from database
    $del_stmt = $conn->prepare("DELETE FROM events WHERE id = ?");
    $del_stmt->bind_param("i", $event_id);
    $del_stmt->execute();
    $del_stmt->close();
}

// Redirect back to main management page
header("Location: eventmanagement.php");
exit();
