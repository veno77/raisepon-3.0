<?php
//header('Content-Type: text/html; charset=utf-8');
//print "<link rel=\"stylesheet\" href=\"./css/bootstrap.min.css\">";
//print "<script src=\"./js/jquery-3.3.1.min.js\"></script>";
//print "<script src=\"./js/bootstrap.min.js\"></script>";
include ("common.php");
/*** begin our session ***/
include("dbconnect.php");
include_once("classes/accounts_class.php");

$id = "";
$message = "";
/*** check if the users is already logged in ***/
if(isset( $_SESSION['id'] ))
{
    $message = 'User is already logged in';
}
/*** check that both the username, password have been submitted ***/
if(!isset( $_POST['username'], $_POST['password']))
{
    $message = 'Please enter a valid username and password';
}
/*** check the username is the correct length ***/
elseif (!is_string($_POST['username']) || strlen($_POST['username']) > 20 || strlen($_POST['username']) < 4)
{
    $message = 'Incorrect Length for Username';
}
/*** check the password is the correct length ***/
elseif (!is_string($_POST['password']) || strlen($_POST['password']) > 4096 || strlen($_POST['password']) < 1)
{
    $message = 'Invalid username or password';
}
/*** check the username has only alpha numeric characters ***/
elseif (ctype_alnum($_POST['username']) != true)
{
    /*** if there is no match ***/
    $message = "Username must be alpha numeric";
}
/*** check the password has only alpha numeric characters ***/
else
{
    /*** if we are here the data is valid and we can insert it into database ***/
    $accounts = new accounts();
    $accounts->setUsername(trim((string) $_POST['username']));
    if ($accounts->user_exist() && $accounts->verifyPasswordAndUpgrade($_POST['password'])) {
        session_regenerate_id(true);
        $_SESSION['id'] = $accounts->getAccount_id();
        $_SESSION['type'] = $accounts->getType();
        header('Location: index.php');
        exit;
    }
    $message = 'Login failed';
}
?>

<?php
include ("header.php");
include ("navigation.php");
?>
<body><center>
<p><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
</body>
</html>
