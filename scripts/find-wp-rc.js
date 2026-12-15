#!/usr/bin/env node
/* eslint-disable no-console -- CLI script, console is its output. */
/**
 * Print the newest WordPress release candidate version, for example `7.2-RC4`.
 *
 * Asks the WordPress.org version check API for its newest development offer.
 * Prints the version only when it is a release candidate. Prints nothing when
 * WordPress has no release candidate (for example a beta, or between releases),
 * so a caller can skip the release candidate run.
 *
 * If the API cannot be reached, prints a GitHub Actions warning annotation to
 * stderr and nothing to stdout, so the caller skips the run instead of failing.
 *
 * Usage:
 *   node scripts/find-wp-rc.js
 *   node scripts/find-wp-rc.js --json    # print the raw offers, for debugging
 */

const API_URL =
	'https://api.wordpress.org/core/version-check/1.7/?channel=beta';

/**
 * Pick the release candidate version out of a version check response.
 *
 * @param {{offers?: Array<{response?: string, version?: string}>}} data Parsed API response.
 * @return {string} The version, such as `7.2-RC4`, or an empty string.
 */
function pickReleaseCandidate( data ) {
	const offers = Array.isArray( data?.offers ) ? data.offers : [];
	for ( const offer of offers ) {
		if (
			offer?.response === 'development' &&
			/^\d+\.\d+(?:\.\d+)?-RC\d+$/.test( offer.version ?? '' )
		) {
			return offer.version;
		}
	}
	return '';
}

async function main() {
	let data;
	try {
		const response = await fetch( API_URL, {
			headers: { 'User-Agent': 'beehiiv-wordpress-ci' },
			signal: AbortSignal.timeout( 30000 ),
		} );
		if ( ! response.ok ) {
			throw new Error( `HTTP ${ response.status }` );
		}
		data = await response.json();
	} catch ( error ) {
		console.error(
			`::warning title=WordPress release candidate lookup failed::${ error.message }. The release candidate run is skipped.`
		);
		return;
	}

	if ( process.argv.includes( '--json' ) ) {
		console.log( JSON.stringify( data, null, 2 ) );
		return;
	}

	const version = pickReleaseCandidate( data );
	if ( version ) {
		console.log( version );
	}
}

if ( require.main === module ) {
	main();
}

module.exports = { pickReleaseCandidate };
