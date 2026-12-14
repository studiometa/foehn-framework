<?php

/** Starter: SingleController with pages/single.twig, or pages/password.twig. */

declare(strict_types=1);

get_header();
the_post();

if (post_password_required()) {
    get_template_part('parts/password');
} else {
    $thumbnail_id = get_post_thumbnail_id();
    $author = get_the_author();
    ?>
  <article class="post post--single" id="post-<?php the_ID(); ?>">
    <header class="post__header">
      <div class="container">
        <h1 class="post__title"><?php the_title(); ?></h1>

        <div class="post__meta">
          <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date(
              'j F Y',
          )); ?></time>
          <?php if ($author): ?>
            <span class="post__author">
              <?php echo esc_html(sprintf(__('by %s', 'starter-theme'), $author)); ?>
            </span>
          <?php endif; ?>
        </div>
      </div>
    </header>

    <?php

    if ($thumbnail_id):
        $meta = wp_get_attachment_metadata($thumbnail_id);
        ?>
      <figure class="post__thumbnail">
        <img
          src="<?php echo esc_url((string) wp_get_attachment_image_url($thumbnail_id, 'large')); ?>"
          alt="<?php echo esc_attr((string) get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true)); ?>"
          width="<?php echo esc_attr((string) ($meta['width'] ?? '')); ?>"
          height="<?php echo esc_attr((string) ($meta['height'] ?? '')); ?>"
          loading="eager" />
      </figure>
    <?php endif; ?>

    <div class="post__content container">
      <div class="post__body prose">
        <?php the_content(); ?>
      </div>
    </div>
  </article>
    <?php
}

get_footer();
