<?php
require_once __DIR__ . '/db_connect_class.php';

class accounts {
	private $account_id;
	private $username;
	private $password;
	private $type;
	private $submit;
	private $form_token;
	
	function __construct() {
		if ($_SERVER["REQUEST_METHOD"] == "POST") {
			$this->account_id = isset($_POST['account_id']) ? trim((string) $_POST['account_id']) : null;
			$this->username = isset($_POST['username']) ? trim((string) $_POST['username']) : null;
			$this->password = isset($_POST['password']) ? (string) $_POST['password'] : null;
			$this->type = isset($_POST['type']) ? trim((string) $_POST['type']) : null;
			$this->submit = isset($_POST['SUBMIT']) ? trim((string) $_POST['SUBMIT']) : null;
			$this->form_token = isset($_POST['form_token']) ? (string) $_POST['form_token'] : null;
		}
		
		if ($_SERVER["REQUEST_METHOD"] == "GET") {
			$this->account_id = isset($_GET['account_id']) ? trim((string) $_GET['account_id']) : null;
		}
	}
	
	function getUsername() {
		return $this->username;
	}
	function setUsername($username) {
		$this->username = $username;
	}
	function getPassword() {
		return $this->password;
	}
	function getType() {
		return $this->type;
	}
	
	function getSubmit() {
		return $this->submit;
	}
	function getAccount_id() {
		return $this->account_id;
	}
	function getForm_token() {
		return $this->form_token;
	}

	function create() {
		$hash = password_hash($this->password, PASSWORD_DEFAULT);
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('INSERT INTO ACCOUNTS (USERNAME, PASSWORD, TYPE) VALUES (:username, :password, :type)');
			$stmt->execute(array(':username' => $this->username, ':password' => $hash, ':type' => $this->type));
		} catch (PDOException $e) {
			error_log('Account creation failed: ' . $e->getMessage());
			return 'Unable to create account.';
		}
	}
	 
	
	function edit($currentUserId = null) {
		$conn = null;
		try {
			$conn = db_connect::getInstance();
			$conn->db->beginTransaction();
			$stmt = $conn->db->prepare('SELECT TYPE FROM ACCOUNTS WHERE ID = :id FOR UPDATE');
			$stmt->execute(array(':id' => $this->account_id));
			$existing = $stmt->fetch(PDO::FETCH_ASSOC);
			if (!$existing) {
				$conn->db->rollBack();
				return 'Account not found.';
			}
			$stmt = $conn->db->prepare('SELECT 1 FROM ACCOUNTS WHERE USERNAME = :username AND ID <> :id LIMIT 1');
			$stmt->execute(array(':username' => $this->username, ':id' => $this->account_id));
			if ($stmt->fetchColumn()) {
				$conn->db->rollBack();
				return 'Username already exists.';
			}
			if ((int) $existing['TYPE'] === 9 && (int) $this->type !== 9) {
				$stmt = $conn->db->prepare('SELECT COUNT(*) FROM ACCOUNTS WHERE TYPE = 9 FOR UPDATE');
				$stmt->execute();
				$adminCount = (int) $stmt->fetchColumn();
				if ($adminCount <= 1) {
					$conn->db->rollBack();
					return 'The last administrator cannot be demoted.';
				}
				if ((string) $this->account_id === (string) $currentUserId) {
					$conn->db->rollBack();
					return 'You cannot demote your current session account.';
				}
			}
			if ($this->password !== null && $this->password !== '') {
				$hash = password_hash($this->password, PASSWORD_DEFAULT);
				$stmt = $conn->db->prepare('UPDATE ACCOUNTS SET USERNAME = :username, PASSWORD = :password, TYPE = :type WHERE ID = :id');
				$stmt->execute(array(':username' => $this->username, ':password' => $hash, ':type' => $this->type, ':id' => $this->account_id));
			} else {
				$stmt = $conn->db->prepare('UPDATE ACCOUNTS SET USERNAME = :username, TYPE = :type WHERE ID = :id');
				$stmt->execute(array(':username' => $this->username, ':type' => $this->type, ':id' => $this->account_id));
			}
			$conn->db->commit();
		} catch (PDOException $e) {
			if ($conn !== null && $conn->db->inTransaction()) {
				$conn->db->rollBack();
			}
			error_log('Account update failed: ' . $e->getMessage());
			return 'Unable to update account.';
		}
	}
	
	function delete($currentUserId = null) {
		if ((string) $this->account_id === (string) $currentUserId) {
			return 'You cannot delete your current session account.';
		}

		$conn = null;
		try {
			$conn = db_connect::getInstance();
			$conn->db->beginTransaction();
			$stmt = $conn->db->prepare('SELECT TYPE FROM ACCOUNTS WHERE ID = :id FOR UPDATE');
			$stmt->execute(array(':id' => $this->account_id));
			$account = $stmt->fetch(PDO::FETCH_ASSOC);
			if (!$account) {
				$conn->db->rollBack();
				return 'Account not found.';
			}
			if ((int) $account['TYPE'] === 9) {
				$stmt = $conn->db->prepare('SELECT COUNT(*) FROM ACCOUNTS WHERE TYPE = 9 FOR UPDATE');
				$stmt->execute();
				if ((int) $stmt->fetchColumn() <= 1) {
					$conn->db->rollBack();
					return 'The last administrator cannot be deleted.';
				}
			}
			$stmt = $conn->db->prepare('DELETE FROM ACCOUNTS WHERE ID = :id');
			$stmt->execute(array(':id' => $this->account_id));
			$conn->db->commit();
		} catch (PDOException $e) {
			if ($conn !== null && $conn->db->inTransaction()) {
				$conn->db->rollBack();
			}
			error_log('Account deletion failed: ' . $e->getMessage());
			return 'Unable to delete account.';
		}
	}
	
	function build_table() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query('SELECT ID, USERNAME, TYPE FROM ACCOUNTS ORDER BY USERNAME');
		} catch (PDOException $e) {
			error_log('Account list failed: ' . $e->getMessage());
			return array();
		}
		$rows = $result->fetchAll();
		return $rows;
			
	} 
	
	
	function get_data() {
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT USERNAME, TYPE FROM ACCOUNTS WHERE ID = :id');
			$stmt->execute(array(':id' => $this->account_id));
			$result = $stmt;
		} catch (PDOException $e) {
			error_log('Account lookup failed: ' . $e->getMessage());
			return;
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$this->username = $row["USERNAME"];
			$this->type = $row["TYPE"];
		}	
		
		
	}
	
	function user_exist(){
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT ID, USERNAME, PASSWORD, TYPE FROM ACCOUNTS WHERE USERNAME = :username LIMIT 1');
			$stmt->execute(array(':username' => $this->username));
			$result = $stmt;
		} catch (PDOException $e) {
			error_log('Account authentication lookup failed: ' . $e->getMessage());
			return false;
		}
		$row = $result->fetch(PDO::FETCH_ASSOC);
		if (!$row) {
			return false;
		}
		$this->account_id = $row['ID'];
		$this->username = $row['USERNAME'];
		$this->password = $row['PASSWORD'];
		$this->type = $row['TYPE'];
		return true;
	}

	function verifyPasswordAndUpgrade($plainPassword) {
		if ($this->password === null) {
			return false;
		}
		if (password_verify($plainPassword, $this->password)) {
			if (password_needs_rehash($this->password, PASSWORD_DEFAULT)) {
				$this->rehashPassword($plainPassword);
			}
			return true;
		}
		$legacyHash = sha1($plainPassword);
		if (!hash_equals($this->password, $legacyHash)) {
			return false;
		}

		return $this->rehashPassword($plainPassword);
	}

	function verifyPasswordAndUpgradeForLogin($plainPassword) {
		if ($this->password === null) {
			$dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
			password_verify($plainPassword, $dummyHash);
			return false;
		}

		return $this->verifyPasswordAndUpgrade($plainPassword);
	}

	private function rehashPassword($plainPassword) {
		$newHash = password_hash($plainPassword, PASSWORD_DEFAULT);
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('UPDATE ACCOUNTS SET PASSWORD = :password WHERE ID = :id');
			$stmt->execute(array(':password' => $newHash, ':id' => $this->account_id));
			$this->password = $newHash;
			return true;
		} catch (PDOException $e) {
			error_log('Legacy password rehash failed: ' . $e->getMessage());
			return false;
		}
	}
	
	
	function test_input($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
	}


	
}




?>
