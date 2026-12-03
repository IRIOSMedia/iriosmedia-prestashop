// Runs the storefront JS (iriosmedia/views/js/irios.js) in jsdom with a given configuration and the answer of the
// visitor context (front controller "context").
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { afterAll, vi } from "vitest";

// From the repo root (npm test): in jsdom import.meta.url is not a file URL
const SOURCE = readFileSync(resolve("iriosmedia/views/js/irios.js"), "utf8");

/** The inline queue exactly as the page prints it (Storefront::QUEUE_SCRIPT). */
export const QUEUE_SCRIPT = /QUEUE_SCRIPT = <<<'JS'\n([\s\S]*?)\nJS;/.exec(readFileSync(resolve("iriosmedia/src/Storefront.php"), "utf8"))[1];

// jsdom does not run the inline <script> that renders a Display placement in this realm: run it here, with the
// script as the "current script" (what the IRIOS loader uses to find the slot)
const nativeAppendChild = window.Element.prototype.appendChild;
window.Element.prototype.appendChild = function (node) {
  const result = nativeAppendChild.call(this, node);
  if (node && node.tagName === "SCRIPT" && !node.src && !node.type && node.text && this !== document.head) {
    window.__currentScript = node;
    try {
      window.eval(node.text);
    } finally {
      window.__currentScript = null;
    }
  }
  return result;
};

// Observers and timers of a test's page must not act on the next one nor after jsdom is closed
const observers = [];
const NativeObserver = window.MutationObserver;
window.MutationObserver = class extends NativeObserver {
  constructor(callback) {
    super(callback);
    observers.push(this);
  }
};
afterAll(() => observers.splice(0).forEach((o) => o.disconnect()));

const intervals = [];
const nativeSetInterval = window.setInterval.bind(window);
window.setInterval = (...args) => {
  const id = nativeSetInterval(...args);
  intervals.push(id);
  return id;
};
afterAll(() => intervals.splice(0).forEach((id) => clearInterval(id)));

// jsdom does not load external scripts: the IRIOS tracker "loads" at once and records the events in `sent`; the
// loader answers each auction with `ads` (a function of the request) and records the requests and trackers
function fakeScripts(sent, auctions, tracked, ads) {
  const append = document.head.appendChild.bind(document.head);
  document.head.appendChild = (node) => {
    const result = append(node);
    if (node.tagName === "SCRIPT" && /irios-tracker\.js$/.test(node.src)) {
      window.IriosEvent = function (events) {
        sent.push(...events);
      };
      setTimeout(() => node.onload && node.onload(), 0);
    }
    if (node.tagName === "SCRIPT" && /irios-loader\.js$/.test(node.src)) {
      window.IriosLoader = function (request) {
        // Like irios-loader.js: an auction with a banner, video or product ad unit needs a valid language
        const pushOnly = (request.adUnits || []).every((u) => u.type === "push");
        if (!pushOnly && (typeof request.language !== "string" || !/^[a-z]{2,3}(-[A-Z]{2,3})?$/.test(request.language))) {
          auctions.rejected = (auctions.rejected || 0) + 1;
          throw new TypeError("language is mandatory unless all adUnits are push");
        }
        auctions.push(request);
        const responses = ads(request);
        this.getAds = (id) => Promise.resolve(responses.filter((r) => Number(r.adUnitId) === Number(id)));
        // render() into the slot of the script that calls it, like the IRIOS loader (document.currentScript)
        this.render = (id) => {
          const slot = window.__currentScript && window.__currentScript.parentElement;
          const ad = responses.find((r) => Number(r.adUnitId) === Number(id));
          if (slot && ad) {
            const creative = document.createElement(ad.video ? "video" : "img");
            creative.className = "creative";
            slot.appendChild(creative);
          }
          auctions.rendered = (auctions.rendered || []).concat([id]);
        };
      };
      window.IriosTracker = function (units) {
        tracked.push(...units);
      };
      setTimeout(() => node.onload && node.onload(), 0);
    }
    return result;
  };
}

/** An IRIOS product ad of an ad unit, for `ads`. */
export function productAd(adUnitId, productId, position = 0, extra = {}) {
  return {
    adUnitId,
    position,
    targetingTypes: ["SEARCH"],
    brandName: "Brand",
    advertiserName: "Advertiser Ltd",
    native: { product: { id: String(productId) }, trackingUrls: { loadTrackingUrl: ["l"], viewTrackingUrl: ["v"], clickTrackingUrl: ["c"] } },
    ...extra,
  };
}

/** A minimal window.prestashop with PrestaShop's emitter (core.js), so tests can emit its events. */
export function prestashopEvents() {
  const handlers = {};
  window.prestashop = {
    on: (name, fn) => (handlers[name] = handlers[name] || []).push(fn),
    emit: (name, data) => (handlers[name] || []).forEach((fn) => fn(data)),
  };
  return window.prestashop;
}

export function storefront({ config, context = { consent: false, uids: [], events: [] }, body = "", ads = () => [], cards = () => ({ cards: [], html: "" }), before, prestashop = true }) {
  document.head.innerHTML = "";
  document.body.innerHTML = body;
  window.sessionStorage.clear();
  document.cookie.split(";").forEach((c) => {
    document.cookie = c.split("=")[0].trim() + "=; Max-Age=0; path=/";
  });
  delete window.IriosPrestaShop;
  delete window.IriosEvent;
  delete window.IriosLoader;
  delete window.IriosTracker;
  delete window.dataLayer;
  delete window.prestashop;
  document.documentElement.className = "";
  intervals.splice(0).forEach((id) => clearInterval(id));
  observers.splice(0).forEach((o) => o.disconnect());
  if (prestashop) {
    prestashopEvents();
  }
  const sent = [];
  const auctions = [];
  const tracked = [];
  fakeScripts(sent, auctions, tracked, ads);
  const requests = [];
  // POSTs (the consent revocation), with the cookies the browser had when each one was sent
  const posts = [];
  window.fetch = vi.fn((url, options = {}) => {
    if (options.method === "POST") {
      posts.push({ url, keepalive: options.keepalive, cookies: document.cookie });
      return Promise.resolve({ ok: true, json: () => Promise.resolve({ recorded: true }) });
    }
    requests.push(url);
    if (String(url).indexOf("controller=cards") !== -1) {
      return Promise.resolve({ ok: true, json: () => Promise.resolve(cards(new URL(url, "http://shop.test"))) });
    }
    const answer = typeof context === "function" ? context() : context;
    return Promise.resolve(answer === undefined ? { ok: false, json: () => Promise.resolve(null) } : { ok: true, json: () => Promise.resolve(answer) });
  });
  const node = document.createElement("script");
  node.type = "application/json";
  node.id = "irios-config";
  node.textContent = JSON.stringify({
    jsDomain: "shop.irios.test",
    storeId: 42,
    consentMode: "external",
    consentCookie: "irios_consent",
    language: "es-ES",
    page: { pageType: "" },
    urls: {
      context: "/index.php?fc=module&module=iriosmedia&controller=context",
      cards: "/index.php?fc=module&module=iriosmedia&controller=cards",
      revoke: "/index.php?fc=module&module=iriosmedia&controller=revoke",
      cart: "/cart",
    },
    ...config,
  });
  document.body.appendChild(node);
  // What the page does before the script loads (e.g. the inline queue, a consent platform calling it, dataLayer)
  if (before) {
    before(window);
  }
  window.eval(SOURCE);
  return {
    requests,
    posts,
    sent,
    auctions,
    tracked,
    scripts: () => [...document.head.querySelectorAll("script")].map((s) => s.src),
  };
}

export const settle = (ms = 60) => new Promise((r) => setTimeout(r, ms));

export const CONTEXT_URL = "/index.php?fc=module&module=iriosmedia&controller=context";
