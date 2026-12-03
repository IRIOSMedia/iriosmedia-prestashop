import { addLabel, trackAd } from './ad-info.mjs';
import { auctionLanguage, cfg, onPrestaShop, selector } from './config.mjs';
import { loadLoader } from './scripts.mjs';
import { adUser } from './session.mjs';

// ---- Sponsored Products ---------------------------------------------------------------------------------------
//
// Search results (SEARCH): one auction with every ad unit, each one asking for as many ads as it has positions;
// the winners' cards are the theme's own product miniatures (front controller "cards", rendered with the theme's
// catalog/_partials/miniatures/product.tpl), placed at their positions with a "Sponsored" label and "About this ad",
// and the organic result of the same product is hidden. Live search (SEARCH_BAR): at most one ad, at the top of the
// dropdown, which lists products in Classic and Hummingbird.
// Load, viewability and click are tracked with IriosTracker (bundled in irios-loader.js). Without consent the
// ads are contextual.

export var ITEM_SELECTOR = selector( 'item', '.js-product-miniature, .product-miniature' );
export var GRID_SELECTOR = selector( 'grid', '#js-product-list .products' );
export var TITLE_SELECTOR = '.product-title, .product-miniature__title, h2, h3';
export var NOT_RESULTS_SELECTOR = 'header, footer, nav, .featured-products, .product-accessories, .modal, .irios-sponsored';
export var REVEAL_CLASS = 'irios-ads-ready';

/** Creative of a product ad: "native" (documented API); "nativee" with older loaders. */
export function nativeOf( ad ) {
	return ad ? ad.native || ad.nativee : null;
}

/** Shows the results hidden by the anti-flicker style of the search page (they show by themselves after 1.5 s). */
export function revealResults() {
	document.documentElement.classList.add( REVEAL_CLASS );
}

/** Product id of a listing item: data-id-product of the miniature (Classic and Hummingbird). */
export function productIdOf( item ) {
	var holder = item.hasAttribute( 'data-id-product' ) ? item : item.querySelector( '[data-id-product]' );
	return holder ? Number( holder.getAttribute( 'data-id-product' ) ) : 0;
}

/**
 * Cell of a listing item: the element the list holds, one per product. In Hummingbird it is the miniature itself
 * (article.product-miniature); Classic wraps each one in a column of its grid (div.js-product), and that is the cell.
 * It goes up through wrappers that hold only the item, and stops at a list (ul, ol), at the listing (the grid
 * selector) or at the given element.
 */
export function cellOf( item, stop ) {
	var cell = item;
	while ( cell.parentElement && cell.parentElement !== stop && cell.parentElement.children.length === 1 &&
		! cell.parentElement.matches( 'ul, ol, ' + GRID_SELECTOR ) ) {
		cell = cell.parentElement;
	}
	return cell;
}

/** Whether an element of the results list is a product: the item itself or the cell around it. */
export function holdsItem( el ) {
	return el.matches( ITEM_SELECTOR ) || !! el.querySelector( ITEM_SELECTOR );
}

/** Results list of the page: the container of the organic product cells (not related products, widgets…). */
export function findGrid() {
	var item = Array.prototype.find.call( document.querySelectorAll( ITEM_SELECTOR ), function ( el ) {
		return ! el.closest( NOT_RESULTS_SELECTOR ) && el.parentElement;
	} );
	return item ? cellOf( item ).parentElement : null;
}

/** Search with no results: an empty list before the "no results" notice, removed if no ads arrive. */
export function emptyResultsGrid() {
	var listing = document.getElementById( 'js-product-list' );
	var notice = listing && listing.querySelector( '.page-not-found, #content.page-not-found, section' );
	if ( ! listing || ! notice || listing.querySelector( ITEM_SELECTOR ) ) {
		return null;
	}
	var list = document.createElement( 'div' );
	list.className = 'products row irios-empty-results';
	listing.insertBefore( list, listing.firstChild );
	return list;
}

/**
 * Assigns winners to positions: each ad unit's winners, in IRIOS order, fill its positions from lowest to highest.
 * A product that already won in another ad unit is not repeated (its position goes to the organic result).
 */
export function placeWinners( units, responses ) {
	var used = {};
	var placements = [];
	units.forEach( function ( unit ) {
		var positions = unit.positions.slice().sort( function ( a, b ) { return a - b; } );
		var winners = responses
			.filter( function ( r ) {
				var creative = nativeOf( r );
				return r && Number( r.adUnitId ) === Number( unit.adUnit ) && creative && creative.product && creative.product.id;
			} )
			.sort( function ( a, b ) { return ( a.position || 0 ) - ( b.position || 0 ); } );
		var next = 0;
		winners.forEach( function ( r ) {
			var id = String( nativeOf( r ).product.id );
			if ( next >= positions.length || used[ id ] ) {
				return;
			}
			used[ id ] = true;
			placements.push( { position: positions[ next++ ], response: r } );
		} );
	} );
	return placements.sort( function ( a, b ) { return a.position - b.position; } );
}

/**
 * Sponsored Products auction for a term plus the winners' cards. Resolves to null without winners, else to
 * { placements: [{ position, response }], cards: [{ id, productId }], html } (html: the listing with the cards;
 * with layout "data", cards carry link, title, image and priceHtml instead).
 */
export function requestAds( units, pageType, term, layout ) {
	units = ( units || [] ).filter( function ( u ) {
		return u && u.adUnit && u.auth && u.positions && u.positions.length;
	} );
	// Same language as every other auction; irios-loader.js rejects a product auction without a valid one
	var language = auctionLanguage();
	if ( ! units.length || ! term || ! language || ! cfg.urls || ! cfg.urls.cards ) {
		return Promise.resolve( null );
	}
	return loadLoader()
		.then( function () {
			var loader = new window.IriosLoader( Object.assign( adUser( pageType ), {
				pageType: pageType,
				searchQuery: String( term ).slice( 0, 255 ),
				language: language,
				adUnits: units.map( function ( u ) {
					return { id: u.adUnit, auth: u.auth, type: 'product', maxAds: u.positions.length };
				} ),
			} ) );
			if ( typeof loader.getAds === 'function' ) {
				return Promise.all( units.map( function ( u ) { return loader.getAds( u.adUnit ); } ) )
					.then( function ( lists ) { return [].concat.apply( [], lists ); } );
			}
			return loader.adResponsesPromise; // loaders older than getAds(): all responses at once
		} )
		.then( function ( responses ) {
			var placements = placeWinners( units, responses || [] );
			if ( ! placements.length ) {
				return null;
			}
			var ids = placements.map( function ( p ) { return String( nativeOf( p.response ).product.id ); } );
			var url = cfg.urls.cards + ( cfg.urls.cards.indexOf( '?' ) === -1 ? '?' : '&' ) + 'ids=' +
				encodeURIComponent( ids.join( ',' ) ) + ( layout ? '&layout=' + layout : '' ) +
				// The cards' add to cart, wishlist and compare go back to this page
				'&return=' + encodeURIComponent( window.location.href );
			return window.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
				.then( function ( r ) { return r.ok ? r.json() : { cards: [] }; } )
				.catch( function () { return { cards: [] }; } )
				.then( function ( body ) {
					var cards = ( body && body.cards ) || [];
					return cards.length ? { placements: placements, cards: cards, html: body.html || '' } : null;
				} );
		} );
}

/**
 * Places the ad at its position (1 = first) counting only the container's visible elements; if there are fewer,
 * at the end. Ads are placed from lowest to highest position, so each one counts the previous ones.
 */
export function placeAt( container, item, position ) {
	var visible = Array.prototype.filter.call( container.children, function ( el ) {
		return el.style.display !== 'none' && ! el.hidden && [ 'SCRIPT', 'STYLE', 'TEMPLATE' ].indexOf( el.tagName ) === -1;
	} );
	var before = visible[ position - 1 ];
	if ( before ) {
		container.insertBefore( item, before );
	} else {
		container.appendChild( item );
	}
}

/**
 * Inserts the cards of the listing (html) into the results list: each one at its position, after hiding the
 * organic result of the same product. The theme's add to cart and quick view work on them: PrestaShop listens on the
 * document.
 */
export function insertCards( grid, result ) {
	var holder = document.createElement( 'div' );
	holder.innerHTML = result.html;
	var items = Array.prototype.filter.call( holder.querySelectorAll( ITEM_SELECTOR ), function ( el ) {
		return ! el.parentElement.closest( ITEM_SELECTOR );
	} );
	var byProduct = {};
	items.forEach( function ( el ) {
		byProduct[ productIdOf( el ) ] = cellOf( el, holder ); // in Classic, the miniature with its column
	} );
	var cardOf = {};
	result.cards.forEach( function ( c ) {
		cardOf[ String( c.id ) ] = c;
	} );
	var placed = [];
	result.placements.forEach( function ( p ) {
		var card = cardOf[ String( nativeOf( p.response ).product.id ) ];
		var source = card && byProduct[ Number( card.productId ) ];
		if ( ! source ) {
			return; // not visible in the store: neither shown nor tracked
		}
		Array.prototype.forEach.call( grid.children, function ( el ) {
			if ( ! el.classList.contains( 'irios-sponsored' ) && holdsItem( el ) && productIdOf( el ) === Number( card.productId ) ) {
				el.style.display = 'none';
			}
		} );
		var item = source.cloneNode( true );
		item.classList.add( 'irios-sponsored' );
		placed.push( { item: item, placement: p } );
	} );
	placed.forEach( function ( entry ) {
		placeAt( grid, entry.item, entry.placement.position );
		addLabel( entry.item, entry.placement.response );
		trackAd( entry.item, entry.placement.response, 'SEARCH' );
	} );
	return placed.length;
}

export var search = { result: null };

/** The first page of the results (Sponsored Products are not repeated on the next pages). */
export function firstPage() {
	var page = /[?&]page=(\d+)/.exec( window.location.search );
	return ! page || Number( page[ 1 ] ) <= 1;
}

export function renderSearchAds() {
	var page = cfg.page || {};
	var sponsored = cfg.sponsored;
	if ( page.pageType !== 'SEARCH' || ! sponsored || ! page.searchQuery || ! firstPage() ) {
		revealResults();
		return;
	}
	var grid = findGrid() || emptyResultsGrid();
	if ( ! grid || grid.getAttribute( 'data-irios-ads' ) ) {
		revealResults();
		return;
	}
	grid.setAttribute( 'data-irios-ads', '1' );
	requestAds( sponsored.units, 'SEARCH', page.searchQuery )
		.then( function ( result ) {
			search.result = result;
			var shown = result ? insertCards( grid, result ) : 0;
			if ( ! shown && grid.classList.contains( 'irios-empty-results' ) ) {
				grid.remove(); // no sponsored products for a search with no results
			}
		} )
		.catch( function () {} )
		.then( revealResults );
}

/**
 * Filters and sorting (ps_facetedsearch) redraw the listing: the same ads go back to their positions, without a new
 * auction, while the shopper stays on the first page.
 */
export function restoreSearchAds() {
	var result = search.result;
	if ( ! result || ! firstPage() ) {
		return;
	}
	var grid = findGrid();
	if ( grid && ! grid.getAttribute( 'data-irios-ads' ) ) {
		grid.setAttribute( 'data-irios-ads', '1' );
		insertCards( grid, result );
	}
}

onPrestaShop( 'updateProductList', function () {
	window.setTimeout( restoreSearchAds, 0 );
} );
