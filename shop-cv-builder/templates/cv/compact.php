<?php
/** Compact: dense, plain and ATS-friendly; fits a lot on one page. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Compact',
	'order'  => 9,
	'margin' => array( 11, 13, 10, 13 ),
	'css'    => function ( SCB_Renderer $v ) {
		return '.name{font-size:' . ( $v->base_pt + 11 ) . 'pt;font-weight:bold;color:#111827;line-height:1.1}' .
			'.job{font-size:' . ( $v->base_pt + 1 ) . 'pt;color:' . $v->accent . ';font-weight:bold}' .
			'.contact{color:#374151;font-size:' . ( $v->base_pt - 0.5 ) . 'pt;text-align:right}' .
			'.hd{font-size:' . ( $v->base_pt - 0.5 ) . 'pt;font-weight:bold;letter-spacing:1.2pt;text-transform:uppercase;color:' . $v->accent . ';border-bottom:0.8pt solid ' . $v->accent . ';padding:9pt 0 2pt 0}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H = array( 'SCB_Renderer', 'h' );

		$left = '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$left .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 2, 0 );
		}
		$lines = array();
		foreach ( $v->contact() as $c ) {
			$lines[] = $c[1];
		}
		$out  = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td>' . $left . '</td>';
		$out .= '<td style="width:62mm"><div class="contact">' . implode( '<br>', $lines ) . '</div></td>';
		$out .= $v->photo_uri ? '<td style="width:23mm;text-align:right">' . $v->photo( 21 ) . '</td>' : '';
		$out .= '</tr></table>';

		$S = function ( $title, $html ) use ( $v ) {
			$h = $v->heading( $title ) . $v->blk( $html, 4, 0 );
			return 'Experience' === $title ? $h : $v->keep( $h );
		};
		if ( $v->has( 'summary' ) ) {
			$out .= $S( 'Summary', nl2br( call_user_func( $H, $v->d['summary'] ) ) );
		}
		if ( $v->has( 'experience' ) ) {
			$h = '';
			foreach ( $v->d['experience'] as $e ) {
				$sub = implode( ' · ', array_filter( array( $e['company'], $e['location'] ), 'strlen' ) );
				$h  .= $v->entry( $e['role'] . ( '' !== $sub ? ', ' . $sub : '' ), '', $v->dates( $e['start'], $e['end'], true ), $v->rich( $e['description'] ), 6 );
			}
			$out .= $S( 'Experience', $h );
		}
		if ( $v->has( 'education' ) ) {
			$h = '';
			foreach ( $v->d['education'] as $e ) {
				$sub = implode( ' · ', array_filter( array( $e['institution'], $e['location'], $e['details'] ), 'strlen' ) );
				$h  .= $v->entry( $e['degree'] . ( '' !== $sub ? ', ' . $sub : '' ), '', $v->dates( $e['start'], $e['end'] ), '', 4 );
			}
			$out .= $S( 'Education', $h );
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $S( 'Skills', call_user_func( $H, implode( ', ', $v->d['skills'] ) ) );
		}
		if ( $v->has( 'languages' ) ) {
			$l = array();
			foreach ( $v->d['languages'] as $x ) {
				$l[] = call_user_func( $H, $x['name'] ) . ( '' !== $x['level'] ? ' (' . call_user_func( $H, $x['level'] ) . ')' : '' );
			}
			$out .= $S( 'Languages', implode( ', ', $l ) );
		}
		if ( $v->has( 'certifications' ) ) {
			$c = array();
			foreach ( $v->d['certifications'] as $x ) {
				$sub = implode( ', ', array_filter( array( $x['issuer'], $x['year'] ), 'strlen' ) );
				$c[] = call_user_func( $H, $x['name'] ) . ( '' !== $sub ? ' (' . call_user_func( $H, $sub ) . ')' : '' );
			}
			$out .= $S( 'Certifications', implode( '<br>', $c ) );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $S( 'References', nl2br( call_user_func( $H, $v->d['references'] ) ) );
		}
		return $out;
	},
);
