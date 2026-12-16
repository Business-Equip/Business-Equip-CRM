<?php
/**
 * "BE CRM full width" page template for classic themes.
 *
 * Uses the theme's header and footer, with the page content in a wide area.
 *
 * @package BusinessEquip\CRM
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="be-crm-page">
	<?php
	while ( have_posts() ) :
		the_post();
		the_content();
	endwhile;
	?>
</main>
<?php
get_footer();
