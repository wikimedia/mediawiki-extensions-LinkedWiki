<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\Html\Html;
use RuntimeException;

class PyShaclParser {

	private const MAX_GRAPH_BYTES = 10 * 1024 * 1024; // 10 MiB
	private const PROCESS_TIMEOUT_SECONDS = 30;
	private const MAX_OUTPUT_CHARS = 64 * 1024;

	/**
	 * Validates an RDF graph (Turtle) against one or more SHACL shapes graphs (Turtle) via pySHACL.
	 *
	 * @param string $pyshaclPath Explicit path to the pyshacl executable (e.g., /usr/local/bin/pyshacl)
	 * @param string $dataGraphTurtle Turtle content of the data graph to validate
	 * @param list<string> $shapesGraphsTurtle List of SHACL shapes graphs in Turtle format
	 * @param string $format pySHACL output format ('human', 'table', 'turtle', 'json-ld', 'nt', 'xml')
	 * @param bool $advanced Enables SHACL-AF / advanced rules (--advanced)
	 * @return array{conforms:bool,exit_code:int,report:string,error:string,timed_out:bool}
	 */
	public static function validate(
		string $pyshaclPath,
		string $dataGraphTurtle,
		array $shapesGraphsTurtle,
		string $format = 'human',
		bool $advanced = false
	): array {
		if ( !is_file( $pyshaclPath ) || !is_executable( $pyshaclPath ) ) {
			return [
				'conforms' => false,
				'exit_code' => 127,
				'report' => '',
				'error' => 'pySHACL validator error: binary not found or not executable.',
				'timed_out' => false,
			];
		}

		if ( $shapesGraphsTurtle === [] ) {
			return [
				'conforms' => true,
				'exit_code' => 0,
				'report' => 'No SHACL shapes provided.',
				'error' => '',
				'timed_out' => false,
			];
		}

		if ( strlen( $dataGraphTurtle ) > self::MAX_GRAPH_BYTES ) {
			return [
				'conforms' => false,
				'exit_code' => 1,
				'report' => '',
				'error' => 'Data graph exceeds maximum allowed size for SHACL validation.',
				'timed_out' => false,
			];
		}

		$dataFile = self::createSecureTempFile( '.ttl' );
		if ( $dataFile === null ) {
			return [
				'conforms' => false,
				'exit_code' => 1,
				'report' => '',
				'error' => 'Unable to allocate temporary file for RDF data graph.',
				'timed_out' => false,
			];
		}

		$shapeFiles = [];
		try {
			if ( !self::writeTempTurtle( $dataFile, $dataGraphTurtle ) ) {
				return [
					'conforms' => false,
					'exit_code' => 1,
					'report' => '',
					'error' => 'Failed to persist RDF data graph for validation.',
					'timed_out' => false,
				];
			}

			foreach ( $shapesGraphsTurtle as $idx => $shapeTurtle ) {
				if ( trim( $shapeTurtle ) === '' ) {
					continue;
				}
				if ( strlen( $shapeTurtle ) > self::MAX_GRAPH_BYTES ) {
					return [
						'conforms' => false,
						'exit_code' => 1,
						'report' => '',
						'error' => "SHACL schema #{$idx} exceeds maximum allowed size.",
						'timed_out' => false,
					];
				}
				$shapeFile = self::createSecureTempFile( '.ttl' );
				if ( $shapeFile === null || !self::writeTempTurtle( $shapeFile, $shapeTurtle ) ) {
					return [
						'conforms' => false,
						'exit_code' => 1,
						'report' => '',
						'error' => "Failed to persist SHACL schema #{$idx}.",
						'timed_out' => false,
					];
				}
				$shapeFiles[] = $shapeFile;
			}

			if ( $shapeFiles === [] ) {
				return [
					'conforms' => true,
					'exit_code' => 0,
					'report' => 'No non-empty SHACL shapes provided.',
					'error' => '',
					'timed_out' => false,
				];
			}

			$allowedFormats = [ 'human', 'table', 'turtle', 'json-ld', 'nt', 'xml' ];
			$outputFormat = in_array( $format, $allowedFormats, true ) ? $format : 'human';

			$cmd = [
				$pyshaclPath,
				'-df', 'turtle',
				'-sf', 'turtle',
				'-f', $outputFormat,
			];
			if ( $advanced ) {
				$cmd[] = '-a';
			}
			foreach ( $shapeFiles as $shapeFile ) {
				$cmd[] = '-s';
				$cmd[] = $shapeFile;
			}
			$cmd[] = $dataFile;

			$proc = self::runBoundedProcess(
				$cmd,
				self::PROCESS_TIMEOUT_SECONDS,
				self::MAX_OUTPUT_CHARS
			);

			$stdout = self::sanitizeDiagnostic( $proc['stdout'] );
			$stderr = self::stripPythonTraceback( self::sanitizeDiagnostic( $proc['stderr'] ) );

			if ( $proc['timed_out'] ) {
				return [
					'conforms' => false,
					'exit_code' => 124,
					'report' => $stdout,
					'error' => 'SHACL validation timed out.',
					'timed_out' => true,
				];
			}

			// pyshacl CLI convention: exit 0 = Conforms (True), exit 1 = Violation / Non-conforms (False)
			if ( $proc['exit_code'] === 0 ) {
				return [
					'conforms' => true,
					'exit_code' => 0,
					'report' => $stdout,
					'error' => '',
					'timed_out' => false,
				];
			}

			if ( $proc['exit_code'] === 1 && $stdout !== '' ) {
				return [
					'conforms' => false,
					'exit_code' => 1,
					'report' => $stdout,
					'error' => $stderr,
					'timed_out' => false,
				];
			}

			return [
				'conforms' => false,
				'exit_code' => $proc['exit_code'],
				'report' => $stdout,
				'error' => $stderr !== '' ? $stderr : 'pySHACL validation failed.',
				'timed_out' => false,
			];
		} finally {
			self::unlinkIfRegularFile( $dataFile );
			foreach ( $shapeFiles as $shapeFile ) {
				self::unlinkIfRegularFile( $shapeFile );
			}
		}
	}

	/**
	 * Formats a pySHACL human-readable report inside a <pre> block while turning
	 * HTTP(S) IRIs (such as Focus Node) into clickable links.
	 *
	 * @param string $reportHuman Report generated with pyshacl -f human
	 * @return string HTML markup ready for $output->addHTML()
	 */
	public static function formatHumanReportWithLinks( string $reportHuman ): string {
		$escaped = htmlspecialchars( $reportHuman, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

		$linked = preg_replace_callback(
			'/&lt;(https?:\/\/[^&\s<>]+)&gt;/i',
			static function ( array $matches ): string {
				$url = html_entity_decode( $matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
				if ( !filter_var( $url, FILTER_VALIDATE_URL ) ) {
					return $matches[0];
				}

				$link = Html::element(
					'a',
					[
						'href' => $url,
						'target' => '_blank',
						'rel' => 'noopener noreferrer',
					],
					$url
				);

				return '&lt;' . $link . '&gt;';
			},
			$escaped
		);

		return '<pre>' . ( $linked ?? $escaped ) . '</pre>';
	}

	private static function writeTempTurtle( string $path, string $content ): bool {
		$written = file_put_contents( $path, $content, LOCK_EX );
		if ( $written === false || $written !== strlen( $content ) ) {
			return false;
		}
		@chmod( $path, 0600 );
		return true;
	}

	private static function unlinkIfRegularFile( string $path ): void {
		if ( is_file( $path ) && !is_link( $path ) ) {
			@unlink( $path );
		}
	}

	private static function createSecureTempFile( string $suffix ): ?string {
		$baseDir = sys_get_temp_dir();
		if ( $baseDir === '' || !is_dir( $baseDir ) || !is_writable( $baseDir ) ) {
			return null;
		}

		$tempPath = tempnam( $baseDir, 'mw_shacl_' );
		if ( $tempPath === false ) {
			return null;
		}

		if ( is_link( $tempPath ) ) {
			@unlink( $tempPath );
			return null;
		}

		$targetPath = $tempPath . $suffix;
		if ( !@rename( $tempPath, $targetPath ) ) {
			@unlink( $tempPath );
			return null;
		}

		return $targetPath;
	}

	/**
	 * @param list<string> $command
	 * @return array{exit_code:int,stdout:string,stderr:string,timed_out:bool}
	 */
	private static function runBoundedProcess(
		array $command,
		int $timeoutSeconds,
		int $maxOutputChars
	): array {
		$descriptors = [
			0 => [ 'file', '/dev/null', 'r' ],
			1 => [ 'pipe', 'w' ],
			2 => [ 'pipe', 'w' ],
		];

		$env = [
			'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
			'LC_ALL' => 'C.UTF-8',
		];

		$process = proc_open( $command, $descriptors, $pipes, null, $env );
		if ( !is_resource( $process ) ) {
			$last = error_get_last();
			throw new RuntimeException(
				'Failed to start pySHACL process: ' . ( $last['message'] ?? 'unknown error' )
			);
		}

		stream_set_blocking( $pipes[1], false );
		stream_set_blocking( $pipes[2], false );

		$stdout = '';
		$stderr = '';
		$timedOut = false;
		$deadline = microtime( true ) + $timeoutSeconds;

		while ( true ) {
			$status = proc_get_status( $process );

			$outChunk = fread( $pipes[1], 4096 );
			if ( is_string( $outChunk ) && $outChunk !== '' ) {
				$rem = $maxOutputChars - strlen( $stdout );
				if ( $rem > 0 ) {
					$stdout .= substr( $outChunk, 0, $rem );
				}
			}

			$errChunk = fread( $pipes[2], 4096 );
			if ( is_string( $errChunk ) && $errChunk !== '' ) {
				$rem = $maxOutputChars - strlen( $stderr );
				if ( $rem > 0 ) {
					$stderr .= substr( $errChunk, 0, $rem );
				}
			}

			if ( !$status['running'] ) {
				break;
			}

			if ( microtime( true ) >= $deadline ) {
				$timedOut = true;
				proc_terminate( $process, 9 );
				break;
			}

			usleep( 50_000 );
		}

		while ( !feof( $pipes[1] ) && strlen( $stdout ) < $maxOutputChars ) {
			$chunk = fread( $pipes[1], 4096 );
			if ( !is_string( $chunk ) || $chunk === '' ) {
				break;
			}
			$stdout .= substr( $chunk, 0, $maxOutputChars - strlen( $stdout ) );
		}

		while ( !feof( $pipes[2] ) && strlen( $stderr ) < $maxOutputChars ) {
			$chunk = fread( $pipes[2], 4096 );
			if ( !is_string( $chunk ) || $chunk === '' ) {
				break;
			}
			$stderr .= substr( $chunk, 0, $maxOutputChars - strlen( $stderr ) );
		}

		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$exitCode = proc_close( $process );

		return [
			'exit_code' => $timedOut ? 124 : $exitCode,
			'stdout' => $stdout,
			'stderr' => $stderr,
			'timed_out' => $timedOut,
		];
	}

	private static function sanitizeDiagnostic( string $value ): string {
		$stripped = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value ) ?? '';
		$validUtf8 = mb_convert_encoding( $stripped, 'UTF-8', 'UTF-8' );
		if ( !is_string( $validUtf8 ) ) {
			return '';
		}
		return trim( $validUtf8 );
	}

	private static function stripPythonTraceback( string $stderr ): string {
		$marker = 'Traceback (most recent call last):';
		$pos = strpos( $stderr, $marker );
		if ( $pos === false ) {
			return $stderr;
		}
		if ( preg_match(
				'/^(?:[A-Za-z_][\w.]*\.)?[A-Za-z_]\w*(?:Error|Exception|BadSyntax):.*$/ms',
				$stderr,
				$m,
				PREG_OFFSET_CAPTURE,
				$pos
			) === 1 ) {
			return substr( $stderr, $m[0][1] );
		}
		return $stderr;
	}
}
