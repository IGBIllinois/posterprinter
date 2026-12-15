<?php
//
//	serviceOptions.php
//
//	Combined admin page: Paper Types, Finish Options and Other Options
//	(poster tube / rush order pricing), stacked vertically. The three former
//	pages now redirect here. Add/Edit still live on their own pages. This is a
//	plain combine; per-section formatting is unchanged for now.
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
function confirmUpdate()
{
var agree=confirm("Are you sure you wish to update?");
if (agree)
	return true ;
else
	return false ;
}
</script>

<h3>Paper Types</h3>
<hr>
<table class='table table-sm table-bordered'>
	<tr>
		<th>Name</th>
		<th>Cost per Inch</th>
		<th>Max Width</th>
		<th>Default</th>
	</tr>
<?php echo $paperTypes_html; ?>
</table>
<br>
<input class='btn btn-primary' type='button' value='New Paper Type' onClick="location.href='addPaperType.php';" />

<h3>Finish Options</h3>
<hr>
<table class='table table-sm table-bordered'>
	<tr>
		<th>Name</th>
		<th>Cost</th>
		<th>Max Width</th>
		<th>Max Length</th>
		<th>Default</th>
	</tr>
<?php echo $finishOptions_html; ?>
</table>
<br>
<input class='btn btn-primary' type='button' value='New Finish Option' onClick="location.href='addFinishOption.php';" />

<h3>Other Options</h3>
<hr>
<form class='form' method='post' action='<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES); ?>'>
<?php echo csrf_field($session); ?>
<h4>Poster Tube</h4>
<div class='mb-3 row'>
	<label class='col-form-label' for='posterTubeCost'>Price</label>
	<div class="input-group col-md-4 col-lg-4 col-xl-4">
		<span class="input-group-text">$</span>
		<input class='form-control' type='text' name='posterTubeCost' id='posterTubeCost' value='<?php echo $posterTubeCost; ?>'>
	</div>
</div>
<div class='mb-3 row'>
	<input class='btn btn-primary btn-sm' type='submit' name='updatePosterTube' value='Update Price' onClick='return confirmUpdate()'/>
</div>
<hr>
<h4>Rush Order</h4>
<div class='mb-3 row'>
	<label class='col-form-label' for='rushOrderCost'>Price</label>
	<div class="input-group col-md-4 col-lg-4 col-xl-4">
		<span class="input-group-text">$</span>
		<input class='form-control' type='text' id='rushOrderCost' name='rushOrderCost' value='<?php echo $rushOrderCost; ?>'>
	</div>
</div>
<div class='mb-3 row'>
	<input class='btn btn-primary btn-sm' type='submit' name='updateRushOrder' value='Update Price' onClick='return confirmUpdate()'/>
</div>
</form>

<br>
<?php
if (isset($message)) { echo $message; }
require_once '../includes/footer.inc.php'; ?>
