<?php
/**
 * Turns CV data into one HTML document. The same HTML feeds the live preview
 * (in the browser) and the PDF (mPDF), so what you see is what you print.
 *
 * Templates live in templates/cv/*.php and return:
 *   array( 'label' => string, 'order' => int, 'margin' => [top,right,bottom,left mm],
 *          'css' => callable( SCB_Renderer ): string, 'body' => callable( SCB_Renderer ): string )
 *
 * CSS is kept to what mPDF understands (tables + floats, no flex/grid).
 */

defined( 'ABSPATH' ) || exit;

class SCB_Renderer {

	/** @var array */
	public $d;
	public $photo_uri;
	public $accent;
	public $accent_dark;
	public $accent_light;
	public $accent_pale;
	public $on_accent;
	public $font;
	public $base_pt;
	public $preview = false;

	private static $templates = null;

	public static function templates() {
		if ( null === self::$templates ) {
			$list = array();
			foreach ( (array) glob( SCB_DIR . 'templates/cv/*.php' ) as $file ) {
				$def = include $file;
				if ( is_array( $def ) && isset( $def['css'], $def['body'] ) ) {
					$list[ basename( $file, '.php' ) ] = $def;
				}
			}
			uasort(
				$list,
				function ( $a, $b ) {
					return ( isset( $a['order'] ) ? $a['order'] : 99 ) <=> ( isset( $b['order'] ) ? $b['order'] : 99 );
				}
			);
			self::$templates = $list;
		}
		return self::$templates;
	}

	public static function template_for( array $data ) {
		$all  = self::templates();
		$slug = $data['design']['template'];
		if ( ! isset( $all[ $slug ] ) ) {
			$slug = key( $all );
		}
		return array( $slug, $all[ $slug ] );
	}

	public function __construct( array $data, $photo_uri = '' ) {
		$this->d            = $data;
		$this->photo_uri    = $data['design']['show_photo'] ? $photo_uri : '';
		$this->accent       = $data['design']['accent'];
		$this->accent_dark  = self::mix( $this->accent, '#000000', 0.25 );
		$this->accent_light = self::mix( $this->accent, '#ffffff', 0.78 );
		$this->accent_pale  = self::mix( $this->accent, '#ffffff', 0.92 );
		$this->on_accent    = self::luminance( $this->accent ) > 0.62 ? '#111827' : '#ffffff';
		$this->font         = 'serif' === $data['design']['font'] ? 'ptserif' : 'lato';
		$sizes              = array( 'small' => 9, 'normal' => 10, 'large' => 11 );
		$this->base_pt      = $sizes[ $data['design']['size'] ];
	}

	/**
	 * @param array $opts photo_uri (string), preview (bool), font_url (string, base URL of /fonts/ for the preview).
	 */
	public static function render( array $data, array $opts = array() ) {
		list( , $def ) = self::template_for( $data );
		$v             = new self( $data, '' );
		$v->preview    = ! empty( $opts['preview'] );
		if ( $data['design']['show_photo'] ) {
			if ( isset( $opts['photo_uri'] ) ) {
				$v->photo_uri = $opts['photo_uri'];
			} elseif ( '' !== $data['personal']['photo'] ) {
				$ring         = isset( $def['photo_ring'] ) ? call_user_func( $def['photo_ring'], $v ) : null;
				$v->photo_uri = SCB_Photo::data_uri( $data['personal']['photo'], $data['design']['shape'], 420, $ring );
			}
		}
		$css           = self::base_css( $v ) . call_user_func( $def['css'], $v );
		$body          = call_user_func( $def['body'], $v );
		$m             = isset( $def['margin'] ) ? $def['margin'] : array( 12, 12, 12, 12 );

		if ( ! empty( $opts['preview'] ) ) {
			$u    = isset( $opts['font_url'] ) ? $opts['font_url'] : '';
			$css  = self::font_face( $u ) . $css;
			$css .= sprintf(
				'html{background:#e5e7eb;padding:14px 0}body{width:210mm;min-height:297mm;margin:0 auto;padding:%1$dmm %2$dmm %3$dmm %4$dmm;background:#fff;box-sizing:border-box;box-shadow:0 1px 8px rgba(0,0,0,.18)}',
				$m[0],
				$m[1],
				$m[2],
				$m[3]
			);
		}

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . self::h( SCB_Data::display_name( $data ) ) . '</title><style>' . $css . '</style></head><body>' . $body . '</body></html>';
	}

	private static function font_face( $url ) {
		$url = trailingslashit( $url );
		$f   = array(
			array( 'lato', 400, 'normal', 'Lato-Regular.ttf' ),
			array( 'lato', 700, 'normal', 'Lato-Bold.ttf' ),
			array( 'lato', 400, 'italic', 'Lato-Italic.ttf' ),
			array( 'lato', 700, 'italic', 'Lato-BoldItalic.ttf' ),
			array( 'ptserif', 400, 'normal', 'PT_Serif-Web-Regular.ttf' ),
			array( 'ptserif', 700, 'normal', 'PT_Serif-Web-Bold.ttf' ),
			array( 'ptserif', 400, 'italic', 'PT_Serif-Web-Italic.ttf' ),
			array( 'ptserif', 700, 'italic', 'PT_Serif-Web-BoldItalic.ttf' ),
		);
		$css = '';
		foreach ( $f as $x ) {
			$css .= sprintf( '@font-face{font-family:%s;font-weight:%d;font-style:%s;src:url(%s)}', $x[0], $x[1], $x[2], $url . $x[3] );
		}
		return $css;
	}

	private static function base_css( self $v ) {
		return sprintf(
			'body{font-family:%1$s;font-size:%2$spt;color:#1f2937;line-height:1.38}' .
			'p{margin:0}' .
			'table{border-collapse:collapse}td{vertical-align:top;padding:0}a{color:inherit;text-decoration:none}' .
			'.muted{color:#6b7280}.t{font-weight:bold}.tbl{page-break-inside:avoid}' .
			'.dates{font-size:%3$spt;color:#6b7280;text-align:right;white-space:nowrap}',
			$v->font,
			$v->base_pt,
			$v->base_pt - 1
		);
	}

	/* ---------- helpers used by templates ---------- */

	public static function h( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	public function has( $section ) {
		$v = $this->d[ $section ];
		return is_array( $v ) ? count( $v ) > 0 : '' !== trim( (string) $v );
	}

	public function p( $key ) {
		return self::h( $this->d['personal'][ $key ] );
	}

	/** Contact lines as [label, html] pairs (only the filled ones). */
	public function contact() {
		$p   = $this->d['personal'];
		$out = array();
		foreach ( array(
			'email'       => 'Email',
			'phone'       => 'Phone',
			'address'     => 'Address',
			'website'     => 'Website',
			'linkedin'    => 'LinkedIn',
			'dob'         => 'Born',
			'nationality' => 'Nationality',
		) as $k => $label ) {
			if ( '' !== $p[ $k ] ) {
				$out[] = array( $label, self::h( $p[ $k ] ) );
			}
		}
		return $out;
	}

	public function dates( $start, $end, $open_ends = false ) {
		$start = trim( $start );
		$end   = trim( $end );
		if ( '' === $start && '' === $end ) {
			return '';
		}
		if ( '' === $end && $open_ends ) {
			$end = 'Present';
		}
		if ( '' === $start ) {
			return self::h( $end );
		}
		return self::h( '' === $end ? $start : $start . ' – ' . $end );
	}

	/**
	 * mPDF ignores vertical margins/padding on <div>, <p>, <ul> inside table cells.
	 * Spacing is therefore built from nested one-cell tables whose <td> padding it honours.
	 * Nested tables do not inherit text colour either, so pass it in $style when needed.
	 */
	public function blk( $html, $top = 0, $bottom = 0, $style = '' ) {
		return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td style="padding:' . $top . 'pt 0 ' . $bottom . 'pt 0;' . $style . '">' . $html . '</td></tr></table>';
	}

	/** Keep a heading with its content on one page (top-level use only; mPDF ignores it inside table cells). */
	public function keep( $html ) {
		return '<div style="page-break-inside:avoid">' . $html . '</div>';
	}

	/** Section heading; the look comes from the template's CSS class on the <td>. */
	public function heading( $text, $class = 'hd' ) {
		return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="' . $class . '">' . self::h( $text ) . '</td></tr></table>';
	}

	/** Several lines become bullets (a table, so the text hangs properly), a single line stays a paragraph. */
	public function rich( $text ) {
		$raw = preg_split( '/\r\n|\r|\n/', trim( (string) $text ) );
		$raw = array_values( array_filter( array_map( 'trim', $raw ), 'strlen' ) );
		if ( ! $raw ) {
			return '';
		}
		$marker = '/^[-*\x{2022}\x{25CF}\x{25AA}\x{2013}]\s*/u';
		$bullet = count( $raw ) > 1 || preg_match( $marker, $raw[0] );
		$lines  = array_map(
			function ( $l ) use ( $marker ) {
				return self::h( preg_replace( $marker, '', $l ) );
			},
			$raw
		);
		if ( ! $bullet ) {
			return $lines[0];
		}
		$h = '<table width="100%" cellpadding="0" cellspacing="0">';
		foreach ( $lines as $l ) {
			$h .= '<tr><td style="width:9pt;padding:0 0 1.5pt 0">&bull;</td><td style="padding:0 0 1.5pt 0">' . $l . '</td></tr>';
		}
		return $h . '</table>';
	}

	/** A job / school entry: title + subtitle on the left, dates on the right, text below. */
	public function entry( $title, $sub, $dates, $body_html, $gap = 9 ) {
		$left = '<div class="t">' . self::h( $title ) . '</div>';
		if ( '' !== trim( $sub ) ) {
			$left .= '<div class="muted">' . self::h( $sub ) . '</div>';
		}
		$pad  = '' === $body_html ? $gap : 0;
		$h    = '<table width="100%" cellpadding="0" cellspacing="0" class="tbl"><tr><td style="padding:0 0 ' . $pad . 'pt 0">' . $left . '</td>';
		$h   .= '<td style="width:30%;padding:0 0 ' . $pad . 'pt 0" class="dates">' . $dates . '</td></tr>';
		if ( '' !== $body_html ) {
			$h .= '<tr><td colspan="2" style="padding:2pt 0 ' . $gap . 'pt 0">' . $body_html . '</td></tr>';
		}
		return $h . '</table>';
	}

	public function experience_html() {
		$h = '';
		foreach ( $this->d['experience'] as $e ) {
			$sub = implode( ' · ', array_filter( array( $e['company'], $e['location'] ), 'strlen' ) );
			$h  .= $this->entry( $e['role'], $sub, $this->dates( $e['start'], $e['end'], true ), $this->rich( $e['description'] ) );
		}
		return $h;
	}

	public function education_html() {
		$h = '';
		foreach ( $this->d['education'] as $e ) {
			$sub = implode( ' · ', array_filter( array( $e['institution'], $e['location'] ), 'strlen' ) );
			$h  .= $this->entry( $e['degree'], $sub, $this->dates( $e['start'], $e['end'] ), $this->rich( $e['details'] ) );
		}
		return $h;
	}

	/** Skills as small shaded tags. */
	public function skill_tags( $bg = null, $fg = '#1f2937' ) {
		$bg = $bg ? $bg : $this->accent_pale;
		$h  = '';
		foreach ( $this->d['skills'] as $s ) {
			$h .= '<span style="background-color:' . $bg . ';color:' . $fg . '">&nbsp;' . self::h( $s ) . '&nbsp;</span> ';
		}
		return '<div style="line-height:1.95">' . $h . '</div>';
	}

	public function certifications_html() {
		$h = '';
		foreach ( $this->d['certifications'] as $c ) {
			$sub = implode( ' · ', array_filter( array( $c['issuer'], $c['year'] ), 'strlen' ) );
			$h  .= $this->blk( '<div class="t">' . self::h( $c['name'] ) . '</div>' . ( '' !== $sub ? '<div class="muted">' . self::h( $sub ) . '</div>' : '' ), 0, 5 );
		}
		return $h;
	}

	public function languages_html() {
		$h = '';
		foreach ( $this->d['languages'] as $l ) {
			$h .= $this->blk( '<span class="t">' . self::h( $l['name'] ) . '</span>' . ( '' !== $l['level'] ? ' <span class="muted">– ' . self::h( $l['level'] ) . '</span>' : '' ), 0, 3 );
		}
		return $h;
	}

	/** Photo with a fixed width in mm. */
	public function photo( $mm, $extra_style = '' ) {
		if ( '' === $this->photo_uri ) {
			return '';
		}
		return '<img src="' . $this->photo_uri . '" width="' . (int) round( $mm * 3.78 ) . '" style="width:' . $mm . 'mm;height:' . $mm . 'mm;' . $extra_style . '">';
	}

	/**
	 * Vertical gradient. Browsers and mPDF disagree on the direction keyword
	 * (mPDF's "to bottom" runs upwards), so each gets its own syntax.
	 *
	 * @param string $stops e.g. "#fff 0%, #ccc 50%, #888 100%" (first = top).
	 */
	public function vgrad( $stops ) {
		return 'linear-gradient(' . ( $this->preview ? 'to bottom' : '270deg' ) . ',' . $stops . ')';
	}

	/** Skills as a grid of button-like cells (class on each <td>). */
	public function skill_grid( $class, $cols = 3 ) {
		$cells = array();
		foreach ( $this->d['skills'] as $s ) {
			$cells[] = '<td class="' . $class . '">' . self::h( $s ) . '</td>';
		}
		$h = '<table width="100%" cellpadding="0" cellspacing="3">';
		foreach ( array_chunk( $cells, $cols ) as $row ) {
			$row = array_pad( $row, $cols, '<td></td>' );
			$h  .= '<tr>' . implode( '', $row ) . '</tr>';
		}
		return $h . '</table>';
	}

	/* ---------- colour maths ---------- */

	private static function rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	public static function mix( $a, $b, $ratio ) {
		$x = self::rgb( $a );
		$y = self::rgb( $b );
		$o = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= str_pad( dechex( (int) round( $x[ $i ] * ( 1 - $ratio ) + $y[ $i ] * $ratio ) ), 2, '0', STR_PAD_LEFT );
		}
		return $o;
	}

	public static function luminance( $hex ) {
		list( $r, $g, $b ) = self::rgb( $hex );
		return ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255;
	}
}
