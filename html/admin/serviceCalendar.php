<?php
//
//	serviceCalendar.php
//
//	Admin management of "no service" days (holidays, maintenance, closures),
//	stored as a JSON file via the no_service class - no database change.
//	A full month calendar (bars per range), an add toolbar (start + optional
//	end range picker), per-day zoom to edit/delete, and a delete-range mode.
//	All view interaction is driven from one JS state object so the modes never
//	collide; mutations POST here and reload.
//
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$username = $session->get_var('username');
$message = "";
$today = date('Y-m-d');
$month = (isset($_REQUEST['m']) && preg_match('/^\d{4}-\d{2}$/', $_REQUEST['m'])) ? $_REQUEST['m'] : date('Y-m');

function cal_redirect($month) {
	header("Location: " . $_SERVER['PHP_SELF'] . "?m=" . urlencode($month));
	exit;
}

// Active (non-completed) orders whose stored ready-by (Requested pickup) date
// falls within an inclusive range - used to warn before adding no-service.
function active_orders_in_range($db, $start, $end) {
	$out = array();
	foreach (functions::getCurrentOrders($db) as $o) {
		if (preg_match('/^Requested pickup: (\\d{4}-\\d{2}-\\d{2})/m', (string) $o['orders_comments'], $m)) {
			if ($m[1] >= $start && $m[1] <= $end) {
				$out[] = array('id' => (int) $o['orders_id'], 'email' => (string) $o['orders_email'],
					'pickup' => $m[1], 'status' => (string) $o['orders_status']);
			}
		}
	}
	return $out;
}

$pending_overlap = null;   // set when an add would hit active orders and isn't confirmed yet

if (isset($_POST['addRange'])) {
	csrf_check($session);
	$start   = trim((string) ($_POST['dStart'] ?? ''));
	$end     = trim((string) ($_POST['dEnd'] ?? ''));
	$type    = (string) ($_POST['dType'] ?? no_service::DEFAULT_TYPE);
	$comment = (string) ($_POST['dComment'] ?? '');
	$valid   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && ($end === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $end));
	$touches_past = ($start < $today) || ($end !== '' && $end < $today);
	if (!$valid) {
		$message = functions::alert("Please choose a valid start date.", 0);
	} elseif ($touches_past && trim($comment) === '') {
		$message = functions::alert("A comment is required for retroactive (past) days.", 0);
	} elseif (!isset($_POST['confirmOverlap']) && count($hit = active_orders_in_range($db, $start, ($end === '' ? $start : $end)))) {
		$pending_overlap = $hit;   // active orders fall in this period - confirm before adding
	} elseif (no_service::add_range($start, $end, $type, $comment, $username) !== false) {
		$log->send_log("No-service added: " . $start . ($end !== '' && $end !== $start ? " to " . $end : "")
			. " (" . $type . ") by " . $username);
		cal_redirect($month);
	} else {
		$message = functions::alert("Couldn't save - the posters directory may not be writable.", 0);
	}
}
elseif (isset($_POST['deleteDay'])) {
	csrf_check($session);
	$date = trim((string) ($_POST['date'] ?? ''));
	$only = trim((string) ($_POST['type'] ?? ''));
	if ($only !== '' && in_array($only, no_service::TYPES, true)) {
		no_service::deactivate($date, $only, $username);
	} else {
		foreach (no_service::types_on($date) as $t) {
			no_service::deactivate($date, $t, $username);
		}
	}
	$log->send_log("No-service removed: " . $date . ($only !== '' ? " (" . $only . ")" : " (day)") . " by " . $username);
	cal_redirect($month);
}
elseif (isset($_POST['changeType'])) {
	csrf_check($session);
	$date = trim((string) ($_POST['date'] ?? ''));
	$old  = (string) ($_POST['oldType'] ?? '');
	$new  = (string) ($_POST['newType'] ?? '');
	no_service::change_type($date, $old, $new, $username);
	$log->send_log("No-service type changed: " . $date . " " . $old . " -> " . $new . " by " . $username);
	cal_redirect($month);
}
elseif (isset($_POST['deleteRange'])) {
	csrf_check($session);
	$start = trim((string) ($_POST['rStart'] ?? ''));
	$end   = trim((string) ($_POST['rEnd'] ?? ''));
	if ($end === '') { $end = $start; }
	no_service::deactivate_range($start, $end, $username);
	$log->send_log("No-service removed (range): " . $start . " to " . $end . " by " . $username);
	cal_redirect($month);
}

// Active entries for the calendar + list.
$entries = array_map(function ($e) {
	return array('date' => $e['date'], 'type' => $e['type'], 'comment' => $e['comment'], 'retro' => $e['retro']);
}, no_service::all());

$type_options = "";
$f_type = (isset($_POST['dType']) && in_array($_POST['dType'], no_service::TYPES, true)) ? $_POST['dType'] : no_service::DEFAULT_TYPE;
foreach (no_service::TYPES as $tv) {
	$sel = ($tv === $f_type) ? " selected" : "";
	$type_options .= "<option value='" . htmlspecialchars($tv, ENT_QUOTES) . "'$sel>" . htmlspecialchars($tv, ENT_QUOTES) . "</option>";
}

require_once 'includes/header.inc.php';
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<h3>Service Calendar</h3>
<hr>
<?php if ($message !== "") { echo $message; } ?>
<p class='text-muted'>No-service days: holidays, maintenance, and other closures. Orders can still be submitted on any day, but these days don't count toward printing turnaround and can't be chosen as a scheduled pickup date. Past days are kept as a record and never shown publicly.</p>

<form id='nsAddForm' method='post' action='<?php echo $h($_SERVER['PHP_SELF']); ?>' class='cal-toolbar' autocomplete='off'>
	<?php echo csrf_field($session); ?>
	<input type='hidden' name='m' id='nsMonth' value='<?php echo $h($month); ?>'>
	<input type='hidden' name='confirmOverlap' id='nsConfirmOverlap' value=''>
	<div class='cal-field'>
		<label class='form-label' for='dStart'>Start</label>
		<input class='form-control' type='date' id='dStart' name='dStart' value='<?php echo $h($_POST['dStart'] ?? ''); ?>'>
	</div>
	<div class='cal-field'>
		<label class='form-label' for='dEnd'>End <span class='cal-opt'>Optional</span></label>
		<input class='form-control' type='date' id='dEnd' name='dEnd' value='<?php echo $h($_POST['dEnd'] ?? ''); ?>'<?php echo (isset($_POST['dStart']) && $_POST['dStart'] !== '') ? '' : ' disabled'; ?>>
	</div>
	<div class='cal-field'>
		<label class='form-label' for='dType'>Type</label>
		<select class='form-select' id='dType' name='dType'><?php echo $type_options; ?></select>
	</div>
	<div class='cal-field cal-grow'>
		<label class='form-label' for='dComment'>Comment <span class='cal-opt'>Optional</span></label>
		<input class='form-control' type='text' id='dComment' name='dComment' maxlength='200' placeholder='Reason (required for past days)' value='<?php echo $h($_POST['dComment'] ?? ''); ?>'>
	</div>
	<div class='cal-field cal-actions'>
		<button class='btn btn-primary' type='submit' name='addRange' id='nsAddBtn'>Add</button>
		<button class='btn btn-outline-secondary' type='button' id='nsResetBtn'>Reset</button>
		<button class='btn btn-outline-danger ms-auto' type='button' id='nsDelRangeBtn'>Delete range</button>
	</div>
	<div id='nsToolbarMsg' class='cal-toolbar-msg' style='display:none'></div>
</form>

<div class='cal-nav'>
	<button class='btn btn-outline-secondary btn-sm' type='button' id='nsPrev'>&laquo;</button>
	<span id='nsMonthLabel' class='cal-month-label'></span>
	<button class='btn btn-outline-secondary btn-sm' type='button' id='nsNext'>&raquo;</button>
	<button class='btn btn-link btn-sm' type='button' id='nsToday'>Today</button>
</div>

<div id='nsCal' class='cal-grid'></div>

<!-- hidden mutation forms the calendar submits -->
<form id='nsDelDayForm' method='post' action='<?php echo $h($_SERVER['PHP_SELF']); ?>' style='display:none'>
	<?php echo csrf_field($session); ?><input type='hidden' name='m' class='nsMonthField' value='<?php echo $h($month); ?>'>
	<input type='hidden' name='date' id='ddDate'><input type='hidden' name='type' id='ddType'><input type='hidden' name='deleteDay' value='1'>
</form>
<form id='nsChangeForm' method='post' action='<?php echo $h($_SERVER['PHP_SELF']); ?>' style='display:none'>
	<?php echo csrf_field($session); ?><input type='hidden' name='m' class='nsMonthField' value='<?php echo $h($month); ?>'>
	<input type='hidden' name='date' id='ctDate'><input type='hidden' name='oldType' id='ctOld'><input type='hidden' name='newType' id='ctNew'><input type='hidden' name='changeType' value='1'>
</form>
<form id='nsDelRangeForm' method='post' action='<?php echo $h($_SERVER['PHP_SELF']); ?>' style='display:none'>
	<?php echo csrf_field($session); ?><input type='hidden' name='m' class='nsMonthField' value='<?php echo $h($month); ?>'>
	<input type='hidden' name='rStart' id='drStart'><input type='hidden' name='rEnd' id='drEnd'><input type='hidden' name='deleteRange' value='1'>
</form>

<div class='stat-card svc-card' style='margin-top:1.25rem'>
	<div class='stat-card-head'><span class='stat-card-title'>Scheduled no-service days</span></div>
	<table class='table table-sm table-bordered table-striped mb-0'>
		<thead class='table-light'><tr><th>Date</th><th>Type</th><th>Comment</th><th></th></tr></thead>
		<tbody>
<?php
if (count($entries) === 0) {
	echo "<tr><td colspan='4' class='text-muted'>No days scheduled.</td></tr>";
}
foreach ($entries as $e) {
	$past = ($e['date'] < $today);
	echo "<tr" . ($past ? " class='text-muted'" : "") . ">";
	echo "<td>" . $h(functions::pretty_datetime($e['date'], false)) . ($e['retro'] ? " <span class='badge bg-secondary'>retroactive</span>" : "") . "</td>";
	echo "<td>" . $h($e['type']) . "</td>";
	echo "<td>" . $h($e['comment']) . "</td>";
	echo "<td class='text-end'><button type='button' class='btn btn-outline-danger btn-sm ns-list-del' data-date='" . $h($e['date']) . "' data-type='" . $h($e['type']) . "'>Remove</button></td>";
	echo "</tr>";
}
?>
		</tbody>
	</table>
</div>

<!-- confirm modal -->
<div id='nsOverlap' class='cal-modal' style='display:none'>
	<div class='cal-modal-box'>
		<div class='mb-2'><strong>Warning: active orders within no-service period</strong></div>
		<ul id='nsOverlapList' class='cal-overlap-list'></ul>
		<div class='cal-modal-actions'>
			<button type='button' class='btn btn-danger btn-sm' id='nsOverlapConfirm'>Confirm</button>
			<button type='button' class='btn btn-outline-secondary btn-sm' id='nsOverlapCancel'>Cancel</button>
		</div>
	</div>
</div>
<div id='nsConfirm' class='cal-modal' style='display:none'>
	<div class='cal-modal-box'>
		<div id='nsConfirmText'>Are you sure?</div>
		<div class='cal-modal-actions'>
			<button type='button' class='btn btn-danger btn-sm' id='nsConfirmYes'>Delete</button>
			<button type='button' class='btn btn-outline-secondary btn-sm' id='nsConfirmNo'>Cancel</button>
		</div>
	</div>
</div>

<style>
.cal-toolbar { display:flex; flex-wrap:wrap; align-items:flex-end; gap:0.75rem; background:#fff; border:1px solid #e9ecef; border-radius:0.5rem; padding:0.9rem 1rem; position:relative; }
.cal-toolbar.del-mode { background:#fdecec; border-color:#f1aeb5; }
.cal-field { display:flex; flex-direction:column; }
.cal-field.cal-grow { flex:1 1 14rem; }
.cal-actions { flex-direction:row; align-items:center; gap:0.5rem; flex:1 1 100%; }
.cal-opt { font-size:0.72rem; color:#adb5bd; font-weight:400; }
.cal-toolbar input.cal-invalid, .cal-toolbar select.cal-invalid { border-color:#dc3545; box-shadow:0 0 0 0.15rem rgba(220,53,69,0.25); }
.cal-toolbar-msg { flex:1 1 100%; color:#b02a37; font-size:0.9rem; transition:opacity 0.6s ease; }
.cal-nav { display:flex; align-items:center; gap:0.6rem; margin:1rem 0 0.4rem; }
.cal-month-label { font-weight:600; font-size:1.1rem; min-width:11rem; text-align:center; }
.cal-grid { border:1px solid #dee2e6; border-radius:0.5rem; overflow:hidden; user-select:none; }
.cal-dow { display:grid; grid-template-columns:repeat(7,1fr); background:#f8f9fa; border-bottom:1px solid #dee2e6; }
.cal-dow div { padding:0.35rem 0.5rem; font-size:0.8rem; font-weight:600; color:#6c757d; text-align:left; }
.cal-week { display:grid; grid-template-columns:repeat(7,1fr); position:relative; }
.cal-day { position:relative; border-right:1px solid #eef0f2; border-top:1px solid #eef0f2; min-height:6.5rem; padding:0.3rem 0.4rem; background:#fff; transition:transform 0.16s ease, box-shadow 0.16s ease; }
.cal-day:nth-child(7n) { border-right:none; }
.cal-day.other-month { background:#fbfbfc; }
.cal-day.is-today .cal-day-num { background:#0d6efd; color:#fff; border-radius:999px; padding:0 0.4rem; }
.cal-day-num { font-size:0.85rem; color:#495057; display:inline-block; }
.cal-day.other-month .cal-day-num { color:#c4c9cf; }
.cal-bars { position:absolute; left:0; right:0; top:1.6rem; pointer-events:none; z-index:3; }
.cal-bar { position:absolute; height:1.15rem; display:flex; align-items:center; font-size:0.68rem; color:#fff; padding:0 0.4rem; white-space:nowrap; overflow:hidden; box-sizing:border-box; }
.cal-bar.round-l { border-top-left-radius:999px; border-bottom-left-radius:999px; }
.cal-bar.round-r { border-top-right-radius:999px; border-bottom-right-radius:999px; }
.ns-holiday { background:#c92a37; }
.ns-maint { background:#e07a00; }
.ns-generic { background:#5c6670; }
.cal-more { position:absolute; font-size:0.7rem; color:#6c757d; cursor:pointer; pointer-events:auto; }
/* zoom */
.cal-day.zoom { transform:scale(1.2); z-index:30; box-shadow:0 10px 30px rgba(0,0,0,0.25); border:1px solid #ced4da; border-radius:0.4rem; min-height:0 !important; }
.cal-zoom-head { display:none; }
.cal-day.zoom .cal-zoom-head { display:flex; align-items:center; justify-content:space-between; gap:0.4rem; background:#e9ecef; margin:-0.3rem -0.4rem 0.3rem; padding:0.2rem 0.4rem; border-radius:0.4rem 0.4rem 0 0; }
.cal-zoom-head .zh-btn { border:none; background:transparent; cursor:pointer; font-size:0.9rem; color:#495057; padding:0 0.2rem; line-height:1; }
.cal-zoom-head .zh-date { font-weight:600; font-size:0.78rem; color:#343a40; }
.cal-day.zoom .cal-day-num { display:none; }
.cal-zoom-entry { margin-bottom:0.3rem; }
.cal-zoom-bar { position:static; width:auto !important; left:auto !important; height:1.15rem; border-radius:999px; cursor:pointer; }
.cal-zoom-entry.sel .cal-zoom-bar { box-shadow:0 0 0 2px #0d6efd; }
.cal-entry-ctrls { display:none; gap:0.3rem; align-items:center; margin-top:0.25rem; flex-wrap:wrap; }
.cal-zoom-entry.sel .cal-entry-ctrls { display:flex; }
.cal-note-none { font-size:0.75rem; color:#adb5bd; }
/* delete-range selection: a red box over the selected columns, above the bars */
.cal-sel-box { position:absolute; top:0; bottom:0; border:2px solid #dc3545; border-radius:0.3rem; pointer-events:none; z-index:6; box-sizing:border-box; }
/* confirm modal */
.cal-modal { position:fixed; inset:0; background:rgba(0,0,0,0.35); display:flex; align-items:center; justify-content:center; z-index:1000; }
.cal-modal-box { background:#fff; border-radius:0.5rem; padding:1.2rem 1.4rem; max-width:24rem; box-shadow:0 10px 30px rgba(0,0,0,0.3); }
.cal-modal-actions { display:flex; gap:0.5rem; justify-content:flex-end; margin-top:1rem; }
.cal-overlap-list { margin:0.3rem 0 0; padding-left:1.2rem; max-height:12rem; overflow:auto; font-size:0.9rem; }
</style>

<script>
window.NS_DATA = {
	entries: <?php echo json_encode($entries); ?>,
	month: <?php echo json_encode($month); ?>,
	today: <?php echo json_encode($today); ?>,
	types: <?php echo json_encode(no_service::TYPES); ?>,
	priority: <?php echo json_encode(no_service::PRIORITY); ?>
};
<?php if ($pending_overlap !== null) { ?>
window.NS_PENDING = <?php echo json_encode($pending_overlap); ?>;
<?php } ?>
</script>
<script src='includes/service_calendar.js'></script>
<?php require_once '../includes/footer.inc.php'; ?>
