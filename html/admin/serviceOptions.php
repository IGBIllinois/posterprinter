<?php
//
//	serviceOptions.php
//
//	Combined admin page: Paper Types, Finish Options and Other Options
//	(poster tube / rush order pricing), each in a card. Shows only the active
//	paper types / finish options; availability is toggled on each item's edit
//	screen, and items are added/managed from the Add pages. The old standalone
//	pages were removed; otherOptions.php redirects here.
//
//	Data cells other than the name are width-capped and truncate with an
//	ellipsis; clicking one opens a detail box beneath that table.
//
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$message = "";
if (isset($_POST['updatePosterTube'])) {
	csrf_check($session);
	$result = poster_tube::updatePosterTube($db,$_POST['posterTubeCost']);
	$message = functions::alert($result['MESSAGE'],$result['RESULT']);
}
elseif (isset($_POST['updateRushOrder'])) {
	csrf_check($session);
	$result = rush_order::updateRushOrder($db,$_POST['rushOrderCost']);
	$message = functions::alert($result['MESSAGE'],$result['RESULT']);
}

// A data cell: width-capped, truncates with an ellipsis, click opens the detail
// box. $label is the box-title prefix (the column header, or "Paper Type" for the
// finish paper-types column); $display is the rendered cell HTML; $full is the
// plain-text value shown in the detail box.
function svc_cell($label, $display, $full) {
	return "<td class='svc-trunc' data-label='" . htmlspecialchars($label, ENT_QUOTES)
		. "' data-full='" . htmlspecialchars($full, ENT_QUOTES) . "'>" . $display . "</td>";
}

// Active paper types, used for the rows below and (by id) for the per-finish
// paper-types list the admin set in the finish_papertypes map.
$paperTypes = functions::getPaperTypes($db);
$papersById = array();
foreach ($paperTypes as $pt) { $papersById[(int) $pt['id']] = $pt['name']; }

$paperTypes_html = "";
foreach ($paperTypes as $paperType) {
	$id    = (int) $paperType['id'];
	$name  = htmlspecialchars($paperType['name'], ENT_QUOTES);
	$cost  = '$' . $paperType['cost'];
	$width = $paperType['width'] . '"';
	$isDef = ($paperType['paperTypes_default'] == 1);
	$paperTypes_html .= "<tr>";
	$paperTypes_html .= "<td><a href='editPaperType.php?paperTypeId=" . $id . "'>" . $name . "</a></td>";
	$paperTypes_html .= svc_cell('Cost per Inch', htmlspecialchars($cost, ENT_QUOTES), $cost);
	$paperTypes_html .= svc_cell('Max Width', htmlspecialchars($width, ENT_QUOTES), $width);
	$paperTypes_html .= svc_cell('Default',
		$isDef ? "<i class='fa fa-check' aria-hidden='true'></i>" : "",
		$isDef ? 'Yes' : 'No');
	$paperTypes_html .= "</tr>";
}

// Finish Options. The "Paper Types" column lists the paper types the admin set
// for that finish (finish_papertypes map); with none set it defaults to all active.
$finishOptions = functions::getFinishOptions($db);
$finishOptions_html = "";
foreach ($finishOptions as $fo) {
	$id    = (int) $fo['id'];
	$name  = htmlspecialchars($fo['name'], ENT_QUOTES);
	$cost  = '$' . $fo['cost'];
	$maxW  = $fo['maxWidth'] . '"';
	$maxL  = $fo['maxLength'] . '"';
	$isDef = ($fo['finishOptions_default'] == 1);
	$sel = finish_papertypes::get($id);
	$applicable = array();
	if ($sel === null) {
		foreach ($paperTypes as $pt) { $applicable[] = $pt['name']; }
	} else {
		foreach ($sel as $pid) { if (isset($papersById[(int) $pid])) { $applicable[] = $papersById[(int) $pid]; } }
	}
	$paperList = count($applicable) ? implode(', ', $applicable) : 'None';
	$finishOptions_html .= "<tr>";
	$finishOptions_html .= "<td><a href='editFinishOption.php?finishOptionId=" . $id . "'>" . $name . "</a></td>";
	$finishOptions_html .= svc_cell('Cost', htmlspecialchars($cost, ENT_QUOTES), $cost);
	$finishOptions_html .= svc_cell('Max Width', htmlspecialchars($maxW, ENT_QUOTES), $maxW);
	$finishOptions_html .= svc_cell('Max Length', htmlspecialchars($maxL, ENT_QUOTES), $maxL);
	$finishOptions_html .= svc_cell('Default',
		$isDef ? "<i class='fa fa-check' aria-hidden='true'></i>" : "",
		$isDef ? 'Yes' : 'No');
	$finishOptions_html .= svc_cell('Paper Type', htmlspecialchars($paperList, ENT_QUOTES), $paperList);
	$finishOptions_html .= "</tr>";
}

// Other Options (poster tube / rush order pricing)
$posterTubeInfo = poster_tube::getPosterTubeInfo($db);
$posterTubeCost = $posterTubeInfo[0]['cost'];
$rushOrderInfo = rush_order::getRushOrderInfo($db);
$rushOrderCost = $rushOrderInfo[0]['cost'];

require_once 'includes/header.inc.php';
?>

<style>
.svc-opt-table { table-layout: fixed; }
.svc-opt-table td, .svc-opt-table th { vertical-align: middle; }
.svc-opt-table td.svc-trunc {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	cursor: pointer;
}
.svc-opt-table td.svc-trunc.svc-sel { background-color: #cfe2ff; }
.svc-detail {
	display: grid;
	grid-template-rows: 0fr;
	opacity: 0;
	margin-top: 0;
	transition: grid-template-rows .28s ease, opacity .28s ease, margin-top .28s ease;
}
.svc-detail.svc-open {
	grid-template-rows: 1fr;
	opacity: 1;
	margin-top: .6rem;
}
.svc-detail-inner {
	overflow: hidden;
	background: #f1f3f5;
	border-radius: .5rem;
	padding: .6rem .8rem;
}
.svc-detail-title { font-weight: 600; margin-bottom: .2rem; }
.svc-detail-body { font-size: .9rem; color: #343a40; word-break: break-word; }
</style>

<script>
function confirmUpdate() { return confirm("Are you sure you wish to update?"); }
</script>

<h3>Service Options</h3>
<hr>
<?php if ($message !== "") { echo $message; } ?>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'>Paper Types</span>
		<a class='btn btn-primary btn-sm' href='addPaperType.php'>Add Paper Type</a>
	</div>
	<table class='table table-sm table-bordered table-striped mb-0 svc-opt-table'>
		<colgroup>
			<col style='width:40%'><col style='width:20%'><col style='width:20%'><col style='width:20%'>
		</colgroup>
		<thead class='table-light'>
		<tr><th>Name</th><th>Cost per Inch</th><th>Max Width</th><th>Default</th></tr>
		</thead>
		<tbody>
<?php echo $paperTypes_html; ?>
		</tbody>
	</table>
	<div class='svc-detail' id='svcDetailPaper' role='region' aria-live='polite'><div class='svc-detail-inner'></div></div>
</div>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'>Finish Options</span>
		<a class='btn btn-primary btn-sm' href='addFinishOption.php'>Add Finish Option</a>
	</div>
	<table class='table table-sm table-bordered table-striped mb-0 svc-opt-table'>
		<colgroup>
			<col style='width:24%'><col style='width:13%'><col style='width:13%'><col style='width:13%'><col style='width:12%'><col style='width:25%'>
		</colgroup>
		<thead class='table-light'>
		<tr><th>Name</th><th>Cost</th><th>Max Width</th><th>Max Length</th><th>Default</th><th>Paper Types</th></tr>
		</thead>
		<tbody>
<?php echo $finishOptions_html; ?>
		</tbody>
	</table>
	<div class='svc-detail' id='svcDetailFinish' role='region' aria-live='polite'><div class='svc-detail-inner'></div></div>
</div>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'>Other Options</span>
	</div>
	<form class='form' method='post' action='<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES); ?>'>
	<?php echo csrf_field($session); ?>
	<div class='svc-prices'>
		<div class='svc-price'>
			<label class='form-label' for='posterTubeCost'>Poster Tube</label>
			<div class='input-group'>
				<span class='input-group-text'>$</span>
				<input class='form-control' type='text' name='posterTubeCost' id='posterTubeCost' value='<?php echo $posterTubeCost; ?>'>
				<button class='btn btn-primary' type='submit' name='updatePosterTube' onClick='return confirmUpdate()'>Update</button>
			</div>
		</div>
		<div class='svc-price'>
			<label class='form-label' for='rushOrderCost'>Rush Order</label>
			<div class='input-group'>
				<span class='input-group-text'>$</span>
				<input class='form-control' type='text' name='rushOrderCost' id='rushOrderCost' value='<?php echo $rushOrderCost; ?>'>
				<button class='btn btn-primary' type='submit' name='updateRushOrder' onClick='return confirmUpdate()'>Update</button>
			</div>
		</div>
	</div>
	</form>
</div>

<script>
(function () {
	var selectedCell = null;

	function boxFor(cell) {
		var table = cell.closest('table');
		return table ? table.parentNode.querySelector('.svc-detail') : null;
	}
	function closeDetail() {
		if (!selectedCell) { return; }
		var box = boxFor(selectedCell);
		if (box) { box.classList.remove('svc-open'); }
		selectedCell.classList.remove('svc-sel');
		selectedCell = null;
	}
	function openDetail(cell) {
		if (selectedCell && selectedCell !== cell) { closeDetail(); }
		var box = boxFor(cell);
		if (!box) { return; }
		var inner = box.querySelector('.svc-detail-inner');
		var label = cell.getAttribute('data-label') || '';
		var firstTd = cell.closest('tr').querySelector('td');
		var rowName = firstTd ? firstTd.textContent.trim() : '';
		var full = cell.getAttribute('data-full');
		if (full === null) { full = cell.textContent.trim(); }
		if (full === '') { full = '\u2014'; }
		inner.innerHTML = "<div class='svc-detail-title'></div><div class='svc-detail-body'></div>";
		inner.querySelector('.svc-detail-title').textContent = (label + ' ' + rowName).trim();
		inner.querySelector('.svc-detail-body').textContent = full;
		box.classList.add('svc-open');
		cell.classList.add('svc-sel');
		selectedCell = cell;
	}

	document.addEventListener('click', function (ev) {
		var cell = ev.target.closest('td.svc-trunc');
		if (cell) {
			if (cell === selectedCell) { closeDetail(); }
			else { openDetail(cell); }
			return;
		}
		if (!ev.target.closest('.svc-detail')) { closeDetail(); }
	});
})();
</script>

<?php require_once '../includes/footer.inc.php'; ?>
