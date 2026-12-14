<?php
///////////////////////////////////////////////////////
//
//  stats_dashboard.inc.php
//
//  Shared renderer for the admin statistics pages. Draws a
//  consistent dashboard: a header row (title + controls), a row of
//  KPI tiles, and the chart in its own card with an optional
//  graph-type selector. One place to style every stats page.
//
//  render_stats_dashboard([
//    'title'        => 'Fiscal Statistics',
//    'subtitle'     => 'Jul 1, 2026 - Jun 30, 2027',   // optional
//    'controls'     => '<div class="stats-controls-inner">...</div>', // raw HTML
//    'metrics'      => [ ['label'=>'Total','value'=>'$188.60'], ... ],
//    'chart_title'  => 'Breakdown',
//    'chart_select' => '<form ...><select ...></select></form>',      // optional
//    'chart_img'    => 'graph.php?...',               // optional
//  ]);
//
///////////////////////////////////////////////////////

function render_stats_dashboard(array $o)
{
	$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

	$title        = $o['title']        ?? '';
	$subtitle     = $o['subtitle']     ?? '';
	$controls     = $o['controls']     ?? '';
	$metrics      = $o['metrics']      ?? array();
	$chart_title  = $o['chart_title']  ?? '';
	$chart_select = $o['chart_select'] ?? '';
	$chart_img    = $o['chart_img']    ?? '';

	echo "<div class='stats-header'>\n";
	echo "	<div>\n";
	echo "		<h3 class='stats-title'>" . $h($title) . "</h3>\n";
	if ($subtitle !== '') {
		echo "		<div class='stats-subtitle'>" . $h($subtitle) . "</div>\n";
	}
	echo "	</div>\n";
	if ($controls !== '') {
		echo "	<div class='stats-controls'>" . $controls . "</div>\n";
	}
	echo "</div>\n";

	if ($metrics) {
		echo "<div class='stat-tiles'>\n";
		foreach ($metrics as $m) {
			echo "	<div class='stat-tile'>"
				. "<div class='stat-tile-label'>" . $h($m['label']) . "</div>"
				. "<div class='stat-tile-value'>" . $h($m['value']) . "</div>"
				. "</div>\n";
		}
		echo "</div>\n";
	}

	if ($chart_img !== '' || $chart_select !== '') {
		echo "<div class='stat-card'>\n";
		echo "	<div class='stat-card-head'>\n";
		echo "		<div class='stat-card-title'>" . $h($chart_title) . "</div>\n";
		if ($chart_select !== '') {
			echo "		<div class='stat-card-control'>" . $chart_select . "</div>\n";
		}
		echo "	</div>\n";
		if ($chart_img !== '') {
			echo "	<div class='stat-chart'><img src='" . $h($chart_img) . "' alt='" . $h($chart_title) . " chart'></div>\n";
		}
		echo "</div>\n";
	}
}
