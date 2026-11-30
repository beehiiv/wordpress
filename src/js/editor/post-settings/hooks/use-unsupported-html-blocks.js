/**
 * Tracks Custom HTML blocks whose script or iframe elements the newsletter leaves out.
 */
import { useSelect } from '@wordpress/data';
import { store as blockEditorStore } from '@wordpress/block-editor';

import { HTML_BLOCK, hasUnsupportedHtmlElements } from '../utils/html-block';

/**
 * Whether a Custom HTML block holds a script or iframe element.
 *
 * Newer WordPress versions leave a saved Custom HTML block without a `content`
 * attribute until it is edited. The saved markup is then only on the parsed
 * block, so read it from there as a fallback.
 *
 * @param {import('@wordpress/blocks').WPBlock} block Block to check.
 * @return {boolean} True when the block is Custom HTML with such an element.
 */
export function hasUnsupportedHtml( block ) {
	return (
		block.name === HTML_BLOCK &&
		hasUnsupportedHtmlElements(
			block.attributes?.content ?? block.originalContent
		)
	);
}

/**
 * Count Custom HTML blocks with script or iframe elements, at any depth.
 *
 * @param {import('@wordpress/blocks').WPBlock[]} blocks Blocks to walk.
 * @return {number} Number of such blocks.
 */
export function countUnsupportedHtmlBlocks( blocks ) {
	return blocks.reduce(
		( total, block ) =>
			total +
			( hasUnsupportedHtml( block ) ? 1 : 0 ) +
			countUnsupportedHtmlBlocks( block.innerBlocks ?? [] ),
		0
	);
}

/**
 * @return {number} Number of Custom HTML blocks the newsletter strips elements from.
 */
export function useUnsupportedHtmlBlockCount() {
	return useSelect(
		( select ) =>
			countUnsupportedHtmlBlocks(
				select( blockEditorStore ).getBlocks()
			),
		[]
	);
}

/**
 * @param {string} clientId Block client ID.
 * @return {boolean} Whether this Custom HTML block holds script or iframe elements.
 */
export function useHasUnsupportedHtml( clientId ) {
	return useSelect(
		( select ) => {
			const block = select( blockEditorStore ).getBlock( clientId );

			return !! block && hasUnsupportedHtml( block );
		},
		[ clientId ]
	);
}
