(function () {
  const MAX_VISIBLE = 3;
  const CURRENCY = "\u20B1";

  function cloneItems(items) {
    return items.map((item) => ({ ...item }));
  }

  function normalizeItems(items) {
    if (!Array.isArray(items)) return [];

    return items
      .filter((item) => item && typeof item === "object")
      .map((item) => {
        const hasStructuredShape = item.productName && item.variation;
        const name = hasStructuredShape
          ? `${String(item.productName)} - ${String(item.variation)}`
          : String(item.name || "Unnamed Plant");
        const numericPrice = Number(item.unitPrice ?? item.price ?? 0);

        return {
          name,
          price:
            typeof item.price === "string" && !hasStructuredShape
              ? String(item.price)
              : CURRENCY +
                numericPrice.toLocaleString("en-PH", {
                  minimumFractionDigits: 2,
                  maximumFractionDigits: 2,
                }),
          img: String(item.img || ""),
        };
      });
  }

  function getCartItems() {
    if (!window.PlantTradeCartStorage) {
      return Promise.resolve([]);
    }

    return window.PlantTradeCartStorage
      .getCartItems()
      .then((items) => normalizeItems(items))
      .catch(() => []);
  }

  function setCartItems(items) {
    const normalized = normalizeItems(items);
    if (!window.PlantTradeCartStorage) {
      return Promise.resolve(normalized);
    }

    return window.PlantTradeCartStorage
      .setCartItems(normalized)
      .then(() => normalized)
      .catch(() => normalized);
  }

  function createPopupMarkup() {
    const popup = document.createElement("div");
    popup.className = "shared-cart-popup";
    popup.id = "sharedCartPopup";
    popup.setAttribute("role", "dialog");
    popup.setAttribute("aria-label", "Shopping Cart Preview");

    popup.innerHTML = [
      '<div class="shared-cart-popup-header">Recently Added</div>',
      '<div class="shared-cart-popup-items"></div>',
      '<div class="shared-cart-popup-footer">',
      '  <span class="shared-cart-more-text"></span>',
      '  <button class="shared-view-cart-btn" type="button">View Cart</button>',
      "</div>",
    ].join("");

    return popup;
  }

  function buildCartRow(item) {
    const row = document.createElement("div");
    row.className = "shared-cart-popup-item";

    const image = document.createElement("img");
    image.className = "shared-cart-item-img";
    image.alt = item.name;
    if (item.img) {
      image.src = item.img;
    }
    image.addEventListener("error", () => {
      image.removeAttribute("src");
      image.style.background = "#e8f0e8";
    });

    const details = document.createElement("div");
    details.className = "shared-cart-item-details";

    const name = document.createElement("div");
    name.className = "shared-cart-item-name";
    name.textContent = item.name;

    const price = document.createElement("div");
    price.className = "shared-cart-item-price";
    price.textContent = item.price;

    details.appendChild(name);
    details.appendChild(price);

    row.appendChild(image);
    row.appendChild(details);

    return row;
  }

  function renderCartPopup(items, popup, badge) {
    const list = popup.querySelector(".shared-cart-popup-items");
    const moreText = popup.querySelector(".shared-cart-more-text");
    const footer = popup.querySelector(".shared-cart-popup-footer");
    const visibleItems = items.slice(0, MAX_VISIBLE);
    const extraCount = items.length - visibleItems.length;

    if (badge) {
      badge.textContent = String(items.length);
    }

    list.innerHTML = "";

    if (!items.length) {
      const emptyState = document.createElement("div");
      emptyState.className = "shared-cart-empty";
      emptyState.textContent = "Your cart is empty.";
      list.appendChild(emptyState);
      moreText.textContent = "";
      footer.style.display = "flex";
      return;
    }

    visibleItems.forEach((item) => {
      list.appendChild(buildCartRow(item));
    });

    moreText.textContent =
      extraCount > 0
        ? "+" + extraCount + " more product" + (extraCount > 1 ? "s" : "") + " in cart"
        : "";
  }

  function initSharedCartPopup() {
    const trigger =
      document.getElementById("cartIcon") ||
      document.querySelector("[data-cart-trigger]") ||
      document.querySelector(".cart-icon");

    if (!trigger) return;

    if (typeof trigger.onclick === "function") {
      trigger.onclick = null;
    }

    let wrapper = trigger.closest(".cart-wrapper");
    if (!wrapper) {
      wrapper = document.createElement("div");
      wrapper.className = "cart-wrapper";
      trigger.parentNode.insertBefore(wrapper, trigger);
      wrapper.appendChild(trigger);
    }

    const badge =
      document.getElementById("cartBadge") ||
      trigger.querySelector(".cart-badge") ||
      wrapper.querySelector(".cart-badge");

    const popup = createPopupMarkup();
    wrapper.appendChild(popup);

    const viewCartButton = popup.querySelector(".shared-view-cart-btn");
    let currentItems = [];
    getCartItems().then((items) => {
      currentItems = items;
      renderCartPopup(currentItems, popup, badge);
    });

    function setPopupState(isOpen) {
      popup.classList.toggle("active", isOpen);
      trigger.setAttribute("aria-expanded", String(isOpen));
    }

    function refreshCartPopup() {
      getCartItems().then((items) => {
        currentItems = items;
        renderCartPopup(currentItems, popup, badge);
      });
    }

    trigger.setAttribute("aria-haspopup", "dialog");
    trigger.setAttribute("aria-expanded", "false");

    if (trigger.tagName !== "BUTTON") {
      trigger.setAttribute("role", "button");
      trigger.setAttribute("tabindex", "0");
    }

    trigger.addEventListener("click", (event) => {
      event.preventDefault();
      event.stopPropagation();
      setPopupState(!popup.classList.contains("active"));
    });

    trigger.addEventListener("keydown", (event) => {
      if (event.key !== "Enter" && event.key !== " ") return;
      event.preventDefault();
      setPopupState(!popup.classList.contains("active"));
    });

    popup.addEventListener("click", (event) => {
      event.stopPropagation();
    });

    viewCartButton.addEventListener("click", () => {
      window.location.href = "cart.html";
    });

    document.addEventListener("click", () => {
      setPopupState(false);
    });

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        setPopupState(false);
      }
    });

    window.addEventListener("storage", refreshCartPopup);

    window.PlantTradeCart = {
      getItems: getCartItems,
      setItems(items) {
        return setCartItems(items).then((nextItems) => {
          currentItems = nextItems;
          renderCartPopup(currentItems, popup, badge);
          return currentItems;
        });
      },
      refresh: refreshCartPopup,
    };
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initSharedCartPopup);
  } else {
    initSharedCartPopup();
  }
})();
