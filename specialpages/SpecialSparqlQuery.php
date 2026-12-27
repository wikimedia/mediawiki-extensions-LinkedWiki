<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\Config\Config;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\Html\Html;
use MediaWiki\SpecialPage\SpecialPage;

class SpecialSparqlQuery extends SpecialPage {

	private readonly Config $config;

	public function __construct(
		ConfigFactory $configFactory,
	) {
		$this->config = $configFactory->makeConfig( 'wgLinkedWiki' );
		parent::__construct( 'linkedwiki-specialsparqlquery' );
	}

	/**
	 * @return string
	 */
	public function getGroupName() {
		return 'linkedwiki_group';
	}

	/**
	 * @param null $par
	 */
	public function execute( $par = null ) {
		$this->setHeaders();
		$output = $this->getOutput();
		$output->addModules( [ 'ext.LinkedWiki.SpecialSparqlQuery' ] );

		$request = $this->getRequest();
		$configDefault = $this->config->get( 'SPARQLServiceByDefault' );

		$query = $request->getText( 'query' );
		$endpoint = trim( $request->getText( 'endpoint' ) );
		$config = trim( $request->getText( 'config', $configDefault ?? '' ) );
		$idConfig = $config !== 'other' ? $config : '';
		$isPhp = $request->getText( 'radio', 'sgvizler2' ) === 'php';
		// Elements only used by the JavaScript visualizations
		$jsOnly = 'lw-sgvizler-only' . ( $isPhp ? ' d-none' : '' );

		$output->addWikiMsg( 'linkedwiki-specialsparqlquery_mainpage' );

		$html = Html::openElement( 'div', [ 'class' => 'container-fluid px-0 py-3' ] );
		$html .= Html::openElement( 'form', [
			'method' => 'post',
			'name' => 'formQuery',
			'id' => 'formSparqlQuery'
		] );

		// Configuration
		$html .= $this->formRow(
			'linkedwiki-specialsparqlquery_chooseaconfiguration',
			'config',
			$this->printSelectConfig( $idConfig )
		);

		// Endpoint (only for the configuration "Other")
		$html .= $this->formRow(
			'linkedwiki-specialsparqlquery_endpointsparql',
			'endpointOther',
			Html::element( 'input', [
				'class' => 'form-control',
				'type' => 'url',
				'id' => 'endpointOther',
				'name' => 'endpoint',
				'value' => $endpoint
			] ) . Html::element(
				'div',
				[ 'class' => 'form-text' ],
				'Example: https://query.wikidata.org/sparql'
			),
			[ 'id' => 'fieldEndpoint', 'class' => $idConfig !== '' ? 'd-none' : '' ]
		);

		// Query
		$html .= $this->formRow(
			'linkedwiki-specialsparqlquery_query',
			'query',
			Html::textarea(
				'query',
				$query !== '' ? $query : $this->config->get( 'QuerySparqlInSpecialPage' ),
				[
					'class' => 'form-control font-monospace',
					'id' => 'query',
					'rows' => 8,
					'lang' => 'sparql',
					'dir' => 'ltr',
					'spellcheck' => 'false'
				]
			)
		);

		// Rendering mode
		$radios = $this->radio(
			'radio1',
			'sgvizler2',
			!$isPhp,
			$this->msg( 'linkedwiki-specialsparqlquery_option1part1javascriptvisualizationsof' )->escaped()
			. ' ' . Html::element( 'a', [ 'href' => 'https://bordercloud.github.io/sgvizler2/' ], 'Sgvizler2' )
			. ' ' . $this->msg( 'linkedwiki-specialsparqlquery_option1part2details' )->escaped()
		);
		$radios .= $this->radio(
			'radio2',
			'php',
			$isPhp,
			$this->msg( 'linkedwiki-specialsparqlquery_option2tableonly' )->escaped()
		);
		$html .= Html::rawElement( 'div', [ 'class' => 'row mb-3' ],
			Html::rawElement( 'div', [ 'class' => 'col-sm-10 offset-sm-2' ], $radios )
		);

		$html .= $this->printSgvizlerOptions( $jsOnly );
		$html .= $this->printActions( $jsOnly );

		$html .= Html::closeElement( 'form' );
		$html .= Html::closeElement( 'div' );

		// Tabs
		$html .= Html::rawElement( 'ul', [
			'class' => 'nav nav-tabs mt-3',
			'role' => 'tablist',
			'id' => 'tabSparqlQuery'
		],
			$this->tabButton( 'resultTab', 'linkedwiki-specialsparqlquery_result', true )
			. $this->tabButton( 'wikiTab', 'linkedwiki-specialsparqlquery_usethisquery' )
			. $this->tabButton( 'htmlTab', 'linkedwiki-specialsparqlquery_html', false, $jsOnly )
			. $this->tabButton( 'scriptTab', 'linkedwiki-specialsparqlquery_javascript', false, $jsOnly )
		);

		$html .= Html::openElement( 'div', [ 'class' => 'tab-content' ] );

		// Tab: result
		$table = '';
		if ( $query !== '' && $isPhp ) {
			$arr = SparqlParser::tableHTML(
				null,
				$query,
				$idConfig,
				$endpoint,
				'wikitable sortable',
				'',
				'',
				'',
				'',
				null,
				false,
				false,
				2,
				2,
				'no result'
			);
			$table = $arr[0];
		}

		// The API keys are on the parent of #result, so they are not copied in the tab "HTML"
		$attributes = [ 'id' => 'example', 'class' => 'p-4' ];
		if ( $this->config->has( 'GoogleApiKey' ) ) {
			$attributes['data-googleapikey'] = $this->config->get( 'GoogleApiKey' );
		}
		if ( $this->config->has( 'OSMAccessToken' ) ) {
			$attributes['data-osmaccesstoken'] = $this->config->get( 'OSMAccessToken' );
		}
		$html .= Html::rawElement( 'div', [
			'class' => 'tab-pane active',
			'id' => 'resultTab',
			'role' => 'tabpanel'
		],
			Html::rawElement( 'div', $attributes,
				Html::rawElement( 'div', [ 'id' => 'result' ], $table )
			)
		);

		// Tab: use this query in the wiki
		$html .= Html::openElement( 'div', [
			'class' => 'tab-pane',
			'id' => 'wikiTab',
			'role' => 'tabpanel'
		] );
		$html .= Html::openElement( 'div', [ 'class' => 'bg-light p-4' ] );
		$output->addHTML( $html );
		$output->addWikiMsg( 'linkedwiki-specialsparqlquery_usethisquery_tutorial' );

		$html = Html::element(
			'pre',
			[ 'id' => 'consoleWiki', 'dir' => 'ltr' ],
			$this->wikiText( $query, $endpoint, $config, $configDefault )
		);
		$html .= Html::closeElement( 'div' );
		$html .= Html::closeElement( 'div' );

		// Tabs: HTML and JavaScript
		$html .= $this->consolePane( 'htmlTab', 'consoleHtml' );
		$html .= $this->consolePane( 'scriptTab', 'consoleScript' );

		$html .= Html::closeElement( 'div' );
		$output->addHTML( $html );
	}

	/**
	 * @param string $configIri
	 * @return string
	 */
	protected function printSelectConfig( $configIri ) {
		$options = '';
		$configs = $this->config->get( 'ConfigSPARQLServices' );

		foreach ( $configs as $key => $value ) {
			if ( $key === 'http://www.example.org' ) {
				continue;
			}

			$attributes = [
				'value' => $key,
				'selected' => $key === $configIri,
				'data-credential' => isset( $value['login'] ) ? 'true' : 'false'
			];
			if ( !isset( $value['login'] ) ) {
				$attributes['data-endpoint'] = $value['endpointRead'] ?? null;
				$attributes['data-method'] = $value['HTTPMethodForRead'] ?? null;
				$attributes['data-parameter'] = $value['nameParameterRead'] ?? null;
			}
			$options .= Html::element( 'option', $attributes, $key );
		}

		$options .= Html::element(
			'option',
			[ 'value' => 'other', 'selected' => $configIri === '' ],
			'Other'
		);

		return Html::rawElement(
			'select',
			[ 'id' => 'config', 'name' => 'config', 'class' => 'form-select' ],
			$options
		);
	}

	/**
	 * Options of Sgvizler2
	 *
	 * @param string $class
	 * @return string
	 */
	private function printSgvizlerOptions( $class ) {
		$html = Html::openElement( 'div', [ 'id' => 'sgvizlerInputsForm', 'class' => $class ] );

		$html .= $this->formRow(
			'linkedwiki-specialsparqlquery_options',
			'options',
			Html::rawElement( 'div', [ 'class' => 'input-group' ],
				Html::element( 'input', [
					'class' => 'form-control',
					'type' => 'text',
					'id' => 'options',
					'value' => 'width=100%!height=500px',
					'placeholder' => 'JSON / chart options'
				] )
				. Html::element(
					'button',
					[ 'type' => 'button', 'id' => 'loadOption', 'class' => 'btn btn-outline-primary' ],
					$this->msg( 'linkedwiki-specialsparqlquery_loadoptions' )->text()
				)
			)
		);

		// Format and query parameter
		$html .= Html::rawElement( 'div', [ 'class' => 'row mb-3 align-items-center' ],
			$this->label( 'linkedwiki-specialsparqlquery_format', 'format' )
			. Html::rawElement( 'div', [ 'class' => 'col-sm-4 mb-2 mb-sm-0' ],
				Html::element( 'input', [ 'class' => 'form-control', 'type' => 'text', 'id' => 'format' ] )
			)
			. $this->label( 'linkedwiki-specialsparqlquery_parameter', 'parameter' )
			. Html::rawElement( 'div', [ 'class' => 'col-sm-4' ],
				Html::element( 'input', [
					'class' => 'form-control',
					'type' => 'text',
					'id' => 'parameter',
					'value' => 'query'
				] )
			)
		);

		// Method, logs level and language
		$lang = str_starts_with( $this->getLanguage()->getCode(), 'fr' ) ? 'fr' : 'en';
		$html .= Html::rawElement( 'div', [ 'class' => 'row mb-3 align-items-center' ],
			$this->label( 'linkedwiki-specialsparqlquery_method', 'method' )
			. $this->smallSelect( 'method', [ '' => '', 'GET' => 'GET', 'POST' => 'POST' ], '' )
			. $this->label( 'linkedwiki-specialsparqlquery_loglevel', 'logsLevel' )
			. $this->smallSelect( 'logsLevel', [ '0' => '0', '1' => '1', '2' => '2' ], '2' )
			. $this->label( 'linkedwiki-specialsparqlquery_language', 'lang' )
			. $this->smallSelect( 'lang', [ 'en' => 'English', 'fr' => 'Français' ], $lang )
		);

		return $html . Html::closeElement( 'div' );
	}

	/**
	 * Chart selector and buttons
	 *
	 * @param string $jsOnly
	 * @return string
	 */
	private function printActions( $jsOnly ) {
		return Html::rawElement( 'div', [
			'class' => 'd-flex justify-content-end align-items-center flex-wrap gap-2 pt-2 border-top'
		],
			Html::rawElement( 'div', [ 'class' => $jsOnly, 'style' => 'min-width: 320px;' ],
				Html::element( 'select', [
					'id' => 'chart',
					'aria-label' => $this->msg( 'linkedwiki-specialsparqlquery_visualization' )->text()
				] )
			)
			. Html::element(
				'button',
				[ 'type' => 'button', 'id' => 'execQuery', 'class' => 'btn btn-primary' ],
				$this->msg( 'linkedwiki-specialsparqlquery_sendquery' )->text()
			)
			. Html::element(
				'button',
				[ 'type' => 'button', 'id' => 'seeDoc', 'class' => 'btn btn-secondary ' . $jsOnly ],
				$this->msg( 'linkedwiki-specialsparqlquery_seethedoc' )->text()
			)
		);
	}

	/**
	 * Wiki text to copy when the query is executed in PHP
	 *
	 * @param string $query
	 * @param string $endpoint
	 * @param string $config
	 * @param string|null $configDefault
	 * @return string
	 */
	private function wikiText( $query, $endpoint, $config, $configDefault ) {
		if ( $query === '' ) {
			return '';
		}
		$template = "{{#sparql:\n" . $query;
		if ( $config === 'other' && $endpoint !== '' ) {
			$template .= "\n|endpoint=" . $endpoint;
		} elseif ( $config !== '' && $config !== 'other' ) {
			if ( $config !== $configDefault ) {
				$template .= "\n|config=" . $config;
			}
		} else {
			return 'An endpoint Sparql or a configuration by default is not found.';
		}
		return $template . "\n}}";
	}

	/**
	 * @param string $message
	 * @param string $for
	 * @return string
	 */
	private function label( $message, $for ) {
		return Html::element(
			'label',
			[ 'for' => $for, 'class' => 'col-sm-2 col-form-label' ],
			$this->msg( $message )->text()
		);
	}

	/**
	 * @param string $message
	 * @param string $for
	 * @param string $content HTML
	 * @param array $attributes
	 * @return string
	 */
	private function formRow( $message, $for, $content, $attributes = [] ) {
		$attributes['class'] = trim( 'row mb-3 ' . ( $attributes['class'] ?? '' ) );
		return Html::rawElement( 'div', $attributes,
			$this->label( $message, $for )
			. Html::rawElement( 'div', [ 'class' => 'col-sm-10' ], $content )
		);
	}

	/**
	 * @param string $id
	 * @param array $values value => label
	 * @param string $selected
	 * @return string
	 */
	private function smallSelect( $id, $values, $selected ) {
		$options = '';
		foreach ( $values as $value => $label ) {
			$options .= Html::element(
				'option',
				[ 'value' => (string)$value, 'selected' => (string)$value === $selected ],
				$label
			);
		}
		return Html::rawElement( 'div', [ 'class' => 'col-sm-2 mb-2 mb-sm-0' ],
			Html::rawElement( 'select', [ 'id' => $id, 'class' => 'form-select' ], $options )
		);
	}

	/**
	 * @param string $id
	 * @param string $value
	 * @param bool $checked
	 * @param string $label HTML
	 * @return string
	 */
	private function radio( $id, $value, $checked, $label ) {
		return Html::rawElement( 'div', [ 'class' => 'form-check' ],
			Html::element( 'input', [
				'class' => 'form-check-input',
				'type' => 'radio',
				'name' => 'radio',
				'id' => $id,
				'value' => $value,
				'checked' => $checked
			] )
			. Html::rawElement( 'label', [ 'class' => 'form-check-label', 'for' => $id ], $label )
		);
	}

	/**
	 * @param string $target
	 * @param string $message
	 * @param bool $active
	 * @param string $class
	 * @return string
	 */
	private function tabButton( $target, $message, $active = false, $class = '' ) {
		return Html::rawElement( 'li', [ 'class' => trim( 'nav-item ' . $class ), 'role' => 'presentation' ],
			Html::element( 'button', [
				'class' => $active ? 'nav-link active' : 'nav-link',
				'id' => $target . 'Button',
				'type' => 'button',
				'role' => 'tab',
				'data-bs-toggle' => 'tab',
				'data-bs-target' => '#' . $target,
				'aria-controls' => $target,
				'aria-selected' => $active ? 'true' : 'false'
			], $this->msg( $message )->text() )
		);
	}

	/**
	 * @param string $id
	 * @param string $idPre
	 * @return string
	 */
	private function consolePane( $id, $idPre ) {
		return Html::rawElement( 'div', [ 'class' => 'tab-pane', 'id' => $id, 'role' => 'tabpanel' ],
			Html::rawElement( 'div', [ 'class' => 'bg-light p-4' ],
				Html::element( 'pre', [ 'id' => $idPre, 'dir' => 'ltr' ] )
			)
		);
	}
}
