import { useEffect, useId, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { EpisodePicker } from './EpisodePicker';
import { SearchBox } from './SearchBox';
import { episodeCode, fromResult, isEmpty } from './extension';
import { episodeLine, titleWithYear } from './labels';

/**
 * Shown instead of the search when the site has no TMDB token.
 *
 * @param {Object} props
 * @param {Object} props.config The extension's config from PHP.
 * @return {Element} The notice.
 */
function NoToken({ config }) {
	return (
		<p className="watchlogr-notice">
			{__('Watch logging is not set up yet.', 'watchlogr')}{' '}
			{config.canManage && config.settingsUrl ? (
				<a href={config.settingsUrl}>
					{__('Add a TMDB token in Settings.', 'watchlogr')}
				</a>
			) : (
				__('Ask a site administrator to add a TMDB token.', 'watchlogr')
			)}
		</p>
	);
}

/**
 * The picked title, with the season and episode pickers for a show.
 *
 * @param {Object}                   props
 * @param {Object}                   props.value    The extension value.
 * @param {(value: ?Object) => void} props.setValue Sets the extension value.
 * @param {boolean}                  props.disabled Whether the composer is busy.
 * @param {boolean}                  props.focus    Move focus here on mount (after a pick).
 * @return {Element} The summary.
 */
function Picked({ value, setValue, disabled, focus }) {
	const summary = useRef(null);

	useEffect(() => {
		if (focus) {
			summary.current?.focus();
		}
	}, [focus]);

	return (
		<div className="watchlogr-picked">
			<p className="watchlogr-picked__title" ref={summary} tabIndex={-1}>
				{titleWithYear(value)}
			</p>
			{value.type === 'tv' && (
				<EpisodePicker
					value={value}
					setValue={setValue}
					disabled={disabled}
				/>
			)}
			<button
				type="button"
				className="qp-chip__panel-action"
				disabled={disabled}
				onClick={() => setValue(null)}
			>
				{__('Choose a different title', 'watchlogr')}
			</button>
		</div>
	);
}

function Panel({ value, setValue, config, disabled }) {
	// True once a title was picked in this panel, so focus follows the pick
	// instead of being lost when the search field goes away.
	const picked = useRef(false);

	if (!config.hasToken) {
		return <NoToken config={config} />;
	}

	if (isEmpty(value)) {
		return (
			<SearchBox
				config={config}
				disabled={disabled}
				onPick={(result) => {
					picked.current = true;
					setValue(fromResult(result));
				}}
			/>
		);
	}

	return (
		<Picked
			value={value}
			setValue={setValue}
			disabled={disabled}
			focus={picked.current}
		/>
	);
}

/**
 * The "Watched" chip in the composer's meta bar.
 *
 * @param {Object}                   props
 * @param {?Object}                  props.value    The extension value.
 * @param {(value: ?Object) => void} props.setValue Sets the extension value.
 * @param {boolean}                  props.isOpen   Whether this chip's panel is open.
 * @param {() => void}               props.onToggle Opens or closes the panel.
 * @param {Object}                   props.context  Composer context.
 * @param {Object}                   props.config   The extension's config from PHP.
 * @return {Element} The chip.
 */
export function WatchedChip({
	value,
	setValue,
	isOpen,
	onToggle,
	context,
	config,
}) {
	const panelId = useId();
	const set = !isEmpty(value);
	const code = episodeCode(value);
	const label = set ? [value.title, code].filter(Boolean).join(' ') : '';

	return (
		<div
			className={`qp-chip qp-chip--watched${
				isOpen ? ' qp-chip--open' : ''
			}`}
		>
			<div className="qp-chip__header">
				<button
					type="button"
					className={`qp-chip__toggle${
						set ? ' qp-chip__toggle--set' : ''
					}`}
					onClick={onToggle}
					aria-expanded={isOpen}
					aria-controls={panelId}
					aria-label={
						set
							? sprintf(
									/* translators: %s: film or show title, with the episode when one is picked. */
									__('Watched: %s. Change it.', 'watchlogr'),
									[value.title, episodeLine(value)]
										.filter(Boolean)
										.join(', ')
								)
							: __('Add what you watched', 'watchlogr')
					}
					disabled={context.busy}
				>
					<span className="qp-chip__label">
						{set ? label : __('Watched', 'watchlogr')}
					</span>
				</button>
				{set && (
					<button
						type="button"
						className="qp-chip__clear"
						aria-label={__('Remove watched title', 'watchlogr')}
						disabled={context.busy}
						onClick={() => setValue(null)}
					>
						<span aria-hidden="true">×</span>
					</button>
				)}
			</div>
			{isOpen && (
				<div className="qp-chip__panel" id={panelId}>
					<Panel
						value={value}
						setValue={setValue}
						config={config}
						disabled={context.busy}
					/>
				</div>
			)}
		</div>
	);
}
