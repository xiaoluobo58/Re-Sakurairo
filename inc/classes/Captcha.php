<?php

declare(strict_types=1);

namespace Sakura\API;

class Captcha
{
    public const MINT_THROTTLED = 1;
    public const MINT_UNAVAILABLE = 2;

    private const CHALLENGE_TTL = 120;
    private const MINT_WINDOW = 600;
    private const MINT_PREFIX = 'sakurairo_captcha_mint_';

    /**
     * Uses the address supplied by the web server. Proxy integrations may supply
     * a client IP with sakurairo_captcha_client_ip after validating the proxy.
     */
    private function client_ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $client_ip = apply_filters('sakurairo_captcha_client_ip', $ip);

        if (!is_string($client_ip) || !filter_var($client_ip, FILTER_VALIDATE_IP)) {
            $client_ip = $ip;
        }
        return filter_var($client_ip, FILTER_VALIDATE_IP) ? inet_pton($client_ip) : '';
    }

    private static function mint_window_prefix(): string
    {
        return self::MINT_PREFIX . sprintf('%010d', intdiv(time(), self::MINT_WINDOW)) . '_';
    }

    private function reserve_mint(): int
    {
        global $wpdb;

        $limit = max(1, (int) apply_filters('sakurairo_captcha_mint_limit', 30));
        $key = self::mint_window_prefix() . hash('sha256', $this->client_ip());
        // Use the unique option name and a conditional update to serialize reservations across workers.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, '1', 'no')",
            $key
        ));
        if ($inserted === false) {
            return self::MINT_UNAVAILABLE;
        }
        if ($inserted === 1) {
            return 0;
        }

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE $wpdb->options SET option_value = CAST(option_value AS UNSIGNED) + 1
            WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            $key,
            $limit
        ));
        return match ($updated) {
            1 => 0,
            0 => self::MINT_THROTTLED,
            default => self::MINT_UNAVAILABLE,
        };
    }

    public static function clear_expired_mint_counts(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "DELETE FROM $wpdb->options WHERE option_name LIKE %s AND option_name < %s",
            $wpdb->esc_like(self::MINT_PREFIX) . '%',
            self::mint_window_prefix()
        ));
    }

    private function mint_failure(int $code): array
    {
        return [
            'code' => $code,
            'data' => '',
            'msg'  => $code === self::MINT_THROTTLED
                ? __('Too many captcha requests. Please try again later.', 'sakurairo')
                : __('Captcha is unavailable. Please try again later.', 'sakurairo'),
            'id'   => '',
            'time' => 0,
        ];
    }

    /**
     * create_captcha_img
     *
     * @return array
     */
    public function create_captcha_img(): array
    {
        $font = get_template_directory() . '/inc/KumoFont.ttf';
        if (!function_exists('imagettftext') || !is_readable($font)) {
            return $this->mint_failure(self::MINT_UNAVAILABLE);
        }
        $reservation = $this->reserve_mint();
        if ($reservation !== 0) {
            return $this->mint_failure($reservation);
        }

        //动态计算验证码难度
        $level = max(0, min(100, (float) iro_opt('iro_captcha_level'))) / 100;
        $conf = array(
          'noise' => (int)(700 + 500 * $level),
          'curves' => (int)(8 + 6 * $level),
          'quality' => (int)(100 - 40 * $level)
        );
        
        $captcha_answer = (string) random_int(1000, 9999);
        //创建画布
        $image = imagecreatetruecolor(210, 60);
        //填充背景色
        $color = imagecolorallocate($image, mt_rand(200, 255), mt_rand(200, 255), mt_rand(200, 255));
        imagefill($image, 0, 0, $color);

        //绘制文字
        foreach (str_split($captcha_answer) as $i => $char) {
            $color = imagecolorallocate($image, mt_rand(0, 150), mt_rand(0, 150), mt_rand(0, 150));
            $x = 45 * $i + 20;
            $y = 30 + mt_rand(-5, 5);
            imagettftext($image, 24, mt_rand(-25, 25), $x, $y, $color, $font, $char);
        }
        
        //添加噪点
        for ($i = 0; $i < $conf['noise']; $i++) {
            $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagesetpixel($image, mt_rand(0, 210), mt_rand(0, 60), $color);
        }
        
        // 添加贝塞尔曲线
        for ($i = 0; $i < $conf['curves']; $i++) {
            $color = imagecolorallocate($image, mt_rand(50,150), mt_rand(50, 150), mt_rand(50, 150));
            
            // 贝塞尔曲线控制点
            $x1 = mt_rand(0, 210);
            $x2 = mt_rand(0, 210);
            $cx1 = mt_rand(0, 210);
            $cx2 = mt_rand(0, 210);
            $y1 = mt_rand(0, 60);
            $y2 = mt_rand(0, 60);
            $cy1 = mt_rand(0, 60);
            $cy2 = mt_rand(0, 60);
            
            // 绘制贝塞尔曲线
            for ($t = 0; $t <= 1; $t += 0.01) {
                $xt = (int)((1 - $t) * (1 - $t) * (1 - $t) * $x1 + 3 * (1 - $t) * (1 - $t) * $t * $cx1 + 3 * (1 - $t) * $t * $t * $cx2 + $t * $t * $t * $x2);
                $yt = (int)((1 - $t) * (1 - $t) * (1 - $t) * $y1 + 3 * (1 - $t) * (1 - $t) * $t * $cy1 + 3 * (1 - $t) * $t * $t * $cy2 + $t * $t * $t * $y2);
                imagesetpixel($image, $xt, $yt, $color);
            }
        }
        //启用高斯模糊，进一步降低清晰度
        imagefilter($image, IMG_FILTER_GAUSSIAN_BLUR);
        
        ob_start();
        $encoded = imagejpeg($image, null, $conf['quality']);
        $captchaimg = ob_get_clean();
        if (!$encoded || !$captchaimg) {
            return $this->mint_failure(self::MINT_UNAVAILABLE);
        }

        $timestamp = time();
        $token = bin2hex(random_bytes(16));
        $saved = set_transient(
            'sakurairo_captcha_' . $token,
            array(
                'answer' => $captcha_answer,
                'time'   => $timestamp,
            ),
            self::CHALLENGE_TTL
        );
        if (!$saved) {
            return $this->mint_failure(self::MINT_UNAVAILABLE);
        }
        return [
            'code' => 0,
            'data' => 'data:image/jpeg;base64,' . base64_encode($captchaimg),
            'msg' => '',
            'id' => $token,
            'time' => $timestamp,
        ];
    }


    public function check_captcha_post(array $fields, string $answer_field): array
    {
        $answer = $fields[$answer_field] ?? '';
        $timestamp = $fields['timestamp'] ?? '';
        $token = $fields['id'] ?? '';

        return $this->check_captcha(
            is_string($answer) ? trim(wp_unslash($answer)) : '',
            is_string($timestamp) && ctype_digit($timestamp) ? (int) $timestamp : 0,
            is_string($token) ? wp_unslash($token) : ''
        );
    }

    public function check_captcha(string $captcha, int $timestamp, string $id): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id) || $timestamp <= 0) {
            return [
                'code' => 3,
                'data' => '',
                'msg'  => __('Bad Request.', 'sakurairo'),
            ];
        }

        $current_time = time();
        if ($timestamp <= $current_time - self::CHALLENGE_TTL || $timestamp > $current_time) {
            return [
                'code' => 2,
                'data' => '',
                'msg'  => __('Captcha timeout.', 'sakurairo'),
            ];
        }

        $key = 'sakurairo_captcha_' . $id;
        $stored = get_transient($key);
        // Only the worker that deletes the saved challenge may compare the answer.
        if (!is_array($stored) || ($stored['time'] ?? null) !== $timestamp
            || !is_string($stored['answer'] ?? null) || !delete_transient($key)) {
            return [
                'code' => 3,
                'data' => '',
                'msg'  => __('Have you modified the captcha code data? Or refresh the captcha and try again?', 'sakurairo'),
            ];
        }

        if (strlen($captcha) === 4 && hash_equals($stored['answer'], $captcha)) {
            return [
                'code' => 5,
                'data' => '',
                'msg'  => __('Captcha check passed.', 'sakurairo'),
            ];
        }

        return [
            'code' => 1,
            'data' => '',
            'msg'  => __('Captcha incorrect.', 'sakurairo'),
        ];
    }
}
