// Show / hide password (works for any button with data-target)
document.querySelectorAll(".toggle-password").forEach((btn) => {
  btn.addEventListener("click", () => {
    const input = document.getElementById(btn.dataset.target);
    const hidden = input.type === "password";
    input.type = hidden ? "text" : "password";
    btn.textContent = hidden ? "Hide" : "Show";
  });
});

// Live password requirements checklist (register page only)
const pwInput = document.getElementById("password");
const pwRules = document.getElementById("pwRules");

if (pwInput && pwRules) {
  const checks = {
    length: (v) => v.length >= 8,
    upper: (v) => /[A-Z]/.test(v),
    number: (v) => /\d/.test(v),
    special: (v) => /[^A-Za-z0-9]/.test(v),
  };

  const updateRules = () => {
    pwRules.querySelectorAll("li").forEach((li) => {
      li.classList.toggle("ok", checks[li.dataset.rule](pwInput.value));
    });
  };

  pwInput.addEventListener("input", updateRules);
  updateRules(); // run once so refilled values show the right state
}

// Light / dark theme
const themeToggle = document.getElementById("themeToggle");

function applyTheme(theme) {
  document.documentElement.setAttribute("data-bs-theme", theme);
  localStorage.setItem("theme", theme);
}

if (themeToggle) {
  applyTheme(localStorage.getItem("theme") || "light");
  themeToggle.addEventListener("click", () => {
    const current = document.documentElement.getAttribute("data-bs-theme");
    applyTheme(current === "dark" ? "light" : "dark");
  });
}

const checks = {
  length: (v) => v.length >= 8,
  upper: (v) => /[A-Z]/.test(v),
  number: (v) => /\d/.test(v),
  special: (v) => /[^A-Za-z0-9\s]/.test(v),
  nospace: (v) => v.length > 0 && !/\s/.test(v),
};

// Profile photo: open the file picker, upload as soon as a file is chosen
const avatarButton = document.getElementById("avatarButton");
const avatarInput = document.getElementById("avatarInput");

if (avatarButton && avatarInput) {
  avatarButton.addEventListener("click", () => avatarInput.click());
  avatarInput.addEventListener("change", () => {
    if (avatarInput.files.length) {
      avatarInput.form.submit();
    }
  });
}
