<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

if (isset($_POST['create_report'])) {

	$year = (int) ($_POST['year'] ?? 0);
	$month = (int) ($_POST['month'] ?? 0);
	$type = in_array($_POST['report_type'] ?? '', array('csv', 'xls', 'xlsx'), true) ? $_POST['report_type'] : 'csv';
	$data = functions::getOrdersReport($db,$month,$year);
	$filename =  "PosterReport-" . $month . "-" . $year . "." . $type;
	

}
elseif (isset($_POST['create_boa_report'])) {
	$year = (int) ($_POST['year'] ?? 0);
	$month = (int) ($_POST['month'] ?? 0);
	$type = in_array($_POST['report_type'] ?? '', array('csv', 'xls', 'xlsx'), true) ? $_POST['report_type'] : 'csv';
	$data = functions::get_boa_report($db,$month,$year);
	$filename = "BoaPosterReport-" . $month . "-" . $year . "." . $type;


}
else {
	http_response_code(400);
	exit('No report type specified.');
}

switch ($type) {
	case 'csv':
		\IGBIllinois\report::create_csv_report($data,$filename);
		break;
	case 'xls':
	      	\IGBIllinois\report::create_excel_2003_report($data,$filename);
                break;
	case 'xlsx':
		\IGBIllinois\report::create_excel_2007_report($data,$filename);
		break;
}
?>
