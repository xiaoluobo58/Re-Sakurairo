<?php

require_once __DIR__ . '/update-manifest.php';

const IRO_PROJECT_UPDATE_PROXY = 'https://gh-proxy.org/';

function iro_project_update_channel($options): string
{
    $source = $options['iro_update_source'] ?? 'github';
    return in_array($source, array('github_preview', 'off'), true) ? $source : 'github';
}

function iro_project_read_manifest(string $url, string $channel): array
{
    $response = wp_safe_remote_get($url, array(
        'headers' => array('Accept' => 'application/json'),
        'timeout' => 5,
        'limit_response_size' => 16384,
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return array();
    }

    $manifest = json_decode(wp_remote_retrieve_body($response), true);
    $preview = $channel === 'github_preview';
    $entry = $manifest[$preview ? 'preview' : 'stable'] ?? null;
    $version = iro_project_tag_version($entry['tag'] ?? null);
    if (!$version || !is_bool($entry['prerelease'] ?? null) || (!$preview && $entry['prerelease'])
        || !array_key_exists('asset', $entry) || ($entry['asset'] !== null && !iro_project_asset_name($entry['asset']))
        || !is_string($entry['sha256'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $entry['sha256'])
    ) {
        return array();
    }

    // The manifest cannot supply an arbitrary URL, even when served by a proxy.
    return array(
        'version' => $version,
        'package' => iro_project_package_url($entry['tag'], $entry['asset']),
        'sha256' => $entry['sha256'],
    );
}

function iro_project_fetch_release(string $channel): array
{
    $url = 'https://raw.githubusercontent.com/' . IRO_PROJECT_REPOSITORY . '/main/update.json';
    foreach (array('', IRO_PROJECT_UPDATE_PROXY) as $prefix) {
        $release = iro_project_read_manifest($prefix . $url, $channel);
        if ($release) {
            $release['proxied'] = $prefix !== '';
            return $release;
        }
    }

    return array();
}

function iro_project_theme_update($update, array $theme_data, string $stylesheet)
{
    if ($stylesheet !== get_template() || ($theme_data['UpdateURI'] ?? '') !== IRO_PROJECT_URL) {
        return $update;
    }

    $channel = iro_project_update_channel(get_option('iro_options'));
    if ($channel === 'off') {
        return false;
    }

    $cache_key = 'iro_project_manifest_' . $channel;
    $release = get_site_transient($cache_key);
    if (!is_array($release)) {
        $release = iro_project_fetch_release($channel);
        // Core schedules update checks. This cache coalesces checks close together, including failures.
        set_site_transient($cache_key, $release, MINUTE_IN_SECONDS);
    }
    if (!$release) {
        return false;
    }

    return array(
        'id' => IRO_PROJECT_URL,
        'theme' => $stylesheet,
        'version' => $release['version'],
        'new_version' => $release['version'],
        'url' => IRO_PROJECT_URL . '/releases',
        'package' => $release['package'],
        'iro_channel' => $channel,
        'iro_sha256' => $release['sha256'],
        'iro_proxied' => $release['proxied'],
    );
}

add_filter('update_themes_github.com', 'iro_project_theme_update', 10, 3);

// WordPress 6.0 has no Update URI hook. Add the same offer when core writes its update cache.
if (!is_wp_version_compatible('6.1')) {
    add_filter('pre_set_site_transient_update_themes', static function ($updates) {
        if (!is_object($updates) || empty($updates->last_checked)) {
            return $updates;
        }

        $theme = get_template();
        unset($updates->response[$theme], $updates->no_update[$theme]);
        $offer = iro_project_theme_update(false, array('UpdateURI' => IRO_PROJECT_URL), $theme);
        if ($offer) {
            $installed_version = wp_get_theme($theme)->get('Version');
            $bucket = version_compare($offer['new_version'], $installed_version, '>') ? 'response' : 'no_update';
            $updates->{$bucket}[$theme] = $offer;
        }

        return $updates;
    });
}

function iro_project_update_channel_changed($old, $new): void
{
    $channel = iro_project_update_channel($new);
    if ($channel !== iro_project_update_channel($old)) {
        delete_site_transient('iro_project_manifest_' . $channel);
        delete_site_transient('update_themes');
    }
}

add_action('update_option_iro_options', 'iro_project_update_channel_changed', 10, 2);
add_action('add_option_iro_options', static function ($option, $value) {
    iro_project_update_channel_changed(false, $value);
}, 10, 2);

// Retire the previous updater's recurring event when it next runs.
add_action('puc_cron_check_updates_theme-re-sakurairo', static function () {
    wp_clear_scheduled_hook(current_filter());
});

// Cached offers may have been written by another channel or by an upstream build.
add_filter('site_transient_update_themes', static function ($updates) {
    if (!is_object($updates)) {
        return $updates;
    }

    $theme = get_template();
    $channel = iro_project_update_channel(get_option('iro_options'));
    foreach (array('response', 'no_update') as $bucket) {
        $offer = (array) ($updates->{$bucket}[$theme] ?? array());
        if ($offer && ($channel === 'off' || ($offer['iro_channel'] ?? '') !== $channel
            || ($offer['id'] ?? '') !== IRO_PROJECT_URL || !isset($offer['iro_sha256']))
        ) {
            unset($updates->{$bucket}[$theme]);
        }
    }

    return $updates;
});

// Verify the ZIP before WordPress extracts it. The proxy must never control both the ZIP and its digest.
add_filter('upgrader_pre_download', static function ($reply, $package, $upgrader, $hook_extra) {
    $theme = get_template();
    if ($reply !== false || !($upgrader instanceof Theme_Upgrader) || ($hook_extra['theme'] ?? '') !== $theme) {
        return $reply;
    }

    $updates = get_site_transient('update_themes');
    $offer = $updates->response[$theme] ?? array();
    if (!isset($offer['iro_sha256']) || ($offer['package'] ?? '') !== $package) {
        return new WP_Error('iro_update_unavailable', __('The Re:Sakurairo update is no longer available.', 'sakurairo'));
    }

    foreach (array('', IRO_PROJECT_UPDATE_PROXY) as $prefix) {
        if ($prefix !== '' && $offer['iro_proxied']) {
            // If both direct requests failed, confirm the checksum via the project's independent CDN.
            $check = iro_project_read_manifest(IRO_PROJECT_CDN_URL . '/update.json', $offer['iro_channel']);
            if (!$check || $check['package'] !== $package || $check['sha256'] !== $offer['iro_sha256']) {
                return new WP_Error('iro_update_manifest', __('Could not independently verify the Re:Sakurairo update checksum.', 'sakurairo'));
            }
        }

        $file = download_url($prefix . $package, $prefix === '' ? 30 : 120);
        if (is_wp_error($file)) {
            $error = $file;
            continue;
        }
        if (hash_file('sha256', $file) === $offer['iro_sha256']) {
            return $file;
        }
        wp_delete_file($file);
        $error = new WP_Error('iro_update_checksum', __('The Re:Sakurairo update failed SHA-256 verification.', 'sakurairo'));
    }

    return $error;
}, 10, 4);

// Keep the installed directory name when updating from a GitHub archive or a renamed theme folder.
add_filter('upgrader_source_selection', static function ($source, $remote_source, $upgrader, $hook_extra) {
    global $wp_filesystem;

    $theme = get_template();
    if (is_wp_error($source) || !($upgrader instanceof Theme_Upgrader) || ($hook_extra['theme'] ?? '') !== $theme) {
        return $source;
    }

    $updates = get_site_transient('update_themes');
    $version = $updates->response[$theme]['new_version'] ?? '';
    if (!$version) {
        return new WP_Error('iro_update_unavailable', __('The Re:Sakurairo update is no longer available.', 'sakurairo'));
    }

    $source = $upgrader->check_package($source);
    if (is_wp_error($source)) {
        return $source;
    }
    if (isset($upgrader->new_theme_data['Version']) && !version_compare($upgrader->new_theme_data['Version'], $version, '==')) {
        return new WP_Error('iro_update_version_mismatch', __('The Re:Sakurairo package version does not match the release.', 'sakurairo'));
    }

    $destination = trailingslashit($remote_source) . $theme . '/';
    if ($source === $destination) {
        return $source;
    }
    $directory_error = __('Could not prepare the Re:Sakurairo update directory.', 'sakurairo');
    if ($wp_filesystem->exists($destination)) {
        // Case-insensitive filesystems need an intermediate name for a case-only rename.
        $temporary = trailingslashit($remote_source) . 'iro-' . wp_generate_uuid4();
        if (strcasecmp($source, $destination) !== 0 || !$wp_filesystem->move(untrailingslashit($source), $temporary)) {
            return new WP_Error('iro_update_directory', $directory_error);
        }
        $source = $temporary;
    }
    if ($source === trailingslashit($remote_source)) {
        $copied = copy_dir($source, $destination, array($theme));
        return is_wp_error($copied) ? $copied : $destination;
    }
    if (!$wp_filesystem->move(untrailingslashit($source), untrailingslashit($destination))) {
        return new WP_Error('iro_update_directory', $directory_error);
    }

    return $destination;
}, 10, 4);
