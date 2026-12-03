// Display (ANU-7 to ANU-9, ANU-13) with the markup of Classic and Hummingbird.
import { describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";
import { classicListing, hummingbirdListing, withColumns } from "./themes.mjs";

const banner = (adUnitId) => ({ adUnitId, targetingTypes: ["PAGE_TYPE"], brandName: "Brand", banner: { width: 728, height: 90 } });
const row = (tag, position, extra = {}) => ({ tag, format: "image", type: "banner", device: "all", id: Number(tag.length * 100 + position.length), auth: "x", position, ...extra });
const category = { pageType: "CATEGORY", category: ["Clothes", "Men"] };

function slotTags() {
  return [...document.querySelectorAll(".irios-banner")].map((s) => s.getAttribute("data-tag"));
}

for (const [theme, listing] of [["Classic", classicListing], ["Hummingbird", hummingbirdListing]]) {
  describe(`automatic positions of a category (${theme})`, () => {
    it("top, in grid, bottom and sidebar, in one auction with the page as context", async () => {
      const display = [
        row("plp-top", "category_before_products"),
        row("plp-in-grid", "category_in_grid"),
        row("plp-bottom", "category_after_products"),
        row("plp-sidebar", "category_sidebar", { device: "desktop" }),
      ];
      const page = storefront({
        config: { page: category, display, displayInGridAfter: 2 },
        body: withColumns(listing([1, 2, 3, 4])),
        ads: (r) => r.adUnits.map((u) => banner(u.id)),
      });
      await settle(150);
      expect(page.auctions).toHaveLength(1);
      expect(page.auctions[0]).toMatchObject({ pageType: "CATEGORY", category: ["Clothes", "Men"], language: "es-ES", uids: [], consent: { gdpr: false } });
      const list = document.getElementById("js-product-list");
      expect(list.previousElementSibling.getAttribute("data-tag")).toBe("plp-top");
      // After the products, the pagination and the bottom of the listing
      expect(document.getElementById("js-product-list-bottom").nextElementSibling.getAttribute("data-tag")).toBe("plp-bottom");
      const grid = list.querySelector(".products");
      const inGrid = grid.querySelector(".irios-banner-grid-item");
      expect([...grid.children].indexOf(inGrid)).toBe(2);
      expect(document.querySelector("#left-column .irios-banner").getAttribute("data-tag")).toBe("plp-sidebar");
      expect(document.querySelectorAll(".irios-banner .creative")).toHaveLength(4);
      expect(document.querySelector(".irios-banner .irios-sponsored-label")).not.toBeNull();
    });
  });
}

describe("product page", () => {
  it("Classic: before the description tabs and before the related products", async () => {
    const body = `<section id="main" class="product-page"><div class="product-information"></div><div class="tabs"><div id="description">d</div></div></section><section class="product-accessories clearfix">related</section>`;
    storefront({
      config: { page: { pageType: "PRODUCT_DETAIL", category: ["Men"] }, display: [row("pdp-main", "product_before_description"), row("pdp-secondary", "product_before_related")] },
      body,
      ads: (r) => r.adUnits.map((u) => banner(u.id)),
    });
    await settle(150);
    expect(document.querySelector(".tabs").previousElementSibling.getAttribute("data-tag")).toBe("pdp-main");
    expect(document.querySelector(".product-accessories").previousElementSibling.getAttribute("data-tag")).toBe("pdp-secondary");
  });

  it("Hummingbird: before the accordion", async () => {
    const body = `<div class="product__bottom"><div class="product__bottom-left"><div class="product__accordion accordion" id="product_accordion">a</div></div></div>`;
    storefront({ config: { page: { pageType: "PRODUCT_DETAIL", category: ["Men"] }, display: [row("pdp-main", "product_before_description")] }, body, ads: (r) => r.adUnits.map((u) => banner(u.id)) });
    await settle(150);
    expect(document.getElementById("product_accordion").previousElementSibling.getAttribute("data-tag")).toBe("pdp-main");
  });
});

describe("placed by hand (ANU-9)", () => {
  it("the widget and a data-irios-display element in any content, each only on its device", async () => {
    window.innerWidth = 1200;
    const body = `<div class="irios-display" data-tag="home-main"></div><div class="irios-display" data-tag="home-main-mobile"></div><div class="rte"><p>Text</p><div data-irios-display="home-secondary"></div></div>`;
    const page = storefront({
      config: {
        page: { pageType: "HOMEPAGE" },
        display: [row("home-main", "", { device: "desktop" }), row("home-main-mobile", "", { device: "mobile" }), row("home-secondary", "")],
      },
      body,
      ads: (r) => r.adUnits.map((u) => banner(u.id)),
    });
    await settle(150);
    expect(slotTags()).toEqual(["home-main", "home-secondary"]);
    expect(page.auctions[0].pageType).toBe("HOMEPAGE");
  });

  it("on a page the module does not classify, the page type of the placement; without one, no ads", async () => {
    const page = storefront({
      config: { page: { pageType: "" }, display: [row("landing", "")] },
      body: `<div data-irios-display="landing" data-irios-page-type="merchandising"></div>`,
      ads: (r) => r.adUnits.map((u) => banner(u.id)),
    });
    await settle(150);
    expect(page.auctions[0].pageType).toBe("MERCHANDISING");

    const other = storefront({ config: { page: { pageType: "" }, display: [row("landing", "")] }, body: `<div data-irios-display="landing"></div>`, ads: () => [] });
    await settle(150);
    expect(other.auctions).toEqual([]);
  });

  it("a slot without an ad is removed: it leaves no gap", async () => {
    storefront({ config: { page: { pageType: "HOMEPAGE" }, display: [row("home-main", "")] }, body: `<div class="irios-display" data-tag="home-main"></div>`, ads: () => [] });
    await settle(150);
    expect(document.querySelector(".irios-banner")).toBeNull();
  });
});

describe("filters redraw the category listing", () => {
  it("the banner inside the grid goes back after its product, without a new auction", async () => {
    const page = storefront({
      config: { page: category, display: [row("plp-in-grid", "category_in_grid")], displayInGridAfter: 1 },
      body: classicListing([1, 2, 3]),
      ads: (r) => r.adUnits.map((u) => banner(u.id)),
    });
    await settle(150);
    const list = document.getElementById("js-product-list");
    list.innerHTML = classicListing([4, 5, 6]).replace(/^[\s\S]*?<div id="js-product-list">([\s\S]*)<\/div><div id="js-product-list-bottom">[\s\S]*$/, "$1");
    window.prestashop.emit("updateProductList", {});
    await settle();
    const grid = list.querySelector(".products");
    expect(grid.children[1].classList.contains("irios-banner-grid-item")).toBe(true);
    expect(page.auctions).toHaveLength(1);
  });
});
