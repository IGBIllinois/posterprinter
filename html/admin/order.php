<?php
require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';


if ((isset($_GET['order_id'])) && is_numeric($_GET['order_id'])) {
	$order_id = $_GET['order_id'];

	$order = new order($db,$order_id);
}
else {
	exit;
}
// Where to go after an order is closed (Completed/Cancel): back to the page
// the admin came from. Only known pages are allowed (no open redirect).
$from = $_GET['from'] ?? '';
if ($from === 'billing') {
	$return_url = 'billing.php?month=' . (int) ($_GET['month'] ?? date('m')) . '&year=' . (int) ($_GET['year'] ?? date('Y'));
	$self_query = 'order_id=' . (int) $order_id . '&from=billing&month=' . (int) ($_GET['month'] ?? date('m')) . '&year=' . (int) ($_GET['year'] ?? date('Y'));
} else {
	$return_url = 'index.php';
	$self_query = 'order_id=' . (int) $order_id;
}

if (isset($_POST['addComment'])) {
	csrf_check($session);
	$comment_text = trim((string) ($_POST['comment_text'] ?? ''));
	if ($comment_text !== '') {
		$order->add_comment($comment_text, $session->get_var('username'));
		$log->send_log("Order " . (int) $order_id . " comment added by " . $session->get_var('username'));
	}
	header("Location: " . $_SERVER['PHP_SELF'] . "?" . $self_query);
	exit;
}

if (isset($_POST['changeStatus'])) {
	csrf_check($session);
	
	//updates the order to the new status. A comment is optional and only
	//recorded when the Comments box in the dialog was used.
	$old_status = $order->get_status();
	$status_comment = isset($_POST['status_comment']) ? $_POST['status_comment'] : '';
	$result = $order->set_status($_POST['status'], $session->get_var('username'), $status_comment);
	$log->send_log("Order " . (int) $order_id . " status changed from '" . $old_status . "' to '" . $_POST['status']
		. "' by " . $session->get_var('username'));
	
	$message = "<div class='alert alert-success' role='alert'>" . $result['MESSAGE'] . "</div>";
	//if status is set to "Complete", then it will email the user saying to come pick up the poster
	if ($_POST['status'] == order::STATUS['COMPLETED']) {
					
		// A mail failure must not hide the status change (already saved).
		try {
			$order->mailUserOrderComplete();
		} catch (\Throwable $mailError) {
			error_log('poster admin/order.php: COMPLETED email failed for order ' . $order_id . ': ' . $mailError->getMessage());
			$log->send_log("Order " . (int) $order_id . ": 'poster completed' email failed: " . $mailError->getMessage(), \IGBIllinois\log::ERROR);
		}
		header("Location: " . $return_url);
		exit;
	}
	//else if status is set to "Cancel"
	elseif ($_POST['status'] == order::STATUS['CANCEL']) { header("Location: " . $return_url); exit; }
	
}
//get last day of previous month
$startDate = date('Y/m',strtotime('-1 month')) . "/01";
$previous_date = strtotime('-1 second', strtotime($startDate));

if (strtotime($order->get_time_created()) < $previous_date) {
	$status_html = htmlspecialchars($order->get_status(), ENT_QUOTES);
	$status_dialog_html = "";
	$edit_order_html = "";
}
else {
	// Status shows as plain text with a Change button on the right.
	// The button opens a small dialog listing the statuses; picking one and
	// saving posts the same 'status' + 'changeStatus' fields as before.
	$current_status = $order->get_status();
	$status_html  = "<div class='d-flex align-items-center justify-content-between'>";
	$status_html .= "<span>" . htmlspecialchars($current_status, ENT_QUOTES) . "</span>";
	$status_html .= "<button type='button' class='btn btn-primary btn-sm header-btn' onclick=\"document.getElementById('statusDialog').showModal()\">Change</button>";
	$status_html .= "</div>";

	$status_dialog_html  = "<dialog id='statusDialog' class='border rounded shadow p-0' style='width: 540px; max-width: 95vw; font-size: 1.25rem;'>";
	$status_dialog_html .= "<form class='p-4' action='" . htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES) . "?" . htmlspecialchars($self_query, ENT_QUOTES) . "' method='post'>";
	$status_dialog_html .= csrf_field($session);
	$status_dialog_html .= "<h5 class='mb-4'>Change status of order #" . (int) $order_id . "</h5>";
	foreach (order::get_all_statuses() as $possible_status) {
		$safe   = htmlspecialchars($possible_status, ENT_QUOTES);
		$id     = 'status_' . preg_replace('/[^a-z0-9]/i', '', $possible_status);
		$status_dialog_html .= "<div class='form-check mb-2'>";
		$status_dialog_html .= "<input class='form-check-input' type='radio' name='status' id='" . $id . "' value='" . $safe . "'"
		                     . ($possible_status == $current_status ? " checked" : "") . ">";
		$status_dialog_html .= "<label class='form-check-label' for='" . $id . "'>" . $safe . "</label>";
		$status_dialog_html .= "</div>";
	}
	// Optional comment tied to this status change. The checkbox sits below the
	// status bubbles (same .form-check styling) and reveals a text field.
	$status_dialog_html .= "<div class='form-check mb-2 mt-3'>";
	$status_dialog_html .= "<input class='form-check-input' type='checkbox' id='statusCommentChk' "
		. "onchange=\"var w=document.getElementById('statusCommentWrap'); w.style.display=this.checked?'':'none'; if(!this.checked){document.getElementById('statusCommentText').value='';}\">";
	$status_dialog_html .= "<label class='form-check-label' for='statusCommentChk'>Comments</label>";
	$status_dialog_html .= "</div>";
	$status_dialog_html .= "<div id='statusCommentWrap' class='mb-2' style='display:none'>";
	$status_dialog_html .= "<textarea class='form-control' id='statusCommentText' name='status_comment' rows='3' maxlength='500' placeholder='Optional comment for this status change'></textarea>";
	$status_dialog_html .= "</div>";
	// Cancel and Save: equal width, with open space between them.
	$status_dialog_html .= "<div class='d-flex justify-content-around mt-4'>";
	$status_dialog_html .= "<button type='button' class='btn btn-secondary' style='width: 38%;' onclick=\"this.closest('dialog').close()\">Cancel</button>";
	$status_dialog_html .= "<input type='submit' class='btn btn-primary' style='width: 38%;' name='changeStatus' value='Save'>";
	$status_dialog_html .= "</div></form></dialog>";

	// Small button that sits in the table header (right side).
	$edit_order_html = "<a class='btn btn-primary btn-sm header-btn' href='editOrder.php?order_id=" . (int) $order->get_order_id() . "'>Edit Order</a>";
}

$file_link = "<a href='download.php?orderId=" . $order->get_order_id() . "'>" . $order->get_filename() . "</a>";

require_once 'includes/header.inc.php';

?>
<div class='split-layout'>
<div class='split-details'>
<?php
// PI, Event and Requested pickup are stored as labeled lines at the top of
// the comments (no DB columns yet). Pull each out into its own row so staff
// always see them, even with the comments collapsed. Display only; the
// stored comments are not changed. Older orders without these lines show blank.
$labeled = ['PI' => '', 'Event' => '', 'Requested pickup' => '', 'Pickup type' => '', 'Ready by' => ''];
foreach (array_keys($labeled) as $label) {
	if (preg_match('/^' . preg_quote($label, '/') . ': (.+)$/m', (string) $order->get_comments(), $m)) {
		$labeled[$label] = trim($m[1]);
	}
}
$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$is_rush = ($order->get_rush_order_name() === 'Yes');
?>
<table class='table table-bordered table-sm detail-table order-sections'>
<thead>
<tr class='section-head'><th colspan='2'>
	<div class='d-flex align-items-center justify-content-between'>
		<span>Order #<?php echo (int) $order->get_order_id(); ?></span>
		<?php echo $edit_order_html; ?>
	</div>
</th></tr>
</thead>

<tbody>
<tr class='status-row'><td class='text-end'>Status</td><td><?php echo $status_html; ?></td></tr>
</tbody>

<tbody>
<tr class='section-head'><th colspan='2'>Customer &amp; Billing</th></tr>
<tr><td class='text-end'>Full Name</td><td><?php echo $h($order->get_name()); ?></td></tr>
<tr><td class='text-end'>Email</td><td><?php echo $h($order->get_email()); ?></td></tr>
<tr><td class='text-end'>Additional Emails</td><td><?php echo $h($order->get_cc_emails()); ?></td></tr>
<tr><td class='text-end'>PI</td><td><?php echo $h($labeled['PI']); ?></td></tr>
<tr><td class='text-end'>CFOP</td><td><?php echo $h($order->get_cfop()); ?></td></tr>
<tr><td class='text-end'>Activity Code</td><td><?php echo $h($order->get_activity_code()); ?></td></tr>
<tr><td class='text-end'>Total Cost</td><td>$<?php echo $h($order->get_total_cost()); ?></td></tr>
</tbody>

<tbody>
<tr class='section-head'><th colspan='2'>Poster &amp; Print</th></tr>
<tr<?php echo $is_rush ? " class='rush-row'" : ""; ?>><td class='text-end'>Rush Order</td><td><?php echo $is_rush ? "<strong>Yes</strong>" : $h($order->get_rush_order_name()); ?></td></tr>
<tr><td class='text-end'>File</td><td><?php echo $file_link; ?></td></tr>
<tr><td class='text-end'>File Size</td><td><?php echo $h($order->get_filesize()); ?>MB</td></tr>
<tr><td class='text-end'>Size</td><td><?php echo $h($order->get_width()); ?>'' &times; <?php echo $h($order->get_length()); ?>'' <span class='text-muted'>(width &times; length)</span></td></tr>
<tr><td class='text-end'>Paper Type</td><td><?php echo $h($order->get_paper_type_name()); ?></td></tr>
<tr><td class='text-end'>Finish Option</td><td><?php echo $h($order->get_finish_option_name()); ?></td></tr>
<tr><td class='text-end'>Poster Tube</td><td><?php echo $h($order->get_poster_tube_name()); ?></td></tr>
</tbody>

<tbody>
<tr class='section-head'><th colspan='2'>Dates &amp; Details</th></tr>
<tr><td class='text-end'>Submitted</td><td><?php echo $h(functions::pretty_datetime($order->get_time_created(), true)); ?></td></tr>
<tr><td class='text-end'>Status Updated</td><td><?php echo $h(functions::pretty_datetime($order->get_status_updated(), true)); ?></td></tr>
<tr><td class='text-end'>Requested Pickup</td><td><?php echo $h(functions::pretty_datetime($labeled['Requested pickup'], false)); if ($labeled['Pickup type'] !== '') { echo " <span class='text-muted'>(" . $h($labeled['Pickup type']) . ")</span>"; } ?></td></tr>
<tr><td class='text-end'>Ready By</td><td><?php echo $h($labeled['Ready by']); ?></td></tr>
<tr><td class='text-end'>Event</td><td><?php echo $h($labeled['Event']); ?></td></tr>
<?php
// The customer's own comments: everything except the PI / Event /
// Requested pickup lines, which already have their own rows above.
$customer_comments = trim(preg_replace('/^(PI|Event|Requested pickup|Pickup type|Ready by): .*$\R?/m', '', (string) $order->get_comments()));
?>
<tr><td class='text-end'>Comments</td><td><?php if ($customer_comments !== '') {
	// Preview: first 20 characters, then "...". Click to expand the full text.
	$flat    = trim(preg_replace('/\s+/u', ' ', $customer_comments));
	$preview = function_exists('mb_substr') ? mb_substr($flat, 0, 20) : substr($flat, 0, 20);
	$full    = nl2br(wordwrap(htmlspecialchars($customer_comments, ENT_QUOTES), 80, "\n", true));
?>
	<div class='comment-toggle'>
		<button type='button' class='toggle-box' aria-expanded='false' aria-label='Show full comments'>&#9656;</button>
		<span class='comment-preview'><?php echo htmlspecialchars($preview, ENT_QUOTES); ?>...</span>
		<span class='comment-full' hidden><?php echo $full; ?></span>
	</div>
<?php } ?></td></tr>
</tbody>

<tbody>
<tr class='section-head'><th colspan='2'>
	<div class='d-flex align-items-center justify-content-between'>
		<span><button type='button' class='cu-collapse' id='cuCollapse' aria-expanded='false' title='Show all updates'>&#9656;</button> Comments &amp; Updates</span>
		<button type='button' class='btn btn-primary btn-sm header-btn' id='cuAddBtn'>Add comment</button>
	</div>
</th></tr>
<tr id='cuBodyRow'><td colspan='2'>
<?php
$cu_entries = array_reverse($order->get_status_log()); // newest first
?>
	<div class='cu-wrap'>
		<form method='post' action='<?php echo $h($_SERVER['PHP_SELF']) . '?' . $h($self_query); ?>' id='cuAddForm' class='cu-add' style='display:none'>
			<?php echo csrf_field($session); ?>
			<input type='hidden' name='addComment' value='1'>
			<textarea class='form-control mb-2' name='comment_text' rows='3' maxlength='500' placeholder='Add a comment' required></textarea>
			<button type='submit' class='btn btn-primary btn-sm'>Save comment</button>
			<button type='button' class='btn btn-secondary btn-sm' id='cuCancelBtn'>Cancel</button>
		</form>
		<div class='cu-list cu-collapsed' id='cuList'>
<?php
$cu_count = 0;
foreach ($cu_entries as $e) {
	$when = $h(functions::pretty_datetime($e['t'] ?? '', true));
	$who  = $h($e['u'] ?? '');
	$kind = $e['k'] ?? 'note';
	echo "<div class='cu-entry'>";
	if ($kind === 'status') {
		echo "<div class='cu-meta'>" . $when . ($who !== '' ? " &middot; " . $who : "")
			. " &mdash; status <span class='cu-badge'>" . $h($e['f'] ?? '') . " &rarr; " . $h($e['s'] ?? '') . "</span></div>";
	} else {
		echo "<div class='cu-meta'>" . $when . ($who !== '' ? " &middot; " . $who : "") . " &mdash; comment</div>";
	}
	if (isset($e['c']) && $e['c'] !== '') {
		echo "<div class='cu-text'>" . nl2br($h($e['c'])) . "</div>";
	}
	echo "</div>";
	$cu_count++;
}
// Baseline: the order's submission is the first status-updated point.
echo "<div class='cu-entry'><div class='cu-meta'>" . $h(functions::pretty_datetime($order->get_time_created(), true)) . " &mdash; order submitted</div></div>";
$cu_total = $cu_count + 1;
?>
		</div>
<?php if ($cu_total > 1) { ?>
		<div class='mt-2'><button type='button' id='cuToggle' class='btn btn-outline-secondary btn-sm'>Show <?php echo ($cu_total - 1); ?> more</button></div>
<?php } ?>
	</div>
</td></tr>
</tbody>
</table>
</div>
<div class='split-preview'>
<?php if (file_exists($order->get_thumbnail())) {
	// Thumbnail beside the details on wide screens; stacks below on narrow ones.
	// Clicking opens the full-size image in an in-page viewer (closes on a
	// click outside the image or Esc). The link still works for middle-click
	// / open in new tab.
	$fullsize_url = "image.php?order_id=" . (int) $order->get_order_id() . "&size=full";
	echo "<a href='" . $fullsize_url . "' onclick=\"event.preventDefault(); document.getElementById('imageDialog').showModal();\">";
	$panel_src = file_exists($order->get_fullsize()) ? $fullsize_url : 'image.php?order_id=' . (int) $order->get_order_id() . '&size=thumb';
	echo "<img class='preview-image border rounded' src='" . $panel_src . "' alt='Poster preview'></a>";
	echo "<div class='form-text'>Click to view full size</div>";
	echo "<dialog id='imageDialog' class='p-0 border-0 bg-transparent' style='max-width: 95vw; max-height: 95vh;'>";
	echo "<img src='" . $fullsize_url . "' alt='Full size poster' style='display:block; max-width: 95vw; max-height: 95vh; object-fit: contain;'>";
	echo "</dialog>";
} else {
	echo "<div class='text-muted'>No preview available</div>";
}
?>
</div>
</div>
<?php echo $status_dialog_html; ?>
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
<style>
	/* Two-panel layout: order details | poster preview.
	   Each panel gets half the width (flex: 1 1 0). The details panel has a
	   minimum width; if the space can't fit both minimums, the preview wraps
	   below the details instead of squeezing them. */
	.split-layout { display: flex; flex-wrap: wrap; gap: 2rem; align-items: flex-start; }
	.split-details { flex: 1 1 0; min-width: min(420px, 100%); }
	.split-preview { flex: 1 1 0; min-width: min(300px, 100%); text-align: center; position: sticky; top: 80px; }
	.split-preview img.preview-thumb { max-width: 100%; max-height: 80vh; width: auto; display: inline-block; }
	/* Details tables: fixed layout so long unbroken text (e.g. a pasted URL
	   or "qqqq...") wraps inside its cell instead of widening the table. */
	.detail-table { table-layout: fixed; width: 100%; }
	.detail-table td { overflow-wrap: anywhere; word-break: break-word; }
	.detail-table td:first-child { width: 9.5rem; }
	dialog::backdrop { background: rgba(0, 0, 0, 0.6); }
	/* Sections: a shaded heading row per group and a heavier line between groups. */
	.order-sections tbody + tbody { border-top: 3px solid #adb5bd; }
	.order-sections tr.section-head th { background: #e9ecef; font-size: 0.85rem;
		text-transform: uppercase; letter-spacing: 0.04em; color: #495057; padding-top: 0.4rem; }
	.order-sections tr.status-row td { background: #f8f9fa; font-weight: 500; }
	/* Header/status buttons: same size, normal (not uppercase) text. */
	.header-btn { width: 6.5rem; text-transform: none; letter-spacing: normal; font-size: 0.875rem; }
	.order-sections tr.rush-row td { background: #f8d7da; }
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
	/* Comments & Updates log: newest first, each entry in a soft card. */
	.cu-wrap { font-size: 0.95rem; }
	.cu-add { margin-bottom: 0.75rem; }
	.cu-list { display: flex; flex-direction: column; gap: 0.5rem; }
	.cu-entry { padding: 0.4rem 0.6rem; background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 0.4rem; }
	.cu-meta { font-size: 0.8rem; color: #6c757d; }
	.cu-badge { display: inline-block; font-size: 0.78rem; padding: 0.05rem 0.4rem; border-radius: 0.3rem; background: #e7f1ff; color: #0a58ca; }
	.cu-text { margin-top: 0.2rem; white-space: pre-wrap; overflow-wrap: anywhere; }
	.cu-collapse { border: none; background: transparent; font-size: 0.9rem; line-height: 1; cursor: pointer; color: #495057; padding: 0 0.15rem 0 0; }
	.cu-text.cu-clamp { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
	.cu-entry.cu-long { background: #e7f1ff; border-color: #cfe2ff; }
	#cuList.cu-collapsed .cu-entry:not(:first-child) { display: none; }

</style>
<script>
// Close any dialog when clicking outside its content (on the dimmed backdrop).
document.querySelectorAll('dialog').forEach(function (d) {
	d.addEventListener('click', function (e) { if (e.target === d) { d.close(); } });
});
(function () {
	var btn = document.getElementById('cuAddBtn'), form = document.getElementById('cuAddForm'),
	    cancel = document.getElementById('cuCancelBtn'),
	    collapse = document.getElementById('cuCollapse'), toggle = document.getElementById('cuToggle'),
	    list = document.getElementById('cuList');
	if (btn && form) {
		btn.addEventListener('click', function () { form.style.display = ''; });
		if (cancel) { cancel.addEventListener('click', function () { form.style.display = 'none'; }); }
	}
	// The list shows only the newest entry by default; the header caret and the
	// "Show N more / Show less" button expand it to the full history.
	var moreLabel = toggle ? toggle.textContent : '';
	function setExpanded(expanded) {
		if (!list) { return; }
		list.classList.toggle('cu-collapsed', !expanded);
		if (collapse) { collapse.setAttribute('aria-expanded', expanded ? 'true' : 'false'); collapse.innerHTML = expanded ? '\u25BE' : '\u25B8'; }
		if (toggle) { toggle.textContent = expanded ? 'Show less' : moreLabel; }
		if (expanded) { processClamp(); }
	}
	if (collapse && list) {
		collapse.addEventListener('click', function () { setExpanded(list.classList.contains('cu-collapsed')); });
	}
	if (toggle && list) {
		toggle.addEventListener('click', function () { setExpanded(list.classList.contains('cu-collapsed')); });
	}
	// Long comments: clamp to 2 lines (auto "..."), highlight the entry while
	// collapsed, click the text to expand/collapse. Hidden rows are processed
	// once revealed.
	function processClamp() {
		Array.prototype.forEach.call(document.querySelectorAll('#cuList .cu-text'), function (el) {
			if (el.getAttribute('data-cuproc') || el.offsetParent === null) { return; }
			el.setAttribute('data-cuproc', '1');
			el.classList.add('cu-clamp');
			if (el.scrollHeight - el.clientHeight > 2) {
				var entry = el.closest('.cu-entry');
				entry.classList.add('cu-long');
				el.style.cursor = 'pointer';
				el.title = 'Click to expand';
				el.addEventListener('click', function () {
					var clamped = el.classList.toggle('cu-clamp');
					entry.classList.toggle('cu-long', clamped);
				});
			} else {
				el.classList.remove('cu-clamp');
			}
		});
	}
	processClamp();
})();
</script>
<br>
<?php if (isset($message)) { echo $message; } ?>
<?php require_once '../includes/footer.inc.php'; ?>
