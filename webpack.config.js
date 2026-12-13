/**
 * The build: `@wordpress/scripts`' own, and the licences of what it bundles.
 *
 * The minifier takes every comment out of the bundle, a bundled package's
 * copyright notice with them, and the MIT licence asks that the notice go
 * wherever the code does. So beside each script that holds somebody else's
 * code the build writes `{script}.LICENSE.txt`: each package bundled into
 * it, with its version, where it lives and its licence in full, read from
 * the package itself. A package with no licence file stops the build.
 *
 * Usage:
 *   npm run build     assets/build/reports.js and reports.js.LICENSE.txt
 *
 * `wp-scripts` finds this file by its name; the entry points still come
 * from the command line.
 */

'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const defaults = require( '@wordpress/scripts/config/webpack.config' );

/**
 * The file names a package keeps its licence under, most usual first.
 */
const LICENCE_FILES = [
	'LICENSE',
	'LICENSE.md',
	'LICENSE.txt',
	'LICENCE',
	'LICENCE.md',
	'LICENCE.txt',
	'license',
	'license.md',
	'license.txt',
];

/**
 * The folder of the package a bundled file belongs to.
 *
 * @param {string} resource A module's absolute path.
 * @return {string} '' for a file of this package's own.
 */
const packageRoot = ( resource ) => {
	const marker = `${ path.sep }node_modules${ path.sep }`;
	const at = resource.lastIndexOf( marker );

	if ( at < 0 ) {
		return '';
	}

	const [ first, second ] = resource
		.slice( at + marker.length )
		.split( path.sep );

	return path.join(
		resource.slice( 0, at + marker.length ),
		first.startsWith( '@' ) ? path.join( first, second ) : first
	);
};

/**
 * One package's notice: what it is, where it lives and its licence in full.
 *
 * @param {string} root The package's folder.
 * @return {{name: string, text: string}} Its name, and the notice.
 */
const notice = ( root ) => {
	const manifest = JSON.parse(
		fs.readFileSync( path.join( root, 'package.json' ), 'utf8' )
	);
	const file = LICENCE_FILES.map( ( name ) => path.join( root, name ) ).find(
		( candidate ) => fs.existsSync( candidate )
	);

	if ( ! file ) {
		throw new Error(
			`${ manifest.name } is bundled and has no licence file: its notice cannot be shipped.`
		);
	}

	const home =
		manifest.homepage ||
		( manifest.repository && manifest.repository.url ) ||
		`https://www.npmjs.com/package/${ manifest.name }`;

	return {
		name: manifest.name,
		text: [
			`${ manifest.name } ${ manifest.version }`,
			home,
			`Licence: ${ manifest.license }`,
			'',
			fs.readFileSync( file, 'utf8' ).trim(),
		].join( '\n' ),
	};
};

/**
 * Writes `{script}.LICENSE.txt` beside every script that bundles a package
 * from node_modules.
 */
class BundledLicences {
	/**
	 * Hook the build.
	 *
	 * @param {Object} compiler Webpack's compiler.
	 */
	apply( compiler ) {
		const { Compilation, sources } = compiler.webpack;

		compiler.hooks.thisCompilation.tap(
			'BundledLicences',
			( compilation ) => {
				compilation.hooks.processAssets.tap(
					{
						name: 'BundledLicences',
						stage: Compilation.PROCESS_ASSETS_STAGE_SUMMARIZE,
					},
					() => this.write( compilation, sources )
				);
			}
		);
	}

	/**
	 * Write each chunk's notices.
	 *
	 * @param {Object} compilation Webpack's compilation.
	 * @param {Object} sources     Webpack's source classes.
	 */
	write( compilation, sources ) {
		for ( const chunk of compilation.chunks ) {
			const roots = new Set();

			for ( const module of compilation.chunkGraph.getChunkModulesIterable(
				chunk
			) ) {
				// A module webpack joined from several keeps them inside.
				for ( const part of module.modules || [ module ] ) {
					const root = part.resource
						? packageRoot( part.resource )
						: '';

					if ( root ) {
						roots.add( root );
					}
				}
			}

			if ( 0 === roots.size ) {
				continue;
			}

			const notices = [ ...roots ]
				.map( notice )
				.sort( ( a, b ) => a.name.localeCompare( b.name ) );
			const rule = `\n\n${ '-'.repeat( 72 ) }\n\n`;

			for ( const file of chunk.files ) {
				if ( ! file.endsWith( '.js' ) ) {
					continue;
				}

				compilation.emitAsset(
					`${ file }.LICENSE.txt`,
					new sources.RawSource(
						`${ file } includes the following software.${ rule }${ notices
							.map( ( { text } ) => text )
							.join( rule ) }\n`
					)
				);
			}
		}
	}
}

module.exports = {
	...defaults,
	plugins: [ ...defaults.plugins, new BundledLicences() ],
};
