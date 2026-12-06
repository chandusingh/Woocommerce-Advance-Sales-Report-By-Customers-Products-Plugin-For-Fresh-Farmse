<?php
defined( 'ABSPATH' ) || exit;

/**
 * CSV and native Excel (.xlsx) export. The .xlsx is written directly with ZipArchive,
 * so no external library is needed. If ZipArchive is missing, an Excel-readable
 * SpreadsheetML (.xls) file is sent instead.
 */
class WCSCR_Exporter {

	public static function send( array $report, $format, $title, $range_label ) {
		$cols = $report['columns'];
		$rows = $report['rows'];
		$base = sanitize_file_name( strtolower( str_replace( ' ', '-', $title ) ) . '-' . wp_date( 'Y-m-d-His' ) );

		nocache_headers();
		if ( 'xlsx' === $format ) {
			if ( class_exists( 'ZipArchive' ) ) {
				self::xlsx( $cols, $rows, $report['summary'] ?? array(), $title, $range_label, $base . '.xlsx' );
			} else {
				self::xml_xls( $cols, $rows, $base . '.xls' );
			}
		} else {
			self::csv( $cols, $rows, $base . '.csv' );
		}
		exit;
	}

	/* ---------------------------- CSV ---------------------------- */

	private static function csv( array $cols, array $rows, $filename ) {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel shows ₹ and Hindi text correctly.
		fputcsv( $out, array_map( fn( $c ) => $c[0], $cols ) );
		foreach ( $rows as $r ) {
			$line = array();
			foreach ( $cols as $k => $c ) {
				$line[] = self::csv_safe( $r[ $k ] ?? '', $c[1] );
			}
			fputcsv( $out, $line );
		}
		fclose( $out );
	}

	/** Stop spreadsheet formula injection without breaking phone numbers like +91... */
	private static function csv_safe( $v, $type ) {
		if ( in_array( $type, array( 'int', 'number', 'money' ), true ) && is_numeric( $v ) ) {
			return $v;
		}
		$v = (string) $v;
		if ( '' !== $v && ( in_array( $v[0], array( '=', '@', "\t", "\r" ), true ) || ( in_array( $v[0], array( '+', '-' ), true ) && ! preg_match( '/^[+\-][\d\s()\-]+$/', $v ) ) ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	/* ---------------------------- XLSX ---------------------------- */

	private static function xlsx( array $cols, array $rows, array $summary, $title, $range_label, $filename ) {
		$tmp = wp_tempnam( 'wcscr-xlsx' );
		$zip = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );

		$zip->addFromString(
			'[Content_Types].xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
			'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
			'<Default Extension="xml" ContentType="application/xml"/>' .
			'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
			'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
			'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
			'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
			'</Types>'
		);
		$zip->addFromString(
			'_rels/.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
			'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
			'</Relationships>'
		);
		$zip->addFromString(
			'xl/workbook.xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
			'<sheets><sheet name="Report" sheetId="1" r:id="rId1"/><sheet name="Summary" sheetId="2" r:id="rId2"/></sheets>' .
			'</workbook>'
		);
		$zip->addFromString(
			'xl/_rels/workbook.xml.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
			'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
			'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>' .
			'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
			'</Relationships>'
		);
		// Styles: 0 default, 1 bold header with fill, 2 money (0.00), 3 bold.
		$zip->addFromString(
			'xl/styles.xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
			'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>' .
			'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>' .
			'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>' .
			'<fill><patternFill patternType="solid"><fgColor rgb="FFE8F5E9"/><bgColor indexed="64"/></patternFill></fill></fills>' .
			'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' .
			'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
			'<cellXfs count="4">' .
			'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' .
			'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>' .
			'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' .
			'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .
			'</cellXfs>' .
			'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' .
			'</styleSheet>'
		);

		// Sheet 1: data.
		$keys  = array_keys( $cols );
		$xml   = array();
		$xml[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$xml[] = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		$xml[] = '<cols>';
		foreach ( $keys as $i => $k ) {
			$w     = in_array( $k, array( 'address', 'shipping', 'numbers', 'product', 'variation' ), true ) ? 40 : ( in_array( $k, array( 'name', 'email' ), true ) ? 26 : 16 );
			$xml[] = '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . $w . '" customWidth="1"/>';
		}
		$xml[] = '</cols><sheetData>';
		$xml[] = self::xlsx_row( 1, array_map( fn( $c ) => $c[0], array_values( $cols ) ), array(), 1 );
		$n     = 2;
		foreach ( $rows as $r ) {
			$vals  = array();
			$types = array();
			foreach ( $cols as $k => $c ) {
				$vals[]  = $r[ $k ] ?? '';
				$types[] = $c[1];
			}
			$xml[] = self::xlsx_row( $n++, $vals, $types, 0 );
		}
		$last  = self::col_letter( count( $keys ) ) . max( 1, $n - 1 );
		$xml[] = '</sheetData><autoFilter ref="A1:' . $last . '"/></worksheet>';
		$zip->addFromString( 'xl/worksheets/sheet1.xml', implode( '', $xml ) );

		// Sheet 2: summary.
		$s   = array();
		$s[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$s[] = '<cols><col min="1" max="1" width="28" customWidth="1"/><col min="2" max="2" width="40" customWidth="1"/></cols><sheetData>';
		$s[] = self::xlsx_row( 1, array( $title ), array(), 3 );
		$s[] = self::xlsx_row( 2, array( 'Period', $range_label ), array(), 0 );
		$s[] = self::xlsx_row( 3, array( 'Generated', wp_date( 'Y-m-d H:i' ) ), array(), 0 );
		$i   = 5;
		foreach ( $summary as $label => $val ) {
			$s[] = self::xlsx_row( $i++, array( $label, $val[0] ), array( 'text', $val[1] ), 0 );
		}
		$i++;
		$s[] = self::xlsx_row( $i, array( 'Plugin by Asha Webtech IT Solution Private Limited – ashawebtechitsolutions.com' ), array(), 0 );
		$s[] = '</sheetData></worksheet>';
		$zip->addFromString( 'xl/worksheets/sheet2.xml', implode( '', $s ) );

		$zip->close();

		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore
		@unlink( $tmp ); // phpcs:ignore
	}

	private static function xlsx_row( $n, array $vals, array $types, $style ) {
		$out = '<row r="' . $n . '">';
		foreach ( array_values( $vals ) as $i => $v ) {
			$ref  = self::col_letter( $i + 1 ) . $n;
			$type = $types[ $i ] ?? 'text';
			if ( in_array( $type, array( 'int', 'number', 'money' ), true ) && is_numeric( $v ) && '' !== $v ) {
				$st   = 'money' === $type ? 2 : $style;
				$out .= '<c r="' . $ref . '"' . ( $st ? ' s="' . $st . '"' : '' ) . '><v>' . ( 0 + $v ) . '</v></c>';
			} else {
				$v = (string) $v;
				if ( '' === $v ) {
					continue;
				}
				$out .= '<c r="' . $ref . '" t="inlineStr"' . ( $style ? ' s="' . $style . '"' : '' ) . '><is><t xml:space="preserve">' . self::x( $v ) . '</t></is></c>';
			}
		}
		return $out . '</row>';
	}

	private static function col_letter( $n ) {
		$s = '';
		while ( $n > 0 ) {
			$m = ( $n - 1 ) % 26;
			$s = chr( 65 + $m ) . $s;
			$n = intdiv( $n - 1, 26 );
		}
		return $s;
	}

	private static function x( $v ) {
		$v = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v );
		return htmlspecialchars( (string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/* --------------------- Fallback SpreadsheetML --------------------- */

	private static function xml_xls( array $cols, array $rows, $filename ) {
		header( 'Content-Type: application/vnd.ms-excel; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>';
		echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Report"><Table>';
		echo '<Row>';
		foreach ( $cols as $c ) {
			echo '<Cell><Data ss:Type="String">' . self::x( $c[0] ) . '</Data></Cell>'; // phpcs:ignore
		}
		echo '</Row>';
		foreach ( $rows as $r ) {
			echo '<Row>';
			foreach ( $cols as $k => $c ) {
				$v   = $r[ $k ] ?? '';
				$num = in_array( $c[1], array( 'int', 'number', 'money' ), true ) && is_numeric( $v );
				echo '<Cell><Data ss:Type="' . ( $num ? 'Number' : 'String' ) . '">' . self::x( (string) $v ) . '</Data></Cell>'; // phpcs:ignore
			}
			echo '</Row>';
		}
		echo '</Table></Worksheet></Workbook>';
	}
}
