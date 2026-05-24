(function () {
  const PROFILE_AVATAR_KEY = "plantTradeProfileAvatar";
  const EMPTY_AVATAR =
    "data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=";

  function applyProfileAvatar() {
    let savedAvatar = "";

    try {
      savedAvatar = window.localStorage.getItem(PROFILE_AVATAR_KEY) || "";
    } catch (error) {
      savedAvatar = "";
    }

    document.querySelectorAll("[data-profile-avatar]").forEach((image) => {
      image.src = savedAvatar || EMPTY_AVATAR;
      image.toggleAttribute("data-has-avatar", Boolean(savedAvatar));
    });
  }

  window.PlantTradeProfileAvatar = {
    apply: applyProfileAvatar,
    key: PROFILE_AVATAR_KEY,
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", applyProfileAvatar);
  } else {
    applyProfileAvatar();
  }

  window.addEventListener("storage", (event) => {
    if (event.key === PROFILE_AVATAR_KEY) {
      applyProfileAvatar();
    }
  });
})();
