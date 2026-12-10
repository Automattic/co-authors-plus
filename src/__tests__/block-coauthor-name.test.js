/**
 * Tests for the HTML element the Co-Author Name block renders in the editor.
 */

/**
 * External dependencies
 */
import { describe, expect, it, vi } from 'vitest';
import { render } from '@testing-library/react';

/**
 * Internal dependencies
 */
import Edit from '../blocks/block-coauthor-name/edit';

vi.mock( '@wordpress/block-editor', () => ( {
	useBlockProps: ( props ) => ( { ...props, 'data-testid': 'block' } ),
	InspectorControls: () => null,
	AlignmentControl: () => null,
	BlockControls: () => null,
} ) );

vi.mock( '@wordpress/components', () => ( {
	TextControl: () => null,
	PanelBody: () => null,
	ToggleControl: () => null,
	SelectControl: () => null,
} ) );

vi.mock( '@wordpress/data', () => ( {
	useSelect: () => ( {} ),
} ) );

const renderBlock = ( tagName ) =>
	render(
		<Edit
			context={ {
				'co-authors-plus/author': {
					link: 'https://example.com/author/jo/',
					display_name: 'Jo Author',
				},
			} }
			attributes={ { tagName } }
			setAttributes={ () => {} }
		/>
	).getByTestId( 'block' );

describe( 'Co-Author Name block', () => {
	it.each( [ 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ] )(
		'uses the chosen %s element',
		( tagName ) => {
			const block = renderBlock( tagName );

			expect( block.localName ).toBe( tagName );
			expect( block.textContent ).toBe( 'Jo Author' );
		}
	);

	it.each( [ 'div', 'section', 'style', '', undefined ] )(
		'uses a paragraph when the stored element is %s',
		( tagName ) => {
			const block = renderBlock( tagName );

			expect( block.localName ).toBe( 'p' );
			expect( block.textContent ).toBe( 'Jo Author' );
		}
	);
} );
