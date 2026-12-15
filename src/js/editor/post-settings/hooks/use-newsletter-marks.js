/**
 * Whether the editor marks blocks that the newsletter changes or leaves out.
 */
import { useBeehiivPostMeta } from './use-beehiiv-post-meta';
import { useIsBeehiivSidebarOpen } from './use-is-sidebar-open';

/**
 * The marks only show while the beehiiv sidebar is open. A linked newsletter that
 * is still scheduled keeps syncing edits, so its blocks are marked too. A sent
 * newsletter no longer changes.
 *
 * @return {boolean} True when blocks should carry newsletter marks.
 */
export function useShowNewsletterMarks() {
	const beehiivMeta = useBeehiivPostMeta();
	const isSidebarOpen = useIsBeehiivSidebarOpen();

	const isQueued =
		!! beehiivMeta?.sendToNewsletter && ! beehiivMeta.newsletterAlreadySent;
	const isScheduled =
		!! beehiivMeta?.newsletterAlreadySent &&
		! beehiivMeta.newsletterPublished;

	return isSidebarOpen && ( isQueued || isScheduled );
}
