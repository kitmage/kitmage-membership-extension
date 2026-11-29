<?php
/**
 * Plugin Name:       KitMage WC Memberships Extension
 * Description:       Adds lite LMS features to WC Memberships content areas
 * Version:           0.1
 * Author:            Devon@KitMage
 * Author URI:        http://kitmage.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kitmage-wcmx
 * Requires PHP:      7.4
 *
 * @package KitMage_WCMX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-course.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-access.php';
require_once __DIR__ . '/includes/class-enrollment.php';
require_once __DIR__ . '/includes/class-media.php';

add_action( 'plugins_loaded', static function () {
	$course = new KitMage\WCMX\Course( get_option( KitMage\WCMX\Course::OPTION, array() ) );

	( new KitMage\WCMX\Admin() )->register();
	( new KitMage\WCMX\Access( $course ) )->register();
	( new KitMage\WCMX\Enrollment( $course ) )->register();
	( new KitMage\WCMX\Media( $course ) )->register();
} );
