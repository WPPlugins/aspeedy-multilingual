/*
 * Shows the XML sitemap as a readable table in the browser. Search engines read the XML itself and ignore this.
 * Browsers are removing XSL stylesheets, the older way to do this.
 */
document.addEventListener( 'DOMContentLoaded', function () {
	var SM = 'http://www.sitemaps.org/schemas/sitemap/0.9';
	var XHTML = 'http://www.w3.org/1999/xhtml';
	var IMAGE = 'http://www.google.com/schemas/sitemap-image/1.1';
	var root = document.documentElement;
	var isIndex = root.localName === 'sitemapindex';
	var items = root.getElementsByTagNameNS( SM, isIndex ? 'sitemap' : 'url' );

	function el( name, text, parent ) {
		var node = document.createElementNS( XHTML, name );
		if ( text ) {
			node.textContent = text;
		}
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	function value( item, name ) {
		var found = item.getElementsByTagNameNS( SM, name )[ 0 ];
		return found ? found.textContent : '';
	}

	function link( href, parent ) {
		var a = el( 'a', href, parent );
		a.setAttribute( 'href', href );
		return a;
	}

	var html = el( 'html' );
	var head = el( 'head', '', html );
	el( 'title', 'XML Sitemap', head );
	var meta = el( 'meta', '', head );
	meta.setAttribute( 'name', 'viewport' );
	meta.setAttribute( 'content', 'width=device-width, initial-scale=1' );
	el( 'style', 'body{margin:0;padding:32px 20px;font:14px/1.5 Helvetica,Arial,sans-serif;color:#545353;background:#fff}' +
		'main{max-width:1100px;margin:0 auto}h1{margin:0 0 8px;font-size:26px;color:#111}p{margin:0 0 20px}' +
		'table{width:100%;border-collapse:collapse}th{text-align:left;padding:10px 8px;border-bottom:1px solid #000;color:#111;font-size:12px}' +
		'td{padding:9px 8px;border-bottom:1px solid #eee;vertical-align:top;font-size:13px}tbody tr:nth-child(odd){background:#f7f7f7}tbody tr:hover{background:#eef1f8}' +
		'a{color:#da3114;text-decoration:none;overflow-wrap:anywhere}a:hover{text-decoration:underline}a:visited{color:#777}' +
		'.n{white-space:nowrap}.lang{display:inline-block;margin:0 4px 0 0;padding:0 7px;border:1px solid #ccc;border-radius:20px;font-size:11px}' +
		'@media(max-width:600px){.hide{display:none}}', head );

	var main = el( 'main', '', el( 'body', '', html ) );
	el( 'h1', 'XML Sitemap', main );
	el( 'p', 'This file tells search engines which pages of the site to read. ' +
		( isIndex ? 'It contains ' + items.length + ' sitemaps.' : 'It contains ' + items.length + ' addresses.' ), main );

	var table = el( 'table', '', main );
	var headRow = el( 'tr', '', el( 'thead', '', table ) );
	el( 'th', isIndex ? 'Sitemap' : 'URL', headRow );
	if ( ! isIndex ) {
		el( 'th', 'Languages', headRow ).className = 'hide';
		el( 'th', 'Images', headRow ).className = 'hide';
	}
	el( 'th', 'Last modified', headRow ).className = 'n';

	var body = el( 'tbody', '', table );
	Array.prototype.forEach.call( items, function ( item ) {
		var row = el( 'tr', '', body );
		link( value( item, 'loc' ), el( 'td', '', row ) );
		if ( ! isIndex ) {
			var languages = el( 'td', '', row );
			languages.className = 'hide';
			Array.prototype.forEach.call( item.getElementsByTagNameNS( XHTML, 'link' ), function ( alternate ) {
				var a = link( alternate.getAttribute( 'href' ), languages );
				a.textContent = alternate.getAttribute( 'hreflang' );
				a.className = 'lang';
			} );
			var images = el( 'td', String( item.getElementsByTagNameNS( IMAGE, 'image' ).length ), row );
			images.className = 'hide';
		}
		el( 'td', value( item, 'lastmod' ).replace( 'T', ' ' ).slice( 0, 16 ), row ).className = 'n';
	} );

	document.replaceChild( html, root );
} );
