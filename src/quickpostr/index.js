/**
 * QuickPostr composer entry point.
 *
 * Builds to build/quickpostr.js, the `watchlogr-quickpostr` handle that
 * QuickPostr enqueues wherever the composer renders. It depends on
 * `quickpostr-extensions`, so the registry exists by the time this runs.
 */
import { __ } from '@wordpress/i18n';
import { NAME, isEmpty, serialize } from './extension';
import { WatchedChip } from './WatchedChip';
import { WatchedTray } from './WatchedTray';

if (window.quickpostr?.registerExtension) {
	window.quickpostr.registerExtension(NAME, {
		label: __('Watched', 'watchlogr'),
		// After title 10, date 20 and location 25.
		priority: 35,
		initialValue: () => null,
		isEmpty,
		serialize,
		// A picked title is a post by itself. Ignored before QuickPostr 0.23.0.
		standalone: true,
		chip: WatchedChip,
		tray: WatchedTray,
	});
}
