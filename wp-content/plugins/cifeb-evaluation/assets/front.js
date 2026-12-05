(function () {
	'use strict';

	document.addEventListener('change', function (e) {
		var row = e.target.closest && e.target.closest('.cifeb-eva-row');
		if (row) {
			row.classList.remove('cifeb-eva-bad');
			var err = row.querySelector('.cifeb-eva-err'); if (err) { err.remove(); }
		}
	});

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form.classList || !form.classList.contains('cifeb-eva-form')) { return; }
		e.preventDefault();
		var msg = form.querySelector('.cifeb-eva-msg');
		var btn = form.querySelector('button[type=submit]');
		form.querySelectorAll('.cifeb-eva-err').forEach(function (n) { n.remove(); });
		form.querySelectorAll('.cifeb-eva-invalid').forEach(function (n) { n.classList.remove('cifeb-eva-invalid'); });
		form.querySelectorAll('.cifeb-eva-bad').forEach(function (n) { n.classList.remove('cifeb-eva-bad'); });
		msg.className = 'cifeb-eva-msg';

		var errors = {};
		['participant', 'formation', 'trainers', 'date_from'].forEach(function (n) {
			if (!form.elements[n].value.trim()) { errors[n] = 'Ce champ est obligatoire.'; }
		});
		var em = form.elements.email.value.trim();
		if (em && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) { errors.email = 'Adresse e-mail invalide.'; }
		form.querySelectorAll('.cifeb-eva-row').forEach(function (row) {
			var key = row.dataset.q;
			if (!form.querySelector('input[name="' + key + '"]:checked')) { errors[key] = 'Merci de choisir une valeur.'; }
		});
		if (!form.elements.certify.checked) { errors.certify = 'Merci de confirmer.'; }
		if (Object.keys(errors).length) { show(form, msg, { message: 'Veuillez compléter les éléments signalés.', fields: errors }); return; }

		btn.disabled = true;
		fetch(CIFEB_EVA.ajax, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.disabled = false;
				if (res.success) {
					form.reset();
					msg.className = 'cifeb-eva-msg ok';
					msg.textContent = res.data.message;
					msg.scrollIntoView({ behavior: 'smooth', block: 'center' });
				} else {
					show(form, msg, res.data || {});
				}
			})
			.catch(function () {
				btn.disabled = false;
				msg.className = 'cifeb-eva-msg ko';
				msg.textContent = 'Erreur de connexion. Veuillez réessayer.';
			});
	});

	function show(form, msg, data) {
		msg.className = 'cifeb-eva-msg ko';
		msg.textContent = data.message || 'Une erreur est survenue.';
		var first = null;
		Object.keys(data.fields || {}).forEach(function (name) {
			var row = form.querySelector('.cifeb-eva-row[data-q="' + name + '"]');
			var host, target;
			if (row) {
				row.classList.add('cifeb-eva-bad'); target = row;
			} else if (name === 'certify') {
				target = form.querySelector('.cifeb-eva-terms');
			} else {
				var input = form.elements[name];
				if (!input) { return; }
				input.classList.add('cifeb-eva-invalid');
				var s = document.createElement('span');
				s.className = 'cifeb-eva-err'; s.textContent = data.fields[name];
				input.parentNode.appendChild(s);
				target = input;
			}
			if (name === 'certify') {
				var s2 = document.createElement('span'); s2.className = 'cifeb-eva-err'; s2.textContent = data.fields[name]; target.appendChild(s2);
			}
			if (!first) { first = target; }
		});
		if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
	}
})();
