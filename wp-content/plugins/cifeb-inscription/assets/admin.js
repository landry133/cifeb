(function () {
	'use strict';
	var $ = function (s, c) { return (c || document).querySelector(s); };
	var dModal = $('#cifeb-ins-modal-details');
	var pModal = $('#cifeb-ins-modal-pdf');
	if (!dModal) { return; }
	var current = null;

	function open(m) { m.hidden = false; document.body.style.overflow = 'hidden'; }
	function closeAll() {
		dModal.hidden = true; pModal.hidden = true; document.body.style.overflow = '';
		$('#cifeb-ins-frame').src = 'about:blank';
	}
	function showPdf(url, dl, title) {
		$('#cifeb-ins-frame').src = url;
		$('#cifeb-ins-dl').href = dl;
		$('#cifeb-ins-p-title').textContent = 'PDF de l’inscription ' + (title || '');
		dModal.hidden = true;
		open(pModal);
	}

	function post(data) {
		var fd = new FormData();
		Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		fd.append('nonce', CIFEB_INS.nonce);
		return fetch(CIFEB_INS.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}

	function flash(text, ok) {
		var body = $('#cifeb-ins-d-body');
		var old = $('.cifeb-ins-flash', body); if (old) { old.remove(); }
		var f = document.createElement('div');
		f.className = 'cifeb-ins-flash ' + (ok ? 'ok' : 'ko');
		f.textContent = text;
		body.insertBefore(f, body.firstChild);
	}

	function render(d, keepFlash) {
		current = d;
		$('#cifeb-ins-d-title').textContent = d.title;
		var body = $('#cifeb-ins-d-body');
		body.textContent = '';
		d.sections.forEach(function (sec) {
			var wrap = document.createElement('div'); wrap.className = 'cifeb-ins-sec';
			var h = document.createElement('h3'); h.textContent = sec.title; wrap.appendChild(h);
			var grid = document.createElement('div'); grid.className = 'cifeb-ins-kv';
			sec.rows.forEach(function (row) {
				var cell = document.createElement('div'); if (row.wide) { cell.className = 'wide'; }
				var b = document.createElement('b'); b.textContent = row.label;
				var s = document.createElement('span'); s.textContent = row.value;
				cell.appendChild(b); cell.appendChild(s); grid.appendChild(cell);
			});
			wrap.appendChild(grid); body.appendChild(wrap);
		});
		$('#cifeb-ins-toggle').textContent = d.status === 'processed' ? 'Marquer comme non traitée' : 'Marquer comme traitée';
		$('#cifeb-ins-viewpdf').style.display = d.pdf ? '' : 'none';
	}

	function updateRow(id, badge) {
		var row = document.querySelector('tr[data-id="' + id + '"] .cifeb-ins-status');
		if (row && badge) { row.innerHTML = badge; }
	}

	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-close]') || (e.target.classList && e.target.classList.contains('cifeb-ins-modal'))) { closeAll(); return; }
		var db = e.target.closest('.cifeb-ins-details');
		if (db) {
			post({ action: 'cifeb_ins_details', id: db.dataset.id }).then(function (res) {
				if (!res.success) { alert((res.data && res.data.message) || 'Erreur.'); return; }
				render(res.data); open(dModal);
			});
			return;
		}
		var pb = e.target.closest('.cifeb-ins-pdfbtn');
		if (pb) { showPdf(pb.dataset.url, pb.dataset.dl, pb.dataset.title); }
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeAll(); } });

	$('#cifeb-ins-viewpdf').addEventListener('click', function () {
		if (current && current.pdf) { showPdf(current.pdf, current.download, 'n°' + current.id); }
	});

	function act(doIt, btn, label) {
		if (!current) { return; }
		var old = btn.textContent; btn.disabled = true; btn.textContent = label;
		post({ action: 'cifeb_ins_action', id: current.id, do: doIt }).then(function (res) {
			btn.disabled = false; btn.textContent = old;
			if (res.success) {
				render(res.data.data); flash(res.data.message, true); updateRow(current.id, res.data.badge);
			} else {
				flash((res.data && res.data.message) || 'Erreur.', false);
			}
		}).catch(function () { btn.disabled = false; btn.textContent = old; flash('Erreur de connexion.', false); });
	}
	$('#cifeb-ins-regen').addEventListener('click', function () { act('regen', this, 'Génération…'); });
	$('#cifeb-ins-resend').addEventListener('click', function () { act('resend', this, 'Envoi…'); });
	$('#cifeb-ins-toggle').addEventListener('click', function () { act('toggle', this, '…'); });
})();
