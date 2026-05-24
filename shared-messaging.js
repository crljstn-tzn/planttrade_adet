(function () {
  if (window.PlantTradeMessaging) {
    return;
  }

  const THREADS_KEY = "plantTradeMessageThreads";
  const PROFILE_KEY = "plantTradeProfile";
  const TRANSACTION_KEY = "plantTradeAdminTransactionData";
  const CATALOG_KEY = "plantTradeAdminCatalogData";
  const ADMIN_SEEN_KEY = "plantTradeAdminSeenNotifications";
  const CHANGE_EVENT = "planttrade:messages-changed";
  const DEFAULT_PROFILE = {
    username: "",
    name: "",
    email: "",
    address: "",
    phone: "",
    password: "",
  };
  const LEGACY_CATEGORY_MAP = {
    general: "customer",
    delivery: "customer",
    product: "customer",
    payment: "customer",
  };
  const CATEGORY_DEFINITIONS = [
    {
      id: "customer",
      label: "Customer Inquiry",
      description: "Messages sent by customers from the contact section.",
    },
    {
      id: "order",
      label: "Order Notifications",
      description: "Track new orders, status updates, and cancelled orders.",
    },
    {
      id: "inventory",
      label: "Inventory Notifications",
      description: "Low stock, out of stock, and restock-needed alerts.",
    },
    {
      id: "seasonal",
      label: "Seasonal Notifications",
      description: "Season changes, off-season sales, and seasonal promotions.",
    },
  ];
  const CATEGORY_MAP = CATEGORY_DEFINITIONS.reduce((map, category) => {
    map[category.id] = category;
    return map;
  }, {});

  function normalizeText(value) {
    return String(value || "").trim();
  }

  function normalizeEmail(value) {
    return normalizeText(value).toLowerCase();
  }

  function normalizeTimestamp(value, fallback) {
    const candidate = value ? new Date(value) : null;
    if (candidate && !Number.isNaN(candidate.getTime())) {
      return candidate.toISOString();
    }

    return fallback || new Date().toISOString();
  }

  function createId(prefix) {
    return [
      prefix,
      Date.now().toString(36),
      Math.random().toString(36).slice(2, 8),
    ].join("-");
  }

  function cloneData(data) {
    return JSON.parse(JSON.stringify(data));
  }

  function dispatchChange() {
    window.dispatchEvent(new CustomEvent(CHANGE_EVENT));
  }

  function safeParse(value, fallback) {
    if (!value) {
      return fallback;
    }

    try {
      return JSON.parse(value);
    } catch (error) {
      return fallback;
    }
  }

  function resolveCategoryId(categoryId) {
    const rawId = normalizeText(categoryId).toLowerCase();
    const mappedId = LEGACY_CATEGORY_MAP[rawId] || rawId;
    return CATEGORY_MAP[mappedId] ? mappedId : "customer";
  }

  function getCategories() {
    return cloneData(CATEGORY_DEFINITIONS);
  }

  function getCategory(categoryId) {
    return CATEGORY_MAP[resolveCategoryId(categoryId)] || CATEGORY_MAP.customer;
  }

  function buildSubject(message) {
    const collapsed = normalizeText(message).replace(/\s+/g, " ");
    if (!collapsed) {
      return "Customer message";
    }

    return collapsed.length > 64 ? `${collapsed.slice(0, 61)}...` : collapsed;
  }

  function normalizeMessage(message, index) {
    if (!message || typeof message !== "object") {
      return null;
    }

    const sender = message.sender === "admin" ? "admin" : "customer";
    const body = normalizeText(message.body);

    if (!body) {
      return null;
    }

    return {
      id: normalizeText(message.id) || `message-${index + 1}`,
      sender,
      body,
      createdAt: normalizeTimestamp(message.createdAt),
      readByAdmin: sender === "admin" ? true : Boolean(message.readByAdmin),
      readByCustomer:
        sender === "customer" ? true : Boolean(message.readByCustomer),
    };
  }

  function normalizeThread(thread, index) {
    if (!thread || typeof thread !== "object") {
      return null;
    }

    const customer = thread.customer && typeof thread.customer === "object"
      ? thread.customer
      : {};
    const messages = Array.isArray(thread.messages)
      ? thread.messages
          .map((message, messageIndex) =>
            normalizeMessage(message, messageIndex),
          )
          .filter(Boolean)
      : [];

    if (!messages.length) {
      return null;
    }

    const lastMessage = messages[messages.length - 1];
    const createdAt = normalizeTimestamp(thread.createdAt, messages[0].createdAt);
    const updatedAt = normalizeTimestamp(thread.updatedAt, lastMessage.createdAt);

    return {
      id: normalizeText(thread.id) || `thread-${index + 1}`,
      customer: {
        name: normalizeText(customer.name) || DEFAULT_PROFILE.name,
        email: normalizeText(customer.email) || DEFAULT_PROFILE.email,
        phone: normalizeText(customer.phone) || DEFAULT_PROFILE.phone,
        address: normalizeText(customer.address) || DEFAULT_PROFILE.address,
      },
      categoryId: "customer",
      subject: normalizeText(thread.subject) || buildSubject(messages[0].body),
      createdAt,
      updatedAt,
      status: normalizeText(thread.status) || "open",
      messages,
    };
  }

  function normalizeCategoryName(value) {
    return normalizeText(value).toLowerCase().replace(/[^a-z0-9]+/g, " ").trim();
  }

  function sortItems(items) {
    return items.sort((left, right) => {
      return new Date(right.updatedAt).getTime() - new Date(left.updatedAt).getTime();
    });
  }

  function sortNotificationsByCreatedAt(items) {
    return items.sort((left, right) => {
      return new Date(right.createdAt).getTime() - new Date(left.createdAt).getTime();
    });
  }

  function getThreads() {
    const parsed = safeParse(localStorage.getItem(THREADS_KEY), []);

    if (!Array.isArray(parsed)) {
      return [];
    }

    return sortItems(
      parsed
        .map((thread, index) => normalizeThread(thread, index))
        .filter(Boolean),
    );
  }

  function saveThreads(threads) {
    const normalized = sortItems(
      threads
        .map((thread, index) => normalizeThread(thread, index))
        .filter(Boolean),
    );
    localStorage.setItem(THREADS_KEY, JSON.stringify(normalized));
    dispatchChange();
    return normalized;
  }

  function getCurrentCustomerProfile() {
    const stored = safeParse(localStorage.getItem(PROFILE_KEY), {});

    return {
      name: normalizeText(stored.name) || DEFAULT_PROFILE.name,
      email: normalizeText(stored.email) || DEFAULT_PROFILE.email,
      phone: normalizeText(stored.phone) || DEFAULT_PROFILE.phone,
      address: normalizeText(stored.address) || DEFAULT_PROFILE.address,
      username: normalizeText(stored.username) || DEFAULT_PROFILE.username,
    };
  }

  function buildCustomerProfile(overrides) {
    const knownProfile = getCurrentCustomerProfile();
    const payload = overrides && typeof overrides === "object" ? overrides : {};

    return {
      name: normalizeText(payload.name) || knownProfile.name,
      email: normalizeText(payload.email) || knownProfile.email,
      phone: normalizeText(payload.phone) || knownProfile.phone,
      address: normalizeText(payload.address) || knownProfile.address,
    };
  }

  function sendCustomerMessage(payload) {
    const customer = buildCustomerProfile(payload);
    const messageBody = normalizeText(payload && payload.message);

    if (!customer.name || !customer.email) {
      throw new Error("Please provide your name and email address.");
    }

    if (!messageBody) {
      throw new Error("Please enter your message before sending.");
    }

    const createdAt = new Date().toISOString();
    const nextThread = {
      id: createId("thread"),
      customer,
      categoryId: "customer",
      subject: buildSubject(messageBody),
      createdAt,
      updatedAt: createdAt,
      status: "open",
      messages: [
        {
          id: createId("message"),
          sender: "customer",
          body: messageBody,
          createdAt,
          readByAdmin: false,
          readByCustomer: true,
        },
      ],
    };

    const threads = getThreads();
    threads.unshift(nextThread);
    saveThreads(threads);
    return cloneData(nextThread);
  }

  function replyAsCustomer(threadId, body, customerOverrides) {
    const messageBody = normalizeText(body);
    const customer = buildCustomerProfile(customerOverrides);

    if (!messageBody) {
      throw new Error("Please enter a reply before sending.");
    }

    let updatedThread = null;

    mutateThreads((threads) => {
      const thread = threads.find((entry) => entry.id === threadId);

      if (!thread || !matchesCustomer(thread, customer)) {
        return false;
      }

      const createdAt = new Date().toISOString();
      thread.customer = {
        ...thread.customer,
        ...customer,
      };
      thread.messages.push({
        id: createId("message"),
        sender: "customer",
        body: messageBody,
        createdAt,
        readByAdmin: false,
        readByCustomer: true,
      });
      thread.updatedAt = createdAt;
      updatedThread = cloneData(thread);
      return true;
    });

    if (!updatedThread) {
      throw new Error("The selected conversation could not be found.");
    }

    return updatedThread;
  }

  function mutateThreads(mutator) {
    const threads = getThreads();
    const changed = mutator(threads);

    if (!changed) {
      return threads;
    }

    return saveThreads(threads);
  }

  function markAllCustomerMessagesRead() {
    mutateThreads((threads) => {
      let changed = false;

      threads.forEach((thread) => {
        thread.messages.forEach((message) => {
          if (message.sender === "customer" && !message.readByAdmin) {
            message.readByAdmin = true;
            changed = true;
          }
        });
      });

      return changed;
    });
  }

  function replyToThread(threadId, body) {
    const messageBody = normalizeText(body);

    if (!messageBody) {
      throw new Error("Please enter a reply before sending.");
    }

    let updatedThread = null;

    mutateThreads((threads) => {
      const thread = threads.find((entry) => entry.id === threadId);

      if (!thread) {
        return false;
      }

      const createdAt = new Date().toISOString();
      thread.messages.push({
        id: createId("message"),
        sender: "admin",
        body: messageBody,
        createdAt,
        readByAdmin: true,
        readByCustomer: false,
      });
      thread.updatedAt = createdAt;
      updatedThread = cloneData(thread);
      return true;
    });

    if (!updatedThread) {
      throw new Error("The selected message thread could not be found.");
    }

    return updatedThread;
  }

  function matchesCustomer(thread, customer) {
    const customerEmail = normalizeEmail(customer.email);
    const threadEmail = normalizeEmail(thread.customer.email);

    if (customerEmail && threadEmail) {
      return customerEmail === threadEmail;
    }

    return (
      normalizeText(thread.customer.name).toLowerCase() ===
      normalizeText(customer.name).toLowerCase()
    );
  }

  function getCustomerNotifications(customer) {
    const customerProfile = buildCustomerProfile(customer);

    return getThreads()
      .filter((thread) => matchesCustomer(thread, customerProfile))
      .flatMap((thread) => {
        const category = getCategory(thread.categoryId);

        return thread.messages.map((message) => {
          const isAdminReply = message.sender === "admin";

          return {
            id: message.id,
            threadId: thread.id,
            type: isAdminReply ? "reply" : "sent",
            categoryId: category.id,
            categoryLabel: category.label,
            title: isAdminReply
              ? "Admin replied to your customer inquiry"
              : "Message sent: Customer Inquiry",
            copy: message.body,
            unread: isAdminReply ? !message.readByCustomer : false,
            createdAt: message.createdAt,
            meta: formatTimestamp(message.createdAt),
          };
        });
      })
      .sort((left, right) => {
        return new Date(right.createdAt).getTime() - new Date(left.createdAt).getTime();
      });
  }

  function getCustomerThread(threadId, customer) {
    const customerProfile = buildCustomerProfile(customer);
    const thread = getThreads().find((entry) => {
      return entry.id === threadId && matchesCustomer(entry, customerProfile);
    });

    return thread ? cloneData(thread) : null;
  }

  function getCustomerUnreadCount(customer) {
    return getCustomerNotifications(customer).filter((item) => item.unread).length;
  }

  function markCustomerRepliesRead(customer) {
    const customerProfile = buildCustomerProfile(customer);

    mutateThreads((threads) => {
      let changed = false;

      threads.forEach((thread) => {
        if (!matchesCustomer(thread, customerProfile)) {
          return;
        }

        thread.messages.forEach((message) => {
          if (message.sender === "admin" && !message.readByCustomer) {
            message.readByCustomer = true;
            changed = true;
          }
        });
      });

      return changed;
    });
  }

  function markCustomerThreadRead(threadId, customer) {
    const customerProfile = buildCustomerProfile(customer);

    mutateThreads((threads) => {
      const thread = threads.find((entry) => {
        return entry.id === threadId && matchesCustomer(entry, customerProfile);
      });

      if (!thread) {
        return false;
      }

      let changed = false;
      thread.messages.forEach((message) => {
        if (message.sender === "admin" && !message.readByCustomer) {
          message.readByCustomer = true;
          changed = true;
        }
      });

      return changed;
    });
  }

  function parseLooseDate(value, fallback) {
    const rawValue = normalizeText(value);
    if (!rawValue) {
      return fallback;
    }

    const direct = new Date(rawValue);
    if (!Number.isNaN(direct.getTime())) {
      return direct.toISOString();
    }

    const match = rawValue.match(/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})$/);
    if (!match) {
      return fallback;
    }

    const month = Number(match[1]) - 1;
    const day = Number(match[2]);
    const yearValue = Number(match[3]);
    const year = yearValue < 100 ? 2000 + yearValue : yearValue;
    const parsed = new Date(year, month, day, 9, 0, 0);
    return Number.isNaN(parsed.getTime()) ? fallback : parsed.toISOString();
  }

  function formatCurrency(value) {
    return new Intl.NumberFormat("en-PH", {
      style: "currency",
      currency: "PHP",
      minimumFractionDigits: 2,
    }).format(Number(value || 0));
  }

  function formatTimestamp(value) {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
      return "";
    }

    return new Intl.DateTimeFormat("en-PH", {
      month: "short",
      day: "2-digit",
      year: "numeric",
      hour: "numeric",
      minute: "2-digit",
    }).format(date);
  }

  function getSeenNotificationMap() {
    const parsed = safeParse(localStorage.getItem(ADMIN_SEEN_KEY), {});
    return parsed && typeof parsed === "object" ? parsed : {};
  }

  function markAdminNotificationsSeen() {
    const nextSeenMap = getSeenNotificationMap();
    const seenAt = new Date().toISOString();

    getSystemNotifications().forEach((notification) => {
      nextSeenMap[notification.id] = seenAt;
    });

    localStorage.setItem(ADMIN_SEEN_KEY, JSON.stringify(nextSeenMap));
    dispatchChange();
  }

  function markAdminItemSeen(itemId) {
    let threadWasUpdated = false;

    mutateThreads((threads) => {
      const thread = threads.find((entry) => entry.id === itemId);

      if (!thread) {
        return false;
      }

      let changed = false;
      thread.messages.forEach((message) => {
        if (message.sender === "customer" && !message.readByAdmin) {
          message.readByAdmin = true;
          changed = true;
        }
      });

      threadWasUpdated = changed;
      return changed;
    });

    if (threadWasUpdated) {
      return;
    }

    const nextSeenMap = getSeenNotificationMap();
    nextSeenMap[itemId] = new Date().toISOString();
    localStorage.setItem(ADMIN_SEEN_KEY, JSON.stringify(nextSeenMap));
    dispatchChange();
  }

  function isSystemNotificationUnread(notification, seenMap) {
    const seenAt = seenMap[notification.id];

    if (!seenAt) {
      return true;
    }

    return new Date(seenAt).getTime() < new Date(notification.createdAt).getTime();
  }

  function getStoredTransactions() {
    const parsed = safeParse(localStorage.getItem(TRANSACTION_KEY), []);
    const source = Array.isArray(parsed) ? parsed : [];

    return source.map((item, index) => {
      const fallbackDate = new Date(2026, 2, Math.max(1, 28 - index), 9, 0, 0).toISOString();
      return {
        id: normalizeText(item.id) || `transaction-${index + 1}`,
        invoiceNumber: normalizeText(item.invoiceNumber) || `100${index + 1}`,
        orderId: normalizeText(item.orderId) || `PT-000${index + 1}`,
        name: normalizeText(item.name) || "Customer",
        amount: Number(item.amount || 0),
        payment: normalizeText(item.payment) || "COD",
        status: normalizeText(item.status) || "Pending",
        createdAt: parseLooseDate(item.date || item.createdAt, fallbackDate),
      };
    });
  }

  function getOrderNotifications() {
    return sortNotificationsByCreatedAt(
      getStoredTransactions().map((transaction) => {
        const statusKey = normalizeText(transaction.status).toLowerCase();
        const invoiceReference = transaction.invoiceNumber || transaction.orderId;
        let title = "Order status updated";
        let body = `${transaction.name}'s order ${invoiceReference} is now ${transaction.status}.`;

        if (!statusKey || statusKey === "pending" || statusKey === "confirmed") {
          title = "New order placed";
          body = `${transaction.name} placed order ${invoiceReference} totaling ${formatCurrency(transaction.amount)} via ${transaction.payment}.`;
        } else if (statusKey.includes("cancel") || statusKey.includes("fail")) {
          title = "Order cancelled";
          body = `${transaction.name}'s order ${invoiceReference} was cancelled before fulfillment.`;
        }

        return {
          id: `order-${transaction.id}-${statusKey || "pending"}`,
          categoryId: "order",
          title,
          body,
          createdAt: transaction.createdAt,
        };
      }),
    );
  }

  function getStoredInventory() {
    const parsed = safeParse(localStorage.getItem(CATALOG_KEY), {});
    const inventory = Array.isArray(parsed && parsed.inventory)
      ? parsed.inventory
      : [];

    return inventory.map((item, index) => {
      return {
        id: normalizeText(item.id) || `inventory-${index + 1}`,
        variety: normalizeText(item.variety) || normalizeText(item.name) || "Plant",
        plant: normalizeText(item.plant) || normalizeText(item.item) || "Variety",
        category: normalizeText(item.category),
        type: normalizeText(item.type) || "-",
        size: normalizeText(item.size) || "-",
        availableQuantity: Number.isFinite(Number(item.availableQuantity))
          ? Number(item.availableQuantity)
          : Number(item.stock) || 0,
      };
    });
  }

  function getInventoryNotifications() {
    const inventory = getStoredInventory();
    const notifications = [];

    inventory.forEach((item, index) => {
      const quantity = Math.max(0, Number(item.availableQuantity || 0));
      const itemLabel = [item.variety, item.plant, item.type, item.size]
        .filter(Boolean)
        .join(" - ");
      const baseDate = new Date(2026, 2, Math.max(1, 30 - index), 8, 0, 0).toISOString();
      const categoryName = normalizeCategoryName(item.category);
      const typeName = normalizeCategoryName(item.type);
      let lowStockThreshold = 0;

      if (categoryName === "forest trees") {
        lowStockThreshold = 30;
      } else if (categoryName === "ornamental") {
        lowStockThreshold = 12;
      } else if (typeName.includes("graft")) {
        lowStockThreshold = 10;
      }

      if (quantity <= 0) {
        notifications.push({
          id: `inventory-out-${item.id}-0`,
          categoryId: "inventory",
          title: "Out of stock",
          body: `${itemLabel} is out of stock. Restock is needed immediately.`,
          createdAt: baseDate,
        });
        return;
      }

      if (lowStockThreshold > 0 && quantity <= lowStockThreshold) {
        notifications.push({
          id: `inventory-low-${item.id}-${quantity}`,
          categoryId: "inventory",
          title: "Low stock alert",
          body: `${itemLabel} only has ${quantity} item${quantity === 1 ? "" : "s"} left in inventory. Threshold: ${lowStockThreshold}.`,
          createdAt: baseDate,
        });
        return;
      }
    });

    return sortNotificationsByCreatedAt(notifications);
  }

  function getCurrentSeasonLabel(date) {
    const month = date.getMonth() + 1;

    if (month >= 3 && month <= 5) {
      return "summer";
    }

    if (month >= 6 && month <= 11) {
      return "rainy";
    }

    return "summer";
  }

  function getSeasonalNotifications() {
    const now = new Date();
    const seasonLabel = getCurrentSeasonLabel(now);
    const promoDate = new Date(now.getFullYear(), now.getMonth(), 1, 9, 0, 0);
    const saleDate = new Date(now.getFullYear(), now.getMonth(), 2, 10, 30, 0);
    const inventory = getStoredInventory();
    const plantsOnSale = Array.from(
      new Set(
        inventory
          .map((item) => normalizeText(item.plant))
          .filter(Boolean),
      ),
    ).slice(0, 8);
    const promoLabel = seasonLabel === "rainy" ? "Rainy Day" : "Summer";
    const saleList = plantsOnSale.length ? plantsOnSale.join(", ") : "No plants are listed on sale yet.";

    return sortNotificationsByCreatedAt([
      {
        id: `season-promo-${now.getFullYear()}-${now.getMonth() + 1}`,
        categoryId: "seasonal",
        title: `${promoLabel} sales promotion now enabled`,
        body: `${promoLabel} sales promotion is now enabled for the current season.`,
        createdAt: promoDate.toISOString(),
      },
      {
        id: `season-sale-${now.getFullYear()}-${now.getMonth() + 1}`,
        categoryId: "seasonal",
        title: "Plants on sale now",
        body: saleList,
        createdAt: saleDate.toISOString(),
      },
    ]);
  }

  function getSystemNotifications() {
    return sortNotificationsByCreatedAt([
      ...getOrderNotifications(),
      ...getInventoryNotifications(),
      ...getSeasonalNotifications(),
    ]);
  }

  function buildSystemInboxItem(notification, seenMap) {
    const category = getCategory(notification.categoryId);
    const unreadCount = isSystemNotificationUnread(notification, seenMap) ? 1 : 0;
    const message = {
      id: `${notification.id}-message`,
      sender: "system",
      body: notification.body,
      createdAt: notification.createdAt,
      readByAdmin: unreadCount === 0,
      readByCustomer: true,
    };

    return {
      id: notification.id,
      entryType: "system",
      allowReply: false,
      displayName: notification.title,
      contactLine: "PlantTrade system",
      customer: {
        name: "PlantTrade System",
        email: "System notification",
        phone: "",
        address: "",
      },
      categoryId: category.id,
      category,
      subject: notification.title,
      createdAt: notification.createdAt,
      updatedAt: notification.createdAt,
      messages: [message],
      latestMessage: message,
      unreadCount,
      preview: notification.title,
      updatedLabel: formatTimestamp(notification.createdAt),
    };
  }

  function buildCustomerInboxItem(thread) {
    const latestMessage = thread.messages[thread.messages.length - 1];
    const unreadCount = thread.messages.filter((message) => {
      return message.sender === "customer" && !message.readByAdmin;
    }).length;
    const category = getCategory("customer");

    return {
      ...cloneData(thread),
      entryType: "customer",
      allowReply: true,
      displayName: thread.customer.name,
      contactLine: thread.customer.email,
      categoryId: category.id,
      category,
      latestMessage: cloneData(latestMessage),
      unreadCount,
      preview:
        latestMessage.body.length > 92
          ? `${latestMessage.body.slice(0, 89)}...`
          : latestMessage.body,
      updatedLabel: formatTimestamp(thread.updatedAt),
    };
  }

  function getAdminThreads() {
    const seenMap = getSeenNotificationMap();
    const customerItems = getThreads().map(buildCustomerInboxItem);
    const systemItems = getSystemNotifications().map((notification) => {
      return buildSystemInboxItem(notification, seenMap);
    });

    return sortItems([...customerItems, ...systemItems]);
  }

  function getAdminUnreadCount() {
    return getAdminThreads().reduce((count, item) => {
      return count + item.unreadCount;
    }, 0);
  }

  function subscribe(listener) {
    if (typeof listener !== "function") {
      return function () {};
    }

    const handler = function () {
      listener();
    };

    window.addEventListener(CHANGE_EVENT, handler);

    return function () {
      window.removeEventListener(CHANGE_EVENT, handler);
    };
  }

  window.addEventListener("storage", (event) => {
    if (
      event.key === THREADS_KEY ||
      event.key === ADMIN_SEEN_KEY ||
      event.key === TRANSACTION_KEY ||
      event.key === CATALOG_KEY
    ) {
      dispatchChange();
    }
  });

  window.PlantTradeMessaging = {
    getCategories,
    getCurrentCustomerProfile,
    sendCustomerMessage,
    replyAsCustomer,
    getAdminThreads,
    getAdminUnreadCount,
    markAllCustomerMessagesRead,
    markAdminNotificationsSeen,
    markAdminItemSeen,
    replyToThread,
    getCustomerNotifications,
    getCustomerThread,
    getCustomerUnreadCount,
    markCustomerRepliesRead,
    markCustomerThreadRead,
    formatTimestamp,
    notifyDataChanged: dispatchChange,
    subscribe,
  };
})();
