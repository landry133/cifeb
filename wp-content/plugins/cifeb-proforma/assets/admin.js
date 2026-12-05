(function () {
	'use strict';
	var $ = function (s, c) { return (c || document).querySelector(s); };
	var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
	var fmt = function (n) { return Math.round(n).toLocaleString('fr-FR').replace(/ | /g, ' '); };

	var prevModal = $('#cifeb-modal-preview');
	var mailModal = $('#cifeb-modal-mail');
	var form = $('#cifeb-pf-form');
	var state = { pdf: '', dl: '', mail: {} };

	function openModal(m) { m.hidden = false; document.body.style.overflow = 'hidden'; }
	function closeModals() {
		[prevModal, mailModal].forEach(function (m) { if (m) { m.hidden = true; } });
		document.body.style.overflow = '';
		var fr = $('#cifeb-prev-frame'); if (fr) { fr.src = 'about:blank'; }
	}
	function openPreview(url, dl, title) {
		$('#cifeb-prev-frame').src = url;
		$('#cifeb-prev-dl').href = dl;
		$('#cifeb-prev-title').textContent = 'Aperçu de la proforma' + (title ? ' ' + title : '');
		if (mailModal) { mailModal.hidden = true; }
		openModal(prevModal);
	}

	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-close]')) { closeModals(); }
		else if (e.target.classList && e.target.classList.contains('cifeb-modal')) { closeModals(); }
		var pb = e.target.closest('.cifeb-preview-btn');
		if (pb) { openPreview(pb.dataset.url, pb.dataset.dl, pb.dataset.title); }
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModals(); } });

	/* ---------- Liste : rien d'autre ---------- */
	if (!form) { return; }

	/* ---------- Page proforma ---------- */
	var tbody = $('#cifeb-lines');
	var tpl = $('#cifeb-line-tpl');
	var idx = $$('.cifeb-line', tbody).length;
	var dirty = $('#cifeb-dirty');
	var sendBtn = $('#cifeb-send-open');
	var reopen = $('#cifeb-reopen');

	state.pdf = form.dataset.pdf; state.dl = form.dataset.dl;
	try { state.mail = JSON.parse(form.dataset.mail || '{}'); } catch (e) { state.mail = {}; }

	function recalc() {
		var sub = 0;
		$$('.cifeb-line', tbody).forEach(function (tr) {
			var q = parseFloat($('.l-qty', tr).value) || 0;
			var p = parseFloat($('.l-pu', tr).value) || 0;
			$('.l-amount', tr).textContent = fmt(q * p);
			sub += q * p;
		});
		var d = parseFloat(form.discount.value) || 0;
		if (form.discount_type.value === 'percent') { d = sub * Math.min(100, d) / 100; }
		d = Math.min(d, sub);
		$('#t-sub').textContent = fmt(sub);
		$('#t-disc').textContent = fmt(d);
		$('#t-net').textContent = fmt(sub - d);
	}
	function markDirty() {
		if (state.pdf) { dirty.style.display = ''; sendBtn.disabled = true; reopen.disabled = false; }
		recalc();
	}
	form.addEventListener('input', markDirty);
	form.addEventListener('change', markDirty);
	$('#cifeb-add-line').addEventListener('click', function () {
		tbody.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, idx++));
		markDirty();
	});
	tbody.addEventListener('click', function (e) {
		if (e.target.closest('.cifeb-del-line')) {
			if ($$('.cifeb-line', tbody).length > 1) { e.target.closest('tr').remove(); markDirty(); }
		}
	});
	recalc();

	function post(action, data) {
		var fd = data instanceof FormData ? data : new FormData();
		fd.append('action', action); fd.append('nonce', CIFEB_PF.nonce); fd.append('id', form.dataset.id);
		return fetch(CIFEB_PF.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var btn = $('#cifeb-generate'), label = btn.textContent;
		btn.disabled = true; btn.textContent = 'Génération du PDF…';
		post('cifeb_pf_generate', new FormData(form)).then(function (res) {
			btn.disabled = false; btn.textContent = label;
			if (!res.success) { alert((res.data && res.data.message) || 'Erreur.'); return; }
			var d = res.data;
			state.pdf = d.preview; state.dl = d.download; state.mail = d.mail;
			form.number.value = d.number;
			$('#cifeb-status').innerHTML = d.status;
			dirty.style.display = 'none'; sendBtn.disabled = false;
			sendBtn.style.display = ''; reopen.style.display = '';
			openPreview(d.preview, d.download, d.number);
		}).catch(function () { btn.disabled = false; btn.textContent = label; alert('Erreur de connexion.'); });
	});

	reopen.addEventListener('click', function () {
		if (state.pdf) { openPreview(state.pdf, state.dl, form.number.value); }
	});

	function openMail() {
		$('#m-to').value = state.mail.to || '';
		$('#m-cc').value = state.mail.cc || '';
		$('#m-subject').value = state.mail.subject || '';
		$('#m-body').value = state.mail.body || '';
		var r = $('#m-result'); r.hidden = true;
		$('#m-send').disabled = false;
		prevModal.hidden = true;
		openModal(mailModal);
	}
	sendBtn.addEventListener('click', openMail);
	$('#cifeb-prev-next').addEventListener('click', openMail);
	$('#m-preview').addEventListener('click', function () { openPreview(state.pdf, state.dl, form.number.value); });

	$('#m-send').addEventListener('click', function () {
		var btn = this, r = $('#m-result');
		var fd = new FormData();
		fd.append('to', $('#m-to').value); fd.append('cc', $('#m-cc').value);
		fd.append('subject', $('#m-subject').value); fd.append('body', $('#m-body').value);
		btn.disabled = true; btn.textContent = 'Envoi en cours…';
		post('cifeb_pf_send', fd).then(function (res) {
			btn.textContent = 'Envoyer l’e-mail';
			r.hidden = false;
			if (res.success) {
				r.className = 'cifeb-result ok'; r.textContent = '✓ ' + res.data.message;
				$('#cifeb-status').innerHTML = res.data.status;
				btn.textContent = 'Renvoyer'; btn.disabled = false;
			} else {
				r.className = 'cifeb-result ko'; r.textContent = (res.data && res.data.message) || 'Erreur.';
				btn.disabled = false;
			}
		}).catch(function () { btn.disabled = false; btn.textContent = 'Envoyer l’e-mail'; r.hidden = false; r.className = 'cifeb-result ko'; r.textContent = 'Erreur de connexion.'; });
	});
})();
