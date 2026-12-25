/**
 * Jest configuration.
 *
 * `@wordpress/scripts` 36 moved test-unit-js to Vitest and stopped shipping
 * Jest defaults, so the few settings this suite needs are set here: the
 * *.test.js match, stylesheet imports mapped to an empty module, and the
 * WordPress Babel preset through babel-jest.
 */
module.exports = {
	testEnvironment: 'jsdom',
	testMatch: ['**/?(*.)test.[jt]s?(x)'],
	testPathIgnorePatterns: [
		'/node_modules/',
		'<rootDir>/vendor/',
		'<rootDir>/lib/',
		'<rootDir>/.claude/',
		'<rootDir>/.quickpostr/',
	],
	moduleNameMapper: {
		'\\.(scss|css)$': '<rootDir>/tests/js/style-mock.js',
	},
	transform: {
		'\\.[jt]sx?$': [
			'babel-jest',
			{ presets: ['@wordpress/babel-preset-default'] },
		],
	},
};
