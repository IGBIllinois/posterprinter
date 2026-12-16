<?php
//
//	serviceCalendar.php
//
//	Admin management of "no service" days (holidays, maintenance, closures),
//	stored as a JSON file via the no_service class - no database change. These
//	days are excluded from the printing turnaround math and blocked in the
//	public scheduled-pickup calendar; users can still submit orders any day.
//
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$message = "";
if (isset($_POST['addNoService'])) {
	csrf_check($session);
	$date = trim((string) ($_POST['date'] ?? ''));
	$type = (string) ($_POST['type'] ?? no_service::TYPES[0]);
	if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $date)) {
		$message = functions::alert("Please choose a valid date.", 0);
	} elseif (no_service::add($date, $type)) {
		$log->send_log("No-service day added: " . $date . " (" . $type . ") by " . $session->get_var('username'));
		header("Location: " . $_SERVER['PHP_SELF']); exit;
	} else {
		$message = functions::alert("Couldn't save the day - the posters directory may not be writable. Please contact the administrator.", 0);
	}
}
elseif (isset($_POST['removeNoService'])) {
	csrf_check($session);
	$date = trim((string) ($_POST['date'] ?? ''));
	no_service::remove($date);
	$log->send_log("No-service day removed: " . $date . " by " . $session->get_var('username'));
	header("Location: " . $_SERVER['PHP_SELF']); exit;
}

$days = no_service::all();
$today = date('Y-m-d');
$type_options = "";
foreach (no_service::TYPES as $tval) {
	$type_options .= "<option value='" . htmlspecialchars($tval, ENT_QUOTES) . "'>" . htmlspecialchars($tval, ENT_QUOTES) . "</option>";
}

require_once 'includes/header.inc.php';
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<h3>Service Calendar</h3>
<hr>
<?php if ($message !== "") { echo $message; } ?>
<p class='text-muted'>No-service days: holidays, maintenance, and other closures. Orders can still be submitted on any day, but these days don't count toward printing turnaround and can't be chosen as a scheduled pickup date.</p>

<div class='stat-card svc-card'>
	<div class='stat-card-head'><span class='stat-card-title'>Add a day</span></div>
	<form class='d-flex flex-wrap align-items-end gap-3 mb-0' method='post' action='<?php echo $h($_SERVER['PHP_SELF']); ?>'>
		<?php echo csrf_field($session); ?>
		<div>
			<label class='form-label' for='date'>Date</label>
			<input class='form-control' style='width:auto' type='date' id='date' name='date' required>
		</div>
		<div>
			<label class='form-label' for='type'>Type</label>
			<select class='form-select' style='width:auto' id='type' name='type'><?php echo $type_options; ?></select>
		</div>
		<div>
			<button class='btn btn-primary' type='submit' name='addNoService'>Add</button>
		</div>
	</form>
</div>

<div class='stat-card svc-card'>
	<div class='stat-card-head'><span class='stat-card-title'>Scheduled no-service days</span></div>
	<table class='table table-sm table-bordered table-striped mb-0'>
		<thead class='table-light'><tr><th>Date</th><th>Type</th><th class='text-end'>Remove</th></tr></thead>
		<tbody>
<?php
if (count($days) === 0) {
	echo "<tr><td colspan='3' class='text-muted'>No days scheduled.</td></tr>";
}
foreach ($days as $d) {
	$past = ($d['date'] < $today);
	echo "<tr" . ($past ? " class='text-muted'" : "") . ">";
	echo "<td>" . $h(functions::pretty_datetime($d['date'], false)) . ($past ? " <em>(past)</em>" : "") . "</td>";
	echo "<td>" . $h($d['type']) . "</td>";
	echo "<td class='text-end'><form method='post' action='" . $h($_SERVER['PHP_SELF']) . "' style='margin:0' onsubmit=\"return confirm('Remove this no-service day?');\">"
		. csrf_field($session)
		. "<input type='hidden' name='date' value='" . $h($d['date']) . "'>"
		. "<button class='btn btn-outline-danger btn-sm' type='submit' name='removeNoService'>Remove</button></form></td>";
	echo "</tr>";
}
?>
		</tbody>
	</table>
</div>
<?php require_once '../includes/footer.inc.php'; ?>
