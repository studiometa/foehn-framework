<?php

/** Starter: Error404Controller with pages/404.twig. */

declare(strict_types=1);

get_header();
?>
  <div class="error-404 container">
    <h1><?php esc_html_e('Page not found', 'starter-theme'); ?></h1>
    <p>
      <?php esc_html_e('The page you are looking for does not exist or has moved.', 'starter-theme'); ?>
    </p>
    <a href="<?php echo esc_url(home_url()); ?>" class="btn btn--primary">
      <?php esc_html_e('Back to the home page', 'starter-theme'); ?>
    </a>
  </div>
<?php

get_footer();
