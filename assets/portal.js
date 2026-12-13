/* Al-Ihssan Schulportal: kleine Helfer ohne Abhängigkeiten. */
(function () {
	'use strict';
	var counts = (window.AIS && AIS.counts) || [];

	// Sure gewählt → Versanzahl als Höchstwert setzen.
	document.querySelectorAll('[data-surah]').forEach(function (sel) {
		var form = sel.closest('form');
		var from = form.querySelector('[data-from]');
		var to = form.querySelector('[data-to]');
		function apply(resetTo) {
			var max = counts[parseInt(sel.value, 10) - 1] || 1;
			from.max = max; to.max = max;
			if (parseInt(from.value, 10) > max) { from.value = 1; }
			if (resetTo || parseInt(to.value, 10) > max) { to.value = max; }
		}
		sel.addEventListener('change', function () { from.value = 1; apply(true); });
		from.addEventListener('change', function () {
			if (parseInt(to.value, 10) < parseInt(from.value, 10)) { to.value = from.value; }
		});
		apply(!to.hasAttribute('data-keep'));
	});

	// Alle als anwesend markieren (nur leere Zeilen).
	document.querySelectorAll('[data-all-present]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			btn.closest('form').querySelectorAll('.ais-att li').forEach(function (li) {
				if (!li.querySelector('input:checked')) {
					var p = li.querySelector('input[value="p"]');
					if (p) { p.checked = true; }
				}
			});
		});
	});

	// Datum/Klasse ändern → sofort laden.
	document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
		el.addEventListener('change', function () { el.form.submit(); });
	});

	// Löschen bestätigen.
	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-confirm]');
		if (b && !window.confirm((window.AIS && AIS.confirm) || 'OK?')) { e.preventDefault(); }
	});
})();

/* Web-App: Service Worker und Hinweis „Als App installieren“. */
(function () {
	'use strict';
	var cfg = window.AIS || {};
	if ('serviceWorker' in navigator && cfg.sw && window.isSecureContext) {
		navigator.serviceWorker.register(cfg.sw, { scope: cfg.scope }).catch(function () {});
	}
	var box = document.querySelector('[data-ais-install]');
	if (!box) { return; }
	var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
	var KEY = 'aisInstallLater';
	var later = parseInt(localStorage.getItem(KEY) || '0', 10);
	if (standalone || Date.now() < later) { return; }
	var ua = navigator.userAgent;
	var ios = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	var android = /android/i.test(ua);
	var btn = box.querySelector('[data-ais-install-btn]');
	var deferred = null;
	function show(os) {
		box.querySelectorAll('[data-os]').forEach(function (ol) { ol.hidden = ol.getAttribute('data-os') !== os; });
		box.hidden = false;
	}
	if (ios) { show('ios'); }
	else if (android) { show('android'); }
	window.addEventListener('beforeinstallprompt', function (e) {
		e.preventDefault();
		deferred = e;
		btn.hidden = false;
		box.querySelectorAll('[data-os]').forEach(function (ol) { ol.hidden = true; });
		box.hidden = false;
	});
	btn.addEventListener('click', function () {
		if (!deferred) { return; }
		deferred.prompt();
		deferred.userChoice.finally(function () { deferred = null; box.hidden = true; });
	});
	box.querySelector('[data-ais-install-later]').addEventListener('click', function () {
		localStorage.setItem(KEY, String(Date.now() + 14 * 864e5)); // 14 Tage nicht mehr zeigen.
		box.hidden = true;
	});
	window.addEventListener('appinstalled', function () { box.hidden = true; });
})();

/* 0.3.5: Einladungslink kopieren */
document.addEventListener('click', function (e) {
	var b = e.target.closest('[data-copy]');
	if (!b) { return; }
	var box = b.closest('.ais-linkbox'), inp = box && box.querySelector('[data-copy-src]');
	if (!inp) { return; }
	var done = function () { var t = b.textContent; b.textContent = b.getAttribute('data-done') || '✓'; setTimeout(function () { b.textContent = t; }, 2500); };
	if (navigator.clipboard && window.isSecureContext) {
		navigator.clipboard.writeText(inp.value).then(done, function () { inp.select(); document.execCommand('copy'); done(); });
	} else { inp.focus(); inp.select(); document.execCommand('copy'); done(); }
});

/* 0.4.0: Sure/Verse nur bei Aufgabentyp Hifz oder Lesen zeigen */
(function () {
	document.querySelectorAll('[data-task-quran]').forEach(function (box) {
		var form = box.closest('form');
		function sync() {
			var r = form.querySelector('[data-task-type]:checked');
			box.hidden = !(r && (r.value === 'hifz' || r.value === 'reading'));
		}
		form.querySelectorAll('[data-task-type]').forEach(function (r) { r.addEventListener('change', sync); });
		sync();
	});
})();

/* 0.6.0: Sprachaufnahme im Browser (MediaRecorder), Ausweg: Datei wählen */
(function () {
	var boxes = document.querySelectorAll('[data-rec]');
	if (!boxes.length) { return; }
	var canRec = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
	function pickType() {
		var c = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];
		for (var i = 0; i < c.length; i++) { if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(c[i])) { return c[i]; } }
		return '';
	}
	function fmt(s) { return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }
	boxes.forEach(function (box) {
		var bar = box.querySelector('.ais-rec__bar'), btn = box.querySelector('[data-rec-btn]'), label = btn.querySelector('span');
		var time = box.querySelector('[data-rec-time]'), play = box.querySelector('[data-rec-play]'), input = box.querySelector('[data-rec-input]');
		var form = box.closest('form'), submit = form.querySelector('button:not([type=button])');
		var max = parseInt(box.getAttribute('data-max'), 10) || 300, rec = null, chunks = [], timer = null, secs = 0, blob = null, url = null;
		function show(b) {
			if (url) { URL.revokeObjectURL(url); }
			url = URL.createObjectURL(b); play.src = url; play.hidden = false;
		}
		input.addEventListener('change', function () {
			blob = null;
			if (input.files && input.files[0]) { show(input.files[0]); }
		});
		if (!canRec) { return; }
		bar.hidden = false;
		function stop() { if (rec && rec.state !== 'inactive') { rec.stop(); } }
		btn.addEventListener('click', function () {
			if (rec && rec.state === 'recording') { stop(); return; }
			navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
				var type = pickType();
				try { rec = type ? new MediaRecorder(stream, { mimeType: type, audioBitsPerSecond: 64000 }) : new MediaRecorder(stream); } catch (e) { rec = new MediaRecorder(stream); }
				chunks = []; secs = 0; time.textContent = fmt(0);
				rec.ondataavailable = function (e) { if (e.data && e.data.size) { chunks.push(e.data); } };
				rec.onstop = function () {
					clearInterval(timer); stream.getTracks().forEach(function (t) { t.stop(); });
					box.classList.remove('is-rec'); if (submit) { submit.disabled = false; }
					var mt = (rec.mimeType || type || 'audio/webm').split(';')[0];
					var ext = mt.indexOf('mp4') > -1 ? 'm4a' : (mt.indexOf('ogg') > -1 ? 'ogg' : 'webm');
					blob = new Blob(chunks, { type: mt });
					label.textContent = box.getAttribute('data-l-again');
					show(blob);
					try {
						var dt = new DataTransfer(); dt.items.add(new File([blob], 'aufnahme.' + ext, { type: mt }));
						input.files = dt.files; blob = null; // Datei steckt jetzt im normalen Feld.
					} catch (e) { blob.name = 'aufnahme.' + ext; }
				};
				rec.start(1000);
				box.classList.add('is-rec'); label.textContent = box.getAttribute('data-l-stop');
				if (submit) { submit.disabled = true; }
				timer = setInterval(function () { secs++; time.textContent = fmt(secs) + ' / ' + fmt(max); if (secs >= max) { stop(); } }, 1000);
			}, function () { time.textContent = box.getAttribute('data-l-denied'); });
		});
		// Ältere Browser ohne DataTransfer: Formular samt Aufnahme selbst senden.
		form.addEventListener('submit', function (e) {
			if (!blob) { return; }
			e.preventDefault();
			var fd = new FormData(form); fd.set('audio', blob, blob.name || 'aufnahme.webm');
			if (submit) { submit.disabled = true; }
			fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { location.href = r.url; }, function () { form.submit(); });
		});
	});
})();

/* 0.8.0: Hausaufgaben der Woche – Vorlagen, Buchstaben-Feld, Gruppe gewechselt */
(function () {
	var order = 'أبتثجحخدذرزسشصضطظعغفقكلمنهوي';
	function letters(v) {
		v = v.replace(/[اإآ]/g, 'أ');
		var out = [];
		for (var i = 0; i < order.length; i++) { if (v.indexOf(order[i]) > -1) { out.push(order[i]); } }
		return out;
	}
	document.querySelectorAll('.ais-wk-form').forEach(function (form) {
		var box = form.querySelector('[data-wk-letters]');
		var inp = form.querySelector('[data-wk-letters-input]');
		function paint() {
			var on = letters(inp.value);
			box.querySelectorAll('[data-letter]').forEach(function (b) { b.classList.toggle('is-on', on.indexOf(b.getAttribute('data-letter')) > -1); });
		}
		function syncType() {
			var r = form.querySelector('[data-task-type]:checked');
			box.hidden = !(r && r.value === 'letters');
		}
		box.querySelectorAll('[data-letter]').forEach(function (b) {
			b.addEventListener('click', function () {
				var on = letters(inp.value), l = b.getAttribute('data-letter'), i = on.indexOf(l);
				if (i > -1) { on.splice(i, 1); } else { on.push(l); }
				inp.value = letters(on.join('')).join(' ');
				paint();
			});
		});
		inp.addEventListener('input', paint);
		form.querySelectorAll('[data-task-type]').forEach(function (r) { r.addEventListener('change', syncType); });
		syncType();
		// Vorlage: Art, Titel, Seite, Häufigkeit vorbelegen.
		form.querySelectorAll('[data-wk-tpl]').forEach(function (b) {
			b.addEventListener('click', function () {
				var t = form.querySelector('[data-task-type][value="' + b.getAttribute('data-type') + '"]');
				if (t) { t.checked = true; t.dispatchEvent(new Event('change')); }
				form.querySelector('[data-wk-title]').value = b.getAttribute('data-title');
				var page = form.querySelector('[data-wk-page]');
				if (b.getAttribute('data-page') === '0') { page.value = ''; }
				form.querySelector('[data-wk-per]').value = b.getAttribute('data-per');
				form.querySelectorAll('[data-wk-tpl]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
				(b.getAttribute('data-page') === '1' ? page : form.querySelector('[data-wk-title]')).focus();
			});
		});
		// Andere Gruppe gewählt → Einzelauswahl zurücksetzen.
		var grp = form.querySelector('[data-wk-group]');
		if (grp) {
			grp.addEventListener('change', function () {
				form.querySelectorAll('.ais-wk-who input[type=checkbox]').forEach(function (c) { c.checked = false; });
			});
		}
	});
})();

/* 0.9.0: Sure wählen → sofort speichern; nach Änderung zur Koran-Liste springen */
(function () {
	document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
		s.addEventListener('change', function () { if (s.value) { s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit(); } });
	});
	var p = new URLSearchParams(location.search), el = null;
	if (p.get('f') === 'q') { el = document.getElementById('koran'); }
	if (p.get('imp') === '1') { el = document.getElementById('import'); }
	if (el) { el.open = true; setTimeout(function () { el.scrollIntoView({ block: 'start' }); }, 50); }
})();
