<?php
/**
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ImageUploadService Class
 *
 * Handles image uploads for chat messages.
 * Extracted from rest-api-hooks.php.
 *
 * @since 1.3.0
 */
class Cnvrse_Image_Upload_Service {

	/**
	 * Maximum file size (10MB)
	 */
	const MAX_SIZE = 10485760;

	/**
	 * Allowed MIME types
	 */
	private $allowed_mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);

	/**
	 * Handle image upload
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return array|WP_Error Response data or error.
	 */
	public function upload( $request ) {
		// Check satellite upload (Pro feature).
		$site_key_error = $this->validate_site_key( $request );
		if ( is_wp_error( $site_key_error ) ) {
			return $site_key_error;
		}

		// Check visitor_id (not required for admin uploads).
		$is_admin_upload = current_user_can( 'edit_posts' );
		$visitor_id      = sanitize_text_field( $request->get_param( 'visitor_id' ) );

		if ( empty( $visitor_id ) && ! $is_admin_upload ) {
			return new WP_Error( 'missing_visitor_id', 'visitor_id is required', array( 'status' => 400 ) );
		}

		// Validate file exists.
		$files = $request->get_file_params();
		if ( empty( $files['image'] ) ) {
			return new WP_Error( 'no_file', 'No image file provided', array( 'status' => 400 ) );
		}

		$file = $files['image'];

		// Validate upload.
		$validation = $this->validate_file( $file );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		// Process upload.
		return $this->process_upload( $file );
	}

	/**
	 * Validate site key for satellite uploads
	 */
	private function validate_site_key( $request ) {
		$site_key = sanitize_text_field( $request->get_param( 'site_key' ) );

		if ( ! empty( $site_key ) && defined( 'CNVRSE_PRO_VERSION' ) ) {
			if ( class_exists( 'CNVRSE_HUB_API' ) ) {
				$hub_api    = CNVRSE_HUB_API::instance();
				$validation = $hub_api->validate_site_key( $request );
				if ( is_wp_error( $validation ) ) {
					return $validation;
				}
			}
		}

		return true;
	}

	/**
	 * Validate uploaded file
	 */
	private function validate_file( $file ) {
		// Check upload error.
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			return new WP_Error( 'upload_error', 'File upload failed', array( 'status' => 400 ) );
		}

		// Check file size.
		if ( $file['size'] > self::MAX_SIZE ) {
			return new WP_Error( 'file_too_large', 'Image must be under 10MB', array( 'status' => 400 ) );
		}

		// Validate it's actually an image.
		$image_info = @getimagesize( $file['tmp_name'] );
		if ( ! $image_info ) {
			return new WP_Error( 'invalid_image', 'File is not a valid image', array( 'status' => 400 ) );
		}

		// Check MIME type.
		$mime_type = $image_info['mime'];
		if ( ! in_array( $mime_type, $this->allowed_mimes, true ) ) {
			return new WP_Error( 'invalid_type', 'Only JPG, PNG, GIF, and WEBP images are allowed', array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Process the upload using WordPress handler
	 */
	private function process_upload( $file ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$upload_overrides = array(
			'test_form' => false,
			'mimes'     => $this->allowed_mimes,
		);

		$result = wp_handle_upload( $file, $upload_overrides );

		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'upload_failed', $result['error'], array( 'status' => 400 ) );
		}

		return array(
			'success' => true,
			'url'     => $result['url'],
			'type'    => $result['type'],
		);
	}
}
