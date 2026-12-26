<?php

/**
 * The template for displaying search results pages.
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/#search-result
 *
 * @package Sakurairo
 */

get_header(); ?>
<section id="primary" class="content-area">
	<main id="main" class="site-main" role="main">
    
    <?php
    // Prevent an unbounded page number from forcing expensive empty queries.
    $paged = min(100, max(1, absint(get_query_var('paged'))));
    $search_query = get_search_query();
    $sticky_posts = (array) get_option('sticky_posts', array());
    $show_pages_filter = true;
    $posts_per_page = 10;

    // 默认勾选的选项
    $default_checked = array('post');
    if (iro_opt('search_for_shuoshuo')) $default_checked[] = 'shuoshuo';
    if (iro_opt('search_for_pages')) {
        if (iro_opt('only_admin_can_search_pages')) {
            //仅限管理员检索页面
            if (current_user_can('manage_options')) {
                $default_checked[] = 'page';
            } else {
                $show_pages_filter = false;
            }
        } else {
            $default_checked[] = 'page';
        }
    } else {
        $show_pages_filter = false;
    }

    // 纳入公开、可查询且未声明 exclude_from_search 的自定义文章类型。
    // 页面和说说仍由主题选项单独控制。
    $custom_search_types = array();
    $custom_search_labels = array();
    foreach ((array) get_post_types(array('public' => true), 'objects') as $post_type => $post_type_object) {
        if (in_array($post_type, array('post', 'page', 'shuoshuo'), true)
            || empty($post_type_object->publicly_queryable)
            || !empty($post_type_object->exclude_from_search)) {
            continue;
        }
        $custom_search_types[] = sanitize_key($post_type);
        $custom_search_labels[$post_type] = !empty($post_type_object->labels->singular_name)
            ? $post_type_object->labels->singular_name
            : $post_type;
    }
    $default_checked = array_values(array_unique(array_merge($default_checked, $custom_search_types)));

    $enabled_custom_search_types = iro_opt('search_custom_post_types', $custom_search_types);
    $enabled_custom_search_types = is_array($enabled_custom_search_types)
        ? array_values(array_intersect($custom_search_types, array_map('sanitize_key', $enabled_custom_search_types)))
        : $custom_search_types;
    $default_checked = array_values(array_diff($default_checked, $custom_search_types));
    $default_checked = array_values(array_unique(array_merge($default_checked, $enabled_custom_search_types)));

    // 获取当前查询参数中的 content_type 内容。兼容复选框数组和逗号分隔字符串，
    // 并限制到公开且可查询的文章类型，避免任意 post_type 被带入 WP_Query。
    $allowed_content_types = $default_checked;
    if (isset($_GET['content_type'])) {
        $raw_content_types = wp_unslash($_GET['content_type']);
        $raw_content_types = is_array($raw_content_types) ? $raw_content_types : explode(',', (string) $raw_content_types);
        $content_types = array_values(array_intersect(
            array_unique(array_map('sanitize_key', $raw_content_types)),
            $allowed_content_types
        ));
    } else {
        $content_types = $default_checked;
    }
    if (empty($content_types)) {
        $content_types = $default_checked;
    }

    // 搜索页标题
    if (!iro_opt('patternimg') || !get_random_bg_url()) : ?>
        <header class="page-header">
            <h1 class="page-title"><?php printf(esc_html__('Search result: %s', 'sakurairo'), '<span>' . esc_html($search_query) . '</span>'); ?></h1>
        </header><!-- .page-header -->
    <?php endif; ?>

    <?php
    $sticky_pinning = (bool) iro_opt('sticky_pinned_content');
    $all_results_args = array(
        'post_type' => $content_types,
        'post_status' => 'publish',
        's' => $search_query,
        'posts_per_page' => $posts_per_page,
        'paged' => $paged,
        'has_password' => false,
        'orderby' => 'relevance',
        'order' => 'DESC',
    );

    if (iro_opt('only_admin_can_search_pages')) {
        // 只允许管理员检索页面
        if (!current_user_can('manage_options')) {
            // 不是管理员就移除page
            $all_results_args['post_type'] = array_diff($content_types, array('page'));
        }
    }

    $all_results_args['post__not_in'] = array_map('intval', explode(',', iro_opt('custom_exclude_search_results')));
    //排除自定义内容id

    // Sticky posts must be ordered before pagination is applied. Fetch the
    // complete result set in this mode, reorder it, then slice the requested
    // page below. The previous implementation only reordered the current
    // ten-row page, so sticky posts on later pages stayed out of page one.
    if ($sticky_pinning) {
        $all_results_args['posts_per_page'] = -1;
        unset($all_results_args['paged']);
    }

    $all_results_query = new WP_Query($all_results_args);

    if (iro_opt('search_filter')) : ?>
        <!-- 筛选器部分 -->
        <div id="filter-container">
            <div class="filter-count">
                <?php echo $all_results_query->found_posts; ?> <?php echo __('results found', 'sakurairo'); ?>
            </div>

            <form id="search-filter-form" action="" method="GET">
                <?php if ($search_query) : ?>
                    <input type="hidden" name="s" value="<?php echo esc_attr($search_query); ?>">
                <?php endif; ?>

                <label>
                    <input type="checkbox" name="content_type[]" value="post" onchange="applyFilter()" <?php echo in_array('post', $content_types) ? 'checked' : ''; ?>> <?php echo __('Post', 'sakurairo'); ?>
                </label>

                <?php if (iro_opt('search_for_shuoshuo')) : ?>
                    <label>
                        <input type="checkbox" name="content_type[]" value="shuoshuo" onchange="applyFilter()" <?php echo in_array('shuoshuo', $content_types) ? 'checked' : ''; ?>> <?php echo __('shuoshuo', 'sakurairo'); ?>
                    </label>
                <?php endif; ?>

                <?php if ($show_pages_filter) : ?>
                    <label>
                        <input type="checkbox" name="content_type[]" value="page" onchange="applyFilter()" <?php echo in_array('page', $content_types) ? 'checked' : ''; ?>> <?php echo __('Page', 'sakurairo'); ?>
                    </label>
                <?php endif; ?>

                <?php foreach ($custom_search_types as $custom_type) : ?>
                    <label>
                        <input type="checkbox" name="content_type[]" value="<?php echo esc_attr($custom_type); ?>" onchange="applyFilter()" <?php echo in_array($custom_type, $content_types, true) ? 'checked' : ''; ?> <?php echo in_array($custom_type, $enabled_custom_search_types, true) ? '' : 'disabled'; ?>> <?php echo esc_html($custom_search_labels[$custom_type] ?? $custom_type); ?>
                    </label>
                <?php endforeach; ?>
            </form>

            <div id="filter-toggle" title="<?php echo __('If no option is selected, all results are retrieved by default', 'sakurairo'); ?>" onclick="applyFilter()">
            <a href="./" id="the_filter" style="color: white;"><i class="fas fa-filter"></i></a> <?php echo __('Click to filter', 'sakurairo'); ?></a>
        </div>
    </div>
    <?php endif; ?>

    <script>
    function applyFilter() {
        var filterForm = document.getElementById('search-filter-form');
        var checkboxes = filterForm.querySelectorAll('input[name="content_type[]"]');
        var selected = [];
        checkboxes.forEach(function (checkbox) {
            if (checkbox.checked) selected.push(checkbox.value);
        });

        var searchParams = new URLSearchParams(window.location.search);
        searchParams.set('content_type', selected.join(','));
        // A filter change starts a fresh result set. Keeping the old page can
        // otherwise show an empty page after narrowing the content types.
        searchParams.delete('paged');
        var newUrl = window.location.pathname + '?' + searchParams.toString();

        var the_filter = document.getElementById('the_filter');
        the_filter.href = newUrl;

        the_filter.click();
    }
    </script>

    <?php
    // 结果处理，排序，展示。普通模式分页在 WP_Query 层完成。置顶模式
    // 需要先完成全局排序，再在下方截取当前页。
    $all_results = [];
    if ($all_results_query->have_posts()) :
        if ($sticky_pinning) {
            // 置顶文章是否在检索中也置顶
            $sticky_results = [];
            $non_sticky_results = [];
            
            while ($all_results_query->have_posts()) : $all_results_query->the_post();
                if (in_array(get_the_ID(), $sticky_posts)) {
                    $sticky_results[] = $post;
                } else {
                    $non_sticky_results[] = $post;
                }
            endwhile;
            
            $all_results = array_merge($sticky_results, $non_sticky_results);
        } else {
            while ($all_results_query->have_posts()) : $all_results_query->the_post();
                $all_results[] = $post;
            endwhile;
        }
    endif;
    wp_reset_postdata();

    // 内容分页
    $total_results = $sticky_pinning ? count($all_results) : (int) $all_results_query->found_posts;
    $total_pages = max(1, (int) ceil($total_results / max(1, $posts_per_page)));
    $current_page_results = $sticky_pinning
        ? array_slice($all_results, max(0, ($paged - 1) * $posts_per_page), $posts_per_page)
        : $all_results;

    // 输出当前页内容
    if (!empty($current_page_results)) :
        foreach ($current_page_results as $post) :
            setup_postdata($post);
            get_template_part('tpl/content', 'thumbcard');
        endforeach;

        the_posts_pagination(array(
            'total' => $total_pages,
            'current' => $paged,
            'format' => '?paged=%#%',
        ));
    else :
        ?>
        <div class="search-box" style="margin-top: 15px;">
            <!-- search start -->
            <form class="s-search" method="get" action="<?php echo esc_url(home_url('/')); ?>" role="search">
                <label class="screen-reader-text" for="search-empty-input"><?php esc_html_e('Search', 'sakurairo'); ?></label>
                <input id="search-empty-input" class="text-input" type="search" name="s" placeholder="<?php esc_attr_e('Search...', 'sakurairo'); ?>" required>
                <button class="search-submit" type="submit" aria-label="<?php esc_attr_e('Submit Search', 'sakurairo'); ?>">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </button>
            </form>
            <!-- search end -->
        </div>
        <?php get_template_part('tpl/content', 'none'); ?>
    <?php
    endif;
    wp_reset_postdata();
    ?>


		<style>
			.nav-previous,
			.nav-next {
				padding: 20px 0;
				text-align: center;
				margin: 40px 0 80px;
				display: inline-block;
				font-family: 'Fira Code', 'Noto Sans SC';
			}

			.nav-previous a,
			.nav-next a {
				padding: 13px 35px;
				border: 1px solid #D6D6D6;
				border-radius: 50px;
				color: #ADADAD;
				text-decoration: none;
			}

			.nav-previous span,
			.nav-next span {
				color: #989898;
				font-size: 15px;
			}

			.nav-previous a:hover,
			.nav-next a:hover {
				border: 1px solid #A0DAD0;
				color: #A0DAD0;
			}
		</style>
	</main><!-- #main -->
</section><!-- #primary -->

<?php get_footer(); ?>
