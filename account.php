    <?php
session_start();

if (!isset($_SESSION['username']) && !isset($_SESSION['id'])) {
    header("Location: login.php");
    exit();
}

// Work out the account type, falling back to the database if the session does not carry it
$usertype = $_SESSION['usertype'] ?? '';
if ($usertype === '') {
    $conn = new mysqli("localhost", "root", "", "user");
    if (!$conn->connect_error) {
        if (isset($_SESSION['id'])) {
            $q = $conn->prepare("SELECT usertype FROM login WHERE id = ?");
            $q->bind_param("i", $_SESSION['id']);
        } else {
            $q = $conn->prepare("SELECT usertype FROM login WHERE username = ?");
            $q->bind_param("s", $_SESSION['username']);
        }
        $q->execute();
        $usertype = strtolower(trim($q->get_result()->fetch_assoc()['usertype'] ?? ''));
        $_SESSION['usertype'] = $usertype;
    }
}

// Admins have their own account page; regular users use profile.php
header("Location: " . ($usertype === 'admin' ? 'adminaccount.php' : 'profile.php'));
exit();