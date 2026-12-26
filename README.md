# LinkedWiki

LinkedWiki is a MediaWiki extension.

- In your wiki, you can test your SPARQL queries via the special pages and create the wiki text.
- In a wiki page, you can insert the result of a query SPARQL.
- In a module/infobox (via Lua), you can reuse your RDF data.
- You can export a page (and its subpages, modules, images, and template) of your wiki in another wiki in one click.
- You can write directly in RDF/Turtle in the page or in the Data tab of pages.
- You can write rules in SHACL and see the last report in a special page.
- You can check your data (via Lua) with another knowledge base.
- You can call several SPARQL services of different editors in the wiki.
- You can restore all RDF data (in Lua and in all pages) of the wiki via a special page.

See the doc: https://www.mediawiki.org/wiki/Extension:LinkedWiki

## License

Copyright (c) 2026 Karima Rafes

This work is licensed under the Creative Commons Attribution-ShareAlike 4.0 Unported License. To view a copy of this license, visit https://creativecommons.org/licenses/by-sa/4.0/ or send a letter to Creative Commons, 171 Second Street, Suite 300, San Francisco, California, 94105, USA.

## Contact

If you have remarks, questions, or suggestions, please send them to karima.rafes@gmail.com.

## Installation

Put this line in your `LocalSettings.php` for the parser `sparql` and the special pages:

```php
wfLoadExtension( 'LinkedWiki' );
```

Optional extensions:

- **Scribunto** in order to use the Lua class of LinkedWiki (`SyntaxHighlight_GeSHi` + `WikiEditor`)
- **Capiunto** in order to build infoboxes
- **SyntaxHighlight_GeSHi** in order to use color syntax with RDF/Turtle and SPARQL
- **PushAll** can push a page with all subpages, images, and modules to another wiki in one click

## Tutorial and Download

See: https://www.mediawiki.org/wiki/Extension:LinkedWiki

## Release Notes

- **v3.8.0** — Major update to support version 1.47 by Karima Rafes <karima.rafes@gmail.com>
  - Import the tool `NamespaceData` directly in LinkedWiki to prepare version 4.0
  - Replace RDFUnit by PyShacl and rebuild the special page for the SHACL report
  - Replace Rapper by `rdflib`
  - Update the Lua code and the tests
  - Fix the bugs
  - Update Sgvizler
  - Add tests

- **v3.7.1** — Fix to support versions 1.39, 1.40, and 1.41 by Karima Rafes <karima.rafes@gmail.com>

- **v3.7.0** — Help the migration to version 1.39 by Karima Rafes <karima.rafes@gmail.com>

- **v3.6.4** — Fix bugs by Karima Rafes <karima.rafes@gmail.com>
  - Correctly remove comments from SPARQL because the parser in MediaWiki removes newlines in the HTML code and thus breaks the SPARQL queries for Sgvizler2 when the query has a comment line
  - Remove debug messages during the jobs
  - Use MediaViewer's external link with images of Wikimedia in infobox

- **v3.6.3** — Fix bugs by Karima Rafes <karima.rafes@gmail.com>
  - Fix bad IRIs for the shortcuts `DATAIRI` and `PAGEIRI`
  - Fix bad detection when there is not an RDF database for saving the data
  - Fix clean of error messages during the saving of RDF pages in the RDF database

- **v3.6.2** — Help the migration to version 3.6 by Karima Rafes <karima.rafes@gmail.com>
  - Addition of a button in the special `SaveRDF` page to rebuild all the properties of the wiki pages after the migration to version 3.6

- **v3.6.1** — Fix compatibility with 1.35, 1.36, and 1.37 by Karima Rafes <karima.rafes@gmail.com>
  - Fix `Lock wait timeout exceeded` during LinkedWiki's jobs

- **v3.6.0** — Refactoring, add features, and fix wiki cache refresh issues by Karima Rafes <karima.rafes@gmail.com>
  - For all pages: add tabs `Purge` (to refresh the page cache) and `Turtle` (for pages with an RDF tag)
  - For special page `SaveRDF`: print the status of wiki caches of pages with RDF or SPARQL queries
  - For the Lua lib: add function `query`, load CSS styles for infobox, add documentation, add internationalization messages, improve error management, and improve rendering and navigation of images
  - For SPARQL parser: add the parameter `preview`, fix CSV export and the short URLs `<PAGEIRI>` and `<DATAIRI>`
  - For RDFUnit (again an experimental tool): add the optional parameter `GraphsToCheckWithShacl` to add other graphs to check with the SHACL of wiki
  - For RDF tag: insert an RDF `BASE` if the page does not already have a `BASE`
  - Add wiki jobs: `LoadRDF` to automatize the loading of RDF pages and `InvalidatePageWithQueryJob` to fix wiki cache refresh issues (replace the tool `Tracking Categories` by `Pages with properties` in order to control the wiki cache of RDF pages, SPARQL queries, RDF modules, SPARQL/RDF errors, etc.)
  - Fix signatures
  - Upgrade scripts to JavaScript ES6 (but not Flint)
  - Upgrade all libs
  - Remove deprecated tools of precedent versions
  - Add many tests and automatize all tests in the GitHub project: `BorderCloud/mediawiki-extension-LinkedWiki-CI` (`T263990`, `T285703`, `T285631`, `T269851`, `T263995`, `T287882`, `T293747`, `T293750`, `T185521`)

- **v3.5.1** — Fix bugs by Karima Rafes <karima.rafes@gmail.com>
  - `HTTPMethodForWrite` not being set properly
  - Class HTML not being set properly in a special page

- **v3.5.0** — Add features and a fix by Karima Rafes <karima.rafes@gmail.com>
  - Add options `default` and `class` for SPARQL table (pull request #1 on GitHub by trueg)
  - Replace obsolete `<source>` tag by `<syntaxhighlight>` tag of `SyntaxHighlight_GeSHi`

- **v3.4.2** — Update for MediaWiki 1.35.0 by Karima Rafes <karima.rafes@gmail.com>
  - Replace the function `mw.getCurrentFrame()`

- **v3.4.0** — Update for MediaWiki 1.34.1 by Karima Rafes <karima.rafes@gmail.com>
  - Fix obsolete SQL queries
  - Update Sgvizler2
  - Move the forks of extensions `Push` and `NamespaceRelationals` into two new extensions (`PushAll` and `NamespaceData`)

- **v3.3.8** — Fix a bug by Ostrzycel <ostrzyciel.nozyczek@gmail.com>
  - Remove the use of `OutputPage::addWikitext()` removed in 1.34

- **v3.3.7** — Fix bugs by Karima Rafes <karima.rafes@gmail.com>
  - Fix problems about update data in mode preview and revision

- **v3.3.6** — Fix bugs by Karima Rafes <karima.rafes@gmail.com>
  - Fix `rebuildall` pages with Lua modules in version 1.33.1
  - Fix CSS

- **v3.3.5** — Update for MediaWiki 1.33.1 (objectives: stabilize and simplify the installation) by Karima Rafes <karima.rafes@gmail.com>
  - **BREAKING CHANGE:** Update `extension.json` to version 2 (see the new install/configuration)
  - Default configuration is now in `extension.json` and local configurations return in `LocalSettings.php`
  - `key.js` is removed and replaced by two variables to put in `LocalSettings.php`: `$wgLinkedWikiGoogleApiKey` and `$wgLinkedWikiOSMAccessToken`
  - New stable optional feature: insert tab `Data` on main pages and user pages to write RDF schemas and describe RDF in natural language (`NamespaceRelations` packaged in LinkedWiki)
  - New stable optional feature: insert tab `Push` on all pages to push a page with its subpages, data, templates, modules, and files from a private wiki to a public wiki in one click (`Push` packaged in LinkedWiki)
  - New stable optional feature: RDFUnit special page can generate a SHACL report (RDFUnit must be installed on the server)
  - New stable optional feature: write RDF/Turtle directly in a page with syntax checking before saving via RAPPER of RedlandLib (must be installed on the server)
  - `mediawiki-codesniffer` is now applied (`T227845`, `T143360`, `T215781`, `T185523`, `T183579`, `T182503`, `T200194`, `T143362`)

- **v3.2.1** — Refresh tests with the latest Selenium IDE by Karima Rafes <karima.rafes@gmail.com>
  - Fix bugs in the SPARQL editor special page and the Lua functions

- **v3.2.0** — Update special page by Karima Rafes <karima.rafes@gmail.com>
  - Refreshing data is possible now

- **v3.1.1** — Update Sgvizler2 and Bootstrap by Karima Rafes <karima.rafes@gmail.com>
  - Fix bugs in special page and parser
  - Fix error messages

- **v3.1.0** — Use Sgvizler2, JavaScript wrapper for easy visualization of SPARQL result sets (`T143364`) by Karima Rafes <karima.rafes@gmail.com>
  - Update lib `bordercloud/sparql`
  - Update `composer.json`
  - Fix `T165670` (`footer = no` respected when `templates` are used)
  - Fix `T143360` (improve SPARQL editor of the special page)

- **v3.0.0** — Insert new special page for Wikidata by Karima Rafes <karima.rafes@gmail.com>
  - Refactoring/cleaning the code
  - Upgrade loading/registration of LinkedWiki extension
  - Insert tests for Selenium IDE (and delete the old tests)
  - Add an experimental Lua class

- **v2.1.1** — Last version 2 before the version v3 by Karima Rafes <karima.rafes@gmail.com>
  - Fix bug with Wikidata
  - Update lib SPARQL 1.2.1
  - Fix bug with `OPTIONAL`

- **v2.1.0 Beta 1** — Extension LinkedWiki by Karima Rafes <karima.rafes@gmail.com>
  - Ready for Wikidata version beta
  - Fix bug about JQuery ($.browser)
  - Fix bug with template

- **v2.0.0 Alpha 1** — Simplify client SPARQL for MediaWiki (with or without SMW) by Karima Rafes <karima.rafes@gmail.com>
  - Remove ARC2 and replace with SPARQL (simple) lib
  - Add parameter `templateBare` (if `YES`: print only cells)
  - Add parameter `footer` (if `NO`: hide footer)
