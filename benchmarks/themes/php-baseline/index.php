<?php

/**
 * Starter: ArchiveController with pages/archive.twig and sections/posts.twig.
 * The front page, the blog, the archives and the terms.
 */

declare(strict_types=1);

get_header();

$archive_description = get_the_archive_description();
?>
  <div class="archive">
    <header class="archive__header container">
      <h1 class="archive__title"><?php echo get_the_archive_title(); ?></h1>

      <?php if ($archive_description !== ''): ?>
        <div class="archive__description">
          <?php echo $archive_description; ?>
        </div>
      <?php endif; ?>
    </header>

    <div class="archive__posts container">
      <?php // Føhn's foehn_section(): the section's template in its wrapper. ?>
      <div id="foehn-section-posts" data-foehn-section="posts">
        <?php if (have_posts()): ?>
  <div class="grid grid--3">
          <?php while (have_posts()):
              the_post(); ?>
            <?php get_template_part('parts/card-post'); ?>
          <?php endwhile; ?>
  </div>

          <?php get_template_part('parts/pagination'); ?>
        <?php else: ?>
  <p>
    <?php esc_html_e('No posts found.', 'starter-theme'); ?>
  </p>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php

get_footer();
