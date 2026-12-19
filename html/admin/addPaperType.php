<?php
//
//	addPaperType.php
//
//	Add a paper type (top form) and manage every paper type in the "All Paper
//	Types" grid below: edit name/cost/width in place (auto-saves on change,
//	reverts on error), toggle Active, or set the Default. Only the Add button
//	creates a new row; duplicate active names are refused by the model.
//
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

// ---- AJAX row actions (in-place auto-save). JSON, and exit before any HTML. ----
if (isset($_POST['ajax'])) {
	header('Content-Type: application/json');
	$sent = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
	$have = (string) $session->get_var('csrf_token');
	if ($have === '' || !hash_equals($have, $sent)) {
		echo json_encode(array('success' => false, 'message' => 'Session expired. Please reload the page.'));
		exit;
	}
	$papertype = new papertype($db, (int) ($_POST['id'] ?? 0));
	if (!$papertype->get_id()) {
		echo json_encode(array('success' => false, 'message' => 'Paper type not found.'));
		exit;
	}
	switch ($_POST['ajax']) {
		case 'update':
			$r = $papertype->update(trim((string) ($_POST['name'] ?? '')), trim((string) ($_POST['cost'] ?? '')), trim((string) ($_POST['width'] ?? '')));
			echo json_encode(array('success' => (bool) $r['RESULT'], 'message' => trim(strip_tags((string) ($r['MESSAGE'] ?? '')))));
			break;
		case 'active':
			$ok = $papertype->set_available(!empty($_POST['value']) ? 1 : 0);
			echo json_encode(array('success' => (bool) $ok));
			break;
		case 'default':
			$ok = $papertype->set_default();
			echo json_encode(array('success' => (bool) $ok));
			break;
		default:
			echo json_encode(array('success' => false, 'message' => 'Unknown action.'));
	}
	exit;
}

// ---- Add a new paper type (full submit; stays here so it shows in the grid). ----
$result = array();
if (isset($_POST['addPaperType'])) {
	csrf_check($session);
	$name = trim(rtrim($_POST['name']));
	$cost = trim(rtrim($_POST['cost']));
	$width = trim(rtrim($_POST['width']));
	$default = !empty($_POST['default']) ? 1 : 0;
	$papertype = new papertype($db);
	$result = $papertype->create($name, $cost, $width, $default);
	if ($result['RESULT']) {
		header('Location: addPaperType.php');
		exit;
	}
}

// All paper types (active + inactive), de-duped by name (prefer the active row).
$byName = array();
foreach (functions::getAllPaperTypes($db) as $r) {
	$nm = $r['name'];
	if (!isset($byName[$nm]) || ((int) $r['available'] === 1 && (int) $byName[$nm]['available'] !== 1)) {
		$byName[$nm] = $r;
	}
}
$gridRows = array_values($byName);

$csrf = csrf_token($session);
require_once 'includes/header.inc.php';
?>

<style>
.svc-grid td { vertical-align: middle; }
.svc-grid tr.g-ok td { animation: gOk 1.1s ease; }
.svc-grid tr.g-err td { animation: gErr 1.1s ease; }
@keyframes gOk { from { background: #d1e7dd; } to { background: transparent; } }
@keyframes gErr { from { background: #f8d7da; } to { background: transparent; } }
.g-toast { position: fixed; bottom: 1rem; left: 50%; transform: translateX(-50%); background: #343a40; color: #fff; padding: .5rem .9rem; border-radius: .4rem; opacity: 0; transition: opacity .2s ease; z-index: 1080; pointer-events: none; max-width: 90vw; }
.g-toast.show { opacity: 1; }
</style>

<h3>Paper Types</h3>
<hr>
<?php if (!empty($result['MESSAGE'])) { echo $result['MESSAGE']; } ?>

<form id='addForm' action='addPaperType.php' method='post'>
<?php echo csrf_field($session); ?>
<table class='table table-bordered table-sm'>
	<tr><th colspan='4'>Add New Paper Type</th></tr>
	<tr>
		<td class='text-end' style='width:9rem'>Name</td>
		<td><input class='form-control form-control-sm' type='text' name='name' maxlength='40' value='<?php if (isset($name) && empty($result['RESULT'])) { echo htmlspecialchars($name, ENT_QUOTES); } ?>'></td>
		<td class='text-end' style='width:9rem'>Cost / Inch</td>
		<td><div class='input-group input-group-sm'><span class='input-group-text'>$</span><input class='form-control' type='text' name='cost' value='<?php if (isset($cost) && empty($result['RESULT'])) { echo htmlspecialchars($cost, ENT_QUOTES); } ?>'></div></td>
	</tr>
	<tr>
		<td class='text-end'>Width (Max: <?php echo settings::get_max_width(); ?>)</td>
		<td><div class='input-group input-group-sm'><input class='form-control' type='text' name='width' maxlength='2' value='<?php if (isset($width) && empty($result['RESULT'])) { echo htmlspecialchars($width, ENT_QUOTES); } ?>'><span class='input-group-text'>in</span></div></td>
		<td class='text-end'>Make Default</td>
		<td><input type='checkbox' name='default' value='1'></td>
	</tr>
</table>
</form>

<h5 class='mt-4'>All Paper Types</h5>
<table class='table table-bordered table-sm table-striped svc-grid' id='ptGrid'>
	<thead class='table-light'>
	<tr><th>Name</th><th>Cost / Inch</th><th>Max Width</th><th class='text-center' style='width:6rem'>Default</th><th class='text-center' style='width:6rem'>Active</th></tr>
	</thead>
	<tbody>
<?php foreach ($gridRows as $row):
	$id = (int) $row['id'];
	$active = ((int) $row['available'] === 1);
	$isDef = ((int) $row['paperTypes_default'] === 1);
?>
	<tr data-id='<?php echo $id; ?>'>
		<td><input class='form-control form-control-sm g-f' data-k='name' maxlength='40' value='<?php echo htmlspecialchars($row['name'], ENT_QUOTES); ?>'></td>
		<td><div class='input-group input-group-sm'><span class='input-group-text'>$</span><input class='form-control g-f' data-k='cost' value='<?php echo htmlspecialchars($row['cost'], ENT_QUOTES); ?>'></div></td>
		<td><div class='input-group input-group-sm'><input class='form-control g-f' data-k='width' maxlength='2' value='<?php echo htmlspecialchars($row['width'], ENT_QUOTES); ?>'><span class='input-group-text'>in</span></div></td>
		<td class='text-center'><input type='radio' name='pt-default' class='g-default'<?php if ($isDef) { echo ' checked'; } ?>></td>
		<td class='text-center'><input type='checkbox' class='g-active'<?php if ($active) { echo ' checked'; } ?>></td>
	</tr>
<?php endforeach; ?>
	</tbody>
</table>

<div class='mt-3 mb-4'>
	<button class='btn btn-primary' type='submit' form='addForm' name='addPaperType' value='1'>Add Paper Type</button>
	<a class='btn btn-secondary' href='serviceOptions.php'>Close</a>
</div>

<script>
(function () {
	var CSRF = <?php echo json_encode($csrf); ?>;
	var toast = null;
	function showToast(msg) {
		if (!toast) { toast = document.createElement('div'); toast.className = 'g-toast'; document.body.appendChild(toast); }
		toast.textContent = msg;
		toast.classList.add('show');
		clearTimeout(toast._t);
		toast._t = setTimeout(function () { toast.classList.remove('show'); }, 2600);
	}
	function flash(tr, ok, msg) {
		tr.classList.remove('g-ok', 'g-err');
		void tr.offsetWidth;
		tr.classList.add(ok ? 'g-ok' : 'g-err');
		if (msg) { showToast(msg); }
	}
	function post(action, data) {
		var fd = new FormData();
		fd.append('ajax', action);
		fd.append('csrf_token', CSRF);
		for (var k in data) { fd.append(k, data[k]); }
		return fetch('addPaperType.php', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, message: 'Network error.' }; });
	}
	document.querySelectorAll('#ptGrid tbody tr').forEach(function (tr) {
		tr.querySelectorAll('.g-f').forEach(function (i) { i.dataset.last = i.value; });
		function saveRow() {
			var vals = {};
			tr.querySelectorAll('.g-f').forEach(function (i) { vals[i.getAttribute('data-k')] = i.value.trim(); });
			post('update', { id: tr.dataset.id, name: vals.name, cost: vals.cost, width: vals.width }).then(function (j) {
				if (j.success) {
					tr.querySelectorAll('.g-f').forEach(function (i) { i.dataset.last = i.value; });
					flash(tr, true, '');
				} else {
					tr.querySelectorAll('.g-f').forEach(function (i) { i.value = i.dataset.last; });
					flash(tr, false, j.message || 'Could not save.');
				}
			});
		}
		tr.querySelectorAll('.g-f').forEach(function (inp) {
			inp.addEventListener('change', function () {
				if (inp.value.trim() === (inp.dataset.last || '').trim()) { return; }
				saveRow();
			});
		});
		var active = tr.querySelector('.g-active');
		if (active) {
			active.addEventListener('change', function () {
				post('active', { id: tr.dataset.id, value: active.checked ? 1 : 0 }).then(function (j) {
					if (!j.success) { active.checked = !active.checked; flash(tr, false, j.message || 'Could not change active state.'); }
					else { flash(tr, true, ''); }
				});
			});
		}
		var def = tr.querySelector('.g-default');
		if (def) {
			def.addEventListener('change', function () {
				if (!def.checked) { return; }
				post('default', { id: tr.dataset.id }).then(function (j) {
					if (!j.success) { flash(tr, false, j.message || 'Could not set default.'); }
					else { flash(tr, true, ''); }
				});
			});
		}
	});
})();
</script>

<?php require_once '../includes/footer.inc.php'; ?>
