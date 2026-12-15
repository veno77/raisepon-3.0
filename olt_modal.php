<?php
include ("common.php");
include ("classes/olt_class.php");

if ($user_class < "9")
	exit();
if ($_SERVER["REQUEST_METHOD"] == "POST") {
	$olt_obj = new olt();
	$olt_obj->get_data_olt();					
	
	?>
	<form id="contact_form" action="olt.php" method="post" class="rp-form">
	<?php if (null !== $olt_obj->getOlt_id()) {
		print '<input type="hidden" name="olt_id" value="' . (int) $olt_obj->getOlt_id() . '">';
		print '<input type="hidden" name="old_ip" value="' . raisepon_escape($olt_obj->getOlt_ip_address()) . '">';
	}
	?>
	<input type="hidden" name="csrf_token" value="<?php echo raisepon_escape(csrf_token()); ?>">
	<section class="rp-form-section" aria-labelledby="olt-identity-heading">
		<h3 id="olt-identity-heading">Device identity</h3>
	<div class="row">
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="name">Name*</label>
				<input type="text" name="name" class="form-control" placeholder="Name" id="name" required
					<?php if(!empty($olt_obj->getName())) echo 'value="' . raisepon_escape($olt_obj->getName()) . '"'; ?>>
			</div>
		</div>
	</div>
	</section>
	<section class="rp-form-section" aria-labelledby="olt-management-heading">
		<h3 id="olt-management-heading">Management access</h3>
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="olt_model">OLT MODEL*</label>
				<select class="form-control" id="select-olt-model" name="olt_model" required>
					<option value="" class="rhth">Select</option>
					<?php $rows = $olt_obj->get_Olt_model();
					foreach ($rows as $row) {
						if($olt_obj->getOlt_model() == $row['ID']) {
							print '<option value="' . (int) $row['ID'] . '" selected>' . raisepon_escape($row['NAME']) . '</option>';
						} else {
								print '<option value="' . (int) $row['ID'] . '">' . raisepon_escape($row['NAME']) . '</option>';
						}
					}?>
				</select>
			</div>
		</div>
	</div>	
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="ip_address">IP Address*</label>
				<input type="text" name="ip_address" class="form-control" placeholder="IP Address" id="ip_address" inputmode="decimal" required
					<?php if(!empty($olt_obj->getOlt_ip_address())) echo 'value="' . raisepon_escape($olt_obj->getOlt_ip_address()) . '"'; ?>>
			</div>
		</div>
	</div>	
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="ro">R/O Community*</label>
				<input type="password" name="ro" class="form-control" placeholder="R/O Community" id="ro" autocomplete="new-password" required
					<?php if(!empty($olt_obj->getSnmp_community_ro())) echo 'value="' . raisepon_escape($olt_obj->getSnmp_community_ro()) . '"'; ?>>
			</div>
		</div>
	</div>	
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">		
				<label for="rw">R/W Community*</label>
				<input type="password" name="rw" class="form-control" placeholder="R/W Community" id="rw" autocomplete="new-password" required
					<?php if(!empty($olt_obj->getSnmp_community_rw())) echo 'value="' . raisepon_escape($olt_obj->getSnmp_community_rw()) . '"'; ?>>
			</div>
		</div>
	</div>	
	</section>
	<section class="rp-form-section" aria-labelledby="olt-backup-heading">
		<h3 id="olt-backup-heading">Backup integration</h3>
	<div class=row>
		<div class="col-md-4 col-md-offset-4">
			<div class="form-group">
				<label for="backup_id">BACKUP FTP</label>
				<select class="form-control" id="backup_id" name="backup_id">
					<option value="" class="rhth">Select</option>
					<?php $rows = $olt_obj->get_Backup();
					foreach ($rows as $row) {
						if($olt_obj->getBackup_id() == $row['ID']) {
							print '<option value="' . (int) $row['ID'] . '" selected>' . raisepon_escape($row['NAME']) . '</option>';
						} else {
								print '<option value="' . (int) $row['ID'] . '">' . raisepon_escape($row['NAME']) . '</option>';
						}
					}?>
				</select>
			</div>
		</div>
	</div>	
	</section>
	<div class=row>
		<div class="col-md-8">
			<div class="form-group rp-form-actions">
				<?php
				if (null !== $olt_obj->getOlt_id()) {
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