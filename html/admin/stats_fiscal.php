<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';

$month = date('m');
if (isset($_GET['year'])) { 
	$year = $_GET['year']; 
}
else {

	if ($month < 7) {
		$year = date('Y');
	}
	elseif ($month >= 7) {
		$year = date('Y') + 1;
	}	
	

}

$previous_year = $year -1;
$next_year =$year + 1;
$start_date = $year -1 . "/07/01";
$end_date = $year . "/06/30";

//////Year////////
$min_year = functions::get_minimal_year($db);
$year_html = "<select class='form-select' name='year'>";
for ($i=$min_year; $i<=date("Y");$i++) {
        if ($i == $year) { $year_html .= "<option value='" . $i . "' selected='true'>" . $i . "</option>"; }
        else { $year_html .= "<option value='" . $i . "'>" . $i . "</option>"; }
}
$year_html .= "</select>";

$url_navigation = html::get_url_navigation_year($_SERVER['PHP_SELF'],$year);

$graph_type = "finishoptions";
if (isset($_POST['graph_type'])) {	
	$graph_type = $_POST['graph_type'];

}

$graph_type_array[0]['type'] = 'finishoptions';
$graph_type_array[0]['title'] = 'Finish Options';
$graph_type_array[1]['type'] = 'papertypes';
$graph_type_array[1]['title'] = 'Paper Types';
$graph_type_array[2]['type'] = 'inches_per_papertype';
$graph_type_array[2]['title'] = 'Inches Per Paper Type';

$graph_get_array = array('graph_type'=>$graph_type,
		'start_date'=>$start_date,
		'end_date'=>$end_date
	);
$graphImage = "<img class='mx-auto' src='graph.php?" . http_build_query($graph_get_array) . "'>";

$stats = new statistics($db,$start_date,$end_date);

$graph_form = "<select class='form-select' name='graph_type' onChange='document.selectGraph.submit();'>";

foreach ($graph_type_array as $graph) {
        $graph_form .= "<option value='" . $graph['type'] . "' ";
        if ($graph_type == $graph['type']) {
                $graph_form .= "selected='selected'";
        }
        $graph_form .= ">" . $graph['title'] . "</option>\n";


}
$graph_form .= "</select>";

?>


<h3>Yearly Statistics - <?php echo $year; ?></h3>
<form class='d-flex align-items-center' action='<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES); ?>' method='get'>
<div class='mb-3'>
        <label for='year'>Year:</label>
        &nbsp; <?php echo $year_html; ?>
</div>
&nbsp;
<div class='mb-3'>
        <input type='submit' class='btn btn-primary' value='Get Records'>
</div>
</form>
<p>
<div class='row'>
        <div class='col-sm-12 col-md-12 col-lg-12 col-xl-12'>
        <a class='btn btn-sm btn-primary' href='<?php echo htmlspecialchars($url_navigation['back_url'], ENT_QUOTES); ?>'>Previous Year</a>

        <?php
                if ($next_year > $year) {
                        echo "<div class='float-end'><a class='btn btn-sm btn-primary' onclick='return false;'>Next Year</a></div>";
                }
                else {
                        echo "<div class='float-end'><a class='btn btn-sm btn-primary' href='" . htmlspecialchars($url_navigation['forward_url'], ENT_QUOTES) . "'>Next Year</a></div>";
                }
        ?>
        </div>
</div>
<p>
<table class='table table-bordered table-sm table-striped'>
	<tr><td>Fiscal Yearly Total:</td><td>$<?php echo $stats->pretty_cost(); ?></td></tr>
	<tr><td>Total Orders:</td><td><?php echo $stats->orders(); ?></td></tr>
    <tr><td>Rush Order Percentage:</td><td><?php echo $stats->percentRushOrder(); ?>%</td></tr>
    <tr><td>Poster Tube Percentage:</td><td><?php echo $stats->percentPosterTube(); ?>%</td></tr>
    <tr><td>Total Inches Printed:</td><td><?php echo $stats->pretty_totalInches(); ?>"</td></tr>
    <tr><td>Average Poster Cost:</td><td>$<?php echo $stats->averagePosterCost(); ?></td></tr>
    <tr><td colspan='2'>
	<form class='form' name='selectGraph' id='selectGraph' method='post' action='<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . "?year=" . $year, ENT_QUOTES); ?>'>
		<div class='col-sm-2 col-md-2'>
			 <?php echo $graph_form; ?>
		</div>
	</form>
</td></tr>
</table>

<div class='row'><?php echo $graphImage; ?></div>


<?php require_once '../includes/footer.inc.php'; ?>
