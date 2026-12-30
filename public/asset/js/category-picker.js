document.querySelectorAll("[data-category-picker]").forEach((picker) => {
    const parent = picker.querySelector("[data-category-parent]");
    const child = picker.querySelector("[data-category-child]");
    const value = picker.querySelector("[data-category-value]");
    const help = picker.querySelector("[data-category-help]");
    const star = picker.querySelector("[data-child-required]");
    const options = [
        ...picker.querySelector("template").content.querySelectorAll("option"),
    ];
    const initial = value.value;
    function update(restore = "") {
        const selected = parent.selectedOptions[0];
        const hasChildren = selected?.dataset.hasChildren === "1";
        const matches = options.filter(
            (option) => option.dataset.parent === parent.value,
        );
        child.replaceChildren(
            new Option(
                !parent.value
                    ? "Pilih kategori dahulu"
                    : !hasChildren
                      ? "Tidak ada subkategori"
                      : matches.length
                        ? "Pilih subkategori"
                        : "Tidak ada subkategori aktif",
                "",
            ),
        );
        matches.forEach((option) => child.append(option.cloneNode(true)));
        child.disabled = !hasChildren || !matches.length;
        child.required = hasChildren && matches.length > 0;
        star.hidden = !hasChildren;
        parent.setCustomValidity(
            hasChildren && !matches.length
                ? "Kategori ini tidak memiliki subkategori aktif."
                : "",
        );
        if (restore && matches.some((option) => option.value === restore))
            child.value = restore;
        value.value = hasChildren ? child.value : parent.value;
        help.textContent = hasChildren
            ? matches.length
                ? "Pilih subkategori tujuan."
                : "Kategori ini belum dapat menerima unggahan."
            : "";
    }
    parent.addEventListener("change", () => update());
    child.addEventListener("change", () => {
        value.value = child.value;
    });
    update(initial);
});
