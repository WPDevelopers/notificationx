/**
 * Webpack plugin: cut the frontend themes into a base stylesheet and one per
 * type family, so a page loads only the families its notifications use
 * (FrontEnd::css_split_families()).
 *
 * The `frontend-split` entry compiles scss/theme-split.scss: the same CSS as
 * frontend.css, with a marker rule (`.nx-css-split-<family>-start` / `-end`)
 * around each family's partials. This plugin reads that compiled file, puts
 * every top-level node between a family's markers into that family's file and
 * everything else into the base file, in the original order, drops the
 * markers, and removes the marked file and its empty script. frontend.css
 * itself is built from theme.scss without markers and stays the full bundle.
 *
 * Each family file ends with an `.nx-style-probe` rule (`--nx-css-<family>`),
 * so the runtime can tell whether the family applies when an optimizer has
 * combined its link into another file (see core/css-split.ts).
 *
 * The build fails if a marker is missing, out of order or nested, so a split
 * can never ship with styles in the wrong file.
 */
const postcss = require( 'postcss' );
const { Compilation, sources } = require( 'webpack' );

const NAME = 'NxCssSplitPlugin';
const MARKER = /\.nx-css-split-([a-z0-9-]+?)-(start|end)\b/;

class NxCssSplitPlugin {
	/**
	 * @param {Object}   options
	 * @param {string}   options.source   Marked CSS asset, e.g. public/css/frontend-split.css.
	 * @param {string[]} options.remove   Other assets of the entry to drop (its empty script).
	 * @param {string}   options.base     Output asset for the base stylesheet.
	 * @param {Object}   options.families Family name => output asset, in load order.
	 */
	constructor( options ) {
		this.options = options;
	}

	apply( compiler ) {
		compiler.hooks.thisCompilation.tap( NAME, ( compilation ) => {
			compilation.hooks.processAssets.tap(
				{ name: NAME, stage: Compilation.PROCESS_ASSETS_STAGE_OPTIMIZE },
				() => this.split( compilation )
			);
		} );
	}

	split( compilation ) {
		const { source, remove = [], base, families } = this.options;
		const asset = compilation.getAsset( source );
		if ( ! asset ) {
			compilation.errors.push( new Error( `${ NAME }: ${ source } was not built.` ) );
			return;
		}
		let parts;
		try {
			parts = cut( asset.source.source().toString(), Object.keys( families ) );
		} catch ( error ) {
			compilation.errors.push( new Error( `${ NAME }: ${ error.message }` ) );
			return;
		}
		compilation.emitAsset( base, new sources.RawSource( parts.base ) );
		Object.keys( families ).forEach( ( family ) => {
			compilation.emitAsset( families[ family ], new sources.RawSource( parts.families[ family ] ) );
		} );
		[ source, ...remove ].forEach( ( name ) => {
			if ( compilation.getAsset( name ) ) {
				compilation.deleteAsset( name );
			}
		} );
	}
}

/**
 * Cut marked CSS into base and family stylesheets.
 *
 * @param {string}   css      Compiled theme-split.scss.
 * @param {string[]} expected Family names; each must be marked exactly once.
 * @return {{ base: string, families: Object<string, string> }}
 */
const cut = ( css, expected ) => {
	const root = postcss.parse( css );
	const out = { base: postcss.root(), families: {} };
	expected.forEach( ( family ) => {
		out.families[ family ] = postcss.root();
	} );
	const seen = {};
	let current = null;
	root.each( ( node ) => {
		const marker = node.type === 'rule' ? MARKER.exec( node.selector ) : null;
		if ( marker ) {
			const [ , family, edge ] = marker;
			if ( ! out.families[ family ] ) {
				throw new Error( `unknown family "${ family }".` );
			}
			if ( edge === 'start' ) {
				if ( current || seen[ family ] ) {
					throw new Error( `"${ family }" starts inside "${ current }" or twice.` );
				}
				current = family;
				seen[ family ] = true;
			} else {
				if ( current !== family ) {
					throw new Error( `"${ family }" ends outside its start.` );
				}
				current = null;
			}
			return;
		}
		if ( node.type === 'atrule' && node.name === 'charset' ) {
			// Every file keeps the charset.
			out.base.append( node.clone() );
			expected.forEach( ( family ) => out.families[ family ].append( node.clone() ) );
			return;
		}
		( current ? out.families[ current ] : out.base ).append( node.clone() );
	} );
	if ( current ) {
		throw new Error( `"${ current }" never ends.` );
	}
	expected.forEach( ( family ) => {
		if ( ! seen[ family ] ) {
			throw new Error( `no markers for "${ family }".` );
		}
	} );
	const text = ( r ) => r.toString().replace( /\s+$/, '' );
	const families = {};
	expected.forEach( ( family ) => {
		families[ family ] = text( out.families[ family ] ) + `.nx-style-probe{--nx-css-${ family }:1}`;
	} );
	return { base: text( out.base ), families };
};

module.exports = NxCssSplitPlugin;
module.exports.cut = cut;
