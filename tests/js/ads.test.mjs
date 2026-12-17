// Sponsored Products (ANU-4 to ANU-6, SUB-1 to SUB-4) with the markup of Classic and Hummingbird.
import { describe, expect, it } from "vitest";
import { productAd, settle, storefront } from "./harness.mjs";
import { classicListing, classicMiniature, classicSearchBar, hummingbirdListing, hummingbirdMiniature } from "./themes.mjs";

const sponsored = { units: [{ adUnit: 10, auth: "a", positions: [1, 3] }], label: "Patrocinado", liveSearch: [{ adUnit: 10, auth: "a", positions: [1] }] };
const search = { page: { pageType: "SEARCH", searchQuery: "shirt" }, sponsored, adInfo: { reasons: { SEARCH: "Your search" } } };

/** The cards endpoint: the theme's miniature of each product asked for */
const cardsOf = (miniature) => (url) => {
  const ids = url.searchParams.get("ids").split(",");
  return {
    cards: ids.map((id) => ({ id, productId: Number(id.split("-")[0]), link: `/men/${id}-x.html`, title: `Ad ${id}`, image: `/img/ad-${id}.jpg`, priceHtml: "9,99 €" })),
    html: ids.map((id) => miniature(Number(id.split("-")[0]), `Ad ${id}`)).join(""),
  };
};

for (const [theme, listing, miniature, list] of [
  ["Classic", classicListing, classicMiniature, "#js-product-list .products"],
  ["Hummingbird", hummingbirdListing, hummingbirdMiniature, "#js-product-list .products"],
]) {
  describe(`search results (${theme})`, () => {
    it("each ad goes at its position with the theme's own card, the label, and the organic one is hidden", async () => {
      const page = storefront({
        config: search,
        body: listing([1, 2, 3, 4, 5]),
        ads: () => [productAd(10, "7-70", 0), productAd(10, "4", 1)],
        cards: cardsOf(miniature),
      });
      await settle(150);
      const cells = [...document.querySelector(list).children].filter((el) => el.style.display !== "none");
      const ids = cells.map((el) => (el.matches("[data-id-product]") ? el : el.querySelector("[data-id-product]")).getAttribute("data-id-product"));
      expect(ids).toEqual(["7", "1", "4", "2", "3", "5"]);
      expect(cells[0].classList.contains("irios-sponsored")).toBe(true);
      expect(cells[0].querySelector(".irios-sponsored-label").textContent).toContain("Patrocinado");
      expect(page.auctions[0]).toMatchObject({ pageType: "SEARCH", searchQuery: "shirt", language: "es-ES" });
      expect(page.auctions[0].adUnits).toEqual([{ id: 10, auth: "a", type: "product", maxAds: 2 }]);
      expect(document.documentElement.classList.contains("irios-ads-ready")).toBe(true);
    });

    it("clicks count only on the links to the product, not on the card's actions", async () => {
      const page = storefront({ config: search, body: listing([1, 2]), ads: () => [productAd(10, "7")], cards: cardsOf(miniature) });
      await settle(150);
      const clicks = page.tracked.filter((u) => u["tracking-click"]);
      expect(clicks.length).toBeGreaterThan(0);
      expect(clicks.every((u) => !u.element.closest("form, .js-quick-view"))).toBe(true);
    });
  });
}

describe("search results: other cases", () => {
  it("filters or sorting redraw the listing: the same ads go back, without a new auction", async () => {
    const page = storefront({ config: search, body: classicListing([1, 2, 3]), ads: () => [productAd(10, "7")], cards: cardsOf(classicMiniature) });
    await settle(150);
    document.getElementById("js-product-list").innerHTML = `<div class="products row">${[3, 2, 1].map((id) => classicMiniature(id)).join("")}</div>`;
    window.prestashop.emit("updateProductList", {});
    await settle();
    expect(document.querySelector("#js-product-list .products").firstElementChild.classList.contains("irios-sponsored")).toBe(true);
    expect(page.auctions).toHaveLength(1);
  });

  it("not on the next pages of the results", async () => {
    window.history.replaceState({}, "", "/search?s=shirt&page=2");
    const page = storefront({ config: search, body: classicListing([1, 2]), ads: () => [productAd(10, "7")], cards: cardsOf(classicMiniature) });
    await settle(150);
    window.history.replaceState({}, "", "/");
    expect(page.auctions).toEqual([]);
    expect(document.documentElement.classList.contains("irios-ads-ready")).toBe(true);
  });

  it("a search with no results shows the ads above the notice", async () => {
    const body = `<section id="products"><div id="js-product-list"><section id="content" class="page-content page-not-found"><h4>No products</h4></section></div></section>`;
    storefront({ config: search, body, ads: () => [productAd(10, "7")], cards: cardsOf(classicMiniature) });
    await settle(150);
    expect(document.querySelector(".irios-empty-results .irios-sponsored")).not.toBeNull();
  });

  it("a product the shop does not show (no card) is neither shown nor tracked", async () => {
    const page = storefront({ config: search, body: classicListing([1, 2]), ads: () => [productAd(10, "7")], cards: () => ({ cards: [], html: "" }) });
    await settle(150);
    expect(document.querySelector(".irios-sponsored")).toBeNull();
    expect(page.tracked).toEqual([]);
  });

  it("without consent the auction is contextual; on a sensitive search too", async () => {
    const page = storefront({ config: { ...search, sensitive: { searches: true } }, context: { consent: true, uids: [{ namespace: "CRM", uid: "1" }], events: [] }, body: classicListing([1]), ads: () => [] });
    await settle(150);
    expect(page.auctions[0]).toMatchObject({ uids: [], consent: { gdpr: false } });
  });
});

describe("live search (Classic's ps_searchbar)", () => {
  it("at most one ad, at the top of the dropdown, as a copy of a product row", async () => {
    const page = storefront({
      config: { sponsored },
      body: "",
      ads: (r) => (r.pageType === "SEARCH_BAR" ? [productAd(10, "7")] : []),
      cards: (url) => ({ cards: [{ id: url.searchParams.get("ids"), productId: 7, link: "http://localhost:3000/men/7-7-sponsored.html", title: "Sponsored shirt", image: "", priceHtml: "" }], html: "" }),
    });
    await settle();
    const input = document.createElement("div");
    input.innerHTML = classicSearchBar([]);
    document.body.appendChild(input);
    const field = document.querySelector('input[name="s"]');
    field.value = "shirt";
    field.dispatchEvent(new window.Event("input", { bubbles: true }));
    await settle(300);
    document.querySelector(".ui-autocomplete").innerHTML = [1, 2].map((id) => `<li class="ui-menu-item"><a href="http://localhost:3000/men/${id}-${id}-shirt-${id}.html"><span class="product">Shirt ${id}</span></a></li>`).join("");
    // jsdom has no layout: every link counts as visible
    Object.defineProperty(window.HTMLElement.prototype, "offsetParent", { configurable: true, get() { return this.parentNode; } });
    await settle(200);
    const first = document.querySelector(".ui-autocomplete").firstElementChild;
    expect(first.classList.contains("irios-sponsored")).toBe(true);
    expect(first.querySelector("a").getAttribute("href")).toBe("http://localhost:3000/men/7-7-sponsored.html");
    expect(first.textContent).toContain("Sponsored shirt");
    expect(page.auctions.find((a) => a.pageType === "SEARCH_BAR")).toMatchObject({ searchQuery: "shirt" });
    delete window.HTMLElement.prototype.offsetParent;
  });

  it("rows without href (PrestaShop 9's ps_searchbar keeps the product in the row's jQuery data)", async () => {
    const data = new WeakMap();
    // The part of jQuery's .data() the module uses
    window.jQuery = (el) => ({
      data(key, value) {
        const all = data.get(el) || {};
        if (value === undefined) {
          return all[key];
        }
        data.set(el, { ...all, [key]: value });
        return this;
      },
    });
    const page = storefront({
      config: { sponsored },
      body: "",
      ads: (r) => (r.pageType === "SEARCH_BAR" ? [productAd(10, "7")] : []),
      cards: (url) => ({ cards: [{ id: url.searchParams.get("ids"), productId: 7, link: "http://localhost:3000/7-sponsored.html", title: "Sponsored mug", image: "", priceHtml: "" }], html: "" }),
    });
    await settle();
    const input = document.createElement("div");
    input.innerHTML = classicSearchBar([]);
    document.body.appendChild(input);
    const field = document.querySelector('input[name="s"]');
    field.value = "mug";
    field.dispatchEvent(new window.Event("input", { bubbles: true }));
    await settle(300);
    const list = document.querySelector(".ui-autocomplete");
    list.innerHTML = [1, 2].map((id) => `<li class="ui-menu-item"><a class="ui-corner-all" tabindex="-1"><img class="autocomplete-thumbnail" src=""><span class="product">Mug ${id}</span></a></li>`).join("");
    Array.prototype.forEach.call(list.children, (li, i) => window.jQuery(li).data("ui-autocomplete-item", { url: `http://localhost:3000/${i + 1}-mug-${i + 1}.html`, name: `Mug ${i + 1}` }));
    // jsdom has no layout: every link counts as visible
    Object.defineProperty(window.HTMLElement.prototype, "offsetParent", { configurable: true, get() { return this.parentNode; } });
    await settle(200);
    const first = list.firstElementChild;
    expect(first.classList.contains("irios-sponsored")).toBe(true);
    expect(first.querySelector("a").getAttribute("href")).toBe("http://localhost:3000/7-sponsored.html");
    expect(first.textContent).toContain("Sponsored mug");
    // Chosen with the keyboard or the mouse, ps_searchbar opens the url of the row's data: the ad's
    expect(window.jQuery(first).data("ui-autocomplete-item")).toMatchObject({ url: "http://localhost:3000/7-sponsored.html", name: "Sponsored mug" });
    expect(list.children[1].querySelector("a").getAttribute("href")).toBe("http://localhost:3000/1-mug-1.html");
    expect(page.auctions.find((a) => a.pageType === "SEARCH_BAR")).toMatchObject({ searchQuery: "mug" });
    delete window.HTMLElement.prototype.offsetParent;
    delete window.jQuery;
  });
});
