<?php
/**
 * Writes simple Excel files.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * An Excel workbook (.xlsx) with text, numbers, dates and sums in pounds.
 *
 * Text is always stored as text, so nothing in it can run as a formula.
 */
final class Xlsx {

	/**
	 * Cell styles, in the order of the cellXfs in styles().
	 */
	private const STYLES = array( 'text', 'title', 'heading', 'heading_right', 'number', 'money', 'date', 'total', 'total_number', 'total_money' );

	/**
	 * Sheets added so far.
	 *
	 * @var array<int, array{name: string, xml: string}>
	 */
	private array $sheets = array();

	/**
	 * A text cell.
	 *
	 * @param string $value Text.
	 * @param string $style One of STYLES.
	 * @return array<string, mixed>
	 */
	public static function text( string $value, string $style = 'text' ): array {
		return array(
			'text'  => $value,
			'style' => $style,
		);
	}

	/**
	 * A whole number.
	 *
	 * @param int    $value   Number.
	 * @param string $style   One of STYLES.
	 * @param string $formula Formula that gives the number, without "=".
	 * @return array<string, mixed>
	 */
	public static function number( int $value, string $style = 'number', string $formula = '' ): array {
		return array(
			'number'  => (string) $value,
			'style'   => $style,
			'formula' => $formula,
		);
	}

	/**
	 * An amount in pounds.
	 *
	 * @param float  $value   Amount.
	 * @param string $style   One of STYLES.
	 * @param string $formula Formula that gives the amount, without "=".
	 * @return array<string, mixed>
	 */
	public static function money( float $value, string $style = 'money', string $formula = '' ): array {
		return array(
			'number'  => number_format( $value, 2, '.', '' ),
			'style'   => $style,
			'formula' => $formula,
		);
	}

	/**
	 * A date, or an empty cell.
	 *
	 * @param string $value Date as Y-m-d, or ''.
	 * @return array<string, mixed>
	 */
	public static function date( string $value ): array {
		$time = '' === $value ? false : strtotime( $value . ' 00:00:00 UTC' );

		// Excel counts days, and 1 January 1970 is day 25569.
		return false === $time ? self::text( '' ) : array(
			'number' => (string) ( intdiv( $time, DAY_IN_SECONDS ) + 25569 ),
			'style'  => 'date',
		);
	}

	/**
	 * Add a sheet.
	 *
	 * @param string                                       $name    Name, at most 31 characters.
	 * @param array<int, int>                              $widths  Width of each column, in characters.
	 * @param array<int, array<int, array<string, mixed>>> $rows    Rows of cells.
	 * @param bool                                         $is_list Whether it is a list: headings in the first row, a total in the last. Keeps the headings in view and adds filters.
	 * @return void
	 */
	public function add_sheet( string $name, array $widths, array $rows, bool $is_list = false ): void {
		$xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0"' . ( $this->sheets ? '' : ' tabSelected="1"' ) . '>';
		if ( $is_list ) {
			$xml .= '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>';
		}
		$xml .= '</sheetView></sheetViews><cols>';
		foreach ( array_values( $widths ) as $index => $width ) {
			$xml .= sprintf( '<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $index + 1, $width );
		}
		$xml .= '</cols><sheetData>';
		foreach ( array_values( $rows ) as $index => $cells ) {
			$xml .= '<row r="' . ( $index + 1 ) . '">';
			foreach ( array_values( $cells ) as $column => $cell ) {
				$xml .= self::cell( self::column( $column ) . ( $index + 1 ), $cell );
			}
			$xml .= '</row>';
		}
		$xml .= '</sheetData>';
		if ( $is_list && count( $rows ) > 2 ) {
			$xml .= '<autoFilter ref="A1:' . self::column( count( $widths ) - 1 ) . ( count( $rows ) - 1 ) . '"/>';
		}
		$xml .= '<pageSetup paperSize="9" orientation="' . ( $is_list ? 'landscape' : 'portrait' ) . '" fitToHeight="0"/></worksheet>';

		$this->sheets[] = array(
			'name' => $name,
			'xml'  => $xml,
		);
	}

	/**
	 * Send the workbook to the browser.
	 *
	 * @param string $filename File name.
	 * @return bool False when it could not be made, and nothing was sent.
	 */
	public function download( string $filename ): bool {
		$content = $this->content();
		if ( '' === $content ) {
			return false;
		}

		// Anything printed before the file, such as by another plugin, would damage it.
		while ( ob_get_level() > 0 && ob_end_clean() ) {
			continue;
		}

		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $content ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A binary file.

		return true;
	}

	/**
	 * The workbook as a file.
	 *
	 * @return string '' when it could not be made.
	 */
	private function content(): string {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return '';
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$path = wp_tempnam( 'be-crm-xlsx' );
		$zip  = new \ZipArchive();
		if ( ! $path || true !== $zip->open( $path, \ZipArchive::OVERWRITE ) ) {
			return '';
		}
		foreach ( $this->parts() as $name => $xml ) {
			$zip->addFromString( $name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . $xml );
		}
		$content = $zip->close() ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file.
		wp_delete_file( $path );

		return (string) $content;
	}

	/**
	 * The files inside the workbook.
	 *
	 * @return array<string, string> Name => XML.
	 */
	private function parts(): array {
		$package = 'http://schemas.openxmlformats.org/package/2006/';
		$office  = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
		$type    = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
		$types   = '';
		$sheets  = '';
		$links   = '';
		$parts   = array();
		foreach ( $this->sheets as $index => $sheet ) {
			$number  = $index + 1;
			$types  .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="' . $type . 'worksheet+xml"/>';
			$sheets .= '<sheet name="' . self::escape( $sheet['name'] ) . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';
			$links  .= '<Relationship Id="rId' . $number . '" Type="' . $office . '/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';

			$parts[ 'xl/worksheets/sheet' . $number . '.xml' ] = $sheet['xml'];
		}

		return array(
			'[Content_Types].xml'        => '<Types xmlns="' . $package . 'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="' . $type . 'sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $type . 'styles+xml"/>' . $types . '</Types>',
			'_rels/.rels'                => '<Relationships xmlns="' . $package . 'relationships"><Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
			'xl/workbook.xml'            => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="' . $office . '"><sheets>' . $sheets . '</sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . $package . 'relationships">' . $links . '<Relationship Id="rId' . ( count( $this->sheets ) + 1 ) . '" Type="' . $office . '/styles" Target="styles.xml"/></Relationships>',
			'xl/styles.xml'              => self::styles(),
		) + $parts;
	}

	/**
	 * Fonts, fills and number formats.
	 *
	 * @return string XML.
	 */
	private static function styles(): string {
		$xf = static fn( int $format, int $font = 0, int $fill = 0, int $border = 0, bool $is_right = false ): string => sprintf(
			'<xf numFmtId="%d" fontId="%d" fillId="%d" borderId="%d" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"%s',
			$format,
			$font,
			$fill,
			$border,
			$is_right ? ' applyAlignment="1"><alignment horizontal="right"/></xf>' : '/>'
		);

		return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;£&quot;#,##0.00;-&quot;£&quot;#,##0.00"/><numFmt numFmtId="165" formatCode="d\ mmm\ yyyy"/></numFmts>'
			. '<fonts count="3"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="16"/><name val="Calibri"/><family val="2"/></font></fonts>'
			// Excel keeps the first two fills for itself.
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF1F3F6"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top style="thin"><color auto="1"/></top><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="' . count( self::STYLES ) . '">'
			. $xf( 0 ) . $xf( 0, 2 ) . $xf( 0, 1, 2 ) . $xf( 0, 1, 2, 0, true ) . $xf( 3 ) . $xf( 164 ) . $xf( 165 )
			. $xf( 0, 1, 0, 1 ) . $xf( 3, 1, 0, 1 ) . $xf( 164, 1, 0, 1 )
			. '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
	}

	/**
	 * One cell.
	 *
	 * @param string               $reference Such as B2.
	 * @param array<string, mixed> $cell      From text(), number(), money() or date().
	 * @return string XML.
	 */
	private static function cell( string $reference, array $cell ): string {
		$open = '<c r="' . $reference . '" s="' . (int) array_search( $cell['style'], self::STYLES, true ) . '"';
		if ( isset( $cell['number'] ) ) {
			$formula = (string) ( $cell['formula'] ?? '' );
			return $open . '>' . ( '' !== $formula ? '<f>' . self::escape( $formula ) . '</f>' : '' ) . '<v>' . $cell['number'] . '</v></c>';
		}

		return '' === $cell['text'] ? $open . '/>' : $open . ' t="inlineStr"><is><t xml:space="preserve">' . self::escape( $cell['text'] ) . '</t></is></c>';
	}

	/**
	 * Letters of a column.
	 *
	 * @param int $index Column number, from 0. At most 25.
	 * @return string
	 */
	private static function column( int $index ): string {
		return chr( 65 + $index );
	}

	/**
	 * Text for XML, without characters that XML does not allow.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8' );
	}
}
