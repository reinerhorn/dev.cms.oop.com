document.addEventListener("DOMContentLoaded", function () {
  const selector = document.getElementById("LanguageSelector");
  if (!selector) return;

  const button = selector.querySelector(".language-button");
  const list = selector.querySelector(".language-list");
  const items = selector.querySelectorAll(".language-option");

  selector.addEventListener("mousedown", function (e) {
    e.stopPropagation();
  });

  if (!button || !list || items.length === 0) return;

  button.addEventListener("click", function (e) {
    e.preventDefault();
    e.stopPropagation();
    selector.classList.toggle("open");
  });

  items.forEach(function (item) {
    item.addEventListener("click", function () {
      const lang = item.getAttribute("data-lang");
      if (!lang) return;

      fetch("/ajax/set_language.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json"
        },
        body: JSON.stringify({ language: lang })
      })
        .then(function (res) {
          if (!res.ok) {
            throw new Error("Language not set");
          }
          return res.json();
        })
        .then(function () {
          // Session-Sprache wurde gespeichert.
          // Die öffentliche URL bleibt unverändert.
          window.location.reload();
        })
        .catch(function (err) {
          console.error("Language selector error:", err);
        });
    });
  });

  document.addEventListener("mousedown", function (e) {
    if (!selector.contains(e.target)) {
      selector.classList.remove("open");
    }
  });
});
