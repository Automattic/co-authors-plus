<?php
/**
 * Plugin Name: CAP Classic Editor
 * Description: Turns off the block editor, so specs can drive the classic Authors meta box.
 * Version:     1.0.0
 *
 * @package CoAuthorsPlus\Tests
 */

add_filter( 'use_block_editor_for_post', '__return_false' );
