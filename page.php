<?php
defined( 'ABSPATH' ) || exit;
the_post();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="elementor">
  <div class="if-frame-header"><?php echo do_shortcode( '[intraflow_frame slot="header"]' ); ?></div>
  <main id="main" tabindex="-1"><?php the_content(); ?></main>
  <?php echo do_shortcode( '[intraflow_frame slot="footer"]' ); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
