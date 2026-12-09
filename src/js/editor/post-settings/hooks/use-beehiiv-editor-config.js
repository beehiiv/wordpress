/**
 * Site-wide beehiiv editor settings from PHP (`beehiivPostSettings`).
 */

const DEFAULT_CONFIG = {
	isConnected: false,
	canWritePosts: false,
	appUrl: '',
	settingsUrl: '',
	pricingUrl: '',
	hasPublication: false,
	hasPostTemplate: false,
	publicationId: '',
	defaultPostTemplateId: '',
	gateFormId: '',
	requireTemplateChoice: false,
	canPublishPosts: false,
	supportedPostTypes: [ 'post' ],
	newsletterPostType: 'beehiiv_newsletter',
	defaultPublicationId: '',
	publications: [],
};

/**
 * @return {typeof DEFAULT_CONFIG} Site-wide beehiiv connection and settings state.
 */
export function useBeehiivEditorConfig() {
	if (
		typeof window !== 'undefined' &&
		window.beehiivPostSettings &&
		typeof window.beehiivPostSettings === 'object'
	) {
		return {
			...DEFAULT_CONFIG,
			...window.beehiivPostSettings,
		};
	}

	return DEFAULT_CONFIG;
}
