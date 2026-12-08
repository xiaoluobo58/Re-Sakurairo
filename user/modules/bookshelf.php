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
const META_FIELDS = array('author', 'publisher', 'year', 'cover', 'description');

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

function featured(int $id): bool {
    return (bool) get_post_meta($id, '_iro_shelf_featured', true);
}

function book_covers(int $id): array {
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    $library = meta($id, 'openlibrary');
    $google = $isbn && google_key() ? get_transient('iro_shelf_gb_' . $isbn) : false;
    return array_filter(array(
        'media' => get_the_post_thumbnail_url($id, 'medium_large'),
        'local' => meta($id, 'local')['cover'] ?? '',
        'neodb' => meta($id, 'upstream')['cover'] ?? '',
        'openlibrary' => ($library['isbn'] ?? null) === $isbn ? ($library['cover'] ?? '') : '',
        'google' => $google['cover'] ?? '',
    ));
}

function book_view(int $id, int $source_grade = 0): array {
    $local = meta($id, 'local');
    $upstream = meta($id, 'upstream');
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    $enrichment = meta($id, 'openlibrary');
    if (($enrichment['isbn'] ?? null) !== $isbn) {
        $enrichment = array();
    }
    $data = array_replace($enrichment, $upstream, $local);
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

    return array(
        'id' => $id, 'title' => get_the_title($id), 'author' => $data['author'] ?? '', 'publisher' => $data['publisher'] ?? '',
        'year' => $data['year'] ?? '', 'isbn' => $isbn, 'rating' => $rating, 'featured' => featured($id),
        'cover' => $image ?: '', 'cover_source' => $source, 'google' => $google, 'description' => $data['description'] ?? '',
        'url' => $upstream['url'] ?? '', 'openlibrary' => !$image && !$google ? '' : ($enrichment['url'] ?? ''),
        'articles' => $articles,
    );
}

function query_text(string $name): string {
    return isset($_GET[$name]) && is_string($_GET[$name]) ? sanitize_text_field(wp_unslash($_GET[$name])) : '';
}

function book_page(array $ids, int $page): \WP_Query {
    $ids = array_values(array_unique(array_map('intval', $ids))) ?: array(0);
    $pinned = get_posts(array('post_type' => BOOK, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
        'post__in' => $ids, 'numberposts' => -1, 'meta_key' => '_iro_shelf_featured', 'meta_value' => '1', 'orderby' => 'post__in'));
    return new \WP_Query(array('post_type' => BOOK, 'post_status' => 'publish', 'has_password' => false,
        'post__in' => array_merge($pinned, array_diff($ids, $pinned)), 'orderby' => 'post__in',
        'posts_per_page' => 24, 'paged' => $page, 'ignore_sticky_posts' => true));
}
