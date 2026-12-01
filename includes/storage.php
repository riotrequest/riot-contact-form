<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function riotcf_install_schema(): void {
	global $wpdb;

	$forms    = $wpdb->prefix . 'riotcf_forms';
	$messages = $wpdb->prefix . 'riotcf_messages';
	$collate  = $wpdb->get_charset_collate();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE $forms (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(120) NOT NULL,
			fields mediumtext NOT NULL,
			delivery_mode varchar(12) NOT NULL,
			recipient varchar(254) NOT NULL,
			confirmation text NOT NULL,
			PRIMARY KEY  (id)
		) $collate;"
	);
	dbDelta(
		"CREATE TABLE $messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			form_title varchar(120) NOT NULL,
			fields mediumtext NOT NULL,
			email varchar(254) NOT NULL,
			mail_status varchar(16) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id,id)
		) $collate;"
	);

	foreach ( array( $forms, $messages ) as $table ) {
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return;
		}
	}

	update_option( 'riotcf_schema_version', '1', true );
}

function riotcf_maybe_install_schema(): void {
	if ( '1' !== get_option( 'riotcf_schema_version' ) ) {
		riotcf_install_schema();
	}
}

function riotcf_default_confirmation(): string {
	return __( 'Thanks for your message. We’ll be in touch soon.', 'riot-contact-form' );
}

function riotcf_form_defaults(): array {
	return array(
		'id'           => 0,
		'title'        => '',
		'fields'       => array(
			array( 'key' => 'name', 'label' => __( 'Name', 'riot-contact-form' ), 'type' => 'text', 'required' => true, 'options' => array() ),
			array( 'key' => 'email', 'label' => __( 'Email', 'riot-contact-form' ), 'type' => 'email', 'required' => true, 'options' => array() ),
			array( 'key' => 'message', 'label' => __( 'Message', 'riot-contact-form' ), 'type' => 'textarea', 'required' => true, 'options' => array() ),
		),
		'mode'         => 'save',
		'recipient'    => '',
		'confirmation' => riotcf_default_confirmation(),
	);
}

function riotcf_field_types(): array {
	return array(
		'text'     => __( 'Single line', 'riot-contact-form' ),
		'email'    => __( 'Email', 'riot-contact-form' ),
		'tel'      => __( 'Phone', 'riot-contact-form' ),
		'textarea' => __( 'Paragraph', 'riot-contact-form' ),
		'select'   => __( 'Dropdown', 'riot-contact-form' ),
		'checkbox' => __( 'Checkbox', 'riot-contact-form' ),
	);
}

function riotcf_form_from_row( array $row ): array {
	return array(
		'id'           => (int) $row['id'],
		'title'        => $row['title'],
		'fields'       => json_decode( $row['fields'], true ) ?: array(),
		'mode'         => $row['delivery_mode'],
		'recipient'    => $row['recipient'],
		'confirmation' => $row['confirmation'],
	);
}

function riotcf_get_form( int $id ): ?array {
	global $wpdb;

	if ( $id < 1 ) {
		return null;
	}

	$row = $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'riotcf_forms', $id ),
		ARRAY_A
	);
	return is_array( $row ) ? riotcf_form_from_row( $row ) : null;
}

function riotcf_get_forms(): array {
	global $wpdb;

	$rows = $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', $wpdb->prefix . 'riotcf_forms' ),
		ARRAY_A
	);
	return array_map( 'riotcf_form_from_row', $rows ?: array() );
}

function riotcf_save_form( int $id, array $input ) {
	global $wpdb;

	if ( $id < 0 || ( $id > 0 && ! riotcf_get_form( $id ) ) ) {
		return new WP_Error( 'riotcf_missing_form', __( 'That form could not be found.', 'riot-contact-form' ) );
	}

	$title        = sanitize_text_field( $input['title'] ?? '' );
	$confirmation = sanitize_textarea_field( $input['confirmation'] ?? '' );
	$mode         = $input['mode'] ?? '';
	$recipient    = is_string( $input['recipient'] ?? null ) ? trim( $input['recipient'] ) : '';

	if ( '' === $title || ! preg_match( '/\A.{1,120}\z/us', $title ) ) {
		return new WP_Error( 'riotcf_title', __( 'Enter a form name of up to 120 characters.', 'riot-contact-form' ) );
	}
	if ( ! preg_match( '/\A.{0,500}\z/us', $confirmation ) ) {
		return new WP_Error( 'riotcf_confirmation', __( 'Keep the confirmation message to 500 characters or fewer.', 'riot-contact-form' ) );
	}
	if ( ! in_array( $mode, array( 'save', 'email', 'both' ), true ) ) {
		return new WP_Error( 'riotcf_mode', __( 'Choose how this form should deliver messages.', 'riot-contact-form' ) );
	}
	if ( 'save' === $mode ) {
		$recipient = '';
	} elseif ( strlen( $recipient ) > 254 || ! is_email( $recipient ) ) {
		return new WP_Error( 'riotcf_recipient', __( 'Enter one valid recipient email address.', 'riot-contact-form' ) );
	}

	$fields = riotcf_validate_form_fields( $input['fields'] ?? array() );
	if ( is_wp_error( $fields ) ) {
		return $fields;
	}

	$table = $wpdb->prefix . 'riotcf_forms';
	$data  = array(
		'title'         => $title,
		'fields'        => wp_json_encode( $fields ),
		'delivery_mode' => $mode,
		'recipient'     => $recipient,
		'confirmation'  => '' !== $confirmation ? $confirmation : riotcf_default_confirmation(),
	);
	$formats = array( '%s', '%s', '%s', '%s', '%s' );
	if ( $id > 0 ) {
		$result = $wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) );
	} else {
		$result = $wpdb->insert( $table, $data, $formats );
		$id     = (int) $wpdb->insert_id;
	}

	if ( false === $result || $id < 1 ) {
		return new WP_Error( 'riotcf_save_form', __( 'WordPress could not save this form. Try again in a moment.', 'riot-contact-form' ) );
	}
	return $id;
}

function riotcf_validate_form_fields( $input ) {
	if ( ! is_array( $input ) || count( $input ) < 1 || count( $input ) > 25 ) {
		return new WP_Error( 'riotcf_fields', __( 'Add between 1 and 25 fields to the form.', 'riot-contact-form' ) );
	}

	$types  = riotcf_field_types();
	$fields = array();
	foreach ( array_values( $input ) as $index => $field ) {
		if ( ! is_array( $field ) ) {
			return new WP_Error( 'riotcf_field', __( 'One of the fields is invalid.', 'riot-contact-form' ) );
		}
		$key   = $field['key'] ?? '';
		$type  = $field['type'] ?? '';
		$label = sanitize_text_field( $field['label'] ?? '' );
		if ( ! is_string( $key ) || ! preg_match( '/\A[a-zA-Z][a-zA-Z0-9_-]{0,63}\z/', $key ) || isset( $fields[ $key ] ) || ! is_string( $type ) || ! isset( $types[ $type ] ) || ! preg_match( '/\A.{1,120}\z/us', $label ) ) {
			/* translators: %d: field number in the editor. */
			return new WP_Error( 'riotcf_field', sprintf( __( 'Check the name and type for field %d.', 'riot-contact-form' ), $index + 1 ) );
		}

		$options = array();
		if ( 'select' === $type ) {
			$raw_options = $field['options'] ?? array();
			if ( is_string( $raw_options ) ) {
				$raw_options = preg_split( '/\r\n|\r|\n/', $raw_options );
			}
			foreach ( (array) $raw_options as $raw_option ) {
				$option = sanitize_text_field( $raw_option );
				if ( '' === $option ) {
					continue;
				}
				if ( ! preg_match( '/\A.{1,120}\z/us', $option ) ) {
					/* translators: %s: form field label. */
					return new WP_Error( 'riotcf_option_length', sprintf( __( 'Keep each option in “%s” to 120 characters or fewer.', 'riot-contact-form' ), $label ) );
				}
				$options[] = $option;
			}
			$options = array_values( array_unique( $options ) );
			if ( count( $options ) < 1 || count( $options ) > 50 ) {
				/* translators: %s: form field label. */
				return new WP_Error( 'riotcf_options', sprintf( __( 'Enter between 1 and 50 options for “%s”.', 'riot-contact-form' ), $label ) );
			}
		}

		$fields[ $key ] = array(
			'key'      => $key,
			'label'    => $label,
			'type'     => $type,
			'required' => ! empty( $field['required'] ),
			'options'  => $options,
		);
	}
	return array_values( $fields );
}

function riotcf_insert_message( array $form, array $fields, string $email, string $mail_status ) {
	global $wpdb;

	$encoded = wp_json_encode( array_values( $fields ) );
	if ( false === $encoded || ! in_array( $mail_status, array( 'not_requested', 'pending' ), true ) ) {
		return new WP_Error( 'riotcf_save_message', __( 'Your message could not be saved. Please try again.', 'riot-contact-form' ) );
	}

	$result = $wpdb->insert(
		$wpdb->prefix . 'riotcf_messages',
		array(
			'form_id'     => $form['id'],
			'form_title'  => $form['title'],
			'fields'      => $encoded,
			'email'       => $email,
			'mail_status' => $mail_status,
			'created_at'  => current_time( 'mysql', true ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s' )
	);

	if ( false === $result ) {
		return new WP_Error( 'riotcf_save_message', __( 'Your message could not be saved. Please try again.', 'riot-contact-form' ) );
	}
	return (int) $wpdb->insert_id;
}

function riotcf_set_message_mail_status( int $id, string $status ): bool {
	global $wpdb;

	if ( ! in_array( $status, array( 'sent', 'failed' ), true ) ) {
		return false;
	}

	return 1 === $wpdb->update(
		$wpdb->prefix . 'riotcf_messages',
		array( 'mail_status' => $status ),
		array( 'id' => $id, 'mail_status' => 'pending' ),
		array( '%s' ),
		array( '%d', '%s' )
	);
}

function riotcf_message_from_row( array $row ): array {
	$row['id']      = (int) $row['id'];
	$row['form_id'] = (int) $row['form_id'];
	$row['fields']  = json_decode( $row['fields'], true ) ?: array();
	return $row;
}

function riotcf_get_message( int $id ): ?array {
	global $wpdb;

	$row = $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'riotcf_messages', $id ),
		ARRAY_A
	);
	return is_array( $row ) ? riotcf_message_from_row( $row ) : null;
}

function riotcf_get_messages( int $form_id, int $page, int $per_page = 20 ): array {
	global $wpdb;

	$table    = $wpdb->prefix . 'riotcf_messages';
	$per_page = max( 1, min( 100, $per_page ) );

	if ( $form_id > 0 ) {
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $table, $form_id ) );
	} else {
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	$page   = max( 1, min( $page, (int) ceil( $total / $per_page ) ) );
	$offset = ( $page - 1 ) * $per_page;
	if ( $form_id > 0 ) {
		$query = $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $table, $form_id, $per_page, $offset );
	} else {
		$query = $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset );
	}

	return array(
		'items' => array_map( 'riotcf_message_from_row', $wpdb->get_results( $query, ARRAY_A ) ?: array() ),
		'total' => $total,
		'page'  => $page,
	);
}

function riotcf_delete_message( int $id ): bool {
	global $wpdb;

	return 1 === $wpdb->delete( $wpdb->prefix . 'riotcf_messages', array( 'id' => $id ), array( '%d' ) );
}
