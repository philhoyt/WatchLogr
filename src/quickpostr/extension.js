/**
 * The pure half of the `watched` extension: what counts as a value and what
 * is sent with the post. No React and no WordPress packages, so it can be
 * tested on its own.
 */

export const NAME = 'watched';

const TYPES = ['movie', 'tv'];

const isWholeNumber = (number, minimum) =>
	Number.isInteger(number) && number >= minimum;

/**
 * Whether nothing is picked.
 *
 * @param {?Object} value The extension value.
 * @return {boolean} True when there is no title to log.
 */
export function isEmpty(value) {
	return !value || !TYPES.includes(value.type) || !isWholeNumber(value.id, 1);
}

/**
 * The value sent as `quickpostr_ext.watched`.
 *
 * Only the TMDB identifiers go to the server: it fetches the name, the year
 * and the poster itself. Season and episode are sent for shows only, and an
 * episode only together with its season.
 *
 * @param {Object} value The extension value.
 * @return {Object} `{ type, id, season?, episode? }`.
 */
export function serialize(value) {
	const sent = { type: value.type, id: value.id };

	if (value.type !== 'tv' || !isWholeNumber(value.season, 0)) {
		return sent;
	}

	sent.season = value.season;
	if (isWholeNumber(value.episode, 1)) {
		sent.episode = value.episode;
	}

	return sent;
}

/**
 * The short episode code of a value: "S1 E3", or '' without an episode.
 *
 * @param {?Object} value The extension value.
 * @return {string} The code.
 */
export function episodeCode(value) {
	if (
		isEmpty(value) ||
		!isWholeNumber(value.season, 0) ||
		!isWholeNumber(value.episode, 1)
	) {
		return '';
	}

	return `S${value.season} E${value.episode}`;
}

/**
 * The value for a freshly picked search result.
 *
 * @param {Object} result A result from the search route.
 * @return {Object} The extension value.
 */
export function fromResult(result) {
	return {
		type: result.type,
		id: result.id,
		title: result.title,
		year: result.year,
		posterPath: result.poster_path,
		season: null,
		seasonName: '',
		episode: null,
		episodeName: '',
	};
}
