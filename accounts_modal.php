<?php
include ("common.php");
include ("classes/accounts_class.php");

if ($user_class < "9")
{
	http_response_code(403);
	exit('Forbidden');
}
$form_token = csrf_token();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
	$accounts_obj = new accounts();
	$accounts_obj->get_data();					
	?>
	<form id="contact_form" action="accounts.php" method="post">
	<input type="hidden" name="form_token" value="<?php echo htmlspecialchars($form_token, ENT_QUOTES, 'UTF-8'); ?>" />
	<?php 
	if (null !== $accounts_obj->getAccount_id()) {
		print '<input type="hidden" name="account_id" value="' . (int) $accounts_obj->getAccount_id() . '">';
	}
	?>
	<div class="row">
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="username">Username</label>
				<input type="text" name="username" class="form-control" placeholder="Username" aria-describedby="sizing-addon1" id="username"
					required minlength="4" maxlength="20" pattern="[A-Za-z0-9]+"
					<?php if(null !== $accounts_obj->getUsername()) print 'value="' . raisepon_escape($accounts_obj->getUsername()) . '"'; ?>>
			</div>
		</div>
	</div>
	<div class="row">
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="password">Password</label>
				<input type="password" name="password" class="form-control" placeholder="Leave blank to keep current password" aria-describedby="sizing-addon1" id="password"
					autocomplete="new-password" minlength="8" maxlength="4096">
			</div>
		</div>
	</div>
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="type">Type</label>
				<select class="form-control" id="select-role" name="type" required>
					<option value="" class="rhth">Select</option>
					<?php 
					$type = $accounts_obj->getType();
					if ($type == "9") {
						print "<option value=\"9\" selected>Admin</option>";
					}else{
						print "<option value=\"9\">Admin</option>";
					}
					if ($type == "6") {
						print "<option value=\"6\" selected>Operator</option>";
					}else{
						print "<option value=\"6\">Operator</option>";
					}
					if ($type == "3") {
						print "<option value=\"3\" selected>Visitor</option>";
					}else{
						print "<option value=\"3\">Visitor</option>";
					}
					?>
				</select>
			</div>
		</div>
	</div>		


	<div class=row>
		<div class="form-group">
			<div class="col-md-8 col-md-offset-2 rp-form-actions">
				<?php
				$edit = (isset($_GET['edit']) ? $_GET['edit'] : null);
				if ($edit == "1" || null !== $accounts_obj->getAccount_id()) {
				?>
				<button type="submit" name="SUBMIT" class="btn btn-basic" value="EDIT">EDIT</button> 
				<button type="submit" name="SUBMIT" class="btn btn-basic" value="DELETE" formnovalidate>DELETE</button>
				<?php }else{ ?>
				<button type="submit" name="SUBMIT" class="btn btn-basic" value="ADD">ADD</button>
				<?php } ?>
			</div>
		</div>
	</div>

		
<?php
}
?>