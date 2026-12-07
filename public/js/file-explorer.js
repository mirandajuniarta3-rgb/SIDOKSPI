const form = document.getElementById('explorer-filter');
if (form) {
    let timer;
    let controller;
    async function refresh() {
        controller?.abort();
        controller = new AbortController();
        const url = new URL(form.action);
        for (const [key, value] of new FormData(form)) if (value) url.searchParams.set(key, value);
        try {
            const response = await fetch(url, {signal: controller.signal});
            if (!response.ok) throw new Error('Request failed');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const results = page.getElementById('explorer-results');
            if (!results) throw new Error('Invalid response');
            document.getElementById('explorer-results').replaceWith(results);
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name !== 'AbortError') location.assign(url);
        }
    }
    form.addEventListener('submit', event => { event.preventDefault(); refresh(); });
    form.addEventListener('input', event => {
        if (event.target.name !== 'search') return;
        clearTimeout(timer);
        timer = setTimeout(refresh, 350);
    });
    form.addEventListener('change', event => {
        if (event.target.name === 'kategori') {
            form.elements.subkategori.value = '';
            form.submit();
        } else if (event.target.name === 'subkategori') {
            form.submit();
        } else if (event.target.tagName === 'SELECT') refresh();
    });
}
