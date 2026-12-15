<?php
/** Glossy 3D: glass-style header, raised buttons and bevelled cards. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'      => 'Glossy 3D',
	'order'      => 5,
	'margin'     => array( 10, 11, 10, 11 ),
	'photo_ring' => function () {
		return '#ffffff';
	},
	'css'        => function ( SCB_Renderer $v ) {
		$a   = $v->accent;
		$mx  = array( 'SCB_Renderer', 'mix' );
		$w   = '#ffffff';
		$k   = '#000000';
		$sheen = $v->vgrad( call_user_func( $mx, $a, $w, 0.42 ) . ' 0%,' . call_user_func( $mx, $a, $w, 0.14 ) . ' 49%,' . call_user_func( $mx, $a, $k, 0.1 ) . ' 51%,' . call_user_func( $mx, $a, $k, 0.42 ) . ' 100%' );
		$bar   = $v->vgrad( call_user_func( $mx, $a, $w, 0.3 ) . ' 0%,' . call_user_func( $mx, $a, $w, 0.05 ) . ' 49%,' . call_user_func( $mx, $a, $k, 0.08 ) . ' 51%,' . call_user_func( $mx, $a, $k, 0.3 ) . ' 100%' );
		$card  = $v->vgrad( '#ffffff 0%,' . call_user_func( $mx, $a, $w, 0.93 ) . ' 100%' );
		$chip  = $v->vgrad( call_user_func( $mx, $a, $w, 0.25 ) . ' 0%,' . call_user_func( $mx, $a, $w, 0.02 ) . ' 48%,' . call_user_func( $mx, $a, $k, 0.1 ) . ' 52%,' . call_user_func( $mx, $a, $k, 0.28 ) . ' 100%' );
		$edge  = call_user_func( $mx, $a, $k, 0.5 );
		$hi    = call_user_func( $mx, $a, $w, 0.6 );
		$soft  = call_user_func( $mx, $a, $w, 0.8 );
		return '.ghdr{background:' . $sheen . ';border:0.8pt solid ' . $edge . ';border-bottom:2.5pt solid ' . $edge . ';border-radius:3mm;padding:7mm 8mm}' .
			'.gname{font-size:' . ( $v->base_pt + 17 ) . 'pt;font-weight:bold;color:#ffffff;line-height:1.1;text-shadow:1pt 1pt 0 ' . $edge . '}' .
			'.gjob{font-size:' . ( $v->base_pt + 1.5 ) . 'pt;color:' . $soft . ';letter-spacing:1.2pt;text-transform:uppercase}' .
			'.gcon{font-size:' . ( $v->base_pt - 0.5 ) . 'pt;color:#ffffff}' .
			'.gbar{background:' . $bar . ';border-top:1pt solid ' . $hi . ';border-bottom:2pt solid ' . $edge . ';border-radius:2mm;color:#ffffff;font-weight:bold;letter-spacing:1.3pt;text-transform:uppercase;font-size:' . ( $v->base_pt - 0.5 ) . 'pt;padding:1.6mm 4mm;margin:5mm 0 2.2mm 0;page-break-after:avoid;text-shadow:0.6pt 0.6pt 0 ' . $edge . '}' .
			'.gcard{background:' . $card . ';border:0.7pt solid ' . call_user_func( $mx, $a, $w, 0.7 ) . ';border-bottom:2.2pt solid ' . call_user_func( $mx, $a, $w, 0.45 ) . ';border-right:1.3pt solid ' . call_user_func( $mx, $a, $w, 0.55 ) . ';border-radius:2mm;padding:3.5mm 5mm 1.5mm 5mm}' .
			'.gchip{background:' . $chip . ';border-top:0.7pt solid ' . $hi . ';border-bottom:1.6pt solid ' . $edge . ';color:#ffffff;text-align:center;font-weight:bold;font-size:' . ( $v->base_pt - 1 ) . 'pt;padding:1.4mm 1mm}' .
			'.gdim{color:#6b7280}';
	},
	'body'       => function ( SCB_Renderer $v ) {
		$H = array( 'SCB_Renderer', 'h' );

		$left = '<div class="gname">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$left .= $v->blk( '<div class="gjob">' . $v->p( 'title' ) . '</div>', 4, 0 );
		}
		$con = array();
		foreach ( $v->contact() as $c ) {
			$con[] = $c[1];
		}
		if ( $con ) {
			$left .= $v->blk( '<div class="gcon">' . implode( ' &nbsp;&bull;&nbsp; ', $con ) . '</div>', 8, 0 );
		}
		$out  = '<div class="ghdr"><table width="100%" cellpadding="0" cellspacing="0"><tr><td>' . $left . '</td>';
		$out .= $v->photo_uri ? '<td style="width:32mm;text-align:right">' . $v->photo( 30 ) . '</td>' : '';
		$out .= '</tr></table></div>';

		$card = function ( $title, $html ) {
			$h = '<div class="gbar">' . SCB_Renderer::h( $title ) . '</div><div class="gcard">' . $html . '</div>';
			return 'Experience' === $title ? $h : '<div style="page-break-inside:avoid">' . $h . '</div>';
		};
		if ( $v->has( 'summary' ) ) {
			$out .= $card( 'Profile', nl2br( call_user_func( $H, $v->d['summary'] ) ) . '<br>' );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $card( 'Experience', $v->experience_html() );
		}
		if ( $v->has( 'education' ) ) {
			$out .= $card( 'Education', $v->education_html() );
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $card( 'Skills', $v->skill_grid( 'gchip', 4 ) . '<br>' );
		}
		if ( $v->has( 'languages' ) ) {
			$out .= $card( 'Languages', $v->languages_html() );
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $card( 'Certifications', $v->certifications_html() );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $card( 'References', nl2br( call_user_func( $H, $v->d['references'] ) ) . '<br>' );
		}
		return $out;
	},
);
