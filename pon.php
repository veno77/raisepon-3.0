<?php
include ("common.php");
include ("header.php");
include ("dbconnect.php");
include ("navigation.php");
include ("classes/pon_class.php");
include ("classes/snmp_class.php");

if ($user_class < "6")
	exit();

$pon_obj = new pon();
$discoveredPorts = array();
$discoveryInserted = null;
$discoveryError = null;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
	if ((int) $user_class < 9 && in_array($pon_obj->getSubmit(), array('DISCOVER', 'IMPORT'), true)) {
		http_response_code(403);
		exit('Administrator access is required for PON discovery.');
	}
	if ($pon_obj->getSubmit() == "DISCOVER") {
		try {
			$discoveredPorts = $pon_obj->discover_pon_ports();
		} catch (Throwable $e) {
			$discoveryError = $e->getMessage();
		}
	}

	if ($pon_obj->getSubmit() == "IMPORT") {
		$selectedModels = isset($_POST['discovered_card_model']) && is_array($_POST['discovered_card_model'])
			? $_POST['discovered_card_model']
			: array();
		try {
			$discoveryInserted = $pon_obj->import_discovered_pons($selectedModels);
		} catch (Throwable $e) {
			$discoveryError = $e->getMessage();
		}
		try {
			$discoveredPorts = $pon_obj->discover_pon_ports();
		} catch (Throwable $e) {
			$discoveryError = $discoveryError ?: $e->getMessage();
		}
	}

	// ADD PON PORT
	if ($pon_obj->getSubmit() == "ADD") {
		if (!empty($pon_obj->getName()) && !empty($pon_obj->getSlot_id()) && !empty($pon_obj->getPort_id()) && !empty($pon_obj->getCards_model_id ())) {
			$error = $pon_obj->create_pon();	
			if (isset($error)) {
				echo "<center><div class=\"bg-danger text-white\">" . $error . "</div></center>";	
			}else{
				echo "<center><div class=\"bg-success  text-white\">PON Port added Succesfully</div></center>";
			}
		} else {
			echo "<center><div class=\"bg-danger text-white\">ERROR: Name, SLOT_ID, PORT_ID and MODEL_CARD are required fields!</div></center>";
		}
	}

	// EDIT PON
	if ($pon_obj->getSubmit() == "EDIT") {
		if (!empty($pon_obj->getPon_id()) && !empty($pon_obj->getName()) && !empty($pon_obj->getSlot_id()) && !empty($pon_obj->getPort_id()) && !empty($pon_obj->getCards_model_id ())) {
			$error = $pon_obj->edit_pon();
			if (isset($error)) {
				echo "<center><div class=\"bg-danger text-white\">" . $error . "</div></center>";
			}else{
				print "<center><div class=\"bg-success  text-white\">PON Edited Succesfully</div></center>";
			}
		} else {
			echo "<center><div class=\"bg-danger text-white\">ERROR: Name, SLOT_ID, PORT_ID and MODEL_CARD are required fields! Or you are missing PON_ID!</div></center>";
		}
	}
	
	// DELETE PON
	if ($pon_obj->getSubmit() == "DELETE") {
		if (!empty($pon_obj->getPon_id())) {
		$error = $pon_obj->delete_pon();
			if (isset($error)) {
				echo "<center><div class=\"bg-danger text-white\">" . $error . "</div></center>";	
			}else{
				print "<center><div class=\"bg-success  text-white\">PON Port Deleted Succesfully</div></center>";

			}
		} else {
			echo "<center><div class=\"bg-danger text-white\">ERROR: PON_ID missing!</div></center>";
		
		}
	}
}
?>


<div class="container">
	<div class="text-center">
		<div class="page-header">
			<h2>PON Configuration</h2>
		</div>
	</div>
	<div class="row justify-content-md-center">
		<div class="text-center">
			<div class="form-group">
				<form class="form-inline" action="pon.php" method="post">
					<div class="content">
						<label for="olt_id">OLT</label>
						<select class="form-control" id="select-olt" name="olt">
						<option value="" class="rhth">Select OLT</option>
						<?php
						$rows = $pon_obj->get_from_olt();
						foreach ($rows as $row) { 
							$selected = (string) $pon_obj->getOlt() === (string) $row['ID'] ? ' selected' : '';
							print '<option value="' . (int) $row['ID'] . '"' . $selected . '>' .
								raisepon_escape($row['NAME']) . '</option>';
						}
						?>
						</select>
						<button class="btn btn-basic" type="submit" name="SUBMIT" value="LOAD">LOAD</button>
						<?php if ((int) $user_class >= 9) { ?>
							<button class="btn btn-primary" type="submit" name="SUBMIT" value="DISCOVER">DISCOVER PON PORTS</button>
						<?php } ?>
					</div>
				</form>
			</div>
		</div>
	</div>
</div>

<?php
if (!empty($pon_obj->getOlt())) {
	
?>
<?php
if ($discoveryError !== null) {
?>
<div class="container">
	<div class="alert alert-danger"><?php echo raisepon_escape($discoveryError); ?></div>
</div>
<?php
}
if ($discoveryInserted !== null) {
?>
<div class="container">
	<div class="alert alert-success"><?php echo (int) $discoveryInserted; ?> PON port(s) added from SNMP.</div>
</div>
<?php
}
if ($discoveredPorts) {
	$newPortCount = 0;
	foreach ($discoveredPorts as $discoveredPort) {
		if (!$discoveredPort['exists']) {
			$newPortCount++;
		}
	}
?>
<div class="container">
	<div class="panel panel-info">
		<div class="panel-heading"><strong>SNMP PON discovery</strong></div>
		<div class="panel-body">
			<p>
				<?php echo count($discoveredPorts); ?> interface(s) discovered.
				Existing database rows are unchanged. Select a card model for each ambiguous new slot before importing.
			</p>
		</div>
		<form action="pon.php" method="post">
			<input type="hidden" name="olt" value="<?php echo (int) $pon_obj->getOlt(); ?>">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed table-hover">
					<thead>
						<tr>
							<th>Status</th>
							<th>Type</th>
							<th>Slot</th>
							<th>Port</th>
							<th>SNMP index</th>
							<th>Name</th>
							<th>Card model</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($discoveredPorts as $discoveredPort) { ?>
						<tr class="<?php echo $discoveredPort['exists'] ? 'success' : 'warning'; ?>">
							<td><?php echo $discoveredPort['exists'] ? 'Existing' : 'New'; ?></td>
							<td><?php echo raisepon_escape($discoveredPort['type']); ?></td>
							<td><?php echo (int) $discoveredPort['slot']; ?></td>
							<td><?php echo (int) $discoveredPort['port']; ?></td>
							<td><?php echo (int) $discoveredPort['index']; ?></td>
							<td><?php echo raisepon_escape($discoveredPort['name']); ?></td>
							<td>
								<?php
								$slotKey = $discoveredPort['type'] . ':' . $discoveredPort['slot'];
								if ($discoveredPort['exists']) {
									echo 'Existing';
									if (isset($discoveredPort['existing_type']) && $discoveredPort['existing_type'] !== $discoveredPort['type']) {
										echo ' (conflict: ' . raisepon_escape($discoveredPort['existing_type']) . ')';
									}
								} elseif ($discoveredPort['card_model_id']) {
									echo 'Automatic';
									echo '<input type="hidden" name="discovered_card_model[' . raisepon_escape($slotKey) . ']" value="' . (int) $discoveredPort['card_model_id'] . '">';
								} elseif ($discoveredPort['slot_error']) {
									echo '<span class="text-danger">' . raisepon_escape($discoveredPort['slot_error']) . '</span>';
								} elseif ($discoveredPort['candidates']) {
									echo '<select class="form-control" name="discovered_card_model[' . raisepon_escape($slotKey) . ']" required>';
									echo '<option value="">Select card model</option>';
									foreach ($discoveredPort['candidates'] as $candidate) {
										echo '<option value="' . (int) $candidate['ID'] . '">' .
											raisepon_escape($candidate['NAME']) .
											' (' . (int) $candidate['PORTS'] . ' ports)</option>';
									}
									echo '</select>';
								} else {
									echo '<span class="text-danger">No compatible card model</span>';
								}
								?>
							</td>
						</tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
			<div class="panel-footer text-center">
				<button class="btn btn-success" type="submit" name="SUBMIT" value="IMPORT" <?php echo $newPortCount ? '' : 'disabled'; ?>>
					IMPORT NEW PON PORTS
				</button>
			</div>
		</form>
	</div>
</div>
<?php
}
?>
<div class="container">
	<div class="text-center">
		<h2>OLT: <?php echo $pon_obj->getOlt_name(); ?></h2>
	</div>
	<div class=row>
		<div class="text-center">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed table-hover">
					<thead>
					  <tr>
						<th>Name</th>
						<th>SLOT_ID</th>
						<th>PORT_ID</th>
						<th>CARDS_MODEL</th>
						<th>EDIT</th>
					  </tr>
					</thead>
					<tbody>
					<?php
					$rows = $pon_obj->build_table_pon(); 
					foreach ($rows as $row) {
					?>
						<tr>
							<td><?php echo $row['NAME']; ?></td>
							<td><?php echo $row['SLOT_ID']; ?></td>
							<td><?php echo $row['PORT_ID']; ?></td>
							<td><?php echo $row['CARDS_MODEL_NAME']; ?></td>
							<td><button type="button" class="btn btn-default" onClick="getPon('<?php echo $row['ID']; ?>','<?php echo $row['OLT']; ?>');">EDIT</button></td>
						</tr>
					<?php
					}
					?>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</div>
<div class="container">
	<div class="row">
		<div class="text-center">
				<button type="button" class="btn btn-info" onClick="addPon('<?php echo $pon_obj->getOlt(); ?>');">ADD NEW PON</button>
		</div>
	</div>
	<div class="modal fade" id="myModal" role="dialog">
		<div class="modal-dialog"> 
			  <!-- Modal content-->
				<div class="modal-content">
					<div class="modal-header">
						<button type="button" class="close" data-dismiss="modal">&times;</button>
						<h4 class="modal-title">PON</h4>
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
<?php
}
?>
