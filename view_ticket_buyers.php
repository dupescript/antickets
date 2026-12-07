
<?php
ob_start();
session_start();

$host = "localhost";
$user = "root";
$pass = "";
$db = "user";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function hasColumn($conn, $table, $column) {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
          AND column_name = ?
    ");

    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)$row["total"] > 0;
}

/* =========================
   GET EVENT ID
========================= */

$event_id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$event_id || $event_id <= 0) {
    header("Location: eventmanagement.php");
    exit;
}

/* =========================
   FETCH EVENT
========================= */

$stmt = $conn->prepare("
    SELECT id, title, category, event_date, venue
    FROM events
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $event_id);
$stmt->execute();

$event = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$event) {
    header("Location: eventmanagement.php");
    exit;
}

/* =========================
   DETECT BUYER RELATIONSHIP
========================= */

$has_user_id = hasColumn($conn, "orders", "user_id");
$has_login_id = hasColumn($conn, "orders", "login_id");
$has_buyer_name = hasColumn($conn, "orders", "fullname");
$has_buyer_email = hasColumn($conn, "orders", "email");
$has_order_id = hasColumn($conn, "orders", "id");

$join_sql = "";
$buyer_name_sql = "'Not available'";
$buyer_email_sql = "''";
$buyer_id_sql = "NULL";

if ($has_user_id || $has_login_id) {

    $buyer_column = $has_user_id ? "user_id" : "login_id";

    $join_sql = "
        LEFT JOIN login u
            ON u.id = o.$buyer_column
    ";

    $buyer_name_sql = "u.fullname";
    $buyer_email_sql = "u.email";
    $buyer_id_sql = "o.$buyer_column";

} elseif ($has_buyer_name || $has_buyer_email) {

    if ($has_buyer_name) {
        $buyer_name_sql = "o.fullname";
    }

    if ($has_buyer_email) {
        $buyer_email_sql = "o.email";
    }
}

/* =========================
   FETCH TICKET PURCHASES
========================= */

$order_id_sql = $has_order_id ? "o.id" : "NULL";

$sql = "
    SELECT
        $order_id_sql AS order_id,
        $buyer_id_sql AS buyer_id,
        $buyer_name_sql AS buyer_name,
        $buyer_email_sql AS buyer_email,
        o.quantity,
        o.total_price,
        o.created_at
    FROM orders o
    $join_sql
    WHERE o.event_id = ?
    ORDER BY o.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $event_id);
$stmt->execute();

$result = $stmt->get_result();

$buyers = [];

$total_orders = 0;
$total_tickets = 0;
$total_revenue = 0;

while ($row = $result->fetch_assoc()) {

    $buyers[] = $row;

    $total_orders++;
    $total_tickets += (int)$row["quantity"];
    $total_revenue += (float)$row["total_price"];
}

$stmt->close();

/* =========================
   SEARCH
========================= */

$search = trim($_GET["search"] ?? "");

if ($search !== "") {

    $buyers = array_values(array_filter(
        $buyers,
        function($row) use ($search) {

            $text = implode(" ", [
                $row["order_id"] ?? "",
                $row["buyer_id"] ?? "",
                $row["buyer_name"] ?? "",
                $row["buyer_email"] ?? ""
            ]);

            return stripos($text, $search) !== false;
        }
    ));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Ticket Buyers | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

:root {
    --red: #FF8A00;
    --yellow: #FF8A00;
    --cream: #F4F7FA;
    --navy: #102A43;
    --blue: #1976D2;
    --tan: #D9E2EC;
    --brown: #102A43;
    --white: #FFFFFF;
    --border: #D9E2EC;
    --muted: #627D98;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: "DM Sans", sans-serif;
    background: #F4F7FA;
    color: var(--navy);
}

a {
    text-decoration: none;
}

button,
input {
    font-family: inherit;
}

/* =========================
   SIDEBAR
========================= */

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 250px;
    height: 100vh;
    background: var(--brown);
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.sidebar-logo {
    height: 90px;
    display: flex;
    align-items: center;
    padding: 15px 25px;
    border-bottom: 1px solid rgba(255,255,255,.12);
}

.sidebar-logo img {
    width: 150px;
    max-height: 65px;
    object-fit: contain;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 25px 20px;
    border-bottom: 1px solid rgba(255,255,255,.12);
    color: white;
}

.profile-icon {
    width: 43px;
    height: 43px;
    border: 1px solid rgba(255,255,255,.6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.profile-name {
    font-size: 16px;
    font-weight: 700;
}

.profile-role {
    font-size: 12px;
    color: var(--tan);
    margin-top: 4px;
}

.sidebar-menu {
    padding: 20px 12px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 17px;
    color: #E8EFF6;
    font-size: 14px;
    border-radius: 9px;
    margin-bottom: 7px;
    transition: .2s;
}

.sidebar-menu a i {
    width: 20px;
    text-align: center;
    font-size: 18px;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.12);
}

.sidebar-menu a.active {
    background: var(--cream);
    color: var(--brown);
    font-weight: 700;
    border-left: 4px solid var(--yellow);
}

/* =========================
   MAIN
========================= */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

.topbar {
    height: 75px;
    background: #F4F7FA;
    border-bottom: 1px solid var(--border);
    padding: 0 35px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.topbar-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--brown);
}

.topbar-admin {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    font-weight: 600;
}

.topbar-avatar {
    width: 35px;
    height: 35px;
    background: var(--brown);
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.content {
    max-width: 1500px;
    padding: 35px;
    margin: auto;
}

/* =========================
   PAGE HEADER
========================= */

.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 28px;
}

.page-label {
    color: #627D98;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 4px;
    margin-bottom: 12px;
}

.page-heading h1 {
    font-family: "Lora", serif;
    font-size: 34px;
    margin-bottom: 9px;
}

.page-heading p {
    color: var(--muted);
    font-size: 14px;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 12px 17px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: white;
    color: var(--brown);
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
}

.back-btn:hover {
    background: #E8EFF6;
}

/* =========================
   EVENT INFO
========================= */

.event-info {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 23px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 17px;
}

.event-icon {
    width: 55px;
    height: 55px;
    min-width: 55px;
    border-radius: 12px;
    background: var(--cream);
    color: var(--red);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.event-info h2 {
    font-family: "Lora", serif;
    font-size: 20px;
    margin-bottom: 8px;
}

.event-info p {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.8;
}

/* =========================
   STATS
========================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 23px;
    display: flex;
    align-items: center;
    gap: 16px;
}

.stat-icon {
    width: 49px;
    height: 49px;
    min-width: 49px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.stat-icon.red {
    background: #FFE9D6;
    color: var(--red);
}

.stat-icon.blue {
    background: #E6EFF2;
    color: var(--blue);
}

.stat-icon.yellow {
    background: #F4F7FA;
    color: #E67400;
}

.stat-label {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 7px;
}

.stat-value {
    font-family: "Lora", serif;
    font-size: 25px;
    font-weight: 700;
}

/* =========================
   TABLE CARD
========================= */

.table-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
}

.table-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 22px;
}

.table-heading h2 {
    font-family: "Lora", serif;
    font-size: 21px;
    margin-bottom: 6px;
}

.table-heading p {
    font-size: 12px;
    color: var(--muted);
}

.search-form {
    display: flex;
    align-items: center;
    gap: 9px;
}

.search-input {
    height: 42px;
    width: 235px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #F4F7FA;
    font-size: 13px;
    outline: none;
}

.search-input:focus {
    border-color: var(--red);
}

.search-btn {
    height: 42px;
    padding: 0 17px;
    background: var(--red);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.search-btn:hover {
    background: #E67400;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.buyers-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 780px;
}

.buyers-table thead {
    background: #E8EFF6;
}

.buyers-table th {
    padding: 15px;
    text-align: left;
    font-size: 12px;
    color: var(--brown);
    white-space: nowrap;
}

.buyers-table td {
    padding: 17px 15px;
    border-bottom: 1px solid #E8EFF6;
    font-size: 13px;
}

.buyers-table tbody tr:last-child td {
    border-bottom: none;
}

.buyers-table tbody tr:hover {
    background: #FFFAF2;
}

.buyer-cell {
    display: flex;
    align-items: center;
    gap: 11px;
}

.buyer-avatar {
    width: 36px;
    height: 36px;
    min-width: 36px;
    border-radius: 50%;
    background: var(--cream);
    color: var(--brown);
    display: flex;
    align-items: center;
    justify-content: center;
}

.buyer-name {
    font-weight: 700;
    margin-bottom: 4px;
}

.buyer-id {
    font-size: 11px;
    color: var(--muted);
}

.amount {
    font-weight: 700;
    color: var(--red);
}

.quantity-badge {
    display: inline-block;
    background: #E6EFF2;
    color: var(--blue);
    border-radius: 20px;
    padding: 6px 12px;
    font-size: 12px;
    font-weight: 700;
}

.empty-state {
    padding: 45px !important;
    text-align: center;
    color: var(--muted);
}

.empty-state i {
    display: block;
    font-size: 28px;
    margin-bottom: 12px;
}

/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1000px) {

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .table-heading {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (max-width: 850px) {

    .sidebar {
        width: 75px;
    }

    .sidebar-logo {
        padding: 12px;
    }

    .sidebar-logo img {
        width: 50px;
    }

    .admin-profile {
        justify-content: center;
        padding: 20px 8px;
    }

    .admin-profile > div:last-child {
        display: none;
    }

    .sidebar-menu a {
        justify-content: center;
        padding: 15px 10px;
    }

    .sidebar-menu a span {
        display: none;
    }

    .sidebar-menu a i {
        font-size: 21px;
    }

    .main {
        margin-left: 75px;
    }

    .content {
        padding: 25px 20px;
    }
}

@media (max-width: 650px) {

    .topbar {
        padding: 0 18px;
    }

    .page-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .page-heading h1 {
        font-size: 27px;
    }

    .table-card {
        padding: 18px;
    }

    .search-form {
        width: 100%;
    }

    .search-input {
        width: 100%;
        min-width: 0;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="sidebar-logo">
        <img src="antickets_logo.png" alt="ANTICKETS Logo">
    </div>

    <a href="adminaccount.php" class="admin-profile" title="Admin Profile" style="text-decoration:none;color:inherit;">

        <div class="profile-icon">
            <i class="fa-solid fa-user"></i>
        </div>

        <div>

            <div class="profile-name">Admin</div>
            <div class="profile-role">Administrator</div>

        </div>

    </a>

    <nav class="sidebar-menu">

        <a href="admindashboard.php">
            <i class="fa-solid fa-house"></i>
            <span>Dashboard</span>
        </a>

        <a href="eventmanagement.php" class="active">
            <i class="fa-regular fa-calendar-days"></i>
            <span>Event Management</span>
        </a>

        <a href="ticketinventory.php">
            <i class="fa-solid fa-ticket"></i>
            <span>Ticket Inventory</span>
        </a>

        <a href="usermanagement.php">
            <i class="fa-solid fa-users"></i>
            <span>User Management</span>
        </a>

        <a href="sales.php">
            <i class="fa-solid fa-chart-column"></i>
            <span>Sales</span>
        </a>

                <a href="supportmessages.php">
            <i class="fa-solid fa-envelope-open-text"></i>
            <span>Support Messages</span>
        </a>

<a href="adminaccount.php">
            <i class="fa-solid fa-gear"></i>
            <span>Account</span>
        </a>

    </nav>

</aside>

<!-- MAIN -->

<div class="main">

    <header class="topbar">

        <div class="topbar-title">
            Event Management / Ticket Buyers
        </div>

        <div class="topbar-right" style="display:flex;align-items:center;gap:22px;">
            <?php include 'admin_topbar.php'; ?>
        </div>

    </header>

    <main class="content">

        <!-- PAGE HEADING -->

        <section class="page-heading">

            <div>

                <div class="page-label">
                    EVENT MANAGEMENT
                </div>

                <h1>Ticket Buyers</h1>

                <p>
                    View purchase records for this event.
                </p>

            </div>

            <a href="eventmanagement.php" class="back-btn">

                <i class="fa-solid fa-arrow-left"></i>

                Back to Events

            </a>

        </section>

        <!-- EVENT INFO -->

        <section class="event-info">

            <div class="event-icon">
                <i class="fa-regular fa-calendar-check"></i>
            </div>

            <div>

                <h2>
                    <?php echo e($event["title"]); ?>
                </h2>

                <p>
                    Event ID: #<?php echo (int)$event_id; ?>
                    &nbsp; | &nbsp;
                    <?php echo e($event["category"] ?? ""); ?>
                    &nbsp; | &nbsp;
                    <?php echo e($event["venue"] ?? ""); ?>
                </p>

            </div>

        </section>

        <!-- STATISTICS -->

        <section class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="fa-solid fa-receipt"></i>
                </div>

                <div>

                    <div class="stat-label">
                        Total Purchases
                    </div>

                    <div class="stat-value">
                        <?php echo number_format($total_orders); ?>
                    </div>

                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon blue">
                    <i class="fa-solid fa-ticket"></i>
                </div>

                <div>

                    <div class="stat-label">
                        Tickets Sold
                    </div>

                    <div class="stat-value">
                        <?php echo number_format($total_tickets); ?>
                    </div>

                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon yellow">
                    <i class="fa-solid fa-peso-sign"></i>
                </div>

                <div>

                    <div class="stat-label">
                        Total Sales
                    </div>

                    <div class="stat-value">
                        ₱<?php echo number_format($total_revenue, 2); ?>
                    </div>

                </div>

            </div>

        </section>

        <!-- BUYERS TABLE -->

        <section class="table-card">

            <div class="table-heading">

                <div>

                    <h2>Purchase Records</h2>

                    <p>
                        <?php echo number_format(count($buyers)); ?>
                        matching purchase record(s)
                    </p>

                </div>

                <form method="GET" class="search-form">

                    <input
                        type="hidden"
                        name="id"
                        value="<?php echo (int)$event_id; ?>"
                    >

                    <input
                        type="text"
                        name="search"
                        class="search-input"
                        placeholder="Search buyer or order..."
                        value="<?php echo e($search); ?>"
                    >

                    <button type="submit" class="search-btn">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        Search

                    </button>

                </form>

            </div>

            <div class="table-wrap">

                <table class="buyers-table">

                    <thead>

                        <tr>
                            <th>Order ID</th>
                            <th>Buyer</th>
                            <th>Email</th>
                            <th>Tickets</th>
                            <th>Total Amount</th>
                            <th>Purchase Date</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($buyers)): ?>

                        <?php foreach ($buyers as $buyer): ?>

                            <tr>

                                <td>
                                    <?php
                                        echo $buyer["order_id"] !== null
                                            ? "#" . e($buyer["order_id"])
                                            : "—";
                                    ?>
                                </td>

                                <td>

                                    <div class="buyer-cell">

                                        <div class="buyer-avatar">
                                            <i class="fa-solid fa-user"></i>
                                        </div>

                                        <div>

                                            <div class="buyer-name">
                                                <?php
                                                    echo e(
                                                        $buyer["buyer_name"]
                                                        ?: "Unknown Buyer"
                                                    );
                                                ?>
                                            </div>

                                            <div class="buyer-id">
                                                <?php
                                                    echo $buyer["buyer_id"] !== null
                                                        ? "User #" . e($buyer["buyer_id"])
                                                        : "Buyer";
                                                ?>
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <td>
                                    <?php
                                        echo e(
                                            $buyer["buyer_email"]
                                            ?: "Not available"
                                        );
                                    ?>
                                </td>

                                <td>

                                    <span class="quantity-badge">
                                        <?php
                                            echo number_format(
                                                (int)$buyer["quantity"]
                                            );
                                        ?>
                                    </span>

                                </td>

                                <td class="amount">
                                    ₱<?php
                                        echo number_format(
                                            (float)$buyer["total_price"],
                                            2
                                        );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                        echo !empty($buyer["created_at"])
                                            ? date(
                                                "M d, Y · h:i A",
                                                strtotime($buyer["created_at"])
                                            )
                                            : "—";
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="empty-state">

                                <i class="fa-solid fa-users-slash"></i>

                                No purchase records found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conn->close();
ob_end_flush();
?>
