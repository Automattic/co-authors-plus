<?php
/**
 * Plugin Name: CAP Classic Editor
 * Description: Turns the block editor off, so specs can use the classic editor's Authors meta box.
 * Version:     1.0.0
 *
 * @package CoAuthorsPlus\Tests
 */

add_filter( 'use_block_editor_for_post', '__return_false' );
