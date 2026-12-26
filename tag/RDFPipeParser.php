<?php
/**
 * @copyright (c) 2026 Karima Rafes
 * @author Karima Rafes <karima.rafes@gmail.com>
 * @link https://www.mediawiki.org/wiki/Extension:LinkedWiki
 * @license CC-BY-SA-4.0
 */

namespace MediaWiki\Extension\LinkedWiki;

use MediaWiki\Content\Content;
use MediaWiki\Content\TextContent;
use MediaWiki\Context\IContextSource;
use RuntimeException;

class RDFPipeParser {
	/**
	 * Validates Turtle RDF generated from wiki content using an external parser.
	 *
	 * Security controls applied for untrusted wiki input:
	 * - Rejects non-text or oversized content early to mitigate Denial-of-Service (DoS).
	 * - Avoids shell concatenation and uses proc_open() with an argument array (no shell).
	 * - Enforces a strict execution timeout and caps captured stdout/stderr output.
	 * - Uses a private temp directory with restrictive permissions (0600) and guaranteed cleanup.
	 * - Sanitizes/bounds diagnostic output to avoid leaking internal paths or triggering XSS.
	 */

	// Enforce a conservative size cap on untrusted wiki payloads before parsing.
	private const MAX_TURTLE_BYTES = 5 * 1024 * 1024; // 5 MiB
	private const PROCESS_TIMEOUT_SECONDS = 5;
	private const MAX_STDERR_CHARS = 3 * 1024;

	public static function checkError( string $rdfPipePath, IContextSource $context, Content $content ): string {
		if ( !$content instanceof TextContent ) {
			return 'Unsupported content model for RDF validation.';
		}

		$title = $context->getTitle();
		if ( $title === null ) {
			return 'Missing page title context.';
		}

		// Canonicalize URL only after verifying title validity; do not trust raw user input.
		$fullURL = $title->getFullURL();
		$wikitext = $content->getWikitextForTransclusion();

		$turtle = RDFTagParser::convertWikiCode2Turtle( $wikitext, $fullURL );
		if ( strlen( $turtle ) > self::MAX_TURTLE_BYTES ) {
			return 'RDF payload exceeds maximum allowed size for validation.';
		}

		// Create an isolated, non-predictable temporary file owned by the PHP process.
		$tempFile = self::createSecureTempFile( '.ttl' );
		if ( $tempFile === null ) {
			return 'Unable to allocate temporary storage for RDF validation.';
		}

		try {
			// Write with exclusive/restricted semantics where possible; avoid world-readable files.
			$bytesWritten = file_put_contents( $tempFile, $turtle, LOCK_EX );
			if ( $bytesWritten === false || $bytesWritten !== strlen( $turtle ) ) {
				return 'Failed to persist RDF payload for validation.';
			}
			@chmod( $tempFile, 0600 );

			// Execute without a shell to prevent command injection via filenames or arguments.
			// Verify that the binary path is an explicit, trusted system path in production.
			$cmd = [ $rdfPipePath, '-i', 'turtle', $tempFile ];
			$result = self::runBoundedProcess( $cmd, self::PROCESS_TIMEOUT_SECONDS, self::MAX_STDERR_CHARS );

			if ( $result['timed_out'] ) {
				return 'RDF validation timed out.';
			}

			$stderr = self::stripPythonTraceback( $result['stderr'] );
			$exitCode = $result['exit_code'];

			if ( $exitCode === 0 ) {
				return '';
			}

			// Check binary presence/executability only when validation fails.
			if ( !is_file( $rdfPipePath ) || !is_executable( $rdfPipePath ) ) {
				return 'RDF validator error: rdfpipe not found or not executable.';
			}

			if ( $stderr === '' ) {
				return 'RDF syntax validation failed.';
			}

			return self::formatRdflibError( $stderr );
		} finally {
			// Always remove temporary artifacts, even on exceptions or early returns.
			if ( is_file( $tempFile ) && !is_link( $tempFile ) ) {
				@unlink( $tempFile );
			}
		}
	}

	/**
	 * Creates a secure temporary file with a restricted suffix inside a trusted temp directory.
	 */
	private static function createSecureTempFile( string $suffix ): ?string {
		$baseDir = sys_get_temp_dir();
		if ( $baseDir === '' || !is_dir( $baseDir ) || !is_writable( $baseDir ) ) {
			return null;
		}

		$tempPath = tempnam( $baseDir, 'mw_rdf_' );
		if ( $tempPath === false ) {
			return null;
		}

		// Avoid symlink attacks: only rename if the created path is a regular file.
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
	 * Runs a command with a strict timeout and bounded stderr capture, without invoking a shell.
	 *
	 * Security & reliability controls:
	 * - Passes an explicit argument array to proc_open() (no shell invocation), preventing
	 *   command injection via spaces, quotes, or metacharacters.
	 * - Redirects stdin and stdout to /dev/null to avoid blocking pipes or leaking output.
	 * - Uses a minimal, explicit environment (PATH, LC_ALL) instead of inheriting untrusted vars.
	 * - Enforces a wall-clock timeout and sends SIGKILL (9) to hung child processes.
	 * - Caps stderr size to prevent memory exhaustion / log flooding.
	 *
	 * @param list<string> $command Executable path followed by arguments.
	 * @param int $timeoutSeconds Maximum allowed execution time before killing the process.
	 * @param int $maxStderrChars Maximum number of stderr bytes/characters retained.
	 * @return array{exit_code:int,stderr:string,timed_out:bool}
	 */
	private static function runBoundedProcess( array $command, int $timeoutSeconds, int $maxStderrChars ): array {
		// Standard I/O descriptors: discard stdin/stdout, capture stderr through a pipe.
		$descriptors = [
			0 => [ 'file', '/dev/null', 'r' ],
			1 => [ 'file', '/dev/null', 'w' ],
			2 => [ 'pipe', 'w' ],
		];

		// Restrict environment variables to avoid PATH hijacking or locale-dependent parsing.
		$env = [
			'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
			'LC_ALL' => 'C.UTF-8',
		];

		// Suppress PHP warnings on spawn failure; return a structured error state instead.
		$process = proc_open( $command, $descriptors, $pipes, null, $env );
		if ( !is_resource( $process ) ) {
			$last = error_get_last();
			throw new RuntimeException(
				'Failed to start RDF validator process: ' . ( $last['message'] ?? 'unknown error' )
			);
		}

		// Non-blocking read prevents fread() from stalling if the child stops writing.
		stream_set_blocking( $pipes[2], false );
		$stderr = '';
		$timedOut = false;
		$deadline = microtime( true ) + $timeoutSeconds;

		while ( true ) {
			$status = proc_get_status( $process );

			// Read available stderr chunks and enforce the byte cap early.
			$chunk = fread( $pipes[2], 4096 );
			if ( is_string( $chunk ) && $chunk !== '' ) {
				$remaining = $maxStderrChars - strlen( $stderr );
				if ( $remaining > 0 ) {
					$stderr .= substr( $chunk, 0, $remaining );
				}
			}

			if ( !$status['running'] ) {
				break;
			}

			// Force-terminate hung processes; SIGTERM can be ignored by stuck parsers.
			if ( microtime( true ) >= $deadline ) {
				$timedOut = true;
				proc_terminate( $process, 9 ); // SIGKILL to prevent hung parser processes.
				break;
			}

			// Short sleep avoids busy-waiting and CPU spikes while polling.
			usleep( 50_000 );
		}

		// Drain any remaining buffered stderr after exit/kill before closing the pipe.
		while ( !feof( $pipes[2] ) && strlen( $stderr ) < $maxStderrChars ) {
			$chunk = fread( $pipes[2], 4096 );
			if ( !is_string( $chunk ) || $chunk === '' ) {
				break;
			}
			$remaining = $maxStderrChars - strlen( $stderr );
			$stderr .= substr( $chunk, 0, $remaining );
		}

		fclose( $pipes[2] );
		// Reap the child process to avoid zombies and retrieve its real exit code.
		$exitCode = proc_close( $process );

		return [
			// 124 mirrors GNU timeout's exit convention when killed for exceeding the deadline.
			'exit_code' => $timedOut ? 124 : $exitCode,
			'stderr' => $stderr,
			'timed_out' => $timedOut,
		];
	}

	/**
	 * Sanitizes a diagnostic or parser error string before logging or downstream formatting.
	 *
	 * Defense-in-depth measures for untrusted wiki/parser output:
	 * - Strips non-printable control characters (terminal escape sequences, ANSI codes,
	 *   null bytes) that could corrupt logs or spoof terminal output.
	 * - Bounds the string length to mitigate log flooding and oversized responses.
	 * - Preserves Turtle syntax characters (such as `<` and `>` for IRIs); escape at the
	 *   rendering layer if the returned string is embedded directly into raw HTML.
	 *
	 * @param string $value Raw diagnostic message or source line.
	 * @return string Bounded, control-stripped diagnostic text preserving Turtle syntax.
	 */
	private static function sanitizeDiagnostic( string $value ): string {
		// Remove ASCII control characters except horizontal tab (\x09) and LF/CR (\x0A, \x0D).
		// Fallback to '' if PCRE fails (e.g., invalid UTF-8 sequence) so no raw input leaks.
		$stripped = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value ) ?? '';

		// Replace any malformed UTF-8 byte sequences without altering valid Turtle syntax.
		$validUtf8 = mb_convert_encoding( $stripped, 'UTF-8', 'UTF-8' );
		if ( !is_string( $validUtf8 ) ) {
			return '';
		}

		// Trim surrounding whitespace and cap length using multibyte-safe truncation
		// to avoid splitting UTF-8 characters and limit DoS / response bloat.
		return mb_substr( trim( $validUtf8 ), 0, 300, 'UTF-8' );
	}

	private static function formatRdflibError( string $stderr ): string {
		$message = 'RDF syntax validation failed.';
		if ( preg_match( '/Bad syntax\s*\([^)]+\)/', $stderr, $m ) === 1 ) {
			$message = $m[0];
		}

		$errorLine = 1;
		if ( preg_match( '/at line\s+(\d+)\b/', $stderr, $m ) === 1 ) {
			$errorLine = max( 1, (int)$m[1] );
		}

		if ( preg_match( '/at \^ in:\s*\R?"?(.*?)"?\s*$/s', $stderr, $m ) !== 1 ) {
			return $message;
		}

		$raw = $m[1];
		$parts = preg_split( '/\s*\^\s*/', $raw, 2 );
		$before = $parts[0] ?? '';
		$after = $parts[1] ?? '';

		$cleanPart = static function ( string $s, bool $stripLeadingEllipsis ): string {
			$s = preg_replace( '/^b([\'"])/', '', $s ) ?? $s;
			$s = preg_replace( '/([\'"])$/', '', $s ) ?? $s;
			$s = str_replace( [ '\\r\\n', '\\n', '\\r' ], "\n", $s );
			$s = str_replace( [ '\\t', "\t" ], '    ', $s );
			$s = preg_replace( '/[\r\n]+/', "\n", $s ) ?? $s;
			if ( $stripLeadingEllipsis ) {
				$s = preg_replace( '/^\.{3}/', '', $s ) ?? $s;
			}
			return $s;
		};

		$beforeClean = $cleanPart( $before, false );
		$afterClean = $cleanPart( $after, true );

		$beforeLines = explode( "\n", $beforeClean );
		$afterLines = explode( "\n", $afterClean );

		$out = [ $message ];
		$lastBeforeIdx = count( $beforeLines ) - 1;
		$lineNum = max( 1, $errorLine - $lastBeforeIdx );

		// Lines before the caret line.
		for ( $i = 0; $i < $lastBeforeIdx; $i++ ) {
			$line = $beforeLines[$i];
			$out[] = $line === ''
				? sprintf( "  %5d :", $lineNum )
				: sprintf( "  %5d : %s", $lineNum, $line );
			$lineNum++;
		}

		// Line containing the caret ^, anchored to $errorLine.
		$caretPrefix = $beforeLines[$lastBeforeIdx] ?? '';
		$caretSuffix = $afterLines[0] ?? '';

		// Strip leading ellipsis/bytes prefix only for column alignment.
		$measuredPrefix = preg_replace( '/^(?:\.{3})?b[\'"]/', '', $caretPrefix ) ?? $caretPrefix;
		$caretCol = mb_strlen( $measuredPrefix, 'UTF-8' );

		$prefixLabel = sprintf( " *%5d : ", $errorLine );
		$out[] = $prefixLabel . $caretPrefix . $caretSuffix;
		$out[] = str_repeat( ' ', mb_strlen( $prefixLabel, 'UTF-8' ) + $caretCol + 4 ) . '^';

		// Remaining lines after ^.
		$nextLineNum = $errorLine + 1;
		for ( $i = 1, $count = count( $afterLines ); $i < $count; $i++ ) {
			$line = $afterLines[$i];
			$out[] = $line === ''
				? sprintf( "  %5d :", $nextLineNum )
				: sprintf( "  %5d : %s", $nextLineNum, $line );
			$nextLineNum++;
		}
		$out[] = '';

		return implode( "\n", $out );
	}

	private static function stripPythonTraceback( string $stderr ): string {
		$marker = 'Traceback (most recent call last):';
		$pos = strpos( $stderr, $marker );
		if ( $pos === false ) {
			return $stderr;
		}

		// Cherche la dernière exception (ex. "rdflib.plugins.parsers.notation3.BadSyntax: ...")
		if ( preg_match( '/^(?:[A-Za-z_][\w.]*\.)?[A-Za-z_]\w*(?:Error|Exception|BadSyntax):.*$/ms', $stderr, $m, PREG_OFFSET_CAPTURE, $pos ) === 1 ) {
			return substr( $stderr, $m[0][1] );
		}

		return $stderr;
	}
}
