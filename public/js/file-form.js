const ufDate = document.getElementById("file-date");
const ufYear = document.querySelector("[data-auto-year]");
if (ufDate && ufYear)
    ufDate.addEventListener("change", () => {
        ufYear.value = ufDate.value.slice(0, 4);
    });
