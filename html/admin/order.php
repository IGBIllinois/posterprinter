<?php
//////////////////////////////////////////////////////
//
//  Poster Printer - order.php
//  Single order form. Replaces step1.php + step2.php.
//
//  Flow: upload file -> dimensions detected server-side
//  (PDF/JPG/PNG/TIFF via Imagick, PPTX via slide size) ->
//  user checks the confirm box -> paper/finish options load
//  -> submit -> review.php
//
//  Dimensions are NEVER user-editable. Files whose
//  dimensions cannot be read are rejected at upload.
//
//  If a staged order exists in the session (user clicked
//  "Previous Page" on review.php), the form is prefilled.
//
//////////////////////////////////////////////////////

require_once 'includes/main.inc.php';
require_once 'includes/session.inc.php';

if (isset($_POST['cancel'])) {
    $up = $session->get_var('poster_upload');
    if (!empty($up['tmpName'])) {
        @unlink(poster::get_tmp_path() . '/' . basename($up['tmpName']));
    }
    $session->destroy_session();
    header('Location: index.php');
    exit;
}

$session_id = htmlspecialchars($_GET['session'] ?? '', ENT_QUOTES);

// Prefill support: returning from review.php with a staged order.
$staged  = $session->get_var('poster_order');
$upload  = $session->get_var('poster_upload');
$prefill = 'null';
if ($staged && $upload && !empty($upload['width'])) {
    $prefill = json_encode([
        'fileName'          => $upload['origName'],
        'width'             => $upload['width'],   // pre-rotation, as detected
        'length'            => $upload['height'],
        'paperTypesId'      => $staged['paperTypesId'],
        'finishOptionsId'   => $staged['finishOptionsId'],
        'posterTube'        => $staged['posterTube'],
        'pickupDate'        => $staged['pickupDate'],
        'pickupTier'        => $staged['pickupTier'] ?? 'standard',
        'name'              => $staged['name'],
        'email'             => $staged['email'],
        'additional_emails' => $staged['additional_emails'],
        'activityCode'      => $staged['activityCode'],
        'comments'          => $staged['userComments'] ?? '',
        'pi'                => $staged['pi'] ?? '',
        'event'             => $staged['event'] ?? '',
        'cfop'              => explode('-', $staged['cfop']),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: 'null';
}

require_once 'includes/header.inc.php';
?>
<form action='' method='post' id='posterInfo' enctype='multipart/form-data'>
<fieldset id='poster_field'>
<div class='row'>
	<table class='table table-bordered table-sm'>
		<thead>
		<tr><th colspan='2'>Poster File</th></tr>
		</thead>
		<tr>
			<td class='text-end' style='vertical-align:middle; width:25%;'>File</td>
			<td>
				<!-- The native file input is hidden; the Browse button opens it. -->
				<input class='d-none' type='file' name='posterFile' id='posterFile'>
				<div class='d-flex align-items-center justify-content-between'>
					<span id='currentFile' class='text-muted'>No file selected</span>
					<button type='button' class='btn btn-outline-secondary btn-sm' id='browseFile'>Browse...</button>
				</div>
				<div class='progress mt-2' style='height: 24px; display:none;' id='uploadProgressWrap'>
					<div id='uploadProgress' class='progress-bar progress-bar-striped progress-bar-animated'
						role='progressbar' aria-valuenow='0' aria-valuemin='0' aria-valuemax='100'></div>
				</div>
			</td>
		</tr>
		<tr id='dimensionsRow' style='display:none;'>
			<td class='text-end' style='vertical-align:middle;'>Dimensions</td>
			<td>
				<div class='row align-items-end'>
					<div class='col-md-3'>
						<label for='width' class='form-label'>Width (in)</label>
						<input type='text' class='form-control' id='width' readonly style='background-color:#f0f0f0;'>
					</div>
					<div class='col-md-3'>
						<label for='length' class='form-label'>Length (in)</label>
						<input type='text' class='form-control' id='length' readonly style='background-color:#f0f0f0;'>
					</div>
					<div class='col-md-6'>
						<span id='dimensionStatus' class='fst-italic' style='color:#666;'></span>
					</div>
				</div>
				<div class='mt-2'>
					<input type='checkbox' id='dimensionsConfirmed' value='1' style='margin: 0 0.4rem 0 0; vertical-align: middle; width: 1.1rem; height: 1.1rem; cursor: pointer;'>
					<label for='dimensionsConfirmed' style='cursor: pointer; vertical-align: middle;'>
						<strong>I confirm these dimensions are correct for my poster.</strong>
					</label>
				</div>
			</td>
		</tr>
	</table>
</div>

<div id='optionsSection' style='display:none;'>
<div class='row'>
	<table class='table table-bordered table-sm table-hover'>
		<thead>
		<tr><th colspan='4'>Paper Types</th></tr>
		<tr><th class='text-end'>$ / inch</th><th>Paper Type</th><th>Max Width</th><th></th></tr>
		</thead>
		<tbody id='paperTypesBody'></tbody>
		<tbody id='finishHeader' style='display:none;'>
		<tr><th colspan='4' class='table-light'>Finish Options</th></tr>
		</tbody>
		<tbody id='finishOptionsBody' style='display:none;'></tbody>
		<tbody>
		<tr><th colspan='4' class='table-light'>Other Options</th></tr>
		<tr>
			<td class='align-middle' style='width: 9rem;'>Poster Tube</td>
			<td class='align-middle' id='posterTubeCost'></td>
			<td></td>
			<td class='text-center align-middle' style='width: 8rem;'><input type='checkbox' id='posterTube' name='posterTube' value='1'
				style='margin: 0; vertical-align: middle; width: 1.1rem; height: 1.1rem; cursor: pointer;'></td>
		</tr>
		<tr id='rushOrderRow' style='display:none;'>
			<td class='align-middle'>Rush Order</td>
			<td class='align-middle' id='rushOrderCost'></td>
			<td></td>
			<td class='text-center align-middle'><input type='checkbox' checked disabled
				style='margin: 0; vertical-align: middle; width: 1.1rem; height: 1.1rem;'></td>
		</tr>
		</tbody>
	</table>
</div>
<div class='row'>
	<table class='table table-bordered table-sm'>
		<thead>
		<tr><th>Pick-up</th></tr>
		<tr><td><em>Choose a pickup option. Pickup hours are Mon&ndash;Fri, 8am&ndash;4:30pm, excluding weekends and holidays.</em></td></tr>
		</thead>
		<tbody>
		<tr>
			<td class='align-middle'>
				<div class='pickup-grid'>
					<div class='pickup-opt' data-tier='rush' tabindex='0' role='button' aria-pressed='false'>
						<div class='pickup-head'>Rush</div>
						<div class='pickup-body'>
							<div class='pickup-ready' id='rushReady'>&mdash;</div>
							<div class='pickup-sub pickup-fee'>Rush fee applies</div>
						</div>
					</div>
					<div class='pickup-opt' data-tier='standard' tabindex='0' role='button' aria-pressed='false'>
						<div class='pickup-head'>Standard</div>
						<div class='pickup-body'>
							<div class='pickup-ready' id='standardReady'>&mdash;</div>
							<div class='pickup-sub'>No rush fee</div>
						</div>
					</div>
					<div class='pickup-opt' data-tier='scheduled' tabindex='0' role='button' aria-pressed='false'>
						<div class='pickup-head'>Scheduled</div>
						<div class='pickup-body'>
							<div class='pickup-date-box'>
								<input type='text' class='form-control form-control-sm' id='pickupDate' name='pickupDate'
									readonly placeholder='Pick a day' autocomplete='off'>
								<span class='pickup-cal-icon' aria-hidden='true'>&#128197;</span>
							</div>
							<div class='pickup-ready' id='scheduledReady'></div>
						</div>
					</div>
				</div>
				<input type='hidden' name='pickupTier' id='pickupTier' value='standard'>
			</td>
		</tr>
		<tr id='pickupNotesRow' style='display:none;'>
			<td>
				<div id='pickupGuard' style='display:none'></div>
				<div id='pickupWarning' style='display:none'></div>
			</td>
		</tr>
		</tbody>
	</table>
</div>
</div>

<div class='row'>
	<table class='table table-bordered table-sm'>
		<thead>
		<tr><th colspan='2'>Required Information</th></tr>
		<tr><td colspan='2'><em>Please fill in the following information.</em></td></tr>
		</thead>
		<tr>
			<td class='text-end' style='vertical-align:middle; width:25%;'>Full Name</td>
			<td><input class='form-control' type='text' name='name' id='name' maxlength='50'></td>
		</tr>
		<tr>
			<td class='text-end' style='vertical-align:middle;'>Email</td>
			<td><input class='form-control' type='text' name='email' id='email' maxlength='30'></td>
		</tr>
		<tr>
			<td class='text-end' style='vertical-align:middle;'>Additional Emails</td>
			<td><input class='form-control' type='text' name='additional_emails' id='additional_emails' maxlength='255'></td>
		</tr>
		<tr>
			<td class='text-end' style='vertical-align:middle;'>CFOP Number</td>
			<td>
				<div class='row'>
				<div class='col-md-2'><input type='text' name='cfop1' id='cfop1' maxlength='1' class='form-control cfop'></div> -
				<div class='col-md-3'><input type='text' name='cfop2' id='cfop2' maxlength='6' class='form-control cfop'></div> -
				<div class='col-md-3'><input type='text' name='cfop3' id='cfop3' maxlength='6' class='form-control cfop'></div> -
				<div class='col-md-3'><input type='text' name='cfop4' id='cfop4' maxlength='6' class='form-control cfop'></div>
				</div>
			</td>
		</tr>
		<tr>
			<td class='text-end' style='vertical-align:middle;'>Activity Code (optional)</td>
			<td><div class='row'><div class='col-md-3'><input type='text' class='form-control' name='activityCode' id='activityCode' maxlength='6'></div></div></td>
		</tr>
		<tr>
			<td class='text-end' style='vertical-align:middle;'>PI (optional)</td>
			<td><input class='form-control' type='text' name='pi' id='pi' maxlength='100'></td>
		</tr>
		<tr>
			<td class='text-end' style='vertical-align:middle;'>Event (optional)</td>
			<td><input class='form-control' type='text' name='event' id='event' maxlength='100' placeholder='Conference or event this poster is for'></td>
		</tr>
		<tr>
			<td class='text-end'>Comments</td>
			<td><textarea class='form-control' id='comments' name='comments' rows='3' maxlength='300'></textarea>
			<div class='form-text text-end'><span id='commentsCount'>0</span> / 300</div></td>
		</tr>
	</table>
</div>
<p></p>
<div class='row'>
	<div class='mx-auto btn-toolbar'>
		<button class='btn btn-warning' type='submit' name='cancel' id='cancel' formnovalidate>Cancel Order</button>&nbsp;
		<button class='btn btn-primary' type='button' id='submitOrder'>Next</button>
	</div>
</div>
</fieldset>
</form>
<p class='text-center text-muted mt-3'>Have questions? Reach out to <a href='mailto:help@igb.illinois.edu'>help@igb.illinois.edu</a></p>
<div id='message'></div>
<style>
	/* Pickup grid: three selectable columns (Rush / Standard / Scheduled). */
	.pickup-grid { display: flex; gap: 0.75rem; }
	.pickup-opt { flex: 1 1 0; border: 1px solid #ced4da; border-radius: 0.5rem; overflow: hidden;
		cursor: pointer; background: #fff; transition: border-color .12s, box-shadow .12s; }
	.pickup-opt:hover { border-color: #86b7fe; }
	.pickup-opt:focus { outline: none; box-shadow: 0 0 0 0.2rem rgba(13,110,253,.25); }
	.pickup-opt.selected { border-color: #0d6efd; box-shadow: 0 0 0 1px #0d6efd inset; background: #f1f6ff; }
	/* Only one tier is active; dim the others so the choice is unambiguous. */
	.pickup-opt:not(.selected) { opacity: 0.5; }
	.pickup-opt:not(.selected):hover { opacity: 1; }
	.pickup-head { text-align: center; font-weight: 600; padding: 0.4rem; background: #f1f3f5; border-bottom: 1px solid #e9ecef; }
	.pickup-opt.selected .pickup-head { background: #0d6efd; color: #fff; border-bottom-color: #0d6efd; }
	.pickup-body { padding: 0.6rem; text-align: center; min-height: 4.5rem; display: flex; flex-direction: column;
		align-items: center; justify-content: center; gap: 0.3rem; }
	.pickup-ready { font-size: 0.9rem; }
	/* jQuery UI marks unselectable days ui-state-disabled (opacity .35), which
	   washes the red out to near-invisible; override it so closures read clearly. */
	.ui-datepicker td.no-service-day { opacity: 1 !important; }
	.ui-datepicker td.no-service-day span, .ui-datepicker td.no-service-day a { background:#f8d7da !important; color:#842029 !important; border:1px solid #f1aeb5 !important; opacity:1 !important; cursor:help; }
	.pickup-sub { font-size: 0.78rem; color: #6c757d; }
	.pickup-sub.pickup-fee { color: #b02a37; }
	/* Calendar box with a right-aligned icon inside. */
	.pickup-date-box { position: relative; width: 9.5rem; }
	.pickup-date-box input { padding-right: 1.9rem; background: #fff; cursor: pointer; text-align: center; }
	.pickup-cal-icon { position: absolute; right: 0.5rem; top: 50%; transform: translateY(-50%); pointer-events: none; }
	@media (max-width: 575px) { .pickup-grid { flex-direction: column; } }
</style>
<?php require_once 'includes/footer.inc.php'; ?>

<script type="application/javascript">
(function () {
	'use strict';

	var SESSION_ID = '<?php echo $session_id; ?>';
	var DIMENSIONS_DETECTED_TEXT = 'Dimensions detected automatically. To change them, edit your file and browse for it again.';
	var PREFILL = <?php echo $prefill; ?>;

	// ---- tiny helpers -------------------------------------------------
	var $id = function (i) { return document.getElementById(i); };
	var showMessage = function (html) {
		$id('message').innerHTML = html;
		if (html) $id('message').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	};
	var alertBox = function (text, cls) {
		return "<div class='alert alert-" + (cls || 'danger') + "'>" + text + "</div>";
	};

	// One function talks to the server. Progress callback used for uploads.
	function api(action, formData, onProgress) {
		return new Promise(function (resolve, reject) {
			var xhr = new XMLHttpRequest();
			xhr.open('POST', 'api.php');
			xhr.responseType = 'json';
			if (onProgress) {
				xhr.upload.addEventListener('progress', function (e) {
					if (e.lengthComputable) onProgress(Math.round(e.loaded * 100 / e.total));
				});
			}
			xhr.onload = function () {
				if (xhr.response && typeof xhr.response === 'object') {
					resolve(xhr.response);
				} else {
					reject(new Error('Server returned an invalid response (HTTP ' + xhr.status + ').'));
				}
			};
			xhr.onerror = function () { reject(new Error('Network error - please try again.')); };
			formData.append('action', action);
			formData.append('session', SESSION_ID);
			xhr.send(formData);
		});
	}

	// Live character count under Comments.
	function updateCommentsCount() { $id('commentsCount').textContent = $id('comments').value.length; }
	$id('comments').addEventListener('input', updateCommentsCount);

	// ---- state --------------------------------------------------------
	var fileUploaded = false;
	var optionsLoadedFor = '';

	function setUploadedFileUI(fileName) {
		$id('currentFile').textContent = fileName;
		$id('currentFile').classList.remove('text-muted');
	}
	function clearUploadedFileUI() {
		$id('currentFile').textContent = 'No file selected';
		$id('currentFile').classList.add('text-muted');
	}

	// Browse opens the hidden file input; choosing again replaces the file.
	$id('browseFile').addEventListener('click', function () {
		$id('posterFile').click();
	});

	// ---- file upload + dimension detection -----------------------------
	$id('posterFile').addEventListener('change', async function () {
		fileUploaded = false;
		optionsLoadedFor = '';
		$id('dimensionsRow').style.display = 'none';
		$id('optionsSection').style.display = 'none';
		$id('dimensionsConfirmed').checked = false;
		showMessage('');

		var input = $id('posterFile');
		if (!input.files || input.files.length === 0) return;

		var wrap = $id('uploadProgressWrap');
		var bar = $id('uploadProgress');
		wrap.style.display = 'flex';
		bar.style.width = '0%';
		bar.textContent = 'Uploading: 0%';

		var fd = new FormData();
		fd.append('posterFile', input.files[0], input.files[0].name);

		try {
			var r = await api('upload', fd, function (pct) {
				bar.style.width = pct + '%';
				bar.setAttribute('aria-valuenow', pct);
				bar.textContent = 'Uploading: ' + pct + '%';
			});
			wrap.style.display = 'none';
			if (!r.success) {
				input.value = '';
				clearUploadedFileUI();
				showMessage(r.message);
				return;
			}
			fileUploaded = true;
			setUploadedFileUI(input.files[0].name);
			$id('dimensionsRow').style.display = 'table-row';
			$id('width').value = r.width;
			$id('length').value = r.height;
			$id('dimensionStatus').textContent = DIMENSIONS_DETECTED_TEXT;
			loadOptions();
		} catch (err) {
			wrap.style.display = 'none';
			input.value = '';
			clearUploadedFileUI();
			showMessage(alertBox(err.message));
		}
	});

	// ---- options load (dimensions come only from detection) -------------
	async function loadOptions() {
		var w = parseFloat($id('width').value);
		var l = parseFloat($id('length').value);
		if (!fileUploaded || !(w > 0) || !(l > 0)) return false;
		var key = w + 'x' + l;
		if (key === optionsLoadedFor) return true;
		try {
			var fd = new FormData();
			fd.append('width', w);
			fd.append('length', l);
			var r = await api('options', fd);
			if (!r.success) {
				$id('optionsSection').style.display = 'none';
				optionsLoadedFor = '';
				showMessage(r.message);
				return false;
			}
			showMessage('');
			renderPaperTypes(r.paperTypes);
			FINISHES = r.finishOptions || [];
			renderFinishOptionsForSelectedPaper();
			$id('posterTubeCost').textContent = '$' + r.posterTubeCost;
			$id('rushOrderCost').textContent = '$' + r.rushOrderCost;
			$id('optionsSection').style.display = 'block';
			optionsLoadedFor = key;
			return true;
		} catch (err) {
			showMessage(alertBox(err.message));
			return false;
		}
	}

	var FINISHES = [];
	var finishLastChecked = null;
	function renderFinishOptionsForSelectedPaper() {
		var paper = document.querySelector("input[name='paperTypesId']:checked");
		renderFinishOptions(paper ? parseInt(paper.value, 10) : null);
	}
	// Show available non-None finishes whose stored paper-type map includes the
	// paper the customer picked. If none apply, the whole section stays hidden so
	// the screen looks as it did before finishes were offered. A finish is optional:
	// clicking the selected one clears it (back to None).
	function renderFinishOptions(paperId) {
		var body = $id('finishOptionsBody'), header = $id('finishHeader');
		if (!body || !header) { return; }
		var prev = document.querySelector("input[name='finishOptionsId']:checked");
		var prevVal = prev ? prev.value : null;
		body.innerHTML = '';
		finishLastChecked = null;
		var matches = (FINISHES || []).filter(function (f) {
			return !f.isNone && f.paperTypeIds && f.paperTypeIds.indexOf(paperId) !== -1;
		});
		if (!matches.length) { header.style.display = 'none'; body.style.display = 'none'; return; }
		matches.forEach(function (f) {
			var tr = document.createElement('tr');
			tr.innerHTML = "<td class='align-middle'></td><td class='align-middle'></td><td></td><td class='text-center align-middle'></td>";
			tr.children[0].textContent = f.name;
			tr.children[1].textContent = '$' + f.cost;
			var radio = document.createElement('input');
			radio.type = 'radio';
			radio.name = 'finishOptionsId';
			radio.value = f.id;
			radio.style.cssText = 'margin:0;vertical-align:middle;width:1.1rem;height:1.1rem;cursor:pointer;';
			if (prevVal !== null && String(f.id) === String(prevVal)) { radio.checked = true; finishLastChecked = radio; }
			radio.addEventListener('click', function () {
				if (finishLastChecked === this) { this.checked = false; finishLastChecked = null; }
				else { finishLastChecked = this; }
			});
			tr.children[3].appendChild(radio);
			body.appendChild(tr);
		});
		header.style.display = '';
		body.style.display = '';
	}
	function renderPaperTypes(list) {
		var body = $id('paperTypesBody');
		body.innerHTML = '';
		list.forEach(function (p) {
			var tr = document.createElement('tr');
			tr.innerHTML =
				"<td class='text-end' style='width:15%'></td>" +
				"<td></td>" +
				"<td style='width:15%'></td>" +
				"<td style='width:10%'></td>";
			tr.children[0].textContent = '$' + p.cost;
			tr.children[1].textContent = p.name;
			tr.children[2].textContent = (p.maxWidth != null ? p.maxWidth + "''" : '');
			var radio = document.createElement('input');
			radio.type = 'radio';
			radio.name = 'paperTypesId';
			radio.value = p.id;
			radio.checked = p.isDefault;
			radio.addEventListener('change', renderFinishOptionsForSelectedPaper);
			tr.children[3].appendChild(radio);
			body.appendChild(tr);
		});
	}

	// ---- pickup: Rush / Standard / Scheduled (server computes the dates) --
	// api.php action=calendar returns the computed Rush and Standard ready
	// times, the earliest schedulable day, the booking window, and holidays.
	// No tier is pre-selected - the user must choose. Scheduled opens a datepicker limited to
	// business days after the Standard day. Rush is the only tier with a fee.
	// The server recomputes and revalidates at submit, so a page left open
	// cannot submit a stale date or price.
	var holidaySet = {};            // 'YYYY-MM-DD' => true
	var holidayTypes = {};          // 'YYYY-MM-DD' => 'Holiday' | 'Maintenance' | 'No Service'
	var standardAffected = [];      // no-service days that delay a Standard order
	var rushAffected = [];          // no-service days that delay a Rush order
	var nsAckedSig = null;          // signature of the no-service days the user last chose against
	var nsStaleNotice = '';         // set when the schedule changed under the user and they must re-pick
	var pickupTier = '';            // nothing selected until the user deliberately picks

	// 'YYYY-MM-DD' -> 'Mon, Dec 15'
	function prettyDate(iso) {
		var p = iso.split('-');
		var d = new Date(+p[0], +p[1] - 1, +p[2]);
		return d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
	}

	// Pickup delay notice: when a closure falls inside the Rush or Standard
	// turnaround, warn that the order is delayed, collapsing the affected days
	// into compact date ranges for the message.
	function nsNextDay(iso) { var d = new Date(iso + 'T00:00:00'); d.setDate(d.getDate() + 1); var p = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); }
	function nsShort(iso) { return new Date(iso + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' }); }
	function nsRangeLabel(r) {
		if (r.s === r.e) { return nsShort(r.s); }
		var sd = new Date(r.s + 'T00:00:00'), ed = new Date(r.e + 'T00:00:00');
		if (sd.getMonth() === ed.getMonth()) { return sd.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) + '\u005cu2013' + ed.getDate(); }
		return nsShort(r.s) + '\u005cu2013' + nsShort(r.e);
	}
	function syncNotesRow() {
		var g = $id('pickupGuard'), w = $id('pickupWarning'), row = $id('pickupNotesRow');
		if (!row) { return; }
		var show = (g && g.style.display !== 'none' && g.innerHTML !== '') || (w && w.style.display !== 'none' && w.innerHTML !== '');
		row.style.display = show ? 'table-row' : 'none';
	}
	function renderPickupWarning(tier) {
		var box = $id('pickupWarning');
		if (!box) { return; }
		// Rush and Standard are both pushed out by a closure in their turnaround;
		// show the affected dates for whichever tier is selected.
		var affected = (tier === 'rush') ? rushAffected : (tier === 'standard') ? standardAffected : [];
		if (!affected.length) { box.style.display = 'none'; box.innerHTML = ''; syncNotesRow(); return; }
		var days = affected.slice().sort(function (a, b) { return a.date < b.date ? -1 : 1; });
		var ranges = [];
		days.forEach(function (d) {
			var last = ranges[ranges.length - 1];
			if (last && nsNextDay(last.e) === d.date) { last.e = d.date; }
			else { ranges.push({ s: d.date, e: d.date }); }
		});
		var parts = ranges.map(function (r) { return nsRangeLabel(r); });
		box.innerHTML = "<div class='alert alert-warning mb-0'>Attention: The IGB poster service will not be available " + parts.join(', ') +
			". Rush and Standard order printing will be delayed. Displayed pickup times reflect this delay.</div>";
		box.style.display = '';
		syncNotesRow();
	}

	function selectTier(tier) {
		pickupTier = tier;
		$id('pickupTier').value = tier;
		document.querySelectorAll('.pickup-opt').forEach(function (el) {
			var on = el.dataset.tier === tier;
			el.classList.toggle('selected', on);
			el.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		$id('rushOrderRow').style.display = (tier === 'rush') ? 'table-row' : 'none';
		renderPickupWarning(tier);
		if (tier) { nsStaleNotice = ''; }
		if (tier && tier !== 'scheduled') { reselectActive = false; }
		nsEvaluate();
	}

	var CAL = null;
	var reselectActive = /[?&]reselect=1/.test(location.search);
	async function loadCalendar() {
		var r = await api('calendar', new FormData());
		if (!r.success) throw new Error('Could not load pickup dates.');
		CAL = r;
		holidaySet = {};
		(r.holidays || []).forEach(function (h) { holidaySet[h] = true; });
		holidayTypes = r.holidayTypes || {};
		standardAffected = (r.standard && r.standard.affected) || [];
		rushAffected = (r.rush && r.rush.affected) || [];
		$id('rushReady').textContent = r.rush.text;
		$id('standardReady').textContent = r.standard.text;
		$('#pickupDate').datepicker('option', 'minDate', $.datepicker.parseDate('yy-mm-dd', r.scheduledMin));
		$('#pickupDate').datepicker('option', 'maxDate', $.datepicker.parseDate('yy-mm-dd', r.lastDate));
		try { $('#pickupDate').datepicker('refresh'); } catch (e) {}
		return r;
	}

	// ---- live no-service guard: notice a closure added after page load ----
	var nsTimer = null;
	function nsShowGuard(msg) {
		var g = $id('pickupGuard'); if (!g) { return; }
		if (msg) { g.innerHTML = "<div class='alert alert-danger mb-0'>" + msg + "</div>"; g.style.display = ''; }
		else { g.innerHTML = ''; g.style.display = 'none'; }
		syncNotesRow();
	}
	function nsSig() { return Object.keys(holidaySet).sort().join(','); }
	// Next is enabled only once a tier is chosen and that choice is still valid.
	// The only tier that can land on a closed day is a scheduled pick; rush and
	// standard always resolve to an open business day (the server skips closures).
	function nsEvaluate() {
		var schedDate = (pickupTier === 'scheduled') ? ($id('pickupDate').value || null) : null;
		var closed = !!(schedDate && holidaySet[schedDate]);
		$id('submitOrder').disabled = !pickupTier || closed || reselectActive;
		if (reselectActive) { nsShowGuard('The selected days are no longer available; please select a new Pickup day for your order.'); }
		else if (closed) { nsShowGuard('That pickup day is no longer available \u005cu2014 please pick a new day.'); }
		else if (nsStaleNotice) { nsShowGuard(nsStaleNotice); }
		else { nsShowGuard(''); }
		return closed;
	}
	async function nsRevalidate() {
		try { await loadCalendar(); } catch (e) { return; }
		renderPickupWarning(pickupTier);
		nsEvaluate();
	}
	// Re-check closures; if they changed since the user last chose, deselect the
	// pickup option and make them pick again against the fresh schedule. Returns
	// true when it deselected (the caller should stop).
	async function nsGuardCurrent() {
		var before = nsAckedSig;
		await nsRevalidate();
		var now = nsSig();
		if (before !== null && now !== before) {
			nsAckedSig = now;
			nsStaleNotice = 'The available pickup dates changed \u005cu2014 please choose a pickup option again.';
			selectTier('');
			return true;
		}
		nsAckedSig = now;
		return false;
	}
	function nsStartTimer() { if (!nsTimer) { nsTimer = setInterval(nsRevalidate, 60000); } }

	$('#pickupDate').datepicker({
		dateFormat: 'yy-mm-dd',
		beforeShowDay: function (date) {
			var iso = $.datepicker.formatDate('yy-mm-dd', date);
			if (holidaySet[iso]) {
				var ty = holidayTypes[iso] || 'No Service';
				return [false, 'no-service-day', (ty === 'No Service') ? 'No service' : 'No service due to ' + ty];
			}
			var dow = date.getDay();
			if (dow === 0 || dow === 6) { return [false, '', 'Closed']; }
			return [true, '', ''];
		},
		onSelect: function (iso) {
			selectTier('scheduled');
			$id('scheduledReady').textContent = 'Ready by 8:00 AM on ' + prettyDate(iso);
			showMessage('');
			nsRevalidate().then(function () {
				if (holidaySet[iso]) {
					$id('pickupDate').value = '';
					try { $('#pickupDate').datepicker('setDate', null); } catch (e) {}
					$id('scheduledReady').textContent = '';
					nsShowGuard('That day is no longer available \u005cu2014 please re-select a new pickup day.');
					$id('submitOrder').disabled = true;
				} else {
					reselectActive = false;
					nsAckedSig = nsSig();
					nsEvaluate();
				}
			});
		}
	});

	// Clicking a column selects it; Scheduled opens the calendar.
	document.querySelectorAll('.pickup-opt').forEach(function (el) {
		async function choose() {
			// Re-check closures on every pickup click; if the schedule changed,
			// deselect and warn instead of selecting (forces a deliberate re-pick).
			if (await nsGuardCurrent()) { return; }
			selectTier(el.dataset.tier);
			if (el.dataset.tier === 'scheduled') { $('#pickupDate').focus(); }
		}
		el.addEventListener('click', choose);
		el.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(); }
		});
	});

	// Load the computed dates, then set the initial pickup state (see below).
	loadCalendar().then(function () {
		nsAckedSig = nsSig();
		// Restore the prefilled tier when returning via Previous Page (unless the
		// date is no longer available); otherwise start with nothing selected so the
		// pickup choice is always deliberate.
		if (PREFILL && PREFILL.pickupTier && !reselectActive) {
			if (PREFILL.pickupTier === 'scheduled' && PREFILL.pickupDate) {
				$id('pickupDate').value = PREFILL.pickupDate;
				$('#pickupDate').datepicker('setDate', PREFILL.pickupDate);
				$id('scheduledReady').textContent = 'Ready by 8:00 AM on ' + prettyDate(PREFILL.pickupDate);
			}
			selectTier(PREFILL.pickupTier);
		} else {
			selectTier('');
		}
		nsEvaluate();
		nsStartTimer();
	}).catch(function (err) { showMessage(alertBox(err.message)); });

	// ---- CFOP auto-advance ----------------------------------------------
	[['cfop1', 'cfop2'], ['cfop2', 'cfop3'], ['cfop3', 'cfop4']].forEach(function (pair) {
		$id(pair[0]).addEventListener('input', function () {
			if (this.value.length >= this.maxLength) $id(pair[1]).focus();
		});
	});

	// ---- submit -----------------------------------------------------------
	var submitting = false;
	$id('submitOrder').addEventListener('click', async function () {
		if (submitting) return;

		var errors = [];
		if (!fileUploaded) errors.push('Please select a file to upload.');
		if (!$id('dimensionsConfirmed').checked) errors.push('Please confirm the poster dimensions are correct.');
		if (!pickupTier) errors.push('Please select a pickup option.');
		if (pickupTier === 'scheduled' && !$id('pickupDate').value) errors.push('Please pick a day for your scheduled pickup.');
		if (!$id('name').value.trim()) errors.push('Please enter your full name.');
		if (!$id('email').value.trim()) errors.push('Please enter your email address.');
		if (!$id('cfop1').value.trim() || !$id('cfop2').value.trim() || !$id('cfop3').value.trim() || !$id('cfop4').value.trim()) {
			errors.push('Please enter a complete CFOP number.');
		}
		var paper = document.querySelector("input[name='paperTypesId']:checked");
		if (!paper) errors.push('Please select a paper type.');

		if (errors.length) {
			showMessage(alertBox(errors.join('<br>')));
			return;
		}

		// Final live no-service check: a closure may have been added moments ago.
		// If the schedule changed, deselect and make them choose again.
		if (await nsGuardCurrent()) { return; }
		if (nsEvaluate()) { return; }   // scheduled day now closed; red card shown, Next disabled

		submitting = true;
		$id('submitOrder').disabled = true;
		$id('submitOrder').textContent = 'Processing...';

		var fd = new FormData();
		fd.append('dimensionsConfirmed', '1');
		fd.append('paperTypesId', paper.value);
		var finishSel = document.querySelector("input[name='finishOptionsId']:checked");
		if (finishSel) { fd.append('finishOptionsId', finishSel.value); }
		fd.append('posterTube', $id('posterTube').checked ? '1' : '0');
		fd.append('pickupTier', pickupTier);
		fd.append('pickupDate', $id('pickupDate').value);   // used only when tier is scheduled
		fd.append('name', $id('name').value);
		fd.append('email', $id('email').value);
		fd.append('additional_emails', $id('additional_emails').value);
		fd.append('cfop1', $id('cfop1').value);
		fd.append('cfop2', $id('cfop2').value);
		fd.append('cfop3', $id('cfop3').value);
		fd.append('cfop4', $id('cfop4').value);
		fd.append('activityCode', $id('activityCode').value);
		fd.append('comments', $id('comments').value);
		fd.append('pi', $id('pi').value);
		fd.append('event', $id('event').value);

		try {
			var r = await api('submit', fd);
			if (r.success) {
				window.location.href = r.redirect;
				return;
			}
			showMessage(r.message);
		} catch (err) {
			showMessage(alertBox(err.message));
		}
		submitting = false;
		$id('submitOrder').disabled = false;
		$id('submitOrder').textContent = 'Next';
	});

	// ---- prefill: returning from review.php via "Previous Page" ----------
	(async function bootstrap() {
		if (!PREFILL) return;
		fileUploaded = true;
		setUploadedFileUI(PREFILL.fileName);
		$id('dimensionsRow').style.display = 'table-row';
		$id('width').value = PREFILL.width;
		$id('length').value = PREFILL.length;
		$id('dimensionsConfirmed').checked = true; // was confirmed before review
		$id('dimensionStatus').textContent = DIMENSIONS_DETECTED_TEXT;

		if (!(await loadOptions())) return;

		var paper = document.querySelector("input[name='paperTypesId'][value='" + PREFILL.paperTypesId + "']");
		if (paper) { paper.checked = true; }
		renderFinishOptionsForSelectedPaper();
		if (PREFILL.finishOptionsId) {
			var pf = document.querySelector("input[name='finishOptionsId'][value='" + PREFILL.finishOptionsId + "']");
			if (pf) { pf.checked = true; finishLastChecked = pf; }
		}

		$id('posterTube').checked = PREFILL.posterTube == 1;
		['name', 'email', 'additional_emails', 'activityCode', 'comments', 'pi', 'event'].forEach(function (k) {
			$id(k).value = PREFILL[k] != null ? PREFILL[k] : '';
		});
		['cfop1', 'cfop2', 'cfop3', 'cfop4'].forEach(function (id, i) {
			$id(id).value = (PREFILL.cfop && PREFILL.cfop[i] != null) ? PREFILL.cfop[i] : '';
		});
		updateCommentsCount();
		// Pickup tier/date is restored in the calendar loader once dates load.
	})();
})();
</script>