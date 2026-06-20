<?php
defined( 'ABSPATH' ) || exit;

$table = new QuestAsap\Admin\DealerListTable();
$table->prepare_items();
?>

<div class="wrap quest-sap-dealers">
	<h1><?php esc_html_e( 'Dealer Management', 'quest-asap' ); ?></h1>
	<?php $table->views(); ?>
	<form method="get">
		<input type="hidden" name="page" value="quest-sap-dealers">
		<?php $table->display(); ?>
	</form>
</div>

<script>
(function() {
	document.querySelectorAll('.quest-dealer-action').forEach(function(btn) {
		btn.addEventListener('click', function() {
			var action = this.getAttribute('data-action');
			var userId = this.getAttribute('data-user');
			var nonce  = this.getAttribute('data-nonce');
			var row    = this.closest('tr');

			if (!confirm(action === 'approve' ? 'Approve this dealer?' : 'Reject this dealer?')) return;

			this.disabled = true;
			this.textContent = 'Processing...';

			var xhr = new XMLHttpRequest();
			xhr.open('POST', ajaxurl);
			xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
			xhr.onload = function() {
				var data;
				try { data = JSON.parse(xhr.responseText); } catch(e) { return; }
				if (data.success) {
					row.style.opacity = '0.5';
					var statusCell = row.querySelector('.column-status');
					if (statusCell) {
						statusCell.innerHTML = action === 'approve'
							? '<span class="quest-status quest-status--approved">Approved</span>'
							: '<span class="quest-status quest-status--rejected">Rejected</span>';
					}
					var actionsCell = row.querySelector('.column-actions');
					if (actionsCell) {
						var editLink = actionsCell.querySelector('a.button');
						actionsCell.innerHTML = (editLink ? editLink.outerHTML : '');
					}
				} else {
					alert(data.data.message || 'Error');
					btn.disabled = false;
					btn.textContent = action === 'approve' ? 'Approve' : 'Reject';
				}
			};
			xhr.send('action=quest_dealer_action&dealer_action=' + action + '&user_id=' + userId + '&nonce=' + nonce);
		});
	});
})();
</script>
