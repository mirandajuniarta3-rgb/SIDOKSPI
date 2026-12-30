function initKategori() {
    const form = document.getElementById("kategoriSearchForm");
    const input = document.getElementById("kategoriSearchInput");
    const results = document.getElementById("kategoriResults");
    const total = document.getElementById("kategoriTotal");
    const modal = document.getElementById("modalKategori");
    const createForm = document.getElementById("kategoriCreateForm");
    const searchStatus = document.getElementById("kategoriSearchStatus");
    const saveStatus = document.getElementById("kategoriSaveStatus");

    if (!form || !input || !results) {
        return;
    }

    if (form.dataset.initialized === "true") {
        return;
    }

    form.dataset.initialized = "true";

    let timer = null;
    let controller = null;
    let sequence = 0;
    let saving = false;
    let pendingRequest = null;
    let modalTrigger = null;

    const originals = new WeakMap();
    const expandedCategories = new Set();

    function showAlert(type, message) {
        if (window.SIDFeedback?.show) {
            return window.SIDFeedback.show(type, message);
        }

        if (typeof window.Swal !== "undefined") {
            const titles = {
                success: "Berhasil!",
                warning: "Perhatian!",
                error: "Gagal!",
            };

            return window.Swal.fire({
                icon: type,
                title: titles[type] || "Informasi",
                text: message,
                confirmButtonText: "OK",
                confirmButtonColor: "#2168d6",
            });
        }

        window.alert(message);
    }

    function setLoading(active) {
        results.setAttribute("aria-busy", active ? "true" : "false");

        if (searchStatus) {
            searchStatus.textContent =
                active && !saving ? "Memuat data..." : "";
        }
    }

    function setSaving(active) {
        if (saveStatus) {
            saveStatus.textContent = active
                ? "Menyimpan perubahan dan menyinkronkan Google Drive..."
                : "";
        }
    }

    function initializeFields() {
        results.querySelectorAll(".kategori-inline").forEach((field) => {
            originals.set(field, field.value);

            if (field.matches(".kategori-inline-status")) {
                field.dataset.status = field.value;
            }
        });
    }

    function setCategoryExpanded(categoryId, expanded) {
        const id = String(categoryId);

        if (expanded) {
            expandedCategories.add(id);
        } else {
            expandedCategories.delete(id);
        }

        results.querySelectorAll("[data-toggle-category]").forEach((button) => {
            if (button.dataset.toggleCategory === id) {
                button.setAttribute(
                    "aria-expanded",
                    expanded ? "true" : "false",
                );
            }
        });

        results.querySelectorAll(".kategori-child-row").forEach((row) => {
            if (row.dataset.parentId === id) {
                row.hidden = !expanded;
            }
        });
    }

    function initializeHierarchy() {
        results.querySelectorAll("[data-toggle-category]").forEach((button) => {
            const id = button.dataset.toggleCategory;

            const expanded =
                expandedCategories.has(id) ||
                button.getAttribute("aria-expanded") === "true";

            setCategoryExpanded(id, expanded);
        });
    }

    function updateModalType(parentId, parentName) {
        if (!modal) {
            return;
        }

        const parentInput = document.getElementById("modal_parent_id");

        const title = document.getElementById("kategori-modal-title");

        const type = document.getElementById("modal_jenis_kategori");

        const parentLabel = document.getElementById("modal_parent_name");

        const submitButton = document.getElementById("kategoriSubmitButton");

        const isChild = Boolean(parentId);

        parentInput.value = parentId || "";

        title.textContent = isChild
            ? "Tambah Subkategori"
            : "Tambah Kategori Baru";

        type.textContent = isChild ? "Subkategori" : "Kategori Utama";

        parentLabel.textContent = parentName || "";
        parentLabel.hidden = !isChild;

        submitButton.textContent = isChild
            ? "Simpan Subkategori"
            : "Simpan Kategori";
    }

    function openModal(parentId = "", parentName = "", preserveValues = false) {
        if (!modal || !createForm) {
            return;
        }

        if (!preserveValues) {
            createForm.reset();

            modal.querySelectorAll(".kategori-error").forEach((element) => {
                element.hidden = true;
            });

            document.getElementById("modal_kode_kategori").value = "";

            document.getElementById("modal_nama_kategori").value = "";

            document.getElementById("modal_keterangan").value = "";

            document.getElementById("modal_status").value = "aktif";
        }

        updateModalType(parentId, parentName);

        document.body.appendChild(modal);
        modal.classList.add("show");

        modal.querySelector('input[name="kode_kategori"]')?.focus({ preventScroll: true });
    }

    function closeModal() {
        if (!modal) {
            return;
        }

        modal.classList.remove("show");

        if (modalTrigger?.isConnected) {
            modalTrigger.focus();
        }

        modalTrigger = null;
    }

    function cancelRequest() {
        clearTimeout(timer);
        timer = null;

        if (controller) {
            controller.abort();
            controller = null;
        }

        sequence++;
    }

    function searchUrl() {
        const url = new URL(form.action, window.location.href);

        const currentUrl = new URL(window.location.href);

        ["sort", "direction"].forEach((key) => {
            const value = currentUrl.searchParams.get(key);

            if (value) {
                url.searchParams.set(key, value);
            }
        });

        const keyword = input.value.trim();

        if (keyword) {
            url.searchParams.set("search", keyword);
        } else {
            url.searchParams.delete("search");
        }

        url.searchParams.delete("page");

        return url;
    }

    async function loadData(url, updateHistory = true) {
        if (saving) {
            pendingRequest = {
                url,
                updateHistory,
            };

            return;
        }

        cancelRequest();

        const currentSequence = sequence;
        const requestController = new AbortController();

        controller = requestController;

        setLoading(true);

        try {
            const response = await fetch(url, {
                method: "GET",
                signal: requestController.signal,
                credentials: "same-origin",
                headers: {
                    Accept: "text/html",
                },
            });

            if (!response.ok) {
                throw new Error(`Gagal memuat data (${response.status}).`);
            }

            const html = await response.text();

            const page = new DOMParser().parseFromString(html, "text/html");

            const nextResults = page.getElementById("kategoriResults");

            const nextTotal = page.getElementById("kategoriTotal");

            if (!nextResults) {
                throw new Error("Respons tabel kategori tidak ditemukan.");
            }

            if (currentSequence !== sequence) {
                return;
            }

            results.innerHTML = nextResults.innerHTML;

            if (total && nextTotal) {
                total.textContent = nextTotal.textContent;
            }

            initializeFields();
            initializeHierarchy();

            if (updateHistory) {
                window.history.replaceState(null, "", url);
            }
        } catch (error) {
            if (error.name !== "AbortError" && currentSequence === sequence) {
                showAlert(
                    "error",
                    error.message || "Gagal memuat data kategori.",
                );
            }
        } finally {
            if (currentSequence === sequence) {
                controller = null;
                setLoading(false);
            }
        }
    }

    async function saveField(field) {
        if (!field || saving) {
            return;
        }

        const oldValue = originals.get(field);

        if (oldValue === undefined) {
            originals.set(field, field.value);
            return;
        }

        if (oldValue === field.value) {
            return;
        }

        const row = field.closest("tr[data-update-url]");

        if (!row) {
            field.value = oldValue;

            showAlert("error", "Alamat update kategori tidak ditemukan.");

            return;
        }

        const fields = Array.from(row.querySelectorAll(".kategori-inline"));

        const invalidField = fields.find((item) => !item.checkValidity());

        if (invalidField) {
            field.value = oldValue;

            showAlert(
                "error",
                invalidField.validationMessage || "Data kategori belum valid.",
            );

            return;
        }

        const token =
            row.querySelector('input[name="_token"]')?.value ||
            document.querySelector('meta[name="csrf-token"]')?.content;

        if (!token) {
            field.value = oldValue;

            showAlert(
                "error",
                "Token keamanan tidak ditemukan. Muat ulang halaman.",
            );

            return;
        }

        const payload = {
            [field.name]: field.value,
        };

        const previousValues = new Map();

        fields.forEach((item) => {
            previousValues.set(item, originals.get(item) ?? item.value);
        });

        if (timer || controller) {
            pendingRequest = {
                url: searchUrl(),
                updateHistory: true,
            };
        }

        cancelRequest();

        saving = true;

        const allFields = Array.from(
            results.querySelectorAll(".kategori-inline"),
        );

        allFields.forEach((item) => {
            item.disabled = true;
        });

        setLoading(true);
        setSaving(true);

        let notification = null;

        try {
            const response = await fetch(row.dataset.updateUrl, {
                method: "PUT",
                credentials: "same-origin",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": token,
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: JSON.stringify(payload),
            });

            const contentType = response.headers.get("content-type") || "";

            if (!contentType.includes("application/json")) {
                throw new Error("Server tidak mengembalikan respons JSON.");
            }

            const data = await response.json();

            const partiallySaved = response.status === 503 && data.kategori;

            if ((!response.ok || data.success === false) && !partiallySaved) {
                const errors = Object.values(data.errors || {})
                    .flat()
                    .join("\n");

                throw new Error(
                    errors || data.message || "Perubahan gagal disimpan.",
                );
            }

            fields.forEach((item) => {
                if (
                    data.kategori &&
                    Object.prototype.hasOwnProperty.call(
                        data.kategori,
                        item.name,
                    )
                ) {
                    item.value = data.kategori[item.name] ?? "";
                }

                originals.set(item, item.value);
            });

            const addButton = row.querySelector("[data-add-category]");

            if (addButton) {
                const code = row.querySelector('[name="kode_kategori"]')?.value;

                const name = row.querySelector('[name="nama_kategori"]')?.value;

                addButton.dataset.parentName = `${code} - ${name}`;
            }

            notification = {
                type: partiallySaved ? "warning" : "success",
                message:
                    data.message || "Perubahan kategori berhasil disimpan.",
            };
        } catch (error) {
            fields.forEach((item) => {
                item.value = previousValues.get(item);
                originals.set(item, item.value);
            });

            notification = {
                type: "error",
                message: error.message || "Perubahan kategori gagal disimpan.",
            };

            if (!pendingRequest) {
                pendingRequest = {
                    url: new URL(window.location.href),
                    updateHistory: false,
                };
            }
        } finally {
            allFields.forEach((item) => {
                item.disabled = false;

                if (item.matches(".kategori-inline-status")) {
                    item.dataset.status = item.value;
                }
            });

            saving = false;

            setLoading(false);
            setSaving(false);

            if (pendingRequest) {
                const request = pendingRequest;

                pendingRequest = null;

                loadData(request.url, request.updateHistory);
            }
        }

        if (notification) {
            showAlert(notification.type, notification.message);
        }
    }

    document.addEventListener("click", (event) => {
        const addButton = event.target.closest("[data-add-category]");

        if (addButton) {
            if (saving) {
                return;
            }

            modalTrigger = addButton;

            openModal(
                addButton.dataset.parentId || "",
                addButton.dataset.parentName || "",
            );

            return;
        }

        if (
            event.target.closest("[data-close-category]") ||
            event.target === modal
        ) {
            closeModal();
        }
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && modal?.classList.contains("show")) {
            closeModal();
        }
    });

    createForm?.addEventListener("submit", () => {
        const button = document.getElementById("kategoriSubmitButton");

        if (button) {
            button.disabled = true;
            button.textContent = "Menyimpan...";
        }
    });

    input.addEventListener("input", () => {
        cancelRequest();

        if (!saving) {
            setLoading(true);
        }

        timer = setTimeout(() => {
            timer = null;
            loadData(searchUrl());
        }, 350);
    });

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        loadData(searchUrl());
    });

    results.addEventListener("focusin", (event) => {
        const field = event.target;

        if (!field.matches(".kategori-inline")) {
            return;
        }

        if (!originals.has(field)) {
            originals.set(field, field.value);
        }
    });

    results.addEventListener("keydown", (event) => {
        const field = event.target;

        if (!field.matches(".kategori-inline") || field.tagName === "SELECT") {
            return;
        }

        if (event.key === "Escape") {
            event.preventDefault();

            field.value = originals.get(field) ?? field.value;

            field.blur();
        }

        if (event.key === "Enter") {
            event.preventDefault();
            field.blur();
        }
    });

    results.addEventListener("focusout", (event) => {
        const field = event.target;

        if (
            field.matches("input.kategori-inline") ||
            field.matches("textarea.kategori-inline")
        ) {
            saveField(field);
        }
    });

    results.addEventListener("change", (event) => {
        const field = event.target;

        if (!field.matches("select.kategori-inline")) {
            return;
        }

        saveField(field);
    });

    results.addEventListener("click", (event) => {
        const toggle = event.target.closest("[data-toggle-category]");

        if (toggle) {
            const expanded = toggle.getAttribute("aria-expanded") === "true";

            setCategoryExpanded(toggle.dataset.toggleCategory, !expanded);

            return;
        }

        const link = event.target.closest(
            ".kategori-sort[href], .table-footer a[href]",
        );

        if (!link) {
            return;
        }

        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();

        const url = new URL(link.href, window.location.href);

        const keyword = input.value.trim();

        if (keyword) {
            url.searchParams.set("search", keyword);
        } else {
            url.searchParams.delete("search");
        }

        if (link.matches(".kategori-sort")) {
            url.searchParams.delete("page");
        }

        loadData(url);
    });

    window.addEventListener("popstate", () => {
        const url = new URL(window.location.href);

        input.value = url.searchParams.get("search") || "";

        loadData(url, false);
    });

    initializeFields();
    initializeHierarchy();

    if (modal?.dataset.openOnLoad === "true") {
        const parentId =
            document.getElementById("modal_parent_id")?.value || "";

        const parentButton = Array.from(
            results.querySelectorAll("[data-add-category]"),
        ).find((button) => button.dataset.parentId === parentId);

        const parentName = parentId
            ? parentButton?.dataset.parentName ||
              `Kategori induk ID: ${parentId}`
            : "";

        openModal(parentId, parentName, true);
    }

    setLoading(false);
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initKategori, { once: true });
} else {
    initKategori();
}
