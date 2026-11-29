<?php
/**
 * Weekly pages, member hub, and comments.
 *
 * @package KitMage_WCMX
 */

namespace KitMage\WCMX;

defined( 'ABSPATH' ) || exit;

final class Access {
	private $course;

	public function __construct( Course $course ) {
		$this->course = $course;
	}

	public function register() {
		add_shortcode( 'kitmage_wcmx_hub', array( $this, 'hub' ) );
		add_action( 'pre_get_posts', array( $this, 'hide_from_collections' ) );
		add_action( 'template_redirect', array( $this, 'protect_page' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'hub_styles' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'protect_rest_page' ), 10, 3 );
		add_filter( 'oembed_response_data', array( $this, 'protect_embed' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'append_media' ), 20 );
		add_filter( 'comments_clauses', array( $this, 'protect_comment_queries' ) );
		add_filter( 'pre_comment_approved', array( $this, 'protect_comment_submission' ), 10, 2 );
	}

	public function hide_from_collections( $query ) {
		if ( $query->is_main_query() && $query->is_singular() && ! $query->is_feed() ) {
			return;
		}

		if ( $this->editing_pages() ) {
			return;
		}

		$protected = $this->course->protected_pages();
		if ( ! $protected ) {
			return;
		}

		// WordPress gives post__in precedence over post__not_in.
		$included = $query->get( 'post__in' );
		if ( $included ) {
			$query->set( 'post__in', array_values( array_diff( $included, $protected ) ) ?: array( 0 ) );
		} else {
			$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in', array() ), $protected ) );
		}
	}

	public function protect_page() {
		$id = get_queried_object_id();
		if ( ! is_page() || ! in_array( $id, $this->course->protected_pages(), true ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );

		if ( is_preview() && current_user_can( 'edit_post', $id ) ) {
			return;
		}

		$week  = $this->course->week_for( $id ) ?: 1;
		$state = $this->course->access( $week );
		if ( 'open' === $state && ! is_embed() && ! is_feed() ) {
			return;
		}

		$message = '<p>' . esc_html( $this->message( $state, $week ) ) . '</p>';
		if ( 'membership' === $state && ! is_user_logged_in() ) {
			$message .= '<p><a href="' . esc_url( wp_login_url( get_permalink( $id ) ) ) . '">' . esc_html__( 'Log in', 'kitmage-wcmx' ) . '</a></p>';
		}

		wp_die( $message, '', array( 'response' => 403 ) ); // All dynamic values in the message are escaped above.
	}

	public function protect_rest_page( $response, $handler, $request ) {
		$route     = $request->get_route();
		$protected = $this->course->protected_pages();

		if ( preg_match( '~^/wp/v2/comments/([0-9]+)/?$~', $route, $matches ) ) {
			$comment = get_comment( (int) $matches[1] );
			if ( $comment && in_array( (int) $comment->comment_post_ID, $protected, true ) && ! current_user_can( 'edit_comment', $comment->comment_ID ) ) {
				return new \WP_Error( 'kitmage_private_comment', __( 'This comment is available on its weekly page.', 'kitmage-wcmx' ), array( 'status' => 403 ) );
			}
		}

		// Collections exclude the protected pages. The single-page controller
		// reads by ID and must be gated separately, including related revisions.
		if ( preg_match( '~^/wp/v2/pages/([0-9]+)(?:/|$)~', $route, $matches ) ) {
			$id = (int) $matches[1];
			if ( in_array( $id, $protected, true ) && ! current_user_can( 'edit_post', $id ) ) {
				return new \WP_Error( 'kitmage_private_page', __( 'This page is available through the member hub.', 'kitmage-wcmx' ), array( 'status' => 403 ) );
			}
		}

		return $response;
	}

	public function protect_embed( $data, $post ) {
		return in_array( (int) $post->ID, $this->course->protected_pages(), true ) ? false : $data;
	}

	public function hub_styles() {
		$hub = $this->course->settings()['hub'];
		if ( $hub && is_page( $hub ) ) {
			wp_enqueue_style(
				'kitmage-wcmx-hub',
				plugins_url( 'assets/hub.css', dirname( __DIR__ ) . '/kitmage-membership-extension.php' ),
				array(),
				'0.1'
			);
		}
	}

	public function hub() {
		$hub = $this->course->settings()['hub'];
		if ( ! $hub || ! is_page( $hub ) ) {
			return '';
		}

		$preview = is_preview() && current_user_can( 'edit_post', $hub );
		$state   = $this->course->access();
		if ( ! $this->course->closes() || ( 'open' !== $state && ! $preview ) ) {
			return esc_html( $this->message( $state, 1 ) );
		}

		$html = '<p>' . esc_html(
			sprintf(
				/* translators: %s: the closing date and time. */
				__( 'Access closes %s. Save any PDFs you want to keep before then.', 'kitmage-wcmx' ),
				Course::display_date( $this->course->closes() )
			)
		) . '</p><ul class="kitmage-wcmx-weeks">';

		for ( $week = 1; $week <= Course::WEEKS; ++$week ) {
			$id    = $this->course->page( $week );
			$title = $id ? get_the_title( $id ) : '';
			$label = sprintf( __( 'Week %d', 'kitmage-wcmx' ), $week );
			if ( '' !== $title && $title !== $label ) {
				$label .= ' — ' . $title;
			}

			$html .= '<li class="kitmage-wcmx-week">';
			if ( $id && 'publish' === get_post_status( $id ) && 'open' === $this->course->access( $week ) ) {
				$html .= '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $label ) . '</a>';
			} else {
				$message = $this->course->release( $week )->getTimestamp() > time()
					? $this->message( 'upcoming', $week )
					: __( 'Unavailable', 'kitmage-wcmx' );
				$html .= '<strong>' . esc_html( $label ) . '</strong><br>' . esc_html( $message );
			}
			$html .= '</li>';
		}

		return $html . '</ul>';
	}

	public function append_media( $content ) {
		$id   = get_the_ID();
		$week = $this->course->week_for( (int) $id );
		if ( ! $week || ! is_page( $id ) || 'open' !== $this->course->access( $week ) || post_password_required( $id ) ) {
			return $content;
		}

		$content .= Media::player_and_download( $this->course, $week );

		return $content;
	}

	public function protect_comment_queries( $clauses ) {
		if ( $this->editing_pages() ) {
			return $clauses;
		}

		$hidden = $this->course->protected_pages();
		$id     = did_action( 'wp' ) ? get_queried_object_id() : 0;
		$week   = $this->course->week_for( $id );

		if ( $week && is_page( $id ) && ! is_feed() && 'open' === $this->course->access( $week ) ) {
			$hidden = array_diff( $hidden, array( $id ) );
		}

		if ( $hidden ) {
			$restriction      = 'comment_post_ID NOT IN (' . implode( ',', $hidden ) . ')';
			$clauses['where'] = $clauses['where'] ? $clauses['where'] . ' AND ' . $restriction : $restriction;
		}

		return $clauses;
	}

	public function protect_comment_submission( $approved, $data ) {
		$id = (int) $data['comment_post_ID'];
		if ( ! in_array( $id, $this->course->protected_pages(), true ) ) {
			return $approved;
		}

		$week = $this->course->week_for( $id );
		$type = $data['comment_type'] ?? '';
		if ( $week && 'comment' === $type && is_admin() && current_user_can( 'moderate_comments' ) ) {
			return $approved;
		}
		if ( ! $week || 'open' !== $this->course->access( $week ) || ! in_array( $type, array( '', 'comment' ), true ) ) {
			return new \WP_Error( 'kitmage_comments_closed', __( 'Comments are closed for this page.', 'kitmage-wcmx' ), 403 );
		}

		// Preserve core spam and moderation decisions, and moderate member comments.
		return 1 === $approved ? 0 : $approved;
	}

	private function editing_pages() {
		if ( ! current_user_can( 'edit_others_pages' ) ) {
			return false;
		}

		return ( is_admin() && ! wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	private function message( $state, $week ) {
		if ( 'ended' === $state ) {
			return __( 'Access to this experience has ended.', 'kitmage-wcmx' );
		}

		if ( 'upcoming' === $state ) {
			return sprintf(
				/* translators: %s: the release date and time. */
				__( 'Opens %s.', 'kitmage-wcmx' ),
				Course::display_date( $this->course->release( $week ) )
			);
		}

		return __( 'Log in with the account you used to enroll to access this experience.', 'kitmage-wcmx' );
	}
}
