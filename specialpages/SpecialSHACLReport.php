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
use MediaWiki\Language\Language;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\UserIdentity;
use MediaWiki\Utils\MWTimestamp;
use Wikimedia\Timestamp\TimestampFormat;

class SpecialSHACLReport extends SpecialPage {

	private const DEFAULT_PYSHACL_PATH = '/usr/local/bin/pyshacl';
	private const REPORT_FILE_PATH = '/tmp/linkedwiki_shacl_report.json';

	private readonly Config $config;

	public function __construct(
		ConfigFactory $configFactory,
	) {
		$this->config = $configFactory->makeConfig( 'wgLinkedWiki' );
		parent::__construct( 'linkedwiki-specialshaclreport' );
	}

	/** @inheritDoc */
	public function getRestriction(): string {
		return 'data-edit';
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
		$user = $this->getUser();
		$language = $this->getLanguage();

		if ( !$this->userCanExecute( $user ) ) {
			$this->displayRestrictionError();
			return;
		}

		$output->addModuleStyles( [ 'codex-styles' ] );

		$pyshaclPath = $this->config->has( 'PyShaclPath' ) && !empty( $this->config->get( 'PyShaclPath' ) )
			? (string)$this->config->get( 'PyShaclPath' )
			: self::DEFAULT_PYSHACL_PATH;

		if ( !is_file( $pyshaclPath ) || !is_executable( $pyshaclPath ) ) {
			$output->addHTML(
				Html::rawElement( 'div', [ 'class' => 'cdx-message cdx-message--error' ],
					Html::element( 'p', [],
						'pySHACL is not installed or not executable at: ' . $pyshaclPath
					)
				)
			);
			return;
		}

		if ( !$this->config->has( 'SPARQLServiceSaveDataOfWiki' )
			|| empty( $this->config->get( 'SPARQLServiceSaveDataOfWiki' ) ) ) {
			$output->addHTML(
				Html::rawElement( 'div', [ 'class' => 'cdx-message cdx-message--error' ],
					Html::element( 'p', [],
						'Database by default for the Wiki is not precised in the LocalSettings.php. '
						. '(parameter $wgLinkedWikiSPARQLServiceSaveDataOfWiki)'
					)
				)
			);
			return;
		}

		$configDefaultSaveData = $this->config->get( 'SPARQLServiceSaveDataOfWiki' );
		$configSaveData = new LinkedWikiConfig( $configDefaultSaveData );

		$request = $this->getRequest();
		$refresh = $request->getText( 'refresh' ) !== '';

		$graphOfDataset = (string)$configDefaultSaveData;
		$endpoint = $configSaveData->getInstanceEndpoint();
		$endpointRead = $endpoint->getEndpointRead();
		$login = $endpoint->getLogin();
		$password = $endpoint->getPassword();

		$ids = LinkedWikiStatus::getPagesWithSHACL();
		$schemaUrls = [];
		$lines = [];
		foreach ( $ids as $pageId ) {
			$title = Title::newFromID( $pageId );
			if ( $title === null ) {
				continue;
			}
			$rawUrl = $title->getFullURL( [ 'action' => 'raw', 'export' => 'rdf' ] );
			$schemaUrls[] = $rawUrl;
			$lines[] = '* [' . $title->getFullURL() . ' ' . $title->getPrefixedText() . '] ';
		}

		$output->addHTML(
			'<a href="?refresh=true" '
			. 'class="cdx-button cdx-button--fake-button cdx-button--fake-button--enabled'
			. ' cdx-button--action-progressive cdx-button--weight-primary">'
			. 'Refresh SHACL report</a>'
		);
		if ( $schemaUrls === [] ) {
			$output->addHTML( ' (No SHACL shapes in the wiki yet.)' );
		}

		$extraGraphs = $this->config->has( 'GraphsToCheckWithShacl' )
			? (array)$this->config->get( 'GraphsToCheckWithShacl' )
			: [];
		$graphs = array_values( array_unique( array_merge( [ $graphOfDataset ], $extraGraphs ) ) );

		$script = self::buildCopyPastePyShaclScript(
			$pyshaclPath,
			$endpointRead,
			"login",
			"password",
			$graphs,
			$schemaUrls,
			'human',
			false
		);

		$schemasHeading = $output->parseAsInterface( '== RDF schemas in the wiki ==' );
		$schemasIntro = $output->parseAsInterface(
			"You can add a new SHACL shape with the tag rdf with attribut constraint='shacl'."
		);
		$schemasExample = '<p>For example : '
			. htmlspecialchars( "<rdf constraint='shacl'>", ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
			. '</p>';
		$schemasList = $lines !== []
			? $output->parseAsInterface( implode( "\n", $lines ) )
			: '';

		$cliHeading = $output->parseAsInterface( '== pySHACL CLI commands ==' );
		$cliBlock = '<pre>'
			. htmlspecialchars( $script, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
			. '</pre>';

		$output->addHTML(
			'<details>'
			. '<summary>Configuration / Details</summary>'
			. '<div>'
			. $schemasHeading . $schemasIntro . $schemasExample . $schemasList
			. $cliHeading . $cliBlock
			. '</div>'
			. '</details>'
		);

		$output->addWikiTextAsInterface( '== Results ==' );
		if ( $refresh ) {
			$output->addHTML(
				self::refreshAndPrintTests(
					$pyshaclPath,
					$endpointRead,
					$login,
					$password,
					$graphs,
					$schemaUrls,
					$language,
					$user
				)
			);
		} else {
			$saved = self::loadSavedReport( self::REPORT_FILE_PATH );
			if ( $saved !== null ) {
				$output->addHTML(
					self::renderReportPayload( $saved, self::REPORT_FILE_PATH, $language, $user )
				);
			} else {
				$output->addHTML( 'Click "Refresh SHACL report" to run pySHACL validation.' );
			}
		}

		$this->setHeaders();
	}

	/**
	 * @param string $pyshaclPath
	 * @param string $endpointRead
	 * @param string|null $login
	 * @param string|null $password
	 * @param list<string> $graphs
	 * @param list<string> $schemaUrls
	 * @param ?Language $lang
	 * @param ?UserIdentity $user
	 * @return string
	 */
	public static function refreshAndPrintTests(
		string $pyshaclPath,
		string $endpointRead,
		?string $login,
		?string $password,
		array $graphs,
		array $schemaUrls,
		?Language $lang = null,
		?UserIdentity $user = null
	): string {
		$dataTurtle = self::fetchDataGraphTurtle( $endpointRead, $login, $password, $graphs );
		if ( $dataTurtle === null ) {
			return '<pre>ERROR: Unable to fetch RDF data graph from SPARQL endpoint.</pre>';
		}

		$shapesTurtle = [];
		foreach ( $schemaUrls as $url ) {
			$content = self::fetchUrlContent( $url );
			if ( $content !== null && trim( $content ) !== '' ) {
				$shapesTurtle[] = $content;
			}
		}

		$res = PyShaclParser::validate(
			$pyshaclPath,
			$dataTurtle,
			$shapesTurtle,
			'human',
			false
		);

		$payload = [
			'conforms' => (bool)$res['conforms'],
			'report' => (string)$res['report'],
			'error' => (string)$res['error'],
			'generated_at' => time(),
		];

		$saveFailed = !self::saveReportToFile( self::REPORT_FILE_PATH, $payload );

		$html = self::renderReportPayload( $payload, self::REPORT_FILE_PATH, $lang, $user );
		if ( $saveFailed ) {
			$html .= '<p><em>Warning: unable to persist report file in /tmp.</em></p>';
		}

		return $html;
	}

	/**
	 * @param string $endpointRead
	 * @param string|null $login
	 * @param string|null $password
	 * @param list<string> $graphs
	 * @return string|null
	 */
	private static function fetchDataGraphTurtle(
		string $endpointRead,
		?string $login,
		?string $password,
		array $graphs
	): ?string {
		$fromClauses = '';
		foreach ( $graphs as $graph ) {
			$safeIri = str_replace( [ '<', '>', ' ', "\r", "\n" ], '', $graph );
			if ( $safeIri !== '' ) {
				$fromClauses .= ' FROM <' . $safeIri . '>';
			}
		}

		$query = 'CONSTRUCT { ?s ?p ?o }' . $fromClauses . ' WHERE { ?s ?p ?o }';
		$separator = str_contains( $endpointRead, '?' ) ? '&' : '?';
		$url = $endpointRead . $separator . 'query=' . rawurlencode( $query );

		return self::fetchUrlContent( $url, 'text/turtle', $login, $password );
	}

	private static function fetchUrlContent(
		string $url,
		string $accept = 'text/turtle, application/n-triples;q=0.9, */*;q=0.1',
		?string $login = null,
		?string $password = null
	): ?string {
		$ch = curl_init( $url );
		if ( $ch === false ) {
			return null;
		}

		curl_setopt_array( $ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_HTTPHEADER => [ 'Accept: ' . $accept ],
		] );

		if ( $login !== null && $login !== '' ) {
			curl_setopt( $ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC );
			curl_setopt( $ch, CURLOPT_USERPWD, $login . ':' . ( $password ?? '' ) );
		}

		$body = curl_exec( $ch );
		$status = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );

		if ( !is_string( $body ) || $status < 200 || $status >= 300 ) {
			return null;
		}
		return $body;
	}

	/**
	 * Builds a copy-pasteable shell script to export RDF data from a SPARQL endpoint,
	 * run pySHACL in human-readable format, and provide commented cleanup commands.
	 *
	 * @param string $pyshaclPath Path to the pyshacl CLI executable.
	 * @param string $endpointRead SPARQL endpoint URL used to export the data graph.
	 * @param ?string $login Optional HTTP basic-auth username for the SPARQL endpoint.
	 * @param ?string $password Optional HTTP basic-auth password for the SPARQL endpoint.
	 * @param list<string> $graphs Named graph IRIs included via SPARQL FROM clauses.
	 * @param list<string> $schemaUrls SHACL shape URLs passed with -s flags.
	 * @param string $format Output format for pySHACL (forced to 'human' for display).
	 * @param bool $advanced Whether to enable SHACL advanced rules (-a).
	 * @return string Multi-line shell script ready to copy and paste.
	 */
	private static function buildCopyPastePyShaclScript(
		string $pyshaclPath,
		string $endpointRead,
		?string $login,
		?string $password,
		array $graphs,
		array $schemaUrls,
		string $format = 'human',
		bool $advanced = false
	): string {
		$outputFormat = 'human';

		$fromClauses = '';
		foreach ( $graphs as $graph ) {
			$safeIri = str_replace( [ '<', '>', ' ', "\r", "\n" ], '', $graph );
			if ( $safeIri !== '' ) {
				$fromClauses .= ' FROM <' . $safeIri . '>';
			}
		}

		$constructQuery = 'CONSTRUCT { ?s ?p ?o }' . $fromClauses . ' WHERE { ?s ?p ?o }';
		$curlAuth = ( $login !== null && $login !== '' )
			? "  --user " . escapeshellarg( $login . ':' . ( $password ?? '' ) ) . " \\\n"
			: '';

		$dataTmp = '/tmp/linkedwiki_data.ttl';
		$reportTmp = '/tmp/linkedwiki_shacl_report.txt';

		$curlCmd = "curl -fsSLG \\\n"
			. "  " . escapeshellarg( $endpointRead ) . " \\\n"
			. $curlAuth
			. "  -H " . escapeshellarg( 'Accept: text/turtle' ) . " \\\n"
			. "  --data-urlencode " . escapeshellarg( 'query=' . $constructQuery ) . " \\\n"
			. "  -o " . escapeshellarg( $dataTmp );

		$shaclLines = [
			escapeshellarg( $pyshaclPath ) . " \\",
			"  -df turtle \\",
			"  -sf turtle \\",
			"  -f " . escapeshellarg( $outputFormat ) . " \\",
		];
		if ( $advanced ) {
			$shaclLines[] = "  -a \\";
		}
		foreach ( $schemaUrls as $url ) {
			$shaclLines[] = "  -s " . escapeshellarg( $url ) . " \\";
		}
		$shaclLines[] = "  " . escapeshellarg( $dataTmp ) . " \\\n  > " . escapeshellarg( $reportTmp );
		$shaclCmd = implode( "\n", $shaclLines );

		$showReportCmd = "cat " . escapeshellarg( $reportTmp );
		$cleanupCmd = "# rm -f " . escapeshellarg( $dataTmp ) . " \\\n#   " . escapeshellarg( $reportTmp );

		return $curlCmd . "\n\n" . $shaclCmd . "\n\n" . $showReportCmd . "\n\n" . $cleanupCmd;
	}

	/**
	 * param $reportPath
	 * param array{conforms:bool,report:string,error:string,generated_at:int} $payload
	 */
	private static function saveReportToFile( string $reportPath, array $payload ): bool {
		if ( is_link( $reportPath ) ) {
			return false;
		}

		$json = json_encode( $payload, JSON_UNESCAPED_UNICODE );
		if ( !is_string( $json ) ) {
			return false;
		}

		$written = file_put_contents( $reportPath, $json, LOCK_EX );
		if ( $written === false || $written !== strlen( $json ) ) {
			return false;
		}

		@chmod( $reportPath, 0600 );
		clearstatcache( true, $reportPath );
		return true;
	}

	/**
	 * @return ?array{conforms:bool,report:string,error:string,generated_at:int}
	 */
	private static function loadSavedReport( string $reportPath ): ?array {
		clearstatcache( true, $reportPath );
		if ( !is_file( $reportPath ) || is_link( $reportPath ) || !is_readable( $reportPath ) ) {
			return null;
		}

		$raw = file_get_contents( $reportPath );
		if ( !is_string( $raw ) || $raw === '' ) {
			return null;
		}

		$data = json_decode( $raw, true );
		if ( !is_array( $data ) || !array_key_exists( 'report', $data ) ) {
			return null;
		}

		$mtime = filemtime( $reportPath );
		$generatedAt = isset( $data['generated_at'] )
			? (int)$data['generated_at']
			: ( $mtime !== false ? $mtime : time() );

		return [
			'conforms' => (bool)( $data['conforms'] ?? false ),
			'report' => (string)$data['report'],
			'error' => (string)( $data['error'] ?? '' ),
			'generated_at' => $generatedAt,
		];
	}

	/**
	 * @param array{conforms:bool,report:string,error:string,generated_at:int} $data
	 * @param ?string $reportPath
	 * @param ?Language $lang
	 * @param ?UserIdentity $user
	 */
	private static function renderReportPayload(
		array $data,
		?string $reportPath = null,
		?Language $lang = null,
		?UserIdentity $user = null
	): string {
		if ( $data['error'] !== '' && $data['report'] === '' ) {
			return '<pre>' . htmlspecialchars( $data['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</pre>';
		}

		$ts = new MWTimestamp( $data['generated_at'] );
		$mwTs = $ts->getTimestamp( TimestampFormat::MW );

		if ( $lang !== null ) {
			$adjusted = $user !== null
				? $lang->userAdjust( $mwTs, $user )
				: $mwTs;
			$formattedDate = $lang->timeanddate( $adjusted, true );
		} else {
			$formattedDate = $ts->getTimestamp( TimestampFormat::ISO_8601 );
		}

		$violations = self::parseShaclHumanViolations( $data['report'] );
		$violationCount = count( array_filter(
			$violations,
			static fn ( array $v ): bool => strcasecmp( $v['severity'], 'Violation' ) === 0
		) );
		$warningCount = count( array_filter(
			$violations,
			static fn ( array $v ): bool => strcasecmp( $v['severity'], 'Warning' ) === 0
		) );
		$infoCount = count( array_filter(
			$violations,
			static fn ( array $v ): bool => strcasecmp( $v['severity'], 'Info' ) === 0
		) );

		$statusClass = $data['conforms'] ? 'lw-shacl-badge--ok' : 'lw-shacl-badge--fail';
		$statusLabel = $data['conforms'] ? 'Conforms (PASS)' : 'Non-conforms (FAIL)';
		$uid = 'lw-shacl-' . substr( sha1( (string)$data['generated_at'] . (string)$reportPath ), 0, 8 );

		$html = '<style>
			.lw-shacl-card { border:1px solid #c8ccd1; border-radius:8px; padding:16px; background:#fff; margin:12px 0; }
			.lw-shacl-header { display:flex; flex-wrap:wrap; justify-content:space-between; gap:12px; align-items:center; }
			.lw-shacl-badge { display:inline-block; padding:4px 10px; border-radius:999px; font-weight:600; font-size:0.9em; }
			.lw-shacl-badge--ok { background:#dff6e4; color:#146c2e; border:1px solid #8fd19e; }
			.lw-shacl-badge--fail { background:#fde8e8; color:#9b1c1c; border:1px solid #f8b4b4; }
			.lw-shacl-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(120px,1fr)); gap:10px; margin:14px 0; }
			.lw-shacl-kpi { background:#f8f9fa; border:1px solid #eaecf0; border-radius:6px; padding:10px 12px; }
			.lw-shacl-kpi strong { display:block; font-size:1.35em; }
			.lw-shacl-meta { color:#54595d; font-size:0.9em; margin:4px 0; }
			.lw-shacl-toolbar { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:10px 0; }
			.lw-shacl-filter { padding:4px 10px; border:1px solid #a2a9b1; border-radius:4px; background:#f8f9fa; cursor:pointer; font-size:0.88em; }
			.lw-shacl-filter.is-active { background:#36c; color:#fff; border-color:#36c; }
			.lw-shacl-search { padding:4px 8px; border:1px solid #a2a9b1; border-radius:4px; font-size:0.88em; min-width:200px; }
			.lw-shacl-table { width:100%; border-collapse:collapse; margin-top:10px; font-size:0.92em; }
			.lw-shacl-table th, .lw-shacl-table td { border:1px solid #eaecf0; padding:8px 10px; text-align:left; vertical-align:top; }
			.lw-shacl-table th { background:#f8f9fa; }
			.lw-shacl-sev { padding:2px 6px; border-radius:4px; font-size:0.8em; font-weight:600; background:#fff3cd; color:#664d03; }
			.lw-shacl-sev--violation { background:#f8d7da; color:#842029; }
			details.lw-shacl-raw { margin-top:14px; }
			details.lw-shacl-raw summary { cursor:pointer; font-weight:600; }
		</style>';

		$html .= '<div class="lw-shacl-card" id="' . htmlspecialchars( $uid, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '">';
		$html .= '<div class="lw-shacl-header">';
		$html .= '<span class="lw-shacl-badge ' . $statusClass . '">'
			. htmlspecialchars( $statusLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
			. '</span>';
		$html .= '<div class="lw-shacl-meta"><strong>Generated at:</strong> '
			. '<time datetime="' . htmlspecialchars( gmdate( 'c', $data['generated_at'] ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '">'
			. htmlspecialchars( $formattedDate, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
			. '</time></div>';
		$html .= '</div>';

		if ( $reportPath !== null && $reportPath !== '' ) {
			$html .= '<p class="lw-shacl-meta"><strong>Report file (in PrivateTmp) :</strong> <code>'
				. htmlspecialchars( $reportPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
				. '</code></p>';
		}

		$html .= '<div class="lw-shacl-kpis">'
			. '<div class="lw-shacl-kpi"><span>Violations</span><strong>' . $violationCount . '</strong></div>'
			. '<div class="lw-shacl-kpi"><span>Warnings</span><strong>' . $warningCount . '</strong></div>'
			. '<div class="lw-shacl-kpi"><span>Infos</span><strong>' . $infoCount . '</strong></div>'
			. '<div class="lw-shacl-kpi"><span>Total</span><strong>' . count( $violations ) . '</strong></div>'
			. '</div>';

		if ( $violations !== [] ) {
			$html .= '<div class="lw-shacl-toolbar">'
				. '<button type="button" class="lw-shacl-filter is-active" data-sev="all">All (' . count( $violations ) . ')</button>'
				. '<button type="button" class="lw-shacl-filter" data-sev="violation">Violation (' . $violationCount . ')</button>'
				. '<button type="button" class="lw-shacl-filter" data-sev="warning">Warning (' . $warningCount . ')</button>'
				. '<input type="search" class="lw-shacl-search" placeholder="Filter IRI or message..." />'
				. '</div>';

			$html .= '<table class="lw-shacl-table"><thead><tr>'
				. '<th>Severity</th><th>Focus Node</th><th>Path</th><th>Value Node</th><th>Message</th>'
				. '</tr></thead><tbody>';
			foreach ( $violations as $v ) {
				$sevLower = strtolower( $v['severity'] );
				$sevClass = $sevLower === 'violation'
					? 'lw-shacl-sev lw-shacl-sev--violation'
					: 'lw-shacl-sev';
				$valueHtml = $v['value_node'] !== ''
					? self::linkifyIri( $v['value_node'] )
					: '<em>—</em>';
				$html .= '<tr data-sev="' . htmlspecialchars( $sevLower, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '">'
					. '<td><span class="' . $sevClass . '">' . htmlspecialchars( $v['severity'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</span></td>'
					. '<td>' . self::linkifyIri( $v['focus_node'] ) . '</td>'
					. '<td>' . self::linkifyIri( $v['path'] ) . '</td>'
					. '<td>' . $valueHtml . '</td>'
					. '<td>' . htmlspecialchars( $v['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</td>'
					. '</tr>';
			}
			$html .= '</tbody></table>';

		} elseif ( !$data['conforms'] && $data['report'] !== '' ) {
			$html .= PyShaclParser::formatHumanReportWithLinks( $data['report'] );
		}

		if ( $data['error'] !== '' ) {
			$html .= '<pre>' . htmlspecialchars( $data['error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</pre>';
		}

		$jsonPreview = json_encode(
			$data,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		$html .= '<details class="lw-shacl-raw"><summary>Raw JSON payload</summary>'
			. '<pre>' . htmlspecialchars( (string)$jsonPreview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</pre></details>';

		$html .= '</div>';

		$html .= '<script>(function(){'
			. 'var root=document.getElementById(' . json_encode( $uid ) . ');'
			. 'if(!root){return;}'
			. 'var sev="all",q="";'
			. 'var rows=Array.prototype.slice.call(root.querySelectorAll("tbody tr"));'
			. 'var btns=Array.prototype.slice.call(root.querySelectorAll(".lw-shacl-filter"));'
			. 'var inp=root.querySelector(".lw-shacl-search");'
			. 'function apply(){'
			. 'rows.forEach(function(r){'
			. 'var okSev=(sev==="all"||r.getAttribute("data-sev")===sev);'
			. 'var okQ=(q===""||r.textContent.toLowerCase().indexOf(q)!==-1);'
			. 'r.style.display=(okSev&&okQ)?"":"none";'
			. '});'
			. '}'
			. 'btns.forEach(function(b){b.addEventListener("click",function(){'
			. 'sev=b.getAttribute("data-sev");'
			. 'btns.forEach(function(x){x.classList.toggle("is-active",x===b);});'
			. 'apply();'
			. '});});'
			. 'if(inp){inp.addEventListener("input",function(){q=inp.value.trim().toLowerCase();apply();});}'
			. '})();</script>';

		return $html;
	}

	/**
	 * @return list<array{severity:string,focus_node:string,path:string,value_node:string,message:string}>
	 */
	private static function parseShaclHumanViolations( string $report ): array {
		if ( trim( $report ) === '' ) {
			return [];
		}

		$parts = preg_split(
			'/(?m)^[ \t]*(?:Constraint Violation|Validation Result) in /',
			$report
		) ?: [];

		if ( count( $parts ) > 1 ) {
			array_shift( $parts );
		}

		$items = [];
		foreach ( $parts as $block ) {
			$severity = preg_match( '/Severity:\s*sh:(\w+)/i', $block, $m ) ? $m[1] : 'Violation';
			$focus = preg_match( '/Focus Node:\s*<?([^>\r\n]+)>?/i', $block, $m ) ? trim( $m[1] ) : '';
			$path = preg_match( '/Result Path:\s*<?([^>\r\n]+)>?/i', $block, $m ) ? trim( $m[1] ) : '';
			$valueNode = preg_match( '/Value Node:\s*(.+)/i', $block, $m ) ? trim( $m[1] ) : '';
			$message = preg_match( '/Message:\s*(.+)/i', $block, $m ) ? trim( $m[1] ) : trim( $block );

			$valueNode = preg_replace( '/\s+/', ' ', $valueNode ) ?? $valueNode;
			$message = preg_replace( '/\s+/', ' ', $message ) ?? $message;

			if ( $focus === '' && $path === '' && $valueNode === '' && $message === '' ) {
				continue;
			}

			$items[] = [
				'severity' => $severity,
				'focus_node' => $focus,
				'path' => $path,
				'value_node' => $valueNode,
				'message' => $message,
			];
		}

		return $items;
	}

	/**
	 * @param string $value
	 * @param array<string,string> $prefixes Optional prefix-to-base-IRI map (e.g. ['ns1' => 'http://example.org/ns#'])
	 */
	private static function linkifyIri( string $value, array $prefixes = [] ): string {
		$trimmed = trim( $value, " \t\n\r\0\x0B<>" );
		if ( $trimmed === '' ) {
			return '<em>—</em>';
		}

		$href = null;
		if ( preg_match( '/^https?:\/\//i', $trimmed ) && filter_var( $trimmed, FILTER_VALIDATE_URL ) ) {
			$href = $trimmed;
		} elseif ( preg_match( '/^([A-Za-z][\w.-]*):(.+)$/', $trimmed, $m ) ) {
			$prefix = $m[1];
			$local = $m[2];
			if ( isset( $prefixes[$prefix] ) ) {
				$href = $prefixes[$prefix] . $local;
			}
		}

		if ( $href !== null ) {
			return Html::element( 'a', [
				'href' => $href,
				'target' => '_blank',
				'rel' => 'noopener noreferrer',
			], $trimmed );
		}

		return '<code>' . htmlspecialchars( $trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</code>';
	}
}
