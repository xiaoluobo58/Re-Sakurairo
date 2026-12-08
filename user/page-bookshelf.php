<?php
/**
 * Template Name: Bookshelf Template
 * Template Post Type: page
 */

use function Sakura\Bookshelf\book_page;
use function Sakura\Bookshelf\book_view;
use const Sakura\Bookshelf\LAYOUTS;
use function Sakura\Bookshelf\layout_configured;
use function Sakura\Bookshelf\meta;
use function Sakura\Bookshelf\ordered_ids;
use const Sakura\Bookshelf\PER_PAGE;
use function Sakura\Bookshelf\query_text;
use function Sakura\Bookshelf\reading_years;
use function Sakura\Bookshelf\settings;
use function Sakura\Bookshelf\shelves;
use function Sakura\Bookshelf\shelf_dates;
use function Sakura\Bookshelf\shelf_ids;
use function Sakura\Bookshelf\shelf_ratings;
use function Sakura\Bookshelf\shelf_status;

get_header();
?>
<div id="primary" class="content-area iro-shelf-page">
    <main id="main" class="site-main">
        <?php while (have_posts()) : the_post(); ?>
            <?php if (post_password_required()) : ?>
                <?php echo get_the_password_form(); ?>
            <?php else : ?>
                <?php
                $page_url = get_permalink();
                $settings = meta(get_the_ID(), 'page');
                $layout = layout_configured() ? settings()['layout'] : ($settings['layout'] ?? 'grid');
                $layout = in_array($layout, LAYOUTS, true) ? $layout : 'grid';
                $lists = shelves();
                $requested = query_text('bookshelf');
                $open_shelf = null;
                foreach ($lists as $list) {
                    if ($requested === (string) $list->ID || ($requested === '' && (int) ($settings['shelf'] ?? 0) === $list->ID)) {
                        $open_shelf = $list;
                        break;
                    }
                }
                $unavailable = ($requested !== '' && $requested !== 'all' && !$open_shelf) || (!$requested && !empty($settings['shelf']) && !$open_shelf);
                $active = $open_shelf ? $open_shelf->ID : 'all';

                $ids = array();
                $ratings = array();
                $dates = array();
                $updated = 0;
                if (!$unavailable) {
                    foreach ($open_shelf ? array($open_shelf) : $lists as $list) {
                        array_push($ids, ...shelf_ids($list->ID));
                        $ratings += shelf_ratings($list->ID);
                        $dates += shelf_dates($list->ID);
                        $state = meta($list->ID, 'state');
                        if (!empty($state['updated'])) {
                            $updated = max($updated, (int) $state['updated']);
                        }
                    }
                }
                $status = !$unavailable ? shelf_status($lists) : array();
                $ordered = ordered_ids($ids);
                $focus = absint(query_text('book'));
                $raw_page = query_text('bookshelf_page');
                $page_number = max(1, absint($raw_page));
                if ($raw_page === '' && $focus) {
                    $pos = array_search($focus, $ordered, true);
                    if ($pos !== false) {
                        $page_number = intdiv((int) $pos, PER_PAGE) + 1;
                    }
                }
                $books = book_page($ordered, $page_number);
                $show_stats = !isset($settings['stats']) || !empty($settings['stats']);
                $years = $show_stats ? reading_years($ordered, $status, $dates) : array();
                $current_url = add_query_arg('bookshelf', $active, $page_url);
                $share_title = $open_shelf ? sprintf('%s · %s', get_the_title(), $open_shelf->post_title) : get_the_title();
                $has_patternimg = iro_opt('patternimg') && get_post_thumbnail_id(get_the_ID());
                ?>
                <section class="iro-shelf" data-iro-bookshelf data-layout="<?php echo esc_attr($layout); ?>"
                    data-iro-pool="<?php echo esc_attr(wp_json_encode(array_map('intval', $ordered))); ?>"
                    data-iro-page-size="<?php echo (int) PER_PAGE; ?>"
                    data-iro-url="<?php echo esc_url($current_url); ?>"
                    data-iro-focus="<?php echo (int) $focus; ?>"
                    data-label-copied="<?php esc_attr_e('链接已复制', 'sakurairo'); ?>"
                    data-label-share="<?php esc_attr_e('分享', 'sakurairo'); ?>"
                    data-label-detail="<?php esc_attr_e('查看详情', 'sakurairo'); ?>"
                    aria-labelledby="iro-shelf-title">
                    <header class="iro-shelf-hero">
                        <?php if ($has_patternimg) : ?>
                            <h1 id="iro-shelf-title" class="screen-reader-text"><?php the_title(); ?></h1>
                        <?php else : ?>
                            <h1 id="iro-shelf-title"><?php the_title(); ?></h1>
                        <?php endif; ?>
                        <?php if (get_the_content() !== '') : ?>
                            <div class="entry-content iro-shelf-intro"><?php the_content(); ?></div>
                        <?php endif; ?>
                        <?php if ($ordered || $updated) : ?>
                            <p class="iro-shelf-meta">
                                <?php echo esc_html(sprintf(__('共 %d 本', 'sakurairo'), count($ordered))); ?>
                                <?php if ($updated) : ?>
                                    <span aria-hidden="true"> · </span>
                                    <?php echo esc_html(sprintf(__('最近同步 %s', 'sakurairo'), wp_date(get_option('date_format'), $updated))); ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </header>

                    <?php if ($lists || count($ordered) >= 2 || !$unavailable) : ?>
                        <div class="iro-shelf-toolbar">
                            <?php if ($lists) : ?>
                                <nav class="iro-shelf-filters" aria-label="<?php esc_attr_e('书单', 'sakurairo'); ?>">
                                    <a href="<?php echo esc_url(add_query_arg('bookshelf', 'all', $page_url)); ?>" <?php if (!$unavailable && !$open_shelf) : ?>aria-current="page"<?php endif; ?>><?php esc_html_e('全部书单', 'sakurairo'); ?></a>
                                    <?php foreach ($lists as $list) : ?>
                                        <a href="<?php echo esc_url(add_query_arg('bookshelf', $list->ID, $page_url)); ?>" <?php if ($open_shelf && $list->ID === $open_shelf->ID) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html($list->post_title); ?></a>
                                    <?php endforeach; ?>
                                </nav>
                            <?php endif; ?>
                            <div class="iro-shelf-actions">
                                <?php if (count($ordered) >= 2) : ?>
                                    <button type="button" class="iro-shelf-action" data-iro-random>
                                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="8.5" cy="8.5" r="1.3" fill="currentColor"/><circle cx="15.5" cy="8.5" r="1.3" fill="currentColor"/><circle cx="12" cy="12" r="1.3" fill="currentColor"/><circle cx="8.5" cy="15.5" r="1.3" fill="currentColor"/><circle cx="15.5" cy="15.5" r="1.3" fill="currentColor"/></svg>
                                        <span><?php esc_html_e('随机一本', 'sakurairo'); ?></span>
                                    </button>
                                <?php endif; ?>
                                <?php if (!$unavailable) : ?>
                                    <button type="button" class="iro-shelf-action" data-iro-share data-url="<?php echo esc_url($current_url); ?>" data-title="<?php echo esc_attr($share_title); ?>">
                                        <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M4 12v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7M16 6l-4-4-4 4M12 2v13"/></svg>
                                        <span><?php esc_html_e('分享书单', 'sakurairo'); ?></span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($years) : ?>
                        <?php
                        $this_year = wp_date('Y');
                        $max_year_count = max(1, max($years));
                        $summary_text = isset($years[$this_year])
                            ? sprintf(__('今年已读 %d 本', 'sakurairo'), $years[$this_year])
                            : __('年度阅读', 'sakurairo');
                        ?>
                        <details class="iro-shelf-stats">
                            <summary><?php echo esc_html($summary_text); ?></summary>
                            <ol class="iro-shelf-years">
                                <?php foreach ($years as $year => $count) : ?>
                                    <li style="--value:<?php echo esc_attr(number_format($count / $max_year_count, 4, '.', '')); ?>">
                                        <span class="bar" aria-hidden="true"></span>
                                        <b><?php echo (int) $count; ?></b>
                                        <small><?php echo esc_html((string) $year); ?></small>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </details>
                    <?php endif; ?>

                    <?php if ($books->have_posts()) : ?>
                        <div class="iro-shelf-stage" data-iro-stage>
                            <div class="iro-shelf-viewport">
                                <div class="iro-shelf-scene">
                                    <ol class="iro-shelf-books" data-iro-books>
                                        <?php foreach ($books->posts as $book_post) : ?>
                                            <?php
                                            $book = book_view(
                                                $book_post->ID,
                                                $ratings[$book_post->ID] ?? 0,
                                                array('status' => $status[$book_post->ID] ?? '', 'date' => $dates[$book_post->ID] ?? 0)
                                            );
                                            $book['share_url'] = add_query_arg(array('bookshelf' => $active, 'book' => $book['id']), $page_url);
                                            $book['edition_base'] = $current_url;
                                            $cover_bg = $book['cover'] ? "background-image:url('" . str_replace("'", '%27', esc_url_raw($book['cover'])) . "')" : '';
                                            ?>
                                            <li id="iro-book-<?php echo (int) $book['id']; ?>" class="iro-shelf-book" data-iro-book data-id="<?php echo (int) $book['id']; ?>"<?php if ($book['featured']) : ?> data-featured<?php endif; ?><?php if ($book['status']) : ?> data-status="<?php echo esc_attr($book['status']); ?>"<?php endif; ?>>
                                                <a class="iro-shelf-cover" data-iro-select data-no-pjax href="#iro-book-details-<?php echo (int) $book['id']; ?>" aria-label="<?php echo esc_attr(sprintf(__('查看《%s》', 'sakurairo'), $book['title'])); ?>">
                                                    <span class="iro-shelf-book3d">
                                                        <span class="iro-shelf-jacket">
                                                            <span class="iro-shelf-placeholder" aria-hidden="true"><?php echo esc_html($book['title']); ?></span>
                                                            <?php if ($book['cover']) : ?>
                                                                <img src="<?php echo esc_url($book['cover']); ?>" width="320" height="480" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                                            <?php endif; ?>
                                                        </span>
                                                        <span class="iro-shelf-face is-spine" aria-hidden="true"<?php if ($cover_bg !== '') : ?> style="<?php echo esc_attr($cover_bg); ?>"<?php endif; ?>><span><?php echo esc_html($book['title']); ?></span></span>
                                                        <span class="iro-shelf-face is-pages" aria-hidden="true"></span>
                                                        <span class="iro-shelf-face is-top" aria-hidden="true"></span>
                                                        <span class="iro-shelf-face is-back" aria-hidden="true"<?php if ($cover_bg !== '') : ?> style="<?php echo esc_attr($cover_bg); ?>"<?php endif; ?>></span>
                                                    </span>
                                                    <span class="iro-shelf-floor" aria-hidden="true"></span>
                                                    <?php if ($book['featured']) : ?>
                                                        <span class="iro-shelf-badge"><?php esc_html_e('精选', 'sakurairo'); ?></span>
                                                    <?php endif; ?>
                                                </a>
                                                <div class="iro-shelf-label">
                                                    <h2 data-iro-book-title><?php echo esc_html($book['title']); ?></h2>
                                                    <?php if ($book['author']) : ?><p><?php echo esc_html($book['author']); ?></p><?php endif; ?>
                                                    <?php if ($book['rating']) : ?>
                                                        <span class="iro-stars" style="--rating:<?php echo esc_attr((string) $book['rating']); ?>" aria-label="<?php echo esc_attr(sprintf(__('博主评分 %s / 5', 'sakurairo'), $book['rating'])); ?>">★★★★★</span>
                                                    <?php endif; ?>
                                                    <?php if ($book['status'] === 'reading' && $book['progress'] !== null) : ?>
                                                        <span class="iro-shelf-progress" style="--progress:<?php echo (int) $book['progress']; ?>%" title="<?php echo esc_attr($book['progress'] . '%'); ?>"><i></i></span>
                                                    <?php endif; ?>
                                                </div>
                                                <details class="iro-shelf-details" id="iro-book-details-<?php echo (int) $book['id']; ?>" data-iro-details>
                                                    <summary><?php esc_html_e('详情', 'sakurairo'); ?></summary>
                                                    <?php get_template_part('user/bookshelf-details', null, $book); ?>
                                                </details>
                                            </li>
                                        <?php endforeach; ?>
                                    </ol>
                                    <div class="iro-shelf-plank" aria-hidden="true"></div>
                                </div>
                                <button type="button" class="iro-shelf-nav iro-shelf-prev" data-iro-step="-1" hidden aria-label="<?php esc_attr_e('上一本', 'sakurairo'); ?>"><span aria-hidden="true">‹</span></button>
                                <button type="button" class="iro-shelf-nav iro-shelf-next" data-iro-step="1" hidden aria-label="<?php esc_attr_e('下一本', 'sakurairo'); ?>"><span aria-hidden="true">›</span></button>
                                <span class="iro-shelf-position" data-iro-position aria-live="polite" hidden></span>
                            </div>
                            <div class="iro-shelf-focus" data-iro-focus hidden></div>
                        </div>
                        <dialog class="iro-shelf-dialog" data-iro-dialog aria-labelledby="iro-shelf-dialog-title">
                            <form method="dialog" data-no-pjax>
                                <button type="submit" class="iro-shelf-close" aria-label="<?php esc_attr_e('关闭', 'sakurairo'); ?>" autofocus>
                                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                </button>
                            </form>
                            <div data-iro-dialog-body></div>
                        </dialog>
                        <div class="iro-shelf-toast" data-iro-toast role="status" aria-live="polite" hidden></div>
                    <?php else : ?>
                        <p class="iro-shelf-empty"><?php echo esc_html($unavailable ? __('这份书单暂不可浏览。', 'sakurairo') : __('这里暂时没有图书。', 'sakurairo')); ?></p>
                    <?php endif; ?>

                    <?php if ($books->max_num_pages > 1 || $page_number > 1) : ?>
                        <nav class="iro-shelf-pagination" aria-label="<?php esc_attr_e('书架分页', 'sakurairo'); ?>">
                            <?php if ($page_number > $books->max_num_pages) : ?>
                                <a href="<?php echo esc_url($current_url); ?>"><?php esc_html_e('返回首页', 'sakurairo'); ?></a>
                            <?php else :
                                $clean_links = static fn($url) => remove_query_arg(array('bookshelf_view', 'book'), $url);
                                add_filter('paginate_links', $clean_links);
                                echo paginate_links(array(
                                    'base' => str_replace('987654321', '%#%', add_query_arg('bookshelf_page', '987654321', $current_url)),
                                    'format' => '', 'current' => $page_number, 'total' => $books->max_num_pages,
                                    'prev_text' => __('上一页', 'sakurairo'), 'next_text' => __('下一页', 'sakurairo'),
                                ));
                                remove_filter('paginate_links', $clean_links);
                            endif; ?>
                        </nav>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endwhile; ?>
    </main>
</div>
<?php get_footer(); ?>
