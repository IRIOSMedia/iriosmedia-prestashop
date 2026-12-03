/**
 * IRIOS Media for PrestaShop — the Configure page of the module (Admin\ConfigurationPage).
 *
 * - The tables (Search results positions, Placements): "Add position" / "Add placement" copy the hidden template row
 *   with a new index, and the × of a row removes it.
 * - Each optional block (Sponsored Products, Display, Push Notifications) shows its fields only when it is enabled,
 *   and "Number of pages" only when the push permission is asked after a number of pages.
 * - New version notice (VER-2): the latest release of the module on GitHub, asked by the browser (the page does not
 *   wait for it) at most once every 12 hours per browser. The request carries nothing about the store: no referrer,
 *   no cookies. Off with General → "Tell me about new versions".
 *
 * Plain ES5 with no libraries and no build step: PrestaShop serves this file as it is, on the Configure page only.
 */
(function () {
  "use strict";

  // ---- Tables ----------------------------------------------------------------------------------------------------

  document.addEventListener("click", function (e) {
    var add = e.target.closest ? e.target.closest(".irios-rows-add") : null;
    if (add) {
      e.preventDefault();
      var table = document.getElementById(add.getAttribute("data-table"));
      var template = table && table.querySelector("tr.irios-rows-template");
      if (!template) {
        return;
      }
      var index = Number(table.getAttribute("data-next") || "0");
      table.setAttribute("data-next", String(index + 1));
      var row = template.cloneNode(true);
      row.className = "irios-rows-row";
      row.hidden = false;
      Array.prototype.forEach.call(row.querySelectorAll("input, select"), function (field) {
        field.name = field.name.replace("[__i__]", "[" + index + "]");
        field.disabled = false;
      });
      template.parentNode.insertBefore(row, template);
      var first = row.querySelector("input, select");
      if (first) {
        first.focus();
      }
      return;
    }
    var remove = e.target.closest ? e.target.closest(".irios-rows-remove") : null;
    if (remove) {
      e.preventDefault();
      var tr = remove.closest("tr");
      if (tr) {
        tr.parentNode.removeChild(tr);
      }
    }
  });

  // ---- Optional blocks ---------------------------------------------------------------------------------------------

  function sync() {
    Array.prototype.forEach.call(document.querySelectorAll("[data-irios-toggle]"), function (toggle) {
      var on = toggle.checked;
      Array.prototype.forEach.call(document.querySelectorAll('[data-irios-depends="' + toggle.getAttribute("data-irios-toggle") + '"]'), function (el) {
        el.hidden = !on;
      });
    });
    var trigger = document.querySelector('select[name="IRIOSMEDIA_PUSH_TRIGGER"]');
    var pages = document.querySelector("[data-irios-pages]");
    if (trigger && pages) {
      pages.hidden = trigger.value !== "after_pages";
    }
  }

  document.addEventListener("change", function (e) {
    if (e.target && (e.target.hasAttribute("data-irios-toggle") || e.target.name === "IRIOSMEDIA_PUSH_TRIGGER")) {
      sync();
    }
  });
  sync();

  // ---- New version notice ----------------------------------------------------------------------------------------

  var CHECK_EVERY = 12 * 3600 * 1000;

  /** The numbers of an x.y.z version (a leading "v" is ignored), or null. */
  function parse(version) {
    var match = /^v?(\d{1,6})\.(\d{1,6})\.(\d{1,6})$/.exec(String(version || "").trim());
    return match ? [Number(match[1]), Number(match[2]), Number(match[3])] : null;
  }

  /** Whether `latest` is a newer x.y.z version than `installed`; anything else never is. */
  function newer(latest, installed) {
    var a = parse(latest);
    var b = parse(installed);
    if (!a || !b) {
      return false;
    }
    for (var i = 0; i < 3; i += 1) {
      if (a[i] !== b[i]) {
        return a[i] > b[i];
      }
    }
    return false;
  }

  function stored(key) {
    try {
      var value = JSON.parse(window.localStorage.getItem(key));
      return value && typeof value.at === "number" && Date.now() - value.at < CHECK_EVERY ? value : null;
    } catch (e) {
      return null;
    }
  }

  function store(key, value) {
    try {
      window.localStorage.setItem(key, JSON.stringify(value));
    } catch (e) {
      // Private window or storage blocked: it is asked again next time
    }
  }

  function show(box, release, installed, repository) {
    if (!release || !newer(release.tag, installed)) {
      return;
    }
    // Only a link to this repository's releases, whatever the answer says
    var releases = "https://github.com/" + repository + "/releases";
    var url = typeof release.url === "string" && release.url.indexOf(releases + "/") === 0 ? release.url : releases;
    box.textContent = "IRIOS Media " + String(release.tag).replace(/^v/, "") + " is available (installed: " + installed + "). ";
    var link = document.createElement("a");
    link.href = url;
    link.target = "_blank";
    link.rel = "noopener noreferrer";
    link.textContent = "What is new and how to update";
    box.appendChild(link);
    box.hidden = false;
  }

  function checkUpdates(box) {
    if (!box || box.getAttribute("data-check") !== "true" || typeof window.fetch !== "function") {
      return;
    }
    var installed = box.getAttribute("data-version");
    var repository = box.getAttribute("data-repository");
    if (!parse(installed) || !/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/.test(repository || "")) {
      return;
    }
    var key = "irios-latest-release:" + repository;
    var known = stored(key);
    if (known) {
      show(box, known, installed, repository);
      return;
    }
    window.fetch("https://api.github.com/repos/" + repository + "/releases/latest", {
      credentials: "omit",
      referrerPolicy: "no-referrer",
      headers: { Accept: "application/vnd.github+json" },
    }).then(function (response) {
      return response.ok ? response.json() : null;
    }).then(function (latest) {
      // A failure is remembered too, so GitHub is not asked on every page while it is down
      var release = { tag: latest && latest.tag_name ? String(latest.tag_name) : null, url: latest && latest.html_url, at: Date.now() };
      store(key, release);
      show(box, release, installed, repository);
    }).catch(function () {
      store(key, { tag: null, at: Date.now() });
    });
  }

  checkUpdates(document.getElementById("irios-update"));
})();
