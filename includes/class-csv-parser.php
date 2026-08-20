<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * RFC 4180 CSV parser with quoted fields, escaped double-quotes,
 * and auto delimiter detection (comma, semicolon, tab).
 * Same approach as the anupress-tools csv-json converter.
 */
class Anupress_BMU_CSV_Parser {

	public static function parse_file( $path ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'abmu_csv_unreadable', __( 'CSV file is not readable.', 'bulk-media-uploader-anupress' ) );
		}
		$raw = file_get_contents( $path );
		if ( $raw === false ) {
			return new WP_Error( 'abmu_csv_read_fail', __( 'Could not read CSV file.', 'bulk-media-uploader-anupress' ) );
		}
		// Strip UTF-8 BOM if present.
		if ( substr( $raw, 0, 3 ) === "\xEF\xBB\xBF" ) {
			$raw = substr( $raw, 3 );
		}
		return self::parse_string( $raw );
	}

	public static function parse_string( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		if ( trim( $text ) === '' ) {
			return new WP_Error( 'abmu_csv_empty', __( 'CSV file is empty.', 'bulk-media-uploader-anupress' ) );
		}

		$delim = self::detect_delimiter( $text );
		$rows  = self::tokenize( $text, $delim );

		if ( count( $rows ) < 1 ) {
			return new WP_Error( 'abmu_csv_no_rows', __( 'CSV file has no rows.', 'bulk-media-uploader-anupress' ) );
		}

		$headers = array_map( 'trim', array_shift( $rows ) );
		if ( empty( $headers ) || ( count( $headers ) === 1 && $headers[0] === '' ) ) {
			return new WP_Error( 'abmu_csv_no_headers', __( 'CSV file has no header row.', 'bulk-media-uploader-anupress' ) );
		}

		$data = array();
		foreach ( $rows as $row ) {
			if ( count( $row ) === 1 && trim( $row[0] ) === '' ) continue; // skip blank lines
			$assoc = array();
			foreach ( $headers as $i => $h ) {
				$assoc[ $h ] = isset( $row[ $i ] ) ? $row[ $i ] : '';
			}
			$data[] = $assoc;
		}

		return array(
			'headers'   => $headers,
			'rows'      => $data,
			'delimiter' => $delim,
		);
	}

	private static function detect_delimiter( $text ) {
		$sample     = substr( $text, 0, 8192 );
		$candidates = array( ',', ';', "\t" );
		$best       = ',';
		$best_count = 0;
		foreach ( $candidates as $d ) {
			$c = substr_count( $sample, $d );
			if ( $c > $best_count ) {
				$best_count = $c;
				$best       = $d;
			}
		}
		return $best;
	}

	private static function tokenize( $text, $delim ) {
		$rows    = array();
		$field   = '';
		$row     = array();
		$in_quot = false;
		$len     = strlen( $text );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( $in_quot ) {
				if ( $ch === '"' ) {
					if ( $i + 1 < $len && $text[ $i + 1 ] === '"' ) {
						$field .= '"';
						$i++;
					} else {
						$in_quot = false;
					}
				} else {
					$field .= $ch;
				}
			} else {
				if ( $ch === '"' ) {
					$in_quot = true;
				} elseif ( $ch === $delim ) {
					$row[]  = $field;
					$field  = '';
				} elseif ( $ch === "\n" ) {
					$row[]  = $field;
					$rows[] = $row;
					$row    = array();
					$field  = '';
				} else {
					$field .= $ch;
				}
			}
		}
		// Flush trailing field / row.
		if ( $field !== '' || ! empty( $row ) ) {
			$row[]  = $field;
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Escape a value for output in a CSV row (used for the report download).
	 */
	public static function escape( $value ) {
		$value = (string) $value;
		if ( strpbrk( $value, ",\"\n\r" ) !== false ) {
			$value = '"' . str_replace( '"', '""', $value ) . '"';
		}
		return $value;
	}

	public static function rows_to_csv( array $headers, array $rows ) {
		$out = implode( ',', array_map( array( __CLASS__, 'escape' ), $headers ) ) . "\n";
		foreach ( $rows as $r ) {
			$line = array();
			foreach ( $headers as $h ) {
				$line[] = self::escape( isset( $r[ $h ] ) ? $r[ $h ] : '' );
			}
			$out .= implode( ',', $line ) . "\n";
		}
		return $out;
	}
}
