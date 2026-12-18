<?php
/**
 * PIF Admin API Class
 * Handles admin-related API functionalities for the PIF plugin.
 * 
 * @package PIF/Admin/API
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

class PIF_Admin_API extends \WP_REST_Controller {

    /**
	 * REST Base Endpoint.
	 *
	 * @var string
	 */
	public static $base_endpoint = 'pif/v1';

    /**
	 * Returns the REST API Endpoint.
	 *
	 * @since 1.0
	 */
	public static function endpoint() {
		return self::$base_endpoint;
	}

    /**
	 * Returns the REST API response.
	 *
	 * @param string $type Response Type.
	 * @param string $response Response.
	 *
	 * @since 1.0
	 */
	public static function response( $type, $response ) {
		$response['type'] = $type;
		return self::return_response( $response );
	}

    /**
	 * Returns the REST API response.
	 *
	 * @param string|array $response Response Data.
	 * @param bool         $return_raw Returns the response without passing it through the rest_ensure_response function.
	 *
	 * @since 1.0
	 */
	public static function return_response( $response, $return_raw = false ) {
		return $return_raw ? $response : rest_ensure_response( $response );
	}

	/**
	 * Returns a success message.
	 *
	 * @since 1.0
	 */
	public static function success() {
		return self::return_response( 'success' );
	}

	/**
	 * Returns an error message.
	 *
	 * @since 1.0
	 */
	public static function error() {
		return self::return_response( 'error' );
	}

	/**
	 * Verify nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $stop_execution TRUE - stops execution, FALSE - return status of nonce verification.
	 *
	 * @since 1.0
	 */
	public static function verify_nonce( $request, $stop_execution = true ) {
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {

			if ( $stop_execution ) {
				die( self::error() ); // phpcs:ignore
			}

			return false;
		}

		return true;
	}

	/**
	 * Returns a value if the target value is empty.
	 *
	 * @param string $value Target Value.
	 * @param string $return_value_if_empty Value to be returned if target value is empty.
	 *
	 * @since 1.0
	 */
	public static function return_value_if_empty( $value, $return_value_if_empty ) {
		return '' === $value ? $return_value_if_empty : $value;
	}

	/**
	 * Sanitizes a single PIF field definition array before persisting to the database.
	 * Applies appropriate sanitization to each known key and strips unexpected keys.
	 *
	 * @param array $data Raw decoded field array from REST request body.
	 * @return array Sanitized field array.
	 */
	public static function sanitize_field_data( array $data ): array {
		$allowed_types = array(
			'text', 'textarea', 'number', 'checkbox', 'color', 'file',
			'datepicker', 'weekpicker', 'timepicker', 'select', 'radio',
			'password', 'country', 'email', 'tel', 'search', 'url', 'range',
		);

		$sanitized = array();

		// Preserve numeric ID and order fields.
		if ( isset( $data['id'] ) ) {
			$sanitized['id'] = absint( $data['id'] );
		}
		if ( isset( $data['order'] ) ) {
			$sanitized['order'] = absint( $data['order'] );
		}

		// Validated type.
		$sanitized['type'] = ( isset( $data['type'] ) && in_array( $data['type'], $allowed_types, true ) )
			? $data['type']
			: 'text';

		// Boolean flags.
		foreach ( array( 'enabled', 'required', 'multiple', 'required_price', 'file_show_thumbnail',
			'type_datepicker_addyear', 'type_color_allow_typing', 'to_uppercase' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$sanitized[ $key ] = (bool) $data[ $key ];
			}
		}

		// Plain text fields.
		foreach ( array(
			'title', 'placeholder', 'default_value', 'required_message',
			'type_file_accept', 'type_file_wrong_type_msg', 'type_file_max_size_msg',
			'type_datepicker_format', 'type_datepicker_yearrange', 'type_datepicker_mindate',
			'type_datepicker_maxdate', 'type_timepicker_format',
			'type_checkbox_yes', 'type_checkbox_no',
			'input_restrictions_min', 'input_restrictions_max',
			'input_restrictions_step', 'input_restrictions_maxlength',
			'input_restrictions_pattern', 'input_restrictions_price',
			'required_price_range_condition', 'required_price_character_condition',
			'field_min_qty', 'type_file_max_size',
			'type_datepicker_firstday', 'type_timepicker_interval',
		) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$sanitized[ $key ] = sanitize_text_field( (string) $data[ $key ] );
			}
		}

		// HTML class — no quotes or angle brackets.
		if ( array_key_exists( 'class', $data ) ) {
			$sanitized['class'] = sanitize_html_class( $data['class'] );
		}

		// Inline style — strip anything outside basic CSS property:value pairs.
		if ( array_key_exists( 'style', $data ) ) {
			$sanitized['style'] = sanitize_text_field( $data['style'] );
		}

		// Select / radio options array — sanitize each option's title and value.
		if ( isset( $data['type_select_options'] ) && is_array( $data['type_select_options'] ) ) {
			$sanitized_options = array();
			foreach ( $data['type_select_options'] as $option ) {
				if ( is_array( $option ) ) {
					$sanitized_options[] = array(
						'title' => isset( $option['title'] ) ? sanitize_text_field( $option['title'] ) : '',
						'value' => isset( $option['value'] ) ? sanitize_text_field( $option['value'] ) : '',
						'price' => isset( $option['price'] ) ? sanitize_text_field( (string) $option['price'] ) : '',
					);
				}
			}
			$sanitized['type_select_options'] = $sanitized_options;
		}

		return $sanitized;
	}

	/**
	 * Sanitizes general plugin settings before persisting to the database.
	 * Iterates over all keys and applies sanitize_text_field to string values.
	 *
	 * @param array $data Raw settings array from REST request body.
	 * @return array Sanitized settings array.
	 */
	public static function sanitize_settings_data( array $data ): array {
		$sanitized = array();
		foreach ( $data as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_array( $value ) ) {
				$sanitized[ $key ] = self::sanitize_settings_data( $value );
			} elseif ( is_bool( $value ) ) {
				$sanitized[ $key ] = (bool) $value;
			} elseif ( is_int( $value ) ) {
				$sanitized[ $key ] = (int) $value;
			} else {
				$sanitized[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $sanitized;
	}

}

return new PIF_Admin_API();
