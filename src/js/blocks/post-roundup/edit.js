import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
	RichText,
	useBlockProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	Button,
	FormTokenField,
	Notice,
	PanelBody,
	Placeholder,
	RangeControl,
	Spinner,
	RadioControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { postList } from '@wordpress/icons';
import { ContentPicker } from '@10up/block-components';

import metadata from './block.json';
import {
	MAX_COUNT,
	MIN_COUNT,
	MODE_AUTO,
	MODE_MANUAL,
	appendNewPicks,
	chunkRows,
	cleanTermIds,
	clampColumns,
	clampCount,
	createUid,
	escapeText,
	LAYOUT_FULL,
	LAYOUT_IMAGE_WIDTH,
	getDisplay,
	getPreviewPath,
	getTermLabels,
	includeScheduled,
	mergeCard,
	pruneOverrides,
	setOverride,
} from './utils';

const LAYOUT_OPTIONS = [
	{ value: LAYOUT_FULL, label: __( 'Full', 'beehiiv' ) },
	{ value: '50-50', label: '50:50' },
	{ value: '30-70', label: '30:70' },
	{ value: '70-30', label: '70:30' },
];

const PLACEMENT_OPTIONS = [
	{ value: 'left', label: __( 'Left', 'beehiiv' ) },
	{ value: 'right', label: __( 'Right', 'beehiiv' ) },
];

function OptionButtons( { label, options, value, onChange, disabled } ) {
	return (
		<div className="beehiiv-post-roundup__options">
			<span className="beehiiv-post-roundup__options-label">
				{ label }
			</span>
			<div className="beehiiv-post-roundup__options-group" role="group">
				{ options.map( ( option ) => (
					<Button
						key={ option.value }
						variant={
							value === option.value ? 'primary' : 'secondary'
						}
						aria-pressed={ value === option.value }
						disabled={ disabled }
						onClick={ () => onChange( option.value ) }
					>
						{ option.label }
					</Button>
				) ) }
			</div>
		</div>
	);
}

const CTA_OPTIONS = [
	{ value: 'button', label: __( 'Button', 'beehiiv' ) },
	{ value: 'link', label: __( 'Link', 'beehiiv' ) },
];

const COLUMN_OPTIONS = [
	{ value: 1, label: '1' },
	{ value: 2, label: '2' },
	{ value: 3, label: '3' },
];

const DISPLAY_LABELS = {
	image: __( 'Featured image', 'beehiiv' ),
	title: __( 'Title', 'beehiiv' ),
	author: __( 'Author', 'beehiiv' ),
	date: __( 'Date', 'beehiiv' ),
	excerpt: __( 'Excerpt', 'beehiiv' ),
	button: __( 'Read more', 'beehiiv' ),
};

/**
 * Token field that picks categories or tags by name and stores their IDs.
 *
 * @param {Object}   props          Component props.
 * @param {string}   props.taxonomy Taxonomy slug: category or post_tag.
 * @param {string}   props.label    Field label.
 * @param {number[]} props.value    Stored term IDs.
 * @param {Function} props.onChange Called with the new IDs.
 */
function TermFilter( { taxonomy, label, value, onChange } ) {
	const ids = cleanTermIds( value );
	const idsKey = ids.join( ',' );

	const { terms, selected } = useSelect(
		( select ) => {
			const core = select( 'core' );

			return {
				terms:
					core.getEntityRecords( 'taxonomy', taxonomy, {
						per_page: 100,
						orderby: 'name',
						order: 'asc',
					} ) || [],
				// Chosen terms are fetched by ID so they show even when the site
				// has more terms than the suggestion list holds.
				selected: ids.length
					? core.getEntityRecords( 'taxonomy', taxonomy, {
							per_page: 100,
							include: ids,
					  } ) || []
					: [],
			};
		},
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `idsKey` stands for `ids`.
		[ taxonomy, idsKey ]
	);

	const known = [ ...terms, ...selected ].filter(
		( term, index, all ) =>
			all.findIndex( ( other ) => other.id === term.id ) === index
	);
	const labels = getTermLabels( known );
	// A term that was deleted stays visible so it can be removed.
	const labelOf = ( id ) =>
		labels.get( id ) ||
		sprintf(
			/* translators: %d: term ID. */
			__( '#%d (not found)', 'beehiiv' ),
			id
		);

	return (
		<FormTokenField
			label={ label }
			value={ ids.map( labelOf ) }
			suggestions={ [ ...labels.values() ] }
			onChange={ ( names ) =>
				onChange(
					names
						.map( ( name ) =>
							ids.find( ( id ) => labelOf( id ) === name )
						)
						.map(
							( found, index ) =>
								found ??
								[ ...labels.entries() ].find(
									( [ , text ] ) => text === names[ index ]
								)?.[ 0 ]
						)
						.filter( Boolean )
				)
			}
			__experimentalExpandOnFocus
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
}

function PostCard( {
	card,
	display,
	layout,
	imagePlacement,
	ctaStyle,
	override,
	onChange,
	onReset,
} ) {
	const merged = mergeCard( card, override );

	const media = useSelect(
		( select ) =>
			merged.imageId ? select( 'core' ).getMedia( merged.imageId ) : null,
		[ merged.imageId ]
	);

	const imageUrl = media
		? media.media_details?.sizes?.large?.source_url || media.source_url
		: card.image_url;
	const imageAlt = media ? media.alt_text : card.image_alt;

	// Typing the post's own text again stores nothing, so the post stays the source.
	const store = ( field, original ) => ( value ) =>
		onChange( {
			[ field ]: value === escapeText( original ) ? '' : value,
		} );

	// A split card needs an image to sit beside the text; without one it stays full width.
	const isSplit = layout !== LAYOUT_FULL && display.image && !! imageUrl;
	const cardClass = [
		'beehiiv-post-roundup__card',
		isSplit && 'beehiiv-post-roundup__card--split',
		isSplit &&
			imagePlacement === 'right' &&
			'beehiiv-post-roundup__card--image-right',
	]
		.filter( Boolean )
		.join( ' ' );

	return (
		<article
			className={ cardClass }
			style={
				isSplit
					? {
							'--beehiiv-image-width': `${ LAYOUT_IMAGE_WIDTH[ layout ] }%`,
					  }
					: undefined
			}
		>
			{ display.image && (
				<div className="beehiiv-post-roundup__media">
					{ imageUrl && (
						<img
							className="beehiiv-post-roundup__image"
							src={ imageUrl }
							alt={ imageAlt }
						/>
					) }
					{ imageUrl && (
						<RichText
							tagName="figcaption"
							className="beehiiv-post-roundup__caption"
							value={ escapeText( merged.caption ) }
							onChange={ store( 'caption', '' ) }
							allowedFormats={ [] }
							disableLineBreaks
							placeholder={ __( 'Add caption', 'beehiiv' ) }
							aria-label={ __( 'Image caption', 'beehiiv' ) }
						/>
					) }
					<MediaUploadCheck>
						<MediaUpload
							allowedTypes={ [ 'image' ] }
							value={ merged.imageId }
							onSelect={ ( item ) =>
								onChange( { imageId: item.id } )
							}
							render={ ( { open } ) => (
								<Button
									variant="secondary"
									size="small"
									className="beehiiv-post-roundup__image-button"
									onClick={ open }
								>
									{ imageUrl
										? __( 'Replace image', 'beehiiv' )
										: __( 'Choose image', 'beehiiv' ) }
								</Button>
							) }
						/>
					</MediaUploadCheck>
				</div>
			) }
			<div className="beehiiv-post-roundup__body">
				{ card.scheduled && (
					<p className="beehiiv-post-roundup__scheduled">
						{ sprintf(
							/* translators: %s: the date the post is scheduled for. */
							__(
								'Scheduled for %s. It is sent with the newsletter, so publish it before the email goes out or its link will not open.',
								'beehiiv'
							),
							card.date
						) }
					</p>
				) }
				{ display.title && (
					<p className="beehiiv-post-roundup__title">
						<strong>
							<RichText
								tagName="a"
								href={ card.url }
								value={ escapeText( merged.title ) }
								onChange={ store( 'title', card.title ) }
								onClick={ ( event ) => event.preventDefault() }
								allowedFormats={ [] }
								disableLineBreaks
								placeholder={ escapeText( card.title ) }
								aria-label={ __( 'Title', 'beehiiv' ) }
							/>
						</strong>
					</p>
				) }
				{ ( display.author || display.date ) && (
					<p className="beehiiv-post-roundup__meta">
						{ display.author && (
							<>
								{ __( 'By', 'beehiiv' ) }{ ' ' }
								<RichText
									tagName="span"
									className="beehiiv-post-roundup__author"
									value={ escapeText( merged.author ) }
									onChange={ store( 'author', card.author ) }
									allowedFormats={ [] }
									disableLineBreaks
									placeholder={ escapeText( card.author ) }
									aria-label={ __( 'Author', 'beehiiv' ) }
								/>
							</>
						) }
						{ display.author && display.date && (
							<span aria-hidden="true"> · </span>
						) }
						{ display.date && (
							<RichText
								tagName="span"
								className="beehiiv-post-roundup__date"
								value={ escapeText( merged.date ) }
								onChange={ store( 'date', card.date ) }
								allowedFormats={ [] }
								disableLineBreaks
								placeholder={ escapeText( card.date ) }
								aria-label={ __( 'Date', 'beehiiv' ) }
							/>
						) }
					</p>
				) }
				{ display.excerpt && (
					<RichText
						tagName="p"
						className="beehiiv-post-roundup__excerpt"
						value={ escapeText( merged.excerpt ) }
						onChange={ store( 'excerpt', card.excerpt ) }
						allowedFormats={ [] }
						disableLineBreaks
						placeholder={ escapeText( card.excerpt ) }
						aria-label={ __( 'Excerpt', 'beehiiv' ) }
					/>
				) }
				{ display.button && (
					<RichText
						tagName="span"
						className={
							ctaStyle === 'link'
								? 'beehiiv-post-roundup__cta-link'
								: 'beehiiv-post-roundup__button'
						}
						value={ escapeText( merged.buttonLabel ) }
						onChange={ store( 'buttonLabel', card.button_label ) }
						allowedFormats={ [] }
						disableLineBreaks
						placeholder={ escapeText( card.button_label ) }
						aria-label={ __( 'Button label', 'beehiiv' ) }
					/>
				) }
				{ override && (
					<Button
						variant="link"
						className="beehiiv-post-roundup__reset"
						onClick={ onReset }
					>
						{ __( 'Reset to post', 'beehiiv' ) }
					</Button>
				) }
			</div>
		</article>
	);
}

export default function Edit( { attributes, setAttributes, clientId } ) {
	const { mode, count, posts, uid, overrides, layout, imagePlacement } =
		attributes;
	const columns = clampColumns( attributes.columns );
	const ctaStyle = attributes.ctaStyle === 'link' ? 'link' : 'button';
	const isManual = mode === MODE_MANUAL;
	const display = getDisplay( attributes );
	const showsNothing = Object.values( display ).every( ( shown ) => ! shown );

	const { postId, firstUidClientId, isInColumn } = useSelect(
		( select ) => {
			// Look at every block, not only the top level: the roundup can sit
			// inside layout blocks such as Columns.
			const editor = select( blockEditorStore );
			const roundups = editor
				.getClientIdsWithDescendants()
				.map( ( id ) => editor.getBlock( id ) )
				.filter( ( block ) => block?.name === metadata.name );

			return {
				postId: select( 'core/editor' )?.getCurrentPostId(),
				// A beehiiv column cannot hold another columns block, so a roundup
				// inside a column is always sent with full-width cards.
				isInColumn: editor
					.getBlockParents( clientId )
					.some(
						( id ) => editor.getBlockName( id ) === 'core/column'
					),
				firstUidClientId: roundups.find(
					( block ) => block.attributes.uid === uid
				)?.clientId,
			};
		},
		[ uid, clientId ]
	);

	// Each roundup needs its own id so its frozen list is kept apart from others.
	// A duplicated block gets a new id.
	const isDuplicateUid = !! uid && firstUidClientId !== clientId;

	useEffect( () => {
		if ( ! uid || isDuplicateUid ) {
			setAttributes( { uid: createUid() } );
		}
	}, [ uid, isDuplicateUid, setAttributes ] );

	const [ cards, setCards ] = useState( [] );
	const [ isLoading, setIsLoading ] = useState( false );

	const pickedKey = ( posts || [] ).map( ( post ) => post.id ).join( ',' );
	const categoriesKey = cleanTermIds( attributes.categories ).join( ',' );
	const tagsKey = cleanTermIds( attributes.tags ).join( ',' );

	useEffect( () => {
		if ( ! postId ) {
			return undefined;
		}

		let isCurrent = true;
		setIsLoading( true );

		apiFetch( { path: getPreviewPath( postId, attributes ) } )
			.then( ( items ) => {
				if ( isCurrent ) {
					setCards( Array.isArray( items ) ? items : [] );
				}
			} )
			.catch( () => {
				if ( isCurrent ) {
					setCards( [] );
				}
			} )
			.finally( () => {
				if ( isCurrent ) {
					setIsLoading( false );
				}
			} );

		return () => {
			isCurrent = false;
		};
		// `attributes` is summarised by the values below.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ postId, mode, count, pickedKey, categoriesKey, tagsKey, uid ] );

	const blockProps = useBlockProps();

	const columnNotice = isInColumn && (
		<Notice status="info" isDismissible={ false }>
			{ __(
				'Inside a Columns block, cards are sent full width, one per row.',
				'beehiiv'
			) }
		</Notice>
	);

	// Inside a column the cards stay full width and in one column. Cards with the
	// image beside the text sit alone in their row, since a beehiiv column cannot
	// hold another columns block.
	const cardLayout = isInColumn ? LAYOUT_FULL : layout;
	const columnsLocked = isInColumn || cardLayout !== LAYOUT_FULL;
	const effectiveColumns = columnsLocked ? 1 : columns;

	let preview;

	if ( isLoading && ! cards.length ) {
		preview = <Spinner />;
	} else if ( ! cards.length ) {
		preview = (
			<Placeholder
				icon={ postList }
				label={ __( 'Post Roundup', 'beehiiv' ) }
				instructions={
					isManual
						? __(
								'Choose posts in the block settings sidebar. Nothing is shown on the website.',
								'beehiiv'
						  )
						: __(
								'No published posts to show yet. Nothing is shown on the website.',
								'beehiiv'
						  )
				}
			/>
		);
	} else {
		preview = chunkRows( cards, effectiveColumns ).map( ( row ) => (
			<div
				key={ row.map( ( card ) => card.id ).join( '-' ) }
				className="beehiiv-post-roundup__row"
			>
				{ row.map( ( card ) => (
					<PostCard
						key={ card.id }
						card={ card }
						display={ display }
						layout={ cardLayout }
						imagePlacement={ imagePlacement }
						ctaStyle={ ctaStyle }
						override={ overrides?.[ card.id ] }
						onChange={ ( changes ) =>
							setAttributes( {
								overrides: setOverride(
									overrides,
									card.id,
									changes
								),
							} )
						}
						onReset={ () =>
							setAttributes( {
								overrides: pruneOverrides(
									overrides,
									cards
										.map( ( item ) => item.id )
										.filter( ( id ) => id !== card.id )
								),
							} )
						}
					/>
				) ) }
			</div>
		) );
	}

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Post Roundup', 'beehiiv' ) }
					initialOpen
				>
					{ columnNotice }
					<RadioControl
						label={ __( 'Posts', 'beehiiv' ) }
						selected={ mode }
						options={ [
							{
								value: MODE_AUTO,
								label: __( 'Automatic', 'beehiiv' ),
							},
							{
								value: MODE_MANUAL,
								label: __( 'Manual', 'beehiiv' ),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { mode: value } )
						}
					/>
					{ isManual ? (
						<div className="beehiiv-post-roundup__picker">
							<ContentPicker
								label={ __( 'Choose posts', 'beehiiv' ) }
								mode="post"
								contentTypes={ [ 'post' ] }
								content={ posts }
								queryFilter={ includeScheduled }
								onPickChange={ ( items ) => {
									const next = appendNewPicks( posts, items );
									setAttributes( {
										posts: next,
										overrides: pruneOverrides(
											overrides,
											next.map( ( item ) => item.id )
										),
									} );
								} }
								isOrderable
								maxContentItems={ MAX_COUNT }
								uniqueContentItems
							/>
						</div>
					) : (
						<>
							<RangeControl
								label={ __( 'Number of posts', 'beehiiv' ) }
								help={ __(
									'Shows the latest published posts, newest first. The list is fixed when you send or schedule the newsletter.',
									'beehiiv'
								) }
								value={ clampCount( count ) }
								onChange={ ( value ) =>
									setAttributes( {
										count: clampCount( value ),
									} )
								}
								min={ MIN_COUNT }
								max={ MAX_COUNT }
								__nextHasNoMarginBottom
							/>
							<TermFilter
								taxonomy="category"
								label={ __( 'Categories', 'beehiiv' ) }
								value={ attributes.categories }
								onChange={ ( ids ) =>
									setAttributes( { categories: ids } )
								}
							/>
							<TermFilter
								taxonomy="post_tag"
								label={ __( 'Tags', 'beehiiv' ) }
								value={ attributes.tags }
								onChange={ ( ids ) =>
									setAttributes( { tags: ids } )
								}
							/>
							<p className="components-base-control__help">
								{ __(
									'Leave both empty to use every post. A post in any chosen category or tag is included.',
									'beehiiv'
								) }
							</p>
						</>
					) }
				</PanelBody>
				<PanelBody title={ __( 'Layout', 'beehiiv' ) } initialOpen>
					<OptionButtons
						label={ __( 'Columns', 'beehiiv' ) }
						options={ COLUMN_OPTIONS }
						value={ effectiveColumns }
						disabled={ columnsLocked }
						onChange={ ( value ) =>
							setAttributes( { columns: value } )
						}
					/>
					<OptionButtons
						label={ __( 'Table width ratio', 'beehiiv' ) }
						options={ LAYOUT_OPTIONS }
						value={ cardLayout }
						disabled={ isInColumn }
						onChange={ ( value ) =>
							setAttributes( { layout: value } )
						}
					/>
					<OptionButtons
						label={ __( 'Image placement', 'beehiiv' ) }
						options={ PLACEMENT_OPTIONS }
						value={ imagePlacement }
						disabled={ cardLayout === LAYOUT_FULL }
						onChange={ ( value ) =>
							setAttributes( { imagePlacement: value } )
						}
					/>
				</PanelBody>
				<PanelBody title={ __( 'Display', 'beehiiv' ) } initialOpen>
					<OptionButtons
						label={ __( 'Read more style', 'beehiiv' ) }
						options={ CTA_OPTIONS }
						value={ ctaStyle }
						onChange={ ( value ) =>
							setAttributes( { ctaStyle: value } )
						}
					/>
					{ Object.keys( DISPLAY_LABELS ).map( ( item ) => (
						<ToggleControl
							key={ item }
							label={ DISPLAY_LABELS[ item ] }
							checked={ display[ item ] }
							onChange={ ( value ) =>
								setAttributes( {
									display: { ...display, [ item ]: value },
								} )
							}
							__nextHasNoMarginBottom
						/>
					) ) }
					{ showsNothing && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'Every item is turned off, so nothing is sent for this roundup.',
								'beehiiv'
							) }
						</Notice>
					) }
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>{ preview }</div>
		</>
	);
}
