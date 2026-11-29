<?php
/**
 * Configure the WooCommerce product, membership plan and weekly pages.
 *
 * @package KitMage_WCMX
 */

namespace KitMage\WCMX;

defined( 'ABSPATH' ) || exit;

final class Admin {
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'settings' ) );
		add_filter( 'option_page_capability_kitmage_wcmx', array( $this, 'capability' ) );
	}

	public function capability() {
		return 'manage_woocommerce';
	}

	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'KitMage Membership Extension', 'kitmage-wcmx' ),
			__( 'KitMage Experience', 'kitmage-wcmx' ),
			$this->capability(),
			'kitmage-wcmx',
			array( $this, 'render' )
		);
	}

	public function settings() {
		register_setting( 'kitmage_wcmx', Course::OPTION, array( 'sanitize_callback' => array( $this, 'sanitize' ) ) );
	}

	public function sanitize( $input ) {
		$clean = array(
			'start'   => $input['start'] ?? '',
			'plan'    => absint( $input['plan'] ?? 0 ),
			'product' => absint( $input['product'] ?? 0 ),
			'hub'     => absint( $input['hub'] ?? 0 ),
			'weeks'   => array(),
		);

		if ( ! Course::parse_start( $clean['start'] ) ) {
			return $this->reject( __( 'Choose a Sunday as the start date.', 'kitmage-wcmx' ) );
		}

		$plan    = function_exists( 'wc_memberships_get_membership_plan' ) ? wc_memberships_get_membership_plan( $clean['plan'] ) : null;
		$product = function_exists( 'wc_get_product' ) && $clean['product'] ? wc_get_product( $clean['product'] ) : null;
		if ( ! $plan || ! $product || ! in_array( $clean['product'], array_map( 'intval', $plan->get_product_ids() ), true ) ) {
			return $this->reject( __( 'Enter a membership plan and the ID of a product that grants access to it.', 'kitmage-wcmx' ) );
		}

		$pages = array( $clean['hub'] );
		for ( $week = 1; $week <= Course::WEEKS; ++$week ) {
			$entry = $input['weeks'][ $week ] ?? array();
			$row   = array( 'page' => absint( $entry['page'] ?? 0 ) );
			foreach ( array( 'audio', 'pdf' ) as $kind ) {
				$filename = is_string( $entry[ $kind ] ?? '' ) ? trim( $entry[ $kind ] ?? '' ) : '';
				if ( '' !== $filename && ! Media::filename_allowed( $filename, $kind ) ) {
					return $this->reject( sprintf( __( 'Check the media filenames for Week %d.', 'kitmage-wcmx' ), $week ) );
				}
				$row[ $kind ] = $filename;
			}
			$pages[]                 = $row['page'];
			$clean['weeks'][ $week ] = $row;
		}

		if ( count( array_unique( $pages ) ) !== count( $pages ) ) {
			return $this->reject( __( 'Use a different page for the hub and each of the six weeks.', 'kitmage-wcmx' ) );
		}

		foreach ( $pages as $page ) {
			if ( ! $page || 'page' !== get_post_type( $page ) || ! current_user_can( 'edit_post', $page ) ) {
				return $this->reject( __( 'Select an editable WordPress page for the hub and each week.', 'kitmage-wcmx' ) );
			}
		}

		return $clean;
	}

	private function reject( $message ) {
		add_settings_error( Course::OPTION, 'kitmage_invalid_course', $message );

		return get_option( Course::OPTION, array() );
	}

	public function render() {
		if ( ! current_user_can( $this->capability() ) ) {
			return;
		}

		$course   = new Course( get_option( Course::OPTION, array() ) );
		$settings = $course->settings();
		$pages    = get_pages( array( 'post_status' => array( 'publish', 'draft' ) ) );
		$name     = Course::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'KitMage Experience', 'kitmage-wcmx' ); ?></h1>
			<?php settings_errors(); ?>
			<form action="options.php" method="post">
				<?php settings_fields( 'kitmage_wcmx' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kitmage-start"><?php esc_html_e( 'First Sunday', 'kitmage-wcmx' ); ?></label></th>
						<td>
							<input type="date" id="kitmage-start" name="<?php echo esc_attr( $name . '[start]' ); ?>" value="<?php echo esc_attr( $settings['start'] ); ?>" required>
							<p class="description"><?php esc_html_e( 'Weeks open at midnight Central. Enrollment closes when Week 2 opens.', 'kitmage-wcmx' ); ?></p>
							<?php if ( $course->closes() ) : ?>
								<p><?php echo esc_html( sprintf( __( 'Access closes %s.', 'kitmage-wcmx' ), Course::display_date( $course->closes() ) ) ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<?php
					$this->number_row( 'plan', __( 'Membership plan ID', 'kitmage-wcmx' ), $settings['plan'] );
					$this->number_row( 'product', __( 'Enrollment product ID', 'kitmage-wcmx' ), $settings['product'] );
					?>
					<tr>
						<th scope="row"><label for="kitmage-hub"><?php esc_html_e( 'Hub page', 'kitmage-wcmx' ); ?></label></th>
						<td>
							<?php $this->page_select( 'hub', $name . '[hub]', $settings['hub'], $pages ); ?>
							<p class="description"><?php esc_html_e( 'Place [kitmage_wcmx_hub] on this page.', 'kitmage-wcmx' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Weekly pages and media', 'kitmage-wcmx' ); ?></h2>
				<p><?php esc_html_e( 'Enter filenames from the private media directory. The player and PDF link appear below the written content.', 'kitmage-wcmx' ); ?></p>
				<?php if ( ! Media::storage() ) : ?>
					<p><?php esc_html_e( 'Private media is unavailable. Define KITMAGE_WCMX_MEDIA_DIR in wp-config.php as a readable directory outside the web root.', 'kitmage-wcmx' ); ?></p>
				<?php endif; ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Week', 'kitmage-wcmx' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Page', 'kitmage-wcmx' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Audio filename', 'kitmage-wcmx' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Optional PDF filename', 'kitmage-wcmx' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php for ( $week = 1; $week <= Course::WEEKS; ++$week ) : ?>
						<?php $base = $name . '[weeks][' . $week . ']'; ?>
						<tr>
							<th scope="row"><?php echo esc_html( sprintf( __( 'Week %d', 'kitmage-wcmx' ), $week ) ); ?></th>
							<td><?php $this->page_select( 'week-' . $week, $base . '[page]', $course->page( $week ), $pages ); ?></td>
							<?php foreach ( array( 'audio' => __( 'Audio', 'kitmage-wcmx' ), 'pdf' => __( 'PDF', 'kitmage-wcmx' ) ) as $kind => $label ) : ?>
								<td><input type="text" name="<?php echo esc_attr( $base . '[' . $kind . ']' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Week %1$d %2$s filename', 'kitmage-wcmx' ), $week, $label ) ); ?>" value="<?php echo esc_attr( $course->filename( $week, $kind ) ); ?>"></td>
							<?php endforeach; ?>
						</tr>
					<?php endfor; ?>
					</tbody>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	private function number_row( $key, $label, $value ) {
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( 'kitmage-' . $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="number" id="<?php echo esc_attr( 'kitmage-' . $key ); ?>" name="<?php echo esc_attr( Course::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $value ?: '' ); ?>" min="1" required></td>
		</tr>
		<?php
	}

	private function page_select( $id, $name, $selected, $pages ) {
		?>
		<select id="<?php echo esc_attr( 'kitmage-' . $id ); ?>" name="<?php echo esc_attr( $name ); ?>" aria-label="<?php echo esc_attr( 'hub' === $id ? __( 'Hub page', 'kitmage-wcmx' ) : sprintf( __( 'Week %d page', 'kitmage-wcmx' ), (int) substr( $id, 5 ) ) ); ?>" required>
			<option value=""><?php esc_html_e( 'Select a page', 'kitmage-wcmx' ); ?></option>
			<?php foreach ( $pages as $page ) : ?>
				<option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $selected, $page->ID ); ?>><?php echo esc_html( sprintf( '%s (#%d)', $page->post_title, $page->ID ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}
}
