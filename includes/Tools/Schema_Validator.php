<?php
/**
 * JSON Schema subset validator.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Validates model-supplied arguments against a JSON Schema subset.
 *
 * Unknown properties are rejected, not dropped.
 *
 * @since 0.3.0
 */
final class Schema_Validator {

	/**
	 * Validates arguments.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $args   Raw arguments.
	 * @param array<string,mixed> $schema JSON Schema.
	 * @return Validation_Result
	 */
	public function validate( array $args, array $schema ): Validation_Result {
		$errors = array();
		$value  = $this->validate_object( $args, $schema, '', $errors );

		if ( array() !== $errors ) {
			return Validation_Result::fail( $errors );
		}

		return Validation_Result::ok( is_array( $value ) ? $value : array() );
	}

	/**
	 * Validates an object.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed                $input  Input.
	 * @param array<string,mixed> $schema Schema.
	 * @param string                $path   JSON path.
	 * @param string[]             $errors Error collector.
	 * @return array<string,mixed>|null
	 */
	private function validate_object( mixed $input, array $schema, string $path, array &$errors ): ?array {
		if ( ! is_array( $input ) || ( array() !== $input && array_values( $input ) === $input ) ) {
			$errors[] = $this->label( $path, 'expected object' );

			return null;
		}

		$properties = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
		$required   = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		$additional = $schema['additionalProperties'] ?? false;
		$out        = array();

		foreach ( $required as $key ) {
			if ( ! array_key_exists( (string) $key, $input ) ) {
				$errors[] = $this->label( $this->join( $path, (string) $key ), 'is required' );
			}
		}

		foreach ( $input as $key => $raw ) {
			$key = (string) $key;

			if ( ! isset( $properties[ $key ] ) ) {
				if ( false === $additional ) {
					$errors[] = $this->label( $this->join( $path, $key ), 'is not an allowed property' );
					continue;
				}

				if ( is_array( $additional ) ) {
					$out[ $key ] = $this->validate_value( $raw, $additional, $this->join( $path, $key ), $errors );
					continue;
				}

				$out[ $key ] = $raw;
				continue;
			}

			$prop_schema = is_array( $properties[ $key ] ) ? $properties[ $key ] : array();
			$out[ $key ] = $this->validate_value( $raw, $prop_schema, $this->join( $path, $key ), $errors );
		}

		foreach ( $properties as $key => $prop_schema ) {
			if ( ! array_key_exists( $key, $out ) && is_array( $prop_schema ) && array_key_exists( 'default', $prop_schema ) ) {
				$out[ $key ] = $prop_schema['default'];
			}
		}

		return $out;
	}

	/**
	 * Validates one value.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed                $value  Value.
	 * @param array<string,mixed> $schema Schema.
	 * @param string                $path   Path.
	 * @param string[]             $errors Errors.
	 * @return mixed
	 */
	private function validate_value( mixed $value, array $schema, string $path, array &$errors ): mixed {
		$type = isset( $schema['type'] ) ? (string) $schema['type'] : '';

		if ( null === $value && ( ! empty( $schema['nullable'] ) || ( isset( $schema['type'] ) && 'null' === $schema['type'] ) ) ) {
			return null;
		}

		if ( is_array( $type ? array( $type ) : array() ) && '' !== $type && 'array' === $type && ! is_array( $value ) ) {
			$errors[] = $this->label( $path, 'expected array, got ' . $this->got( $value ) );

			return $value;
		}

		switch ( $type ) {
			case 'string':
				if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
					$errors[] = $this->label( $path, 'expected string, got ' . $this->got( $value ) );
					return $value;
				}

				$value = (string) $value;

				if ( isset( $schema['minLength'] ) && mb_strlen( $value ) < (int) $schema['minLength'] ) {
					$errors[] = $this->label( $path, 'shorter than minLength ' . (int) $schema['minLength'] );
				}

				if ( isset( $schema['maxLength'] ) && mb_strlen( $value ) > (int) $schema['maxLength'] ) {
					$errors[] = $this->label( $path, 'longer than maxLength ' . (int) $schema['maxLength'] );
				}

				if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
					$errors[] = $this->label( $path, 'must be one of: ' . implode( ', ', $schema['enum'] ) );
				}

				if ( isset( $schema['pattern'] ) && is_string( $schema['pattern'] ) && 1 !== preg_match( '/' . $schema['pattern'] . '/u', $value ) ) {
					$errors[] = $this->label( $path, 'does not match the required pattern' );
				}

				return $value;

			case 'integer':
				if ( is_string( $value ) && is_numeric( $value ) && (string) (int) $value === (string) (int) round( (float) $value ) ) {
					$value = (int) $value;
				}

				if ( ! is_int( $value ) ) {
					$errors[] = $this->label( $path, 'expected integer, got ' . $this->got( $value ) );
					return $value;
				}

				if ( isset( $schema['minimum'] ) && $value < (int) $schema['minimum'] ) {
					$errors[] = $this->label( $path, 'below minimum ' . (int) $schema['minimum'] );
				}

				if ( isset( $schema['maximum'] ) && $value > (int) $schema['maximum'] ) {
					$errors[] = $this->label( $path, 'above maximum ' . (int) $schema['maximum'] );
				}

				return $value;

			case 'number':
				if ( ! is_numeric( $value ) ) {
					$errors[] = $this->label( $path, 'expected number, got ' . $this->got( $value ) );
					return $value;
				}

				$value = (float) $value;

				if ( isset( $schema['minimum'] ) && $value < (float) $schema['minimum'] ) {
					$errors[] = $this->label( $path, 'below minimum ' . (float) $schema['minimum'] );
				}

				if ( isset( $schema['maximum'] ) && $value > (float) $schema['maximum'] ) {
					$errors[] = $this->label( $path, 'above maximum ' . (float) $schema['maximum'] );
				}

				return $value;

			case 'boolean':
				if ( ! is_bool( $value ) ) {
					$errors[] = $this->label( $path, 'expected boolean, got ' . $this->got( $value ) );
				}

				return (bool) $value;

			case 'object':
				return $this->validate_object( is_array( $value ) ? $value : array(), $schema, $path, $errors );

			case 'array':
				if ( ! is_array( $value ) ) {
					$errors[] = $this->label( $path, 'expected array, got ' . $this->got( $value ) );
					return $value;
				}

				$items = isset( $schema['items'] ) && is_array( $schema['items'] ) ? $schema['items'] : array();

				if ( isset( $schema['maxItems'] ) && count( $value ) > (int) $schema['maxItems'] ) {
					$errors[] = $this->label( $path, 'has more than maxItems ' . (int) $schema['maxItems'] );
					$value    = array_slice( $value, 0, (int) $schema['maxItems'] );
				}

				if ( isset( $schema['minItems'] ) && count( $value ) < (int) $schema['minItems'] ) {
					$errors[] = $this->label( $path, 'has fewer than minItems ' . (int) $schema['minItems'] );
				}

				$out = array();

				foreach ( array_values( $value ) as $index => $item ) {
					$out[] = $this->validate_value( $item, $items, $path . '[' . $index . ']', $errors );
				}

				return $out;
		}

		return $value;
	}

	/**
	 * Formats an error label.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path    Path.
	 * @param string $message Message.
	 * @return string
	 */
	private function label( string $path, string $message ): string {
		$field = '' === $path ? 'arguments' : $path;

		return $field . ': ' . $message;
	}

	/**
	 * Joins a path.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path Path.
	 * @param string $key  Key.
	 * @return string
	 */
	private function join( string $path, string $key ): string {
		return '' === $path ? $key : $path . '.' . $key;
	}

	/**
	 * Describes a PHP type for the model.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function got( mixed $value ): string {
		if ( is_null( $value ) ) {
			return 'null';
		}

		if ( is_array( $value ) ) {
			return 'array';
		}

		return gettype( $value );
	}
}
