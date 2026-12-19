<?php
//
//	addFinishOption.php
//
//	Add a finish option (top form) and manage every finish in the "All Finish
//	Options" grid below: edit values in place (auto-saves on change, reverts on
//	error), toggle Active, set Default, and pick which paper types each finish
//	applies to via the Paper Types multi-select (stored in the finish_papertypes
//	JSON map). Only the Add button creates a new row; duplicate active names are
//	refused by the model.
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
	$id = (int) ($_POST['id'] ?? 0);
	// 'mapping' writes the JSON store keyed by finish id; the others touch the row.
	if ($_POST['ajax'] === 'mapping') {
		$ids = array_filter(array_map('intval', explode(',', (string) ($_POST['paperTypes'] ?? ''))));
		$ok = finish_papertypes::set($id, array_values($ids));
		echo json_encode(array('success' => (bool) $ok));
		exit;
	}
	$finishoption = new finishoption($db, $id);
	if (!$finishoption->get_id()) {
		echo json_encode(array('success' => false, 'message' => 'Finish option not found.'));
		exit;
	}
	switch ($_POST['ajax']) {
		case 'update':
			$r = $finishoption->update(trim((string) ($_POST['name'] ?? '')), trim((string) ($_POST['cost'] ?? '')), trim((string) ($_POST['maxWidth'] ?? '')), trim((string) ($_POST['maxLength'] ?? '')));
			echo json_encode(array('success' => (bool) $r['RESULT'], 'message' => trim(strip_tags((string) ($r['MESSAGE'] ?? '')))));
			break;
		case 'active':
			$ok = $finishoption->set_available(!empty($_POST['value']) ? 1 : 0);
			echo json_encode(array('success' => (bool) $ok));
			break;
		case 'default':
			$ok = $finishoption->set_default();
			echo json_encode(array('success' => (bool) $ok));
			break;
		default:
			echo json_encode(array('success' => false, 'message' => 'Unknown action.'));
	}
	exit;
}

// ---- Add a new finish option (full submit; stays here so it shows in the grid). ----
$result = array();
if (isset($_POST['addFinishOption'])) {
	csrf_check($session);
	$name = trim(rtrim($_POST['name']));
	$cost = trim(rtrim($_POST['cost']));
	$maxWidth = trim(rtrim($_POST['maxWidth']));
	$maxLength = trim(rtrim($_POST['maxLength']));
	$default = !empty($_POST['default']) ? 1 : 0;
	$finishoption = new finishoption($db);
	$result = $finishoption->create($name, $cost, $maxWidth, $maxLength, $default);
	if ($result['RESULT']) {
		$ids = array_filter(array_map('intval', explode(',', (string) ($_POST['paperTypes'] ?? ''))));
		finish_papertypes::set((int) $result['ID'], array_values($ids));
		header('Location: addFinishOption.php');
		exit;
	}
}

// Active paper types feed the multi-select.
$activePapers = functions::getPaperTypes($db);
$activeIds = array();
foreach ($activePapers as $p) { $activeIds[] = (int) $p['id']; }

// All finish options (active + inactive), de-duped by name (prefer the active row).
$byName = array();
foreach (functions::getAllFinishOptions($db) as $r) {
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
.pts-wrap { position: relative; display: inline-block; width: 100%; }
.pts-btn { width: 100%; text-align: left; }
.pts-panel { display: none; position: absolute; z-index: 1070; top: 100%; left: 0; min-width: 13rem; max-height: 15rem; overflow: auto; background: #fff; border: 1px solid #ced4da; border-radius: .4rem; padding: .4rem; box-shadow: 0 .3rem .8rem rgba(0,0,0,.15); }
.pts-wrap.open .pts-panel { display: block; }
.pts-chip { display: block; width: 100%; text-align: left; border: 1px solid #ced4da; background: #f8f9fa; border-radius: .3rem; padding: .2rem .5rem; margin: .15rem 0; cursor: pointer; font-size: .85rem; }
.pts-chip.on { background: #0d6efd; border-color: #0d6efd; color: #fff; }
</style>

<h3>Finish Options</h3>
<hr>
<?php if (!empty($result['MESSAGE'])) { echo $result['MESSAGE']; } ?>

<form id='addForm' action='addFinishOption.php' method='post'>
<?php echo csrf_field($session); ?>
<input type='hidden' name='paperTypes' id='newPaperTypes' value='<?php echo implode(',', $activeIds); ?>'>
<table class='table table-bordered table-sm'>
	<tr><th colspan='4'>Add New Finish Option</th></tr>
	<tr>
		<td class='text-end' style='width:9rem'>Name</td>
		<td><input class='form-control form-control-sm' type='text' name='name' value='<?php if (isset($name) && empty($result['RESULT'])) { echo htmlspecialchars($name, ENT_QUOTES); } ?>'></td>
		<td class='text-end' style='width:9rem'>Cost</td>
		<td><div class='input-group input-group-sm'><span class='input-group-text'>$</span><input class='form-control' type='text' name='cost' value='<?php if (isset($cost) && empty($result['RESULT'])) { echo htmlspecialchars($cost, ENT_QUOTES); } ?>'></div></td>
	</tr>
	<tr>
		<td class='text-end'>Max Width (Max: <?php echo settings::get_max_width(); ?>)</td>
		<td><div class='input-group input-group-sm'><input class='form-control' type='text' name='maxWidth' maxlength='2' value='<?php if (isset($maxWidth) && empty($result['RESULT'])) { echo htmlspecialchars($maxWidth, ENT_QUOTES); } ?>'><span class='input-group-text'>in</span></div></td>
		<td class='text-end'>Max Length</td>
		<td><div class='input-group input-group-sm'><input class='form-control' type='text' name='maxLength' maxlength='3' value='<?php if (isset($maxLength) && empty($result['RESULT'])) { echo htmlspecialchars($maxLength, ENT_QUOTES); } ?>'><span class='input-group-text'>in</span></div></td>
	</tr>
	<tr>
		<td class='text-end'>Paper Types</td>
		<td><div class='ptsel' data-fid='new' data-sel='<?php echo htmlspecialchars(json_encode($activeIds), ENT_QUOTES); ?>'></div></td>
		<td class='text-end'>Make Default</td>
		<td><input type='checkbox' name='default' value='1'></td>
	</tr>
</table>
</form>

<h5 class='mt-4'>All Finish Options</h5>
<table class='table table-bordered table-sm table-striped svc-grid' id='foGrid'>
	<thead class='table-light'>
	<tr><th>Name</th><th>Cost</th><th>Max Width</th><th>Max Length</th><th>Paper Types</th><th class='text-center' style='width:5rem'>Default</th><th class='text-center' style='width:5rem'>Active</th></tr>
	</thead>
	<tbody>
<?php foreach ($gridRows as $row):
	$id = (int) $row['id'];
	$active = ((int) $row['available'] === 1);
	$isDef = ((int) $row['finishOptions_default'] === 1);
	$sel = finish_papertypes::get($id);
	if ($sel === null) { $sel = $activeIds; }
?>
	<tr data-id='<?php echo $id; ?>'>
		<td><input class='form-control form-control-sm g-f' data-k='name' value='<?php echo htmlspecialchars($row['name'], ENT_QUOTES); ?>'></td>
		<td><div class='input-group input-group-sm'><span class='input-group-text'>$</span><input class='form-control g-f' data-k='cost' value='<?php echo htmlspecialchars($row['cost'], ENT_QUOTES); ?>'></div></td>
		<td><div class='input-group input-group-sm'><input class='form-control g-f' data-k='maxWidth' maxlength='2' value='<?php echo htmlspecialchars($row['maxWidth'], ENT_QUOTES); ?>'><span class='input-group-text'>in</span></div></td>
		<td><div class='input-group input-group-sm'><input class='form-control g-f' data-k='maxLength' maxlength='3' value='<?php echo htmlspecialchars($row['maxLength'], ENT_QUOTES); ?>'><span class='input-group-text'>in</span></div></td>
		<td><div class='ptsel' data-fid='<?php echo $id; ?>' data-sel='<?php echo htmlspecialchars(json_encode(array_map('intval', $sel)), ENT_QUOTES); ?>'></div></td>
		<td class='text-center'><input type='radio' name='fo-default' class='g-default'<?php if ($isDef) { echo ' checked'; } ?>></td>
		<td class='text-center'><input type='checkbox' class='g-active'<?php if ($active) { echo ' checked'; } ?>></td>
	</tr>
<?php endforeach; ?>
	</tbody>
</table>

<div class='mt-3 mb-4'>
	<button class='btn btn-primary' type='submit' form='addForm' name='addFinishOption' value='1'>Add Finish Option</button>
	<a class='btn btn-secondary' href='serviceOptions.php'>Close</a>
</div>

<script>
(function () {
	var CSRF = <?php echo json_encode($csrf); ?>;
	var PAPERS = <?php echo json_encode(array_map(function ($p) { return array('id' => (int) $p['id'], 'name' => $p['name']); }, $activePapers)); ?>;
	var toast = null;
	function showToast(msg) {
		if (!toast) { toast = document.createElement('div'); toast.className = 'g-toast'; document.body.appendChild(toast); }
		toast.textContent = msg;
		toast.classList.add('show');
		clearTimeout(toast._t);
		toast._t = setTimeout(function () { toast.classList.remove('show'); }, 2600);
	}
	function flash(tr, ok, msg) {
		if (tr) { tr.classList.remove('g-ok', 'g-err'); void tr.offsetWidth; tr.classList.add(ok ? 'g-ok' : 'g-err'); }
		if (msg) { showToast(msg); }
	}
	function post(action, data) {
		var fd = new FormData();
		fd.append('ajax', action);
		fd.append('csrf_token', CSRF);
		for (var k in data) { fd.append(k, data[k]); }
		return fetch('addFinishOption.php', { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, message: 'Network error.' }; });
	}
	// Multi-select popover of paper types (toggle chips, like the trends year picker).
	function buildPicker(host, selectedIds, onChange) {
		var sel = {};
		selectedIds.forEach(function (i) { sel[i] = true; });
		var wrap = document.createElement('div'); wrap.className = 'pts-wrap';
		var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'btn btn-outline-secondary btn-sm pts-btn';
		var panel = document.createElement('div'); panel.className = 'pts-panel';
		function chosen() { return Object.keys(sel).filter(function (k) { return sel[k]; }).map(Number); }
		function label() { var c = chosen().length; btn.textContent = c + ' paper type' + (c === 1 ? '' : 's'); }
		PAPERS.forEach(function (p) {
			var chip = document.createElement('button'); chip.type = 'button';
			chip.className = 'pts-chip' + (sel[p.id] ? ' on' : '');
			chip.textContent = p.name;
			chip.addEventListener('click', function (e) {
				e.stopPropagation();
				sel[p.id] = !sel[p.id];
				chip.classList.toggle('on', !!sel[p.id]);
				label();
				onChange(chosen());
			});
			panel.appendChild(chip);
		});
		btn.addEventListener('click', function (e) { e.stopPropagation(); wrap.classList.toggle('open'); });
		panel.addEventListener('click', function (e) { e.stopPropagation(); });
		document.addEventListener('click', function () { wrap.classList.remove('open'); });
		wrap.appendChild(btn); wrap.appendChild(panel); host.appendChild(wrap);
		label();
	}
	document.querySelectorAll('.ptsel').forEach(function (host) {
		var selected = [];
		try { selected = JSON.parse(host.dataset.sel || '[]'); } catch (e) { selected = []; }
		var fid = host.dataset.fid;
		buildPicker(host, selected, function (ids) {
			if (fid === 'new') {
				document.getElementById('newPaperTypes').value = ids.join(',');
			} else {
				post('mapping', { id: fid, paperTypes: ids.join(',') }).then(function (j) {
					var tr = host.closest('tr');
					if (j.success) { flash(tr, true, ''); } else { flash(tr, false, j.message || 'Could not save paper types.'); }
				});
			}
		});
	});
	// Editable value fields + active + default, same pattern as the paper-types page.
	document.querySelectorAll('#foGrid tbody tr').forEach(function (tr) {
		tr.querySelectorAll('.g-f').forEach(function (i) { i.dataset.last = i.value; });
		function saveRow() {
			var vals = {};
			tr.querySelectorAll('.g-f').forEach(function (i) { vals[i.getAttribute('data-k')] = i.value.trim(); });
			post('update', { id: tr.dataset.id, name: vals.name, cost: vals.cost, maxWidth: vals.maxWidth, maxLength: vals.maxLength }).then(function (j) {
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
