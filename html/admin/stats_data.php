<?php
///////////////////////////////////////////////////////
//
//  stats_data.php
//
//  JSON data endpoint for the interactive statistics charts.
//  Admin-only (session.inc.php enforces login).
//
//  ?metric=orders_by_month&years=2024,2025[&store=1]
//     -> { available, data:{year:[12 counts]}, sales:{year:[12 $]},
//          totals:{year:{orders,sales}} }
//  ?metric=monthly_avg[&store=1]
//     -> { available, avg:[12], alltime:{orders,sales} }
//
//  store=1 remembers the combined Orders-Per-Month view in the session:
//  one year -> stats_year (shared, single); many -> opm_mode=csv; the
//  average metric -> opm_mode=avg.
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
				if ($y >= $min_year && $y <= $max_year && !in_array($y, $years, true)) {
					$years[] = $y;
				}
			}
		}
		if (!$years) {
			$years[] = $max_year;
		}

		$data = array();
		$sales = array();
		$totals = array();
		foreach ($years as $y) {
			$s = new statistics($db, '', '');
			$counts = array();
			foreach ($s->ordersPerMonth($y) as $r) { $counts[] = (int) $r['count']; }
			$msales = array();
			foreach ($s->salesPerMonth($y) as $r) { $msales[] = round((float) $r['sales'], 2); }
			$data[(string) $y] = $counts;
			$sales[(string) $y] = $msales;

			// Year totals are the monthly data summed - avoids two more full
			// aggregate queries per year, and keeps the total equal to the bars.
			$totals[(string) $y] = array('orders' => array_sum($counts), 'sales' => round(array_sum($msales), 2));
		}

		if (isset($_GET['store'])) {
			if (count($years) === 1) {
				$session->set_session(array('stats_year' => (int) $years[0], 'opm_mode' => 'single'));
			}
			elseif (count($years) > 1) {
				$session->set_session(array('opm_mode' => implode(',', $years)));
			}
		}

		echo json_encode(array('available' => $available, 'data' => $data, 'sales' => $sales, 'totals' => $totals));
		break;

	case 'monthly_avg':
		$s = new statistics($db, '', '');
		$avg = array();
		foreach ($s->avgOrdersPerMonth() as $r) { $avg[] = round((float) $r['avg'], 1); }
		$avgSales = array();
		foreach ($s->avgSalesPerMonth() as $r) { $avgSales[] = round((float) $r['avg'], 2); }

		$all = new statistics($db, $min_year . '/01/01', $max_year . '/12/31');
		$alltime = array('orders' => (int) $all->orders(), 'sales' => round((float) $all->cost(), 2));

		if (isset($_GET['store'])) {
			$session->set_session(array('opm_mode' => 'avg'));
		}

		echo json_encode(array('available' => $available, 'avg' => $avg, 'avgSales' => $avgSales, 'alltime' => $alltime));
		break;

	case 'breakdown':
		$type  = isset($_GET['type']) ? $_GET['type'] : 'papertypes';
		if ($type === 'inches_per_papertype') { $type = 'papertypes'; } // merged into Paper Types
		$start = isset($_GET['start_date']) ? $_GET['start_date'] : '';
		$end   = isset($_GET['end_date']) ? $_GET['end_date'] : '';
		$s = new statistics($db, $start, $end);
		$items = array();
		$unit = 'orders';
		if ($type === 'papertypes') {
			// Same doughnut (slices = paper types by order count); the legend also
			// carries inches so the client can render the combined table.
			$inches = array();
			foreach ($s->paperTypesTotalInches() as $r) { $inches[$r['paperTypes_name']] = round((float) $r['totalLength'], 1); }
			foreach ($s->popularPaperTypes() as $r) {
				$name = $r['paperTypes_name'];
				$items[] = array('label' => $name, 'value' => (int) $r['count'], 'inches' => isset($inches[$name]) ? $inches[$name] : 0);
			}
		}
		else {
			foreach ($s->popularFinishOptions() as $r) { $items[] = array('label' => $r['finishOptions_name'], 'value' => (int) $r['count']); }
		}
		echo json_encode(array('items' => $items, 'unit' => $unit));
		break;

	case 'summary':
		$start = isset($_GET['start_date']) ? $_GET['start_date'] : '';
		$end   = isset($_GET['end_date']) ? $_GET['end_date'] : '';
		$s = new statistics($db, $start, $end);
		echo json_encode(array('tiles' => array(
			'sales'   => '$' . $s->pretty_cost(),
			'orders'  => (int) $s->orders(),
			'avgCost' => '$' . $s->averagePosterCost(),
			'inches'  => $s->pretty_totalInches() . '"',
			'rush'    => $s->percentRushOrder() . '%',
			'tube'    => $s->percentPosterTube() . '%',
		)));
		break;

	case 'store_stats':
		$types_valid = array('finishoptions', 'papertypes');
		$sels_valid  = array('monthly', 'yearly', 'fiscal');
		$t = (isset($_GET['type']) && in_array($_GET['type'], $types_valid, true)) ? $_GET['type'] : 'papertypes';
		$sel = (isset($_GET['selected']) && in_array($_GET['selected'], $sels_valid, true)) ? $_GET['selected'] : 'monthly';
		$session->set_session(array(
			'stats_type' => $t,
			'stats_sel'  => $sel,
			'stats_my'   => (int) (isset($_GET['my']) ? $_GET['my'] : 0),
			'stats_mm'   => (int) (isset($_GET['mm']) ? $_GET['mm'] : 0),
			'stats_yy'   => (int) (isset($_GET['yy']) ? $_GET['yy'] : 0),
			'stats_fy'   => (int) (isset($_GET['fy']) ? $_GET['fy'] : 0),
		));
		echo json_encode(array('ok' => true));
		break;

	default:
		http_response_code(400);
		echo json_encode(array('error' => 'unknown metric'));
}
