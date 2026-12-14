<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
$start_date = $year . "/01/01";
$end_date   = $year . "/12/31";

$min_year = functions::get_minimal_year($db);
$url_navigation = html::get_url_navigation_year($_SERVER['PHP_SELF'], $year);
$stats = new statistics($db, $start_date, $end_date);

$self = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES);

$year_select = "<select class='form-select form-select-sm' style='width:auto' name='year'>";
for ($i = $min_year; $i <= date('Y'); $i++) {
	$sel = ($i == $year) ? ' selected' : '';
	$year_select .= "<option value='$i'$sel>$i</option>";
}
$year_select .= "</select>";

$back = htmlspecialchars($url_navigation['back_url'], ENT_QUOTES);
$fwd  = htmlspecialchars($url_navigation['forward_url'], ENT_QUOTES);
$prev_btn = "<a class='btn btn-outline-secondary btn-sm' href='$back'>&lsaquo; Prev</a>";
$next_btn = ($year >= (int) date('Y'))
	? "<span class='btn btn-outline-secondary btn-sm disabled' aria-disabled='true'>Next &rsaquo;</span>"
	: "<a class='btn btn-outline-secondary btn-sm' href='$fwd'>Next &rsaquo;</a>";

$controls = "<div class='stats-controls-inner'>"
	. $prev_btn
	. "<form class='d-flex align-items-center gap-2 mb-0' method='get' action='$self'>"
	. $year_select
	. "<button class='btn btn-primary btn-sm' type='submit'>Get Records</button>"
	. "</form>"
	. $next_btn
	. "</div>";

$chart_img = "graph.php?" . http_build_query(array(
	'graph_type' => 'orders_per_month',
	'year'       => $year,
));

$metrics = array(
	array('label' => 'Yearly total', 'value' => '$' . $stats->pretty_cost()),
	array('label' => 'Total orders', 'value' => $stats->orders()),
);

render_stats_dashboard(array(
	'title'       => 'Orders Per Month',
	'subtitle'    => 'Calendar year ' . $year,
	'controls'    => $controls,
	'metrics'     => $metrics,
	'chart_title' => 'Orders per month',
	'chart_img'   => $chart_img,
));

require_once '../includes/footer.inc.php';
