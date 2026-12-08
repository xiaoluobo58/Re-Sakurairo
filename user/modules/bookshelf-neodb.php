<?php
/** NeoDB snapshots and edition metadata lookup. */

namespace Sakura\Bookshelf;

if (!defined('ABSPATH')) {
    exit;
}

const DAILY_JOB = 'iro_bookshelf_daily';
const SYNC_JOB = 'iro_bookshelf_sync';
const LOOKUP_JOB = 'iro_bookshelf_lookup';
const SETTINGS = 'iro_bookshelf_settings';
const OPTION_MAP = array(
    'layout' => 'bookshelf_layout', 'origin' => 'bookshelf_neodb_origin', 'token' => 'bookshelf_neodb_token',
    'google_key' => 'bookshelf_google_key', 'cover_priority' => 'bookshelf_cover_priority',
    'metadata_priority' => 'bookshelf_metadata_priority', 'openlibrary' => 'bookshelf_openlibrary',
    'interval' => 'bookshelf_sync_interval',
);

add_action('init', __NAMESPACE__ . '\\ensure_schedule', 20);
add_action('admin_init', __NAMESPACE__ . '\\migrate_settings');
add_action('update_option_iro_options', __NAMESPACE__ . '\\options_changed', 20, 2);
add_action('add_option_iro_options', static function ($option, $value) {
    options_changed(array(), $value);
}, 20, 2);
add_action(DAILY_JOB, __NAMESPACE__ . '\\daily_sync');
add_action(SYNC_JOB, __NAMESPACE__ . '\\sync_page');
add_action(LOOKUP_JOB, __NAMESPACE__ . '\\lookup_batch');

function settings_from($options, array $legacy = array()): array {
    $options = is_array($options) ? $options : array();
    $out = array();
    foreach (OPTION_MAP as $key => $option) {
        if (array_key_exists($option, $options) && $options[$option] !== '' && $options[$option] !== null) {
            $out[$key] = $options[$option];
        } elseif (array_key_exists($key, $legacy)) {
            $out[$key] = $legacy[$key];
        }
    }
    $out['origin'] = provider_origin((string) ($out['origin'] ?? '')) ?: 'https://neodb.social';
    $out['token'] = trim((string) ($out['token'] ?? ''));
    $out['google_key'] = trim((string) ($out['google_key'] ?? ''));
    $out['openlibrary'] = !array_key_exists('openlibrary', $out) || !empty($out['openlibrary']);
    $out['interval'] = in_array($out['interval'] ?? '', array('twicedaily', 'daily', 'weekly'), true) ? $out['interval'] : 'daily';
    $out['cover_priority'] = ($out['cover_priority'] ?? '') === 'isbn' ? 'isbn' : 'list';
    $out['metadata_priority'] = ($out['metadata_priority'] ?? '') === 'isbn' ? 'isbn' : 'list';
    $out['layout'] = in_array($out['layout'] ?? '', LAYOUTS, true) ? $out['layout'] : 'grid';
    return $out;
}

function settings(): array {
    return settings_from($GLOBALS['iro_options'] ?? get_option('iro_options', array()), (array) get_option(SETTINGS, array()));
}

function layout_configured(): bool {
    $options = $GLOBALS['iro_options'] ?? get_option('iro_options', array());
    return (is_array($options) && !empty($options['bookshelf_layout'])) || !empty(((array) get_option(SETTINGS, array()))['layout']);
}

function migrate_settings(): void {
    $legacy = get_option(SETTINGS, null);
    if (!is_array($legacy) || !$legacy || !current_user_can('manage_options')) {
        return;
    }
    $options = get_option('iro_options', array());
    $options = is_array($options) ? $options : array();
    foreach (OPTION_MAP as $key => $option) {
        if (array_key_exists($key, $legacy) && (!isset($options[$option]) || $options[$option] === '')) {
            $options[$option] = $key === 'openlibrary' ? (bool) $legacy[$key] : $legacy[$key];
        }
    }
    update_option('iro_options', $options);
    $GLOBALS['iro_options'] = $options;
    delete_option(SETTINGS);
}

function options_changed($old, $new): void {
    $before = settings_from($old);
    $after = settings_from($new);
    $token = defined('IRO_BOOKSHELF_NEODB_TOKEN') ? (string) IRO_BOOKSHELF_NEODB_TOKEN : $after['token'];
    if ($before['interval'] !== $after['interval']) {
        wp_clear_scheduled_hook(DAILY_JOB);
    }
    if ($token === '') {
        wp_unschedule_hook(SYNC_JOB);
        if (!get_option('iro_bookshelf_has_catalog')) {
            wp_unschedule_hook(DAILY_JOB);
            return;
        }
    }
    if (!wp_next_scheduled(DAILY_JOB)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, $after['interval'], DAILY_JOB);
    }
    if ($token !== '' && ($before['token'] !== $after['token'] || $before['origin'] !== $after['origin'])) {
        foreach (shelves(array('publish', 'draft', 'private')) as $shelf) {
            if (!empty(meta($shelf->ID, 'source')['type'])) {
                schedule_once(SYNC_JOB, array($shelf->ID));
            }
        }
    }
}

function provider_origin(string $input): string {
    $input = rtrim(trim($input), '/');
    if (!preg_match('~^https://([a-z0-9](?:[a-z0-9.-]*[a-z0-9]))$~iD', $input) || !wp_http_validate_url($input)) {
        return '';
    }
    return strtolower($input);
}

function neodb_origin(): string {
    return settings()['origin'];
}

function neodb_token(): string {
    return defined('IRO_BOOKSHELF_NEODB_TOKEN') ? (string) IRO_BOOKSHELF_NEODB_TOKEN : (settings()['token'] ?? '');
}

function google_key(): string {
    return defined('IRO_BOOKSHELF_GOOGLE_KEY') ? (string) IRO_BOOKSHELF_GOOGLE_KEY : (settings()['google_key'] ?? '');
}

function source_id(array $source): string {
    return neodb_origin() . '/' . ($source['type'] ?? '') . '/' . ($source['collection'] ?? '');
}

function source_types(): array {
    return array(
        'wishlist' => __('NeoDB · 想读', 'sakurairo'),
        'progress' => __('NeoDB · 在读', 'sakurairo'),
        'complete' => __('NeoDB · 已读', 'sakurairo'),
        'dropped' => __('NeoDB · 搁置', 'sakurairo'),
        'collection' => __('NeoDB · 公开收藏单', 'sakurairo'),
    );
}

function sync_interval(): string {
    return settings()['interval'];
}

function ensure_schedule(): void {
    if ((neodb_token() || get_option('iro_bookshelf_has_catalog')) && !wp_next_scheduled(DAILY_JOB)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, sync_interval(), DAILY_JOB);
    }
}

function clear_jobs(): void {
    wp_unschedule_hook(DAILY_JOB);
    wp_unschedule_hook(SYNC_JOB);
    wp_unschedule_hook(LOOKUP_JOB);
}

function schedule_once(string $action, array $args = array(), int $delay = 1): bool {
    return wp_next_scheduled($action, $args) !== false || wp_schedule_single_event(time() + $delay, $action, $args);
}

function daily_sync(): void {
    if (neodb_token()) {
        foreach (shelves(array('publish', 'draft', 'private')) as $shelf) {
            if (!empty(meta($shelf->ID, 'source')['type'])) {
                schedule_once(SYNC_JOB, array($shelf->ID));
            }
        }
    }
    schedule_once(LOOKUP_JOB);
}

/** One writer at a time across PHP workers, even without a persistent object cache. */
function with_lock(callable $work): bool {
    global $wpdb;
    $key = 'iro_bookshelf_write_lock';
    $lease = (time() + 180) . ':' . wp_generate_uuid4();
    $old = get_option($key, '');
    if ($old && (int) $old < time()) {
        $wpdb->delete($wpdb->options, array('option_name' => $key, 'option_value' => $old));
        wp_cache_delete($key, 'options');
    }
    $inserted = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
        $key,
        $lease
    ));
    if ($inserted !== 1) {
        return false;
    }
    wp_cache_delete($key, 'options');
    wp_cache_delete('notoptions', 'options');
    try {
        $work();
    } finally {
        $wpdb->delete($wpdb->options, array('option_name' => $key, 'option_value' => $lease));
        wp_cache_delete($key, 'options');
    }
    return true;
}

function fetch_json(string $url, array $headers = array()) {
    $response = wp_safe_remote_get($url, array(
        'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 2 * MB_IN_BYTES,
        'headers' => array_merge(array('Accept' => 'application/json'), $headers),
    ));
    if (is_wp_error($response)) {
        return new \WP_Error('bookshelf_http', __('请求失败，请检查主机网络和来源设置。', 'sakurairo'));
    }
    $status = wp_remote_retrieve_response_code($response);
    if ($status !== 200) {
        return new \WP_Error('bookshelf_http', sprintf(__('来源返回 HTTP %d。请检查访问令牌、书单可见性或服务状态。', 'sakurairo'), $status), $status);
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data)) {
        return new \WP_Error('bookshelf_json', __('来源未返回有效的 JSON 数据。', 'sakurairo'));
    }
    return array('data' => $data, 'headers' => wp_remote_retrieve_headers($response));
}

function neo_request(string $path) {
    $token = neodb_token();
    if (!preg_match('/^[A-Za-z0-9._~+\/=\x2d]+$/D', $token)) {
        return new \WP_Error('bookshelf_token', __('请先在「IRO 设置 → 页面设置 → 模板设置 → 书架设置」中保存 NeoDB 访问令牌。', 'sakurairo'));
    }
    $result = fetch_json(neodb_origin() . $path, array('Authorization' => 'Bearer ' . $token));
    return is_wp_error($result) ? $result : $result['data'];
}

function uuid($value): string {
    return is_string($value) && preg_match('/^[A-Za-z0-9-]{8,64}$/D', $value) ? $value : '';
}

function neo_url($value, string $instance): string {
    if (is_string($value) && str_starts_with($value, '/') && !str_starts_with($value, '//')) {
        $value = $instance . $value;
    }
    return public_url($value);
}

function names($value): string {
    return is_array($value) ? implode('、', array_filter(array_map('sanitize_text_field', $value))) : sanitize_text_field($value ?? '');
}

function neo_book(array $item, string $origin): array {
    $id = uuid($item['uuid'] ?? '');
    $date = sanitize_text_field($item['release_date'] ?? '');
    return array(
        'identity' => $id ? 'neodb:' . $origin . ':' . $id : '', 'instance' => $origin, 'uuid' => $id,
        'title' => sanitize_text_field($item['title'] ?? $item['display_title'] ?? ''),
        'author' => names($item['author'] ?? array()), 'translator' => names($item['translator'] ?? array()),
        'publisher' => names($item['publisher'] ?? array()),
        'year' => preg_match('/^\d{4}/', $date) ? substr($date, 0, 4) : '',
        'language' => names($item['language'] ?? array()),
        'cover' => neo_url($item['cover_image_url'] ?? '', $origin), 'url' => neo_url($item['url'] ?? '', $origin),
        'description' => sanitize_textarea_field($item['description'] ?? $item['brief'] ?? ''),
        'isbn' => isbn13($item['isbn'] ?? ''),
    );
}

function valid_page(array $page): bool {
    return isset($page['data'], $page['pages'], $page['count']) && is_array($page['data'])
        && is_int($page['pages']) && $page['pages'] >= 0 && $page['pages'] <= 200
        && is_int($page['count']) && $page['count'] >= 0;
}

function sync_notice(int $shelf_id, string $message): void {
    update_post_meta($shelf_id, '_iro_shelf_error', wp_slash($message));
    delete_post_meta($shelf_id, '_iro_shelf_job');
}

function hidden_collection(int $shelf_id): void {
    $state = meta($shelf_id, 'state');
    $state['hidden'] = true;
    put_meta($shelf_id, 'state', $state);
}

function sync_page(int $shelf_id): void {
    if (get_post_type($shelf_id) !== SHELF || !in_array(get_post_status($shelf_id), array('publish', 'draft', 'private'), true)) {
        return;
    }
    $run = with_lock(static function () use ($shelf_id) {
        $source = meta($shelf_id, 'source');
        $type = $source['type'] ?? '';
        if (!isset(source_types()[$type])) {
            return;
        }
        $path = $type === 'collection' ? '/api/collection/' . rawurlencode($source['collection']) : '/api/me/shelf/' . $type;
        $identifier = source_id($source);
        $job = meta($shelf_id, 'job');
        $credential = hash('sha256', neodb_token());
        if (($job['source'] ?? '') !== $identifier || ($job['credential'] ?? '') !== $credential || ($job['started'] ?? 0) < time() - HOUR_IN_SECONDS) {
            $actor = neo_request($type === 'collection' ? $path : '/api/me');
            if (is_wp_error($actor)) {
                if ($type === 'collection' && in_array($actor->get_error_data(), array(403, 404), true)) {
                    hidden_collection($shelf_id);
                }
                sync_notice($shelf_id, $actor->get_error_message());
                return;
            }
            if ($type === 'collection' && ($actor['visibility'] ?? null) !== 0) {
                hidden_collection($shelf_id);
                sync_notice($shelf_id, __('NeoDB 收藏单须公开，已隐藏来源条目。', 'sakurairo'));
                return;
            }
            $account = $actor['uuid'] ?? $actor['username'] ?? '';
            if (!is_string($account) || $account === '') {
                sync_notice($shelf_id, __('NeoDB 未返回有效的账号或收藏单。', 'sakurairo'));
                return;
            }
            $job = array('source' => $identifier, 'credential' => $credential, 'started' => time(), 'actor' => $account,
                'page' => 1, 'rows' => 0, 'ids' => array(), 'omitted' => array(), 'seen' => array(), 'ratings' => array(), 'dates' => array());
        }

        $endpoint = $type === 'collection' ? $path . '/item/' : $path;
        $query = array('page' => $job['page'], 'page_size' => 24);
        if ($type !== 'collection') {
            $query['category'] = 'book';
        }
        $response = neo_request($endpoint . '?' . http_build_query($query));
        if (is_wp_error($response)) {
            sync_notice($shelf_id, $response->get_error_message());
            return;
        }
        if (!valid_page($response) || ($job['page'] > 1 && ($job['count'] !== $response['count'] || $job['pages'] !== $response['pages']))) {
            sync_notice($shelf_id, __('NeoDB 分页数据不完整或正在变化。旧书单已保留。', 'sakurairo'));
            return;
        }
        $job['count'] = $response['count'];
        $job['pages'] = $response['pages'];
        foreach ($response['data'] as $row) {
            $item = $row['item'] ?? array();
            $item_id = is_array($item) ? uuid($item['uuid'] ?? '') : '';
            if (!$item_id || isset($job['seen'][$item_id]) || ($type !== 'collection' && !in_array($row['visibility'] ?? null, array(0, 1, 2), true))) {
                sync_notice($shelf_id, __('NeoDB 返回了重复或不完整的条目。旧书单已保留。', 'sakurairo'));
                return;
            }
            $job['seen'][$item_id] = true;
            $job['rows']++;
            if (($item['category'] ?? '') !== 'book') {
                continue;
            }
            $book = neo_book($item, neodb_origin());
            if ($type !== 'collection' && $row['visibility'] !== 0) {
                $job['omitted'] = array_merge($job['omitted'], lookup_books('identity', $book['identity']));
                continue;
            }
            if ($book['title'] === '') {
                sync_notice($shelf_id, __('NeoDB 返回了缺少书名的条目。旧书单已保留。', 'sakurairo'));
                return;
            }
            $book_id = catalog_book($book);
            if (is_wp_error($book_id)) {
                sync_notice($shelf_id, $book_id->get_error_message());
                return;
            }
            if ($book_id) {
                $job['ids'][] = $book_id;
                $grade = $type === 'collection' ? 0 : ($row['rating_grade'] ?? 0);
                if (is_int($grade) && $grade >= 1 && $grade <= 10) {
                    $job['ratings'][$book_id] = $grade;
                }
                if ($type === 'complete' && !empty($row['created_time']) && is_string($row['created_time'])) {
                    $ts = strtotime($row['created_time']);
                    if ($ts !== false && $ts > 0) {
                        $job['dates'][$book_id] = $ts;
                    }
                }
                queue_lookup($book_id);
            }
        }
        if ($job['page'] < $job['pages']) {
            $job['page']++;
            put_meta($shelf_id, 'job', $job);
            if (!schedule_once(SYNC_JOB, array($shelf_id), 5)) {
                sync_notice($shelf_id, __('无法安排下一页同步，旧书单已保留。', 'sakurairo'));
            }
            return;
        }
        if ($job['rows'] !== $job['count'] || source_id(meta($shelf_id, 'source')) !== $identifier) {
            sync_notice($shelf_id, __('NeoDB 条目数量或来源已变化，旧书单已保留。', 'sakurairo'));
            return;
        }
        if ($type === 'collection') {
            $collection = neo_request($path);
            if (is_wp_error($collection) || ($collection['visibility'] ?? null) !== 0) {
                if (!is_wp_error($collection) || in_array($collection->get_error_data(), array(403, 404), true)) {
                    hidden_collection($shelf_id);
                }
                sync_notice($shelf_id, __('无法确认 NeoDB 收藏单仍公开，请检查来源。', 'sakurairo'));
                return;
            }
        }
        $state = meta($shelf_id, 'state');
        $previous = ($state['source'] ?? '') === $identifier && ($state['actor'] ?? '') === $job['actor'] ? ($state['retained'] ?? array()) : array();
        $current = array_values(array_unique($job['ids']));
        put_meta($shelf_id, 'state', array('source' => $identifier, 'actor' => $job['actor'], 'current' => $current,
            'retained' => array_values(array_diff(array_unique(array_merge($current, $previous)), $job['omitted'])),
            'ratings' => $job['ratings'] ?? array(), 'dates' => $job['dates'] ?? array(), 'updated' => time()));
        sync_notice($shelf_id, '');
        schedule_once(LOOKUP_JOB);
    });
    if (!$run) {
        schedule_once(SYNC_JOB, array($shelf_id), 15);
    }
}

function queue_lookup(int $id, bool $reset = false): void {
    if (!get_option('iro_bookshelf_has_catalog')) {
        add_option('iro_bookshelf_has_catalog', true);
        ensure_schedule();
    }
    if ($reset || !get_post_meta($id, '_iro_shelf_lookup_due', true)) {
        update_post_meta($id, '_iro_shelf_lookup_due', time());
    }
}

function lookup_batch(): void {
    $run = with_lock(static function () {
        $pending = get_posts(array(
            'post_type' => BOOK, 'post_status' => 'publish', 'numberposts' => 2, 'fields' => 'ids',
            'meta_key' => '_iro_shelf_lookup_due', 'meta_value' => time(), 'meta_compare' => '<=', 'meta_type' => 'NUMERIC',
            'orderby' => 'meta_value_num', 'order' => 'ASC',
        ));
        if (!$pending) {
            return;
        }
        lookup_edition((int) $pending[0]);
        if (count($pending) > 1) {
            schedule_once(LOOKUP_JOB, array(), 5);
        }
    });
    if (!$run) {
        schedule_once(LOOKUP_JOB, array(), 15);
    }
}

function lookup_edition(int $id): void {
    update_post_meta($id, '_iro_shelf_lookup_due', time() + WEEK_IN_SECONDS);
    $upstream = meta($id, 'upstream');
    $local = meta($id, 'local');
    $isbn = get_post_meta($id, '_iro_shelf_isbn', true);
    if (!empty($upstream['uuid']) && (!$isbn || empty($upstream['author']))) {
        $origin = $upstream['instance'];
        $path = '/api/book/' . rawurlencode($upstream['uuid']);
        $edition = $origin === neodb_origin() && neodb_token() ? neo_request($path) : fetch_json($origin . $path);
        if (!is_wp_error($edition)) {
            $edition = neo_book($edition['data'] ?? $edition, $origin);
            if ($edition['uuid'] === $upstream['uuid']) {
                $candidate = $edition['isbn'];
                $other = array_diff(lookup_books('isbn', $candidate), array($id));
                if ((!$isbn && $other) || ($isbn && $candidate && $isbn !== $candidate)) {
                    update_post_meta($id, '_iro_shelf_lookup_error', __('NeoDB 的 ISBN 与本地记录冲突，请检查版本。', 'sakurairo'));
                    return;
                }
                if (!$isbn && $candidate) {
                    $isbn = $candidate;
                    update_post_meta($id, '_iro_shelf_isbn', $isbn);
                }
                $upstream = array_replace($upstream, array_filter(array_intersect_key($edition, array_flip(META_FIELDS)), 'strlen'));
                put_meta($id, 'upstream', $upstream);
            }
        }
    }
    if (!$isbn) {
        return;
    }
    delete_post_meta($id, '_iro_shelf_lookup_error');
    $present = array_replace($upstream, $local);
    $cover = !empty($present['cover']) || has_post_thumbnail($id);
    $choice = meta($id, 'cover_choice');
    $preferred = ($choice['isbn'] ?? null) === $isbn ? ($choice['provider'] ?? '') : '';
    if ($preferred === 'auto') {
        $cover = !empty($upstream['cover']);
    }
    if (in_array($preferred, array('openlibrary', 'google'), true)) {
        refresh_cover_candidates($id, $isbn, $preferred === 'google', $preferred === 'google');
        return;
    }
    if ($cover && !empty($present['author']) && !empty($present['publisher']) && !empty($present['year'])) {
        return;
    }

    refresh_cover_candidates($id, $isbn, !$cover);
}

function refresh_cover_candidates(int $id, string $isbn, bool $try_google, bool $all = false): bool {
    $ok = true;
    $openlibrary = array();
    if (settings()['openlibrary'] ?? true) {
        $bibkey = 'ISBN:' . $isbn;
        $url = 'https://openlibrary.org/api/books?' . http_build_query(array('bibkeys' => $bibkey, 'jscmd' => 'data', 'format' => 'json'));
        $result = fetch_json($url, array('User-Agent' => 'Re:Sakurairo/' . IRO_VERSION));
        $ok = !is_wp_error($result);
        $record = $ok ? ($result['data'][$bibkey] ?? array()) : array();
        if ($ok) {
            $date = sanitize_text_field($record['publish_date'] ?? '');
            $has_year = preg_match('/\b\d{4}\b/', $date, $year);
            $openlibrary = array(
                'isbn' => $isbn,
                'author' => names(array_column($record['authors'] ?? array(), 'name')),
                'publisher' => names(array_column($record['publishers'] ?? array(), 'name')),
                'year' => $has_year ? $year[0] : '',
                'cover' => public_url($record['cover']['medium'] ?? $record['cover']['large'] ?? ''),
                'url' => public_url($record['url'] ?? ''),
            );
            put_meta($id, 'openlibrary', $openlibrary);
        } else {
            $openlibrary = meta($id, 'openlibrary');
            if (($openlibrary['isbn'] ?? null) !== $isbn) {
                $openlibrary = array();
            }
            update_post_meta($id, '_iro_shelf_lookup_due', time() + DAY_IN_SECONDS);
        }
    }
    if ($try_google && ($all || empty($openlibrary['cover'])) && google_key()) {
        $ttl = get_transient('iro_shelf_gb_' . $isbn) ? HOUR_IN_SECONDS : lookup_google_cover($isbn);
        update_post_meta($id, '_iro_shelf_lookup_due', time() + max(MINUTE_IN_SECONDS, $ttl));
    }
    return $ok;
}

/** Google Books results are temporary and are never exported with the catalog. */
function lookup_google_cover(string $isbn): int {
    $result = fetch_json('https://www.googleapis.com/books/v1/volumes?' . http_build_query(array('q' => 'isbn:' . $isbn, 'key' => google_key())));
    if (is_wp_error($result)) {
        return DAY_IN_SECONDS;
    }
    $control = (string) ($result['headers']['cache-control'] ?? '');
    if (preg_match('/no-store|no-cache|private/i', $control) || !preg_match('/(?:^|,)\s*max-age=(\d+)/i', $control, $matches)) {
        return DAY_IN_SECONDS;
    }
    $ttl = min(DAY_IN_SECONDS, max(0, (int) $matches[1] - (int) ($result['headers']['age'] ?? 0)));
    if (!$ttl) {
        return DAY_IN_SECONDS;
    }
    foreach ($result['data']['items'] ?? array() as $entry) {
        $book = $entry['volumeInfo'] ?? array();
        $identifiers = array_map(__NAMESPACE__ . '\\isbn13', array_column($book['industryIdentifiers'] ?? array(), 'identifier'));
        $image = preg_replace('~^http://books\.google\.com/~', 'https://books.google.com/', $book['imageLinks']['thumbnail'] ?? '');
        $url = preg_replace('~^http://books\.google\.com/~', 'https://books.google.com/', $book['infoLink'] ?? '');
        if (in_array($isbn, $identifiers, true) && public_url($image) && public_url($url)) {
            set_transient('iro_shelf_gb_' . $isbn, array('cover' => public_url($image), 'url' => public_url($url)), $ttl);
            return $ttl;
        }
    }
    return DAY_IN_SECONDS;
}
