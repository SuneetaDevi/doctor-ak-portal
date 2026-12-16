<?php
/**
 * Minimal reader for Excel .xlsx files (the first worksheet's cell values).
 *
 * @package DoctorAKPortal\Includes
 */

namespace DoctorAKPortal\Includes;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Xlsx_Reader
 *
 * Labs send price lists as Excel files. An .xlsx is a zip of XML parts; this
 * reads the first worksheet (in the workbook's own order) with PHP's
 * ZipArchive and SimpleXML — no extra library. Shared strings, inline
 * strings, numbers and booleans come back as text; formulas as their last
 * saved value. Formatting, merged cells and other sheets are ignored.
 */
class Xlsx_Reader {

	/**
	 * Largest uncompressed worksheet read (bytes) — a guard against zip bombs.
	 */
	const MAX_XML_BYTES = 52428800;

	/**
	 * Most rows read.
	 */
	const MAX_ROWS = 20000;

	/**
	 * Reads the first worksheet.
	 *
	 * @param string $path Path to the .xlsx file.
	 * @return array|\WP_Error Rows keyed by spreadsheet row number (1-based), each a list of cell strings.
	 */
	public static function rows( $path ) {
		if ( ! class_exists( '\ZipArchive' ) || ! function_exists( 'simplexml_load_string' ) ) {
			return new \WP_Error( 'doctor_ak_xlsx_unsupported', __( 'This server can’t read Excel files. Please save the file as “CSV UTF-8” in Excel and upload that.', 'doctor-ak-portal' ) );
		}

		$zip = new \ZipArchive();

		if ( true !== $zip->open( $path ) ) {
			return new \WP_Error( 'doctor_ak_xlsx_invalid', __( 'That doesn’t look like an Excel (.xlsx) file. Please check the file, or save it as “CSV UTF-8” and upload that.', 'doctor-ak-portal' ) );
		}

		$sheet_path = self::first_sheet_path( $zip );
		$sheet_xml  = '' !== $sheet_path ? self::read_part( $zip, $sheet_path ) : '';

		if ( '' === $sheet_xml ) {
			$zip->close();
			return new \WP_Error( 'doctor_ak_xlsx_empty', __( 'We couldn’t find a worksheet in that Excel file.', 'doctor-ak-portal' ) );
		}

		$strings = self::shared_strings( self::read_part( $zip, 'xl/sharedStrings.xml' ) );
		$zip->close();

		$previous = libxml_use_internal_errors( true );
		$xml      = simplexml_load_string( $sheet_xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT );
		libxml_use_internal_errors( $previous );

		if ( ! $xml || ! isset( $xml->sheetData ) ) {
			return new \WP_Error( 'doctor_ak_xlsx_invalid', __( 'That Excel file couldn’t be read. Please save it as “CSV UTF-8” and upload that.', 'doctor-ak-portal' ) );
		}

		$rows = array();
		$next = 1;

		foreach ( $xml->sheetData->row as $row ) {
			$number = isset( $row['r'] ) ? (int) $row['r'] : $next;
			$next   = $number + 1;
			$cells  = array();
			$col    = 0;

			foreach ( $row->c as $cell ) {
				$index = isset( $cell['r'] ) ? self::column_index( (string) $cell['r'] ) : $col;
				$col   = $index + 1;

				$cells[ $index ] = self::cell_value( $cell, $strings );
			}

			if ( ! $cells ) {
				continue;
			}

			// Fill the gaps left by empty cells, so columns line up.
			$line = array_fill( 0, max( array_keys( $cells ) ) + 1, '' );

			foreach ( $cells as $index => $value ) {
				$line[ $index ] = $value;
			}

			$rows[ $number ] = $line;

			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}
		}

		return $rows;
	}

	/**
	 * The first worksheet's path inside the zip.
	 *
	 * @param \ZipArchive $zip Open archive.
	 * @return string
	 */
	private static function first_sheet_path( \ZipArchive $zip ) {
		$workbook = self::xml( self::read_part( $zip, 'xl/workbook.xml' ) );
		$rels     = self::xml( self::read_part( $zip, 'xl/_rels/workbook.xml.rels' ) );

		if ( $workbook && $rels && isset( $workbook->sheets->sheet[0] ) ) {
			$attrs = $workbook->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' );
			$rid   = isset( $attrs['id'] ) ? (string) $attrs['id'] : '';

			foreach ( $rels->Relationship as $rel ) {
				if ( (string) $rel['Id'] === $rid ) {
					$target = ltrim( (string) $rel['Target'], '/' );

					return 0 === strpos( $target, 'xl/' ) ? $target : 'xl/' . $target;
				}
			}
		}

		return false !== $zip->locateName( 'xl/worksheets/sheet1.xml' ) ? 'xl/worksheets/sheet1.xml' : '';
	}

	/**
	 * A part's XML text, or '' (missing, or too large).
	 *
	 * @param \ZipArchive $zip  Open archive.
	 * @param string      $name Part path.
	 * @return string
	 */
	private static function read_part( \ZipArchive $zip, $name ) {
		$stat = $zip->statName( $name );

		if ( ! $stat || $stat['size'] > self::MAX_XML_BYTES ) {
			return '';
		}

		$data = $zip->getFromName( $name );

		return false === $data ? '' : $data;
	}

	/**
	 * Parses XML text safely (no network, no entities expanded from outside).
	 *
	 * @param string $text XML.
	 * @return \SimpleXMLElement|null
	 */
	private static function xml( $text ) {
		if ( '' === $text ) {
			return null;
		}

		$previous = libxml_use_internal_errors( true );
		$xml      = simplexml_load_string( $text, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $previous );

		return $xml ? $xml : null;
	}

	/**
	 * The shared-strings table.
	 *
	 * @param string $text sharedStrings.xml.
	 * @return string[]
	 */
	private static function shared_strings( $text ) {
		$xml = self::xml( $text );
		$out = array();

		if ( ! $xml ) {
			return $out;
		}

		foreach ( $xml->si as $si ) {
			$out[] = self::rich_text( $si );
		}

		return $out;
	}

	/**
	 * Text of a string item: plain <t>, or rich-text runs <r><t>.
	 *
	 * @param \SimpleXMLElement $node <si> or <is>.
	 * @return string
	 */
	private static function rich_text( \SimpleXMLElement $node ) {
		if ( isset( $node->t ) ) {
			return (string) $node->t;
		}

		$text = '';

		foreach ( $node->r as $run ) {
			$text .= (string) $run->t;
		}

		return $text;
	}

	/**
	 * One cell's value as text.
	 *
	 * @param \SimpleXMLElement $cell    <c>.
	 * @param string[]          $strings Shared strings.
	 * @return string
	 */
	private static function cell_value( \SimpleXMLElement $cell, array $strings ) {
		$type = isset( $cell['t'] ) ? (string) $cell['t'] : 'n';

		if ( 'inlineStr' === $type ) {
			return isset( $cell->is ) ? trim( self::rich_text( $cell->is ) ) : '';
		}

		$value = isset( $cell->v ) ? (string) $cell->v : '';

		if ( 's' === $type ) {
			return isset( $strings[ (int) $value ] ) ? trim( $strings[ (int) $value ] ) : '';
		}

		if ( 'b' === $type ) {
			return '1' === $value ? 'yes' : 'no';
		}

		// Numbers: drop float noise Excel stores (1499.9999999999998 → 1500).
		if ( 'n' === $type && is_numeric( $value ) && false !== strpos( $value, '.' ) ) {
			return (string) ( round( (float) $value, 6 ) + 0 );
		}

		return trim( $value );
	}

	/**
	 * Zero-based column index of a cell reference ("C7" → 2).
	 *
	 * @param string $ref Cell reference.
	 * @return int
	 */
	private static function column_index( $ref ) {
		$letters = preg_replace( '/[^A-Z]/', '', strtoupper( $ref ) );
		$index   = 0;

		for ( $i = 0, $n = strlen( $letters ); $i < $n; $i++ ) {
			$index = $index * 26 + ( ord( $letters[ $i ] ) - 64 );
		}

		return max( 0, $index - 1 );
	}
}
