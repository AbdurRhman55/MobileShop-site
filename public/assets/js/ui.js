/**
 * Lala Mobiles — storefront UI layer.
 *
 * Responsibilities (all progressive-enhancement; the site still works with JS
 * off because forms post server-side):
 *   1. AJAX add-to-cart  → posts to /cart/add, updates the live cart count,
 *      shows a toast. Double-submit guarded and disabled while in flight.
 *   2. Wishlist toggle    → posts to /wishlist/toggle, syncs heart + count.
 *   3. Live search        → debounced suggestions fetched from /search/suggest.
 *   4. Flash countdown    → interpolates from an ABSOLUTE end timestamp, so a
 *      refresh never resets the timer and expired sales stop rendering.
 *   5. Mobile drawer + search sheet, mega-menu, carousels, newsletter.
 *
 * No third-party dependencies. Respects prefers-reduced-motion.
 */
(function () {
    'use strict';

    var CFG = window.LALA_UI || {};
    var CSRF = CFG.csrf || '';
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ----------------------------------------------------------- helpers -- */

    function $(sel, root) { return (root || document).querySelector(sel); }
    function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    function getCookie(name) {
        var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : '';
    }

    /* ----------------------------------------------------------- toasts -- */

    function toast(message, kind) {
        var host = document.getElementById('toast-host');
        if (!host) return;
        var el = document.createElement('div');
        var tone = kind === 'error'
            ? 'bg-flame-600 text-white'
            : kind === 'info'
                ? 'bg-navy-900 text-white'
                : 'bg-jade-600 text-white';
        el.className = 'pointer-events-auto flex items-center gap-2 rounded-xl px-4 py-3 text-sm font-semibold shadow-pop ' + tone;
        el.setAttribute('role', 'status');
        el.innerHTML = (kind === 'error'
            ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg>'
            : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="h-4 w-4"><path d="M20 6 9 17l-5-5"/></svg>')
            + '<span></span>';
        el.lastChild.textContent = message;
        host.appendChild(el);
        if (!reduced) {
            el.style.transform = 'translateY(8px)';
            el.style.opacity = '0';
            el.style.transition = 'transform .2s ease, opacity .2s ease';
            requestAnimationFrame(function () { el.style.transform = 'translateY(0)'; el.style.opacity = '1'; });
        }
        setTimeout(function () {
            if (reduced) { el.remove(); return; }
            el.style.opacity = '0';
            el.style.transform = 'translateY(8px)';
            setTimeout(function () { el.remove(); }, 220);
        }, 2600);
    }

    /* ------------------------------------------------------- count sync -- */

    function setCount(selector, value) {
        $$(selector).forEach(function (el) {
            el.textContent = value;
            if (value > 0) el.classList.remove('hidden');
            else el.classList.add('hidden');
        });
    }

    /* --------------------------------------------------------- cart AJAX -- */

    var cartBusy = false;

    function addToCart(btn) {
        if (cartBusy) return;
        var id = btn.getAttribute('data-product-id');
        if (!id) return;
        var qtyInput = document.querySelector('[data-qty-input]');
        var variantInput = document.querySelector('[data-variant-input]');
        var qty = qtyInput ? (parseInt(qtyInput.value, 10) || 1) : 1;

        cartBusy = true;
        var label = btn.innerHTML;
        btn.disabled = true;
        btn.classList.add('opacity-70');

        var body = new URLSearchParams();
        body.set('product_id', id);
        body.set('quantity', String(qty));
        if (variantInput && variantInput.value) body.set('variant_id', variantInput.value);
        body.set('_token', CSRF);
        body.set('ajax', '1');

        fetch('/cart/add', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (!res.ok || res.data.error) {
                    toast(res.data.error || 'Could not add to cart.', 'error');
                    return;
                }
                if (typeof res.data.cart_count === 'number') setCount('[data-cart-count]', res.data.cart_count);
                var name = res.data.name || 'Item';
                var message = $('[data-mini-cart-message]');
                var subtotal = $('[data-mini-cart-subtotal]');
                if (message) message.textContent = name + ' is in your cart.';
                if (subtotal && typeof res.data.subtotal === 'number') subtotal.textContent = 'Rs ' + Number(res.data.subtotal).toLocaleString();
                openMiniCart();
                bump(btn);
            })
            .catch(function () { toast('Network error — please try again.', 'error'); })
            .finally(function () {
                cartBusy = false;
                btn.disabled = false;
                btn.classList.remove('opacity-70');
                btn.innerHTML = label;
            });
    }

    function bump(btn) {
        if (reduced) return;
        btn.animate(
            [{ transform: 'scale(1)' }, { transform: 'scale(0.94)' }, { transform: 'scale(1)' }],
            { duration: 220, easing: 'ease-out' }
        );
    }

    /* ------------------------------------------------------ wishlist AJAX -- */

    /* One state contract for every heart on the page: the button carries
     * data-active="true|false" and CSS derives colour/fill from it, so the
     * card heart, the product-page tile and any future surface stay identical. */
    function paintWishButtons(productId, active) {
        $$('[data-wishlist-toggle][data-product-id="' + productId + '"]').forEach(function (b) {
            b.setAttribute('data-active', active ? 'true' : 'false');
            b.setAttribute('aria-pressed', active ? 'true' : 'false');

            var label = b.getAttribute('aria-label') || '';
            b.setAttribute('aria-label', active
                ? label.replace(/^Add to/, 'Remove from')
                : label.replace(/^Remove from/, 'Add to'));

            b.classList.add('is-pop');
            setTimeout(function () { b.classList.remove('is-pop'); }, 380);
        });
    }

    /* The wishlist page is a list of saved cards, so removing one should take
     * the card with it — and reveal the empty state once the last one goes. */
    function dropWishlistCard(productId) {
        var card = document.querySelector(
            '[data-product-card][data-ctx="wishlist"][data-product-id="' + productId + '"]'
        );
        if (!card) return;

        card.style.pointerEvents = 'none';
        card.style.transition = 'opacity 180ms ease, transform 180ms ease';
        card.style.opacity = '0';
        card.style.transform = 'scale(0.97)';

        setTimeout(function () {
            card.remove();
            syncWishlistPage();
        }, 190);
    }

    function syncWishlistPage() {
        var grid = $('[data-wishlist-grid]');
        if (!grid) return;

        var remaining = grid.querySelectorAll('[data-product-card]').length;
        var empty = $('[data-wishlist-empty]');
        var bar = $('[data-wishlist-toolbar]');
        var foot = $('[data-wishlist-foot]');
        var countEls = $$('[data-wishlist-count-text]');

        countEls.forEach(function (el) {
            el.textContent = remaining === 0
                ? 'Nothing saved yet'
                : remaining + (remaining === 1 ? ' saved item' : ' saved items');
        });

        if (remaining === 0) {
            grid.classList.add('hidden');
            if (bar) bar.classList.add('hidden');
            if (foot) foot.classList.add('hidden');
            if (empty) {
                empty.classList.remove('hidden');
                var h = empty.querySelector('h2');
                if (h) h.focus({ preventScroll: true });
            }
        }
    }

    function toggleWishlist(btn) {
        var id = btn.getAttribute('data-product-id');
        if (!id) return;
        if (btn.getAttribute('data-busy') === '1') return;
        btn.setAttribute('data-busy', '1');
        btn.setAttribute('aria-busy', 'true');

        var body = new URLSearchParams();
        body.set('product_id', id);
        body.set('_token', CSRF);
        body.set('ajax', '1');

        fetch('/wishlist/toggle', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(),
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (!res.ok || res.data.error) { toast(res.data.error || 'Could not update wishlist.', 'error'); return; }

                var active = !!res.data.active;
                paintWishButtons(id, active);

                if (typeof res.data.wishlist_count === 'number') {
                    setCount('[data-wishlist-count]', res.data.wishlist_count);
                }

                toast(active ? 'Saved to wishlist' : 'Removed from wishlist');

                if (!active) dropWishlistCard(id);
                else {
                    var card = document.querySelector('[data-product-card][data-product-id="' + id + '"]');
                    if (card) bump(card);
                }
            })
            .catch(function () { toast('Network error — please try again.', 'error'); })
            .then(function () {
                btn.removeAttribute('data-busy');
                btn.removeAttribute('aria-busy');
            });
    }

    /* ------------------------------------------------------ live search -- */

    function initSearch() {
        var inputs = $$('[data-search-input]');
        inputs.forEach(function (input) {
            var panel = input.closest('form').querySelector('[data-search-suggest]');
            if (!panel) return;
            var timer = null, lastQ = '';

            function hide() { panel.classList.add('hidden'); input.setAttribute('aria-expanded', 'false'); }

            input.addEventListener('input', function () {
                var q = input.value.trim();
                clearTimeout(timer);
                if (q.length < 2) { hide(); return; }
                timer = setTimeout(function () { fetchSuggest(q, panel, input); }, 220);
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') hide();
            });
            document.addEventListener('click', function (e) {
                if (!input.closest('form').contains(e.target)) hide();
            });
        });
    }

    function fetchSuggest(q, panel, input) {
        fetch('/search/suggest?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                // Ignore responses for an older query while the user kept typing.
                if (input.value.trim() !== q) return;
                var items = (data && data.results) || [];
                if (items.length === 0) {
                    panel.classList.add('hidden');
                    input.setAttribute('aria-expanded', 'false');
                    return;
                }
                panel.innerHTML = '';
                items.slice(0, 8).forEach(function (p) {
                    var a = document.createElement('a');
                    a.href = p.url || ('/product/' + encodeURIComponent(p.slug));
                    a.className = 'flex items-center gap-3 px-3 py-2.5 hover:bg-surface-sunken transition-colors';
                    a.setAttribute('role', 'option');
                    var meta = document.createElement('span');
                    meta.className = 'min-w-0 flex-1';
                    meta.innerHTML = '<span class="block truncate text-sm font-semibold text-ink"></span><span class="block text-[11px] font-bold uppercase tracking-wide text-ink-muted"></span>';
                    meta.children[0].textContent = p.name;
                    if (p.type === 'category' || p.type === 'brand') {
                        meta.children[1].textContent = p.type === 'category' ? 'Category' : 'Brand';
                        var badge = document.createElement('span');
                        badge.className = 'grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-surface-sunken text-[11px] font-extrabold uppercase text-ink-muted';
                        badge.textContent = p.type === 'category' ? 'C' : 'B';
                        a.appendChild(badge);
                    } else {
                        var img = document.createElement('img');
                        img.src = p.main_image || '/img/placeholder.svg';
                        img.alt = '';
                        img.width = 40; img.height = 40;
                        img.loading = 'lazy';
                        img.onerror = function () { this.onerror = null; this.src = '/img/placeholder.svg'; };
                        img.className = 'h-10 w-10 rounded-lg object-cover bg-surface-sunken shrink-0';
                        meta.children[1].textContent = 'Rs ' + Number(p.price || 0).toLocaleString();
                        a.appendChild(img);
                    }
                    a.appendChild(meta);
                    panel.appendChild(a);
                });
                var all = document.createElement('a');
                all.href = '/search?q=' + encodeURIComponent(input.value.trim());
                all.className = 'block px-3 py-2.5 text-center text-sm font-bold text-electric-600 hover:bg-electric-50 border-t border-line';
                all.textContent = 'See all results';
                panel.appendChild(all);
                panel.classList.remove('hidden');
                input.setAttribute('aria-expanded', 'true');
            })
            .catch(function () { /* silent: suggestions are non-critical */ });
    }

    /* -------------------------------------------------------- countdown -- */

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    /**
     * Parse a countdown target into unix SECONDS.
     * Accepts an ISO-8601 string (per-product strips) or an integer epoch
     * already in seconds (the flash-sale section). Both come from the server's
     * stored end time, so a refresh never resets the timer.
     */
    function endSeconds(raw) {
        if (!raw) return NaN;
        if (/^\d+$/.test(raw)) return parseInt(raw, 10);
        var ms = Date.parse(raw);
        return isNaN(ms) ? NaN : Math.floor(ms / 1000);
    }

    function initCountdowns() {
        var strips  = $$('[data-flash-strip]');
        var blocks  = $$('[data-flash-countdown]');
        if (strips.length === 0 && blocks.length === 0) return;

        function tick() {
            var nowSec = Math.floor(Date.now() / 1000);

            // Per-product inline strip: "Ends in HH:MM:SS".
            strips.forEach(function (strip) {
                var out = strip.querySelector('[data-countdown]');
                if (!out) return;
                var endSec = endSeconds(strip.getAttribute('data-end'));
                if (isNaN(endSec)) { out.textContent = '—'; return; }
                var diff = endSec - nowSec;
                if (diff <= 0) {
                    out.textContent = 'Ended';
                    // Stop presenting it as a live sale.
                    strip.classList.add('opacity-60');
                    return;
                }
                out.textContent = pad(Math.floor(diff / 3600)) + ':' +
                                  pad(Math.floor((diff % 3600) / 60)) + ':' +
                                  pad(diff % 60);
            });

            // Flash-sale section: separate H / M / S cells.
            blocks.forEach(function (block) {
                var endSec = endSeconds(block.getAttribute('data-end'));
                if (isNaN(endSec)) return;
                var diff = endSec - nowSec;
                if (diff <= 0) {
                    // Campaign genuinely over → never show a live countdown.
                    block.setAttribute('data-expired', 'true');
                    var label = block.querySelector('[data-expired-label]');
                    if (label) { label.classList.remove('hidden'); }
                    var clock = block.querySelector('[data-clock]');
                    if (clock) { clock.classList.add('hidden'); }
                    return;
                }
                var units = {
                    h: Math.floor(diff / 3600),
                    m: Math.floor((diff % 3600) / 60),
                    s: diff % 60
                };
                Object.keys(units).forEach(function (k) {
                    var cell = block.querySelector('[data-unit="' + k + '"]');
                    if (cell) cell.textContent = pad(units[k]);
                });
            });
        }

        tick();
        setInterval(tick, 1000);
    }

    /* ---------------------------------------------------------- drawer -- */

    function initDrawer() {
        var toggle = $('#nav-toggle');
        var drawer = $('#mobile-drawer');
        var overlay = $('#drawer-overlay');
        var closeBtn = $('#drawer-close');
        if (!drawer) return;

        function open() {
            drawer.classList.remove('-translate-x-full');
            drawer.setAttribute('aria-hidden', 'false');
            if (overlay) overlay.classList.remove('hidden');
            if (toggle) toggle.setAttribute('aria-expanded', 'true');
            document.body.style.overflow = 'hidden';
            if (closeBtn) closeBtn.focus();
        }
        function close() {
            drawer.classList.add('-translate-x-full');
            drawer.setAttribute('aria-hidden', 'true');
            if (overlay) overlay.classList.add('hidden');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = '';
            if (toggle) toggle.focus();
        }
        if (toggle) toggle.addEventListener('click', open);
        if (closeBtn) closeBtn.addEventListener('click', close);
        if (overlay) overlay.addEventListener('click', close);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && drawer.getAttribute('aria-hidden') === 'false') close();
        });

        var mToggle = $('#mobile-search-toggle');
        var mSearch = $('#mobile-search');
        if (mToggle && mSearch) {
            mToggle.addEventListener('click', function () {
                var open = !mSearch.classList.contains('hidden');
                mSearch.classList.toggle('hidden', open);
                if (!open) { var i = mSearch.querySelector('input'); if (i) i.focus(); }
            });
        }
    }

    /* --------------------------------------------------------- mega nav -- */

    function initMega() {
        $$('[data-mega]').forEach(function (wrap) {
            var trigger = wrap.querySelector('[data-mega-trigger]');
            var panel = wrap.querySelector('[data-mega-panel]');
            if (!trigger || !panel) return;
            var hideTimer = null, showTimer = null;

            /**
             * Keep the wide mega panel inside the viewport.
             *
             * Before this, the panel was anchored `left:0` to its trigger, so
             * menus near the right end (Gaming, Wearables) ran 300-600px past
             * the right edge, and tall menus (Audio) were cut off at the
             * bottom on shorter screens. We clamp horizontally and let the
             * card scroll vertically instead of spilling.
             */
            function placePanel() {
                var vw = document.documentElement.clientWidth;
                var vh = window.innerHeight;
                var wrapRect = wrap.getBoundingClientRect();

                panel.style.left = '0px';
                var width = panel.offsetWidth;
                // Centre the panel under the navigation (all mega panels share
                // one width), then clamp so it can never leave the viewport.
                var left = Math.round((vw - width) / 2);
                left = Math.max(16, Math.min(left, vw - 16 - width));
                panel.style.left = Math.round(left - wrapRect.left) + 'px';

                var card = panel.querySelector('.card, [class*="rounded-2xl"]');
                if (card) {
                    var top = card.getBoundingClientRect().top;
                    // Reserve room for the fixed cookie banner so the last row
                    // of a tall menu is never hidden behind it.
                    var banner = document.getElementById('consent-banner');
                    var reserve = banner && !banner.classList.contains('hidden') ? banner.offsetHeight : 0;
                    var maxH = Math.max(220, vh - top - 16 - reserve);
                    card.style.maxHeight = maxH + 'px';
                    card.style.overflowY = 'auto';
                    card.style.overscrollBehavior = 'contain';
                }
            }

            function show() {
                clearTimeout(hideTimer);
                clearTimeout(showTimer);
                panel.classList.remove('hidden');
                placePanel();
                trigger.setAttribute('aria-expanded', 'true');
            }
            function scheduleShow() { clearTimeout(hideTimer); showTimer = setTimeout(show, 150); }
            function scheduleHide() { clearTimeout(showTimer); hideTimer = setTimeout(hide, 150); }
            function hide() { panel.classList.add('hidden'); trigger.setAttribute('aria-expanded', 'false'); }
            window.addEventListener('resize', function () {
                if (!panel.classList.contains('hidden')) placePanel();
            });
            wrap.addEventListener('mouseenter', scheduleShow);
            wrap.addEventListener('mouseleave', scheduleHide);
            trigger.addEventListener('focus', show);
            wrap.addEventListener('focusout', function (e) { if (!wrap.contains(e.relatedTarget)) hide(); });
            trigger.addEventListener('click', function (e) {
                if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches && panel.classList.contains('hidden')) {
                    e.preventDefault(); show();
                }
            });
            trigger.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') { e.preventDefault(); show(); var first = panel.querySelector('a'); if (first) first.focus(); }
            });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.classList.contains('hidden')) { hide(); trigger.focus(); } });
        });
    }

    /* ----------------------------------------------- mini cart drawer -- */
    function openMiniCart() {
        var drawer = $('[data-mini-cart]'), overlay = $('[data-mini-cart-overlay]');
        if (!drawer || !overlay) return;
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        var close = $('[data-mini-cart-close]');
        if (close) close.focus();
    }

    function initMiniCart() {
        var drawer = $('[data-mini-cart]'), overlay = $('[data-mini-cart-overlay]');
        if (!drawer || !overlay) return;
        function close() {
            drawer.classList.add('translate-x-full');
            drawer.setAttribute('aria-hidden', 'true');
            overlay.classList.add('hidden');
            document.body.style.overflow = '';
        }
        var closeBtn = $('[data-mini-cart-close]');
        if (closeBtn) closeBtn.addEventListener('click', close);
        overlay.addEventListener('click', close);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && drawer.getAttribute('aria-hidden') === 'false') close(); });
    }

    function initAnnouncement() {
        var bar = $('[data-announcement-bar]'), button = $('[data-announcement-close]');
        if (!bar || !button) return;
        try { if (localStorage.getItem('lala-announcement-dismissed') === '1') bar.remove(); } catch (e) { /* storage may be disabled */ }
        button.addEventListener('click', function () {
            bar.remove();
            try { localStorage.setItem('lala-announcement-dismissed', '1'); } catch (e) { /* optional persistence */ }
        });
    }

    /* Every compare button for a product (cards, PDP CTA, sticky bar) shares
     * one painted state, so toggling one updates them all. */
    function paintCompare(productId, active) {
        $$('[data-compare-toggle][data-product-id="' + productId + '"]').forEach(function (b) {
            b.setAttribute('aria-pressed', active ? 'true' : 'false');
            b.classList.toggle('is-active', active);
            var lbl = b.querySelector('[data-compare-label]');
            if (lbl) lbl.textContent = active ? 'Compared' : 'Compare';
            else b.textContent = active ? 'Compared' : 'Compare';
        });
    }

    function toggleCompare(btn) {
        var id = btn.getAttribute('data-product-id') || '0';
        if (btn.getAttribute('data-busy') === '1') return;
        btn.setAttribute('data-busy', '1');
        btn.setAttribute('aria-busy', 'true');
        var body = new URLSearchParams();
        body.set('product_id', id);
        body.set('_token', CSRF);
        body.set('ajax', '1');
        fetch('/compare/toggle', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString(), credentials: 'same-origin'
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) { return { ok: response.ok, data: data }; });
        }).then(function (result) {
            if (!result.ok || result.data.error) { toast(result.data.error || 'Could not update comparison.', 'error'); return; }
            var active = !!result.data.active;
            paintCompare(id, active);
            toast(active ? 'Added to comparison' : 'Removed from comparison');
        }).catch(function () { toast('Network error — please try again.', 'error'); })
            .finally(function () {
                btn.removeAttribute('data-busy');
                btn.removeAttribute('aria-busy');
            });
    }

    /* -------------------------------------------------------- carousel -- */

    function initCarousels() {
        $$('[data-carousel]').forEach(function (wrap) {
            var track = wrap.querySelector('[data-carousel-track]');
            var prev = wrap.querySelector('[data-carousel-prev]');
            var next = wrap.querySelector('[data-carousel-next]');
            if (!track) return;
            function step() {
                var first = track.firstElementChild;
                return first ? first.getBoundingClientRect().width + 20 : 300;
            }
            if (prev) prev.addEventListener('click', function () { track.scrollBy({ left: -step(), behavior: reduced ? 'auto' : 'smooth' }); });
            if (next) next.addEventListener('click', function () { track.scrollBy({ left: step(), behavior: reduced ? 'auto' : 'smooth' }); });
        });
    }

    /* ------------------------------------------------------- newsletter -- */

    function initNewsletter() {
        $$('[data-newsletter]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var btn = form.querySelector('button[type="submit"]');
                var email = form.querySelector('input[type="email"]');
                if (!email || !email.value) return;
                var body = new URLSearchParams();
                body.set('email', email.value);
                body.set('_token', CSRF);
                body.set('ajax', '1');
                if (btn) { btn.disabled = true; btn.textContent = 'Joining…'; }
                fetch('/newsletter', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                    body: body.toString(), credentials: 'same-origin'
                })
                    .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, data: d }; }); })
                    .then(function (res) {
                        if (res.ok && !res.data.error) { toast('You are subscribed — welcome aboard!'); form.reset(); }
                        else toast(res.data.error || 'Could not subscribe.', 'error');
                    })
                    .catch(function () { toast('Network error — please try again.', 'error'); })
                    .finally(function () { if (btn) { btn.disabled = false; btn.textContent = 'Join'; } });
            });
        });
    }

    /* ------------------------------------------------- product page -- */

    /**
     * Colour swatch helpers.
     *
     * Colour chips let shoppers switch variants the way big e-commerce sites
     * do: one tap updates the price, stock, WhatsApp link AND the main image
     * (matched by alt-text) — no reload.
     */
    var COLOR_HEX = {
        black: '#141414', graphite: '#3c3f43', charcoal: '#36393d', titanium: '#8a8d91',
        grey: '#9aa0a6', gray: '#9aa0a6', silver: '#c9ced4', white: '#f6f6f7', cream: '#f3ead7',
        blue: '#2f6fed', navy: '#1f3a68', green: '#2e7d51', olive: '#6b6f3a', mint: '#a9dcc3',
        red: '#d33a3a', maroon: '#7a2530', pink: '#ec7fb0', purple: '#7a5cf0', violet: '#7a5cf0',
        gold: '#d9b45b', yellow: '#ecc94b', orange: '#e8843c', brown: '#8a5a3b', beige: '#e7ddc7',
        lavender: '#c7bde8', sandstone: '#d9c3a1', bluegray: '#8fa3b8',
        'cloud blue': '#b8d4ec', 'forest green': '#2f6b45', 'rose gold': '#e0a899',
        'blue gray': '#8fa3b8'
    };

    /** Pick a swatch colour for a phrase like "Titanium Black" → #141414. */
    function chipHex(phrase) {
        var p = String(phrase || '').toLowerCase().trim();
        if (COLOR_HEX[p]) return COLOR_HEX[p];
        var parts = p.split(/[\s\/—–-]+/).filter(Boolean);
        // Multi-word colour names first ("cloud blue", "rose gold").
        for (var i = parts.length - 2; i >= 0; i -= 1) {
            var pair = parts[i] + ' ' + parts[i + 1];
            if (COLOR_HEX[pair]) return COLOR_HEX[pair];
        }
        // Then single words from the end: the colour name trails the config
        // ("8GB / 256GB — Titanium Black" → Black, not Titanium).
        for (var j = parts.length - 1; j >= 0; j -= 1) {
            if (COLOR_HEX[parts[j]]) return COLOR_HEX[parts[j]];
        }
        return '#d7dbe2';
    }

    /** Score how well an image (alt + src) matches a colour phrase. */
    function colorImageScore(alt, src, phrase) {
        var hay = (String(alt || '') + ' ' + String(src || '')).toLowerCase();
        var p = String(phrase || '').toLowerCase().trim();
        var words = p.split(/\s+/).filter(Boolean);
        if (!words.length) return 0;
        if (hay.indexOf(p) !== -1) return 10 + words.length; /* full phrase hit */
        var hits = 0;
        for (var i = 0; i < words.length; i += 1) {
            if (hay.indexOf(words[i]) !== -1) hits += 1;
        }
        return hits; /* partial (longest-word) match; 0 = nothing */
    }

    /**
     * Score a gallery thumbnail. The real description lives in data-alt — the
     * <img> itself is decorative (alt="") — so score button attrs, not the img.
     */
    function thumbScore(btn, phrase) {
        return colorImageScore(btn.getAttribute('data-alt') || '', btn.getAttribute('data-src') || '', phrase);
    }

    /** Thumb button → the <li> rail item that gets shown/hidden when filtering. */
    function thumbItem(btn) {
        return btn.closest ? btn.closest('li') : btn.parentNode;
    }

    /** Whether a thumb currently participates in the gallery (colour filter on). */
    function thumbVisible(btn) {
        var item = thumbItem(btn);
        return !item || !item.hidden;
    }

    /**
     * Colour filter: the thumbnail rail shows only the photos of this colour
     * (red chip → every red shot of the same product, white → white shots).
     * Photos without any colour label keep the full gallery, so unlabelled
     * catalogues behave exactly as before. Returns the best matching thumb
     * (null = nothing matched).
     */
    function filterGalleryTo(phrase) {
        var thumbs = $$('[data-gallery-thumb]');
        if (!thumbs.length) return null;
        var p = String(phrase || '').trim();
        if (!p) return null;

        /* Every OTHER colour offered on this product. A shared word must not
           keep a wrong colour in the rail ("Titanium Black" vs "Titanium
           Grey" both contain "titanium"), so each photo is attributed to the
           colour that scores it HIGHEST — winner takes it, ties stay (a photo
           that suits two colours keeps showing for both). */
        var others = [];
        $$('[data-color-key]').forEach(function (chip) {
            var l = chip.getAttribute('data-label') || '';
            if (l && l !== p) others.push(l);
        });

        var best = null, bestScore = 0, matched = 0;
        thumbs.forEach(function (t) {
            var score = thumbScore(t, p);
            var hide = false;
            for (var i = 0; i < others.length; i += 1) {
                if (thumbScore(t, others[i]) > score) { hide = true; break; }
            }
            var item = thumbItem(t);
            if (item) item.hidden = hide;
            if (!hide && score > 0) {
                matched += 1;
                if (score > bestScore) { bestScore = score; best = t; }
            }
        });
        if (!matched) { /* no labelled photo — restore the whole gallery */
            thumbs.forEach(function (t) {
                var item = thumbItem(t);
                if (item) item.hidden = false;
            });
            return null;
        }
        return best;
    }

    /** Feature a thumbnail on the stage (main image + thumb highlight + counter). */
    function showThumbOnStage(btn) {
        var main = document.getElementById('gallery-main');
        if (!main || !btn) return;
        var src = btn.getAttribute('data-src');
        if (!src) return;
        if (typeof main.animate === 'function' && !reduced) {
            main.animate([{ opacity: 0.3 }, { opacity: 1 }], { duration: 220, easing: 'ease-out' });
        }
        main.src = src;
        var alt = btn.getAttribute('data-alt');
        if (alt) main.alt = alt;
        var thumbs = $$('[data-gallery-thumb]');
        main.setAttribute('data-gallery-index', String(thumbs.indexOf(btn)));
        thumbs.forEach(function (b) {
            var on = b === btn;
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.classList.toggle('is-active', on);
        });
        var counter = $('[data-gallery-counter]');
        if (counter) {
            var vis = thumbs.filter(thumbVisible);
            var pos = vis.indexOf(btn);
            if (pos === -1) { vis.push(btn); pos = vis.length - 1; }
            counter.textContent = (pos + 1) + ' / ' + vis.length;
        }
    }

    /* ------------------------------------------------------ variants -- */

    var PDP_DATA = null;
    var PDP_CURRENT = '';

    /** Variant matrix embedded by the product view (#pdp-variant-data). */
    function pdpData() {
        if (PDP_DATA !== null) return PDP_DATA;
        PDP_DATA = {};
        var node = document.getElementById('pdp-variant-data');
        if (node) {
            try {
                var parsed = JSON.parse(node.textContent || '{}');
                if (parsed && typeof parsed === 'object') PDP_DATA = parsed;
            } catch (e) { PDP_DATA = {}; }
        }
        return PDP_DATA;
    }

    /** Mark the colour tile + storage pill that match the current variant. */
    function setTileState() {
        var data = pdpData();
        var cur = data[PDP_CURRENT] || null;
        $$('[data-variant-choice]').forEach(function (el) {
            var isColor = el.hasAttribute('data-color-key');
            var key = isColor
                ? (el.getAttribute('data-color-key') || '')
                : (el.getAttribute('data-config-key') || '');
            var on = !!cur && (isColor
                ? (cur.color_key || '') === key
                : (cur.config_key || '') === key);
            el.classList.toggle('is-active', on);
            if (on) el.setAttribute('aria-current', 'true');
            else el.removeAttribute('aria-current');
        });
    }

    /** Filter + feature the gallery photo that matches a colour phrase. */
    function syncGalleryToColour(phrase) {
        var main = document.getElementById('gallery-main');
        if (!main) return;
        var best = phrase ? filterGalleryTo(phrase) : null;
        if (!best && phrase) {
            var fbScore = 0;
            $$('[data-gallery-thumb]').forEach(function (t) {
                var score = thumbScore(t, phrase);
                if (score > fbScore) { fbScore = score; best = t; }
            });
        }
        if (!best) {
            var vis = $$('[data-gallery-thumb]').filter(thumbVisible);
            if (vis.length) best = vis[0];
        }
        if (best) showThumbOnStage(best);
    }

    /**
     * Apply a variant (colour + storage combination) in place: price, saving,
     * stock, Add to Cart state, qty cap, WhatsApp deep link, active tiles,
     * gallery colour filter and the shareable ?variant= URL.
     */
    function applyVariant(id, initial) {
        var data = pdpData();
        var key = String(id);
        var v = data[key];
        if (!v) return;
        PDP_CURRENT = key;

        var page = $('.pdp-page');
        if (page) page.setAttribute('data-current-variant', key);

        $$('[data-variant-input]').forEach(function (input) { input.value = key; });
        setTileState();

        /* Price + saving */
        var priceNum = parseInt(v.price, 10);
        var priceTxt = v.price_display || ('Rs ' + (isNaN(priceNum) ? '' : priceNum));
        $$('[data-price-value]').forEach(function (node) {
            node.textContent = priceTxt;
            node.setAttribute('data-price-value', String(isNaN(priceNum) ? '' : priceNum));
        });
        $$('[data-price-main]').forEach(function (node) {
            node.classList.toggle('is-sale', !!v.has_saving);
        });
        $$('[data-old-price]').forEach(function (node) {
            node.textContent = v.normal_display || '';
            if (v.has_saving) node.removeAttribute('hidden');
            else node.setAttribute('hidden', 'hidden');
        });
        var pct = parseInt(v.save_pct, 10) || 0;
        $$('[data-save-pct]').forEach(function (node) {
            node.textContent = pct + '% OFF';
            if (v.has_saving && pct > 0) node.removeAttribute('hidden');
            else node.setAttribute('hidden', 'hidden');
        });
        $$('[data-save-note]').forEach(function (node) {
            node.textContent = v.has_saving ? ('You save ' + (v.save_display || '')) : '';
            if (v.has_saving) node.removeAttribute('hidden');
            else node.setAttribute('hidden', 'hidden');
        });

        /* Stock state, labels, scarcity, buttons, qty cap */
        var stockNum = parseInt(v.stock, 10);
        var inStock = !!v.in_stock && !isNaN(stockNum) && stockNum > 0;
        $$('[data-stock-state]').forEach(function (node) {
            node.setAttribute('data-stock-state', inStock ? 'in' : 'out');
        });
        $$('[data-stock-pill]').forEach(function (node) {
            node.setAttribute('data-state', inStock ? 'in' : 'out');
        });
        $$('[data-stock-label]').forEach(function (node) {
            node.textContent = inStock ? 'In stock' : 'Out of stock';
        });
        $$('[data-low-stock]').forEach(function (node) {
            if (inStock && stockNum <= 3) {
                node.textContent = 'Only ' + stockNum + ' left in stock';
                node.removeAttribute('hidden');
            } else {
                node.textContent = '';
                node.setAttribute('hidden', 'hidden');
            }
        });
        $$('[data-variant-add]').forEach(function (btn) {
            if (inStock) btn.removeAttribute('disabled');
            else btn.setAttribute('disabled', 'disabled');
        });
        $$('[data-qty-input]').forEach(function (input) {
            if (!inStock) return;
            var cap = Math.min(10, stockNum);
            input.max = String(cap);
            var cur = parseInt(input.value, 10) || 1;
            if (cur > cap) input.value = String(cap);
        });

        /* WhatsApp links + selected option labels */
        if (v.wa) $$('[data-wa-link]').forEach(function (link) { link.setAttribute('href', v.wa); });
        $$('[data-selected-color-name]').forEach(function (node) { node.textContent = v.color_label || ''; });
        $$('[data-selected-config-name]').forEach(function (node) { node.textContent = v.config_label || ''; });

        /* Gallery follows the chosen colour. */
        syncGalleryToColour(v.color_label || v.label || '');

        /* Keep the URL shareable without reloading. */
        if (!initial && v.url && window.history && window.history.replaceState) {
            try { window.history.replaceState(null, '', v.url); } catch (e) { /* ignore */ }
        }
    }

    function initVariants() {
        var data = pdpData();
        var choices = $$('[data-variant-choice]');
        var input = $('[data-variant-input]');
        var initialId = input ? String(input.value || '') : '';
        if (data[initialId]) PDP_CURRENT = initialId;

        choices.forEach(function (el) {
            el.addEventListener('click', function (event) {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
                event.preventDefault();
                var isColor = el.hasAttribute('data-color-key');
                var key = isColor
                    ? (el.getAttribute('data-color-key') || '')
                    : (el.getAttribute('data-config-key') || '');
                var cur = data[PDP_CURRENT] || {};
                var pool = [];
                Object.keys(data).forEach(function (id) {
                    var v = data[id];
                    if (!v) return;
                    if (isColor) {
                        if ((v.color_key || '') === key && (cur.config_key || '') === (v.config_key || '')) pool.push(v);
                    } else if ((v.config_key || '') === key && (cur.color_key || '') === (v.color_key || '')) {
                        pool.push(v);
                    }
                });
                if (!pool.length) {
                    Object.keys(data).forEach(function (id) {
                        var v = data[id];
                        if (!v) return;
                        if (isColor ? (v.color_key || '') === key : (v.config_key || '') === key) pool.push(v);
                    });
                }
                if (!pool.length) return;
                var pick = pool.filter(function (v) { return v.in_stock; })[0] || pool[0];
                if (pick) applyVariant(pick.id, false);
            });
        });

        if (!choices.length) return;

        /* Page opened on a specific configuration (?variant= or default):
           make the rail match its colour immediately without touching the URL
           or overwriting the server-rendered price/stock. */
        if (PDP_CURRENT && data[PDP_CURRENT]) {
            setTileState();
            var cur = data[PDP_CURRENT];
            syncGalleryToColour(cur.color_label || cur.label || '');
        } else {
            var active = choices.filter(function (el) { return el.classList.contains('is-active'); })[0];
            if (active) syncGalleryToColour(active.getAttribute('data-label') || '');
        }
    }

    /**
     * Gallery: tap a thumbnail to swap the main image. On mobile the thumbnails
     * form a vertical rail beside the hero image; the hero auto-advances every
     * ~3.2s until the shopper interacts (tap/swipe), then rests for 8s.
     */
    function initGallery() {
        var main = document.getElementById('gallery-main');
        if (!main) return;
        var thumbs = $$('[data-gallery-thumb]');

        var pausedUntil = 0;
        function markInteraction() { pausedUntil = Date.now() + 8000; }

        function selectThumb(i) {
            if (!thumbs.length) return;
            if (i < 0) i = thumbs.length - 1;
            if (i >= thumbs.length) i = 0;
            showThumbOnStage(thumbs[i]);
        }

        /* Move to the next/previous VISIBLE photo — the colour filter may hide
           part of the rail, so rotation and swipe never land on a hidden shot. */
        function step(dir) {
            var vis = thumbs.filter(thumbVisible);
            if (!vis.length) return;
            var cur = thumbs[parseInt(main.getAttribute('data-gallery-index'), 10) || 0];
            var pos = vis.indexOf(cur);
            if (pos === -1) {
                showThumbOnStage(vis[dir > 0 ? 0 : vis.length - 1]);
                return;
            }
            var next = pos + dir;
            if (next < 0) next = vis.length - 1;
            if (next >= vis.length) next = 0;
            showThumbOnStage(vis[next]);
        }

        thumbs.forEach(function (btn, i) {
            btn.addEventListener('click', function () {
                markInteraction();
                selectThumb(i);
            });
        });

        /* Prev / next arrows on the stage (desktop; hidden on small screens). */
        var prevBtn = $('[data-gallery-prev]');
        var nextBtn = $('[data-gallery-next]');
        if (prevBtn) prevBtn.addEventListener('click', function () { markInteraction(); step(-1); });
        if (nextBtn) nextBtn.addEventListener('click', function () { markInteraction(); step(1); });

        /* Auto-rotate (pauses after any interaction, honours reduced motion). */
        if (!reduced && thumbs.length > 1) {
            setInterval(function () {
                if (document.hidden || Date.now() < pausedUntil) return;
                if (thumbs.filter(thumbVisible).length < 2) return;
                var stage = document.getElementById('gallery-stage');
                if (stage && stage.matches(':hover')) return;
                step(1);
            }, 3200);
        }

        /* Swipe left/right on the hero image (mobile gallery gesture). */
        var touchX = null;
        main.addEventListener('touchstart', function (e) {
            touchX = e.changedTouches && e.changedTouches[0] ? e.changedTouches[0].clientX : null;
        }, { passive: true });
        main.addEventListener('touchend', function (e) {
            if (touchX === null) return;
            var endX = e.changedTouches && e.changedTouches[0] ? e.changedTouches[0].clientX : touchX;
            var dx = endX - touchX;
            touchX = null;
            if (Math.abs(dx) < 40) return;
            markInteraction();
            step(dx < 0 ? 1 : -1);
        }, { passive: true });

        var lightbox = $('[data-gallery-lightbox]');
        var preview = $('[data-gallery-lightbox-image]');
        var close = $('[data-gallery-lightbox-close]');
        function hidePreview() {
            if (!lightbox) return;
            lightbox.classList.add('hidden');
            lightbox.classList.remove('flex');
            document.body.style.overflow = '';
            main.focus();
        }
        if (lightbox && preview) {
            main.setAttribute('tabindex', '0');
            main.addEventListener('click', function () {
                preview.src = main.src;
                preview.alt = main.alt;
                lightbox.classList.remove('hidden');
                lightbox.classList.add('flex');
                document.body.style.overflow = 'hidden';
                if (close) close.focus();
            });
            if (close) close.addEventListener('click', hidePreview);
            lightbox.addEventListener('click', function (event) { if (event.target === lightbox) hidePreview(); });
            document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !lightbox.classList.contains('hidden')) hidePreview(); });
        }
    }

    function initStickyBuy() {
        var bar = $('[data-sticky-buy]');
        var form = document.getElementById('product-cart-form');
        if (!bar || !form) return;
        var submit = $('[data-sticky-buy-submit]', bar);
        if (submit) submit.addEventListener('click', function () {
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        });
        if (!('IntersectionObserver' in window)) return;
        var observer = new IntersectionObserver(function (entries) {
            var visible = entries[0] && entries[0].isIntersecting;
            bar.hidden = !!visible;
        }, { threshold: 0.15 });
        observer.observe(form);
    }

    /** Quantity stepper — clamps to the input's min/max (never exceeds stock). */
    function initQtyStepper() {
        var input = document.querySelector('[data-qty-input]');
        if (!input) return;
        function clamp(v) {
            var min = parseInt(input.getAttribute('min'), 10) || 1;
            var max = parseInt(input.getAttribute('max'), 10) || 99;
            return Math.min(Math.max(v, min), max);
        }
        var dec = document.querySelector('[data-qty-dec]');
        var inc = document.querySelector('[data-qty-inc]');
        if (dec) dec.addEventListener('click', function () {
            input.value = clamp((parseInt(input.value, 10) || 1) - 1);
        });
        if (inc) inc.addEventListener('click', function () {
            input.value = clamp((parseInt(input.value, 10) || 1) + 1);
        });
        input.addEventListener('change', function () {
            input.value = clamp(parseInt(input.value, 10) || 1);
        });
    }

    /** Share button — native share sheet where available, else copy link. */
    function initShare() {
        $$('[data-share]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var url = window.location.href;
                function copyFallback() {
                    var tmp = document.createElement('textarea');
                    tmp.value = url;
                    tmp.setAttribute('readonly', '');
                    tmp.style.position = 'fixed';
                    tmp.style.top = '-1000px';
                    tmp.style.opacity = '0';
                    document.body.appendChild(tmp);
                    tmp.select();
                    var ok = false;
                    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                    tmp.remove();
                    if (ok) toast('Link copied to clipboard');
                    else toast('Could not copy link', 'error');
                }
                if (navigator.share) {
                    navigator.share({ title: document.title, url: url }).catch(function () { /* dismissed */ });
                } else if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(url).then(function () {
                        toast('Link copied to clipboard');
                    }, copyFallback);
                } else {
                    copyFallback();
                }
            });
        });
    }

    /**
     * Product page chrome: sticky section tabs with scroll-spy, plus the
     * sticky offsets (header + tabs) used by CSS for anchor jumps and
     * scroll-margins. Also hides the global floating WhatsApp button on
     * mobile product pages (the sticky buy bar carries its own).
     */
    function initPdpTabs() {
        var page = $('.pdp-page');
        if (!page) return;
        document.body.classList.add('has-pdp');
        var header = document.getElementById('site-header');

        function tabsNav() {
            var inner = $('[data-pdp-tabs]');
            return inner ? inner.closest('.pdp-tabs') : null;
        }
        function consentHeight() {
            var c = document.getElementById('consent-banner');
            if (!c || c.classList.contains('hidden')) return 0;
            var cs = getComputedStyle(c);
            if (cs.display === 'none' || cs.visibility === 'hidden') return 0;
            return Math.max(0, Math.round(c.offsetHeight));
        }
        function measure() {
            var h = header ? header.offsetHeight : 0;
            var t = tabsNav();
            document.documentElement.style.setProperty('--pdp-header-h', Math.max(0, h) + 'px');
            document.documentElement.style.setProperty('--pdp-tabs-h', (t ? t.offsetHeight : 0) + 'px');
            document.documentElement.style.setProperty('--pdp-consent-h', consentHeight() + 'px');
        }
        measure();
        window.addEventListener('resize', measure, { passive: true });
        window.addEventListener('load', measure);
        var consent = document.getElementById('consent-banner');
        if (consent) {
            if ('ResizeObserver' in window) {
                try { new ResizeObserver(measure).observe(consent); } catch (e) { /* ignore */ }
            }
            if ('MutationObserver' in window) {
                try {
                    new MutationObserver(measure).observe(consent, { attributes: true, attributeFilter: ['class', 'style', 'hidden'] });
                    new MutationObserver(measure).observe(document.body, { childList: true });
                } catch (e) { /* ignore */ }
            }
        }

        var tabs = $('[data-pdp-tabs]');
        if (!tabs) return;
        var links = $$('[data-pdp-tab]', tabs);
        if (!links.length) return;

        function setActive(id, autoScroll) {
            links.forEach(function (a) {
                var on = a.getAttribute('href') === '#' + id;
                a.classList.toggle('is-active', on);
                if (on) {
                    a.setAttribute('aria-current', 'true');
                    if (autoScroll) {
                        var left = a.offsetLeft;
                        var right = left + a.offsetWidth;
                        if (left < tabs.scrollLeft + 8) {
                            tabs.scrollTo({ left: Math.max(0, left - 16), behavior: reduced ? 'auto' : 'smooth' });
                        } else if (right > tabs.scrollLeft + tabs.clientWidth - 8) {
                            tabs.scrollTo({ left: right - tabs.clientWidth + 16, behavior: reduced ? 'auto' : 'smooth' });
                        }
                    }
                } else {
                    a.removeAttribute('aria-current');
                }
            });
        }

        function stickyOffset() {
            var nav = tabsNav();
            var h = (header ? header.offsetHeight : 0) + (nav ? nav.offsetHeight : 0);
            return h + 8;
        }

        links.forEach(function (a) {
            a.addEventListener('click', function (e) {
                var href = a.getAttribute('href') || '';
                if (href.charAt(0) !== '#') return;
                var target = document.getElementById(href.slice(1));
                if (!target) return;
                e.preventDefault();
                measure();
                var top = target.getBoundingClientRect().top + window.pageYOffset - stickyOffset();
                window.scrollTo({ top: Math.max(0, top), behavior: reduced ? 'auto' : 'smooth' });
                setActive(href.slice(1), true);
            });
        });

        var sections = links.map(function (a) {
            var href = a.getAttribute('href') || '';
            return href.charAt(0) === '#' ? document.getElementById(href.slice(1)) : null;
        }).filter(Boolean);
        if (!sections.length) return;

        var ticking = false;
        function spy() {
            ticking = false;
            var line = stickyOffset() + 16;
            var current = sections[0];
            for (var i = 0; i < sections.length; i += 1) {
                if (sections[i].getBoundingClientRect().top <= line) current = sections[i];
            }
            var doc = document.documentElement;
            if (window.innerHeight + window.pageYOffset >= doc.scrollHeight - 4) {
                current = sections[sections.length - 1];
            }
            if (current && current.id) setActive(current.id, true);
        }
        window.addEventListener('scroll', function () {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(spy);
            }
        }, { passive: true });
        spy();
    }

    /**
     * Specifications: collapse long spec lists behind "Show more". Whole cards
     * are hidden (never leaving a group header with missing rows); if the very
     * first card alone exceeds the limit its extra rows are hidden instead.
     */
    function initSpecsToggle() {
        var btn = $('[data-spec-more-btn]');
        if (!btn) return;
        var cards = $$('.pdp-speccard');
        if (!cards.length) return;
        var total = $$('[data-spec-row]').length;
        if (total <= 8) return;

        var kept = 0;
        var hiddenCount = 0;
        var firstCard = true;
        var stopped = false;
        cards.forEach(function (card) {
            var rows = $$('[data-spec-row]', card);
            if (firstCard) {
                firstCard = false;
                rows.forEach(function (row, idx) {
                    if (idx >= 8) { row.hidden = true; hiddenCount += 1; }
                });
                kept += Math.min(rows.length, 8);
                return;
            }
            if (!stopped && kept + rows.length <= 8) {
                kept += rows.length;
            } else {
                stopped = true;
                card.hidden = true;
                hiddenCount += rows.length;
            }
        });
        if (!hiddenCount) return;
        btn.hidden = false;
        btn.addEventListener('click', function () {
            cards.forEach(function (card) { card.hidden = false; });
            $$('[data-spec-row]').forEach(function (row) { row.hidden = false; });
            btn.hidden = true;
        });
    }

    /* --------------------------------------------------- filter auto-apply -- */

    /**
     * Selects marked with [data-filter-auto] (sort, condition, rating) submit
     * their form immediately, so picking an option visibly filters the list
     * instead of waiting for the Apply button. Checkboxes keep the explicit
     * Apply button so people can tick several brands in one go.
     */
    function initFilterAutoSubmit() {
        $$('[data-filter-auto]').forEach(function (el) {
            el.addEventListener('change', function () {
                var form = el.form;
                if (!form) { return; }
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            });
        });
    }

    /**
     * Facet sidebar.
     *
     * On desktop the panel is a permanent sidebar, so it must start open —
     * previously it rendered collapsed inside <details> while the summary had
     * pointer-events disabled, which made every filter unreachable with a
     * mouse. On mobile it stays a tap-to-open accordion.
     */
    function initFilterPanel() {
        var panel = $('[data-facet-panel]');
        if (panel && window.matchMedia('(min-width: 1024px)').matches) {
            panel.open = true;
        }
        // Empty selects/text inputs would otherwise submit as
        // ?condition=&rating=&min_price=... — disabling them on submit keeps
        // the URL clean and shareable.
        $$('form[data-filter-form]').forEach(function (form) {
            form.addEventListener('submit', function () {
                $$('input, select', form).forEach(function (el) {
                    if (!el.name || el.disabled || el.type === 'hidden' || el.type === 'submit') { return; }
                    if (el.type === 'checkbox' && !el.checked) { el.disabled = true; return; }
                    if (el.type !== 'checkbox' && String(el.value) === '') { el.disabled = true; }
                });
            });
        });
    }

    /* --------------------------------------------- auto marquees -- */

    /**
     * Seamless auto-scrolling strips (homepage categories + new arrivals).
     *
     * Clones the original card set so the loop never shows a gap, advances
     * scrollLeft with requestAnimationFrame, wraps around at the loop width,
     * pauses on hover/focus (and when off-screen), and supports mouse drag
     * in addition to native touch/trackpad horizontal scrolling. Wrappers
     * with [data-marquee-reverse] travel the opposite direction (cards move
     * left → right). Reduced motion users get a static, scrollable strip.
     */
    function initCategoryMarquee() {
        $$('[data-cat-marquee], [data-product-marquee]').forEach(function (wrap) {
            var track = wrap.querySelector('[data-marquee-track], [data-cat-track]');
            if (!track) return;
            var originals = Array.prototype.slice.call(track.children);
            if (!originals.length) return;

            var reverse = wrap.hasAttribute('data-marquee-reverse');
            var origCount = originals.length;
            var paused = false;
            var dragging = false;
            var inView = true;
            var lastTs = 0;
            var moved = false;
            var startX = 0;
            var startLeft = 0;
            var pointerId = null;
            var suppressClick = false;
            var rafId = null;

            function appendSet() {
                originals.forEach(function (node) {
                    var clone = node.cloneNode(true);
                    clone.setAttribute('aria-hidden', 'true');
                    clone.querySelectorAll('a, button').forEach(function (el) {
                        el.setAttribute('tabindex', '-1');
                    });
                    var img = clone.querySelector('img');
                    if (img) { img.alt = ''; img.loading = 'lazy'; }
                    track.appendChild(clone);
                });
            }

            function loopWidth() {
                if (track.children.length <= origCount) return 0;
                return track.children[origCount].offsetLeft - track.children[0].offsetLeft;
            }

            // Duplicate enough sets to cover the viewport plus one full loop
            // in both scroll directions.
            appendSet();
            var guard = 0;
            while (wrap.clientWidth > 0 && track.scrollWidth < wrap.clientWidth + loopWidth() + 8 && guard < 5) {
                appendSet();
                guard++;
            }

            function normalize() {
                var lw = loopWidth();
                if (lw <= 0) return;
                var sl = wrap.scrollLeft;
                if (sl >= lw) wrap.scrollLeft = sl % lw;
                else if (sl < 0) wrap.scrollLeft = lw + (sl % lw);
            }

            // Reverse loops start at the cloned set so decrementing scrollLeft
            // travels seamlessly to the left edge of the originals.
            if (reverse) {
                var startLoop = loopWidth();
                if (startLoop > 0) wrap.scrollLeft = startLoop;
            }

            function tick(ts) {
                rafId = requestAnimationFrame(tick);
                if (reduced || document.hidden || !inView) { lastTs = ts; return; }
                var dt = lastTs ? Math.min(50, ts - lastTs) : 16;
                lastTs = ts;
                if (paused || dragging) return;
                var lw = loopWidth();
                if (lw <= 0) return;
                var step = 0.55 * (dt / 16.67);
                var next = wrap.scrollLeft + (reverse ? -step : step);
                if (next >= lw) next -= lw;
                else if (next < 0) next += lw;
                wrap.scrollLeft = next;
            }

            if (!reduced) {
                if ('IntersectionObserver' in window) {
                    var io = new IntersectionObserver(function (entries) {
                        entries.forEach(function (entry) { inView = entry.isIntersecting; });
                    }, { threshold: 0.01 });
                    io.observe(wrap);
                }
                rafId = requestAnimationFrame(tick);
            }

            wrap.addEventListener('mouseenter', function () { paused = true; });
            wrap.addEventListener('mouseleave', function () { paused = false; });
            wrap.addEventListener('focusin', function () { paused = true; });
            wrap.addEventListener('focusout', function () { paused = false; });
            wrap.addEventListener('scroll', normalize, { passive: true });
            window.addEventListener('resize', normalize);

            // Mouse drag. Touch and trackpads use native horizontal scrolling.
            wrap.addEventListener('pointerdown', function (e) {
                if (e.pointerType !== 'mouse' || e.button !== 0) return;
                dragging = true;
                moved = false;
                startX = e.clientX;
                startLeft = wrap.scrollLeft;
                pointerId = e.pointerId;
                try { wrap.setPointerCapture(pointerId); } catch (err) { /* noop */ }
            });
            wrap.addEventListener('pointermove', function (e) {
                if (!dragging || e.pointerId !== pointerId) return;
                var dx = e.clientX - startX;
                if (Math.abs(dx) > 4) {
                    moved = true;
                    wrap.classList.add('is-dragging');
                }
                if (moved) {
                    var lw = loopWidth();
                    var nextLeft = startLeft - dx;
                    if (lw > 0) {
                        if (nextLeft < 0) nextLeft = lw + (nextLeft % lw);
                        else if (nextLeft >= lw) nextLeft = nextLeft % lw;
                    }
                    wrap.scrollLeft = nextLeft;
                }
            });
            function endDrag(e) {
                if (!dragging) return;
                dragging = false;
                wrap.classList.remove('is-dragging');
                if (e && e.pointerId === pointerId) {
                    try { wrap.releasePointerCapture(pointerId); } catch (err) { /* noop */ }
                }
                pointerId = null;
                if (moved) {
                    suppressClick = true;
                    setTimeout(function () { suppressClick = false; }, 0);
                }
                normalize();
            }
            wrap.addEventListener('pointerup', endDrag);
            wrap.addEventListener('pointercancel', endDrag);
            wrap.addEventListener('click', function (e) {
                if (suppressClick) {
                    e.preventDefault();
                    e.stopPropagation();
                    suppressClick = false;
                }
            }, true);
            wrap.addEventListener('dragstart', function (e) { e.preventDefault(); });
        });
    }

    /* ----------------------------------------------------- scroll reveal -- */

    function initScrollReveal() {
        var selectors = '.reveal, .reveal-left, .reveal-right, .reveal-scale, [data-reveal], .stagger, [data-stagger]';
        if (reduced) {
            $$(selectors).forEach(function (el) {
                el.classList.add('is-inview');
                el.style.opacity = '1';
                el.style.transform = 'none';
            });
            return;
        }
        if (!('IntersectionObserver' in window)) {
            $$(selectors).forEach(function (el) {
                el.classList.add('is-inview');
            });
            return;
        }
        var obs = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-inview');
                    obs.unobserve(entry.target);
                }
            });
        }, { threshold: 0.14, rootMargin: '0px 0px -60px 0px' });
        $$(selectors).forEach(function (el) {
            obs.observe(el);
        });
    }

    /* -------------------------------------------------------- hero slider -- */

    function initHeroSlider() {
        var sliders = $$('[data-hero-slider]');
        sliders.forEach(function (wrap) {
            var slides = $$('[data-hero-slide]', wrap);
            if (slides.length <= 1) return;
            var dots = $$('[data-hero-dot]', wrap);
            var prev = wrap.querySelector('[data-hero-prev]');
            var next = wrap.querySelector('[data-hero-next]');
            var idx = 0;
            var timer = null;

            function go(i) {
                idx = (i + slides.length) % slides.length;
                slides.forEach(function (s, j) {
                    s.classList.toggle('is-active', j === idx);
                });
                dots.forEach(function (d, j) {
                    d.classList.toggle('is-active', j === idx);
                    d.setAttribute('aria-selected', j === idx ? 'true' : 'false');
                });
            }
            function start() {
                if (reduced) return;
                stop();
                timer = setInterval(function () { go(idx + 1); }, 5500);
            }
            function stop() {
                if (timer) { clearInterval(timer); timer = null; }
            }
            if (prev) prev.addEventListener('click', function () { go(idx - 1); start(); });
            if (next) next.addEventListener('click', function () { go(idx + 1); start(); });
            dots.forEach(function (d, i) {
                d.addEventListener('click', function () { go(i); start(); });
            });
            wrap.addEventListener('mouseenter', stop);
            wrap.addEventListener('mouseleave', start);
            wrap.addEventListener('focusin', stop);
            wrap.addEventListener('focusout', start);
            start();
        });
    }

    /* ------------------------------------------------------------- init -- */

    document.addEventListener('DOMContentLoaded', function () {
        initDrawer();
        initFilterAutoSubmit();
        initFilterPanel();
        initMega();
        initMiniCart();
        initAnnouncement();
        initSearch();
        initCountdowns();
        initCarousels();
        initCategoryMarquee();
        initHeroSlider();
        initScrollReveal();
        initNewsletter();
        initGallery();
        initVariants();
        initStickyBuy();
        initQtyStepper();
        initShare();
        initPdpTabs();
        initSpecsToggle();

        document.addEventListener('click', function (e) {
            var addBtn = e.target.closest('[data-add-to-cart]');
            if (addBtn) { e.preventDefault(); addToCart(addBtn); return; }
            var wishBtn = e.target.closest('[data-wishlist-toggle]');
            if (wishBtn) { e.preventDefault(); toggleWishlist(wishBtn); }
            var compareBtn = e.target.closest('[data-compare-toggle]');
            if (compareBtn) { e.preventDefault(); toggleCompare(compareBtn); }
        });
    });
})();
