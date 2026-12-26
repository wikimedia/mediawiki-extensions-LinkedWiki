<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\SpecialPage\SpecialPage;

class SpecialSparqlFlintEditor extends SpecialPage {

	public function __construct() {
		parent::__construct( 'linkedwiki-specialsparqlflinteditor' );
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
		$output = $this->getOutput();
		$output->addModules( [ 'ext.LinkedWiki.flint' ] );
		$output->addHTML( "<div id=\"flint-test\">" );
		$this->setHeaders();
	}
}
