<?php

namespace Sakura\API;

class Cache
{
    public static function search_json() {
        $vowels = array("[", "{", "]", "}", "<", ">", "\r\n", "\r", "\n", "-", "'", '"', '`', " ", ":", ";", '\\', "  ", "toc");
        $regex = <<<EOS
/<\/?[a-zA-Z]+("[^"]*"|'[^']*'|[^'">])*>|begin[\S\s]*\/begin|hermit[\S\s]*\/hermit|img[\S\s]*\/img|{{.*?}}|:.*?:/m
EOS;
        $output = self::search_posts($vowels, $regex);

        if (iro_opt('live_search_comment')) {
            // Build comment results from current visibility, independent of the shared post cache.
            // Bound the public search workload. The endpoint is rate-limited,
            // but an unbounded comment query would still be expensive on large sites.
            $comments = get_comments(array(
                'status' => 'approve',
                'post_status' => 'publish',
                'number' => 200,
                'orderby' => 'comment_date_gmt',
                'order' => 'DESC',
            ));
            foreach ($comments as $comment) {
                if (get_post_field('post_password', $comment->comment_post_ID, 'raw') !== '') {
                    continue;
                }
                // Private comments must not be discoverable through the public search
                // endpoint. Returning a placeholder still leaks the author and the
                // existence of the private comment.
                if (\sakurairo_comment_is_private($comment)) {
                    continue;
                }
                $output[] = array(
                    "type" => "comment",
                    "link" => get_comment_link($comment),
                    "title" => get_the_title($comment->comment_post_ID),
                    "comments" => "",
                    "text" => str_replace($vowels, ' ', preg_replace($regex, ' ', get_comment_author($comment) . "：" . $comment->comment_content))
                );
            }
        }
        return $output;
    }

    private static function search_posts(array $vowels, string $regex): array
    {
        $cached = get_transient('sakurairo_search_posts_v1');
        if (is_array($cached)) {
            return $cached;
        }

        global $more;
        $more = 1;
        $output = array();
        $publish = ['post', 'shuoshuo', 'page'];
        $posts = get_posts([
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'post_type' => $publish,
            // Password-protected posts must never enter the public live-search
            // cache. Their titles and permalinks are sensitive metadata too.
            'has_password' => false,
        ]);
        
        foreach ($posts as $post) {
            setup_postdata($post);
            $output[] = array(
                "type" => $post->post_type,
                "link" => get_permalink($post),
                "title" => get_the_title($post),
                "comments" => get_comments_number($post->ID),
                "text" => $post->post_type !== 'page' && $post->post_password === ''
                    ? str_replace($vowels, ' ', preg_replace($regex, ' ', apply_filters('the_content', get_the_content(null, false, $post))))
                    : '',
            );
        }
        wp_reset_postdata();

        // $tags = get_tags();
        // foreach ($tags as $tag) {
        //     $output[] = array(
        //         "type" => "tag",
        //         "link" => get_term_link($tag),
        //         "title" => $tag->name,
        //         "comments" => "",
        //         "text" => ""
        //     );
        // }

        // $categories = get_categories();
        // foreach ($categories as $category) {
        //     $output[] = array(
        //         "type" => "category",
        //         "link" => get_term_link($category),
        //         "title" => $category->name,
        //         "comments" => "",
        //         "text" => ""
        //     );
        // }
        // Blocks and shortcodes may render additional content for a logged-in viewer.
        if (!is_user_logged_in()) {
            set_transient('sakurairo_search_posts_v1', $output, HOUR_IN_SECONDS);
        }
        return $output;
    }


    // public static function update_database() {
    //     global $wpdb;
    //     $sakura_table_name = $wpdb->base_prefix . 'sakurairo';
    //     $img_domain = iro_opt('random_graphs_link') ? iro_opt('random_graphs_link') : get_template_directory();
    //     $manifest = file_get_contents($img_domain . "/manifest/manifest.json");
    //     if(iro_opt('random_graphs_mts')){
    //         $manifest_mobile = file_get_contents($img_domain . "/manifest/manifest_mobile.json");
    //         if($manifest && $manifest_mobile){
    //             $manifest = array(
    //                 "mate_key" => "manifest_json",
    //                 "mate_value" => $manifest
    //             );
    //             $manifest_mobile = array(
    //                 "mate_key" => "mobile_manifest_json",
    //                 "mate_value" => $manifest_mobile
    //             );
    //             $time = array(
    //                 "mate_key" => "json_time",
    //                 "mate_value" => date("Y-m-d H:i:s", time())
    //             );
    
    //             $wpdb->query("DELETE FROM  $sakura_table_name WHERE `mate_key` ='manifest_json'");
    //             $wpdb->query("DELETE FROM  $sakura_table_name WHERE `mate_key` ='mobile_manifest_json'");
    //             $wpdb->query("DELETE FROM  $sakura_table_name WHERE `mate_key` ='json_time'");
    //             $wpdb->insert($sakura_table_name, $manifest);
    //             $wpdb->insert($sakura_table_name, $manifest_mobile);
    //             $wpdb->insert($sakura_table_name, $time);
    //             $output = "manifest.json&&mainfest_mobile.json has been stored into database.";
    //         } else {
    //             $output = "manifest.json or mainfest_mobile.json not found, please ensure your url ($img_domain) is corrent.";
    //         }
    //         }
    //     elseif ($manifest) {
    //         $manifest = array(
    //             "mate_key" => "manifest_json",
    //             "mate_value" => $manifest
    //         );
    //         $time = array(
    //             "mate_key" => "json_time",
    //             "mate_value" => date("Y-m-d H:i:s", time())
    //         );

    //         $wpdb->query("DELETE FROM  $sakura_table_name WHERE `mate_key` ='manifest_json'");
    //         $wpdb->query("DELETE FROM  $sakura_table_name WHERE `mate_key` ='json_time'");
    //         $wpdb->insert($sakura_table_name, $manifest);
    //         $wpdb->insert($sakura_table_name, $time);
    //         $output = "manifest.json has been stored into database.";
    //     } else {
    //         $output = "manifest.json not found, please ensure your url ($img_domain) is corrent.";
    //     }
    //     return $output;
    // }
}
