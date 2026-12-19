<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

if (isset($_POST['selectedDate'])) {
	$year = $_POST['year'];
	$month = $_POST['month'];
	
}
elseif (isset($_GET['month'], $_GET['year'])) {
	// Returning from an order page: keep the month that was being viewed.
	$year = (int) $_GET['year'];
	$month = (int) $_GET['month'];
}
else {
	$year = date("Y");
	$month = date("m");
}


//runs query and gets previous orders
$orders = functions::getPreviousOrders($db,$month,$year);

$orders_html = "";
if (count($orders) == 0) { $orders_html = "<tr><td colspan='5'>No Orders</td></tr>"; }
else {
	foreach ($orders as $order) {
		// Cancelled orders are listed for the record but are NOT billed:
		// the monthly total, both report exports and the statistics all
		// count only 'Completed' orders. Gray them out so that is visible.
		$is_cancelled = ($order["orders_status"] == 'Cancel');
		$orders_html .= $is_cancelled ? "<tr class='table-secondary text-muted'>" : "<tr>";
		$orders_html .= "<td><a href='order.php?order_id=" . (int) $order["orders_id"] . "&from=billing&month=" . (int) $month . "&year=" . (int) $year . "'>" . (int) $order["orders_id"] . "</a></td>";
		$orders_html .= "<td>" . htmlspecialchars($order["orders_email"], ENT_QUOTES) . "</td>";
		$orders_html .= "<td>$" . $order["orders_totalCost"] . "</td>";
		$orders_html .= "<td><a href='download.php?orderId=" . (int) $order["orders_id"] . "'>" . htmlspecialchars($order["orders_fileName"], ENT_QUOTES) . "</a></td>";
		$orders_html .= $is_cancelled
			? "<td><em>Cancelled (not billed)</em></td>"
			: "<td>" . htmlspecialchars($order["orders_status"], ENT_QUOTES) . "</td>";
		$orders_html .= "</tr>";
	
	}
}

//////Year////////
$year_html = "<select class='form-select' style='width:auto' id='year' name='year'>";
for ($i=2007; $i<=date("Y");$i++) {
	if ($i == $year) { $year_html .= "<option value='$i' selected='true'>$i</option>"; }
	else { $year_html .= "<option value='$i'>$i</option>"; }
}
$year_html .= "</select>";

///////Month///////
$month_html = "<select class='form-select' style='width:auto' id='month' name='month'>";
for ($i=1;$i<=12;$i++) {
	$mname = date('F', mktime(0, 0, 0, $i, 1));
	$sel = ($i == $month) ? " selected" : "";
	$month_html .= "<option value='$i'$sel>$mname</option>";
}
$month_html .= "</select>";


$startDate = $year . "/" . $month . "/01";
$endDate =  date('Y/m/d',strtotime('-1 second',strtotime('+1 month',strtotime($startDate))));
$stats = new statistics($db,$startDate,$endDate);


require_once 'includes/header.inc.php';

?>

<h3>Billing Reports</h3>
<hr>

<div class='stat-card svc-card'>
	<form class='d-flex flex-wrap align-items-end gap-3 mb-0' action='<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES); ?>' method='post'>
		<div>
			<label class='form-label' for='month'>Month</label>
			<?php echo $month_html; ?>
		</div>
		<div>
			<label class='form-label' for='year'>Year</label>
			<?php echo $year_html; ?>
		</div>
		<div>
			<button class='btn btn-primary' type='submit' name='selectedDate'>Get Records</button>
		</div>
	</form>
</div>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'><?php echo date('F', mktime(0, 0, 0, (int) $month, 1)) . ' ' . (int) $year; ?></span>
		<span class='billing-total'>Monthly Total: $<?php echo $stats->pretty_cost(); ?></span>
	</div>
	<table class='table table-bordered table-sm table-striped mb-0'>
		<thead class='table-light'>
		<tr>
			<th>Order Number</th>
			<th>Email</th>
			<th>Total Cost</th>
			<th>File Name</th>
			<th>Status</th>
		</tr>
		</thead>
		<tbody>
<?php echo $orders_html; ?>
		</tbody>
	</table>
</div>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'>Export</span>
	</div>
	<form class='form d-flex flex-wrap align-items-center gap-2 mb-0' action='report.php' method='post'>
		<input type='hidden' name='month' value='<?php echo (int) $month; ?>' />
		<input type='hidden' name='year' value='<?php echo (int) $year; ?>' />
		<select class="form-select" style='width:auto' name='report_type'>
			<option value='xlsx'>Excel 2007</option>
			<option value='csv'>CSV</option>
		</select>
		<button type='submit' class='btn btn-primary' name='create_report'>Create Report</button>
		<button type='submit' class='btn btn-primary' name='create_boa_report'>Create BOA Report</button>
	</form>
</div>
<?php require_once '../includes/footer.inc.php'; ?>
