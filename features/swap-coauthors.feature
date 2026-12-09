Feature: One co-author can be swapped with another on their posts

	# Outside preview mode the command makes progress only by removing the
	# cap-<from> term from each matched post and re-running the SAME WP_Query,
	# as it advances `paged` only when previewing. Any input leaving that term
	# in place would once loop forever; the two known causes are now rejected up
	# front and a no-progress guard aborts anything else, so the scenarios below
	# are safe to run. See docs/cli-behaviour-notes.md.

	Background:
		Given a WP installation with the Co-Authors Plus plugin
		And I run `wp eval 'foreach ( get_terms( array( "taxonomy" => "author", "hide_empty" => false ) ) as $t ) { wp_delete_term( $t->term_id, "author" ); }'`

	Scenario: Error on a missing required --from parameter
		When I try `wp co-authors-plus swap-coauthors --to=admin`
		Then STDERR should be:
		"""
		Error: Parameter errors:
		 missing --from parameter (The co-author to swap out.)
		"""
		And the return code should be 1

	Scenario: Error on a non-existent --from co-author
		When I try `wp co-authors-plus swap-coauthors --from=not-a-user --to=also-not-a-user`
		Then STDERR should be:
		"""
		Error: No co-author found for not-a-user
		"""
		And STDOUT should be empty
		And the return code should be 1

	Scenario: Error on a non-existent --to co-author
		When I try `wp co-authors-plus swap-coauthors --from=admin --to=not-a-user`
		Then STDERR should be:
		"""
		Error: No co-author found for not-a-user
		"""
		And STDOUT should be empty
		And the return code should be 1

	Scenario: Error on an empty --to value
		When I try `wp co-authors-plus swap-coauthors --from=admin --to=`
		Then STDERR should be:
		"""
		Error: --to param must not be empty
		"""
		And STDOUT should be empty
		And the return code should be 1

	# The empty --to is a usage error, so it is reported before any co-author lookup.
	# It used to surface only after --from had resolved, so this pairing complained
	# about the co-author instead of the missing parameter.
	Scenario: Report an empty --to before looking up --from
		When I try `wp co-authors-plus swap-coauthors --from=not-a-user --to=`
		Then STDERR should be:
		"""
		Error: --to param must not be empty
		"""
		And STDOUT should be empty
		And the return code should be 1

	Scenario: Swap every matching post and number the log lines
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR2_ID}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_1}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post two" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_2}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post three" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_3}
		And I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 3 posts to update.
		1: Post #{POST_ID_1} has been assigned "author2" as a co-author
		2: Post #{POST_ID_2} has been assigned "author2" as a co-author
		3: Post #{POST_ID_3} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run the previous command again
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 0 posts to update.
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID_1},{POST_ID_2},{POST_ID_3} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		"""
		When I run `wp post get {POST_ID_1} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR2_ID}
		"""
		When I run `wp term list author --slug=cap-author1 --format=count`
		Then STDOUT should be:
		"""
		1
		"""

	Scenario: Preserve other co-authors when swapping
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR2_ID}
		And I run `wp user create author3 author3@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR3_ID}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Shared post" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID}
		# Deliberate cross-command dependency: assign-user-to-coauthor is the only CLI
		# route to a second co-author that goes through add_coauthors(), which is what
		# swap-coauthors then has to preserve. `wp post term add` would attach the term
		# without touching post_author, so it would not exercise the same state.
		And I run `wp co-authors-plus assign-user-to-coauthor --user_login=author1 --coauthor=author3 --append_coauthors`
		And I run `wp term list author --object_ids={POST_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		cap-author3
		"""
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		cap-author3
		"""
		When I run `wp post get {POST_ID} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR3_ID}
		"""

	Scenario: Swap between co-authors whose logins differ from their nicenames
		# Author terms are named cap-<nicename>, so looking for cap-<login> found
		# none of author1's posts, and the --to co-author has no term yet, so
		# passing their login on to add_coauthors() matched no one.
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user update {AUTHOR1_ID} --user_nicename=writer-one`
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR2_ID}
		And I run `wp user update {AUTHOR2_ID} --user_nicename=writer-two`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="A post" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID}
		And I run `wp term list author --object_ids={POST_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-writer-one
		"""
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-writer-two
		"""

	Scenario: Keep a guest author whose slug starts with cap- when swapping
		# The other co-authors stay as they are. Looking "cap-ri" up again would
		# find the user ri.
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp user create ri ri@example.com --role=author --porcelain`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="A post" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID}
		And I run `wp eval 'global $coauthors_plus; $coauthors_plus->guest_authors->create( array( "display_name" => "Cap Ri", "user_login" => "Cap Ri" ) ); wp_set_object_terms( {POST_ID}, array( "cap-author1", "cap-cap-ri" ), "author" );'`
		And I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		And I run `wp term list author --object_ids={POST_ID} --field=slug --orderby=slug`
		Then STDOUT should be:
		"""
		cap-author2
		cap-cap-ri
		"""

	Scenario: Preview a swap with --dry-run and change nothing
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_1}
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2 --dry-run`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID_1} will be assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID_1} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""
		When I run `wp post get {POST_ID_1} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR1_ID}
		"""
		When I run `wp term list author --slug=cap-author2 --format=count`
		Then STDOUT should be:
		"""
		0
		"""

	Scenario: Accept the deprecated --dry flag as a preview, with a notice
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_1}
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2 --dry`
		Then STDOUT should be:
		"""
		Warning: The --dry flag is deprecated; use --dry-run instead.
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID_1} will be assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID_1} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""

	# WP-CLI treats a flag's value with PHP truthiness and documents --no-<flag>
	# as the way to switch one off, so both forms below are real swaps. Pinned so
	# the distinction stays deliberate rather than becoming a surprise.
	Scenario: Treat --dry-run=0 and --no-dry-run as a real swap
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR2_ID}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_1}
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2 --dry-run=0`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID_1} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID_1} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		"""
		When I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post two" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_2}
		And I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2 --no-dry-run`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID_2} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID_2} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		"""

	Scenario: Refuse to swap a co-author with themselves
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_1}
		When I try `wp co-authors-plus swap-coauthors --from=author1 --to=author1`
		Then STDERR should be:
		"""
		Error: --from and --to must be different co-authors
		"""
		And STDOUT should be empty
		And the return code should be 1
		When I run `wp term list author --object_ids={POST_ID_1} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""

	Scenario: Resolve a --from whose case differs from the stored user_login
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID_1}
		When I run `wp co-authors-plus swap-coauthors --from=AUTHOR1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID_1} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID_1} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		"""

	Scenario: Swap only within the given --post_type
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR2_ID}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="A post" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID}
		And I run `wp post create --post_type=page --post_author={AUTHOR1_ID} --post_title="A page" --post_status=publish --porcelain`
		And save STDOUT as {PAGE_ID}
		And I run `wp term list author --object_ids={PAGE_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{POST_ID} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={PAGE_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2 --post_type=page`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 1 post to update.
		1: Post #{PAGE_ID} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={PAGE_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		"""
		When I run `wp post get {PAGE_ID} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR2_ID}
		"""

	Scenario: Report posts linked only through post_author instead of ignoring them silently
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Draft post" --post_status=draft --porcelain`
		And save STDOUT as {DRAFT_ID}
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Termless post" --post_status=publish --porcelain`
		And save STDOUT as {TERMLESS_ID}
		And I run `wp post term remove {TERMLESS_ID} author cap-author1 --by=slug`
		And I run `wp term list author --object_ids={DRAFT_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""
		When I run `wp term list author --object_ids={TERMLESS_ID} --format=count`
		Then STDOUT should be:
		"""
		0
		"""
		When I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 0 posts to update.
		Warning: 1 post has author1 as its post_author but does not carry the cap-author1 term, so this swap does not touch it.
		Success: All done!
		"""
		When I run `wp term list author --object_ids={DRAFT_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author1
		"""
		When I run `wp post get {DRAFT_ID} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR1_ID}
		"""
		When I run `wp term list author --object_ids={TERMLESS_ID} --format=count`
		Then STDOUT should be:
		"""
		0
		"""
		When I run `wp post get {TERMLESS_ID} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR1_ID}
		"""

	# As above: the term swaps, but post_author cannot follow a guest author who has
	# no WordPress account, so the run reports how many posts that applied to.
	Scenario: Swap to a guest author with no linked account
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp co-authors-plus create-author --display_name="Jane Doe" --user_login=jane-doe --user_email=jane@example.com --first_name=Jane --last_name=Doe --website=https://example.com/jane --description="Jane writes about testing"`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Post one" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID}
		And I run `wp co-authors-plus swap-coauthors --from=author1 --to=jane-doe`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to jane-doe
		Found 1 post to update.
		1: Post #{POST_ID} has been assigned "jane-doe" as a co-author
		1 post kept its original post_author, because no co-author assigned to it has a WordPress account
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-jane-doe
		"""
		When I run `wp post get {POST_ID} --field=post_author`
		Then STDOUT should be:
		"""
		{AUTHOR1_ID}
		"""

	# Two termless posts, so the plural branch of the new warning runs as well as the
	# singular above.
	Scenario: Several posts linked only through post_author are counted together
		When I run `wp user create author1 author1@example.com --role=author --porcelain`
		And save STDOUT as {AUTHOR1_ID}
		And I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="First termless" --post_status=publish --porcelain`
		And save STDOUT as {POST_A}
		And I run `wp post term remove {POST_A} author cap-author1 --by=slug`
		And I run `wp post create --post_author={AUTHOR1_ID} --post_title="Second termless" --post_status=publish --porcelain`
		And save STDOUT as {POST_B}
		And I run `wp post term remove {POST_B} author cap-author1 --by=slug`
		And I run `wp co-authors-plus swap-coauthors --from=author1 --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from author1 to author2
		Found 0 posts to update.
		Warning: 2 posts have author1 as their post_author but do not carry the cap-author1 term, so this swap does not touch them.
		Success: All done!
		"""
		And the return code should be 0

	# A guest author with no linked account has no user ID for post_author to hold,
	# so the check has nothing to count and must stay silent rather than fatal.
	Scenario: Swapping from an unlinked guest author reports no post_author-only posts
		When I run `wp user create author2 author2@example.com --role=author --porcelain`
		And I run `wp co-authors-plus create-author --display_name="Jane Doe" --user_login=jane-doe --user_email=jane@example.com`
		And I run `wp post create --post_title="Ghost written" --post_status=publish --porcelain`
		And save STDOUT as {POST_ID}
		And I run `wp eval '$GLOBALS["coauthors_plus"]->add_coauthors( {POST_ID}, array( "jane-doe" ) );'`
		And I run `wp co-authors-plus swap-coauthors --from=jane-doe --to=author2`
		Then STDOUT should be:
		"""
		Swapping authorship from jane-doe to author2
		Found 1 post to update.
		1: Post #{POST_ID} has been assigned "author2" as a co-author
		Success: All done!
		"""
		When I run `wp term list author --object_ids={POST_ID} --field=slug`
		Then STDOUT should be:
		"""
		cap-author2
		"""
