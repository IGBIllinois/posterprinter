<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

// Years / Reset live in the chart-card head; the year popover anchors here.
$chart_select = "<div class='opm-tools'>"
	. "<button type='button' id='mamPick' class='btn btn-outline-secondary btn-sm'>Years</button>"
	. "<button type='button' id='mamReset' class='btn btn-outline-secondary btn-sm'>Reset</button>"
	. "<div id='mamPopover' class='opm-popover'></div>"
	. "</div>";

// Panel + chart, plus the click-a-month drill-down modal.
$chart_html = "<div id='mamPanel' class='opm-panel'><span class='opm-empty'>Click a month to see it across years.</span></div>"
	. "<div id='mamChartwrap' class='opm-chartwrap'>"
	. "<div id='mamLegend' class='opm-legend'></div>"
	. "<div class='opm-canvas'><canvas id='mamChart' role='img' aria-label='Average orders per month'></canvas></div>"
	. "</div>"
	. "<div id='mamModal' class='mam-modal'>"
	. "<div class='mam-modal-backdrop'></div>"
	. "<div class='mam-modal-box'>"
	. "<div class='mam-modal-head'><span id='mamModalTitle'></span>"
	. "<button type='button' id='mamModalClose' class='mam-modal-close' aria-label='Close'>&times;</button></div>"
	. "<div class='mam-modal-chart'><canvas id='mamModalChart' role='img' aria-label='Selected month orders by year'></canvas></div>"
	. "</div></div>";

render_stats_dashboard(array(
	'title'        => 'Monthly Averages',
	'period'       => 'All-time',
	'subtitle'     => 'Average orders per calendar month, across all recorded years',
	'chart_title'  => 'Average orders per month',
	'chart_select' => $chart_select,
	'chart_html'   => $chart_html,
));
?>
<script src="includes/chart.umd.js"></script>
<script src="includes/stats_charts.js"></script>
<script>
statsMonthlyAverages({ endpoint: 'stats_data.php' });
</script>
<?php
require_once '../includes/footer.inc.php';
