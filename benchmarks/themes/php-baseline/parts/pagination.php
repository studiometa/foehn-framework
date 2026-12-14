<?php

/** Starter: components/pagination.twig. */

declare(strict_types=1);

$pagination = baseline_pagination();

if ($pagination === null) {
    return;
}
?>
  <nav class="pagination" aria-label="<?php esc_attr_e('Pagination', 'starter-theme'); ?>">
    <?php if ($pagination['prev'] !== null): ?>
      <a href="<?php echo esc_url($pagination['prev']); ?>" class="pagination__prev" aria-label="<?php esc_attr_e(
          'Previous page',
          'starter-theme',
      ); ?>">
        <?php echo baseline_icon('arrow-left', ['size' => 16]); ?> <?php esc_html_e('Previous', 'starter-theme'); ?>
      </a>
    <?php endif; ?>

    <ul class="pagination__pages">
      <?php foreach ($pagination['pages'] as $page): ?>
        <li>
          <?php if ($page['current']): ?>
            <span class="pagination__page pagination__page--current" aria-current="page">
              <?php echo esc_html($page['title']); ?>
            </span>
          <?php else: ?>
            <a href="<?php echo esc_url($page['link']); ?>" class="pagination__page"><?php echo $page['title']; ?></a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>

    <?php if ($pagination['next'] !== null): ?>
      <a href="<?php echo esc_url($pagination['next']); ?>" class="pagination__next" aria-label="<?php esc_attr_e(
          'Next page',
          'starter-theme',
      ); ?>">
        <?php esc_html_e('Next', 'starter-theme'); ?> <?php echo baseline_icon('arrow-right', ['size' => 16]); ?>
      </a>
    <?php endif; ?>
  </nav>
