<?php
/** Administration for books, lists, connections and page settings. */

namespace Sakura\Bookshelf;

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', __NAMESPACE__ . '\\admin_menu');
add_action('admin_head', __NAMESPACE__ . '\\settings_frame_styles');
add_action('add_meta_boxes', __NAMESPACE__ . '\\boxes');
add_action('save_post_' . BOOK, __NAMESPACE__ . '\\save_book');
add_action('save_post_' . SHELF, __NAMESPACE__ . '\\save_shelf');
add_action('save_post_page', __NAMESPACE__ . '\\save_page');
add_action('admin_post_iro_bookshelf_settings', __NAMESPACE__ . '\\save_settings');
add_action('admin_post_iro_bookshelf_sync', __NAMESPACE__ . '\\manual_sync');
add_action('admin_post_iro_bookshelf_export', __NAMESPACE__ . '\\export_library');
add_action('admin_notices', __NAMESPACE__ . '\\edit_notice');
add_action('admin_enqueue_scripts', __NAMESPACE__ . '\\cover_editor_assets');
add_action('wp_ajax_iro_bookshelf_covers', __NAMESPACE__ . '\\find_book_covers');

function cover_editor_assets(): void {
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'post' || $screen->post_type !== BOOK || !current_user_can('manage_options')) {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script('iro-bookshelf-cover-editor', get_template_directory_uri() . '/js/bookshelf-cover-editor.js',
        array('media-editor'), filemtime(get_template_directory() . '/js/bookshelf-cover-editor.js'), true);
}

function cover_labels(): array {
    return array(
        'media' => __('媒体库', 'sakurairo'), 'local' => __('手工封面地址', 'sakurairo'),
        'neodb' => 'NeoDB', 'openlibrary' => 'Open Library', 'google' => 'Google Books',
    );
}

function cover_candidates(int $id): void {
    $covers = array_intersect_key(book_covers($id), array_flip(array('neodb', 'openlibrary', 'google')));
    if (!$covers) {
        echo '<p>' . esc_html__('暂无同版候选封面。', 'sakurairo') . '</p>';
        return;
    }
    $labels = cover_labels();
    foreach ($covers as $provider => $url) {
        ?>
        <button type="button" class="button" data-iro-cover-option="<?php echo esc_attr($provider); ?>" aria-pressed="false"
            style="display:inline-grid;height:auto;gap:.25rem;margin:.25rem;padding:.35rem;justify-items:center">
            <img src="<?php echo esc_url($url); ?>" width="70" height="105" style="object-fit:contain" alt="" referrerpolicy="no-referrer">
            <?php echo esc_html($labels[$provider]); ?>
        </button>
        <?php
    }
}

function find_book_covers(): void {
    $id = isset($_POST['book']) ? absint($_POST['book']) : 0;
    if (!current_user_can('manage_options') || !current_user_can('edit_post', $id) || get_post_type($id) !== BOOK) {
        wp_send_json_error(null, 403);
    }
    check_ajax_referer('iro_bookshelf_covers_' . $id);
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    if (!$isbn || isbn13(field('isbn')) !== $isbn) {
        wp_send_json_error(__('请先保存这本书的 ISBN。', 'sakurairo'), 400);
    }
    $result = false;
    $ran = with_lock(static function () use ($id, $isbn, &$result) {
        if (get_post_meta($id, '_iro_shelf_isbn', true) !== $isbn) {
            return;
        }
        $result = refresh_cover_candidates($id, $isbn, true, true);
    });
    if (!$ran) {
        wp_send_json_error(__('书库正在同步，请稍后再查。', 'sakurairo'), 409);
    }
    ob_start();
    cover_candidates($id);
    wp_send_json_success(array('html' => ob_get_clean(), 'message' => $result ? '' : __('暂时无法刷新 Open Library，以下为目前可用的封面。', 'sakurairo')));
}

function admin_menu(): void {
    add_submenu_page(null, __('书架设置', 'sakurairo'), __('书架设置', 'sakurairo'), 'manage_options', 'iro-bookshelf', __NAMESPACE__ . '\\settings_page');
}

function settings_frame_styles(): void {
    if (isset($_GET['page'], $_GET['iframe']) && $_GET['page'] === 'iro-bookshelf' && $_GET['iframe'] === '1') {
        echo '<style>#adminmenumain,#wpadminbar,#wpfooter{display:none}html.wp-toolbar{padding-top:0}#wpcontent,#wpfooter{margin-left:0}#wpcontent{padding-left:0}.wrap{margin:0 20px 20px 0}</style>';
    }
}

function boxes(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    add_meta_box('iro-bookshelf-book', __('图书资料与书单', 'sakurairo'), __NAMESPACE__ . '\\book_box', BOOK);
    add_meta_box('iro-bookshelf-list', __('书单来源', 'sakurairo'), __NAMESPACE__ . '\\shelf_box', SHELF);
    add_meta_box('iro-bookshelf-page', __('书架模板设置', 'sakurairo'), __NAMESPACE__ . '\\page_box', 'page', 'side');
}

function field(string $key): string {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
}

function can_save(int $id, string $action): bool {
    return current_user_can('manage_options') && !wp_is_post_autosave($id) && !wp_is_post_revision($id)
        && wp_verify_nonce(field('iro_bookshelf_nonce'), $action);
}

function set_notice(string $message): void {
    set_transient('iro_bookshelf_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS);
}

function edit_notice(): void {
    $key = 'iro_bookshelf_notice_' . get_current_user_id();
    $notice = get_transient($key);
    if ($notice) {
        delete_transient($key);
        echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($notice) . '</p></div>';
    }
}

function book_box(\WP_Post $post): void {
    wp_nonce_field('iro_bookshelf_book', 'iro_bookshelf_nonce');
    $id = $post->ID;
    $local = meta($id, 'local');
    $upstream = array_replace(meta($id, 'openlibrary'), meta($id, 'upstream'));
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    $view = book_view($id);
    $labels = cover_labels();
    $choice = meta($id, 'cover_choice');
    $provider = ($choice['isbn'] ?? null) === $isbn ? ($choice['provider'] ?? '') : '';
    $error = get_post_meta($id, '_iro_shelf_lookup_error', true);
    if ($error) {
        echo '<p><strong>' . esc_html($error) . '</strong></p>';
    }
    ?>
    <p><?php esc_html_e('留空时使用来源资料。可使用特色图片或手工封面地址。只有公开书单中的已发布图书会出现在书架页面。', 'sakurairo'); ?></p>
    <table class="form-table" role="presentation">
        <tr><th><?php esc_html_e('更换封面', 'sakurairo'); ?></th><td data-iro-cover-editor data-book="<?php echo (int) $id; ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('iro_bookshelf_covers_' . $id)); ?>"
            data-media="<?php echo esc_attr($labels['media']); ?>"
            data-save="<?php esc_attr_e('更新图书后生效。', 'sakurairo'); ?>"
            data-error="<?php esc_attr_e('无法查找封面，请稍后再试。', 'sakurairo'); ?>">
            <div style="display:flex;flex-wrap:wrap;align-items:start;gap:.4rem 1.25rem">
                <div>
                    <p><?php esc_html_e('当前封面', 'sakurairo'); ?><?php if ($view['cover_source']) : ?> · <?php echo esc_html($labels[$view['cover_source']]); ?><?php endif; ?></p>
                    <img data-iro-cover-preview <?php if ($view['cover']) : ?>src="<?php echo esc_url($view['cover']); ?>"<?php else : ?>hidden<?php endif; ?>
                        alt="" width="85" height="125" style="object-fit:contain" referrerpolicy="no-referrer">
                </div>
                <div>
                    <p><?php esc_html_e('同版候选封面', 'sakurairo'); ?></p>
                    <div data-iro-cover-candidates><?php cover_candidates($id); ?></div>
                </div>
            </div>
            <input type="hidden" name="iro_cover_provider" value="<?php echo esc_attr($provider); ?>">
            <input type="hidden" name="iro_cover_attachment" value="">
            <p>
                <button type="button" class="button" data-iro-cover-media><?php esc_html_e('从媒体库选择', 'sakurairo'); ?></button>
                <button type="button" class="button" data-iro-cover-find><?php esc_html_e('按 ISBN 查找封面', 'sakurairo'); ?></button>
                <button type="button" class="button" data-iro-cover-auto><?php esc_html_e('恢复自动封面', 'sakurairo'); ?></button>
            </p>
            <p role="status" data-iro-cover-status></p>
        </td></tr>
        <?php foreach (array(
            'author' => __('作者', 'sakurairo'),
            'translator' => __('译者', 'sakurairo'),
            'publisher' => __('出版社', 'sakurairo'),
            'year' => __('出版年份', 'sakurairo'),
            'language' => __('语言', 'sakurairo'),
            'cover' => __('封面 HTTPS 地址', 'sakurairo'),
        ) as $name => $label) : ?>
            <tr><th><label for="iro-book-<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label></th><td>
                <input class="regular-text" id="iro-book-<?php echo esc_attr($name); ?>" name="iro_book_<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($local[$name] ?? ''); ?>" placeholder="<?php echo esc_attr($upstream[$name] ?? ''); ?>">
            </td></tr>
        <?php endforeach; ?>
        <tr><th><label for="iro-book-isbn">ISBN</label></th><td>
            <input id="iro-book-isbn" class="regular-text" name="iro_book_isbn" value="<?php echo esc_attr($isbn); ?>">
            <a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(add_query_arg('q', $post->post_title, 'https://openlibrary.org/search')); ?>"><?php esc_html_e('查找候选版本', 'sakurairo'); ?></a>
            <p class="description"><?php esc_html_e('核对版本后填写 ISBN，后台会尝试补齐缺失的封面和出版资料。', 'sakurairo'); ?></p>
        </td></tr>
        <tr><th><label for="iro-book-description"><?php esc_html_e('简介', 'sakurairo'); ?></label></th><td>
            <textarea id="iro-book-description" class="large-text" rows="4" name="iro_book_description" placeholder="<?php echo esc_attr(wp_trim_words($upstream['description'] ?? '', 25)); ?>"><?php echo esc_textarea($local['description'] ?? ''); ?></textarea>
        </td></tr>
        <tr><th><label for="iro-book-status"><?php esc_html_e('阅读状态', 'sakurairo'); ?></label></th><td>
            <select id="iro-book-status" name="iro_book_status">
                <option value=""><?php esc_html_e('跟随书单', 'sakurairo'); ?></option>
                <?php foreach (status_labels() as $value => $label) : ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($local['status'] ?? '', $value); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        </td></tr>
        <tr><th><label for="iro-book-pages-read"><?php esc_html_e('阅读进度', 'sakurairo'); ?></label></th><td>
            <label><?php esc_html_e('已读页数', 'sakurairo'); ?> <input type="number" min="0" step="1" class="small-text" id="iro-book-pages-read" name="iro_book_pages_read" value="<?php echo esc_attr($local['pages_read'] ?? ''); ?>"></label>
            <label><?php esc_html_e('总页数', 'sakurairo'); ?> <input type="number" min="0" step="1" class="small-text" name="iro_book_pages_total" value="<?php echo esc_attr($local['pages_total'] ?? ''); ?>"></label>
            <label><?php esc_html_e('百分比（%）', 'sakurairo'); ?> <input type="number" min="0" max="100" step="1" class="small-text" name="iro_book_progress" value="<?php echo esc_attr($local['progress'] ?? ''); ?>"></label>
            <p class="description"><?php esc_html_e('留空时按页数计算。', 'sakurairo'); ?></p>
        </td></tr>
        <tr><th><label for="iro-book-finished"><?php esc_html_e('读完日期', 'sakurairo'); ?></label></th><td>
            <input type="date" id="iro-book-finished" name="iro_book_finished" value="<?php echo esc_attr($local['finished'] ?? ''); ?>">
            <p class="description"><?php esc_html_e('用于年度统计，留空时使用 NeoDB 标记时间。', 'sakurairo'); ?></p>
        </td></tr>
        <tr><th><label for="iro-book-work"><?php esc_html_e('作品分组（多版本）', 'sakurairo'); ?></label></th><td>
            <input id="iro-book-work" class="regular-text" name="iro_book_work" value="<?php echo esc_attr($local['work'] ?? ''); ?>">
            <p class="description"><?php esc_html_e('同一作品的不同译本或出版社版本填相同名称，详情页会互相列出。', 'sakurairo'); ?></p>
        </td></tr>
        <tr><th><label for="iro-book-rating"><?php esc_html_e('博主评分', 'sakurairo'); ?></label></th><td>
            <select id="iro-book-rating" name="iro_book_rating">
                <option value="0"><?php esc_html_e('未评分', 'sakurairo'); ?></option>
                <?php for ($rating = 1; $rating <= 5; $rating++) : ?>
                    <option value="<?php echo (int) $rating; ?>" <?php selected($local['rating'] ?? 0, $rating); ?>><?php echo esc_html($rating . ' / 5'); ?></option>
                <?php endfor; ?>
            </select>
            <label><input type="checkbox" name="iro_book_show_rating" value="1" <?php checked(!empty($local['show_rating'])); ?>> <?php esc_html_e('公开显示评分', 'sakurairo'); ?></label>
        </td></tr>
        <tr><th><label for="iro-book-articles"><?php esc_html_e('关联文章', 'sakurairo'); ?></label></th><td>
            <input id="iro-book-articles" class="regular-text" name="iro_book_articles" value="<?php echo esc_attr(implode(', ', $local['articles'] ?? array())); ?>">
            <p class="description"><?php esc_html_e('填写文章 ID，多个 ID 用逗号分隔。书架只显示已发布且无密码保护的文章。', 'sakurairo'); ?></p>
        </td></tr>
        <tr><th><?php esc_html_e('展示', 'sakurairo'); ?></th><td>
            <label><input type="checkbox" name="iro_book_featured" value="1" <?php checked(featured($id)); ?>> <?php esc_html_e('精选置顶', 'sakurairo'); ?></label>
        </td></tr>
        <tr><th><?php esc_html_e('书单', 'sakurairo'); ?></th><td>
            <?php $lists = shelves(array('publish', 'draft', 'private')); ?>
            <?php foreach ($lists as $shelf) : ?>
                <?php $contains = in_array($id, shelf_ids($shelf->ID), true); ?>
                <?php $mirrored = (meta($shelf->ID, 'source')['mode'] ?? '') === 'upstream'; ?>
                <?php if ($contains && !$mirrored) : ?><input type="hidden" name="iro_shelf_before[]" value="<?php echo (int) $shelf->ID; ?>"><?php endif; ?>
                <label><input type="checkbox" name="iro_shelf_membership[]" value="<?php echo (int) $shelf->ID; ?>" <?php checked($contains); ?> <?php disabled($mirrored); ?>>
                    <?php echo esc_html($shelf->post_title); ?><?php if ($mirrored) : ?> <?php esc_html_e('（跟随 NeoDB）', 'sakurairo'); ?><?php endif; ?>
                </label><br>
            <?php endforeach; ?>
            <a href="<?php echo esc_url(admin_url('post-new.php?post_type=' . SHELF)); ?>"><?php esc_html_e('添加书单', 'sakurairo'); ?></a>
        </td></tr>
    </table>
    <?php
}

function posted_ids(string $key): array {
    return isset($_POST[$key]) && is_array($_POST[$key]) ? array_values(array_unique(array_filter(array_map('absint', $_POST[$key])))) : array();
}

function save_book(int $id): void {
    if (!can_save($id, 'iro_bookshelf_book')) {
        return;
    }
    $changes = static function () use ($id) {
        $local = array();
        foreach (META_FIELDS as $name) {
            $local[$name] = field('iro_book_' . $name);
        }
        $local['description'] = isset($_POST['iro_book_description']) && is_string($_POST['iro_book_description'])
            ? sanitize_textarea_field(wp_unslash($_POST['iro_book_description'])) : '';
        $local['cover'] = public_url($local['cover']);
        $local = array_filter($local, 'strlen');
        $local['rating'] = min(5, absint(field('iro_book_rating')));
        $local['show_rating'] = field('iro_book_show_rating') === '1';
        $local['articles'] = array_slice(array_values(array_unique(array_filter(array_map('absint', preg_split('/[\s,，]+/u', field('iro_book_articles')))))), 0, 50);
        $status = field('iro_book_status');
        if (isset(status_labels()[$status])) {
            $local['status'] = $status;
        }
        $pages_read = absint(field('iro_book_pages_read'));
        if ($pages_read > 0) {
            $local['pages_read'] = $pages_read;
        }
        $pages_total = absint(field('iro_book_pages_total'));
        if ($pages_total > 0) {
            $local['pages_total'] = $pages_total;
        }
        $raw_progress = field('iro_book_progress');
        if ($raw_progress !== '') {
            $local['progress'] = min(100, absint($raw_progress));
        }
        $finished = field('iro_book_finished');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $finished)) {
            $local['finished'] = $finished;
        }
        $work = field('iro_book_work');
        $work_hash = work_key($work);
        if ($work_hash !== '') {
            $local['work'] = $work;
            update_post_meta($id, '_iro_shelf_work', wp_slash($work_hash));
        } else {
            delete_post_meta($id, '_iro_shelf_work');
        }
        put_meta($id, 'local', $local);
        update_post_meta($id, '_iro_shelf_featured', field('iro_book_featured') === '1' ? '1' : '');

        $typed_isbn = field('iro_book_isbn');
        $isbn = isbn13($typed_isbn);
        if (($typed_isbn && !$isbn) || array_diff(lookup_books('isbn', $isbn), array($id))) {
            set_notice(__('ISBN 无效或已被另一条图书记录使用，已保留原书号。', 'sakurairo'));
        } else {
            update_post_meta($id, '_iro_shelf_isbn', $isbn);
            $provider = field('iro_cover_provider');
            $attachment = absint(field('iro_cover_attachment'));
            if ($provider === 'media' && $attachment && wp_attachment_is_image($attachment) && current_user_can('read_post', $attachment)) {
                set_post_thumbnail($id, $attachment);
            }
            $covers = book_covers($id);
            $previous = meta($id, 'cover_choice');
            if ($provider === 'auto' || isset($covers[$provider]) || ($provider && $previous === array('isbn' => $isbn, 'provider' => $provider))) {
                put_meta($id, 'cover_choice', array('isbn' => $isbn, 'provider' => $provider));
            } else {
                delete_post_meta($id, '_iro_shelf_cover_choice');
            }
            queue_lookup($id, true);
            schedule_once(LOOKUP_JOB);
        }

        $before = posted_ids('iro_shelf_before');
        $after = posted_ids('iro_shelf_membership');
        foreach (array_merge(array_diff($before, $after), array_diff($after, $before)) as $shelf_id) {
            if (get_post_type($shelf_id) !== SHELF || (meta($shelf_id, 'source')['mode'] ?? '') === 'upstream') {
                continue;
            }
            $members = meta($shelf_id, 'members');
            $members[$id] = in_array($shelf_id, $after, true) ? 'add' : 'remove';
            put_meta($shelf_id, 'members', $members);
        }
    };
    if (!with_lock($changes)) {
        set_notice(__('书库正在同步。书名已保存，其他书架设置请稍后重新提交。', 'sakurairo'));
    }
}

function shelf_box(\WP_Post $post): void {
    wp_nonce_field('iro_bookshelf_list', 'iro_bookshelf_nonce');
    $source = meta($post->ID, 'source');
    $state = meta($post->ID, 'state');
    $error = get_post_meta($post->ID, '_iro_shelf_error', true);
    ?>
    <p><label for="iro-shelf-source"><?php esc_html_e('书单来源', 'sakurairo'); ?></label>
        <select id="iro-shelf-source" name="iro_shelf_source">
            <option value=""><?php esc_html_e('站内手工书单', 'sakurairo'); ?></option>
            <?php foreach (source_types() as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($source['type'] ?? '', $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p><label for="iro-shelf-collection"><?php esc_html_e('NeoDB 公开收藏单链接或 ID', 'sakurairo'); ?></label><br>
        <input id="iro-shelf-collection" class="regular-text" name="iro_shelf_collection" value="<?php echo esc_attr($source['collection'] ?? ''); ?>">
    </p>
    <p><label for="iro-shelf-mode"><?php esc_html_e('同步优先级', 'sakurairo'); ?></label>
        <select id="iro-shelf-mode" name="iro_shelf_mode">
            <option value="local" <?php selected($source['mode'] ?? '', 'local'); ?>><?php esc_html_e('以本地为主', 'sakurairo'); ?></option>
            <option value="upstream" <?php selected($source['mode'] ?? '', 'upstream'); ?>><?php esc_html_e('以上游为主', 'sakurairo'); ?></option>
        </select>
    </p>
    <p class="description"><?php esc_html_e('以本地为主时，同步会接收新书，并保留你在图书编辑页的增删。以上游为主时，书单成员跟随 NeoDB。发布书单后，访客可在书架页面浏览。', 'sakurairo'); ?></p>
    <p><label><input type="checkbox" name="iro_shelf_show_ratings" value="1" <?php checked(!empty($source['show_ratings'])); ?>> <?php esc_html_e('显示 NeoDB 公开标记里的个人评分', 'sakurairo'); ?></label></p>
    <?php if (!empty($source['type'])) : ?>
        <p><?php echo esc_html(sprintf(__('最近成功同步：%s', 'sakurairo'), !empty($state['updated']) ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $state['updated']) : __('尚未同步', 'sakurairo'))); ?></p>
        <?php if ($error) : ?><p><strong><?php echo esc_html($error); ?></strong></p><?php endif; ?>
        <p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=iro_bookshelf_sync&shelf=' . $post->ID), 'iro_bookshelf_sync_' . $post->ID)); ?>"><?php esc_html_e('立即同步', 'sakurairo'); ?></a></p>
    <?php endif; ?>
    <?php if ($post->post_status === 'publish') : ?>
        <?php $pages = get_posts(array('post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'meta_key' => '_wp_page_template', 'meta_value' => TEMPLATE)); ?>
        <?php foreach ($pages as $page) : ?>
            <p><a href="<?php echo esc_url(add_query_arg('bookshelf', $post->ID, get_permalink($page))); ?>"><?php echo esc_html(sprintf(__('打开公开书单 · %s', 'sakurairo'), $page->post_title)); ?></a></p>
        <?php endforeach; ?>
    <?php endif;
}

function save_shelf(int $id): void {
    if (!can_save($id, 'iro_bookshelf_list')) {
        return;
    }
    $type = field('iro_shelf_source');
    $type = isset(source_types()[$type]) ? $type : '';
    $collection = '';
    if ($type === 'collection') {
        $input = field('iro_shelf_collection');
        $parts = wp_parse_url($input);
        if (is_array($parts) && !empty($parts['host']) && preg_match('~^/(?:api/)?collection/([A-Za-z0-9-]+)(?:/|$)~', $parts['path'] ?? '', $match)) {
            $input = strtolower($parts['host']) === wp_parse_url(neodb_origin(), PHP_URL_HOST) ? $match[1] : '';
        }
        $collection = uuid($input);
        if (!$collection) {
            set_notice(__('请填写同一 NeoDB 实例上的公开收藏单链接或 ID。原来源已保留。', 'sakurairo'));
            return;
        }
    }
    $mode = $type && field('iro_shelf_mode') === 'upstream' ? 'upstream' : 'local';
    $source = array('type' => $type, 'mode' => $mode, 'collection' => $collection, 'show_ratings' => (bool) $type && field('iro_shelf_show_ratings') === '1');
    $previous = meta($id, 'source');
    put_meta($id, 'source', $source);
    if ($type && source_id($previous) !== source_id($source) && neodb_token()) {
        schedule_once(SYNC_JOB, array($id));
    }
}

function page_box(\WP_Post $post): void {
    wp_nonce_field('iro_bookshelf_page', 'iro_bookshelf_nonce');
    $settings = meta($post->ID, 'page');
    $show_stats = !isset($settings['stats']) || !empty($settings['stats']);
    ?>
    <p><?php esc_html_e('页面选用「书架模板」后，这些设置生效。', 'sakurairo'); ?></p>
    <p><label for="iro-shelf-page-list"><?php esc_html_e('默认书单', 'sakurairo'); ?></label><br>
        <select id="iro-shelf-page-list" name="iro_shelf_page_list">
            <option value="0"><?php esc_html_e('所有公开书单', 'sakurairo'); ?></option>
            <?php foreach (shelves() as $shelf) : ?>
                <option value="<?php echo (int) $shelf->ID; ?>" <?php selected($settings['shelf'] ?? 0, $shelf->ID); ?>><?php echo esc_html($shelf->post_title); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p><label><input type="checkbox" name="iro_shelf_page_stats" value="1" <?php checked($show_stats); ?>> <?php esc_html_e('显示年度阅读统计', 'sakurairo'); ?></label></p>
    <?php
}

function save_page(int $id): void {
    if (can_save($id, 'iro_bookshelf_page') && (get_page_template_slug($id) === TEMPLATE || field('page_template') === TEMPLATE)) {
        $existing = meta($id, 'page');
        put_meta($id, 'page', array(
            'shelf' => absint(field('iro_shelf_page_list')),
            'layout' => $existing['layout'] ?? 'grid',
            'stats' => field('iro_shelf_page_stats') === '1',
        ));
    }
}

function settings_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('书架设置', 'sakurairo'); ?></h1>
        <p><?php esc_html_e('首版通过 NeoDB 自动同步。豆瓣的接口和访问限制使主题无法直接自动导入豆瓣书单。建议先导出自己的豆瓣读书记录，迁移到开源的 NeoDB 后再连接主题。', 'sakurairo'); ?>
            <a href="https://about.neodb.social/doc/howto/#导入旧数据" target="_blank" rel="noopener noreferrer"><?php esc_html_e('NeoDB 迁移指南', 'sakurairo'); ?></a>
        </p>
        <p><?php esc_html_e('连接后，在「图书 → 书单」添加来源并同步。确认内容后发布书单，再创建使用「书架模板」的页面。主题只同步公开标记与公开收藏单。', 'sakurairo'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="iro_bookshelf_settings">
            <?php wp_nonce_field('iro_bookshelf_settings'); ?>
            <table class="form-table" role="presentation">
                <tr><th><label for="iro-bookshelf-layout"><?php esc_html_e('书架布局', 'sakurairo'); ?></label></th><td>
                    <select id="iro-bookshelf-layout" name="iro_bookshelf_layout">
                        <option value="grid" <?php selected(settings()['layout'] ?? '', 'grid'); ?>><?php esc_html_e('平铺', 'sakurairo'); ?></option>
                        <option value="horizontal" <?php selected(settings()['layout'] ?? '', 'horizontal'); ?>><?php esc_html_e('立体书架（横向封面流）', 'sakurairo'); ?></option>
                        <option value="vertical" <?php selected(settings()['layout'] ?? '', 'vertical'); ?>><?php esc_html_e('双栏浏览（纵向）', 'sakurairo'); ?></option>
                    </select>
                </td></tr>
                <tr><th><label for="iro-neodb-origin"><?php esc_html_e('NeoDB 实例', 'sakurairo'); ?></label></th><td>
                    <input type="url" required class="regular-text" id="iro-neodb-origin" name="iro_neodb_origin" value="<?php echo esc_attr(neodb_origin()); ?>" placeholder="https://neodb.social">
                </td></tr>
                <tr><th><label for="iro-neodb-token"><?php esc_html_e('NeoDB 访问令牌', 'sakurairo'); ?></label></th><td>
                    <input type="password" autocomplete="new-password" class="regular-text" id="iro-neodb-token" name="iro_neodb_token" placeholder="<?php echo esc_attr(neodb_token() ? __('已配置，留空保留', 'sakurairo') : ''); ?>" <?php disabled(defined('IRO_BOOKSHELF_NEODB_TOKEN')); ?>>
                    <p class="description"><a href="<?php echo esc_url(neodb_origin() . '/developer/'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('在 NeoDB 开发者控制台获取令牌', 'sakurairo'); ?></a> <?php esc_html_e('。令牌仅用于 WordPress 服务端读取。更换实例时需要提供该实例的令牌。', 'sakurairo'); ?></p>
                    <?php if (!defined('IRO_BOOKSHELF_NEODB_TOKEN') && neodb_token()) : ?><label><input type="checkbox" name="iro_neodb_forget" value="1"> <?php esc_html_e('清除已保存的令牌', 'sakurairo'); ?></label><?php endif; ?>
                </td></tr>
                <tr><th><label for="iro-google-books-key"><?php esc_html_e('Google Books API 密钥', 'sakurairo'); ?></label></th><td>
                    <input type="password" autocomplete="new-password" class="regular-text" id="iro-google-books-key" name="iro_google_key" placeholder="<?php echo esc_attr(google_key() ? __('已配置，留空保留', 'sakurairo') : ''); ?>" <?php disabled(defined('IRO_BOOKSHELF_GOOGLE_KEY')); ?>>
                    <p class="description"><?php esc_html_e('可选。Open Library 缺少同版本封面时，尝试从 Google Books 获取允许缓存的展示结果。', 'sakurairo'); ?></p>
                    <?php if (!defined('IRO_BOOKSHELF_GOOGLE_KEY') && google_key()) : ?><label><input type="checkbox" name="iro_google_forget" value="1"> <?php esc_html_e('清除已保存的密钥', 'sakurairo'); ?></label><?php endif; ?>
                </td></tr>
            </table>
            <?php $current = settings(); ?>
            <h2><?php esc_html_e('书籍信息源', 'sakurairo'); ?></h2>
            <p class="description"><?php esc_html_e('书单来源决定哪些书在书单里；书籍信息源只负责按 ISBN 补全封面和出版资料，两者可以分开。', 'sakurairo'); ?></p>
            <table class="form-table" role="presentation">
                <tr><th><label for="iro-cover-priority"><?php esc_html_e('封面来源优先级', 'sakurairo'); ?></label></th><td>
                    <select id="iro-cover-priority" name="iro_cover_priority">
                        <option value="list" <?php selected($current['cover_priority'] ?? 'list', 'list'); ?>><?php esc_html_e('书单来源封面优先', 'sakurairo'); ?></option>
                        <option value="isbn" <?php selected($current['cover_priority'] ?? 'list', 'isbn'); ?>><?php esc_html_e('ISBN 资料库封面优先（适合来源给商品照）', 'sakurairo'); ?></option>
                    </select>
                </td></tr>
                <tr><th><label for="iro-metadata-priority"><?php esc_html_e('出版资料优先级', 'sakurairo'); ?></label></th><td>
                    <select id="iro-metadata-priority" name="iro_metadata_priority">
                        <option value="list" <?php selected($current['metadata_priority'] ?? 'list', 'list'); ?>><?php esc_html_e('书单来源资料优先', 'sakurairo'); ?></option>
                        <option value="isbn" <?php selected($current['metadata_priority'] ?? 'list', 'isbn'); ?>><?php esc_html_e('ISBN 资料库优先', 'sakurairo'); ?></option>
                    </select>
                </td></tr>
                <tr><th><?php esc_html_e('Open Library', 'sakurairo'); ?></th><td>
                    <label><input type="checkbox" name="iro_openlibrary" value="1" <?php checked($current['openlibrary'] ?? true); ?>> <?php esc_html_e('启用 Open Library 按 ISBN 补全', 'sakurairo'); ?></label>
                </td></tr>
                <tr><th><label for="iro-sync-interval"><?php esc_html_e('自动同步频率', 'sakurairo'); ?></label></th><td>
                    <select id="iro-sync-interval" name="iro_sync_interval">
                        <option value="twicedaily" <?php selected($current['interval'] ?? 'daily', 'twicedaily'); ?>><?php esc_html_e('每天两次', 'sakurairo'); ?></option>
                        <option value="daily" <?php selected($current['interval'] ?? 'daily', 'daily'); ?>><?php esc_html_e('每天', 'sakurairo'); ?></option>
                        <option value="weekly" <?php selected($current['interval'] ?? 'daily', 'weekly'); ?>><?php esc_html_e('每周', 'sakurairo'); ?></option>
                    </select>
                </td></tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=iro_bookshelf_export'), 'iro_bookshelf_export')); ?>"><?php esc_html_e('导出书架 JSON', 'sakurairo'); ?></a></p>
    </div>
    <?php
}

function admin_guard(string $action): void {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('你没有管理书架的权限。', 'sakurairo'), '', array('response' => 403));
    }
    check_admin_referer($action);
}

function save_settings(): void {
    admin_guard('iro_bookshelf_settings');
    $origin = provider_origin(field('iro_neodb_origin'));
    $token = field('iro_neodb_token');
    if (!$origin || ($token && !preg_match('/^[A-Za-z0-9._~+\/=\x2d]+$/D', $token)) || ($origin !== neodb_origin() && defined('IRO_BOOKSHELF_NEODB_TOKEN'))) {
        set_notice(__('请检查公开的 HTTPS 实例地址和访问令牌。使用 wp-config.php 令牌时，先确认它与新实例匹配。', 'sakurairo'));
    } else {
        $old = settings();
        $old_interval = sync_interval();
        $changed = $origin !== neodb_origin();
        $interval = field('iro_sync_interval');
        $layout = field('iro_bookshelf_layout');
        $credentials = array(
            'layout' => in_array($layout, LAYOUTS, true) ? $layout : 'grid',
            'origin' => $origin,
            'token' => field('iro_neodb_forget') ? '' : ($token ?: (!$changed ? ($old['token'] ?? '') : '')),
            'google_key' => field('iro_google_forget') ? '' : (field('iro_google_key') ?: ($old['google_key'] ?? '')),
            'cover_priority' => field('iro_cover_priority') === 'isbn' ? 'isbn' : 'list',
            'metadata_priority' => field('iro_metadata_priority') === 'isbn' ? 'isbn' : 'list',
            'openlibrary' => field('iro_openlibrary') === '1',
            'interval' => in_array($interval, array('twicedaily', 'daily', 'weekly'), true) ? $interval : 'daily',
        );
        update_option(SETTINGS, $credentials, false);
        if ($old_interval !== $credentials['interval']) {
            wp_clear_scheduled_hook(DAILY_JOB);
        }
        if (neodb_token()) {
            ensure_schedule();
            daily_sync();
        } else {
            wp_unschedule_hook(SYNC_JOB);
            if (!get_option('iro_bookshelf_has_catalog')) {
                wp_unschedule_hook(DAILY_JOB);
            } else {
                ensure_schedule();
            }
        }
        set_notice(__('书架设置已保存。', 'sakurairo'));
    }
    wp_safe_redirect(admin_url('admin.php?page=iro-bookshelf&iframe=1'));
    exit;
}

function manual_sync(): void {
    $id = isset($_GET['shelf']) ? absint($_GET['shelf']) : 0;
    admin_guard('iro_bookshelf_sync_' . $id);
    if (get_post_type($id) !== SHELF || empty(meta($id, 'source')['type'])) {
        wp_die(esc_html__('找不到此书单来源。', 'sakurairo'), '', array('response' => 404));
    }
    wp_clear_scheduled_hook(SYNC_JOB, array($id));
    sync_page($id);
    $error = get_post_meta($id, '_iro_shelf_error', true);
    set_notice($error ?: (wp_next_scheduled(SYNC_JOB, array($id)) ? __('同步正在后台继续。', 'sakurairo') : __('书单同步完成。', 'sakurairo')));
    wp_safe_redirect(get_edit_post_link($id, 'raw'));
    exit;
}

function export_library(): void {
    admin_guard('iro_bookshelf_export');
    $books = get_posts(array('post_type' => BOOK, 'post_status' => array('publish', 'draft', 'private'), 'numberposts' => -1));
    $output = array('version' => 1, 'books' => array(), 'lists' => array());
    foreach ($books as $book) {
        $output['books'][] = array('id' => $book->ID, 'title' => $book->post_title, 'visibility' => $book->post_status,
            'isbn' => get_post_meta($book->ID, '_iro_shelf_isbn', true), 'featured' => featured($book->ID),
            'cover_attachment' => get_the_post_thumbnail_url($book->ID, 'full') ?: '',
            'local' => meta($book->ID, 'local'), 'neodb' => meta($book->ID, 'upstream'), 'openlibrary' => meta($book->ID, 'openlibrary'),
            'cover_choice' => meta($book->ID, 'cover_choice'));
    }
    foreach (shelves(array('publish', 'draft', 'private')) as $shelf) {
        $output['lists'][] = array('title' => $shelf->post_title, 'slug' => $shelf->post_name, 'visibility' => $shelf->post_status,
            'source' => meta($shelf->ID, 'source'), 'books' => shelf_ids($shelf->ID), 'local_members' => meta($shelf->ID, 'members'),
            'snapshot' => meta($shelf->ID, 'state'));
    }
    nocache_headers();
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="sakurairo-bookshelf.json"');
    echo wp_json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
