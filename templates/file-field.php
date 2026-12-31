<?php
/**
 * File input on an add / edit form.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{has_errors: bool} $data
 */

defined( 'ABSPATH' ) || exit;

$be_crm_max_size  = (int) wp_max_upload_size();
$be_crm_max_total = (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
?>
<div class="be-crm__field be-crm__field--files">
	<label for="be-crm-files-input"><?php esc_html_e( 'Add files', 'business-equip-crm' ); ?></label>
	<input type="file" id="be-crm-files-input" name="be_crm_files[]" multiple data-max-size="<?php echo esc_attr( (string) $be_crm_max_size ); ?>" data-max-total="<?php echo esc_attr( (string) $be_crm_max_total ); ?>">
	<p class="be-crm__hint">
		<?php
		/* translators: %s: maximum file size, e.g. 64 MB. */
		echo esc_html( sprintf( __( 'Documents and images, several at once if you like. Up to %s per file.', 'business-equip-crm' ), size_format( $be_crm_max_size ) ) );
		?>
	</p>
	<?php if ( $data['has_errors'] ) : ?>
		<p class="be-crm__error"><?php esc_html_e( 'If you had chosen files, please choose them again.', 'business-equip-crm' ); ?></p>
	<?php endif; ?>
</div>
