import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const SIZES = [
	{ value: 'thumbnail', label: __('Thumbnail', 'watchlogr') },
	{ value: 'medium', label: __('Medium', 'watchlogr') },
	{ value: 'large', label: __('Large', 'watchlogr') },
	{ value: 'full', label: __('Full size', 'watchlogr') },
];

/**
 * Editor view: the settings and a sample of the layout. The real content
 * depends on the post, which a template does not have, so the editor shows
 * placeholder text.
 *
 * @param {Object}                       props
 * @param {Object}                       props.attributes    Block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Updates attributes.
 * @return {Element} The editor view.
 */
export default function Edit({ attributes, setAttributes }) {
	const { showPoster, posterSize, showCredit } = attributes;

	return (
		<>
			<InspectorControls>
				<PanelBody title={__('Settings', 'watchlogr')}>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Show poster', 'watchlogr')}
						checked={showPoster}
						onChange={(value) =>
							setAttributes({ showPoster: value })
						}
					/>
					{showPoster && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={__('Poster size', 'watchlogr')}
							value={posterSize}
							options={SIZES}
							onChange={(value) =>
								setAttributes({ posterSize: value })
							}
						/>
					)}
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Show TMDB credit', 'watchlogr')}
						help={__(
							'Prints the notice TMDB requires from sites that show its data.',
							'watchlogr'
						)}
						checked={showCredit}
						onChange={(value) =>
							setAttributes({ showCredit: value })
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div {...useBlockProps()}>
				{showPoster && (
					<div
						className="wp-block-watchlogr-watched__poster wp-block-watchlogr-watched__poster--sample"
						aria-hidden="true"
					/>
				)}
				<div className="wp-block-watchlogr-watched__body">
					<p className="wp-block-watchlogr-watched__title">
						{__('Film or show title', 'watchlogr')}{' '}
						<span className="wp-block-watchlogr-watched__year">
							(2024)
						</span>
					</p>
					<p className="wp-block-watchlogr-watched__episode">
						{__('S1 E3 · Episode name', 'watchlogr')}
					</p>
					{showCredit && (
						<p className="wp-block-watchlogr-watched__credit">
							{__(
								'This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.',
								'watchlogr'
							)}
						</p>
					)}
				</div>
			</div>
		</>
	);
}
