/**
 * IRIOS Media for PrestaShop — the storefront JS, built from the modules in this folder into
 * iriosmedia/views/js/irios.js, which is what PrestaShop serves (npm run build:js).
 *
 * The page carries only the shop's settings and the page context (#irios-config, the same for every visitor); consent,
 * the uids of the shopper and the pending cart events come from the visitor context (front controller "context"),
 * which is never cached. Nothing here may break the store: every step is guarded.
 *
 * What each module does:
 *   config       what the page printed, whether this copy should run at all, PrestaShop's own events
 *   context      consent, uids and pending cart events, from the visitor context
 *   consent      Google Consent Mode, setConsent() of an external platform, and the calls made before this loaded
 *   scripts      loading the IRIOS tracker and loader
 *   session      the per-tab session id
 *   events       the events of the page and of the cart
 *   sensitive    sensitive categories: no events of their pages, ads there without identifiers
 *   revoke       consent withdrawn: the store records it, for IRIOS Media to erase the shopper
 *   search-ads   Sponsored Products in the results
 *   ad-info      the "About this ad" dialog (DSA, art. 26)
 *   live-search  Sponsored Products in the search bar's dropdown
 *   display      image and video placements
 *   push         notification subscription
 */
import { cfg, readyCallbacks, setApi, shouldRun, state } from './config.mjs';
import { refresh, safe } from './context.mjs';
import { applyConsentMode, earlyCalls, earlyContext, setConsent, storeConsent } from './consent.mjs';
import { track } from './events.mjs';
import { loadLoader } from './scripts.mjs';
import { adUser, sessionId } from './session.mjs';
import { renderSearchAds } from './search-ads.mjs';
import { scanLiveSearch } from './live-search.mjs';
import { pageHasDisplay, renderDisplay } from './display.mjs';
import './push.mjs';

if ( shouldRun() ) {
	// setConsent(), track() and onReady() called before this script loaded (a consent platform in the <head>)
	var early = earlyCalls();
	// The visitor context the <head> already asked for (read before window.IriosPrestaShop is replaced)
	var headContext = earlyContext();
	var answered = cfg.consentMode === 'external' && early.some( function ( call ) { return call && call[ 0 ] === 'setConsent'; } );
	window.IriosPrestaShop = {
		setConsent: setConsent,
		/** Sends a custom event ({id, value} or {id, products}); only with consent */
		track: track,
		/** Runs fn(state) once consent and uids are known */
		onReady: function ( fn ) {
			if ( state.ready ) {
				safe( fn );
			} else {
				readyCallbacks.push( fn );
			}
		},
		// Used by the other parts of this file (events, ads, display, push) and by the tests
		_internal: {
			cfg: cfg, state: state, adUser: adUser, loadLoader: loadLoader, sessionId: sessionId, refresh: refresh,
			renderSearchAds: renderSearchAds, scanLiveSearch: scanLiveSearch, renderDisplay: renderDisplay,
		},
	};
	setApi( window.IriosPrestaShop );

	// The last answer of the consent platform before the context is read; the other calls as if made now
	var changed = false;
	early.forEach( function ( call ) {
		if ( call && call[ 0 ] === 'setConsent' && cfg.consentMode === 'external' ) {
			changed = storeConsent( call[ 1 ] && call[ 1 ][ 0 ] ) || changed;
		}
	} );
	if ( cfg.consentMode === 'google_consent_mode' ) {
		try {
			changed = applyConsentMode() || changed;
		} catch ( e ) {
			// never break the store
		}
	}
	// The context the <head> asked for, unless an answer was given in the meantime: then the store is asked again,
	// after that answer is stored
	state.earlyContext = answered || changed ? null : headContext;
	early.forEach( function ( call ) {
		var fn = call && ( call[ 0 ] === 'track' || call[ 0 ] === 'onReady' ) && window.IriosPrestaShop[ call[ 0 ] ];
		if ( fn ) {
			try {
				fn.apply( null, call[ 1 ] || [] );
			} catch ( e ) {
				// never break the store
			}
		}
	} );

	// irios-loader.js is large: on a page with ads it is fetched now, at the same time as the consent, instead of
	// after it. The auctions still wait for the consent (personalised or contextual).
	try {
		var sponsored = ( cfg.page || {} ).pageType === 'SEARCH' && cfg.sponsored && cfg.sponsored.units && cfg.sponsored.units.length;
		if ( sponsored || pageHasDisplay() ) {
			loadLoader().catch( function () {} ); // a failure is retried by the auction itself
		}
	} catch ( e ) {
		// never break the storefront
	}

	refresh();
}
