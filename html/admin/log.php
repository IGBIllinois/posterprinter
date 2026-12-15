<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$log_contents = (string) $log->get_log();

require_once 'includes/header.inc.php';

// Newest entries first; show a screenful and reveal more in batches of 15.
$lines = preg_split('/\r\n|\r|\n/', $log_contents);
$lines = array_values(array_filter(array_map('trim', $lines), function ($l) { return $l !== ''; }));
$lines = array_reverse($lines);
$initial = 15;
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<div class='d-flex align-items-center justify-content-between'>
	<h3 class='mb-0'>View Log</h3>
	<button type='button' id='logCollapse' class='btn btn-outline-secondary btn-sm'>Collapse</button>
</div>
<hr>
<div id='logBody'>
<div id='logList' class='log-list'>
<?php
if (count($lines) === 0) {
	echo "<div class='log-line text-muted'>Log is empty.</div>\n";
}
foreach ($lines as $i => $line) {
	$hidden = ($i >= $initial) ? " log-hidden" : "";
	// Reformat a leading "YYYY-MM-DD HH:MM:SS" timestamp into the readable
	// Ready-by style (seconds dropped); lines without one are left unchanged.
	$disp = preg_replace_callback('/^\\[?(\\d{4}-\\d{2}-\\d{2}[ T]\\d{2}:\\d{2}:\\d{2})\\]?/',
		function ($m) { return functions::pretty_datetime($m[1], true); }, $line);
	echo "<div class='log-line" . $hidden . "'>" . $h($disp) . "</div>\n";
}
?>
</div>
<?php if (count($lines) > $initial) { ?>
<div class='mt-3'>
	<button type='button' id='logMore' class='btn btn-outline-secondary btn-sm'>Show more</button>
</div>
<?php } ?>
</div>
<script>
(function () {
	var step = 15, initial = <?php echo (int) $initial; ?>;
	var more = document.getElementById('logMore');
	if (more) {
		more.addEventListener('click', function () {
			var hidden = document.querySelectorAll('#logList .log-hidden');
			for (var i = 0; i < step && i < hidden.length; i++) { hidden[i].classList.remove('log-hidden'); }
			if (document.querySelectorAll('#logList .log-hidden').length === 0) { more.style.display = 'none'; }
		});
	}
	// Collapse returns the list to the initial screenful (re-hiding anything
	// revealed by Show more); it does not hide the default entries.
	var collapse = document.getElementById('logCollapse');
	if (collapse) {
		collapse.addEventListener('click', function () {
			var lines = document.querySelectorAll('#logList .log-line');
			for (var i = 0; i < lines.length; i++) {
				if (i < initial) { lines[i].classList.remove('log-hidden'); }
				else { lines[i].classList.add('log-hidden'); }
			}
			if (more) { more.style.display = ''; }
		});
	}
})();
</script>
<?php require_once '../includes/footer.inc.php'; ?>
