<?php
// Monthly Averages has merged into the combined Orders Per Month page
// (the all-time average is now a mode there). Redirect for old links.
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';
header('Location: stats_OrdersPerMonth.php');
exit;
