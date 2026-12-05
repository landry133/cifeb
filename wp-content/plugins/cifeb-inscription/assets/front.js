(function () {
	'use strict';
	var REQUIRED_MSG = 'Ce champ est obligatoire.';

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form.classList || !form.classList.contains('cifeb-ins-form')) { return; }
		e.preventDefault();
		var msg = form.querySelector('.cifeb-ins-msg');
		var btn = form.querySelector('button[type=submit]');
		form.querySelectorAll('.cifeb-ins-err').forEach(function (n) { n.remove(); });
		form.querySelectorAll('.cifeb-ins-invalid').forEach(function (n) { n.classList.remove('cifeb-ins-invalid'); });
		msg.className = 'cifeb-ins-msg';

		var errors = {};
		form.querySelectorAll('[required]').forEach(function (el) {
			if (el.type === 'checkbox') {
				if (!el.checked) { errors[el.name] = 'Vous devez accepter les conditions générales.'; }
			} else if (!el.value.trim()) {
				errors[el.name] = REQUIRED_MSG;
			} else if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim())) {
				errors[el.name] = 'Adresse e-mail invalide.';
			}
		});
		form.querySelectorAll('input[type=tel]').forEach(function (el) {
			if (el.value.trim() && !/^[0-9+().\s-]{6,25}$/.test(el.value.trim())) { errors[el.name] = 'Numéro invalide (chiffres, +, espaces uniquement).'; }
		});
		if (Object.keys(errors).length) { show(form, msg, { message: 'Veuillez corriger les champs signalés.', fields: errors }, true); return; }

		btn.disabled = true;
		fetch(CIFEB_INS.ajax, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.disabled = false;
				if (res.success) {
					form.reset();
					msg.className = 'cifeb-ins-msg ok';
					msg.textContent = res.data.message;
					msg.scrollIntoView({ behavior: 'smooth', block: 'center' });
				} else {
					show(form, msg, res.data || {}, true);
				}
			})
			.catch(function () {
				btn.disabled = false;
				msg.className = 'cifeb-ins-msg ko';
				msg.textContent = 'Erreur de connexion. Veuillez réessayer.';
			});
	});

	function show(form, msg, data, scroll) {
		msg.className = 'cifeb-ins-msg ko';
		msg.textContent = data.message || 'Une erreur est survenue.';
		var first = null;
		Object.keys(data.fields || {}).forEach(function (name) {
			var input = form.elements[name];
			if (!input) { return; }
			var host = input.type === 'checkbox' ? input.closest('label') : input;
			input.classList.add('cifeb-ins-invalid');
			var s = document.createElement('span');
			s.className = 'cifeb-ins-err';
			s.textContent = data.fields[name];
			host.parentNode.appendChild(s);
			if (!first) { first = input; }
		});
		if (scroll && first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); first.focus({ preventScroll: true }); }
	}
})();
