<?php
/**
 * Protected upload folder for knowledge files.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * wp-content/uploads/boltchat-private/ with deny-all rules and random file names.
 */
final class PrivateStorage {

	/**
	 * Absolute directory with trailing slash.
	 */
	public static function dir(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'boltchat-private/';
	}

	/**
	 * Create the folder and its protection files.
	 */
	public static function ensure(): bool {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			'.htaccess'  => "# BoltChat AI: never serve these files.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return true;
	}

	/**
	 * Absolute path for a stored relative name, or null if it escapes the folder.
	 *
	 * @param string $relative Stored name.
	 */
	public static function path( string $relative ): ?string {
		$name = basename( $relative );
		if ( '' === $name || ! preg_match( '/^[a-f0-9]{32}\.(txt|pdf)$/', $name ) ) {
			return null;
		}
		return self::dir() . $name;
	}

	/**
	 * Store an uploaded temp file with a random name.
	 *
	 * @param string $tmp_path Temp path.
	 * @param string $ext      txt|pdf.
	 * @return string|null Stored relative name.
	 */
	public static function store( string $tmp_path, string $ext ): ?string {
		if ( ! self::ensure() ) {
			return null;
		}
		$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		$dest = self::dir() . $name;
		$ok   = is_uploaded_file( $tmp_path ) ? move_uploaded_file( $tmp_path, $dest ) : copy( $tmp_path, $dest );
		return $ok ? $name : null;
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $relative Stored name.
	 */
	public static function delete( string $relative ): void {
		$path = self::path( $relative );
		if ( $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Remove the whole folder (uninstall).
	 */
	public static function destroy(): void {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '{,.}*', GLOB_BRACE ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
