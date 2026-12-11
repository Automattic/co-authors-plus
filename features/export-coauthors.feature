Feature: Guest authors and their post assignments can be exported

	Background:
		Given a WP installation with the Co-Authors Plus plugin
		And I run `wp eval 'foreach ( get_terms( array( "taxonomy" => "author", "hide_empty" => false ) ) as $t ) { wp_delete_term( $t->term_id, "author" ); }'`

	Scenario: Error when no file is given
		When I try `wp co-authors-plus export-coauthors`
		Then STDERR should be:
		"""
		Error: Parameter errors:
		 missing --file parameter (Where to write the file. Keep it outside the web root.)
		"""
		And the return code should be 1

	Scenario: Error when the file is empty
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I try `wp co-authors-plus export-coauthors --file=`
		Then STDERR should be:
		"""
		Error: Pass --file=<path> with the path to write the export to.
		"""
		And the return code should be 1

	Scenario: Error when the file is only whitespace
		When I try `wp co-authors-plus export-coauthors --file=" "`
		Then STDERR should be:
		"""
		Error: Pass --file=<path> with the path to write the export to.
		"""
		And the return code should be 1

	Scenario: Only the user who ran the export can read the file
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '@unlink( "/tmp/cap-export-private.json" );'`
		And I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export-private.json`
		And I run `wp eval 'echo substr( sprintf( "%o", fileperms( "/tmp/cap-export-private.json" ) ), -4 );'`
		Then STDOUT should be:
		"""
		0600
		"""

		# Overwriting keeps a file's mode, so an older world-readable export has to be tightened too.
		When I run `wp eval 'chmod( "/tmp/cap-export-private.json", 0644 );'`
		And I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export-private.json`
		And I run `wp eval 'echo substr( sprintf( "%o", fileperms( "/tmp/cap-export-private.json" ) ), -4 );'`
		Then STDOUT should be:
		"""
		0600
		"""

	Scenario: Replace a symlink at the path rather than writing through it
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '@unlink( "/tmp/cap-export-link.json" ); file_put_contents( "/tmp/cap-export-target.txt", "untouched" ); symlink( "/tmp/cap-export-target.txt", "/tmp/cap-export-link.json" );'`
		And I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export-link.json`
		And I run `wp eval 'echo file_get_contents( "/tmp/cap-export-target.txt" ), " ", is_link( "/tmp/cap-export-link.json" ) ? "link" : "file", " ", substr( sprintf( "%o", fileperms( "/tmp/cap-export-link.json" ) ), -4 );'`
		Then STDOUT should be:
		"""
		untouched file 0600
		"""

	Scenario: Error when the path is a directory, leaving nothing behind
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval 'array_map( "unlink", glob( "/tmp/cap-export-??????" ) ); @mkdir( "/tmp/cap-export-dir" );'`
		And I try `wp co-authors-plus export-coauthors --file=/tmp/cap-export-dir`
		Then the return code should be 1
		And STDERR should contain:
		"""
		Error: Could not write to /tmp/cap-export-dir. Check the path exists and is writable.
		"""

		When I run `wp eval 'echo count( glob( "/tmp/cap-export-??????" ) );'`
		Then STDOUT should be:
		"""
		0
		"""

	Scenario: Reject an absolute path inside the web root without creating a file
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval 'echo untrailingslashit( realpath( ABSPATH ) );'`
		And save STDOUT as {ROOT}
		And I try `wp co-authors-plus export-coauthors --file="{ROOT}/cap-export-webroot.json"`
		Then STDERR should be:
		"""
		Error: The export path is inside the web root. Choose a path outside the web root.
		"""
		And the return code should be 1

		When I run `wp eval 'echo file_exists( ABSPATH . "cap-export-webroot.json" ) ? "present" : "absent";'`
		Then STDOUT should be:
		"""
		absent
		"""

	Scenario: Reject a relative path into wp-content without creating a file
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		# wp runs from the plugin directory, so this resolves to wp-content.
		And I try `wp co-authors-plus export-coauthors --file=../../cap-export-relative.json`
		Then STDERR should be:
		"""
		Error: The export path is inside the web root. Choose a path outside the web root.
		"""
		And the return code should be 1

		When I run `wp eval 'echo file_exists( WP_CONTENT_DIR . "/cap-export-relative.json" ) ? "present" : "absent";'`
		Then STDOUT should be:
		"""
		absent
		"""

	Scenario: Allow an export outside the web root
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I try `wp co-authors-plus export-coauthors --file=/tmp/cap-export-outside.json`
		Then STDERR should be empty
		And the return code should be 0

	Scenario Outline: Allow an export through a parent path outside the web root
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '$base = <base>; echo <prefix> . str_repeat( "../", substr_count( $base, "/" ) ) . "tmp/cap-export-parent-<kind>.json"; @unlink( "/tmp/cap-export-parent-<kind>.json" );'`
		And save STDOUT as {EXPORT_PATH}
		And I try `wp co-authors-plus export-coauthors --file="{EXPORT_PATH}"`
		Then STDERR should be empty
		And the return code should be 0

		When I run `wp eval 'echo file_exists( "/tmp/cap-export-parent-<kind>.json" ) ? "present" : "absent"; unlink( "/tmp/cap-export-parent-<kind>.json" );'`
		Then STDOUT should be:
		"""
		present
		"""

		Examples:
			| kind     | base              | prefix      |
			| absolute | realpath(ABSPATH) | $base . "/" |
			| relative | getcwd()          | ""          |

	Scenario Outline: Reject an export exposed through a web-root symlink
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '$target = tempnam( "/tmp", "cap-export-link-" ); unlink( $target ); mkdir( $target ); mkdir( $target . "/child" ); mkdir( $target . "-nested" ); $link = ABSPATH . basename( $target ); if ( ! symlink( $target, $link ) || ! symlink( $target . "-nested", $target . "/nested" ) ) { WP_CLI::error( "Could not create the fixture symlinks." ); } echo $link;'`
		And save STDOUT as {EXPORT_LINK}
		And I try `wp co-authors-plus export-coauthors --file="{EXPORT_LINK}/<path>/authors.json"`
		Then STDERR should be:
		"""
		Error: The export path is inside the web root. Choose a path outside the web root.
		"""
		And the return code should be 1

		When I run `wp eval '$link = "{EXPORT_LINK}"; $target = realpath( $link ); $file = $target . "<target_suffix>/authors.json"; echo file_exists( $file ) ? "present" : "absent"; unlink( $link ); unlink( $target . "/nested" ); rmdir( $target . "-nested" ); rmdir( $target . "/child" ); rmdir( $target );'`
		Then STDOUT should be:
		"""
		absent
		"""

		Examples:
			| path            | target_suffix |
			| child/..        |               |
			| child/../nested | -nested       |

	Scenario: Reject an export exposed through a chained web-root symlink
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '$dir = tempnam( "/tmp", "cap-export-closure-" ); unlink( $dir ); mkdir( $dir ); mkdir( $dir . "/landing" ); mkdir( $dir . "/exports" ); $link = ABSPATH . basename( $dir ); if ( ! symlink( $dir . "/exports", $dir . "/landing/jump" ) || ! symlink( $dir . "/landing/jump/../landing", $link ) ) { WP_CLI::error( "Could not create the fixture symlinks." ); } echo $link;'`
		And save STDOUT as {EXPORT_LINK}
		And I try `wp co-authors-plus export-coauthors --file="{EXPORT_LINK}/../exports/authors.json"`
		Then STDERR should be:
		"""
		Error: The export path is inside the web root. Choose a path outside the web root.
		"""
		And the return code should be 1

		When I run `wp eval '$link = "{EXPORT_LINK}"; $dir = dirname( realpath( $link ) ); echo file_exists( $dir . "/exports/authors.json" ) ? "present" : "absent"; unlink( $link ); unlink( $dir . "/landing/jump" ); rmdir( $dir . "/landing" ); rmdir( $dir . "/exports" ); rmdir( $dir );'`
		Then STDOUT should be:
		"""
		absent
		"""

	Scenario: Allow an export through a private chain of symlinks
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '$dir = tempnam( "/tmp", "cap-export-chain-" ); unlink( $dir ); mkdir( $dir ); mkdir( $dir . "/destination" ); symlink( "destination", $dir . "/second" ); symlink( $dir . "/second", $dir . "/first" ); echo $dir;'`
		And save STDOUT as {EXPORT_DIR}
		And I run `wp co-authors-plus export-coauthors --file="{EXPORT_DIR}/first/authors.json"`
		And I run `wp eval '$dir = "{EXPORT_DIR}"; $file = $dir . "/destination/authors.json"; echo substr( sprintf( "%o", fileperms( $file ) ), -4 ); unlink( $file ); unlink( $dir . "/first" ); unlink( $dir . "/second" ); rmdir( $dir . "/destination" ); rmdir( $dir );'`
		Then STDOUT should be:
		"""
		0600
		"""

	Scenario: Reject an export through a symlink cycle
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp eval '$dir = tempnam( "/tmp", "cap-export-cycle-" ); unlink( $dir ); mkdir( $dir ); symlink( "second", $dir . "/first" ); symlink( "first", $dir . "/second" ); echo $dir;'`
		And save STDOUT as {EXPORT_DIR}
		And I try `wp co-authors-plus export-coauthors --file="{EXPORT_DIR}/first/authors.json"`
		Then STDERR should be:
		"""
		Error: Could not write to {EXPORT_DIR}/first/authors.json. Check the path exists and is writable.
		"""
		And the return code should be 1
		And I run `wp eval '$dir = "{EXPORT_DIR}"; unlink( $dir . "/first" ); unlink( $dir . "/second" ); rmdir( $dir );'`

	Scenario: Warn when there is nothing to export
		When I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export-empty.json`
		Then STDOUT should be:
		"""
		Warning: No guest authors found, so there is nothing to export.
		"""
		And the return code should be 0

	Scenario: Export a guest author and the post it is assigned to
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp post create --post_status=publish --post_title="Hello" --post_name=hello --porcelain`
		And save STDOUT as {POST_ID}
		And I run `wp eval 'wp_set_post_terms( {POST_ID}, array( "cap-jane-doe" ), "author" );'`
		When I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export.json`
		Then STDOUT should be:
		"""
		Success: Exported 1 guest author to /tmp/cap-export.json
		"""
		And the return code should be 0

		# Assignments are keyed on slug and post type, never on post ID, because
		# IDs do not survive a WordPress export and import cycle.
		When I run `wp eval 'echo wp_json_encode( json_decode( file_get_contents( "/tmp/cap-export.json" ), true )["guest_authors"][0]["post_refs"] );'`
		Then STDOUT should be:
		"""
		[{"post_slug":"hello","post_type":"post","position":0}]
		"""

		When I run `wp eval 'echo json_decode( file_get_contents( "/tmp/cap-export.json" ), true )["guest_authors"][0]["profile"]["user_login"];'`
		Then STDOUT should be:
		"""
		jane-doe
		"""

	Scenario: Export a guest author that is not assigned to anything
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Nobody", "user_login" => "nobody" ) );'`
		And I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export-lonely.json`
		Then STDOUT should be:
		"""
		Success: Exported 1 guest author to /tmp/cap-export-lonely.json
		"""
		When I run `wp eval 'echo count( json_decode( file_get_contents( "/tmp/cap-export-lonely.json" ), true )["guest_authors"][0]["post_refs"] );'`
		Then STDOUT should be:
		"""
		0
		"""

	Scenario: Restrict the recorded assignments to given post types
		When I run `wp eval 'echo $GLOBALS["coauthors_plus"]->guest_authors->create( array( "display_name" => "Jane Doe", "user_login" => "jane-doe" ) );'`
		And I run `wp post create --post_status=publish --post_title="A page" --post_name=a-page --post_type=page --porcelain`
		And save STDOUT as {PAGE_ID}
		And I run `wp eval 'wp_set_post_terms( {PAGE_ID}, array( "cap-jane-doe" ), "author" );'`
		When I run `wp co-authors-plus export-coauthors --file=/tmp/cap-export-types.json --post-types=post`
		Then the return code should be 0
		When I run `wp eval 'echo count( json_decode( file_get_contents( "/tmp/cap-export-types.json" ), true )["guest_authors"][0]["post_refs"] );'`
		Then STDOUT should be:
		"""
		0
		"""
