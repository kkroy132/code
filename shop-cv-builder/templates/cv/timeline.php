<?php
/** Timeline: dates on the left, a vertical line, details on the right. */
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => 'Timeline',
	'order'  => 7,
	'margin' => array( 14, 14, 12, 14 ),
	'css'    => function ( SCB_Renderer $v ) {
		return '.name{font-size:' . ( $v->base_pt + 15 ) . 'pt;font-weight:bold;color:#111827;line-height:1.1}' .
			'.job{font-size:' . ( $v->base_pt + 2 ) . 'pt;color:' . $v->accent . '}' .
			'.contact{color:#4b5563;font-size:' . ( $v->base_pt - 0.5 ) . 'pt}' .
			'.tld{width:24%;text-align:right;padding:0 10pt 0 0;color:#6b7280;font-size:' . ( $v->base_pt - 0.5 ) . 'pt;font-weight:bold}' .
			'.tlc{border-left:2pt solid ' . $v->accent . ';padding:0 0 9pt 12pt}' .
			'.tlh{font-weight:bold;letter-spacing:1.4pt;text-transform:uppercase;color:' . $v->accent . ';font-size:' . $v->base_pt . 'pt;padding:7pt 0 4pt 12pt;border-left:2pt solid ' . $v->accent . '}' .
			'.tll{width:24%;text-align:right;padding:7pt 10pt 4pt 0;font-weight:bold;letter-spacing:1.4pt;text-transform:uppercase;color:' . $v->accent . ';font-size:' . $v->base_pt . 'pt}';
	},
	'body'   => function ( SCB_Renderer $v ) {
		$H   = array( 'SCB_Renderer', 'h' );
		$con = array();
		foreach ( $v->contact() as $c ) {
			$con[] = $c[1];
		}
		$head = '<div class="name">' . ( $v->p( 'full_name' ) ? $v->p( 'full_name' ) : 'Your Name' ) . '</div>';
		if ( $v->p( 'title' ) ) {
			$head .= $v->blk( '<div class="job">' . $v->p( 'title' ) . '</div>', 3, 0 );
		}
		if ( $con ) {
			$head .= $v->blk( '<div class="contact">' . implode( ' &nbsp;&bull;&nbsp; ', $con ) . '</div>', 5, 0 );
		}
		$out  = '<table width="100%" cellpadding="0" cellspacing="0"><tr><td>' . $head . '</td>';
		$out .= $v->photo_uri ? '<td style="width:30mm;text-align:right">' . $v->photo( 28 ) . '</td>' : '';
		$out .= '</tr></table>' . $v->blk( '&nbsp;', 0, 2 );

		$sec = function ( $title ) {
			return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="tll">&nbsp;</td><td class="tlh">' . SCB_Renderer::h( $title ) . '</td></tr></table>';
		};
		$row = function ( $left, $right ) {
			return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td class="tld">' . $left . '</td><td class="tlc">' . $right . '</td></tr></table>';
		};

		if ( $v->has( 'summary' ) ) {
			$out .= $sec( 'Profile' ) . $row( '', nl2br( call_user_func( $H, $v->d['summary'] ) ) );
		}
		if ( $v->has( 'experience' ) ) {
			$out .= $sec( 'Experience' );
			foreach ( $v->d['experience'] as $e ) {
				$sub  = implode( ' · ', array_filter( array( $e['company'], $e['location'] ), 'strlen' ) );
				$body = '<div class="t">' . call_user_func( $H, $e['role'] ) . '</div>' . ( '' !== $sub ? '<div class="muted">' . call_user_func( $H, $sub ) . '</div>' : '' ) . $v->blk( $v->rich( $e['description'] ), 2, 0 );
				$out .= $row( $v->dates( $e['start'], $e['end'], true ), $body );
			}
		}
		if ( $v->has( 'education' ) ) {
			$out .= $sec( 'Education' );
			foreach ( $v->d['education'] as $e ) {
				$sub  = implode( ' · ', array_filter( array( $e['institution'], $e['location'] ), 'strlen' ) );
				$body = '<div class="t">' . call_user_func( $H, $e['degree'] ) . '</div>' . ( '' !== $sub ? '<div class="muted">' . call_user_func( $H, $sub ) . '</div>' : '' ) . $v->blk( $v->rich( $e['details'] ), 2, 0 );
				$out .= $row( $v->dates( $e['start'], $e['end'] ), $body );
			}
		}
		if ( $v->has( 'skills' ) ) {
			$out .= $sec( 'Skills' ) . $row( '', $v->skill_tags() );
		}
		if ( $v->has( 'languages' ) ) {
			$out .= $sec( 'Languages' ) . $row( '', $v->languages_html() );
		}
		if ( $v->has( 'certifications' ) ) {
			$out .= $sec( 'Certifications' ) . $row( '', $v->certifications_html() );
		}
		if ( $v->has( 'references' ) ) {
			$out .= $sec( 'References' ) . $row( '', nl2br( call_user_func( $H, $v->d['references'] ) ) );
		}
		return $out;
	},
);
