/**
 * Omitted-block message for the beehiiv sidebar send notice.
 */
import { _n, sprintf } from '@wordpress/i18n';

import PostSettingsNotice from './post-settings-notice';
import { useOmittedBlockCount } from '../hooks/use-omitted-blocks';
import { useUnsupportedHtmlBlockCount } from '../hooks/use-unsupported-html-blocks';

/**
 * Message for Custom HTML blocks whose script or iframe elements are left out.
 *
 * It is drawn like the omitted-block message and sits next to it.
 *
 * @return {import('react').JSX.Element|null} Message or null.
 */
function UnsupportedHtmlNoticeMessage() {
	const unsupportedHtmlCount = useUnsupportedHtmlBlockCount();

	if ( unsupportedHtmlCount < 1 ) {
		return null;
	}

	return (
		<p className="beehiiv-post-settings-notice__omitted beehiiv-post-settings-notice__unsupported-html">
			<span
				className="beehiiv-post-settings-notice__omitted-icon dashicons dashicons-hidden"
				aria-hidden="true"
			/>

			{ sprintf(
				/* translators: %d: number of Custom HTML blocks. */
				_n(
					'%d Custom HTML block has script or iframe elements that will not be included in this newsletter.',
					'%d Custom HTML blocks have script or iframe elements that will not be included in this newsletter.',
					unsupportedHtmlCount,
					'beehiiv'
				),
				unsupportedHtmlCount
			) }
		</p>
	);
}

/**
 * @return {import('react').JSX.Element|null} Omitted blocks messages or null.
 */
export function OmittedBlocksNoticeMessage() {
	const omittedBlockCount = useOmittedBlockCount();

	return (
		<>
			{ omittedBlockCount > 0 && <OmittedBlocksCountMessage /> }
			<UnsupportedHtmlNoticeMessage />
		</>
	);
}

/**
 * @return {import('react').JSX.Element} Omitted blocks count message.
 */
function OmittedBlocksCountMessage() {
	const omittedBlockCount = useOmittedBlockCount();

	return (
		<p className="beehiiv-post-settings-notice__omitted">
			<span
				className="beehiiv-post-settings-notice__omitted-icon dashicons dashicons-hidden"
				aria-hidden="true"
			/>

			{ sprintf(
				/* translators: %d: number of omitted blocks. */
				_n(
					'%d block will be omitted from this newsletter.',
					'%d blocks will be omitted from this newsletter.',
					omittedBlockCount,
					'beehiiv'
				),
				omittedBlockCount
			) }
		</p>
	);
}

/**
 * Standalone warning for a linked post whose newsletter is still scheduled.
 *
 * A linked post has no send warning to hold the message, so it gets its own
 * notice, shown only when a block will be omitted.
 *
 * @return {import('react').JSX.Element|null} Warning notice or null.
 */
export function OmittedBlocksNotice() {
	const omittedBlockCount = useOmittedBlockCount();
	const unsupportedHtmlCount = useUnsupportedHtmlBlockCount();

	if ( omittedBlockCount + unsupportedHtmlCount < 1 ) {
		return null;
	}

	return (
		<PostSettingsNotice status="warning">
			<OmittedBlocksNoticeMessage />
		</PostSettingsNotice>
	);
}
