<?php
/**
 * Private contact submission archive.
 *
 * @package AIV_Contact
 */

defined( 'ABSPATH' ) || exit;

/** Register the administrator-only submissions list. */
function aiv_contact_register_submissions(): void {
	register_post_type(
		'aiv_contact_entry',
		array(
			'labels'       => array(
				'name'          => __( 'Submissions', 'aiv-contact' ),
				'singular_name' => __( 'Submission', 'aiv-contact' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'edit.php?post_type=aiv_contact_form',
			'supports'     => false,
			'map_meta_cap' => false,
			'capabilities' => array_fill_keys(
				array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts' ),
				'manage_options'
			) + array( 'create_posts' => 'do_not_allow' ),
		)
	);

	add_action( 'add_meta_boxes_aiv_contact_entry', 'aiv_contact_add_submission_details' );
	add_filter( 'manage_aiv_contact_entry_posts_columns', 'aiv_contact_submission_columns' );
	add_action( 'manage_aiv_contact_entry_posts_custom_column', 'aiv_contact_render_submission_column', 10, 2 );
}

/**
 * Store a snapshot of the form and accepted fields.
 *
 * @param array<string,mixed> $form Form configuration.
 * @param array<string,mixed> $data Validated submission.
 * @return int|WP_Error
 */
function aiv_contact_save_submission( array $form, array $data ) {
	$fields = array();
	foreach ( $form['fields'] as $field ) {
		$name = $field['name'];
		if ( 'hidden' === $field['type'] || ! aiv_contact_is_conditional_field_active( $field, $data['fields'] ) ) {
			continue;
		}

		$fields[ $name ] = array(
			'label' => wp_strip_all_tags( $field['label'] ),
			'value' => $data['fields'][ $name ] ?? '',
		);
	}

	$snapshot = wp_json_encode( $fields, JSON_HEX_TAG | JSON_HEX_AMP );
	if ( false === $snapshot ) {
		return new WP_Error( 'aiv_contact_encode_failed' );
	}

	return wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'aiv_contact_entry',
				'post_status'  => 'private',
				'post_parent'  => (int) $form['id'],
				'post_title'   => get_the_title( (int) $form['id'] ),
				'post_content' => $snapshot,
			)
		),
		true
	);
}

/**
 * Set the admin list columns.
 *
 * @return array<string,string>
 */
function aiv_contact_submission_columns(): array {
	return array(
		'cb'       => '<input type="checkbox" />',
		'title'    => __( 'Form', 'aiv-contact' ),
		'date'     => __( 'Date', 'aiv-contact' ),
		'delivery' => __( 'Email status', 'aiv-contact' ),
	);
}

/**
 * Render the email status column.
 *
 * @param string $column  Column name.
 * @param int    $post_id Submission ID.
 */
function aiv_contact_render_submission_column( string $column, int $post_id ): void {
	if ( 'delivery' !== $column ) {
		return;
	}

	$status = get_post_meta( $post_id, '_aiv_contact_mail_status', true );
	$labels = array(
		'sent'   => __( 'Accepted by mailer', 'aiv-contact' ),
		'failed' => __( 'Failed', 'aiv-contact' ),
	);
	echo esc_html( $labels[ $status ] ?? __( 'Unknown', 'aiv-contact' ) );
}

/** Register the submission details box. */
function aiv_contact_add_submission_details(): void {
	add_meta_box( 'aiv-contact-entry', __( 'Submission details', 'aiv-contact' ), 'aiv_contact_render_submission_details', 'aiv_contact_entry' );
}

/**
 * Render the stored fields without interpreting submitted values as HTML.
 *
 * @param WP_Post $post Submission post.
 */
function aiv_contact_render_submission_details( WP_Post $post ): void {
	$fields = json_decode( $post->post_content, true );
	?>
	<p><?php echo esc_html( get_the_date( '', $post ) . ' ' . get_the_time( '', $post ) ); ?></p>
	<p><?php aiv_contact_render_submission_column( 'delivery', $post->ID ); ?></p>
	<dl>
		<?php foreach ( (array) $fields as $field ) : ?>
			<dt><strong><?php echo esc_html( $field['label'] ); ?></strong></dt>
			<dd><?php echo nl2br( esc_html( $field['value'] ) ); ?></dd>
		<?php endforeach; ?>
	</dl>
	<?php
}
