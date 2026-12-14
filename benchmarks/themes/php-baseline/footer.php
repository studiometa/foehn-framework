<?php

/** Starter: components/footer.twig and layouts/base.twig (bottom). */

declare(strict_types=1);

$footer_items = baseline_menu_items('footer');
$legal_items = baseline_menu_items('legal');
?>
    </main>

    <footer class="site-footer">
  <div class="container">
    <?php if ($footer_items !== []): ?>
      <nav class="site-footer__nav" aria-label="<?php esc_attr_e('Footer navigation', 'starter-theme'); ?>">
        <ul>
          <?php foreach ($footer_items as $item): ?>
            <li><a href="<?php echo esc_url($item['link']); ?>"><?php echo esc_html($item['title']); ?></a></li>
          <?php endforeach; ?>
        </ul>
      </nav>
    <?php endif; ?>

    <p class="site-footer__copy">
      &copy; <?php echo esc_html(date('Y')); ?> <?php echo esc_html(get_bloginfo('name')); ?>. <?php esc_html_e(
          'All rights reserved.',
          'starter-theme',
      ); ?>
    </p>

    <?php if ($legal_items !== []): ?>
      <nav class="site-footer__legal" aria-label="<?php esc_attr_e('Legal notices', 'starter-theme'); ?>">
        <ul>
          <?php foreach ($legal_items as $item): ?>
            <li><a href="<?php echo esc_url($item['link']); ?>"><?php echo esc_html($item['title']); ?></a></li>
          <?php endforeach; ?>
        </ul>
      </nav>
    <?php endif; ?>
  </div>
</footer>

    <?php wp_footer(); ?>
  </body>
</html>
