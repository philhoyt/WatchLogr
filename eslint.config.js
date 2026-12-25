const wpPlugin = require('@wordpress/eslint-plugin');
const jestPlugin = require('eslint-plugin-jest');

module.exports = [
	{
		ignores: [
			'lib/**',
			'build/**',
			'node_modules/**',
			'vendor/**',
			'.quickpostr/**',
		],
	},
	...wpPlugin.configs.recommended,
	{
		rules: {
			// @wordpress/* packages are externals WordPress supplies at run
			// time (dependency extraction), so they are not in package.json.
			'import/no-unresolved': 'off',
			'import/no-extraneous-dependencies': 'off',
		},
	},
	// Readability limits for source; tests are long by nature.
	{
		files: ['src/**/*.js'],
		ignores: ['src/**/*.test.js'],
		rules: {
			complexity: ['warn', 10],
			'max-depth': ['warn', 4],
			'max-params': ['warn', 4],
			'max-lines-per-function': [
				'warn',
				{ max: 80, skipBlankLines: true, skipComments: true },
			],
		},
	},
	// The unit suite stays on Jest (wp-scripts test-unit-jest); the default
	// test override in @wordpress/eslint-plugin 27+ targets Vitest instead.
	{
		...jestPlugin.configs['flat/recommended'],
		files: ['src/**/*.test.js'],
	},
];
