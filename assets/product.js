/* global lafuLanternProduct, wp */
/**
 * Lantern tab on the product edit screen: Sync now, shipping options, change supplier.
 */
( function () {
	'use strict';

	var box = document.querySelector( '.lafu-ln-pt' );
	if ( ! box || typeof lafuLanternProduct === 'undefined' ) {
		return;
	}
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var cfg = lafuLanternProduct;
	var productId = Number( box.getAttribute( 'data-product' ) );

	function post( action, body ) {
		return fetch( cfg.rest + '/' + action, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( body ),
		} )
			.then( function ( r ) {
				return r.json();
			} )
			.catch( function () {
				return { ok: false, message: __( 'No connection. Try again.', 'lafu-lantern' ) };
			} );
	}

	function money( value, currency ) {
		try {
			return new Intl.NumberFormat( cfg.locale, { style: 'currency', currency: currency || cfg.currency } ).format( value );
		} catch ( e ) {
			return value + ' ' + ( currency || cfg.currency );
		}
	}

	function el( tag, attrs, text ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		if ( text !== undefined ) {
			n.textContent = text;
		}
		return n;
	}

	var RESULTS = {
		changed: __( 'Synced: prices or stock changed. Reloading…', 'lafu-lantern' ),
		same: __( 'Synced: nothing changed on AliExpress.', 'lafu-lantern' ),
		gone: __( 'AliExpress no longer sells this product. It is now out of stock.', 'lafu-lantern' ),
		quota: __( 'Your Lantern plan has no calls left this month.', 'lafu-lantern' ),
		error: __( 'Sync failed. See the log on the Lantern page.', 'lafu-lantern' ),
	};

	// Sync now.
	var syncBtn = box.querySelector( '[data-lafu-ln-pt-sync]' );
	if ( syncBtn ) {
		var syncStatus = syncBtn.parentNode.querySelector( '.lafu-ln-pt__status' );
		syncBtn.addEventListener( 'click', function () {
			syncBtn.disabled = true;
			syncStatus.textContent = __( 'Syncing with AliExpress…', 'lafu-lantern' );
			post( 'sync', { productId: productId } ).then( function ( r ) {
				syncBtn.disabled = false;
				if ( ! r.ok ) {
					syncStatus.textContent = r.message || RESULTS.error;
					return;
				}
				syncStatus.textContent = RESULTS[ r.result ] || RESULTS.same;
				var last = box.querySelector( '[data-lafu-ln-pt-last]' );
				if ( last ) {
					last.textContent = __( 'just now', 'lafu-lantern' );
				}
				if ( r.result === 'changed' || r.result === 'gone' ) {
					window.setTimeout( function () {
						window.location.reload();
					}, 900 );
				}
			} );
		} );
	}

	// Keep my prices = every variant lock; unlocking one variant clears it.
	var all = box.querySelector( 'input[name="lafu_ln_keep_price"]' );
	var locks = Array.prototype.slice.call( box.querySelectorAll( 'input[name^="lafu_ln_lock["]' ) );
	if ( all ) {
		all.addEventListener( 'change', function () {
			locks.forEach( function ( l ) {
				l.checked = all.checked;
			} );
		} );
		locks.forEach( function ( l ) {
			l.addEventListener( 'change', function () {
				all.checked = locks.every( function ( x ) {
					return x.checked;
				} );
			} );
		} );
	}

	// Shipping options.
	var shipBtn = box.querySelector( '[data-lafu-ln-pt-ship]' );
	var shipList = box.querySelector( '[data-lafu-ln-pt-ship-list]' );
	var shipInput = box.querySelector( '[data-lafu-ln-pt-ship-input]' );
	if ( shipBtn && shipList && shipInput ) {
		shipBtn.addEventListener( 'click', function () {
			shipBtn.disabled = true;
			shipList.innerHTML = '';
			shipList.appendChild( el( 'p', { role: 'status' }, __( 'Asking AliExpress…', 'lafu-lantern' ) ) );
			post( 'product-ship', { productId: productId } ).then( function ( r ) {
				shipBtn.disabled = false;
				shipList.innerHTML = '';
				if ( ! r.ok || ! r.options || ! r.options.length ) {
					shipList.appendChild( el( 'p', { class: 'lafu-ln-pt__err', role: 'alert' }, r.message || __( 'AliExpress has no shipping to your country for this product.', 'lafu-lantern' ) ) );
					return;
				}
				var fs = el( 'fieldset', { class: 'lafu-ln-pt__ships' } );
				fs.appendChild( el( 'legend', { class: 'screen-reader-text' }, __( 'Shipping method', 'lafu-lantern' ) ) );
				r.options.forEach( function ( op ) {
					var row = el( 'label', { class: 'lafu-ln-pt__ship' } );
					var radio = el( 'input', { type: 'radio', name: 'lafu_ln_ship_pick', value: op.code } );
					radio.checked = op.code === r.current;
					radio.addEventListener( 'change', function () {
						shipInput.value = JSON.stringify( { code: op.code, fee: op.free ? 0 : op.fee, minDays: op.minDays || 0, maxDays: op.maxDays || 0 } );
					} );
					row.appendChild( radio );
					row.appendChild( el( 'strong', {}, op.name ) );
					row.appendChild( el( 'span', {}, op.free ? __( 'free', 'lafu-lantern' ) : money( op.fee, op.currency ) ) );
					row.appendChild( el( 'span', {}, op.maxDays ? sprintf( /* translators: 1: fewest days, 2: most days */ __( '%1$d–%2$d days', 'lafu-lantern' ), op.minDays, op.maxDays ) : '' ) );
					row.appendChild( el( 'span', { class: 'lafu-ln-pt__muted' }, op.tracking ? __( 'tracked', 'lafu-lantern' ) : __( 'no tracking', 'lafu-lantern' ) ) );
					fs.appendChild( row );
				} );
				shipList.appendChild( fs );
				shipList.appendChild( el( 'p', { class: 'lafu-ln-pt__note' }, __( 'Pick one and press Update. Orders use it, and the shipping cost goes into the price at the next sync when Pricing adds shipping.', 'lafu-lantern' ) ) );
			} );
		} );
	}

	// Link / change supplier.
	var relinkBtn = box.querySelector( '[data-lafu-ln-pt-relink]' );
	if ( relinkBtn ) {
		var url = box.querySelector( '[data-lafu-ln-pt-url]' );
		var relinkStatus = box.querySelector( '[data-lafu-ln-pt-relink-status]' );
		relinkBtn.addEventListener( 'click', function () {
			if ( ! url.value.trim() ) {
				url.focus();
				return;
			}
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( __( 'Link this product to the new AliExpress product? Your title, description and images stay. Prices and stock follow the new product from now on.', 'lafu-lantern' ) ) ) {
				return;
			}
			relinkBtn.disabled = true;
			relinkStatus.textContent = __( 'Linking…', 'lafu-lantern' );
			post( 'relink', { productId: productId, url: url.value.trim() } ).then( function ( r ) {
				relinkBtn.disabled = false;
				relinkStatus.textContent = r.ok ? r.message : r.message || __( 'Linking failed.', 'lafu-lantern' );
				if ( r.ok ) {
					window.setTimeout( function () {
						window.location.reload();
					}, 1500 );
				}
			} );
		} );
	}
}() );
