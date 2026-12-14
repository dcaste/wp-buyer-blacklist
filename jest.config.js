const baseConfig = require( '@wordpress/scripts/config/jest-unit.config.js' );
const presetConfig = require( '@wordpress/jest-preset-default' );

module.exports = {
	...baseConfig,
	setupFilesAfterEnv: [
		...presetConfig.setupFilesAfterEnv,
		'<rootDir>/jest.setup.js',
	],
	transform: {
		...baseConfig.transform,
		'\\.mjs$': baseConfig.transform[ '\\.[jt]sx?$' ],
	},
	// bin/test-integration.sh downloads WooCommerce into .cache/, and tests/e2e/ runs under Playwright.
	testPathIgnorePatterns: [
		...( baseConfig.testPathIgnorePatterns ?? [ '/node_modules/' ] ),
		'<rootDir>/.cache/',
		'<rootDir>/tests/e2e/',
	],
	transformIgnorePatterns: [ 'node_modules/(?!(.*/)?(uuid|@wordpress)/)' ],
};
