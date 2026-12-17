<?php
//
//	serviceOptions.php
//
//	Combined admin page: Paper Types, Finish Options and Other Options
//	(poster tube / rush order pricing), each in a card. The old standalone
//	Paper Types and Finish Options pages were removed; otherOptions.php
//	redirects here. Add/Edit still live on their own pages.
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
	$result = poster_tube::updateRushOrder($db,$_POST['rushOrderCost']);
	$message = functions::alert($result['MESSAGE'],$result['RESULT']);
}

// Paper Types
$paperTypes = functions::getPaperTypes($db);
$paperTypes_html = "";
foreach ($paperTypes as $paperType) {
	$paperTypes_html .= "<tr>";
	$paperTypes_html .= "<td><a href='editPaperType.php?paperTypeId=" . (int) $paperType['id'] . "'>";
	$paperTypes_html .= htmlspecialchars($paperType['name'], ENT_QUOTES) . "</a></td>";
	$paperTypes_html .= "<td>$" . $paperType['cost'] . "</td>";
	$paperTypes_html .= "<td>" . $paperType['width'] . "\"</td>";
	$paperTypes_html .= ($paperType['paperTypes_default'] == 1)
		? "<td><i class='fa fa-check' aria-hidden='true'></i></td></tr>"
		: "<td></td></tr>";
}

// Finish Options
$finishOptions = functions::getFinishOptions($db);
$finishOptions_html = "";
foreach ($finishOptions as $finishOption) {
	$finishOptions_html .= "<tr>";
	$finishOptions_html .= "<td><a href='editFinishOption.php?finishOptionId=" . (int) $finishOption['id'] . "'>";
	$finishOptions_html .= htmlspecialchars($finishOption['name'], ENT_QUOTES) . "</a></td>";
	$finishOptions_html .= "<td>$" . $finishOption['cost'] . "</td>";
	$finishOptions_html .= "<td>" . $finishOption['maxWidth'] . "\"</td>";
	$finishOptions_html .= "<td>" . $finishOption['maxLength'] . "\"</td>";
	$finishOptions_html .= ($finishOption['finishOptions_default'] == 1)
		? "<td><i class='fa fa-check' aria-hidden='true'></i></td></tr>"
		: "<td></td></tr>";
}

// Other Options (poster tube / rush order pricing)
$posterTubeInfo = poster_tube::getPosterTubeInfo($db);
$posterTubeCost = $posterTubeInfo[0]['cost'];
$rushOrderInfo = rush_order::getRushOrderInfo($db);
$rushOrderCost = $rushOrderInfo[0]['cost'];

require_once 'includes/header.inc.php';
?>

<script>
function confirmUpdate() { return confirm("Are you sure you wish to update?"); }
</script>

<h3>Service Options</h3>
<hr>
<?php if ($message !== "") { echo $message; } ?>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'>Paper Types</span>
		<a class='btn btn-primary btn-sm' href='addPaperType.php'>New Paper Type</a>
	</div>
	<table class='table table-sm table-bordered table-striped mb-0'>
		<thead class='table-light'>
		<tr><th>Name</th><th>Cost per Inch</th><th>Max Width</th><th>Default</th></tr>
		</thead>
		<tbody>
<?php echo $paperTypes_html; ?>
		</tbody>
	</table>
</div>

<div class='stat-card svc-card'>
	<div class='stat-card-head'>
		<span class='stat-card-title'>Finish Options</span>
		<a class='btn btn-primary btn-sm' href='addFinishOption.php'>New Finish Option</a>
	</div>
	<table class='table table-sm table-bordered table-striped mb-0'>
		<thead class='table-light'>
		<tr><th>Name</th><th>Cost</th><th>Max Width</th><th>Max Length</th><th>Default</th></tr>
		</thead>
		<tbody>
<?php echo $finishOptions_html; ?>
		</tbody>
	</table>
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

<?php require_once '../includes/footer.inc.php'; ?>
