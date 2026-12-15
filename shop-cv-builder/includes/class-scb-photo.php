<?php
/**
 * Customer photos: stored in a private folder, cropped to a square,
 * and shaped (circle / rounded) with GD when a CV is rendered.
 */

defined( 'ABSPATH' ) || exit;

class SCB_Photo {

	const STORE_PX = 700;
	const MAX_BYTES = 8388608; // 8 MB.

	public static function valid_name( $name ) {
		return (bool) preg_match( '/^[a-f0-9]{24}\.jpg$/', (string) $name );
	}

	public static function path( $name ) {
		return self::valid_name( $name ) ? SCB_Plugin::private_dir( 'photos' ) . '/' . $name : '';
	}

	/**
	 * Take an uploaded image, crop it to a centred square and store it as JPG.
	 *
	 * @param string $tmp_path Path of the uploaded temp file.
	 * @return string|WP_Error New file name.
	 */
	public static function store( $tmp_path ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return new WP_Error( 'scb_gd', 'The PHP GD extension is required for photos.' );
		}
		$size = @getimagesize( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $size || ! in_array( $size[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) ) {
			return new WP_Error( 'scb_type', 'Please choose a JPG, PNG or WebP photo.' );
		}
		if ( filesize( $tmp_path ) > self::MAX_BYTES ) {
			return new WP_Error( 'scb_big', 'The photo is too large (maximum 8 MB).' );
		}
		if ( $size[0] * $size[1] > 40000000 ) {
			return new WP_Error( 'scb_big', 'The photo has too many pixels.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$img = @imagecreatefromstring( (string) file_get_contents( $tmp_path ) );
		if ( ! $img ) {
			return new WP_Error( 'scb_read', 'Could not read this image.' );
		}
		$img = self::fix_orientation( $img, $tmp_path, $size[2] );
		$sq  = self::square( $img, self::STORE_PX );
		imagedestroy( $img );

		$name = bin2hex( random_bytes( 12 ) ) . '.jpg';
		$ok   = imagejpeg( $sq, self::path( $name ), 88 );
		imagedestroy( $sq );
		return $ok ? $name : new WP_Error( 'scb_save', 'Could not save the photo.' );
	}

	private static function fix_orientation( $img, $path, $type ) {
		if ( IMAGETYPE_JPEG !== $type || ! function_exists( 'exif_read_data' ) ) {
			return $img;
		}
		$exif = @exif_read_data( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
		$rot  = array( 3 => 180, 6 => -90, 8 => 90 );
		if ( isset( $rot[ $o ] ) ) {
			$r = imagerotate( $img, $rot[ $o ], 0 );
			if ( $r ) {
				imagedestroy( $img );
				return $r;
			}
		}
		return $img;
	}

	/** Centre-crop to a square and scale to $px. */
	private static function square( $img, $px ) {
		$w   = imagesx( $img );
		$h   = imagesy( $img );
		$s   = min( $w, $h );
		$out = imagecreatetruecolor( $px, $px );
		imagefill( $out, 0, 0, imagecolorallocate( $out, 255, 255, 255 ) );
		imagecopyresampled( $out, $img, 0, 0, (int) ( ( $w - $s ) / 2 ), (int) ( ( $h - $s ) / 2 ), $px, $px, $s, $s );
		return $out;
	}

	/**
	 * A data: URI of the photo, shaped for the template. Works for both
	 * the browser preview and mPDF.
	 *
	 * @param string      $name  Stored file name.
	 * @param string      $shape circle | rounded | square.
	 * @param int         $px    Output size in pixels.
	 * @param string|null $ring  Optional ring colour (#rrggbb) drawn around the edge.
	 */
	public static function data_uri( $name, $shape = 'circle', $px = 420, $ring = null ) {
		$path = self::path( $name );
		if ( '' === $path || ! file_exists( $path ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$src = @imagecreatefromstring( (string) file_get_contents( $path ) );
		if ( ! $src ) {
			return '';
		}
		$sq = self::square( $src, $px );
		imagedestroy( $src );

		$ring_px  = $ring ? max( 3, (int) round( $px * 0.035 ) ) : 0;
		$ring_rgb = $ring ? self::hex_rgb( $ring ) : array( 255, 255, 255 );

		if ( 'square' === $shape ) {
			if ( $ring_px ) {
				$col = imagecolorallocate( $sq, $ring_rgb[0], $ring_rgb[1], $ring_rgb[2] );
				for ( $i = 0; $i < $ring_px; $i++ ) {
					imagerectangle( $sq, $i, $i, $px - 1 - $i, $px - 1 - $i, $col );
				}
			}
			ob_start();
			imagejpeg( $sq, null, 88 );
			$bin = ob_get_clean();
			imagedestroy( $sq );
			return 'data:image/jpeg;base64,' . base64_encode( $bin );
		}

		// Shaped: PNG with an anti-aliased alpha mask (and optional ring).
		$out = imagecreatetruecolor( $px, $px );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		$clear  = imagecolorallocatealpha( $out, 255, 255, 255, 127 );
		$radius = 'circle' === $shape ? $px / 2 : $px * 0.14;
		$c      = $px / 2;
		for ( $y = 0; $y < $px; $y++ ) {
			for ( $x = 0; $x < $px; $x++ ) {
				$e   = self::inside( $x + 0.5, $y + 0.5, $c, $radius, $shape );
				$cov = $e + 0.5;
				if ( $cov <= 0 ) {
					imagesetpixel( $out, $x, $y, $clear );
					continue;
				}
				$rgb = imagecolorat( $sq, $x, $y );
				$r   = ( $rgb >> 16 ) & 255;
				$g   = ( $rgb >> 8 ) & 255;
				$b   = $rgb & 255;
				if ( $ring_px ) {
					$w = max( 0, min( 1, $ring_px - $e + 0.5 ) ); // 1 on the ring, 0 inside it.
					$r = (int) round( $r * ( 1 - $w ) + $ring_rgb[0] * $w );
					$g = (int) round( $g * ( 1 - $w ) + $ring_rgb[1] * $w );
					$b = (int) round( $b * ( 1 - $w ) + $ring_rgb[2] * $w );
				}
				$alpha = (int) round( 127 * ( 1 - min( 1, $cov ) ) );
				imagesetpixel( $out, $x, $y, imagecolorallocatealpha( $out, $r, $g, $b, $alpha ) );
			}
		}
		imagedestroy( $sq );
		ob_start();
		imagepng( $out, null, 6 );
		$bin = ob_get_clean();
		imagedestroy( $out );
		return 'data:image/png;base64,' . base64_encode( $bin );
	}

	private static function hex_rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/** Signed distance (px) of a point from the shape's edge: positive inside, negative outside. */
	private static function inside( $x, $y, $c, $r, $shape ) {
		if ( 'circle' === $shape ) {
			return $r - sqrt( ( $x - $c ) * ( $x - $c ) + ( $y - $c ) * ( $y - $c ) );
		}
		$q1 = abs( $x - $c ) - ( $c - $r );
		$q2 = abs( $y - $c ) - ( $c - $r );
		$d  = sqrt( max( $q1, 0 ) ** 2 + max( $q2, 0 ) ** 2 ) + min( max( $q1, $q2 ), 0 ) - $r;
		return -$d;
	}

	public static function copy( $name ) {
		$src = self::path( $name );
		if ( '' === $src || ! file_exists( $src ) ) {
			return '';
		}
		$new = bin2hex( random_bytes( 12 ) ) . '.jpg';
		return copy( $src, self::path( $new ) ) ? $new : '';
	}

	public static function delete( $name ) {
		$p = self::path( $name );
		if ( '' !== $p && file_exists( $p ) ) {
			wp_delete_file( $p );
		}
	}
}
