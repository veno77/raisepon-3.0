$(function() {
        $("#select-olt").change(function() {
				var oltId = $(this).val();
				$("#select-pon").html('<option value="">Select PON port</option>');
				$("#select-device-type").html('<option value="">All device types</option>');
				if (!oltId) {
					return;
				}
				$("#select-pon").load("get.php?choice=" + encodeURIComponent(oltId), function() {
					var state = window.rpPendingLoadRestore;
					var ponId;
					if (state && state.olt_id === oltId) {
						ponId = state.pon_id;
						$("#select-pon").val(ponId);
						$("#online").prop('checked', state.online);
						$("#offline").prop('checked', state.offline);
						$("#pending").prop('checked', state.pending);
						window.rpPendingLoadRestore = null;
						loadDeviceTypes(oltId, ponId, state.device_type || '', function () {
							LoadIndex();
						});
						return;
					}
					ponId = $("#select-pon").val();
					loadDeviceTypes(oltId, ponId, '');
				});
        });
		$(document).on('change', '#select-pon', function () {
			loadDeviceTypes($("#select-olt").val(), $(this).val(), '');
		});

		if (!$("#load").length || $("#output").attr('data-server-results') === 'true') {
			return;
		}
		try {
			var savedLoad = sessionStorage.getItem('raisepon.last-onu-load');
			if (savedLoad) {
				var state = JSON.parse(savedLoad);
				if (/^\d+$/.test(state.olt_id || '') && /^\d+$/.test(state.pon_id || '')) {
					window.rpPendingLoadRestore = state;
					$("#select-olt").val(state.olt_id).trigger('change');
				}
			}
		} catch (error) {
			window.rpPendingLoadRestore = null;
		}
});

function loadDeviceTypes(oltId, ponId, selectedValue, complete) {
	var $select = $("#select-device-type");
	$select.html('<option value="">All device types</option>');
	if (!oltId || !ponId) {
		return;
	}
	$select.load("get_device_types.php?olt_id=" + encodeURIComponent(oltId) +
		"&pon_id=" + encodeURIComponent(ponId) +
		"&_=" + new Date().getTime(), function (response, status) {
		if (status !== 'success') {
			$select.html('<option value="" disabled>Unable to load device types</option>');
			return;
		}
		$select.val(selectedValue || '');
		if (typeof complete === 'function') {
			complete();
		}
	});
}

$(function() {
        $("#select-onu").change(function() {
                $("#service-profile").load("get_service_profile.php?choice=" + $("#select-onu").val() + "&olt=" + $("#select-olt").val());
        });
});

$(document).on('change', '#selectall', function () {
	$(".case").prop("checked", $(this).prop('checked'));
});

$(document).on('click', '.rp-sort-button', function () {
	var $button = $(this);
	var $header = $button.closest('th');
	var $table = $button.closest('table');
	var sortKey = $button.attr('data-sort-key');
	var direction = $header.attr('aria-sort') === 'ascending' ? -1 : 1;
	var numericSort = sortKey === 'power' || sortKey === 'distance' || sortKey === 'status';
	var rows = $table.find('tbody tr').get();

	$table.find('thead th[aria-sort]').attr('aria-sort', 'none');
	$header.attr('aria-sort', direction === 1 ? 'ascending' : 'descending');

	rows.sort(function (leftRow, rightRow) {
		var leftCell = $(leftRow).children('td').filter(function () {
			return this.getAttribute('data-sort-key') === sortKey;
		}).first();
		var rightCell = $(rightRow).children('td').filter(function () {
			return this.getAttribute('data-sort-key') === sortKey;
		}).first();
		var leftValue = leftCell.attr('data-sort-value') || '';
		var rightValue = rightCell.attr('data-sort-value') || '';
		var leftEmpty = leftValue === '';
		var rightEmpty = rightValue === '';

		if (leftEmpty || rightEmpty) {
			return leftEmpty === rightEmpty ? 0 : (leftEmpty ? 1 : -1);
		}
		if (numericSort) {
			return (parseFloat(leftValue) - parseFloat(rightValue)) * direction;
		}
		return leftValue.localeCompare(rightValue, undefined, {numeric: true, sensitivity: 'base'}) * direction;
	});

	$.each(rows, function (_, row) {
		$table.children('tbody').append(row);
	});
});

function getPage(customer_id, type) {
	$('#output').toggleClass('rp-detail-content-graphs', type === 'graphs');
	$('#output').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "onu_info.php",
		data: {customer_id: customer_id, type: type},
		type: "POST"
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
	
}

function initializeOnuLiveStatus() {
	var button = document.getElementById('check-live-status');
	if (!button) {
		return;
	}
	var badge = document.getElementById('live-status');
	var detail = document.getElementById('live-status-detail');
	var labels = {online: 'Online', pending: 'Pending', offline: 'Offline', unknown: 'Unknown'};

	function showResult(status, message, checkedAt) {
		if (!Object.prototype.hasOwnProperty.call(labels, status)) {
			status = 'unknown';
			message = 'Invalid response from server.';
		}
		badge.className = 'rp-badge rp-badge-' + status;
		badge.textContent = 'Live: ' + labels[status];
		detail.textContent = (checkedAt ? 'Checked: ' + checkedAt : '') +
			(message ? (checkedAt ? ' — ' : '') + message : '');
	}

	button.addEventListener('click', function () {
		button.disabled = true;
		badge.className = 'rp-badge rp-badge-unknown';
		badge.textContent = 'Live: Checking...';
		detail.textContent = '';

		jQuery.ajax({
			url: 'onu_live_status.php',
			type: 'POST',
			dataType: 'json',
			data: {customer_id: button.getAttribute('data-customer-id')}
		}).done(function (response) {
			if (!response || typeof response !== 'object') {
				showResult('unknown', 'Invalid response from server.', '');
				return;
			}
			showResult(response.status, response.message, response.checked_at);
		}).fail(function (xhr) {
			var response = xhr.responseJSON;
			showResult('unknown', response && response.message ? response.message : 'Live check failed. Please try again.',
				response && response.checked_at ? response.checked_at : '');
		}).always(function () {
			button.disabled = false;
		});
	});
}

$(initializeOnuLiveStatus);

function getOltPage(olt_id, type) {
	$('#output').toggleClass('rp-detail-content-graphs', type === 'graphs');
	$('#output').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "olt_info.php",
		data: {olt_id: olt_id, type: type},
		type: "POST"
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
	
}

function getPageRF(customer_id, type) {
	var selected = $('#rf_menu option:selected');
	$('#output').toggleClass('rp-detail-content-graphs', type === 'graphs');
	$('#output').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "onu_info.php",
		data: {customer_id: customer_id, type: type, rf_val: selected.val()},
		type: "POST"
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function delete_selected(olt, pon_port) {
	var selected = $('.case:checked').map(function(){
      return $(this).val();
    });;
	$('#modalbody').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "delete_selected_onus.php",
		data: {olt_id: olt, pon_id: pon_port, data: selected.get(), csrf_token: window.raiseponCsrfToken || ''},
		type: "POST"
	}).done(function(data) {
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
	});
}
function orderby(orderby, olt, pon_port, online, offline, pending) {
	$('#output').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "index.php",
		data: {olt_id: olt, pon_id: pon_port, device_type: $("#select-device-type").val(), orderby: orderby, SUBMIT: "LOAD", online: online, offline: offline, pending: pending, initial: "YES"},
		type: "POST"
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function setUniPortStatus(customer_id, port_num, type) {
	var boza = port_num
	var selected = $('#uni_num_' + port_num + ' option:selected');
	$('#output').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "onu_info.php",
		data: {customer_id: customer_id, port_num: port_num, type: type, uni_val: selected.val()},
		type: "POST"
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function RunServiceChange(run) {
	var olt_selected = $('#select-olt option:selected');
	var pon_selected = $('#select-pon option:selected');
	var service_selected = $('#select-service option:selected');
	var new_service_selected = $('#select-new-service option:selected');

	$('#output').html('<center><img src="pic/loading.gif" /></center>');
	jQuery.ajax({
		url: "services.php",
		data: {olt_id: olt_selected.val(), pon_id: pon_selected.val(), service_id: service_selected.val(), service_new_id: new_service_selected.val(), SUBMIT: run},
		type: "POST"
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function getService(service_id) {
	jQuery.ajax({
		url: "service_modal.php",
		data: {service_id: service_id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function getAccount(account_id) {
	jQuery.ajax({
		url: "accounts_modal.php",
		data: {account_id: account_id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function getService_Profile(id) {
	jQuery.ajax({
		url: "service_profile_modal.php",
		data: {id: id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function get_ip_pool(id) {
	jQuery.ajax({
		url: "ip_pool_modal.php",
		data: {id: id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function olt_ip_pool(binding_id) {
	jQuery.ajax({
		url: "olt_ip_pool_modal.php",
		data: {binding_id: binding_id},
		type: "POST"
	}).done(function(data){
		$('#modalbody_binding').html(data);
		$('#Modal_Binding').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function apply_pool(binding_id) {
	jQuery.ajax({
		url: "ip_pool_apply.php",
		data: {binding_id: binding_id},
		type: "POST",
		success:function(data){$('#output').html(data);}
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function getLine_profile(id) {
	jQuery.ajax({
		url: "line_profile_modal.php",
		data: {id: id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function getOlt(olt_id) {
	jQuery.ajax({
		url: "olt_modal.php",
		data: {olt_id: olt_id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function getBackup(id) {
	jQuery.ajax({
		url: "backup_modal.php",
		data: {id: id},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function getBackupEmail(id) {
	jQuery.ajax({
		url: "backup_email_modal.php",
		data: {email_id: id},
		type: "POST"
	}).done(function(data){
		$('#modalbodyemail').html(data);
		$('#myModalEmail').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function getPon(pon_id, olt) {
	jQuery.ajax({
		url: "pon_modal.php",
		data: {pon_id: pon_id, olt: olt},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function addPon(olt) {
	jQuery.ajax({
		url: "pon_modal.php",
		data: {olt: olt},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function getCustomer(customers_id, online, offline, pending, submit_page) {
	jQuery.ajax({
		url: "customers_modal.php",
		data: {customers_id: customers_id, online: online, offline: offline, pending: pending,
			device_type: $("#select-device-type").val(), submit_page: submit_page},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}
function getCustomerSearch(customers_id, submit_page, name, address, phoneNumber, sn) {
	jQuery.ajax({
		url: "customers_modal.php",
		data: {customers_id: customers_id, submit_page: submit_page, search_name: name, search_address: address, search_phone_number: phoneNumber, search_sn: sn},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function editCustomer(olt, pon_port, customers_id) {
	jQuery.ajax({
		url: "customers_modal.php",
		data: {olt: olt, pon_port: pon_port, customers_id: customers_id, repair_onu: 'YES'},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

function addCustomer(olt, pon_port, sn) {
	jQuery.ajax({
		url: "customers_modal.php",
		data: {old_olt: olt, old_pon_port: pon_port, sn: sn},
		type: "POST"
	}).done(function(data){
		$('#modalbody').html(data);
		$('#myModal').modal('show'); 
		$('#xpon').dropdown();
		$('#profiles').dropdown();
		$('#tools').dropdown();
	});
}

if (window.jQuery) {
	jQuery.ajaxPrefilter(function (options, originalOptions, xhr) {
		var method = (options.type || options.method || 'GET').toUpperCase();
		var token = jQuery('meta[name="csrf-token"]').attr('content');
		if (method === 'POST' && token) {
			xhr.setRequestHeader('X-CSRF-Token', token);
		}
	});

	jQuery(document).on('submit', 'form', function () {
		var method = (jQuery(this).attr('method') || 'GET').toUpperCase();
		var token = jQuery('meta[name="csrf-token"]').attr('content');
		if (method === 'POST' && token && !jQuery(this).find('input[name="csrf_token"]').length) {
			jQuery('<input>', {type: 'hidden', name: 'csrf_token', value: token}).appendTo(this);
		}
	});
}

function graph(id, type) {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "graph.php",
		data: {id: id, type: type},
		type: "GET",
		success:function(data){$('#output').html(data);}
	});
}
function graph_onu(id, type) {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "graph.php",
		data: {id: id, type: type},
		type: "GET",
		success:function(data){$('#output').html(data);}
	});
}
function graph_olt(ip_address, index, ifDescr) {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "graph_olt.php",
		data: {ip_address: ip_address, index: index, ifDescr: ifDescr},
		type: "GET",
		success:function(data){$('#output').html(data);}
	});
}

function graph_pon(pon_id, type) {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "graph_pon.php",
		data: {id: pon_id, type: type},
		type: "GET",
		success:function(data){$('#output').html(data);}
	});
}

function LoadGraphs() {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "graphs.php",
		data: $( "#graphs" ).serialize(),
		type: "POST",
		success:function(data){$('#output').html(data);}
	});
}
function LoadIndex() {
	var oltId = $("#select-olt").val();
	var ponId = $("#select-pon").val();
	if (oltId && ponId) {
		try {
			sessionStorage.setItem('raisepon.last-onu-load', JSON.stringify({
				olt_id: oltId,
				pon_id: ponId,
				device_type: $("#select-device-type").val(),
				online: $("#online").prop('checked'),
				offline: $("#offline").prop('checked'),
				pending: $("#pending").prop('checked')
			}));
		} catch (error) {
			// Storage may be disabled; the current load should still proceed.
		}
	}
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "index.php",
		data: $( "#load" ).serialize(),
		type: "POST",
		success:function(data){$('#output').html(data);}
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}

function SearchIndex() {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "index.php",
		data: $( "#search" ).serialize(),
		type: "POST",
		success:function(data){$('#output').html(data);}
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function UnassignedIndex() {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "index.php",
		data: $( "#unassigned" ).serialize(),
		type: "POST",
		success:function(data){$('#output').html(data);}
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function ConfirmDelete() {
	jQuery.ajax({
		url: "index.php",
		data: $('form#confirm_delete').serialize(),
		type: "POST",
		success:function(data){$('#output').html(data);}
	}).done(function(data) {
		$('#myModal').modal('hide'); 
		$(document.body).removeClass('modal-open');
		$('.modal-backdrop').remove();
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
function ShowSamePon(olt_id, pon_id, onu_id) {
	$('#output').html('<img src="pic/loading.gif" />');
	jQuery.ajax({
		url: "index.php",
		data: {olt_id: olt_id, pon_id: pon_id, onu_id: onu_id, online: "YES", offline: "YES", pending: "YES", SUBMIT: "LOAD"},
		type: "POST",
		success:function(data){$('#output').html(data);}
	}).done(function(data) {
		$('#output').html(data);
		$('.dropdown-toggle').dropdown();
	});
}
$(document).ready(function(){
	$(document).on('click', '#navbar2 .nav li a', function () {
		 $('#navbar2 .nav li.active').removeClass('active');
		 $(this).parent().addClass('active');
	});
});

