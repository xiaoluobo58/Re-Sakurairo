<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

const IRO_PROJECT_REPOSITORY = 'xiaoluobo58/Re-Sakurairo';
const IRO_PROJECT_URL = 'https://github.com/' . IRO_PROJECT_REPOSITORY;
const IRO_PROJECT_CDN_URL = 'https://fastly.jsdelivr.net/gh/' . IRO_PROJECT_REPOSITORY . '@main';
const MINUTE_IN_SECONDS = 60;

class WP_Error {}
class Theme_Upgrader {}
function is_wp_error($value) { return $value instanceof WP_Error; }
function is_wp_version_compatible($version) { return true; }
function add_filter($hook, $callback) { $GLOBALS['filters'][$hook] = $callback; }
function add_action(...$args) {}
function __($message) { return $message; }
function get_template() { return 'theme'; }
function get_option($key) { return array('iro_update_source' => $GLOBALS['channel']); }
function get_site_transient($key) { return $GLOBALS['cache'][$key] ?? false; }
function set_site_transient($key, $value) { $GLOBALS['cache'][$key] = $value; }
function delete_site_transient($key) { unset($GLOBALS['cache'][$key]); }
function wp_remote_retrieve_response_code($response) { return $response[0]; }
function wp_remote_retrieve_body($response) { return $response[1]; }
function wp_safe_remote_get($url) {
    $GLOBALS['requests'][] = $url;
    return array_shift($GLOBALS['responses']);
}
function download_url($url) {
    $GLOBALS['downloads'][] = $url;
    $content = array_shift($GLOBALS['files']);
    if (is_wp_error($content)) {
        return $content;
    }
    $file = tempnam(sys_get_temp_dir(), 'iro');
    file_put_contents($file, $content);
    return $file;
}
function wp_delete_file($file) { unlink($file); }
function check($condition, $name) {
    if (!$condition) {
        throw new RuntimeException($name);
    }
    echo "OK $name\n";
}

require __DIR__ . '/../inc/theme-updates.php';
$url = 'https://raw.githubusercontent.com/' . IRO_PROJECT_REPOSITORY . '/main/update.json';
$stable = array('tag' => 'v3.3.0', 'prerelease' => false, 'asset' => null, 'sha256' => hash('sha256', 'zip'));
$preview = array('tag' => 'v3.4.0-rc.2', 'prerelease' => true, 'asset' => 'Re-Sakurairo-rc.zip', 'sha256' => hash('sha256', 'zip'));
$valid = array(200, json_encode(compact('stable', 'preview')));
$channel = 'github';
$theme = array('UpdateURI' => IRO_PROJECT_URL);
$responses = array($valid);
$offer = iro_project_theme_update(false, $theme, 'theme');
check($offer['package'] === IRO_PROJECT_URL . '/archive/refs/tags/v3.3.0.zip' && $requests === array($url), 'direct stable archive');
check(iro_project_theme_update(false, $theme, 'theme') === $offer && count($requests) === 1, 'cache hit');
foreach (array(new WP_Error(), array(403, ''), array(200, '<html>'), array(200, '{"preview":42}')) as $failure) {
    $requests = array();
    $responses = array($failure, $valid);
    $release = iro_project_fetch_release('github_preview');
    check($release['version'] === '3.4.0-rc.2' && $requests === array($url, IRO_PROJECT_UPDATE_PROXY . $url), 'preview fallback');
}
foreach (array($preview, array_replace($stable, array('asset' => 'Re-Sakurairo-../../bad.zip')),
    array_replace($stable, array('tag' => '../3.3.0')), array_replace($stable, array('sha256' => 'bad'))) as $invalid) {
    $responses = array_fill(0, 2, array(200, json_encode(array('stable' => $invalid))));
    check(!iro_project_fetch_release('github'), 'reject invalid stable entry');
}
$download = $filters['upgrader_pre_download'];
$cache['update_themes'] = (object) array('response' => array('theme' => $offer));
$files = array('corrupt', 'zip');
$path = $download(false, $offer['package'], new Theme_Upgrader(), array('theme' => 'theme'));
check(file_get_contents($path) === 'zip' && $downloads === array($offer['package'], IRO_PROJECT_UPDATE_PROXY . $offer['package']), 'ZIP fallback');
unlink($path);
$cache['update_themes']->response['theme']['iro_proxied'] = true;
foreach (array(false, true) as $confirmed) {
    $responses = array($confirmed ? $valid : new WP_Error());
    $files = array(new WP_Error(), 'zip');
    $path = $download(false, $offer['package'], new Theme_Upgrader(), array('theme' => 'theme'));
    check(end($requests) === IRO_PROJECT_CDN_URL . '/update.json' && is_wp_error($path) === !$confirmed, 'independent checksum');
    if ($confirmed) {
        unlink($path);
    }
}
$files = array('bad', 'corrupt');
$responses = array($valid);
check(is_wp_error($download(false, $offer['package'], new Theme_Upgrader(), array('theme' => 'theme'))), 'reject corrupt downloads');
$channel = 'off';
$requests = array();
iro_project_update_channel_changed(array(), get_option('iro_options'));
check(!get_site_transient('update_themes') && !iro_project_theme_update(false, $theme, 'theme') && !$requests, 'disabled');
