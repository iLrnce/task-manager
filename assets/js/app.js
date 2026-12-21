// Show / hide password (works for any button with data-target)
document.querySelectorAll(".toggle-password").forEach((btn) => {
  btn.addEventListener("click", () => {
    const input = document.getElementById(btn.dataset.target);
    const hidden = input.type === "password";
    input.type = hidden ? "text" : "password";
    btn.textContent = hidden ? "Hide" : "Show";
  });
});

// Live password requirements checklist
const pwInput = document.getElementById("password");
const pwRules = document.getElementById("pwRules");

if (pwInput && pwRules) {
  const checks = {
    length: (v) => v.length >= 8,
    upper: (v) => /[A-Z]/.test(v),
    number: (v) => /\d/.test(v),
    special: (v) => /[^A-Za-z0-9\s]/.test(v),
    nospace: (v) => v.length > 0 && !/\s/.test(v),
  };

  const updateRules = () => {
    pwRules.querySelectorAll("li").forEach((li) => {
      const check = checks[li.dataset.rule];
      li.classList.toggle("ok", check ? check(pwInput.value) : false);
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

// Profile photo: pick a file, crop it in a window, then upload the result
const avatarButton = document.getElementById("avatarButton");
const avatarInput = document.getElementById("avatarInput");
const cropModalEl = document.getElementById("cropModal");

if (
  avatarButton &&
  avatarInput &&
  cropModalEl &&
  window.Cropper &&
  window.bootstrap
) {
  const cropImage = document.getElementById("cropImage");
  const cropZoom = document.getElementById("cropZoom");
  const cropSave = document.getElementById("cropSave");
  const clientError = document.getElementById("avatarClientError");
  const cropModal = new bootstrap.Modal(cropModalEl);

  let cropper = null;
  let objectUrl = null;
  let minZoom = 1;
  let maxZoom = 4;
  let saving = false;

  avatarButton.addEventListener("click", () => avatarInput.click());

  avatarInput.addEventListener("change", () => {
    const file = avatarInput.files[0];
    if (!file) return;

    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
      clientError.textContent = "Use a JPG, PNG, or WebP image.";
      avatarInput.value = "";
      return;
    }
    if (file.size > 20 * 1024 * 1024) {
      clientError.textContent = "That image is too large. Use one under 20 MB.";
      avatarInput.value = "";
      return;
    }

    clientError.textContent = "";
    objectUrl = URL.createObjectURL(file);
    cropImage.src = objectUrl;
    cropModal.show();
  });

  // Start the cropper only once the window is visible, so it can measure its size
  cropModalEl.addEventListener("shown.bs.modal", () => {
    cropper = new Cropper(cropImage, {
      aspectRatio: 1,
      viewMode: 1,
      dragMode: "move",
      autoCropArea: 1,
      cropBoxMovable: false,
      cropBoxResizable: false,
      guides: false,
      center: false,
      highlight: false,
      background: false,
      toggleDragModeOnDblclick: false,
      ready() {
        const data = cropper.getCanvasData();
        minZoom = data.width / data.naturalWidth;
        maxZoom = minZoom * 4;
        cropZoom.value = 0;
      },
      zoom(e) {
        // keep the slider in step when the user scrolls or pinches
        const v = (e.detail.ratio - minZoom) / (maxZoom - minZoom);
        cropZoom.value = Math.min(1, Math.max(0, v));
      },
    });
  });

  cropZoom.addEventListener("input", () => {
    if (cropper) {
      cropper.zoomTo(minZoom + (maxZoom - minZoom) * cropZoom.value);
    }
  });

  // Clean up whenever the window closes
  cropModalEl.addEventListener("hidden.bs.modal", () => {
    if (cropper) {
      cropper.destroy();
      cropper = null;
    }
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = null;
    }
    cropImage.removeAttribute("src");
    if (!saving) {
      avatarInput.value = ""; // cancelled: forget the chosen file
    }
  });

  cropSave.addEventListener("click", () => {
    if (!cropper || saving) return;
    cropSave.disabled = true;

    cropper
      .getCroppedCanvas({
        width: 512,
        height: 512,
        fillColor: "#fff",
        imageSmoothingQuality: "high",
      })
      .toBlob(
        (blob) => {
          if (!blob) {
            cropSave.disabled = false;
            return;
          }
          // Put the cropped image into the file input, then submit the form
          const dt = new DataTransfer();
          dt.items.add(new File([blob], "avatar.jpg", { type: "image/jpeg" }));
          avatarInput.files = dt.files;
          saving = true;
          avatarInput.form.submit();
        },
        "image/jpeg",
        0.9,
      );
  });
}

// ---- Tasks page: time remaining ----
function describeRemaining(due) {
  const diff = due.getTime() - Date.now();
  const mins = Math.floor(Math.abs(diff) / 60000);
  const days = Math.floor(mins / 1440);
  const hours = Math.floor((mins % 1440) / 60);
  const minutes = mins % 60;

  const parts = [];
  if (days) parts.push(days + (days === 1 ? " day" : " days"));
  if (hours) parts.push(hours + (hours === 1 ? " hour" : " hours"));
  if (!days && (minutes || !hours)) {
    parts.push(minutes + (minutes === 1 ? " minute" : " minutes"));
  }
  const text = parts.slice(0, 2).join(" ");

  return {
    text: diff >= 0 ? text + " left" : "Overdue by " + text,
    overdue: diff < 0,
    soon: diff >= 0 && diff < 24 * 60 * 60 * 1000,
  };
}

// Countdown on each task card, refreshed every 30 seconds
const timeLeftEls = document.querySelectorAll(".time-left[data-due]");

function refreshTimeLeft() {
  timeLeftEls.forEach((el) => {
    const r = describeRemaining(new Date(el.dataset.due));
    el.textContent = r.text;
    el.classList.toggle("text-danger", r.overdue);
    el.classList.toggle("time-soon", r.soon);
  });
}

if (timeLeftEls.length) {
  refreshTimeLeft();
  setInterval(refreshTimeLeft, 30000);
}

// Live "time remaining" line under the deadline field in the add window
const dueInput = document.getElementById("due_at");
const dueRemaining = document.getElementById("dueRemaining");

if (dueInput && dueRemaining) {
  const updateDue = () => {
    if (!dueInput.value) {
      dueRemaining.textContent = "Pick a deadline to see the time remaining.";
      return;
    }
    const r = describeRemaining(new Date(dueInput.value));
    dueRemaining.textContent = r.overdue
      ? r.text
      : "Time remaining: " + r.text.replace(/ left$/, "");
  };
  dueInput.addEventListener("input", updateDue);
  updateDue(); // also covers a value refilled after an error
}

// Put the cursor in the name field when the add window opens
const taskModalEl = document.getElementById("taskModal");
if (taskModalEl) {
  taskModalEl.addEventListener("shown.bs.modal", () => {
    document.getElementById("title").focus();
  });
}

// ---- Edit task window ----
const editModalEl = document.getElementById("editModal");

if (editModalEl) {
  const editDueInput = document.getElementById("edit_due_at");
  const editRemaining = document.getElementById("editDueRemaining");

  const updateEditDue = () => {
    if (!editDueInput.value) {
      editRemaining.textContent = "Pick a deadline to see the time remaining.";
      return;
    }
    const r = describeRemaining(new Date(editDueInput.value));
    editRemaining.textContent = r.overdue
      ? r.text
      : "Time remaining: " + r.text.replace(/ left$/, "");
  };

  // Fill the window from the button that opened it
  editModalEl.addEventListener("show.bs.modal", (e) => {
    const btn = e.relatedTarget;
    if (btn && btn.dataset.id) {
      document.getElementById("edit_id").value = btn.dataset.id;
      document.getElementById("edit_title").value = btn.dataset.title || "";
      document.getElementById("edit_description").value =
        btn.dataset.description || "";
      editDueInput.value = btn.dataset.due || "";
    }
    updateEditDue();
  });

  editModalEl.addEventListener("shown.bs.modal", () => {
    document.getElementById("edit_title").focus();
  });
  editDueInput.addEventListener("input", updateEditDue);
}

// ---- Trash page: select all, bulk buttons, confirmations ----
const trashForm = document.getElementById("trashForm");

if (trashForm) {
  const boxes = [...trashForm.querySelectorAll(".trash-check")];
  const trashAll = document.getElementById("trashAll");
  const trashCount = document.getElementById("trashCount");
  const bulkButtons = trashForm.querySelectorAll(".bulk-btn");

  const syncTrash = () => {
    const n = boxes.filter((b) => b.checked).length;
    trashCount.textContent = n ? n + " selected" : "Select tasks";
    bulkButtons.forEach((b) => (b.disabled = n === 0));
    trashAll.checked = n > 0 && n === boxes.length;
    trashAll.indeterminate = n > 0 && n < boxes.length;
  };

  trashAll.addEventListener("change", () => {
    boxes.forEach((b) => (b.checked = trashAll.checked));
    syncTrash();
  });
  boxes.forEach((b) => b.addEventListener("change", syncTrash));

  // Ask before anything marked data-confirm is submitted
  trashForm.addEventListener("submit", (e) => {
    const btn = e.submitter;
    if (btn && btn.dataset.confirm && !confirm(btn.dataset.confirm)) {
      e.preventDefault();
    }
  });

  syncTrash();
}

// ---- Auto-delete warnings on completed and overdue tasks ----
const purgeNotes = document.querySelectorAll(".purge-note[data-purge]");

function refreshPurgeNotes() {
  purgeNotes.forEach((note) => {
    const r = describeRemaining(new Date(note.dataset.purge));
    note.querySelector("span").textContent = r.overdue
      ? "Being deleted now. Refresh the page."
      : "Deletes automatically in " +
        r.text.replace(/ left$/, "") +
        ". This can't be undone.";
  });
}

if (purgeNotes.length) {
  refreshPurgeNotes();
  setInterval(refreshPurgeNotes, 30000);
}
