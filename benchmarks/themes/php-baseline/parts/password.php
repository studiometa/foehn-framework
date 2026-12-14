<?php

/** Starter: pages/password.twig. In The Loop. */

declare(strict_types=1);

?>
  <article class="page page--password" id="post-<?php the_ID(); ?>">
    <header class="page__header">
      <h1 class="page__title"><?php the_title(); ?></h1>
    </header>

    <div class="page__content">
      <?php echo get_the_password_form(); ?>
    </div>
  </article>
