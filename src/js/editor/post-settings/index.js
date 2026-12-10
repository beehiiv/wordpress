/**
 * beehiiv post settings plugin sidebar.
 *
 * Registers a dedicated editor sidebar on the post types beehiiv supports
 * (`post` and the newsletter type, from `beehiivPostSettings.supportedPostTypes`).
 */
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginSidebar,
	PluginPrePublishPanel,
	store as editorStore,
} from '@wordpress/editor';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

import BeehiivSidebarIcon from './icon';
import NewsletterDatePicker, {
	getNewsletterSendDateValidation,
} from './components/newsletter-date-picker';
import NewsletterLinkedNotice from './components/newsletter-linked-notice';
import NewsletterStatusNotices from './components/newsletter-status-notices';
import NewsletterPublicationSelect from './components/newsletter-publication-select';
import NewsletterTemplateSelect from './components/newsletter-template-select';
import PostSettingsNotice from './components/post-settings-notice';
import SendNewsletterToggle from './components/send-newsletter-toggle';
import EmailPreview from './components/email-preview';
import TestEmailSend from './components/test-email-send';
import IncompleteAdvertisementNotice from './components/incomplete-advertisement-notice';
import {
	OmittedBlocksNotice,
	OmittedBlocksNoticeMessage,
} from './components/omitted-blocks-notice';
import { useBeehiivEditorConfig } from './hooks/use-beehiiv-editor-config';
import { useBeehiivPostMeta } from './hooks/use-beehiiv-post-meta';
import { usePostPublication } from './hooks/use-post-publication';

import './filters/with-omitted-block-indicator';
import './filters/with-newsletter-only-html';
import './editor.scss';
import { PLUGIN_NAME, SIDEBAR_NAME } from './constants';

const sidebarIcon = <BeehiivSidebarIcon />;

const PRE_PUBLISH_PANEL_NAME = 'beehiiv-send-newsletter';

function usePostPublishDate() {
	return useSelect(
		( select ) => select( editorStore ).getEditedPostAttribute( 'date' ),
		[]
	);
}

/**
 * Publication and template pickers for a post's newsletter.
 *
 * @param {Object}                                                  props
 * @param {import('./hooks/use-beehiiv-post-meta').BeehiivPostMeta} props.beehiivMeta     Post meta.
 * @param {import('./hooks/use-post-publication').PostPublication}  props.postPublication Per-post publication state.
 */
function NewsletterPublicationAndTemplate( { beehiivMeta, postPublication } ) {
	const {
		beehiivPostTemplateId,
		newsletterAlreadySent,
		setBeehiivPublicationId,
		setBeehiivPostTemplateId,
	} = beehiivMeta;
	const {
		publications,
		storedPublicationId,
		defaultPublicationId,
		effectivePublicationId,
		isDefaultPublication,
		isFallback,
	} = postPublication;

	return (
		<>
			<NewsletterPublicationSelect
				publications={ publications }
				value={
					isFallback
						? storedPublicationId
						: storedPublicationId || defaultPublicationId
				}
				onChange={ setBeehiivPublicationId }
				// Like the template, the publication is locked once the post is linked.
				disabled={ newsletterAlreadySent }
			/>

			{ effectivePublicationId && (
				<NewsletterTemplateSelect
					value={ isFallback ? '' : beehiivPostTemplateId }
					onChange={ setBeehiivPostTemplateId }
					publicationId={ effectivePublicationId }
					isDefaultPublication={ isDefaultPublication }
					requireChoice={ postPublication.requireChoice }
					// Sync never changes a newsletter's template, so it is locked once linked.
					disabled={ newsletterAlreadySent }
				/>
			) }
		</>
	);
}

/**
 * Whether newsletters can be sent from this site at all.
 *
 * Per-post publication and template readiness is reported by
 * {@link NewsletterStatusNotices} and enforced on save.
 *
 * @param {import('./hooks/use-post-publication').PostPublication} postPublication Per-post publication state.
 * @return {boolean} Whether the send settings can be used.
 */
function useIsNewsletterReady( postPublication ) {
	const { isConnected, canWritePosts } = useBeehiivEditorConfig();

	return (
		isConnected && canWritePosts && postPublication.publications.length > 0
	);
}

function BeehiivPostSettingsPanel() {
	const beehiivMeta = useBeehiivPostMeta();
	const { isConnected, canWritePosts, newsletterPostType } =
		useBeehiivEditorConfig();
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const postPublication = usePostPublication( beehiivMeta );
	const isNewsletterReady = useIsNewsletterReady( postPublication );

	if ( ! beehiivMeta ) {
		return null;
	}

	// A newsletter has no public post for a "Read More" button to link to.
	const supportsSnippet = postType !== newsletterPostType;

	const {
		sendToNewsletter,
		sendToNewsletterDate,
		sendToNewsletterSnippet,
		newsletterAlreadySent,
		newsletterTitle,
		newsletterSubtitle,
		newsletterShowTitleInEmail,
		newsletterPublished,
		setSendToNewsletter,
		setSendToNewsletterDate,
		setSendToNewsletterSnippet,
		setNewsletterTitle,
		setNewsletterSubtitle,
		setShowTitleInEmail,
	} = beehiivMeta;

	const showSendToggle = ! isConnected || canWritePosts;

	// Test send follows the toggle's readiness: a post that still needs a
	// template cannot send a test. Linked posts already carry theirs.
	const isTemplateMissing =
		postPublication.missingTemplate && ! newsletterAlreadySent;

	// Newsletter wording stays editable while a linked newsletter is still
	// scheduled, so it also renders for linked posts, where the other send
	// settings are hidden. A send turns "Send to newsletter" back off, so the
	// linked case checks the link alone.
	const newsletterWording = (
		<div className="beehiiv-newsletter-wording">
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				className="beehiiv-newsletter-wording__title"
				label={ __( 'Newsletter title', 'beehiiv' ) }
				help={ __(
					'Used as the email subject line. Leave empty to use the post title.',
					'beehiiv'
				) }
				value={ newsletterTitle }
				onChange={ setNewsletterTitle }
				disabled={ newsletterPublished }
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				className="beehiiv-newsletter-wording__subtitle"
				label={ __( 'Newsletter subtitle', 'beehiiv' ) }
				help={ __(
					'Shown as the beehiiv post subtitle. Leave empty for no subtitle.',
					'beehiiv'
				) }
				value={ newsletterSubtitle }
				onChange={ setNewsletterSubtitle }
				disabled={ newsletterPublished }
			/>
			<ToggleControl
				__nextHasNoMarginBottom
				className="beehiiv-newsletter-wording__show-title"
				label={ __( 'Show title and subtitle in email', 'beehiiv' ) }
				help={ __(
					'Shows the newsletter title and subtitle in the beehiiv email. Off by default.',
					'beehiiv'
				) }
				checked={ newsletterShowTitleInEmail }
				onChange={ setShowTitleInEmail }
				disabled={ newsletterPublished }
			/>
		</div>
	);

	return (
		<div className="beehiiv-post-settings-content">
			<PanelBody>
				{ showSendToggle && (
					<SendNewsletterToggle
						checked={ sendToNewsletter }
						onChange={ setSendToNewsletter }
						disabled={
							newsletterAlreadySent || ! isNewsletterReady
						}
					/>
				) }

				<NewsletterStatusNotices beehiivMeta={ beehiivMeta } />

				<NewsletterLinkedNotice beehiivMeta={ beehiivMeta } />
				{ newsletterAlreadySent && isNewsletterReady && (
					<>
						{ ! newsletterPublished && <OmittedBlocksNotice /> }
						<NewsletterPublicationAndTemplate
							beehiivMeta={ beehiivMeta }
							postPublication={ postPublication }
						/>
						{ newsletterWording }
					</>
				) }
				{ sendToNewsletter &&
					! newsletterAlreadySent &&
					isNewsletterReady && (
						<>
							<IncompleteAdvertisementNotice
								suppressed={ !! beehiivMeta.newsletterError }
							/>

							<PostSettingsNotice status="warning">
								<p className="beehiiv-post-settings-notice__text">
									{ __(
										'The newsletter can only be sent once and cannot be undone.',
										'beehiiv'
									) }
								</p>

								<OmittedBlocksNoticeMessage />
							</PostSettingsNotice>

							<NewsletterDatePicker
								date={ sendToNewsletterDate }
								onChange={ setSendToNewsletterDate }
							/>

							<NewsletterPublicationAndTemplate
								beehiivMeta={ beehiivMeta }
								postPublication={ postPublication }
							/>

							{ newsletterWording }

							{ supportsSnippet && (
								<ToggleControl
									className="beehiiv-post-settings-snippet"
									label={ __(
										'Snippet newsletter',
										'beehiiv'
									) }
									help={
										<>
											{ __(
												'Send a snippet newsletter with a "Read More" button to the full post.',
												'beehiiv'
											) }
											{ sendToNewsletterSnippet && (
												<>
													<br />
													<br />
													{ __(
														'Insert the "More" block in your post to mark where the snippet ends.',
														'beehiiv'
													) }
												</>
											) }
										</>
									}
									checked={ sendToNewsletterSnippet }
									onChange={ setSendToNewsletterSnippet }
								/>
							) }
						</>
					) }
			</PanelBody>
			{ isNewsletterReady && isTemplateMissing && (
				<PanelBody>
					<PostSettingsNotice status="warning">
						{ __(
							'Pick a post template for this post to send a test email.',
							'beehiiv'
						) }
					</PostSettingsNotice>
				</PanelBody>
			) }
			{ isNewsletterReady && ! isTemplateMissing && sendToNewsletter && (
				<PanelBody title={ __( 'Email preview', 'beehiiv' ) }>
					<EmailPreview beehiivMeta={ beehiivMeta } />
				</PanelBody>
			) }
			{ isNewsletterReady && ! isTemplateMissing && (
				<PanelBody title={ __( 'Test email', 'beehiiv' ) }>
					<TestEmailSend beehiivMeta={ beehiivMeta } />
				</PanelBody>
			) }
		</div>
	);
}

function useBeehiivPostSettingsEligibility() {
	const { supportedPostTypes } = useBeehiivEditorConfig();

	return useSelect(
		( select ) => {
			const editor = select( editorStore );
			const core = select( coreStore );
			const postType = editor.getCurrentPostType();

			// `canUser` needs the REST resource of the current type (`posts`,
			// `beehiiv-newsletters`), not a hard-coded `posts`. Undefined while
			// the type resolves, which callers treat as "not denied".
			const resource = postType
				? core.getPostType( postType )?.rest_base
				: undefined;

			return {
				postType,
				isSupportedPostType:
					! postType || supportedPostTypes.includes( postType ),
				canPublishPosts: resource
					? core.canUser( 'publish', resource )
					: undefined,
			};
		},
		[ supportedPostTypes ]
	);
}

function BeehiivPostSettingsSidebar() {
	const { isSupportedPostType, canPublishPosts } =
		useBeehiivPostSettingsEligibility();

	// Only on supported post types. `canUser` is undefined while resolving — do not
	// treat that as denied or the sidebar icon never registers.
	if ( ! isSupportedPostType ) {
		return null;
	}

	if ( canPublishPosts === false ) {
		return null;
	}

	return (
		<PluginSidebar
			name={ SIDEBAR_NAME }
			title={ __( 'beehiiv', 'beehiiv' ) }
			icon={ sidebarIcon }
			className="beehiiv-post-settings"
		>
			<BeehiivPostSettingsPanel />
		</PluginSidebar>
	);
}

function BeehiivSendNewsletterPrePublishPanel() {
	const { isSupportedPostType, canPublishPosts } =
		useBeehiivPostSettingsEligibility();
	const beehiivMeta = useBeehiivPostMeta();
	const postPublishDate = usePostPublishDate();
	const { isConnected, canWritePosts } = useBeehiivEditorConfig();
	const postPublication = usePostPublication( beehiivMeta );
	const isNewsletterReady = useIsNewsletterReady( postPublication );

	if ( ! isSupportedPostType ) {
		return null;
	}

	if ( canPublishPosts === false ) {
		return null;
	}

	if ( ! beehiivMeta ) {
		return null;
	}

	const {
		sendToNewsletter,
		sendToNewsletterDate,
		setSendToNewsletter,
		newsletterAlreadySent,
	} = beehiivMeta;
	const showSendToggle = ! isConnected || canWritePosts;
	const sendDateValidation = getNewsletterSendDateValidation(
		sendToNewsletterDate,
		postPublishDate
	);

	// Pre-publish panels start collapsed. Open this one when the newsletter
	// still needs a template, so the warning is visible before publishing.
	const needsTemplate =
		sendToNewsletter &&
		! newsletterAlreadySent &&
		isNewsletterReady &&
		postPublication.missingTemplate;

	const sendToNewsletterStatus =
		sendToNewsletter && canWritePosts
			? __( 'Yes', 'beehiiv' )
			: __( 'No', 'beehiiv' );

	return (
		<PluginPrePublishPanel
			name={ PRE_PUBLISH_PANEL_NAME }
			title={
				<>
					{ __( 'Send to newsletter:', 'beehiiv' ) }
					<span className="editor-post-publish-panel__link">
						{ sendToNewsletterStatus }
					</span>
				</>
			}
			icon={ false }
			initialOpen={ needsTemplate }
		>
			{ showSendToggle && (
				<SendNewsletterToggle
					checked={ sendToNewsletter }
					onChange={ setSendToNewsletter }
					disabled={ newsletterAlreadySent || ! isNewsletterReady }
				/>
			) }
			<NewsletterStatusNotices beehiivMeta={ beehiivMeta } />
			{ sendToNewsletter &&
				! newsletterAlreadySent &&
				isNewsletterReady &&
				! sendDateValidation.valid && (
					<PostSettingsNotice status="error">
						{ sendDateValidation.message }
					</PostSettingsNotice>
				) }
		</PluginPrePublishPanel>
	);
}

function BeehiivPostSettingsPlugin() {
	const { canPublishPosts } = useBeehiivPostSettingsEligibility();

	if ( canPublishPosts === false ) {
		return null;
	}

	return (
		<>
			<BeehiivPostSettingsSidebar />
			<BeehiivSendNewsletterPrePublishPanel />
		</>
	);
}

if (
	typeof window !== 'undefined' &&
	window.beehiivPostSettings?.canPublishPosts
) {
	registerPlugin( PLUGIN_NAME, {
		icon: sidebarIcon,
		render: BeehiivPostSettingsPlugin,
	} );
}
