<?php

/** Starter: PageController with pages/page.twig, or pages/password.twig. */

declare(strict_types=1);

get_header();
the_post();

if (post_password_required()) {
    get_template_part('parts/password');
} else { ?>
  <article class="page" id="page-<?php the_ID(); ?>">
    <header class="page__header">
      <h1 class="page__title"><?php the_title(); ?></h1>
    </header>

    <div class="page__content">
      <?php the_content(); ?>
    </div>
  </article>
    <?php }

get_footer();
