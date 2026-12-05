(function () {
	'use strict';
	var modal = document.getElementById('cifeb-eva-modal');
	if (!modal) { return; }
	var body = document.getElementById('cifeb-eva-d-body');
	var currentId = 0;
	var COLORS = { 1: '#dc2626', 2: '#f59e0b', 3: '#84cc16', 4: '#15803d' };

	function open() { modal.hidden = false; document.body.style.overflow = 'hidden'; }
	function close() { modal.hidden = true; document.body.style.overflow = ''; }

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text !== undefined && text !== null) { e.textContent = text; }
		return e;
	}
	function section(title) {
		var s = el('div', 'cifeb-eva-sec'); s.appendChild(el('h3', null, title)); body.appendChild(s); return s;
	}
	function ratings(sec, items, scale) {
		items.forEach(function (it) {
			var row = el('div', 'cifeb-eva-qrow');
			row.appendChild(el('span', null, it.label));
			var dots = el('span', 'dots');
			[1, 2, 3, 4].forEach(function (v) {
				var d = el('i', it.value === v ? 'on' : '', String(v));
				d.title = scale[v];
				if (it.value === v) { d.style.background = COLORS[v]; }
				dots.appendChild(d);
			});
			row.appendChild(dots); sec.appendChild(row);
		});
	}

	function render(d) {
		currentId = d.id;
		document.getElementById('cifeb-eva-flash').textContent = '';
		document.getElementById('cifeb-eva-d-title').textContent = d.title;
		body.textContent = '';
		var s1 = section('Informations générales');
		var kv = el('div', 'cifeb-eva-kv');
		d.info.forEach(function (p) { var c = el('div'); c.appendChild(el('b', null, p[0])); c.appendChild(el('span', null, p[1])); kv.appendChild(c); });
		s1.appendChild(kv);

		var s2 = section('Raisons de suivi de la formation');
		var chips = el('div', 'cifeb-eva-chips');
		if (d.reasons.length) { d.reasons.forEach(function (r) { chips.appendChild(el('span', null, r)); }); } else { chips.appendChild(el('span', null, 'Non précisé')); }
		s2.appendChild(chips);

		var s3 = section('Évaluation de la formation (1 à 4)');
		ratings(s3, d.criteria, d.scale1);

		var s4 = section('Qualité globale de la formation');
		var note = el('div', 'cifeb-eva-note', d.overall === null ? '—' : d.overall + ' / 10');
		if (d.overall !== null) { note.style.color = d.overall >= 9 ? '#15803d' : d.overall >= 7 ? '#16a34a' : d.overall >= 5 ? '#d97706' : '#dc2626'; }
		s4.appendChild(note); s4.appendChild(el('div', 'cifeb-eva-text', d.oc));

		var s5 = section('Satisfaction');
		ratings(s5, d.satisf, d.scale2);
		s5.appendChild(el('div', 'cifeb-eva-text', d.sc));
	}

	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-close]') || (e.target.classList && e.target.classList.contains('cifeb-eva-modal'))) { close(); return; }
		var b = e.target.closest('.cifeb-eva-details');
		if (!b) { return; }
		var fd = new FormData();
		fd.append('action', 'cifeb_eva_details'); fd.append('id', b.dataset.id); fd.append('nonce', CIFEB_EVA.nonce);
		fetch(CIFEB_EVA.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) { if (res.success) { render(res.data); open(); } else { alert((res.data && res.data.message) || 'Erreur.'); } });
	});
	var resend = document.getElementById('cifeb-eva-resend');
	resend.addEventListener('click', function () {
		var flash = document.getElementById('cifeb-eva-flash'), old = resend.textContent;
		resend.disabled = true; resend.textContent = 'Envoi…'; flash.textContent = '';
		var fd = new FormData();
		fd.append('action', 'cifeb_eva_resend'); fd.append('id', currentId); fd.append('nonce', CIFEB_EVA.nonce);
		fetch(CIFEB_EVA.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				resend.disabled = false; resend.textContent = old;
				flash.className = 'cifeb-eva-flash ' + (res.success ? 'ok' : 'ko');
				flash.textContent = (res.success ? '✓ ' : '') + ((res.data && res.data.message) || '');
				if (res.success) {
					var cell = document.querySelector('td[data-mail="' + currentId + '"]');
					if (cell) { cell.innerHTML = '<span class="cifeb-eva-ok" title="Notification envoyée">✔</span>'; }
				}
			})
			.catch(function () { resend.disabled = false; resend.textContent = old; flash.className = 'cifeb-eva-flash ko'; flash.textContent = 'Erreur de connexion.'; });
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
})();
