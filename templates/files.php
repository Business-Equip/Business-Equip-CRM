<?php
/**
 * Files panel: upload, preview and download documents and images.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     entity: \BusinessEquip\CRM\Entity,
 *     record: array<string, mixed>,
 *     files: array<int, array<string, mixed>>,
 *     images: array<int, array<string, mixed>>,
 *     documents: array<int, array<string, mixed>>,
 *     max_size: int
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Files;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_file_meta = static function ( array $file ): string {
	$author = get_userdata( (int) $file['created_by'] );
	$time   = strtotime( $file['created_at'] . ' UTC' );

	return implode(
		' · ',
		array(
			size_format( (int) $file['file_size'], (int) $file['file_size'] < MB_IN_BYTES ? 0 : 1 ),
			$author ? $author->display_name : __( 'Unknown user', 'business-equip-crm' ),
			wp_date( get_option( 'date_format' ), $time ),
		)
	);
};

$be_crm_delete_form = static function ( array $file ): void {
	?>
	<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
		<?php Controller::form_fields( 'file_delete' ); ?>
		<input type="hidden" name="be_crm_file_id" value="<?php echo esc_attr( (string) $file['id'] ); ?>">
		<?php /* translators: %s: file name. */ ?>
		<button type="submit" class="be-crm__link-button" data-confirm="<?php echo esc_attr( sprintf( __( 'Delete %s? This cannot be undone.', 'business-equip-crm' ), $file['original_name'] ) ); ?>"><?php esc_html_e( 'Delete', 'business-equip-crm' ); ?></button>
	</form>
	<?php
};
?>
<section class="be-crm__section be-crm__files" id="be-crm-files">
	<header class="be-crm__section-header">
		<h3><?php esc_html_e( 'Files', 'business-equip-crm' ); ?> <span class="be-crm__badge"><?php echo esc_html( (string) count( $data['files'] ) ); ?></span></h3>
	</header>

	<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" enctype="multipart/form-data" class="be-crm__file-form">
		<?php Controller::form_fields( 'file_upload' ); ?>
		<input type="hidden" name="be_crm_entity" value="<?php echo esc_attr( $data['entity']->key ); ?>">
		<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $data['record']['id'] ); ?>">
		<label class="screen-reader-text" for="be-crm-files-input"><?php esc_html_e( 'Documents or images to upload', 'business-equip-crm' ); ?></label>
		<input type="file" id="be-crm-files-input" name="be_crm_files[]" multiple required data-max-size="<?php echo esc_attr( (string) $data['max_size'] ); ?>">
		<button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Upload', 'business-equip-crm' ); ?></button>
		<p class="be-crm__hint">
			<?php
			/* translators: %s: maximum file size, e.g. 64 MB. */
			echo esc_html( sprintf( __( 'Documents and images, several at once if you like. Up to %s per file.', 'business-equip-crm' ), size_format( $data['max_size'] ) ) );
			?>
		</p>
	</form>

	<?php if ( empty( $data['files'] ) ) : ?>
		<p class="be-crm__empty"><?php esc_html_e( 'No files yet.', 'business-equip-crm' ); ?></p>
	<?php endif; ?>

	<?php if ( ! empty( $data['images'] ) ) : ?>
		<h4 class="be-crm__subheading"><?php esc_html_e( 'Images', 'business-equip-crm' ); ?></h4>
		<ul class="be-crm__gallery">
			<?php foreach ( $data['images'] as $be_crm_file ) : ?>
				<li class="be-crm__gallery-item">
					<a href="<?php echo esc_url( Files::url( $be_crm_file ) ); ?>" target="_blank" rel="noopener" class="be-crm__gallery-link">
						<img src="<?php echo esc_url( Files::url( $be_crm_file, 'preview' ) ); ?>" alt="<?php echo esc_attr( $be_crm_file['original_name'] ); ?>" loading="lazy">
					</a>
					<div class="be-crm__gallery-caption">
						<a href="<?php echo esc_url( Files::url( $be_crm_file, 'download' ) ); ?>" class="be-crm__file-name" title="<?php esc_attr_e( 'Download', 'business-equip-crm' ); ?>"><?php echo esc_html( $be_crm_file['original_name'] ); ?></a>
						<span class="be-crm__file-meta"><?php echo esc_html( $be_crm_file_meta( $be_crm_file ) ); ?></span>
						<?php $be_crm_delete_form( $be_crm_file ); ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( ! empty( $data['documents'] ) ) : ?>
		<h4 class="be-crm__subheading"><?php esc_html_e( 'Documents', 'business-equip-crm' ); ?></h4>
		<ul class="be-crm__file-list">
			<?php foreach ( $data['documents'] as $be_crm_file ) : ?>
				<li class="be-crm__file">
					<span class="be-crm__file-type"><?php echo esc_html( strtoupper( (string) pathinfo( (string) $be_crm_file['original_name'], PATHINFO_EXTENSION ) ) ); ?></span>
					<a href="<?php echo esc_url( Files::url( $be_crm_file ) ); ?>" target="_blank" rel="noopener" class="be-crm__file-name"><?php echo esc_html( $be_crm_file['original_name'] ); ?></a>
					<span class="be-crm__file-meta"><?php echo esc_html( $be_crm_file_meta( $be_crm_file ) ); ?></span>
					<a href="<?php echo esc_url( Files::url( $be_crm_file, 'download' ) ); ?>" class="be-crm__file-action"><?php esc_html_e( 'Download', 'business-equip-crm' ); ?></a>
					<?php $be_crm_delete_form( $be_crm_file ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
