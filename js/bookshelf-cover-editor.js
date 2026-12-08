(() => {
    'use strict';

    const editor = document.querySelector('[data-iro-cover-editor]');
    if (!editor) return;

    const provider = editor.querySelector('[name="iro_cover_provider"]');
    const attachment = editor.querySelector('[name="iro_cover_attachment"]');
    const status = editor.querySelector('[data-iro-cover-status]');
    const preview = editor.querySelector('[data-iro-cover-preview]');
    const candidates = editor.querySelector('[data-iro-cover-candidates]');
    const find = editor.querySelector('[data-iro-cover-find]');
    let media;

    function markChoice() {
        for (const option of candidates.querySelectorAll('[data-iro-cover-option]')) {
            option.setAttribute('aria-pressed', String(option.dataset.iroCoverOption === provider.value));
        }
    }

    function choose(value, image, id = '') {
        provider.value = value;
        attachment.value = id;
        preview.hidden = !image;
        if (image) preview.src = image;
        status.textContent = editor.dataset.save;
        markChoice();
    }

    editor.addEventListener('click', event => {
        const option = event.target.closest('[data-iro-cover-option]');
        if (option) choose(option.dataset.iroCoverOption, option.querySelector('img').src);
    });
    editor.querySelector('[data-iro-cover-auto]').addEventListener('click', () => {
        const image = candidates.querySelector('img');
        choose('auto', image?.src);
    });
    document.querySelector('#iro-book-cover').addEventListener('change', event => {
        const url = event.target.value.trim();
        if (/^https:\/\//i.test(url)) choose('local', url);
        else if (provider.value === 'local') choose('auto', candidates.querySelector('img')?.src);
    });
    editor.querySelector('[data-iro-cover-media]').addEventListener('click', () => {
        if (!media) {
            media = wp.media({title: editor.dataset.media, library: {type: 'image'}, multiple: false});
            media.on('select', () => {
                const image = media.state().get('selection').first().toJSON();
                choose('media', image.sizes?.thumbnail?.url || image.url, image.id);
            });
        }
        media.open();
    });
    find.addEventListener('click', async () => {
        find.disabled = true;
        status.textContent = '';
        const body = new URLSearchParams({
            action: 'iro_bookshelf_covers',
            _ajax_nonce: editor.dataset.nonce,
            book: editor.dataset.book,
            isbn: document.querySelector('#iro-book-isbn').value,
        });
        try {
            const response = await fetch(ajaxurl, {method: 'POST', body});
            const result = await response.json();
            if (!result.success) {
                status.textContent = result.data || editor.dataset.error;
                return;
            }
            candidates.innerHTML = result.data.html;
            status.textContent = result.data.message;
            markChoice();
        } catch {
            status.textContent = editor.dataset.error;
        } finally {
            find.disabled = false;
        }
    });
    markChoice();
})();
