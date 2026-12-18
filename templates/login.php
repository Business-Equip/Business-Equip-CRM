<?php
/**
 * Shown to visitors who are not logged in: a sign-in card.
 *
 * @package BusinessEquip\CRM
 */

defined( 'ABSPATH' ) || exit;

$be_crm_return    = esc_url_raw( add_query_arg( array() ) );
$be_crm_site_name = get_bloginfo( 'name' );
$be_crm_icon      = get_site_icon_url( 96 );
?>
<div class="be-crm be-crm-login">
	<div class="be-crm-login__card">
		<div class="be-crm-login__brand">
			<?php if ( $be_crm_icon ) : ?>
				<img class="be-crm-login__logo" src="<?php echo esc_url( $be_crm_icon ); ?>" alt="" width="48" height="48">
			<?php else : ?>
				<span class="be-crm-login__logo be-crm-login__logo--initial" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( (string) $be_crm_site_name, 0, 1 ) ) ); ?></span>
			<?php endif; ?>
			<h1 class="be-crm-login__title"><?php esc_html_e( 'Sign in to the CRM', 'business-equip-crm' ); ?></h1>
			<p class="be-crm-login__subtitle"><?php echo esc_html( $be_crm_site_name ); ?></p>
		</div>

		<?php
		wp_login_form(
			array(
				'redirect'       => $be_crm_return,
				'form_id'        => 'be-crm-login-form',
				'label_username' => __( 'Email or username', 'business-equip-crm' ),
				'label_password' => __( 'Password', 'business-equip-crm' ),
				'label_remember' => __( 'Keep me signed in', 'business-equip-crm' ),
				'label_log_in'   => __( 'Sign in', 'business-equip-crm' ),
				'id_username'    => 'be-crm-user-login',
				'id_password'    => 'be-crm-user-pass',
				'id_remember'    => 'be-crm-remember',
				'id_submit'      => 'be-crm-login-submit',
				'remember'       => true,
				'value_remember' => true,
			)
		);
		?>

		<p class="be-crm-login__lost">
			<a href="<?php echo esc_url( wp_lostpassword_url( $be_crm_return ) ); ?>"><?php esc_html_e( 'Forgotten your password?', 'business-equip-crm' ); ?></a>
		</p>
	</div>
</div>
