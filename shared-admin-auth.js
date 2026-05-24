(function () {
  const loginUrl = "login.html";
  const fallbackUrl = "home.html";
  const profileUrl = "admin-profile.html";
  const sessionUrl = "api/session.php";
  const root = document.documentElement;

  root.style.visibility = "hidden";

  async function verifyAdminSession() {
    try {
      const response = await fetch(sessionUrl, {
        headers: { Accept: "application/json" },
      });
      const session = await response.json();

      if (!response.ok || !session || !session.authenticated || !session.user) {
        window.location.replace(loginUrl);
        return;
      }

      if (String(session.user.role || "").toLowerCase() !== "admin") {
        window.location.replace(fallbackUrl);
        return;
      }

      const adminName = String(
        session.user.username || session.user.email || "Admin",
      ).trim() || "Admin";
      document.querySelectorAll(".admin-meta strong").forEach((node) => {
        node.textContent = adminName;
      });

      document.querySelectorAll(".admin-pill").forEach((node) => {
        if (!(node instanceof HTMLElement)) {
          return;
        }

        if (node.tagName !== "BUTTON") {
          node.setAttribute("role", "link");
          node.tabIndex = 0;
        }

        if (node.dataset.profileBound === "true") {
          return;
        }

        node.dataset.profileBound = "true";
        node.addEventListener("click", () => {
          window.location.href = profileUrl;
        });
        node.addEventListener("keydown", (event) => {
          if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            window.location.href = profileUrl;
          }
        });
      });

      root.style.visibility = "";
    } catch (error) {
      window.location.replace(loginUrl);
    }
  }

  verifyAdminSession();
})();
