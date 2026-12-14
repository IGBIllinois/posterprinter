<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$min_year = functions::get_minimal_year($db);
$this_fiscal_year = (date('m') < 7) ? (int) date('Y') : (int) date('Y') + 1;
$year = stats_year($session, $min_year, $this_fiscal_year, $this_fiscal_year);

$start_date = ($year - 1) . "/07/01";
$end_date   = $year . "/06/30";

$url_navigation = html::get_url_navigation_year($_SERVER['PHP_SELF'], $year);
$stats = new statistics($db, $start_date, $end_date);

$graph_type = isset($_POST['graph_type']) ? $_POST['graph_type'] : 'finishoptions';
$graph_types = array(
	'finishoptions'        => 'Finish Options',
	'papertypes'           => 'Paper Types',
	'inches_per_papertype' => 'Inches Per Paper Type',
);

$self = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES);

// Year selector (auto-submits on change; runs through the current fiscal year)
$year_select = "<select class='form-select form-select-sm' style='width:auto' name='year' onchange='this.form.submit();'>";
for ($i = $min_year; $i <= $this_fiscal_year; $i++) {
	$sel = ($i == $year) ? ' selected' : '';
	$year_select .= "<option value='$i'$sel>$i</option>";
}
$year_select .= "</select>";

$back = htmlspecialchars($url_navigation['back_url'], ENT_QUOTES);
$fwd  = htmlspecialchars($url_navigation['forward_url'], ENT_QUOTES);
$prev_btn = "<a class='btn btn-outline-secondary btn-sm' href='$back'>&lsaquo; Prev</a>";
$next_btn = ($year >= $this_fiscal_year)
	? "<span class='btn btn-outline-secondary btn-sm disabled' aria-disabled='true'>Next &rsaquo;</span>"
	: "<a class='btn btn-outline-secondary btn-sm' href='$fwd'>Next &rsaquo;</a>";

$controls = "<div class='stats-controls-inner'>"
	. $prev_btn
	. "<form class='d-flex align-items-center mb-0' method='get' action='$self'>" . $year_select . "</form>"
	. $next_btn
	. "</div>";

$graph_action = htmlspecialchars($_SERVER['PHP_SELF'] . "?year=" . $year, ENT_QUOTES);
$graph_select = "<form class='mb-0' name='selectGraph' id='selectGraph' method='post' action='$graph_action'>"
	. "<select class='form-select form-select-sm' style='width:auto' name='graph_type' onChange='document.selectGraph.submit();'>";
foreach ($graph_types as $value => $label) {
	$sel = ($graph_type == $value) ? ' selected' : '';
	$graph_select .= "<option value='" . htmlspecialchars($value, ENT_QUOTES) . "'$sel>" . htmlspecialchars($label, ENT_QUOTES) . "</option>";
}
$graph_select .= "</select></form>";

$chart_img = "graph.php?" . http_build_query(array(
	'graph_type' => $graph_type,
	'start_date' => $start_date,
	'end_date'   => $end_date,
));

$metrics = array(
	array('label' => 'Fiscal total',    'value' => '$' . $stats->pretty_cost()),
	array('label' => 'Total orders',    'value' => $stats->orders()),
	array('label' => 'Avg poster cost', 'value' => '$' . $stats->averagePosterCost()),
	array('label' => 'Total inches',    'value' => $stats->pretty_totalInches() . '"'),
	array('label' => 'Rush orders',     'value' => $stats->percentRushOrder() . '%'),
	array('label' => 'Poster tube',     'value' => $stats->percentPosterTube() . '%'),
);

render_stats_dashboard(array(
	'title'        => 'Fiscal Statistics',
	'period'       => 'FY ' . $year,
	'subtitle'     => date('M j, Y', strtotime($start_date)) . ' - ' . date('M j, Y', strtotime($end_date)),
	'controls'     => $controls,
	'metrics'      => $metrics,
	'chart_title'  => 'Breakdown',
	'chart_select' => $graph_select,
	'chart_img'    => $chart_img,
));

require_once '../includes/footer.inc.php';
