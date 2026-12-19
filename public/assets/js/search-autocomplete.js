/* Rabeti — live autocomplete for header + catalog search */
(function () {
    'use strict';

    var selector = '.r6-header-search input[name="q"], #rpSearchInput';
    var cache = new Map();
    var instanceCounter = 0;

    function normalize(value) {
        return String(value || '').replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').toLocaleLowerCase();
    }

    function faNumber(value) {
        return String(value == null ? 0 : value).replace(/\d/g, function (digit) {
            return '۰۱۲۳۴۵۶۷۸۹'[digit];
        });
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = String(text);
        return node;
    }

    function appendHighlighted(node, value, query) {
        var text = String(value || '');
        var needle = String(query || '').trim();
        if (!needle) {
            node.textContent = text;
            return;
        }
        var index = normalize(text).indexOf(normalize(needle));
        if (index < 0) {
            node.textContent = text;
            return;
        }
        node.appendChild(document.createTextNode(text.slice(0, index)));
        var mark = el('mark', '', text.slice(index, index + needle.length));
        node.appendChild(mark);
        node.appendChild(document.createTextNode(text.slice(index + needle.length)));
    }

    function hide(state) {
        state.panel.hidden = true;
        state.input.setAttribute('aria-expanded', 'false');
        state.activeIndex = -1;
        state.panel.querySelectorAll('.r6-search-suggestion.is-active').forEach(function (item) {
            item.classList.remove('is-active');
            item.setAttribute('aria-selected', 'false');
        });
    }

    function show(state) {
        state.panel.hidden = false;
        state.input.setAttribute('aria-expanded', 'true');
    }

    function setActive(state, index) {
        var options = Array.prototype.slice.call(state.panel.querySelectorAll('.r6-search-suggestion'));
        if (!options.length) return;
        state.activeIndex = (index + options.length) % options.length;
        options.forEach(function (option, i) {
            var active = i === state.activeIndex;
            option.classList.toggle('is-active', active);
            option.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        options[state.activeIndex].scrollIntoView({ block: 'nearest' });
    }

    function makeSuggestion(item, type, query, index) {
        var link = el('a', 'r6-search-suggestion');
        link.href = item.url || '/products';
        link.setAttribute('role', 'option');
        link.setAttribute('aria-selected', 'false');
        link.id = 'r6-search-option-' + instanceCounter + '-' + index;

        var media = el('span', 'r6-search-suggestion-media');
        if (type === 'product' && item.image) {
            var img = document.createElement('img');
            img.src = item.image;
            img.alt = '';
            img.loading = 'lazy';
            img.decoding = 'async';
            media.appendChild(img);
        } else {
            media.textContent = item.icon || (type === 'category' ? '▦' : '🧦');
        }

        var copy = el('span', 'r6-search-suggestion-copy');
        var name = el('span', 'r6-search-suggestion-name');
        appendHighlighted(name, item.name || '', query);
        copy.appendChild(name);

        var metaText = '';
        if (type === 'category') {
            var count = Number(item.product_count || 0);
            metaText = count > 0 ? faNumber(count) + ' محصول فعال' : 'مشاهده دسته‌بندی';
        } else {
            var parts = [];
            if (item.code) parts.push(item.code);
            if (item.brand) parts.push(item.brand);
            if (item.category) parts.push(item.category);
            metaText = parts.join(' · ');
        }
        copy.appendChild(el('span', 'r6-search-suggestion-meta', metaText));

        link.appendChild(media);
        link.appendChild(copy);
        link.appendChild(el('span', 'r6-search-suggestion-type', type === 'category' ? 'دسته' : 'محصول'));
        return link;
    }

    function render(state, data, query) {
        state.results.replaceChildren();
        var index = 0;
        var categories = Array.isArray(data.categories) ? data.categories : [];
        var products = Array.isArray(data.products) ? data.products : [];

        if (categories.length) {
            var categoryGroup = el('section', 'r6-search-autocomplete-group');
            categoryGroup.appendChild(el('div', 'r6-search-autocomplete-heading', 'دسته‌بندی‌ها'));
            categories.forEach(function (item) {
                categoryGroup.appendChild(makeSuggestion(item, 'category', query, index++));
            });
            state.results.appendChild(categoryGroup);
        }

        if (products.length) {
            var productGroup = el('section', 'r6-search-autocomplete-group');
            productGroup.appendChild(el('div', 'r6-search-autocomplete-heading', 'محصولات'));
            products.forEach(function (item) {
                productGroup.appendChild(makeSuggestion(item, 'product', query, index++));
            });
            state.results.appendChild(productGroup);
        }

        if (!categories.length && !products.length) {
            state.results.appendChild(el('div', 'r6-search-autocomplete-empty', 'موردی با این عبارت پیدا نشد'));
        }

        state.footer.hidden = !categories.length && !products.length;
        show(state);
    }

    function showLoading(state) {
        state.results.replaceChildren(el('div', 'r6-search-autocomplete-loading', 'در حال جستجو…'));
        state.footer.hidden = true;
        show(state);
    }

    function load(state, query) {
        if (state.controller) state.controller.abort();
        if (cache.has(query)) {
            render(state, cache.get(query), query);
            return;
        }

        var controller = new AbortController();
        state.controller = controller;
        var requestId = ++state.requestId;
        showLoading(state);

        fetch('/api/search-suggestions.php?q=' + encodeURIComponent(query), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: controller.signal
        }).then(function (response) {
            if (!response.ok) throw new Error('Search request failed');
            return response.json();
        }).then(function (data) {
            if (requestId !== state.requestId || state.input.value.trim() !== query) return;
            if (!data || data.ok !== true) throw new Error('Invalid search response');
            if (cache.size > 60) cache.clear();
            cache.set(query, data);
            render(state, data, query);
        }).catch(function (error) {
            if (error && error.name === 'AbortError') return;
            if (requestId !== state.requestId) return;
            state.results.replaceChildren(el('div', 'r6-search-autocomplete-empty', 'جستجو موقتاً در دسترس نیست'));
            state.footer.hidden = true;
            show(state);
        });
    }

    function init(input) {
        if (input.dataset.r6AutocompleteReady === '1') return;
        var form = input.closest('form');
        if (!form) return;
        input.dataset.r6AutocompleteReady = '1';
        instanceCounter += 1;

        var panel = el('div', 'r6-search-autocomplete');
        panel.hidden = true;
        var panelBox = el('div', 'r6-search-autocomplete-panel');
        var results = el('div', 'r6-search-autocomplete-results');
        var footer = el('div', 'r6-search-autocomplete-footer', 'برای دیدن همه نتایج، Enter یا دکمه جستجو را بزنید');
        panelBox.appendChild(results);
        panelBox.appendChild(footer);
        panel.appendChild(panelBox);
        form.appendChild(panel);
        form.classList.add('r6-search-autocomplete-host');

        var state = {
            input: input,
            form: form,
            panel: panel,
            results: results,
            footer: footer,
            activeIndex: -1,
            timer: null,
            controller: null,
            requestId: 0
        };

        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', 'r6-search-list-' + instanceCounter);
        input.setAttribute('aria-expanded', 'false');
        results.id = 'r6-search-list-' + instanceCounter;
        results.setAttribute('role', 'listbox');

        input.addEventListener('input', function () {
            if (state.timer) window.clearTimeout(state.timer);
            if (state.controller) state.controller.abort();
            state.activeIndex = -1;
            var query = input.value.trim();
            if (!query) {
                hide(state);
                return;
            }
            state.timer = window.setTimeout(function () {
                load(state, query);
            }, 170);
        });

        input.addEventListener('focus', function () {
            var query = input.value.trim();
            if (!query) return;
            if (cache.has(query)) render(state, cache.get(query), query);
            else load(state, query);
        });

        input.addEventListener('keydown', function (event) {
            var options = state.panel.querySelectorAll('.r6-search-suggestion');
            if (event.key === 'ArrowDown' && !state.panel.hidden && options.length) {
                event.preventDefault();
                setActive(state, state.activeIndex + 1);
            } else if (event.key === 'ArrowUp' && !state.panel.hidden && options.length) {
                event.preventDefault();
                setActive(state, state.activeIndex < 0 ? options.length - 1 : state.activeIndex - 1);
            } else if (event.key === 'Enter' && !state.panel.hidden && state.activeIndex >= 0 && options[state.activeIndex]) {
                event.preventDefault();
                options[state.activeIndex].click();
            } else if (event.key === 'Escape') {
                hide(state);
            }
        });

        form.addEventListener('submit', function () {
            hide(state);
        });

        var clearButton = form.querySelector('#rpSearchClear');
        if (clearButton) {
            clearButton.addEventListener('click', function () {
                if (state.timer) window.clearTimeout(state.timer);
                if (state.controller) state.controller.abort();
                hide(state);
            });
        }
    }

    document.querySelectorAll(selector).forEach(init);

    document.addEventListener('pointerdown', function (event) {
        document.querySelectorAll('.r6-search-autocomplete-host').forEach(function (form) {
            if (form.contains(event.target)) return;
            var panel = form.querySelector('.r6-search-autocomplete');
            var input = form.querySelector('input[name="q"]');
            if (panel) panel.hidden = true;
            if (input) input.setAttribute('aria-expanded', 'false');
        });
    });
})();