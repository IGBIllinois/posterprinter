<?php
//////////////////////////////////////////////////////
//
//  Poster Printer - index.php
//  Landing page. Changes vs. original: Start Order
//  links point to order.php (step1 is gone), stray
//  quote in bottom link fixed.
//
//////////////////////////////////////////////////////

require_once 'includes/main.inc.php';

$session = new \IGBIllinois\session(settings::get_session_name());
$session_vars = array(
    'timeout'   => time(),
    'ipaddress' => $_SERVER['REMOTE_ADDR'],
);
$session->set_session($session_vars);

$paperTypes = functions::getPaperTypes($db);
$paperTypes_html = "";
foreach ($paperTypes as $paperType) {
    $paperTypes_html .= "<tr>";
    $paperTypes_html .= "<td class='right'>$" . $paperType['cost'] . "</td>";
    $paperTypes_html .= "<td class='right'>" . htmlspecialchars($paperType['name'], ENT_QUOTES) . "</td>";
    $paperTypes_html .= "<td class='left'>" . $paperType['width'] . "''</td>";
    $paperTypes_html .= "</tr>";
}

// Finish options for the merged "Order Options" table below. "None" is the
// absence of a finish, not something to advertise, so it is skipped; a finish
// the admin marks unavailable (e.g. lamination) never reaches getFinishOptions.
$finishOptions = functions::getFinishOptions($db);
$orderOptions_html = "";
foreach ($finishOptions as $finishOption) {
    if (rules::finish_is_none((int) $finishOption['id'])) { continue; }
    $orderOptions_html .= "<tr>";
    $orderOptions_html .= "<td>" . htmlspecialchars($finishOption['name'], ENT_QUOTES) . "</td>";
    $orderOptions_html .= "<td>$" . $finishOption['cost'] . "</td>";
    $orderOptions_html .= "</tr>\n";
}

$start_url = 'order.php?session=' . urlencode($session->get_session_id());
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="shortcut icon" href="images/favicon.ico" type="image/x-icon">

<script src='vendor/components/jquery/jquery.min.js' type='text/javascript'></script>
<script src='vendor/components/jqueryui/jquery-ui.min.js' type='text/javascript'></script>
<script src='vendor/twbs/bootstrap/dist/js/bootstrap.min.js' type='text/javascript'></script>
<script src='includes/poster.inc.js' type='text/javascript'></script>

<link rel='stylesheet' type='text/css' href='vendor/components/jqueryui/themes/base/jquery-ui.css'>
<link rel="stylesheet" type="text/css" href="vendor/twbs/bootstrap/dist/css/bootstrap.min.css">
<link rel="stylesheet" type="text/css" href="vendor/fortawesome/font-awesome/css/all.min.css">
<link rel="stylesheet" type="text/css" href="includes/site.css">

<title><?php echo settings::get_title(); ?></title>

</head>
<body style='padding-top: 4.375rem;'>
<nav class="navbar fixed-top navbar-dark bg-dark">
	<a class='navbar-brand py-0' href='#'><?php echo settings::get_title(); ?></a>
		<span class='navbar-text py-0'>Version <?php echo settings::get_version(); ?>&nbsp;
		<a class='btn btn-danger btn-sm' role='button' href='admin/'><i class='fas fa-lock'></i> Admin</a></span>
</nav>

<div class='container'>
	<div class='col-sm-12 col-md-12 col-lg-12 col-xl-12'>
<div class='bg-light mb-4 rounded-2 py-5 px-3'>
	<h1 class='display-3'><img src='images/imark_bw.gif' alt='University of Illinois at Urbana-Champaign'>&nbsp;IGB Poster Order Form</h1>
	<p class='lead'>Welcome to the IGB Poster Order Form
	<br>Carl R. Woese Institute for Genomic Biology
	<br>University of Illinois at Urbana-Champaign</p>
	<p class='lead'><a class='btn btn-primary btn-lg' href='<?php echo $start_url; ?>' role='button'>Start Order</a></p>
</div>
<div class='row'>
	<div class='col-md-6 col-lg-6 col-xl-6'>
		<h2>Contact Us</h2>
<?php $adminEmail = settings::get_admin_email(); if ($adminEmail) { ?>
		<p>If you have any questions about our poster printing service, please email us at
		<a href='mailto:<?php echo htmlspecialchars($adminEmail, ENT_QUOTES); ?>'><?php echo htmlspecialchars($adminEmail, ENT_QUOTES); ?></a></p>
<?php } else { ?>
		<p>If you have any questions about our poster printing service, please contact the IGB.</p>
<?php } ?>
	</div>
	<div class='col-md-6 col-lg-6 col-xl-6'>
<?php $faqUrl = settings::get_faq_url(); if ($faqUrl) { ?>
		<h2>Frequently Asked Questions</h2>
		<p>Check out the <a target='_blank' href='<?php echo htmlspecialchars($faqUrl, ENT_QUOTES); ?>'>Frequently Asked Questions</a> for answers to common questions</p>
<?php } ?>
	</div>
</div>

<hr>

<div class='row'>
<div class='col-md-7 col-lg-8'>
<table class='table table-bordered table-sm mb-0'>
<thead>
<tr><th colspan='3'>Available Paper Types</th></tr>
<tr><td colspan='3'><em>Below are the available paper types along with the maximum width for that type of paper. The cost is per an inch.</em></td></tr>
</thead>
<?php echo $paperTypes_html; ?>
</table>
<table class='table table-bordered table-sm'>
<thead>
<tr><th colspan='2'>Order Options</th></tr>
<tr><td colspan='2'><em>Optional finishes and add-ons. Each is a flat fee.</em></td></tr>
</thead>
<?php echo $orderOptions_html; ?>
<tr><td>Rush Order</td><td>$<?php echo rush_order::getRushOrderCost($db); ?></td></tr>
<tr><td>Poster Tube</td><td>$<?php echo poster_tube::getPosterTubeCost($db); ?></td></tr>
</table>
</div>
<div class='col-md-5 col-lg-4'>
<table class='table table-bordered table-sm'>
<thead>
<tr><th colspan='3'>Allowed File Types</th></tr>
<tr><td colspan='3'><em>Below are the list of allowed file types.  If your file type is not on the list, please email us.</em></td></tr>
</thead>
<?php echo html::get_filetypes_table(); ?>
</table>
</div>
</div>
<hr>
<div class='row justify-content-center'>
<a class='btn btn-primary' href='<?php echo $start_url; ?>' role='button'>Start Order</a>
</div>

<?php require_once 'includes/footer.inc.php'; ?>
