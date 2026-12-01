(function () {
	'use strict';

	const editor = document.querySelector('[data-riotcf-editor]');
	if (editor) {
		const fields = editor.querySelector('[data-riotcf-fields]');
		const template = editor.querySelector('[data-riotcf-field-template]');
		const addField = editor.querySelector('[data-riotcf-add-field]');
		const recipient = editor.querySelector('[data-riotcf-recipient]');
		let nextIndex = Number(fields.dataset.nextIndex);
		const maxFields = Number(fields.dataset.maxFields);

		function updateFieldOptions(row) {
			const options = row.querySelector('[data-riotcf-options]');
			const showOptions = row.querySelector('[data-riotcf-field-type]').value === 'select';
			options.hidden = !showOptions;
			options.querySelector('textarea').required = showOptions;
		}

		function updateFieldOrder() {
			const rows = Array.from(fields.children);
			rows.forEach(function (row, index) {
				row.querySelector('[data-riotcf-position]').textContent = index + 1;
				row.querySelector('[data-riotcf-move="up"]').disabled = index === 0;
				row.querySelector('[data-riotcf-move="down"]').disabled = index === rows.length - 1;
			});
			addField.disabled = rows.length >= maxFields;
		}

		function updateRecipient() {
			const mode = editor.querySelector('input[name="riotcf[mode]"]:checked');
			const emailEnabled = mode && mode.value !== 'save';
			const input = recipient.querySelector('input');
			recipient.hidden = !emailEnabled;
			input.disabled = !emailEnabled;
			input.required = Boolean(emailEnabled);
		}

		addField.addEventListener('click', function () {
			if (fields.children.length >= maxFields) {
				return;
			}

			const row = template.content.firstElementChild.cloneNode(true);
			const index = String(nextIndex++);
			['name', 'id', 'for', 'aria-describedby'].forEach(function (attribute) {
				row.querySelectorAll('[' + attribute + ']').forEach(function (element) {
					element.setAttribute(attribute, element.getAttribute(attribute).replace('__index__', index));
				});
			});
			const token = window.crypto && window.crypto.randomUUID
				? window.crypto.randomUUID()
				: String(Date.now()) + '_' + index;
			row.querySelector('[data-riotcf-field-key]').value = 'field_' + token;
			fields.appendChild(row);
			updateFieldOptions(row);
			updateFieldOrder();
			row.querySelector('[data-riotcf-field-label]').focus();
		});

		fields.addEventListener('click', function (event) {
			const button = event.target.closest('button');
			if (!button) {
				return;
			}

			const row = button.closest('[data-riotcf-field]');
			if (button.hasAttribute('data-riotcf-remove-field')) {
				const adjacent = row.nextElementSibling || row.previousElementSibling;
				row.remove();
				updateFieldOrder();
				(adjacent ? adjacent.querySelector('[data-riotcf-field-label]') : addField).focus();
				return;
			}

			const direction = button.getAttribute('data-riotcf-move');
			if (direction === 'up' && row.previousElementSibling) {
				fields.insertBefore(row, row.previousElementSibling);
			} else if (direction === 'down' && row.nextElementSibling) {
				fields.insertBefore(row.nextElementSibling, row);
			}
			updateFieldOrder();
			(button.disabled ? row.querySelector('[data-riotcf-field-label]') : button).focus();
		});

		editor.addEventListener('change', function (event) {
			if (event.target.matches('[data-riotcf-field-type]')) {
				updateFieldOptions(event.target.closest('[data-riotcf-field]'));
			}
			if (event.target.name === 'riotcf[mode]') {
				updateRecipient();
			}
		});

		Array.from(fields.children).forEach(updateFieldOptions);
		updateFieldOrder();
		updateRecipient();
	}

	const copy = document.querySelector('[data-riotcf-copy]');
	if (copy) {
		const shortcode = document.querySelector('#riotcf-shortcode');
		const status = document.querySelector('[data-riotcf-copy-status]');
		copy.addEventListener('click', async function () {
			if (navigator.clipboard) {
				try {
					await navigator.clipboard.writeText(shortcode.value);
					status.textContent = copy.dataset.copied;
					return;
				} catch (error) {
					status.textContent = '';
				}
			}
			shortcode.focus();
			shortcode.select();
		});
	}

	document.querySelectorAll('[data-riotcf-confirm]').forEach(function (form) {
		form.addEventListener('submit', function (event) {
			if (!window.confirm(form.dataset.riotcfConfirm)) {
				event.preventDefault();
			}
		});
	});
}());
