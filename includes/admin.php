<?php
/**
 * Form editor and message inbox.
 */

defined( 'ABSPATH' ) || exit;

// Shared Riot admin header, also provided by Riot Comments and Riot Subscribes.
if ( ! function_exists( 'riotrequest_admin_header' ) ) {
	function riotrequest_admin_header( $title, $description, $icon, array $summary = array(), array $links = array(), $actions = null ) {
		?>
		<header class="riot-suite-hero">
			<div class="riot-suite-hero-copy">
				<span class="riot-suite-brand"><span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span> riotrequest</span>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
			<?php if ( $summary || $links || $actions ) : ?>
				<div class="riot-suite-hero-aside">
					<?php if ( $summary ) : ?>
						<dl class="riot-suite-summary">
							<?php foreach ( $summary as $label => $value ) : ?>
								<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
					<?php if ( $links || $actions ) : ?>
						<div class="riot-suite-hero-actions">
							<?php foreach ( $links as $label => $url ) : ?>
								<a class="riot-suite-hero-action" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
							<?php endforeach; ?>
							<?php if ( $actions ) { $actions(); } ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</header>
		<hr class="wp-header-end">
		<?php
	}
}

function riotcf_register_admin(): void {
	add_action( 'admin_menu', 'riotcf_admin_menu' );
	add_action( 'admin_post_riotcf_delete_message', 'riotcf_admin_delete_message' );
}

function riotcf_admin_menu(): void {
	$forms = add_menu_page( __( 'RiotCF Forms', 'riot-contact-form' ), 'RiotCF', 'manage_options', 'riotcf-forms', 'riotcf_admin_forms', 'dashicons-email-alt' );
	add_submenu_page( 'riotcf-forms', __( 'Forms', 'riot-contact-form' ), __( 'Forms', 'riot-contact-form' ), 'manage_options', 'riotcf-forms', 'riotcf_admin_forms' );
	$editor = add_submenu_page( 'riotcf-forms', __( 'Form Editor', 'riot-contact-form' ), __( 'Add Form', 'riot-contact-form' ), 'manage_options', 'riotcf-edit', 'riotcf_admin_editor' );
	$inbox = add_submenu_page( 'riotcf-forms', __( 'RiotCF Inbox', 'riot-contact-form' ), __( 'Inbox', 'riot-contact-form' ), 'manage_options', 'riotcf-inbox', 'riotcf_admin_inbox' );

	foreach ( array( $forms, $editor, $inbox ) as $screen ) {
		if ( $screen ) {
			add_action( 'load-' . $screen, 'riotcf_admin_load_assets' );
		}
	}
	if ( $editor ) {
		add_action( 'load-' . $editor, 'riotcf_admin_prepare_editor' );
	}
}

function riotcf_admin_load_assets(): void {
	add_action( 'admin_enqueue_scripts', 'riotcf_admin_enqueue_assets' );
}

function riotcf_admin_enqueue_assets(): void {
	wp_enqueue_style( 'riotcf-admin', RIOTCF_URL . 'assets/admin.css', array(), RIOTCF_VERSION );
	wp_enqueue_script( 'riotcf-admin', RIOTCF_URL . 'assets/admin.js', array(), RIOTCF_VERSION, true );
}

function riotcf_admin_require_access(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage RiotCF.', 'riot-contact-form' ), '', array( 'response' => 403 ) );
	}
}

function riotcf_admin_url( string $screen, array $args = array() ): string {
	return add_query_arg( array( 'page' => 'riotcf-' . $screen ) + $args, admin_url( 'admin.php' ) );
}

function riotcf_admin_input( array $source, string $key ): string {
	return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? $source[ $key ] : '';
}

function riotcf_admin_delivery_modes(): array {
	return array(
		'save'  => __( 'Save to Inbox', 'riot-contact-form' ),
		'email' => __( 'Send by email', 'riot-contact-form' ),
		'both'  => __( 'Save to Inbox and send by email', 'riot-contact-form' ),
	);
}

function riotcf_admin_forms(): void {
	riotcf_admin_require_access();
	$forms = riotcf_get_forms();
	$modes = riotcf_admin_delivery_modes();
	?>
	<div class="wrap riotcf-admin riot-suite-admin">
		<?php
		riotrequest_admin_header(
			__( 'RiotCF Forms', 'riot-contact-form' ),
			__( 'Manage your contact forms, embed shortcodes, and delivery options.', 'riot-contact-form' ),
			'email-alt',
			array(),
			array( __( 'Add Form', 'riot-contact-form' ) => riotcf_admin_url( 'edit' ), __( 'Inbox', 'riot-contact-form' ) => riotcf_admin_url( 'inbox' ) )
		);
		?>
		<div class="riotcf-admin-card">
		<?php if ( ! $forms ) : ?>
			<p class="riotcf-admin-empty"><?php esc_html_e( 'Create a form to get its shortcode.', 'riot-contact-form' ); ?></p>
		<?php else : ?>
			<div class="riotcf-admin-table">
			<table class="widefat striped riotcf-admin-list">
				<caption class="screen-reader-text"><?php esc_html_e( 'Contact forms', 'riot-contact-form' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Form', 'riot-contact-form' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shortcode', 'riot-contact-form' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Delivery', 'riot-contact-form' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $forms as $form ) : ?>
					<tr>
						<td><strong><a href="<?php echo esc_url( riotcf_admin_url( 'edit', array( 'form' => $form['id'] ) ) ); ?>"><?php echo esc_html( $form['title'] ); ?></a></strong></td>
						<td><code><?php echo esc_html( sprintf( '[riotcf id="%d"]', $form['id'] ) ); ?></code></td>
						<td><?php echo esc_html( $modes[ $form['mode'] ] ?? '' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php endif; ?>
		</div>
	</div>
	<?php
}

function riotcf_admin_prepare_editor(): void {
	riotcf_admin_require_access();
	$id = absint( riotcf_admin_input( $_GET, 'form' ) );
	$form = $id ? riotcf_get_form( $id ) : riotcf_form_defaults();
	$error = '';
	if ( ! $form ) {
		wp_die( esc_html__( 'This form could not be found.', 'riot-contact-form' ), '', array( 'response' => 404 ) );
	}

	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		check_admin_referer( 'riotcf_save_form_' . $id );
		$input = isset( $_POST['riotcf'] ) && is_array( $_POST['riotcf'] ) ? wp_unslash( $_POST['riotcf'] ) : array();
		$input += array( 'fields' => array() );
		$saved = riotcf_save_form( $id, $input );
		if ( ! is_wp_error( $saved ) ) {
			wp_safe_redirect( riotcf_admin_url( 'edit', array( 'form' => $saved, 'saved' => 1 ) ) );
			exit;
		}
		$form = array_merge( $form, $input );
		$error = $saved->get_error_message();
	}

	add_action(
		'riotcf_admin_render_editor',
		static function () use ( $id, $form, $error ) {
			riotcf_admin_render_editor( $id, $form, $error );
		}
	);
}

function riotcf_admin_editor(): void {
	do_action( 'riotcf_admin_render_editor' );
}

function riotcf_admin_render_editor( int $id, array $form, string $error ): void {
	$modes = riotcf_admin_delivery_modes();
	$mode = riotcf_admin_input( $form, 'mode' );
	$fields = isset( $form['fields'] ) && is_array( $form['fields'] ) ? array_slice( array_values( $form['fields'] ), 0, 25 ) : array();
	$description = $id ? riotcf_admin_input( $form, 'title' ) : '';
	?>
	<div class="wrap riotcf-admin riot-suite-admin">
		<?php
		riotrequest_admin_header(
			$id ? __( 'Edit Form', 'riot-contact-form' ) : __( 'Add Form', 'riot-contact-form' ),
			$description ?: __( 'Choose the fields visitors see and where submitted messages go.', 'riot-contact-form' ),
			'email-alt',
			array(),
			array( __( 'Forms', 'riot-contact-form' ) => riotcf_admin_url( 'forms' ), __( 'Inbox', 'riot-contact-form' ) => riotcf_admin_url( 'inbox' ) )
		);
		?>
		<?php if ( $error ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $error ); ?></p></div>
		<?php elseif ( '1' === riotcf_admin_input( $_GET, 'saved' ) ) : ?>
			<div class="notice notice-success is-dismissible inline"><p><?php esc_html_e( 'Form saved.', 'riot-contact-form' ); ?></p></div>
		<?php endif; ?>
		<form class="riotcf-admin-editor" method="post" action="<?php echo esc_url( riotcf_admin_url( 'edit', $id ? array( 'form' => $id ) : array() ) ); ?>" data-riotcf-editor>
			<?php wp_nonce_field( 'riotcf_save_form_' . $id ); ?>
			<section class="riotcf-admin-card" aria-labelledby="riotcf-fields-heading">
				<h2 id="riotcf-fields-heading"><?php esc_html_e( 'Fields', 'riot-contact-form' ); ?></h2>
				<div class="riotcf-admin-form-name">
					<label class="riotcf-admin-label" for="riotcf-title"><?php esc_html_e( 'Form name', 'riot-contact-form' ); ?></label>
					<input type="text" id="riotcf-title" name="riotcf[title]" class="regular-text" maxlength="120" required value="<?php echo esc_attr( riotcf_admin_input( $form, 'title' ) ); ?>">
				</div>
				<div data-riotcf-fields data-next-index="<?php echo esc_attr( (string) count( $fields ) ); ?>" data-max-fields="25">
					<?php foreach ( $fields as $index => $field ) : ?>
						<?php riotcf_admin_field_row( (string) $index, $index + 1, is_array( $field ) ? $field : array() ); ?>
					<?php endforeach; ?>
				</div>
				<template data-riotcf-field-template><?php riotcf_admin_field_row( '__index__', 0, array() ); ?></template>
				<button type="button" class="button" data-riotcf-add-field><?php esc_html_e( 'Add field', 'riot-contact-form' ); ?></button>
			</section>
			<div class="riotcf-admin-editor-aside">
				<?php if ( $id ) : ?>
					<section class="riotcf-admin-card" aria-labelledby="riotcf-shortcode-heading">
						<h2 id="riotcf-shortcode-heading"><?php esc_html_e( 'Embed this form', 'riot-contact-form' ); ?></h2>
						<label class="screen-reader-text" for="riotcf-shortcode"><?php esc_html_e( 'Form shortcode', 'riot-contact-form' ); ?></label>
						<div class="riotcf-admin-actions">
							<input id="riotcf-shortcode" class="regular-text code" value="<?php echo esc_attr( sprintf( '[riotcf id="%d"]', $id ) ); ?>" readonly>
							<button type="button" class="button" data-riotcf-copy data-copied="<?php esc_attr_e( 'Shortcode copied.', 'riot-contact-form' ); ?>"><?php esc_html_e( 'Copy shortcode', 'riot-contact-form' ); ?></button>
							<span data-riotcf-copy-status aria-live="polite"></span>
						</div>
						<p class="description"><?php esc_html_e( 'Paste the shortcode into a Shortcode block on a page or post.', 'riot-contact-form' ); ?></p>
					</section>
				<?php endif; ?>
				<section class="riotcf-admin-card" aria-labelledby="riotcf-delivery-heading">
					<h2 id="riotcf-delivery-heading"><?php esc_html_e( 'Submission delivery', 'riot-contact-form' ); ?></h2>
					<fieldset class="riotcf-admin-modes">
						<legend class="screen-reader-text"><?php esc_html_e( 'Where should submissions go?', 'riot-contact-form' ); ?></legend>
						<?php foreach ( $modes as $mode_value => $label ) : ?>
							<label><input type="radio" name="riotcf[mode]" value="<?php echo esc_attr( $mode_value ); ?>" <?php checked( $mode_value, $mode ); ?> required> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<div class="riotcf-admin-control" data-riotcf-recipient>
						<label class="riotcf-admin-label" for="riotcf-recipient"><?php esc_html_e( 'Recipient email', 'riot-contact-form' ); ?></label>
						<input type="email" id="riotcf-recipient" name="riotcf[recipient]" class="regular-text" maxlength="254" autocomplete="off" value="<?php echo esc_attr( riotcf_admin_input( $form, 'recipient' ) ); ?>">
					</div>
					<div class="riotcf-admin-control">
						<label class="riotcf-admin-label" for="riotcf-confirmation"><?php esc_html_e( 'Confirmation message', 'riot-contact-form' ); ?></label>
						<textarea id="riotcf-confirmation" name="riotcf[confirmation]" class="large-text" rows="2" maxlength="500" aria-describedby="riotcf-confirmation-help"><?php echo esc_textarea( riotcf_admin_input( $form, 'confirmation' ) ); ?></textarea>
						<p id="riotcf-confirmation-help" class="description"><?php esc_html_e( 'Visitors see this after their message is received.', 'riot-contact-form' ); ?></p>
					</div>
					<?php submit_button( __( 'Save Form', 'riot-contact-form' ) ); ?>
				</section>
			</div>
		</form>
	</div>
	<?php
}

function riotcf_admin_field_row( string $index, int $position, array $field ): void {
	$types = riotcf_field_types();
	$type = riotcf_admin_input( $field, 'type' ) ?: 'text';
	$options = $field['options'] ?? '';
	if ( is_array( $options ) ) {
		$options = implode( "\n", array_filter( $options, 'is_string' ) );
	}
	$name = 'riotcf[fields][' . $index . ']';
	$id = 'riotcf-field-' . $index;
	?>
	<fieldset class="riotcf-admin-field" data-riotcf-field>
		<legend><?php esc_html_e( 'Field', 'riot-contact-form' ); ?> <span data-riotcf-position><?php echo esc_html( (string) $position ); ?></span></legend>
		<input type="hidden" name="<?php echo esc_attr( $name . '[key]' ); ?>" value="<?php echo esc_attr( riotcf_admin_input( $field, 'key' ) ); ?>" data-riotcf-field-key>
		<div class="riotcf-admin-field-controls">
			<div>
				<label class="riotcf-admin-label" for="<?php echo esc_attr( $id . '-label' ); ?>"><?php esc_html_e( 'Label', 'riot-contact-form' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $id . '-label' ); ?>" name="<?php echo esc_attr( $name . '[label]' ); ?>" required maxlength="120" value="<?php echo esc_attr( riotcf_admin_input( $field, 'label' ) ); ?>" data-riotcf-field-label>
			</div>
			<div>
				<label class="riotcf-admin-label" for="<?php echo esc_attr( $id . '-type' ); ?>"><?php esc_html_e( 'Type', 'riot-contact-form' ); ?></label>
				<select id="<?php echo esc_attr( $id . '-type' ); ?>" name="<?php echo esc_attr( $name . '[type]' ); ?>" data-riotcf-field-type>
					<?php foreach ( $types as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $type ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<label class="riotcf-admin-required"><input type="checkbox" name="<?php echo esc_attr( $name . '[required]' ); ?>" value="1" <?php checked( ! empty( $field['required'] ) ); ?>> <?php esc_html_e( 'Required', 'riot-contact-form' ); ?></label>
			<div class="riotcf-admin-actions riotcf-admin-field-actions">
				<button type="button" class="button" aria-label="<?php esc_attr_e( 'Move field up', 'riot-contact-form' ); ?>" data-riotcf-move="up"><?php esc_html_e( 'Up', 'riot-contact-form' ); ?></button>
				<button type="button" class="button" aria-label="<?php esc_attr_e( 'Move field down', 'riot-contact-form' ); ?>" data-riotcf-move="down"><?php esc_html_e( 'Down', 'riot-contact-form' ); ?></button>
				<button type="button" class="button" data-riotcf-remove-field><?php esc_html_e( 'Remove', 'riot-contact-form' ); ?></button>
			</div>
		</div>
		<div class="riotcf-admin-control" data-riotcf-options>
			<label class="riotcf-admin-label" for="<?php echo esc_attr( $id . '-options' ); ?>"><?php esc_html_e( 'Dropdown options', 'riot-contact-form' ); ?></label>
			<textarea id="<?php echo esc_attr( $id . '-options' ); ?>" name="<?php echo esc_attr( $name . '[options]' ); ?>" class="large-text" rows="3" aria-describedby="<?php echo esc_attr( $id . '-options-help' ); ?>"><?php echo esc_textarea( is_string( $options ) ? $options : '' ); ?></textarea>
			<p id="<?php echo esc_attr( $id . '-options-help' ); ?>" class="description"><?php esc_html_e( 'Enter one option per line, up to 50 options.', 'riot-contact-form' ); ?></p>
		</div>
	</fieldset>
	<?php
}

function riotcf_admin_message_status( string $status ): string {
	$labels = array(
		'not_requested' => __( 'Inbox only', 'riot-contact-form' ),
		'pending'       => __( 'Email status unavailable', 'riot-contact-form' ),
		'sent'          => __( 'Email accepted', 'riot-contact-form' ),
		'failed'        => __( 'Email failed', 'riot-contact-form' ),
	);
	return $labels[ $status ] ?? '';
}

function riotcf_admin_message_date( string $date ): string {
	return get_date_from_gmt( $date, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
}

function riotcf_admin_inbox(): void {
	riotcf_admin_require_access();
	$form_id = absint( riotcf_admin_input( $_GET, 'form' ) );
	$id = absint( riotcf_admin_input( $_GET, 'message' ) );
	$notice = riotcf_admin_input( $_GET, 'notice' );
	?>
	<div class="wrap riotcf-admin riot-suite-admin">
		<?php
		$links = $id ? array( __( 'Back to Inbox', 'riot-contact-form' ) => riotcf_admin_url( 'inbox', array( 'form' => $form_id ) ) ) : array( __( 'Forms', 'riot-contact-form' ) => riotcf_admin_url( 'forms' ) );
		riotrequest_admin_header(
			__( 'RiotCF Inbox', 'riot-contact-form' ),
			__( 'Review the messages saved by your contact forms.', 'riot-contact-form' ),
			'email-alt',
			array(),
			$links
		);
		?>
		<?php if ( 'deleted' === $notice ) : ?>
			<div class="notice notice-success is-dismissible inline"><p><?php esc_html_e( 'Message permanently deleted.', 'riot-contact-form' ); ?></p></div>
		<?php elseif ( 'delete-failed' === $notice ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'This message could not be deleted.', 'riot-contact-form' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $id ) : ?>
			<?php riotcf_admin_message( $id, $form_id ); ?>
		<?php else : ?>
			<div class="riotcf-admin-card">
			<?php riotcf_admin_inbox_list( $form_id, max( 1, absint( riotcf_admin_input( $_GET, 'paged' ) ) ) ); ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

function riotcf_admin_inbox_list( int $form_id, int $page ): void {
	$forms = riotcf_get_forms();
	$per_page = 20;
	$messages = riotcf_get_messages( $form_id, $page, $per_page );
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="riotcf-admin-actions riotcf-admin-filter">
		<input type="hidden" name="page" value="riotcf-inbox">
		<label class="screen-reader-text" for="riotcf-inbox-form"><?php esc_html_e( 'Filter by form', 'riot-contact-form' ); ?></label>
		<select id="riotcf-inbox-form" name="form">
			<option value="0"><?php esc_html_e( 'All forms', 'riot-contact-form' ); ?></option>
			<?php foreach ( $forms as $form ) : ?>
				<option value="<?php echo esc_attr( (string) $form['id'] ); ?>" <?php selected( $form_id, $form['id'] ); ?>><?php echo esc_html( $form['title'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'riot-contact-form' ); ?></button>
	</form>
	<?php if ( ! $messages['items'] ) : ?>
		<p class="riotcf-admin-empty"><?php esc_html_e( 'No messages found.', 'riot-contact-form' ); ?></p>
	<?php else : ?>
		<div class="riotcf-admin-table">
		<table class="widefat striped riotcf-admin-list">
			<caption class="screen-reader-text"><?php esc_html_e( 'Saved messages', 'riot-contact-form' ); ?></caption>
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Received', 'riot-contact-form' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Form', 'riot-contact-form' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Sender email', 'riot-contact-form' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Delivery', 'riot-contact-form' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $messages['items'] as $message ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( riotcf_admin_url( 'inbox', array( 'form' => $form_id, 'message' => $message['id'] ) ) ); ?>"><?php echo esc_html( riotcf_admin_message_date( $message['created_at'] ) ); ?></a></strong></td>
					<td><?php echo esc_html( $message['form_title'] ); ?></td>
					<td><?php echo esc_html( $message['email'] ?: '—' ); ?></td>
					<td><span class="riotcf-admin-delivery" data-state="<?php echo esc_attr( $message['mail_status'] ); ?>"><?php echo esc_html( riotcf_admin_message_status( $message['mail_status'] ) ); ?></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	<?php endif; ?>
	<?php
	$pages = (int) ceil( $messages['total'] / $per_page );
	if ( $pages > 1 ) {
		$pagination = paginate_links(
			array(
				'base'    => str_replace( '987654321', '%#%', riotcf_admin_url( 'inbox', array( 'form' => $form_id, 'paged' => 987654321 ) ) ),
				'format'  => '',
				'current' => $messages['page'],
				'total'   => $pages,
			)
		);
		if ( $pagination ) {
			echo '<nav class="riotcf-admin-pagination" aria-label="' . esc_attr__( 'Inbox pages', 'riot-contact-form' ) . '">' . wp_kses_post( $pagination ) . '</nav>';
		}
	}
}

function riotcf_admin_message( int $id, int $form_id ): void {
	$message = riotcf_get_message( $id );
	?>
	<?php if ( ! $message ) : ?>
		<div class="riotcf-admin-card"><p class="riotcf-admin-empty"><?php esc_html_e( 'This message could not be found.', 'riot-contact-form' ); ?></p></div>
		<?php return; ?>
	<?php endif; ?>
	<section class="riotcf-admin-card" aria-labelledby="riotcf-message-heading">
		<h2 id="riotcf-message-heading"><?php echo esc_html( $message['form_title'] ); ?></h2>
		<p class="riotcf-admin-actions"><?php echo esc_html( riotcf_admin_message_date( $message['created_at'] ) ); ?> <span class="riotcf-admin-delivery" data-state="<?php echo esc_attr( $message['mail_status'] ); ?>"><?php echo esc_html( riotcf_admin_message_status( $message['mail_status'] ) ); ?></span></p>
		<dl class="riotcf-admin-message">
			<?php foreach ( $message['fields'] as $field ) : ?>
				<dt><?php echo esc_html( $field['label'] ); ?></dt>
				<dd><?php echo esc_html( '' !== $field['value'] ? $field['value'] : '—' ); ?></dd>
			<?php endforeach; ?>
		</dl>
	</section>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-riotcf-confirm="<?php esc_attr_e( 'Permanently delete this message?', 'riot-contact-form' ); ?>">
		<input type="hidden" name="action" value="riotcf_delete_message">
		<input type="hidden" name="message" value="<?php echo esc_attr( (string) $id ); ?>">
		<input type="hidden" name="form" value="<?php echo esc_attr( (string) $form_id ); ?>">
		<?php wp_nonce_field( 'riotcf_delete_message_' . $id ); ?>
		<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete permanently', 'riot-contact-form' ); ?></button>
	</form>
	<?php
}

function riotcf_admin_delete_message(): void {
	riotcf_admin_require_access();
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( esc_html__( 'This action requires a form submission.', 'riot-contact-form' ), '', array( 'response' => 405 ) );
	}
	$id = absint( riotcf_admin_input( $_POST, 'message' ) );
	check_admin_referer( 'riotcf_delete_message_' . $id );
	$deleted = $id && riotcf_delete_message( $id );
	$args = array(
		'form'   => absint( riotcf_admin_input( $_POST, 'form' ) ),
		'notice' => $deleted ? 'deleted' : 'delete-failed',
	);
	wp_safe_redirect( riotcf_admin_url( 'inbox', $args ) );
	exit;
}
