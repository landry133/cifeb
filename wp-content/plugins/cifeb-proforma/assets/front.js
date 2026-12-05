(function () {
	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form.classList || !form.classList.contains('cifeb-pf-form')) { return; }
		e.preventDefault();
		var msg = form.querySelector('.cifeb-pf-msg');
		var btn = form.querySelector('button[type=submit]');
		form.querySelectorAll('.cifeb-pf-err').forEach(function (n) { n.remove(); });
		form.querySelectorAll('.cifeb-pf-invalid').forEach(function (n) { n.classList.remove('cifeb-pf-invalid'); });
		msg.className = 'cifeb-pf-msg';

		// Validation côté navigateur
		var errors = {};
		var req = {last_name:'Le nom est obligatoire.', first_name:'Le prénom est obligatoire.', company:'Le nom de l’entreprise est obligatoire.', location:'Le lieu de la formation est obligatoire.', period:'La période de formation est obligatoire.', invoice_to:'Précisez à qui la facture est adressée.'};
		Object.keys(req).forEach(function (k) { if (!form[k].value.trim()) { errors[k] = req[k]; } });
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.value.trim())) { errors.email = 'Veuillez saisir une adresse e-mail valide.'; }
		if (!form.theme.value.trim()) { errors.theme = 'Le thème de formation est obligatoire.'; }
		if (Object.keys(errors).length) { showErrors(form, msg, { message: 'Veuillez corriger les champs signalés.', fields: errors }); return; }

		btn.disabled = true;
		fetch(CIFEB_PF.ajax, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.disabled = false;
				if (res.success) {
					form.reset();
					msg.className = 'cifeb-pf-msg ok';
					msg.textContent = res.data.message;
				} else {
					showErrors(form, msg, res.data || {});
				}
			})
			.catch(function () {
				btn.disabled = false;
				msg.className = 'cifeb-pf-msg ko';
				msg.textContent = 'Erreur de connexion. Veuillez réessayer.';
			});
	});

	function showErrors(form, msg, data) {
		msg.className = 'cifeb-pf-msg ko';
		msg.textContent = data.message || 'Une erreur est survenue.';
		Object.keys(data.fields || {}).forEach(function (name) {
			var input = form.elements[name];
			if (!input) { return; }
			input.classList.add('cifeb-pf-invalid');
			var s = document.createElement('span');
			s.className = 'cifeb-pf-err';
			s.textContent = data.fields[name];
			input.parentNode.appendChild(s);
		});
	}
})();
