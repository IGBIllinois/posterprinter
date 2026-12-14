/* stats_charts.js - interactive statistics charts (Chart.js).
 *
 * statsOrdersPerMonth(cfg) builds the Orders Per Month tool:
 *   - grouped bars per selected year (bars ascending L->R within a month)
 *   - colors assigned chronologically: newest selected year -> COLORS[0]
 *   - a "Years" popover to compare up to 15 years
 *   - click a bar to select it (highlighted perimeter); selections appear in
 *     a horizontal panel above the graph as one light-blue box per year
 *     (year + total at top; months in a row with totals beneath). More than
 *     three months collapse behind a horizontal expander.
 *   - "Reset" returns to the page default (a single year)
 *   - graph width steps up per group of 3 selected years
 *
 * cfg: { endpoint, defaultYears: [int], maxYears }
 */

var STATS_COLORS = [
	'#0d6efd', '#ffc107', '#dc3545',   // codebase blue / yellow / red
	'#0a58ca', '#997404', '#b02a37',   // darker shades
	'#6ea8fe', '#ffda6a', '#ea868f',   // lighter shades
	'#20c997', '#6f42c1', '#fd7e14',   // teal / purple / orange
	'#63e6be', '#a98eda', '#feb272'    // their lighter shades
];
var STATS_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
var STATS_MONTHS_FULL = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
var STATS_SELECT_BORDER = '#212529';
var STATS_WIDTHS = { 1: '60%', 2: '74%', 3: '85%', 4: '93%', 5: '100%' };
var STATS_FONT = 15;

function statsOrdersPerMonth(cfg) {
	var maxYears = cfg.maxYears || STATS_COLORS.length;
	var defaults = (cfg.defaultYears || []).slice();
	var selYears = defaults.slice();
	var available = [];
	var seriesData = {};
	var picked = {};          // "year-month" -> {y,m,v}
	var expandedYear = null;  // which year box is expanded (shows all months)
	var chart = null;

	var elChart     = document.getElementById('opmChart');
	var elChartwrap = document.getElementById('opmChartwrap');
	var elLegend    = document.getElementById('opmLegend');
	var elPanel     = document.getElementById('opmPanel');
	var elPick      = document.getElementById('opmPick');
	var elReset     = document.getElementById('opmReset');
	var elPopover   = document.getElementById('opmPopover');
	if (!elChart) { return; }

	function desc() { return selYears.slice().sort(function (a, b) { return b - a; }); }
	function asc()  { return selYears.slice().sort(function (a, b) { return a - b; }); }
	function colorFor(y) { return STATS_COLORS[desc().indexOf(y)] || '#888'; }

	function fetchData() {
		var url = cfg.endpoint + '?metric=orders_by_month&years=' + encodeURIComponent(selYears.join(','));
		return fetch(url, { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { available = j.available || []; seriesData = j.data || {}; });
	}

	function borderWidths(y) {
		return STATS_MONTHS.map(function (_, m) { return picked[y + '-' + m] ? 3 : 0; });
	}

	function datasets() {
		return asc().map(function (y) {
			return {
				label: String(y),
				data: (seriesData[y] || []),
				backgroundColor: colorFor(y),
				borderColor: STATS_SELECT_BORDER,
				borderWidth: borderWidths(y),
				borderRadius: 3,
				maxBarThickness: 60
			};
		});
	}

	function setWidth() {
		if (!elChartwrap) { return; }
		var g = Math.ceil(selYears.length / 3);
		elChartwrap.style.maxWidth = STATS_WIDTHS[g] || '100%';
	}

	function drawLegend() {
		elLegend.innerHTML = desc().map(function (y) {
			return "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + colorFor(y) + "'></span>" + y + "</span>";
		}).join('');
	}

	function drawPanel() {
		var byYear = {};
		Object.keys(picked).forEach(function (k) { var p = picked[k]; (byYear[p.y] = byYear[p.y] || []).push(p); });
		var years = Object.keys(byYear).map(Number).sort(function (a, b) { return b - a; });
		if (!years.length) { elPanel.innerHTML = "<span class='opm-empty'>Click bars to tally them.</span>"; return; }
		elPanel.innerHTML = years.map(function (y) {
			var arr = byYear[y].slice().sort(function (a, b) { return a.m - b.m; });
			var total = arr.reduce(function (s, p) { return s + p.v; }, 0);
			var expanded = (expandedYear === y);
			var show = expanded ? arr : arr.slice(0, 3);
			var cols = show.map(function (p, idx) {
				var cls = (idx >= 3) ? 'opm-mcol opm-extra' : 'opm-mcol';
				return "<div class='" + cls + "'><div class='opm-mname'>" + STATS_MONTHS[p.m] + "</div><div class='opm-mval'>" + p.v + "</div></div>";
			}).join('');
			var more = (!expanded && arr.length > 3) ? "<div class='opm-more'>&rsaquo;</div>" : "";
			return "<div class='opm-ybox' data-ybox='" + y + "'>"
				+ "<div class='opm-ybox-head'><span>" + y + ":</span><span>" + total + " orders</span></div>"
				+ "<div class='opm-ybox-grid'>" + cols + more + "</div></div>";
		}).join('');
	}

	function render() {
		setWidth();
		drawLegend();
		if (chart) { chart.destroy(); }
		chart = new Chart(elChart, {
			type: 'bar',
			data: { labels: STATS_MONTHS, datasets: datasets() },
			options: {
				responsive: true,
				maintainAspectRatio: false,
				plugins: {
					legend: { display: false },
					tooltip: {
						bodyFont: { size: STATS_FONT }, titleFont: { size: STATS_FONT },
						callbacks: { title: function (items) { return STATS_MONTHS[items[0].dataIndex] + ' ' + items[0].dataset.label; } }
					}
				},
				scales: {
					x: { grid: { display: false }, ticks: { font: { size: STATS_FONT } } },
					y: { beginAtZero: true, ticks: { precision: 0, stepSize: 10, font: { size: STATS_FONT } } }
				},
				onClick: function (e, els) {
					if (!els.length) { return; }
					var y = asc()[els[0].datasetIndex];
					var m = els[0].index;
					var k = y + '-' + m;
					if (picked[k]) { delete picked[k]; }
					else { picked[k] = { y: y, m: m, v: (seriesData[y] || [])[m] || 0 }; }
					chart.data.datasets.forEach(function (ds) { ds.borderWidth = borderWidths(+ds.label); });
					chart.update();
					drawPanel();
				}
			}
		});
		drawPanel();
	}

	function drawPopover() {
		var items = available.map(function (y) {
			var on = selYears.indexOf(y) > -1;
			return "<button type='button' data-y='" + y + "' class='opm-year" + (on ? " on" : "") + "'" +
				(on ? " style='background:" + colorFor(y) + ";border-color:" + colorFor(y) + ";color:#fff'" : "") + ">" + y + "</button>";
		}).join('');
		elPopover.innerHTML = "<div class='opm-pop-head'>Compare years</div><div class='opm-pop-list'>" + items +
			"</div><div class='opm-pop-note'>Up to " + maxYears + " years. Newest year gets the first color.</div>";
	}

	if (elPanel) {
		elPanel.addEventListener('click', function (e) {
			var b = e.target.closest('[data-ybox]');
			if (!b) { return; }
			var y = +b.dataset.ybox;
			expandedYear = (expandedYear === y) ? null : y;
			drawPanel();
		});
	}
	if (elPick) {
		elPick.addEventListener('click', function () {
			if (elPopover.style.display === 'block') { elPopover.style.display = 'none'; return; }
			drawPopover();
			elPopover.style.display = 'block';
		});
	}
	if (elPopover) {
		elPopover.addEventListener('click', function (e) {
			var b = e.target.closest('button[data-y]');
			if (!b) { return; }
			var y = +b.dataset.y;
			var i = selYears.indexOf(y);
			if (i > -1) { if (selYears.length > 1) { selYears.splice(i, 1); } }
			else { if (selYears.length < maxYears) { selYears.push(y); } }
			Object.keys(picked).forEach(function (k) { if (selYears.indexOf(picked[k].y) === -1) { delete picked[k]; } });
			if (expandedYear !== null && selYears.indexOf(expandedYear) === -1) { expandedYear = null; }
			fetchData().then(function () { drawPopover(); render(); });
		});
	}
	if (elReset) {
		elReset.addEventListener('click', function () {
			selYears = defaults.slice();
			picked = {};
			expandedYear = null;
			if (elPopover) { elPopover.style.display = 'none'; }
			fetchData().then(render);
		});
	}
	document.addEventListener('click', function (e) {
		if (!elPopover || elPopover.style.display !== 'block') { return; }
		if (e.target.closest('#opmPopover') || e.target.closest('#opmPick')) { return; }
		elPopover.style.display = 'none';
	});

	fetchData().then(render);
}

/* statsMonthlyAverages(cfg): default view is the all-time average orders per
 * calendar month. Click a month to drill into that month across years (modal).
 * The "Years" popover switches to per-year grouped bars (like Orders Per
 * Month); clearing all years returns to the average. cfg: { endpoint } */
function statsMonthlyAverages(cfg) {
	var maxYears = cfg.maxYears || STATS_COLORS.length;
	var compareYears = [];
	var available = [];
	var avg = [];
	var allData = {};
	var picked = {};
	var expandedYear = null;
	var chart = null, modalChart = null;

	var elChart      = document.getElementById('mamChart');
	var elChartwrap  = document.getElementById('mamChartwrap');
	var elLegend     = document.getElementById('mamLegend');
	var elPanel      = document.getElementById('mamPanel');
	var elPick       = document.getElementById('mamPick');
	var elReset      = document.getElementById('mamReset');
	var elPopover    = document.getElementById('mamPopover');
	var elModal      = document.getElementById('mamModal');
	var elModalTitle = document.getElementById('mamModalTitle');
	var elModalChart = document.getElementById('mamModalChart');
	var elModalClose = document.getElementById('mamModalClose');
	if (!elChart) { return; }

	function avgMode() { return compareYears.length === 0; }
	function desc() { return compareYears.slice().sort(function (a, b) { return b - a; }); }
	function asc()  { return compareYears.slice().sort(function (a, b) { return a - b; }); }
	function colorFor(y) { return STATS_COLORS[desc().indexOf(y)] || '#888'; }

	function fetchAll() {
		return fetch(cfg.endpoint + '?metric=monthly_avg', { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { avg = j.avg || []; available = j.available || []; })
			.then(function () {
				return fetch(cfg.endpoint + '?metric=orders_by_month&years=' + encodeURIComponent(available.join(',')), { credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (j) { allData = j.data || {}; });
			});
	}

	function setWidth() {
		if (!elChartwrap) { return; }
		var n = avgMode() ? 1 : compareYears.length;
		elChartwrap.style.maxWidth = STATS_WIDTHS[Math.ceil(n / 3)] || '100%';
	}

	function borderWidths(y) { return STATS_MONTHS.map(function (_, m) { return picked[y + '-' + m] ? 3 : 0; }); }

	function datasets() {
		if (avgMode()) {
			return [{ label: 'Average', data: avg, backgroundColor: STATS_COLORS[0], borderColor: STATS_SELECT_BORDER, borderWidth: 0, borderRadius: 3, maxBarThickness: 60 }];
		}
		return asc().map(function (y) {
			return { label: String(y), data: allData[y] || [], backgroundColor: colorFor(y), borderColor: STATS_SELECT_BORDER, borderWidth: borderWidths(y), borderRadius: 3, maxBarThickness: 60 };
		});
	}

	function drawLegend() {
		if (avgMode()) {
			elLegend.innerHTML = "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + STATS_COLORS[0] + "'></span>All-time average</span>";
			return;
		}
		elLegend.innerHTML = desc().map(function (y) {
			return "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + colorFor(y) + "'></span>" + y + "</span>";
		}).join('');
	}

	function drawPanel() {
		if (avgMode()) { elPanel.innerHTML = "<span class='opm-empty'>Click a month to see it across years.</span>"; return; }
		var byYear = {};
		Object.keys(picked).forEach(function (k) { var p = picked[k]; (byYear[p.y] = byYear[p.y] || []).push(p); });
		var years = Object.keys(byYear).map(Number).sort(function (a, b) { return b - a; });
		if (!years.length) { elPanel.innerHTML = "<span class='opm-empty'>Click bars to tally them.</span>"; return; }
		elPanel.innerHTML = years.map(function (y) {
			var arr = byYear[y].slice().sort(function (a, b) { return a.m - b.m; });
			var total = arr.reduce(function (s, p) { return s + p.v; }, 0);
			var expanded = (expandedYear === y);
			var show = expanded ? arr : arr.slice(0, 3);
			var cols = show.map(function (p, idx) {
				var cls = (idx >= 3) ? 'opm-mcol opm-extra' : 'opm-mcol';
				return "<div class='" + cls + "'><div class='opm-mname'>" + STATS_MONTHS[p.m] + "</div><div class='opm-mval'>" + p.v + "</div></div>";
			}).join('');
			var more = (!expanded && arr.length > 3) ? "<div class='opm-more'>&rsaquo;</div>" : "";
			return "<div class='opm-ybox' data-ybox='" + y + "'><div class='opm-ybox-head'><span>" + y + ":</span><span>" + total + " orders</span></div><div class='opm-ybox-grid'>" + cols + more + "</div></div>";
		}).join('');
	}

	function openModal(month) {
		elModalTitle.textContent = STATS_MONTHS_FULL[month] + ' - orders by year';
		var years = available.slice().sort(function (a, b) { return a - b; });
		var data = years.map(function (y) { return (allData[y] || [])[month] || 0; });
		if (modalChart) { modalChart.destroy(); }
		modalChart = new Chart(elModalChart, {
			type: 'bar',
			data: { labels: years.map(String), datasets: [{ label: STATS_MONTHS_FULL[month], data: data, backgroundColor: STATS_COLORS[0], borderRadius: 3, maxBarThickness: 48 }] },
			options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
				scales: { x: { grid: { display: false }, ticks: { font: { size: STATS_FONT } } }, y: { beginAtZero: true, ticks: { precision: 0, font: { size: STATS_FONT } } } } }
		});
		elModal.style.display = 'flex';
	}
	function closeModal() { elModal.style.display = 'none'; }

	function render() {
		setWidth();
		drawLegend();
		var yTicks = { precision: 0, font: { size: STATS_FONT } };
		if (!avgMode()) { yTicks.stepSize = 10; }
		if (chart) { chart.destroy(); }
		chart = new Chart(elChart, {
			type: 'bar',
			data: { labels: STATS_MONTHS, datasets: datasets() },
			options: {
				responsive: true, maintainAspectRatio: false,
				plugins: { legend: { display: false },
					tooltip: { bodyFont: { size: STATS_FONT }, titleFont: { size: STATS_FONT },
						callbacks: { title: function (items) { return avgMode() ? STATS_MONTHS[items[0].dataIndex] : STATS_MONTHS[items[0].dataIndex] + ' ' + items[0].dataset.label; } } } },
				scales: { x: { grid: { display: false }, ticks: { font: { size: STATS_FONT } } }, y: { beginAtZero: true, ticks: yTicks } },
				onClick: function (e, els) {
					if (!els.length) { return; }
					if (avgMode()) { openModal(els[0].index); return; }
					var y = asc()[els[0].datasetIndex]; var m = els[0].index; var k = y + '-' + m;
					if (picked[k]) { delete picked[k]; } else { picked[k] = { y: y, m: m, v: (allData[y] || [])[m] || 0 }; }
					chart.data.datasets.forEach(function (ds) { ds.borderWidth = borderWidths(+ds.label); });
					chart.update(); drawPanel();
				}
			}
		});
		drawPanel();
	}

	function drawPopover() {
		var items = available.map(function (y) {
			var on = compareYears.indexOf(y) > -1;
			return "<button type='button' data-y='" + y + "' class='opm-year" + (on ? " on" : "") + "'" +
				(on ? " style='background:" + colorFor(y) + ";border-color:" + colorFor(y) + ";color:#fff'" : "") + ">" + y + "</button>";
		}).join('');
		elPopover.innerHTML = "<div class='opm-pop-head'>Compare years</div><div class='opm-pop-list'>" + items +
			"</div><div class='opm-pop-note'>Pick years to compare, or clear all for the all-time average.</div>";
	}

	if (elPanel) {
		elPanel.addEventListener('click', function (e) {
			var b = e.target.closest('[data-ybox]');
			if (!b) { return; }
			var y = +b.dataset.ybox;
			expandedYear = (expandedYear === y) ? null : y;
			drawPanel();
		});
	}
	if (elPick) {
		elPick.addEventListener('click', function () {
			if (elPopover.style.display === 'block') { elPopover.style.display = 'none'; return; }
			drawPopover(); elPopover.style.display = 'block';
		});
	}
	if (elPopover) {
		elPopover.addEventListener('click', function (e) {
			var b = e.target.closest('button[data-y]');
			if (!b) { return; }
			var y = +b.dataset.y;
			var i = compareYears.indexOf(y);
			if (i > -1) { compareYears.splice(i, 1); }
			else { if (compareYears.length < maxYears) { compareYears.push(y); } }
			Object.keys(picked).forEach(function (k) { if (compareYears.indexOf(picked[k].y) === -1) { delete picked[k]; } });
			if (expandedYear !== null && compareYears.indexOf(expandedYear) === -1) { expandedYear = null; }
			drawPopover(); render();
		});
	}
	if (elReset) {
		elReset.addEventListener('click', function () {
			compareYears = []; picked = {}; expandedYear = null;
			if (elPopover) { elPopover.style.display = 'none'; }
			render();
		});
	}
	document.addEventListener('click', function (e) {
		if (!elPopover || elPopover.style.display !== 'block') { return; }
		if (e.target.closest('#mamPopover') || e.target.closest('#mamPick')) { return; }
		elPopover.style.display = 'none';
	});
	if (elModalClose) { elModalClose.addEventListener('click', closeModal); }
	if (elModal) { elModal.addEventListener('click', function (e) { if (e.target === elModal || (e.target.className && e.target.className.indexOf('mam-modal-backdrop') > -1)) { closeModal(); } }); }

	fetchAll().then(render);
}
