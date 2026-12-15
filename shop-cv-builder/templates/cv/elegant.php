<?php
/** Elegant: centred header, ruled section titles. Pairs well with the serif font. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Elegant',
	'order'  => 8,
	'margin' => array( 15, 18, 14, 18 ),
	'css'    => function ( SCB_Renderer $v ) {
		return '.name{font-size:' . ( $v->base_pt + 15 ) . 'pt;letter-spacing:4pt;text-transform:uppercase;color:#1f2937;text-align:center;line-height:1.2}' .
			'.job{font-size:' . ( $v->base_pt + 1 ) . 'pt;font-style:italic;color:' . $v->accent . ';text-align:center}' .
			'.contact{color:#4b5563;font-size:' . ( $v->base_pt - 0.5 ) . 'pt;text-align:center}' .
			'.rule{border-top:0.6pt solid ' . $v->accent . ';border-bottom:0.6pt solid ' . $v->accent . ';font-size:1pt;line-height:1pt}' .
			'.hd{font-size:' . $v->base_pt . 'pt;font-weight:bold;letter-spacing:3pt;text-transform:uppercase;color:' . $v->accent . ';text-align:center;padding:14pt 0 4pt 0;border-bottom:0.5pt solid #d1d5db}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H   = array( 'SCB_Renderer', 'h' );
		$con = array();
		foreach ( $v->contact() as $c ) {
			$con[] = $c[1];
		}
		$out = '';
		if ( $v->photo_uri ) {
			$out .= '<div style="text-align:center">' . $v->photo( 27 ) . '</div>' . $v->blk( '&nbsp;', 0, 0 );
		}
		$out .= '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$out .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 3, 0 );
		}
		if ( $con ) {
			$out .= $v->blk( '<div class="contact">' . implode( ' &nbsp;&bull;&nbsp; ', $con ) . '</div>', 6, 0 );
		}
		$out .= $v->blk( '<div class="rule">&nbsp;</div>', 8, 0 );

		$S = function ( $title, $html ) use ( $v ) {
			$h = $v->heading( $title ) . $v->blk( $html, 7, 0 );
			return 'Experience' === $title ? $h : $v->keep( $h );
		};
		if ( $v->has( 'summary' ) ) {
			$out .= $S( 'Profile', '<div style="text-align:center">' . nl2br( call_user_func( $H, $v->d['summary'] ) ) . '</div>' );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $S( 'Experience', $v->experience_html() );
		}
		if ( $v->has( 'education' ) ) {
			$out .= $S( 'Education', $v->education_html() );
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $S( 'Skills', '<div style="text-align:center">' . call_user_func( $H, implode( '   •   ', $v->d['skills'] ) ) . '</div>' );
		}
		if ( $v->has( 'languages' ) ) {
			$l = array();
			foreach ( $v->d['languages'] as $x ) {
				$l[] = call_user_func( $H, $x['name'] ) . ( '' !== $x['level'] ? ' (' . call_user_func( $H, $x['level'] ) . ')' : '' );
			}
			$out .= $S( 'Languages', '<div style="text-align:center">' . implode( '   •   ', $l ) . '</div>' );
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $S( 'Certifications', $v->certifications_html() );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $S( 'References', '<div style="text-align:center">' . nl2br( call_user_func( $H, $v->d['references'] ) ) . '</div>' );
		}
		return $out;
	},
);
