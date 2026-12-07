<?php
ob_start();
session_start();

$host = "localhost";
$user = "root";
$pass = "";
$db   = "user";

$conn = new mysqli($host, $user, $pass, $db);

$event_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($event_id > 0 && $conn && !$conn->connect_error) {
    // 1. Fetch image filename to delete file from disk
    $stmt = $conn->prepare("SELECT image FROM events WHERE id = ?");
    $stmt->bind_param("i", $event_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        if (!empty($row['image']) && file_exists("uploads/" . $row['image'])) {
            unlink("uploads/" . $row['image']); // Delete image file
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
ob_end_flush();
?>