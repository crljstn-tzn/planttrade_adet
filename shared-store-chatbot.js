(function () {
  const API_ENDPOINT = "api/chatbot.php";
  const SESSION_ENDPOINT = "api/session.php";
  const STORAGE_KEY_PREFIX = "planttrade-store-chatbot-history";
  const MAX_HISTORY = 16;

  const style = document.createElement("style");
  style.textContent = `
    .pt-chatbot-shell {
      position: fixed;
      right: 24px;
      bottom: 24px;
      z-index: 1200;
      font-family: "DM Sans", "Segoe UI", sans-serif;
      color: #183a1f;
    }

    .pt-chatbot-toggle {
      width: 72px;
      height: 72px;
      border: 2px solid #183a1f;
      border-radius: 24px;
      cursor: pointer;
      color: #fffdf7;
      background: #214d29;
      box-shadow: none;
      transition:
        transform 0.18s ease,
        background-color 0.18s ease,
        border-color 0.18s ease;
    }

    .pt-chatbot-toggle:hover {
      transform: translateY(-2px);
      background: #183a1f;
      border-color: #102916;
    }

    .pt-chatbot-toggle svg {
      width: 28px;
      height: 28px;
      display: block;
      margin: 0 auto;
    }

    .pt-chatbot-panel {
      position: absolute;
      right: 0;
      bottom: 88px;
      width: min(410px, calc(100vw - 28px));
      height: min(700px, calc(100vh - 116px));
      display: none;
      flex-direction: column;
      overflow: hidden;
      border-radius: 28px;
      border: 2px solid #2f6134;
      background: #f7f5ec;
      box-shadow: none;
    }

    .pt-chatbot-panel.open {
      display: flex;
    }

    .pt-chatbot-messages {
      flex: 1;
      padding: 18px 18px 12px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 14px;
      min-height: 0;
    }

    .pt-chatbot-message {
      max-width: 86%;
      padding: 13px 15px;
      border-radius: 20px;
      line-height: 1.5;
      font-size: 0.88rem;
      white-space: pre-wrap;
      word-break: break-word;
      box-shadow: none;
    }

    .pt-chatbot-message.bot {
      align-self: flex-start;
      border-bottom-left-radius: 8px;
      background: #edf4e4;
      color: #183a1f;
      border: 1px solid #bfd0b7;
    }

    .pt-chatbot-message.user {
      align-self: flex-end;
      border-bottom-right-radius: 8px;
      background: #2f6134;
      color: #fffdf7;
      border: 1px solid #214d29;
    }

    .pt-chatbot-message.bot::before,
    .pt-chatbot-message.user::before {
      display: block;
      margin-bottom: 6px;
      font-size: 0.68rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      opacity: 0.8;
    }

    .pt-chatbot-message.bot::before {
      content: "PlantTrade";
      color: #35593a;
    }

    .pt-chatbot-message.user::before {
      content: "You";
      color: rgba(255, 253, 247, 0.82);
    }

    .pt-chatbot-suggestions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      padding: 0 18px 10px;
    }

    .pt-chatbot-chip {
      border: 1px solid #b8c9ae;
      background: #ffffff;
      color: #183a1f;
      border-radius: 999px;
      padding: 9px 13px;
      font-size: 0.8rem;
      font-weight: 600;
      cursor: pointer;
      transition:
        transform 0.16s ease,
        background-color 0.16s ease,
        border-color 0.16s ease;
    }

    .pt-chatbot-chip:hover {
      transform: translateY(-1px);
      background: #edf4e4;
      border-color: #9fba95;
    }

    .pt-chatbot-status {
      padding: 0 18px 12px;
      color: #35593a;
      font-size: 0.72rem;
      line-height: 1.45;
    }

    .pt-chatbot-status strong {
      color: #183a1f;
    }

    .pt-chatbot-form {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 98px;
      gap: 12px;
      padding: 14px 18px 18px;
      border-top: 1px solid #cfdac7;
      background: #f2efdf;
    }

    .pt-chatbot-input {
      height: 56px;
      min-height: 56px;
      max-height: 56px;
      resize: none;
      overflow-y: auto;
      border-radius: 18px;
      border: 1px solid #bfcdb5;
      background: #fffdf7;
      padding: 16px 15px;
      font: inherit;
      color: #183a1f;
      box-shadow: none;
    }

    .pt-chatbot-input:focus {
      outline: none;
      border-color: #5b8f60;
      box-shadow: 0 0 0 2px rgba(91, 143, 96, 0.16);
    }

    .pt-chatbot-submit {
      border: none;
      border-radius: 18px;
      width: 98px;
      min-width: 98px;
      height: 56px;
      padding: 0;
      cursor: pointer;
      font: inherit;
      font-weight: 700;
      color: #fffdf7;
      background: #214d29;
      box-shadow: none;
    }

    .pt-chatbot-submit:hover {
      background: #183a1f;
    }

    .pt-chatbot-submit[disabled] {
      cursor: wait;
      opacity: 0.72;
    }

    @media (max-width: 640px) {
      .pt-chatbot-shell {
        right: 14px;
        left: 14px;
        bottom: 14px;
      }

      .pt-chatbot-toggle {
        margin-left: auto;
        display: block;
      }

      .pt-chatbot-panel {
        width: 100%;
        right: 0;
        bottom: 86px;
        height: min(74vh, 700px);
      }
    }
  `;
  document.head.appendChild(style);

  let storageKey = `${STORAGE_KEY_PREFIX}:guest`;

  function buildStorageKey(session) {
    const authenticated = Boolean(
      session && session.authenticated && session.user,
    );
    if (!authenticated) {
      return `${STORAGE_KEY_PREFIX}:guest`;
    }

    const userId = Number(session.user.id || 0);
    if (userId > 0) {
      return `${STORAGE_KEY_PREFIX}:user:${userId}`;
    }

    const username = String(session.user.username || "").trim().toLowerCase();
    if (username) {
      return `${STORAGE_KEY_PREFIX}:user:${username}`;
    }

    return `${STORAGE_KEY_PREFIX}:guest`;
  }

  function loadHistory() {
    try {
      const raw = window.localStorage.getItem(storageKey);
      const parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed : [];
    } catch (error) {
      return [];
    }
  }

  function saveHistory(history) {
    try {
      window.localStorage.setItem(
        storageKey,
        JSON.stringify(history.slice(-MAX_HISTORY)),
      );
    } catch (error) {}
  }

  function createMessage(role, text) {
    return { role, text: String(text || "").trim() };
  }

  function plantIconMarkup() {
    return `
      <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M12 20V11"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
        />
        <path
          d="M12 11c0-3.6 2.3-6.2 6.1-7.7.5-.2.9.3.8.8-.6 3.8-2.8 6.4-6.3 7.6-.3.1-.6-.2-.6-.7Z"
          fill="currentColor"
        />
        <path
          d="M12 13c0-3.2-2.1-5.7-5.8-7.2-.5-.2-.9.3-.8.8.5 3.5 2.8 6.1 6 7.2.3.1.6-.1.6-.8Z"
          fill="currentColor"
        />
      </svg>
    `;
  }

  function closeIconMarkup() {
    return `
      <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M7 7L17 17M17 7L7 17"
          stroke="currentColor"
          stroke-width="2.2"
          stroke-linecap="round"
        />
      </svg>
    `;
  }

  const shell = document.createElement("section");
  shell.className = "pt-chatbot-shell";
  shell.innerHTML = `
    <div class="pt-chatbot-panel" id="ptChatbotPanel" aria-live="polite">
      <div class="pt-chatbot-messages" id="ptChatbotMessages"></div>
      <div class="pt-chatbot-suggestions" id="ptChatbotSuggestions"></div>
      <div class="pt-chatbot-status" id="ptChatbotStatus"></div>
      <form class="pt-chatbot-form" id="ptChatbotForm">
        <textarea
          class="pt-chatbot-input"
          id="ptChatbotInput"
          placeholder="Ask anything"
          rows="2"
        ></textarea>
        <button class="pt-chatbot-submit" id="ptChatbotSubmit" type="submit">Send</button>
      </form>
    </div>
    <button class="pt-chatbot-toggle" id="ptChatbotToggle" type="button" aria-label="Open store assistant">
      ${plantIconMarkup()}
    </button>
  `;
  document.body.appendChild(shell);

  const panel = shell.querySelector("#ptChatbotPanel");
  const toggle = shell.querySelector("#ptChatbotToggle");
  const form = shell.querySelector("#ptChatbotForm");
  const input = shell.querySelector("#ptChatbotInput");
  const submit = shell.querySelector("#ptChatbotSubmit");
  const messages = shell.querySelector("#ptChatbotMessages");
  const suggestions = shell.querySelector("#ptChatbotSuggestions");
  const status = shell.querySelector("#ptChatbotStatus");

  let history = [];
  let latestSuggestions = [
    "What plants are on sale?",
    "How much is Snake Plant?",
    "Track my latest order",
  ];
  let latestStatus = "Waiting for first reply.";

  function scrollMessagesToLatest() {
    messages.scrollTop = messages.scrollHeight;
  }

  function renderMessages() {
    messages.innerHTML = "";
    history.forEach((entry) => {
      const bubble = document.createElement("div");
      bubble.className = `pt-chatbot-message ${entry.role === "user" ? "user" : "bot"}`;
      bubble.textContent = entry.text;
      messages.appendChild(bubble);
    });
    scrollMessagesToLatest();
  }

  function renderSuggestions() {
    suggestions.innerHTML = "";
    latestSuggestions.forEach((label) => {
      const chip = document.createElement("button");
      chip.type = "button";
      chip.className = "pt-chatbot-chip";
      chip.textContent = label;
      chip.addEventListener("click", () => {
        input.value = label;
        submitMessage(label);
      });
      suggestions.appendChild(chip);
    });
  }

  function renderStatus() {
    status.innerHTML = `<strong>Status:</strong> ${latestStatus}`;
  }

  async function resolveSessionStorageKey() {
    try {
      const response = await fetch(SESSION_ENDPOINT, {
        headers: { Accept: "application/json" },
      });
      const session = await response.json();
      storageKey = buildStorageKey(session);
    } catch (error) {
      storageKey = `${STORAGE_KEY_PREFIX}:guest`;
    }
  }

  async function initializeHistory() {
    await resolveSessionStorageKey();
    history = loadHistory();

    if (!history.length) {
      history = [
        createMessage(
          "bot",
          "Hello! Ask me about products, inventory, prices, discounts, or your own orders if you're logged in.",
        ),
      ];
      saveHistory(history);
    }

    renderMessages();
    renderSuggestions();
    renderStatus();
  }

  function setOpen(nextOpen) {
    panel.classList.toggle("open", nextOpen);
    toggle.setAttribute("aria-expanded", nextOpen ? "true" : "false");
    toggle.innerHTML = nextOpen ? closeIconMarkup() : plantIconMarkup();
    if (nextOpen) {
      window.requestAnimationFrame(scrollMessagesToLatest);
      window.setTimeout(() => input.focus(), 30);
    }
  }

  async function submitMessage(rawText) {
    const text = String(rawText || input.value || "").trim();
    if (!text) return;

    history.push(createMessage("user", text));
    history.push(createMessage("bot", "Checking the store database..."));
    saveHistory(history);
    renderMessages();
    input.value = "";
    submit.disabled = true;

    try {
      const response = await fetch(API_ENDPOINT, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({
          message: text,
          page: window.location.pathname.split("/").pop() || "",
        }),
      });

      const result = await response.json();
      history.pop();

      if (!response.ok || !result || !result.success) {
        history.push(
          createMessage(
            "bot",
            (result && result.message) || "I couldn't answer that right now.",
          ),
        );
        latestStatus = "Request failed before a provider reply was returned.";
      } else {
        history.push(createMessage("bot", result.reply || "No reply available."));
        if (Array.isArray(result.suggestions) && result.suggestions.length) {
          latestSuggestions = result.suggestions.slice(0, 3);
        }
        const mode = String(result.mode || "").trim();
        const provider = String(result.provider || "").trim();
        const model = String(result.model || "").trim();
        const providerError = String(result.providerError || "").trim();
        const statusMessage = String(result.statusMessage || "").trim();
        if (mode === "hybrid-llm") {
          latestStatus = statusMessage || `Using ${provider || "provider"}${model ? ` (${model})` : ""}.`;
        } else {
          latestStatus = statusMessage || "Using local PHP fallback.";
        }
        if (providerError) {
          latestStatus += ` Error: ${providerError}`;
        }
      }
    } catch (error) {
      history.pop();
      history.push(
        createMessage(
          "bot",
          "I couldn't reach the store assistant right now. Please try again in a moment.",
        ),
      );
      latestStatus = "Network request failed before chatbot processing finished.";
    }

    saveHistory(history);
    renderMessages();
    renderSuggestions();
    renderStatus();
    submit.disabled = false;
  }

  toggle.addEventListener("click", () => {
    setOpen(!panel.classList.contains("open"));
  });

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    submitMessage();
  });

  input.addEventListener("keydown", (event) => {
    if (event.key === "Enter" && !event.shiftKey) {
      event.preventDefault();
      submitMessage();
    }
  });

  initializeHistory();
})();
