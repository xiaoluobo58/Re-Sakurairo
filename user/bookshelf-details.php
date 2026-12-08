<?php
/** Shared summary for the bookshelf list, focus panel and dialog. */

$book = $args;
$authors = preg_split('/[、，]|\s+\/\s+/u', $book['author'], -1, PREG_SPLIT_NO_EMPTY);
$author = count($authors) > 2
    ? sprintf(__('%1$s 等 %2$d 人', 'sakurairo'), implode('、', array_slice($authors, 0, 2)), count($authors))
    : $book['author'];
$rating = $book['rating'] ? number_format_i18n($book['rating'], floor($book['rating']) == $book['rating'] ? 0 : 1) . ' / 5' : '';
$fields = array(
    'author' => array(__('作者', 'sakurairo'), $author, $book['author']),
    'isbn' => array('ISBN', $book['isbn'], ''),
    'publisher' => array(__('出版社', 'sakurairo'), $book['publisher'], $book['publisher']),
    'year' => array(__('出版年份', 'sakurairo'), $book['year'], ''),
    'rating' => array(__('博主评分', 'sakurairo'), $rating, ''),
);
$description = trim(preg_replace('/\s+/u', ' ', $book['description']));
$excerpt = wp_html_excerpt($description, 180, '…');
?>
<div class="iro-book-data" data-iro-book-data>
    <dl class="iro-book-fields">
        <?php foreach ($fields as $field => list($label, $value, $full)) : ?>
            <?php if ($value === '') { continue; } ?>
            <div class="iro-book-field" data-field="<?php echo esc_attr($field); ?>">
                <dt><?php echo esc_html($label); ?></dt>
                <dd<?php if ($full !== '') : ?> title="<?php echo esc_attr($full); ?>"<?php endif; ?>>
                    <?php if ($field === 'author' && count($authors) > 2) : ?>
                        <span><?php echo esc_html(implode('、', array_slice($authors, 0, 2))); ?></span>
                        <small><?php echo esc_html(sprintf(__('共 %d 位作者', 'sakurairo'), count($authors))); ?></small>
                    <?php else : ?>
                        <?php echo esc_html($value); ?>
                    <?php endif; ?>
                </dd>
            </div>
        <?php endforeach; ?>
        <?php if ($description !== '') : ?>
            <div class="iro-book-field" data-field="description">
                <dt><?php esc_html_e('简介', 'sakurairo'); ?></dt>
                <dd data-iro-excerpt data-truncated="<?php echo $description === $excerpt ? '0' : '1'; ?>"><?php echo esc_html($excerpt); ?></dd>
            </div>
        <?php endif; ?>
    </dl>
    <?php if ($description !== '' || $book['articles']) : ?>
        <details class="iro-book-more" data-iro-more>
            <summary data-iro-more-trigger data-intro="<?php esc_attr_e('读完整简介', 'sakurairo'); ?>" data-articles="<?php esc_attr_e('相关文章', 'sakurairo'); ?>"><?php echo esc_html($description !== '' ? __('读完整简介', 'sakurairo') : __('相关文章', 'sakurairo')); ?></summary>
            <div data-iro-reading>
                <?php if ($description !== '') : ?><p class="iro-book-full-description"><?php echo esc_html($book['description']); ?></p><?php endif; ?>
                <?php if ($book['articles']) : ?>
                    <ul aria-label="<?php esc_attr_e('相关文章', 'sakurairo'); ?>">
                        <?php foreach ($book['articles'] as $article) : ?>
                            <li><a href="<?php echo esc_url(get_permalink($article)); ?>"><?php echo esc_html(get_the_title($article)); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </details>
    <?php endif; ?>
    <?php if ($book['url'] || $book['openlibrary'] || $book['google']) : ?>
        <div class="iro-book-sources">
            <?php if ($book['url']) : ?><a href="<?php echo esc_url($book['url']); ?>" rel="noopener noreferrer" target="_blank">NeoDB</a><?php endif; ?>
            <?php if ($book['openlibrary']) : ?><a href="<?php echo esc_url($book['openlibrary']); ?>" rel="noopener noreferrer" target="_blank">Open Library</a><?php endif; ?>
            <?php if ($book['google']) : ?>
                <a class="iro-book-google" href="<?php echo esc_url($book['google']['url']); ?>" rel="noopener noreferrer" target="_blank"><img src="https://books.google.com/googlebooks/images/poweredby.png" alt="Powered by Google"></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
