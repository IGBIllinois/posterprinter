<?php
//////////////////////////////////////////////////////
//
//  Poster Printer - review.php
//  Review + confirm. Replaces step3.php + step4.php.
//
//  Reads the staged order from $_SESSION (written by
//  api.php action=submit). Nothing here trusts POST
//  except the confirm/cancel intent + one-time token.
//  On confirm: create order -> move file -> email ->
//  redirect (PRG) to status.php, which doubles as the
//  confirmation page. Refresh can never double-submit.
//
//////////////////////////////////////////////////////

require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

$order_data = $session->get_var('poster_order');

// ---- cancel ----------------------------------------------------------
if (isset($_POST['cancel'])) {
    $up = $session->get_var('poster_upload');
    if (!empty($up['tmpName'])) {
        @unlink(poster::get_tmp_path() . '/' . basename($up['tmpName']));
    }
    $session->destroy_session();
    header('Location: index.php');
    exit;
}

// ---- nothing staged? back to start -----------------------------------
if (!$order_data) {
    header('Location: index.php');
    exit;
}

// ---- confirm ----------------------------------------------------------
if (isset($_POST['confirm'])) {
    // One-time token: blocks double-clicks, resubmits, and CSRF.
    $token = $_POST['token'] ?? '';
    if ($token === '' || !hash_equals((string) $session->get_var('poster_confirm_token'), $token)) {
        header('Location: index.php');
        exit;
    }
    $session->set_session(['poster_confirm_token' => '']); // burn it

    $tmpBase = basename($order_data['posterFileTmpName']);
    $tmpPath = poster::get_tmp_path() . '/' . $tmpBase;
    $error   = '';

    if (!file_exists($tmpPath)) {
        $error = 'Your uploaded file has expired. Please start your order again.';
    } else {
        $orderId = functions::create_order($db, $order_data);
        if (!$orderId) {
            $error = 'Failed to create your order. Please try again or contact ' . htmlspecialchars(settings::get_admin_email(), ENT_QUOTES) . '.';
        } else {
            $thumbName    = 'thumb_'    . pathinfo($tmpBase, PATHINFO_FILENAME) . '.jpg';
            $fullsizeName = 'fullsize_' . pathinfo($tmpBase, PATHINFO_FILENAME) . '.jpg';

            $moved = poster::move_poster($orderId, $order_data['posterFileName'], $tmpBase, $thumbName, $fullsizeName);
            if ($moved === false) {
                error_log('poster review.php: move_poster failed for order ' . $orderId);
                // Order exists in DB; staff will see it lacks a file. Log loudly, continue.
            }

            $order = new order($db, $orderId);
            $log->send_log("Order " . (int) $orderId . " submitted by " . $order->get_email());
            // Email failure must not break the order: the order is already
            // saved and its file moved. The mail functions throw on failure,
            // so each send is caught and logged separately. Admin and user
            // emails are sent independently so one failing doesn't skip the other.
            try {
                $order->mailAdminsNewOrder();
            } catch (\Throwable $mailError) {
                error_log('poster review.php: ADMIN email failed for order ' . $orderId . ': ' . $mailError->getMessage());
                $log->send_log("Order " . (int) $orderId . ": admin notification email failed: " . $mailError->getMessage(), \IGBIllinois\log::ERROR);
            }
            $confirmationSent = true;
            try {
                $order->mailUserNewOrder();
            } catch (\Throwable $mailError) {
                $confirmationSent = false;
                error_log('poster review.php: CONFIRMATION email failed for order ' . $orderId . ': ' . $mailError->getMessage());
                $log->send_log("Order " . (int) $orderId . ": confirmation email to customer failed: " . $mailError->getMessage(), \IGBIllinois\log::ERROR);
            }

            $session->destroy_session();

            // PRG: status.php is now the confirmation page. Refresh-safe.
            header('Location: status.php?order_id=' . (int) $orderId . '&key=' . urlencode($order->get_key()) . '&new=1'
                . ($confirmationSent ? '' : '&mail=failed'));
            exit;
        }
    }

    // Fall through to render the error on the review page.
    $session->set_session(['poster_confirm_token' => bin2hex(random_bytes(16))]); // fresh token for retry
}

$token = (string) $session->get_var('poster_confirm_token');
$o     = $order_data;
$e     = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES); // escape-once helper

require_once 'includes/header.inc.php';
?>
<?php if (!empty($error)) { echo "<div class='alert alert-danger'>" . $e($error) . "</div>"; } ?>
<?php $rv_ready = (string) ($o['pickupReady'] ?? ''); $rv_tier = ucfirst((string) ($o['pickupTier'] ?? '')); ?>
<?php if ($rv_ready !== '') { ?>
<div class='review-breakout'><div class='alert alert-info' style='text-align:left; margin-bottom:1rem; border: clamp(2px, 0.16vw, 5px) solid #0a58ca;'><strong>Poster will be ready by:</strong> <?php echo $e($rv_ready); ?><?php if ($rv_tier !== '') { echo " <span class='text-muted'>(" . $e($rv_tier) . " pickup)</span>"; } ?></div></div>
<?php } ?>
<!-- Full-window two-panel layout (breaks out of the narrow page container). -->
<div class='split-layout review-breakout'>
<div class='split-details'>
<?php
$rv_comments = (string) ($o['userComments'] ?? '');
$rv_flat     = trim(preg_replace('/\s+/u', ' ', $rv_comments));
$rv_preview  = function_exists('mb_substr') ? mb_substr($rv_flat, 0, 20) : substr($rv_flat, 0, 20);
$rv_is_rush  = (($o['rushOrderName'] ?? '') === 'Yes');
?>
<table class='table table-bordered table-sm detail-table order-sections'>
<thead>
<tr><th colspan='2'>Review Your Order</th></tr>
<tr><td colspan='2'><em>Please review your order below, then click "Submit Order" to send your order.</em></td></tr>
<?php if ($o['rotated']) { ?>
<tr><td colspan='2'><em>Your width and length have been flipped to save paper and money.  This won't affect the size of your poster.</em></td></tr>
<?php } ?>
</thead>

<tbody>
<tr class='section-head'><th colspan='2'>Customer &amp; Billing</th></tr>
<tr><td>Full Name</td><td><?php echo $e($o['name']); ?></td></tr>
<tr><td>Email</td><td><?php echo $e($o['email']); ?></td></tr>
<tr><td>Additional Emails</td><td><?php echo $e($o['additional_emails']); ?></td></tr>
<tr><td>PI</td><td><?php echo $e($o['pi'] ?? ''); ?></td></tr>
<tr><td>CFOP</td><td><?php echo $e($o['cfop']); ?></td></tr>
<tr><td>Activity Code</td><td><?php echo $e($o['activityCode']); ?></td></tr>
<tr><td>Total Cost</td><td>$<?php echo $e($o['totalCost']); ?></td></tr>
</tbody>

<tbody>
<tr class='section-head'><th colspan='2'>Poster &amp; Print</th></tr>
<tr<?php echo $rv_is_rush ? " class='rush-row'" : ""; ?>><td>Rush Order</td><td><?php echo $rv_is_rush ? "<strong>Yes</strong>" : $e($o['rushOrderName']); ?></td></tr>
<tr><td>Poster File</td><td><?php echo $e($o['posterFileName']); ?></td></tr>
<tr><td>File Size</td><td><?php echo $e(functions::convert_bytes_to_megabytes($o['posterFileSize'])); ?>MB</td></tr>
<tr><td>Size</td><td><?php echo $e($o['width']); ?>'' &times; <?php echo $e($o['length']); ?>'' <span class='text-muted'>(width &times; length)</span></td></tr>
<tr><td>Paper Type</td><td><?php echo $e($o['paperTypeName']); ?></td></tr>
<tr><td>Finish Option</td><td><?php echo $e($o['finishOptionName']); ?></td></tr>
<tr><td>Poster Tube</td><td><?php echo $e($o['posterTubeName']); ?></td></tr>
</tbody>

<tbody>
<tr class='section-head'><th colspan='2'>Dates &amp; Details</th></tr>
<tr><td>Pick Up</td><td><?php echo $e(ucfirst($o['pickupTier'] ?? '')); ?><?php echo $rv_ready !== '' ? ', ready by ' . $e($rv_ready) : ''; ?></td></tr>
<tr><td>Event</td><td><?php echo $e($o['event'] ?? ''); ?></td></tr>
<tr><td>Comments</td><td><?php if ($rv_comments !== '') { ?>
	<div class='comment-toggle'>
		<button type='button' class='toggle-box' aria-expanded='false' aria-label='Show full comments'>&#9656;</button>
		<span class='comment-preview'><?php echo $e($rv_preview); ?>...</span>
		<span class='comment-full' hidden><?php echo nl2br($e($rv_comments)); ?></span>
	</div>
<?php } ?></td></tr>
</tbody>
</table>
<div class='review-actions'>
	<form method='post' action='review.php?session=<?php echo urlencode($_GET['session'] ?? ''); ?>'>
		<input type='hidden' name='token' value='<?php echo $e($token); ?>'>
		<a class='btn btn-secondary' role='button' id='reviewPrev' href='order.php?session=<?php echo urlencode($_GET['session'] ?? ''); ?>'>&laquo; Previous Page</a>
		<button class='btn btn-warning' type='submit' name='cancel'>Cancel Order</button>
		<button class='btn btn-primary' type='submit' name='confirm' id='reviewSubmit'>Submit Order</button>
	</form>
	<div id='reviewGuard' class='mt-2'></div>
</div>
</div>
<div class='split-preview'>
<?php
// Same layout as the admin order page: thumbnail beside the details, click
// for the full-size image in an in-page viewer (click outside / Esc closes).
$thumbPath    = poster::get_tmp_path() . '/' . basename($o['posterThumbFileTmpName'] ?? '');
$fullsizePath = poster::get_tmp_path() . '/fullsize_' . pathinfo(basename($o['posterFileTmpName']), PATHINFO_FILENAME) . '.jpg';
if (!empty($o['posterThumbFileTmpName']) && file_exists($thumbPath)) {
    // image.php serves the staged preview from the session (never a path).
    $sid     = urlencode($_GET['session'] ?? '');
    $thumbUrl = 'image.php?staged=1&size=thumb&session=' . $sid;
    $fullUrl  = file_exists($fullsizePath)
        ? 'image.php?staged=1&size=full&session=' . $sid
        : $thumbUrl;
	echo "<a href='" . $fullUrl . "' onclick=\"event.preventDefault(); document.getElementById('imageDialog').showModal();\">";
	echo "<img class='preview-image border rounded' src='" . $fullUrl . "' alt='Poster preview'></a>";
	echo "<div class='form-text'>Click to view full size</div>";
	echo "<dialog id='imageDialog' class='p-0 border-0 bg-transparent' style='max-width: 95vw; max-height: 95vh;'>";
	echo "<img src='" . $fullUrl . "' alt='Full size poster' style='display:block; max-width: 95vw; max-height: 95vh; object-fit: contain;'>";
	echo "</dialog>";
} else {
    echo "<div class='text-muted'>No preview available</div>";
}
?>
</div>
</div>
<style>
	/* Two-panel layout: order details | poster preview.
	   Each panel gets half the width (flex: 1 1 0). The details panel has a
	   minimum width; if the space can't fit both minimums, the preview wraps
	   below the details instead of squeezing them. */
	.split-layout { display: flex; flex-wrap: wrap; gap: 2rem; align-items: flex-start; }
	.split-details { flex: 1 1 0; min-width: min(520px, 100%); }
	/* Action buttons sit under the details column (left), not below the whole
	   layout, so the tall preview doesn't push them out of easy reach. */
	.review-actions { margin-top: 1.25rem; display: flex; gap: 0.5rem; flex-wrap: wrap; }
	.split-preview { flex: 1 1 0; min-width: min(300px, 100%); text-align: center; position: sticky; top: 80px; }
	.split-preview img.preview-thumb { max-width: 100%; max-height: 80vh; width: auto; display: inline-block; }
	/* Details tables: fixed layout so long unbroken text (e.g. a pasted URL
	   or "qqqq...") wraps inside its cell instead of widening the table. */
	.detail-table { table-layout: fixed; width: 100%; }
	.detail-table td { overflow-wrap: anywhere; word-break: break-word; }
	.detail-table td:first-child { width: 9.5rem; }
	/* Comments: a small boxed arrow plus a 20-character preview. Clicking the
	   arrow (or the preview) swaps the preview for the full text in place;
	   the arrow stays put so it can be clicked again to collapse. */
	.comment-toggle { display: flex; align-items: flex-start; gap: 0.4rem; }
	.comment-toggle .toggle-box { flex: none; border: 1px solid #adb5bd; border-radius: 3px; background: #f8f9fa;
		font-size: 0.7rem; line-height: 1; padding: 3px 5px; margin-top: 0.25rem; cursor: pointer; color: #212529; }
	.comment-toggle .toggle-box:hover { background: #e9ecef; }
	.comment-toggle .comment-preview { cursor: pointer; }
	/* Preview image: use the large rendering and let it fill its panel. */
	.split-preview img.preview-image { width: 100%; height: auto; max-height: 85vh; object-fit: contain; display: block; }
	.order-sections tbody + tbody { border-top: 3px solid #adb5bd; }
	.order-sections tr.section-head th { background: #e9ecef; font-size: 0.85rem;
		text-transform: uppercase; letter-spacing: 0.04em; color: #495057; padding-top: 0.4rem; }
	.order-sections tr.rush-row td { background: #f8d7da; }
	dialog::backdrop { background: rgba(0, 0, 0, 0.6); }
	/* Use the whole window width with a comfortable left margin. */
	.review-breakout { width: 100vw; margin-left: calc(50% - 50vw); padding: 0 2.5rem; }
	body { overflow-x: hidden; }
</style>
<script>
// Close any dialog when clicking outside its content (on the dimmed backdrop).
document.querySelectorAll('dialog').forEach(function (d) {
	d.addEventListener('click', function (e) { if (e.target === d) { d.close(); } });
});
</script>
<script>
document.querySelectorAll('.comment-toggle').forEach(function (t) {
	var box = t.querySelector('.toggle-box'), preview = t.querySelector('.comment-preview'), full = t.querySelector('.comment-full');
	function toggle() {
		var opening = full.hidden;
		full.hidden = !opening;
		preview.hidden = opening;
		box.textContent = opening ? '\u25BE' : '\u25B8';
		box.setAttribute('aria-expanded', opening ? 'true' : 'false');
	}
	box.addEventListener('click', toggle);
	preview.addEventListener('click', toggle);
});
</script>

<script>
// Live no-service guard: a closure added while this review page is open makes
// the staged pickup date unavailable. Gray Submit, warn, and route the user
// back to re-pick - checked both on a poll and at submit time. (A confirm that
// still slips through completes by design; the admin is warned via the overlap
// modal.)
(function () {
	var REVIEW_DATE = <?php echo json_encode((string) ($o['pickupDate'] ?? '')); ?>;
	var SID = <?php echo json_encode((string) ($_GET['session'] ?? '')); ?>;
	if (!REVIEW_DATE) { return; }
	var btn = document.getElementById('reviewSubmit');
	var prev = document.getElementById('reviewPrev');
	var guard = document.getElementById('reviewGuard');
	var form = btn ? btn.closest('form') : null;
	var baseHref = prev ? prev.getAttribute('href') : '';
	var blocked = false, bypass = false;
	function setBlocked(b) {
		blocked = b;
		if (btn) { btn.disabled = b; }
		if (prev) { prev.setAttribute('href', baseHref + (b ? ((baseHref.indexOf('?') >= 0 ? '&' : '?') + 'reselect=1') : '')); }
		if (guard) { guard.innerHTML = b
			? "<div class='alert alert-warning mb-0'>Warning: your selected pickup date is no longer available. Please return to the previous page to review changes.</div>"
			: ''; }
	}
	function check(cb) {
		var fd = new FormData();
		fd.append('action', 'noservice');
		fd.append('session', SID);
		fetch('api.php', { method: 'POST', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (r) {
				if (r && r.success && Array.isArray(r.dates)) { setBlocked(r.dates.indexOf(REVIEW_DATE) >= 0); }
				if (cb) { cb(); }
			})
			.catch(function () { if (cb) { cb(); } });
	}
	// Re-check at submit time, not only on the poll: a closure added moments
	// before the click must not let a now-unavailable date through.
	if (form) {
		form.addEventListener('submit', function (ev) {
			if (bypass) { return; }                               // our own re-submit
			var who = ev.submitter || document.activeElement;
			if (who !== btn) { return; }                          // only guard Submit Order
			ev.preventDefault();
			check(function () {
				if (blocked) { if (guard) { guard.scrollIntoView({ behavior: 'smooth', block: 'center' }); } return; }
				bypass = true;
				if (form.requestSubmit) { form.requestSubmit(btn); }
				else { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'confirm'; h.value = '1'; form.appendChild(h); form.submit(); }
			});
		});
	}
	check();
	setInterval(check, 60000);
})();
</script>

<?php require_once 'includes/footer.inc.php'; ?>
