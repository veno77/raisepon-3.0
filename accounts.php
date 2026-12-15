<?php
include ("common.php");
include ("header.php");
include ("classes/accounts_class.php");
include ("navigation.php");

//navigation();
if ((int) $user_class < 9) {
	http_response_code(403);
	exit('Forbidden');
}


$accounts_obj = new accounts();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
	if (!csrf_is_valid($accounts_obj->getForm_token())) {
		http_response_code(403);
		exit('Invalid form submission');
	}
	$submit = $accounts_obj->getSubmit();
	if (!in_array($submit, array('ADD', 'EDIT', 'DELETE'), true)) {
		http_response_code(400);
		exit('Invalid account action.');
	}

	$error = null;
	if ($submit === "ADD") {
		if (preg_match('/^[A-Za-z0-9]{4,20}$/D', (string) $accounts_obj->getUsername())
			&& is_string($accounts_obj->getPassword()) && strlen($accounts_obj->getPassword()) >= 8
			&& strlen($accounts_obj->getPassword()) <= 4096
			&& in_array((string) $accounts_obj->getType(), array('3', '6', '9'), true)) {
			$error = $accounts_obj->create();	
			if (!empty($error)) {
				echo "<center><div class=\"bg-danger text-white\">" . raisepon_escape($error) . "</div></center>";
			}else{			
				echo "<center><div class=\"bg-success  text-white\">Account added successfully</div></center>";
			}
		} else {
			echo "<center><div class=\"bg-danger text-white\">ERROR: A valid username, password and role are required.</div></center>";
		}

	}


	if ($submit === "EDIT") {
		$password = $accounts_obj->getPassword();
		$passwordValid = $password === null || $password === '' || (strlen($password) >= 8 && strlen($password) <= 4096);
		if (ctype_digit((string) $accounts_obj->getAccount_id())
			&& preg_match('/^[A-Za-z0-9]{4,20}$/D', (string) $accounts_obj->getUsername())
			&& in_array((string) $accounts_obj->getType(), array('3', '6', '9'), true)
			&& $passwordValid) {
			$error = $accounts_obj->edit($cur_user_id);
			if (!empty($error)) {
				echo "<center><div class=\"bg-danger text-white\">" . raisepon_escape($error) . "</div></center>";
			}else{
				print "<center><div class=\"bg-success  text-white\">Account edited successfully</div></center>";
			}
		} else {
			echo "<center><div class=\"bg-danger text-white\">ERROR: A valid username, role and account ID are required.</div></center>";
		}
	}



	if ($submit === "DELETE") {
		if (ctype_digit((string) $accounts_obj->getAccount_id()) && (int) $accounts_obj->getAccount_id() > 0) {
			$error = $accounts_obj->delete($cur_user_id);
			if (!empty($error)){
				echo "<center><div class=\"bg-danger text-white\">" . raisepon_escape($error) . "</div></center>";
			}else{
				echo "<center><div class=\"bg-success  text-white\">Account deleted successfully</div></center>";
			}
		} else {
			echo  "<center><div class=\"bg-danger text-white\">ERROR: ACCOUNT ID missing!</div></center>";
		}
	}
	
}

?>



<div class="container">
	<div class="text-center">
		<div class="page-header">
			<h2>Accounts</h2>
		</div>
	</div>
	<div class="rp-role-legend" aria-label="Account role permissions">
		<div class="rp-role-card">
			<strong>Visitor</strong>
			<span>Monitoring access, including graphs, logs, and MAC trace.</span>
		</div>
		<div class="rp-role-card">
			<strong>Operator</strong>
			<span>Visitor access plus ONU, customer, network, provisioning, and read-only configuration pages.</span>
		</div>
		<div class="rp-role-card">
			<strong>Admin</strong>
			<span>Operator access plus configuration changes, account management, and destructive operations.</span>
		</div>
	</div>
	<div class=row>
        	<div class="text-center">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed">
					<thead>
					  <tr>
						<th>ID</th>
						<th>Username</th>
						<th>Type</th>
						<th>Edit</th>
					  </tr>
					</thead>
					<tbody>
					<?php 
					// BUILD EXISTING TABLE
					$rows = $accounts_obj->build_table(); 
					foreach ($rows as $row) {
						$type = isset($row['TYPE']) && $row['TYPE'] == '9' ? 'Admin'
							: (isset($row['TYPE']) && $row['TYPE'] == '6' ? 'Operator'
							: (isset($row['TYPE']) && $row['TYPE'] == '3' ? 'Visitor' : 'Unknown'));
						$id = (int) $row['ID'];
						print '<tr><td>' . $id . '</td><td>' . raisepon_escape($row['USERNAME']) . '</td><td>' . $type . '</td><td><button type="button" class="btn btn-default" onclick="getAccount(' . $id . ');">EDIT</button></td></tr>';
					}
					?>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</div>
<div class="container">
	<div class="rp-section-actions">
		<button type="button" class="btn btn-info" onClick="getAccount();">ADD NEW ACCOUNT</button>
	</div>
	<div class="modal fade" id="myModal" role="dialog">
		<div class="modal-dialog"> 
			  <!-- Modal content-->
				<div class="modal-content">
					<div class="modal-header">
						<button type="button" class="close" data-dismiss="modal">&times;</button>
						 <h4 class="modal-title">User Account</h4>
					</div>
					<div class="modal-body" id="modalbody">
					</div>
					<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
				</div>
			</div>
		</div>
	</div>
</div>
				

