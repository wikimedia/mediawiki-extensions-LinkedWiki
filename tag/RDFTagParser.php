<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

class RDFTagParser {

	/**
	 * @param string $wikicode
	 * @param string $IRISource
	 * @return mixed
	 */
	public static function convertWikiCode2Turtle( $wikicode, $IRISource ) {
		$textTemp = "";
		preg_match_all(
			'#<rdf.*?>(.*?)</rdf>#is',
			$wikicode,
			$matches
		);
		foreach ( $matches[1] as $source ) {
			$textTemp .= $source;
		}

		// todo Clean ?
		$parameters = [ "?subject", "?type", "?property" ];
		$iri = "<" . $IRISource . ">";
		$values = [ $iri, $iri, $iri ];
		$text = str_replace( $parameters,
			$values,
			$textTemp );

		if ( preg_match( "/BASE\s</i", $text ) ) {
			return $text;
		} else {
			return "BASE <" . $IRISource . ">\n" . $text;
		}
	}
}
