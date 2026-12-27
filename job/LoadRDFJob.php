<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

use Exception;
use MediaWiki\JobQueue\Job;
use MediaWiki\Page\PageReference;

class LoadRDFJob extends Job {
	/**
	 * @param PageReference $page
	 * @param array $params
	 */
	public function __construct( $page, $params ) {
		// Replace synchroniseThreadArticleData with an identifier for your job.
		parent::__construct( 'LoadRDF', $page, $params );
		$this->removeDuplicates = true;
	}

	/**
	 * Execute the job
	 *
	 * @return bool
	 */
	public function run() {
		try {
			LinkedWikiStatus::loadTagsRDFInPage( $this->getTitle() );
		} catch ( Exception $e ) {
			$this->setLastError( "Error LoadRDFJob: " . $e->getMessage() );
		}
		return true;
	}
}
