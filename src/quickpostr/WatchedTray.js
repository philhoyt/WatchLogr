import { __, sprintf } from '@wordpress/i18n';
import { isEmpty } from './extension';
import { episodeLine, titleWithYear } from './labels';

/**
 * A card above the body showing what will be logged.
 *
 * @param {Object}                   props
 * @param {?Object}                  props.value    The extension value.
 * @param {(value: ?Object) => void} props.setValue Sets the extension value.
 * @param {Object}                   props.context  Composer context.
 * @param {Object}                   props.config   The extension's config from PHP.
 * @return {?Element} The card, or null when nothing is picked.
 */
export function WatchedTray({ value, setValue, context, config }) {
	if (isEmpty(value)) {
		return null;
	}

	const episode = episodeLine(value);

	return (
		<div className="watchlogr-tray">
			{value.posterPath && config.posterBase ? (
				<img
					className="watchlogr-tray__poster"
					src={config.posterBase + value.posterPath}
					alt=""
					width="46"
					height="69"
				/>
			) : null}
			<div className="watchlogr-tray__body">
				<p className="watchlogr-tray__title">{titleWithYear(value)}</p>
				{episode && (
					<p className="watchlogr-tray__episode">{episode}</p>
				)}
			</div>
			<button
				type="button"
				className="watchlogr-tray__remove"
				disabled={context.busy}
				aria-label={sprintf(
					/* translators: %s: film or show title. */
					__('Remove %s', 'watchlogr'),
					value.title
				)}
				onClick={() => setValue(null)}
			>
				{__('Remove', 'watchlogr')}
			</button>
		</div>
	);
}
