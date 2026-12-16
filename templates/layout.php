<?php
/**
 * CRM layout: navigation plus the current view.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{current_view: string, notices: array<int, array{type: string, message: string}>, content: string, full_width: bool} $data
 */

use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;
?>
<div class="be-crm<?php echo $data['full_width'] ? ' be-crm--full' : ''; ?>" id="be-crm">
	<div class="be-crm__inner">
	<nav class="be-crm__nav" aria-label="<?php esc_attr_e( 'CRM navigation', 'business-equip-crm' ); ?>">
		<button type="button" class="be-crm__nav-toggle" aria-expanded="false" aria-controls="be-crm-menu">
			<?php esc_html_e( 'Menu', 'business-equip-crm' ); ?>
		</button>
		<ul class="be-crm__menu" id="be-crm-menu">
			<?php foreach ( Router::views() as $be_crm_key => $be_crm_label ) : ?>
				<li>
					<a
						href="<?php echo esc_url( Router::url( $be_crm_key ) ); ?>"
						class="be-crm__menu-link<?php echo $be_crm_key === $data['current_view'] ? ' is-active' : ''; ?>"
						<?php echo $be_crm_key === $data['current_view'] ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( $be_crm_label ); ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>

	<div class="be-crm__main">
		<?php \BusinessEquip\CRM\View::output( 'notices', array( 'messages' => $data['notices'] ) ); ?>
		<?php
		// Content is built from escaped templates.
		echo $data['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	</div>
	</div>
</div>
