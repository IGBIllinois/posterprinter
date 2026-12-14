<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$min_year = functions::get_minimal_year($db);
$year = stats_year($session, $min_year, (int) date('Y'), (int) date('Y'));

$start_date = $year . "/01/01";
$end_date   = $year . "/12/31";

$url_navigation = html::get_url_navigation_year($_SERVER['PHP_SELF'], $year);
$stats = new statistics($db, $start_date, $end_date);

$self = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES);

$year_select = "<select class='form-select form-select-sm' style='width:auto' name='year' onchange='this.form.submit();'>";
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
	. "<form class='d-flex align-items-center mb-0' method='get' action='$self'>" . $year_select . "</form>"
	. $next_btn
	. "</div>";

$metrics = array(
	array('label' => 'Yearly total', 'value' => '$' . $stats->pretty_cost()),
	array('label' => 'Total orders', 'value' => $stats->orders()),
);

// Interactive bar tool (Chart.js). Click bars to tally; "Years" compares
// multiple years as grouped bars.
$chart_html = "<div class='opm-wrap'>
	<div class='opm-main'>
		<div id='opmLegend' class='opm-legend'></div>
		<div class='opm-canvas'><canvas id='opmChart' role='img' aria-label='Orders per month by year'></canvas></div>
	</div>
	<div class='opm-side'>
		<div class='opm-side-head'>
			<strong>Selected</strong>
			<span class='opm-side-btns'>
				<button type='button' id='opmPick' class='btn btn-outline-secondary btn-sm'>Years</button>
				<button type='button' id='opmReset' class='btn btn-outline-secondary btn-sm'>Reset</button>
			</span>
		</div>
		<div id='opmTally' class='opm-tally'>Click bars to tally them.</div>
		<div id='opmPopover' class='opm-popover'></div>
	</div>
</div>";

render_stats_dashboard(array(
	'title'       => 'Orders Per Month',
	'period'      => (string) $year,
	'subtitle'    => 'Calendar year ' . $year,
	'controls'    => $controls,
	'metrics'     => $metrics,
	'chart_title' => 'Orders per month',
	'chart_html'  => $chart_html,
));
?>
<script src="includes/chart.umd.js"></script>
<script src="includes/stats_charts.js"></script>
<script>
statsOrdersPerMonth({ endpoint: 'stats_data.php', defaultYears: [<?php echo (int) $year; ?>] });
</script>
<?php
require_once '../includes/footer.inc.php';
