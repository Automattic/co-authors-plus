<?php
/**
 * The export-coauthors WP-CLI command.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\CLI;

use Automattic\CoAuthorsPlus\Services\Coauthor_Export_Service;
use CoAuthors_Plus;
use WP_CLI;
use WP_CLI\Utils;

/**
 * Writes the site's guest authors out to a file.
 *
 * Holds only the concerns of running as a command: reading arguments, showing
 * progress, writing the file and reporting. What to export is decided by
 * Coauthor_Export_Service, which is where that logic is tested.
 */
class Export_Coauthors_Command {

	/**
	 * Plugin instance, for the default post type list.
	 *
	 * @var CoAuthors_Plus
	 */
	private $coauthors_plus;

	/**
	 * Export builder.
	 *
	 * @var Coauthor_Export_Service
	 */
	private $export;

	/**
	 * Constructor.
	 *
	 * @param CoAuthors_Plus          $coauthors_plus Plugin instance.
	 * @param Coauthor_Export_Service $export         Export builder.
	 */
	public function __construct( CoAuthors_Plus $coauthors_plus, Coauthor_Export_Service $export ) {
		$this->coauthors_plus = $coauthors_plus;
		$this->export         = $export;
	}

	/**
	 * Export guest authors and their post assignments to a JSON file.
	 *
	 * Assignments are recorded by post slug and post type, not by ID, so the
	 * file still means something after a WordPress export and import cycle has
	 * renumbered the posts. Feed it to import-coauthors on the far side.
	 *
	 * Only guest author profiles are exported. Co-authors that are WordPress
	 * users are left alone, since those accounts are moved by other means.
	 *
	 * ## OPTIONS
	 *
	 * --file=<path>
	 * : Where to write the file. Keep it outside the web root.
	 * It holds guest author email addresses and the slugs of unpublished posts.
	 *
	 * [--post-types=<post-types>]
	 * : Comma-separated post types to record assignments for. Defaults to the
	 * post types Co-Authors Plus is enabled for.
	 *
	 * ## EXAMPLES
	 *
	 *     # Export every guest author and assignment.
	 *     $ wp co-authors-plus export-coauthors --file="$HOME/authors.json"
	 *     Success: Exported 12 guest authors to /home/me/authors.json
	 *
	 *     # Export assignments on posts and pages only.
	 *     $ wp co-authors-plus export-coauthors --file="$HOME/authors.json" --post-types=post,page
	 *
	 * @when after_wp_load
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative arguments.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$file       = trim( (string) Utils\get_flag_value( $assoc_args, 'file', '' ) );
		$post_types = $this->post_types( $assoc_args );

		if ( '' === $file ) {
			WP_CLI::error( 'Pass --file=<path> with the path to write the export to.' );
		}

		$ids = $this->export->guest_author_ids();

		if ( empty( $ids ) ) {
			WP_CLI::warning( 'No guest authors found, so there is nothing to export.' );
			return;
		}

		$progress = Utils\make_progress_bar( 'Exporting guest authors', count( $ids ) );
		$entries  = array();

		foreach ( $ids as $id ) {
			$entry = $this->export->entry_for( $id, $post_types );

			if ( null === $entry ) {
				WP_CLI::warning( sprintf( 'Could not read guest author %d, so it is not in the file.', $id ) );
			} else {
				$entries[] = $entry;
			}

			$progress->tick();
		}

		$progress->finish();

		$this->write(
			$file,
			array(
				'version'       => COAUTHORS_PLUS_VERSION,
				'exported_at'   => gmdate( 'c' ),
				'post_types'    => $post_types,
				'guest_authors' => $entries,
			)
		);

		WP_CLI::success(
			sprintf(
				/* translators: 1: Count of guest authors. 2: File path. */
				_n(
					'Exported %1$s guest author to %2$s',
					'Exported %1$s guest authors to %2$s',
					count( $entries ),
					'co-authors-plus'
				),
				number_format_i18n( count( $entries ) ),
				$file
			)
		);
	}

	/**
	 * Reject export directories under known web roots before creating a file.
	 *
	 * @param string $parent    Parent path given to the command.
	 * @param string $directory Resolved parent directory.
	 * @return bool
	 */
	private function is_in_web_root( string $parent, string $directory ): bool {
		$roots    = array( ABSPATH, WP_CONTENT_DIR, wp_get_upload_dir()['basedir'], getenv( 'DOCUMENT_ROOT' ) );
		$prefixes = array();

		foreach ( $roots as $root ) {
			if ( ! $root ) {
				continue;
			}

			$resolved = realpath( $root );

			if ( false !== $resolved ) {
				$prefixes[] = $this->directory_prefix( $resolved );
			} elseif ( ABSPATH === $root || file_exists( $root ) || is_link( rtrim( $root, '/\\' ) ) ) {
				WP_CLI::error( __( 'Could not verify that the export path is outside the web root.', 'co-authors-plus' ) );
			}
		}

		$paths = array( $this->directory_prefix( $directory ) );
		$links = array();
		$this->collect_symlink_locations( $parent, $links, array() );

		do {
			$added = false;
			foreach ( $links as $link ) {
				foreach ( $paths as $path ) {
					if ( 0 === strpos( $path, $link['target'] ) && ! in_array( $link['location'], $paths, true ) ) {
						$paths[] = $link['location'];
						$added   = true;
					}
				}
			}
		} while ( $added );

		foreach ( $paths as $path ) {
			foreach ( $prefixes as $prefix ) {
				if ( 0 === strpos( $path, $prefix ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Collect symlink targets and their containing directories.
	 *
	 * @param string             $parent Path to walk backward through.
	 * @param array              $links Symlink targets and containing directories.
	 * @param array<string,bool> $active Links currently being expanded.
	 * @return void
	 */
	private function collect_symlink_locations( string $parent, array &$links, array $active ): void {
		$separators = '\\' === DIRECTORY_SEPARATOR ? '/\\' : '/';
		$parent     = rtrim( $parent, $separators );

		while ( ( $ancestor = dirname( $parent ) ) !== $parent ) {
			$name = basename( $parent );

			// PHP 8.6 can report a symlink at a dot component, even though readlink() cannot read it.
			if ( '.' !== $name && '..' !== $name && is_link( $parent ) ) {
				$target     = realpath( $parent );
				$location   = realpath( $ancestor );
				$raw_target = readlink( $parent );

				if ( false === $target || false === $location || false === $raw_target ) {
					WP_CLI::error( __( 'Could not verify that the export path is outside the web root.', 'co-authors-plus' ) );
				}

				$location_prefix = $this->directory_prefix( $location );
				$link            = $this->directory_prefix( $location_prefix . $name );

				if ( isset( $active[ $link ] ) ) {
					WP_CLI::error( __( 'Could not verify that the export path is outside the web root.', 'co-authors-plus' ) );
				}

				if ( '\\' === DIRECTORY_SEPARATOR ) {
					$raw_target = str_replace( '\\', '/', $raw_target );
				}

				if ( '/' !== $raw_target[0] && ! ( '\\' === DIRECTORY_SEPARATOR && preg_match( '#^[A-Za-z]:/#', $raw_target ) ) ) {
					$raw_target = rtrim( $location, $separators ) . DIRECTORY_SEPARATOR . $raw_target;
				}

				if ( realpath( $raw_target ) !== $target ) {
					WP_CLI::error( __( 'Could not verify that the export path is outside the web root.', 'co-authors-plus' ) );
				}

				$links[] = array(
					'target'   => $this->directory_prefix( $target ),
					'location' => $location_prefix,
				);

				// Inspect the raw target before realpath() hides any intermediate links.
				$active[ $link ] = true;
				$this->collect_symlink_locations( $raw_target, $links, $active );
				unset( $active[ $link ] );
			}//end if

			$parent = $ancestor;
		}//end while
	}

	/**
	 * Normalize a resolved directory for a boundary-aware prefix comparison.
	 *
	 * @param string $path Resolved directory.
	 * @return string
	 */
	private function directory_prefix( string $path ): string {
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			$path = strtolower( str_replace( '\\', '/', $path ) );
		}

		return rtrim( $path, '/' ) . '/';
	}

	/**
	 * Post types to record assignments for.
	 *
	 * @param array<string, string> $assoc_args Associative arguments.
	 * @return string[]
	 */
	private function post_types( array $assoc_args ): array {
		$given = Utils\get_flag_value( $assoc_args, 'post-types' );

		if ( null === $given ) {
			return $this->coauthors_plus->supported_post_types();
		}

		return array_values( array_filter( array_map( 'sanitize_key', explode( ',', (string) $given ) ) ) );
	}

	/**
	 * Write the export, failing loudly if it cannot be written.
	 *
	 * @param string               $file   Destination path.
	 * @param array<string, mixed> $export Export payload.
	 * @return void
	 */
	private function write( string $file, array $export ): void {
		$parent    = dirname( $file );
		$directory = realpath( $parent );
		$name      = basename( $file );
		/* translators: %s: Export file path. */
		$error = sprintf( __( 'Could not write to %s. Check the path exists and is writable.', 'co-authors-plus' ), $file );

		if ( false === $directory || ! is_dir( $directory ) || in_array( $name, array( '', '.', '..' ), true ) || substr( $file, -strlen( $name ) ) !== $name ) {
			WP_CLI::error( $error );
		}

		if ( $this->is_in_web_root( $parent, $directory ) ) {
			WP_CLI::error( __( 'The export path is inside the web root. Choose a path outside the web root.', 'co-authors-plus' ) );
		}

		$json = wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === $json ) {
			WP_CLI::error( 'Could not encode the export as JSON.' );
		}

		$destination = rtrim( $directory, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . $name;
		$temp        = tempnam( $directory, 'cap-export-' );

		// Reject tempnam()'s fallback directory. Rename replaces the destination
		// entry without writing through links or retaining an existing file's mode.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.rename_rename, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_rename, WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPressVIPMinimum.Functions.RestrictedFunctions.chmod_chmod -- Write the operator's export with owner-only permissions.
		if ( false === $temp || realpath( dirname( $temp ) ) !== $directory || ! chmod( $temp, 0600 ) || strlen( $json ) !== file_put_contents( $temp, $json ) || ! rename( $temp, $destination ) ) {
			if ( false !== $temp ) {
				wp_delete_file( $temp );
			}

			WP_CLI::error( $error );
		}
	}
}
