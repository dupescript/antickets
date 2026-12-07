<?php
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reset_id"])) {
    if (!antickets_verify_csrf()) {
        http_response_code(403);
        die("Invalid security token.");
    }

    $action = $_POST["reset_action"] ?? "";
    $new_status = $action === "approve" ? "approved" : ($action === "dismiss" ? "dismissed" : ($action === "ack" ? "acknowledged" : "rejected"));
    $from_status = in_array($action, ["dismiss", "ack"], true) ? "completed" : "pending";
    $rid = (int)$_POST["reset_id"];

    if ($action === "approve") {
        $stmt = $conn->prepare("UPDATE password_resets SET status = 'approved', expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ? AND status = 'pending'");
        $stmt->bind_param("i", $rid);
        $stmt->execute();
        $approved = $stmt->affected_rows === 1;
        $stmt->close();

        if ($approved) {
            $q = $conn->prepare("SELECT email, token FROM password_resets WHERE id = ? LIMIT 1");
            if ($q) {
                $q->bind_param("i", $rid);
                $q->execute();
                $row = $q->get_result()->fetch_assoc();
                $q->close();

                if ($row && !empty($row['email']) && !empty($row['token'])) {
                    require_once __DIR__ . '/../includes/verification.php';
                    $reset_link = antickets_app_base_url() . '/reset_password.php?token=' . urlencode((string)$row['token']);
                    $safe_link = htmlspecialchars($reset_link, ENT_QUOTES, 'UTF-8');
                    $body = '<div style="font-family:Arial,sans-serif;background:#F4F7FA;padding:24px;">'
                          . '<div style="max-width:560px;margin:auto;background:#fff;border-radius:12px;padding:24px;">'
                          . '<h2 style="color:#102A43;margin-top:0;">Password Reset Approved</h2>'
                          . '<p>Your password reset request for ANTICKETS has been approved.</p>'
                          . '<p>Click the button below to set a new password (valid for 1 hour):</p>'
                          . '<p style="margin:24px 0;"><a href="' . $safe_link . '" style="background:#FF8A00;color:#102A43;padding:12px 24px;text-decoration:none;border-radius:8px;font-weight:bold;display:inline-block;">Reset Password</a></p>'
                          . '<p style="font-size:12px;word-break:break-all;"><a href="' . $safe_link . '">' . $safe_link . '</a></p>'
                          . '</div></div>';
                    $mailResult = antickets_send_mail((string)$row['email'], 'ANTICKETS User', 'ANTICKETS - Password Reset Link', $body);
                    if (!$mailResult['ok']) {
                        error_log('ANTICKETS approved reset email failed: ' . $mailResult['error']);
                    }
                }
            }
        }
    } else {
        $stmt = $conn->prepare("UPDATE password_resets SET status = ? WHERE id = ? AND status = ?");
        $stmt->bind_param("sis", $new_status, $rid, $from_status);
        $stmt->execute();
        $stmt->close();
    }
}

// only allow same-site relative paths to avoid open redirect
$return = (string)($_POST["return"] ?? "");
if ($return === "" || $return[0] !== "/" || strpos($return, "//") === 0 || strpos($return, "\\") !== false) {
    $return = "admindashboard.php";
}

header("Location: " . $return);
exit;
