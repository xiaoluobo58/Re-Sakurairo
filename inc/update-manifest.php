<?php

// Shared by the release workflow and the WordPress updater.
function iro_project_tag_version($tag): ?string
{
    return is_string($tag) && preg_match('/\Av?(\d+(?:\.\d+)+(?:[.-][a-z0-9]+)*)\z/i', $tag, $match)
        ? $match[1] : null;
}

function iro_project_asset_name($name): bool
{
    return is_string($name) && preg_match('/\ARe[-_]Sakurairo(?:[-_.][a-z0-9_.-]*)?\.zip\z/i', $name);
}

function iro_project_package_url(string $tag, ?string $asset): string
{
    return $asset === null
        ? IRO_PROJECT_URL . '/archive/refs/tags/' . rawurlencode($tag) . '.zip'
        : IRO_PROJECT_URL . '/releases/download/' . rawurlencode($tag) . '/' . rawurlencode($asset);
}
