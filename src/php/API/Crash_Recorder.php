<?php

namespace Code_Snippets\API;

use Code_Snippets\Flat_Files\Snippet_Files;
use Code_Snippets\Model\Snippet;
use Throwable;
use function Code_Snippets\code_snippets;

/**
 * Records the last error a site snippet caused, so an integration can tell which snippet broke the site.
 *
 * A snippet is attributed while its own code runs, through a marker around its execution. A fatal error after that,
 * in a hook the snippet added, is attributed only when snippets run from files, whose path names the snippet;
 * otherwise it is recorded without a snippet ID. An error known to come from a network-wide snippet on a multisite
 * network is not recorded, as this record belongs to the site and is shown to the people who manage its snippets.
 *
 * Fatal errors are recorded by a shutdown function. WordPress's own fatal error handler runs before it but does not
 * exit, so it still runs, except for an administrator in recovery mode, whom WordPress redirects; that request is not
 * recorded.
 *
 * @package Code_Snippets
 */
class Crash_Recorder {

	/**
	 * Option holding the last error.
	 */
	public const OPTION = 'code_snippets_last_crash';

	/**
	 * PHP error types that end the request.
	 */
	private const FATAL_TYPES = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

	/**
	 * Longest error message kept, in characters.
	 */
	private const MAX_MESSAGE_LENGTH = 1000;

	/**
	 * Most errors remembered as already recorded.
	 */
	private const MAX_RECENT = 50;

	/**
	 * Snippets whose code is running now, innermost last: a site snippet's ID, or null for a network-wide snippet.
	 *
	 * @var array<int, int|null>
	 */
	private static array $running = [];

	/**
	 * Whether the handlers are registered.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Whether a fatal error was recorded in this request.
	 *
	 * @var bool
	 */
	private static bool $recorded_fatal = false;

	/**
	 * Register the shutdown function that records fatal errors, and forget an error once its snippet is saved.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;
		register_shutdown_function( [ self::class, 'on_shutdown' ] );
		add_action( 'code_snippets/update_snippet', [ self::class, 'forget_saved_snippet' ], 10, 2 );
	}

	/**
	 * Forget a snippet's recorded errors when it is saved, as the save may be a fix.
	 *
	 * If the error happens again, it is then recorded as new, rather than skipped as a repeat of the error before the
	 * save.
	 *
	 * @param mixed  $snippet Snippet that was saved.
	 * @param string $table   Table it was saved to.
	 *
	 * @return void
	 */
	public static function forget_saved_snippet( $snippet, $table = '' ): void {
		$stored = get_option( self::OPTION );

		if ( ! is_array( $stored ) || ! $snippet instanceof Snippet || code_snippets()->db->table !== $table ) {
			return;
		}

		$saved_id = (int) $snippet->id;
		$crashed_id = (int) ( $stored['snippet_id'] ?? 0 );

		if ( $saved_id === $crashed_id ) {
			self::clear();
			return;
		}

		$recent = self::get_recent( $stored );
		$kept = array_filter(
			$recent,
			static fn( string $key ): bool => 0 !== strpos( $key, "$saved_id:" ),
			ARRAY_FILTER_USE_KEY
		);

		if ( count( $kept ) !== count( $recent ) ) {
			$stored['recent'] = $kept;
			update_option( self::OPTION, $stored, false );
		}
	}

	/**
	 * Mark a snippet's code as running.
	 *
	 * @param int|null $snippet_id ID of a site snippet, or null for a network-wide snippet.
	 *
	 * @return void
	 */
	public static function start( ?int $snippet_id ): void {
		self::$running[] = $snippet_id;
	}

	/**
	 * Mark the innermost running snippet's code as finished.
	 *
	 * @return void
	 */
	public static function finish(): void {
		array_pop( self::$running );
	}

	/**
	 * Record the error that ended the request, if it was fatal.
	 *
	 * @return void
	 */
	public static function on_shutdown(): void {
		$error = error_get_last();

		if ( is_array( $error ) && ( (int) $error['type'] & self::FATAL_TYPES ) ) {
			self::record_fatal( $error );
		}
	}

	/**
	 * Record a fatal error if a snippet caused it.
	 *
	 * @param array<string, mixed> $error Error from error_get_last().
	 *
	 * @return void
	 */
	public static function record_fatal( array $error ): void {
		if ( self::$recorded_fatal ) {
			return;
		}

		$source = self::find_source( (string) ( $error['file'] ?? '' ) );

		if ( false === $source ) {
			return;
		}

		self::$recorded_fatal = true;
		self::save( $source, (string) ( $error['message'] ?? '' ), (int) ( $error['line'] ?? 0 ), true );
	}

	/**
	 * Record an error a site snippet's code threw and Code Snippets caught, which stopped that snippet but not the site.
	 *
	 * @param int       $snippet_id Site snippet ID.
	 * @param Throwable $error      Error thrown.
	 *
	 * @return void
	 */
	public static function record_error( int $snippet_id, Throwable $error ): void {
		self::save( $snippet_id, $error->getMessage(), $error->getLine(), false );
	}

	/**
	 * Which snippet caused an error.
	 *
	 * @param string $file File PHP reported the error in.
	 *
	 * @return int|null|false Site snippet ID; null when a snippet caused it but not which one; false when no snippet
	 *                        or a network-wide snippet caused it.
	 */
	private static function find_source( string $file ) {
		if ( self::$running ) {
			$running = end( self::$running );
			return null === $running ? false : $running;
		}

		$snippets_dir = wp_normalize_path( Snippet_Files::get_base_dir() ) . '/';
		$file = wp_normalize_path( $file );

		if ( 0 === strpos( $file, $snippets_dir ) ) {
			$site_dir = wp_normalize_path( Snippet_Files::get_base_dir( code_snippets()->db->get_table_name( false ) ) ) . '/';

			if ( 0 !== strpos( $file, $site_dir ) ) {
				return false;
			}

			return preg_match( '/^(\d+)\.php$/', basename( $file ), $matches ) ? (int) $matches[1] : null;
		}

		$is_evaluated_snippet = false !== strpos( $file, 'snippet-ops.php(' ) && false !== strpos( $file, "eval()'d code" );

		return $is_evaluated_snippet ? null : false;
	}

	/**
	 * When each error was recorded, for those recorded within the last hour.
	 *
	 * @param mixed $stored Stored option value.
	 *
	 * @return array<string, int> Timestamps, by the key identifying the error.
	 */
	private static function get_recent( $stored ): array {
		$recent = is_array( $stored ) && is_array( $stored['recent'] ?? null ) ? $stored['recent'] : [];
		$cutoff = time() - HOUR_IN_SECONDS;

		return array_filter( $recent, static fn( $time ): bool => (int) $time > $cutoff );
	}

	/**
	 * Store an error, unless the same one was stored within the last hour.
	 *
	 * Errors are the same when they come from the same line of the same snippet, whatever their message, so a snippet
	 * whose message changes each time, or several failing snippets, do not write to the database on every page load.
	 *
	 * @param int|null $snippet_id Site snippet ID, or null when not known.
	 * @param string   $message    Error message.
	 * @param int      $line       Line of the snippet's code, or of the file PHP reported.
	 * @param bool     $fatal      Whether the error ended the request.
	 *
	 * @return void
	 */
	private static function save( ?int $snippet_id, string $message, int $line, bool $fatal ): void {
		try {
			$crash = [
				'snippet_id' => $snippet_id,
				'message'    => self::clean_message( $message ),
				'line'       => $line,
				'fatal'      => $fatal,
				'time'       => gmdate( 'c' ),
			];

			$recent = self::get_recent( get_option( self::OPTION ) );
			$key = sprintf( '%s:%d:%d', $snippet_id ?? md5( $crash['message'] ), $line, (int) $fatal );

			if ( ! isset( $recent[ $key ] ) ) {
				$recent[ $key ] = time();
				$crash['recent'] = array_slice( $recent, -self::MAX_RECENT, null, true );
				update_option( self::OPTION, $crash, false );
			}
		} catch ( Throwable $failure ) {
			// Recording must never add an error of its own to the one being recorded.
			return;
		}
	}

	/**
	 * Keep the first line of an error message, without the server path PHP adds to an uncaught error.
	 *
	 * The message can be passed on to an AI app, so the stack trace and the site's file paths are left out.
	 *
	 * @param string $message Error message.
	 *
	 * @return string
	 */
	private static function clean_message( string $message ): string {
		$first_line = strtok( $message, "\n" );
		$first_line = preg_replace( '#\s+in\s+(?:[A-Za-z]:)?[/\\\\].*$#', '', (string) $first_line );

		return substr( trim( (string) $first_line ), 0, self::MAX_MESSAGE_LENGTH );
	}

	/**
	 * Retrieve the last recorded error.
	 *
	 * @return array{snippet_id: int|null, message: string, line: int, fatal: bool, time: string}|null
	 */
	public static function get(): ?array {
		$crash = get_option( self::OPTION );

		if ( ! is_array( $crash ) ) {
			return null;
		}

		unset( $crash['recent'] );
		return $crash;
	}

	/**
	 * Forget the last recorded error.
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
