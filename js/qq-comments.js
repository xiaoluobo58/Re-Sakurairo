/* The upstream page bundle binds its legacy QQ handler to input#author.
 * Keep the WordPress field name and use a distinct ID in the theme form. */
(() => {
    'use strict';
    const fallback = _iro.qq_fallback_name;
    const number = /^[1-9][0-9]{4,9}$/;
    const bound = new WeakSet();

    function bind(form) {
        const field = name => form.elements.namedItem(name);
        const author = field('author'), email = field('email'), qq = field('new_field_qq');
        if (!author || !email || !qq || bound.has(form)) return;
        bound.add(form);
        if (author.id === 'author' && form.matches('.iro-shuoshuo-form')) {
            author.id = 'iro-shuoshuo-author';
            const label = form.querySelector('label[for="author"]');
            if (label) label.htmlFor = author.id;
        }

        const image = form.querySelector('.comment-user-avatar img, [data-qq-avatar]');
        const original = image?.getAttribute('src');
        const qqIcon = form.querySelector('.qq-check');
        const gravatarIcon = form.querySelector('.gravatar-check');
        let revision = 0;

        async function preview() {
            const address = email.value.trim().toLowerCase();
            if (qqIcon) qqIcon.style.display = qq.value ? 'block' : 'none';
            if (gravatarIcon) gravatarIcon.style.display = !qq.value && address ? 'block' : 'none';
            if (!image) return;
            if (qq.value) {
                image.hidden = false;
                image.src = _iro.qq_avatar_url.replace('{qq}', qq.value);
                return;
            }
            if (!original) {
                image.hidden = true;
                image.removeAttribute('src');
                return;
            }
            image.src = original;
            if (address && window.crypto?.subtle) {
                const bytes = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(address));
                if (qq.value || email.value.trim().toLowerCase() !== address) return;
                const hash = Array.from(new Uint8Array(bytes), b => b.toString(16).padStart(2, '0')).join('');
                image.src = 'https://' + _iro.gravatar_url + '/' + hash + '?s=80&d=mm';
            }
        }

        async function resolve(lookup = true) {
            const id = author.value.trim();
            if (!number.test(id)) return;
            const current = ++revision;
            qq.value = id;
            email.value = id + '@qq.com';
            author.value = fallback;
            preview();
            if (!lookup || !_iro.qq_nickname_enabled) return;
            try {
                const url = new URL(_iro.qq_api_url, document.baseURI);
                url.searchParams.set('qq', id);
                const response = await fetch(url, {headers: {'X-WP-Nonce': _iro.nonce}, cache: 'no-store'});
                if (!response.ok) return;
                const {name} = await response.json();
                if (current === revision && form.isConnected && qq.value === id && author.value === fallback
                    && typeof name === 'string' && name.trim() && !name.includes(id)) {
                    author.value = name.trim();
                }
            } catch {
                // Keep the independent avatar, address and editable fallback name.
            }
        }

        author.addEventListener('blur', () => resolve());
        author.addEventListener('input', () => { revision++; });
        email.addEventListener('input', () => {
            if (qq.value && email.value.trim().toLowerCase() !== qq.value + '@qq.com') {
                revision++;
                qq.value = '';
                preview();
            }
        });
        email.addEventListener('blur', preview);
        // Submit by pressing Enter can skip blur. Run before either AJAX handler reads FormData.
        form.addEventListener('submit', () => {
            resolve(false);
            revision++;
            const remember = field('wp-comment-cookies-consent')?.checked;
            try {
                const values = {
                    user_author: author.value, user_email: email.value, user_url: field('url')?.value,
                    user_qq: qq.value, user_qq_email: qq.value ? email.value : ''
                };
                for (const [key, value] of Object.entries(values)) {
                    if (remember && value) localStorage.setItem(key, value);
                    else localStorage.removeItem(key);
                }
                // Do not restore stale avatar URLs from the old bundle.
                localStorage.removeItem('user_avatar');
                localStorage.removeItem('is_user_qq');
            } catch { /* Storage may be disabled. */ }
        }, true);

        // Restore old saved profiles and WordPress comment cookies without overwriting a draft.
        if (!author.value && !email.value) {
            try {
                author.value = localStorage.getItem('user_author') || '';
                email.value = localStorage.getItem('user_email') || localStorage.getItem('user_qq_email') || '';
                const site = field('url');
                if (site && !site.value) site.value = localStorage.getItem('user_url') || '';
            } catch { /* Storage may be disabled. */ }
        }
        const saved = /^([1-9][0-9]{4,9})@qq\.com$/i.exec(email.value.trim());
        if (saved && !qq.value) {
            let savedQQ;
            try { savedQQ = localStorage.getItem('user_qq'); } catch { /* Optional. */ }
            if (author.value === fallback || author.value === saved[1] || savedQQ === saved[1]) qq.value = saved[1];
        }
        if (qq.value && author.value === qq.value) author.value = fallback;
        preview();
    }

    function init(root) {
        root.querySelectorAll('form#commentform, form.iro-shuoshuo-form').forEach(bind);
    }
    document.addEventListener('pjax:complete', () => init(document));
    document.addEventListener('iro:comment-form', event => init(event.target));
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => init(document));
    } else {
        init(document);
    }
})();
