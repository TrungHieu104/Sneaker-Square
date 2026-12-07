// Site search: the panel under the header (a full screen on phones) that
// suggests products and brands as the shopper types.
(function () {
    const root = document.getElementById('site-search');
    const opener = document.querySelector('[data-search-open]');
    if (!root || !opener) {
        return;
    }

    const form = root.querySelector('form');
    const input = form.querySelector('input[name="keyword"]');
    const clear = root.querySelector('[data-search-clear]');
    const results = root.querySelector('[data-search-results]');
    const header = document.getElementById('header');
    const endpoint = root.dataset.endpoint;
    const RECENT_KEY = 'ss.recentSearches';
    const MAX_RECENT = 5;
    const MIN_LENGTH = 2;
    const DELAY = 250;
    const FALLBACK_IMAGE = '/uploads/img_error2.jpg';

    let timer = null;
    let latest = 0;
    let starters = null;

    const escape = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const searchUrl = (keyword) => form.action + '?keyword=' + encodeURIComponent(keyword);

    // Browser storage can be missing or refused (private windows); search works without it.
    const readRecent = () => {
        try {
            const list = JSON.parse(localStorage.getItem(RECENT_KEY));
            return Array.isArray(list) ? list.filter((k) => typeof k === 'string') : [];
        } catch (e) {
            return [];
        }
    };
    const writeRecent = (list) => {
        try {
            localStorage.setItem(RECENT_KEY, JSON.stringify(list));
        } catch (e) {
            // Nothing to keep it in.
        }
    };
    const remember = (keyword) => writeRecent([keyword, ...readRecent().filter((k) => k !== keyword)].slice(0, MAX_RECENT));

    // Marks every typed word inside the (already escaped) name.
    const highlight = (name, keyword) => {
        let html = escape(name);
        keyword.split(/\s+/).filter(Boolean).forEach((word) => {
            const pattern = escape(word).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            html = html.replace(new RegExp('(' + pattern + ')(?![^<]*>)', 'giu'), '<mark>$1</mark>');
        });
        return html;
    };

    const group = (title, body, action) => `<div class="sq-group"><div class="sq-group__head">${title}${action || ''}</div>${body}</div>`;
    const chips = (items, icon, extra) => `<div class="sq-chips">${items.map((item) =>
        `<a class="sq-chip ${extra || ''}" href="${escape(item.url)}">${icon ? `<i class="bx ${icon}" aria-hidden="true"></i>` : ''}${escape(item.label)}</a>`).join('')}</div>`;

    function renderStarters() {
        const recent = readRecent();
        let html = '';
        if (recent.length) {
            html += group('Tìm gần đây', chips(recent.map((k) => ({ label: k, url: searchUrl(k) })), 'bx-history'),
                '<button type="button" class="sq-group__action" data-search-forget>Xoá</button>');
        }
        if (starters && starters.trending.length) {
            html += group('Khách hay tìm', chips(starters.trending, 'bx-trending-up', 'sq-chip--trend'));
        }
        if (starters && starters.brands.length) {
            html += group('Thương hiệu', chips(starters.brands));
        }
        results.innerHTML = html;
    }

    function renderMatches(keyword, data) {
        if (!data.total) {
            results.innerHTML = `<p class="sq-empty">Không tìm thấy sản phẩm nào cho <b>“${escape(keyword)}”</b>. Thử từ khoá ngắn hơn hoặc tên thương hiệu.</p>`
                + (starters && starters.trending.length ? group('Khách hay tìm', chips(starters.trending, 'bx-trending-up', 'sq-chip--trend')) : '');
            return;
        }
        const products = data.products.map((p) => `<li><a class="sq-item" href="${escape(p.url)}">
                <img src="${escape(p.image)}" alt="" loading="lazy">
                <span><span class="sq-item__name">${highlight(p.name, keyword)}</span>
                <span class="sq-item__price">${escape(p.price)}${p.list_price ? `<s>${escape(p.list_price)}</s>` : ''}${p.off ? `<span class="sq-off">-${p.off}%</span>` : ''}</span></span>
            </a></li>`).join('');
        const categories = data.categories.map((c) =>
            `<a href="${escape(c.url)}">${escape(c.name)}<span>${c.count} sản phẩm</span></a>`).join('');
        results.innerHTML = `<div class="sq-cols">
                <div><div class="sq-group__head">Sản phẩm</div><ul class="sq-list">${products}</ul></div>
                <div class="sq-cats"><div class="sq-group__head">Danh mục</div>${categories}</div>
            </div>
            <a class="sq-all" href="${escape(data.all_url)}">Xem tất cả ${data.total} kết quả cho “${escape(keyword)}”<i class="bx bx-right-arrow-alt" aria-hidden="true"></i></a>`;
        results.querySelectorAll('.sq-item img').forEach((img) => img.addEventListener('error', () => {
            img.src = FALLBACK_IMAGE;
        }, { once: true }));
    }

    function load(keyword) {
        const ticket = ++latest;
        return fetch(endpoint + '?keyword=' + encodeURIComponent(keyword), { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            // A slower answer to an older keyword must not replace a newer one.
            .then((data) => (ticket === latest ? data : null))
            .catch(() => null);
    }

    function refresh() {
        const keyword = input.value.trim();
        clear.hidden = input.value === '';
        clearTimeout(timer);
        if (keyword.length < MIN_LENGTH) {
            latest++;
            renderStarters();
            return;
        }
        timer = setTimeout(() => load(keyword).then((data) => data && renderMatches(keyword, data)), DELAY);
    }

    function open() {
        root.style.setProperty('--sq-top', Math.max(0, header ? header.getBoundingClientRect().bottom : 0) + 'px');
        root.hidden = false;
        document.body.classList.add('sq-locked');
        input.focus();
        refresh();
        if (!starters) {
            load('').then((data) => {
                if (data) {
                    starters = data;
                    if (input.value.trim().length < MIN_LENGTH) {
                        renderStarters();
                    }
                }
            });
        }
    }

    function close() {
        root.hidden = true;
        document.body.classList.remove('sq-locked');
        opener.focus();
    }

    // Arrow keys walk the input and every link in the panel, in reading order.
    function step(direction) {
        const stops = [input, ...results.querySelectorAll('a')];
        const index = stops.indexOf(document.activeElement);
        const next = stops[Math.min(Math.max(index + direction, 0), stops.length - 1)];
        if (next) {
            next.focus();
        }
    }

    opener.addEventListener('click', open);
    root.querySelectorAll('[data-search-close]').forEach((el) => el.addEventListener('click', close));
    input.addEventListener('input', refresh);
    clear.addEventListener('click', () => {
        input.value = '';
        input.focus();
        refresh();
    });
    results.addEventListener('click', (event) => {
        if (event.target.closest('[data-search-forget]')) {
            writeRecent([]);
            renderStarters();
            input.focus();
        } else if (event.target.closest('a') && input.value.trim().length >= MIN_LENGTH) {
            remember(input.value.trim());
        }
    });
    form.addEventListener('submit', (event) => {
        const keyword = input.value.trim();
        if (keyword === '') {
            event.preventDefault();
            return;
        }
        remember(keyword);
    });
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            step(event.key === 'ArrowDown' ? 1 : -1);
        }
    });
})();
