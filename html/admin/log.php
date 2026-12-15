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
<h3>View Log</h3>
<hr>
<div id='logList' class='log-list'>
<?php
if (count($lines) === 0) {
	echo "<div class='log-line text-muted'>Log is empty.</div>\n";
}
foreach ($lines as $i => $line) {
	$hidden = ($i >= $initial) ? " log-hidden" : "";
	echo "<div class='log-line" . $hidden . "'>" . $h($line) . "</div>\n";
}
?>
</div>
<?php if (count($lines) > $initial) { ?>
<div class='mt-3'>
	<button type='button' id='logMore' class='btn btn-outline-secondary btn-sm'>Show more</button>
</div>
<script>
(function () {
	var step = 15;
	var btn = document.getElementById('logMore');
	btn.addEventListener('click', function () {
		var hidden = document.querySelectorAll('#logList .log-hidden');
		for (var i = 0; i < step && i < hidden.length; i++) { hidden[i].classList.remove('log-hidden'); }
		if (document.querySelectorAll('#logList .log-hidden').length === 0) { btn.style.display = 'none'; }
	});
})();
</script>
<?php } ?>
<?php require_once '../includes/footer.inc.php'; ?>
