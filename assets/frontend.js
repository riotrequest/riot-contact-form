(() => {
	'use strict';

	document.querySelectorAll('.riotcf__form[data-riotcf-challenge]').forEach((form) => {
		const endpoint = new URL(form.getAttribute('action'), document.baseURI);
		const challenge = new URL(form.dataset.riotcfChallenge, document.baseURI);
		const status = form.previousElementSibling;
		const token = form.elements.namedItem('riotcf_token');
		const submit = form.querySelector('button[type="submit"]');

		if (endpoint.origin !== window.location.origin || challenge.origin !== endpoint.origin) {
			return;
		}

		const refresh = new AbortController();
		const refreshTimeout = window.setTimeout(() => refresh.abort(), 2500);
		const ready = fetch(challenge, {
			cache: 'no-store',
			credentials: 'same-origin',
			headers: { Accept: 'application/json' },
			signal: refresh.signal,
		}).then((response) => response.ok ? response.json() : null).then((result) => {
			if (result && result.success && result.data.token) {
				token.value = result.data.token;
			}
		}).catch(() => {
			// Server-rendered tokens remain usable when the refresh cannot finish.
		}).finally(() => window.clearTimeout(refreshTimeout));

		const send = async (data) => {
			const response = await fetch(endpoint, {
				method: 'POST',
				body: data,
				cache: 'no-store',
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
			});
			return response.json();
		};

		const setErrors = (errors) => {
			let firstInvalid = null;

			form.querySelectorAll('[data-riotcf-field]').forEach((field) => {
				const control = field.querySelector('input, textarea, select');
				const hint = field.querySelector('[data-riotcf-error]');
				const error = Object.prototype.hasOwnProperty.call(errors, field.dataset.riotcfField)
					? errors[field.dataset.riotcfField]
					: '';

				hint.textContent = error;
				if (error) {
					control.setAttribute('aria-invalid', 'true');
					firstInvalid = firstInvalid || control;
				} else {
					control.removeAttribute('aria-invalid');
				}
			});

			return firstInvalid;
		};

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (submit.disabled) {
				return;
			}

			submit.disabled = true;
			form.setAttribute('aria-busy', 'true');
			status.textContent = '';
			setErrors({});

			try {
				await ready;
				const data = new FormData(form);
				data.set('riotcf_response', 'json');

				let result = await send(data);
				if (result.data && result.data.code === 'expired' && result.data.token) {
					token.value = result.data.token;
					data.set('riotcf_token', token.value);
					result = await send(data);
				}
				if (!result.data || typeof result.data.message !== 'string') {
					throw new Error('Missing submission response.');
				}

				if (result.success) {
					form.reset();
				}
				if (result.data.token) {
					token.value = result.data.token;
				}

				const firstInvalid = setErrors(result.data.errors || {});
				status.dataset.state = result.success ? 'success' : 'error';
				status.textContent = result.data.message;
				(firstInvalid || status).focus();
			} catch (error) {
				status.dataset.state = 'error';
				status.textContent = form.dataset.riotcfNetworkError;
				status.focus();
			} finally {
				submit.disabled = false;
				form.removeAttribute('aria-busy');
			}
		});
	});
})();
