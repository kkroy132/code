<?php
/**
 * Image preparation for AI reading (straighten, resize, fix low contrast)
 * and cropping the person's photo out of an old CV.
 */

defined( 'ABSPATH' ) || exit;

class SCB_Image {

	const MAX_EDGE = 2000;
	const MIN_EDGE = 1200;

	/** Load a JPG/PNG/WebP as a GD image, rotated upright (EXIF) and no bigger than MAX_EDGE. */
	public static function load( $path ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info || $info[0] * $info[1] > 60000000 ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$im = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $im ) {
			return null;
		}
		if ( IMAGETYPE_JPEG === $info[2] && function_exists( 'exif_read_data' ) ) {
			$exif = @exif_read_data( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
			$rot  = array( 3 => 180, 6 => -90, 8 => 90 );
			if ( isset( $rot[ $o ] ) ) {
				$r = imagerotate( $im, $rot[ $o ], 0 );
				if ( $r ) {
					imagedestroy( $im );
					$im = $r;
				}
			}
		}
		return self::fit( $im, self::MAX_EDGE );
	}

	/** Scale down so the long edge is at most $max. */
	private static function fit( $im, $max ) {
		$w = imagesx( $im );
		$h = imagesy( $im );
		if ( max( $w, $h ) <= $max ) {
			return $im;
		}
		$s = $max / max( $w, $h );
		$n = imagescale( $im, (int) round( $w * $s ), (int) round( $h * $s ), IMG_BICUBIC );
		if ( $n ) {
			imagedestroy( $im );
			return $n;
		}
		return $im;
	}

	/**
	 * A cleaned-up copy for reading: small photos are enlarged, dull / grey-looking
	 * scans get their contrast stretched. Returns JPEG bytes.
	 *
	 * @param resource|\GdImage $im Upright image from load().
	 */
	public static function for_ocr( $im ) {
		$w   = imagesx( $im );
		$h   = imagesy( $im );
		$out = imagecreatetruecolor( $w, $h );
		imagecopy( $out, $im, 0, 0, 0, 0, $w, $h );

		// Enlarge small images (phone thumbnails, screenshots): bigger glyphs are read more reliably.
		if ( max( $w, $h ) < self::MIN_EDGE && max( $w, $h ) >= 300 ) {
			$s = 1600 / max( $w, $h );
			$n = imagescale( $out, (int) round( $w * $s ), (int) round( $h * $s ), IMG_BICUBIC );
			if ( $n ) {
				imagedestroy( $out );
				$out = $n;
			}
		}

		list( $lo, $hi ) = self::luma_range( $out );
		if ( $hi - $lo < 150 && $hi > $lo ) { // Flat, washed-out or dark: stretch to the full range.
			self::stretch( $out, $lo, $hi );
		}

		ob_start();
		imagejpeg( $out, null, 88 );
		$bin = ob_get_clean();
		imagedestroy( $out );
		return $bin;
	}

	/** 2nd and 98th percentile of brightness, from a small sample. */
	public static function luma_range( $im ) {
		$w = imagesx( $im );
		$h = imagesy( $im );
		$s = min( 1, 220 / max( $w, $h ) );
		$t = imagescale( $im, max( 1, (int) round( $w * $s ) ), max( 1, (int) round( $h * $s ) ) );
		if ( ! $t ) {
			return array( 0, 255 );
		}
		$hist = array_fill( 0, 256, 0 );
		$tw   = imagesx( $t );
		$th   = imagesy( $t );
		for ( $y = 0; $y < $th; $y++ ) {
			for ( $x = 0; $x < $tw; $x++ ) {
				$c = imagecolorat( $t, $x, $y );
				$l = (int) ( ( 0.299 * ( ( $c >> 16 ) & 255 ) ) + ( 0.587 * ( ( $c >> 8 ) & 255 ) ) + ( 0.114 * ( $c & 255 ) ) );
				$hist[ $l ]++;
			}
		}
		imagedestroy( $t );
		$total = $tw * $th;
		$lo    = 0;
		$hi    = 255;
		$acc   = 0;
		for ( $i = 0; $i < 256; $i++ ) {
			$acc += $hist[ $i ];
			if ( $acc >= $total * 0.02 ) {
				$lo = $i;
				break;
			}
		}
		$acc = 0;
		for ( $i = 255; $i >= 0; $i-- ) {
			$acc += $hist[ $i ];
			if ( $acc >= $total * 0.02 ) {
				$hi = $i;
				break;
			}
		}
		return array( $lo, $hi );
	}

	/** Greyscale + linear stretch, done on a 256-colour palette so it is fast. */
	private static function stretch( &$im, $lo, $hi ) {
		imagefilter( $im, IMG_FILTER_GRAYSCALE );
		imagetruecolortopalette( $im, false, 256 );
		$n = imagecolorstotal( $im );
		for ( $i = 0; $i < $n; $i++ ) {
			$c = imagecolorsforindex( $im, $i );
			$v = (int) max( 0, min( 255, round( ( $c['red'] - $lo ) * 255 / ( $hi - $lo ) ) ) );
			imagecolorset( $im, $i, $v, $v, $v );
		}
	}

	/**
	 * Cut a box (fractions 0-1 of width/height) out of an image and save it as a temp JPG.
	 *
	 * @return string|null Path of the temp file, or null if the box is not plausible for a portrait.
	 */
	public static function crop_box( $im, $box ) {
		if ( ! is_array( $box ) ) {
			return null;
		}
		foreach ( array( 'x', 'y', 'w', 'h' ) as $k ) {
			if ( ! isset( $box[ $k ] ) || ! is_numeric( $box[ $k ] ) ) {
				return null;
			}
		}
		$x = (float) $box['x'];
		$y = (float) $box['y'];
		$w = (float) $box['w'];
		$h = (float) $box['h'];
		$W = imagesx( $im );
		$H = imagesy( $im );
		// A passport-style photo is a modest, roughly portrait-or-square block.
		if ( $w < 0.06 || $h < 0.06 || $w > 0.6 || $h > 0.6 || $x < -0.01 || $y < -0.01 || $x + $w > 1.02 || $y + $h > 1.02 ) {
			return null;
		}
		$ratio = ( $w * $W ) / ( $h * $H );
		if ( $ratio < 0.5 || $ratio > 1.4 ) {
			return null;
		}
		$px = max( 0, (int) round( ( $x - $w * 0.05 ) * $W ) );
		$py = max( 0, (int) round( ( $y - $h * 0.05 ) * $H ) );
		$pw = min( $W - $px, (int) round( $w * 1.1 * $W ) );
		$ph = min( $H - $py, (int) round( $h * 1.1 * $H ) );
		if ( $pw < 80 || $ph < 80 ) {
			return null;
		}
		$c = imagecrop( $im, array( 'x' => $px, 'y' => $py, 'width' => $pw, 'height' => $ph ) );
		if ( ! $c ) {
			return null;
		}
		$tmp = SCB_Plugin::private_dir( 'tmp' ) . '/' . bin2hex( random_bytes( 8 ) ) . '.jpg';
		imagejpeg( $c, $tmp, 90 );
		imagedestroy( $c );
		return $tmp;
	}
}
