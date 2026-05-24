(function () {
  if (window.PlantTradePopup) {
    return;
  }

  let popupRoot = null;
  let backdrop = null;
  let dialog = null;
  let titleEl = null;
  let messageEl = null;
  let cancelBtn = null;
  let confirmBtn = null;
  let closeTimer = null;
  let activeResolver = null;

  function ensurePopup() {
    if (popupRoot) return;

    popupRoot = document.createElement("div");
    popupRoot.className = "shared-feedback-popup";
    popupRoot.hidden = true;
    popupRoot.innerHTML = `
      <div class="shared-feedback-backdrop"></div>
      <div class="shared-feedback-dialog" role="dialog" aria-modal="true" aria-live="polite" data-tone="success">
        <div class="shared-feedback-bar"></div>
        <div class="shared-feedback-body">
          <h2 class="shared-feedback-title">Notice</h2>
          <p class="shared-feedback-message"></p>
        </div>
        <div class="shared-feedback-actions">
          <button class="shared-feedback-btn shared-feedback-btn--cancel" type="button">Cancel</button>
          <button class="shared-feedback-btn shared-feedback-btn--confirm" type="button">OK</button>
        </div>
      </div>
    `;

    document.body.appendChild(popupRoot);

    backdrop = popupRoot.querySelector(".shared-feedback-backdrop");
    dialog = popupRoot.querySelector(".shared-feedback-dialog");
    titleEl = popupRoot.querySelector(".shared-feedback-title");
    messageEl = popupRoot.querySelector(".shared-feedback-message");
    cancelBtn = popupRoot.querySelector(".shared-feedback-btn--cancel");
    confirmBtn = popupRoot.querySelector(".shared-feedback-btn--confirm");

    backdrop.addEventListener("click", () => {
      if (!cancelBtn.hidden) {
        resolvePopup(false);
      }
    });

    cancelBtn.addEventListener("click", () => resolvePopup(false));
    confirmBtn.addEventListener("click", () => resolvePopup(true));

    document.addEventListener("keydown", (event) => {
      if (popupRoot.hidden || event.key !== "Escape") return;
      if (!cancelBtn.hidden) {
        resolvePopup(false);
      } else {
        resolvePopup(true);
      }
    });
  }

  function clearCloseTimer() {
    if (closeTimer) {
      window.clearTimeout(closeTimer);
      closeTimer = null;
    }
  }

  function closePopup() {
    clearCloseTimer();
    if (!popupRoot) return;
    popupRoot.hidden = true;
  }

  function resolvePopup(value) {
    const resolver = activeResolver;
    activeResolver = null;
    closePopup();
    if (typeof resolver === "function") {
      resolver(value);
    }
  }

  function openPopup(options) {
    ensurePopup();
    clearCloseTimer();

    dialog.dataset.tone = options.tone || "success";
    titleEl.textContent = options.title || "Notice";
    messageEl.textContent = options.message || "";
    confirmBtn.textContent = options.confirmText || "OK";
    cancelBtn.textContent = options.cancelText || "Cancel";
    cancelBtn.hidden = !options.showCancel;
    popupRoot.hidden = false;

    window.requestAnimationFrame(() => {
      (options.showCancel ? cancelBtn : confirmBtn).focus();
    });
  }

  function notice(message, options = {}) {
    return new Promise((resolve) => {
      activeResolver = resolve;
      openPopup({
        ...options,
        message,
        showCancel: false,
      });

      const autoCloseMs = Number(options.autoCloseMs || 0);
      if (autoCloseMs > 0) {
        closeTimer = window.setTimeout(() => {
          resolvePopup(true);
        }, autoCloseMs);
      }
    });
  }

  function confirm(message, options = {}) {
    return new Promise((resolve) => {
      activeResolver = resolve;
      openPopup({
        ...options,
        message,
        showCancel: true,
      });
    });
  }

  window.PlantTradePopup = {
    notice,
    confirm,
    close: closePopup,
  };
})();
