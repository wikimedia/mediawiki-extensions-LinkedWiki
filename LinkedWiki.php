<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\Config\GlobalVarConfig;
use MediaWiki\Extension\Scribunto\Hooks\ScribuntoExternalLibrariesHook;
use MediaWiki\Hook\BeforePageDisplayHook;
use MediaWiki\Hook\TitleMoveHook;
use MediaWiki\MediaWikiServices;
use MediaWiki\Output\OutputPage;
use MediaWiki\Page\Hook\ArticleDeleteAfterSuccessHook;
use MediaWiki\Parser\Hook\ParserClearStateHook;
use MediaWiki\Parser\Hook\ParserFirstCallInitHook;
use MediaWiki\Parser\Parser;
use MediaWiki\Skin\Hook\SkinTemplateNavigation__UniversalHook;
use MediaWiki\Skin\Skin;
use MediaWiki\Skin\SkinTemplate;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

class LinkedWiki implements
	ParserFirstCallInitHook,
	ParserClearStateHook,
	ScribuntoExternalLibrariesHook,
	ArticleDeleteAfterSuccessHook,
	BeforePageDisplayHook,
	SkinTemplateNavigation__UniversalHook,
	TitleMoveHook
{
	/**
	 * @return GlobalVarConfig
	 */
	public static function makeConfig() {
		return new GlobalVarConfig( 'wgLinkedWiki' );
	}

	/**
	 * This hook is called when the parser initialises for the first time.
	 *
	 * @param Parser $parser Parser object being initialised
	 * @return bool|void True or no return value to continue or false to abort
	 * @since 1.35
	 */
	public function onParserFirstCallInit( $parser ) {
		$parser->setFunctionHook( 'sparql', SparqlParser::render( ... ) );
		$parser->setHook( 'rdf', RDFTagRenderer::render( ... ) );
		return true;
	}

	/**
	 * This hook is called at the end of Parser::clearState().
	 *
	 * @param Parser $parser Parser object being cleared
	 * @return bool|void True or no return value to continue or false to abort
	 * @since 1.35
	 */
	public function onParserClearState( $parser ) {
		LinkedWikiStatus::clearPagePropertiesViaParser( $parser );
	}

	/**
	 * @param string $engine
	 * @param array &$extraLibraries
	 * @return bool|void True or no return value to continue or false to abort
	 */
	public function onScribuntoExternalLibraries( string $engine, array &$extraLibraries ) {
		if ( $engine === 'lua' ) {
			$extraLibraries['linkedwiki'] = [
				'class' => LinkedWikiLuaLibrary::class,
				'services' => [],
			];
		}
		return true;
	}

	/**
	 * Use this hook to modify the output after an article has been deleted.
	 *
	 * @param Title $title Article that has been deleted
	 * @param OutputPage $output OutputPage that can be used to append the output
	 * @return bool|void True or no return value to continue or false to abort
	 * @since 1.35
	 */
	public function onArticleDeleteAfterSuccess( $title, $output ) {
		$config = MediaWikiServices::getInstance()->getConfigFactory()->makeConfig( 'wgLinkedWiki' );
		if ( !$config->has( "SPARQLServiceSaveDataOfWiki" )
			|| empty( $config->get( "SPARQLServiceSaveDataOfWiki" ) ) ) {
			$output->addHTML( "Database by default for the Wiki is not precised
			in the extension.json of the LinkedWiki extension.
			(parameter SPARQLServiceSaveDataOfWiki) : no data deleted." );
			return true;
		}

		$configDefaultSaveData = $config->get( "SPARQLServiceSaveDataOfWiki" );
		$configSaveData = new LinkedWikiConfig( $configDefaultSaveData );

		$subject = "<" . urldecode( $title->getFullURL() ) . ">";

		$parameters = [ "?subject" ];
		$values = [ $subject ];
		$q = str_replace(
			$parameters,
			$values,
			$configSaveData->getQueryDeleteSubject()
			);

		$endpoint = $configSaveData->getInstanceEndpoint();
		$response = $endpoint->query( $q, 'raw' );

		$err = $endpoint->getErrors();
		if ( $err ) {
			$message = $configSaveData->isDebug() ? $response . print_r( $err, true ) : "ERROR SPARQL (see details in mode debug)";
			$output->addWikiTextAsInterface( "ERROR : " . $message );
		} else {
			$output->addWikiTextAsInterface( "Data deleted." );
		}
		return true;
	}

	/**
	 * This hook is called before moving an article (title).
	 *
	 * @param Title $old Old title
	 * @param Title $nt New title
	 * @param User $user User who does the move
	 * @param string $reason Reason provided by the user
	 * @param Status &$status To abort the move, add a fatal error to this object
	 *    (i.e. call $status->fatal())
	 * @return bool|void True or no return value to continue or false to abort
	 * @since 1.35
	 */
	public function onTitleMove( Title $old, Title $nt, User $user, $reason, Status &$status ) {
		$config = MediaWikiServices::getInstance()->getConfigFactory()->makeConfig( 'wgLinkedWiki' );
		if ( !$config->has( "SPARQLServiceSaveDataOfWiki" )
			|| empty( $config->get( "SPARQLServiceSaveDataOfWiki" ) ) ) {
			// $form->getOutput()->addHTML("Database by default for the Wiki is not precised
			//			 in the extension.json of the LinkedWiki extension.
			//			 (parameter SPARQLServiceSaveDataOfWiki) : no data deleted.");
			return true;
		}

		$configDefaultSaveData = $config->get( "SPARQLServiceSaveDataOfWiki" );
		$configSaveData = new LinkedWikiConfig( $configDefaultSaveData );
		$subject = "<" . urldecode( $old->getFullURL() ) . ">";

		$parameters = [ "?subject" ];
		$values = [ $subject ];
		$q = str_replace( $parameters,
			$values,
			$configSaveData->getQueryDeleteSubject() );

		$endpoint = $configSaveData->getInstanceEndpoint();
		$response = $endpoint->query( $q, 'raw' );
		return true;
	}

	/**
	 * This hook is called prior to outputting a page.
	 *
	 * @param OutputPage $out
	 * @param Skin $skin
	 * @return void This hook must not abort, it must return no value
	 * @since 1.35
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		$title = $out->getTitle();

		if ( $title->isSpecial( 'linkedwiki-specialsparqlquery' ) ) {
			$out->addModules( [ 'ext.LinkedWiki.SpecialSparqlQuery' ] );
		}

		// Human or machine request ?
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? $_SERVER['HTTP_ACCEPT'] : "text/turtle";
		if ( strpos( $accept, "text/turtle" ) !== false ) {
			if ( LinkedWikiStatus::isPageWithRDF( $title ) ) {
				header(
					'Location: ' . $out->getTitle()->getFullURL() . "?action=raw&export=rdf"
				);
				exit;
			}
		}
	}

	/**
	 * This hook is called on both content and special pages
	 * after variants have been added.
	 *
	 * @param SkinTemplate $sktemplate
	 * @param array &$links Structured navigation links. This is used to alter the navigation for
	 *   skins which use buildNavigationUrls such as Vector.
	 *   Since 1.47, the keys 'footer-info', 'footer-places' and 'footer-icons'
	 *   are available for modifying footer menus (T318376). Items should use the
	 *   format `[ 'id' => 'footer-<section>-<key>', 'html' => '...' ]` matching
	 *   the structure used by SkinAddFooterLinks.
	 * @return void This hook must not abort, it must return no value
	 * @since 1.35
	 */
	public function onSkinTemplateNavigation__Universal( $sktemplate, &$links ): void {
		$title = $sktemplate->getTitle();
		$request = $sktemplate->getRequest();
		$links['actions']['linkedwiki-purge'] = [
			'text' => wfMessage( 'purge' )->text(),
			'class' => $request->getVal( 'action' ) == 'purge' ? 'selected' : '',
			'href' => $title->getLocalURL( 'action=purge' )
		];
		if ( LinkedWikiStatus::isPageWithRDF( $title ) ) {
			$links['actions']['linkedwiki-turtle'] = [
				'text' => 'Turtle',
				'class' => $request->getVal( 'action' ) == 'raw'
							&& $request->getVal( 'export' ) == 'rdf'
							? 'selected' : '',
				'href' => $title->getLocalURL( 'action=raw&export=rdf' )
			];
		}
	}
}
