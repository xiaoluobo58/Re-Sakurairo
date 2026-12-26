<?php
/**
 * @Author: fuukei
 * @Date:   2022-03-13 18:16:15
 * @Last Modified by: nicocatxzc
 * @Last Modified time: 2025-01-15 11:25:30
 */


/**
 * Classes
 */
include_once('classes/Aplayer.php');
include_once('classes/Bilibili.php');
include_once('classes/Cache.php');
include_once('classes/Images.php');
include_once('classes/gallery.php');
include_once('classes/QQ.php');
include_once('classes/Captcha.php');
include_once('classes/MyAnimeList.php');
include_once('classes/BilibiliFavList.php');
include_once('classes/BilibiliFavListCron.php');
include_once('classes/bangumi.php');
include_once('classes/Steam.php');
use Sakura\API\QQ;
use Sakura\API\Cache;
use Sakura\API\Captcha;
use Sakura\API\BilibiliFavListCron;

add_action('wp_scheduled_delete', [Captcha::class, 'clear_expired_mint_counts']);

/**
 * Router
 */
add_action('rest_api_init', function () {
    register_rest_route('sakura/v1', '/image/upload', array(
        'methods' => 'POST',
        'callback' => 'upload_image',
        'permission_callback' => 'sakura_image_upload_permission_check'
    )
    );
    register_rest_route('sakura/v1', '/cache_search/json', array(
        'methods' => 'GET',
        'callback' => 'cache_search_json',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/gallery', array(
        'methods' => 'GET',
        'callback' => function (WP_REST_Request $request) {
            if (!sakura_external_api_rate_limit('gallery', 120, 60)) {
                return sakura_external_api_rate_limited_response();
            }
            return (new \Sakura\API\gallery())->get_image($request);
        },
        'permission_callback' => '__return_true'
    )
    );
    // register_rest_route('sakura/v1', '/database/update', array(
    //     'methods' => 'GET',
    //     'callback' => 'update_database',
    //     'permission_callback'=>'__return_true'
    // ));
    register_rest_route('sakura/v1', '/qqinfo/json', [
        'methods' => 'GET',
        'callback' => 'get_qq_info',
        'permission_callback' => 'sakura_verify_rest_request_nonce',
        'args' => ['qq' => ['type' => 'string', 'required' => true]],
    ]);
    register_rest_route('sakura/v1', '/qqinfo/avatar', [
        'methods' => 'GET',
         'callback' => function (WP_REST_Request $request) {
             if (!sakura_external_api_rate_limit('qqavatar', 120, 60)) {
                 return sakura_external_api_rate_limited_response();
             }
             return QQ::avatar_response($request);
         },
        'permission_callback' => '__return_true', // The callback checks visibility before reading any cached image.
        'args' => ['comment_id' => ['type' => 'integer', 'required' => true, 'minimum' => 1]],
    ]);
    add_filter('rest_pre_serve_request', [QQ::class, 'serve_avatar'], 10, 3);
    register_rest_route('sakura/v1', '/bangumi/bilibili', array(
        'methods' => 'POST',
        'callback' => 'bgm_bilibili',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/bangumi', array(
        'methods' => 'POST',
        'callback' => 'bgm_bangumi',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/steam', array(
        'methods' => 'POST',
        'callback' => 'steam_library',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/movies/bilibili', array(
        'methods' => 'POST',
        'callback' => 'bfv_bilibili',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/favlist/bilibili', array(
        'methods' => 'GET',
        'callback' => 'favlist_bilibili',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/favlist/bilibili/folders', array(
        'methods' => 'GET',
        'callback' => 'favlist_bilibili_folders',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/meting/aplayer', array(
        'methods' => 'GET',
        'callback' => 'meting_aplayer',
        'permission_callback' => '__return_true'
    )
    );
    register_rest_route('sakura/v1', '/captcha/create', array(
        'methods' => 'GET',
        'callback' => 'create_CAPTCHA',
        'permission_callback' => '__return_true'
    )
    );
    // ChatGPT test route
    register_rest_route('sakura/v1', '/chatgpt', array(
        'methods' => 'GET',
        'callback' => 'chatgpt_summarize',
        'permission_callback' => function () {
            return current_user_can('manage_options');
        }
     ));

    // 添加复杂名词注释API
    register_rest_route('sakura/v1', '/chatgpt/annotate', array(
        'methods' => 'GET',
        'callback' => 'chatgpt_annotate_terms',
        'permission_callback' => function () {
            return current_user_can('manage_options');
        }
    ));
    // 归档页信息
    register_rest_route('sakura/v1', '/archive_info', array(
        'methods' => 'GET',
        'callback' => function (){
            if (!sakura_external_api_rate_limit('archive_info', 30, 60)) {
                return sakura_external_api_rate_limited_response();
            }
            $time_archive = get_transient('time_archive');
            if ($time_archive === false) {
                $time_archive = get_archive_info();
                set_transient('time_archive',$time_archive,30);
            }
            return $time_archive;
        },
        'permission_callback' => '__return_true'
    )
    );
});

require_once ('chatgpt/hooks.php');
require_once ('chatgpt/chatgpt.php');

function sakura_get_rest_request_nonce(WP_REST_Request $request)
{
    $nonce = $request->get_header('X-WP-Nonce');
    if (!$nonce) {
        $nonce = $request->get_param('_wpnonce');
    }

    return $nonce ? sanitize_text_field(wp_unslash($nonce)) : '';
}

function sakura_verify_rest_request_nonce(WP_REST_Request $request)
{
    $nonce = sakura_get_rest_request_nonce($request);
    return $nonce && wp_verify_nonce($nonce, 'wp_rest');
}

/**
 * Lightweight per-IP throttle for endpoints that proxy third-party APIs.
 * WordPress nonces are exposed to the front end and therefore do not limit
 * how often an anonymous browser can make these requests.
 */
function sakura_external_api_rate_limit(string $bucket, int $limit = 60, int $window = 60): bool
{
    $ip = function_exists('get_the_user_ip') ? get_the_user_ip() : '';
    $slot = (int) floor(time() / max(1, $window));
    $key = 'sakura_ext_rl_' . md5($bucket . '|' . $ip . '|' . $slot);
    $count = (int) get_transient($key);
    if ($count >= $limit) {
        return false;
    }
    set_transient($key, $count + 1, max(2, $window + 1));
    return true;
}

function sakura_external_api_rate_limited_response(): WP_Error
{
    return new WP_Error(
        'sakura_rate_limited',
        __('Too many requests. Please try again later.', 'sakurairo'),
        array('status' => 429)
    );
}

/**
 * Return the configured account's Bilibili folder IDs. Caching this list also
 * prevents random folder IDs from creating unbounded cache keys and upstream
 * requests on the public folder-item endpoint.
 */
function sakura_bilibili_folder_ids(): ?array
{
    $folders_data = BilibiliFavListCron::get_cache('bilibili_favlist_folders');
    if ($folders_data === false) {
        $lock_key = 'bilibili_favlist_folders_lock';
        if (get_transient($lock_key)) {
            return null;
        }
        set_transient($lock_key, 1, 20);
        try {
            $bgm = new \Sakura\API\BilibiliFavList();
            $folders_resp = $bgm->fetch_folder_api();
            $folders_data = is_array($folders_resp) && isset($folders_resp['data']) && is_array($folders_resp['data'])
                ? $folders_resp['data']
                : array('list' => array());
            // Cache failures briefly too, so a transient upstream failure cannot
            // be amplified by repeated random requests.
            set_transient(
                'bilibili_favlist_folders',
                $folders_data,
                isset($folders_resp['data']) ? BilibiliFavListCron::CACHE_EXPIRY : MINUTE_IN_SECONDS
            );
        } finally {
            delete_transient($lock_key);
        }
    }

    $ids = array();
    $folder_list = is_array($folders_data) && isset($folders_data['list']) && is_array($folders_data['list'])
        ? $folders_data['list']
        : array();
    foreach ($folder_list as $folder) {
        $id = absint(is_array($folder) ? ($folder['id'] ?? 0) : 0);
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

function sakura_image_upload_permission_check(WP_REST_Request $request)
{
    if (!is_user_logged_in()) {
        return new WP_Error(
            'rest_forbidden',
            __('Authentication required to upload images.', 'sakurairo'),
            array('status' => rest_authorization_required_code())
        );
    }

    if (!sakura_verify_rest_request_nonce($request)) {
        return new WP_Error(
            'rest_forbidden',
            __('Unauthorized client.', 'sakurairo'),
            array('status' => 403)
        );
    }

    // 上传接口只应对具备 upload_files 能力的账户开放；订阅者等低权限账户即使能登录并取得 nonce，也不应能调用图床。
    if (!current_user_can('upload_files')) {
        return new WP_Error(
            'rest_forbidden',
            __('You are not allowed to upload files.', 'sakurairo'),
            array('status' => rest_authorization_required_code())
        );
    }

    return true;
}

function chatgpt_summarize(WP_REST_Request $request)
{
    $post_id = $request->get_param('post_id');
    $post = get_post($post_id);
    if(!$post) {
        return new WP_REST_Response("Invalid post ID", 400);
    }
    $excerpt = IROChatGPT\summon_article_excerpt($post);
    return new WP_REST_Response($excerpt, 200);
}

function chatgpt_annotate_terms(WP_REST_Request $request)
{
    $post_id = $request->get_param('post_id');
    $post = get_post($post_id);
    if(!$post) {
        return new WP_REST_Response("Invalid post ID", 400);
    }

    // 调用管理页面中的注释生成函数
    $result = IROChatGPT\generate_annotations_for_post($post_id);

    // 查询结果以确认是否保存成功
    $saved_data = get_post_meta($post_id, 'iro_chatgpt_annotations', true);
    $success_message = "注释生成" . ($result ? "成功" : "失败") .
                      "。已保存数据: " . (is_array($saved_data) ? count($saved_data) . " 个注释" : "无");

    if ($result) {
        return new WP_REST_Response($success_message, 200);
    } else {
        return new WP_REST_Response($success_message, 500);
    }
}

/**
 * Image uploader response
 */
function upload_image(WP_REST_Request $request)
{
    // see: https://developer.wordpress.org/rest-api/requests/

    // handle file params $file === $_FILES
    /**
     * curl \
     *   -F "filecomment=This is an img file" \
     *   -F "cmt_img_file=@screenshot.jpg" \
     *   https://dev.2heng.xin/wp-json/sakura/v1/image/upload
     */
    // $file = $request->get_file_params();
    if (!sakura_verify_rest_request_nonce($request)) {
        $output = array(
            'status' => 403,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        $result = new WP_REST_Response($output, 403);
        $result->set_headers(array('Content-Type' => 'application/json'));
        return $result;
    }
    if (!sakura_external_api_rate_limit('image_upload', 20, 60)) {
        return sakura_external_api_rate_limited_response();
    }
    $images = new \Sakura\API\Images();
    $files = $request->get_file_params();
    $file = isset($files['cmt_img_file']) && is_array($files['cmt_img_file']) ? $files['cmt_img_file'] : array();
    $tmp_name = isset($file['tmp_name']) ? $file['tmp_name'] : '';
    $file_size = isset($file['size']) ? (int) $file['size'] : 0;
    $file_error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
    $file_type = isset($file['name']) ? wp_check_filetype_and_ext($tmp_name, sanitize_file_name($file['name'])) : array();
    // 图床上传必须限制为真实的小型图片，避免把任意文件或超大文件转发给第三方。
    if ($file_error !== UPLOAD_ERR_OK || empty($tmp_name) || !is_readable($tmp_name)
        || $file_size <= 0 || $file_size > 10 * 1024 * 1024
        || empty($file_type['type']) || strpos($file_type['type'], 'image/') !== 0) {
        return new WP_REST_Response(array(
            'status' => 400,
            'success' => false,
            'message' => 'Missing, oversized, or invalid image upload.'
        ), 400);
    }
    switch (iro_opt("img_upload_api")) {
        case 'imgur':
            $image = file_get_contents($tmp_name);
            $API_Request = $images->Imgur_API($image);
            break;
        case 'smms':
            $image = $files;
            $API_Request = $images->SMMS_API($image);
            break;
        case 'chevereto':
            $image = file_get_contents($tmp_name);
            $API_Request = $images->Chevereto_API($image);
            break;
        case 'lsky':
            $image = $files;
            $API_Request = $images->LSKY_API($image);
            break;
        default:
            return new WP_REST_Response(array(
                'status' => 400,
                'success' => false,
                'message' => 'Image upload provider is not configured.'
            ), 400);
    }

    if (!is_array($API_Request) || !isset($API_Request['status'])) {
        return new WP_REST_Response(array(
            'status' => 502,
            'success' => false,
            'message' => 'Image upload provider returned an invalid response.'
        ), 502);
    }
    $result = new WP_REST_Response($API_Request, $API_Request['status']);
    $result->set_headers(array('Content-Type' => 'application/json'));
    return $result;
}

/*
 * update database rest api
 * @rest api接口路径：https://sakura.2heng.xin/wp-json/sakura/v1/database/update
 */
// function update_database() {
//     if (iro_opt('random_graphs_options') == "webp_optimization") {
//         $output = Cache::update_database();
//         $result = new WP_REST_Response($output, 200);
//         return $result;
//     } else {
//         return new WP_REST_Response("Invalid access", 200);
//     }
// }

/*
 * 定制实时搜索 rest api
 * @rest api接口路径：https://sakura.2heng.xin/wp-json/sakura/v1/cache_search/json
 * @可在cache_search_json()函数末尾通过设置 HTTP header 控制 json 缓存时间
 */
function cache_search_json(WP_REST_Request $request)
{
    $search_comments = (bool) iro_opt('live_search_comment');
    if (!sakura_verify_rest_request_nonce($request)) {
        $output = array(
            'status' => 403,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        $result = new WP_REST_Response($output, 403);
    } elseif (!sakura_external_api_rate_limit('cache_search', 30, 60)) {
        return sakura_external_api_rate_limited_response();
    } else {
        $result = new WP_REST_Response(Cache::search_json(), 200);
    }
    $result->set_headers(
        array(
            'Content-Type' => 'application/json',
            'Cache-Control' => $search_comments || is_user_logged_in() ? 'no-store' : 'max-age=3600',
        )
    );
    return $result;
}

function get_qq_info(WP_REST_Request $request)
{
    if (!sakura_external_api_rate_limit('qqinfo', 60, 60)) {
        return sakura_external_api_rate_limited_response();
    }
    $output = QQ::get_qq_info($request->get_param('qq'));
    return new WP_REST_Response($output, $output['status'], ['Cache-Control' => 'no-store']);
}

function bgm_bangumi(WP_REST_Request $request)
{
    if (!sakura_verify_rest_request_nonce($request)) {
        $response = array(
            'status' => 418,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        return new WP_REST_Response($response, 418);
    }
    if (!sakura_external_api_rate_limit('bangumi')) {
        return sakura_external_api_rate_limited_response();
    }
    $raw_user_id = $request->get_param('userID');
    $userID = is_scalar($raw_user_id) ? sanitize_text_field((string) $raw_user_id) : '';
    $raw_page = $request->get_param('page');
    $page = min(100, max(1, is_scalar($raw_page) ? absint($raw_page) : 1));
    $bgmList = new \Sakura\API\BangumiList();
    return $bgmList->get_bgm_items($userID, $page);
}

function bgm_bilibili(WP_REST_Request $request)
{
    if (!sakura_verify_rest_request_nonce($request)) {
        $output = array(
            'status' => 403,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        return new WP_REST_Response($output, 403);
    }
    if (!sakura_external_api_rate_limit('bangumi_bilibili')) {
        return sakura_external_api_rate_limited_response();
    }
    $raw_page = $request->get_param('page');
    $page = min(100, max(1, is_scalar($raw_page) ? absint($raw_page) : 1));
    $bgm = new \Sakura\API\Bilibili();
    $html = preg_replace("/\s+|\n+|\r/", ' ', $bgm->get_bgm_items($page));
    return new WP_REST_Response($html, 200);
}

function bfv_bilibili(WP_REST_Request $request)
{
    if (!sakura_verify_rest_request_nonce($request)) {
        $output = array(
            'status' => 403,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        return new WP_REST_Response($output, 403);
    }
    if (!sakura_external_api_rate_limit('movies_bilibili')) {
        return sakura_external_api_rate_limited_response();
    }
    $raw_page = $request->get_param('page');
    $page = min(100, max(1, is_scalar($raw_page) ? absint($raw_page) : 1));
    $bgm = new \Sakura\API\Bilibili();
    $html = preg_replace("/\s+|\n+|\r/", ' ', $bgm->get_bfv_items($page));
    return new WP_REST_Response($html, 200);
}

function steam_library(WP_REST_Request $request)
{
    if (!sakura_verify_rest_request_nonce($request)) {
        $response = array(
            'status' => 418,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        return new WP_REST_Response($response, 418);
    }
    if (!sakura_external_api_rate_limit('steam')) {
        return sakura_external_api_rate_limited_response();
    }
    $raw_page = $request->get_param('page');
    $page = min(100, max(1, is_scalar($raw_page) ? absint($raw_page) : 1));
    $SteamList = new \Sakura\API\Steam();
    return $SteamList->get_steam_items($page);
}

function favlist_bilibili(WP_REST_Request $request)
{
    if (!sakura_verify_rest_request_nonce($request)) {
        $output = array(
            'code' => 401,
            'message' => 'Unauthorized client.'
        );
        return new WP_REST_Response($output, 401);
    }

    if (!sakura_external_api_rate_limit('favlist_bilibili', 60, 60)) {
        return sakura_external_api_rate_limited_response();
    }

    // 获取请求参数
    $page = min(100, max(1, $request->get_param('page') ? intval($request->get_param('page')) : 1));
    $folder_id = $request->get_param('folder_id') ? absint($request->get_param('folder_id')) : 0;

    if (!$folder_id) {
        $output = array(
            'code' => 400,
            'message' => 'Missing folder_id parameter'
        );
        return new WP_REST_Response($output, 400);
    }

    $folder_ids = sakura_bilibili_folder_ids();
    if ($folder_ids === null) {
        return sakura_external_api_rate_limited_response();
    }
    if (!in_array($folder_id, $folder_ids, true)) {
        return new WP_REST_Response(array(
            'code' => 404,
            'message' => 'Unknown folder_id'
        ), 404);
    }

    try {
        // 缓存键名
        $cache_key = 'bilibili_favlist_' . $folder_id . '_' . $page;

        // 从缓存获取数据
        $folder_data = BilibiliFavListCron::get_cache($cache_key);

        $from_cache = $folder_data !== false;

        // 如果缓存不存在，则从API获取
        if ($folder_data === false) {
            // Avoid a cache stampede when many public clients request the same
            // uncached page at once.
            $lock_key = $cache_key . '_lock';
            if (get_transient($lock_key)) {
                return sakura_external_api_rate_limited_response();
            }
            set_transient($lock_key, 1, 20);
            try {
                $bgm = new \Sakura\API\BilibiliFavList();
                $folder_resp = $bgm->fetch_folder_item_api($folder_id, $page);

                if (!$folder_resp || !isset($folder_resp['data'])) {
                    throw new Exception('Failed to fetch folder items');
                }

                $folder_data = $folder_resp['data'];

                // 存入缓存
                set_transient($cache_key, $folder_data, BilibiliFavListCron::CACHE_EXPIRY);
                set_transient($cache_key . '_expire', time() + BilibiliFavListCron::CACHE_EXPIRY, BilibiliFavListCron::CACHE_EXPIRY);
            } finally {
                delete_transient($lock_key);
            }
        }

        $output = array(
            'code' => 0,
            'message' => 'success',
            'data' => $folder_data,
            'cache_info' => array(
                'from_cache' => $from_cache,
                'expires_in' => BilibiliFavListCron::get_cache_expiry($cache_key)
            )
        );
        return new WP_REST_Response($output, 200);

    } catch (Exception $e) {
        error_log('BilibiliFavList API error: ' . $e->getMessage());
        $output = array(
            'code' => 500,
            'message' => 'Failed to fetch folder items: ' . $e->getMessage()
        );
        return new WP_REST_Response($output, 500);
    }
}

function favlist_bilibili_folders(WP_REST_Request $request)
{
    if (!sakura_verify_rest_request_nonce($request)) {
        $output = array(
            'code' => 401,
            'message' => 'Unauthorized client.'
        );
        return new WP_REST_Response($output, 401);
    }

    if (!sakura_external_api_rate_limit('favlist_bilibili_folders', 30, 60)) {
        return sakura_external_api_rate_limited_response();
    }

    try {
        // 先尝试从缓存获取数据
        $folders_data = BilibiliFavListCron::get_cache('bilibili_favlist_folders');
        $from_cache = $folders_data !== false;

        // 如果没有缓存或缓存过期，则从API获取并更新缓存
        if ($folders_data === false) {
            $lock_key = 'bilibili_favlist_folders_lock';
            if (get_transient($lock_key)) {
                return sakura_external_api_rate_limited_response();
            }
            set_transient($lock_key, 1, 20);
            try {
                $bgm = new \Sakura\API\BilibiliFavList();
                $folders_resp = $bgm->fetch_folder_api();

                if (!$folders_resp) {
                    throw new Exception('Failed to fetch folders');
                }

                if (!isset($folders_resp['data']) || $folders_resp['data'] === null) {
                    throw new Exception('No folder data returned from API');
                }

                $folders_data = $folders_resp['data'];

                // 存入缓存
                set_transient('bilibili_favlist_folders', $folders_data, BilibiliFavListCron::CACHE_EXPIRY);
                set_transient('bilibili_favlist_folders_expire', time() + BilibiliFavListCron::CACHE_EXPIRY, BilibiliFavListCron::CACHE_EXPIRY);
            } finally {
                delete_transient($lock_key);
            }
        }

        $output = array(
            'code' => 0,
            'message' => 'success',
            'data' => $folders_data,
            'cache_info' => array(
                'from_cache' => $from_cache,
                'expires_in' => BilibiliFavListCron::get_cache_expiry('bilibili_favlist_folders')
            )
        );
        return new WP_REST_Response($output, 200);

    } catch (Exception $e) {
        error_log('BilibiliFavList Folders API error: ' . $e->getMessage());
        $output = array(
            'code' => 500,
            'message' => 'Failed to fetch folders: ' . $e->getMessage()
        );
        return new WP_REST_Response($output, 500);
    }
}

function meting_aplayer(WP_REST_Request $request)
{
    $raw_type = $request->get_param('type');
    $raw_id = $request->get_param('id');
    $raw_wpnonce = $request->get_param('_wpnonce');
    $raw_meting_nonce = $request->get_param('meting_nonce');
    $type = is_scalar($raw_type) ? sanitize_text_field((string) $raw_type) : '';
    $id = is_scalar($raw_id) ? sanitize_text_field((string) $raw_id) : '';
    $wpnonce = is_scalar($raw_wpnonce) ? sanitize_text_field((string) $raw_wpnonce) : null;
    $meting_nonce = is_scalar($raw_meting_nonce) ? sanitize_text_field((string) $raw_meting_nonce) : null;

    if (!in_array($type, array('song', 'playlist', 'lyric', 'pic', 'url'), true)) {
        return new WP_REST_Response(array(
            'status' => 400,
            'success' => false,
            'message' => 'Unsupported music request type.'
        ), 400);
    }

    if ($type === 'playlist') {
        $configured_playlist_id = sanitize_text_field((string) (iro_opt('aplayer_playlistid') ?: '5380675133'));
        if ($id === '' || $id !== $configured_playlist_id) {
            return new WP_REST_Response(array(
                'status' => 403,
                'success' => false,
                'message' => 'Playlist is not configured for this request.'
            ), 403);
        }
    }

    // 必须提供至少一个有效 nonce，否则拒绝
    $wpnonce_valid = $wpnonce && wp_verify_nonce($wpnonce, 'wp_rest');
    $meting_nonce_valid = $meting_nonce && wp_verify_nonce($meting_nonce, $type . '#:' . $id);

    if (!$wpnonce_valid && !$meting_nonce_valid) {
        $output = array(
            'status' => 403,
            'success' => false,
            'message' => 'Unauthorized client.'
        );
        $response = new WP_REST_Response($output, 403);
    } else {
        if (!sakura_external_api_rate_limit('meting_aplayer', 120, 60)) {
            return sakura_external_api_rate_limited_response();
        }
        // Aplayer embeds WordPress nonces in playlist item URLs. Those nonces
        // are user/session-specific, so caching a formatted playlist would
        // hand one user's URLs to another user. Cache only provider responses
        // whose output contains no local nonces.
        $cacheable = $type !== 'playlist';
        $cache_key = 'sakura_meting_' . md5($type . '|' . $id);
        $data = $cacheable ? get_transient($cache_key) : false;
        if (!$cacheable || $data === false) {
            $Meting_API = new \Sakura\API\Aplayer();
            $data = $Meting_API->get_data($type, $id);
            if ($cacheable) {
                set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
            }
        }
        if ($type === 'playlist') {
            $response = new WP_REST_Response($data, 200);
            // 不要缓存过久：链接里的 nonce 会过期，导致 LRC/音频 403
            $response->set_headers(array('cache-control' => 'private, max-age=300'));
        } elseif ($type === 'lyric') {
            $response = new WP_REST_Response();
            $response->set_headers(array('cache-control' => 'max-age=600'));
            $response->set_headers(array('Content-Type' => 'text/plain; charset=utf-8'));
            $response->set_data($data);
        } else {
            $response = new WP_REST_Response();
            $response->set_status(301);
            $response->header('Location', esc_url_raw($data));
        }
    }
    return $response;
}

function create_CAPTCHA()
{
    $CAPTCHA = new Captcha();
    $result = $CAPTCHA->create_captcha_img();
    $status = match ($result['code']) {
        0 => 200,
        Captcha::MINT_THROTTLED => 429,
        default => 503,
    };
    $response = new WP_REST_Response($result, $status);
    $response->set_headers(array(
        'Content-Type'  => 'application/json',
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma'        => 'no-cache',
    ));
    return $response;
}
