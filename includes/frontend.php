<?php
/**
 * Public RiotCF forms and submission processing.
 */

defined( 'ABSPATH' ) || exit;

function riotcf_register_frontend(): void {
	add_shortcode( 'riotcf', 'riotcf_shortcode' );

	add_action( 'admin_post_riotcf_challenge', 'riotcf_send_challenge' );
	add_action( 'admin_post_nopriv_riotcf_challenge', 'riotcf_send_challenge' );
	add_action( 'admin_post_riotcf_submit', 'riotcf_receive_submission' );
	add_action( 'admin_post_nopriv_riotcf_submit', 'riotcf_receive_submission' );
	add_action( 'riotcf_prune_frontend_guards', 'riotcf_prune_frontend_guards' );
}

function riotcf_shortcode( $attributes = array() ): string {
	$attributes = shortcode_atts( array( 'id' => '' ), $attributes, 'riotcf' );
	$form       = riotcf_get_form( riotcf_public_form_id( $attributes['id'] ) );

	if ( ! $form ) {
		return '';
	}

	wp_enqueue_style( 'riotcf-frontend', RIOTCF_URL . 'assets/frontend.css', array(), RIOTCF_VERSION );
	wp_enqueue_script( 'riotcf-frontend', RIOTCF_URL . 'assets/frontend.js', array(), RIOTCF_VERSION, true );

	$return_url = is_singular() ? get_permalink( get_queried_object_id() ) : false;

	return riotcf_form_markup( $form, $return_url ?: home_url( '/' ) );
}

function riotcf_public_form_id( $value ): int {
	if ( ! is_scalar( $value ) || ! preg_match( '/^[1-9][0-9]{0,17}$/D', (string) $value ) ) {
		return 0;
	}

	return (int) $value;
}

function riotcf_form_markup( array $form, string $return_url, array $values = array(), array $errors = array() ): string {
	$instance  = wp_unique_id( 'riotcf-' . $form['id'] . '-' );
	$endpoint  = admin_url( 'admin-post.php' );
	$challenge = add_query_arg(
		array(
			'action'      => 'riotcf_challenge',
			'riotcf_form' => $form['id'],
		),
		$endpoint
	);

	ob_start();
	?>
	<div class="riotcf">
		<p class="riotcf__status" data-riotcf-status role="status" aria-atomic="true" tabindex="-1"></p>
		<form class="riotcf__form" method="post" action="<?php echo esc_url( $endpoint ); ?>" data-riotcf-challenge="<?php echo esc_url( $challenge ); ?>" data-riotcf-network-error="<?php esc_attr_e( 'We could not confirm delivery. Please wait a moment before trying again.', 'riot-contact-form' ); ?>">
			<input type="hidden" name="action" value="riotcf_submit">
			<input type="hidden" name="riotcf_form" value="<?php echo esc_attr( $form['id'] ); ?>">
			<input type="hidden" name="riotcf_token" value="<?php echo esc_attr( riotcf_issue_challenge( $form['id'] ) ); ?>">
			<input type="hidden" name="riotcf_return" value="<?php echo esc_url( $return_url ); ?>">

			<div class="riotcf__trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $instance . '-reference' ); ?>"><?php esc_html_e( 'Leave this field blank', 'riot-contact-form' ); ?></label>
				<input type="text" name="riotcf_reference" id="<?php echo esc_attr( $instance . '-reference' ); ?>" tabindex="-1" autocomplete="off">
			</div>

			<?php foreach ( $form['fields'] as $field ) : ?>
				<?php
				$key     = $field['key'];
				$id      = $instance . '-' . $key;
				$name    = 'riotcf_values[' . $key . ']';
				$value   = $values[ $key ] ?? '';
				$error   = $errors[ $key ] ?? '';
				$control = sprintf(
					'id="%1$s" name="%2$s" aria-describedby="%1$s-error"%3$s%4$s',
					esc_attr( $id ),
					esc_attr( $name ),
					$field['required'] ? ' required' : '',
					$error ? ' aria-invalid="true"' : ''
				);
				$limit   = riotcf_field_limit( $field['type'] );
				?>
				<div class="riotcf__field" data-riotcf-field="<?php echo esc_attr( $key ); ?>">
					<?php if ( 'checkbox' === $field['type'] ) : ?>
						<label class="riotcf__checkbox" for="<?php echo esc_attr( $id ); ?>">
							<input <?php echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?> type="checkbox" value="1" <?php checked( $value, '1' ); ?>>
							<span><?php echo esc_html( $field['label'] ); ?><?php if ( $field['required'] ) : ?> <span aria-hidden="true">*</span><?php endif; ?></span>
						</label>
					<?php else : ?>
						<label for="<?php echo esc_attr( $id ); ?>">
							<?php echo esc_html( $field['label'] ); ?><?php if ( $field['required'] ) : ?> <span aria-hidden="true">*</span><?php endif; ?>
						</label>
						<?php if ( 'textarea' === $field['type'] ) : ?>
							<textarea <?php echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?> maxlength="<?php echo esc_attr( $limit ); ?>" rows="5"><?php echo esc_textarea( $value ); ?></textarea>
						<?php elseif ( 'select' === $field['type'] ) : ?>
							<select <?php echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?>>
								<option value=""><?php esc_html_e( 'Select an option', 'riot-contact-form' ); ?></option>
								<?php foreach ( $field['options'] as $option ) : ?>
									<option value="<?php echo esc_attr( str_replace( '&', '&amp;', $option ) ); ?>" <?php selected( $value, $option ); ?>><?php echo esc_html( $option ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<input <?php echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built. ?> type="<?php echo esc_attr( $field['type'] ); ?>" maxlength="<?php echo esc_attr( $limit ); ?>" value="<?php echo esc_attr( str_replace( '&', '&amp;', $value ) ); ?>"<?php if ( in_array( $field['type'], array( 'email', 'tel' ), true ) ) : ?> autocomplete="<?php echo esc_attr( $field['type'] ); ?>"<?php endif; ?>>
						<?php endif; ?>
					<?php endif; ?>
					<span class="riotcf__error" id="<?php echo esc_attr( $id . '-error' ); ?>" data-riotcf-error><?php echo esc_html( $error ); ?></span>
				</div>
			<?php endforeach; ?>

			<button type="submit" class="riotcf__submit"<?php if ( ! empty( $errors ) ) : ?> aria-describedby="<?php echo esc_attr( $instance . '-guidance' ); ?>"<?php endif; ?>><?php esc_html_e( 'Send message', 'riot-contact-form' ); ?></button>
			<?php if ( ! empty( $errors ) ) : ?>
				<span id="<?php echo esc_attr( $instance . '-guidance' ); ?>" class="riotcf__trap"><?php esc_html_e( 'Review the marked fields before sending.', 'riot-contact-form' ); ?></span>
			<?php endif; ?>
		</form>
	</div>
	<?php

	return ob_get_clean();
}

function riotcf_issue_challenge( int $id ): string {
	$payload   = time() . '.' . wp_generate_password( 24, false );
	$signature = hash_hmac( 'sha256', $id . ':' . $payload, wp_salt( 'nonce' ) );

	return $payload . '.' . $signature;
}

function riotcf_send_challenge(): void {
	nocache_headers();
	header( 'Cache-Control: no-store, private' );

	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_send_json_error( array(), 405 );
	}

	$id = riotcf_public_form_id( $_GET['riotcf_form'] ?? '' );
	if ( ! riotcf_get_form( $id ) ) {
		wp_send_json_error( array(), 404 );
	}

	wp_send_json_success( array( 'token' => riotcf_issue_challenge( $id ) ) );
}

function riotcf_challenge_expiry( int $id, string $token ): int {
	if ( ! preg_match( '/^([0-9]{10})\.([A-Za-z0-9]{24})\.([a-f0-9]{64})$/D', $token, $parts ) ) {
		return 0;
	}

	$issued  = (int) $parts[1];
	$expires = $issued + HOUR_IN_SECONDS;
	if ( $issued > time() || $expires <= time() ) {
		return 0;
	}

	$signature = hash_hmac( 'sha256', $id . ':' . $parts[1] . '.' . $parts[2], wp_salt( 'nonce' ) );

	return hash_equals( $signature, $parts[3] ) ? $expires : 0;
}

function riotcf_field_limit( string $type ): int {
	$limits = array(
		'text'     => 200,
		'email'    => 254,
		'tel'      => 60,
		'textarea' => 5000,
		'select'   => 300,
		'checkbox' => 1,
	);

	return $limits[ $type ] ?? 200;
}

function riotcf_read_public_fields( array $fields, array $input ): array {
	$values = array();
	$errors = array();
	$saved  = array();
	$email  = '';

	foreach ( $fields as $field ) {
		$key  = $field['key'];
		$type = $field['type'];
		$raw  = $input[ $key ] ?? '';

		if ( ! is_string( $raw ) ) {
			$errors[ $key ] = __( 'Enter a valid value.', 'riot-contact-form' );
			continue;
		}

		$raw            = trim( wp_unslash( $raw ) );
		$limit          = riotcf_field_limit( $type );
		$values[ $key ] = mb_substr( substr( $raw, 0, ( $limit + 1 ) * 4 ), 0, $limit + 1, 'UTF-8' );

		if ( mb_strlen( $values[ $key ], 'UTF-8' ) > $limit ) {
			/* translators: %d: maximum number of characters. */
			$errors[ $key ] = sprintf( __( 'Use %d characters or fewer.', 'riot-contact-form' ), $limit );
			continue;
		}

		if ( 'checkbox' === $type ) {
			if ( '' !== $raw && '1' !== $raw ) {
				$errors[ $key ] = __( 'Choose a valid option.', 'riot-contact-form' );
				continue;
			}
			$value = $raw;
		} elseif ( 'select' === $type ) {
			if ( '' !== $raw && ! in_array( $raw, $field['options'], true ) ) {
				$errors[ $key ] = __( 'Choose a listed option.', 'riot-contact-form' );
				continue;
			}
			$value = $raw;
		} elseif ( 'email' === $type ) {
			if ( '' !== $raw && ( sanitize_email( $raw ) !== $raw || ! is_email( $raw ) ) ) {
				$errors[ $key ] = __( 'Enter a valid email address.', 'riot-contact-form' );
				continue;
			}
			$value = $raw;
			if ( '' === $email ) {
				$email = $value;
			}
		} else {
			$value = 'textarea' === $type ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
		}

		if ( '' === $value && $field['required'] ) {
			$errors[ $key ] = 'checkbox' === $type
				? __( 'Check this box to continue.', 'riot-contact-form' )
				: __( 'This field is required.', 'riot-contact-form' );
			continue;
		}

		if ( 'checkbox' === $type ) {
			$value = '1' === $value ? __( 'Yes', 'riot-contact-form' ) : __( 'No', 'riot-contact-form' );
		}

		$saved[] = array(
			'label' => $field['label'],
			'value' => $value,
		);
	}

	return array( $values, $errors, $saved, $email );
}

function riotcf_guard_identity(): string {
	$ip = $_SERVER['REMOTE_ADDR'] ?? '';
	if ( ! is_string( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return 'unknown';
	}

	$address = inet_pton( $ip );
	if ( substr( $address, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
		return substr( $address, 12 );
	}

	// Group IPv6 privacy addresses on the same network into one rate limit.
	return 16 === strlen( $address ) ? substr( $address, 0, 8 ) : $address;
}

function riotcf_rate_allows_submission( int $id, string $identity ): ?bool {
	global $wpdb;

	$window = 10 * MINUTE_IN_SECONDS;
	$expiry = ( intdiv( time(), $window ) + 1 ) * $window;
	$hash   = hash_hmac( 'sha256', $id . ':' . $identity, wp_salt( 'auth' ) );
	$key    = sprintf( 'riotcf_guard_%010d_rate_%s', $expiry, $hash );

	if ( ! wp_next_scheduled( 'riotcf_prune_frontend_guards' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'riotcf_prune_frontend_guards' );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Initialize the counter without overwriting an existing value.
	$inserted = $wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, '0', 'no')",
			$wpdb->options,
			$key
		)
	);
	if ( false === $inserted ) {
		return null;
	}

	// A query matching one row means the request claimed one of the eight slots in this window.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic update avoids racing a cached counter.
	$updated = $wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < 8',
			$wpdb->options,
			$key
		)
	);

	return false === $updated ? null : 1 === $updated;
}

function riotcf_claim_submission( string $token, string $identity, array $fields, int $expires ): ?bool {
	global $wpdb;

	$data = wp_json_encode( $fields );
	$hash = hash_hmac( 'sha256', $token . ':' . $identity . ':' . $data, wp_salt( 'auth' ) );
	$key  = sprintf( 'riotcf_guard_%010d_receipt_%s', $expires, $hash );

	// Bind cached tokens to both the sender and the submitted values.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Claiming the unique key must be atomic.
	$inserted = $wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, '1', 'no')",
			$wpdb->options,
			$key
		)
	);

	return false === $inserted ? null : 1 === $inserted;
}

function riotcf_prune_frontend_guards(): void {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- These internal rows bypass the options cache.
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s AND option_name < %s',
			$wpdb->options,
			$wpdb->esc_like( 'riotcf_guard_' ) . '%',
			sprintf( 'riotcf_guard_%010d_', time() + 1 )
		)
	);
}

function riotcf_send_message_email( array $form, array $fields, string $email ): bool {
	if ( ! is_email( $form['recipient'] ) ) {
		return false;
	}

	/* translators: %s: contact form title. */
	$subject = sprintf( __( 'New message from %s', 'riot-contact-form' ), sanitize_text_field( $form['title'] ) );
	$body    = array();
	foreach ( $fields as $field ) {
		$body[] = $field['label'] . "\n" . $field['value'];
	}

	$headers = '' !== $email && is_email( $email ) ? array( 'Reply-To: ' . $email ) : array();

	return (bool) wp_mail( $form['recipient'], $subject, implode( "\n\n", $body ), $headers );
}

function riotcf_receive_submission(): void {
	nocache_headers();
	header( 'Cache-Control: no-store, private' );

	$json = 'json' === ( $_POST['riotcf_response'] ?? '' );

	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		riotcf_submission_response( $json, 405, 'invalid', __( 'Open the contact form to send a message.', 'riot-contact-form' ) );
		return;
	}

	$id         = riotcf_public_form_id( $_POST['riotcf_form'] ?? '' );
	$form       = riotcf_get_form( $id );
	$return_url = $_POST['riotcf_return'] ?? '';
	$return_url = is_string( $return_url )
		? wp_validate_redirect( wp_unslash( $return_url ), home_url( '/' ) )
		: home_url( '/' );

	if ( ! $form ) {
		riotcf_submission_response( $json, 404, 'missing', __( 'This form is no longer available.', 'riot-contact-form' ), $return_url );
		return;
	}

	if ( '' !== ( $_POST['riotcf_reference'] ?? '' ) ) {
		riotcf_submission_response( $json, 400, 'blocked', __( 'We could not accept this submission. Open the form and try again.', 'riot-contact-form' ), $return_url );
		return;
	}

	$input = $_POST['riotcf_values'] ?? array();
	list( $values, $errors, $saved, $email ) = riotcf_read_public_fields( $form['fields'], is_array( $input ) ? $input : array() );
	$token   = $_POST['riotcf_token'] ?? '';
	$token   = is_string( $token ) ? $token : '';
	$expires = riotcf_challenge_expiry( $id, $token );

	if ( ! $expires ) {
		riotcf_submission_response( $json, 409, 'expired', __( 'The form was refreshed. Please send your message again.', 'riot-contact-form' ), $return_url, $form, $values, $errors, true );
		return;
	}

	if ( $errors ) {
		riotcf_submission_response( $json, 422, 'validation', __( 'Review the marked fields and try again.', 'riot-contact-form' ), $return_url, $form, $values, $errors );
		return;
	}

	$identity = riotcf_guard_identity();
	$allowed  = riotcf_rate_allows_submission( $id, $identity );
	if ( false === $allowed ) {
		riotcf_submission_response( $json, 429, 'limited', __( 'Too many messages were sent from this connection. Please wait a few minutes and try again.', 'riot-contact-form' ), $return_url, $form, $values );
		return;
	}

	$claimed = $allowed ? riotcf_claim_submission( $token, $identity, $saved, $expires ) : null;
	if ( null === $claimed ) {
		riotcf_submission_response( $json, 503, 'unavailable', __( 'The form is temporarily unavailable. Please try again shortly.', 'riot-contact-form' ), $return_url, $form, $values );
		return;
	}
	if ( false === $claimed ) {
		riotcf_submission_response( $json, 409, 'duplicate', __( 'This submission has already been received. Please wait before sending it again.', 'riot-contact-form' ), $return_url );
		return;
	}

	$save = in_array( $form['mode'], array( 'save', 'both' ), true );
	$mail = in_array( $form['mode'], array( 'email', 'both' ), true );

	$message_id = $save ? riotcf_insert_message( $form, $saved, $email, $mail ? 'pending' : 'not_requested' ) : 0;
	if ( $save && ( is_wp_error( $message_id ) || $message_id < 1 ) ) {
		riotcf_submission_response( $json, 503, 'storage', __( 'Your message could not be saved. Please try again shortly.', 'riot-contact-form' ), $return_url, $form, $values, array(), true );
		return;
	}

	if ( $mail ) {
		$sent = riotcf_send_message_email( $form, $saved, $email );
		if ( $save ) {
			riotcf_set_message_mail_status( $message_id, $sent ? 'sent' : 'failed' );
		} elseif ( ! $sent ) {
			riotcf_submission_response( $json, 503, 'mail', __( 'Your message could not be emailed. Please try again shortly.', 'riot-contact-form' ), $return_url, $form, $values, array(), true );
			return;
		}
	}

	riotcf_submission_response(
		$json,
		200,
		'success',
		$form['confirmation'] ?: __( 'Thanks. Your message has been received.', 'riot-contact-form' ),
		$return_url,
		$form,
		array(),
		array(),
		true
	);
}

function riotcf_submission_response(
	bool $json,
	int $status,
	string $code,
	string $message,
	string $return_url = '',
	?array $form = null,
	array $values = array(),
	array $errors = array(),
	bool $refresh_token = false
): void {
	$success = 200 === $status;

	if ( $json ) {
		$data = array(
			'code'    => $code,
			'message' => $message,
			'errors'  => $errors,
		);
		if ( $form && $refresh_token ) {
			$data['token'] = riotcf_issue_challenge( $form['id'] );
		}
		if ( $success ) {
			wp_send_json_success( $data, $status );
		}
		wp_send_json_error( $data, $status );
	}

	$title = $form['title'] ?? __( 'Contact form', 'riot-contact-form' );
	status_header( $status );
	header( 'Content-Type: ' . get_option( 'html_type' ) . '; charset=' . get_option( 'blog_charset' ) );
	header( 'X-Robots-Tag: noindex, nofollow', true );
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo esc_html( $title ); ?></title>
		<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', RIOTCF_VERSION, RIOTCF_URL . 'assets/frontend.css' ) ); ?>">
	</head>
	<body class="riotcf-response">
		<main class="riotcf-response__main">
			<h1><?php echo esc_html( $title ); ?></h1>
			<p class="riotcf__status" data-state="<?php echo esc_attr( $success ? 'success' : 'error' ); ?>"><?php echo esc_html( $message ); ?></p>
			<?php if ( ! $success && $form ) : ?>
				<?php echo riotcf_form_markup( $form, $return_url, $values, $errors ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated markup escapes dynamic values. ?>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $return_url ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to the site', 'riot-contact-form' ); ?></a></p>
		</main>
	</body>
	</html>
	<?php
	exit;
}
