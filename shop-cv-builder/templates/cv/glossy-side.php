<?php
/** Glossy Sidebar: polished gradient sidebar with a glass highlight, bevelled section bars. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'      => 'Glossy Sidebar',
	'order'      => 6,
	'margin'     => array( 10, 10, 10, 10 ),
	'photo_ring' => function () {
		return '#ffffff';
	},
	'css'        => function ( SCB_Renderer $v ) {
		$a    = $v->accent;
		$mx   = array( 'SCB_Renderer', 'mix' );
		$w    = '#ffffff';
		$k    = '#000000';
		$side = $v->vgrad( call_user_func( $mx, $a, $w, 0.3 ) . ' 0%,' . call_user_func( $mx, $a, $w, 0.05 ) . ' 30%,' . call_user_func( $mx, $a, $k, 0.18 ) . ' 70%,' . call_user_func( $mx, $a, $k, 0.45 ) . ' 100%' );
		$bar  = $v->vgrad( call_user_func( $mx, $a, $w, 0.3 ) . ' 0%,' . call_user_func( $mx, $a, $w, 0.05 ) . ' 49%,' . call_user_func( $mx, $a, $k, 0.08 ) . ' 51%,' . call_user_func( $mx, $a, $k, 0.3 ) . ' 100%' );
		$edge = call_user_func( $mx, $a, $k, 0.5 );
		$hi   = call_user_func( $mx, $a, $w, 0.6 );
		$soft = call_user_func( $mx, $a, $w, 0.8 );
		return '.gs{background:' . $side . ';color:#ffffff;padding:8mm 6mm;border-right:2pt solid ' . $edge . '}' .
			'.gsh{font-size:' . ( $v->base_pt - 1 ) . 'pt;font-weight:bold;letter-spacing:1.3pt;text-transform:uppercase;color:#ffffff;padding:13pt 0 4pt 0;border-bottom:0.8pt solid ' . $soft . '}' .
			'.gsl{font-size:' . ( $v->base_pt - 2 ) . 'pt;color:' . $soft . ';text-transform:uppercase;letter-spacing:0.6pt}' .
			'.gsm{color:' . $soft . '}' .
			'.gmain{padding:2mm 0 0 7mm}' .
			'.gname{font-size:' . ( $v->base_pt + 16 ) . 'pt;font-weight:bold;color:' . call_user_func( $mx, $a, $k, 0.15 ) . ';line-height:1.1}' .
			'.gjob{font-size:' . ( $v->base_pt + 1 ) . 'pt;letter-spacing:1.4pt;text-transform:uppercase;color:#6b7280}' .
			'.gbt{background:' . $bar . ';border-top:1pt solid ' . $hi . ';border-bottom:2pt solid ' . $edge . ';color:#ffffff;font-weight:bold;letter-spacing:1.3pt;text-transform:uppercase;font-size:' . ( $v->base_pt - 0.5 ) . 'pt;padding:1.6mm 4mm;text-shadow:0.6pt 0.6pt 0 ' . $edge . '}';
	},
	'body'       => function ( SCB_Renderer $v ) {
		$H   = array( 'SCB_Renderer', 'h' );
		$col = 'color:#ffffff';
		$out = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td width="32%" class="gs">';
		if ( $v->photo_uri ) {
			$out .= '<div style="text-align:center">' . $v->photo( 38 ) . '</div>';
		}
		if ( $v->contact() ) {
			$out .= $v->heading( 'Contact', 'gsh' );
			foreach ( $v->contact() as $c ) {
				$out .= $v->blk( '<div class="gsl">' . call_user_func( $H, $c[0] ) . '</div><div>' . $c[1] . '</div>', 0, 5, $col );
			}
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $v->heading( 'Skills', 'gsh' );
			foreach ( $v->d['skills'] as $s ) {
				$out .= $v->blk( '&bull;&nbsp; ' . call_user_func( $H, $s ), 0, 3, $col );
			}
		}
		if ( $v->has( 'languages' ) ) {
			$out .= $v->heading( 'Languages', 'gsh' );
			foreach ( $v->d['languages'] as $l ) {
				$out .= $v->blk( '<b>' . call_user_func( $H, $l['name'] ) . '</b>' . ( '' !== $l['level'] ? '<br><span class="gsm">' . call_user_func( $H, $l['level'] ) . '</span>' : '' ), 0, 4, $col );
			}
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $v->heading( 'Certifications', 'gsh' );
			foreach ( $v->d['certifications'] as $c ) {
				$sub  = implode( ' · ', array_filter( array( $c['issuer'], $c['year'] ), 'strlen' ) );
				$out .= $v->blk( '<b>' . call_user_func( $H, $c['name'] ) . '</b>' . ( '' !== $sub ? '<br><span class="gsm">' . call_user_func( $H, $sub ) . '</span>' : '' ), 0, 5, $col );
			}
		}

		$out .= '</td><td class="gmain">';
		$out .= '<div class="gname">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$out .= $v->blk( '<div class="gjob">' . $v->p( 'title' ) . '</div>', 4, 4 );
		}
		if ( $v->has( 'summary' ) ) {
			$out .= $v->heading( 'Profile', 'gbt' ) . $v->blk( nl2br( call_user_func( $H, $v->d['summary'] ) ), 6, 6 );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $v->heading( 'Experience', 'gbt' ) . $v->blk( $v->experience_html(), 7, 4 );
		}
		if ( $v->has( 'education' ) ) {
			$out .= $v->heading( 'Education', 'gbt' ) . $v->blk( $v->education_html(), 7, 4 );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $v->heading( 'References', 'gbt' ) . $v->blk( nl2br( call_user_func( $H, $v->d['references'] ) ), 6, 0 );
		}
		return $out . '</td></tr></table>';
	},
);
