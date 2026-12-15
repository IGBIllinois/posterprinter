<?php
///////////////////////////////////////////////////////
//
//  stats_dashboard.inc.php
//
//  Shared renderer + helpers for the admin statistics pages. Draws a
//  consistent dashboard: a centered header (title + prominent period),
//  a row of KPI tiles, and the chart in its own card. The chart is
//  either a static image ('chart_img') or raw interactive markup
//  ('chart_html', e.g. a Chart.js canvas), with an optional
//  graph-type selector.
//
///////////////////////////////////////////////////////

// Resolve the viewing year. An explicit ?year (selector / prev-next) wins
// and is remembered for the session, so the chosen year carries across the
// stats pages until the user resets or the session ends. ?reset clears it
// back to the page default. Always clamped to the selectable range.
function stats_year($session, $min_year, $max_year, $default)
{
	if (isset($_GET['reset'])) {
		$session->set_session(array('stats_year' => ''));
		$y = (int) $default;
	}
	elseif (isset($_GET['year'])) {
		$y = (int) $_GET['year'];
		$session->set_session(array('stats_year' => $y));
	}
	elseif ($session->get_var('stats_year') !== null && $session->get_var('stats_year') !== '') {
		$y = (int) $session->get_var('stats_year');
	}
	else {
		$y = (int) $default;
	}
	return max((int) $min_year, min($y, (int) $max_year));
}

// Same idea for the month (monthly page only).
function stats_month($session, $default)
{
	if (isset($_GET['reset'])) {
		$session->set_session(array('stats_month' => ''));
		$m = (int) $default;
	}
	elseif (isset($_GET['month'])) {
		$m = (int) $_GET['month'];
		$session->set_session(array('stats_month' => $m));
	}
	elseif ($session->get_var('stats_month') !== null && $session->get_var('stats_month') !== '') {
		$m = (int) $session->get_var('stats_month');
	}
	else {
		$m = (int) $default;
	}
	return max(1, min($m, 12));
}

// Shared breakdown-pie controls/markup for the Monthly/Fiscal/Yearly pages.
function stats_pie_select()
{
	$types = array('finishoptions' => 'Finish Options', 'papertypes' => 'Paper Types', 'inches_per_papertype' => 'Inches Per Paper Type');
	$out = "<select id='pieType' class='form-select form-select-sm' style='width:auto'>";
	foreach ($types as $v => $l) {
		$out .= "<option value='" . htmlspecialchars($v, ENT_QUOTES) . "'>" . htmlspecialchars($l, ENT_QUOTES) . "</option>";
	}
	$out .= "</select>";
	return $out;
}

function stats_pie_html()
{
	return "<div class='pie-wrap'>"
		. "<div id='pieLegend' class='opm-legend'></div>"
		. "<div class='pie-canvas'><canvas id='pieChart' role='img' aria-label='Breakdown chart'></canvas></div>"
		. "</div>";
}

function render_stats_dashboard(array $o)
{
	$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

	$title        = $o['title']        ?? '';
	$period       = $o['period']       ?? '';
	$subtitle     = $o['subtitle']     ?? '';
	$controls     = $o['controls']     ?? '';
	$metrics      = $o['metrics']      ?? array();
	$chart_title  = $o['chart_title']  ?? '';
	$chart_select = $o['chart_select'] ?? '';
	$chart_img    = $o['chart_img']    ?? '';
	$chart_html   = $o['chart_html']   ?? '';

	echo "<div class='stats-header'>\n";
	echo "	<h3 class='stats-title'>" . $h($title);
	if ($period !== '') {
		echo " <span class='stats-period'>" . $h($period) . "</span>";
	}
	echo "</h3>\n";
	if ($subtitle !== '') {
		echo "	<div class='stats-subtitle'>" . $h($subtitle) . "</div>\n";
	}
	if ($controls !== '') {
		echo "	<div class='stats-controls'>" . $controls . "</div>\n";
	}
	echo "</div>\n";

	if ($metrics) {
		echo "<div class='stat-tiles'>\n";
		foreach ($metrics as $m) {
			echo "	<div class='stat-tile'>"
				. "<div class='stat-tile-label'>" . $h($m['label']) . "</div>"
				. "<div class='stat-tile-value'" . (isset($m['id']) ? " id='" . $h($m['id']) . "'" : "") . ">" . $h($m['value']) . "</div>"
				. "</div>\n";
		}
		echo "</div>\n";
	}

	if ($chart_html !== '' || $chart_img !== '' || $chart_select !== '') {
		echo "<div class='stat-card'>\n";
		echo "	<div class='stat-card-head'>\n";
		echo "		<div class='stat-card-title'>" . $h($chart_title) . "</div>\n";
		if ($chart_select !== '') {
			echo "		<div class='stat-card-control'>" . $chart_select . "</div>\n";
		}
		echo "	</div>\n";
		if ($chart_html !== '') {
			echo $chart_html . "\n";
		}
		elseif ($chart_img !== '') {
			echo "	<div class='stat-chart'><img src='" . $h($chart_img) . "' alt='" . $h($chart_title) . " chart'></div>\n";
		}
		echo "</div>\n";
	}
}
