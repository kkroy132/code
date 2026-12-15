<?php
/** Classic: traditional single column, ruled headings. Looks best in the serif font. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Classic',
	'order'  => 2,
	'margin' => array( 14, 16, 14, 16 ),
	'css'    => function ( SCB_Renderer $v ) {
		return '.name{font-size:' . ( $v->base_pt + 14 ) . 'pt;font-weight:bold;color:#111827;line-height:1.1}' .
			'.job{font-size:' . ( $v->base_pt + 2 ) . 'pt;color:' . $v->accent . '}' .
			'.contact{color:#4b5563;font-size:' . ( $v->base_pt - 0.5 ) . 'pt}' .
			'.rule{border-bottom:2pt solid ' . $v->accent . ';font-size:1pt;line-height:1pt}' .
			'.hd{font-size:' . ( $v->base_pt + 0.5 ) . 'pt;font-weight:bold;letter-spacing:1.6pt;text-transform:uppercase;color:#111827;border-bottom:0.6pt solid #9ca3af;padding:15pt 0 3pt 0}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H       = array( 'SCB_Renderer', 'h' );
		$contact = array();
		foreach ( $v->contact() as $c ) {
			$contact[] = $c[1];
		}
		$head = '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$head .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 3, 0 );
		}
		if ( $contact ) {
			$head .= $v->blk( '<div class="contact">' . implode( ' &nbsp;|&nbsp; ', $contact ) . '</div>', 5, 0 );
		}
		$out  = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td>' . $head . '</td>';
		$out .= $v->photo_uri ? '<td style="width:30mm;text-align:right">' . $v->photo( 28 ) . '</td>' : '';
		$out .= '</tr></table>' . $v->blk( '<div class="rule">&nbsp;</div>', 8, 0 );

		if ( $v->has( 'summary' ) ) {
			$out .= $v->keep( $v->heading( 'Profile' ) . $v->blk( nl2br( call_user_func( $H, $v->d['summary'] ) ), 6, 0 ) );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $v->heading( 'Experience' ) . $v->blk( $v->experience_html(), 6, 0 );
		}
		if ( $v->has( 'education' ) ) {
			$out .= $v->keep( $v->heading( 'Education' ) . $v->blk( $v->education_html(), 6, 0 ) );
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $v->keep( $v->heading( 'Skills' ) . $v->blk( call_user_func( $H, implode( '  •  ', $v->d['skills'] ) ), 6, 0 ) );
		}
		if ( $v->has( 'languages' ) ) {
			$l = array();
			foreach ( $v->d['languages'] as $x ) {
				$l[] = call_user_func( $H, $x['name'] ) . ( '' !== $x['level'] ? ' (' . call_user_func( $H, $x['level'] ) . ')' : '' );
			}
			$out .= $v->keep( $v->heading( 'Languages' ) . $v->blk( implode( '  •  ', $l ), 6, 0 ) );
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $v->keep( $v->heading( 'Certifications' ) . $v->blk( $v->certifications_html(), 6, 0 ) );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $v->keep( $v->heading( 'References' ) . $v->blk( nl2br( call_user_func( $H, $v->d['references'] ) ), 6, 0 ) );
		}
		return $out;
	},
);
