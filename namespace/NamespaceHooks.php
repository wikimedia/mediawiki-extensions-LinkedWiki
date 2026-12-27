<?php
namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\MediaWikiServices;
use MediaWiki\Skin\Hook\SkinTemplateNavigation__UniversalHook;
use MediaWiki\Skin\SkinTemplate;

class NamespaceHooks implements SkinTemplateNavigation__UniversalHook {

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
		$services = MediaWikiServices::getInstance();
		$config = $services->getConfigFactory()->makeConfig( 'wgLinkedWiki' );

		if ( $config->get( 'NamespaceDataShow' ) && isset( $links['associated-pages'] ) ) {
			$nsRelations = new NamespaceData();
			$nsRelations->injectTabs( $sktemplate, $links['associated-pages'] );
		}
	}
}
