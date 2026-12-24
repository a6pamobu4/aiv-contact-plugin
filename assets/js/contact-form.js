(function () {
	'use strict';

	var forms = document.querySelectorAll('[data-aiv-contact-form]');
	var settings = window.aivContactForm || {};
	var captchaScript;

	if (!forms.length || !settings.restUrl) {
		return;
	}

	forms.forEach(function (form) {
		var status = form.querySelector('[data-aiv-contact-status]');
		var submit = form.querySelector('.aiv-contact-submit');
		var captcha = initCaptcha(form, status);

		initConditionalFields(form);
		initPhoneMasks(form);
		initValidation(form);

		form.addEventListener('submit', function (event) {
			event.preventDefault();

			if (!submit || submit.disabled) {
				return;
			}

			updatePhoneMasks(form);
			setStatus(status, '');

			if (!validateForm(form)) {
				return;
			}

			if (captcha && !captcha.token) {
				setStatus(status, captcha.failed ? settings.captchaUnavailable : settings.captchaRequired, true);
				return;
			}

			var formData = new FormData(form);
			var payload = {};

			formData.forEach(function (value, key) {
				if (captcha && (key === 'smart-token' || key === 'cf-turnstile-response')) {
					return;
				}
				payload[key] = value;
			});

			if (captcha) {
				payload._aiv_captcha_token = captcha.token;
			}

			if (settings.nonce) {
				payload._wpnonce = settings.nonce;
			}

			submit.disabled = true;
			setStatus(status, '');

			fetch(settings.restUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': settings.nonce || ''
				},
				body: JSON.stringify(payload),
				credentials: 'same-origin'
			})
				.then(function (response) {
					return response.json().then(function (data) {
						if (!response.ok) {
							throw data;
						}

						return data;
					});
				})
				.then(function (data) {
					setStatus(status, data.message || 'Thank you. Your request has been sent.', false);
					form.reset();
					updateConditionalFields(form);
					updatePhoneMasks(form);
					clearValidation(form);
				})
				.catch(function (error) {
					var fieldName = error && error.data ? error.data.field : '';
					var field = fieldName ? findFieldByName(form, fieldName) : null;

					if (field) {
						form.classList.add('aiv-contact-form-validated');
						markFieldError(field, error.message || '');
						focusField(field);
						setStatus(status, '');
						return;
					}

					setStatus(status, error.message || 'The request could not be sent. Please try again.', true);
				})
				.finally(function () {
					submit.disabled = false;
					if (captcha) {
						captcha.token = '';
						captcha.api.reset(captcha.id);
					}
				});
		});
	});

	function initCaptcha(form, status) {
		var container = form.querySelector('[data-aiv-contact-captcha]');
		if (!container) {
			return null;
		}

		var state = {token: '', failed: false};
		var isTurnstile = container.dataset.aivContactCaptcha === 'turnstile';
		var apiName = isTurnstile ? 'turnstile' : 'smartCaptcha';

		function unavailable() {
			state.token = '';
			state.failed = true;
			setStatus(status, settings.captchaUnavailable, true);
		}

		if (!captchaScript) {
			captchaScript = new Promise(function (resolve, reject) {
				var script = document.createElement('script');
				var callbackName = 'aivContactCaptchaReady';
				var timer = window.setTimeout(reject, 12000);

				window[callbackName] = function () {
					window.clearTimeout(timer);
					resolve(window[apiName]);
				};
				script.onerror = function () {
					window.clearTimeout(timer);
					reject();
				};
				script.src = isTurnstile
					? 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=' + callbackName
					: 'https://smartcaptcha.cloud.yandex.ru/captcha.js?render=onload&onload=' + callbackName;
				document.head.appendChild(script);
			});
		}

		captchaScript.then(function (api) {
			var options = {
				sitekey: container.dataset.siteKey,
				callback: function (token) {
					state.token = token;
					state.failed = false;
					if (status && (status.textContent === settings.captchaRequired || status.textContent === settings.captchaUnavailable)) {
						setStatus(status, '');
					}
				}
			};
			function expire() {
				state.token = '';
			}

			if (isTurnstile) {
				options.action = 'aiv_contact';
				options['response-field'] = false;
				options['expired-callback'] = expire;
				options['error-callback'] = unavailable;
			}
			state.api = api;
			state.id = api.render(container, options);
			if (!isTurnstile) {
				api.subscribe(state.id, 'token-expired', expire);
				api.subscribe(state.id, 'network-error', unavailable);
				api.subscribe(state.id, 'javascript-error', unavailable);
			}
		}).catch(unavailable);

		return state;
	}

	function setStatus(element, message, isError) {
		if (!element) {
			return;
		}

		element.textContent = message;
		element.classList.toggle('aiv-contact-status-error', Boolean(isError));
	}

	function initValidation(form) {
		form.addEventListener('invalid', function (event) {
			event.preventDefault();
		}, true);

		['input', 'change'].forEach(function (eventName) {
			form.addEventListener(eventName, function (event) {
				var field = event.target.closest('.aiv-contact-field');

				if (!field || (!form.classList.contains('aiv-contact-form-validated') && !field.querySelector('.aiv-contact-control-error'))) {
					return;
				}

				validateField(field);
			});
		});
	}

	function validateForm(form) {
		var firstInvalidField = null;

		form.classList.add('aiv-contact-form-validated');

		form.querySelectorAll('.aiv-contact-field').forEach(function (field) {
			if (!validateField(field) && !firstInvalidField) {
				firstInvalidField = field;
			}
		});

		if (firstInvalidField) {
			focusField(firstInvalidField);
			return false;
		}

		return true;
	}

	function validateField(field) {
		var controls = getFieldControls(field);
		var invalidControl = controls.filter(function (control) {
			return !control.checkValidity();
		})[0];

		if (!invalidControl) {
			clearFieldError(field);
			return true;
		}

		markFieldError(field, invalidControl.validationMessage);
		return false;
	}

	function getFieldControls(field) {
		return Array.prototype.filter.call(field.querySelectorAll('input, select, textarea'), function (control) {
			return !control.disabled && 'hidden' !== control.type;
		});
	}

	function markFieldError(field, message) {
		var controls = getFieldControls(field);

		controls.forEach(function (control) {
			control.classList.add('aiv-contact-control-error');
			control.setAttribute('aria-invalid', 'true');
		});

		if (!settings.showFieldMessages) {
			removeFieldMessage(field);
			return;
		}

		setFieldMessage(field, controls, message);
	}

	function clearFieldError(field) {
		field.querySelectorAll('input, select, textarea').forEach(function (control) {
			control.classList.remove('aiv-contact-control-error');
			control.removeAttribute('aria-invalid');
		});
		removeFieldMessage(field);
	}

	function clearValidation(form) {
		form.classList.remove('aiv-contact-form-validated');
		form.querySelectorAll('.aiv-contact-field').forEach(function (field) {
			clearFieldError(field);
		});
	}

	function setFieldMessage(field, controls, message) {
		var tooltip = field.querySelector('.aiv-contact-field-message');
		var firstControl = controls[0];

		if (!tooltip) {
			tooltip = document.createElement('div');
			tooltip.className = 'aiv-contact-field-message';
			tooltip.setAttribute('role', 'tooltip');
			tooltip.id = (firstControl && firstControl.id ? firstControl.id : 'aiv-contact-field') + '-error';
			field.appendChild(tooltip);
		}

		tooltip.textContent = message;
		controls.forEach(function (control) {
			control.setAttribute('aria-describedby', tooltip.id);
		});
	}

	function removeFieldMessage(field) {
		var tooltip = field.querySelector('.aiv-contact-field-message');

		if (!tooltip) {
			return;
		}

		field.querySelectorAll('input, select, textarea').forEach(function (control) {
			if (control.getAttribute('aria-describedby') === tooltip.id) {
				control.removeAttribute('aria-describedby');
			}
		});
		tooltip.remove();
	}

	function focusField(field) {
		var control = getFieldControls(field)[0];

		if (control) {
			control.focus({preventScroll: true});
			field.scrollIntoView({behavior: 'smooth', block: 'center'});
		}
	}

	function findFieldByName(form, name) {
		return Array.prototype.filter.call(form.querySelectorAll('.aiv-contact-field'), function (field) {
			return getFieldControls(field).some(function (control) {
				return control.name === name;
			});
		})[0] || null;
	}

	function initPhoneMasks(form) {
		var phoneFields = form.querySelectorAll('[data-aiv-contact-phone]');

		if (!phoneFields.length) {
			return;
		}

		updatePhoneMasks(form);

		phoneFields.forEach(function (field) {
			field.addEventListener('input', function () {
				formatPhoneField(field);
			});

			field.addEventListener('focus', function () {
				formatPhoneField(field);
			});
		});
	}

	function updatePhoneMasks(form) {
		form.querySelectorAll('[data-aiv-contact-phone]').forEach(function (field) {
			formatPhoneField(field);
		});
	}

	function formatPhoneField(field) {
		var digits = field.value.replace(/\D/g, '');
		var errorMessage = field.getAttribute('data-aiv-contact-invalid-message') || 'Please enter a valid phone number.';

		if (digits.charAt(0) === '7' || digits.charAt(0) === '8') {
			digits = digits.slice(1);
		}

		digits = digits.slice(0, 10);
		field.value = buildPhoneValue(digits);
		field.setCustomValidity((field.required || digits.length > 0) && digits.length !== 10 ? errorMessage : '');

		if (document.activeElement === field) {
			field.setSelectionRange(field.value.length, field.value.length);
		}
	}

	function buildPhoneValue(digits) {
		var value = '+7';

		if (!digits.length) {
			return value + ' ';
		}

		value += ' (' + digits.slice(0, 3);

		if (digits.length >= 3) {
			value += ')';
		}

		if (digits.length > 3) {
			value += ' ' + digits.slice(3, 6);
		}

		if (digits.length > 6) {
			value += '-' + digits.slice(6, 8);
		}

		if (digits.length > 8) {
			value += '-' + digits.slice(8, 10);
		}

		return value;
	}

	function initConditionalFields(form) {
		var conditionalFields = form.querySelectorAll('[data-aiv-contact-condition-field]');

		if (!conditionalFields.length) {
			return;
		}

		updateConditionalFields(form);

		form.addEventListener('change', function () {
			updateConditionalFields(form);
		});
	}

	function updateConditionalFields(form) {
		var conditionalFields = form.querySelectorAll('[data-aiv-contact-condition-field]');

		conditionalFields.forEach(function (field) {
			var conditionField = field.getAttribute('data-aiv-contact-condition-field') || '';
			var conditionValue = field.getAttribute('data-aiv-contact-condition-value') || '';
			var isActive = getFieldValue(form, conditionField) === conditionValue;

			field.classList.toggle('aiv-contact-field-hidden', !isActive);
			field.setAttribute('aria-hidden', isActive ? 'false' : 'true');

			field.querySelectorAll('input, select, textarea').forEach(function (control) {
				control.disabled = !isActive;
			});

			if (!isActive) {
				clearFieldError(field);
			} else if (form.classList.contains('aiv-contact-form-validated')) {
				validateField(field);
			}
		});
	}

	function getFieldValue(form, name) {
		var fields = form.elements[name];

		if (!fields) {
			return '';
		}

		if (typeof fields.length === 'number' && fields.tagName === undefined) {
			var checked = Array.prototype.filter.call(fields, function (field) {
				return field.checked;
			})[0];

			return checked ? checked.value : '';
		}

		return fields.value || '';
	}
}());
