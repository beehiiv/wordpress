/**
 * "Newsletter only" option on Custom HTML blocks.
 *
 * Adds a per-block option that sends the block to beehiiv without showing it on the
 * WordPress site, and a label on blocks that have it on (a class on the block, with the
 * text drawn by CSS). A block that holds script or iframe elements, which beehiiv does
 * not accept, is marked on the canvas like an omitted block. The sidebar notice for
 * those blocks lives in components/omitted-blocks-notice.js.
 */
import { __ } from '@wordpress/i18n';
import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';

import { HTML_BLOCK, NEWSLETTER_ONLY_ATTRIBUTE } from '../utils/html-block';
import { useShowNewsletterMarks } from '../hooks/use-newsletter-marks';
import { useHasUnsupportedHtml } from '../hooks/use-unsupported-html-blocks';

/**
 * Add the option to the Custom HTML block type.
 *
 * @param {Object} settings Block type settings.
 * @param {string} name     Block name.
 * @return {Object} Block type settings.
 */
function addNewsletterOnlyAttribute( settings, name ) {
	if ( name !== HTML_BLOCK ) {
		return settings;
	}

	return {
		...settings,
		attributes: {
			...settings.attributes,
			[ NEWSLETTER_ONLY_ATTRIBUTE ]: {
				type: 'boolean',
				default: false,
			},
		},
	};
}

const NEWSLETTER_ONLY_CLASS = 'beehiiv-newsletter-only';

const withNewsletterOnlyHtml = createHigherOrderComponent( ( BlockEdit ) => {
	return function BeehiivHtmlBlockEdit( props ) {
		if ( props.name !== HTML_BLOCK ) {
			return <BlockEdit { ...props } />;
		}

		const { attributes, setAttributes } = props;
		const isNewsletterOnly = !! attributes[ NEWSLETTER_ONLY_ATTRIBUTE ];

		return (
			<>
				<BlockEdit { ...props } />
				<InspectorControls>
					<PanelBody title={ __( 'beehiiv', 'beehiiv' ) }>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Newsletter only', 'beehiiv' ) }
							help={ __(
								'Send this block to the newsletter only. It does not show on your site.',
								'beehiiv'
							) }
							checked={ isNewsletterOnly }
							onChange={ ( value ) =>
								setAttributes( {
									[ NEWSLETTER_ONLY_ATTRIBUTE ]: !! value,
								} )
							}
						/>
					</PanelBody>
				</InspectorControls>
			</>
		);
	};
}, 'withNewsletterOnlyHtml' );

/**
 * Add a class to the block wrapper when the option is on. The stylesheet draws the
 * "Newsletter only" label from it, so no extra element is rendered.
 */
const UNSUPPORTED_HTML_CLASS = 'beehiiv-unsupported-html-block';

const withNewsletterOnlyClass = createHigherOrderComponent(
	( BlockListBlock ) => {
		return function BeehiivHtmlBlockListBlock( props ) {
			const showMarks = useShowNewsletterMarks();
			const hasUnsupported = useHasUnsupportedHtml( props.clientId );

			if ( props.name !== HTML_BLOCK ) {
				return <BlockListBlock { ...props } />;
			}

			const isNewsletterOnly =
				!! props.attributes?.[ NEWSLETTER_ONLY_ATTRIBUTE ];
			const markUnsupported = showMarks && hasUnsupported;

			if ( ! isNewsletterOnly && ! markUnsupported ) {
				return <BlockListBlock { ...props } />;
			}

			// Like the omitted-block mark, this adds a class and a tooltip to the
			// block's own wrapper instead of wrapping the block in another element.
			return (
				<BlockListBlock
					{ ...props }
					className={ [
						props.className,
						isNewsletterOnly && NEWSLETTER_ONLY_CLASS,
						markUnsupported && UNSUPPORTED_HTML_CLASS,
					]
						.filter( Boolean )
						.join( ' ' ) }
					wrapperProps={
						markUnsupported
							? {
									...props.wrapperProps,
									title: __(
										'Script and iframe elements are not included in the newsletter.',
										'beehiiv'
									),
							  }
							: props.wrapperProps
					}
				/>
			);
		};
	},
	'withNewsletterOnlyClass'
);

addFilter(
	'blocks.registerBlockType',
	'beehiiv/newsletter-only-html-attribute',
	addNewsletterOnlyAttribute
);

addFilter(
	'editor.BlockEdit',
	'beehiiv/newsletter-only-html',
	withNewsletterOnlyHtml
);

addFilter(
	'editor.BlockListBlock',
	'beehiiv/newsletter-only-html-class',
	withNewsletterOnlyClass
);
