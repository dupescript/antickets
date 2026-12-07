<?php
/* Shared admin topbar (bell + admin menu). Needs $conn from the including page. */
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

$tb_h = function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};

$tb_pending = [];
$tb_completed = [];
$tb_orders = [];

try {
    $r = $conn->query("SELECT id, email FROM password_resets WHERE status = 'pending' AND expires_at > NOW() ORDER BY id DESC");
    if ($r) $tb_pending = $r->fetch_all(MYSQLI_ASSOC);

    $r = $conn->query("SELECT id, email FROM password_resets WHERE status = 'completed' ORDER BY id DESC");
    if ($r) $tb_completed = $r->fetch_all(MYSQLI_ASSOC);

    $r = $conn->query("
        SELECT o.id, e.title AS event_title, l.fullname AS user_name, o.payment_status AS status
        FROM orders o
        LEFT JOIN events e ON o.event_id = e.id
        LEFT JOIN login l ON o.user_id = l.id
        ORDER BY o.id DESC
        LIMIT 5
    ");
    if ($r) $tb_orders = $r->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $ex) {
    // missing tables: show an empty bell
}

$tb_return = $_SERVER['REQUEST_URI'] ?? 'admindashboard.php';
?>
<style>
.dropdown-wrapper { position: relative; }

.notification {
    width: 44px; height: 44px;
    background: transparent; border: none; border-radius: 10px;
    color: #102A43; font-size: 20px;
    display: flex; align-items: center; justify-content: center;
    position: relative; transition: background-color 150ms ease; cursor: pointer;
}
.notification:hover, .notification.active { background: #E8EFF6; }
.notification-dot {
    position: absolute; top: 6px; right: 6px;
    width: 8px; height: 8px; background: #FF8A00;
    border-radius: 50%; border: 1px solid white;
}

.topbar-admin {
    display: flex; align-items: center; gap: 12px;
    background: transparent; border: none; border-radius: 10px;
    min-height: 44px;
    padding: 5px 8px; font-family: inherit; font-size: 14px; font-weight: 600;
    color: #102A43; transition: background-color 150ms ease; cursor: pointer;
}
.topbar-admin:hover, .topbar-admin.active { background: #E8EFF6; }
.dropdown-chevron { font-size: 10px; color: #627D98; transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1); }
.topbar-admin.active .dropdown-chevron { transform: rotate(180deg); }

.dropdown-menu {
    display: none; position: absolute; top: calc(100% + 14px); right: 0;
    background: white; border: 1px solid #D9E2EC; border-radius: 14px;
    box-shadow: 0 10px 24px rgba(16,42,67,0.12); z-index: 1000; overflow: hidden;
}
.dropdown-menu.show { display: block; }

.notification-menu { width: 355px; max-width: calc(100vw - 30px); }
.dropdown-header {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 19px 20px; border-bottom: 1px solid #D9E2EC;
}
.dropdown-header h3 { font-family: 'Lora', serif; font-size: 17px; }
.dropdown-header span { font-size: 11px; color: #627D98; }
.notification-list { max-height: 330px; overflow-y: auto; }
.notification-item {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 16px 18px; border-bottom: 1px solid #E8EFF6;
    color: #102A43; text-decoration: none; transition: background-color 150ms ease;
}
.notification-item:hover { background: #F4F7FA; }
.notification-item-icon {
    width: 37px; height: 37px; min-width: 37px; border-radius: 10px;
    background: #FFE9D6; color: #FF8A00;
    display: flex; align-items: center; justify-content: center; font-size: 15px;
}
.notification-item-content { min-width: 0; }
.notification-item-content strong { display: block; font-size: 13px; margin-bottom: 5px; overflow-wrap: anywhere; }
.notification-item-content p { font-size: 12px; color: #627D98; line-height: 1.5; margin-bottom: 5px; overflow-wrap: anywhere; }
.notification-item-content small { font-size: 11px; color: #1976D2; font-weight: 700; }
.notification-item-content form button {
    min-height: 38px;
    padding: 7px 16px; border: 1px solid #D9E2EC; border-radius: 8px;
    background: #fff; color: #102A43; font-family: inherit; font-size: 12px;
    font-weight: 700; cursor: pointer; transition: background-color 150ms ease, transform 150ms cubic-bezier(0.23, 1, 0.32, 1);
}
.notification-item-content form button:active { transform: scale(0.97); }
.notification-item-content form button:hover { background: #E8EFF6; }
.notification-item-content form button[value="approve"],
.notification-item-content form button[value="ack"] { background: #102A43; color: #fff; border-color: #102A43; }
.notification-item-content form button[value="approve"]:hover,
.notification-item-content form button[value="ack"]:hover { background: #5a3326; }
.dropdown-empty { padding: 35px 20px; text-align: center; color: #627D98; }
.dropdown-empty i { display: block; font-size: 27px; margin-bottom: 12px; }
.dropdown-empty p { font-size: 13px; }
.dropdown-footer {
    display: flex; justify-content: center; align-items: center; gap: 9px;
    padding: 15px; background: #F4F7FA; color: #FF8A00;
    font-size: 12px; font-weight: 700; text-decoration: none;
}
.dropdown-footer:hover { background: #F4F7FA; }

.admin-menu { width: 245px; }
.admin-menu-header { display: flex; align-items: center; gap: 12px; padding: 19px; color: inherit; text-decoration: none; }
.admin-menu-avatar {
    width: 43px; height: 43px; min-width: 43px; border-radius: 50%;
    background: #102A43; color: white;
    display: flex; align-items: center; justify-content: center;
}
.admin-menu-header strong { font-size: 13px; }
.admin-menu-header p { font-size: 11px; color: #627D98; margin-top: 4px; }
.dropdown-divider { height: 1px; background: #D9E2EC; }
.admin-menu-link {
    display: flex; align-items: center; gap: 12px;
    padding: 15px 19px; color: #102A43; font-size: 13px; font-weight: 600;
    text-decoration: none; transition: background-color 150ms ease;
}
.admin-menu-link i { width: 18px; color: #102A43; text-align: center; }
.admin-menu-link:hover { background: #F4F7FA; }
.logout-link, .logout-link i { color: #FF8A00; }
@media (max-width: 600px) {
    .notification-menu { width: min(320px, calc(100vw - 24px)); right: -12px; }
}
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
}
</style>

<div class="dropdown-wrapper">

    <button type="button" class="notification" id="notificationBtn" title="Notifications"
            aria-label="Notifications" aria-expanded="false" aria-controls="notificationMenu">
        <i class="fa-solid fa-bell"></i>
        <?php if ($tb_orders || $tb_pending || $tb_completed): ?>
            <span class="notification-dot"></span>
        <?php endif; ?>
    </button>

    <div class="dropdown-menu notification-menu" id="notificationMenu">

        <div class="dropdown-header">
            <h3>Notifications</h3>
            <span>Recent Orders</span>
        </div>

        <div class="notification-list">

            <?php foreach ($tb_pending as $reset): ?>
                <div class="notification-item">
                    <div class="notification-item-icon"><i class="fa-solid fa-key"></i></div>
                    <div class="notification-item-content">
                        <strong>Password reset request</strong>
                        <p><?php echo $tb_h($reset['email']); ?></p>
                        <form method="post" action="admin_topbar_action.php" style="display:flex;gap:6px;margin-top:6px;">
                            <?php echo antickets_csrf_field(); ?>
                            <input type="hidden" name="reset_id" value="<?php echo (int)$reset['id']; ?>">
                            <input type="hidden" name="return" value="<?php echo $tb_h($tb_return); ?>">
                            <button type="submit" name="reset_action" value="approve">Approve</button>
                            <button type="submit" name="reset_action" value="reject">Reject</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php foreach ($tb_completed as $reset): ?>
                <div class="notification-item">
                    <div class="notification-item-icon"><i class="fa-solid fa-circle-check"></i></div>
                    <div class="notification-item-content">
                        <strong>Password changed</strong>
                        <p><?php echo $tb_h($reset['email']); ?> changed their password.</p>
                        <form method="post" action="admin_topbar_action.php" style="display:flex;gap:6px;margin-top:6px;">
                            <?php echo antickets_csrf_field(); ?>
                            <input type="hidden" name="reset_id" value="<?php echo (int)$reset['id']; ?>">
                            <input type="hidden" name="return" value="<?php echo $tb_h($tb_return); ?>">
                            <button type="submit" name="reset_action" value="ack">Approve</button>
                            <button type="submit" name="reset_action" value="dismiss">Dismiss</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php foreach ($tb_orders as $order): ?>
                <a href="sales.php" class="notification-item">
                    <div class="notification-item-icon"><i class="fa-solid fa-ticket"></i></div>
                    <div class="notification-item-content">
                        <strong><?php echo $tb_h($order['user_name'] ?? 'Guest'); ?></strong>
                        <p>Order #<?php echo (int)$order['id']; ?> — <?php echo $tb_h($order['event_title'] ?? 'General Event'); ?></p>
                        <small>Status: <?php echo $tb_h(ucfirst($order['status'] ?? 'Pending')); ?></small>
                    </div>
                </a>
            <?php endforeach; ?>

            <?php if (!$tb_orders && !$tb_pending && !$tb_completed): ?>
                <div class="dropdown-empty">
                    <i class="fa-regular fa-bell-slash"></i>
                    <p>No recent orders found.</p>
                </div>
            <?php endif; ?>

        </div>

        <a href="sales.php" class="dropdown-footer">
            View Sales <i class="fa-solid fa-arrow-right"></i>
        </a>

    </div>

</div>

<div class="dropdown-wrapper">

    <button type="button" class="topbar-admin" id="adminBtn" title="Admin Profile"
            aria-label="Admin Profile" aria-expanded="false" aria-controls="adminMenu">
        <div class="topbar-avatar"><i class="fa-solid fa-user"></i></div>
        <span>Admin</span>
        <i class="fa-solid fa-chevron-down dropdown-chevron"></i>
    </button>

    <div class="dropdown-menu admin-menu" id="adminMenu">

        <a href="adminaccount.php" class="admin-menu-header">
            <div class="admin-menu-avatar"><i class="fa-solid fa-user"></i></div>
            <div>
                <strong>Administrator</strong>
                <p>ANTICKETS Admin</p>
            </div>
        </a>

        <div class="dropdown-divider"></div>

        <a href="adminaccount.php" class="admin-menu-link">
            <i class="fa-solid fa-user-gear"></i> My Account
        </a>

        <a href="admindashboard.php" class="admin-menu-link">
            <i class="fa-solid fa-house"></i> Dashboard
        </a>
        <a href="supportmessages.php" class="admin-menu-link">
            <i class="fa-solid fa-envelope-open-text"></i> Support Messages
        </a>

        <div class="dropdown-divider"></div>

        <a href="../logout.php" class="admin-menu-link logout-link"
           onclick="return confirm('Are you sure you want to log out?');">
            <i class="fa-solid fa-right-from-bracket"></i> Log Out
        </a>

    </div>

</div>

<script>
(function () {
    var pairs = [
        [document.getElementById("notificationBtn"), document.getElementById("notificationMenu")],
        [document.getElementById("adminBtn"), document.getElementById("adminMenu")]
    ];

    function closeAll() {
        pairs.forEach(function (p) {
            p[1].classList.remove("show");
            p[0].classList.remove("active");
            p[0].setAttribute("aria-expanded", "false");
        });
    }

    pairs.forEach(function (p) {
        p[0].addEventListener("click", function (event) {
            event.stopPropagation();
            var open = !p[1].classList.contains("show");
            closeAll();
            if (open) {
                p[1].classList.add("show");
                p[0].classList.add("active");
                p[0].setAttribute("aria-expanded", "true");
            }
        });
    });

    document.addEventListener("click", function (event) {
        if (!event.target.closest(".dropdown-wrapper")) closeAll();
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeAll();
    });
})();
</script>
