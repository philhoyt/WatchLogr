/**
 * Settings → WatchLogr: the "Test connection" button.
 *
 * Asks the site, not TMDB: the route checks the stored token on the server
 * and answers only whether TMDB accepted it.
 */
import apiFetch from '@wordpress/api-fetch';
import domReady from '@wordpress/dom-ready';
import { __ } from '@wordpress/i18n';

domReady(() => {
	const button = document.getElementById('watchlogr-test-connection');
	const result = document.getElementById('watchlogr-test-result');
	if (!button || !result) {
		return;
	}

	button.addEventListener('click', async () => {
		button.disabled = true;
		result.textContent = __('Testing…', 'watchlogr');

		try {
			await apiFetch({ path: '/watchlogr/v1/connection' });
			result.textContent = __(
				'Connected. TMDB accepted the token.',
				'watchlogr'
			);
		} catch (error) {
			result.textContent =
				error?.message ||
				__('The test failed. Try again.', 'watchlogr');
		} finally {
			button.disabled = false;
		}
	});
});
