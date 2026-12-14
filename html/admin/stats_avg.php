<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
require_once 'includes/header.inc.php';
require_once 'includes/stats_dashboard.inc.php';

render_stats_dashboard(array(
	'title'       => 'Monthly Averages',
	'subtitle'    => 'Average across all recorded data',
	'chart_title' => 'Monthly averages',
	'chart_img'   => 'graph.php?graph_type=monthly_avg',
));

require_once '../includes/footer.inc.php';
