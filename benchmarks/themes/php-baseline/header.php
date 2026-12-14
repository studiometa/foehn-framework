<?php

/** Starter: layouts/base.twig (top) and components/header.twig. */

declare(strict_types=1);

$header_items = baseline_menu_items('header');
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
  <head>
    <meta charset="<?php bloginfo('charset'); ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <?php wp_head(); ?>
  </head>
  <body class="<?php echo esc_attr(implode(' ', get_body_class())); ?>">
    <?php wp_body_open(); ?>

    <a class="skip-link screen-reader-text" href="#main"><?php esc_html_e('Skip to content', 'starter-theme'); ?></a>

    <header class="site-header">
  <div class="container">
    <a href="<?php echo esc_url(home_url()); ?>" class="site-header__logo" rel="home"><?php echo esc_html(get_bloginfo(
        'name',
    )); ?></a>

    <?php if ($header_items !== []): ?>
      <nav class="site-header__nav" aria-label="<?php esc_attr_e('Main navigation', 'starter-theme'); ?>">
        <ul>
          <?php foreach ($header_items as $item): ?>
            <li class="<?php echo esc_attr($item['classes']); ?>">
              <a
                href="<?php echo esc_url($item['link']); ?>"
                <?php if ($item['external']): ?> target="_blank" rel="noopener"<?php endif; ?>>
                <?php echo esc_html($item['title']); ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </nav>
    <?php endif; ?>

    <?php // Føhn's languages() is empty without Polylang, and the site has no Polylang. ?>
  </div>
</header>

    <main id="main" class="site-main">
