<?php

namespace Sakura\API;

class QQ
{
    public const AVATAR_URL = 'https://q2.qlogo.cn/headimg_dl?dst_uin={qq}&spec=100';
    public const FALLBACK_NAME = 'QQ用户';
    private const TOKENS = ['{qq}', '$qq', '%qq%'];
    private const MAX_IMAGE_BYTES = 262144;

    public static function number($value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        return preg_match('/^[1-9][0-9]{4,9}$/D', $value) ? $value : '';
    }

    public static function comment_number(\WP_Comment $comment): string
    {
        $qq = self::number(get_comment_meta($comment->comment_ID, 'new_field_qq', true));
        // Older failed lookups sometimes left only a matching author and QQ email.
        if (!$qq && !$comment->user_id) {
            $author = self::number($comment->comment_author);
            if ($author && strcasecmp($comment->comment_author_email, $author . '@qq.com') === 0) {
                return $author;
            }
        }
        return $qq;
    }

    public static function display_name(string $name, \WP_Comment $comment): string
    {
        $qq = self::comment_number($comment);
        if ($qq && (trim($comment->comment_author) === '' || str_contains($name, $qq))) {
            return self::FALLBACK_NAME;
        }
        return $name;
    }

    public static function avatar_url(string $qq): string
    {
        return str_replace('{qq}', rawurlencode($qq), self::AVATAR_URL);
    }

    // Only substitute a number in the path or query of a fixed HTTPS host.
    public static function nickname_url(string $template, string $qq): string
    {
        $template = trim($template);
        if (!preg_match('~^https://[a-z0-9.-]+(?::443)?[/?]~i', $template) || str_contains($template, '#')) {
            return '';
        }
        $url = str_replace(self::TOKENS, $qq, $template, $count);
        return $count && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    private static function nickname($data, string $path, string $qq): string
    {
        if (!is_array($data) || !empty($data['error'])
            || (isset($data['success']) && !$data['success'])
            || (isset($data['code']) && !in_array($data['code'], [0, 1, 200, '0', '1', '200'], true))) {
            return '';
        }
        $paths = $path !== '' ? [$path] : ['name', 'nickname', 'nick', 'data.name', 'data.nickname', 'data.nick', 'data'];
        foreach ($paths as $key) {
            $value = $data;
            foreach (explode('.', $key) as $part) {
                $value = is_array($value) ? ($value[$part] ?? null) : null;
            }
            if (!is_string($value)) {
                continue;
            }
            $name = sanitize_text_field($value);
            if ($name !== '' && !self::number($name) && !str_contains($name, $qq) && mb_strlen($name) <= 245) {
                return $name;
            }
        }
        return '';
    }

    public static function get_qq_info($value): array
    {
        $qq = self::number($value);
        if (!$qq) {
            return ['status' => 400, 'success' => false, 'message' => 'Invalid QQ number.'];
        }

        $url = self::nickname_url((string) iro_opt('qq_nickname_api', ''), $qq);
        $name = '';
        if ($url !== '') {
            $path = trim((string) iro_opt('qq_nickname_path', ''));
            $key = 'iro_qq_name_' . wp_hash($url . '|' . $path);
            $name = get_transient($key);
            if ($name === false) {
                $response = wp_safe_remote_get($url, [
                    'timeout' => 4, 'redirection' => 0, 'limit_response_size' => 65536,
                    'headers' => ['Accept' => 'application/json'],
                ]);
                $name = '';
                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                    $data = json_decode(wp_remote_retrieve_body($response), true);
                    $name = self::nickname($data, $path, $qq);
                }
                set_transient($key, $name, $name === '' ? MINUTE_IN_SECONDS : HOUR_IN_SECONDS);
            }
        }

        // The bundled legacy client also expects a successful response and both fields.
        return [
            'status' => 200, 'success' => true, 'message' => 'success',
            'avatar' => self::avatar_url($qq),
            'name' => $name !== '' ? $name : self::FALLBACK_NAME,
        ];
    }

    public static function public_comment(\WP_Comment $comment): bool
    {
        if (!$comment->comment_post_ID || (string) $comment->comment_approved !== '1' || sakurairo_comment_is_private($comment)) {
            return false;
        }
        $post = get_post($comment->comment_post_ID);
        return $post && $post->post_password === '' && is_post_publicly_viewable($post);
    }

    public static function avatar_data(array $args, $comment): array
    {
        if (!$comment instanceof \WP_Comment || !empty($args['force_default'])) {
            return $args;
        }
        $qq = self::comment_number($comment);
        if (!$qq || !self::public_comment($comment)) {
            return $args;
        }
        $args['found_avatar'] = true;
        $args['url'] = iro_opt('qq_avatar_link', 'proxy') === 'direct'
            ? self::avatar_url($qq)
            : add_query_arg('comment_id', $comment->comment_ID, rest_url('sakura/v1/qqinfo/avatar'));
        return $args;
    }

    public static function avatar_response(\WP_REST_Request $request)
    {
        $comment = get_comment($request->get_param('comment_id'));
        if (!$comment || !self::public_comment($comment) || !($qq = self::comment_number($comment))) {
            return new \WP_Error('qq_avatar_missing', 'Avatar not found.', ['status' => 404]);
        }

        // Expiring WordPress cache avoids publicly addressable files and handles multisite.
        $key = 'iro_qq_avatar_' . wp_hash($qq);
        $cached = get_transient($key);
        if ($cached === false) {
            $remote = wp_safe_remote_get(self::avatar_url($qq), [
                'timeout' => 5, 'redirection' => 2, 'limit_response_size' => self::MAX_IMAGE_BYTES + 1,
            ]);
            $bytes = wp_remote_retrieve_body($remote);
            $info = wp_remote_retrieve_response_code($remote) === 200 && strlen($bytes) <= self::MAX_IMAGE_BYTES
                ? @getimagesizefromstring($bytes) : false;
            if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
                return new \WP_Error('qq_avatar_unavailable', 'Avatar unavailable.', ['status' => 502]);
            }
            $cached = ['mime' => $info['mime'], 'body' => base64_encode($bytes)];
            set_transient($key, $cached, 7 * DAY_IN_SECONDS);
        }
        return new \WP_REST_Response($cached['body'], 200, [
            'Content-Type' => $cached['mime'],
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public static function serve_avatar($served, $response, $request)
    {
        if (!$served && $request->get_route() === '/sakura/v1/qqinfo/avatar'
            && $response->get_status() === 200 && $request->get_method() === 'GET'
            && is_string($response->get_data()) && str_starts_with($response->get_headers()['Content-Type'] ?? '', 'image/')) {
            echo base64_decode($response->get_data());
            return true;
        }
        return $served;
    }
}
