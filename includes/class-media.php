<?php
/**
 * Serve weekly audio and PDFs from private storage.
 *
 * @package KitMage_WCMX
 */

namespace KitMage\WCMX;

defined( 'ABSPATH' ) || exit;

final class Media {
	const TYPES = array(
		'mp3' => 'audio/mpeg',
		'm4a' => 'audio/mp4',
		'ogg' => 'audio/ogg',
		'wav' => 'audio/wav',
		'pdf' => 'application/pdf',
	);

	private $course;

	public function __construct( Course $course ) {
		$this->course = $course;
	}

	public function register() {
		add_action( 'template_redirect', array( $this, 'serve' ), -1 );
	}

	public static function storage() {
		if ( ! defined( 'KITMAGE_WCMX_MEDIA_DIR' ) || empty( $_SERVER['DOCUMENT_ROOT'] ) || ! path_is_absolute( KITMAGE_WCMX_MEDIA_DIR ) ) {
			return null;
		}

		$directory = realpath( KITMAGE_WCMX_MEDIA_DIR );
		if ( ! $directory || ! is_dir( $directory ) || ! is_readable( $directory ) ) {
			return null;
		}

		$directory = trailingslashit( wp_normalize_path( $directory ) );
		foreach ( array( $_SERVER['DOCUMENT_ROOT'], ABSPATH, WP_CONTENT_DIR ) as $public_path ) {
			$public = realpath( $public_path );
			if ( ! $public ) {
				return null;
			}
			$public = trailingslashit( wp_normalize_path( $public ) );
			if ( 0 === strpos( $directory, $public ) || 0 === strpos( $public, $directory ) ) {
				return null;
			}
		}

		return $directory;
	}

	public static function filename_allowed( $filename, $kind ) {
		if ( ! is_string( $filename ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,179}$/D', $filename ) ) {
			return false;
		}

		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		return isset( self::TYPES[ $extension ] ) && ( 'pdf' === $kind ) === ( 'pdf' === $extension );
	}

	private static function path( $filename, $kind ) {
		if ( ! self::filename_allowed( $filename, $kind ) ) {
			return null;
		}

		$directory = self::storage();
		$path      = $directory ? realpath( $directory . $filename ) : false;

		if ( ! $path || trailingslashit( wp_normalize_path( dirname( $path ) ) ) !== $directory || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		return $path;
	}

	public static function player_and_download( Course $course, $week ) {
		$html = '';

		if ( self::path( $course->filename( $week, 'audio' ), 'audio' ) ) {
			$html .= '<p><audio controls controlslist="nodownload" preload="none" aria-label="' .
				esc_attr__( 'Weekly audio', 'kitmage-wcmx' ) . '" src="' . esc_url( self::url( $week, 'audio' ) ) . '"></audio></p>';
		}
		if ( self::path( $course->filename( $week, 'pdf' ), 'pdf' ) ) {
			$html .= '<p><a href="' . esc_url( self::url( $week, 'pdf' ) ) . '">' . esc_html__( 'Download PDF', 'kitmage-wcmx' ) . '</a></p>';
		}

		return $html;
	}

	private static function url( $week, $kind ) {
		return add_query_arg( 'kitmage_wcmx_media', $week . '-' . $kind, home_url( '/' ) );
	}

	public function serve() {
		if ( ! isset( $_GET['kitmage_wcmx_media'] ) ) {
			return;
		}

		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );
		header( 'X-Content-Type-Options: nosniff' );

		$method = $_SERVER['REQUEST_METHOD'] ?? '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			header( 'Allow: GET, HEAD' );
			status_header( 405 );
			exit;
		}

		$media = $_GET['kitmage_wcmx_media'];
		if ( ! is_string( $media ) || ! preg_match( '/^([1-6])-(audio|pdf)$/D', $media, $matches ) ) {
			status_header( 404 );
			exit;
		}

		$week = (int) $matches[1];
		$kind = $matches[2];
		$page = $this->course->page( $week );
		if ( 'open' !== $this->course->access( $week ) || ! $page || 'publish' !== get_post_status( $page ) || post_password_required( $page ) ) {
			status_header( 403 );
			exit;
		}

		$filename = $this->course->filename( $week, $kind );
		$path     = self::path( $filename, $kind );
		$stream   = $path ? @fopen( $path, 'rb' ) : false;
		if ( ! $stream ) {
			status_header( 404 );
			exit;
		}

		$stat = fstat( $stream );
		if ( ! $stat || $stat['size'] < 1 ) {
			fclose( $stream );
			status_header( 404 );
			exit;
		}

		$size  = $stat['size'];
		$range = self::byte_range( $_SERVER['HTTP_RANGE'] ?? '', $size );
		if ( null === $range || 0 !== fseek( $stream, $range[0] ) ) {
			fclose( $stream );
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}

		list( $start, $end, $partial ) = $range;
		$remaining = $end - $start + 1;
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

		status_header( $partial ? 206 : 200 );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Type: ' . self::TYPES[ $extension ] );
		header( 'Content-Length: ' . $remaining );
		header( 'Content-Disposition: ' . ( 'pdf' === $kind ? 'attachment' : 'inline' ) . '; filename="' . $filename . '"' );
		if ( $partial ) {
			header( "Content-Range: bytes $start-$end/$size" );
		}

		if ( 'HEAD' !== $method ) {
			while ( $remaining > 0 && ! connection_aborted() ) {
				$chunk = fread( $stream, min( 65536, $remaining ) );
				if ( false === $chunk || '' === $chunk ) {
					break;
				}
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary media.
				$remaining -= strlen( $chunk );
			}
		}
		fclose( $stream );
		exit;
	}

	public static function byte_range( $header, $size ) {
		if ( '' === $header ) {
			return array( 0, $size - 1, false );
		}

		if ( ! preg_match( '/^bytes=([0-9]*)-([0-9]*)$/D', $header, $parts ) || ( '' === $parts[1] && '' === $parts[2] ) ) {
			return null;
		}

		if ( '' === $parts[1] ) {
			$suffix = (int) $parts[2];
			return $suffix > 0 ? array( max( 0, $size - $suffix ), $size - 1, true ) : null;
		}

		$start = (int) $parts[1];
		$end   = '' === $parts[2] ? $size - 1 : min( (int) $parts[2], $size - 1 );

		return $start <= $end ? array( $start, $end, true ) : null;
	}
}
