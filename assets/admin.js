/* LAFU Lantern admin: dialogs, finder and import preview, products, orders, order box, migration. */
( function () {
	'use strict';

	var cfg = window.lafuLantern || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	var __ = i18n ? i18n.__ : function ( s ) {
		return s;
	};
	var _n = i18n ? i18n._n : function ( s, p, n ) {
		return n === 1 ? s : p;
	};
	var sprintf = i18n ? i18n.sprintf : function ( s ) {
		return s;
	};

	function post( path, body ) {
		return fetch( cfg.rest + '/' + path + '?_locale=user', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( body || {} ),
		} )
			.then( function ( r ) {
				return r.json();
			} )
			.catch( function () {
				return { ok: false, message: __( 'The request failed. Check your connection and try again.', 'lafu-lantern' ) };
			} );
	}

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( attrs[ k ] === false || attrs[ k ] === null || attrs[ k ] === undefined ) {
				return;
			}
			node.setAttribute( k, attrs[ k ] === true ? '' : attrs[ k ] );
		} );
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		return node;
	}

	function money( n, currency ) {
		try {
			return new Intl.NumberFormat( cfg.locale || document.documentElement.lang || 'en', { style: 'currency', currency: currency || cfg.currency || 'EUR' } ).format( n );
		} catch ( e ) {
			return Number( n ).toFixed( 2 ) + ' ' + ( currency || '' );
		}
	}

	function setStatus( node, text ) {
		if ( node ) {
			node.textContent = text || '';
		}
	}

	/* ---------- Dialogs and confirmations ---------- */
	function dialog( name ) {
		return document.querySelector( '[data-lafu-ln-dialog="' + name + '"]' );
	}

	function openDialog( name ) {
		var d = dialog( name );
		if ( d && typeof d.showModal === 'function' ) {
			d.showModal();
			var first = d.querySelector( 'input:not([type=hidden]), select, textarea, button:not(.lafu-ln-modal__close)' );
			if ( first ) {
				first.focus();
			}
		}
		return d;
	}

	document.addEventListener( 'click', function ( e ) {
		var open = e.target.closest( '[data-lafu-ln-open]' );
		if ( open ) {
			e.preventDefault();
			openDialog( open.getAttribute( 'data-lafu-ln-open' ) );
			return;
		}
		var close = e.target.closest( '[data-lafu-ln-close]' );
		if ( close ) {
			var d = close.closest( 'dialog' );
			if ( d ) {
				d.close();
			}
			return;
		}
		if ( e.target.tagName === 'DIALOG' && e.target.hasAttribute( 'data-lafu-ln-dialog' ) ) {
			e.target.close();
		}
		var confirmBtn = e.target.closest( '[data-lafu-ln-confirm]' );
		// eslint-disable-next-line no-alert -- removing a licence or a connection needs an explicit yes.
		if ( confirmBtn && ! window.confirm( confirmBtn.getAttribute( 'data-lafu-ln-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* ---------- Dialog opened on load, copy button ---------- */
	document.querySelectorAll( '[data-lafu-ln-autoopen]' ).forEach( function ( d ) {
		if ( typeof d.showModal === 'function' ) {
			d.showModal();
		}
	} );
	document.querySelectorAll( '[data-lafu-ln-copy]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var d = b.closest( 'dialog' );
			var src = d ? d.querySelector( '[data-lafu-ln-copysrc]' ) : null;
			var note = d ? d.querySelector( '[data-lafu-ln-copied]' ) : null;
			if ( ! src ) {
				return;
			}
			var done = function () {
				setStatus( note, __( 'Copied.', 'lafu-lantern' ) );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( src.value ).then( done, function () {
					src.select();
				} );
			} else {
				src.select();
			}
		} );
	} );

	/* ---------- Product cards (finder) ---------- */
	function card( item, opts ) {
		var li = el( 'li', { class: 'lafu-ln-card' } );
		var pick = el( 'input', { type: 'checkbox', class: 'lafu-ln-card__pick', 'aria-label': sprintf( /* translators: %s: product title */ __( 'Select %s', 'lafu-lantern' ), item.title ) } );
		if ( item.imported ) {
			pick.disabled = true;
		}
		pick.addEventListener( 'change', function () {
			opts.onPick( item, pick.checked );
		} );
		var media = el( 'div', { class: 'lafu-ln-card__media' } );
		media.appendChild( el( 'img', { src: item.image, alt: '', loading: 'lazy', width: '240', height: '240' } ) );
		if ( item.imported ) {
			media.appendChild( el( 'span', { class: 'lafu-ln-ribbon lafu-ln-ribbon--done' }, __( 'In your shop', 'lafu-lantern' ) ) );
		} else if ( item.regularPrice > item.price ) {
			media.appendChild( el( 'span', { class: 'lafu-ln-ribbon' }, '-' + Math.round( ( 1 - item.price / item.regularPrice ) * 100 ) + ' %' ) );
		}
		var body = el( 'div', { class: 'lafu-ln-card__body' } );
		var title = el( 'button', { type: 'button', class: 'lafu-ln-card__title' }, item.title );
		title.addEventListener( 'click', function () {
			preview( item.id );
		} );
		body.appendChild( title );
		var prices = el( 'p', { class: 'lafu-ln-card__prices' } );
		prices.appendChild( el( 'span', { class: 'lafu-ln-card__cost' }, sprintf( /* translators: %s: AliExpress price */ __( 'Cost %s', 'lafu-lantern' ), money( item.price, item.currency ) ) ) );
		prices.appendChild( el( 'strong', { class: 'lafu-ln-card__shop' }, money( item.shopPrice, cfg.currency ) ) );
		body.appendChild( prices );
		var meta = [];
		if ( item.orders ) {
			meta.push( sprintf( /* translators: %s: number of orders */ __( '%s sold', 'lafu-lantern' ), Number( item.orders ).toLocaleString( cfg.locale ) ) );
		}
		if ( item.rating ) {
			meta.push( '★ ' + item.rating );
		}
		body.appendChild( el( 'p', { class: 'lafu-ln-card__meta' }, meta.join( ' · ' ) ) );
		if ( item.store && ( item.store.id || item.store.name ) ) {
			var storeBtn = el( 'button', { type: 'button', class: 'lafu-ln-card__store', title: __( 'All products of this store', 'lafu-lantern' ) }, item.store.name || item.store.id );
			storeBtn.addEventListener( 'click', function () {
				document.dispatchEvent( new CustomEvent( 'lafu-ln-open-store', { detail: item.store } ) );
			} );
			body.appendChild( storeBtn );
		}
		var actions = el( 'div', { class: 'lafu-ln-card__actions' } );
		if ( item.imported ) {
			actions.appendChild( el( 'a', { class: 'lafu-ln-btn lafu-ln-btn--ghost lafu-ln-btn--small', href: item.imported.edit }, __( 'Open', 'lafu-lantern' ) ) );
		} else {
			var pv = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--small' }, __( 'Preview & import', 'lafu-lantern' ) );
			pv.addEventListener( 'click', function () {
				preview( item.id );
			} );
			actions.appendChild( pv );
		}
		actions.appendChild( el( 'a', { class: 'lafu-ln-link', href: item.url, target: '_blank', rel: 'noopener noreferrer' }, __( 'AliExpress', 'lafu-lantern' ) ) );
		body.appendChild( actions );
		li.appendChild( pick );
		li.appendChild( media );
		li.appendChild( body );
		li.lafuItem = item;
		return li;
	}

	/* ---------- Import preview ---------- */
	var previewBox = document.querySelector( '[data-lafu-ln-preview]' );
	var previewDone = null;

	function preview( id, onDone ) {
		var d = openDialog( 'preview' );
		if ( ! d || ! previewBox ) {
			return;
		}
		previewDone = onDone || null;
		previewBox.innerHTML = '';
		previewBox.appendChild( el( 'p', { class: 'lafu-ln-muted', role: 'status' }, __( 'Loading from AliExpress…', 'lafu-lantern' ) ) );
		post( 'preview', { id: id } ).then( function ( r ) {
			previewBox.innerHTML = '';
			if ( ! r.ok ) {
				previewBox.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, r.message || __( 'AliExpress did not answer.', 'lafu-lantern' ) ) );
				return;
			}
			renderPreview( r );
		} );
	}

	function renderPreview( r ) {
		var p = r.product;
		var wrap = el( 'div', { class: 'lafu-ln-pv' } );

		/* Gallery: pick the main image, drop the ones you do not want. */
		var imgs = p.images.slice();
		var gallery = el( 'div', { class: 'lafu-ln-pv__gallery' } );
		var main = el( 'img', { src: imgs[ 0 ] || '', alt: '', class: 'lafu-ln-pv__main', width: '420', height: '420' } );
		gallery.appendChild( main );
		var thumbs = el( 'ul', { class: 'lafu-ln-pv__thumbs', 'aria-label': __( 'Images to import', 'lafu-lantern' ) } );
		gallery.appendChild( thumbs );
		function drawThumbs() {
			thumbs.innerHTML = '';
			main.src = imgs[ 0 ] || '';
			imgs.forEach( function ( src, i ) {
				var li = el( 'li', { class: 'lafu-ln-pv__thumb' + ( i === 0 ? ' is-active' : '' ) } );
				var pick = el( 'button', { type: 'button', class: 'lafu-ln-pv__pick', 'aria-label': i === 0 ? __( 'Main image', 'lafu-lantern' ) : __( 'Use as main image', 'lafu-lantern' ), 'aria-pressed': i === 0 ? 'true' : 'false' } );
				pick.appendChild( el( 'img', { src: src, alt: '', loading: 'lazy', width: '64', height: '64' } ) );
				pick.addEventListener( 'click', function () {
					imgs.splice( i, 1 );
					imgs.unshift( src );
					drawThumbs();
				} );
				li.appendChild( pick );
				if ( imgs.length > 1 ) {
					var drop = el( 'button', { type: 'button', class: 'lafu-ln-pv__drop', 'aria-label': __( 'Remove image', 'lafu-lantern' ) }, '×' );
					drop.addEventListener( 'click', function () {
						imgs.splice( i, 1 );
						drawThumbs();
					} );
					li.appendChild( drop );
				}
				thumbs.appendChild( li );
			} );
		}
		drawThumbs();
		var facts = el( 'p', { class: 'lafu-ln-muted' } );
		var bits = [];
		if ( p.store && p.store.name ) {
			bits.push( p.store.name );
		}
		if ( p.orders ) {
			bits.push( sprintf( /* translators: %s: number of orders */ __( '%s sold', 'lafu-lantern' ), Number( p.orders ).toLocaleString( cfg.locale ) ) );
		}
		if ( p.brand ) {
			bits.push( p.brand );
		}
		facts.textContent = bits.join( ' · ' );
		if ( p.store && p.store.id ) {
			var allStore = el( 'button', { type: 'button', class: 'lafu-ln-link' }, sprintf( /* translators: %s: store name */ __( 'All products of %s', 'lafu-lantern' ), p.store.name || p.store.id ) );
			allStore.addEventListener( 'click', function () {
				var d = allStore.closest( 'dialog' );
				if ( d ) {
					d.close();
				}
				document.dispatchEvent( new CustomEvent( 'lafu-ln-open-store', { detail: p.store } ) );
			} );
			facts.appendChild( document.createTextNode( ' · ' ) );
			facts.appendChild( allStore );
		}
		gallery.appendChild( facts );
		gallery.appendChild( el( 'a', { href: p.url, target: '_blank', rel: 'noopener noreferrer', class: 'lafu-ln-link' }, __( 'Open on AliExpress', 'lafu-lantern' ) ) );

		var form = el( 'form', { class: 'lafu-ln-form lafu-ln-pv__form' } );
		var scroll = el( 'div', { class: 'lafu-ln-pv__fields' } );
		form.appendChild( scroll );
		if ( p.blocked ) {
			scroll.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, p.blocked ) );
		}
		if ( r.noDelivery ) {
			scroll.appendChild( el( 'p', { class: 'lafu-ln-pv__warn', role: 'alert' }, r.shippingNote || __( 'AliExpress has no shipping to your country for this product.', 'lafu-lantern' ) ) );
		}
		if ( p.imported ) {
			var done = el( 'p', { class: 'lafu-ln-pv__done' }, __( 'This product is already in your shop.', 'lafu-lantern' ) + ' ' );
			done.appendChild( el( 'a', { href: p.imported.edit }, __( 'Open it', 'lafu-lantern' ) ) );
			scroll.appendChild( done );
		}
		var tl = el( 'label', { class: 'lafu-ln-field' } );
		tl.appendChild( el( 'span', {}, __( 'Title in your shop', 'lafu-lantern' ) ) );
		var titleIn = el( 'input', { type: 'text', name: 'title', maxlength: '200', value: p.title } );
		tl.appendChild( titleIn );
		scroll.appendChild( tl );

		var row = el( 'div', { class: 'lafu-ln-row' } );
		var cl = el( 'label', { class: 'lafu-ln-field' } );
		cl.appendChild( el( 'span', {}, __( 'Category', 'lafu-lantern' ) ) );
		var tpl = document.querySelector( '[data-lafu-ln-catoptions]' );
		var cat = tpl ? tpl.content.querySelector( 'select' ).cloneNode( true ) : el( 'select' );
		cat.id = 'lafu-ln-pv-cat';
		cat.value = String( r.category || 0 );
		cl.appendChild( cat );
		row.appendChild( cl );
		var seg = el( 'fieldset', { class: 'lafu-ln-segment' } );
		seg.appendChild( el( 'legend', {}, __( 'Import as', 'lafu-lantern' ) ) );
		[ [ 'draft', __( 'Draft', 'lafu-lantern' ) ], [ 'publish', __( 'Published', 'lafu-lantern' ) ] ].forEach( function ( o ) {
			if ( o[ 0 ] === 'publish' && ! cfg.canPub ) {
				return;
			}
			var l = el( 'label' );
			var input = el( 'input', { type: 'radio', name: 'status', value: o[ 0 ] } );
			input.checked = ( r.noDelivery ? 'draft' : r.status || 'draft' ) === o[ 0 ];
			l.appendChild( input );
			l.appendChild( el( 'span', {}, o[ 1 ] ) );
			seg.appendChild( l );
		} );
		row.appendChild( seg );
		scroll.appendChild( row );

		/* Variants: pick, rename (one option products) and set your own price. */
		var optionNames = ( p.attributes || [] ).map( function ( a ) {
			return a.name;
		} );
		var renames = {};
		var prices = {};
		var table = el( 'table', { class: 'lafu-ln-table lafu-ln-pv__variants' } );
		table.appendChild( el( 'caption', {}, sprintf( /* translators: %d: number of variants */ _n( '%d variant', '%d variants', p.variants.length, 'lafu-lantern' ), p.variants.length ) ) );
		var thead = el( 'thead' );
		var hr = el( 'tr' );
		var allBox = el( 'input', { type: 'checkbox', 'aria-label': __( 'Select all variants', 'lafu-lantern' ) } );
		allBox.checked = true;
		var th0 = el( 'th', { scope: 'col' } );
		th0.appendChild( allBox );
		hr.appendChild( th0 );
		[ __( 'Variant', 'lafu-lantern' ), __( 'Stock', 'lafu-lantern' ), __( 'Cost', 'lafu-lantern' ), __( 'Your price', 'lafu-lantern' ) ].forEach( function ( h, i ) {
			hr.appendChild( el( 'th', { scope: 'col', class: i > 1 ? 'num' : '' }, h ) );
		} );
		thead.appendChild( hr );
		table.appendChild( thead );
		var tbody = el( 'tbody' );
		p.variants.forEach( function ( v ) {
			var blocked = v.shipsOk === false;
			var tr = el( 'tr', { class: blocked ? 'is-off' : '' } );
			var box = el( 'input', { type: 'checkbox', name: 'skus', value: v.skuId, 'aria-label': __( 'Import this variant', 'lafu-lantern' ) } );
			box.checked = v.stock > 0 && ! blocked;
			box.disabled = blocked;
			var td0 = el( 'td' );
			td0.appendChild( box );
			tr.appendChild( td0 );
			var keys = Object.keys( v.options );
			var name = keys.map( function ( k ) {
				return v.options[ k ];
			} ).join( ' / ' ) || __( 'Standard', 'lafu-lantern' );
			var tdName = el( 'td' );
			if ( keys.length === 1 && optionNames.length === 1 && ! blocked ) {
				var attr = keys[ 0 ];
				var old = v.options[ attr ];
				var nameIn = el( 'input', { type: 'text', class: 'lafu-ln-pv__inline', value: old, maxlength: '80', 'aria-label': __( 'Variant name in your shop', 'lafu-lantern' ) } );
				nameIn.addEventListener( 'input', function () {
					renames[ attr ] = renames[ attr ] || {};
					renames[ attr ][ old ] = nameIn.value;
				} );
				tdName.appendChild( nameIn );
			} else {
				tdName.appendChild( document.createTextNode( name ) );
			}
			if ( v.shipsFrom && v.shipsFrom !== 'CN' ) {
				tdName.appendChild( el( 'span', { class: 'lafu-ln-pill ' + ( blocked ? 'lafu-ln-pill--off' : 'lafu-ln-pill--eu' ) }, blocked ? sprintf( /* translators: %s: country code */ __( 'from %s, not for your shop', 'lafu-lantern' ), v.shipsFrom ) : sprintf( /* translators: %s: country code */ __( 'from %s', 'lafu-lantern' ), v.shipsFrom ) ) );
			}
			tr.appendChild( tdName );
			tr.appendChild( el( 'td', { class: v.stock > 0 ? 'lafu-ln-stock' : 'lafu-ln-stock is-out' }, v.stock > 0 ? String( v.stock ) : __( 'Out', 'lafu-lantern' ) ) );
			tr.appendChild( el( 'td', { class: 'num' }, money( v.landed, cfg.currency ) ) );
			var shop = el( 'td', { class: 'num' } );
			var priceIn = el( 'input', { type: 'number', min: '0', step: '0.01', class: 'lafu-ln-pv__price', value: Number( v.shop ).toFixed( 2 ), 'aria-label': __( 'Your price', 'lafu-lantern' ), disabled: blocked } );
			priceIn.addEventListener( 'input', function () {
				var n = parseFloat( priceIn.value );
				if ( n > 0 && Math.abs( n - v.shop ) > 0.004 ) {
					prices[ v.skuId ] = n;
				} else {
					delete prices[ v.skuId ];
				}
			} );
			shop.appendChild( priceIn );
			tr.appendChild( shop );
			tbody.appendChild( tr );
		} );
		table.appendChild( tbody );
		allBox.addEventListener( 'change', function () {
			tbody.querySelectorAll( 'input[name=skus]:not([disabled])' ).forEach( function ( b ) {
				b.checked = allBox.checked;
			} );
		} );
		var tableWrap = el( 'div', { class: 'lafu-ln-scroll' } );
		tableWrap.appendChild( table );
		scroll.appendChild( tableWrap );
		scroll.appendChild( el( 'p', { class: 'lafu-ln-muted lafu-ln-pv__hint' }, __( 'Cost includes the cheapest shipping and customs duty when those are on in Pricing. A price you type here is locked: sync never changes it.', 'lafu-lantern' ) ) );

		if ( r.shipping.length ) {
			var shipDet = el( 'details', { class: 'lafu-ln-pv__more' } );
			var first = r.shipping[ 0 ];
			var firstDays = first.maxDays ? sprintf( /* translators: 1: fewest days, 2: most days */ __( '%1$d–%2$d days', 'lafu-lantern' ), first.minDays, first.maxDays ) : '';
			shipDet.appendChild( el( 'summary', {}, sprintf( /* translators: %s: cheapest shipping option */ __( 'Shipping: %s', 'lafu-lantern' ), [ first.name, first.free ? __( 'free', 'lafu-lantern' ) : money( first.fee, first.currency ), firstDays ].filter( Boolean ).join( ' · ' ) ) ) );
			var ul = el( 'ul', { class: 'lafu-ln-pv__ship' } );
			r.shipping.slice( 0, 5 ).forEach( function ( o ) {
				var days = o.maxDays ? sprintf( /* translators: 1: fewest days, 2: most days */ __( '%1$d–%2$d days', 'lafu-lantern' ), o.minDays, o.maxDays ) : '';
				ul.appendChild( el( 'li', {}, [ o.name, o.free ? __( 'free', 'lafu-lantern' ) : money( o.fee, o.currency ), days, o.tracking ? __( 'tracked', 'lafu-lantern' ) : __( 'no tracking', 'lafu-lantern' ) ].filter( Boolean ).join( ' · ' ) ) );
			} );
			shipDet.appendChild( ul );
			scroll.appendChild( shipDet );
		}

		/* Specifications: edit or remove rows. */
		var specs = ( p.specs || [] ).map( function ( s ) {
			return { name: s.name, value: s.value };
		} );
		var specsEdited = false;
		if ( specs.length ) {
			var det = el( 'details', { class: 'lafu-ln-pv__more' } );
			det.appendChild( el( 'summary', {}, sprintf( /* translators: %d: number of rows */ __( 'Specifications (%d)', 'lafu-lantern' ), specs.length ) ) );
			var list = el( 'div', { class: 'lafu-ln-pv__specs' } );
			var drawSpecs = function () {
				list.innerHTML = '';
				specs.forEach( function ( s, i ) {
					var rowS = el( 'div', { class: 'lafu-ln-pv__spec' } );
					var n = el( 'input', { type: 'text', value: s.name, maxlength: '80', 'aria-label': __( 'Name', 'lafu-lantern' ) } );
					var v = el( 'input', { type: 'text', value: s.value, maxlength: '200', 'aria-label': __( 'Value', 'lafu-lantern' ) } );
					n.addEventListener( 'input', function () {
						s.name = n.value;
						specsEdited = true;
					} );
					v.addEventListener( 'input', function () {
						s.value = v.value;
						specsEdited = true;
					} );
					var x = el( 'button', { type: 'button', class: 'lafu-ln-pv__drop', 'aria-label': __( 'Remove row', 'lafu-lantern' ) }, '×' );
					x.addEventListener( 'click', function () {
						specs.splice( i, 1 );
						specsEdited = true;
						drawSpecs();
					} );
					rowS.appendChild( n );
					rowS.appendChild( v );
					rowS.appendChild( x );
					list.appendChild( rowS );
				} );
			};
			drawSpecs();
			det.appendChild( list );
			scroll.appendChild( det );
		}

		/* One button: its label follows Draft / Published; publishing asks once more. */
		var status = el( 'p', { role: 'status', 'aria-live': 'polite', class: 'lafu-ln-pv__status' } );
		var actions = el( 'div', { class: 'lafu-ln-actions lafu-ln-pv__actions' } );
		var go = el( 'button', { type: 'submit', class: 'lafu-ln-btn' } );
		var armed = false;
		function wantPublish() {
			var c = form.querySelector( 'input[name=status]:checked' );
			return !! c && c.value === 'publish';
		}
		function label() {
			armed = false;
			go.textContent = wantPublish() ? __( 'Import and publish', 'lafu-lantern' ) : __( 'Import as draft', 'lafu-lantern' );
			setStatus( status, '' );
		}
		seg.addEventListener( 'change', label );
		label();
		if ( p.blocked || p.imported ) {
			go.disabled = true;
		}
		actions.appendChild( go );
		actions.appendChild( el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost', 'data-lafu-ln-close': '' }, __( 'Cancel', 'lafu-lantern' ) ) );
		actions.appendChild( status );
		form.appendChild( actions );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var skus = Array.prototype.slice.call( form.querySelectorAll( 'input[name=skus]:checked' ) ).map( function ( b ) {
				return b.value;
			} );
			if ( ! skus.length ) {
				setStatus( status, __( 'Pick at least one variant.', 'lafu-lantern' ) );
				return;
			}
			if ( wantPublish() && ! armed ) {
				armed = true;
				go.textContent = __( 'Yes, publish now', 'lafu-lantern' );
				setStatus( status, r.noDelivery ? __( 'This seller does not deliver to your customers. Publish anyway?', 'lafu-lantern' ) : __( 'It goes live in your shop right away. Click again to confirm.', 'lafu-lantern' ) );
				return;
			}
			go.disabled = true;
			setStatus( status, __( 'Importing… images take a moment.', 'lafu-lantern' ) );
			var body = {
				id: p.id,
				title: titleIn.value,
				status: wantPublish() ? 'publish' : 'draft',
				categories: Number( cat.value ) > 0 ? [ Number( cat.value ) ] : [],
				skus: skus,
				images: imgs,
				prices: prices,
				rename: renames,
			};
			if ( specsEdited ) {
				body.specs = specs.filter( function ( s ) {
					return s.name.trim() && s.value.trim();
				} );
			}
			post( 'import', body ).then( function ( res ) {
				if ( ! res.ok ) {
					go.disabled = false;
					label();
					setStatus( status, res.message || __( 'Import failed.', 'lafu-lantern' ) );
					return;
				}
				status.textContent = ( body.status === 'publish' ? __( 'Imported and published.', 'lafu-lantern' ) : __( 'Imported as a draft.', 'lafu-lantern' ) ) + ' ';
				status.appendChild( el( 'a', { href: res.editUrl }, __( 'Edit in WooCommerce', 'lafu-lantern' ) ) );
				if ( previewDone ) {
					previewDone( res );
				}
				document.dispatchEvent( new CustomEvent( 'lafu-ln-imported', { detail: { id: p.id, edit: res.editUrl } } ) );
			} );
		} );

		wrap.appendChild( gallery );
		wrap.appendChild( form );
		previewBox.appendChild( wrap );
		titleIn.focus();
	}

	/* ---------- Finder ---------- */
	var finder = document.querySelector( '[data-lafu-ln-finder]' );
	if ( finder ) {
		var searchForm = finder.querySelector( '[data-lafu-ln-search]' );
		var collections = finder.querySelector( '[data-lafu-ln-collections]' );
		var feedsBox = finder.querySelector( '[data-lafu-ln-feeds]' );
		var results = finder.querySelector( '[data-lafu-ln-results]' );
		var pager = finder.querySelector( '[data-lafu-ln-pager]' );
		var fStatus = finder.querySelector( '[data-lafu-ln-status]' );
		var bulkbar = finder.querySelector( '[data-lafu-ln-bulkbar]' );
		var bulkcount = finder.querySelector( '[data-lafu-ln-bulkcount]' );
		var picked = {};
		var current = null;
		var feedsLoaded = false;
		var importAllBtn = finder.querySelector( '[data-lafu-ln-importall]' );

		var updateBulk = function () {
			var n = Object.keys( picked ).length;
			bulkbar.hidden = n === 0;
			bulkcount.textContent = sprintf( /* translators: %d: selected products */ _n( '%d selected', '%d selected', n, 'lafu-lantern' ), n );
		};

		var show = function ( res, page, again ) {
			results.innerHTML = '';
			pager.innerHTML = '';
			if ( ! res.ok ) {
				setStatus( fStatus, res.message || __( 'Search failed.', 'lafu-lantern' ) );
				return;
			}
			if ( res.direct ) {
				setStatus( fStatus, '' );
				preview( res.direct );
				return;
			}
			importAllBtn.hidden = true;
			if ( ! res.items.length ) {
				setStatus( fStatus, __( 'AliExpress found no products. Try other words.', 'lafu-lantern' ) );
				return;
			}
			setStatus( fStatus, sprintf( /* translators: 1: products found, 2: page */ __( '%1$s products · page %2$d', 'lafu-lantern' ), Number( res.total ).toLocaleString( cfg.locale ), page ) );
			importAllBtn.hidden = false;
			res.items.forEach( function ( item ) {
				results.appendChild( card( item, {
					onPick: function ( it, on ) {
						if ( on ) {
							picked[ it.id ] = it;
						} else {
							delete picked[ it.id ];
						}
						updateBulk();
					},
				} ) );
			} );
			if ( page > 1 ) {
				var prev = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost' }, __( 'Previous', 'lafu-lantern' ) );
				prev.addEventListener( 'click', function () {
					again( page - 1 );
				} );
				pager.appendChild( prev );
			}
			if ( res.total > page * res.pageSize ) {
				var next = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost' }, __( 'Next page', 'lafu-lantern' ) );
				next.addEventListener( 'click', function () {
					again( page + 1 );
				} );
				pager.appendChild( next );
			}
		};

		var runSearch = function ( page ) {
			var keyword = searchForm.keyword.value.trim();
			if ( ! keyword ) {
				return;
			}
			current = { kind: 'search', page: page };
			setStatus( fStatus, __( 'Searching AliExpress…', 'lafu-lantern' ) );
			post( 'search', { keyword: keyword, sort: searchForm.sort.value, categoryId: searchForm.categoryId.value, page: page } ).then( function ( res ) {
				show( res, page, runSearch );
			} );
		};

		var feedLabels = {};
		var runFeed = function ( feed, page ) {
			current = { kind: 'feed', feed: feed, page: page, label: feedLabels[ feed ] || feed };
			setStatus( fStatus, __( 'Loading collection…', 'lafu-lantern' ) );
			post( 'feed', { feed: feed, page: page } ).then( function ( res ) {
				show( res, page, function ( p ) {
					runFeed( feed, p );
				} );
			} );
		};

		searchForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			runSearch( 1 );
		} );

		var loadFeeds = function () {
			if ( feedsLoaded ) {
				return;
			}
			feedsLoaded = true;
			post( 'feeds', {} ).then( function ( r ) {
				feedsBox.innerHTML = '';
				if ( ! r.ok ) {
					feedsBox.appendChild( el( 'p', { class: 'lafu-ln-muted' }, r.message ) );
					return;
				}
				r.feeds.slice( 0, 60 ).forEach( function ( f ) {
					var b = el( 'button', { type: 'button', class: 'lafu-ln-chip' + ( f.localStock ? ' lafu-ln-chip--local' : '' ) } );
					if ( f.localStock ) {
						b.appendChild( el( 'span', { class: 'lafu-ln-chip__flag' }, f.localStock ) );
					}
					b.appendChild( document.createTextNode( f.label ) );
					b.appendChild( el( 'small', {}, Number( f.products ).toLocaleString( cfg.locale ) ) );
					feedLabels[ f.name ] = f.label;
					b.addEventListener( 'click', function () {
						feedsBox.querySelectorAll( '.is-active' ).forEach( function ( n ) {
							n.classList.remove( 'is-active' );
						} );
						b.classList.add( 'is-active' );
						runFeed( f.name, 1 );
					} );
					feedsBox.appendChild( b );
				} );
			} );
		};

		var catsLoaded = false;
		var catSelect = finder.querySelector( '[data-lafu-ln-categories]' );
		catSelect.addEventListener( 'focus', function () {
			if ( catsLoaded ) {
				return;
			}
			catsLoaded = true;
			post( 'categories', {} ).then( function ( r ) {
				if ( ! r.ok ) {
					return;
				}
				var top = r.categories.filter( function ( c ) {
					return ! c.parentId;
				} );
				top.sort( function ( a, b ) {
					return a.name.localeCompare( b.name );
				} );
				top.forEach( function ( t ) {
					var group = el( 'optgroup', { label: t.name } );
					group.appendChild( el( 'option', { value: t.id }, sprintf( /* translators: %s: category name */ __( 'All %s', 'lafu-lantern' ), t.name ) ) );
					r.categories.filter( function ( c ) {
						return c.parentId === t.id;
					} ).forEach( function ( c ) {
						group.appendChild( el( 'option', { value: c.id }, c.name ) );
					} );
					catSelect.appendChild( group );
				} );
			} );
		} );

		finder.querySelectorAll( '[data-lafu-ln-tab]' ).forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				showTab( tab.getAttribute( 'data-lafu-ln-tab' ) );
			} );
		} );
		if ( finder.getAttribute( 'data-tab' ) === 'collections' ) {
			loadFeeds();
		}

		finder.querySelectorAll( '[data-lafu-ln-layout]' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var grid = b.getAttribute( 'data-lafu-ln-layout' ) === 'grid';
				results.classList.toggle( 'is-grid', grid );
				results.classList.toggle( 'is-list', ! grid );
				finder.querySelectorAll( '[data-lafu-ln-layout]' ).forEach( function ( o ) {
					o.classList.toggle( 'is-active', o === b );
					o.setAttribute( 'aria-pressed', o === b ? 'true' : 'false' );
				} );
			} );
		} );

		finder.querySelector( '[data-lafu-ln-bulkclear]' ).addEventListener( 'click', function () {
			picked = {};
			results.querySelectorAll( '.lafu-ln-card__pick' ).forEach( function ( b ) {
				b.checked = false;
			} );
			updateBulk();
		} );

		finder.querySelector( '[data-lafu-ln-bulkimport]' ).addEventListener( 'click', function ( ev ) {
			var ids = Object.keys( picked );
			var done = 0;
			var failed = [];
			var btn = ev.currentTarget;
			btn.disabled = true;
			var step = function () {
				if ( ! ids.length ) {
					btn.disabled = false;
					picked = {};
					updateBulk();
					setStatus( fStatus, sprintf( /* translators: 1: imported, 2: failed */ __( 'Imported %1$d products. %2$d failed.', 'lafu-lantern' ), done, failed.length ) + ( failed.length ? ' ' + failed.join( ' ' ) : '' ) );
					if ( current ) {
						if ( current.kind === 'search' ) {
							runSearch( current.page );
						} else {
							runFeed( current.feed, current.page );
						}
					}
					return;
				}
				var id = ids.shift();
				setStatus( fStatus, sprintf( /* translators: %d: products left */ __( 'Importing… %d left', 'lafu-lantern' ), ids.length + 1 ) );
				post( 'import', { id: id } ).then( function ( r ) {
					if ( r.ok ) {
						done++;
					} else {
						failed.push( r.message || '' );
						if ( r.error === 'quota' ) {
							ids = [];
						}
					}
					step();
				} );
			};
			step();
		} );


		/* ---------- Import all (Search, Collections, Stores): preview, confirm, paced background job ---------- */
		var storesForm = finder.querySelector( '[data-lafu-ln-stores]' );
		var storeCard = finder.querySelector( '[data-lafu-ln-storecard]' );
		var storeList = finder.querySelector( '[data-lafu-ln-store-list]' );
		var jobBox = finder.querySelector( '[data-lafu-ln-job]' );
		var importAll = finder.querySelector( '[data-lafu-ln-importall]' );
		var known = cfg.stores || [];
		var chosenStore = null;
		var pollTimer = null;

		known.forEach( function ( s ) {
			storeList.appendChild( el( 'option', { value: s.name ? s.name + ' (' + s.id + ')' : s.id } ) );
		} );

		var findStore = function ( text ) {
			text = String( text || '' ).trim();
			if ( ! text ) {
				return null;
			}
			var m = text.match( /store\/(?:\d+\/)?(\d{4,})/ ) || text.match( /\((\d{4,})\)\s*$/ ) || text.match( /^(\d{4,})$/ );
			var id = m ? m[ 1 ] : '';
			var low = text.toLowerCase();
			var hit = known.filter( function ( s ) {
				return ( id && s.id === id ) || ( ! id && s.name && s.name.toLowerCase() === low );
			} )[ 0 ];
			if ( hit ) {
				return hit;
			}
			if ( ! id ) {
				hit = known.filter( function ( s ) {
					return s.name && s.name.toLowerCase().indexOf( low ) !== -1;
				} )[ 0 ];
				return hit || { id: '', name: text, url: '', products: 0 };
			}
			return { id: id, name: '', url: 'https://www.aliexpress.com/store/' + id, products: 0 };
		};

		var drawStore = function ( s ) {
			chosenStore = s;
			storeCard.innerHTML = '';
			storeCard.hidden = ! s;
			if ( ! s ) {
				return;
			}
			storeCard.appendChild( el( 'strong', {}, s.name || sprintf( /* translators: %s: store id */ __( 'Store %s', 'lafu-lantern' ), s.id ) ) );
			var bits = [];
			if ( s.id ) {
				bits.push( sprintf( /* translators: %s: store id */ __( 'ID %s', 'lafu-lantern' ), s.id ) );
			}
			if ( s.products ) {
				bits.push( sprintf( /* translators: %d: products */ _n( '%d product in your shop', '%d products in your shop', s.products, 'lafu-lantern' ), s.products ) );
			}
			if ( bits.length ) {
				storeCard.appendChild( el( 'span', { class: 'lafu-ln-muted' }, bits.join( ' · ' ) ) );
			}
			if ( s.url ) {
				storeCard.appendChild( el( 'a', { href: s.url, target: '_blank', rel: 'noopener noreferrer', class: 'lafu-ln-link' }, __( 'Open the store on AliExpress', 'lafu-lantern' ) + ' ↗' ) );
			} else {
				storeCard.appendChild( el( 'span', { class: 'lafu-ln-muted' }, __( 'Not one of your stores yet: paste its link or ID to open it.', 'lafu-lantern' ) ) );
			}
		};

		storesForm.store.addEventListener( 'change', function () {
			drawStore( findStore( storesForm.store.value ) );
		} );

		var stateText = function ( j ) {
			var map = {
				collecting: __( 'Collecting products…', 'lafu-lantern' ),
				importing: __( 'Importing…', 'lafu-lantern' ),
				paused: __( 'Paused', 'lafu-lantern' ),
				quota: __( 'Waiting for tomorrow: your plan\'s calls for today are used. It continues by itself.', 'lafu-lantern' ),
				done: __( 'Done', 'lafu-lantern' ),
				cancelled: __( 'Cancelled', 'lafu-lantern' ),
			};
			var t = map[ j.state ] || j.state;
			if ( j.wait && ( j.state === 'importing' || j.state === 'collecting' ) ) {
				t += ' ' + sprintf( /* translators: %d: seconds */ __( 'AliExpress is busy, trying again in %d s.', 'lafu-lantern' ), j.wait );
			}
			return t;
		};

		var drawJob = function ( r ) {
			var j = r.job;
			jobBox.innerHTML = '';
			jobBox.hidden = ! j;
			if ( ! j ) {
				return false;
			}
			var head = el( 'div', { class: 'lafu-ln-job__head' } );
			head.appendChild( el( 'strong', {}, sprintf( /* translators: %s: search words, collection or store */ __( 'Import all: %s', 'lafu-lantern' ), j.label || '' ) ) );
			head.appendChild( el( 'span', { class: 'lafu-ln-job__state' }, stateText( j ) ) );
			jobBox.appendChild( head );
			var handled = j.done + j.skipped + j.failed;
			var total = Math.max( j.total, handled + j.left );
			var bar = el( 'progress', { max: String( Math.max( 1, total ) ), value: String( handled ), 'aria-label': __( 'Progress', 'lafu-lantern' ) } );
			jobBox.appendChild( bar );
			jobBox.appendChild( el( 'p', { class: 'lafu-ln-muted' }, sprintf( /* translators: 1: imported, 2: already in the shop, 3: failed, 4: left */ __( '%1$d imported · %2$d already in your shop · %3$d failed · %4$d left', 'lafu-lantern' ), j.done, j.skipped, j.failed, j.left ) ) );
			if ( j.errors && j.errors.length && j.failed ) {
				jobBox.appendChild( el( 'p', { class: 'lafu-ln-muted' }, j.errors[ j.errors.length - 1 ] ) );
			}
			if ( r.queue && r.queue.length ) {
				jobBox.appendChild( el( 'p', { class: 'lafu-ln-muted' }, sprintf( /* translators: %d: waiting imports */ _n( '%d more import waits its turn.', '%d more imports wait their turn.', r.queue.length, 'lafu-lantern' ), r.queue.length ) ) );
			}
			var actions = el( 'div', { class: 'lafu-ln-actions' } );
			var ctl = function ( what, label, ghost ) {
				var b = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--small' + ( ghost ? ' lafu-ln-btn--ghost' : '' ) }, label );
				b.addEventListener( 'click', function () {
					if ( what === 'cancel' && ! window.confirm( __( 'Stop this import? Products already imported stay.', 'lafu-lantern' ) ) ) { // eslint-disable-line no-alert
						return;
					}
					b.disabled = true;
					post( 'bulk-control', { what: what } ).then( function ( res ) {
						drawJob( res );
						poll();
					} );
				} );
				actions.appendChild( b );
			};
			var running = j.state === 'collecting' || j.state === 'importing';
			if ( running ) {
				ctl( 'pause', __( 'Pause', 'lafu-lantern' ), true );
			}
			if ( j.state === 'paused' || j.state === 'quota' ) {
				ctl( 'resume', __( 'Resume', 'lafu-lantern' ), false );
			}
			if ( running || j.state === 'paused' || j.state === 'quota' ) {
				ctl( 'cancel', __( 'Stop', 'lafu-lantern' ), true );
			} else {
				var hide = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--small lafu-ln-btn--ghost' }, __( 'Close', 'lafu-lantern' ) );
				hide.addEventListener( 'click', function () {
					jobBox.hidden = true;
				} );
				actions.appendChild( hide );
				if ( j.done ) {
					actions.appendChild( el( 'a', { class: 'lafu-ln-btn lafu-ln-btn--small', href: 'admin.php?page=lafu-lantern&view=products' }, __( 'See the products', 'lafu-lantern' ) ) );
				}
			}
			jobBox.appendChild( actions );
			return running || j.state === 'paused' || j.state === 'quota' || ( r.queue && r.queue.length > 0 );
		};

		var poll = function () {
			window.clearTimeout( pollTimer );
			// While this page is open, each status call also runs the next import step when it is due,
			// so the import does not wait for the site's timed jobs. A failed call tries again later.
			post( 'bulk-status', {} ).then( function ( r ) {
				if ( ! r.ok ) {
					pollTimer = window.setTimeout( poll, 15000 );
				} else if ( drawJob( r ) ) {
					pollTimer = window.setTimeout( poll, 2000 );
				}
			} );
		};

		var openJob = function ( source ) {
			jobBox.hidden = false;
			jobBox.innerHTML = '';
			jobBox.appendChild( el( 'p', { role: 'status' }, __( 'Counting products and API calls…', 'lafu-lantern' ) ) );
			jobBox.scrollIntoView( { block: 'nearest' } );
			post( 'bulk-preview', source ).then( function ( pv ) {
				jobBox.innerHTML = '';
				if ( ! pv.ok ) {
					jobBox.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, pv.message || __( 'Could not check the import.', 'lafu-lantern' ) ) );
					return;
				}
				jobBox.appendChild( el( 'strong', {}, sprintf( /* translators: %s: search words, collection or store */ __( 'Import all: %s', 'lafu-lantern' ), source.label || '' ) ) );
				var facts = el( 'ul', { class: 'lafu-ln-job__facts' } );
				facts.appendChild( el( 'li', {}, sprintf( /* translators: %d: products */ _n( '%d product found', '%d products found', pv.found, 'lafu-lantern' ), pv.found ) ) );
				facts.appendChild( el( 'li', {}, sprintf( /* translators: %d: products */ _n( '%d already in your shop (skipped)', '%d already in your shop (skipped)', pv.existing, 'lafu-lantern' ), pv.existing ) ) );
				facts.appendChild( el( 'li', {}, sprintf( /* translators: 1: API calls, 2: minutes */ __( 'About %1$d API calls, about %2$d minutes', 'lafu-lantern' ), pv.calls, pv.minutes ) ) );
				if ( pv.left !== null && pv.left !== undefined ) {
					facts.appendChild( el( 'li', { class: pv.calls > pv.left ? 'is-warn' : '' }, pv.calls > pv.left ? sprintf( /* translators: 1: calls left today, 2: days */ __( '%1$d calls left today: it pauses when they run out and continues the next day (about %2$d days).', 'lafu-lantern' ), pv.left, pv.days || 2 ) : sprintf( /* translators: %d: calls left today */ __( '%d calls left today: enough.', 'lafu-lantern' ), pv.left ) ) );
				}
				jobBox.appendChild( facts );
				var actions = el( 'div', { class: 'lafu-ln-actions' } );
				var go = el( 'button', { type: 'button', class: 'lafu-ln-btn' }, sprintf( /* translators: %d: products */ _n( 'Import %d product as a draft', 'Import %d products as drafts', pv.new, 'lafu-lantern' ), pv.new ) );
				go.disabled = ! pv.new;
				go.addEventListener( 'click', function () {
					go.disabled = true;
					post( 'bulk-start', source ).then( function ( r ) {
						if ( ! r.ok ) {
							jobBox.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, r.message || '' ) );
							go.disabled = false;
							return;
						}
						poll();
					} );
				} );
				var no = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost' }, __( 'Cancel', 'lafu-lantern' ) );
				no.addEventListener( 'click', function () {
					poll();
					jobBox.hidden = true;
				} );
				actions.appendChild( go );
				actions.appendChild( no );
				jobBox.appendChild( actions );
				jobBox.appendChild( el( 'p', { class: 'lafu-ln-muted' }, __( 'It runs in the background, a product every few seconds, so AliExpress never blocks you. You can close this page.', 'lafu-lantern' ) ) );
			} );
		};

		importAll.addEventListener( 'click', function () {
			if ( ! current ) {
				return;
			}
			if ( current.kind === 'search' ) {
				openJob( { source: 'search', keyword: searchForm.keyword.value.trim(), sort: searchForm.sort.value, categoryId: searchForm.categoryId.value, label: searchForm.keyword.value.trim() } );
			} else {
				openJob( { source: 'feed', feed: current.feed, label: current.label || current.feed } );
			}
		} );

		storesForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var ids = storesForm.ids.value.split( /[\s,]+/ ).filter( Boolean );
			var s = chosenStore || findStore( storesForm.store.value );
			if ( ! ids.length ) {
				storesForm.ids.focus();
				setStatus( fStatus, __( 'Paste the store\'s product links first, or use "Import this store" in the browser extension.', 'lafu-lantern' ) );
				return;
			}
			openJob( { source: 'ids', ids: ids, store: s ? { id: s.id, name: s.name } : null, label: s ? s.name || s.id : __( 'pasted products', 'lafu-lantern' ) } );
		} );

		var showTab = function ( which ) {
			finder.querySelectorAll( '[data-lafu-ln-tab]' ).forEach( function ( t ) {
				var on = t.getAttribute( 'data-lafu-ln-tab' ) === which;
				t.classList.toggle( 'is-active', on );
				t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			searchForm.hidden = which !== 'search';
			collections.hidden = which !== 'collections';
			storesForm.hidden = which !== 'stores';
			if ( which === 'collections' ) {
				loadFeeds();
			}
			if ( which === 'stores' ) {
				importAll.hidden = true;
			}
		};

		document.addEventListener( 'lafu-ln-open-store', function ( e ) {
			var s = e.detail || {};
			showTab( 'stores' );
			storesForm.store.value = s.name ? s.name + ( s.id ? ' (' + s.id + ')' : '' ) : s.id || '';
			drawStore( findStore( storesForm.store.value ) || s );
			storesForm.scrollIntoView( { block: 'start' } );
			storesForm.ids.focus();
		} );

		var qs = new URLSearchParams( window.location.search );
		if ( qs.get( 'store' ) ) {
			document.dispatchEvent( new CustomEvent( 'lafu-ln-open-store', { detail: { id: qs.get( 'store' ).replace( /\D/g, '' ), name: '' } } ) );
		}
		if ( qs.get( 'batch' ) ) {
			showTab( 'stores' );
			post( 'store-batch', { batch: qs.get( 'batch' ) } ).then( function ( r ) {
				if ( ! r.ok ) {
					setStatus( fStatus, r.message || '' );
					return;
				}
				var st = r.store || {};
				storesForm.store.value = st.name ? st.name + ( st.id ? ' (' + st.id + ')' : '' ) : st.id || '';
				drawStore( findStore( storesForm.store.value ) || { id: st.id, name: st.name, url: st.id ? 'https://www.aliexpress.com/store/' + st.id : '', products: 0 } );
				storesForm.ids.value = r.ids.join( '\n' );
				openJob( { source: 'ids', ids: r.ids, store: st, label: st.name || st.id || '' } );
			} );
		}
		poll();

		document.addEventListener( 'lafu-ln-imported', function ( e ) {
			results.querySelectorAll( '.lafu-ln-card' ).forEach( function ( li ) {
				if ( li.lafuItem && li.lafuItem.id === e.detail.id ) {
					li.lafuItem.imported = { edit: e.detail.edit };
					li.replaceWith( card( li.lafuItem, { onPick: function () {} } ) );
				}
			} );
		} );
	}

	/* ---------- Products ---------- */
	var plistWrap = document.querySelector( '[data-lafu-ln-products]' );
	if ( plistWrap ) {
		var plist = plistWrap.querySelector( '[data-lafu-ln-plist]' );
		var pStatus = plistWrap.querySelector( '[data-lafu-ln-status]' );
		var pPager = plistWrap.querySelector( '[data-lafu-ln-pager]' );
		var pState = { filter: '', q: '', page: 1 };
		var stockLabel = { instock: __( 'In stock', 'lafu-lantern' ), outofstock: __( 'Out of stock', 'lafu-lantern' ), onbackorder: __( 'On backorder', 'lafu-lantern' ) };

		var loadProducts = function () {
			setStatus( pStatus, __( 'Loading…', 'lafu-lantern' ) );
			post( 'products', pState ).then( function ( r ) {
				plist.innerHTML = '';
				pPager.innerHTML = '';
				if ( ! r.ok ) {
					setStatus( pStatus, r.message );
					return;
				}
				setStatus( pStatus, r.total ? sprintf( /* translators: %s: number of products */ _n( '%s product', '%s products', r.total, 'lafu-lantern' ), Number( r.total ).toLocaleString( cfg.locale ) ) : __( 'No products here yet.', 'lafu-lantern' ) );
				r.items.forEach( function ( p ) {
					var li = el( 'li', { class: 'lafu-ln-card' } );
					var media = el( 'div', { class: 'lafu-ln-card__media' } );
					if ( p.image ) {
						media.appendChild( el( 'img', { src: p.image, alt: '', loading: 'lazy', width: '240', height: '240' } ) );
					}
					media.appendChild( el( 'span', { class: 'lafu-ln-ribbon' + ( p.status === 'publish' ? ' lafu-ln-ribbon--done' : '' ) }, p.status === 'publish' ? __( 'Published', 'lafu-lantern' ) : __( 'Draft', 'lafu-lantern' ) ) );
					li.appendChild( media );
					var body = el( 'div', { class: 'lafu-ln-card__body' } );
					body.appendChild( el( 'a', { class: 'lafu-ln-card__title', href: p.edit }, p.title ) );
					var prices = el( 'p', { class: 'lafu-ln-card__prices' } );
					prices.appendChild( el( 'strong', { class: 'lafu-ln-card__shop' }, p.price ) );
					prices.appendChild( el( 'span', { class: 'lafu-ln-stock' + ( p.stock === 'outofstock' ? ' is-out' : '' ) }, stockLabel[ p.stock ] || p.stock ) );
					body.appendChild( prices );
					body.appendChild( el( 'p', { class: 'lafu-ln-card__meta' }, [
						sprintf( /* translators: %d: number of variants */ _n( '%d variant', '%d variants', p.variants, 'lafu-lantern' ), p.variants ),
						p.synced ? sprintf( /* translators: %s: date */ __( 'synced %s', 'lafu-lantern' ), new Date( p.synced * 1000 ).toLocaleDateString( cfg.locale ) ) : '',
					].filter( Boolean ).join( ' · ' ) ) );
					var actions = el( 'div', { class: 'lafu-ln-card__actions' } );
					var sw = el( 'label', { class: 'lafu-ln-switch lafu-ln-switch--small' } );
					var box = el( 'input', { type: 'checkbox' } );
					box.checked = p.sync;
					sw.appendChild( box );
					sw.appendChild( el( 'span', {}, __( 'Sync', 'lafu-lantern' ) ) );
					box.addEventListener( 'change', function () {
						post( 'product', { productId: p.id, sync: box.checked } );
					} );
					actions.appendChild( sw );
					var lockSw = el( 'label', { class: 'lafu-ln-switch lafu-ln-switch--small', title: __( 'A locked price stays as you set it; stock still follows AliExpress.', 'lafu-lantern' ) } );
					var lockBox = el( 'input', { type: 'checkbox' } );
					lockBox.checked = !! p.locked;
					lockSw.appendChild( lockBox );
					lockSw.appendChild( el( 'span', {}, __( 'Lock price', 'lafu-lantern' ) ) );
					lockBox.addEventListener( 'change', function () {
						post( 'product', { productId: p.id, lock: lockBox.checked } );
					} );
					actions.appendChild( lockSw );
					var now = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost lafu-ln-btn--small' }, __( 'Sync now', 'lafu-lantern' ) );
					now.addEventListener( 'click', function () {
						now.disabled = true;
						now.textContent = __( 'Syncing…', 'lafu-lantern' );
						post( 'sync', { productId: p.id } ).then( function ( res ) {
							now.disabled = false;
							var words = { changed: __( 'Updated', 'lafu-lantern' ), same: __( 'No changes', 'lafu-lantern' ), gone: __( 'Gone from AliExpress', 'lafu-lantern' ), quota: __( 'Daily limit reached', 'lafu-lantern' ), error: __( 'Failed', 'lafu-lantern' ) };
							now.textContent = res.ok ? words[ res.result ] || res.result : res.message;
						} );
					} );
					actions.appendChild( now );
					if ( p.aeUrl ) {
						actions.appendChild( el( 'a', { class: 'lafu-ln-link', href: p.aeUrl, target: '_blank', rel: 'noopener noreferrer' }, __( 'AliExpress', 'lafu-lantern' ) ) );
					}
					body.appendChild( actions );
					li.appendChild( body );
					plist.appendChild( li );
				} );
				if ( r.page > 1 ) {
					var prev = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost' }, __( 'Previous', 'lafu-lantern' ) );
					prev.addEventListener( 'click', function () {
						pState.page--;
						loadProducts();
					} );
					pPager.appendChild( prev );
				}
				if ( r.page < r.pages ) {
					var next = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost' }, __( 'Next page', 'lafu-lantern' ) );
					next.addEventListener( 'click', function () {
						pState.page++;
						loadProducts();
					} );
					pPager.appendChild( next );
				}
			} );
		};
		plistWrap.querySelectorAll( '[data-filter]' ).forEach( function ( chip ) {
			chip.addEventListener( 'click', function () {
				plistWrap.querySelectorAll( '[data-filter]' ).forEach( function ( c ) {
					c.classList.toggle( 'is-active', c === chip );
					c.setAttribute( 'aria-pressed', c === chip ? 'true' : 'false' );
				} );
				pState.filter = chip.getAttribute( 'data-filter' );
				pState.page = 1;
				loadProducts();
			} );
		} );
		plistWrap.querySelector( '[data-lafu-ln-psearch]' ).addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			pState.q = this.q.value.trim();
			pState.page = 1;
			loadProducts();
		} );
		loadProducts();
	}

	var syncBatch = document.querySelector( '[data-lafu-ln-syncbatch]' );
	if ( syncBatch ) {
		syncBatch.addEventListener( 'click', function () {
			syncBatch.disabled = true;
			var label = syncBatch.textContent;
			syncBatch.textContent = __( 'Syncing…', 'lafu-lantern' );
			post( 'sync', {} ).then( function ( r ) {
				syncBatch.disabled = false;
				syncBatch.textContent = r.ok ? sprintf( /* translators: 1: products checked, 2: products changed */ __( '%1$d checked, %2$d changed', 'lafu-lantern' ), r.synced, r.changed ) : label;
			} );
		} );
	}

	/* ---------- Orders view ---------- */
	var ordersWrap = document.querySelector( '[data-lafu-ln-orders]' );
	if ( ordersWrap ) {
		var oList = ordersWrap.querySelector( '[data-lafu-ln-olist]' );
		var oStates = ordersWrap.querySelector( '[data-lafu-ln-ostates]' );
		var oStatus = ordersWrap.querySelector( '[data-lafu-ln-status]' );
		var oState = ordersWrap.getAttribute( 'data-state' ) || 'to_order';
		var order = [ 'to_order', 'failed', 'unpaid_ae', 'in_progress', 'shipped', 'delivered', 'waiting', 'closed' ];

		var loadOrders = function () {
			setStatus( oStatus, __( 'Loading…', 'lafu-lantern' ) );
			post( 'orders', { state: oState } ).then( function ( r ) {
				oList.innerHTML = '';
				oStates.innerHTML = '';
				if ( ! r.ok ) {
					setStatus( oStatus, r.message );
					return;
				}
				order.forEach( function ( key ) {
					var b = el( 'button', { type: 'button', class: 'lafu-ln-chip' + ( key === oState ? ' is-active' : '' ), 'aria-pressed': key === oState ? 'true' : 'false' } );
					b.appendChild( document.createTextNode( r.labels[ key ] ) );
					b.appendChild( el( 'small', {}, String( r.counts[ key ] || 0 ) ) );
					b.addEventListener( 'click', function () {
						oState = key;
						loadOrders();
					} );
					oStates.appendChild( b );
				} );
				setStatus( oStatus, r.items.length ? '' : __( 'Nothing here right now.', 'lafu-lantern' ) );
				r.items.forEach( function ( o ) {
					var tr = el( 'tr' );
					var td1 = el( 'td' );
					td1.appendChild( el( 'a', { href: o.edit, class: 'lafu-ln-strong' }, '#' + o.number ) );
					td1.appendChild( el( 'div', { class: 'lafu-ln-muted' }, o.date ) );
					tr.appendChild( td1 );
					var td2 = el( 'td', {}, o.customer );
					if ( o.country ) {
						td2.appendChild( el( 'span', { class: 'lafu-ln-muted' }, ' · ' + o.country ) );
					}
					tr.appendChild( td2 );
					var td3 = el( 'td' );
					o.items.forEach( function ( t ) {
						td3.appendChild( el( 'div', {}, t ) );
					} );
					tr.appendChild( td3 );
					var td4 = el( 'td' );
					td4.appendChild( el( 'span', { class: 'lafu-ln-pill lafu-ln-pill--' + o.state }, o.label ) );
					if ( o.error && ( o.state === 'failed' || o.state === 'to_order' ) ) {
						td4.appendChild( el( 'div', { class: 'lafu-ln-error' }, o.error ) );
					}
					var rec = el( 'div', { class: 'lafu-ln-otable__records' } );
					rec.innerHTML = o.records; // Server-rendered and escaped in Lafu_Lantern_Orders::render_records().
					td4.appendChild( rec );
					tr.appendChild( td4 );
					tr.appendChild( el( 'td', { class: 'num' }, o.total ) );
					var td6 = el( 'td', { class: 'lafu-ln-otable__actions' } );
					if ( o.canOrder ) {
						var place = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--small' }, __( 'Order now', 'lafu-lantern' ) );
						place.addEventListener( 'click', function () {
							openOrder( o, function ( msg ) {
								setStatus( oStatus, msg || '' );
								loadOrders();
							} );
						} );
						td6.appendChild( place );
					} else if ( o.state !== 'waiting' ) {
						var check = el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost lafu-ln-btn--small' }, __( 'Check status', 'lafu-lantern' ) );
						check.addEventListener( 'click', function () {
							check.disabled = true;
							post( 'refresh', { orderId: o.id } ).then( function ( res ) {
								check.disabled = false;
								setStatus( oStatus, res.message || '' );
								if ( res.records ) {
									rec.innerHTML = res.records; // Server-rendered and escaped.
								}
							} );
						} );
						td6.appendChild( check );
					}
					tr.appendChild( td6 );
					oList.appendChild( tr );
				} );
			} );
		};
		loadOrders();
	}

	/* ---------- Order on AliExpress: check every item, pick shipping, order what can be ordered ---------- */
	var orderBox = document.querySelector( '[data-lafu-ln-order]' );
	function openOrder( o, onDone ) {
		var d = openDialog( 'order' );
		if ( ! d || ! orderBox ) {
			return;
		}
		var title = d.querySelector( '#lafu-ln-order-title' );
		if ( title ) {
			title.textContent = sprintf( /* translators: %s: order number */ __( 'Order #%s on AliExpress', 'lafu-lantern' ), o.number );
		}
		orderBox.innerHTML = '';
		orderBox.appendChild( el( 'p', { class: 'lafu-ln-muted', role: 'status' }, __( 'Checking stock and shipping on AliExpress…', 'lafu-lantern' ) ) );
		post( 'order-check', { orderId: o.id } ).then( function ( r ) {
			orderBox.innerHTML = '';
			if ( ! r.ok ) {
				orderBox.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, r.message || __( 'AliExpress did not answer.', 'lafu-lantern' ) ) );
				return;
			}
			var wrap = el( 'div', { class: 'lafu-ln-ord' } );
			var addr = el( 'p', { class: 'lafu-ln-ord__addr' } );
			addr.appendChild( el( 'span', { class: 'lafu-ln-ord__label' }, __( 'Ships to', 'lafu-lantern' ) ) );
			addr.appendChild( el( 'strong', {}, r.address.name ) );
			addr.appendChild( document.createTextNode( ', ' + r.address.lines.join( ', ' ) + ( r.address.phone ? ' · ' + r.address.phone : '' ) ) );
			wrap.appendChild( addr );
			if ( r.problems && r.problems.length ) {
				wrap.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, r.problems.join( ' ' ) ) );
			}
			var list = el( 'ul', { class: 'lafu-ln-ord__items' } );
			var picks = {};
			var boxes = [];
			r.items.forEach( function ( it ) {
				var li = el( 'li', { class: 'lafu-ln-ord__item' + ( it.problem ? ' is-off' : '' ) } );
				var box = el( 'input', { type: 'checkbox', value: String( it.id ), 'aria-label': it.name } );
				box.checked = ! it.problem;
				box.disabled = !! it.problem;
				boxes.push( box );
				li.appendChild( box );
				li.appendChild( el( 'span', { class: 'lafu-ln-ord__name', title: it.name }, it.quantity + ' × ' + it.name ) );
				li.appendChild( el( 'span', { class: 'lafu-ln-ord__stock' }, it.stock !== null && ! it.problem ? sprintf( /* translators: %d: units in stock */ __( '%d in stock', 'lafu-lantern' ), it.stock ) : '' ) );
				if ( it.problem ) {
					li.appendChild( el( 'span', { class: 'lafu-ln-ord__problem', title: it.problem }, it.problem ) );
				} else {
					var sel = el( 'select', { class: 'lafu-ln-ord__ship', 'aria-label': __( 'Shipping method', 'lafu-lantern' ) } );
					it.options.forEach( function ( op ) {
						var days = op.maxDays ? sprintf( /* translators: 1: fewest days, 2: most days */ __( '%1$d–%2$d days', 'lafu-lantern' ), op.minDays, op.maxDays ) : '';
						var label = [ op.name, op.free ? __( 'free', 'lafu-lantern' ) : money( op.fee, op.currency ), days, op.tracking ? __( 'tracked', 'lafu-lantern' ) : __( 'no tracking', 'lafu-lantern' ) ].filter( Boolean ).join( ' · ' );
						var opt = el( 'option', { value: op.code }, label );
						opt.selected = op.code === it.pick;
						sel.appendChild( opt );
					} );
					picks[ it.id ] = sel.value;
					sel.addEventListener( 'change', function () {
						picks[ it.id ] = sel.value;
					} );
					li.appendChild( sel );
				}
				list.appendChild( li );
			} );
			wrap.appendChild( list );
			var status = el( 'p', { role: 'status', 'aria-live': 'polite', class: 'lafu-ln-ord__status' } );
			var actions = el( 'div', { class: 'lafu-ln-actions' } );
			var go = el( 'button', { type: 'button', class: 'lafu-ln-btn' } );
			function chosen() {
				return boxes.filter( function ( b ) {
					return b.checked && ! b.disabled;
				} ).map( function ( b ) {
					return Number( b.value );
				} );
			}
			function label() {
				var n = chosen().length;
				go.disabled = ! n || ( r.problems && r.problems.length > 0 );
				go.textContent = sprintf( /* translators: %d: number of items */ _n( 'Order %d item on AliExpress', 'Order %d items on AliExpress', n, 'lafu-lantern' ), n );
			}
			boxes.forEach( function ( b ) {
				b.addEventListener( 'change', label );
			} );
			label();
			var skipped = r.items.filter( function ( it ) {
				return !! it.problem;
			} ).length;
			if ( skipped ) {
				wrap.appendChild( el( 'p', { class: 'lafu-ln-muted' }, __( 'Items left out stay in To order, so you can order them later or refund them.', 'lafu-lantern' ) ) );
			}
			actions.appendChild( go );
			actions.appendChild( el( 'button', { type: 'button', class: 'lafu-ln-btn lafu-ln-btn--ghost', 'data-lafu-ln-close': '' }, __( 'Cancel', 'lafu-lantern' ) ) );
			wrap.appendChild( actions );
			wrap.appendChild( status );
			go.addEventListener( 'click', function () {
				var ids = chosen();
				var ship = {};
				ids.forEach( function ( id ) {
					ship[ id ] = picks[ id ];
				} );
				go.disabled = true;
				setStatus( status, __( 'Ordering on AliExpress…', 'lafu-lantern' ) );
				post( 'order', { orderId: o.id, items: ids, shipping: ship } ).then( function ( res ) {
					if ( ! res.ok ) {
						label();
						setStatus( status, res.message || __( 'The order failed.', 'lafu-lantern' ) );
						return;
					}
					setStatus( status, sprintf( /* translators: %s: AliExpress order numbers */ __( 'Ordered on AliExpress: %s. Pay it in your AliExpress account.', 'lafu-lantern' ), ( res.orderIds || [] ).join( ', ' ) ) );
					( res.orderIds || [] ).forEach( function ( id, n ) {
						var pay = el( 'a', { class: 'lafu-ln-btn', href: 'https://www.aliexpress.com/p/order/detail.html?orderId=' + encodeURIComponent( id ), target: '_blank', rel: 'noopener noreferrer' }, res.orderIds.length > 1 ? sprintf( /* translators: %d: number of the AliExpress order */ __( 'Pay order %d on AliExpress', 'lafu-lantern' ), n + 1 ) : __( 'Pay on AliExpress', 'lafu-lantern' ) );
						actions.insertBefore( pay, go );
					} );
					go.remove();
					if ( onDone ) {
						onDone( '#' + o.number + ': ' + __( 'ordered on AliExpress.', 'lafu-lantern' ) );
					}
				} );
			} );
			orderBox.appendChild( wrap );
		} );
	}

	/* ---------- Migration ---------- */
	document.querySelectorAll( '.lafu-ln-migrate' ).forEach( function ( boxEl ) {
		var from = boxEl.getAttribute( 'data-from' );
		var out = boxEl.querySelector( '.lafu-ln-migrate__out' );
		var dry = boxEl.querySelector( '.lafu-ln-dry' );
		var apply = boxEl.querySelector( '.lafu-ln-apply' );

		function lines( arr ) {
			var ul = el( 'ul' );
			( arr || [] ).forEach( function ( t ) {
				ul.appendChild( el( 'li', {}, t ) );
			} );
			return ul;
		}

		dry.addEventListener( 'click', function () {
			out.textContent = __( 'Checking…', 'lafu-lantern' );
			post( 'migrate/dry-run', { from: from } ).then( function ( r ) {
				out.innerHTML = '';
				if ( ! r.ok ) {
					out.textContent = r.message;
					return;
				}
				out.appendChild( el( 'p', {}, sprintf( /* translators: 1: products, 2: variations, 3: already moved, 4: ordered items */ __( '%1$d products (%2$d variations) would move; %3$d are already in LAFU Lantern; %4$d ordered items keep their AliExpress order numbers.', 'lafu-lantern' ), r.products, r.variations, r.alreadyMigrated, r.orderItems ) ) );
				out.appendChild( lines( r.settings ) );
				if ( r.warnings && r.warnings.length ) {
					out.appendChild( el( 'p', {}, __( 'Please note:', 'lafu-lantern' ) ) );
					out.appendChild( lines( r.warnings ) );
				}
				apply.disabled = false;
			} );
		} );

		apply.addEventListener( 'click', function () {
			apply.disabled = true;
			dry.disabled = true;
			var moved = 0;
			var step = function ( offset ) {
				post( 'migrate/batch', { from: from, offset: offset } ).then( function ( r ) {
					if ( ! r.ok ) {
						out.textContent = r.message;
						return;
					}
					moved += r.migrated;
					out.textContent = sprintf( /* translators: 1: products moved, 2: all products */ __( 'Moved %1$d of %2$d products…', 'lafu-lantern' ), moved + r.skipped, r.total );
					if ( r.next !== null && r.next !== undefined ) {
						step( r.next );
						return;
					}
					// Order history moves a page at a time: call again until it is done.
					var finish = function () {
						post( 'migrate/finish', { from: from } ).then( function ( f ) {
							if ( f.ok && f.more ) {
								out.textContent = __( 'Moving order history…', 'lafu-lantern' );
								finish();
								return;
							}
							out.innerHTML = '';
							if ( ! f.ok ) {
								out.textContent = f.message;
								return;
							}
							out.appendChild( el( 'p', {}, sprintf( /* translators: %d: products moved */ __( 'Done: %d products moved. They sync on the next runs.', 'lafu-lantern' ), moved ) ) );
							out.appendChild( lines( f.lines ) );
						} );
					};
					finish();
				} );
			};
			step( 0 );
		} );
	} );

	/* ---------- Order box on the order screen ---------- */
	var box = document.querySelector( '.lafu-ln-orderbox' );
	if ( box ) {
		var orderId = box.getAttribute( 'data-order' );
		var bStatus = box.querySelector( '.lafu-ln-orderbox__status' );
		box.querySelectorAll( 'li[data-item]' ).forEach( function ( li ) {
			var select = li.querySelector( '.lafu-ln-ship' );
			if ( ! select ) {
				return;
			}
			post( 'freight', { orderId: orderId, id: li.getAttribute( 'data-ae' ), skuId: li.getAttribute( 'data-sku' ), quantity: li.getAttribute( 'data-qty' ), preferred: select.getAttribute( 'data-default' ) } ).then( function ( r ) {
				select.innerHTML = '';
				if ( ! r.ok || ! r.options.length ) {
					select.appendChild( el( 'option', { value: '' }, r.message || __( 'No shipping to this country', 'lafu-lantern' ) ) );
					return;
				}
				r.options.forEach( function ( o ) {
					var label = o.name + ' · ' + ( o.free ? __( 'free', 'lafu-lantern' ) : money( o.fee, o.currency ) ) + ( o.maxDays ? ' · ' + sprintf( /* translators: 1: fewest delivery days, 2: most delivery days */ __( '%1$d–%2$d days', 'lafu-lantern' ), o.minDays, o.maxDays ) : '' ) + ( o.tracking ? '' : ' · ' + __( 'no tracking', 'lafu-lantern' ) );
					var opt = el( 'option', { value: o.code }, label );
					if ( o.code === r.pick ) {
						opt.selected = true;
					}
					select.appendChild( opt );
				} );
			} );
		} );
		var place = box.querySelector( '.lafu-ln-place' );
		if ( place ) {
			place.addEventListener( 'click', function () {
				var shipping = {};
				box.querySelectorAll( 'li[data-item]' ).forEach( function ( li ) {
					var s = li.querySelector( '.lafu-ln-ship' );
					if ( s ) {
						shipping[ li.getAttribute( 'data-item' ) ] = s.value;
					}
				} );
				// eslint-disable-next-line no-alert -- a real order with real money needs an explicit yes.
				if ( ! window.confirm( __( 'Place this order on AliExpress now?', 'lafu-lantern' ) ) ) {
					return;
				}
				place.disabled = true;
				setStatus( bStatus, __( 'Ordering on AliExpress…', 'lafu-lantern' ) );
				var taxInput = box.querySelector( '.lafu-ln-tax' );
				post( 'order', { orderId: orderId, shipping: shipping, taxId: taxInput ? taxInput.value.trim() : '' } ).then( function ( r ) {
					if ( r.ok ) {
						setStatus( bStatus, sprintf( /* translators: %s: AliExpress order numbers */ __( 'Ordered: %s. Pay it in your AliExpress account.', 'lafu-lantern' ), r.orderIds.join( ', ' ) ) );
						// The order is placed: the button becomes the payment link(s) of the new AliExpress order(s).
						var pays = el( 'p', { class: 'lafu-ln-orderbox__pay' } );
						( r.orderIds || [] ).forEach( function ( id, n ) {
							pays.appendChild( el( 'a', { class: 'button button-primary', href: 'https://www.aliexpress.com/p/order/detail.html?orderId=' + encodeURIComponent( id ), target: '_blank', rel: 'noopener noreferrer' }, r.orderIds.length > 1 ? sprintf( /* translators: %d: number of the AliExpress order */ __( 'Pay order %d on AliExpress', 'lafu-lantern' ), n + 1 ) : __( 'Pay on AliExpress', 'lafu-lantern' ) ) );
							pays.appendChild( document.createTextNode( ' ' ) );
						} );
						var desc = place.nextElementSibling;
						if ( desc && desc.classList.contains( 'description' ) ) {
							desc.remove();
						}
						var items = box.querySelector( '.lafu-ln-orderbox__items' );
						if ( items ) {
							items.remove();
						}
						place.replaceWith( pays );
					} else {
						place.disabled = false;
						setStatus( bStatus, r.message || __( 'The order failed.', 'lafu-lantern' ) );
					}
				} );
			} );
		}
		var unknownClear = box.querySelector( '.lafu-ln-unknown-clear' );
		if ( unknownClear ) {
			unknownClear.addEventListener( 'click', function () {
				// eslint-disable-next-line no-alert -- clearing this can lead to a second real order.
				if ( ! window.confirm( __( 'Did you check your AliExpress orders and this order is not there?', 'lafu-lantern' ) ) ) {
					return;
				}
				post( 'order-unknown', { orderId: orderId } ).then( function () {
					window.location.reload();
				} );
			} );
		}
		var refresh = box.querySelector( '.lafu-ln-refresh' );
		if ( refresh ) {
			refresh.addEventListener( 'click', function () {
				refresh.disabled = true;
				setStatus( bStatus, __( 'Checking AliExpress…', 'lafu-lantern' ) );
				post( 'refresh', { orderId: orderId } ).then( function ( r ) {
					refresh.disabled = false;
					setStatus( bStatus, r.message || '' );
					var list = box.querySelector( '.lafu-ln-aeorders' );
					if ( r.records && list ) {
						var tmp = document.createElement( 'div' );
						tmp.innerHTML = r.records; // Server-rendered and escaped.
						list.replaceWith( tmp.firstElementChild || tmp );
					}
				} );
			} );
		}
	}

	/* ---------- Pricing: Apply to all products (preview, then apply in the background) ---------- */
	( function () {
		var panel = document.querySelector( '[data-lafu-ln-reprice]' );
		var field = document.querySelector( 'input[name="default_value"]' );
		if ( ! panel || ! field || ! field.form ) {
			return;
		}
		var form = field.form;
		var out = panel.querySelector( '[data-lafu-ln-reprice-out]' );
		var go = panel.querySelector( '[data-lafu-ln-reprice-go]' );
		var job = panel.querySelector( '[data-lafu-ln-reprice-job]' );
		var bar = job.querySelector( 'progress' );
		var jobText = job.querySelector( '[role=status]' );
		var previewBtn = panel.querySelector( '[data-lafu-ln-reprice-preview]' );
		var startBtn = panel.querySelector( '[data-lafu-ln-reprice-start]' );
		var holdBox = panel.querySelector( '[data-lafu-ln-reprice-hold]' );

		// The form as an object: rule_from[0] style names become arrays, unchecked switches are left out.
		function formValues() {
			var o = {};
			new FormData( form ).forEach( function ( value, name ) {
				var m = /^(\w+)\[(\d+)\]$/.exec( name );
				if ( m ) {
					o[ m[ 1 ] ] = o[ m[ 1 ] ] || {};
					o[ m[ 1 ] ][ m[ 2 ] ] = value;
				} else if ( name.charAt( 0 ) !== '_' && name !== 'action' ) {
					o[ name ] = value;
				}
			} );
			return o;
		}

		function stat( label, value, warn ) {
			var d = el( 'div', { class: 'lafu-ln-reprice__stat' + ( warn ? ' is-warn' : '' ) } );
			d.appendChild( el( 'strong', {}, String( value ) ) );
			d.appendChild( el( 'span', {}, label ) );
			return d;
		}

		function pct( n ) {
			return ( n > 0 ? '+' : '' ) + n + ' %';
		}

		function draw( r ) {
			out.innerHTML = '';
			if ( ! r.ok ) {
				out.appendChild( el( 'p', { class: 'lafu-ln-modal__error', role: 'alert' }, r.message || __( 'The preview failed.', 'lafu-lantern' ) ) );
				return;
			}
			var grid = el( 'div', { class: 'lafu-ln-reprice__stats' } );
			grid.appendChild( stat( __( 'prices change', 'lafu-lantern' ), r.changed + ' / ' + r.items ) );
			grid.appendChild( stat( __( 'go up', 'lafu-lantern' ), r.up ) );
			grid.appendChild( stat( __( 'go down', 'lafu-lantern' ), r.down ) );
			grid.appendChild( stat( __( 'median change', 'lafu-lantern' ), pct( r.change ) ) );
			grid.appendChild( stat( __( 'median margin now', 'lafu-lantern' ), r.marginNow + ' %', r.marginNow < 15 ) );
			grid.appendChild( stat( __( 'median margin after', 'lafu-lantern' ), r.marginNew + ' %', r.marginNew < 15 ) );
			grid.appendChild( stat( __( 'sold at a loss after', 'lafu-lantern' ), r.lossNew, r.lossNew > 0 ) );
			if ( r.limit > 0 ) {
				grid.appendChild( stat( sprintf( /* translators: %d: percent */ __( 'change more than %d %%', 'lafu-lantern' ), r.limit ), r.over, r.over > 0 ) );
			}
			out.appendChild( grid );
			out.appendChild( el( 'p', { class: 'lafu-ln-muted' }, sprintf( /* translators: 1: number sold at a loss today, 2: number of locked prices */ __( 'Margin is what is left after your VAT and what AliExpress really charges you (price, shipping, VAT and duty). Sold at a loss today: %1$d. Locked prices left as they are: %2$d.', 'lafu-lantern' ), r.lossNow, r.locked ) ) );
			if ( r.top && r.top.length ) {
				var wrap = el( 'div', { class: 'lafu-ln-reprice__scroll' } );
				var t = el( 'table', { class: 'lafu-ln-table' } );
				t.appendChild( el( 'caption', {}, __( 'Biggest changes', 'lafu-lantern' ) ) );
				var head = el( 'tr' );
				[ __( 'Product', 'lafu-lantern' ), __( 'Now', 'lafu-lantern' ), __( 'After', 'lafu-lantern' ), __( 'Change', 'lafu-lantern' ) ].forEach( function ( h ) {
					head.appendChild( el( 'th', { scope: 'col' }, h ) );
				} );
				t.appendChild( el( 'thead' ) ).appendChild( head );
				var body = t.appendChild( el( 'tbody' ) );
				r.top.forEach( function ( row ) {
					var tr = el( 'tr' );
					var name = el( 'td' );
					name.appendChild( el( 'a', { href: row.url }, row.name ) );
					tr.appendChild( name );
					tr.appendChild( el( 'td', {}, money( row.now, r.currency ) ) );
					tr.appendChild( el( 'td', {}, money( row.new, r.currency ) ) );
					tr.appendChild( el( 'td', {}, pct( row.pct ) ) );
					body.appendChild( tr );
				} );
				wrap.appendChild( t );
				out.appendChild( wrap );
			}
			go.hidden = false;
		}

		function median( v ) {
			if ( ! v.length ) {
				return 0;
			}
			v.sort( function ( a, b ) {
				return a - b;
			} );
			return Math.round( v[ Math.floor( ( v.length - 1 ) / 2 ) ] );
		}

		// One page of products per request, so a large shop never loads everything at once; the pages add up here.
		previewBtn.addEventListener( 'click', function () {
			previewBtn.disabled = true;
			out.innerHTML = '';
			out.appendChild( el( 'p', { class: 'lafu-ln-muted', role: 'status' }, __( 'Working out every price…', 'lafu-lantern' ) ) );
			var values = formValues();
			var sum = null;
			var read = 0;
			var page = function ( after ) {
				post( 'reprice-preview', { form: values, after: after } ).then( function ( r ) {
					if ( ! r || ! r.ok ) {
						previewBtn.disabled = false;
						draw( r || { ok: false } );
						return;
					}
					if ( ! sum ) {
						sum = r;
					} else {
						[ 'items', 'locked', 'up', 'down', 'same', 'over', 'lossNow', 'lossNew' ].forEach( function ( k ) {
							sum[ k ] += r[ k ];
						} );
						sum.chg = sum.chg.concat( r.chg );
						sum.mnow = sum.mnow.concat( r.mnow );
						sum.mnew = sum.mnew.concat( r.mnew );
						sum.top = sum.top.concat( r.top );
					}
					read += r.read;
					if ( r.next ) {
						out.innerHTML = '';
						out.appendChild( el( 'p', { class: 'lafu-ln-muted', role: 'status' }, sprintf( /* translators: 1: products done, 2: all products */ __( 'Working out every price… %1$d of %2$d products', 'lafu-lantern' ), read, sum.total || 0 ) ) );
						page( r.next );
						return;
					}
					sum.top.sort( function ( a, b ) {
						return Math.abs( b.pct ) - Math.abs( a.pct );
					} );
					sum.top = sum.top.slice( 0, 8 );
					sum.change = median( sum.chg );
					sum.marginNow = median( sum.mnow );
					sum.marginNew = median( sum.mnew );
					sum.changed = sum.up + sum.down;
					previewBtn.disabled = false;
					draw( sum );
				} );
			};
			page( 0 );
		} );

		function follow( r ) {
			if ( ! r || ! r.ok ) {
				return;
			}
			job.hidden = false;
			bar.value = r.total ? Math.round( ( r.done / r.total ) * 100 ) : 100;
			if ( r.status === 'running' ) {
				setStatus( jobText, sprintf( /* translators: 1: items done, 2: all items, 3: prices changed, 4: prices held */ __( '%1$d of %2$d checked, %3$d prices changed, %4$d held', 'lafu-lantern' ), r.done, r.total, r.changed, r.held ) );
				window.setTimeout( function () {
					post( 'reprice-status' ).then( follow );
				}, 3000 );
				return;
			}
			job.querySelector( '[data-lafu-ln-reprice-cancel]' ).hidden = true;
			startBtn.disabled = false;
			setStatus( jobText, sprintf( /* translators: 1: prices changed, 2: prices held */ __( 'Done: %1$d prices changed, %2$d held for your review.', 'lafu-lantern' ), r.changed, r.held ) + ( r.status === 'cancelled' ? ' ' + __( 'Stopped before the end.', 'lafu-lantern' ) : '' ) );
		}

		startBtn.addEventListener( 'click', function () {
			// eslint-disable-next-line no-alert -- changes the prices customers pay.
			if ( ! window.confirm( __( 'Save this pricing and change the prices of all your products now?', 'lafu-lantern' ) ) ) {
				return;
			}
			startBtn.disabled = true;
			job.querySelector( '[data-lafu-ln-reprice-cancel]' ).hidden = false;
			post( 'reprice-start', { form: formValues(), hold: holdBox ? holdBox.checked : false } ).then( follow );
		} );

		job.querySelector( '[data-lafu-ln-reprice-cancel]' ).addEventListener( 'click', function () {
			post( 'reprice-cancel' ).then( follow );
		} );

		if ( panel.getAttribute( 'data-running' ) ) {
			post( 'reprice-status' ).then( follow );
		}
	}() );
	/* ---------- Attributes: keep / map / leave out, term picker, apply to products in the shop ---------- */
	( function () {
		var form = document.querySelector( '.lafu-ln-attrs' );
		if ( ! form ) {
			return;
		}
		var countBox = form.querySelector( '[data-lafu-ln-combo-count]' );
		var countTimer = 0;
		var seq = 0;

		// Say how many values were found, once typing pauses, so screen readers are not flooded.
		function announce( text ) {
			window.clearTimeout( countTimer );
			countTimer = window.setTimeout( function () {
				setStatus( countBox, text );
			}, 600 );
		}

		form.querySelectorAll( '[data-lafu-ln-attr]' ).forEach( function ( box ) {
			var mapBox = box.querySelector( '[data-lafu-ln-attr-map]' );
			box.querySelectorAll( 'input[type=radio]' ).forEach( function ( radio ) {
				radio.addEventListener( 'change', function () {
					mapBox.hidden = radio.value !== 'map' || ! radio.checked;
				} );
			} );
			// Values belong to one attribute: a new attribute clears the picked values.
			box.querySelector( '[data-lafu-ln-attr-tax]' ).addEventListener( 'change', function () {
				box.querySelectorAll( '[data-lafu-ln-combo]' ).forEach( function ( c ) {
					c.querySelector( 'input[role=combobox]' ).value = '';
					c.querySelector( '[data-lafu-ln-combo-value]' ).value = '';
				} );
			} );
		} );

		function combo( wrap ) {
			var input = wrap.querySelector( 'input[role=combobox]' );
			var hidden = wrap.querySelector( '[data-lafu-ln-combo-value]' );
			var list = wrap.querySelector( '[role=listbox]' );
			var tax = wrap.closest( '[data-lafu-ln-attr]' ).querySelector( '[data-lafu-ln-attr-tax]' );
			var items = [];
			var active = -1;
			var timer = 0;
			var chosen = input.value;

			function close() {
				list.hidden = true;
				input.setAttribute( 'aria-expanded', 'false' );
				input.removeAttribute( 'aria-activedescendant' );
				active = -1;
			}

			function mark( i ) {
				var opts = list.querySelectorAll( '[role=option]' );
				opts.forEach( function ( o, n ) {
					o.setAttribute( 'aria-selected', n === i ? 'true' : 'false' );
				} );
				active = i;
				if ( i >= 0 && opts[ i ] ) {
					input.setAttribute( 'aria-activedescendant', opts[ i ].id );
					opts[ i ].scrollIntoView( { block: 'nearest' } );
				} else {
					input.removeAttribute( 'aria-activedescendant' );
				}
			}

			function pick( i ) {
				var t = items[ i ];
				if ( ! t ) {
					return;
				}
				input.value = t.label;
				hidden.value = String( t.id );
				chosen = t.label;
				close();
			}

			function draw( terms ) {
				items = terms;
				list.innerHTML = '';
				terms.forEach( function ( t, n ) {
					var li = el( 'li', { id: list.id + '-' + n, role: 'option', 'aria-selected': 'false' }, t.label );
					li.addEventListener( 'mousedown', function ( e ) {
						e.preventDefault(); // Keep focus in the input.
						pick( n );
					} );
					list.appendChild( li );
				} );
				list.hidden = ! terms.length;
				input.setAttribute( 'aria-expanded', terms.length ? 'true' : 'false' );
				active = -1;
				announce( terms.length ? sprintf( /* translators: %d: number of values */ __( 'Values found: %d.', 'lafu-lantern' ), terms.length ) : __( 'No values found. A new one is made with the AliExpress name.', 'lafu-lantern' ) );
			}

			function load() {
				var mine = ++seq;
				if ( ! tax.value ) {
					announce( __( 'Choose your attribute first.', 'lafu-lantern' ) );
					return;
				}
				post( 'attr-terms', { tax: tax.value, q: input.value.trim() } ).then( function ( r ) {
					if ( mine === seq && document.activeElement === input ) {
						draw( r && r.ok ? r.terms : [] );
					}
				} );
			}

			input.addEventListener( 'input', function () {
				if ( input.value !== chosen ) {
					hidden.value = ''; // Typed text is a search, not a choice.
				}
				window.clearTimeout( timer );
				timer = window.setTimeout( load, 200 );
			} );
			input.addEventListener( 'focus', function () {
				if ( list.hidden ) {
					load();
				}
			} );
			input.addEventListener( 'blur', function () {
				close();
				if ( ! hidden.value ) {
					input.value = '';
					chosen = '';
				}
			} );
			input.addEventListener( 'keydown', function ( e ) {
				var n = items.length;
				if ( e.key === 'ArrowDown' ) {
					e.preventDefault();
					if ( list.hidden ) {
						load();
						return;
					}
					mark( n ? ( active + 1 ) % n : -1 );
				} else if ( e.key === 'ArrowUp' ) {
					e.preventDefault();
					if ( ! list.hidden ) {
						mark( n ? ( active <= 0 ? n - 1 : active - 1 ) : -1 );
					}
				} else if ( e.key === 'Enter' ) {
					if ( ! list.hidden && active >= 0 ) {
						e.preventDefault(); // Pick, do not submit the form.
						pick( active );
					}
				} else if ( e.key === 'Escape' ) {
					if ( ! list.hidden ) {
						e.preventDefault();
						close();
					} else if ( input.value ) {
						input.value = '';
						hidden.value = '';
						chosen = '';
					}
				}
			} );
		}

		form.querySelectorAll( '[data-lafu-ln-combo]' ).forEach( combo );
	}() );

	( function () {
		var panel = document.querySelector( '[data-lafu-ln-attrjob]' );
		if ( ! panel ) {
			return;
		}
		var out = panel.querySelector( '[data-lafu-ln-attrjob-out]' );
		var go = panel.querySelector( '[data-lafu-ln-attrjob-go]' );
		var job = panel.querySelector( '[data-lafu-ln-attrjob-job]' );
		var bar = job.querySelector( 'progress' );
		var jobText = job.querySelector( '[role=status]' );
		var cancelBtn = panel.querySelector( '[data-lafu-ln-attrjob-cancel]' );
		var previewBtn = panel.querySelector( '[data-lafu-ln-attrjob-preview]' );
		var startBtn = panel.querySelector( '[data-lafu-ln-attrjob-start]' );

		previewBtn.addEventListener( 'click', function () {
			previewBtn.disabled = true;
			out.innerHTML = '';
			out.appendChild( el( 'p', { class: 'lafu-ln-muted' }, __( 'Counting…', 'lafu-lantern' ) ) );
			// One page of products per request, so a large shop never loads everything at once.
			var sum = { products: 0, changes: 0, attributes: 0, total: 0 };
			var page = function ( after ) {
				post( 'attr-preview', { after: after } ).then( function ( r ) {
					if ( ! r || ! r.ok ) {
						previewBtn.disabled = false;
						out.innerHTML = '';
						out.appendChild( el( 'p', {}, ( r && r.message ) || __( 'The request failed. Check your connection and try again.', 'lafu-lantern' ) ) );
						return;
					}
					sum.products += r.products;
					sum.changes += r.changes;
					sum.attributes += r.attributes;
					if ( r.total !== undefined ) {
						sum.total = r.total;
					}
					if ( r.next ) {
						out.innerHTML = '';
						out.appendChild( el( 'p', { class: 'lafu-ln-muted', role: 'status' }, sprintf( /* translators: 1: products counted, 2: all products with variants */ __( 'Counting… %1$d of %2$d', 'lafu-lantern' ), sum.products, sum.total ) ) );
						page( r.next );
						return;
					}
					previewBtn.disabled = false;
					out.innerHTML = '';
					out.appendChild( el( 'p', {}, sprintf( /* translators: 1: products that change, 2: all products with variants, 3: attributes that change */ __( '%1$d of %2$d products with variants would change (%3$d attributes).', 'lafu-lantern' ), sum.changes, sum.products, sum.attributes ) ) );
					go.hidden = ! sum.changes;
				} );
			};
			page( 0 );
		} );

		function follow( r ) {
			if ( ! r || ! r.ok ) {
				return;
			}
			job.hidden = false;
			bar.value = r.total ? Math.round( ( r.done / r.total ) * 100 ) : 100;
			if ( r.status === 'running' ) {
				setStatus( jobText, sprintf( /* translators: 1: products done, 2: all products, 3: products changed */ __( '%1$d of %2$d products checked, %3$d changed', 'lafu-lantern' ), r.done, r.total, r.changed ) );
				window.setTimeout( function () {
					post( 'attr-status' ).then( follow );
				}, 3000 );
				return;
			}
			cancelBtn.hidden = true;
			startBtn.disabled = false;
			setStatus( jobText, sprintf( /* translators: %d: products changed */ __( 'Done. Products changed: %d.', 'lafu-lantern' ), r.changed ) + ( r.status === 'cancelled' ? ' ' + __( 'Stopped before the end.', 'lafu-lantern' ) : '' ) );
		}

		startBtn.addEventListener( 'click', function () {
			// eslint-disable-next-line no-alert -- changes products customers see.
			if ( ! window.confirm( __( 'Change the attributes of these products now?', 'lafu-lantern' ) ) ) {
				return;
			}
			startBtn.disabled = true;
			cancelBtn.hidden = false;
			post( 'attr-start' ).then( follow );
		} );

		cancelBtn.addEventListener( 'click', function () {
			post( 'attr-cancel' ).then( follow );
		} );

		if ( panel.getAttribute( 'data-running' ) ) {
			post( 'attr-status' ).then( follow );
		}
	}() );
}() );
