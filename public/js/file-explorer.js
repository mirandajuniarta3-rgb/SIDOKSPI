
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('explorer-filter');

    if (!form) return;

    const kategoriSelect = form.querySelector('[name="kategori"]');
    const subkategoriSelect = form.querySelector('[name="subkategori"]');

    let timer = null;
    let controller = null;

    function getFilterUrl() {
        const url = new URL(form.action, window.location.origin);
        const formData = new FormData(form);

        url.search = '';

        for (const [key, value] of formData.entries()) {
            if (value !== '' || key === 'subkategori') {
                url.searchParams.set(key, value);
            }
        }

        return url;
    }

    function updateSubkategori(newSelect) {
        if (!newSelect || !subkategoriSelect) return;

        const selectedValue = newSelect.value;

        subkategoriSelect.innerHTML = newSelect.innerHTML;
        subkategoriSelect.value = selectedValue;

        // Dropdown selalu dapat dibuka.
        subkategoriSelect.disabled = false;
    }

    async function refresh() {
        if (controller) {
            controller.abort();
        }

        controller = new AbortController();

        const currentController = controller;
        const url = getFilterUrl();

        try {
            const response = await fetch(url.toString(), {
                method: 'GET',
                signal: currentController.signal,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html'
                }
            });

            if (!response.ok) {
                throw new Error('Request gagal: ' + response.status);
            }

            const html = await response.text();

            const page = new DOMParser().parseFromString(
                html,
                'text/html'
            );

            const newResults =
                page.getElementById('explorer-results');

            const newSubkategori =
                page.querySelector(
                    '#explorer-filter [name="subkategori"]'
                );

            const currentResults =
                document.getElementById('explorer-results');

            if (!newResults || !newSubkategori || !currentResults) {
                throw new Error('Elemen halaman tidak ditemukan.');
            }

            if (currentController !== controller) return;

            updateSubkategori(newSubkategori);

            currentResults.replaceWith(newResults);

            history.replaceState(null, '', url.toString());

        } catch (error) {
            if (error.name === 'AbortError') return;

            console.error('File Explorer:', error);

            window.location.assign(url.toString());
        }
    }

    // Kategori utama berubah.
    if (kategoriSelect) {
        kategoriSelect.addEventListener('change', function () {
            if (subkategoriSelect) {
                subkategoriSelect.value = '';
                subkategoriSelect.disabled = false;
            }

            refresh();
        });
    }

    // Subkategori berubah, termasuk Semua Subkategori.
    if (subkategoriSelect) {
        subkategoriSelect.addEventListener('change', function () {
            refresh();
        });
    }

    // Pencarian langsung.
    const searchInput = form.querySelector('[name="search"]');

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(refresh, 350);
        });
    }

    // Filter lainnya.
    form.querySelectorAll('select').forEach(function (select) {
        if (
            select.name === 'kategori' ||
            select.name === 'subkategori'
        ) {
            return;
        }

        select.addEventListener('change', refresh);
    });

    // Submit form.
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(timer);
        refresh();
    });
});
