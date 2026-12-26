<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

declare( strict_types=1 );
namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\Actions\Hook\RawPageViewBeforeOutputHook;
use MediaWiki\Actions\RawAction;
use MediaWiki\Content\Content;
use MediaWiki\Context\IContextSource;
use MediaWiki\Hook\EditFilterMergedContentHook;
use MediaWiki\Language\RawMessage;
use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

class RDFTagHooks implements
	RawPageViewBeforeOutputHook,
	EditFilterMergedContentHook
{

	/**
	 * @param RawAction $rawAction
	 * @param string &$text
	 * @return bool
	 */
	public function onRawPageViewBeforeOutput( $rawAction, &$text ): bool {
		if ( !( $rawAction instanceof RawAction ) ) {
			return false;
		}

		$request = $rawAction->getRequest();
		if ( $request->getRawVal( 'export' ) === 'rdf' ) {
			$response = $request->response();
			$response->header( 'Content-Type: text/turtle; charset=UTF-8' );
			$response->header( 'Expires: 0' );
			$response->header( 'Pragma: no-cache' );
			$response->header( 'Cache-Control: no-store' );

			$title = $rawAction->getContext()->getTitle();
			if ( !( $title instanceof Title ) ) {
				return false;
			}

			$text = RDFTagParser::convertWikiCode2Turtle( $text, $title->getFullURL() );
			return true;
		}

		return false;
	}

	/**
	 * @param IContextSource $context
	 * @param Content $content
	 * @param Status $status
	 * @param string $summary
	 * @param User $user
	 * @param bool $minoredit
	 * @return bool
	 */
	public function onEditFilterMergedContent( IContextSource $context, Content $content, Status $status, $summary, User $user, $minoredit ) {
		$error = '';
		$config = MediaWikiServices::getInstance()->getConfigFactory()->makeConfig( 'wgLinkedWiki' );
		if ( $config->has( "CheckRDFPage" ) &&
			$config->get( "CheckRDFPage" ) &&
			$config->has( "RDFPipePath" ) &&
			$config->get( "RDFPipePath" ) &&
			preg_match( '#<rdf.*?>#is', $content->getWikitextForTransclusion(), $matches ) ) {

			$error = RDFPipeParser::checkError( $config->get( "RDFPipePath" ), $context, $content );
			if ( !empty( $error ) ) {
				$status->fatal(
					new RawMessage(
						"<div style='color: red'>"
						. htmlspecialchars( $error ) . "</div>"
					)
				);
				return false;
			}
		}
	}
}
