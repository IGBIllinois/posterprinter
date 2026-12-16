/* stats_charts.js - interactive statistics charts (Chart.js).
 *
 * statsOrdersCombined(cfg) powers the combined Orders Per Month page. The
 * "Years" menu is the single source of truth:
 *   - one year  -> single-year bars; the top year shows that year
 *   - many years -> grouped bars (newest year = first color); top year dimmed
 *   - "All-time average" -> averaged bars; click a month to drill into that
 *     month across years (modal); top shows a dimmed "All-time"
 * Clicking bars tallies them into light-blue per-year boxes (orders + sales).
 * The KPI tiles (Total sales / Total orders) sum the selected years. State
 * rides the session (store=1 on fetch) so it survives navigation; Reset
 * (?reset=1) returns to the current year.
 *
 * cfg: { endpoint, currentYear, maxYears, initial: { mode, years } }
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
var STATS_FONT = 15;

function statsOrdersCombined(cfg) {
	var maxYears = cfg.maxYears || STATS_COLORS.length;
	var currentYear = cfg.currentYear;
	var mode = (cfg.initial && cfg.initial.mode) || 'single';      // single | multi | avg
	var years = (cfg.initial && cfg.initial.years && cfg.initial.years.length) ? cfg.initial.years.slice() : [currentYear];

	var available = [];
	var allData = {};     // year -> [12 counts]
	var allSales = {};    // year -> [12 sales]
	var totalsMap = {};   // year -> {orders, sales}
	var avg = [];
	var avgSales = [];
	var alltime = { orders: 0, sales: 0 };
	var picked = {};
	var expandedYear = null;
	var chart = null, modalChart = null;

	function el(id) { return document.getElementById(id); }
	var elChart = el('opmChart'), elChartwrap = el('opmChartwrap'), elLegend = el('opmLegend'),
		elPanel = el('opmPanel'), elPick = el('opmPick'), elReset = el('opmReset'), elPopover = el('opmPopover'),
		elSales = el('opmSales'), elOrders = el('opmOrders'),
		elModal = el('mamModal'), elModalTitle = el('mamModalTitle'), elModalChart = el('mamModalChart'), elModalClose = el('mamModalClose'),
		elPeriod = document.querySelector('.stats-period'), elControls = document.querySelector('.stats-controls');
	if (!elChart) { return; }

	function usd(n) { return '$' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
	function desc() { return years.slice().sort(function (a, b) { return b - a; }); }
	function asc()  { return years.slice().sort(function (a, b) { return a - b; }); }
	function colorFor(y) { return STATS_COLORS[desc().indexOf(y)] || '#888'; }

	function fetchYears(store) {
		var q = cfg.endpoint + '?metric=orders_by_month&years=' + encodeURIComponent(years.join(',')) + (store ? '&store=1' : '');
		return fetch(q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
			available = j.available || [];
			var k;
			for (k in j.data) { allData[k] = j.data[k]; }
			for (k in j.sales) { allSales[k] = j.sales[k]; }
			for (k in j.totals) { totalsMap[k] = j.totals[k]; }
		});
	}
	function fetchAvg(store) {
		return fetch(cfg.endpoint + '?metric=monthly_avg' + (store ? '&store=1' : ''), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { avg = j.avg || []; avgSales = j.avgSales || []; available = j.available || []; alltime = j.alltime || { orders: 0, sales: 0 }; })
			.then(function () {
				return fetch(cfg.endpoint + '?metric=orders_by_month&years=' + encodeURIComponent(available.join(',')), { credentials: 'same-origin' })
					.then(function (r) { return r.json(); }).then(function (j) { var k; for (k in j.data) { allData[k] = j.data[k]; } });
			});
	}

	function setWidth() {
		if (!elChartwrap) { return; }
		// Start at about a third of the panel and grow with the number of bar
		// groups (years) on screen, up to full width. The average and a single
		// year sit at the ~33% floor; more years widen it toward 100%.
		var seriesN = (mode === 'avg') ? 1 : Math.max(1, years.length);
		var pct = Math.min(100, 33 + (seriesN - 1) * 12);
		elChartwrap.style.maxWidth = pct + '%';
	}

	function updateTiles() {
		var orders = 0, sales = 0;
		if (mode === 'avg') { orders = alltime.orders; sales = alltime.sales; }
		else { years.forEach(function (y) { var t = totalsMap[y]; if (t) { orders += t.orders; sales += t.sales; } }); }
		if (elOrders) { elOrders.textContent = orders; }
		if (elSales) { elSales.textContent = usd(sales); }
	}

	function updateTop() {
		if (elPeriod) {
			if (mode === 'single') { elPeriod.textContent = years[0]; elPeriod.classList.remove('stats-dimmed'); }
			else if (mode === 'multi') { elPeriod.textContent = 'Multiple years'; elPeriod.classList.add('stats-dimmed'); }
			else { elPeriod.textContent = 'All-time'; elPeriod.classList.add('stats-dimmed'); }
		}
		if (elControls) { elControls.classList.toggle('stats-dimmed', mode !== 'single'); }
	}

	function borderWidths(y) { return STATS_MONTHS.map(function (_, m) { return picked[y + '-' + m] ? 3 : 0; }); }

	function datasets() {
		if (mode === 'avg') {
			return [{ label: 'Average', data: avg, backgroundColor: STATS_COLORS[0], borderColor: STATS_SELECT_BORDER, borderWidth: 0, borderRadius: 3, maxBarThickness: 60 }];
		}
		return asc().map(function (y) {
			return { label: String(y), data: allData[y] || [], backgroundColor: colorFor(y), borderColor: STATS_SELECT_BORDER, borderWidth: borderWidths(y), borderRadius: 3, maxBarThickness: 60 };
		});
	}

	function drawLegend() {
		if (mode === 'avg') { elLegend.innerHTML = "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + STATS_COLORS[0] + "'></span>All-time average</span>"; return; }
		elLegend.innerHTML = asc().map(function (y) {
			return "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + colorFor(y) + "'></span>" + y + "</span>";
		}).join('');
	}

	function drawPanel() {
		if (mode === 'avg') { elPanel.innerHTML = "<span class='opm-empty'>Click a month to see it across years.</span>"; return; }
		var byYear = {};
		Object.keys(picked).forEach(function (k) { var p = picked[k]; (byYear[p.y] = byYear[p.y] || []).push(p); });
		var ys = Object.keys(byYear).map(Number).sort(function (a, b) { return a - b; });
		if (!ys.length) { elPanel.innerHTML = "<span class='opm-empty'>Click bars to tally them.</span>"; return; }
		elPanel.innerHTML = ys.map(function (y) {
			var arr = byYear[y].slice().sort(function (a, b) { return a.m - b.m; });
			var tOrders = arr.reduce(function (s, p) { return s + p.v; }, 0);
			var tSales = arr.reduce(function (s, p) { return s + ((allSales[y] || [])[p.m] || 0); }, 0);
			var expanded = (expandedYear === y);
			var show = expanded ? arr : arr.slice(0, 3);
			var cols = show.map(function (p, idx) {
				var cls = (idx >= 3) ? 'opm-mcol opm-extra' : 'opm-mcol';
				return "<div class='" + cls + "'><div class='opm-mname'>" + STATS_MONTHS[p.m] + "</div><div class='opm-mval'>" + p.v + "</div></div>";
			}).join('');
			var more = (!expanded && arr.length > 3) ? "<div class='opm-more'>&rsaquo;</div>" : "";
			return "<div class='opm-ybox' data-ybox='" + y + "'>"
				+ "<div class='opm-ybox-head'><span>" + y + ":</span><span>" + tOrders + " orders</span></div>"
				+ "<div class='opm-ybox-money'>" + usd(tSales) + "</div>"
				+ "<div class='opm-ybox-grid'>" + cols + more + "</div></div>";
		}).join('');
	}

	function openModal(month) {
		elModalTitle.textContent = STATS_MONTHS_FULL[month] + ' - orders by year';
		var ys = available.slice().sort(function (a, b) { return a - b; });
		var data = ys.map(function (y) { return (allData[y] || [])[month] || 0; });
		if (modalChart) { modalChart.destroy(); }
		modalChart = new Chart(elModalChart, {
			type: 'bar',
			data: { labels: ys.map(String), datasets: [{ label: STATS_MONTHS_FULL[month], data: data, backgroundColor: STATS_COLORS[0], borderRadius: 3, maxBarThickness: 48 }] },
			options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
				scales: { x: { grid: { display: false }, ticks: { font: { size: STATS_FONT } } }, y: { beginAtZero: true, ticks: { precision: 0, font: { size: STATS_FONT } } } } }
		});
		elModal.style.display = 'flex';
	}
	function closeModal() { elModal.style.display = 'none'; }

	function render() {
		setWidth(); drawLegend(); updateTiles(); updateTop();
		var yTicks = { precision: 0, font: { size: STATS_FONT } };
		if (mode !== 'avg') { yTicks.stepSize = 10; }
		if (chart) { chart.destroy(); }
		chart = new Chart(elChart, {
			type: 'bar',
			data: { labels: STATS_MONTHS, datasets: datasets() },
			options: {
				responsive: true, maintainAspectRatio: false,
				plugins: { legend: { display: false },
					tooltip: { bodyFont: { size: STATS_FONT }, titleFont: { size: STATS_FONT },
						callbacks: {
							title: function (items) { return (mode === 'avg') ? STATS_MONTHS[items[0].dataIndex] : STATS_MONTHS[items[0].dataIndex] + ' ' + items[0].dataset.label; },
							label: function (ctx) {
								var m = ctx.dataIndex;
								if (mode === 'avg') { return [ctx.parsed.y + ' avg orders', 'Avg sales: ' + usd((avgSales[m] != null) ? avgSales[m] : 0)]; }
								var yy = +ctx.dataset.label;
								return [ctx.parsed.y + ' orders', 'Sales: ' + usd((allSales[yy] || [])[m] || 0)];
							}
						} } },
				scales: { x: { grid: { display: false }, ticks: { font: { size: STATS_FONT } } }, y: { beginAtZero: true, ticks: yTicks } },
				onClick: function (e, els) {
					if (!els.length) { return; }
					if (mode === 'avg') { openModal(els[0].index); return; }
					var y = asc()[els[0].datasetIndex]; var m = els[0].index; var k = y + '-' + m;
					if (picked[k]) { delete picked[k]; } else { picked[k] = { y: y, m: m, v: (allData[y] || [])[m] || 0 }; }
					chart.data.datasets.forEach(function (ds) { ds.borderWidth = borderWidths(+ds.label); });
					chart.update(); drawPanel();
				}
			}
		});
		drawPanel();
	}

	function refresh(store) {
		return (mode === 'avg' ? fetchAvg(store) : fetchYears(store)).then(render);
	}

	function drawPopover() {
		var avgOn = (mode === 'avg');
		var avgChip = "<button type='button' data-avg='1' class='opm-year" + (avgOn ? " on" : "") + "'" +
			(avgOn ? " style='background:" + STATS_COLORS[0] + ";border-color:" + STATS_COLORS[0] + ";color:#fff'" : "") + ">All-time average</button>";
		var items = available.map(function (y) {
			var on = (mode !== 'avg' && years.indexOf(y) > -1);
			return "<button type='button' data-y='" + y + "' class='opm-year" + (on ? " on" : "") + "'" +
				(on ? " style='background:" + colorFor(y) + ";border-color:" + colorFor(y) + ";color:#fff'" : "") + ">" + y + "</button>";
		}).join('');
		elPopover.innerHTML = "<div class='opm-pop-head'>Compare years</div><div class='opm-pop-list'>" + avgChip + items + "</div>";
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
			e.stopPropagation();
			if (e.target.closest('button[data-avg]')) {
				mode = 'avg'; picked = {}; expandedYear = null;
				drawPopover(); refresh(true);
				return;
			}
			var b = e.target.closest('button[data-y]');
			if (!b) { return; }
			var y = +b.dataset.y;
			if (mode === 'avg') { years = [y]; }
			else {
				var i = years.indexOf(y);
				if (i > -1) { if (years.length > 1) { years.splice(i, 1); } }
				else { if (years.length < maxYears) { years.push(y); } }
			}
			mode = (years.length > 1) ? 'multi' : 'single';
			Object.keys(picked).forEach(function (k) { if (years.indexOf(picked[k].y) === -1) { delete picked[k]; } });
			if (expandedYear !== null && years.indexOf(expandedYear) === -1) { expandedYear = null; }
			drawPopover(); refresh(true);
		});
	}
	if (elReset) {
		elReset.addEventListener('click', function () { window.location.href = window.location.pathname + '?reset=1'; });
	}
	document.addEventListener('click', function (e) {
		if (!elPopover || elPopover.style.display !== 'block') { return; }
		if (e.target.closest('#opmPopover') || e.target.closest('#opmPick')) { return; }
		elPopover.style.display = 'none';
	});
	if (elModalClose) { elModalClose.addEventListener('click', closeModal); }
	if (elModal) { elModal.addEventListener('click', function (e) { if (e.target === elModal || (e.target.className && ('' + e.target.className).indexOf('mam-modal-backdrop') > -1)) { closeModal(); } }); }

	refresh(false);
}

/* statsBreakdownPie(cfg): doughnut breakdown (finish options / paper types /
 * inches per paper type) with a quantitative legend + tooltips. The #pieType
 * selector switches the breakdown client-side. cfg: { endpoint, startDate,
 * endDate, type } */
function statsBreakdownPie(cfg) {
	var elChart = document.getElementById('pieChart');
	var elLegend = document.getElementById('pieLegend');
	var elType = document.getElementById('pieType');
	if (!elChart) { return; }
	var chart = null;
	var type = cfg.type || 'finishoptions';

	function fmt(v, unit) {
		if (unit === 'inches') { return Number(v).toLocaleString() + '"'; }
		return v + ' ' + (v === 1 ? 'order' : 'orders');
	}

	function load() {
		var q = cfg.endpoint + '?metric=breakdown&type=' + encodeURIComponent(type)
			+ '&start_date=' + encodeURIComponent(cfg.startDate) + '&end_date=' + encodeURIComponent(cfg.endDate);
		fetch(q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
			var items = j.items || [];
			var unit = j.unit || 'orders';
			var total = items.reduce(function (s, it) { return s + it.value; }, 0);
			var labels = items.map(function (it) { return it.label; });
			var values = items.map(function (it) { return it.value; });
			var colors = items.map(function (_, i) { return STATS_COLORS[i % STATS_COLORS.length]; });
			elLegend.innerHTML = items.length ? items.map(function (it, i) {
				var pct = total ? Math.round(it.value / total * 100) : 0;
				return "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + colors[i] + "'></span>" + it.label + " - " + fmt(it.value, unit) + " (" + pct + "%)</span>";
			}).join('') : "<span class='opm-empty'>No data for this period.</span>";
			if (chart) { chart.destroy(); }
			chart = new Chart(elChart, {
				type: 'doughnut',
				data: { labels: labels, datasets: [{ data: values, backgroundColor: colors, borderColor: '#fff', borderWidth: 2 }] },
				options: {
					responsive: true, maintainAspectRatio: false, cutout: '55%',
					plugins: { legend: { display: false },
						tooltip: { bodyFont: { size: STATS_FONT }, titleFont: { size: STATS_FONT },
							callbacks: { label: function (ctx) {
								var v = ctx.parsed; var pct = total ? Math.round(v / total * 100) : 0;
								return ' ' + ctx.label + ': ' + fmt(v, unit) + ' (' + pct + '%)';
							} } } }
				}
			});
		});
	}
	if (elType) { elType.addEventListener('change', function () { type = elType.value; load(); }); }
	load();
}

/* statsCombinedStatistics(cfg): the Statistics page. Three period pies
 * (monthly, yearly, fiscal) in a row, each with its own prev/next navigator
 * and quantitative legend; a shared breakdown-type selector drives all three.
 * Clicking a box selects it (highlighted border, enlarged) and the KPI tiles
 * reflect that period. cfg: { endpoint, minYear, maxYear, fiscalMax, curYear,
 * curMonth, type } */
function statsCombinedStatistics(cfg) {
	var endpoint = cfg.endpoint;
	var minYear = cfg.minYear, maxYear = cfg.maxYear, fiscalMax = cfg.fiscalMax;
	var curYear = cfg.curYear, curMonth = cfg.curMonth;
	var init = cfg.initial || {};
	var type = init.type || cfg.type || 'finishoptions';
	var KEYS = ['monthly', 'yearly', 'fiscal'];
	var boxes = {
		monthly: { year: (init.monthly && init.monthly.year) || curYear, month: (init.monthly && init.monthly.month) || curMonth },
		yearly:  { year: (init.yearly && init.yearly.year) || curYear },
		fiscal:  { year: (init.fiscal && init.fiscal.year) || fiscalMax }
	};
	var selected = init.selected || 'monthly';
	var charts = {};
	var monthlyData = {};

	function yearHasData(y) { var d = monthlyData[y]; if (!d) { return false; } for (var i = 0; i < 12; i++) { if (d[i] > 0) { return true; } } return false; }
	function monthHasData(y, m) { var d = monthlyData[y]; return !!(d && d[m - 1] > 0); }
	function fiscalHasData(y) { var a = monthlyData[y - 1], b = monthlyData[y], s = 0, i; if (a) { for (i = 6; i < 12; i++) { s += a[i]; } } if (b) { for (i = 0; i < 6; i++) { s += b[i]; } } return s > 0; }
	function fetchAvailability() { var ys = []; for (var y = maxYear; y >= minYear; y--) { ys.push(y); } return fetch(endpoint + '?metric=orders_by_month&years=' + ys.join(','), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { monthlyData = j.data || {}; }); }
	function yearOptions(key) {
		var lo = minYear, hi = (key === 'fiscal') ? fiscalMax : maxYear, cur = boxes[key].year, out = '';
		for (var y = hi; y >= lo; y--) {
			var has = (key === 'fiscal') ? fiscalHasData(y) : yearHasData(y);
			out += "<option value='" + y + "'" + (y === cur ? ' selected' : '') + (has ? '' : ' disabled') + ">" + y + (has ? '' : ' - no data') + "</option>";
		}
		return "<select class='form-select form-select-sm pbox-sel' data-sel='year' style='width:auto'>" + out + "</select>";
	}
	function monthOptions() {
		var cur = boxes.monthly.month, y = boxes.monthly.year, out = '';
		for (var m = 1; m <= 12; m++) {
			var has = monthHasData(y, m);
			out += "<option value='" + m + "'" + (m === cur ? ' selected' : '') + (has ? '' : ' disabled') + ">" + STATS_MONTHS_FULL[m - 1] + (has ? '' : ' - no data') + "</option>";
		}
		return "<select class='form-select form-select-sm pbox-sel' data-sel='month' style='width:auto'>" + out + "</select>";
	}

	function store() {
		var q = endpoint + '?metric=store_stats&type=' + encodeURIComponent(type)
			+ '&selected=' + encodeURIComponent(selected)
			+ '&my=' + boxes.monthly.year + '&mm=' + boxes.monthly.month
			+ '&yy=' + boxes.yearly.year + '&fy=' + boxes.fiscal.year;
		fetch(q, { credentials: 'same-origin' });
	}

	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function fmtType(v, unit) { return unit === 'inches' ? (Number(v).toLocaleString() + '"') : (v + ' ' + (v === 1 ? 'order' : 'orders')); }

	function range(key) {
		var b = boxes[key];
		if (key === 'monthly') {
			var last = new Date(b.year, b.month, 0).getDate();
			return { start: b.year + '/' + pad(b.month) + '/01', end: b.year + '/' + pad(b.month) + '/' + pad(last), label: STATS_MONTHS_FULL[b.month - 1] + ' ' + b.year };
		}
		if (key === 'yearly') { return { start: b.year + '/01/01', end: b.year + '/12/31', label: '' + b.year }; }
		return { start: (b.year - 1) + '/07/01', end: b.year + '/06/30', label: 'FY ' + b.year };
	}
	function canPrev(key) { return boxes[key].year > minYear || (key === 'monthly' && boxes.monthly.month > 1); }
	function canNext(key) {
		var b = boxes[key];
		if (key === 'monthly') { return b.year < curYear || (b.year === curYear && b.month < curMonth); }
		if (key === 'fiscal') { return b.year < fiscalMax; }
		return b.year < maxYear;
	}
	function step(key, dir) {
		var b = boxes[key];
		if (key === 'monthly') {
			b.month += dir;
			if (b.month > 12) { b.month = 1; b.year++; }
			else if (b.month < 1) { b.month = 12; b.year--; }
		} else { b.year += dir; }
	}

	function renderNav(key) {
		var el = document.getElementById('navsel-' + key);
		el.innerHTML = (key === 'monthly') ? (monthOptions() + ' ' + yearOptions('monthly')) : yearOptions(key);
		Array.prototype.forEach.call(el.querySelectorAll('select'), function (sel) {
			sel.addEventListener('change', function () {
				var v = parseInt(sel.value, 10);
				if (sel.getAttribute('data-sel') === 'month') { boxes.monthly.month = v; } else { boxes[key].year = v; }
				renderNav(key); loadPie(key); select(key);
			});
		});
		document.getElementById('prev-' + key).disabled = !canPrev(key);
		document.getElementById('next-' + key).disabled = !canNext(key);
	}

	function loadPie(key) {
		var r = range(key);
		var q = endpoint + '?metric=breakdown&type=' + encodeURIComponent(type) + '&start_date=' + encodeURIComponent(r.start) + '&end_date=' + encodeURIComponent(r.end);
		return fetch(q, { credentials: 'same-origin' }).then(function (res) { return res.json(); }).then(function (j) {
			var items = j.items || [], unit = j.unit || 'orders';
			var nodata = document.getElementById('nodata-' + key);
			var legend = document.getElementById('legend-' + key);
			if (charts[key]) { charts[key].destroy(); }
			if (!items.length) {
				if (nodata) { nodata.style.display = ''; }
				legend.innerHTML = '';
				charts[key] = new Chart(document.getElementById('pie-' + key), { type: 'doughnut',
					data: { labels: ['No data'], datasets: [{ data: [1], backgroundColor: ['#d6d6d6'], borderColor: '#fff', borderWidth: 2 }] },
					options: { responsive: true, maintainAspectRatio: false, cutout: '55%', plugins: { legend: { display: false }, tooltip: { enabled: false } } } });
				return;
			}
			if (nodata) { nodata.style.display = 'none'; }
			var total = items.reduce(function (s, it) { return s + it.value; }, 0);
			var colors = items.map(function (_, i) { return STATS_COLORS[i % STATS_COLORS.length]; });
			if (type === 'papertypes') {
				// Combined Paper Types legend: one row per paper type with inches
				// printed, order count, and share of orders.
				legend.innerHTML = "<table class='opm-legend-table'><thead><tr><th>Paper Type</th><th>Inches</th><th>Orders</th><th>%</th></tr></thead><tbody>"
					+ items.map(function (it, i) {
						var pct = total ? Math.round(it.value / total * 100) : 0;
						return "<tr><td><span class='opm-swatch' style='background:" + colors[i] + "'></span>" + it.label + "</td>"
							+ "<td class='num'>" + Number(it.inches || 0).toLocaleString() + "\"</td>"
							+ "<td class='num'>" + it.value + "</td>"
							+ "<td class='num'>" + pct + "%</td></tr>";
					}).join('') + "</tbody></table>";
			} else {
				legend.innerHTML = items.map(function (it, i) {
					var pct = total ? Math.round(it.value / total * 100) : 0;
					return "<span class='opm-legend-item'><span class='opm-swatch' style='background:" + colors[i] + "'></span>" + it.label + " - " + fmtType(it.value, unit) + " (" + pct + "%)</span>";
				}).join('');
			}
			charts[key] = new Chart(document.getElementById('pie-' + key), {
				type: 'doughnut',
				data: { labels: items.map(function (it) { return it.label; }), datasets: [{ data: items.map(function (it) { return it.value; }), backgroundColor: colors, borderColor: '#fff', borderWidth: 2 }] },
				options: { responsive: true, maintainAspectRatio: false, cutout: '55%',
					plugins: { legend: { display: false }, tooltip: { bodyFont: { size: STATS_FONT }, titleFont: { size: STATS_FONT },
						callbacks: { label: function (ctx) { var v = ctx.parsed; var pct = total ? Math.round(v / total * 100) : 0; return ' ' + ctx.label + ': ' + fmtType(v, unit) + ' (' + pct + '%)'; } } } } }
			});
		});
	}

	function loadTiles() {
		var r = range(selected);
		var q = endpoint + '?metric=summary&start_date=' + encodeURIComponent(r.start) + '&end_date=' + encodeURIComponent(r.end);
		return fetch(q, { credentials: 'same-origin' }).then(function (res) { return res.json(); }).then(function (j) {
			var t = j.tiles || {};
			var map = { tSales: 'sales', tOrders: 'orders', tAvg: 'avgCost', tInches: 'inches', tRush: 'rush', tTube: 'tube' };
			Object.keys(map).forEach(function (id) { var e = document.getElementById(id); if (e) { e.textContent = (t[map[id]] != null) ? t[map[id]] : ''; } });
		});
	}

	function select(key) {
		selected = key;
		KEYS.forEach(function (k) { document.getElementById('box-' + k).classList.toggle('selected', k === key); });
		KEYS.forEach(function (k) { if (charts[k]) { charts[k].resize(); } });
		loadTiles();
		store();
	}

	KEYS.forEach(function (key) {
		document.getElementById('box-' + key).addEventListener('click', function () { select(key); });
		document.getElementById('prev-' + key).addEventListener('click', function (e) { e.stopPropagation(); if (!canPrev(key)) { return; } step(key, -1); renderNav(key); loadPie(key); select(key); });
		document.getElementById('next-' + key).addEventListener('click', function (e) { e.stopPropagation(); if (!canNext(key)) { return; } step(key, 1); renderNav(key); loadPie(key); select(key); });
	});

	var elType = document.getElementById('statType');
	if (elType) { elType.addEventListener('change', function () { type = elType.value; KEYS.forEach(loadPie); store(); }); }

	var elReset = document.getElementById('statReset');
	if (elReset) { elReset.addEventListener('click', function () { window.location.href = window.location.pathname + '?reset=1'; }); }

	fetchAvailability().then(function () {
		KEYS.forEach(function (key) { renderNav(key); loadPie(key); });
		select(selected);
	});
}
