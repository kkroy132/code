<?php
/**
 * Keeps a small record of AI calls (model, tokens, cost) so the shop can see what AI reading costs.
 * No CV content is stored here, only numbers.
 */

defined( 'ABSPATH' ) || exit;

class SCB_AI_Log {

	const LOG_KEY    = 'scb_ai_log';
	const MONTHS_KEY = 'scb_ai_months';
	const KEEP       = 100;

	/**
	 * @param array $e time(auto), model, mode, ok(bool), cached(bool), prompt_tokens, completion_tokens, cost(float|null), note
	 */
	public static function add( array $e ) {
		$e = array_merge(
			array(
				'time'              => time(),
				'model'             => '',
				'mode'              => '',
				'ok'                => true,
				'cached'            => false,
				'prompt_tokens'     => 0,
				'completion_tokens' => 0,
				'cost'              => null,
				'note'              => '',
			),
			$e
		);

		$log = get_option( self::LOG_KEY, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, $e );
		update_option( self::LOG_KEY, array_slice( $log, 0, self::KEEP ), false );

		$months = get_option( self::MONTHS_KEY, array() );
		$months = is_array( $months ) ? $months : array();
		$m      = gmdate( 'Y-m', $e['time'] );
		if ( ! isset( $months[ $m ] ) ) {
			$months[ $m ] = array( 'calls' => 0, 'cached' => 0, 'tokens' => 0, 'cost' => 0.0, 'cost_known' => true );
		}
		if ( $e['cached'] ) {
			$months[ $m ]['cached']++;
		} else {
			$months[ $m ]['calls']++;
			$months[ $m ]['tokens'] += (int) $e['prompt_tokens'] + (int) $e['completion_tokens'];
			if ( null === $e['cost'] ) {
				$months[ $m ]['cost_known'] = false;
			} else {
				$months[ $m ]['cost'] += (float) $e['cost'];
			}
		}
		krsort( $months );
		update_option( self::MONTHS_KEY, array_slice( $months, 0, 12, true ), false );
	}

	public static function recent( $n = 20 ) {
		$log = get_option( self::LOG_KEY, array() );
		return is_array( $log ) ? array_slice( $log, 0, $n ) : array();
	}

	/** @return array calls, cached, tokens, cost, cost_known */
	public static function month( $ym = '' ) {
		$ym     = $ym ? $ym : gmdate( 'Y-m' );
		$months = get_option( self::MONTHS_KEY, array() );
		$d      = is_array( $months ) && isset( $months[ $ym ] ) ? $months[ $ym ] : array();
		return array_merge( array( 'calls' => 0, 'cached' => 0, 'tokens' => 0, 'cost' => 0.0, 'cost_known' => true ), $d );
	}
}
