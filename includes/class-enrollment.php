<?php
/**
 * Enforce the public enrollment cutoff.
 *
 * @package KitMage_WCMX
 */

namespace KitMage\WCMX;

defined( 'ABSPATH' ) || exit;

final class Enrollment {
	private $course;

	public function __construct( Course $course ) {
		$this->course = $course;
	}

	public function register() {
		add_filter( 'woocommerce_is_purchasable', array( $this, 'purchasable' ), 10, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'purchasable' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_removed_message', array( $this, 'removed_message' ), 10, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'classic_checkout' ), 10, 2 );
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'validate_cart' ), 10, 2 );
	}

	public function purchasable( $purchasable, $product ) {
		if ( ! $purchasable || ! $this->course->enrollment_closed() ) {
			return $purchasable;
		}

		return ! $this->matches( $product->get_id(), $product->get_parent_id() );
	}

	public function removed_message( $message, $product ) {
		if ( $this->course->enrollment_closed() && $this->matches( $product->get_id(), $product->get_parent_id() ) ) {
			return sprintf(
				/* translators: %s: the enrollment product name. */
				__( '%s was removed from your cart because enrollment closed.', 'kitmage-wcmx' ),
				$product->get_name()
			);
		}

		return $message;
	}

	public function classic_checkout( $data, $errors ) {
		$this->validate_cart( $errors, WC()->cart );
	}

	public function validate_cart( $errors, $cart ) {
		if ( ! $cart || ! $this->course->enrollment_closed() ) {
			return;
		}

		foreach ( $cart->get_cart() as $item ) {
			if ( $this->matches( $item['product_id'], $item['variation_id'] ) ) {
				$errors->add( 'kitmage_enrollment_closed', __( 'Enrollment for this experience has closed.', 'kitmage-wcmx' ) );
				return;
			}
		}
	}

	private function matches( $id, $related_id ) {
		$product = (int) $this->course->settings()['product'];

		return $product && in_array( $product, array( (int) $id, (int) $related_id ), true );
	}
}
