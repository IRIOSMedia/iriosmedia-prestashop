import { DEDUP_MS, SENT_KEYS, cfg, current, onPrestaShop, state } from './config.mjs';
import { refresh } from './context.mjs';
import { allowedEvent } from './sensitive.mjs';
import { sessionId } from './session.mjs';

// ---- Events -------------------------------------------------------------------------------------------------

export function isDuplicate( event ) {
	var key = JSON.stringify( [ event.id, event.value, event.products ] );
	var now = Date.now();
	var last = state.recent[ key ];
	state.recent[ key ] = now;
	return last !== undefined && now - last < DEDUP_MS;
}

export function send( event ) {
	if ( isDuplicate( event ) ) {
		return;
	}
	var payload = {};
	Object.keys( event ).forEach( function ( k ) {
		if ( k !== 'key' ) {
			payload[ k ] = event[ k ];
		}
	} );
	payload.storeId = String( cfg.storeId ); // the IRIOS tracker requires it as text
	payload.sessionId = sessionId();
	payload.uids = state.uids;
	payload.consent = { gdpr: true }; // only sent with consent
	try {
		new window.IriosEvent( [ payload ] );
	} catch ( e ) {
		// never break the store
	}
}

export function flush() {
	if ( ! state.consent || ! state.trackerReady ) {
		return;
	}
	state.queue.splice( 0 ).forEach( send );
}

/**
 * Queues an event of the page ({id, value} or {id, products}) until the tracker is loaded. Without consent, it is
 * dropped; with something sensitive, it goes without the sensitive products or not at all (allowedEvent).
 */
export function track( event ) {
	if ( event && event.id ) {
		enqueue( allowedEvent( event ) );
	}
}

/**
 * Cart events from the session go as they come, also on a sensitive page: the server already left the sensitive
 * products out (and an event with no product left is not sent).
 */
export function enqueue( event ) {
	if ( ! event || ! event.id || ( state.ready && ! state.consent )
		|| ( Array.isArray( event.products ) && ! event.products.length ) ) {
		return;
	}
	state.queue.push( event );
	flush();
}

/** Events of this page: page-view, plus the ones from the catalog data of the page (product-view, search…). */
export function pageEvents() {
	var events = [ { id: 'page-view', value: window.location.pathname } ];
	( cfg.events || [] ).forEach( function ( e ) {
		if ( e && e.id === 'product-view' && e.products && e.products[ 0 ] ) {
			state.lastVariant = e.products[ 0 ].id;
		}
		events.push( e );
	} );
	return events;
}

export function sentKeys() {
	try {
		return JSON.parse( window.sessionStorage.getItem( SENT_KEYS ) || '[]' );
	} catch ( e ) {
		return [];
	}
}

/** Cart events kept in the session (add, remove, quantity change, cart view): each one is sent once. */
export function pendingEvents( events ) {
	if ( ! Array.isArray( events ) || ! events.length ) {
		return;
	}
	var sent = sentKeys();
	events.forEach( function ( e ) {
		if ( e && e.key && sent.indexOf( e.key ) === -1 ) {
			sent.push( e.key );
			enqueue( e );
		}
	} );
	try {
		window.sessionStorage.setItem( SENT_KEYS, JSON.stringify( sent.slice( -50 ) ) );
	} catch ( e ) {}
}

/**
 * Product with combinations: the combination the shopper chooses sends its product-view, unless it is the one already
 * reported. PrestaShop tells which one it is in its updatedProduct event (id_product_attribute); without it, the
 * page's group[…] fields (the theme's selects, radios and colour swatches) say which attributes are chosen.
 */
export function chosenVariant( combination ) {
	var variants = cfg.variants;
	if ( ! Array.isArray( variants ) || ! variants.length ) {
		return;
	}
	var variant = null;
	if ( combination ) {
		variant = variants.find( function ( v ) { return String( v.id ).split( '-' )[ 1 ] === String( combination ); } );
	}
	if ( ! variant ) {
		var chosen = {};
		// Every select and input whose name is group[ID] (a selector with "[" in the value is not reliable)
		Array.prototype.forEach.call( document.querySelectorAll( 'select, input' ), function ( field ) {
			var id = ( /^group\[(\d+)\]$/.exec( field.name || '' ) || [] )[ 1 ];
			if ( id && field.value && ( field.type !== 'radio' || field.checked ) ) {
				chosen[ id ] = String( field.value );
			}
		} );
		variant = variants.find( function ( v ) {
			var keys = Object.keys( v.options || {} );
			return keys.length && keys.every( function ( k ) { return chosen[ k ] === String( v.options[ k ] ); } );
		} );
	}
	if ( ! variant || variant.id === state.lastVariant ) {
		return;
	}
	state.lastVariant = variant.id;
	var item = { id: String( variant.id ), quantity: 1 };
	if ( typeof variant.price === 'number' && isFinite( variant.price ) ) {
		item.price = Math.round( variant.price * 100 ) / 100;
	}
	track( { id: 'product-view', products: [ item ] } );
}

if ( Array.isArray( cfg.variants ) && cfg.variants.length ) {
	onPrestaShop( 'updatedProduct', function ( event ) {
		chosenVariant( event && event.id_product_attribute );
	} );
	document.addEventListener( 'change', function ( e ) {
		if ( current() && e.target && /^group\[/.test( e.target.name || '' ) ) {
			// After PrestaShop has refreshed the product (its own listener runs on the same change)
			window.setTimeout( function () { chosenVariant(); }, 1500 );
		}
	}, true );
}

// Cart changes made with AJAX (add to cart, the cart page, the mini cart): the store computed their events, which
// come with the visitor context. PrestaShop announces every change with its updateCart event; a theme without it is
// caught by its requests to the cart page (PerformanceObserver).
export var cartTimer = null;

export function cartChanged() {
	window.clearTimeout( cartTimer );
	cartTimer = window.setTimeout( refresh, 300 );
}

onPrestaShop( 'updateCart', cartChanged );

/** A request to the cart page or controller. */
export function isCartRequest( url ) {
	try {
		var u = new URL( url, window.location.href );
		var cart = cfg.urls && cfg.urls.cart ? new URL( cfg.urls.cart, window.location.href ).pathname : null;
		return u.host === window.location.host && ( u.searchParams.get( 'controller' ) === 'cart' || ( !! cart && u.pathname === cart ) );
	} catch ( e ) {
		return false;
	}
}

if ( window.PerformanceObserver ) {
	try {
		new window.PerformanceObserver( function ( list ) {
			var cart = list.getEntries().some( function ( entry ) {
				return entry.initiatorType !== 'navigation' && isCartRequest( entry.name || '' );
			} );
			if ( cart && current() && ! ( window.prestashop && typeof window.prestashop.on === 'function' ) ) {
				cartChanged();
			}
		} ).observe( { type: 'resource', buffered: false } );
	} catch ( e ) {}
}
