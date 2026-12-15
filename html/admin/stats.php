<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$min_year   = functions::get_minimal_year($db);
$max_year   = (int) date('Y');
$fiscal_max = (date('m') < 7) ? $max_year : $max_year + 1;
$cur_month  = (int) date('m');

// Reset clears the remembered view; otherwise the page restores it.
if (isset($_GET['reset'])) {
	$session->set_session(array('stats_type' => '', 'stats_sel' => '', 'stats_my' => '', 'stats_mm' => '', 'stats_yy' => '', 'stats_fy' => ''));
}

$types_valid = array('finishoptions', 'papertypes', 'inches_per_papertype');
$sels_valid  = array('monthly', 'yearly', 'fiscal');

$init_type = $session->get_var('stats_type');
if (!in_array($init_type, $types_valid, true)) { $init_type = 'finishoptions'; }
$init_sel = $session->get_var('stats_sel');
if (!in_array($init_sel, $sels_valid, true)) { $init_sel = 'monthly'; }

$clamp_year = function ($v, $lo, $hi, $def) { $v = (int) $v; return ($v >= $lo && $v <= $hi) ? $v : $def; };
$init_my = $clamp_year($session->get_var('stats_my'), $min_year, $max_year, $max_year);
$init_mm = (int) $session->get_var('stats_mm');
if ($init_mm < 1 || $init_mm > 12) { $init_mm = $cur_month; }
$init_yy = $clamp_year($session->get_var('stats_yy'), $min_year, $max_year, $max_year);
$init_fy = $clamp_year($session->get_var('stats_fy'), $min_year, $fiscal_max, $fiscal_max);

// Initial KPI tiles = the current month; the JS refreshes them for the
// restored/selected period on load.
$stats = new statistics($db, date('Y-m-01'), date('Y-m-t'));

$type_labels = array('finishoptions' => 'Finish Options', 'papertypes' => 'Paper Types', 'inches_per_papertype' => 'Inches Per Paper Type');
$type_options = '';
foreach ($type_labels as $v => $l) {
	$sel = ($v === $init_type) ? ' selected' : '';
	$type_options .= "<option value='" . htmlspecialchars($v, ENT_QUOTES) . "'$sel>" . htmlspecialchars($l, ENT_QUOTES) . "</option>";
}
$type_select = "<div class='opm-tools'>"
	. "<select id='statType' class='form-select form-select-sm' style='width:auto'>" . $type_options . "</select>"
	. "<button type='button' id='statReset' class='btn btn-danger'>Reset</button>"
	. "</div>";

function stat_period_box($key, $title)
{
	return "<div class='stat-period-box' id='box-" . $key . "' data-period='" . $key . "'>"
		. "<span id='nodata-" . $key . "' class='pbox-nodata' style='display:none'>No data</span>"
		. "<div class='pbox-title'>" . $title . "</div>"
		. "<div class='pbox-pie'><canvas id='pie-" . $key . "' role='img' aria-label='" . $title . " breakdown'></canvas></div>"
		. "<div class='pbox-nav'>"
		. "<button type='button' id='prev-" . $key . "' class='btn btn-outline-secondary btn-sm'>&lsaquo;</button>"
		. "<span id='navsel-" . $key . "' class='pbox-navsel'></span>"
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

$init = json_encode(array(
	'type'     => $init_type,
	'selected' => $init_sel,
	'monthly'  => array('year' => $init_my, 'month' => $init_mm),
	'yearly'   => array('year' => $init_yy),
	'fiscal'   => array('year' => $init_fy),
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
	initial: <?php echo $init; ?>
});
</script>
<?php
require_once '../includes/footer.inc.php';
