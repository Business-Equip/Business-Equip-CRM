<?php
/**
 * Flash messages.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{messages: array<int, array{type: string, message: string, url: string, label: string}>} $data
 */

defined( 'ABSPATH' ) || exit;

foreach ( $data['messages'] as $be_crm_notice ) :
	$be_crm_class = 'error' === $be_crm_notice['type'] ? 'be-crm__notice--error' : 'be-crm__notice--success';
	?>
	<div class="be-crm__notice <?php echo esc_attr( $be_crm_class ); ?>" role="<?php echo 'error' === $be_crm_notice['type'] ? 'alert' : 'status'; ?>">
		<?php echo esc_html( $be_crm_notice['message'] ); ?>
		<?php if ( '' !== ( $be_crm_notice['url'] ?? '' ) ) : ?>
			<a href="<?php echo esc_url( $be_crm_notice['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $be_crm_notice['label'] ); ?></a>
		<?php endif; ?>
	</div>
	<?php
endforeach;
