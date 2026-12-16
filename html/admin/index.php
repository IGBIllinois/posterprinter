<?php
/////////////////////////////////////////////
//
//	Poster Printer Order Submission
//	index.php
//
//	Views the current orders that need to be processed and
//	changes the status from New, In Progress, and Completed.
//	The Status-column checkbox turns the column into dropdowns
//	for mass status updates.
//
///////////////////////////////////////////////

require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

// Mass status update from the Status-column editor.
if (isset($_POST['massUpdate'])) {
	csrf_check($session);
	$valid = array_values(order::STATUS);
	$statuses = (isset($_POST['status']) && is_array($_POST['status'])) ? $_POST['status'] : array();
	foreach ($statuses as $oid => $new) {
		$oid = (int) $oid;
		if ($oid <= 0 || !in_array($new, $valid, true)) { continue; }
		$o = new order($db, $oid);
		$old = $o->get_status();
		if ($old !== $new) {
			$o->set_status($new, $session->get_var('username'));
			$log->send_log("Order " . $oid . " status changed from '" . $old . "' to '" . $new . "' by " . $session->get_var('username'));
			// Mirror the single-order page: completing an order emails the
			// customer to come pick it up. A mail failure must not hide the
			// status change (already saved).
			if ($new === order::STATUS['COMPLETED']) {
				try {
					$o->mailUserOrderComplete();
				} catch (\Throwable $mailError) {
					error_log('poster admin/index.php: COMPLETED email failed for order ' . $oid . ': ' . $mailError->getMessage());
					$log->send_log("Order " . $oid . ": 'poster completed' email failed: " . $mailError->getMessage(), \IGBIllinois\log::ERROR);
				}
			}
		}
	}
	header('Location: index.php');
	exit;
}

require_once 'includes/header.inc.php';

$orders = functions::getCurrentOrders($db);

// Requested pickup date is stored as a labeled line in the comments (no DB
// column yet). Read it for display and sort by it: soonest pickup first,
// orders without one (older orders) at the end, ties by order number.
foreach ($orders as &$o) {
	$o['pickup'] = preg_match('/^Requested pickup: (\d{4}-\d{2}-\d{2})/m', (string) $o['orders_comments'], $m)
		? $m[1] : '';
	$o['pickup_key'] = $o['pickup'];
	// "Print before" shows the order's own "Ready by" line (date + time);
	// falls back to the requested pickup date. Sorting still uses pickup_key.
	$o['readyby'] = preg_match('/^Ready by: (.+)$/m', (string) $o['orders_comments'], $mr)
		? trim($mr[1]) : '';
}
unset($o);
usort($orders, function ($a, $b) {
	if ($a['pickup_key'] === $b['pickup_key']) return $a['orders_id'] <=> $b['orders_id'];
	if ($a['pickup_key'] === '') return 1;
	if ($b['pickup_key'] === '') return -1;
	return strcmp($a['pickup_key'], $b['pickup_key']);
});

$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$status_values = array_values(order::STATUS);
$ns_dates = no_service::dates();   // active no-service days, to flag affected orders

$orders_html = "";
if (count($orders) == 0) {
	$orders_html = "<tr><td colspan='10'>None</td></tr>";
}
else {
	foreach ($orders as $order) {
		$oid = (int) $order["orders_id"];
		$cur = (string) $order["orders_status"];
		$ns_hit = ($order["pickup"] !== "" && in_array($order["pickup"], $ns_dates, true));
		$rowcls = array();
		if ($order["rushOrder_name"] == "Yes") { $rowcls[] = "table-danger"; }
		if ($ns_hit) { $rowcls[] = "order-ns"; }
		$orders_html .= count($rowcls) ? "<tr class='" . implode(" ", $rowcls) . "'>" : "<tr>";
		$ns_info = $ns_hit ? "<span class='order-ns-info' title='Ready-by date falls in a no-service period'>i</span>" : "";
		$orders_html .= "<td class='order-num-cell'>" . $ns_info . "<a href='order.php?order_id=" . $oid . "'>" . $oid . "</a></td>";
		$print_before = ($order["readyby"] !== '') ? $order["readyby"] : functions::pretty_datetime($order["pickup"], false);
		$orders_html .= "<td>" . $h($print_before) . "</td>";
		$orders_html .= "<td>" . $h($order["orders_email"]) . "</td>";
		$orders_html .= "<td>" . $h(functions::pretty_datetime($order["orders_timeCreated"], false)) . "</td>";
		$log_meta = order::parse_log($order["orders_comments"]);
		$status_updated = ($log_meta['su'] !== '') ? $log_meta['su'] : $order["orders_timeCreated"];
		$orders_html .= "<td>" . $h(functions::pretty_datetime($status_updated, true)) . "</td>";
		$orders_html .= "<td>" . $h($order["paperTypes_name"]) . "</td>";
		$tube = (isset($order["posterTube_name"]) && $order["posterTube_name"] == "Yes");
		$orders_html .= "<td class='text-center'><input type='checkbox' class='form-check-input' disabled" . ($tube ? " checked" : "") . "></td>";
		$orders_html .= "<td>$" . $h($order["orders_totalCost"]) . "</td>";
		$orders_html .= "<td><a href='download.php?orderId=" . $oid . "'>" . $h($order["orders_fileName"]) . "</a></td>";
		$sel = "<select name='status[" . $oid . "]' class='form-select form-select-sm status-sel' style='display:none'>";
		foreach ($status_values as $sv) {
			$sel .= "<option value='" . $h($sv) . "'" . ($sv === $cur ? " selected" : "") . ">" . $h($sv) . "</option>";
		}
		$sel .= "</select>";
		$orders_html .= "<td><span class='status-text'>" . $h($cur) . "</span>" . $sel . "</td>";
		$orders_html .= "</tr>";
	}
}
?>
<h3>Current Orders</h3>
<hr>
<form method='post' action='index.php'>
<?php echo csrf_field($session); ?>
<input type='hidden' name='massUpdate' value='1'>
<table class='table table-bordered table-sm table-striped'>
	<thead class='table-light'>
	<tr>
		<th>Order Number</th>
		<th>Print Before</th>
		<th>Email</th>
		<th>Submitted</th>
		<th>Status Updated</th>
		<th>Paper Type</th>
		<th>Poster Tube</th>
		<th>Total Cost</th>
		<th>File Name</th>
		<th>Status <input type='checkbox' class='form-check-input' id='massToggle' title='Edit statuses for a mass update'></th>
	</tr>
	</thead>
	<tbody>
<?php echo $orders_html; ?>
	</tbody>
</table>
<div id='massBar' class='mb-3' style='display:none'>
	<button type='submit' class='btn btn-primary btn-sm'>Save status changes</button>
</div>
</form>
<script>
(function () {
	var toggle = document.getElementById('massToggle');
	if (!toggle) { return; }
	toggle.addEventListener('change', function () {
		var on = toggle.checked;
		document.querySelectorAll('.status-sel').forEach(function (s) { s.style.display = on ? '' : 'none'; });
		document.querySelectorAll('.status-text').forEach(function (t) { t.style.display = on ? 'none' : ''; });
		document.getElementById('massBar').style.display = on ? '' : 'none';
	});
})();
</script>
<?php require_once '../includes/footer.inc.php'; ?>
