<?php
/**
 * Full-page app layout for CRM pages, used instead of the theme's templates.
 *
 * @package BusinessEquip\CRM
 */

defined( 'ABSPATH' ) || exit;

$be_crm_user = wp_get_current_user();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
		<title><?php echo esc_html( wp_get_document_title() ); ?></title>
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class( $be_crm_user->exists() ? 'be-crm-app' : 'be-crm-app be-crm-app--signed-out' ); ?>>
<?php wp_body_open(); ?>

<header class="be-crm-app__bar">
	<div class="be-crm-app__bar-inner">
		<a class="be-crm-app__brand" href="<?php echo esc_url( get_permalink() ); ?>">
			<?php echo esc_html( get_bloginfo( 'name' ) ); ?> <span><?php esc_html_e( 'CRM', 'business-equip-crm' ); ?></span>
		</a>
		<nav class="be-crm-app__user" aria-label="<?php esc_attr_e( 'Account', 'business-equip-crm' ); ?>">
			<?php if ( $be_crm_user->exists() ) : ?>
				<span class="be-crm-app__name"><?php echo esc_html( $be_crm_user->display_name ); ?></span>
			<?php endif; ?>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View site', 'business-equip-crm' ); ?></a>
			<?php if ( $be_crm_user->exists() ) : ?>
				<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'business-equip-crm' ); ?></a>
			<?php endif; ?>
		</nav>
	</div>
</header>

<main class="be-crm-app__main">
	<?php
	while ( have_posts() ) :
		the_post();
		the_content();
	endwhile;
	?>
</main>

<?php wp_footer(); ?>
</body>
</html>
