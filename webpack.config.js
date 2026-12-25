const defaultConfig = require('@wordpress/scripts/config/webpack.config');

module.exports = {
	...defaultConfig,
	entry: {
		quickpostr: './src/quickpostr/index.js',
		settings: './src/settings/index.js',
		'blocks/watched/index': './src/blocks/watched/index.js',
	},
};
