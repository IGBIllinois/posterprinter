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
