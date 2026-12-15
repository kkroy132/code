<?php
/**
 * PDF (mPDF, same HTML as the preview) and DOCX (PhpWord, a clean single layout
 * that follows the chosen colour and font) export.
 */

defined( 'ABSPATH' ) || exit;

class SCB_Export {

	public static function filename( array $data, $ext ) {
		$name = sanitize_file_name( strtolower( str_replace( ' ', '-', trim( $data['personal']['full_name'] ) ) ) );
		$name = '' !== $name ? $name : 'cv';
		return $name . '-cv.' . $ext;
	}

	private static function load() {
		if ( ! SCB_Plugin::vendor_ok() ) {
			return new WP_Error( 'scb_vendor', 'The PDF/DOCX libraries are missing. Install the plugin from the release .zip (it includes the "vendor" folder) or run "composer install --no-dev" inside the plugin folder.' );
		}
		require_once SCB_DIR . 'vendor/autoload.php';
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		return true;
	}

	/**
	 * @return string|WP_Error PDF bytes.
	 */
	public static function pdf( array $data ) {
		$ok = self::load();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		list( , $def ) = SCB_Renderer::template_for( $data );
		$m             = isset( $def['margin'] ) ? $def['margin'] : array( 12, 12, 12, 12 );
		$photo         = '' !== $data['personal']['photo'] ? SCB_Photo::data_uri( $data['personal']['photo'], $data['design']['shape'] ) : '';
		$html          = SCB_Renderer::render( $data, array( 'photo_uri' => $photo ) );

		try {
			$defaults  = ( new \Mpdf\Config\ConfigVariables() )->getDefaults();
			$fontdefs  = ( new \Mpdf\Config\FontVariables() )->getDefaults();
			$mpdf      = new \Mpdf\Mpdf(
				array(
					'mode'          => 'utf-8',
					'format'        => 'A4',
					'margin_top'    => $m[0],
					'margin_right'  => $m[1],
					'margin_bottom' => $m[2],
					'margin_left'   => $m[3],
					'tempDir'       => SCB_Plugin::private_dir( 'tmp' ),
					'fontDir'       => array_merge( $defaults['fontDir'], array( SCB_DIR . 'fonts' ) ),
					'fontdata'      => $fontdefs['fontdata'] + array(
						'lato'    => array(
							'R'  => 'Lato-Regular.ttf',
							'B'  => 'Lato-Bold.ttf',
							'I'  => 'Lato-Italic.ttf',
							'BI' => 'Lato-BoldItalic.ttf',
						),
						'ptserif' => array(
							'R'  => 'PT_Serif-Web-Regular.ttf',
							'B'  => 'PT_Serif-Web-Bold.ttf',
							'I'  => 'PT_Serif-Web-Italic.ttf',
							'BI' => 'PT_Serif-Web-BoldItalic.ttf',
						),
					),
					'default_font'  => 'lato',
				)
			);
			$mpdf->SetTitle( SCB_Data::display_name( $data ) . ' - CV' );
			$mpdf->SetCreator( 'Shop CV Builder' );
			$mpdf->WriteHTML( $html );
			return $mpdf->Output( '', \Mpdf\Output\Destination::STRING_RETURN );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'scb_pdf', 'PDF could not be created: ' . $e->getMessage() );
		}
	}

	/**
	 * @return string|WP_Error Path of a temporary .docx file (caller deletes it).
	 */
	public static function docx( array $data ) {
		$ok = self::load();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		try {
			return self::build_docx( $data );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'scb_docx', 'DOCX could not be created: ' . $e->getMessage() );
		}
	}

	private static function build_docx( array $data ) {
		$p      = $data['personal'];
		$accent = ltrim( $data['design']['accent'], '#' );
		$serif  = 'serif' === $data['design']['font'];
		$font   = $serif ? 'Cambria' : 'Calibri';
		$sizes  = array( 'small' => 10, 'normal' => 10.5, 'large' => 11.5 );
		$base   = $sizes[ $data['design']['size'] ];
		$grey   = '6B7280';

		\PhpOffice\PhpWord\Settings::setOutputEscapingEnabled( true );
		$word = new \PhpOffice\PhpWord\PhpWord();
		$word->setDefaultFontName( $font );
		$word->setDefaultFontSize( $base );
		$word->setDefaultParagraphStyle( array( 'spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 1.12 ) );
		$word->getDocInfo()->setTitle( SCB_Data::display_name( $data ) . ' - CV' )->setCreator( 'Shop CV Builder' );

		$margin   = 1.8; // cm.
		$section  = $word->addSection(
			array(
				'pageSizeW'    => \PhpOffice\PhpWord\Shared\Converter::cmToTwip( 21 ),
				'pageSizeH'    => \PhpOffice\PhpWord\Shared\Converter::cmToTwip( 29.7 ),
				'marginTop'    => \PhpOffice\PhpWord\Shared\Converter::cmToTwip( $margin ),
				'marginBottom' => \PhpOffice\PhpWord\Shared\Converter::cmToTwip( $margin ),
				'marginLeft'   => \PhpOffice\PhpWord\Shared\Converter::cmToTwip( $margin ),
				'marginRight'  => \PhpOffice\PhpWord\Shared\Converter::cmToTwip( $margin ),
			)
		);
		$text_w = \PhpOffice\PhpWord\Shared\Converter::cmToTwip( 21 - 2 * $margin );

		// Header: name, title, contact (+ photo on the right).
		$photo_path = '';
		if ( $data['design']['show_photo'] && '' !== $p['photo'] ) {
			$uri = SCB_Photo::data_uri( $p['photo'], $data['design']['shape'], 360 );
			if ( '' !== $uri ) {
				$photo_path = SCB_Plugin::private_dir( 'tmp' ) . '/' . bin2hex( random_bytes( 8 ) ) . ( 0 === strpos( $uri, 'data:image/png' ) ? '.png' : '.jpg' );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				file_put_contents( $photo_path, base64_decode( substr( $uri, strpos( $uri, ',' ) + 1 ) ) );
			}
		}

		$head = $section;
		if ( '' !== $photo_path ) {
			$table = $section->addTable( array( 'borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 0 ) );
			$table->addRow();
			$left = $table->addCell( $text_w - \PhpOffice\PhpWord\Shared\Converter::cmToTwip( 3.4 ) );
			$right = $table->addCell( \PhpOffice\PhpWord\Shared\Converter::cmToTwip( 3.4 ) );
			$right->addImage(
				$photo_path,
				array(
					'width'     => 88,
					'height'    => 88,
					'alignment' => \PhpOffice\PhpWord\SimpleType\Jc::END,
				)
			);
			$head = $left;
		}
		$head->addText( '' !== $p['full_name'] ? $p['full_name'] : 'Your Name', array( 'bold' => true, 'size' => 26, 'color' => $accent ), array( 'spaceAfter' => 40 ) );
		if ( '' !== $p['title'] ) {
			$head->addText( $p['title'], array( 'size' => $base + 3, 'color' => '374151' ), array( 'spaceAfter' => 80 ) );
		}
		$contact = array();
		foreach ( array( 'email', 'phone', 'address', 'website', 'linkedin' ) as $k ) {
			if ( '' !== $p[ $k ] ) {
				$contact[] = $p[ $k ];
			}
		}
		foreach ( array( 'dob' => 'Born ', 'nationality' => '' ) as $k => $prefix ) {
			if ( '' !== $p[ $k ] ) {
				$contact[] = $prefix . $p[ $k ];
			}
		}
		if ( $contact ) {
			$head->addText( implode( '   |   ', $contact ), array( 'size' => $base - 0.5, 'color' => $grey ), array( 'spaceAfter' => 60 ) );
		}

		$heading = function ( $title ) use ( $section, $accent, $base ) {
			$section->addText(
				strtoupper( $title ),
				array( 'bold' => true, 'size' => $base + 0.5, 'color' => $accent ),
				array(
					'spaceBefore'       => 260,
					'spaceAfter'        => 100,
					'borderBottomSize'  => 6,
					'borderBottomColor' => $accent,
					'keepNext'          => true,
				)
			);
		};
		$bullets = function ( $text ) use ( $section, $base ) {
			$lines = preg_split( '/\r\n|\r|\n/', trim( (string) $text ) );
			$lines = array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
			$mark  = '/^[-*\x{2022}\x{25CF}\x{25AA}\x{2013}]\s*/u';
			if ( ! $lines ) {
				return;
			}
			if ( 1 === count( $lines ) && ! preg_match( $mark, $lines[0] ) ) {
				$section->addText( $lines[0], array( 'size' => $base ), array( 'spaceAfter' => 40 ) );
				return;
			}
			foreach ( $lines as $l ) {
				$section->addListItem(
					preg_replace( $mark, '', $l ),
					0,
					array( 'size' => $base ),
					array( 'listType' => \PhpOffice\PhpWord\Style\ListItem::TYPE_BULLET_FILLED ),
					array( 'spaceAfter' => 20 )
				);
			}
		};
		$entry = function ( $title, $sub, $dates ) use ( $section, $base, $grey, $text_w ) {
			$run = $section->addTextRun(
				array(
					'spaceBefore' => 100,
					'keepNext'    => true,
					'tabs'        => array( new \PhpOffice\PhpWord\Style\Tab( 'right', $text_w ) ),
				)
			);
			$run->addText( $title, array( 'bold' => true, 'size' => $base + 0.5 ) );
			if ( '' !== $dates ) {
				$run->addText( "\t" . $dates, array( 'size' => $base - 0.5, 'color' => '6B7280' ) );
			}
			if ( '' !== $sub ) {
				$section->addText( $sub, array( 'size' => $base, 'color' => '4B5563', 'italic' => true ), array( 'spaceAfter' => 30, 'keepNext' => true ) );
			}
		};
		$range = function ( $s, $e, $open = false ) {
			$s = trim( $s );
			$e = trim( $e );
			if ( '' === $s && '' === $e ) {
				return '';
			}
			if ( '' === $e && $open ) {
				$e = 'Present';
			}
			if ( '' === $s ) {
				return $e;
			}
			return '' === $e ? $s : $s . ' – ' . $e;
		};

		if ( '' !== trim( $data['summary'] ) ) {
			$heading( 'Profile' );
			foreach ( preg_split( '/\r\n|\r|\n/', trim( $data['summary'] ) ) as $line ) {
				$section->addText( $line, array( 'size' => $base ), array( 'spaceAfter' => 40 ) );
			}
		}
		if ( $data['experience'] ) {
			$heading( 'Experience' );
			foreach ( $data['experience'] as $e ) {
				$entry( $e['role'], implode( ' · ', array_filter( array( $e['company'], $e['location'] ), 'strlen' ) ), $range( $e['start'], $e['end'], true ) );
				$bullets( $e['description'] );
			}
		}
		if ( $data['education'] ) {
			$heading( 'Education' );
			foreach ( $data['education'] as $e ) {
				$entry( $e['degree'], implode( ' · ', array_filter( array( $e['institution'], $e['location'] ), 'strlen' ) ), $range( $e['start'], $e['end'] ) );
				$bullets( $e['details'] );
			}
		}
		if ( $data['skills'] ) {
			$heading( 'Skills' );
			$section->addText( implode( '  •  ', $data['skills'] ), array( 'size' => $base ) );
		}
		if ( $data['languages'] ) {
			$heading( 'Languages' );
			$l = array();
			foreach ( $data['languages'] as $x ) {
				$l[] = $x['name'] . ( '' !== $x['level'] ? ' (' . $x['level'] . ')' : '' );
			}
			$section->addText( implode( '  •  ', $l ), array( 'size' => $base ) );
		}
		if ( $data['certifications'] ) {
			$heading( 'Certifications' );
			foreach ( $data['certifications'] as $c ) {
				$run = $section->addTextRun( array( 'spaceAfter' => 40 ) );
				$run->addText( $c['name'], array( 'bold' => true, 'size' => $base ) );
				$sub = implode( ' · ', array_filter( array( $c['issuer'], $c['year'] ), 'strlen' ) );
				if ( '' !== $sub ) {
					$run->addText( '  ' . $sub, array( 'size' => $base - 0.5, 'color' => $grey ) );
				}
			}
		}
		if ( '' !== trim( $data['references'] ) ) {
			$heading( 'References' );
			foreach ( preg_split( '/\r\n|\r|\n/', trim( $data['references'] ) ) as $line ) {
				$section->addText( $line, array( 'size' => $base ), array( 'spaceAfter' => 30 ) );
			}
		}

		$out    = SCB_Plugin::private_dir( 'tmp' ) . '/' . bin2hex( random_bytes( 8 ) ) . '.docx';
		$writer = \PhpOffice\PhpWord\IOFactory::createWriter( $word, 'Word2007' );
		$writer->save( $out );
		if ( '' !== $photo_path ) {
			wp_delete_file( $photo_path );
		}
		return $out;
	}
}
