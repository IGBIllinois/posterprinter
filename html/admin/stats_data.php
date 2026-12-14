<?php
///////////////////////////////////////////////////////
//
//  stats_data.php
//
//  JSON data endpoint for the interactive statistics charts.
//  Admin-only (session.inc.php enforces login). Returns the same
//  figures the stats pages already show, as JSON, so the charts can
//  be drawn and filtered client-side.
//
//  ?metric=orders_by_month&years=2024,2025  -> { available:[...], data:{ "2024":[12], "2025":[12] } }
//  ?metric=monthly_avg                      -> { available:[...], avg:[12] }
//
///////////////////////////////////////////////////////

require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

header('Content-Type: application/json');

$metric   = isset($_GET['metric']) ? $_GET['metric'] : '';
$min_year = (int) functions::get_minimal_year($db);
$max_year = (int) date('Y');
$available = range($max_year, $min_year); // newest first

switch ($metric) {

	case 'orders_by_month':
		$years = array();
		if (isset($_GET['years']) && $_GET['years'] !== '') {
			foreach (explode(',', $_GET['years']) as $y) {
				$y = (int) $y;
				if ($y >= $min_year && $y <= $max_year) {
					$years[$y] = true; // dedupe
				}
			}
		}
		if (!$years) {
			$years[$max_year] = true;
		}
		$out = array();
		foreach (array_keys($years) as $y) {
			$stats = new statistics($db, '', '');
			$rows = $stats->ordersPerMonth($y); // 12 rows: {month_name, count}
			$counts = array();
			foreach ($rows as $r) {
				$counts[] = (int) $r['count'];
			}
			$out[(string) $y] = $counts;
		}
		echo json_encode(array('available' => $available, 'data' => $out));
		break;

	case 'monthly_avg':
		$stats = new statistics($db, '', '');
		$rows = $stats->avgOrdersPerMonth(); // 12 rows: {month_name, avg}
		$avg = array();
		foreach ($rows as $r) {
			$avg[] = round((float) $r['avg'], 1);
		}
		echo json_encode(array('available' => $available, 'avg' => $avg));
		break;

	default:
		http_response_code(400);
		echo json_encode(array('error' => 'unknown metric'));
}
