// Builds the storefront JS from js/src into iriosmedia/views/js/irios.js, which is the file PrestaShop serves. One
// classic ES5 script with no dependencies, so it works with Classic, Hummingbird and the themes based on them.
//
// The built file is committed, so the test store and the release zip serve the same thing.
import { build } from "esbuild";
import { readFileSync, writeFileSync } from "node:fs";

const out = new URL("../iriosmedia/views/js/irios.js", import.meta.url);

await build({
  entryPoints: [new URL("../js/src/index.mjs", import.meta.url).pathname],
  bundle: true,
  format: "iife",
  target: "es5",
  charset: "utf8",
  legalComments: "inline",
  outfile: out.pathname,
});

const header = `/*
 * IRIOS Media for PrestaShop — the storefront JS (plain script with no dependencies).
 *
 * DO NOT EDIT: built from js/src (npm run build:js). Each part is a module of its own in that folder: config,
 * context, consent, scripts, session, events, sensitive, revoke, search-ads, ad-info, live-search, display and push.
 *
 * @license GPL-2.0-or-later
 */
`;
writeFileSync(out, header + readFileSync(out, "utf8"));
