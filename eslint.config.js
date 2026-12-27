const wikimedia = require( 'eslint-config-wikimedia/flat' );

module.exports = [
	{
		ignores: [
			'**/coverage/**',
			'**/node_modules/**',
			'**/vendor/**',
			'**/resources/**',
			'**/js/flowchart.js',
			'**/js/lwgraph.js',
			'**/js/FlintSparqlEditor/**'
		]
	},
	...wikimedia( 'client', 'jquery', 'mediawiki' ),
	{
		rules: {
			'no-jquery/no-global-selector': [ 'warn', { allowIds: true } ],
			'no-redeclare': 'warn'
		}
	}
];
