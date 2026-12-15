<?php
/** Bold: full-width colour header, two columns below. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Bold',
	'order'  => 4,
	'margin' => array( 10, 10, 10, 10 ),
	'css'    => function ( SCB_Renderer $v ) {
		$tone = '#ffffff' === $v->on_accent ? '#ffffff' : '#000000';
		$soft = SCB_Renderer::mix( $v->accent, $tone, 0.75 );
		return '.band{background-color:' . $v->accent . ';color:' . $v->on_accent . ';padding:9mm 9mm}' .
			'.name{font-size:' . ( $v->base_pt + 18 ) . 'pt;font-weight:bold;line-height:1.1;color:' . $v->on_accent . '}' .
			'.job{font-size:' . ( $v->base_pt + 2 ) . 'pt;letter-spacing:1.5pt;text-transform:uppercase;color:' . $soft . '}' .
			'.bc{color:' . $soft . ';font-size:' . ( $v->base_pt - 0.5 ) . 'pt}' .
			'.colmain{padding:4mm 6mm 0 2mm}.colside{padding:4mm 2mm 0 6mm;border-left:0.6pt solid ' . $v->accent_light . '}' .
			'.hd{font-size:' . $v->base_pt . 'pt;font-weight:bold;letter-spacing:1.4pt;text-transform:uppercase;color:' . $v->accent . ';padding:13pt 0 3pt 0;border-bottom:1.4pt solid ' . $v->accent . '}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H       = array( 'SCB_Renderer', 'h' );
		$contact = array();
		foreach ( $v->contact() as $c ) {
			$contact[] = $c[1];
		}
		$head = '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$head .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 4, 0 );
		}
		if ( $contact ) {
			$head .= $v->blk( '<div class="bc">' . implode( ' &nbsp;&bull;&nbsp; ', $contact ) . '</div>', 8, 0 );
		}
		$out  = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="band"><table width="100%" cellpadding="0" cellspacing="0"><tr><td>' . $head . '</td>';
		$out .= $v->photo_uri ? '<td style="width:32mm;text-align:right">' . $v->photo( 30 ) . '</td>' : '';
		$out .= '</tr></table></td></tr></table>';

		$main = '';
		if ( $v->has( 'summary' ) ) {
			$main .= $v->heading( 'Profile' ) . $v->blk( nl2br( call_user_func( $H, $v->d['summary'] ) ), 5, 0 );
		}
		if ( $v->has( 'experience' ) ) {
			$main .= $v->heading( 'Experience' ) . $v->blk( $v->experience_html(), 6, 0 );
		}
		if ( $v->has( 'education' ) ) {
			$main .= $v->heading( 'Education' ) . $v->blk( $v->education_html(), 6, 0 );
		}
		$side = '';
		if ( $v->has( 'skills' ) ) {
			$side .= $v->heading( 'Skills' ) . $v->blk( $v->skill_tags(), 5, 0 );
		}
		if ( $v->has( 'languages' ) ) {
			$side .= $v->heading( 'Languages' ) . $v->blk( $v->languages_html(), 6, 0 );
		}
		if ( $v->has( 'certifications' ) ) {
			$side .= $v->heading( 'Certificates' ) . $v->blk( $v->certifications_html(), 6, 0 );
		}
		if ( $v->has( 'references' ) ) {
			$side .= $v->heading( 'References' ) . $v->blk( nl2br( call_user_func( $H, $v->d['references'] ) ), 5, 0 );
		}
		return $out . '<table width="100%" cellpadding="0" cellspacing="0"><tr><td width="64%" class="colmain">' . $main . '</td><td class="colside">' . $side . '</td></tr></table>';
	},
);
