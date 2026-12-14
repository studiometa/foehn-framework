<?php

/** Starter: components/card-post.twig. In The Loop. */

declare(strict_types=1);

$thumbnail_id = get_post_thumbnail_id();
?>
<article class="card-post">
  <?php if ($thumbnail_id): ?>
    <figure class="card-post__thumbnail">
      <a href="<?php the_permalink(); ?>">
        <img
          src="<?php echo esc_url((string) wp_get_attachment_image_url($thumbnail_id, 'card')); ?>"
          alt="<?php echo esc_attr((string) get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true)); ?>"
          loading="lazy"
          width="400"
          height="300" />
      </a>
    </figure>
  <?php endif; ?>

  <div class="card-post__content">
    <h3 class="card-post__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>

    <time class="card-post__date" datetime="<?php echo esc_attr(get_the_date(
        'c',
    )); ?>"><?php echo esc_html(get_the_date('j F Y')); ?></time>

    <?php

    // As in the starter: no excerpt for a protected post. The "Read More" link is
    // the one Timber adds.
    $excerpt = post_password_required() ? '' : get_the_excerpt();
    if ($excerpt !== ''): ?>
      <p class="card-post__excerpt">
        <?php echo $excerpt; ?> <a href="<?php the_permalink(); ?>" class="read-more">Read More</a>
      </p>
    <?php endif; ?>
  </div>
</article>
