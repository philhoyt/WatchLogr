import { __, sprintf } from '@wordpress/i18n';
import { episodeCode } from './extension';

const hasSeason = (value) => Number.isInteger(value?.season);

/**
 * What part of a show is logged: "S1 E3 · Name", "Season 1", "Specials",
 * or '' for a film or a whole show.
 *
 * @param {?Object} value The extension value.
 * @return {string} The line.
 */
export function episodeLine(value) {
	const code = episodeCode(value);
	if (code) {
		return value.episodeName ? `${code} · ${value.episodeName}` : code;
	}

	if (!hasSeason(value) || value.type !== 'tv') {
		return '';
	}

	return value.season === 0
		? __('Specials', 'watchlogr')
		: sprintf(
				/* translators: %d: season number. */
				__('Season %d', 'watchlogr'),
				value.season
			);
}

/**
 * The title with its year: "Severance (2022)".
 *
 * @param {Object} value The extension value or a search result.
 * @return {string} The title.
 */
export function titleWithYear(value) {
	return value.year ? `${value.title} (${value.year})` : value.title;
}

/**
 * "Film" or "TV show".
 *
 * @param {string} type The media type.
 * @return {string} The label.
 */
export function typeLabel(type) {
	return type === 'movie'
		? __('Film', 'watchlogr')
		: __('TV show', 'watchlogr');
}
