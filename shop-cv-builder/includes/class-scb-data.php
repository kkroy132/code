<?php
/**
 * The CV data model: defaults and strict sanitising.
 * Everything (editor, AI import, templates, exports) works on this one structure.
 */

defined( 'ABSPATH' ) || exit;

class SCB_Data {

	const MAX_ITEMS = 30;

	public static function defaults() {
		return array(
			'personal'       => array(
				'full_name'   => '',
				'title'       => '',
				'email'       => '',
				'phone'       => '',
				'address'     => '',
				'website'     => '',
				'linkedin'    => '',
				'dob'         => '',
				'nationality' => '',
				'photo'       => '',
			),
			'summary'        => '',
			'experience'     => array(),
			'education'      => array(),
			'skills'         => array(),
			'languages'      => array(),
			'certifications' => array(),
			'references'     => '',
			'design'         => array(
				'template'   => 'modern',
				'accent'     => '#2563eb',
				'font'       => 'sans',
				'size'       => 'normal',
				'show_photo' => true,
				'shape'      => 'circle',
			),
		);
	}

	/** Field lists of the repeatable sections. */
	public static function item_fields() {
		return array(
			'experience'     => array( 'role', 'company', 'location', 'start', 'end', 'description' ),
			'education'      => array( 'degree', 'institution', 'location', 'start', 'end', 'details' ),
			'languages'      => array( 'name', 'level' ),
			'certifications' => array( 'name', 'issuer', 'year' ),
		);
	}

	/** Fields that may contain several lines. */
	private static function multiline_fields() {
		return array( 'description', 'details' );
	}

	private static function str( $v, $max = 200 ) {
		if ( is_array( $v ) || is_object( $v ) ) {
			return '';
		}
		$v = sanitize_text_field( (string) $v );
		return mb_substr( $v, 0, $max );
	}

	private static function text( $v, $max = 3000 ) {
		if ( is_array( $v ) || is_object( $v ) ) {
			return '';
		}
		$v = sanitize_textarea_field( (string) $v );
		return mb_substr( $v, 0, $max );
	}

	/**
	 * Turn any decoded JSON (editor, AI) into a clean CV array.
	 * Unknown keys are dropped; missing keys get defaults.
	 */
	public static function sanitize( $raw ) {
		$d   = self::defaults();
		$raw = is_array( $raw ) ? $raw : array();

		// Personal.
		$p = isset( $raw['personal'] ) && is_array( $raw['personal'] ) ? $raw['personal'] : array();
		foreach ( $d['personal'] as $k => $_ ) {
			if ( 'photo' === $k ) {
				$f                    = isset( $p['photo'] ) ? basename( (string) $p['photo'] ) : '';
				$d['personal']['photo'] = SCB_Photo::valid_name( $f ) ? $f : '';
				continue;
			}
			if ( isset( $p[ $k ] ) ) {
				$d['personal'][ $k ] = self::str( $p[ $k ] );
			}
		}

		$d['summary']    = isset( $raw['summary'] ) ? self::text( $raw['summary'], 2000 ) : '';
		$d['references'] = isset( $raw['references'] ) ? self::text( $raw['references'], 1000 ) : '';

		// Repeatable sections.
		foreach ( self::item_fields() as $section => $fields ) {
			if ( empty( $raw[ $section ] ) || ! is_array( $raw[ $section ] ) ) {
				continue;
			}
			foreach ( array_slice( array_values( $raw[ $section ] ), 0, self::MAX_ITEMS ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$item  = array();
				$empty = true;
				foreach ( $fields as $f ) {
					$val = isset( $row[ $f ] ) ? $row[ $f ] : '';
					if ( in_array( $f, self::multiline_fields(), true ) ) {
						$item[ $f ] = self::text( $val );
					} else {
						$item[ $f ] = self::str( $val );
					}
					if ( '' !== $item[ $f ] ) {
						$empty = false;
					}
				}
				if ( ! $empty ) {
					$d[ $section ][] = $item;
				}
			}
		}

		// Skills: array of strings (or a comma separated string).
		$skills = isset( $raw['skills'] ) ? $raw['skills'] : array();
		if ( is_string( $skills ) ) {
			$skills = preg_split( '/[,\n]+/', $skills );
		}
		if ( is_array( $skills ) ) {
			foreach ( $skills as $s ) {
				$s = self::str( $s, 60 );
				if ( '' !== $s && ! in_array( $s, $d['skills'], true ) ) {
					$d['skills'][] = $s;
				}
				if ( count( $d['skills'] ) >= 60 ) {
					break;
				}
			}
		}

		// Design.
		if ( isset( $raw['design'] ) && is_array( $raw['design'] ) ) {
			$g = $raw['design'];
			if ( isset( $g['template'] ) && preg_match( '/^[a-z0-9_-]{1,30}$/', (string) $g['template'] ) ) {
				$d['design']['template'] = (string) $g['template'];
			}
			if ( isset( $g['accent'] ) && sanitize_hex_color( (string) $g['accent'] ) ) {
				$d['design']['accent'] = sanitize_hex_color( (string) $g['accent'] );
			}
			if ( isset( $g['font'] ) && in_array( $g['font'], array( 'sans', 'serif' ), true ) ) {
				$d['design']['font'] = $g['font'];
			}
			if ( isset( $g['size'] ) && in_array( $g['size'], array( 'small', 'normal', 'large' ), true ) ) {
				$d['design']['size'] = $g['size'];
			}
			if ( isset( $g['shape'] ) && in_array( $g['shape'], array( 'circle', 'rounded', 'square' ), true ) ) {
				$d['design']['shape'] = $g['shape'];
			}
			if ( isset( $g['show_photo'] ) ) {
				$d['design']['show_photo'] = filter_var( $g['show_photo'], FILTER_VALIDATE_BOOLEAN );
			}
		}

		return $d;
	}

	/** Merge AI output into a fresh CV, keeping the design choices of the current one. */
	public static function with_design( array $data, array $design ) {
		$data['design'] = $design;
		return $data;
	}

	public static function display_name( array $data ) {
		$n = trim( $data['personal']['full_name'] );
		return '' !== $n ? $n : 'Untitled CV';
	}
}
