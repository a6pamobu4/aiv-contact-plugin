<?php
/**
 * Site-level CAPTCHA settings and verification.
 *
 * @package AIV_Contact
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get the supported external CAPTCHA providers.
 *
 * @return array<string,string>
 */
function aiv_contact_captcha_providers(): array {
	return array(
		'yandex'    => 'Yandex SmartCaptcha',
		'turnstile' => 'Cloudflare Turnstile',
	);
}

/** Add CAPTCHA settings under AIV Forms. */
function aiv_contact_add_captcha_settings_page(): void {
	add_submenu_page( 'edit.php?post_type=aiv_contact_form', __( 'Spam protection', 'aiv-contact' ), __( 'Spam protection', 'aiv-contact' ), 'manage_options', 'aiv-contact-captcha', 'aiv_contact_render_captcha_settings' );
}

/** Register the private site option. */
function aiv_contact_register_captcha_settings(): void {
	register_setting(
		'aiv_contact_captcha',
		'aiv_contact_captcha',
		array( 'sanitize_callback' => 'aiv_contact_sanitize_captcha_settings' )
	);
}

/**
 * Validate the provider and keys before activating the option.
 *
 * @param mixed $input Submitted options.
 * @return array<string,mixed>
 */
function aiv_contact_sanitize_captcha_settings( $input ): array {
	$previous = (array) get_option( 'aiv_contact_captcha', array() );
	$input    = is_array( $input ) ? $input : array();
	$provider = sanitize_key( $input['provider'] ?? '' );
	$options  = array( 'provider' => $provider );

	$providers = aiv_contact_captcha_providers();
	foreach ( array_keys( $providers ) as $key ) {
		$site_key        = sanitize_text_field( $input[ $key ]['site_key'] ?? '' );
		$secret          = sanitize_text_field( $input[ $key ]['secret'] ?? '' );
		$options[ $key ] = array(
			'site_key' => $site_key,
			'secret'   => '' === $secret ? ( $previous[ $key ]['secret'] ?? '' ) : $secret,
		);

		if ( $key === $provider && ( '' === $site_key || '' === $options[ $key ]['secret'] ) ) {
			add_settings_error( 'aiv_contact_captcha', 'missing_keys', __( 'Enter both keys for the selected CAPTCHA provider.', 'aiv-contact' ) );
			return $previous;
		}
	}

	if ( ! isset( $providers[ $provider ] ) ) {
		$options['provider'] = '';
	}

	return $options;
}

/** Render site-wide settings without exposing saved secrets to the browser. */
function aiv_contact_render_captcha_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$options = (array) get_option( 'aiv_contact_captcha', array() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Spam protection', 'aiv-contact' ); ?></h1>
		<?php settings_errors(); ?>
		<form action="options.php" method="post">
			<?php settings_fields( 'aiv_contact_captcha' ); ?>
			<p>
				<label for="aiv-captcha-provider"><?php esc_html_e( 'Provider', 'aiv-contact' ); ?></label>
				<select id="aiv-captcha-provider" name="aiv_contact_captcha[provider]">
					<option value=""><?php esc_html_e( 'Built-in protection only', 'aiv-contact' ); ?></option>
					<?php foreach ( aiv_contact_captcha_providers() as $provider => $label ) : ?>
						<option value="<?php echo esc_attr( $provider ); ?>" <?php selected( $options['provider'] ?? '', $provider ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php foreach ( aiv_contact_captcha_providers() as $provider => $label ) : ?>
				<fieldset>
					<legend><strong><?php echo esc_html( $label ); ?></strong></legend>
					<p><label><?php esc_html_e( 'Site key / client key', 'aiv-contact' ); ?>
						<input type="text" class="regular-text" name="aiv_contact_captcha[<?php echo esc_attr( $provider ); ?>][site_key]" value="<?php echo esc_attr( $options[ $provider ]['site_key'] ?? '' ); ?>">
					</label></p>
					<p><label><?php esc_html_e( 'Secret key / server key', 'aiv-contact' ); ?>
						<input type="password" class="regular-text" autocomplete="new-password" name="aiv_contact_captcha[<?php echo esc_attr( $provider ); ?>][secret]" placeholder="<?php echo ! empty( $options[ $provider ]['secret'] ) ? esc_attr__( 'Saved. Leave blank to keep it.', 'aiv-contact' ) : ''; ?>">
					</label></p>
				</fieldset>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * Read the active provider and its credentials.
 *
 * @return array<string,string>
 */
function aiv_contact_get_captcha(): array {
	$options  = (array) get_option( 'aiv_contact_captcha', array() );
	$provider = $options['provider'] ?? '';
	if ( ! isset( aiv_contact_captcha_providers()[ $provider ] ) ) {
		return array();
	}

	return array( 'provider' => $provider ) + ( $options[ $provider ] ?? array() );
}

/**
 * Verify the token against the configured provider and site hostname.
 *
 * @param mixed $token Submitted CAPTCHA token.
 * @return WP_Error|null
 */
function aiv_contact_verify_captcha( $token ): ?WP_Error {
	$captcha = aiv_contact_get_captcha();
	if ( empty( $captcha ) ) {
		return null;
	}

	if ( ! is_string( $token ) || '' === $token || strlen( $token ) > 2048 ) {
		return new WP_Error( 'aiv_contact_captcha_required', __( 'Complete the spam check before submitting.', 'aiv-contact' ), array( 'status' => 400 ) );
	}

	$turnstile = 'turnstile' === $captcha['provider'];
	$response  = wp_remote_post(
		$turnstile ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify' : 'https://smartcaptcha.cloud.yandex.ru/validate',
		array(
			'timeout'     => 5,
			'redirection' => 0,
			'body'        => array(
				'secret'                              => $captcha['secret'] ?? '',
				( $turnstile ? 'response' : 'token' ) => $token,
			),
		)
	);
	$result    = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $result ) ) {
		return new WP_Error( 'aiv_contact_captcha_unavailable', __( 'The spam check is temporarily unavailable. Please try again.', 'aiv-contact' ), array( 'status' => 503 ) );
	}

	$valid = $turnstile
		? true === ( $result['success'] ?? false ) && 'aiv_contact' === ( $result['action'] ?? '' )
		: 'ok' === ( $result['status'] ?? '' );
	$host  = $result[ $turnstile ? 'hostname' : 'host' ] ?? '';
	if ( ! $valid || ! is_string( $host ) || '' === $host || 0 !== strcasecmp( $host, (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
		return new WP_Error( 'aiv_contact_captcha_failed', __( 'The spam check failed. Please try again.', 'aiv-contact' ), array( 'status' => 400 ) );
	}

	return null;
}
