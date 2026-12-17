<?php
////////////////////////////////////////////////////////////////////////////
//
//	Poster Printer Order Submission
//	download.php
//
//	Downloads the poster file that is to be printed
//
//	David Slater
//	April 2007
//
//////////////////////////////////////////////////////////////////////////////

//Include files for the script to run

require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

if (isset($_GET['orderId']) && is_numeric($_GET['orderId'])) {

	$orderId = (int) $_GET['orderId'];
	$order = new order($db, $orderId);

	$linkToFile = $order->get_file();
	if ($linkToFile === '' || !is_file($linkToFile)) {
		http_response_code(404);
		exit;
	}
	// Sanitize the download name so it cannot break out of the header.
	$downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $order->get_filename());
	if ($downloadName === '') { $downloadName = 'poster-' . $orderId; }

	header('Pragma: public');
	header('Expires: 0');
	header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
	header('Content-Type: application/octet-stream');
	header('Content-Disposition: attachment; filename="' . $downloadName . '"');
	header('Content-Length: ' . $order->get_filesize());
	header('Content-Transfer-Encoding: binary');
	readfile($linkToFile);

}
?>
