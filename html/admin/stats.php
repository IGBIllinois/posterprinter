<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$min_year   = functions::get_minimal_year($db);
$max_year   = (int) date('Y');
$fiscal_max = (date('m') < 7) ? $max_year : $max_year + 1;
$cur_month  = (int) date('m');

// Initial KPI tiles = the current month (default selected period); the JS
// refreshes them whenever another period box is selected.
$stats = new statistics($db, date('Y-m-01'), date('Y-m-t'));

$type_select = "<select id='statType' class='form-select form-select-sm' style='width:auto'>"
	. "<option value='finishoptions'>Finish Options</option>"
	. "<option value='papertypes'>Paper Types</option>"
	. "<option value='inches_per_papertype'>Inches Per Paper Type</option>"
	. "</select>";

function stat_period_box($key, $title)
{
	return "<div class='stat-period-box' id='box-" . $key . "' data-period='" . $key . "'>"
		. "<div class='pbox-title'>" . $title . "</div>"
		. "<div class='pbox-pie'><canvas id='pie-" . $key . "' role='img' aria-label='" . $title . " breakdown'></canvas></div>"
		. "<div class='pbox-nav'>"
		. "<button type='button' id='prev-" . $key . "' class='btn btn-outline-secondary btn-sm'>&lsaquo;</button>"
		. "<span id='navlabel-" . $key . "' class='pbox-navlabel'></span>"
		. "<button type='button' id='next-" . $key . "' class='btn btn-outline-secondary btn-sm'>&rsaquo;</button>"
		. "</div>"
		. "<div id='legend-" . $key . "' class='opm-legend pbox-legend'></div>"
		. "</div>";
}

$chart_html = "<div class='stats-grid'>"
	. stat_period_box('monthly', 'Monthly')
	. stat_period_box('yearly', 'Yearly')
	. stat_period_box('fiscal', 'Fiscal')
	. "</div>";

$metrics = array(
	array('label' => 'Total sales',     'value' => '$' . $stats->pretty_cost(),       'id' => 'tSales'),
	array('label' => 'Total orders',    'value' => $stats->orders(),                  'id' => 'tOrders'),
	array('label' => 'Avg poster cost', 'value' => '$' . $stats->averagePosterCost(), 'id' => 'tAvg'),
	array('label' => 'Total inches',    'value' => $stats->pretty_totalInches() . '"','id' => 'tInches'),
	array('label' => 'Rush orders',     'value' => $stats->percentRushOrder() . '%',  'id' => 'tRush'),
	array('label' => 'Poster tube',     'value' => $stats->percentPosterTube() . '%', 'id' => 'tTube'),
);

render_stats_dashboard(array(
	'title'        => 'Statistics',
	'metrics'      => $metrics,
	'chart_select' => $type_select,
	'chart_html'   => $chart_html,
));
?>
<script src="includes/chart.umd.js"></script>
<script src="includes/stats_charts.js"></script>
<script>
statsCombinedStatistics({
	endpoint: 'stats_data.php',
	minYear: <?php echo (int) $min_year; ?>,
	maxYear: <?php echo $max_year; ?>,
	fiscalMax: <?php echo $fiscal_max; ?>,
	curYear: <?php echo $max_year; ?>,
	curMonth: <?php echo $cur_month; ?>,
	type: 'finishoptions'
});
</script>
<?php
require_once '../includes/footer.inc.php';
