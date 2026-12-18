/*
 * IRIOS Media for PrestaShop — the storefront JS (plain script with no dependencies).
 *
 * DO NOT EDIT: built from js/src (npm run build:js). Each part is a module of its own in that folder: config,
 * context, consent, scripts, session, events, sensitive, revoke, search-ads, ad-info, live-search, display and push.
 *
 * @license GPL-2.0-or-later
 */
(function() {
  // js/src/config.mjs
  var cfg = readConfig();
  function readConfig() {
    var node = document.getElementById("irios-config");
    if (!node) {
      return null;
    }
    try {
      return JSON.parse(node.textContent);
    } catch (e) {
      return null;
    }
  }
  function shouldRun() {
    return !!cfg && (!window.IriosPrestaShop || window.IriosPrestaShop._queued === true);
  }
  function selector(name, fallback) {
    var given = cfg && cfg.selectors && cfg.selectors[name];
    return typeof given === "string" && given.trim() ? given : fallback;
  }
  var LANGUAGE_FORMAT = /^[a-z]{2,3}(-[A-Z]{2,3})?$/;
  function normalizeLanguage(value) {
    if (typeof value !== "string") {
      return null;
    }
    var parts = value.trim().split(/[-_]/);
    var language = parts[0].toLowerCase();
    var tag = parts.length > 1 ? language + "-" + parts[1].toUpperCase() : language;
    if (LANGUAGE_FORMAT.test(tag)) {
      return tag;
    }
    return LANGUAGE_FORMAT.test(language) ? language : null;
  }
  function auctionLanguage() {
    return normalizeLanguage(cfg && cfg.language);
  }
  var SESSION_KEY = "irios_session_id";
  var api = null;
  function setApi(value) {
    api = value;
  }
  function current() {
    return window.IriosPrestaShop === api;
  }
  var DEDUP_MS = 2e3;
  var SENT_KEYS = "irios_sent_events";
  var state = { consent: false, uids: [], ready: false, trackerReady: false, queue: [], recent: {}, lastVariant: null, pageEventsSent: false, earlyContext: null };
  var readyCallbacks = [];
  function onPrestaShop(name, fn) {
    var bind = function() {
      var ps = window.prestashop;
      if (ps && typeof ps.on === "function") {
        ps.on(name, function(event) {
          if (current()) {
            fn(event);
          }
        });
        return true;
      }
      return false;
    };
    if (!bind()) {
      window.addEventListener("load", bind);
    }
  }

  // js/src/sensitive.mjs
  function sensitivePage() {
    return !!(cfg.sensitive && cfg.sensitive.page);
  }
  function sensitiveSearches() {
    return !!(cfg.sensitive && cfg.sensitive.searches);
  }
  function sensitiveAds(pageType) {
    return sensitivePage() || sensitiveSearches() && (pageType === "SEARCH" || pageType === "SEARCH_BAR");
  }
  function sensitiveIds() {
    var ids = {};
    (Array.isArray(cfg.variants) ? cfg.variants : []).forEach(function(v) {
      if (v && v.sensitive) {
        ids[String(v.id)] = true;
      }
    });
    return ids;
  }
  function allowedEvent(event) {
    if (sensitivePage() || event.id === "search" && sensitiveSearches()) {
      return null;
    }
    if (!Array.isArray(event.products)) {
      return event;
    }
    var sensitive = sensitiveIds();
    var products = event.products.filter(function(p) {
      return !(p && sensitive[String(p.id)]);
    });
    if (!products.length) {
      return null;
    }
    return products.length === event.products.length ? event : Object.assign({}, event, { products: products });
  }

  // js/src/session.mjs
  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === "function") {
      return window.crypto.randomUUID();
    }
    return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, function(c) {
      var r = Math.random() * 16 | 0;
      return (c === "x" ? r : r & 3 | 8).toString(16);
    });
  }
  var pageSession = null;
  function sessionId() {
    try {
      var id = window.sessionStorage.getItem(SESSION_KEY);
      if (!id) {
        id = uuid();
        window.sessionStorage.setItem(SESSION_KEY, id);
      }
      return id;
    } catch (e) {
      pageSession = pageSession || uuid();
      return pageSession;
    }
  }
  function adUser(pageType) {
    return state.consent && !sensitiveAds(pageType) ? { uids: state.uids, sessionId: sessionId(), consent: { gdpr: true } } : { uids: [], consent: { gdpr: false } };
  }

  // js/src/events.mjs
  function isDuplicate(event) {
    var key = JSON.stringify([event.id, event.value, event.products]);
    var now = Date.now();
    var last = state.recent[key];
    state.recent[key] = now;
    return last !== void 0 && now - last < DEDUP_MS;
  }
  function send(event) {
    if (isDuplicate(event)) {
      return;
    }
    var payload = {};
    Object.keys(event).forEach(function(k) {
      if (k !== "key") {
        payload[k] = event[k];
      }
    });
    payload.storeId = String(cfg.storeId);
    payload.sessionId = sessionId();
    payload.uids = state.uids;
    payload.consent = { gdpr: true };
    try {
      new window.IriosEvent([payload]);
    } catch (e) {
    }
  }
  function flush() {
    if (!state.consent || !state.trackerReady) {
      return;
    }
    state.queue.splice(0).forEach(send);
  }
  function track(event) {
    if (event && event.id) {
      enqueue(allowedEvent(event));
    }
  }
  function enqueue(event) {
    if (!event || !event.id || state.ready && !state.consent || Array.isArray(event.products) && !event.products.length) {
      return;
    }
    state.queue.push(event);
    flush();
  }
  function pageEvents() {
    var events = [{ id: "page-view", value: window.location.pathname }];
    (cfg.events || []).forEach(function(e) {
      if (e && e.id === "product-view" && e.products && e.products[0]) {
        state.lastVariant = e.products[0].id;
      }
      events.push(e);
    });
    return events;
  }
  function sentKeys() {
    try {
      return JSON.parse(window.sessionStorage.getItem(SENT_KEYS) || "[]");
    } catch (e) {
      return [];
    }
  }
  function pendingEvents(events) {
    if (!Array.isArray(events) || !events.length) {
      return;
    }
    var sent = sentKeys();
    events.forEach(function(e) {
      if (e && e.key && sent.indexOf(e.key) === -1) {
        sent.push(e.key);
        enqueue(e);
      }
    });
    try {
      window.sessionStorage.setItem(SENT_KEYS, JSON.stringify(sent.slice(-50)));
    } catch (e) {
    }
  }
  function chosenVariant(combination) {
    var variants = cfg.variants;
    if (!Array.isArray(variants) || !variants.length) {
      return;
    }
    var variant = null;
    if (combination) {
      variant = variants.find(function(v) {
        return String(v.id).split("-")[1] === String(combination);
      });
    }
    if (!variant) {
      var chosen = {};
      Array.prototype.forEach.call(document.querySelectorAll("select, input"), function(field) {
        var id = (/^group\[(\d+)\]$/.exec(field.name || "") || [])[1];
        if (id && field.value && (field.type !== "radio" || field.checked)) {
          chosen[id] = String(field.value);
        }
      });
      variant = variants.find(function(v) {
        var keys = Object.keys(v.options || {});
        return keys.length && keys.every(function(k) {
          return chosen[k] === String(v.options[k]);
        });
      });
    }
    if (!variant || variant.id === state.lastVariant) {
      return;
    }
    state.lastVariant = variant.id;
    var item = { id: String(variant.id), quantity: 1 };
    if (typeof variant.price === "number" && isFinite(variant.price)) {
      item.price = Math.round(variant.price * 100) / 100;
    }
    track({ id: "product-view", products: [item] });
  }
  if (Array.isArray(cfg.variants) && cfg.variants.length) {
    onPrestaShop("updatedProduct", function(event) {
      chosenVariant(event && event.id_product_attribute);
    });
    document.addEventListener("change", function(e) {
      if (current() && e.target && /^group\[/.test(e.target.name || "")) {
        window.setTimeout(function() {
          chosenVariant();
        }, 1500);
      }
    }, true);
  }
  var cartTimer = null;
  function cartChanged() {
    window.clearTimeout(cartTimer);
    cartTimer = window.setTimeout(refresh, 300);
  }
  onPrestaShop("updateCart", cartChanged);
  function isCartRequest(url) {
    try {
      var u = new URL(url, window.location.href);
      var cart = cfg.urls && cfg.urls.cart ? new URL(cfg.urls.cart, window.location.href).pathname : null;
      return u.host === window.location.host && (u.searchParams.get("controller") === "cart" || !!cart && u.pathname === cart);
    } catch (e) {
      return false;
    }
  }
  if (window.PerformanceObserver) {
    try {
      new window.PerformanceObserver(function(list) {
        var cart = list.getEntries().some(function(entry) {
          return entry.initiatorType !== "navigation" && isCartRequest(entry.name || "");
        });
        if (cart && current() && !(window.prestashop && typeof window.prestashop.on === "function")) {
          cartChanged();
        }
      }).observe({ type: "resource", buffered: false });
    } catch (e) {
    }
  }

  // js/src/push.mjs
  var PUSH_PAGES_KEY = "irios_push_pages";
  var PUSH_VISIT_KEY = "irios_push_visit";
  var PUSH_ASKED_KEY = "irios_push_asked";
  var DAY_MS = 24 * 3600 * 1e3;
  function stored(storage, key) {
    try {
      return window[storage].getItem(key);
    } catch (e) {
      return null;
    }
  }
  function store(storage, key, value) {
    try {
      window[storage].setItem(key, value);
    } catch (e) {
    }
  }
  function pushSupported() {
    return "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
  }
  function rememberAnswer() {
    var answered = function() {
      store("localStorage", PUSH_ASKED_KEY, String(Date.now()));
    };
    var request = window.Notification.requestPermission;
    if (typeof request === "function" && !request.__iriosAnswer) {
      var asking = function() {
        answered();
        return request.apply(window.Notification, arguments);
      };
      asking.__iriosAnswer = true;
      try {
        window.Notification.requestPermission = asking;
      } catch (e) {
      }
    }
    if (!document.__iriosPushNo) {
      document.__iriosPushNo = true;
      document.addEventListener("click", function(event) {
        var target = event.target;
        if (target && target.closest && target.closest(".push-notification-popup__button_no")) {
          answered();
        }
      }, true);
    }
  }
  function pushOnPage() {
    var push = cfg.push;
    if (!push || !state.consent || !pushSupported()) {
      return;
    }
    var pages = Number(stored("sessionStorage", PUSH_PAGES_KEY) || 0) + 1;
    store("sessionStorage", PUSH_PAGES_KEY, String(pages));
    if (window.Notification.permission === "denied" || stored("sessionStorage", PUSH_VISIT_KEY)) {
      return;
    }
    var asked = Number(stored("localStorage", PUSH_ASKED_KEY) || 0);
    if (window.Notification.permission === "default" && Date.now() - asked < Number(push.repeatDays) * DAY_MS) {
      return;
    }
    if (sensitivePage()) {
      return;
    }
    var moment = push.trigger === "after_pages" ? pages >= Number(push.afterPages) : (cfg.page || {}).pageType === "CONFIRMATION";
    if (!moment) {
      return;
    }
    store("sessionStorage", PUSH_VISIT_KEY, "1");
    rememberAnswer();
    navigator.serviceWorker.register(push.serviceWorker, { scope: push.scope }).then(function() {
      return loadLoader();
    }).then(function() {
      if (!window.IriosLoader || !state.consent) {
        return;
      }
      window.__iriosPrestaShopPush = new window.IriosLoader(Object.assign(adUser(), {
        adUnits: [{ id: Number(push.id), auth: push.auth, type: "push" }]
      }));
      var script = document.createElement("script");
      script.text = "window.__iriosPrestaShopPush && window.__iriosPrestaShopPush.render(" + Number(push.id) + ");";
      document.body.appendChild(script);
    }).catch(function() {
    });
  }
  function cancelPush() {
    if (!cfg.push || !("serviceWorker" in navigator)) {
      return;
    }
    try {
      navigator.serviceWorker.getRegistration(cfg.push.serviceWorker).then(function(registration) {
        return registration && registration.pushManager.getSubscription();
      }).then(function(subscription) {
        return subscription && subscription.unsubscribe();
      }).catch(function() {
      });
    } catch (e) {
    }
  }

  // js/src/revoke.mjs
  var BROWSER_COOKIE = "irs1P";
  var pending = null;
  function cookie(name) {
    var match = new RegExp("(?:^|;\\s*)" + name + "=([^;]*)").exec(document.cookie);
    return match ? match[1] : null;
  }
  function hasBrowserId() {
    return !!cookie(BROWSER_COOKIE);
  }
  function clearBrowserId() {
    document.cookie = BROWSER_COOKIE + "=; Max-Age=0; path=/";
  }
  function post(url) {
    if (window.fetch) {
      return window.fetch(url, {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        // still sent if the shopper leaves the page
        headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }
      });
    }
    if (window.navigator && typeof window.navigator.sendBeacon === "function" && window.navigator.sendBeacon(url)) {
      return new Promise(function(resolve) {
        window.setTimeout(resolve, 1e3);
      });
    }
    return Promise.resolve();
  }
  function revoke() {
    if (pending) {
      return pending;
    }
    var url = cfg.urls && cfg.urls.revoke;
    var sent;
    try {
      sent = url ? post(url) : Promise.resolve();
    } catch (e) {
      sent = Promise.resolve();
    }
    pending = Promise.resolve(sent).catch(function() {
    }).then(function() {
      clearBrowserId();
      pending = null;
    });
    return pending;
  }

  // js/src/scripts.mjs
  var scripts = {};
  function loadScript(name) {
    if (!scripts[name]) {
      scripts[name] = new Promise(function(resolve, reject) {
        var s = document.createElement("script");
        s.async = true;
        s.src = "https://" + cfg.jsDomain + "/v1/" + name;
        s.onload = function() {
          resolve();
        };
        s.onerror = function() {
          delete scripts[name];
          reject(new Error(name + " not loaded"));
        };
        document.head.appendChild(s);
      });
    }
    return scripts[name];
  }
  function loadLoader() {
    return window.IriosLoader ? Promise.resolve() : loadScript("irios-loader.js");
  }
  function start() {
    loadScript("irios-tracker.js").then(function() {
      state.trackerReady = !!window.IriosEvent;
      flush();
    }).catch(function() {
    });
  }
  function stop(withdrawn) {
    state.uids = [];
    state.queue = [];
    state.trackerReady = false;
    cancelPush();
    document.cookie = "irsUserData=; Max-Age=0; path=/";
    if (withdrawn) {
      revoke();
    }
    try {
      window.sessionStorage.removeItem(SESSION_KEY);
    } catch (e) {
    }
  }

  // js/src/search-ads.mjs
  var ITEM_SELECTOR = selector("item", ".js-product-miniature, .product-miniature");
  var GRID_SELECTOR = selector("grid", "#js-product-list .products");
  var TITLE_SELECTOR = ".product-title, .product-miniature__title, h2, h3";
  var NOT_RESULTS_SELECTOR = "header, footer, nav, .featured-products, .product-accessories, .modal, .irios-sponsored";
  var REVEAL_CLASS = "irios-ads-ready";
  function nativeOf(ad) {
    return ad ? ad.native || ad.nativee : null;
  }
  function revealResults() {
    document.documentElement.classList.add(REVEAL_CLASS);
  }
  function productIdOf(item) {
    var holder = item.hasAttribute("data-id-product") ? item : item.querySelector("[data-id-product]");
    return holder ? Number(holder.getAttribute("data-id-product")) : 0;
  }
  function cellOf(item, stop2) {
    var cell = item;
    while (cell.parentElement && cell.parentElement !== stop2 && cell.parentElement.children.length === 1 && !cell.parentElement.matches("ul, ol, " + GRID_SELECTOR)) {
      cell = cell.parentElement;
    }
    return cell;
  }
  function holdsItem(el) {
    return el.matches(ITEM_SELECTOR) || !!el.querySelector(ITEM_SELECTOR);
  }
  function findGrid() {
    var item = Array.prototype.find.call(document.querySelectorAll(ITEM_SELECTOR), function(el) {
      return !el.closest(NOT_RESULTS_SELECTOR) && el.parentElement;
    });
    return item ? cellOf(item).parentElement : null;
  }
  function emptyResultsGrid() {
    var listing = document.getElementById("js-product-list");
    var notice = listing && listing.querySelector(".page-not-found, #content.page-not-found, section");
    if (!listing || !notice || listing.querySelector(ITEM_SELECTOR)) {
      return null;
    }
    var list = document.createElement("div");
    list.className = "products row irios-empty-results";
    listing.insertBefore(list, listing.firstChild);
    return list;
  }
  function placeWinners(units, responses) {
    var used = {};
    var placements = [];
    units.forEach(function(unit) {
      var positions = unit.positions.slice().sort(function(a, b) {
        return a - b;
      });
      var winners = responses.filter(function(r) {
        var creative = nativeOf(r);
        return r && Number(r.adUnitId) === Number(unit.adUnit) && creative && creative.product && creative.product.id;
      }).sort(function(a, b) {
        return (a.position || 0) - (b.position || 0);
      });
      var next = 0;
      winners.forEach(function(r) {
        var id = String(nativeOf(r).product.id);
        if (next >= positions.length || used[id]) {
          return;
        }
        used[id] = true;
        placements.push({ position: positions[next++], response: r });
      });
    });
    return placements.sort(function(a, b) {
      return a.position - b.position;
    });
  }
  function requestAds(units, pageType, term, layout) {
    units = (units || []).filter(function(u) {
      return u && u.adUnit && u.auth && u.positions && u.positions.length;
    });
    var language = auctionLanguage();
    if (!units.length || !term || !language || !cfg.urls || !cfg.urls.cards) {
      return Promise.resolve(null);
    }
    return loadLoader().then(function() {
      var loader = new window.IriosLoader(Object.assign(adUser(pageType), {
        pageType: pageType,
        searchQuery: String(term).slice(0, 255),
        language: language,
        adUnits: units.map(function(u) {
          return { id: u.adUnit, auth: u.auth, type: "product", maxAds: u.positions.length };
        })
      }));
      if (typeof loader.getAds === "function") {
        return Promise.all(units.map(function(u) {
          return loader.getAds(u.adUnit);
        })).then(function(lists) {
          return [].concat.apply([], lists);
        });
      }
      return loader.adResponsesPromise;
    }).then(function(responses) {
      var placements = placeWinners(units, responses || []);
      if (!placements.length) {
        return null;
      }
      var ids = placements.map(function(p) {
        return String(nativeOf(p.response).product.id);
      });
      var url = cfg.urls.cards + (cfg.urls.cards.indexOf("?") === -1 ? "?" : "&") + "ids=" + encodeURIComponent(ids.join(",")) + (layout ? "&layout=" + layout : "") + // The cards' add to cart, wishlist and compare go back to this page
      "&return=" + encodeURIComponent(window.location.href);
      return window.fetch(url, { credentials: "same-origin", headers: { Accept: "application/json" } }).then(function(r) {
        return r.ok ? r.json() : { cards: [] };
      }).catch(function() {
        return { cards: [] };
      }).then(function(body) {
        var cards = body && body.cards || [];
        return cards.length ? { placements: placements, cards: cards, html: body.html || "" } : null;
      });
    });
  }
  function placeAt(container, item, position) {
    var visible = Array.prototype.filter.call(container.children, function(el) {
      return el.style.display !== "none" && !el.hidden && ["SCRIPT", "STYLE", "TEMPLATE"].indexOf(el.tagName) === -1;
    });
    var before = visible[position - 1];
    if (before) {
      container.insertBefore(item, before);
    } else {
      container.appendChild(item);
    }
  }
  function insertCards(grid, result) {
    var holder = document.createElement("div");
    holder.innerHTML = result.html;
    var items = Array.prototype.filter.call(holder.querySelectorAll(ITEM_SELECTOR), function(el) {
      return !el.parentElement.closest(ITEM_SELECTOR);
    });
    var byProduct = {};
    items.forEach(function(el) {
      byProduct[productIdOf(el)] = cellOf(el, holder);
    });
    var cardOf = {};
    result.cards.forEach(function(c) {
      cardOf[String(c.id)] = c;
    });
    var placed = [];
    result.placements.forEach(function(p) {
      var card = cardOf[String(nativeOf(p.response).product.id)];
      var source = card && byProduct[Number(card.productId)];
      if (!source) {
        return;
      }
      Array.prototype.forEach.call(grid.children, function(el) {
        if (!el.classList.contains("irios-sponsored") && holdsItem(el) && productIdOf(el) === Number(card.productId)) {
          el.style.display = "none";
        }
      });
      var item = source.cloneNode(true);
      item.classList.add("irios-sponsored");
      placed.push({ item: item, placement: p });
    });
    placed.forEach(function(entry) {
      placeAt(grid, entry.item, entry.placement.position);
      addLabel(entry.item, entry.placement.response);
      trackAd(entry.item, entry.placement.response, "SEARCH");
    });
    return placed.length;
  }
  var search = { result: null };
  function firstPage() {
    var page = /[?&]page=(\d+)/.exec(window.location.search);
    return !page || Number(page[1]) <= 1;
  }
  function renderSearchAds() {
    var page = cfg.page || {};
    var sponsored = cfg.sponsored;
    if (page.pageType !== "SEARCH" || !sponsored || !page.searchQuery || !firstPage()) {
      revealResults();
      return;
    }
    var grid = findGrid() || emptyResultsGrid();
    if (!grid || grid.getAttribute("data-irios-ads")) {
      revealResults();
      return;
    }
    grid.setAttribute("data-irios-ads", "1");
    requestAds(sponsored.units, "SEARCH", page.searchQuery).then(function(result) {
      search.result = result;
      var shown = result ? insertCards(grid, result) : 0;
      if (!shown && grid.classList.contains("irios-empty-results")) {
        grid.remove();
      }
    }).catch(function() {
    }).then(revealResults);
  }
  function restoreSearchAds() {
    var result = search.result;
    if (!result || !firstPage()) {
      return;
    }
    var grid = findGrid();
    if (grid && !grid.getAttribute("data-irios-ads")) {
      grid.setAttribute("data-irios-ads", "1");
      insertCards(grid, result);
    }
  }
  onPrestaShop("updateProductList", function() {
    window.setTimeout(restoreSearchAds, 0);
  });

  // js/src/ad-info.mjs
  var CARD_ACTIONS = "form, .quick-view, .js-quick-view, .wishlist-button-add, .product-miniature__actions, .product-miniature__quickview";
  var PROFILING = ["CUSTOM_PARAM", "SEGMENT", "ADVERTISER_AUDIENCE"];
  function esc(text) {
    var div = document.createElement("div");
    div.textContent = text == null ? "" : String(text);
    return div.innerHTML;
  }
  function adInfoButton(response) {
    var texts = cfg.adInfo || {};
    var button = document.createElement("span");
    button.className = "irios-ad-info";
    button.setAttribute("role", "button");
    button.setAttribute("tabindex", "0");
    button.setAttribute("aria-label", texts.button || "Information about this ad");
    button.title = texts.button || "";
    button.style.cssText = "display:inline-flex;vertical-align:middle;margin-left:0.3em;cursor:pointer;";
    button.innerHTML = '<svg width="1.1em" height="1.1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4M12 8h.01" stroke-linecap="round"></path></svg>';
    var open = function(event) {
      event.preventDefault();
      event.stopPropagation();
      showAdInfo(response);
    };
    button.addEventListener("click", open);
    button.addEventListener("keydown", function(event) {
      if (event.key === "Enter" || event.key === " ") {
        open(event);
      }
    });
    return button;
  }
  function showAdInfo(response) {
    var texts = cfg.adInfo || {};
    var reasons = texts.reasons || {};
    var types = (response && Array.isArray(response.targetingTypes) ? response.targetingTypes : []).filter(function(t, i, all) {
      return reasons[t] && all.indexOf(t) === i;
    });
    var brand = response && (response.brandName || response.advertiserName) || texts.unknown || "";
    var payer = response && (response.advertiserName || response.brandName) || texts.unknown || "";
    var profiling = types.some(function(t) {
      return PROFILING.indexOf(t) !== -1;
    });
    var overlay = document.createElement("div");
    overlay.className = "irios-ad-info-overlay";
    overlay.style.cssText = "position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:16px;";
    overlay.innerHTML = '<div role="dialog" aria-modal="true" aria-labelledby="irios-ad-info-title" style="background:#fff;color:#222;max-width:480px;width:100%;border-radius:12px;padding:24px;position:relative;font-size:15px;line-height:1.55;box-shadow:0 10px 40px rgba(0,0,0,.25)"><button type="button" data-close aria-label="' + esc(texts.ok) + '" style="position:absolute;top:12px;right:12px;background:none;border:0;font-size:24px;line-height:1;cursor:pointer;color:#333">×</button><h2 id="irios-ad-info-title" style="margin:0 0 14px;font-size:20px">' + esc(texts.title) + '</h2><p style="margin:0"><strong>' + esc(texts.why) + "</strong><br>" + esc(texts.because) + '</p><ul style="margin:4px 0 0;padding-left:1.2em">' + (types.length ? types.map(function(t) {
      return "<li>" + esc(reasons[t]) + "</li>";
    }).join("") : "<li>" + esc(texts.noTargeting) + "</li>") + "</ul>" + (profiling ? '<p style="margin:8px 0 0;opacity:.8">' + esc(texts.profiling) + " " + (texts.privacyUrl ? '<a href="' + esc(texts.privacyUrl) + '">' + esc(texts.privacy) + "</a>" : esc(texts.privacy)) + ".</p>" : "") + '<p style="margin:16px 0 0"><strong>' + esc(texts.advertiser) + '</strong></p><ul style="margin:4px 0 0;padding-left:1.2em"><li>' + esc(texts.name) + ": <strong>" + esc(brand) + "</strong></li><li>" + esc(texts.payer) + ": <strong>" + esc(payer) + '</strong></li></ul><div style="text-align:right;margin-top:20px"><button type="button" data-close class="btn btn-primary" style="cursor:pointer">' + esc(texts.ok) + "</button></div></div>";
    var previous = document.activeElement;
    var onKey = function(event) {
      if (event.key === "Escape") {
        close();
      }
    };
    var close = function() {
      overlay.remove();
      document.removeEventListener("keydown", onKey, true);
      if (previous && previous.focus) {
        previous.focus();
      }
    };
    overlay.addEventListener("click", function(event) {
      if (event.target === overlay || event.target.closest && event.target.closest("[data-close]")) {
        close();
      }
    });
    document.addEventListener("keydown", onKey, true);
    document.body.appendChild(overlay);
    var ok = overlay.querySelector(".btn[data-close]");
    if (ok) {
      ok.focus();
    }
  }
  function addLabel(item, response) {
    var label = document.createElement("span");
    label.className = "irios-sponsored-label";
    label.textContent = cfg.sponsored && cfg.sponsored.label || "Sponsored";
    label.appendChild(adInfoButton(response));
    label.style.cssText = "display:block;white-space:nowrap;font-size:0.75em;opacity:0.7;margin:0.25em 0;";
    var title = item.querySelector(TITLE_SELECTOR);
    if (title && title.parentNode) {
      var style = window.getComputedStyle(title);
      label.style.textAlign = style.textAlign || "";
      label.style.color = style.color || "";
      if (parseFloat(style.fontSize)) {
        label.style.fontSize = Math.max(11, parseFloat(style.fontSize) * 0.75) + "px";
      }
      title.parentNode.insertBefore(label, title);
    } else {
      item.insertBefore(label, item.firstChild);
    }
  }
  function trackAd(item, response, pageType) {
    loadLoader().then(function() {
      var urls = nativeOf(response).trackingUrls || {};
      if (typeof window.IriosTracker !== "function") {
        return;
      }
      var user = adUser(pageType);
      var units = [Object.assign({}, user, {
        element: item,
        "tracking-load": urls.loadTrackingUrl,
        "tracking-view": urls.viewTrackingUrl,
        loadUrls: urls.loadTrackingUrl,
        viewUrls: urls.viewTrackingUrl
      })];
      if (urls.clickTrackingUrl) {
        Array.prototype.forEach.call(item.querySelectorAll("a[href]"), function(link) {
          if (!link.closest(CARD_ACTIONS) && link.getAttribute("href") !== "#") {
            units.push(Object.assign({}, user, {
              element: link,
              "tracking-click": urls.clickTrackingUrl,
              clickUrls: urls.clickTrackingUrl
            }));
          }
        });
      }
      try {
        new window.IriosTracker(units);
      } catch (e) {
      }
    }).catch(function() {
    });
  }

  // js/src/display.mjs
  var DESKTOP_FROM = 768;
  var CATEGORY_POSITIONS = ["category_sidebar", "category_before_products", "category_in_grid", "category_after_products"];
  var PRODUCT_POSITIONS = ["product_before_description", "product_before_related"];
  var SIDEBAR_SELECTOR = selector("sidebar", "#left-column");
  var LISTING_CONTROLS_SELECTOR = selector("listingControls", ".pagination, .products__pagination, #js-product-list-bottom, .up");
  var PRODUCT_TABS_SELECTOR = selector("productTabs", ".product-page .tabs, #product .tabs, #product_accordion, .product__accordion");
  var RELATED_SELECTOR = selector("related", ".product-accessories, .featured-products, .product-accessories__list");
  var MANUAL_SELECTOR = ".irios-display[data-tag], [data-irios-display]";
  function forThisDevice(device) {
    return !device || device === "all" || window.innerWidth >= DESKTOP_FROM === (device === "desktop");
  }
  function displaySlot(row) {
    var slot = document.createElement("div");
    slot.className = "irios-banner";
    slot.setAttribute("data-tag", row.tag);
    slot.setAttribute("data-ad-unit", String(row.id));
    slot.setAttribute("data-auth", row.auth);
    slot.setAttribute("data-type", row.type === "video" ? "video" : "banner");
    slot.style.cssText = "display:flex;flex-direction:column;align-items:center;clear:both;margin:0;";
    return slot;
  }
  function inGridTarget(existing) {
    var grid = findGrid();
    if (!grid) {
      return null;
    }
    var products = Array.prototype.filter.call(grid.children, holdsItem);
    var after = products[Math.min(Number(cfg.displayInGridAfter) || 6, products.length) - 1];
    if (!after || after === products[products.length - 1]) {
      return null;
    }
    var item = existing || document.createElement(grid.tagName === "UL" || grid.tagName === "OL" ? "li" : "div");
    if (!existing) {
      item.className = "irios-banner-grid-item";
      item.style.cssText = "grid-column:1/-1;width:100%;flex:0 0 100%;max-width:100%;float:none;clear:both;list-style:none;";
      inGrid.holder = item;
    }
    grid.insertBefore(item, after.nextSibling);
    return { parent: item, before: null };
  }
  var inGrid = { holder: null };
  function positionTarget(position) {
    if (position === "category_sidebar") {
      var sidebar = document.querySelector(SIDEBAR_SELECTOR);
      return sidebar && { parent: sidebar, before: null };
    }
    if (position === "category_before_products") {
      var first = findGrid();
      var listing = first && (first.closest("#js-product-list") || first);
      return listing && { parent: listing.parentNode, before: listing };
    }
    if (position === "category_in_grid") {
      return inGridTarget();
    }
    if (position === "category_after_products") {
      var grid = findGrid();
      var after = grid && (grid.closest("#js-product-list") || grid);
      while (after && after.nextElementSibling && after.nextElementSibling.matches(LISTING_CONTROLS_SELECTOR)) {
        after = after.nextElementSibling;
      }
      return after && { parent: after.parentNode, before: after.nextSibling };
    }
    if (position === "product_before_description") {
      var tabs = Array.prototype.find.call(document.querySelectorAll(PRODUCT_TABS_SELECTOR), function(el) {
        return !el.closest(RELATED_SELECTOR);
      });
      return tabs && { parent: tabs.parentNode, before: tabs };
    }
    if (position === "product_before_related") {
      var related = document.querySelector(RELATED_SELECTOR);
      return related && { parent: related.parentNode, before: related };
    }
    return null;
  }
  var displayPlaced = false;
  var PAGE_TYPES = ["HOMEPAGE", "MERCHANDISING", "CHECKOUT", "CONFIRMATION", "AI_ASSISTANT", "PROMOTIONS"];
  function pageHasDisplay() {
    var rows = (Array.isArray(cfg.display) ? cfg.display : []).filter(function(r) {
      return forThisDevice(r.device);
    });
    var pageType = (cfg.page || {}).pageType;
    var positions = pageType === "CATEGORY" ? CATEGORY_POSITIONS : pageType === "PRODUCT_DETAIL" ? PRODUCT_POSITIONS : [];
    return rows.some(function(r) {
      return positions.indexOf(r.position) !== -1;
    }) || Array.prototype.some.call(document.querySelectorAll(MANUAL_SELECTOR), function(widget) {
      return rows.some(function(r) {
        return r.tag === manualTag(widget);
      });
    });
  }
  function manualTag(el) {
    return String(el.getAttribute("data-tag") || el.getAttribute("data-irios-display") || "").trim().toLowerCase();
  }
  function displaySlots() {
    var rows = Array.isArray(cfg.display) ? cfg.display : [];
    var pageType = (cfg.page || {}).pageType;
    var positions = displayPlaced ? [] : pageType === "CATEGORY" ? CATEGORY_POSITIONS : pageType === "PRODUCT_DETAIL" ? PRODUCT_POSITIONS : [];
    displayPlaced = true;
    var slots = [];
    rows.forEach(function(row) {
      if (positions.indexOf(row.position) === -1 || !forThisDevice(row.device)) {
        return;
      }
      var target = positionTarget(row.position);
      if (target) {
        var slot = displaySlot(row);
        target.parent.insertBefore(slot, target.before);
        slots.push(slot);
      }
    });
    Array.prototype.forEach.call(document.querySelectorAll(MANUAL_SELECTOR), function(widget) {
      if (widget.hasAttribute("data-irios-rendered")) {
        return;
      }
      widget.setAttribute("data-irios-rendered", "1");
      var row = rows.find(function(r) {
        return r.tag === manualTag(widget);
      });
      if (!row || !forThisDevice(row.device)) {
        return;
      }
      var slot = displaySlot(row);
      var pageType2 = String(widget.getAttribute("data-page-type") || widget.getAttribute("data-irios-page-type") || "").trim().toUpperCase();
      if (PAGE_TYPES.indexOf(pageType2) !== -1) {
        slot.setAttribute("data-page-type", pageType2);
      }
      widget.appendChild(slot);
      slots.push(slot);
    });
    return slots;
  }
  function displayContext(slots) {
    var page = cfg.page || {};
    var pageType = page.pageType || "";
    if (!pageType) {
      slots.some(function(slot) {
        pageType = slot.getAttribute("data-page-type") || "";
        return !!pageType;
      });
    }
    var language = auctionLanguage();
    if (!pageType || !language) {
      return null;
    }
    var context = { pageType: pageType, language: language };
    if (pageType === "SEARCH") {
      context.searchQuery = String(page.searchQuery || "").trim().slice(0, 255);
      return context.searchQuery ? context : null;
    }
    if (pageType === "CATEGORY" || pageType === "PRODUCT_DETAIL") {
      context.category = page.category || [];
      return context.category.length ? context : null;
    }
    return context;
  }
  function renderDisplay() {
    var slots = displaySlots();
    if (!slots.length) {
      return;
    }
    var context = displayContext(slots);
    if (!context) {
      slots.forEach(function(slot) {
        slot.remove();
      });
      return;
    }
    var units = {};
    slots.forEach(function(slot) {
      units[slot.getAttribute("data-ad-unit")] = { auth: slot.getAttribute("data-auth"), type: slot.getAttribute("data-type") };
    });
    loadLoader().then(function() {
      window.__iriosPrestaShopDisplay = new window.IriosLoader(Object.assign(adUser(context.pageType), context, {
        adUnits: Object.keys(units).map(function(id) {
          return { id: Number(id), auth: units[id].auth, type: units[id].type };
        })
      }));
      slots.forEach(function(slot) {
        var script = document.createElement("script");
        script.text = "window.__iriosPrestaShopDisplay && window.__iriosPrestaShopDisplay.render(" + Number(slot.getAttribute("data-ad-unit")) + ");";
        slot.appendChild(script);
        labelDisplay(slot);
      });
    }).catch(function() {
      slots.forEach(function(slot) {
        slot.remove();
      });
    });
  }
  function labelDisplay(slot) {
    var loader = window.__iriosPrestaShopDisplay;
    if (!loader || typeof loader.getAds !== "function") {
      return;
    }
    loader.getAds(Number(slot.getAttribute("data-ad-unit"))).then(function(ads) {
      if (!ads || !ads.length) {
        var holder = slot.closest(".irios-banner-grid-item");
        if (holder && holder === inGrid.holder) {
          inGrid.holder = null;
        }
        (holder || slot).remove();
        return;
      }
      if (slot.querySelector(".irios-sponsored-label")) {
        return;
      }
      var label = document.createElement("span");
      label.className = "irios-sponsored-label";
      label.textContent = cfg.sponsored && cfg.sponsored.label || cfg.sponsoredLabel || "Sponsored";
      label.style.cssText = "display:block;white-space:nowrap;text-align:right;font-size:11px;opacity:0.7;margin:0 0 0.25em;box-sizing:border-box;max-width:100%;";
      var creative = ads[0].banner || ads[0].video || {};
      if (Number(creative.width)) {
        label.style.width = Number(creative.width) + "px";
      }
      label.appendChild(adInfoButton(ads[0]));
      slot.insertBefore(label, slot.firstChild);
      slot.style.margin = slot.closest(".irios-banner-grid-item") ? "1em 0" : "1.5em 0";
      fitLabelToCreative(slot, label);
    }, function() {
    });
  }
  function fitLabelToCreative(slot, label) {
    var box = null;
    var fit = function() {
      box = box || Array.prototype.find.call(slot.children, function(el) {
        return el !== label && el.tagName !== "SCRIPT" && el.offsetWidth > 0;
      });
      if (!box) {
        return false;
      }
      var natural = Math.max(box.offsetWidth, box.scrollWidth);
      var room = slot.clientWidth;
      var scale = room > 0 && natural > room ? room / natural : 1;
      box.style.alignSelf = scale < 1 ? "flex-start" : "";
      box.style.transformOrigin = scale < 1 ? "top left" : "";
      box.style.transform = scale < 1 ? "scale(" + scale + ")" : "";
      box.style.marginBottom = scale < 1 ? -Math.round(box.offsetHeight * (1 - scale)) + "px" : "";
      label.style.width = Math.round(natural * scale) + "px";
      if (window.ResizeObserver && !slot.__iriosResize) {
        slot.__iriosResize = new window.ResizeObserver(fit);
        slot.__iriosResize.observe(slot);
        slot.__iriosResize.observe(box);
      }
      return true;
    };
    if (fit() || !window.MutationObserver) {
      return;
    }
    var observer = new window.MutationObserver(function() {
      if (fit()) {
        observer.disconnect();
      }
    });
    observer.observe(slot, { childList: true, subtree: true });
    window.setTimeout(function() {
      observer.disconnect();
    }, 1e4);
  }
  function restoreInGrid() {
    var holder = inGrid.holder;
    if (holder && !document.body.contains(holder) && !inGridTarget(holder)) {
      inGrid.holder = null;
    }
  }
  onPrestaShop("updateProductList", function() {
    window.setTimeout(restoreInGrid, 0);
  });

  // js/src/context.mjs
  function fetchContext() {
    var early = state.earlyContext;
    state.earlyContext = null;
    if (early) {
      return early.then(fromAnswer, function() {
        return fromAnswer(null);
      });
    }
    if (!window.fetch || !cfg.urls || !cfg.urls.context) {
      return Promise.resolve({ consent: cfg.consentMode === "always", uids: [], unknown: true });
    }
    return window.fetch(cfg.urls.context, {
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }
    }).then(function(r) {
      return r.ok ? r.json() : null;
    }).then(fromAnswer).catch(function() {
      return fromAnswer(null);
    });
  }
  function fromAnswer(answer) {
    return answer && typeof answer.consent === "boolean" && !answer.unknown ? answer : { consent: false, uids: [], unknown: true };
  }
  function refresh() {
    return fetchContext().then(apply);
  }
  function apply(context) {
    var consent = !!(context && context.consent);
    var answered = !(context && context.unknown);
    state.uids = consent && Array.isArray(context.uids) ? context.uids : [];
    if (consent && !state.consent) {
      start();
    } else if (!consent && state.consent) {
      stop(answered);
    } else if (!consent && answered && hasBrowserId()) {
      revoke();
    }
    state.consent = consent;
    var first = !state.ready;
    state.ready = true;
    if (!consent) {
      state.queue = [];
    } else {
      if (!state.pageEventsSent) {
        state.pageEventsSent = true;
        pageEvents().forEach(track);
        safe(pushOnPage);
      }
      pendingEvents(context.events);
    }
    flush();
    if (first) {
      safe(renderSearchAds);
      safe(renderDisplay);
      readyCallbacks.splice(0).forEach(function(fn) {
        safe(fn);
      });
    }
    return state;
  }
  function safe(fn) {
    try {
      fn(state);
    } catch (e) {
    }
  }

  // js/src/consent.mjs
  function setConsent(granted) {
    if (cfg.consentMode === "external" && storeConsent(granted)) {
      refresh();
    }
  }
  function storeConsent(granted) {
    if (cfg.consentMode !== "external" && cfg.consentMode !== "google_consent_mode") {
      return false;
    }
    var value = granted ? "1" : "0";
    if (storedConsent() === value && cfg.consentMode === "google_consent_mode") {
      return false;
    }
    var secure = window.location.protocol === "https:" ? "; Secure" : "";
    document.cookie = cfg.consentCookie + "=" + value + "; Max-Age=31536000; path=/; SameSite=Lax" + secure;
    return true;
  }
  function storedConsent() {
    var match = new RegExp("(?:^|;\\s*)" + (cfg.consentCookie || "irios_consent") + "=([^;]*)").exec(document.cookie);
    return match && (match[1] === "1" || match[1] === "0") ? match[1] : null;
  }
  function earlyCalls() {
    var early = window.IriosPrestaShop;
    return early && early._queued === true && Array.isArray(early._queue) ? early._queue.slice() : [];
  }
  function earlyContext() {
    var early = window.IriosPrestaShop;
    return early && early._queued === true && early._context && typeof early._context.then === "function" ? early._context : null;
  }
  var gcm = { layer: null, read: 0, defaults: {}, updates: {}, updated: false };
  function consentCommand(entry) {
    if (!entry || typeof entry !== "object" || entry[0] !== "consent") {
      return null;
    }
    var type = entry[1];
    var params = entry[2];
    return (type === "default" || type === "update") && params && typeof params === "object" ? [type, params] : null;
  }
  var SIGNALS = ["ad_storage", "ad_user_data", "ad_personalization"];
  function readConsentMode() {
    var layer = window.dataLayer;
    if (!Array.isArray(layer)) {
      return false;
    }
    if (layer !== gcm.layer) {
      gcm.layer = layer;
      gcm.read = 0;
    }
    var read = false;
    for (; gcm.read < layer.length; gcm.read++) {
      var command = consentCommand(layer[gcm.read]);
      if (!command) {
        continue;
      }
      read = true;
      SIGNALS.forEach(function(signal) {
        var value = command[1][signal];
        if (value !== "granted" && value !== "denied") {
          return;
        }
        if (command[0] === "update") {
          gcm.updates[signal] = value;
          gcm.updated = true;
        } else if (gcm.defaults[signal] !== "denied") {
          gcm.defaults[signal] = value;
        }
      });
    }
    return read;
  }
  function consentModeAnswer() {
    var merged = {};
    SIGNALS.forEach(function(signal) {
      merged[signal] = gcm.updates[signal] || gcm.defaults[signal];
    });
    if (!merged.ad_storage) {
      return null;
    }
    return merged.ad_storage === "granted" && merged.ad_user_data !== "denied" && merged.ad_personalization !== "denied";
  }
  function applyConsentMode() {
    if (!readConsentMode()) {
      return false;
    }
    var answer = consentModeAnswer();
    if (answer === null || !gcm.updated && (answer === false || storedConsent() !== null)) {
      return false;
    }
    return storeConsent(answer);
  }
  if (cfg && cfg.consentMode === "google_consent_mode") {
    window.setInterval(function() {
      var changed = applyConsentMode();
      var stored2 = storedConsent();
      var elsewhere = seen !== void 0 && stored2 !== seen;
      seen = stored2;
      if (changed || elsewhere) {
        refresh();
      }
    }, 1e3);
  }
  var seen;

  // js/src/live-search.mjs
  var live = { ads: {}, typedInput: null, timer: null, prefetch: null };
  var LIVE_HOLD_MS = 600;
  var SEARCH_INPUT = 'input[name="s"], input[type="search"]';
  var LIVE_DROPDOWN = '.ui-autocomplete, .js-search-results, .search-results, [class*="autocomplete"], [class*="search-result"], [class*="suggest"]';
  function liveUnits() {
    return cfg.sponsored && cfg.sponsored.liveSearch;
  }
  function liveSearchEnabled() {
    return !!liveUnits() && state.ready;
  }
  function takeLiveAds(term) {
    var pending2 = live.ads[term] || requestAds(liveUnits(), "SEARCH_BAR", term, "data").catch(function() {
      return null;
    });
    delete live.ads[term];
    return pending2;
  }
  function isSearchInput(el) {
    return el instanceof Element && el.matches(SEARCH_INPUT);
  }
  function normalizeUrl(url) {
    try {
      var u = new URL(url, window.location.href);
      return (u.host + u.pathname).replace(/\/+$/, "");
    } catch (e) {
      return "";
    }
  }
  function isProductLink(a) {
    try {
      var u = new URL(a.href, window.location.href);
      return u.host === window.location.host && (u.searchParams.get("controller") === "product" || /\/\d+(-\d+)?-[^/]+\.html$/.test(u.pathname));
    } catch (e) {
      return false;
    }
  }
  function autocompleteItem(row) {
    var $ = window.jQuery;
    return $ && row ? $(row).data("ui-autocomplete-item") : null;
  }
  function linkAutocompleteRows() {
    Array.prototype.forEach.call(document.querySelectorAll(".ui-autocomplete .ui-menu-item a:not([href])"), function(a) {
      var item = autocompleteItem(a.closest(".ui-menu-item"));
      var url = item && (item.url || item.link);
      if (url) {
        a.setAttribute("href", url);
      }
    });
  }
  function itemOf(container, el) {
    while (el && el.parentElement !== container) {
      el = el.parentElement;
    }
    return el;
  }
  function cloneRow(template, templateUrl, card) {
    var row = template.cloneNode(true);
    row.classList.add("irios-sponsored");
    row.removeAttribute("id");
    row.style.display = "";
    var title = "";
    Array.prototype.forEach.call(template.querySelectorAll("a[href]"), function(a) {
      if (normalizeUrl(a.href) !== templateUrl) {
        return;
      }
      [a].concat(Array.prototype.slice.call(a.querySelectorAll("*"))).forEach(function(el) {
        var text = el.children.length ? "" : el.textContent.trim();
        if (text.length > title.length && !el.closest('[class*="price"]')) {
          title = text;
        }
      });
    });
    Array.prototype.forEach.call(row.querySelectorAll("a[href]"), function(a) {
      if (normalizeUrl(a.href) === templateUrl) {
        a.setAttribute("href", card.link);
      }
    });
    var img = row.querySelector("img");
    if (img && card.image) {
      img.setAttribute("src", card.image);
      img.removeAttribute("srcset");
      img.setAttribute("alt", card.title);
    }
    Array.prototype.forEach.call(row.querySelectorAll("*"), function(el) {
      if (title && !el.children.length && el.textContent.trim() === title) {
        el.textContent = card.title;
      }
    });
    var price = row.querySelector('[class*="price"]');
    if (price) {
      price.innerHTML = card.priceHtml || "";
    }
    var item = autocompleteItem(template);
    if (item) {
      window.jQuery(row).data("ui-autocomplete-item", Object.assign({}, item, {
        url: card.link,
        link: card.link,
        canonical_url: card.link,
        name: card.title
      }));
    }
    return row;
  }
  document.addEventListener("input", function(e) {
    if (!current() || !isSearchInput(e.target) || !liveSearchEnabled()) {
      return;
    }
    live.typedInput = e.target;
    var term = e.target.value.trim();
    window.clearTimeout(live.prefetch);
    if (term) {
      live.prefetch = window.setTimeout(function() {
        live.ads = {};
        live.ads[term] = requestAds(liveUnits(), "SEARCH_BAR", term, "data").catch(function() {
          return null;
        });
      }, 250);
    }
  }, true);
  function scanLiveSearch() {
    var input = live.typedInput;
    var term = input ? input.value.trim() : "";
    if (!term || !liveSearchEnabled()) {
      return;
    }
    var form = input.closest("form") || document;
    linkAutocompleteRows();
    var links = Array.prototype.filter.call(document.querySelectorAll("a[href]"), function(a) {
      return isProductLink(a) && a.offsetParent !== null && !a.closest(".irios-sponsored, [data-irios-ads]") && (form.contains(a) || a.closest(LIVE_DROPDOWN));
    });
    if (!links.length) {
      return;
    }
    var container = links[0].parentElement;
    var other = links.find(function(a) {
      return normalizeUrl(a.href) !== normalizeUrl(links[0].href);
    });
    if (other) {
      while (container && !container.contains(other)) {
        container = container.parentElement;
      }
    } else {
      var node = links[0];
      while (node.parentElement && node.parentElement.children.length < 2) {
        node = node.parentElement;
      }
      container = node.parentElement;
    }
    var template = container && itemOf(container, links[0]);
    if (!container || !template || container.getAttribute("data-irios-live-term") === term && container.__iriosRow && container.__iriosRow.parentElement === container) {
      return;
    }
    container.setAttribute("data-irios-live-term", term);
    Array.prototype.forEach.call(container.querySelectorAll(":scope > .irios-sponsored"), function(el) {
      el.remove();
    });
    Array.prototype.forEach.call(container.querySelectorAll(":scope > [data-irios-hidden]"), function(el) {
      el.style.display = "";
      el.removeAttribute("data-irios-hidden");
    });
    container.__iriosRow = template;
    var templateUrl = normalizeUrl(links[0].href);
    container.style.transition = "none";
    container.style.opacity = "0";
    var release = function() {
      container.style.transition = "opacity .15s ease-in";
      container.style.opacity = "";
    };
    var hold = window.setTimeout(release, LIVE_HOLD_MS);
    takeLiveAds(term).then(function(result) {
      window.clearTimeout(hold);
      if (!result || container.getAttribute("data-irios-live-term") !== term || container.__iriosRow !== template || !container.isConnected) {
        return;
      }
      var card = result.cards.find(function(c) {
        return String(c.id) === String(nativeOf(result.placements[0].response).product.id);
      });
      if (!card || !card.link) {
        return;
      }
      Array.prototype.forEach.call(container.children, function(row2) {
        var link = row2.querySelector("a[href]");
        if (link && normalizeUrl(link.href) === normalizeUrl(card.link)) {
          row2.style.display = "none";
          row2.setAttribute("data-irios-hidden", "1");
        }
      });
      var row = cloneRow(template, templateUrl, card);
      placeAt(container, row, 1);
      addLabel(row, result.placements[0].response);
      trackAd(row, result.placements[0].response, "SEARCH_BAR");
    }).catch(function() {
    }).then(release);
  }
  if (window.MutationObserver && cfg.sponsored && cfg.sponsored.liveSearch) {
    new window.MutationObserver(function() {
      if (current()) {
        window.clearTimeout(live.timer);
        live.timer = window.setTimeout(scanLiveSearch, 50);
      }
    }).observe(document.body, { childList: true, subtree: true });
  }

  // js/src/index.mjs
  if (shouldRun()) {
    early = earlyCalls();
    headContext = earlyContext();
    answered = cfg.consentMode === "external" && early.some(function(call) {
      return call && call[0] === "setConsent";
    });
    window.IriosPrestaShop = {
      setConsent: setConsent,
      /** Sends a custom event ({id, value} or {id, products}); only with consent */
      track: track,
      /** Runs fn(state) once consent and uids are known */
      onReady: function(fn) {
        if (state.ready) {
          safe(fn);
        } else {
          readyCallbacks.push(fn);
        }
      },
      // Used by the other parts of this file (events, ads, display, push) and by the tests
      _internal: {
        cfg: cfg,
        state: state,
        adUser: adUser,
        loadLoader: loadLoader,
        sessionId: sessionId,
        refresh: refresh,
        renderSearchAds: renderSearchAds,
        scanLiveSearch: scanLiveSearch,
        renderDisplay: renderDisplay
      }
    };
    setApi(window.IriosPrestaShop);
    changed = false;
    early.forEach(function(call) {
      if (call && call[0] === "setConsent" && cfg.consentMode === "external") {
        changed = storeConsent(call[1] && call[1][0]) || changed;
      }
    });
    if (cfg.consentMode === "google_consent_mode") {
      try {
        changed = applyConsentMode() || changed;
      } catch (e) {
      }
    }
    state.earlyContext = answered || changed ? null : headContext;
    early.forEach(function(call) {
      var fn = call && (call[0] === "track" || call[0] === "onReady") && window.IriosPrestaShop[call[0]];
      if (fn) {
        try {
          fn.apply(null, call[1] || []);
        } catch (e) {
        }
      }
    });
    try {
      sponsored = (cfg.page || {}).pageType === "SEARCH" && cfg.sponsored && cfg.sponsored.units && cfg.sponsored.units.length;
      if (sponsored || pageHasDisplay()) {
        loadLoader().catch(function() {
        });
      }
    } catch (e) {
    }
    refresh();
  }
  var early;
  var headContext;
  var answered;
  var changed;
  var sponsored;
})();
