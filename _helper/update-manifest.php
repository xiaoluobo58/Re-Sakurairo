<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../inc/update-manifest.php';
define('IRO_PROJECT_URL', 'https://github.com/' . (getenv('GITHUB_REPOSITORY') ?: 'xiaoluobo58/Re-Sakurairo'));

function release_entry(array $release): array
{
    $tag = $release['tagName'];
    $asset = null;
    foreach ($release['releaseAssets']['nodes'] as $file) {
        if (iro_project_asset_name($file['name'])) {
            $asset = $file['name'];
            break;
        }
    }

    $url = iro_project_package_url($tag, $asset);
    $path = tempnam(sys_get_temp_dir(), 'iro-');
    try {
        exec('curl --fail --silent --show-error --location --retry 3 --max-time 120 --output '
            . escapeshellarg($path) . ' ' . escapeshellarg($url), $output, $status);
        $zip = new ZipArchive();
        if ($status !== 0 || $zip->open($path) !== true) {
            throw new RuntimeException("Cannot open $url");
        }
        $version = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('~\A(?:[^/]+/)?style\.css\z~', $zip->getNameIndex($i))) {
                preg_match('/^Version:\s*(\S+)/mi', $zip->getFromIndex($i, 8192), $match);
                $version = $match[1] ?? null;
                break;
            }
        }
        $zip->close();
        if ($version !== iro_project_tag_version($tag)) {
            throw new RuntimeException("$url contains style.css version '$version', expected $tag");
        }
        return array(
            'tag' => $tag,
            'prerelease' => $release['isPrerelease'],
            'asset' => $asset,
            'sha256' => hash_file('sha256', $path),
        );
    } finally {
        unlink($path);
    }
}

$pages = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$stable = $preview = null;
foreach ($pages as $page) {
    $repo = $page['data']['repository'];
    foreach ($repo['releases']['nodes'] as $release) {
        $version = iro_project_tag_version($release['tagName']);
        if ($release['isDraft'] || !$version) {
            continue;
        }
        if (!$release['isPrerelease'] && $release['tagName'] === ($repo['latestRelease']['tagName'] ?? null)) {
            $stable = $release;
        }
        $order = $preview ? version_compare($version, iro_project_tag_version($preview['tagName'])) : 1;
        if ($order > 0 || ($order === 0 && $preview['isPrerelease'] && !$release['isPrerelease'])) {
            $preview = $release;
        }
    }
}

$entries = $packages = array();
foreach (array('stable' => $stable, 'preview' => $preview) as $channel => $release) {
    $entries[$channel] = $release ? ($packages[$release['tagName']] ??= release_entry($release)) : null;
}
echo json_encode($entries, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
