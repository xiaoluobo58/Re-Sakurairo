<?php

namespace Sakura\API;

class Bilibili
{
    private $uid;
    private $cookies;

    public function __construct()
    {
        $this->uid = iro_opt('bilibili_id');
        $this->cookies = iro_opt('bilibili_cookie');
    }
    /**
     * 获取Bilibili用户追番列表
     * @param integer $type 
     * @param integer $page 页数
     * @author siroi <mrgaopw@hotmail.com>
     * @author KotoriK
     */
    function fetch_api(int $type, int $page = 1)
    {
        $uid = $this->uid;
        $cookies = $this->cookies;
        $url = add_query_arg(array(
            'type' => $type,
            'pn' => $page,
            'ps' => 15,
            'follow_status' => 0,
            'vmid' => $uid,
        ), 'https://api.bilibili.com/x/space/bangumi/follow/list');
        $args = array(
            'headers' => array(
                'Cookie' => $cookies,
                'Host' => 'api.bilibili.com',
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/78.0.3904.97'
            )
        );
        $response = wp_safe_remote_get($url, $args + array('timeout' => 10, 'limit_response_size' => 1024 * 1024));
        if (!is_wp_error($response)) {
            $response_body = json_decode(wp_remote_retrieve_body($response), true);
            return is_array($response_body) ? $response_body : array('code' => -1);
        }else{
            return array('code'=>-1);
        }
    }

    public function get_bgm_items($page = 1)
    {
        $page = max(1, (int) $page);
        $resp = $this->fetch_api(1, $page);
        $code = $resp['code'] ?? -1;
        switch ($code) {
            case -1://指示在网络请求阶段发生了错误
                return "<div>" . __('Backend error', 'sakurairo') . "</div>";
            case 0: {
                    $bgm = is_array($resp['data'] ?? null) ? $resp['data'] : array();
                    $total = max(0, (int) ($bgm['total'] ?? 0));
                    $totalpage = $total > 0 ? (int) ceil($total / 15) : 1;
                    if ($page >= $totalpage) {
                        $next = "<span>"  . __('Following ', 'sakurairo') . $total . __(' anime.', 'sakurairo') . "</span>";
                    } else {
                        $next = Bilibili::anchor_pagination_next(add_query_arg(array(
                            'page' => ++$page,
                            '_wpnonce' => wp_create_nonce('wp_rest'),
                        ), rest_url('sakura/v1/bangumi/bilibili')));
                    }
                    $lists = is_array($bgm['list'] ?? null) ? $bgm['list'] : array();
                    $html = "";
                    foreach ((array)$lists as $item) {
                        $percent = Bilibili::get_percent($item);
                            $html .= Bilibili::bangumi_item($item, $percent);
                    }
                    $html .= '<br><div id="template-pagination">' . $next . '</div>';
                    return $html;
                }
            case 53013: //用户隐私设置未公开
                //TODO:制作错误页面
                return "<div>" . __('The author seems to have hidden their bangumi list.', 'sakurairo') . "</div>";
            default:
                return "<div>" . __('Backend error', 'sakurairo') . "</div>";
        }
    }

    public function get_bfv_items($page = 1)
    {
        $page = max(1, (int) $page);
        $resp = $this->fetch_api(2, $page);
        $code = $resp['code'] ?? -1;
        switch ($code) {
            case 0: {
                    $bgm = is_array($resp['data'] ?? null) ? $resp['data'] : array();
                    $total = max(0, (int) ($bgm['total'] ?? 0));
                    $totalpage = $total > 0 ? (int) ceil($total / 15) : 1;
                    if ($page >= $totalpage) {
                        $next = '<span>共追剧' . $total . '部，继续加油吧！٩(ˊᗜˋ*)و</span>';
                    } else {
                        $next = Bilibili::anchor_pagination_next(add_query_arg(array(
                            'page' => ++$page,
                            '_wpnonce' => wp_create_nonce('wp_rest'),
                        ), rest_url('sakura/v1/movies/bilibili')));
                    }
                    $lists = is_array($bgm['list'] ?? null) ? $bgm['list'] : array();
                    $html = "";
                    foreach ((array)$lists as $item) {
                        $percent = Bilibili::get_percent($item);
                        $html .= Bilibili::bangumi_item($item, $percent);
                    }
                    $html .= '<br><div id="template-pagination">' . $next . '</div>';
                    return $html;
                }
            case -1:
                return "<div>" . __('Backend error', 'sakurairo') . "</div>";
            case 53013:
                return "<div>" . __('The author seems to have hidden their bangumi list.', 'sakurairo') . "</div>";
            default:
                return "<div>" . __('Backend error', 'sakurairo') . "</div>";
        }
    }
    private static function anchor_pagination_next(string $href)
    {
        return '<a class="pagination-next" data-href="' . esc_url($href) . '"><i class="fa-solid fa-guitar"></i>' . __('Load More', 'sakurairo') . '</a>';
    }
    private static function bangumi_item(array $item, $percent)
    {
        $season_id = absint($item['season_id'] ?? 0);
        $cover = esc_url(str_replace('http://', 'https://', (string) ($item['cover'] ?? '')));
        $title = (string) ($item['title'] ?? '');
        $evaluate = (string) ($item['evaluate'] ?? '');
        $episode = (string) ($item['new_ep']['index_show'] ?? '');
        $percent = min(100, max(0, (float) $percent));

        return '<div class="column">' .
            '<a class="bangumi-item" href="' . esc_url('https://bangumi.bilibili.com/anime/' . $season_id . '/') . '" target="_blank" rel="nofollow">'
            . lazyload_img($cover, 'bangumi-image', array('alt' => $title, 'referrerpolicy' => 'no-referrer')) .
            '<div class="bangumi-info">' .
            '<h3 class="bangumi-title" title="' . esc_attr($title) . '">' . esc_html($title) . '</h3>' .
            '<div class="bangumi-summary"> ' . esc_html($evaluate) . ' </div>' .
            '<div class="bangumi-status">' .
            '<div class="bangumi-status-bar" style="width: ' . esc_attr($percent) . '%"></div>' .
            '<p>' . esc_html($episode) . '</p>' .
            '</div>' .
            '</div>' .
            '</a>' .
            '</div>';
    }
    private static function get_percent(array $item)
    {
        $percent = 0;
        $progress_text = (string) ($item['progress'] ?? '');
        $matches_new = array();
        if (preg_match('/看完/m', $progress_text, $matches_finish)) {
            $percent = 100;
        } else {
            preg_match('/第(\d+)./m', $progress_text, $matches_progress);
            if (isset($item['new_ep']['index_show'])) {
                preg_match('/第(\d+)./m', (string) $item['new_ep']['index_show'], $matches_new);
            }
            if (isset($matches_progress[1])) {
                $progress = is_numeric($matches_progress[1]) ? $matches_progress[1] : 0;
            } else {
                $progress = 0;
            }
            $total = (isset($matches_new[1]) && is_numeric($matches_new[1])) ? (float) $matches_new[1] : (float) ($item['total_count'] ?? 0);
            if ($total == 0) {
                //电影类剧集$total可能得到0
                $percent = 0;
            } else {
                $percent = min(100, max(0, $progress / $total * 100));
            }
        }
        return $percent;
    }
}
