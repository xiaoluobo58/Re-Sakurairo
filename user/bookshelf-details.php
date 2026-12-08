<?php
/** Shared summary for the bookshelf fallback details, focus panel and dialog. */

use function Sakura\Bookshelf\status_labels;

$book = $args;
$authors = preg_split('/[、，]|\s+\/\s+/u', $book['author'], -1, PREG_SPLIT_NO_EMPTY);
$author = count($authors) > 2
    ? sprintf(__('%1$s 等 %2$d 人', 'sakurairo'), implode('、', array_slice($authors, 0, 2)), count($authors))
    : $book['author'];
$rating_text = $book['rating'] ? number_format_i18n($book['rating'], floor($book['rating']) == $book['rating'] ? 0 : 1) . ' / 5' : '';
$statuses = status_labels();
$status_label = !empty($book['status']) && isset($statuses[$book['status']]) ? $statuses[$book['status']] : '';
$finished_text = !empty($book['finished']) ? wp_date(get_option('date_format'), (int) $book['finished']) : '';

$facts = array(
    'publisher' => array(__('出版社', 'sakurairo'), $book['publisher'] ?? ''),
    'year' => array(__('出版年份', 'sakurairo'), $book['year'] ?? ''),
    'language' => array(__('语言', 'sakurairo'), $book['language'] ?? ''),
    'isbn' => array('ISBN', $book['isbn'] ?? ''),
    'finished' => array(__('读完于', 'sakurairo'), $finished_text),
);
$description = trim((string) ($book['description'] ?? ''));
$edition_base = $book['edition_base'] ?? get_permalink();
?>
<div class="iro-book-data" data-iro-book-data>
    <div class="iro-book-media" aria-hidden="true">
        <span class="iro-shelf-jacket">
            <span class="iro-shelf-placeholder"><?php echo esc_html($book['title']); ?></span>
            <?php if (!empty($book['cover'])) : ?>
                <img src="<?php echo esc_url($book['cover']); ?>" width="320" height="480" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
            <?php endif; ?>
        </span>
    </div>
    <div class="iro-book-main">
        <h3 class="iro-book-title"><?php echo esc_html($book['title']); ?></h3>
        <?php if ($author !== '' || !empty($book['translator'])) : ?>
            <p class="iro-book-byline">
                <?php if ($author !== '') : ?>
                    <span title="<?php echo esc_attr($book['author']); ?>"><?php echo esc_html($author); ?></span>
                <?php endif; ?>
                <?php if ($author !== '' && !empty($book['translator'])) : ?>
                    <span aria-hidden="true"> · </span>
                <?php endif; ?>
                <?php if (!empty($book['translator'])) : ?>
                    <span><?php echo esc_html(sprintf(__('%s 译', 'sakurairo'), $book['translator'])); ?></span>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($book['featured']) || $status_label !== '' || $rating_text !== '') : ?>
            <div class="iro-book-badges">
                <?php if (!empty($book['featured'])) : ?>
                    <span class="iro-book-pill is-featured"><?php esc_html_e('精选', 'sakurairo'); ?></span>
                <?php endif; ?>
                <?php if ($status_label !== '') : ?>
                    <span class="iro-book-pill is-status"><?php echo esc_html($status_label); ?></span>
                <?php endif; ?>
                <?php if ($rating_text !== '') : ?>
                    <span class="iro-book-rating" aria-label="<?php echo esc_attr(sprintf(__('博主评分 %s', 'sakurairo'), $rating_text)); ?>">
                        <span class="iro-stars" style="--rating:<?php echo esc_attr((string) $book['rating']); ?>" aria-hidden="true">★★★★★</span>
                        <b><?php echo esc_html($rating_text); ?></b>
                    </span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($book['progress']) && $book['progress'] !== null) : ?>
            <?php
            $progress_text = !empty($book['pages_total'])
                ? sprintf(__('已读 %1$d / %2$d 页 · %3$d%%', 'sakurairo'), (int) $book['pages_read'], (int) $book['pages_total'], (int) $book['progress'])
                : sprintf(__('阅读进度 %d%%', 'sakurairo'), (int) $book['progress']);
            ?>
            <div class="iro-book-progress" role="progressbar" aria-valuenow="<?php echo (int) $book['progress']; ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="iro-book-progress-track"><i style="width:<?php echo (int) $book['progress']; ?>%"></i></div>
                <span><?php echo esc_html($progress_text); ?></span>
            </div>
        <?php endif; ?>

        <?php if (array_filter(array_column($facts, 1), 'strlen')) : ?>
            <dl class="iro-book-facts">
                <?php foreach ($facts as $field => list($label, $value)) : ?>
                    <?php if ($value === '') { continue; } ?>
                    <div class="iro-book-fact" data-field="<?php echo esc_attr($field); ?>">
                        <dt><?php echo esc_html($label); ?></dt>
                        <dd><?php echo esc_html($value); ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>

        <?php if ($description !== '') : ?>
            <div class="iro-book-description" data-iro-desc>
                <p><?php echo esc_html($book['description']); ?></p>
            </div>
            <button type="button" class="iro-book-more" data-iro-expand
                data-open-label="<?php esc_attr_e('展开全部', 'sakurairo'); ?>"
                data-close-label="<?php esc_attr_e('收起', 'sakurairo'); ?>" hidden><?php esc_html_e('展开全部', 'sakurairo'); ?></button>
        <?php endif; ?>

        <?php if (!empty($book['articles'])) : ?>
            <section class="iro-book-section">
                <h4><?php esc_html_e('读书笔记与书评', 'sakurairo'); ?></h4>
                <ul>
                    <?php foreach ($book['articles'] as $article) : ?>
                        <li><a href="<?php echo esc_url(get_permalink($article)); ?>"><?php echo esc_html(get_the_title($article)); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if (!empty($book['editions'])) : ?>
            <section class="iro-book-section">
                <h4><?php esc_html_e('其他版本', 'sakurairo'); ?></h4>
                <ul>
                    <?php foreach ($book['editions'] as $edition) : ?>
                        <?php $meta_line = implode(' · ', array_filter(array($edition['publisher'], $edition['year'], $edition['language']))); ?>
                        <li>
                            <a href="<?php echo esc_url(add_query_arg('book', $edition['id'], $edition_base)); ?>" data-iro-edition="<?php echo (int) $edition['id']; ?>"><?php echo esc_html($edition['title']); ?></a>
                            <?php if ($meta_line !== '') : ?><small><?php echo esc_html($meta_line); ?></small><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if (!empty($book['url']) || !empty($book['openlibrary']) || !empty($book['google']) || !empty($book['share_url'])) : ?>
            <footer class="iro-book-links">
                <?php if (!empty($book['url'])) : ?><a href="<?php echo esc_url($book['url']); ?>" rel="noopener noreferrer" target="_blank">NeoDB</a><?php endif; ?>
                <?php if (!empty($book['openlibrary'])) : ?><a href="<?php echo esc_url($book['openlibrary']); ?>" rel="noopener noreferrer" target="_blank">Open Library</a><?php endif; ?>
                <?php if (!empty($book['google'])) : ?>
                    <a class="iro-book-google" href="<?php echo esc_url($book['google']['url']); ?>" rel="noopener noreferrer" target="_blank"><img src="https://books.google.com/googlebooks/images/poweredby.png" loading="lazy" alt="Powered by Google"></a>
                <?php endif; ?>
                <?php if (!empty($book['share_url'])) : ?>
                    <button type="button" class="iro-book-share" data-iro-share-book data-url="<?php echo esc_url($book['share_url']); ?>" data-title="<?php echo esc_attr($book['title']); ?>"><?php esc_html_e('分享', 'sakurairo'); ?></button>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </div>
</div>
