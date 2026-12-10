#!/usr/bin/env node
/* eslint-disable no-console -- CLI script, console is its output. */
const { execFileSync } = require( 'child_process' );

// Minimum patch per series: the releases current on 2026-11-19 (https://www.php.net/releases/).
const minimumVersions = {
	8.2: 36,
	8.3: 37,
	8.4: 28,
	8.5: 13,
	8.6: 0,
};

function assertPhpSeries( series ) {
	if ( ! Object.hasOwn( minimumVersions, series ) ) {
		throw new Error(
			`Unsupported PHP series ${ series }; use ${ Object.keys(
				minimumVersions
			).join( ', ' ) } with the required patch releases.`
		);
	}
}

function assertPhpVersion( version, label = 'PHP', expectedSeries ) {
	const match = /^(\d+\.\d+)\.(\d+)$/.exec( version.trim() );
	if ( ! match ) {
		throw new Error(
			`${ label }: cannot verify PHP version ${ version }.`
		);
	}
	const [ , series, patch ] = match;
	assertPhpSeries( series );
	if ( expectedSeries && series !== expectedSeries ) {
		throw new Error(
			`${ label }: expected PHP ${ expectedSeries }, found ${ version }.`
		);
	}
	if ( Number( patch ) < minimumVersions[ series ] ) {
		throw new Error(
			`${ label }: PHP ${ version } is older than the required patch release; requires ${ series }.${ minimumVersions[ series ] } or newer in that series.`
		);
	}
	console.log( `${ label }: verified PHP ${ version.trim() }.` );
}

if ( require.main === module ) {
	try {
		assertPhpVersion(
			execFileSync( 'php', [ '-r', 'echo PHP_VERSION;' ], {
				encoding: 'utf8',
			} ),
			'Host'
		);
	} catch ( error ) {
		console.error( error.message );
		process.exitCode = 1;
	}
}

module.exports = { assertPhpSeries, assertPhpVersion };
