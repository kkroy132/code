<?php
/**
 * Read an old CV (photos, scan, PDF or Word file) and return it in the plugin's CV structure.
 *
 * Cost and accuracy measures:
 *  - Text PDFs and Word files are read locally and only their text is sent (cheap, exact).
 *  - Photos are straightened, resized and contrast-fixed first.
 *  - If the answer looks broken (no name, invalid email, nothing found) the next attempt is
 *    made: vision instead of text, then the optional stronger backup model.
 *  - Identical files are answered from a 3-day cache, at no cost.
 *  - Every paid call is logged (tokens / cost) without any CV content.
 *
 * Uploaded files are only read from PHP's temp folder; they are never stored by this plugin.
 */

defined( 'ABSPATH' ) || exit;

class SCB_AI_Import {

	const ENDPOINT        = 'https://openrouter.ai/api/v1/chat/completions';
	const DEFAULT_MODEL   = 'google/gemini-2.5-flash';
	const MAX_BYTES       = 10485760; // 10 MB per file.
	const MAX_TOTAL       = 26214400; // 25 MB for all files.
	const MAX_IMAGES      = 6;
	const PROMPT_VERSION  = 3;
	const CACHE_SECONDS   = 259200; // 3 days.
	const MIN_LOCAL_TEXT  = 250;

	/* ---------- settings ---------- */

	public static function api_key() {
		if ( defined( 'SCB_OPENROUTER_KEY' ) && SCB_OPENROUTER_KEY ) {
			return (string) SCB_OPENROUTER_KEY;
		}
		return trim( (string) get_option( 'scb_openrouter_key', '' ) );
	}

	public static function model() {
		$m = trim( (string) get_option( 'scb_openrouter_model', '' ) );
		return '' !== $m ? $m : self::DEFAULT_MODEL;
	}

	public static function fallback_model() {
		$m = trim( (string) get_option( 'scb_openrouter_fallback_model', '' ) );
		return ( '' !== $m && $m !== self::model() ) ? $m : '';
	}

	public static function local_text_enabled() {
		return (bool) get_option( 'scb_local_text', 1 );
	}

	/* ---------- prompt ---------- */

	private static function prompt( $mode ) {
		$p = <<<'TXT'
You read CVs/resumes and convert them to JSON. Reply with ONE JSON object and nothing else (no markdown, no commentary).

Schema (use exactly these keys; use "" or [] when something is missing):
{
  "personal": {"full_name":"","title":"","email":"","phone":"","address":"","website":"","linkedin":"","dob":"","nationality":""},
  "summary": "",
  "experience": [{"role":"","company":"","location":"","start":"","end":"","description":""}],
  "education": [{"degree":"","institution":"","location":"","start":"","end":"","details":""}],
  "skills": [""],
  "languages": [{"name":"","level":""}],
  "certifications": [{"name":"","issuer":"","year":""}],
  "references": "",
  "uncertain": [],
  "photo_box": null
}

Rules:
- Copy facts exactly as written. NEVER invent or guess anything that is not in the document.
- "title" is the person's professional headline or the job they are seeking; leave "" if there is none.
- Dates: keep the document's own format (e.g. "Jan 2020", "2018"). Put "Present" in "end" for a current job.
- "description" and "details": one achievement or duty per line, separated by "\n", without bullet symbols.
- Education: "degree" is the qualification/exam (e.g. "B.Sc. in Computer Science", "SSC", "HSC"); "details" may hold the result/GPA/major.
- Skills: short items, one per array element.
- Keep the original language of the text. Do not translate.
- "uncertain": list every field you could NOT read with confidence (blurry, cut off, ambiguous, or you had to guess a digit/letter), as paths: "personal.phone", "personal.email", "summary", "experience[0].start", "education[1].degree", "skills[2]". Use an empty list if you are sure of everything.
- If the document is not a CV, return the same JSON with all fields empty.
TXT;
		if ( 'images' === $mode ) {
			$p .= "\n- \"photo_box\": if a portrait photo of the person appears in the images, give its bounding box as fractions (0 to 1) of that image's width and height: {\"image\":1,\"x\":0.72,\"y\":0.04,\"w\":0.2,\"h\":0.17} (image = 1-based number of the image, x/y = top-left corner). Otherwise null. Do not box logos, icons or signatures.";
		} else {
			$p .= "\n- \"photo_box\" must be null.";
		}
		return $p;
	}

	/* ---------- public entry ---------- */

	/**
	 * @param array $files List of array( 'path' => temp file, 'name' => original name ).
	 * @return array|WP_Error { data, uncertain[], photo, source_text, meta{} }
	 */
	public static function import( array $files ) {
		if ( '' === self::api_key() ) {
			return new WP_Error( 'scb_nokey', 'Add your OpenRouter API key under CV Builder → Settings first.' );
		}
		$src = self::load_sources( $files );
		if ( is_wp_error( $src ) ) {
			return $src;
		}

		$result = self::run( $src );
		self::free( $src );
		return $result;
	}

	/* ---------- reading the uploaded files ---------- */

	private static function detect( $path ) {
		$f    = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$head = $f ? fread( $f, 12 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( $f ) {
			fclose( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( 0 === strpos( $head, '%PDF' ) ) {
			return 'pdf';
		}
		if ( 0 === strpos( $head, "\xFF\xD8\xFF" ) ) {
			return 'image';
		}
		if ( 0 === strpos( $head, "\x89PNG" ) ) {
			return 'image';
		}
		if ( 'RIFF' === substr( $head, 0, 4 ) && 'WEBP' === substr( $head, 8, 4 ) ) {
			return 'image';
		}
		if ( 0 === strpos( $head, "PK\x03\x04" ) && class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true === $z->open( $path ) ) {
				$ok = false !== $z->locateName( 'word/document.xml' );
				$z->close();
				return $ok ? 'docx' : false;
			}
		}
		return false;
	}

	private static function load_sources( array $files ) {
		if ( ! $files ) {
			return new WP_Error( 'scb_file', 'No file was uploaded.' );
		}
		$total = 0;
		$kinds = array();
		foreach ( $files as $i => $f ) {
			if ( empty( $f['path'] ) || ! is_readable( $f['path'] ) ) {
				return new WP_Error( 'scb_file', 'An uploaded file could not be read.' );
			}
			$size = filesize( $f['path'] );
			if ( $size > self::MAX_BYTES ) {
				return new WP_Error( 'scb_big', 'A file is too large (maximum 10 MB each).' );
			}
			$total += $size;
			$kind   = self::detect( $f['path'] );
			if ( ! $kind ) {
				return new WP_Error( 'scb_type', 'Please upload photos (JPG, PNG, WebP), a PDF or a Word (.docx) file.' );
			}
			$kinds[ $i ] = $kind;
		}
		if ( $total > self::MAX_TOTAL ) {
			return new WP_Error( 'scb_big', 'The files are too large together (maximum 25 MB).' );
		}
		$unique = array_unique( $kinds );
		if ( count( $files ) > 1 && ( count( $unique ) > 1 || 'image' !== $unique[0] ) ) {
			return new WP_Error( 'scb_mix', 'Choose either several photos of the pages, or one PDF / Word file.' );
		}
		if ( count( $files ) > self::MAX_IMAGES ) {
			return new WP_Error( 'scb_many', 'Please upload at most ' . self::MAX_IMAGES . ' photos at a time.' );
		}

		$hash = '';
		foreach ( $files as $f ) {
			$hash .= sha1_file( $f['path'] );
		}
		$hash = sha1( $hash );

		$kind = reset( $kinds );
		$src  = array( 'kind' => $kind, 'hash' => $hash, 'files' => $files );

		if ( 'image' === $kind ) {
			$src['images'] = array();
			$src['ocr']    = array();
			foreach ( $files as $f ) {
				$im = SCB_Image::load( $f['path'] );
				if ( ! $im ) {
					self::free( $src );
					return new WP_Error( 'scb_read', 'Could not read one of the images.' );
				}
				$src['images'][] = $im;
				$src['ocr'][]    = SCB_Image::for_ocr( $im );
			}
			return $src;
		}

		if ( SCB_Plugin::vendor_ok() ) {
			require_once SCB_DIR . 'vendor/autoload.php';
		}

		if ( 'pdf' === $kind ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$src['bytes'] = (string) file_get_contents( $files[0]['path'] );
			$src['text']  = '';
			$src['photo'] = null;
			if ( self::local_text_enabled() && strlen( $src['bytes'] ) <= 6291456 ) {
				list( $src['text'], $src['photo'] ) = self::pdf_local( $src['bytes'] );
			}
			return $src;
		}

		// docx.
		list( $text, $photo ) = self::docx_local( $files[0]['path'] );
		if ( strlen( trim( $text ) ) < 30 ) {
			return new WP_Error( 'scb_empty', 'No readable text was found in this Word file.' );
		}
		$src['text']  = $text;
		$src['photo'] = $photo;
		return $src;
	}

	private static function free( array &$src ) {
		if ( ! empty( $src['images'] ) ) {
			foreach ( $src['images'] as $im ) {
				imagedestroy( $im );
			}
			$src['images'] = array();
		}
	}

	/** Text (and, if present, an embedded JPEG portrait) from a PDF, without any network call. */
	private static function pdf_local( $bytes ) {
		if ( ! class_exists( '\Smalot\PdfParser\Parser' ) ) {
			return array( '', null );
		}
		try {
			$parser = new \Smalot\PdfParser\Parser();
			$pdf    = $parser->parseContent( $bytes );
			$text   = trim( (string) $pdf->getText() );
		} catch ( \Throwable $e ) {
			return array( '', null );
		}
		if ( ! self::text_is_usable( $text ) ) {
			$text = '';
		}
		$photo = null;
		try {
			foreach ( $pdf->getObjects() as $o ) {
				$d = $o->getHeader()->getDetails();
				if ( ! isset( $d['Subtype'] ) || 'Image' !== $d['Subtype'] ) {
					continue;
				}
				$filter = isset( $d['Filter'] ) ? $d['Filter'] : '';
				$filter = is_array( $filter ) ? implode( ',', $filter ) : (string) $filter;
				if ( false === strpos( $filter, 'DCTDecode' ) ) {
					continue; // Only JPEG streams can be used as they are.
				}
				$jpeg = (string) $o->getContent();
				$info = strlen( $jpeg ) > 2000 ? @getimagesizefromstring( $jpeg ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( $info && $info[0] >= 150 && $info[1] >= 150 && $info[0] / $info[1] >= 0.6 && $info[0] / $info[1] <= 1.5 ) {
					$photo = $jpeg;
					break;
				}
			}
		} catch ( \Throwable $e ) {
			$photo = null;
		}
		return array( $text, $photo );
	}

	/** Enough characters, and mostly normal letters (broken font encodings give gibberish). */
	private static function text_is_usable( $text ) {
		$len = strlen( $text );
		if ( $len < self::MIN_LOCAL_TEXT ) {
			return false;
		}
		$ok = preg_match_all( '/[\p{L}\p{N}\s@.,:;\-+()\/&|•]/u', $text );
		return $ok / max( 1, mb_strlen( $text ) ) > 0.85;
	}

	private static function docx_local( $path ) {
		$z = new ZipArchive();
		if ( true !== $z->open( $path ) ) {
			return array( '', null );
		}
		$text  = '';
		$photo = null;
		$st    = $z->statName( 'word/document.xml' );
		if ( $st && $st['size'] < 8388608 ) {
			$xml  = (string) $z->getFromName( 'word/document.xml' );
			$xml  = preg_replace( '#</w:p>|<w:br[^>]*/>#', "\n", $xml );
			$xml  = preg_replace( '#</w:tc>#', ' | ', $xml );
			$xml  = preg_replace( '#<w:tab/>#', "\t", $xml );
			$text = html_entity_decode( wp_strip_all_tags( $xml ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
			$text = trim( preg_replace( "/[ \t]+\n|\n{3,}/", "\n\n", $text ) );
		}
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$name = $z->getNameIndex( $i );
			if ( ! preg_match( '#^word/media/[^/]+\.(jpe?g|png)$#i', $name ) ) {
				continue;
			}
			$s = $z->statIndex( $i );
			if ( ! $s || $s['size'] > 5242880 || $s['size'] < 2000 ) {
				continue;
			}
			$bin  = (string) $z->getFromIndex( $i );
			$info = @getimagesizefromstring( $bin ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $info && $info[0] >= 150 && $info[1] >= 150 && $info[0] / $info[1] >= 0.6 && $info[0] / $info[1] <= 1.5 ) {
				$photo = $bin;
				break;
			}
		}
		$z->close();
		return array( $text, $photo );
	}

	/* ---------- attempts ---------- */

	private static function run( array $src ) {
		$primary  = self::model();
		$fallback = self::fallback_model();

		$plan = array();
		if ( 'image' === $src['kind'] ) {
			$plan[] = array( 'images', $primary );
			$last   = 'images';
		} elseif ( 'docx' === $src['kind'] ) {
			$plan[] = array( 'text', $primary );
			$last   = 'text';
		} else { // pdf.
			if ( '' !== $src['text'] ) {
				$plan[] = array( 'text', $primary );
			}
			$plan[] = array( 'file', $primary );
			$last   = 'file';
		}
		if ( '' !== $fallback ) {
			$plan[] = array( $last, $fallback );
		}

		// A finished, good result for this exact file and these settings costs nothing to repeat.
		$rkey   = 'scb_ai_r' . md5( $src['hash'] . '|' . $primary . '|' . $fallback . '|' . self::PROMPT_VERSION );
		$stored = get_transient( $rkey );
		if ( is_array( $stored ) && isset( $stored['raw'], $stored['mode'], $stored['model'] ) ) {
			SCB_AI_Log::add( array( 'model' => $stored['model'], 'mode' => $stored['mode'], 'cached' => true ) );
			return self::finish( $src, array( 'raw' => $stored['raw'], 'mode' => $stored['mode'], 'model' => $stored['model'], 'cached' => true ), 0, 0.0, true, 0, 1 );
		}

		$best     = null;
		$best_n   = 99;
		$last_err = null;
		$tries    = 0;
		$cost     = 0.0;
		$cost_ok  = true;
		$tokens   = 0;

		foreach ( $plan as $step ) {
			list( $mode, $model ) = $step;
			$tries++;
			$a = self::attempt( $mode, $model, $src );
			if ( is_wp_error( $a ) ) {
				$last_err = $a;
				if ( in_array( $a->get_error_code(), array( 'scb_nokey', 'scb_http' ), true ) ) {
					break; // A different model will not help.
				}
				continue;
			}
			if ( null === $a['cost'] ) {
				$cost_ok = false;
			} else {
				$cost += $a['cost'];
			}
			$tokens += $a['tokens'];
			$crit    = count( self::critical_issues( SCB_Data::sanitize( $a['raw'] ) ) );
			if ( $crit < $best_n ) {
				$best   = array( 'raw' => $a['raw'], 'mode' => $mode, 'model' => $model, 'cached' => $a['cached'] );
				$best_n = $crit;
			}
			if ( 0 === $crit ) {
				break;
			}
		}

		if ( null === $best ) {
			return $last_err ? $last_err : new WP_Error( 'scb_parse', 'The AI answer could not be understood. Try again.' );
		}

		if ( 0 === $best_n ) {
			set_transient( $rkey, array( 'raw' => $best['raw'], 'mode' => $best['mode'], 'model' => $best['model'] ), self::CACHE_SECONDS );
		}
		return self::finish( $src, $best, $best_n, $cost, $cost_ok, $tokens, $tries );
	}

	private static function finish( array $src, array $best, $best_n, $cost, $cost_ok, $tokens, $tries ) {
		$raw       = $best['raw'];
		$uncertain = self::clean_uncertain( isset( $raw['uncertain'] ) ? $raw['uncertain'] : array() );
		$box       = isset( $raw['photo_box'] ) ? $raw['photo_box'] : null;
		$data      = SCB_Data::sanitize( $raw );

		return array(
			'data'        => $data,
			'uncertain'   => $uncertain,
			'photo'       => self::pick_photo( $src, $best['mode'], $box ),
			'source_text' => isset( $src['text'] ) ? mb_substr( $src['text'], 0, 8000 ) : '',
			'meta'        => array(
				'model'    => $best['model'],
				'mode'     => $best['mode'],
				'cached'   => ! empty( $best['cached'] ) && 1 === $tries,
				'attempts' => $tries,
				'critical' => $best_n,
				'cost'     => $cost_ok ? round( $cost, 6 ) : null,
				'tokens'   => $tokens,
			),
		);
	}

	/**
	 * One model call (or a cache hit).
	 *
	 * @return array|WP_Error { raw, cost, tokens, cached }
	 */
	private static function attempt( $mode, $model, array $src ) {
		$ckey   = 'scb_ai_' . md5( $src['hash'] . '|' . $mode . '|' . $model . '|' . self::PROMPT_VERSION );
		$cached = get_transient( $ckey );
		if ( is_array( $cached ) ) {
			SCB_AI_Log::add( array( 'model' => $model, 'mode' => $mode, 'cached' => true ) );
			return array( 'raw' => $cached, 'cost' => 0.0, 'tokens' => 0, 'cached' => true );
		}

		$res = self::call( $model, $mode, self::content( $mode, $src ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw = self::parse_json( $res['content'] );
		if ( null === $raw ) {
			SCB_AI_Log::add(
				array(
					'model'             => $model,
					'mode'              => $mode,
					'ok'                => false,
					'note'              => 'unreadable answer',
					'prompt_tokens'     => $res['prompt_tokens'],
					'completion_tokens' => $res['completion_tokens'],
					'cost'              => $res['cost'],
				)
			);
			return new WP_Error( 'scb_parse', 'The AI answer could not be understood. Try again, or choose a stronger model in Settings.' );
		}
		if ( ! self::critical_issues( SCB_Data::sanitize( $raw ) ) ) {
			set_transient( $ckey, $raw, self::CACHE_SECONDS );
		}
		return array(
			'raw'    => $raw,
			'cost'   => $res['cost'],
			'tokens' => $res['prompt_tokens'] + $res['completion_tokens'],
			'cached' => false,
		);
	}

	private static function content( $mode, array $src ) {
		$parts = array();
		if ( 'text' === $mode ) {
			$text    = mb_substr( $src['text'], 0, 24000 );
			$parts[] = array( 'type' => 'text', 'text' => "Convert this CV to the JSON structure. The text below was extracted automatically, so the layout may be scrambled (columns can be interleaved):\n\n" . $text );
			return $parts;
		}
		$parts[] = array( 'type' => 'text', 'text' => 'images' === $mode && count( $src['ocr'] ) > 1 ? 'Convert this CV to the JSON structure. The CV is split over ' . count( $src['ocr'] ) . ' images (pages) in order.' : 'Convert this CV to the JSON structure.' );
		if ( 'images' === $mode ) {
			foreach ( $src['ocr'] as $jpeg ) {
				$parts[] = array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:image/jpeg;base64,' . base64_encode( $jpeg ) ) );
			}
		} else { // file.
			$parts[] = array(
				'type' => 'file',
				'file' => array(
					'filename'  => 'cv.pdf',
					'file_data' => 'data:application/pdf;base64,' . base64_encode( $src['bytes'] ),
				),
			);
		}
		return $parts;
	}

	private static function call( $model, $mode, array $content ) {
		$body = array(
			'model'       => $model,
			'temperature' => 0,
			'max_tokens'  => 6000,
			'usage'       => array( 'include' => true ),
			'messages'    => array(
				array( 'role' => 'system', 'content' => self::prompt( $mode ) ),
				array( 'role' => 'user', 'content' => $content ),
			),
		);

		$res = wp_remote_post(
			apply_filters( 'scb_openrouter_endpoint', self::ENDPOINT ),
			array(
				'timeout' => 150,
				'headers' => array(
					'Authorization' => 'Bearer ' . self::api_key(),
					'Content-Type'  => 'application/json',
					'X-Title'       => 'Shop CV Builder',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			SCB_AI_Log::add( array( 'model' => $model, 'mode' => $mode, 'ok' => false, 'note' => 'network' ) );
			return new WP_Error( 'scb_http', 'Could not reach OpenRouter: ' . $res->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $json ) || isset( $json['error'] ) ) {
			SCB_AI_Log::add( array( 'model' => $model, 'mode' => $mode, 'ok' => false, 'note' => 'HTTP ' . $code ) );
			return new WP_Error( 'scb_api', self::explain( $code, $json ) );
		}

		$content_out = isset( $json['choices'][0]['message']['content'] ) ? $json['choices'][0]['message']['content'] : '';
		if ( is_array( $content_out ) ) { // Some models return content parts.
			$content_out = implode(
				'',
				array_map(
					function ( $p ) {
						return isset( $p['text'] ) ? $p['text'] : '';
					},
					$content_out
				)
			);
		}
		$u    = isset( $json['usage'] ) && is_array( $json['usage'] ) ? $json['usage'] : array();
		$cost = isset( $u['cost'] ) && is_numeric( $u['cost'] ) ? (float) $u['cost'] : null;
		$pt   = isset( $u['prompt_tokens'] ) ? (int) $u['prompt_tokens'] : 0;
		$ct   = isset( $u['completion_tokens'] ) ? (int) $u['completion_tokens'] : 0;
		SCB_AI_Log::add( array( 'model' => $model, 'mode' => $mode, 'prompt_tokens' => $pt, 'completion_tokens' => $ct, 'cost' => $cost ) );

		return array(
			'content'           => (string) $content_out,
			'prompt_tokens'     => $pt,
			'completion_tokens' => $ct,
			'cost'              => $cost,
		);
	}

	/* ---------- checking the answer ---------- */

	/** Problems serious enough to try again with another method / model. */
	public static function critical_issues( array $d ) {
		$out = array();
		if ( '' === trim( $d['personal']['full_name'] ) ) {
			$out[] = 'no_name';
		}
		if ( '' !== $d['personal']['email'] && ! is_email( $d['personal']['email'] ) ) {
			$out[] = 'bad_email';
		}
		if ( ! $d['experience'] && ! $d['education'] && ! $d['skills'] && '' === trim( $d['summary'] ) ) {
			$out[] = 'empty';
		}
		return $out;
	}

	/** Keep only well-formed field paths the editor understands. */
	private static function clean_uncertain( $list ) {
		$out = array();
		if ( ! is_array( $list ) ) {
			return $out;
		}
		$re = '/^(personal\.[a-z_]{2,12}|summary|references|(experience|education|languages|certifications)\[\d{1,2}\]\.[a-z_]{2,12}|skills\[\d{1,2}\])$/';
		foreach ( $list as $p ) {
			if ( is_string( $p ) && preg_match( $re, $p ) && count( $out ) < 40 ) {
				$out[] = $p;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/* ---------- the person's photo ---------- */

	/** @return string Stored photo file name, or ''. */
	private static function pick_photo( array $src, $mode, $box ) {
		$tmp   = null;
		$made  = false;
		if ( 'image' === $src['kind'] && is_array( $box ) ) {
			$idx = isset( $box['image'] ) ? max( 1, (int) $box['image'] ) - 1 : 0;
			if ( isset( $src['images'][ $idx ] ) ) {
				$tmp  = SCB_Image::crop_box( $src['images'][ $idx ], $box );
				$made = (bool) $tmp;
			}
		} elseif ( ! empty( $src['photo'] ) ) {
			$tmp = SCB_Plugin::private_dir( 'tmp' ) . '/' . bin2hex( random_bytes( 8 ) ) . '.img';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $tmp, $src['photo'] );
			$made = true;
		}
		if ( ! $tmp ) {
			return '';
		}
		$name = SCB_Photo::store( $tmp );
		if ( $made ) {
			wp_delete_file( $tmp );
		}
		return is_wp_error( $name ) ? '' : $name;
	}

	/* ---------- JSON helpers ---------- */

	/** Models sometimes wrap JSON in ``` fences or add a sentence around it. */
	public static function parse_json( $text ) {
		$text = trim( $text );
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $text );
		$data = json_decode( $text, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		$a = strpos( $text, '{' );
		$b = strrpos( $text, '}' );
		if ( false !== $a && false !== $b && $b > $a ) {
			$data = json_decode( substr( $text, $a, $b - $a + 1 ), true );
			if ( is_array( $data ) ) {
				return $data;
			}
		}
		return null;
	}

	private static function explain( $code, $json ) {
		$msg = '';
		if ( is_array( $json ) && isset( $json['error']['message'] ) && is_string( $json['error']['message'] ) ) {
			$msg = $json['error']['message'];
		}
		switch ( $code ) {
			case 401:
				return 'OpenRouter rejected the API key. Check it under CV Builder → Settings.';
			case 402:
				return 'Your OpenRouter credit has run out. Top up your OpenRouter account and try again.';
			case 404:
				return 'This model is not available or does not accept images/PDF. Pick another model in Settings.' . ( $msg ? ' (' . $msg . ')' : '' );
			case 429:
				return 'OpenRouter is rate-limiting requests. Wait a minute and try again.';
		}
		return 'OpenRouter returned an error' . ( $code ? ' (' . $code . ')' : '' ) . ( $msg ? ': ' . $msg : '.' );
	}
}
