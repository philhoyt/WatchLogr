import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { searchTitles } from './api';
import { useDebounced, useRemote } from './hooks';
import { titleWithYear, typeLabel } from './labels';

const DEBOUNCE_MS = 300;
const MIN_CHARACTERS = 2;

/**
 * The text announced under the search field.
 *
 * @param {Object}  search  State from useRemote.
 * @param {boolean} waiting Whether a search is due but has not started.
 * @return {string} The status line.
 */
function statusText(search, waiting) {
	if (search.loading || waiting) {
		return __('Searching…', 'watchlogr');
	}
	if (search.error) {
		return search.error;
	}
	if (!search.data) {
		return '';
	}
	if (search.data.length === 0) {
		return __('No films or shows found.', 'watchlogr');
	}

	return sprintf(
		/* translators: %d: number of search results. */
		_n(
			'%d result. Use the arrow keys to choose.',
			'%d results. Use the arrow keys to choose.',
			search.data.length,
			'watchlogr'
		),
		search.data.length
	);
}

function Result({ result, id, selected, posterBase, onPick, onHover }) {
	return (
		// The keyboard is handled on the search field (combobox pattern), so
		// the option itself needs only the pointer.
		// eslint-disable-next-line jsx-a11y/click-events-have-key-events
		<li
			id={id}
			role="option"
			aria-selected={selected}
			className={`watchlogr-search__result${
				selected ? ' watchlogr-search__result--active' : ''
			}`}
			// Keep focus in the field so the list does not close under the click.
			onMouseDown={(event) => event.preventDefault()}
			onMouseEnter={onHover}
			onClick={() => onPick(result)}
		>
			{result.poster_path ? (
				<img
					className="watchlogr-search__poster"
					src={posterBase + result.poster_path}
					alt=""
					width="46"
					height="69"
					loading="lazy"
				/>
			) : (
				<span
					className="watchlogr-search__poster watchlogr-search__poster--none"
					aria-hidden="true"
				/>
			)}
			<span className="watchlogr-search__text">
				<span className="watchlogr-search__title">
					{titleWithYear(result)}
				</span>
				<span className="watchlogr-search__type">
					{typeLabel(result.type)}
				</span>
			</span>
		</li>
	);
}

/**
 * Keyboard handling for the search field: arrows move through the results,
 * Enter picks the highlighted one.
 *
 * @param {Array}                    results   The results shown.
 * @param {number}                   active    Index of the highlighted result, or -1.
 * @param {(index: number) => void}  setActive Highlights a result.
 * @param {(result: Object) => void} onPick    Called with the chosen result.
 * @return {(event: KeyboardEvent) => void} The keydown handler.
 */
function useListKeys(results, active, setActive, onPick) {
	return (event) => {
		if (event.key === 'Enter') {
			// Never submit the composer from the search field.
			event.preventDefault();
			if (results[active]) {
				onPick(results[active]);
			}
			return;
		}
		if (results.length === 0) {
			return;
		}
		if (event.key === 'ArrowDown') {
			event.preventDefault();
			setActive((active + 1) % results.length);
		} else if (event.key === 'ArrowUp') {
			event.preventDefault();
			setActive(active <= 0 ? results.length - 1 : active - 1);
		}
	};
}

/**
 * A search field with a list of TMDB results below it.
 *
 * @param {Object}                   props
 * @param {Object}                   props.config   The extension's config from PHP.
 * @param {(result: Object) => void} props.onPick   Called with the chosen result.
 * @param {boolean}                  props.disabled Whether the composer is busy.
 * @return {Element} The search box.
 */
export function SearchBox({ config, onPick, disabled }) {
	const [query, setQuery] = useState('');
	const [active, setActive] = useState(-1);
	const input = useRef(null);
	const listId = useId();

	const trimmed = query.trim();
	const debounced = useDebounced(trimmed, DEBOUNCE_MS);
	const searchable = debounced.length >= MIN_CHARACTERS;
	const search = useRemote(
		(signal) => searchTitles(debounced, signal),
		searchable ? debounced : null
	);
	const results = search.data ?? [];
	const waiting = trimmed.length >= MIN_CHARACTERS && trimmed !== debounced;

	useEffect(() => {
		input.current?.focus();
	}, []);

	useEffect(() => {
		setActive(-1);
	}, [search.data]);

	const onKeyDown = useListKeys(results, active, setActive, onPick);

	return (
		<div className="watchlogr-search">
			<label
				className="watchlogr-search__label"
				htmlFor={`${listId}-input`}
			>
				{__('Search films and TV shows', 'watchlogr')}
			</label>
			<input
				ref={input}
				id={`${listId}-input`}
				type="search"
				className="watchlogr-search__input"
				role="combobox"
				aria-expanded={results.length > 0}
				aria-controls={listId}
				aria-autocomplete="list"
				aria-activedescendant={
					active >= 0 ? `${listId}-option-${active}` : undefined
				}
				autoComplete="off"
				value={query}
				disabled={disabled}
				onChange={(event) => setQuery(event.target.value)}
				onKeyDown={onKeyDown}
			/>
			<ul
				id={listId}
				role="listbox"
				aria-label={__('Search results', 'watchlogr')}
				className="watchlogr-search__results"
				hidden={results.length === 0}
			>
				{results.map((result, index) => (
					<Result
						key={`${result.type}-${result.id}`}
						id={`${listId}-option-${index}`}
						result={result}
						selected={index === active}
						posterBase={config.posterBase}
						onPick={onPick}
						onHover={() => setActive(index)}
					/>
				))}
			</ul>
			<p className="watchlogr-search__status" role="status">
				{statusText(search, waiting)}
			</p>
		</div>
	);
}
