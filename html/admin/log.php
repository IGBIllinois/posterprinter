<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$log_contents = (string) $log->get_log();

require_once 'includes/header.inc.php';

// Reader-side date navigation over the existing flat log (no change to how the
// log is written). Every line is bucketed by the date in its leading
// "YYYY-MM-DD HH:MM:SS" stamp; a line without one inherits the day of the line
// above it. The dropdowns and prev/next move between days that have entries.
$date_re = '/^\[?(\d{4})-(\d{2})-(\d{2})[ T]\d{2}:\d{2}:\d{2}\]?/';
$all = preg_split('/\r\n|\r|\n/', $log_contents);
$all = array_values(array_filter(array_map('trim', $all), function ($l) { return $l !== ''; }));

$by_date = array();           // 'Y-m-d' => [lines] in chronological (file) order
$last = null;
foreach ($all as $ln) {
	if (preg_match($date_re, $ln, $m)) { $last = $m[1] . '-' . $m[2] . '-' . $m[3]; }
	$key = ($last !== null) ? $last : 'undated';
	$by_date[$key][] = $ln;
}
$dates = array_keys($by_date);
usort($dates, function ($a, $b) {           // newest day first; 'undated' sinks to the end
	if ($a === 'undated') { return 1; }
	if ($b === 'undated') { return -1; }
	return strcmp($b, $a);
});

// Selected day: an explicit ?date wins when it has entries, else the newest day.
$sel = isset($_GET['date']) ? (string) $_GET['date'] : '';
if (!isset($by_date[$sel])) { $sel = isset($dates[0]) ? $dates[0] : ''; }
$sel_lines = ($sel !== '') ? array_reverse($by_date[$sel]) : array();   // newest-first within the day

$initial = 15;
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

if ($sel === '')             { $sel_label = 'No log entries'; }
elseif ($sel === 'undated')  { $sel_label = 'Undated entries'; }
else                         { $sel_label = date('l, F j, Y', strtotime($sel)); }
$n = count($sel_lines);
?>
<div class='d-flex align-items-center justify-content-between flex-wrap gap-2'>
	<h3 class='mb-0'>View Log</h3>
	<button type='button' id='logCollapse' class='btn btn-outline-secondary btn-sm'>Collapse</button>
</div>
<hr>
<?php if (count($dates) === 0) { ?>
	<div class='log-line text-muted'>Log is empty.</div>
<?php } else { ?>
<div class='log-nav d-flex align-items-center flex-wrap gap-2 mb-2'>
	<button type='button' id='logPrev' class='btn btn-outline-secondary btn-sm'>&lsaquo; Older</button>
	<select id='logYear' class='form-select form-select-sm' style='width:auto'></select>
	<select id='logMonth' class='form-select form-select-sm' style='width:auto'></select>
	<select id='logDay' class='form-select form-select-sm' style='width:auto'></select>
	<button type='button' id='logNext' class='btn btn-outline-secondary btn-sm'>Newer &rsaquo;</button>
	<span class='text-muted ms-2'><?php echo $h($sel_label); ?> &middot; <?php echo (int) $n . ' ' . ($n === 1 ? 'entry' : 'entries'); ?></span>
</div>
<div id='logBody'>
<div id='logList' class='log-list'>
<?php
foreach ($sel_lines as $i => $line) {
	$hidden = ($i >= $initial) ? " log-hidden" : "";
	// Reformat a leading "YYYY-MM-DD HH:MM:SS" stamp into the readable style
	// (seconds dropped); lines without one are left unchanged.
	$disp = preg_replace_callback('/^\[?(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})\]?/',
		function ($m) { return functions::pretty_datetime($m[1], true); }, $line);
	echo "<div class='log-line" . $hidden . "'>" . $h($disp) . "</div>\n";
}
?>
</div>
<?php if ($n > $initial) { ?>
<div class='mt-3'>
	<button type='button' id='logMore' class='btn btn-outline-secondary btn-sm'>Show more</button>
</div>
<?php } ?>
</div>
<?php } ?>
<script>
(function () {
	var AVAIL = <?php echo json_encode($dates); ?>;   // 'Y-m-d' newest-first (may end with 'undated')
	var SEL = <?php echo json_encode($sel); ?>;
	function go(d) { window.location.href = window.location.pathname + '?date=' + encodeURIComponent(d); }

	var real = AVAIL.filter(function (d) { return d !== 'undated'; });
	var elY = document.getElementById('logYear'), elM = document.getElementById('logMonth'), elD = document.getElementById('logDay');
	var MON = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
	function uniq(a) { return a.filter(function (v, i) { return a.indexOf(v) === i; }); }
	// Newest available day whose string starts with prefix (e.g. '2026-' or '2026-03-').
	function latest(prefix) { for (var i = 0; i < real.length; i++) { if (real[i].indexOf(prefix) === 0) { return real[i]; } } return null; }

	if (elY && SEL && SEL !== 'undated' && real.length) {
		var ySel = SEL.slice(0, 4), mSel = SEL.slice(5, 7), dSel = SEL.slice(8, 10);
		var years = uniq(real.map(function (d) { return d.slice(0, 4); }));
		var months = uniq(real.filter(function (d) { return d.slice(0, 4) === ySel; }).map(function (d) { return d.slice(5, 7); }));
		var days = real.filter(function (d) { return d.slice(0, 7) === ySel + '-' + mSel; }).map(function (d) { return d.slice(8, 10); });

		elY.innerHTML = years.map(function (y) { return "<option value='" + y + "'" + (y === ySel ? ' selected' : '') + ">" + y + "</option>"; }).join('');
		elM.innerHTML = months.map(function (mm) { return "<option value='" + mm + "'" + (mm === mSel ? ' selected' : '') + ">" + MON[+mm - 1] + "</option>"; }).join('');
		elD.innerHTML = days.map(function (dd) { return "<option value='" + dd + "'" + (dd === dSel ? ' selected' : '') + ">" + (+dd) + "</option>"; }).join('');

		elY.addEventListener('change', function () { var d = latest(elY.value + '-'); if (d) { go(d); } });
		elM.addEventListener('change', function () { var d = latest(ySel + '-' + elM.value + '-'); if (d) { go(d); } });
		elD.addEventListener('change', function () { go(ySel + '-' + mSel + '-' + elD.value); });
	} else if (elY) {
		[elY, elM, elD].forEach(function (s) { if (s) { s.disabled = true; s.innerHTML = "<option>" + (SEL === 'undated' ? 'Undated' : '—') + "</option>"; } });
	}

	// Prev = older day (next entry in the newest-first list); Next = newer day.
	var idx = AVAIL.indexOf(SEL);
	var prev = document.getElementById('logPrev'), next = document.getElementById('logNext');
	if (prev) { if (idx < 0 || idx >= AVAIL.length - 1) { prev.disabled = true; } else { prev.addEventListener('click', function () { go(AVAIL[idx + 1]); }); } }
	if (next) { if (idx <= 0) { next.disabled = true; } else { next.addEventListener('click', function () { go(AVAIL[idx - 1]); }); } }

	// Within-day pagination: show a screenful, reveal more in batches of 15.
	var step = 15, initial = <?php echo (int) $initial; ?>;
	var more = document.getElementById('logMore');
	if (more) {
		more.addEventListener('click', function () {
			var hidden = document.querySelectorAll('#logList .log-hidden');
			for (var i = 0; i < step && i < hidden.length; i++) { hidden[i].classList.remove('log-hidden'); }
			if (document.querySelectorAll('#logList .log-hidden').length === 0) { more.style.display = 'none'; }
		});
	}
	// Collapse returns the day's list to the initial screenful.
	var collapse = document.getElementById('logCollapse');
	if (collapse) {
		collapse.addEventListener('click', function () {
			var lines = document.querySelectorAll('#logList .log-line');
			for (var i = 0; i < lines.length; i++) {
				if (i < initial) { lines[i].classList.remove('log-hidden'); } else { lines[i].classList.add('log-hidden'); }
			}
			if (more) { more.style.display = ''; }
		});
	}
})();
</script>
<?php require_once '../includes/footer.inc.php'; ?>
