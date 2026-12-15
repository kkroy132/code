<?php
/** Modern: coloured sidebar with photo, contact, skills; main column for the story. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Modern',
	'order'  => 1,
	'margin' => array( 10, 10, 10, 10 ),
	'css'    => function ( SCB_Renderer $v ) {
		$tone = '#ffffff' === $v->on_accent ? '#ffffff' : '#000000';
		$soft = SCB_Renderer::mix( $v->accent, $tone, 0.72 );
		$line = SCB_Renderer::mix( $v->accent, $tone, 0.4 );
		return '.side{background-color:' . $v->accent . ';color:' . $v->on_accent . ';padding:9mm 6mm}' .
			'.sh{font-size:' . ( $v->base_pt - 1 ) . 'pt;font-weight:bold;letter-spacing:1.2pt;text-transform:uppercase;padding:14pt 0 5pt 0;border-bottom:0.6pt solid ' . $line . ';color:' . $v->on_accent . '}' .
			'.lab{font-size:' . ( $v->base_pt - 2 ) . 'pt;color:' . $soft . ';text-transform:uppercase;letter-spacing:0.6pt}' .
			'.sm{color:' . $soft . '}' .
			'.main{padding:3mm 0 0 8mm}' .
			'.name{font-size:' . ( $v->base_pt + 17 ) . 'pt;font-weight:bold;color:' . $v->accent . ';line-height:1.1}' .
			'.job{font-size:' . ( $v->base_pt + 1 ) . 'pt;letter-spacing:1.5pt;text-transform:uppercase;color:#6b7280}' .
			'.hd{font-size:' . $v->base_pt . 'pt;font-weight:bold;letter-spacing:1.4pt;text-transform:uppercase;color:' . $v->accent . ';border-bottom:1pt solid ' . $v->accent_light . ';padding:16pt 0 4pt 0}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H   = array( 'SCB_Renderer', 'h' );
		$col = 'color:' . $v->on_accent;
		$out = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td width="32%" class="side">';

		if ( $v->photo_uri ) {
			$out .= '<div style="text-align:center">' . $v->photo( 38 ) . '</div>';
		}
		if ( $v->contact() ) {
			$out .= $v->heading( 'Contact', 'sh' );
			foreach ( $v->contact() as $c ) {
				$out .= $v->blk( '<div class="lab">' . call_user_func( $H, $c[0] ) . '</div><div>' . $c[1] . '</div>', 0, 5, $col );
			}
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $v->heading( 'Skills', 'sh' );
			foreach ( $v->d['skills'] as $s ) {
				$out .= $v->blk( '&bull;&nbsp; ' . call_user_func( $H, $s ), 0, 3, $col );
			}
		}
		if ( $v->has( 'languages' ) ) {
			$out .= $v->heading( 'Languages', 'sh' );
			foreach ( $v->d['languages'] as $l ) {
				$out .= $v->blk( '<b>' . call_user_func( $H, $l['name'] ) . '</b>' . ( '' !== $l['level'] ? '<br><span class="sm">' . call_user_func( $H, $l['level'] ) . '</span>' : '' ), 0, 4, $col );
			}
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $v->heading( 'Certifications', 'sh' );
			foreach ( $v->d['certifications'] as $c ) {
				$sub  = implode( ' · ', array_filter( array( $c['issuer'], $c['year'] ), 'strlen' ) );
				$out .= $v->blk( '<b>' . call_user_func( $H, $c['name'] ) . '</b>' . ( '' !== $sub ? '<br><span class="sm">' . call_user_func( $H, $sub ) . '</span>' : '' ), 0, 5, $col );
			}
		}

		$out .= '</td><td class="main">';
		$out .= '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$out .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 4, 0 );
		}
		if ( $v->has( 'summary' ) ) {
			$out .= $v->heading( 'Profile' ) . $v->blk( nl2br( call_user_func( $H, $v->d['summary'] ) ), 0, 0 );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $v->heading( 'Experience' ) . $v->blk( $v->experience_html(), 5, 0 );
		}
		if ( $v->has( 'education' ) ) {
			$out .= $v->heading( 'Education' ) . $v->blk( $v->education_html(), 5, 0 );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $v->heading( 'References' ) . $v->blk( nl2br( call_user_func( $H, $v->d['references'] ) ), 0, 0 );
		}
		return $out . '</td></tr></table>';
	},
);
