<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$min_year = functions::get_minimal_year($db);
$year  = stats_year($session, $min_year, (int) date('Y'), (int) date('Y'));
$month = stats_month($session, (int) date('m'));

$selected_month = DateTime::createFromFormat('Y-m-d H:i:s', $year . "-" . $month . "-01 00:00:00");

$next_month = clone $selected_month;
$next_month->modify('first day of next month');
$current_month = new DateTime(date('Y-m-01 00:00:00'));

$url_navigation = html::get_url_navigation_month($_SERVER['PHP_SELF'], $year, $month);
$stats = new statistics($db, $selected_month->format('Y-m-01'), $selected_month->format('Y-m-t'));

$graph_type = isset($_POST['graph_type']) ? $_POST['graph_type'] : 'finishoptions';
$graph_types = array(
	'finishoptions'        => 'Finish Options',
	'papertypes'           => 'Paper Types',
	'inches_per_papertype' => 'Inches Per Paper Type',
);

$self = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES);

// Month selector (names, auto-submit)
$month_select = "<select class='form-select form-select-sm' style='width:auto' name='month' onchange='this.form.submit();'>";
for ($i = 1; $i <= 12; $i++) {
	$sel = ($i == (int) $month) ? ' selected' : '';
	$month_select .= "<option value='$i'$sel>" . date('F', mktime(0, 0, 0, $i, 10)) . "</option>";
}
$month_select .= "</select>";

$year_select = "<select class='form-select form-select-sm' style='width:auto' name='year' onchange='this.form.submit();'>";
for ($i = $min_year; $i <= date('Y'); $i++) {
	$sel = ($i == $year) ? ' selected' : '';
	$year_select .= "<option value='$i'$sel>$i</option>";
}
$year_select .= "</select>";

$back = htmlspecialchars($url_navigation['back_url'], ENT_QUOTES);
$fwd  = htmlspecialchars($url_navigation['forward_url'], ENT_QUOTES);
$prev_btn = "<a class='btn btn-outline-secondary btn-sm' href='$back'>&lsaquo; Prev</a>";
$next_btn = ($next_month > $current_month)
	? "<span class='btn btn-outline-secondary btn-sm disabled' aria-disabled='true'>Next &rsaquo;</span>"
	: "<a class='btn btn-outline-secondary btn-sm' href='$fwd'>Next &rsaquo;</a>";

$controls = "<div class='stats-controls-inner'>"
	. $prev_btn
	. "<form class='d-flex align-items-center gap-2 mb-0' method='get' action='$self'>" . $month_select . $year_select . "</form>"
	. $next_btn
	. "</div>";

$graph_action = htmlspecialchars($_SERVER['PHP_SELF'] . "?year=" . $year . "&month=" . $month, ENT_QUOTES);
$graph_select = "<form class='mb-0' name='selectGraph' id='selectGraph' method='post' action='$graph_action'>"
	. "<select class='form-select form-select-sm' style='width:auto' name='graph_type' onChange='document.selectGraph.submit();'>";
foreach ($graph_types as $value => $label) {
	$sel = ($graph_type == $value) ? ' selected' : '';
	$graph_select .= "<option value='" . htmlspecialchars($value, ENT_QUOTES) . "'$sel>" . htmlspecialchars($label, ENT_QUOTES) . "</option>";
}
$graph_select .= "</select></form>";

$chart_img = "graph.php?" . http_build_query(array(
	'graph_type' => $graph_type,
	'start_date' => $selected_month->format('Y-m-01'),
	'end_date'   => $selected_month->format('Y-m-t'),
));

$metrics = array(
	array('label' => 'Monthly total',   'value' => '$' . $stats->pretty_cost()),
	array('label' => 'Total orders',    'value' => $stats->orders()),
	array('label' => 'Avg poster cost', 'value' => '$' . $stats->averagePosterCost()),
	array('label' => 'Total inches',    'value' => $stats->pretty_totalInches() . '"'),
	array('label' => 'Rush orders',     'value' => $stats->percentRushOrder() . '%'),
	array('label' => 'Poster tube',     'value' => $stats->percentPosterTube() . '%'),
);

render_stats_dashboard(array(
	'title'        => 'Monthly Statistics',
	'period'       => $selected_month->format('F Y'),
	'subtitle'     => '',
	'controls'     => $controls,
	'metrics'      => $metrics,
	'chart_title'  => 'Breakdown',
	'chart_select' => $graph_select,
	'chart_img'    => $chart_img,
));

require_once '../includes/footer.inc.php';
