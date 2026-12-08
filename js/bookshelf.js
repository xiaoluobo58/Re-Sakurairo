(() => {
    'use strict';

    let mounted;
    let dispose;

    async function init() {
        const root = document.querySelector('[data-iro-bookshelf]');
        if (root === mounted) return;
        dispose?.();
        dispose = null;
        mounted = root;
        const books = Array.from(root?.querySelectorAll('[data-iro-book]') || []);
        if (!books.length) return;

        const track = root.querySelector('[data-iro-track]');
        const list = root.querySelector('[data-iro-books]');
        const controls = root.querySelector('[data-iro-controls]');
        const focus = root.querySelector('[data-iro-focus]');
        const position = root.querySelector('[data-iro-position]');
        const buttons = Array.from(controls.querySelectorAll('[data-iro-step]'));
        const links = books.map(book => book.querySelector('[data-iro-select]'));
        const desktop = matchMedia('(min-width: 720px)');
        const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
        const dialog = root.querySelector('[data-iro-dialog]');
        if (typeof dialog.showModal !== 'function') return;
        const body = dialog.querySelector('[data-iro-dialog-body]');
        const back = dialog.querySelector('[data-iro-dialog-back]');
        const dialogTitle = dialog.querySelector('[data-iro-dialog-title]');
        const vertical = root.dataset.layout === 'vertical';
        const loop = books.length >= 14;
        let selected = 0;
        let swiper;
        let dialogBook;
        let opener;
        let readingTrigger;

        function bookTitle(book) {
            return book.querySelector('[data-iro-book-title]').textContent;
        }

        function updateExcerpt(panel) {
            const excerpt = panel.querySelector('[data-iro-excerpt]');
            const more = panel.querySelector('[data-iro-more]');
            if (!more || !excerpt?.clientHeight) return;
            const hasArticles = !!more.querySelector('ul');
            const truncated = excerpt.dataset.truncated === '1' || excerpt.scrollHeight > excerpt.clientHeight + 1;
            more.hidden = !hasArticles && !truncated;
            const trigger = more.querySelector('summary');
            const label = truncated ? trigger.dataset.intro : trigger.dataset.articles;
            if (trigger.textContent !== label) trigger.textContent = label;
        }

        function showSummary(book, panel, showTitle = false) {
            const data = book.querySelector('[data-iro-book-data]').cloneNode(true);
            panel.replaceChildren();
            if (showTitle) {
                const title = book.querySelector('[data-iro-book-title]').cloneNode(true);
                title.className = 'iro-book-panel-title';
                title.title = title.textContent;
                panel.append(title);
            }
            if (showTitle && vertical) {
                const cover = document.createElement('div');
                cover.className = 'iro-book-panel-cover';
                cover.setAttribute('aria-hidden', 'true');
                cover.append(book.querySelector('.iro-book-jacket').cloneNode(true));
                panel.append(cover);
            }
            panel.append(data);
            updateExcerpt(panel);
        }

        function openDialog(book, trigger, reading = null) {
            const alreadyOpen = dialog.open;
            if (!alreadyOpen) opener = trigger;
            dialogBook = book;
            dialogTitle.textContent = bookTitle(book);
            back.hidden = !(alreadyOpen && reading);
            if (reading) {
                readingTrigger = trigger;
                body.replaceChildren(reading.cloneNode(true));
            } else {
                readingTrigger = null;
                showSummary(book, body);
            }
            if (!alreadyOpen) dialog.showModal();
            dialog.scrollTop = 0;
            updateExcerpt(body);
            if (reading && alreadyOpen) back.focus();
        }

        back.addEventListener('click', () => {
            const trigger = readingTrigger;
            openDialog(dialogBook, trigger);
            body.querySelector('[data-iro-more-trigger]')?.focus();
        });
        dialog.addEventListener('close', () => {
            opener?.focus({preventScroll: true});
            body.replaceChildren();
            opener = null;
            dialogBook = null;
        });

        function renderSelection(index, moveFocus = false) {
            selected = index;
            const visibleNeighbors = desktop.matches ? 3 : 1;
            books.forEach((book, i) => {
                const distance = Math.abs(index - i);
                const outside = swiper && (loop ? Math.min(distance, books.length - distance) : distance) > visibleNeighbors;
                book.toggleAttribute('data-iro-selected', i === index);
                book.toggleAttribute('data-iro-outside', Boolean(outside));
                links[i].tabIndex = outside ? -1 : 0;
                if (i === index) links[i].setAttribute('aria-current', 'true');
                else links[i].removeAttribute('aria-current');
            });
            if (swiper) {
                position.textContent = (index + 1) + ' / ' + books.length;
                buttons[0].setAttribute('aria-disabled', String(!loop && index === 0));
                buttons[1].setAttribute('aria-disabled', String(!loop && index === books.length - 1));
            }
            if (swiper || (vertical && desktop.matches)) {
                focus.hidden = false;
                showSummary(books[index], focus, true);
            }
            if (vertical && desktop.matches) {
                const bounds = track.getBoundingClientRect();
                const item = books[index].getBoundingClientRect();
                if (item.top < bounds.top) track.scrollTop -= bounds.top - item.top;
                if (item.bottom > bounds.bottom) track.scrollTop += item.bottom - bounds.bottom;
            }
            if (moveFocus) links[index].focus({preventScroll: Boolean(swiper) || desktop.matches});
        }

        function select(index, moveFocus = false) {
            const wrap = Boolean(swiper) && loop;
            index = wrap ? (index + books.length) % books.length : Math.min(books.length - 1, Math.max(0, index));
            if (swiper) {
                if (wrap) swiper.slideToLoop(index);
                else swiper.slideTo(index);
                if (moveFocus) links[index].focus({preventScroll: true});
            } else {
                renderSelection(index, moveFocus);
            }
        }

        if (root.dataset.iroSwiper) {
            try {
                const {default: Swiper} = await import(root.dataset.iroSwiper);
                if (mounted !== root || !root.isConnected) return;
                track.classList.add('swiper');
                list.classList.add('swiper-wrapper');
                for (const book of books) book.classList.add('swiper-slide');
                root.classList.add('has-coverflow');
                swiper = new Swiper(track, {
                    effect: 'coverflow',
                    slidesPerView: 'auto',
                    centeredSlides: true,
                    spaceBetween: '-14%',
                    grabCursor: books.length > 1,
                    allowTouchMove: books.length > 1,
                    loop,
                    loopAdditionalSlides: 1,
                    preventClicks: true,
                    speed: reducedMotion.matches ? 0 : 340,
                    longSwipesRatio: 0.36,
                    coverflowEffect: {
                        rotate: 53,
                        depth: 108,
                        stretch: '18%',
                        scale: 0.91,
                        slideShadows: false,
                        modifier(offset) {
                            const distance = Math.abs(offset);
                            const angle = distance <= 1 ? distance : 1 + 0.34 * (1 - Math.exp(1 - distance));
                            return Math.sign(offset) * angle;
                        },
                    },
                });
                swiper.on('realIndexChange', () => renderSelection(swiper.realIndex));
                controls.hidden = books.length < 2;
            } catch (error) {
                root.classList.remove('has-coverflow');
                track.classList.remove('swiper');
                list.classList.remove('swiper-wrapper');
                for (const book of books) book.classList.remove('swiper-slide');
                console.warn('Bookshelf coverflow failed to load', error);
            }
        }

        root.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const trigger = event.target.closest('[data-iro-select], [data-iro-details] > summary, [data-iro-step], [data-iro-more-trigger]');
            if (!trigger) return;
            event.preventDefault();
            if (trigger.hasAttribute('data-iro-step')) {
                if (trigger.getAttribute('aria-disabled') !== 'true') select(selected + Number(trigger.dataset.iroStep));
                return;
            }
            if (trigger.hasAttribute('data-iro-more-trigger')) {
                openDialog(dialogBook || books[selected], trigger, trigger.parentElement.querySelector('[data-iro-reading]'));
                return;
            }
            const book = trigger.closest('[data-iro-book]');
            if (swiper && !swiper.allowClick) return;
            if (swiper || (vertical && desktop.matches)) select(books.indexOf(book));
            else openDialog(book, trigger);
        });

        root.addEventListener('keydown', event => {
            if ((!swiper && !vertical) || !event.target.matches('[data-iro-select], [data-iro-step]')) return;
            const direction = (swiper ? ['ArrowLeft', 'ArrowRight'] : ['ArrowUp', 'ArrowDown']).indexOf(event.key);
            if (direction === -1) return;
            event.preventDefault();
            const index = links.indexOf(event.target);
            select((index < 0 ? selected : index) + (direction ? 1 : -1), index >= 0);
        });

        root.addEventListener('error', event => {
            if (event.target.matches?.('.iro-book-jacket img')) event.target.remove();
        }, true);
        for (const image of list.querySelectorAll('.iro-book-jacket img')) {
            if (image.complete && !image.naturalWidth) image.remove();
        }

        function fitPanels() {
            if (vertical) focus.hidden = !desktop.matches;
            if (!focus.hidden) updateExcerpt(focus);
            if (dialog.open) updateExcerpt(body);
        }

        function onBreakpoint() {
            if (swiper || vertical) renderSelection(selected);
            fitPanels();
        }

        function onMotionChange() {
            if (swiper) swiper.params.speed = reducedMotion.matches ? 0 : 340;
        }

        const observer = new ResizeObserver(fitPanels);
        observer.observe(root);
        desktop.addEventListener('change', onBreakpoint);
        reducedMotion.addEventListener('change', onMotionChange);
        dispose = () => {
            observer.disconnect();
            desktop.removeEventListener('change', onBreakpoint);
            reducedMotion.removeEventListener('change', onMotionChange);
            if (swiper) swiper.destroy();
            if (dialog.open) dialog.close();
        };
        root.classList.add('is-enhanced');
        if (swiper || vertical) renderSelection(swiper ? swiper.realIndex : selected);
        fitPanels();
    }

    document.addEventListener('pjax:complete', init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
})();
