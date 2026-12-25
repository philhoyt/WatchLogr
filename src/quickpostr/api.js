/**
 * Calls to WatchLogr's REST proxy. The browser never talks to the TMDB API
 * and never sees the token.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

const ROOT = '/watchlogr/v1';

export const searchTitles = (query, signal) =>
	apiFetch({ path: addQueryArgs(`${ROOT}/search`, { query }), signal });

export const fetchSeasons = (id, signal) =>
	apiFetch({ path: `${ROOT}/tv/${id}`, signal });

export const fetchEpisodes = (id, season, signal) =>
	apiFetch({ path: `${ROOT}/tv/${id}/season/${season}`, signal });

/**
 * A message for a failed request, by the error code the proxy sent.
 *
 * @param {?Object} error The rejection from apiFetch.
 * @return {string} Text to show the author.
 */
export function errorMessage(error) {
	switch (error?.code) {
		case 'watchlogr_no_token':
			return __('Watch logging is not set up yet.', 'watchlogr');
		case 'watchlogr_throttled':
		case 'watchlogr_tmdb_rate_limited':
			return __(
				'Too many searches. Wait a moment and try again.',
				'watchlogr'
			);
		case 'watchlogr_tmdb_unauthorized':
			return __(
				'TMDB rejected this site’s API token. An administrator needs to check it.',
				'watchlogr'
			);
		case 'watchlogr_tmdb_not_found':
			return __('TMDB has no data for that.', 'watchlogr');
		default:
			return __(
				'TMDB could not be reached. You can still post without a title.',
				'watchlogr'
			);
	}
}
