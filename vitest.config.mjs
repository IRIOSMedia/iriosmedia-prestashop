import { defineConfig } from "vitest/config";

// Tests of the storefront and back office JS (npm test). Each test mounts its own page in jsdom (tests/js/harness.mjs)
// with the markup of PrestaShop's Classic or Hummingbird theme, and runs iriosmedia/views/js/irios.js with
// window.eval, exactly as PrestaShop serves it.
//
// Node 22+ has its own localStorage, which hides jsdom's in the tests: turned off (the flag does not exist before 22)
const execArgv = Number(process.versions.node.split(".")[0]) >= 22 ? ["--no-experimental-webstorage"] : [];

export default defineConfig({
  test: {
    include: ["tests/js/**/*.test.mjs"],
    environment: "jsdom",
    poolOptions: { forks: { execArgv }, threads: { execArgv } },
  },
});
