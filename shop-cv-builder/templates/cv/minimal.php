<?php
/** Minimal: airy layout, section titles in a left column. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Minimal',
	'order'  => 3,
	'margin' => array( 16, 16, 14, 16 ),
	'css'    => function ( SCB_Renderer $v ) {
		return '.name{font-size:' . ( $v->base_pt + 19 ) . 'pt;font-weight:bold;color:#111827;line-height:1.05}' .
			'.job{font-size:' . ( $v->base_pt + 3 ) . 'pt;color:' . $v->accent . '}' .
			'.contact{color:#4b5563;font-size:' . ( $v->base_pt - 0.5 ) . 'pt}' .
			'.sech{width:24%;padding:11pt 8pt 4pt 0;border-top:0.6pt solid #d1d5db;font-size:' . ( $v->base_pt - 1 ) . 'pt;letter-spacing:1.4pt;text-transform:uppercase;font-weight:bold;color:' . $v->accent . '}' .
			'.secc{padding:10pt 0 2pt 0;border-top:0.6pt solid #d1d5db}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H   = array( 'SCB_Renderer', 'h' );
		$row = function ( $title, $html ) {
			return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="sech">' . $title . '</td><td class="secc">' . $html . '</td></tr></table>';
		};
		$contact = array();
		foreach ( $v->contact() as $c ) {
			$contact[] = $c[1];
		}
		$head = '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$head .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 4, 0 );
		}
		if ( $contact ) {
			$head .= $v->blk( '<div class="contact">' . implode( ' &nbsp;&bull;&nbsp; ', $contact ) . '</div>', 7, 0 );
		}
		$out  = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td>' . $head . '</td>';
		$out .= $v->photo_uri ? '<td style="width:30mm;text-align:right">' . $v->photo( 27 ) . '</td>' : '';
		$out .= '</tr></table>' . $v->blk( '&nbsp;', 0, 4 );

		if ( $v->has( 'summary' ) ) {
			$out .= $row( 'Profile', nl2br( call_user_func( $H, $v->d['summary'] ) ) . '<br>' );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $row( 'Experience', $v->experience_html() );
		}
		if ( $v->has( 'education' ) ) {
			$out .= $row( 'Education', $v->education_html() );
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $row( 'Skills', $v->skill_tags() );
		}
		if ( $v->has( 'languages' ) ) {
			$out .= $row( 'Languages', $v->languages_html() );
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $row( 'Certificates', $v->certifications_html() );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $row( 'References', nl2br( call_user_func( $H, $v->d['references'] ) ) );
		}
		return $out;
	},
);
