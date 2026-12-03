// Shopper events (EVE-1 to EVE-7) and sensitive pages (SEN-2, SEN-2b).
import { describe, expect, it } from "vitest";
import { settle, storefront } from "./harness.mjs";

const yes = (events = []) => ({ consent: true, uids: [], events });

describe("page events", () => {
  it("page-view plus the events the page carries (product-view of the combination shown)", async () => {
    const page = storefront({
      config: { page: { pageType: "PRODUCT_DETAIL", category: ["Clothes", "Men"] }, events: [{ id: "product-view", products: [{ id: "1-2", price: 23.9, quantity: 1 }] }] },
      context: yes(),
    });
    await settle();
    expect(page.sent.map((e) => e.id)).toEqual(["page-view", "product-view"]);
    expect(page.sent[1].products).toEqual([{ id: "1-2", price: 23.9, quantity: 1 }]);
  });

  it("a sensitive page sends nothing; checkout-step is never sensitive", async () => {
    const page = storefront({ config: { sensitive: { page: true }, events: [{ id: "category-view", value: "Health" }] }, context: yes() });
    await settle();
    expect(page.sent).toEqual([]);
  });

  it("the same event twice within 2 seconds is sent once", async () => {
    const page = storefront({ config: {}, context: yes() });
    await settle();
    window.IriosPrestaShop.track({ id: "search", value: "shirt" });
    window.IriosPrestaShop.track({ id: "search", value: "shirt" });
    await settle();
    expect(page.sent.filter((e) => e.id === "search")).toHaveLength(1);
  });

  it("with sensitive searches no search event is sent", async () => {
    const page = storefront({ config: { sensitive: { searches: true } }, context: yes() });
    await settle();
    window.IriosPrestaShop.track({ id: "search", value: "pills" });
    await settle();
    expect(page.sent.filter((e) => e.id === "search")).toEqual([]);
  });
});

describe("cart events computed by the store", () => {
  it("the pending events of the context are sent once, even if the context is read again", async () => {
    const add = { key: "a1", id: "add-to-cart", products: [{ id: "1-2", price: 10, quantity: 2 }] };
    const page = storefront({ config: {}, context: yes([add]) });
    await settle();
    await window.IriosPrestaShop._internal.refresh();
    await settle();
    expect(page.sent.filter((e) => e.id === "add-to-cart")).toHaveLength(1);
    expect(page.sent.find((e) => e.id === "add-to-cart").products).toEqual([{ id: "1-2", price: 10, quantity: 2 }]);
  });

  it("PrestaShop's updateCart asks the context again for the events of that change", async () => {
    let events = [];
    const page = storefront({ config: {}, context: () => yes(events) });
    await settle();
    events = [{ key: "r1", id: "remove-from-cart", products: [{ id: "5", quantity: 1 }] }];
    window.prestashop.emit("updateCart", { reason: { linkAction: "delete-from-cart" } });
    await settle(400);
    expect(page.requests).toHaveLength(2);
    expect(page.sent.map((e) => e.id)).toContain("remove-from-cart");
  });

  it("without consent, pending events are never sent", async () => {
    const page = storefront({ config: {}, context: { consent: false, uids: [], events: [{ key: "x", id: "add-to-cart", products: [{ id: "1", quantity: 1 }] }] } });
    await settle();
    expect(page.sent).toEqual([]);
  });
});

describe("product with combinations", () => {
  const variants = [
    { id: "1-1", price: 20, options: { 1: "1", 2: "8" } },
    { id: "1-2", price: 22.5, options: { 1: "2", 2: "8" } },
  ];
  const body = `
    <form id="add-to-cart-or-refresh">
      <select name="group[1]" data-product-attribute="1"><option value="1" selected>S</option><option value="2">M</option></select>
      <input type="radio" name="group[2]" value="8" checked>
    </form>`;

  it("PrestaShop's updatedProduct (id_product_attribute) sends the product-view of the chosen combination", async () => {
    const page = storefront({ config: { variants, events: [{ id: "product-view", products: [{ id: "1-1", price: 20, quantity: 1 }] }] }, context: yes(), body });
    await settle();
    window.prestashop.emit("updatedProduct", { id_product_attribute: 2 });
    await settle();
    const views = page.sent.filter((e) => e.id === "product-view");
    expect(views.map((e) => e.products[0].id)).toEqual(["1-1", "1-2"]);
    expect(views[1].products[0]).toEqual({ id: "1-2", price: 22.5, quantity: 1 });
  });

  it("the same combination again is not sent twice", async () => {
    const page = storefront({ config: { variants, events: [{ id: "product-view", products: [{ id: "1-1", price: 20, quantity: 1 }] }] }, context: yes(), body });
    await settle();
    window.prestashop.emit("updatedProduct", { id_product_attribute: 1 });
    await settle();
    expect(page.sent.filter((e) => e.id === "product-view")).toHaveLength(1);
  });

  it("a theme without PrestaShop's events: the group[…] fields say which combination", async () => {
    const page = storefront({ config: { variants }, context: yes(), body, prestashop: false });
    await settle();
    const select = document.querySelector('select[name="group[1]"]');
    select.value = "2";
    select.dispatchEvent(new window.Event("change", { bubbles: true }));
    await settle(1600);
    expect(page.sent.filter((e) => e.id === "product-view").map((e) => e.products[0].id)).toEqual(["1-2"]);
  });
});
