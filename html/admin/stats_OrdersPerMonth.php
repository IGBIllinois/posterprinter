<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

$min_year = functions::get_minimal_year($db);
$max_year = (int) date('Y');

// An explicit single-year action (reset or the top year selector / prev-next)
// collapses the view back to a single year.
if (isset($_GET['reset'])) { $session->set_session(array('opm_mode' => '')); }
if (isset($_GET['year']))  { $session->set_session(array('opm_mode' => 'single')); }

$year = stats_year($session, $min_year, $max_year, $max_year);
$opm_mode = (string) $session->get_var('opm_mode');

if ($opm_mode === 'single') {
	$init_mode = 'single';
	$init_years = array($year);
}
elseif (strpos($opm_mode, ',') !== false) {
	$init_years = array();
	foreach (explode(',', $opm_mode) as $y) {
		$y = (int) $y;
		if ($y >= $min_year && $y <= $max_year) { $init_years[] = $y; }
	}
	if (count($init_years) >= 2) { $init_mode = 'multi'; }
	else { $init_mode = 'single'; $init_years = array($year); }
}
else {
	// default (fresh / reset / 'avg') -> all-time average
	$init_mode = 'avg';
	$init_years = array();
}

$stats = new statistics($db, $year . '/01/01', $year . '/12/31');
$self = htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES);
$url_navigation = html::get_url_navigation_year($_SERVER['PHP_SELF'], $year);

$year_select = "<select class='form-select form-select-sm' style='width:auto' name='year' onchange='this.form.submit();'>";
for ($i = $min_year; $i <= $max_year; $i++) {
	$sel = ($i == $year) ? ' selected' : '';
	$year_select .= "<option value='$i'$sel>$i</option>";
}
$year_select .= "</select>";

$back = htmlspecialchars($url_navigation['back_url'], ENT_QUOTES);
$fwd  = htmlspecialchars($url_navigation['forward_url'], ENT_QUOTES);
$prev_btn = "<a class='btn btn-outline-secondary btn-sm' href='$back'>&lsaquo; Prev</a>";
$next_btn = ($year >= $max_year)
	? "<span class='btn btn-outline-secondary btn-sm disabled' aria-disabled='true'>Next &rsaquo;</span>"
	: "<a class='btn btn-outline-secondary btn-sm' href='$fwd'>Next &rsaquo;</a>";

$controls = "<div class='stats-controls-inner'>"
	. $prev_btn
	. "<form class='d-flex align-items-center mb-0' method='get' action='$self'>" . $year_select . "</form>"
	. $next_btn
	. "</div>";

$chart_select = "<div class='opm-tools'>"
	. "<button type='button' id='opmPick' class='btn btn-warning'>Years</button>"
	. "<button type='button' id='opmReset' class='btn btn-danger'>Reset</button>"
	. "<div id='opmPopover' class='opm-popover'></div>"
	. "</div>";

$chart_html = "<div id='opmPanel' class='opm-panel'><span class='opm-empty'>Click bars to tally them.</span></div>"
	. "<div id='opmChartwrap' class='opm-chartwrap'>"
	. "<div id='opmLegend' class='opm-legend'></div>"
	. "<div class='opm-canvas'><canvas id='opmChart' role='img' aria-label='Orders per month'></canvas></div>"
	. "</div>"
	. "<div id='mamModal' class='mam-modal'>"
	. "<div class='mam-modal-backdrop'></div>"
	. "<div class='mam-modal-box'>"
	. "<div class='mam-modal-head'><span id='mamModalTitle'></span>"
	. "<button type='button' id='mamModalClose' class='mam-modal-close' aria-label='Close'>&times;</button></div>"
	. "<div class='mam-modal-chart'><canvas id='mamModalChart' role='img' aria-label='Selected month orders by year'></canvas></div>"
	. "</div></div>";

$metrics = array(
	array('label' => 'Total sales',  'value' => '$' . $stats->pretty_cost(), 'id' => 'opmSales'),
	array('label' => 'Total orders', 'value' => $stats->orders(),            'id' => 'opmOrders'),
);

render_stats_dashboard(array(
	'title'        => 'Order Trends',
	'period'       => (string) $year,
	'controls'     => $controls,
	'metrics'      => $metrics,
	'chart_title'  => 'Orders per month',
	'chart_select' => $chart_select,
	'chart_html'   => $chart_html,
));

$init = json_encode(array('mode' => $init_mode, 'years' => $init_years));
?>
<script src="includes/chart.umd.js"></script>
<script src="includes/stats_charts.js"></script>
<script>
statsOrdersCombined({ endpoint: 'stats_data.php', currentYear: <?php echo $max_year; ?>, initial: <?php echo $init; ?> });
</script>
<?php
require_once '../includes/footer.inc.php';
