<?php
/**
 * Text extraction from uploaded TXT and PDF files.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge\Extractors;

use StackBolt\BoltChat\Knowledge\Normalizer;

defined( 'ABSPATH' ) || exit;

/**
 * TXT is read directly; PDF uses the bundled, prefixed smalot/pdfparser (text layer only, no OCR).
 */
final class FileExtractor {

	public const MAX_BYTES = 10485760;

	/**
	 * Whether PDF parsing is available.
	 */
	public static function pdf_supported(): bool {
		return class_exists( '\\StackBolt\\BoltChat\\Vendor\\Smalot\\PdfParser\\Parser' );
	}

	/**
	 * Extract text.
	 *
	 * @param string $path Absolute path.
	 * @param string $type file_txt|file_pdf.
	 * @return array{ok: bool, text: string, code: string, message: string}
	 */
	public static function extract( string $path, string $type ): array {
		if ( ! is_readable( $path ) ) {
			return self::fail( 'not_found', 'The stored file is missing.' );
		}
		if ( filesize( $path ) > self::MAX_BYTES ) {
			return self::fail( 'too_large', 'File is larger than 10 MB.' );
		}
		if ( 'file_txt' === $type ) {
			$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$text = Normalizer::normalize( $text );
			return '' === $text ? self::fail( 'empty_content', 'The file has no text.' ) : self::ok( $text );
		}
		if ( 'file_pdf' === $type ) {
			if ( ! self::pdf_supported() ) {
				return self::fail( 'not_supported', 'PDF parsing library is not available in this build.' );
			}
			try {
				$config = new \StackBolt\BoltChat\Vendor\Smalot\PdfParser\Config();
				$config->setRetainImageContent( false );
				$config->setDecodeMemoryLimit( 64 * 1024 * 1024 );
				$parser = new \StackBolt\BoltChat\Vendor\Smalot\PdfParser\Parser( array(), $config );
				$pdf    = $parser->parseFile( $path );
				$pages  = array();
				foreach ( $pdf->getPages() as $page ) {
					$pages[] = $page->getText();
				}
				$text = Normalizer::normalize( implode( "\n\n", $pages ) );
			} catch ( \Throwable $e ) {
				return self::fail( 'parse_failed', 'Could not read this PDF. Scanned PDFs without a text layer are not supported.' );
			}
			return '' === $text ? self::fail( 'empty_content', 'No text layer found (scanned PDF?).' ) : self::ok( $text );
		}
		return self::fail( 'not_supported', 'Unsupported file type.' );
	}

	/**
	 * Success.
	 *
	 * @param string $text Text.
	 * @return array{ok: bool, text: string, code: string, message: string}
	 */
	private static function ok( string $text ): array {
		return array(
			'ok'      => true,
			'text'    => $text,
			'code'    => 'ok',
			'message' => '',
		);
	}

	/**
	 * Failure.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return array{ok: bool, text: string, code: string, message: string}
	 */
	private static function fail( string $code, string $message ): array {
		return array(
			'ok'      => false,
			'text'    => '',
			'code'    => $code,
			'message' => $message,
		);
	}
}
