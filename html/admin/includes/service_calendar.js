/*
 * service_calendar.js - admin "no service" month calendar.
 *
 * Renders entirely from one state object so the view modes (per-day zoom,
 * delete-range selection) stay mutually exclusive and can't collide. Reads
 * window.NS_DATA (entries, month, today, types, priority). View interactions
 * (month nav, zoom, range selection) are client-only; anything that changes
 * data fills a hidden form and submits, reloading the page with fresh state.
 */
(function () {
	'use strict';
	var D = window.NS_DATA || { entries: [], month: '', today: '', types: [], priority: [] };
	var TYPE_CLASS = { 'Holiday': 'ns-holiday', 'Maintenance': 'ns-maint', 'No Service': 'ns-generic' };
	var MAX_LANES = 3;
	var BAR_H = 1.15, BAR_GAP = 0.18;   // rem

	var state = { month: D.month, zoom: null, del: false, rStart: null, rEnd: null, editing: false };

	// ---- date helpers (local, no timezone drift) ----
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function parse(iso) { var p = iso.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
	function fmt(dt) { return dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate()); }
	function addDays(iso, n) { var d = parse(iso); d.setDate(d.getDate() + n); return fmt(d); }
	function prio(type) { var i = D.priority.indexOf(type); return i < 0 ? 99 : i; }

	function byDate() {
		var m = {};
		D.entries.forEach(function (e) { (m[e.date] = m[e.date] || []).push(e); });
		Object.keys(m).forEach(function (k) { m[k].sort(function (a, b) { return prio(a.type) - prio(b.type); }); });
		return m;
	}

	// contiguous same-type date runs -> {type,start,end}
	function buildRanges() {
		var byType = {};
		D.entries.forEach(function (e) { (byType[e.type] = byType[e.type] || []).push(e.date); });
		var out = [];
		Object.keys(byType).forEach(function (type) {
			var ds = byType[type].slice().sort();
			var i = 0;
			while (i < ds.length) {
				var s = ds[i], e = ds[i];
				while (i + 1 < ds.length && addDays(e, 1) === ds[i + 1]) { e = ds[i + 1]; i++; }
				out.push({ type: type, start: s, end: e });
				i++;
			}
		});
		return out;
	}

	// ---- render ----
	function render() {
		var cal = document.getElementById('nsCal');
		if (!cal) { return; }
		cal.innerHTML = '';
		var mp = state.month.split('-'), Y = +mp[0], M = +mp[1];
		document.getElementById('nsMonthLabel').textContent =
			parse(state.month + '-01').toLocaleDateString('en-US', { month: 'long', year: 'numeric' });

		var dow = document.createElement('div'); dow.className = 'cal-dow';
		['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].forEach(function (d) {
			var c = document.createElement('div'); c.textContent = d; dow.appendChild(c);
		});
		cal.appendChild(dow);

		var first = new Date(Y, M - 1, 1);
		var cur = new Date(first); cur.setDate(1 - first.getDay());
		var ranges = buildRanges(), bd = byDate();
		for (var w = 0; w < 6; w++) {
			var weekDates = [];
			for (var i = 0; i < 7; i++) { weekDates.push(fmt(cur)); cur.setDate(cur.getDate() + 1); }
			cal.appendChild(renderWeek(weekDates, ranges, bd, M));
		}
		syncDeleteModeUI();
	}

	function renderWeek(weekDates, ranges, bd, curMonth) {
		var week = document.createElement('div'); week.className = 'cal-week';
		var ws = weekDates[0], we = weekDates[6];

		// range -> segments within this week, with lanes
		var segs = [];
		ranges.forEach(function (r) {
			if (r.end < ws || r.start > we) { return; }
			var s = r.start < ws ? ws : r.start, e = r.end > we ? we : r.end;
			segs.push({ type: r.type, c0: weekDates.indexOf(s), c1: weekDates.indexOf(e),
				roundL: (r.start >= ws), roundR: (r.end <= we) });
		});
		segs.sort(function (a, b) { return a.c0 - b.c0 || prio(a.type) - prio(b.type); });
		var lanes = [];
		segs.forEach(function (sg) {
			for (var L = 0; L < lanes.length; L++) { if (lanes[L] < sg.c0) { sg.lane = L; lanes[L] = sg.c1; return; } }
			sg.lane = lanes.length; lanes.push(sg.c1);
		});
		var reserved = Math.min(lanes.length, MAX_LANES) * (BAR_H + BAR_GAP);

		weekDates.forEach(function (diso) {
			var day = document.createElement('div'); day.className = 'cal-day';
			var dd = parse(diso);
			if (dd.getMonth() + 1 !== curMonth) { day.className += ' other-month'; }
			if (diso === D.today) { day.className += ' is-today'; }
			day.dataset.date = diso;
			day.style.minHeight = Math.max(6.5, 1.6 + reserved + 0.5) + 'rem';

			var num = document.createElement('span'); num.className = 'cal-day-num'; num.textContent = dd.getDate();
			day.appendChild(num);

			if (diso === state.zoom) { day.className += ' zoom'; buildZoom(day, diso, bd[diso] || []); }
			week.appendChild(day);
		});

		// Bar layer always draws. A zoomed day (z-index 30) sits above the bars
		// and covers only its own column, so the rest of the week's range bars stay
		// visible behind the popped-out day instead of vanishing with it.
		{
			var layer = document.createElement('div'); layer.className = 'cal-bars'; layer.style.height = reserved + 'rem';
			segs.forEach(function (sg) {
				if (sg.lane >= MAX_LANES) { return; }
				var bar = document.createElement('div');
				bar.className = 'cal-bar ' + TYPE_CLASS[sg.type] + (sg.roundL ? ' round-l' : '') + (sg.roundR ? ' round-r' : '');
				bar.style.left = 'calc(' + (sg.c0 / 7 * 100) + '% + 2px)';
				bar.style.width = 'calc(' + ((sg.c1 - sg.c0 + 1) / 7 * 100) + '% - 4px)';
				bar.style.top = (sg.lane * (BAR_H + BAR_GAP)) + 'rem';
				bar.style.height = BAR_H + 'rem';
				bar.textContent = sg.type;
				layer.appendChild(bar);
			});
			// overflow indicator (4+ lanes; not expected with 3 types but kept safe)
			if (lanes.length > MAX_LANES) {
				var more = document.createElement('div'); more.className = 'cal-more';
				more.style.top = (MAX_LANES * (BAR_H + BAR_GAP)) + 'rem'; more.style.left = '4px';
				more.textContent = '+' + (lanes.length - MAX_LANES) + ' more';
				layer.appendChild(more);
			}
			week.appendChild(layer);
		}
		// delete-range selection overlay (above bars, doesn't hide them)
		if (state.del && state.rStart) {
			var cols = [];
			weekDates.forEach(function (diso, idx) { if (inSel(diso)) { cols.push(idx); } });
			if (cols.length) {
				var sc0 = Math.min.apply(null, cols), sc1 = Math.max.apply(null, cols);
				var box = document.createElement('div'); box.className = 'cal-sel-box';
				box.style.left = 'calc(' + (sc0 / 7 * 100) + '% + 1px)';
				box.style.width = 'calc(' + ((sc1 - sc0 + 1) / 7 * 100) + '% - 2px)';
				week.appendChild(box);
			}
		}
		return week;
	}

	function buildZoom(day, diso, entries) {
		var head = document.createElement('div'); head.className = 'cal-zoom-head';
		var dlabel = document.createElement('span'); dlabel.className = 'zh-date';
		dlabel.textContent = parse(diso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
		var x = document.createElement('button'); x.type = 'button'; x.className = 'zh-btn'; x.innerHTML = '&times;';
		x.addEventListener('click', function (ev) { ev.stopPropagation(); state.zoom = null; render(); });
		head.appendChild(dlabel); head.appendChild(x);
		day.appendChild(head);

		if (!entries.length) {
			var none = document.createElement('div'); none.className = 'cal-note-none'; none.textContent = 'No no-service';
			day.appendChild(none);
			return;
		}
		var present = entries.map(function (e) { return e.type; });
		entries.forEach(function (e) {
			var row = document.createElement('div'); row.className = 'cal-zoom-entry';
			var bar = document.createElement('div'); bar.className = 'cal-bar cal-zoom-bar ' + TYPE_CLASS[e.type];
			bar.textContent = e.type; if (e.comment) { bar.title = e.comment; }
			row.appendChild(bar);

			var ctrls = document.createElement('div'); ctrls.className = 'cal-entry-ctrls';
			var avail = D.types.filter(function (t) { return present.indexOf(t) < 0; });
			if (avail.length) {
				var sel = document.createElement('select'); sel.className = 'form-select form-select-sm';
				var ph = document.createElement('option'); ph.value = ''; ph.textContent = 'Change type\u2026'; sel.appendChild(ph);
				avail.forEach(function (ty) { var o = document.createElement('option'); o.value = ty; o.textContent = ty; sel.appendChild(o); });
				sel.addEventListener('click', function (ev) { ev.stopPropagation(); });
				sel.addEventListener('change', function () { if (sel.value) { submitChange(diso, e.type, sel.value); } });
				ctrls.appendChild(sel);
			} else {
				var note = document.createElement('span'); note.className = 'cal-note-none'; note.textContent = 'No other type';
				ctrls.appendChild(note);
			}
			var del = document.createElement('button'); del.type = 'button'; del.className = 'btn btn-danger btn-sm'; del.textContent = 'Delete';
			del.addEventListener('click', function (ev) {
				ev.stopPropagation();
				confirmBox('Remove ' + e.type + ' on ' + diso + '?', function () { submitDeleteDay(diso, e.type); });
			});
			ctrls.appendChild(del);
			row.appendChild(ctrls);

			// click a no-service entry to select it and reveal its controls
			bar.addEventListener('click', function (ev) {
				ev.stopPropagation();
				var turnOn = !row.classList.contains('sel');
				Array.prototype.forEach.call(day.querySelectorAll('.cal-zoom-entry'), function (r) { r.classList.remove('sel'); });
				if (turnOn) { row.classList.add('sel'); }
			});
			day.appendChild(row);
		});
	}

	// ---- selection (delete-range mode) ----
	function inSel(diso) {
		if (!state.rStart) { return false; }
		var a = state.rStart, b = state.rEnd || state.rStart;
		if (a > b) { var t = a; a = b; b = t; }
		return diso >= a && diso <= b;
	}

	// ---- submit helpers ----
	function setMonthFields() {
		document.getElementById('nsMonth').value = state.month;
		Array.prototype.forEach.call(document.querySelectorAll('.nsMonthField'), function (f) { f.value = state.month; });
	}
	function submitDeleteDay(diso, type) {
		setMonthFields();
		document.getElementById('ddDate').value = diso;
		document.getElementById('ddType').value = type || '';
		document.getElementById('nsDelDayForm').submit();
	}
	function submitChange(diso, oldType, newType) {
		setMonthFields();
		document.getElementById('ctDate').value = diso;
		document.getElementById('ctOld').value = oldType;
		document.getElementById('ctNew').value = newType;
		document.getElementById('nsChangeForm').submit();
	}
	function submitDeleteRange(a, b) {
		setMonthFields();
		document.getElementById('drStart').value = a;
		document.getElementById('drEnd').value = b;
		document.getElementById('nsDelRangeForm').submit();
	}

	// ---- confirm modal ----
	function confirmBox(text, onYes) {
		var m = document.getElementById('nsConfirm');
		document.getElementById('nsConfirmText').textContent = text;
		m.style.display = 'flex';
		var yes = document.getElementById('nsConfirmYes'), no = document.getElementById('nsConfirmNo');
		function cleanup() { m.style.display = 'none'; yes.onclick = null; no.onclick = null; }
		yes.onclick = function () { cleanup(); onYes(); };
		no.onclick = cleanup;
	}

	// ---- toolbar: invalid warnings ----
	var msgTimer = null;
	function toolbarError(fieldId, text) {
		var box = document.getElementById('nsToolbarMsg');
		box.textContent = text; box.style.display = ''; box.style.opacity = '1';
		if (fieldId) { var f = document.getElementById(fieldId); if (f) { f.classList.add('cal-invalid'); } }
		if (msgTimer) { clearTimeout(msgTimer); }
		msgTimer = setTimeout(function () {
			box.style.opacity = '0';
			setTimeout(function () { box.style.display = 'none'; }, 650);
			clearInvalid();
		}, 5000);
	}
	function clearInvalid() {
		Array.prototype.forEach.call(document.querySelectorAll('.cal-invalid'), function (f) { f.classList.remove('cal-invalid'); });
	}

	// ---- delete-range mode UI ----
	function syncDeleteModeUI() {
		var tb = document.getElementById('nsAddForm');
		var addBtn = document.getElementById('nsAddBtn');
		var delBtn = document.getElementById('nsDelRangeBtn');
		var resetBtn = document.getElementById('nsResetBtn');
		if (state.del) {
			tb.classList.add('del-mode');
			addBtn.textContent = 'Delete'; addBtn.classList.remove('btn-primary'); addBtn.classList.add('btn-danger');
			delBtn.textContent = 'Reset'; delBtn.classList.remove('btn-outline-danger'); delBtn.classList.add('btn-outline-secondary');
			if (resetBtn) { resetBtn.style.display = 'none'; }
		} else {
			tb.classList.remove('del-mode');
			addBtn.textContent = 'Add'; addBtn.classList.add('btn-primary'); addBtn.classList.remove('btn-danger');
			delBtn.textContent = 'Delete range'; delBtn.classList.add('btn-outline-danger'); delBtn.classList.remove('btn-outline-secondary');
			if (resetBtn) { resetBtn.style.display = ''; }
		}
	}

	function enterDeleteMode() {
		state.del = true; state.zoom = null; state.editing = false; state.rStart = null; state.rEnd = null;
		render();
	}
	function exitDeleteMode() {
		state.del = false; state.rStart = null; state.rEnd = null;
		render();
	}

	// ---- wire up ----
	function init() {
		render();

		// start enables optional end
		var dStart = document.getElementById('dStart'), dEnd = document.getElementById('dEnd');
		dStart.addEventListener('input', function () {
			dEnd.disabled = !dStart.value;
			if (dStart.value) { dEnd.min = dStart.value; }
			clearInvalid();
		});
		if (dStart.value) { dEnd.disabled = false; dEnd.min = dStart.value; }   // preserved re-render

		// overlap confirm: an add that hits active orders comes back with NS_PENDING
		if (window.NS_PENDING && window.NS_PENDING.length) {
			var ol = document.getElementById('nsOverlap'), list = document.getElementById('nsOverlapList');
			list.innerHTML = '';
			window.NS_PENDING.forEach(function (o) {
				var li = document.createElement('li');
				li.textContent = 'Order #' + o.id + ' — ' + o.email + ' — ready-by ' + o.pickup + ' (' + o.status + ')';
				list.appendChild(li);
			});
			ol.style.display = 'flex';
			document.getElementById('nsOverlapConfirm').addEventListener('click', function () {
				document.getElementById('nsConfirmOverlap').value = '1';
				document.getElementById('nsAddForm').submit();
			});
			document.getElementById('nsOverlapCancel').addEventListener('click', function () { ol.style.display = 'none'; });
		}

		// add (or, in delete mode, delete the selected range)
		document.getElementById('nsAddForm').addEventListener('submit', function (ev) {
			if (state.del) {
				ev.preventDefault();
				if (!state.rStart) { toolbarError(null, 'Click a day (and optionally a second) to choose what to delete.'); return; }
				var a = state.rStart, b = state.rEnd || state.rStart; if (a > b) { var t = a; a = b; b = t; }
				confirmBox('Remove all no-service from ' + a + ' to ' + b + '?', function () { submitDeleteRange(a, b); });
				return;
			}
			// normal add validation
			if (!dStart.value) { ev.preventDefault(); toolbarError('dStart', 'Please choose a start date.'); return; }
			var touchesPast = dStart.value < D.today || (dEnd.value && dEnd.value < D.today);
			if (touchesPast && !document.getElementById('dComment').value.trim()) {
				ev.preventDefault(); toolbarError('dComment', 'A comment is required for retroactive (past) days.'); return;
			}
			setMonthFields();   // preserve the viewed month through the reload
		});

		// reset clears the toolbar inputs (never auto-cleared on error)
		document.getElementById('nsResetBtn').addEventListener('click', function () {
			dStart.value = ''; dEnd.value = ''; dEnd.disabled = true;
			document.getElementById('dComment').value = '';
			document.getElementById('dType').selectedIndex = Math.max(0, D.types.indexOf('No Service'));
			clearInvalid();
			var box = document.getElementById('nsToolbarMsg'); box.style.display = 'none';
		});

		// delete-range toggle
		document.getElementById('nsDelRangeBtn').addEventListener('click', function () {
			if (state.del) { exitDeleteMode(); } else { enterDeleteMode(); }
		});

		// month nav
		document.getElementById('nsPrev').addEventListener('click', function () { shiftMonth(-1); });
		document.getElementById('nsNext').addEventListener('click', function () { shiftMonth(1); });
		document.getElementById('nsToday').addEventListener('click', function () {
			state.month = D.today.slice(0, 7); state.zoom = null; state.editing = false; render();
		});

		// calendar clicks: delete-range selection, or per-day zoom
		document.getElementById('nsCal').addEventListener('click', function (ev) {
			var day = ev.target.closest ? ev.target.closest('.cal-day') : null;
			if (!day) { return; }
			var diso = day.dataset.date;
			if (state.del) {
				if (!state.rStart || state.rEnd) { state.rStart = diso; state.rEnd = null; }
				else { state.rEnd = diso; }
				render();
				return;
			}
			// zoom toggle (ignore clicks that came from zoom controls - they stopPropagation)
			state.zoom = (state.zoom === diso) ? null : diso;
			state.editing = false;
			render();
		});

		// list remove buttons (specific date+type)
		Array.prototype.forEach.call(document.querySelectorAll('.ns-list-del'), function (btn) {
			btn.addEventListener('click', function () {
				confirmBox('Remove ' + btn.dataset.type + ' on ' + btn.dataset.date + '?', function () {
					submitDeleteDay(btn.dataset.date, btn.dataset.type);
				});
			});
		});
	}

	function shiftMonth(delta) {
		var mp = state.month.split('-'), Y = +mp[0], M = +mp[1] - 1 + delta;
		var d = new Date(Y, M, 1);
		state.month = d.getFullYear() + '-' + pad(d.getMonth() + 1);
		state.zoom = null; state.editing = false;
		render();
	}

	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
