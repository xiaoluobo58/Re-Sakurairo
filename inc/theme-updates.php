<?php

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;
use YahnisElsts\PluginUpdateChecker\v5p1\Vcs\Reference;

require dirname(__DIR__) . '/update-checker/update-checker.php';

const IRO_UPDATE_CACHE_KEYS = array(
    'github' => 'puc_external_updates_theme-re-sakurairo',
    'github_preview' => 'puc_external_updates_theme-re-sakurairo-preview',
);

function iro_project_update_channel($options): string
{
    $source = $options['iro_update_source'] ?? 'github';
    return in_array($source, array('github_preview', 'off'), true) ? $source : 'github';
}

function iro_project_update_package($url): bool
{
    return is_string($url) && (
        str_starts_with($url, IRO_PROJECT_URL . '/releases/download/')
        || str_starts_with($url, 'https://api.github.com/repos/' . IRO_PROJECT_REPOSITORY . '/zipball/')
    );
}

function iro_project_release_package($release, string $asset_pattern): ?string
{
    $tag = rawurlencode($release->tag_name);
    $asset_base = IRO_PROJECT_URL . '/releases/download/' . $tag . '/';
    foreach ($release->assets ?? array() as $asset) {
        $name = $asset->name ?? '';
        $url = $asset->browser_download_url ?? '';
        if (is_string($name) && preg_match($asset_pattern, $name) && $url === $asset_base . rawurlencode($name)) {
            return $url;
        }
    }

    $zipball = 'https://api.github.com/repos/' . IRO_PROJECT_REPOSITORY . '/zipball/' . $tag;
    return ($release->zipball_url ?? '') === $zipball ? $zipball : null;
}

function iro_project_latest_release_for_preview(string $asset_pattern): ?Reference
{
    $endpoint = 'https://api.github.com/repos/' . IRO_PROJECT_REPOSITORY . '/releases';
    $latest = null;

    // GitHub lists releases by date. Compare versions across all pages, including stable releases.
    for ($page = 1, $has_next = true; $has_next; $page++) {
        $response = wp_safe_remote_get(add_query_arg(array('per_page' => 100, 'page' => $page), $endpoint), array(
            'headers' => array('Accept' => 'application/vnd.github+json'),
            'timeout' => 10,
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $releases = json_decode(wp_remote_retrieve_body($response));
        if (!is_array($releases)) {
            return null;
        }
        $has_next = str_contains((string) wp_remote_retrieve_header($response, 'link'), 'rel="next"');

        foreach ($releases as $release) {
            $tag = $release->tag_name ?? '';
            if (($release->draft ?? true) || !is_string($tag)
                || !preg_match('/\Av?(\d+(?:\.\d+)+(?:[.-][a-z0-9]+)*)\z/i', $tag, $match)
            ) {
                continue;
            }

            $version = $match[1];
            $prerelease = !empty($release->prerelease);
            $order = $latest ? version_compare($version, $latest->version) : 1;
            if ($order < 0 || ($order === 0 && ($prerelease || !$latest->prerelease))) {
                continue;
            }

            $package = iro_project_release_package($release, $asset_pattern);
            if ($package !== null) {
                $latest = new Reference(array(
                    'name' => $tag,
                    'version' => $version,
                    'downloadUrl' => $package,
                    'prerelease' => $prerelease,
                ));
            }
        }
    }

    return $latest;
}

$iro_update_channel = iro_project_update_channel(get_option('iro_options'));
if ($iro_update_channel !== 'off') {
    $iro_update_asset_pattern = '/^Re[-_]Sakurairo(?:[-_.].*)?\.zip$/i';
    $iroThemeUpdateChecker = PucFactory::buildUpdateChecker(
        IRO_PROJECT_URL,
        get_template_directory() . '/style.css',
        're-sakurairo',
        12,
        IRO_UPDATE_CACHE_KEYS[$iro_update_channel]
    );
    $iroThemeUpdateChecker->setBranch('main');
    $iroThemeUpdateChecker->getVcsApi()->enableReleaseAssets($iro_update_asset_pattern);

    $iro_preview_release = null;
    $iroThemeUpdateChecker->addFilter('vcs_update_detection_strategies', static function ($strategies) use ($iro_update_channel, $iro_update_asset_pattern, &$iro_preview_release) {
        if ($iro_update_channel === 'github_preview') {
            return array('latest_release' => static function () use ($iro_update_asset_pattern, &$iro_preview_release) {
                $iro_preview_release = iro_project_latest_release_for_preview($iro_update_asset_pattern);
                return $iro_preview_release;
            });
        }

        return array_intersect_key($strategies, array('latest_release' => true));
    });
    $iroThemeUpdateChecker->addResultFilter(static function ($update) use (&$iro_preview_release) {
        if (!$update || !iro_project_update_package($update->download_url)) {
            return null;
        }
        // An RC must have its own Version header so that WordPress can later offer the final release.
        if ($iro_preview_release && !version_compare($update->version, $iro_preview_release->version, '==')) {
            return null;
        }

        $update->details_url = IRO_PROJECT_URL . '/releases';
        return $update;
    });
    $iroThemeUpdateChecker->addFilter('pre_inject_update', static function ($update) {
        // WordPress uses this field to look up the installed theme for unattended updates.
        $offer = clone $update;
        $offer->slug = get_template();
        return $offer;
    });
}

add_action('update_option_iro_options', static function ($old, $new) {
    $channel = iro_project_update_channel($new);
    if ($channel === iro_project_update_channel($old)) {
        return;
    }
    if (isset(IRO_UPDATE_CACHE_KEYS[$channel])) {
        delete_site_option(IRO_UPDATE_CACHE_KEYS[$channel]);
    }
    delete_site_transient('update_themes');
}, 10, 2);

// Discard offers left in WordPress's update cache by an earlier upstream build.
add_filter('site_transient_update_themes', static function ($updates) use ($iro_update_channel) {
    $theme = get_template();
    $offer = (array) ($updates->response[$theme] ?? array());
    if ($offer && (
        $iro_update_channel === 'off'
        || $iro_update_channel !== iro_project_update_channel(get_option('iro_options'))
        || !iro_project_update_package($offer['package'] ?? null)
    )) {
        unset($updates->response[$theme]);
    }
    return $updates;
});
