(function () {
    var button = document.getElementById('check-live-status');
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
}());
