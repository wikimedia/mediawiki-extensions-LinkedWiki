<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */
namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Registration\ExtensionRegistry;

class RDFTagRenderer {
	/**
	 * @param string $input
	 * @param array $args
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @return array
	 */
	public static function render( $input, array $args, Parser $parser, PPFrame $frame ) {
		$registry = ExtensionRegistry::getInstance();
		if ( $registry->isLoaded( 'SyntaxHighlight' ) || $registry->isLoaded( 'SyntaxHighlight_GeSHi' ) ) {
			// print RDF with the extension : SyntaxHighlight_GesShi
			$output = $parser->recursiveTagParse(
				"<syntaxhighlight lang=\"sparql\">" . $input . "</syntaxhighlight>",
				$frame
			);
		} else {
			$output = $parser->recursiveTagParse( "<pre>" . $input . "</pre>", $frame );
		}

		$parserOutput = $parser->getOutput();
		$parserOutput->setNumericPageProperty( LinkedWikiStatus::PAGEPROP_WRITER_TAG, 1 );
		$parser->addTrackingCategory( 'linkedwiki-category-rdf-page' );
		$constraint = isset( $args['constraint'] ) ? strtolower( $args['constraint'] ) : '';
		if ( $constraint == "shacl" ) {
			$parserOutput->setNumericPageProperty( LinkedWikiStatus::PAGEPROP_SHACL, 1 );
			$parser->addTrackingCategory( 'linkedwiki-category-rdf-schema' );
		}

		// push a job to load the data in the default database
		$queueJob = MediaWikiServices::getInstance()->getJobQueueGroup();
		$jobLoadData = new LoadRDFJob( $parser->getPage(), [] );
		$queueJob->push( $jobLoadData );
		return [ $output, 'isHTML' => true ];
	}
}
