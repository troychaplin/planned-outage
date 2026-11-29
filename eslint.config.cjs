/**
 * ESLint config: wp-scripts defaults, plus the @wordpress/* packages that are
 * provided by WordPress at runtime (externalized by the build) rather than
 * installed as npm dependencies.
 */
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaultConfig,
	{
		settings: {
			'import/core-modules': [
				'@wordpress/api-fetch',
				'@wordpress/components',
				'@wordpress/compose',
				'@wordpress/data',
				'@wordpress/date',
				'@wordpress/element',
				'@wordpress/i18n',
				'@wordpress/notices',
			],
		},
	},
];
