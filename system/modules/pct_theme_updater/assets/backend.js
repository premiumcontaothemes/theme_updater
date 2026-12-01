/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

(function () {
	'use strict';

	var STORAGE_KEY = 'pct_theme_updater_tasks';

	/**
	 * Bound elements are remembered in memory, not in the DOM: Turbo may
	 * restore a cached snapshot whose attributes survive while the listeners
	 * are gone, so a DOM marker would prevent the rebinding.
	 */
	var bound = typeof WeakSet === 'function' ? new WeakSet() : { has: function () { return false; }, add: function () {} };

	/**
	 * Step forms already submitted (the manual button, or Turbo's own form
	 * handling) before init() ran must not be posted a second time by the
	 * automatic start. Registered when the script loads, in the capture phase.
	 */
	var submitted = typeof WeakSet === 'function' ? new WeakSet() : { has: function () { return false; }, add: function () {} };

	document.addEventListener('submit', function (event) {
		if (event.target instanceof HTMLFormElement && event.target.hasAttribute('data-auto-run') && !bound.has(event.target)) {
			submitted.add(event.target);
		}
	}, true);

	/**
	 * A step form posts itself (specification 5.2): plain fetch POST without
	 * the X-Requested-With header, the request token in the body,
	 * "action=run&ajax=1" only in the URL. The server answers
	 * {ok, message, next}; the page then navigates to "next". Installation
	 * steps run automatically once the page has loaded, the self-update after
	 * the click on its button.
	 */
	function runStep(form) {
		// One POST at a time: a submit while a run is pending must not start a second one
		if (form.dataset.running === '1') {
			return;
		}

		form.dataset.running = '1';

		var url = form.getAttribute('data-ajax-url');
		var errorUrl = form.getAttribute('data-error-url');
		var container = form.closest('[data-theme-updater-progress]');
		var errorBox = container ? container.querySelector('[data-progress-error]') : null;
		var statusBox = container ? container.querySelector('[data-progress-status]') : null;
		var buttons = form.querySelectorAll('button[type="submit"]');

		buttons.forEach(function (button) {
			button.disabled = true;
		});

		if (statusBox) {
			statusBox.hidden = false;
		}

		if (errorBox) {
			errorBox.hidden = true;
		}

		function text(name, fallback) {
			return (container && container.getAttribute('data-message-' + name)) || fallback || '';
		}

		function showError(message, link) {
			form.dataset.running = '';

			buttons.forEach(function (button) {
				button.disabled = false;
			});

			if (statusBox) {
				statusBox.hidden = true;
			}

			if (!errorBox) {
				return;
			}

			errorBox.textContent = message;

			if (link) {
				var anchor = document.createElement('a');
				anchor.href = link;
				anchor.textContent = text('error', link);
				errorBox.appendChild(document.createTextNode(' '));
				errorBox.appendChild(anchor);
			}

			errorBox.hidden = false;
		}

		fetch(url, {
			method: 'POST',
			body: new FormData(form),
			credentials: 'same-origin',
			headers: { 'Accept': 'application/json' }
		}).then(function (response) {
			var type = response.headers.get('content-type') || '';

			// Contao's own token check or a fatal error answer with HTML, not with the step's JSON
			if (type.indexOf('json') === -1) {
				throw new Error(text('http', 'HTTP %s').replace('%s', String(response.status)));
			}

			return response.json();
		}).then(function (result) {
			if (result && result.ok && result.next) {
				window.location.href = result.next;
				return;
			}

			var message = (result && result.message) ? result.message : text('network');
			var next = (result && result.next) ? result.next : errorUrl;
			showError(message, next);

			if (result && result.next) {
				window.setTimeout(function () {
					window.location.href = result.next;
				}, 2500);
			}
		}).catch(function (error) {
			showError(error && error.message && error.message.indexOf('HTTP') === 0 ? error.message : text('network'), errorUrl);
		});
	}

	/**
	 * A checkbox with data-enables="<button id>" gates the button (ready screen)
	 */
	function bindEnablers(root) {
		root.querySelectorAll('input[type="checkbox"][data-enables]').forEach(function (checkbox) {
			if (bound.has(checkbox)) {
				return;
			}

			bound.add(checkbox);

			var button = document.getElementById(checkbox.getAttribute('data-enables'));

			if (!button) {
				return;
			}

			var sync = function () {
				button.disabled = !checkbox.checked;
			};

			checkbox.addEventListener('change', sync);
			sync();
		});
	}

	/**
	 * Storage is a convenience only: it can be unavailable (private mode,
	 * blocked site data) and the page must work without it.
	 */
	function readStorage() {
		try {
			var raw = window.localStorage.getItem(STORAGE_KEY);
			var data = raw ? JSON.parse(raw) : null;

			return data && typeof data === 'object' ? data : { checked: {}, open: {} };
		} catch (error) {
			return { checked: {}, open: {} };
		}
	}

	function writeStorage(data) {
		try {
			window.localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
		} catch (error) {
			// nothing to do: the server state is what counts
		}
	}

	function clearStorage() {
		try {
			window.localStorage.removeItem(STORAGE_KEY);
		} catch (error) {
			// nothing to do
		}
	}

	/**
	 * The task page (specification 4.8) remembers ticks and opened details in
	 * localStorage until the update is finished; a remembered tick or untick
	 * wins over the state last saved to the log file.
	 */
	function bindTaskForm(form) {
		if (bound.has(form)) {
			return;
		}

		bound.add(form);

		var stored = readStorage();
		stored.checked = stored.checked || {};
		stored.open = stored.open || {};

		form.querySelectorAll('[data-task-id]').forEach(function (task) {
			var id = task.getAttribute('data-task-id');
			var checkbox = task.querySelector('[data-task-checkbox]');
			var details = task.querySelector('[data-task-details]');

			if (checkbox) {
				// A remembered tick or untick is newer than the server's last saved state
				if (typeof stored.checked[id] === 'boolean') {
					checkbox.checked = stored.checked[id];
				}

				checkbox.addEventListener('change', function () {
					var data = readStorage();
					data.checked = data.checked || {};
					data.checked[id] = checkbox.checked;
					writeStorage(data);
				});
			}

			if (details) {
				if (stored.open[id]) {
					details.open = true;
				}

				details.addEventListener('toggle', function () {
					var data = readStorage();
					data.open = data.open || {};
					data.open[id] = details.open;
					writeStorage(data);
				});
			}
		});

	}

	/**
	 * Idempotent: the back end may load this script late (Turbo merges it
	 * into the head after DOMContentLoaded) or keep it across Turbo visits
	 * without executing it again, so every entry point binds only once per form.
	 */
	function init() {
		bindEnablers(document);

		document.querySelectorAll('form[data-ajax-url]').forEach(function (form) {
			if (bound.has(form)) {
				return;
			}

			bound.add(form);
			form.dataset.running = '';

			form.addEventListener('submit', function (event) {
				event.preventDefault();

				// A submit from before init() is still under way: without Turbo the page is
				// about to be replaced, with Turbo the form stays busy until the answer
				if (submitted.has(form) && (form.getAttribute('aria-busy') === 'true' || !window.Turbo)) {
					return;
				}

				runStep(form);
			});

			if (form.hasAttribute('data-auto-run') && !submitted.has(form) && form.getAttribute('aria-busy') !== 'true') {
				// The manual button only serves a page whose script never ran
				var fallback = form.querySelector('[data-progress-fallback]');

				if (fallback) {
					fallback.hidden = true;
				}

				runStep(form);
			}
		});

		document.querySelectorAll('form[data-task-form]').forEach(bindTaskForm);

		// A new run must not inherit the ticks of the previous one
		document.querySelectorAll('form[data-clear-task-storage]').forEach(function (form) {
			if (bound.has(form)) {
				return;
			}

			bound.add(form);
			form.addEventListener('submit', clearStorage);
		});

		// The done screen is only reached after the server has finished the update (4.8)
		if (document.querySelector('.tl_theme_updater_screen_done')) {
			clearStorage();
		}
	}

	if (document.readyState !== 'loading') {
		init();
	}

	document.addEventListener('DOMContentLoaded', init);
	document.addEventListener('turbo:load', init);
	document.addEventListener('turbo:render', init);
	document.addEventListener('turbo:frame-load', init);
})();
