<?php
/**
 * Template Name: Bookshelf Template
 * Template Post Type: page
 */

use function Sakura\Bookshelf\book_page;
use function Sakura\Bookshelf\book_view;
use const Sakura\Bookshelf\LAYOUTS;
use function Sakura\Bookshelf\meta;
use function Sakura\Bookshelf\query_text;
use function Sakura\Bookshelf\shelves;
use function Sakura\Bookshelf\shelf_ids;
use function Sakura\Bookshelf\shelf_ratings;

get_header();
?>
<div id="primary" class="content-area iro-bookshelf-page">
    <main id="main" class="site-main">
        <?php while (have_posts()) : the_post(); ?>
            <?php if (post_password_required()) : ?>
                <?php echo get_the_password_form(); ?>
            <?php else : ?>
                <?php
                $page_url = get_permalink();
                $settings = meta(get_the_ID(), 'page');
                $layout = $settings['layout'] ?? 'grid';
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
                $page_number = max(1, absint(query_text('bookshelf_page')));
                $ids = array();
                $ratings = array();
                if (!$unavailable) {
                    foreach ($open_shelf ? array($open_shelf) : $lists as $list) {
                        array_push($ids, ...shelf_ids($list->ID));
                        $ratings += shelf_ratings($list->ID);
                    }
                }
                $books = book_page($ids, $page_number);
                $current_url = add_query_arg('bookshelf', $active, $page_url);
                ?>
                <section class="iro-bookshelf" data-iro-bookshelf data-layout="<?php echo esc_attr($layout); ?>"
                    <?php if ($layout === 'horizontal') : ?>
                        data-iro-swiper="<?php echo esc_url(get_template_directory_uri() . '/js/vendor/swiper/coverflow-12.2.0.js'); ?>"
                    <?php endif; ?> aria-labelledby="iro-bookshelf-title">
                    <header class="iro-bookshelf-heading">
                        <h1 id="iro-bookshelf-title"><?php the_title(); ?></h1>
                        <?php if (get_the_content() !== '') : ?><div class="entry-content iro-bookshelf-intro"><?php the_content(); ?></div><?php endif; ?>
                    </header>

                    <?php if ($lists) : ?>
                        <nav class="iro-bookshelf-filters" aria-label="<?php esc_attr_e('书单', 'sakurairo'); ?>">
                            <a href="<?php echo esc_url(add_query_arg('bookshelf', 'all', $page_url)); ?>" <?php if (!$unavailable && !$open_shelf) : ?>aria-current="page"<?php endif; ?>><?php esc_html_e('全部书单', 'sakurairo'); ?></a>
                            <?php foreach ($lists as $list) : ?>
                                <a href="<?php echo esc_url(add_query_arg('bookshelf', $list->ID, $page_url)); ?>" <?php if ($open_shelf && $list->ID === $open_shelf->ID) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html($list->post_title); ?></a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>

                    <?php if ($books->have_posts()) : ?>
                        <div class="iro-bookshelf-controls" data-iro-controls hidden>
                            <button type="button" data-iro-step="-1" aria-label="<?php esc_attr_e('上一本', 'sakurairo'); ?>"><span aria-hidden="true">‹</span></button>
                            <span data-iro-position aria-live="polite"></span>
                            <button type="button" data-iro-step="1" aria-label="<?php esc_attr_e('下一本', 'sakurairo'); ?>"><span aria-hidden="true">›</span></button>
                        </div>
                        <div class="iro-bookshelf-stage">
                            <div class="iro-bookshelf-track" data-iro-track>
                            <ol class="iro-bookshelf-books" data-iro-books>
                                <?php foreach ($books->posts as $book_post) : ?>
                                    <?php $book = book_view($book_post->ID, $ratings[$book_post->ID] ?? 0); ?>
                                    <li id="iro-book-<?php echo (int) $book['id']; ?>" data-iro-book>
                                        <a class="iro-book-cover" data-iro-select data-no-pjax href="#iro-book-details-<?php echo (int) $book['id']; ?>" aria-label="<?php echo esc_attr(sprintf(__('查看《%s》', 'sakurairo'), $book['title'])); ?>">
                                            <span class="iro-book-jacket">
                                                <span class="iro-book-placeholder" aria-hidden="true"><?php echo esc_html($book['title']); ?></span>
                                                <?php if ($book['cover']) : ?>
                                                    <img src="<?php echo esc_url($book['cover']); ?>" width="320" height="480" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                                <?php endif; ?>
                                            </span>
                                        </a>
                                        <div class="iro-book-label">
                                            <h2 data-iro-book-title><?php echo esc_html($book['title']); ?></h2>
                                            <?php if ($book['author']) : ?><p><?php echo esc_html($book['author']); ?></p><?php endif; ?>
                                            <?php if ($book['google']) : ?>
                                                <a class="iro-book-google" href="<?php echo esc_url($book['google']['url']); ?>" rel="noopener noreferrer" target="_blank"><img src="https://books.google.com/googlebooks/images/poweredby.png" loading="lazy" alt="Powered by Google"> <span>Google Books</span></a>
                                            <?php endif; ?>
                                        </div>
                                        <details class="iro-book-details" id="iro-book-details-<?php echo (int) $book['id']; ?>" data-iro-details>
                                            <summary><?php esc_html_e('详情', 'sakurairo'); ?></summary>
                                            <?php get_template_part('user/bookshelf-details', null, $book); ?>
                                        </details>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                            </div>
                            <div class="iro-bookshelf-focus" data-iro-focus hidden></div>
                        </div>
                        <dialog class="iro-bookshelf-dialog" data-iro-dialog aria-labelledby="iro-bookshelf-dialog-title">
                            <div class="iro-bookshelf-dialog-bar">
                                <button type="button" data-iro-dialog-back hidden><?php esc_html_e('返回详情', 'sakurairo'); ?></button>
                                <h2 id="iro-bookshelf-dialog-title" data-iro-dialog-title></h2>
                                <form method="dialog" data-no-pjax><button type="submit" autofocus><?php esc_html_e('关闭', 'sakurairo'); ?></button></form>
                            </div>
                            <div data-iro-dialog-body></div>
                        </dialog>
                    <?php else : ?>
                        <p class="iro-bookshelf-empty"><?php echo esc_html($unavailable ? __('这份书单暂不可浏览。', 'sakurairo') : __('这里暂时没有图书。', 'sakurairo')); ?></p>
                    <?php endif; ?>

                    <?php if ($books->max_num_pages > 1 || $page_number > 1) : ?>
                        <nav class="iro-bookshelf-pagination" aria-label="<?php esc_attr_e('书架分页', 'sakurairo'); ?>">
                            <?php if ($page_number > $books->max_num_pages) : ?>
                                <a href="<?php echo esc_url($current_url); ?>"><?php esc_html_e('返回首页', 'sakurairo'); ?></a>
                            <?php else :
                                // Keep old layout parameters out of the links generated from the current request.
                                $without_layout = static fn($url) => remove_query_arg('bookshelf_view', $url);
                                add_filter('paginate_links', $without_layout);
                                echo paginate_links(array('base' => str_replace('987654321', '%#%', add_query_arg('bookshelf_page', '987654321', $current_url)),
                                    'format' => '', 'current' => $page_number, 'total' => $books->max_num_pages,
                                    'prev_text' => __('上一页', 'sakurairo'), 'next_text' => __('下一页', 'sakurairo')));
                                remove_filter('paginate_links', $without_layout);
                            endif; ?>
                        </nav>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endwhile; ?>
    </main>
</div>
<?php get_footer(); ?>
