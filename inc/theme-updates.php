<?php

function iro_project_update_channel($options): string
{
    $source = $options['iro_update_source'] ?? 'github';
    return in_array($source, array('github_preview', 'off'), true) ? $source : 'github';
}

function iro_project_release_package(object $release, string $tag): ?string
{
    $encoded_tag = rawurlencode($tag);
    $asset_base = IRO_PROJECT_URL . '/releases/download/' . $encoded_tag . '/';
    foreach ((array) ($release->assets ?? array()) as $asset) {
        $name = $asset->name ?? '';
        $url = $asset->browser_download_url ?? '';
        if (is_string($name) && preg_match('/\ARe[-_]Sakurairo(?:[-_.].*)?\.zip\z/i', $name)
            && $url === $asset_base . rawurlencode($name)
        ) {
            return $url;
        }
    }

    $zipball = 'https://api.github.com/repos/' . IRO_PROJECT_REPOSITORY . '/zipball/' . $encoded_tag;
    return ($release->zipball_url ?? '') === $zipball ? $zipball : null;
}

function iro_project_fetch_release(string $channel): array
{
    $endpoint = 'https://api.github.com/repos/' . IRO_PROJECT_REPOSITORY . '/releases';
    $preview = $channel === 'github_preview';
    $latest = array();

    // GitHub lists releases by date. The preview channel compares versions across all pages.
    for ($page = 1, $has_next = true; $has_next; $page++) {
        $url = $preview ? add_query_arg(array('per_page' => 100, 'page' => $page), $endpoint) : $endpoint . '/latest';
        $response = wp_safe_remote_get($url, array(
            'headers' => array('Accept' => 'application/vnd.github+json'),
            'user-agent' => IRO_PROJECT_REPOSITORY,
            'timeout' => 10,
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return array();
        }

        $payload = json_decode(wp_remote_retrieve_body($response));
        if ($preview ? !is_array($payload) : !is_object($payload)) {
            return array();
        }
        $has_next = $preview && str_contains((string) wp_remote_retrieve_header($response, 'link'), 'rel="next"');

        foreach ($preview ? $payload : array($payload) as $release) {
            $tag = $release->tag_name ?? '';
            $prerelease = !empty($release->prerelease);
            if (($release->draft ?? true) || (!$preview && $prerelease) || !is_string($tag)
                || !preg_match('/\Av?(\d+(?:\.\d+)+(?:[.-][a-z0-9]+)*)\z/i', $tag, $match)
            ) {
                continue;
            }

            $version = $match[1];
            $order = $latest ? version_compare($version, $latest['version']) : 1;
            if ($order < 0 || ($order === 0 && ($prerelease || !$latest['prerelease']))) {
                continue;
            }

            $package = iro_project_release_package($release, $tag);
            if ($package !== null) {
                $latest = array('version' => $version, 'package' => $package, 'prerelease' => $prerelease);
            }
        }
    }

    return $latest;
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

    $cache_key = 'iro_project_release_' . $channel;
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
        delete_site_transient('iro_project_release_' . $channel);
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
            || ($offer['id'] ?? '') !== IRO_PROJECT_URL)
        ) {
            unset($updates->{$bucket}[$theme]);
        }
    }

    return $updates;
});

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
