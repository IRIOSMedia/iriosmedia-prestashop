// Markup of PrestaShop's two standard themes, as their templates render it (catalog/_partials/productlist.tpl,
// catalog/_partials/miniatures/product.tpl, the search bar of each one), for the tests.

/** Classic: each miniature in a column of a Bootstrap row */
export function classicMiniature(id, name = `Product ${id}`) {
  const url = `/men/${id}-${id}-product-${id}.html`;
  return `<div class="js-product product col-xs-12 col-sm-6 col-xl-4"><article class="product-miniature js-product-miniature" data-id-product="${id}" data-id-product-attribute="${id}">`
    + `<div class="thumbnail-container"><div class="thumbnail-top"><a href="${url}" class="thumbnail product-thumbnail"><img src="/img/${id}.jpg" alt="${name}"></a>`
    + `<div class="highlighted-informations"><a class="quick-view js-quick-view" href="#" data-link-action="quickview">Quick view</a></div></div>`
    + `<div class="product-description"><h2 class="h3 product-title"><a href="${url}">${name}</a></h2>`
    + `<div class="product-price-and-shipping"><span class="price">23,90 €</span></div></div></div></article></div>`;
}

export function classicListing(ids) {
  return `<section id="main"><section id="products">`
    + `<div id="js-product-list-top" class="row products-selection">1 product</div>`
    + `<div id="js-product-list"><div class="products row">${ids.map((id) => classicMiniature(id)).join("")}</div>`
    + `<nav class="pagination"><ul class="page-list"><li class="current"><a href="?page=1">1</a></li></ul></nav>`
    + `<div class="hidden-md-up text-xs-right up"><a href="#header" class="btn btn-secondary">Back to top</a></div></div>`
    + `<div id="js-product-list-bottom"></div></section></section>`;
}

/** Hummingbird: the miniatures straight in the listing */
export function hummingbirdMiniature(id, name = `Product ${id}`) {
  const url = `/men/${id}-${id}-product-${id}.html`;
  return `<article class="product-miniature js-product-miniature" data-id-product="${id}" data-id-product-attribute="${id}">`
    + `<div class="product-miniature__inner"><div class="product-miniature__top"><a href="${url}" class="product-miniature__thumbnail-link"><img src="/img/${id}.jpg" alt="${name}"></a></div>`
    + `<div class="product-miniature__bottom"><div class="product-miniature__infos"><a class="product-miniature__title" href="${url}">${name}</a>`
    + `<div class="product-miniature__prices"><div class="product-miniature__price">23,90 €</div></div></div>`
    + `<div class="product-miniature__actions"><form class="product-miniature__form" action="/cart" method="post"><button type="submit" class="product-miniature__add btn btn-primary" data-button-action="add-to-cart">Add to cart</button></form></div></div></div></article>`;
}

export function hummingbirdListing(ids) {
  return `<section id="products"><div id="js-product-list-top" class="products-selection">sort</div>`
    + `<div id="js-product-list"><div class="products">${ids.map((id) => hummingbirdMiniature(id)).join("")}</div>`
    + `<div class="products__pagination"><nav class="pagination">1</nav></div></div>`
    + `<div id="js-product-list-bottom"></div></section>`;
}

/** The left column of both themes */
export function withColumns(content) {
  return `<div id="wrapper"><div class="row"><div id="left-column" class="col-md-4 col-lg-3"><div id="search_filters">filters</div></div>`
    + `<div id="content-wrapper" class="js-content-wrapper left-column col-md-8 col-lg-9">${content}</div></div></div>`;
}

/** Classic's ps_searchbar: a form and the jQuery UI autocomplete list it fills */
export function classicSearchBar(rows) {
  return `<div id="search_widget" class="search-widgets"><form method="get" action="/search"><input type="hidden" name="controller" value="search">`
    + `<input type="text" name="s" value="" placeholder="Search our catalog" aria-label="Search"></form></div>`
    + `<ul class="ui-autocomplete ui-front ui-menu" style="display:block">${rows.map((r) => `<li class="ui-menu-item"><a class="ui-menu-item-wrapper" href="${r.url}"><span class="category">Men</span><span class="separator"> &gt; </span><span class="product">${r.name}</span></a></li>`).join("")}</ul>`;
}
