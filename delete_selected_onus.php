<?php
require_once __DIR__ . '/common.php';
require_once("classes/olt_class.php");
require_once("classes/pon_class.php");
require_once("classes/customers_class.php");

if ($user_class < 9) {
	http_response_code(403);
	exit('Forbidden');
}

$onu_data = array();
$pon_onu_id = array();
if (!empty($_POST['data'])) {
	$oltId = isset($_POST['olt_id']) ? (string) $_POST['olt_id'] : '';
	$ponId = isset($_POST['pon_id']) ? (string) $_POST['pon_id'] : '';
	$onu_data = is_array($_POST['data']) ? $_POST['data'] : array();
	$onu_data = array_values(array_filter($onu_data, function ($id) {
		return is_scalar($id) && ctype_digit((string) $id);
	}));
	if (!ctype_digit($oltId) || !ctype_digit($ponId) || empty($onu_data) || count($onu_data) > 500) {
		http_response_code(400);
		exit('Invalid ONU selection.');
	}
	$_POST['olt_id'] = $oltId;
	$_POST['pon_id'] = $ponId;

	$olt_obj = new olt();
	$pon_obj = new pon();

	$olt_obj->get_data_olt();
	$olt_name = $olt_obj->getName();

	$pon_obj->get_data_pon();
	$pon_name = $pon_obj->getName();
?>
<div class="form-group"> 
	<form class="form-inline" id="confirm_delete" method="post">
	<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

	<?php
		print '<input type="hidden" name="olt_id" class="form-control" value="' . raisepon_escape($_POST['olt_id']) . '">';
		print '<input type="hidden" name="pon_id" class="form-control" value="' . raisepon_escape($_POST['pon_id']) . '">';
	foreach ($onu_data as $onu){
		$customers_obj = new customers();
		$customers_obj->setCustomer_id($onu);
		$customers_obj->get_data_customer();
		array_push($pon_onu_id,$customers_obj->getOld_pon_onu_id());
		print '<input type="hidden" name="data[]" value="' . raisepon_escape($onu) . '">';

	}

	?>
	<div class="row">
		<div class="col-md-8 col-md-offset-2">
			<div class="form-group">
				<?php
				print "<div>Are you sure you want to delete ONU:</div><div>";
				foreach($pon_onu_id as $onu_id){
				print raisepon_escape($onu_id) . ",";
				} 
				print '</div><div>on OLT: <b>' . raisepon_escape($olt_name) . '</b> PON: <b>' . raisepon_escape($pon_name) . '</b></div>';
				?>
			</div>
		</div>
	</div>
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<input type="hidden" name="SUBMIT" value="CONFIRM_DELETE">
				<button class="btn btn-basic" type="button" onClick="ConfirmDelete();">CONFIRM</button> 
			</div>
		</div>
	</div>
	</form>
</div>
<?php
}else{
	print "NO ONU(S) SELECTED for DELETE! PLEASE SELECT ONU(S) TO BE DELETED";
}
?>
