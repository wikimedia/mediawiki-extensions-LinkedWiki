/**
 * JavaScript for the LinkedWiki extension.
 *
 * @see https://www.mediawiki.org/wiki/Extension:LinkedWiki
 *
 * @author Karima Rafes < karima dot rafes@gmail.com >
 */
/* globals sgvizler2 TomSelect */
// The semicolon is necessary: ResourceLoader concatenates this file after
// tom-select.complete.min.js, which does not end with a semicolon.
// eslint-disable-next-line no-extra-semi
;( function ( $ ) {
	$( () => {
		const $form = $( '#formSparqlQuery' );
		if ( !$form.length ) {
			return;
		}

		const $chart = $( '#chart' );
		const $config = $( '#config' );
		const $endpointOther = $( '#endpointOther' );

		$chart.selectchart( {
			action: 'render',
			subtext: 'classFullName',
			selected: 'bordercloud.visualization.DataTable'
		} );

		function renderOption( data, escape ) {
			const $option = data.$option;
			const icon = ( $option && $option.dataset.icon ) || '';
			const subtext = ( $option && $option.dataset.subtext ) || '';
			return '<div>' +
				( icon ? '<i class="' + escape( icon ) + ' me-2"></i>' : '' ) +
				'<span>' + escape( data.text ) + '</span>' +
				( subtext ? ' <small class="text-muted ms-2">' + escape( subtext ) + '</small>' : '' ) +
				'</div>';
		}

		const chartSelect = new TomSelect( $chart[ 0 ], {
			allowEmptyOption: false,
			maxOptions: null,
			render: {
				option: renderOption,
				item: renderOption
			}
		} );

		function selectedConfig() {
			return $config.find( 'option' ).eq( $config.prop( 'selectedIndex' ) );
		}

		// Endpoint, method and parameter follow the configuration
		function changeConfig() {
			const $selected = selectedConfig();
			const isOther = $config.val() === 'other';

			if ( !isOther ) {
				$endpointOther.val( '' );
			}
			$( '#fieldEndpoint' ).toggleClass( 'd-none', !isOther );
			$( '#method' ).val( $selected.attr( 'data-method' ) || '' );
			$( '#parameter' ).val( $selected.attr( 'data-parameter' ) || 'query' );
		}

		$config.on( 'change', changeConfig );
		changeConfig();

		$form.find( 'input[name=radio]' ).on( 'change', function () {
			$form.add( '#tabSparqlQuery' ).find( '.lw-sgvizler-only' )
				.toggleClass( 'd-none', this.value === 'php' );
			if ( this.value === 'php' ) {
				document.getElementById( 'resultTabButton' ).click();
			}
		} );

		function buildWikiText( query, chart, options, logsLevel ) {
			const config = $config.val();
			const endpoint = $endpointOther.val().trim();
			let wiki = '{{#sparql:\n' + query;

			if ( config === 'other' && endpoint !== '' ) {
				wiki += '\n|endpoint=' + endpoint;
			} else if ( config !== 'other' && config !== '' ) {
				wiki += '\n|config=' + config;
			} else {
				return 'An endpoint Sparql or a configuration by default is not found.';
			}
			wiki += '\n|chart=' + chart;

			if ( options !== '' ) {
				wiki += '\n|options=' + options;
			}
			if ( logsLevel !== '0' ) {
				wiki += '\n|log=' + logsLevel;
			}
			return wiki + '\n}}';
		}

		$( '#execQuery' ).on( 'click', () => {
			if ( $form.find( 'input[name=radio]:checked' ).val() === 'php' ) {
				$form.trigger( 'submit' );
				return;
			}

			const query = $( '#query' ).val();
			const chart = chartSelect.getValue();
			const options = $( '#options' ).val();
			const logsLevel = $( '#logsLevel' ).val();
			const $selected = selectedConfig();
			const endpoint = $config.val() === 'other' ?
				$endpointOther.val().trim() :
				$selected.attr( 'data-endpoint' );

			$( '#consoleWiki' ).text( buildWikiText( query, chart, options, logsLevel ) );
			$( '#consoleHtml' ).empty();
			$( '#consoleScript' ).empty();

			// A new container, to remove the attributes of the previous query
			const $result = $( '<div>' ).attr( 'id', 'result' );
			$( '#result' ).replaceWith( $result );
			document.getElementById( 'resultTabButton' ).click();

			if ( $selected.attr( 'data-credential' ) === 'true' ) {
				$result.append(
					$( '<b>' ).text( 'This SPARQL service is not accessible via Javascript.' )
				);
				return;
			}

			sgvizler2.create(
				'result',
				endpoint,
				query,
				chart,
				options,
				logsLevel,
				$( '#format' ).val(),
				$( '#method' ).val(),
				$( '#parameter' ).val(),
				$( '#lang' ).val()
			);

			sgvizler2.giveHTMLAndScript( 'result', 'consoleHtml', 'consoleScript' );

			const $example = $( '#example' );
			sgvizler2.containerDraw( 'result', {
				googleApiKey: $example.attr( 'data-googleapikey' ),
				osmAccessToken: $example.attr( 'data-osmaccesstoken' ),
				// Folder which contains the folder "lib" of Sgvizler2
				path: mw.config.get( 'wgScriptPath' ) + '/extensions/LinkedWiki/node_modules/sgvizler2/dist'
			} );
		} );

		$( '#seeDoc' ).on( 'click', () => {
			window.open( sgvizler2.getChartDoc( chartSelect.getValue() ), '_blank' );
		} );

		$( '#loadOption' ).on( 'click', () => {
			const chartOptions = sgvizler2.getChartOptions( 'result' );
			// Keep the current options while no chart is drawn
			if ( chartOptions ) {
				$( '#options' ).val( chartOptions );
			}
		} );
	} );
}( jQuery ) );
