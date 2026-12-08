(() => {
    'use strict';

    let mounted;
    let dispose;

    function init() {
        const root = document.querySelector('[data-iro-bookshelf]');
        if (root === mounted) return;
        dispose?.();
        dispose = null;
        mounted = root;
        if (!root) return;

        const toast = root.querySelector('[data-iro-toast]');
        let toastTimer = 0;
        function showToast(message) {
            if (!toast || !message) return;
            clearTimeout(toastTimer);
            toast.textContent = message;
            toast.hidden = false;
            toastTimer = window.setTimeout(() => {
                toast.hidden = true;
            }, 2200);
        }

        async function shareLink(url, title) {
            if (!url) return;
            if (typeof navigator.share === 'function') {
                try {
                    await navigator.share({title, url});
                    return;
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                }
            }
            if (navigator.clipboard?.writeText) {
                try {
                    await navigator.clipboard.writeText(url);
                    showToast(root.dataset.labelCopied || '');
                    return;
                } catch (_) {
                    // Fallback below
                }
            }
            window.prompt(root.dataset.labelShare || 'URL', url);
        }

        const onShareClick = event => {
            const shareTrigger = event.target.closest('[data-iro-share], [data-iro-share-book]');
            if (!shareTrigger) return;
            event.preventDefault();
            shareLink(shareTrigger.dataset.url || window.location.href, shareTrigger.dataset.title || document.title);
        };
        root.addEventListener('click', onShareClick);

        const books = Array.from(root.querySelectorAll('[data-iro-book]'));
        const dialog = root.querySelector('[data-iro-dialog]');
        if (!books.length || !dialog || typeof dialog.showModal !== 'function') {
            dispose = () => {
                clearTimeout(toastTimer);
                root.removeEventListener('click', onShareClick);
            };
            return;
        }

        const list = root.querySelector('[data-iro-books]');
        const viewport = root.querySelector('.iro-shelf-viewport');
        const focus = root.querySelector('[data-iro-focus]');
        const positionEl = root.querySelector('[data-iro-position]');
        const navButtons = Array.from(root.querySelectorAll('[data-iro-step]'));
        const body = dialog.querySelector('[data-iro-dialog-body]');
        const links = books.map(book => book.querySelector('[data-iro-select]'));
        const byId = new Map(books.map((book, idx) => [Number(book.dataset.id), idx]));
        const desktop = window.matchMedia('(min-width: 720px)');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const layout = root.dataset.layout || 'grid';
        const isFlow = layout === 'horizontal';
        const isVertical = layout === 'vertical';
        const isGrid = !isFlow && !isVertical;

        let pool = [];
        try {
            const parsed = JSON.parse(root.dataset.iroPool || '[]');
            if (Array.isArray(parsed)) pool = parsed.map(Number).filter(Boolean);
        } catch (_) {
            pool = [];
        }

        let selected = 0;
        let opener = null;
        let current = 0;
        let target = 0;
        let rafId = 0;
        let cardWidth = 0;
        let dragging = false;
        let suppressClick = false;
        let wheelAcc = 0;

        function initDesc(panel) {
            const desc = panel.querySelector('[data-iro-desc]');
            const expand = panel.querySelector('[data-iro-expand]');
            if (!desc || !expand) return;
            desc.classList.remove('is-open', 'is-collapsible');
            if (desc.scrollHeight > desc.clientHeight + 2) {
                desc.classList.add('is-collapsible');
                expand.hidden = false;
                expand.textContent = expand.dataset.openLabel || '';
            } else {
                expand.hidden = true;
            }
        }

        function mountData(panel, book) {
            const template = book.querySelector('[data-iro-book-data]');
            if (!template) return;
            const clone = template.cloneNode(true);
            panel.replaceChildren(clone);
            initDesc(panel);
        }

        function openDialog(book, trigger) {
            if (!book) return;
            if (!dialog.open) opener = trigger || document.activeElement;
            mountData(body, book);
            const titleEl = body.querySelector('.iro-book-title');
            if (titleEl) titleEl.id = 'iro-shelf-dialog-title';
            if (!dialog.open) dialog.showModal();
            dialog.scrollTop = 0;
            initDesc(body);
        }

        dialog.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });

        dialog.addEventListener('close', () => {
            body.replaceChildren();
            opener?.focus({preventScroll: true});
            opener = null;
        });

        function swapPanel(renderFn) {
            if (!focus) return;
            if (!root.classList.contains('is-ready')) {
                renderFn();
                return;
            }
            focus.classList.add('is-swapping');
            renderFn();
            window.requestAnimationFrame(() => focus.classList.remove('is-swapping'));
        }

        function renderHorizontalFocus(book) {
            if (!focus || !book) return;
            focus.hidden = false;
            swapPanel(() => {
                const source = book.querySelector('[data-iro-book-data]');
                const card = document.createElement('div');
                card.className = 'iro-shelf-focus-card';

                const head = document.createElement('div');
                head.className = 'iro-shelf-focus-head';
                const title = source?.querySelector('.iro-book-title')?.cloneNode(true);
                if (title) head.append(title);
                const openBtn = document.createElement('button');
                openBtn.type = 'button';
                openBtn.className = 'iro-shelf-open-btn';
                openBtn.setAttribute('data-iro-open', '');
                openBtn.textContent = root.dataset.labelDetail || '详情';
                head.append(openBtn);
                card.append(head);

                const byline = source?.querySelector('.iro-book-byline')?.cloneNode(true);
                if (byline) card.append(byline);
                const badges = source?.querySelector('.iro-book-badges')?.cloneNode(true);
                if (badges) card.append(badges);
                const descText = source?.querySelector('[data-iro-desc] p')?.textContent?.trim();
                if (descText) {
                    const excerpt = document.createElement('p');
                    excerpt.className = 'iro-shelf-focus-excerpt';
                    excerpt.textContent = descText;
                    card.append(excerpt);
                }
                focus.replaceChildren(card);
            });
        }

        function renderVerticalFocus(book) {
            if (!focus || !book) return;
            if (!desktop.matches) {
                focus.hidden = true;
                return;
            }
            focus.hidden = false;
            swapPanel(() => {
                mountData(focus, book);
                const imgSrc = book.querySelector('.iro-shelf-jacket img')?.getAttribute('src');
                if (imgSrc) {
                    const backdrop = document.createElement('div');
                    backdrop.className = 'iro-shelf-backdrop';
                    backdrop.setAttribute('aria-hidden', 'true');
                    backdrop.style.backgroundImage = 'url(' + JSON.stringify(imgSrc) + ')';
                    focus.prepend(backdrop);
                }
                initDesc(focus);
            });
        }

        function measureWidth() {
            cardWidth = books[0]?.offsetWidth || 160;
        }

        function layoutFlow() {
            const W = cardWidth || 160;
            for (let i = 0; i < books.length; i++) {
                const book = books[i];
                const d = i - current;
                const a = Math.max(-1, Math.min(1, d));
                const absD = Math.abs(d);
                const absA = Math.abs(a);
                const x = a * W * 0.72 + (d - a) * W * 0.26;
                const rot = -a * 60;
                const z = -absA * W * 0.55 - (absD - absA) * W * 0.04;
                const scale = 1 - Math.min(absD, 1) * 0.04;
                const opacity = absD > 7 ? 0 : Math.max(0, 1 - Math.max(0, absD - 5) * 0.4);
                const hiddenBook = absD > 7.5;

                book.style.transform = `translateX(${x.toFixed(2)}px) translateZ(${z.toFixed(2)}px) rotateY(${rot.toFixed(2)}deg) scale(${scale.toFixed(4)})`;
                book.style.zIndex = String(1000 - Math.round(absD * 10));
                book.style.opacity = String(opacity);
                book.style.visibility = hiddenBook ? 'hidden' : '';
                book.style.setProperty('--tilt', (Math.min(absD, 1) * 0.9).toFixed(3));
                book.style.setProperty('--shade-dir', d < 0 ? 'left' : 'right');
                if (links[i]) links[i].tabIndex = hiddenBook ? -1 : 0;
            }
        }

        function stepFlow() {
            if (reducedMotion.matches || Math.abs(target - current) < 0.001) {
                current = target;
                layoutFlow();
                rafId = 0;
                return;
            }
            current += (target - current) * 0.16;
            layoutFlow();
            rafId = window.requestAnimationFrame(stepFlow);
        }

        function animateTo(next) {
            target = Math.max(0, Math.min(books.length - 1, next));
            if (reducedMotion.matches) {
                current = target;
                layoutFlow();
            } else if (!rafId && !dragging) {
                rafId = window.requestAnimationFrame(stepFlow);
            }
        }

        function go(index, opts = {}) {
            index = Math.max(0, Math.min(books.length - 1, index));
            selected = index;
            books.forEach((book, i) => {
                book.toggleAttribute('data-iro-selected', i === index);
                if (links[i]) {
                    if (i === index) links[i].setAttribute('aria-current', 'true');
                    else links[i].removeAttribute('aria-current');
                }
            });

            if (isFlow) {
                if (positionEl) positionEl.textContent = `${index + 1} / ${books.length}`;
                if (navButtons.length >= 2) {
                    navButtons[0].setAttribute('aria-disabled', String(index === 0));
                    navButtons[1].setAttribute('aria-disabled', String(index === books.length - 1));
                }
                animateTo(index);
                renderHorizontalFocus(books[index]);
            } else if (isVertical) {
                renderVerticalFocus(books[index]);
            }

            if (opts.scroll) {
                books[index].scrollIntoView({
                    block: isGrid ? 'center' : 'nearest',
                    behavior: reducedMotion.matches ? 'auto' : 'smooth',
                });
            }
            if (opts.focus && links[index]) {
                links[index].focus({preventScroll: true});
            }
        }

        function jumpToBook(id, trigger) {
            const idx = byId.get(id);
            if (idx === undefined) return false;
            if (dialog.open) dialog.close();
            if (isFlow) {
                go(idx);
            } else if (isVertical) {
                go(idx, {scroll: true});
                if (!desktop.matches) openDialog(books[idx], trigger || links[idx]);
            } else {
                go(idx, {scroll: true});
                openDialog(books[idx], trigger || links[idx]);
            }
            return true;
        }

        root.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            const expand = event.target.closest('[data-iro-expand]');
            if (expand) {
                const desc = expand.previousElementSibling;
                if (desc) {
                    const open = desc.classList.toggle('is-open');
                    expand.textContent = open ? (expand.dataset.closeLabel || '') : (expand.dataset.openLabel || '');
                }
                return;
            }

            const edition = event.target.closest('[data-iro-edition]');
            if (edition) {
                const targetId = Number(edition.dataset.iroEdition);
                if (jumpToBook(targetId, edition)) event.preventDefault();
                return;
            }

            const trigger = event.target.closest('[data-iro-select], [data-iro-step], [data-iro-open], [data-iro-random]');
            if (!trigger) return;
            event.preventDefault();

            if (trigger.hasAttribute('data-iro-step')) {
                if (trigger.getAttribute('aria-disabled') !== 'true') {
                    go(selected + Number(trigger.dataset.iroStep));
                }
                return;
            }

            if (trigger.hasAttribute('data-iro-open')) {
                openDialog(books[selected], trigger);
                return;
            }

            if (trigger.hasAttribute('data-iro-random')) {
                const currentId = Number(books[selected]?.dataset.id || 0);
                const candidates = pool.length > 1 ? pool.filter(id => id !== currentId) : pool;
                if (!candidates.length) return;
                const chosenId = candidates[Math.floor(Math.random() * candidates.length)];
                if (!jumpToBook(chosenId, trigger) && root.dataset.iroUrl) {
                    const nextUrl = new URL(root.dataset.iroUrl, window.location.href);
                    nextUrl.searchParams.set('book', String(chosenId));
                    nextUrl.searchParams.delete('bookshelf_page');
                    window.location.href = nextUrl.toString();
                }
                return;
            }

            if (suppressClick) return;
            const book = trigger.closest('[data-iro-book]');
            const idx = books.indexOf(book);
            if (idx === -1) return;

            if (isFlow) {
                if (idx === selected) openDialog(book, trigger);
                else go(idx);
            } else if (isVertical && desktop.matches) {
                go(idx);
            } else {
                openDialog(book, trigger);
            }
        });

        root.addEventListener('keydown', event => {
            if (!isFlow && !isVertical) return;
            if (!event.target.matches('[data-iro-select], [data-iro-step]')) return;
            const keys = isFlow ? ['ArrowLeft', 'ArrowRight'] : ['ArrowUp', 'ArrowDown'];
            const dir = keys.indexOf(event.key);
            if (dir === -1) return;
            event.preventDefault();
            const idx = links.indexOf(event.target);
            const base = idx >= 0 ? idx : selected;
            go(base + (dir === 1 ? 1 : -1), {scroll: isVertical, focus: idx >= 0});
        });

        let onPointerDown, onPointerMove, onPointerUp, onDragStart, onWheel;
        if (isFlow && list) {
            let startX = 0;
            let startCurrent = 0;
            let moved = false;
            let samples = [];

            onDragStart = event => event.preventDefault();
            onPointerDown = event => {
                if (event.pointerType === 'mouse' && event.button !== 0) return;
                if (rafId) {
                    window.cancelAnimationFrame(rafId);
                    rafId = 0;
                }
                dragging = true;
                moved = false;
                startX = event.clientX;
                startCurrent = current;
                samples = [{x: event.clientX, t: performance.now()}];
            };
            onPointerMove = event => {
                if (!dragging) return;
                const dx = event.clientX - startX;
                if (!moved && Math.abs(dx) > 6) {
                    moved = true;
                    list.classList.add('is-dragging');
                    try {
                        list.setPointerCapture(event.pointerId);
                    } catch (_) {
                        // Ignore capture errors on synthetic events
                    }
                }
                if (!moved) return;
                const W = cardWidth || 160;
                current = Math.max(-0.4, Math.min(books.length - 0.6, startCurrent - dx / (W * 0.38)));
                layoutFlow();
                const now = performance.now();
                samples.push({x: event.clientX, t: now});
                samples = samples.filter(sample => now - sample.t <= 100);
            };
            onPointerUp = event => {
                if (!dragging) return;
                dragging = false;
                list.classList.remove('is-dragging');
                if (list.hasPointerCapture?.(event.pointerId)) {
                    try {
                        list.releasePointerCapture(event.pointerId);
                    } catch (_) {
                        // Ignore
                    }
                }
                if (!moved) return;
                suppressClick = true;
                window.requestAnimationFrame(() => {
                    suppressClick = false;
                });
                const W = cardWidth || 160;
                const first = samples[0];
                const last = samples[samples.length - 1];
                const dt = first && last ? Math.max(16, last.t - first.t) : 100;
                const vxBooksPerSec = first && last ? ((last.x - first.x) / (W * 0.38)) / (dt / 1000) : 0;
                const next = Math.max(0, Math.min(books.length - 1, Math.round(current - vxBooksPerSec * 0.15)));
                go(next);
            };
            onWheel = event => {
                const horizontal = Math.abs(event.deltaX) > Math.abs(event.deltaY) || event.shiftKey;
                if (!horizontal) return;
                event.preventDefault();
                const delta = Math.abs(event.deltaX) > Math.abs(event.deltaY) ? event.deltaX : event.deltaY;
                wheelAcc += delta;
                if (Math.abs(wheelAcc) >= 40) {
                    const step = wheelAcc > 0 ? 1 : -1;
                    wheelAcc = 0;
                    go(selected + step);
                }
            };

            list.addEventListener('dragstart', onDragStart);
            list.addEventListener('pointerdown', onPointerDown);
            list.addEventListener('pointermove', onPointerMove);
            list.addEventListener('pointerup', onPointerUp);
            list.addEventListener('pointercancel', onPointerUp);
            (viewport || list).addEventListener('wheel', onWheel, {passive: false});
        }

        const onImgError = event => {
            if (event.target.matches?.('.iro-shelf-jacket img')) event.target.remove();
        };
        root.addEventListener('error', onImgError, true);
        for (const image of root.querySelectorAll('.iro-shelf-jacket img')) {
            if (image.complete && !image.naturalWidth) image.remove();
        }

        function fitPanels() {
            if (isFlow) {
                measureWidth();
                layoutFlow();
            }
            if (isVertical && focus) {
                focus.hidden = !desktop.matches;
                if (!focus.hidden) initDesc(focus);
            }
            if (dialog.open) initDesc(body);
        }

        const onBreakpoint = () => {
            if (isVertical) go(selected);
            fitPanels();
        };

        const onMotionChange = () => {
            if (isFlow && reducedMotion.matches) {
                if (rafId) {
                    window.cancelAnimationFrame(rafId);
                    rafId = 0;
                }
                current = target;
                layoutFlow();
            }
        };

        const observer = new ResizeObserver(fitPanels);
        observer.observe(root);
        desktop.addEventListener('change', onBreakpoint);
        reducedMotion.addEventListener('change', onMotionChange);

        root.classList.add('is-enhanced');
        if (isFlow) {
            root.classList.add('is-flow');
            for (const btn of navButtons) btn.hidden = books.length < 2;
            if (positionEl) positionEl.hidden = books.length < 2;
            measureWidth();
        }

        const focusId = Number(root.dataset.iroFocus || 0);
        const initialIdx = focusId && byId.has(focusId) ? byId.get(focusId) : 0;
        current = initialIdx;
        target = initialIdx;
        go(initialIdx, {scroll: isVertical && initialIdx > 0});
        if (isFlow) layoutFlow();
        if (focusId && byId.has(focusId) && (isGrid || (isVertical && !desktop.matches))) {
            openDialog(books[initialIdx], links[initialIdx]);
        }
        window.requestAnimationFrame(() => window.requestAnimationFrame(() => {
            if (mounted === root) root.classList.add('is-ready');
        }));

        dispose = () => {
            clearTimeout(toastTimer);
            root.classList.remove('is-ready');
            if (rafId) window.cancelAnimationFrame(rafId);
            observer.disconnect();
            desktop.removeEventListener('change', onBreakpoint);
            reducedMotion.removeEventListener('change', onMotionChange);
            root.removeEventListener('click', onShareClick);
            root.removeEventListener('error', onImgError, true);
            if (isFlow && list) {
                list.removeEventListener('dragstart', onDragStart);
                list.removeEventListener('pointerdown', onPointerDown);
                list.removeEventListener('pointermove', onPointerMove);
                list.removeEventListener('pointerup', onPointerUp);
                list.removeEventListener('pointercancel', onPointerUp);
                (viewport || list).removeEventListener('wheel', onWheel);
            }
            if (dialog.open) dialog.close();
        };
    }

    document.addEventListener('pjax:complete', init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
})();
