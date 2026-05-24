(function () {
  const sessionUrl = "api/session.php";
  const adminUrl = "admin-dashboard.html";
  const homeUrl = "home.html";
  const pathname = String(window.location.pathname || "").toLowerCase();
  const pageName = pathname.split("/").pop() || "";
  const guestPages = new Set(["login.html", "signup.html", ""]);
  const root = document.documentElement;

  root.style.visibility = "hidden";

  async function routeSession() {
    try {
      const response = await fetch(sessionUrl, {
        headers: { Accept: "application/json" },
      });
      const session = await response.json();
      const isAuthenticated = Boolean(
        response.ok && session && session.authenticated && session.user,
      );
      const role = String(
        isAuthenticated && session.user && session.user.role ? session.user.role : "",
      ).toLowerCase();

      if (role === "admin") {
        window.location.replace(adminUrl);
        return;
      }

      if (isAuthenticated && guestPages.has(pageName)) {
        window.location.replace(homeUrl);
        return;
      }

      root.style.visibility = "";
    } catch (error) {
      root.style.visibility = "";
    }
  }

  routeSession();
})();
