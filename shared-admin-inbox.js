(function () {
  if (window.PlantTradeAdminInbox) {
    return;
  }

  const messaging = window.PlantTradeMessaging;
  const TRANSACTION_STORAGE_KEY = "plantTradeAdminTransactionData";
  const CATALOG_STORAGE_KEY = "plantTradeAdminCatalogData";
  const buttons = Array.from(
    document.querySelectorAll('.icon-circle[aria-label="Notifications"]'),
  );

  if (!messaging || !buttons.length) {
    return;
  }

  const state = {
    isOpen: false,
    activeFilter: "all",
    activeThreadId: "",
    view: "list",
  };

  const overlay = document.createElement("div");
  overlay.className = "pt-admin-overlay";
  overlay.hidden = true;
  overlay.innerHTML = `
    <div class="pt-admin-modal" role="dialog" aria-modal="true" aria-labelledby="ptAdminInboxTitle">
      <div class="pt-admin-head">
        <div>
          <div class="pt-admin-kicker">Notification Center</div>
          <h2 id="ptAdminInboxTitle">Admin Notifications</h2>
          <p>Review customer inquiries, order notifications, inventory alerts, and seasonal updates from one place.</p>
        </div>
        <div class="pt-admin-head-actions">
          <button class="pt-admin-action" id="ptAdminMarkAllRead" type="button">Mark all as read</button>
          <button class="pt-admin-close" id="ptAdminInboxClose" type="button" aria-label="Close">&times;</button>
        </div>
      </div>

      <div class="pt-admin-layout">
        <aside class="pt-admin-sidebar" aria-label="Notification categories">
          <div class="pt-admin-sidebar-label">Categories</div>
          <div class="pt-admin-filters" id="ptAdminFilters"></div>
        </aside>

        <section class="pt-admin-thread-panel" id="ptAdminThreadPanel">
          <div class="pt-admin-thread-list" id="ptAdminThreadList"></div>
        </section>

        <section class="pt-admin-detail-panel" id="ptAdminDetailPanel" hidden>
          <div class="pt-admin-detail" id="ptAdminDetail" hidden>
            <div class="pt-admin-detail-card">
              <div class="pt-admin-detail-toolbar">
                <button
                  class="pt-admin-back"
                  id="ptAdminBack"
                  type="button"
                  aria-label="Close message"
                  title="Close message"
                >
                  &times;
                </button>
              </div>
              <div class="pt-admin-detail-head" id="ptAdminDetailHead"></div>
              <div class="pt-admin-message-list" id="ptAdminMessageList"></div>
              <div class="pt-admin-detail-note" id="ptAdminDetailNote" hidden></div>
            </div>

            <form class="pt-admin-reply-form" id="ptAdminReplyForm">
              <textarea id="ptAdminReplyInput" placeholder="Write a reply for the customer. It will appear in My Notifications." maxlength="600"></textarea>
              <div class="pt-admin-reply-foot">
                <div class="pt-admin-reply-status" id="ptAdminReplyStatus" aria-live="polite"></div>
                <button class="pt-admin-reply-submit" type="submit">Send Reply</button>
              </div>
            </form>
          </div>
        </section>
      </div>
    </div>
  `;
  document.body.appendChild(overlay);

  const closeButton = overlay.querySelector("#ptAdminInboxClose");
  const markAllReadButton = overlay.querySelector("#ptAdminMarkAllRead");
  const filtersContainer = overlay.querySelector("#ptAdminFilters");
  const threadPanel = overlay.querySelector("#ptAdminThreadPanel");
  const detailPanelShell = overlay.querySelector("#ptAdminDetailPanel");
  const threadList = overlay.querySelector("#ptAdminThreadList");
  const backButton = overlay.querySelector("#ptAdminBack");
  const detailPanel = overlay.querySelector("#ptAdminDetail");
  const detailHead = overlay.querySelector("#ptAdminDetailHead");
  const messageList = overlay.querySelector("#ptAdminMessageList");
  const detailNote = overlay.querySelector("#ptAdminDetailNote");
  const replyForm = overlay.querySelector("#ptAdminReplyForm");
  const replyInput = overlay.querySelector("#ptAdminReplyInput");
  const replyStatus = overlay.querySelector("#ptAdminReplyStatus");

  let syncPromise = null;

  function escapeHtml(value) {
    return String(value || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function setReplyStatus(message, isError) {
    replyStatus.textContent = message || "";
    replyStatus.classList.toggle("is-error", Boolean(isError));
  }

  function setReplyVisibility(isVisible) {
    replyForm.hidden = !isVisible;
    replyForm.style.display = isVisible ? "grid" : "none";
    replyForm.setAttribute("aria-hidden", isVisible ? "false" : "true");
  }

  async function syncAdminNotificationSources() {
    if (syncPromise) {
      return syncPromise;
    }

    syncPromise = Promise.allSettled([
      fetch("api/admin-transactions.php", {
        headers: { Accept: "application/json" },
      })
        .then((response) => response.json().then((result) => ({ response, result })))
        .then(({ response, result }) => {
          if (response.ok && result.success && Array.isArray(result.transactions)) {
            localStorage.setItem(
              TRANSACTION_STORAGE_KEY,
              JSON.stringify(result.transactions),
            );
          }
        }),
      fetch("api/admin-catalog.php", {
        headers: { Accept: "application/json" },
      })
        .then((response) => response.json().then((result) => ({ response, result })))
        .then(({ response, result }) => {
          if (response.ok && result.success && result.catalog) {
            localStorage.setItem(CATALOG_STORAGE_KEY, JSON.stringify(result.catalog));
          }
        }),
    ])
      .finally(() => {
        syncPromise = null;
        messaging.notifyDataChanged();
      });

    return syncPromise;
  }

  function getAllItems() {
    return messaging.getAdminThreads();
  }

  function getVisibleItems() {
    const items = getAllItems();

    if (state.activeFilter === "all") {
      return [...items].sort((left, right) => {
        return new Date(right.updatedAt).getTime() - new Date(left.updatedAt).getTime();
      });
    }

    return items
      .filter((item) => item.category.id === state.activeFilter)
      .sort((left, right) => {
        return new Date(right.updatedAt).getTime() - new Date(left.updatedAt).getTime();
      });
  }

  function canReplyToItem(item) {
    return Boolean(
      item &&
        item.allowReply &&
        item.entryType === "customer" &&
        item.category &&
        item.category.id === "customer",
    );
  }

  function getListPreview(item) {
    if (!item) {
      return "";
    }

    if (item.entryType === "system") {
      return item.subject || item.displayName || "";
    }

    return item.preview || item.subject || "";
  }

  function renderBadges() {
    const unreadCount = messaging.getAdminUnreadCount();

    buttons.forEach((button) => {
      button.classList.add("pt-admin-bell");
      button.setAttribute("aria-haspopup", "dialog");
      button.setAttribute("aria-expanded", state.isOpen ? "true" : "false");

      let badge = button.querySelector(".pt-admin-badge");
      if (!badge) {
        badge = document.createElement("span");
        badge.className = "pt-admin-badge";
        button.appendChild(badge);
      }

      badge.hidden = unreadCount < 1;
      badge.textContent = unreadCount > 99 ? "99+" : String(unreadCount);
    });
  }

  function renderFilters() {
    const items = getAllItems();
    const categories = messaging.getCategories();
    const counts = categories.reduce((map, category) => {
      map[category.id] = items
        .filter((item) => item.category.id === category.id)
        .reduce((total, item) => total + (item.unreadCount || 0), 0);
      return map;
    }, {});
    const totalUnreadCount = items.reduce((total, item) => total + (item.unreadCount || 0), 0);

    filtersContainer.innerHTML = [
      `
        <button
          class="pt-admin-filter ${state.activeFilter === "all" ? "is-active" : ""}"
          type="button"
          data-admin-filter="all"
        >
          <span>All</span>
          ${
            totalUnreadCount > 0
              ? `<span class="pt-admin-filter-count">${totalUnreadCount}</span>`
              : ""
          }
        </button>
      `,
      ...categories.map((category) => {
        const unreadCount = counts[category.id] || 0;

        return `
          <button
            class="pt-admin-filter ${state.activeFilter === category.id ? "is-active" : ""}"
            type="button"
            data-admin-filter="${escapeHtml(category.id)}"
          >
            <span>${escapeHtml(category.label)}</span>
            ${
              unreadCount > 0
                ? `<span class="pt-admin-filter-count">${unreadCount}</span>`
                : ""
            }
          </button>
        `;
      }),
    ].join("");
  }

  function renderThreadList() {
    const items = getVisibleItems();

    if (!items.length) {
      threadList.innerHTML = `
        <div class="pt-admin-empty">
          No notifications are in this category yet.
        </div>
      `;
      return;
    }

    threadList.innerHTML = items
      .map((item) => {
        const preview = getListPreview(item);
        const isSystemItem = item.entryType === "system";

        return `
          <button
            class="pt-admin-thread-card ${item.id === state.activeThreadId ? "is-active" : ""} ${item.unreadCount ? "is-unread" : ""}"
            type="button"
            data-thread-id="${escapeHtml(item.id)}"
          >
            <div class="pt-admin-thread-head ${isSystemItem ? "pt-admin-thread-head--system" : ""}">
              ${
                isSystemItem
                  ? ""
                  : `<div class="pt-admin-thread-name">${escapeHtml(item.displayName || item.customer.name)}</div>`
              }
              <div class="pt-admin-thread-meta">
                ${
                  item.unreadCount
                    ? `<span class="pt-admin-unread-pill">${item.unreadCount} new</span>`
                    : ""
                }
                <div class="pt-admin-thread-time">${escapeHtml(item.updatedLabel)}</div>
              </div>
            </div>
            <div class="pt-admin-thread-preview ${isSystemItem ? "pt-admin-thread-preview--title" : ""}">
              ${escapeHtml(preview)}
            </div>
          </button>
        `;
      })
      .join("");
  }

  function renderDetail() {
    const activeItem = getVisibleItems().find((item) => item.id === state.activeThreadId);

    if (!activeItem) {
      state.view = "list";
      state.activeThreadId = "";
      threadPanel.hidden = false;
      detailPanelShell.hidden = true;
      detailPanel.hidden = true;
      detailHead.innerHTML = "";
      messageList.innerHTML = "";
      detailNote.hidden = true;
      detailNote.textContent = "";
      replyInput.value = "";
      setReplyVisibility(false);
      return;
    }

    threadPanel.hidden = true;
    detailPanelShell.hidden = false;
    detailPanel.hidden = false;
    detailHead.innerHTML =
      activeItem.entryType === "system"
        ? `
          <div class="pt-admin-detail-top pt-admin-detail-top--system">
            <div class="pt-admin-detail-name">${escapeHtml(activeItem.subject || activeItem.displayName)}</div>
          </div>
        `
        : `
          <div class="pt-admin-detail-top">
            <div>
              <div class="pt-admin-detail-name">${escapeHtml(activeItem.displayName || activeItem.customer.name)}</div>
              <div class="pt-admin-detail-contact">
                <span>${escapeHtml(activeItem.contactLine || activeItem.customer.email)} | ${escapeHtml(activeItem.customer.phone || "No phone provided")}</span>
              </div>
            </div>
          </div>
        `;

    messageList.innerHTML = activeItem.messages
      .map((message) => {
        const messageTone =
          message.sender === "admin"
            ? "admin"
            : message.sender === "system"
              ? "system"
              : "customer";
        const roleLabel =
          message.sender === "admin"
            ? "Admin Reply"
            : message.sender === "customer"
              ? "Customer Message"
              : "System Notification";

        return `
          <article class="pt-admin-message pt-admin-message--${messageTone}">
            ${
              message.sender === "system"
                ? ""
                : `<div class="pt-admin-message-role">${escapeHtml(roleLabel)}</div>`
            }
            <div class="pt-admin-message-copy">${escapeHtml(message.body)}</div>
            <div class="pt-admin-message-time">${escapeHtml(messaging.formatTimestamp(message.createdAt))}</div>
          </article>
        `;
      })
      .join("");

    if (canReplyToItem(activeItem)) {
      setReplyVisibility(true);
      detailNote.hidden = false;
      detailNote.textContent =
        "Reply here to send the response directly to the customer's My Notifications.";
      return;
    }

    setReplyVisibility(false);
    detailNote.hidden = true;
    detailNote.textContent = "";
    setReplyStatus("");
  }

  function syncPanels() {
    const showDetail = state.view === "detail" && Boolean(state.activeThreadId);

    threadPanel.hidden = showDetail;
    detailPanelShell.hidden = !showDetail;

    if (!showDetail) {
      detailPanel.hidden = true;
      detailHead.innerHTML = "";
      messageList.innerHTML = "";
      detailNote.hidden = true;
      detailNote.textContent = "";
      replyInput.value = "";
      setReplyVisibility(false);
      setReplyStatus("");
    }
  }

  function renderInbox() {
    renderFilters();
    renderThreadList();
    syncPanels();

    if (state.view === "detail" && state.activeThreadId) {
      renderDetail();
    }

    renderBadges();
  }

  function openThread(threadId) {
    const nextThreadId = String(threadId || "");

    if (!nextThreadId) {
      return;
    }

    messaging.markAdminItemSeen(nextThreadId);
    state.activeThreadId = nextThreadId;
    state.view = "detail";
    setReplyStatus("");
    renderInbox();

    const activeItem = getVisibleItems().find((item) => item.id === state.activeThreadId);
    if (canReplyToItem(activeItem)) {
      replyInput.focus();
      return;
    }

    backButton.focus();
  }

  async function openInbox() {
    state.isOpen = true;
    state.view = "list";
    state.activeThreadId = "";
    overlay.hidden = false;
    document.body.classList.add("pt-admin-inbox-open");
    setReplyStatus("");
    await syncAdminNotificationSources();
    renderInbox();

    const firstThreadButton = threadList.querySelector("[data-thread-id]");
    if (firstThreadButton) {
      firstThreadButton.focus();
      return;
    }

    closeButton.focus();
  }

  function closeInbox() {
    state.isOpen = false;
    overlay.hidden = true;
    document.body.classList.remove("pt-admin-inbox-open");
    renderBadges();
  }

  buttons.forEach((button) => {
    button.addEventListener("click", openInbox);
  });

  closeButton.addEventListener("click", closeInbox);

  markAllReadButton.addEventListener("click", () => {
    messaging.markAdminNotificationsSeen();
    setReplyStatus("");
    renderInbox();
  });

  overlay.addEventListener("click", (event) => {
    if (event.target === overlay) {
      closeInbox();
    }
  });

  filtersContainer.addEventListener("click", (event) => {
    const filterButton = event.target.closest("[data-admin-filter]");

    if (!filterButton) {
      return;
    }

    state.activeFilter = filterButton.dataset.adminFilter || "all";
    state.view = "list";
    state.activeThreadId = "";
    setReplyStatus("");
    renderInbox();
  });

  threadList.addEventListener("click", (event) => {
    const threadButton = event.target.closest("[data-thread-id]");

    if (!threadButton) {
      return;
    }

    openThread(threadButton.dataset.threadId || "");
  });

  backButton.addEventListener("click", () => {
    state.view = "list";
    setReplyStatus("");
    renderInbox();

    const selectedThreadButton = threadList.querySelector(
      `[data-thread-id="${state.activeThreadId}"]`,
    );
    if (selectedThreadButton) {
      selectedThreadButton.focus();
      return;
    }

    const firstThreadButton = threadList.querySelector("[data-thread-id]");
    if (firstThreadButton) {
      firstThreadButton.focus();
    }
  });

  replyForm.addEventListener("submit", (event) => {
    event.preventDefault();

    const activeItem = getVisibleItems().find((item) => item.id === state.activeThreadId);

    if (!canReplyToItem(activeItem)) {
      setReplyStatus("Replies are only available for customer inquiries.", true);
      return;
    }

    try {
      messaging.replyToThread(state.activeThreadId, replyInput.value);
      replyInput.value = "";
      setReplyStatus("Reply sent to the customer's My Notifications.");
      renderInbox();
      replyInput.focus();
    } catch (error) {
      setReplyStatus(error.message || "Unable to send the reply right now.", true);
    }
  });

  window.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && state.isOpen) {
      closeInbox();
    }
  });

  messaging.subscribe(() => {
    renderBadges();

    if (state.isOpen) {
      renderInbox();
    }
  });

  syncAdminNotificationSources();
  renderBadges();

  window.PlantTradeAdminInbox = {
    open: openInbox,
    close: closeInbox,
  };
})();
