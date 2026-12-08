(() => {
    'use strict';

    function init() {
        const root = document.querySelector('[data-iro-bookshelf]');
        if (!root || root.classList.contains('is-enhanced')) return;
        const books = Array.from(root.querySelectorAll('[data-iro-book]'));
        if (!books.length) return;

        const track = root.querySelector('[data-iro-books]');
        const controls = root.querySelector('[data-iro-controls]');
        const focus = root.querySelector('[data-iro-focus]');
        const buttons = Array.from(controls.querySelectorAll('[data-iro-step]'));
        const position = controls.querySelector('[data-iro-position]');
        const layoutLinks = Array.from(root.querySelectorAll('[data-iro-layout]'));
        const links = books.map(book => book.querySelector('[data-iro-select]'));
        const desktop = window.matchMedia('(min-width: 720px)');
        let selected = 0;
        let start = null;
        let swiped = 0;

        function showDetail(book) {
            const cover = document.createElement('div');
            cover.className = 'iro-book-cover';
            cover.setAttribute('aria-hidden', 'true');
            cover.style.setProperty('--iro-jacket', getComputedStyle(book).getPropertyValue('--iro-jacket'));
            cover.append(book.querySelector('.iro-book-jacket').cloneNode(true));
            const image = cover.querySelector('img');
            if (image) image.loading = 'eager';
            const details = document.createElement('div');
            details.append(book.querySelector('.iro-book-label').cloneNode(true));
            details.append(book.querySelector('[data-iro-description]').cloneNode(true));
            focus.replaceChildren(cover, details);
        }

        function select(index, moveFocus = false) {
            const layout = root.dataset.layout;
            const horizontal = layout === 'horizontal';
            const vertical = layout === 'vertical';
            const wrap = horizontal && books.length >= 7;
            selected = wrap ? (index + books.length) % books.length : Math.max(0, Math.min(index, books.length - 1));

            books.forEach((book, i) => {
                let offset = i - selected;
                if (wrap && Math.abs(offset) > books.length / 2) {
                    offset -= Math.sign(offset) * books.length;
                }
                const distance = Math.abs(offset);
                const outside = horizontal && distance > 4;
                const active = i === selected;
                book.toggleAttribute('data-iro-selected', active);
                book.toggleAttribute('data-iro-outside', outside);
                if (outside) book.setAttribute('aria-hidden', 'true');
                else book.removeAttribute('aria-hidden');
                book.style.setProperty('--iro-offset', String(offset));
                book.style.setProperty('--iro-stack', String(10 - Math.min(9, distance)));
                book.style.setProperty('--iro-tilt', `${-Math.sign(offset) * 42}deg`);
                book.style.setProperty('--iro-scale', String(Math.max(0.67, 1 - distance * 0.07)));
                links[i].tabIndex = outside ? -1 : 0;
                if (active && layout !== 'grid') links[i].setAttribute('aria-current', 'true');
                else links[i].removeAttribute('aria-current');
                if (vertical) book.querySelector('[data-iro-details]').open = active;
            });

            controls.hidden = !horizontal;
            focus.hidden = layout === 'grid';
            if (horizontal || vertical) showDetail(books[selected]);
            position.textContent = `${selected + 1} / ${books.length}`;
            buttons[0].setAttribute('aria-disabled', String(!wrap && selected === 0));
            buttons[1].setAttribute('aria-disabled', String(!wrap && selected === books.length - 1));
            if (vertical && desktop.matches) {
                const viewport = track.getBoundingClientRect();
                const item = books[selected].getBoundingClientRect();
                if (item.top < viewport.top) track.scrollTop -= viewport.top - item.top;
                if (item.bottom > viewport.bottom) track.scrollTop += item.bottom - viewport.bottom;
            }
            if (moveFocus) links[selected].focus({preventScroll: horizontal || desktop.matches});
        }

        function setLayout(link) {
            const layout = link.dataset.iroLayout;
            root.dataset.layout = layout;
            layoutLinks.forEach(item => {
                if (item === link) item.setAttribute('aria-current', 'true');
                else item.removeAttribute('aria-current');
            });
            for (const filter of root.querySelectorAll('.iro-bookshelf-filters a, .iro-bookshelf-pagination a')) {
                const url = new URL(filter.href);
                url.searchParams.set('bookshelf_view', layout);
                filter.href = url.href;
            }
            window.history.replaceState(window.history.state, '', link.href);
            select(selected);
        }

        root.addEventListener('click', event => {
            const control = event.target.closest('[data-iro-layout], [data-iro-step], [data-iro-select]');
            if (!control || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (control.hasAttribute('data-iro-layout')) {
                setLayout(control);
            } else if (control.hasAttribute('data-iro-step')) {
                if (control.getAttribute('aria-disabled') !== 'true') select(selected + Number(control.dataset.iroStep));
            } else if (Date.now() - swiped > 350) {
                const index = links.indexOf(control);
                if (root.dataset.layout === 'grid') {
                    const details = books[index].querySelector('[data-iro-details]');
                    details.open = !details.open;
                } else {
                    select(index);
                }
            }
        });

        root.addEventListener('keydown', event => {
            if (!event.target.matches('[data-iro-select], [data-iro-step]')) return;
            const axis = root.dataset.layout === 'horizontal' ? ['ArrowLeft', 'ArrowRight'] : ['ArrowUp', 'ArrowDown'];
            const direction = axis.indexOf(event.key);
            if (root.dataset.layout === 'grid' || direction === -1) return;
            event.preventDefault();
            const index = links.indexOf(event.target);
            select((index < 0 ? selected : index) + (direction ? 1 : -1), true);
        });

        track.addEventListener('pointerdown', event => {
            start = root.dataset.layout === 'horizontal' && event.pointerType === 'touch' ? [event.clientX, event.clientY] : null;
        });
        track.addEventListener('pointercancel', () => { start = null; });
        track.addEventListener('pointerup', event => {
            if (!start) return;
            const dx = event.clientX - start[0];
            const dy = event.clientY - start[1];
            start = null;
            if (Math.abs(dx) < 35 || Math.abs(dx) < Math.abs(dy)) return;
            swiped = Date.now();
            select(selected + (dx < 0 ? 1 : -1));
        });
        root.addEventListener('error', event => {
            if (event.target.matches?.('.iro-book-jacket img')) event.target.remove();
        }, true);
        for (const image of track.querySelectorAll('.iro-book-jacket img')) {
            if (image.complete && !image.naturalWidth) image.remove();
        }

        root.classList.add('is-enhanced');
        select(selected);
    }

    document.addEventListener('pjax:complete', init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
})();
