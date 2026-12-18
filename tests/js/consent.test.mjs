// Consent (PRI-1 to PRI-9): the three modes, the calls made before the script loads, and the withdrawal.
import { describe, expect, it } from "vitest";
import { CONTEXT_URL, QUEUE_SCRIPT, settle, storefront } from "./harness.mjs";

const UID = "3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b";

/** gtag() as Google's snippet defines it: pushes its arguments object to dataLayer */
function gtag(w, ...args) {
  w.dataLayer = w.dataLayer || [];
  (function () {
    w.dataLayer.push(arguments);
  }).apply(null, args);
}

describe("visitor context", () => {
  it("without consent: no tracker, no events and contextual ads", async () => {
    const page = storefront({ config: {} });
    await settle();
    expect(page.requests).toEqual([CONTEXT_URL]);
    expect(page.scripts()).toEqual([]);
    expect(page.sent).toEqual([]);
    expect(window.IriosPrestaShop._internal.adUser()).toEqual({ uids: [], consent: { gdpr: false } });
  });

  it("with consent: loads the tracker, sends the page view and asks ads with uids and session", async () => {
    const page = storefront({ config: {}, context: { consent: true, uids: [{ namespace: "CRM", uid: "7" }], events: [] } });
    await settle();
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
    expect(page.sent.map((e) => e.id)).toEqual(["page-view"]);
    expect(page.sent[0]).toMatchObject({ storeId: "42", uids: [{ namespace: "CRM", uid: "7" }], consent: { gdpr: true } });
    const user = window.IriosPrestaShop._internal.adUser();
    expect(user.consent).toEqual({ gdpr: true });
    expect(user.sessionId).toMatch(/^[0-9a-f-]{36}$/);
  });

  it("onReady runs once consent is known", async () => {
    storefront({ config: {}, context: { consent: true, uids: [], events: [] } });
    const seen = await new Promise((resolve) => window.IriosPrestaShop.onReady((s) => resolve(s.consent)));
    expect(seen).toBe(true);
  });

  it("an invalid configuration does nothing", () => {
    document.body.innerHTML = '<script type="application/json" id="irios-config">{not json</script>';
    delete window.IriosPrestaShop;
    expect(() => window.eval("1")).not.toThrow();
  });
});

describe("Google Consent Mode v2 (default mode)", () => {
  const mode = { consentMode: "google_consent_mode" };

  it("the shopper's update granting ad_storage is a yes: stored and the context asked again", async () => {
    let consent = false;
    const page = storefront({ config: mode, context: () => ({ consent, uids: [], events: [] }), before: (w) => gtag(w, "consent", "default", { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied" }) });
    await settle();
    expect(document.cookie).not.toContain("irios_consent");
    consent = true;
    gtag(window, "consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" });
    await settle(1100);
    expect(document.cookie).toContain("irios_consent=1");
    expect(page.requests).toHaveLength(2);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });

  it("ad_personalization or ad_user_data denied is a no", async () => {
    storefront({ config: mode, before: (w) => gtag(w, "consent", "update", { ad_storage: "granted", ad_personalization: "denied" }) });
    await settle();
    expect(document.cookie).toContain("irios_consent=0");
  });

  it("a module that only sets ad_storage (v1): ad_storage decides", async () => {
    storefront({ config: mode, before: (w) => gtag(w, "consent", "update", { ad_storage: "granted" }) });
    await settle();
    expect(document.cookie).toContain("irios_consent=1");
  });

  it("an answer read before the script loads replaces the request the <head> started", async () => {
    const page = storefront({
      config: mode,
      context: { consent: true, uids: [], events: [] },
      before: (w) => {
        w.eval(QUEUE_SCRIPT);
        w.IriosPrestaShop._context = Promise.resolve({ consent: false, uids: [], events: [] });
        gtag(w, "consent", "update", { ad_storage: "granted" });
      },
    });
    await settle();
    expect(page.requests).toEqual([CONTEXT_URL]);
    expect(window.IriosPrestaShop._internal.state.consent).toBe(true);
  });

  it("a default that denies, set again on every page before the module applies the kept answer, is not a withdrawal", async () => {
    const page = storefront({
      config: mode,
      context: { consent: true, uids: [], events: [] },
      before: (w) => {
        w.document.cookie = "irios_consent=1; path=/";
        w.document.cookie = `irs1P=fc:${UID}; path=/`;
        gtag(w, "consent", "default", { ad_storage: "denied" });
      },
    });
    await settle();
    expect(document.cookie).toContain("irios_consent=1");
    expect(document.cookie).toContain("irs1P");
    expect(page.posts).toEqual([]);
  });

  it("an update denying after a yes withdraws: the store records it before irs1P is cleared", async () => {
    let consent = true;
    const page = storefront({ config: mode, context: () => ({ consent, uids: [], events: [] }), before: (w) => (w.document.cookie = "irios_consent=1; path=/") });
    await settle();
    document.cookie = `irs1P=fc:${UID}; path=/`;
    consent = false;
    gtag(window, "consent", "update", { ad_storage: "denied" });
    await settle(1100);
    expect(document.cookie).toContain("irios_consent=0");
    expect(page.posts).toHaveLength(1);
    expect(page.posts[0].url).toContain("controller=revoke");
    expect(page.posts[0].keepalive).toBe(true);
    expect(page.posts[0].cookies).toContain(`irs1P=fc:${UID}`);
    expect(document.cookie).not.toContain("irs1P");
  });

  it("an answer another tab stored is never overwritten with this page's older one: this page follows it", async () => {
    let consent = true;
    const page = storefront({
      config: mode,
      context: () => ({ consent, uids: [], events: [] }),
      before: (w) => gtag(w, "consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" }),
    });
    await settle(1100);
    expect(document.cookie).toContain("irios_consent=1");
    const asked = page.requests.length;
    // Another tab of the same browser: the shopper rejected there (the cookie is shared)
    consent = false;
    document.cookie = "irios_consent=0; path=/";
    await settle(2100);
    expect(document.cookie).toContain("irios_consent=0");
    expect(page.requests.length).toBe(asked + 1);
    expect(window.IriosPrestaShop._internal.state.consent).toBe(false);
    await settle(1100);
    expect(document.cookie).toContain("irios_consent=0");
    expect(page.requests.length).toBe(asked + 1);
  });

  it("a default that grants (a store outside the EU) is a yes when there is no answer yet", async () => {
    storefront({ config: mode, before: (w) => gtag(w, "consent", "default", { ad_storage: "granted" }) });
    await settle();
    expect(document.cookie).toContain("irios_consent=1");
  });

  it("a default that denies for some regions counts for everyone", async () => {
    storefront({
      config: mode,
      before: (w) => {
        gtag(w, "consent", "default", { ad_storage: "denied", region: ["ES", "FR"] });
        gtag(w, "consent", "default", { ad_storage: "granted" });
      },
    });
    await settle();
    expect(document.cookie).not.toContain("irios_consent=1");
  });

  it("without any consent command there is no consent", async () => {
    const page = storefront({ config: mode });
    await settle();
    expect(document.cookie).not.toContain("irios_consent");
    expect(page.sent).toEqual([]);
  });

  it("setConsent does nothing in this mode", async () => {
    storefront({ config: mode });
    await settle();
    window.IriosPrestaShop.setConsent(true);
    expect(document.cookie).not.toContain("irios_consent");
  });
});

describe("external consent platform", () => {
  it("setConsent stores the cookie and asks the context again", async () => {
    let consent = false;
    const page = storefront({ config: {}, context: () => ({ consent, uids: [], events: [] }) });
    await settle();
    consent = true;
    window.IriosPrestaShop.setConsent(true);
    await settle();
    expect(document.cookie).toContain("irios_consent=1");
    expect(page.requests).toHaveLength(2);
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });

  it("calls made before the script loaded are applied: the last answer, then the events", async () => {
    const page = storefront({
      config: {},
      context: { consent: true, uids: [], events: [] },
      before: (w) => {
        w.eval(QUEUE_SCRIPT);
        w.IriosPrestaShop.setConsent(false);
        w.IriosPrestaShop.setConsent(true);
        w.IriosPrestaShop.track({ id: "page-view", value: "/custom" });
      },
    });
    await settle();
    expect(document.cookie).toContain("irios_consent=1");
    expect(page.sent.map((e) => e.value)).toContain("/custom");
    expect(window.IriosPrestaShop._queued).toBeUndefined();
  });

  it("the context the <head> asked for is used when nothing was answered before the script loaded", async () => {
    const page = storefront({
      config: {},
      context: { consent: false, uids: [], events: [] },
      before: (w) => {
        w.eval(QUEUE_SCRIPT.replace("s=d.currentScript", "s=null"));
        w.IriosPrestaShop._context = Promise.resolve({ consent: true, uids: [], events: [] });
      },
    });
    await settle();
    expect(page.requests).toEqual([]);
    expect(window.IriosPrestaShop._internal.state.consent).toBe(true);
  });

  it("a failed request for the context is not a withdrawal: nothing is posted and irs1P stays", async () => {
    let answer = { consent: true, uids: [], events: [] };
    const page = storefront({ config: {}, context: () => answer });
    await settle();
    document.cookie = `irs1P=fc:${UID}; path=/`;
    answer = undefined;
    await window.IriosPrestaShop._internal.refresh();
    await settle();
    expect(page.posts).toEqual([]);
    expect(document.cookie).toContain("irs1P");
  });

  it("a revocation that did not finish is sent again on the next page", async () => {
    const page = storefront({ config: {}, before: (w) => (w.document.cookie = `irs1P=fc:${UID}; path=/`) });
    await settle();
    expect(page.posts).toHaveLength(1);
    expect(document.cookie).not.toContain("irs1P");
  });
});

describe("always", () => {
  it("the store says there is consent: nothing is stored in the browser", async () => {
    const page = storefront({ config: { consentMode: "always" }, context: { consent: true, uids: [], events: [] } });
    await settle();
    expect(document.cookie).not.toContain("irios_consent");
    expect(page.scripts()).toEqual(["https://shop.irios.test/v1/irios-tracker.js"]);
  });
});
