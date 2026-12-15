<?php
//header('Content-Type: text/html; charset=utf-8');
//print "<link rel=\"stylesheet\" href=\"./css/bootstrap.min.css\">";
//print "<script src=\"./js/jquery-3.3.1.min.js\"></script>";
//print "<script src=\"./js/bootstrap.min.js\"></script>";
include ("common.php");
/*** begin our session ***/
include("dbconnect.php");
include_once("classes/accounts_class.php");

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!empty($_SESSION['id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed');
}

$now = time();
$attemptWindow = 15 * 60;
$maxAttempts = 5;
$attempts = isset($_SESSION['login_attempts']) && is_array($_SESSION['login_attempts'])
    ? array_values(array_filter($_SESSION['login_attempts'], function ($timestamp) use ($attemptWindow, $now) {
        return is_int($timestamp) && $timestamp >= $now - $attemptWindow;
    }))
    : array();
$backoffSeconds = 0;
if (count($attempts) >= $maxAttempts) {
    $oldestAttempt = min($attempts);
    $backoffSeconds = max(1, $oldestAttempt + $attemptWindow - $now);
}

$message = 'Invalid username or password.';
$username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
$password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
$validInput = preg_match('/^[A-Za-z0-9]{4,20}$/D', $username)
    && strlen($password) >= 1
    && strlen($password) <= 4096;

if ($backoffSeconds > 0) {
    http_response_code(429);
    header('Retry-After: ' . $backoffSeconds);
    $message = 'Too many login attempts. Please try again later.';
} else {
    $accounts = new accounts();
    $accounts->setUsername($validInput ? $username : '');
    $accountExists = $validInput && $accounts->user_exist();
    $passwordValid = $validInput
        && $accounts->verifyPasswordAndUpgradeForLogin($accountExists ? $password : 'invalid-password-for-timing');

    if ($accountExists && $passwordValid) {
        unset($_SESSION['login_attempts']);
        session_regenerate_id(true);
        $_SESSION['id'] = $accounts->getAccount_id();
        $_SESSION['type'] = $accounts->getType();
        $_SESSION['last_activity'] = $now;
        $_SESSION['session_started'] = $now;
        header('Location: index.php');
        exit;
    }

    $attempts[] = $now;
    $_SESSION['login_attempts'] = $attempts;
    if (count($attempts) >= $maxAttempts) {
        http_response_code(429);
        header('Retry-After: ' . $attemptWindow);
        $message = 'Too many login attempts. Please try again later.';
    }
}
?>

<?php
include ("header.php");
include ("navigation.php");
?>
<body><center>
<p><?php echo raisepon_escape($message); ?>
</body>
</html>
