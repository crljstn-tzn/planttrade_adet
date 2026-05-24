(function () {
  let refs = null;
  let previousBodyOverflow = "";

  function ensureModal() {
    if (refs) {
      return refs;
    }

    const overlay = document.createElement("div");
    overlay.className = "pt-invoice-overlay";
    overlay.hidden = true;
    overlay.innerHTML = `
      <section class="pt-invoice-popup" role="dialog" aria-modal="true" aria-labelledby="ptInvoiceTitle">
        <header class="pt-invoice-top">
          <div class="pt-invoice-rule" aria-hidden="true"></div>
          <div class="pt-invoice-header-actions">
            <h2 class="pt-invoice-title" id="ptInvoiceTitle">INVOICE</h2>
            <button class="pt-invoice-close" id="ptInvoiceClose" type="button" aria-label="Close invoice">&times;</button>
          </div>
        </header>

        <section class="pt-invoice-meta">
          <div>
            <section class="pt-invoice-block">
              <h2>ISSUED TO:</h2>
              <div class="pt-invoice-party" id="ptInvoiceIssuedTo"></div>
            </section>

            <section class="pt-invoice-block">
              <h2>FROM:</h2>
              <div class="pt-invoice-party" id="ptInvoiceIssuedFrom"></div>
            </section>
          </div>

          <dl class="pt-invoice-facts">
            <div class="pt-invoice-fact-row">
              <dt>INVOICE NO:</dt>
              <dd id="ptInvoiceNumber"></dd>
            </div>
            <div class="pt-invoice-fact-row">
              <dt>ORDER DATE:</dt>
              <dd id="ptInvoiceOrderDate"></dd>
            </div>
            <div class="pt-invoice-fact-row">
              <dt>DELIVERY DATE:</dt>
              <dd id="ptInvoiceDeliveryDate"></dd>
            </div>
          </dl>
        </section>

        <section class="pt-invoice-table-wrap">
          <table class="pt-invoice-table">
            <thead>
              <tr>
                <th>PLANT</th>
                <th>PRODUCT</th>
                <th>TYPE</th>
                <th>SIZE</th>
                <th>QUANTITY</th>
                <th>PRICE</th>
                <th>AMOUNT</th>
              </tr>
            </thead>
            <tbody id="ptInvoiceRows"></tbody>
          </table>
        </section>

        <div class="pt-invoice-total">
          <span>TOTAL</span>
          <strong id="ptInvoiceTotal"></strong>
        </div>

        <div class="pt-invoice-bottom-rule" aria-hidden="true"></div>

        <footer class="pt-invoice-footer">
          <button class="pt-invoice-exit" id="ptInvoiceExit" type="button">EXIT</button>
        </footer>
      </section>
    `;

    document.body.appendChild(overlay);

    refs = {
      overlay,
      close: overlay.querySelector("#ptInvoiceClose"),
      exit: overlay.querySelector("#ptInvoiceExit"),
      issuedTo: overlay.querySelector("#ptInvoiceIssuedTo"),
      issuedFrom: overlay.querySelector("#ptInvoiceIssuedFrom"),
      invoiceNumber: overlay.querySelector("#ptInvoiceNumber"),
      orderDate: overlay.querySelector("#ptInvoiceOrderDate"),
      deliveryDate: overlay.querySelector("#ptInvoiceDeliveryDate"),
      rows: overlay.querySelector("#ptInvoiceRows"),
      total: overlay.querySelector("#ptInvoiceTotal"),
    };

    refs.close.addEventListener("click", close);
    refs.exit.addEventListener("click", close);
    refs.overlay.addEventListener("click", (event) => {
      if (event.target === refs.overlay) {
        close();
      }
    });

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && refs && !refs.overlay.hidden) {
        close();
      }
    });

    return refs;
  }

  function formatDate(value) {
    const parts = String(value || "")
      .split("/")
      .map((part) => part.trim())
      .filter(Boolean);

    if (parts.length !== 3) {
      return value || "-";
    }

    return `${parts[0].padStart(2, "0")} / ${parts[1].padStart(2, "0")} / ${parts[2]
      .slice(-2)
      .padStart(2, "0")}`;
  }

  function formatRowMoney(value) {
    const numeric = Number(value || 0);
    return numeric > 0
      ? numeric.toLocaleString("en-PH", {
          minimumFractionDigits: 2,
          maximumFractionDigits: 2,
        })
      : "-";
  }

  function formatTotalMoney(value) {
    return `PHP ${Number(value || 0).toLocaleString("en-PH", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })}`;
  }

  function renderPartyLines(target, party) {
    target.replaceChildren();

    const lines = [
      party && party.name ? party.name : "",
      ...(party && Array.isArray(party.addressLines) ? party.addressLines : []),
    ].filter(Boolean);

    lines.forEach((line) => {
      const row = document.createElement("div");
      row.textContent = line;
      target.appendChild(row);
    });
  }

  function renderRows(target, items) {
    target.replaceChildren();

    if (!Array.isArray(items) || !items.length) {
      const row = document.createElement("tr");
      row.className = "pt-invoice-empty-row";

      const cell = document.createElement("td");
      cell.colSpan = 7;
      cell.textContent = "No invoice items available.";
      row.appendChild(cell);
      target.appendChild(row);
      return;
    }

    items.forEach((item) => {
      const row = document.createElement("tr");
      const values = [
        item.plant || "-",
        item.name || "-",
        item.type || "-",
        item.size || "-",
        String(item.quantity || 1),
        formatRowMoney(item.unitPrice),
        formatRowMoney(item.amount),
      ];

      values.forEach((value) => {
        const cell = document.createElement("td");
        cell.textContent = value;
        row.appendChild(cell);
      });

      target.appendChild(row);
    });
  }

  function open(invoice) {
    const modal = ensureModal();
    const payload = invoice || {};

    renderPartyLines(modal.issuedTo, payload.issuedTo || {});
    renderPartyLines(modal.issuedFrom, payload.issuedFrom || {});
    modal.invoiceNumber.textContent = payload.invoiceNumber || "-";
    modal.orderDate.textContent = formatDate(payload.orderDate);
    modal.deliveryDate.textContent = formatDate(payload.deliveryDate);
    renderRows(modal.rows, payload.items);
    modal.total.textContent = formatTotalMoney(payload.total || 0);

    previousBodyOverflow = document.body.style.overflow;
    modal.overlay.hidden = false;
    document.body.style.overflow = "hidden";
    modal.close.focus();
  }

  function close() {
    const modal = ensureModal();
    modal.overlay.hidden = true;
    document.body.style.overflow = previousBodyOverflow;
  }

  window.PlantTradeInvoiceModal = {
    open,
    close,
    isOpen() {
      return Boolean(refs && !refs.overlay.hidden);
    },
  };
})();
