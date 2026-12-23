<?php
/**
 * Small form helpers for the admin screens.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Reusable markup.
 */
final class UI {

	/**
	 * Start a form that posts to admin-post.php.
	 *
	 * @param string $action Plugin action key.
	 * @param array  $hidden Extra hidden fields.
	 * @param string $class  CSS class.
	 * @return void
	 */
	public static function form_open( $action, array $hidden = array(), $class = 'masar-form' ) {
		echo '<form method="post" enctype="multipart/form-data" class="' . esc_attr( $class ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="masar_action">';
		echo '<input type="hidden" name="masar_action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( 'masar_action' );
		echo '<input type="hidden" name="masar_redirect" value="' . esc_url( self::current_url() ) . '">';
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	/**
	 * Close a form.
	 *
	 * @return void
	 */
	public static function form_close() {
		echo '</form>';
	}

	/**
	 * Current admin URL including query string.
	 *
	 * @return string
	 */
	public static function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return admin_url( 'admin.php' ) . ( $uri && false !== strpos( $uri, '?' ) ? substr( $uri, strpos( $uri, '?' ) ) : '' );
	}

	/**
	 * Text input.
	 *
	 * @param string $name  Field name.
	 * @param mixed  $value Value.
	 * @param string $type  Input type.
	 * @param array  $attrs Extra attributes.
	 * @return void
	 */
	public static function input( $name, $value, $type = 'text', array $attrs = array() ) {
		$defaults = array(
			'id'          => 'masar-' . str_replace( '_', '-', $name ),
			'class'       => 'regular-text',
			'placeholder' => '',
			'min'         => '',
			'max'         => '',
			'step'        => '',
			'required'    => false,
		);
		$attrs = array_merge( $defaults, $attrs );
		printf(
			'<input type="%1$s" name="%2$s" id="%3$s" value="%4$s" class="%5$s" placeholder="%6$s"',
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( $attrs['id'] ),
			esc_attr( (string) $value ),
			esc_attr( $attrs['class'] ),
			esc_attr( $attrs['placeholder'] )
		);
		foreach ( array( 'min', 'max', 'step' ) as $key ) {
			if ( '' !== $attrs[ $key ] ) {
				printf( ' %1$s="%2$s"', esc_attr( $key ), esc_attr( (string) $attrs[ $key ] ) );
			}
		}
		if ( $attrs['required'] ) {
			echo ' required';
		}
		echo '>';
	}

	/**
	 * Select input.
	 *
	 * @param string $name     Field name.
	 * @param array  $options  Value => label.
	 * @param mixed  $selected Selected value.
	 * @param bool   $multiple Allow multiple.
	 * @return void
	 */
	public static function select( $name, array $options, $selected, $multiple = false ) {
		$selected = is_array( $selected ) ? array_map( 'strval', $selected ) : array( (string) $selected );
		printf(
			'<select name="%1$s" id="masar-%2$s"%3$s>',
			esc_attr( $multiple ? $name . '[]' : $name ),
			esc_attr( str_replace( '_', '-', $name ) ),
			$multiple ? ' multiple size="6"' : ''
		);
		foreach ( $options as $value => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $value ),
				in_array( (string) $value, $selected, true ) ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Textarea.
	 *
	 * @param string $name  Field name.
	 * @param string $value Value.
	 * @param int    $rows  Rows.
	 * @return void
	 */
	public static function textarea( $name, $value, $rows = 4 ) {
		printf(
			'<textarea name="%1$s" id="masar-%2$s" rows="%3$d" class="large-text code">%4$s</textarea>',
			esc_attr( $name ),
			esc_attr( str_replace( '_', '-', $name ) ),
			(int) $rows,
			esc_textarea( (string) $value )
		);
	}

	/**
	 * Checkbox with label.
	 *
	 * @param string $name    Field name.
	 * @param bool   $checked Checked.
	 * @param string $label   Label.
	 * @return void
	 */
	public static function checkbox( $name, $checked, $label ) {
		printf(
			'<label class="masar-check"><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>',
			esc_attr( $name ),
			$checked ? ' checked' : '',
			esc_html( $label )
		);
	}

	/**
	 * Submit button.
	 *
	 * @param string $label Label.
	 * @param string $class Extra class.
	 * @return void
	 */
	public static function submit( $label, $class = 'primary' ) {
		printf( '<button type="submit" class="button %1$s">%2$s</button>', esc_attr( $class ), esc_html( $label ) );
	}

	/**
	 * A labelled table row.
	 *
	 * @param string   $label Label.
	 * @param callable $field Callback that prints the control.
	 * @param string   $help  Help text.
	 * @return void
	 */
	public static function row( $label, callable $field, $help = '' ) {
		echo '<tr><th scope="row"><label>' . esc_html( $label ) . '</label></th><td>';
		$field();
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Status badge.
	 *
	 * @param string $label Label.
	 * @param string $class CSS class.
	 * @return string
	 */
	public static function badge( $label, $class = '' ) {
		return '<span class="masar-badge ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Empty state paragraph.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function empty_state( $message ) {
		echo '<p class="masar-empty">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Page heading with optional description.
	 *
	 * @param string $title Title.
	 * @param string $description Description.
	 * @return void
	 */
	public static function heading( $title, $description = '' ) {
		\Masar\Workspace::bar();
		echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		if ( $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
	}

	/**
	 * Money formatted with the client currency.
	 *
	 * @param mixed  $value    Amount.
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function money( $value, $currency ) {
		return Helpers::money( $value, $currency );
	}
}
