import { useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { fetchEpisodes, fetchSeasons } from './api';
import { useRemote } from './hooks';

const WHOLE = '';

const seasonLabel = (season) =>
	season.name ||
	sprintf(
		/* translators: %d: season number. */
		__('Season %d', 'watchlogr'),
		season.season_number
	);

const episodeLabel = (episode) =>
	episode.name
		? `${episode.episode_number}. ${episode.name}`
		: sprintf(
				/* translators: %d: episode number. */
				__('Episode %d', 'watchlogr'),
				episode.episode_number
			);

/**
 * A labelled select whose first option means "all of it".
 *
 * @param {Object}                    props
 * @param {string}                    props.id         Element ID.
 * @param {string}                    props.label      Visible label.
 * @param {string}                    props.wholeLabel Label of the first option.
 * @param {?number}                   props.selected   Selected number, or null.
 * @param {?Array}                    props.options    `{ number, label }` items; null while loading.
 * @param {boolean}                   props.disabled   Whether the composer is busy.
 * @param {(number: ?number) => void} props.onChange   Called with the chosen number, or null.
 * @return {Element} The label and select.
 */
function NumberSelect({
	id,
	label,
	wholeLabel,
	selected,
	options,
	disabled,
	onChange,
}) {
	return (
		<>
			<label htmlFor={id}>{label}</label>
			<select
				id={id}
				value={Number.isInteger(selected) ? String(selected) : WHOLE}
				disabled={disabled || !options}
				onChange={(event) =>
					onChange(
						event.target.value === WHOLE
							? null
							: Number(event.target.value)
					)
				}
			>
				<option value={WHOLE}>{wholeLabel}</option>
				{(options ?? []).map((option) => (
					<option key={option.number} value={String(option.number)}>
						{option.label}
					</option>
				))}
			</select>
		</>
	);
}

/**
 * Season and episode selects for a picked show. Both are optional: a whole
 * show or a whole season can be logged.
 *
 * @param {Object}                   props
 * @param {Object}                   props.value    The extension value (a show).
 * @param {(value: ?Object) => void} props.setValue Sets the extension value.
 * @param {boolean}                  props.disabled Whether the composer is busy.
 * @return {Element} The pickers.
 */
export function EpisodePicker({ value, setValue, disabled }) {
	const id = useId();
	const hasSeason = Number.isInteger(value.season);

	const seasons = useRemote(
		(signal) => fetchSeasons(value.id, signal),
		`tv:${value.id}`
	);
	const episodes = useRemote(
		(signal) => fetchEpisodes(value.id, value.season, signal),
		hasSeason ? `tv:${value.id}:${value.season}` : null
	);

	const onSeason = (number) => {
		const chosen = seasons.data.find(
			(season) => season.season_number === number
		);
		setValue({
			...value,
			season: chosen ? chosen.season_number : null,
			seasonName: chosen ? chosen.name : '',
			episode: null,
			episodeName: '',
		});
	};

	const onEpisode = (number) => {
		const chosen = episodes.data.find(
			(episode) => episode.episode_number === number
		);
		setValue({
			...value,
			episode: chosen ? chosen.episode_number : null,
			episodeName: chosen ? chosen.name : '',
		});
	};

	return (
		<div className="watchlogr-episode">
			<NumberSelect
				id={`${id}-season`}
				label={__('Season', 'watchlogr')}
				wholeLabel={__('Whole show', 'watchlogr')}
				selected={value.season}
				options={seasons.data?.map((season) => ({
					number: season.season_number,
					label: seasonLabel(season),
				}))}
				disabled={disabled}
				onChange={onSeason}
			/>
			{hasSeason && (
				<NumberSelect
					id={`${id}-episode`}
					label={__('Episode', 'watchlogr')}
					wholeLabel={__('Whole season', 'watchlogr')}
					selected={value.episode}
					options={episodes.data?.map((episode) => ({
						number: episode.episode_number,
						label: episodeLabel(episode),
					}))}
					disabled={disabled}
					onChange={onEpisode}
				/>
			)}
			<p className="watchlogr-episode__status" role="status">
				{(seasons.loading || episodes.loading) &&
					__('Loading…', 'watchlogr')}
				{seasons.error || episodes.error}
			</p>
		</div>
	);
}
