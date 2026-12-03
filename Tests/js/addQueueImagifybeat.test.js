/**
 * Test for `imagify.optionsBulk.addQueueImagifybeat()`.
 *
 * options.js is a jQuery file with no export, so it runs in a vm context with a
 * fake jQuery where every call returns itself.
 */
const fs   = require( 'fs' );
const path = require( 'path' );
const vm   = require( 'vm' );

describe( 'addQueueImagifybeat', () => {
	it( 'clears waitingFreshTick after jQuery replaced e.data (#1315)', () => {
		const $ = new Proxy( function() {}, {
			get:   ( target, key ) => ( Symbol.toPrimitive === key ? () => '' : $ ),
			apply: () => $
		} );
		const timers  = [];
		const context = {
			jQuery:         $,
			document:       {},
			imagifyOptions: {
				labels: {},
				bulk:   {
					contexts:          [],
					imagifybeatIDs:    { progress: 'progress' },
					progress_next_gen: { total: false, remaining: false }
				}
			},
			setTimeout: ( callback ) => timers.push( callback )
		};
		context.window = context;

		vm.runInNewContext( fs.readFileSync( path.join( __dirname, '../../assets/js/options.js' ), 'utf8' ), context );

		const optionsBulk = { launching: false, waitingFreshTick: true };
		const e           = { data: { imagifyOptionsBulk: optionsBulk } };

		context.imagify.optionsBulk.addQueueImagifybeat( e, {} );
		// jQuery reuses one event object: the next handler bound without data resets e.data.
		e.data = undefined;
		timers.forEach( ( callback ) => callback() );

		expect( optionsBulk.waitingFreshTick ).toBe( false );
	} );
} );
