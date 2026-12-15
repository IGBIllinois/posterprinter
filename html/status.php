<?php
//////////////////////////////////////////////////////
//
//  Poster Printer - status.php
//  Order status page. Also serves as the post-submit
//  confirmation page (review.php redirects here with
//  &new=1 after creating the order).
//
//  Fixes vs. original: missing-params guard actually
//  exits (was fatal on PHP 8), user-controlled fields
//  escaped on output.
//
//////////////////////////////////////////////////////

require_once 'includes/main.inc.php';

if (isset($_GET['order_id']) && is_numeric($_GET['order_id']) && isset($_GET['key'])) {
    $order = new order($db, $_GET['order_id']);
    if (!$order->get_key() || !hash_equals((string) $order->get_key(), (string) $_GET['key'])) {
        exit;
    }
} else {
    // Original fell through with $order undefined -> fatal. Now it doesn't.
    header('Location: index.php');
    exit;
}

$isNew      = isset($_GET['new']);
$mailFailed = (($_GET['mail'] ?? '') === 'failed');
// Rush is identified by the rushOrder row name 'Yes', the same way the
// rest of the app (rush_order class) identifies it.
$isRush = ($order->get_rush_order_name() === 'Yes');
// Ready-by rides in orders_comments as a labeled line (no schema column yet).
$readyBy = '';
if (preg_match('/^Ready by:\s*(.+)$/m', (string) $order->get_comments(), $m)) {
    $readyBy = trim($m[1]);
}
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);

require_once 'includes/header.inc.php';
?>
<?php if ($isNew) { ?>
<div class='alert alert-success'>
	<strong>Thank you for your order.</strong>
	<?php if ($isRush) { ?>
	This is a <strong>rush order</strong> and will be completed within <strong><?php echo $e(settings::get_rush_order_timeframe()); ?> business hours</strong>.
	<?php } else { ?>
	Your order will be completed within <strong><?php echo $e(settings::get_order_timeframe()); ?> business hours</strong>.
	<?php } ?>
	<?php if ($readyBy !== '') { ?>
	Your poster will be ready by <strong><?php echo $e($readyBy); ?></strong>.
	<?php } ?>
	<?php if (!$mailFailed) { ?>
	An email has been sent to you at <?php echo $e($order->get_email()); ?> with this information.
	<?php } ?>
	We will email you when the poster is completed printing.
	You can bookmark this page to check your order status.
</div>
<?php } ?>
<?php if ($isNew && $mailFailed) {
    $helpSubject = 'Order #' . (int) $order->get_order_id() . ' - confirmation email not received';
?>
<div class='alert alert-danger'>
	<strong>Your order was received, but we could not send your confirmation email.</strong>
	Please email <a href='mailto:help@igb.illinois.edu?subject=<?php echo rawurlencode($helpSubject); ?>'>help@igb.illinois.edu</a>
	with the subject <strong><?php echo $e($helpSubject); ?></strong> so we can confirm your order and fix the problem.
	You can bookmark this page to check your order status in the meantime.
</div>
<?php } ?>
<h2>Order Status</h2>
<div class='row'>
<table class='table table-bordered table-sm'>
<tr><td>Order Number</td><td><?php echo $e($order->get_order_id()); ?></td></tr>
<tr><td>Submission Time</td><td><?php echo $e(functions::pretty_datetime($order->get_time_created(), true)); ?></td></tr>
<?php if ($readyBy !== '') { ?><tr><td>Ready By</td><td><?php echo $e($readyBy); ?></td></tr><?php } ?>
<tr><td>Full Name</td><td><?php echo $e($order->get_name()); ?></td></tr>
<tr><td>Email</td><td><?php echo $e($order->get_email()); ?></td></tr>
<tr><td>Additional Emails</td><td><?php echo $e($order->get_cc_emails()); ?></td></tr>
<tr><td>File</td><td><?php echo $e($order->get_filename()); ?></td></tr>
<tr><td>Length</td><td><?php echo $e($order->get_length()); ?></td></tr>
<tr><td>Width</td><td><?php echo $e($order->get_width()); ?></td></tr>
<tr><td>Paper Type</td><td><?php echo $e($order->get_paper_type_name()); ?></td></tr>
<tr><td>Finish Option</td><td><?php echo $e($order->get_finish_option_name()); ?></td></tr>
<tr><td>Poster Tube</td><td><?php echo $e($order->get_poster_tube_name()); ?></td></tr>
<tr><td>Rush Order</td><td><?php echo $e($order->get_rush_order_name()); ?></td></tr>
<tr><td>CFOP</td><td><?php echo $e($order->get_cfop()); ?></td></tr>
<tr><td>Activity Code</td><td><?php echo $e($order->get_activity_code()); ?></td></tr>
<tr><td>Comments</td><td><?php echo $order->get_wordwrap_comments(); /* escaped inside, keeps line breaks */ ?></td></tr>
<tr><td>Total Cost</td><td>$<?php echo $e($order->get_total_cost()); ?></td></tr>
<tr><td>Status</td><td><?php echo $e($order->get_status()); ?></td></tr>
<?php if (file_exists($order->get_thumbnail())) {
    echo "<tr><td colspan='2'>";
    // Click opens the full-size image on this page; click outside or Esc closes.
    // image.php authorizes by order id + key (never a filesystem path).
    $img_params  = 'order_id=' . (int) $order->get_order_id() . '&key=' . urlencode((string) $order->get_key());
    $fullsize_url = "image.php?" . $img_params . "&size=full";
    // Use the full-size image for the inline preview too, so it stays crisp when
    // scaled; fall back to the thumbnail only if no full-size exists.
    $panel_src = file_exists($order->get_fullsize()) ? $fullsize_url : "image.php?" . $img_params . "&size=thumb";
    echo "<a href='" . $fullsize_url . "' onclick=\"event.preventDefault(); document.getElementById('imageDialog').showModal();\">";
    echo "<img class='img-thumbnail mx-auto d-block' src='" . $panel_src . "' alt='Poster preview'></a>";
    echo "<div class='form-text text-center'>Click to view full size</div>";
    echo "<dialog id='imageDialog' class='p-0 border-0 bg-transparent' style='max-width: 95vw; max-height: 95vh;'>";
    echo "<img src='" . $fullsize_url . "' alt='Full size poster' style='display:block; max-width: 95vw; max-height: 95vh; object-fit: contain;'>";
    echo "</dialog>";
    echo "</td></tr>";
}
?>
</table>
</div>
<?php
if ($order->get_rotated()) {
    echo "<div class='alert alert-success'>Note: Your width and length have been flipped to save paper and money.  This won't affect the size or orientation of your poster.</div>";
}
?>
<div class='row'>
	<div class='mx-auto btn-toolbar'>
	<a class='btn btn-primary' href='index.php'>Main Page</a>
	</div>
</div>
<style>dialog::backdrop { background: rgba(0, 0, 0, 0.6); }</style>
<script>
document.querySelectorAll('dialog').forEach(function (d) {
	d.addEventListener('click', function (e) { if (e.target === d) { d.close(); } });
});
</script>
<?php require_once 'includes/footer.inc.php'; ?>
