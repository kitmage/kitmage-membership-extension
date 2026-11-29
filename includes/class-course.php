<?php
/**
 * Cohort configuration and access decisions.
 *
 * @package KitMage_WCMX
 */

namespace KitMage\WCMX;

defined( 'ABSPATH' ) || exit;

final class Course {
	const OPTION = 'kitmage_wcmx_course';
	const WEEKS  = 6;

	private $settings;

	public function __construct( $settings ) {
		$this->settings = wp_parse_args(
			is_array( $settings ) ? $settings : array(),
			array(
				'start'   => '2027-01-24',
				'plan'    => 0,
				'product' => 0,
				'hub'     => 0,
				'weeks'   => array(),
			)
		);
	}

	public function settings() {
		return $this->settings;
	}

	public static function parse_start( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'America/Chicago' ) );

		if ( ! $date || $date->format( 'Y-m-d' ) !== $value || '7' !== $date->format( 'N' ) ) {
			return null;
		}

		return $date;
	}

	public function release( $week ) {
		$start = self::parse_start( $this->settings['start'] );

		return $start ? $start->modify( '+' . ( $week - 1 ) . ' weeks' ) : null;
	}

	public function closes() {
		return $this->release( self::WEEKS + 2 );
	}

	public function enrollment_closed() {
		$cutoff = $this->release( 2 );

		return ! $cutoff || time() >= $cutoff->getTimestamp();
	}

	public function page( $week ) {
		return (int) ( $this->settings['weeks'][ $week ]['page'] ?? 0 );
	}

	public function filename( $week, $kind ) {
		return $this->settings['weeks'][ $week ][ $kind ] ?? '';
	}

	public function week_for( $id ) {
		if ( ! $id ) {
			return 0;
		}

		for ( $week = 1; $week <= self::WEEKS; ++$week ) {
			if ( $id === $this->page( $week ) ) {
				return $week;
			}
		}

		return 0;
	}

	public function protected_pages() {
		$pages = array( (int) $this->settings['hub'] );
		for ( $week = 1; $week <= self::WEEKS; ++$week ) {
			$pages[] = $this->page( $week );
		}

		return array_filter( $pages );
	}

	public function access( $week = 1 ) {
		$release = $this->release( $week );
		$end     = $this->closes();
		$now     = time();

		if ( ! $release || ! $end || $now >= $end->getTimestamp() ) {
			return 'ended';
		}

		$plan = (int) $this->settings['plan'];
		$user = get_current_user_id();

		if ( ! $plan || ! $user || ! function_exists( 'wc_memberships_is_user_active_member' ) ) {
			return 'membership';
		}

		if ( $now < $release->getTimestamp() ) {
			// A delayed membership is expected before the first Sunday.
			$membership = wc_memberships_get_user_membership( $user, $plan );
			if ( $membership && $membership->has_status( 'delayed' ) ) {
				return 'upcoming';
			}
		}

		if ( ! wc_memberships_is_user_active_member( $user, $plan ) ) {
			return 'membership';
		}

		return $now < $release->getTimestamp() ? 'upcoming' : 'open';
	}

	public static function display_date( \DateTimeImmutable $date ) {
		return sprintf(
			/* translators: %s: date and time such as Sunday, January 24, 2027 at 12:00 am. */
			__( '%s Central time', 'kitmage-wcmx' ),
			wp_date( __( 'l, F j, Y \a\t g:i a', 'kitmage-wcmx' ), $date->getTimestamp(), $date->getTimezone() )
		);
	}
}
