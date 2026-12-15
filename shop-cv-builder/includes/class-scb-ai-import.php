<?php
/**
 * Read an old CV (photo, scan or PDF) with a vision model through OpenRouter and
 * return it in the plugin's CV structure. The uploaded file is only read from PHP's
 * temp folder and sent for extraction; it is never stored by this plugin.
 */

defined( 'ABSPATH' ) || exit;

class SCB_AI_Import {

	const ENDPOINT      = 'https://openrouter.ai/api/v1/chat/completions';
	const DEFAULT_MODEL = 'google/gemini-2.5-flash';
	const MAX_BYTES     = 10485760; // 10 MB.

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

	private static function prompt() {
		return <<<'TXT'
You read CVs/resumes (photos, scans or PDFs) and convert them to JSON. Reply with ONE JSON object and nothing else (no markdown, no commentary).

Schema (use exactly these keys; use "" or [] when something is missing):
{
  "personal": {"full_name":"","title":"","email":"","phone":"","address":"","website":"","linkedin":"","dob":"","nationality":""},
  "summary": "",
  "experience": [{"role":"","company":"","location":"","start":"","end":"","description":""}],
  "education": [{"degree":"","institution":"","location":"","start":"","end":"","details":""}],
  "skills": [""],
  "languages": [{"name":"","level":""}],
  "certifications": [{"name":"","issuer":"","year":""}],
  "references": ""
}

Rules:
- Copy facts exactly as written. NEVER invent or guess anything that is not in the document.
- "title" is the person's professional headline or the job they are seeking; leave "" if there is none.
- Dates: keep the document's own format (e.g. "Jan 2020", "2018"). Put "Present" in "end" for a current job.
- "description" and "details": one achievement or duty per line, separated by "\n", without bullet symbols.
- Education: "degree" is the qualification/exam (e.g. "B.Sc. in Computer Science", "SSC", "HSC"); "details" may hold the result/GPA/major.
- Skills: short items, one per array element.
- Keep the original language of the text. Do not translate.
- If the document is not a CV, return the same JSON with all fields empty.
TXT;
	}

	/**
	 * @param string $path Uploaded temp file.
	 * @return array|WP_Error Sanitised CV data (design keys are defaults).
	 */
	public static function extract( $path ) {
		$key = self::api_key();
		if ( '' === $key ) {
			return new WP_Error( 'scb_nokey', 'Add your OpenRouter API key under CV Builder → Settings first.' );
		}
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'scb_file', 'The uploaded file could not be read.' );
		}
		if ( filesize( $path ) > self::MAX_BYTES ) {
			return new WP_Error( 'scb_big', 'The file is too large (maximum 10 MB).' );
		}

		$kind = self::detect( $path );
		if ( ! $kind ) {
			return new WP_Error( 'scb_type', 'Please upload a PDF, JPG, PNG or WebP file.' );
		}

		if ( 'pdf' === $kind ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$uri  = 'data:application/pdf;base64,' . base64_encode( (string) file_get_contents( $path ) );
			$part = array(
				'type' => 'file',
				'file' => array(
					'filename'  => 'cv.pdf',
					'file_data' => $uri,
				),
			);
		} else {
			$part = array(
				'type'      => 'image_url',
				'image_url' => array( 'url' => self::image_data_uri( $path, $kind ) ),
			);
		}

		$body = array(
			'model'       => self::model(),
			'temperature' => 0,
			'max_tokens'  => 6000,
			'messages'    => array(
				array( 'role' => 'system', 'content' => self::prompt() ),
				array(
					'role'    => 'user',
					'content' => array(
						array( 'type' => 'text', 'text' => 'Convert this CV to the JSON structure.' ),
						$part,
					),
				),
			),
		);

		$res = wp_remote_post(
			apply_filters( 'scb_openrouter_endpoint', self::ENDPOINT ),
			array(
				'timeout' => 150,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
					'X-Title'       => 'Shop CV Builder',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'scb_http', 'Could not reach OpenRouter: ' . $res->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $json ) || isset( $json['error'] ) ) {
			return new WP_Error( 'scb_api', self::explain( $code, $json ) );
		}

		$content = isset( $json['choices'][0]['message']['content'] ) ? $json['choices'][0]['message']['content'] : '';
		if ( is_array( $content ) ) { // Some models return content parts.
			$content = implode( '', array_map( function ( $p ) {
				return isset( $p['text'] ) ? $p['text'] : '';
			}, $content ) );
		}
		$data = self::parse_json( (string) $content );
		if ( null === $data ) {
			return new WP_Error( 'scb_parse', 'The AI answer could not be understood. Try again, or choose a stronger model in Settings.' );
		}
		return SCB_Data::sanitize( $data );
	}

	/** @return string|false 'pdf', 'jpeg', 'png', 'webp' or false (checked on the file content, not the name). */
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
			return 'jpeg';
		}
		if ( 0 === strpos( $head, "\x89PNG" ) ) {
			return 'png';
		}
		if ( 'RIFF' === substr( $head, 0, 4 ) && 'WEBP' === substr( $head, 8, 4 ) ) {
			return 'webp';
		}
		return false;
	}

	/** Large photos are scaled down (long edge 2000px): cheaper and just as readable. */
	private static function image_data_uri( $path, $kind ) {
		$mime = 'image/' . $kind;
		if ( function_exists( 'imagecreatefromstring' ) ) {
			$size = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( $size && max( $size[0], $size[1] ) > 2000 && $size[0] * $size[1] < 60000000 ) {
				$img = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( $img ) {
					$scale = 2000 / max( $size[0], $size[1] );
					$small = imagescale( $img, (int) round( $size[0] * $scale ), (int) round( $size[1] * $scale ) );
					imagedestroy( $img );
					if ( $small ) {
						ob_start();
						imagejpeg( $small, null, 85 );
						$bin = ob_get_clean();
						imagedestroy( $small );
						return 'data:image/jpeg;base64,' . base64_encode( $bin );
					}
				}
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return 'data:' . $mime . ';base64,' . base64_encode( (string) file_get_contents( $path ) );
	}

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
