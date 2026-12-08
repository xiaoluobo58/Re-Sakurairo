<?php
/** WordPress storage and shared view data for the bookshelf template. */

namespace Sakura\Bookshelf;

if (!defined('ABSPATH')) {
    exit;
}

const BOOK = 'iro_shelf_book';
const SHELF = 'iro_shelf_list';
const TEMPLATE = 'user/page-bookshelf.php';
const LAYOUTS = array('grid', 'horizontal', 'vertical');
const META_FIELDS = array('author', 'translator', 'publisher', 'year', 'language', 'cover', 'description');
const PER_PAGE = 24;

function status_labels(): array {
    return array(
        'wishlist' => __('想读', 'sakurairo'),
        'reading' => __('在读', 'sakurairo'),
        'read' => __('已读', 'sakurairo'),
        'dropped' => __('搁置', 'sakurairo'),
    );
}

function source_status_map(): array {
    return array(
        'wishlist' => 'wishlist',
        'progress' => 'reading',
        'complete' => 'read',
        'dropped' => 'dropped',
    );
}

require __DIR__ . '/bookshelf-neodb.php';
if (is_admin()) {
    require __DIR__ . '/bookshelf-admin.php';
}

add_action('init', __NAMESPACE__ . '\\register_content');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_assets', 20);
add_action('switch_theme', __NAMESPACE__ . '\\clear_jobs');

function register_content(): void {
    $types = array(
        BOOK => array(__('图书', 'sakurairo'), __('添加图书', 'sakurairo'), array('title', 'thumbnail')),
        SHELF => array(__('书单', 'sakurairo'), __('添加书单', 'sakurairo'), array('title')),
    );
    foreach ($types as $type => list($label, $add, $supports)) {
        register_post_type($type, array(
            'labels' => array('name' => $label, 'singular_name' => $label, 'add_new_item' => $add, 'menu_name' => $label),
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => $type === BOOK ? true : 'edit.php?post_type=' . BOOK,
            'show_in_rest' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => $supports,
            'menu_icon' => 'dashicons-book-alt',
            'capabilities' => array_fill_keys(array(
                'read', 'edit_posts', 'edit_others_posts',
                'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
                'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
                'edit_published_posts', 'create_posts',
            ), 'manage_options'),
            'map_meta_cap' => true,
        ));
    }
}

function enqueue_assets(): void {
    if (!is_page_template(TEMPLATE) && !iro_opt('poi_pjax', true)) {
        return;
    }
    $dir = get_template_directory();
    $url = get_template_directory_uri();
    wp_enqueue_style('iro-bookshelf', $url . '/css/bookshelf.css', array(), filemtime($dir . '/css/bookshelf.css'));
    wp_enqueue_script('iro-bookshelf', $url . '/js/bookshelf.js', array(), filemtime($dir . '/js/bookshelf.js'), true);
}

function isbn13($value): string {
    $isbn = strtoupper(preg_replace('/[\s-]+/', '', trim((string) $value, " \r\n\t=\"")));
    if (preg_match('/^\d{9}[\dX]$/D', $isbn)) {
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $sum += ($isbn[$i] === 'X' ? 10 : (int) $isbn[$i]) * (10 - $i);
        }
        if ($sum % 11 !== 0) {
            return '';
        }
        $isbn = '978' . substr($isbn, 0, 9);
    } elseif (!preg_match('/^97[89]\d{10}$/D', $isbn)) {
        return '';
    }

    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int) $isbn[$i] * ($i % 2 ? 3 : 1);
    }
    $check = (10 - $sum % 10) % 10;
    return strlen($isbn) === 12 || (int) $isbn[12] === $check ? substr($isbn, 0, 12) . $check : '';
}

function meta(int $id, string $key): array {
    $value = get_post_meta($id, '_iro_shelf_' . $key, true);
    return is_array($value) ? $value : array();
}

function put_meta(int $id, string $key, array $value): void {
    update_post_meta($id, '_iro_shelf_' . $key, wp_slash($value));
}

function lookup_books(string $key, string $value): array {
    if ($value === '') {
        return array();
    }
    return array_map('intval', get_posts(array(
        'post_type' => BOOK, 'post_status' => array('publish', 'draft', 'pending', 'private', 'future', 'trash'),
        'numberposts' => 2, 'fields' => 'ids', 'meta_key' => '_iro_shelf_' . $key, 'meta_value' => $value,
    )));
}

function public_url($url): string {
    return is_string($url) && str_starts_with($url, 'https://') ? esc_url_raw($url, array('https')) : '';
}

function catalog_book(array $book) {
    $identities = lookup_books('identity', $book['identity']);
    $same_isbn = lookup_books('isbn', $book['isbn']);
    $matches = array_values(array_unique(array_merge($identities, $same_isbn)));
    if (count($matches) > 1) {
        return new \WP_Error('bookshelf_book_conflict', sprintf(__('《%s》的来源记录与 ISBN 对应不同的书，请在后台检查。', 'sakurairo'), $book['title']));
    }
    $id = $matches[0] ?? 0;
    if ($id && get_post_status($id) === 'trash') {
        return 0;
    }
    $existing_isbn = $id ? get_post_meta($id, '_iro_shelf_isbn', true) : '';
    if ($existing_isbn && $book['isbn'] && $existing_isbn !== $book['isbn']) {
        return new \WP_Error('bookshelf_isbn_conflict', sprintf(__('《%s》的 NeoDB ISBN 与站内版本不同，请在后台检查。', 'sakurairo'), $book['title']));
    }
    if (!$id) {
        $id = wp_insert_post(array('post_type' => BOOK, 'post_status' => 'publish', 'post_title' => wp_slash($book['title'])), true);
        if (is_wp_error($id)) {
            return $id;
        }
    }
    if (!$identities) {
        add_post_meta($id, '_iro_shelf_identity', $book['identity']);
    }
    if (!$existing_isbn && $book['isbn']) {
        update_post_meta($id, '_iro_shelf_isbn', $book['isbn']);
    }

    $old = meta($id, 'upstream');
    $remote = array_replace($old, array_filter(array_intersect_key($book, array_flip(array_merge(META_FIELDS, array('url', 'instance', 'uuid')))), 'strlen'));
    put_meta($id, 'upstream', $remote);
    return $id;
}

function shelves(array $statuses = array('publish')): array {
    return get_posts(array(
        'post_type' => SHELF, 'post_status' => $statuses, 'numberposts' => -1,
        'orderby' => array('title' => 'ASC', 'ID' => 'ASC'), 'has_password' => false,
    ));
}

function shelf_ids(int $id): array {
    $source = meta($id, 'source');
    $state = meta($id, 'state');
    $local = meta($id, 'members');
    $mode = $source['mode'] ?? '';
    $matches_source = $mode && ($state['source'] ?? '') === source_id($source);
    $remote = $matches_source && empty($state['hidden']) ? ($state[$mode === 'upstream' ? 'current' : 'retained'] ?? array()) : array();
    return array_merge(
        $mode === 'upstream' ? array() : array_map('intval', array_keys(array_filter($local, static fn($add) => $add === 'add'))),
        $mode === 'upstream' ? $remote : array_values(array_filter($remote, static fn($book) => !isset($local[$book])))
    );
}

function shelf_ratings(int $id): array {
    $source = meta($id, 'source');
    $state = meta($id, 'state');
    if (empty($source['show_ratings']) || !empty($state['hidden']) || ($state['source'] ?? '') !== source_id($source)) {
        return array();
    }
    return array_intersect_key($state['ratings'] ?? array(), array_flip(shelf_ids($id)));
}

function shelf_dates(int $id): array {
    $source = meta($id, 'source');
    $state = meta($id, 'state');
    if (!empty($state['hidden']) || ($state['source'] ?? '') !== source_id($source)) {
        return array();
    }
    return array_intersect_key($state['dates'] ?? array(), array_flip(shelf_ids($id)));
}

function shelf_status(array $lists): array {
    $map = source_status_map();
    $statuses = array();
    foreach ($lists as $list) {
        $list_id = is_object($list) ? (int) $list->ID : (int) $list;
        $type = meta($list_id, 'source')['type'] ?? '';
        if (!isset($map[$type])) {
            continue;
        }
        foreach (shelf_ids($list_id) as $book_id) {
            $statuses[(int) $book_id] = $map[$type];
        }
    }
    return $statuses;
}

function work_key(string $s): string {
    $normalized = trim((string) preg_replace('/\s+/u', ' ', $s));
    return $normalized === '' ? '' : mb_substr(mb_strtolower($normalized, 'UTF-8'), 0, 190, 'UTF-8');
}

function parse_finished_timestamp(string $date): int {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return 0;
    }
    $dt = date_create_immutable($date . ' 12:00:00', wp_timezone());
    return $dt ? $dt->getTimestamp() : 0;
}

function featured(int $id): bool {
    return (bool) get_post_meta($id, '_iro_shelf_featured', true);
}

function book_covers(int $id): array {
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    $library = meta($id, 'openlibrary');
    $google = $isbn && google_key() ? get_transient('iro_shelf_gb_' . $isbn) : false;
    $ol_cover = ($library['isbn'] ?? null) === $isbn ? ($library['cover'] ?? '') : '';
    $gb_cover = $google['cover'] ?? '';
    $neodb_cover = meta($id, 'upstream')['cover'] ?? '';
    $covers = array(
        'media' => get_the_post_thumbnail_url($id, 'medium_large'),
        'local' => meta($id, 'local')['cover'] ?? '',
    );
    if ((settings()['cover_priority'] ?? 'list') === 'isbn') {
        $covers += array('openlibrary' => $ol_cover, 'google' => $gb_cover, 'neodb' => $neodb_cover);
    } else {
        $covers += array('neodb' => $neodb_cover, 'openlibrary' => $ol_cover, 'google' => $gb_cover);
    }
    return array_filter($covers);
}

function book_view(int $id, int $source_grade = 0, array $context = array()): array {
    $local = meta($id, 'local');
    $upstream = meta($id, 'upstream');
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    $enrichment = meta($id, 'openlibrary');
    if (($enrichment['isbn'] ?? null) !== $isbn) {
        $enrichment = array();
    }
    if ((settings()['metadata_priority'] ?? 'list') === 'isbn') {
        $enrichment_fields = array_filter(array_intersect_key($enrichment, array_flip(META_FIELDS)), 'strlen');
        $data = array_replace($upstream, $enrichment_fields, $local);
    } else {
        $data = array_replace($enrichment, $upstream, $local);
    }
    $covers = book_covers($id);
    $choice = meta($id, 'cover_choice');
    $provider = ($choice['isbn'] ?? null) === $isbn ? ($choice['provider'] ?? '') : '';
    if ($provider === 'auto') {
        unset($covers['media'], $covers['local']);
    } elseif (isset($covers[$provider])) {
        $covers = array($provider => $covers[$provider]) + $covers;
    }
    $source = key($covers);
    $image = reset($covers);
    $google = $source === 'google' ? get_transient('iro_shelf_gb_' . $isbn) : false;
    $article_ids = array_filter(array_map('absint', $local['articles'] ?? array()));
    $articles = $article_ids ? get_posts(array(
        'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
        'post__in' => $article_ids, 'numberposts' => count($article_ids), 'orderby' => 'post__in',
    )) : array();
    $local_rating = $local['rating'] ?? 0;
    $rating = $local_rating ? (!empty($local['show_rating']) ? $local_rating : 0) : $source_grade / 2;

    $valid_statuses = status_labels();
    $local_status = isset($local['status']) && isset($valid_statuses[$local['status']]) ? $local['status'] : '';
    $ctx_status = isset($context['status']) && isset($valid_statuses[$context['status']]) ? $context['status'] : '';
    $status = $local_status ?: $ctx_status;

    $pages_read = absint($local['pages_read'] ?? 0);
    $pages_total = absint($local['pages_total'] ?? 0);
    if (isset($local['progress']) && $local['progress'] !== '') {
        $progress = min(100, absint($local['progress']));
    } elseif ($pages_total > 0) {
        $progress = min(100, (int) round($pages_read / $pages_total * 100));
    } else {
        $progress = null;
    }

    $finished = !empty($local['finished']) ? parse_finished_timestamp((string) $local['finished']) : 0;
    if (!$finished && !empty($context['date'])) {
        $finished = (int) $context['date'];
    }

    $work_hash = get_post_meta($id, '_iro_shelf_work', true);
    $editions = array();
    if (is_string($work_hash) && $work_hash !== '') {
        $siblings = get_posts(array(
            'post_type' => BOOK, 'post_status' => 'publish', 'has_password' => false,
            'fields' => 'ids', 'numberposts' => 9, 'meta_key' => '_iro_shelf_work', 'meta_value' => $work_hash,
            'orderby' => 'title', 'order' => 'ASC',
        ));
        foreach ($siblings as $sibling_id) {
            $sibling_id = (int) $sibling_id;
            if ($sibling_id === $id) {
                continue;
            }
            $sibling_data = array_replace(meta($sibling_id, 'upstream'), meta($sibling_id, 'local'));
            $editions[] = array(
                'id' => $sibling_id,
                'title' => get_the_title($sibling_id),
                'publisher' => $sibling_data['publisher'] ?? '',
                'year' => $sibling_data['year'] ?? '',
                'language' => $sibling_data['language'] ?? '',
            );
            if (count($editions) >= 8) {
                break;
            }
        }
    }

    return array(
        'id' => $id, 'title' => get_the_title($id), 'author' => $data['author'] ?? '',
        'translator' => $data['translator'] ?? '', 'publisher' => $data['publisher'] ?? '',
        'year' => $data['year'] ?? '', 'language' => $data['language'] ?? '', 'isbn' => $isbn,
        'rating' => $rating, 'featured' => featured($id), 'status' => $status,
        'progress' => $progress, 'pages_read' => $pages_read, 'pages_total' => $pages_total,
        'finished' => $finished, 'work' => $local['work'] ?? '', 'editions' => $editions,
        'cover' => $image ?: '', 'cover_source' => $source, 'google' => $google, 'description' => $data['description'] ?? '',
        'url' => $upstream['url'] ?? '', 'openlibrary' => !$image && !$google ? '' : ($enrichment['url'] ?? ''),
        'articles' => $articles,
    );
}

function query_text(string $name): string {
    return isset($_GET[$name]) && is_string($_GET[$name]) ? sanitize_text_field(wp_unslash($_GET[$name])) : '';
}

function ordered_ids(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $pinned = get_posts(array('post_type' => BOOK, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
        'post__in' => $ids, 'numberposts' => -1, 'meta_key' => '_iro_shelf_featured', 'meta_value' => '1', 'orderby' => 'post__in'));
    $ordered = array_merge($pinned, array_diff($ids, $pinned));
    return array_map('intval', get_posts(array('post_type' => BOOK, 'post_status' => 'publish', 'has_password' => false,
        'fields' => 'ids', 'post__in' => $ordered, 'orderby' => 'post__in', 'numberposts' => -1)));
}

function book_page(array $ids, int $page): \WP_Query {
    $ordered = ordered_ids($ids) ?: array(0);
    return new \WP_Query(array('post_type' => BOOK, 'post_status' => 'publish', 'has_password' => false,
        'post__in' => $ordered, 'orderby' => 'post__in',
        'posts_per_page' => PER_PAGE, 'paged' => $page, 'ignore_sticky_posts' => true));
}

function reading_years(array $ids, array $status, array $dates): array {
    if (!$ids) {
        return array();
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    update_meta_cache('post', $ids);
    $valid_statuses = status_labels();
    $years = array();
    foreach ($ids as $id) {
        $local = meta($id, 'local');
        $local_status = isset($local['status']) && isset($valid_statuses[$local['status']]) ? $local['status'] : '';
        $book_status = $local_status ?: ($status[$id] ?? '');
        if ($book_status !== 'read') {
            continue;
        }
        $ts = !empty($local['finished']) ? parse_finished_timestamp((string) $local['finished']) : 0;
        if (!$ts && !empty($dates[$id])) {
            $ts = (int) $dates[$id];
        }
        if ($ts <= 0) {
            continue;
        }
        $year = wp_date('Y', $ts);
        $years[$year] = ($years[$year] ?? 0) + 1;
    }
    krsort($years, SORT_NUMERIC);
    return array_slice($years, 0, 8, true);
}
