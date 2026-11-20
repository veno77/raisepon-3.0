<?php
/*** begin our session ***/
include ("common.php");
include ("dbconnect.php");
if ($user_class < "9")
	exit();

$account_id = "";
/*** first check that both the username, password and form token have been sent ***/
if(!isset($_POST['username'], $_POST['type'], $_POST['form_token'], $_POST['SUBMIT']))
{
    $message = 'Please enter a valid username, password and user-type';
}
/*** check the form token is valid ***/
elseif (!csrf_is_valid($_POST['form_token']))
{
    $message = 'Invalid form submission';
}
elseif (!in_array($_POST['SUBMIT'], array('ADD', 'EDIT', 'DELETE'), true))
{
	$message = 'Invalid action';
}
/*** check the username is the correct length ***/
elseif (!is_string($_POST['username']) || strlen($_POST['username']) > 20 || strlen($_POST['username']) < 4)
{
    $message = 'Incorrect Length for Username';
}

/*** check the password is the correct length ***/
elseif ($_POST['SUBMIT'] !== 'DELETE' && (!isset($_POST['password']) || !is_string($_POST['password']) || strlen($_POST['password']) > 4096 || ($_POST['SUBMIT'] === 'ADD' && strlen($_POST['password']) < 8)))
{
    $message = 'Incorrect Length for Password';
}

elseif (!in_array((string) $_POST['type'], array('3', '6', '9'), true)) {
	$message = 'Incorrect User-type';
}

/*** check the username has only alpha numeric characters ***/
elseif (ctype_alnum($_POST['username']) != true)
{
    /*** if there is no match ***/
    $message = "Username must be alpha numeric";
}
/*** check the password has only alpha numeric characters ***/
elseif ($_POST['SUBMIT'] !== 'ADD' && (!isset($_POST['account_id']) || !ctype_digit((string) $_POST['account_id']))) {
	$message = 'Invalid account ID';
}
else
{
    /*** if we are here the data is valid and we can insert it into database ***/
	$username = trim((string) $_POST['username']);
	$password = isset($_POST['password']) ? (string) $_POST['password'] : '';
	$type = (string) $_POST['type'];
	$account_id = isset($_POST['account_id']) ? (string) $_POST['account_id'] : null;

    /*** now we can encrypt the password ***/
	$password_hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
    
  
	if ($_POST["SUBMIT"] == "ADD") {
		try
		{
		  
			/*** prepare the insert ***/
			$stmt = $db->prepare("INSERT INTO ACCOUNTS (username, password, type) VALUES (:username, :password, :type )");

			/*** bind the parameters ***/
			$stmt->bindParam(':username', $username, PDO::PARAM_STR);
			$stmt->bindParam(':password', $password_hash, PDO::PARAM_STR);
			$stmt->bindParam(':type', $type, PDO::PARAM_STR);
			
			/*** execute the prepared statement ***/
			$stmt->execute();

			/*** unset the form token session variable ***/
			unset( $_SESSION['form_token'] );

			/*** if all is done, say thanks ***/
			$message = 'New user added';
		}
		catch(Exception $e)
		{
			/*** check if the username already exists ***/
			if( $e->getCode() == 23000)
			{
				$message = 'Username already exists';
			}
			else
			{
				/*** if we are here, something has gone wrong with the database ***/
				$message = 'We are unable to process your request. Please try again later"';
			}
		}
	}
	
	if ($_POST["SUBMIT"] == "EDIT") {
		try
		{
		  
			/*** prepare the insert ***/
			if ($password_hash !== null) {
				$stmt = $db->prepare("UPDATE ACCOUNTS SET username=:username, password=:password, type=:type where ID=:account_id");
				$stmt->bindParam(':password', $password_hash, PDO::PARAM_STR);
			} else {
				$stmt = $db->prepare("UPDATE ACCOUNTS SET username=:username, type=:type where ID=:account_id");
			}

			/*** bind the parameters ***/
			$stmt->bindParam(':username', $username, PDO::PARAM_STR);
			$stmt->bindParam(':type', $type, PDO::PARAM_STR);
			$stmt->bindParam(':account_id', $account_id, PDO::PARAM_STR);

			/*** execute the prepared statement ***/
			$stmt->execute();

			/*** unset the form token session variable ***/
			unset( $_SESSION['form_token'] );

			/*** if all is done, say thanks ***/
			$message = 'User Edited Successfully';
		}
		catch(Exception $e)
		{
			/*** if we are here, something has gone wrong with the database ***/
			$message = 'We are unable to process your request. Please try again later"';
		}
	}
	if ($_POST["SUBMIT"] == "DELETE") {
		try
		{
		  
			/*** prepare the insert ***/
			$stmt = $db->prepare("DELETE FROM ACCOUNTS where ID=:account_id");

			/*** bind the parameters ***/
			
			$stmt->bindParam(':account_id', $account_id, PDO::PARAM_STR);

			/*** execute the prepared statement ***/
			$stmt->execute();

			/*** unset the form token session variable ***/
			unset( $_SESSION['form_token'] );

			/*** if all is done, say thanks ***/
			$message = 'User Deleted Successfully';
		}
		catch(Exception $e)
		{
			/*** if we are here, something has gone wrong with the database ***/
			$message = 'We are unable to process your request. Please try again later"';
		}
	}
}
?>


<body>
<p><?php echo $message; ?>
</body>
</html>
