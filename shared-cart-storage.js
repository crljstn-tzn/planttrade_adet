(function () {
  if (window.PlantTradeCartStorage) {
    return;
  }

  const SESSION_ENDPOINT = "api/session.php";
  const CART_ENDPOINT = "api/cart.php";
  const CART_STORAGE_KEY = "plantTradeCartItems";
  const CHECKOUT_STORAGE_KEY = "plantTradeCheckoutItems";

  function parseStoredArray(key) {
    try {
      const raw = window.localStorage.getItem(key);
      if (!raw) return [];
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed : [];
    } catch (error) {
      return [];
    }
  }

  function makeScopedKey(baseKey, identity) {
    return baseKey + ":" + identity;
  }

  function buildCartMergeKey(item) {
    const inventoryId = Number(item && item.inventoryId) || 0;
    if (inventoryId > 0) {
      return "inventory:" + inventoryId;
    }

    return (
      "variation:" +
      String(item && item.productName ? item.productName : "").trim().toLowerCase() +
      "::" +
      String(item && item.variation ? item.variation : "").trim().toLowerCase()
    );
  }

  function normalizeCartItems(items) {
    if (!Array.isArray(items)) {
      return [];
    }

    const merged = [];
    const indexByKey = new Map();

    items.forEach((item) => {
      if (!item || typeof item !== "object") {
        return;
      }

      const quantity = Math.max(0, Number(item.quantity ?? 0));
      if (quantity <= 0) {
        return;
      }

      const normalizedItem = {
        ...item,
        productName: String(item.productName ?? "").trim(),
        variation: String(item.variation ?? "").trim(),
        unitPrice: Number(item.unitPrice ?? 0),
        quantity,
        selected: Boolean(item.selected),
        img: String(item.img ?? ""),
        inventoryId: Number(item.inventoryId ?? 0) || 0,
      };

      const mergeKey = buildCartMergeKey(normalizedItem);
      if (!indexByKey.has(mergeKey)) {
        indexByKey.set(mergeKey, merged.length);
        merged.push(normalizedItem);
        return;
      }

      const existing = merged[indexByKey.get(mergeKey)];
      existing.quantity += normalizedItem.quantity;
      existing.selected = existing.selected || normalizedItem.selected;
      if (normalizedItem.unitPrice > 0) {
        existing.unitPrice = normalizedItem.unitPrice;
      }
      if (normalizedItem.img) {
        existing.img = normalizedItem.img;
      }
      if (normalizedItem.inventoryId > 0) {
        existing.inventoryId = normalizedItem.inventoryId;
      }
      if (!existing.productName && normalizedItem.productName) {
        existing.productName = normalizedItem.productName;
      }
      if (!existing.variation && normalizedItem.variation) {
        existing.variation = normalizedItem.variation;
      }
    });

    return merged;
  }

  async function resolveIdentity() {
    try {
      const response = await fetch(SESSION_ENDPOINT, {
        headers: { Accept: "application/json" },
      });
      const result = await response.json();
      if (response.ok && result && result.authenticated && result.user) {
        const user = result.user;
        const identitySource =
          user.email || user.username || user.id || "user";
        return {
          authenticated: true,
          identity: String(identitySource).trim().toLowerCase(),
        };
      }
    } catch (error) {
      return {
        authenticated: false,
        identity: "guest",
      };
    }

    return {
      authenticated: false,
      identity: "guest",
    };
  }

  const ready = resolveIdentity().then((session) => {
    return {
      identity: session.identity,
      authenticated: Boolean(session.authenticated),
      cartKey: makeScopedKey(CART_STORAGE_KEY, session.identity),
      checkoutKey: makeScopedKey(CHECKOUT_STORAGE_KEY, session.identity),
    };
  });

  async function getCartKey() {
    return (await ready).cartKey;
  }

  async function getCheckoutKey() {
    return (await ready).checkoutKey;
  }

  async function isAuthenticated() {
    return Boolean((await ready).authenticated);
  }

  async function fetchRemoteCartItems() {
    const response = await fetch(CART_ENDPOINT, {
      headers: { Accept: "application/json" },
    });
    const result = await response.json();
    if (!response.ok || !result || !result.success || !Array.isArray(result.items)) {
      throw new Error(result && result.message ? result.message : "Unable to load cart items.");
    }
    return result.items;
  }

  function mergeCartImages(remoteItems, cachedItems) {
    return remoteItems.map((item) => {
      if (item.img) return item;

      const cachedItem = cachedItems.find((entry) => {
        return (
          Number(entry && entry.inventoryId) === Number(item && item.inventoryId) &&
          String(entry && entry.productName) === String(item && item.productName) &&
          String(entry && entry.variation) === String(item && item.variation)
        );
      });

      return cachedItem && cachedItem.img
        ? { ...item, img: cachedItem.img }
        : item;
    });
  }

  async function getCartItems() {
    const key = await getCartKey();
    const cachedItems = normalizeCartItems(parseStoredArray(key));
    window.localStorage.setItem(key, JSON.stringify(cachedItems));

    if (!(await isAuthenticated())) {
      return cachedItems;
    }

    try {
      const remoteItems = await fetchRemoteCartItems();
      if (!remoteItems.length && cachedItems.length) {
        await setCartItems(cachedItems);
        return cachedItems;
      }
      const mergedItems = normalizeCartItems(
        mergeCartImages(remoteItems, cachedItems),
      );
      window.localStorage.setItem(key, JSON.stringify(mergedItems));
      return mergedItems;
    } catch (error) {
      return cachedItems;
    }
  }

  async function setCartItems(items) {
    const key = await getCartKey();
    const normalizedItems = normalizeCartItems(items);
    window.localStorage.setItem(key, JSON.stringify(normalizedItems));

    if (await isAuthenticated()) {
      try {
        await fetch(CART_ENDPOINT, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
          },
          body: JSON.stringify({ items: normalizedItems }),
        });
      } catch (error) {
        // Keep the local cache usable even if the DB sync fails temporarily.
      }
    }

    return normalizedItems;
  }

  async function getCheckoutItems() {
    return parseStoredArray(await getCheckoutKey());
  }

  async function setCheckoutItems(items) {
    const key = await getCheckoutKey();
    window.localStorage.setItem(key, JSON.stringify(items));
    return items;
  }

  async function clearCheckoutItems() {
    window.localStorage.removeItem(await getCheckoutKey());
  }

  window.PlantTradeCartStorage = {
    ready,
    getCartKey,
    getCheckoutKey,
    getCartItems,
    setCartItems,
    getCheckoutItems,
    setCheckoutItems,
    clearCheckoutItems,
  };
})();
