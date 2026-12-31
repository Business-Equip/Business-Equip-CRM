<?php
/**
 * Builds an email: placeholders, the statement of invoices and attachments.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Turns what was typed on the email form into an email in RFC 822 format.
 */
final class Email_Message {

	/**
	 * Placeholder for the table of invoices.
	 */
	public const STATEMENT = '{statement}';

	/**
	 * Placeholder for the total of that table.
	 */
	public const OUTSTANDING = '{outstanding}';

	/**
	 * Placeholders filled in from the recipient.
	 *
	 * @param array{name: string, first_name: string} $recipient    Recipient.
	 * @param string                                  $organisation Name of the organisation the email is about.
	 * @return array<string, string> Placeholder => value.
	 */
	public static function placeholders( array $recipient, string $organisation ): array {
		return array(
			// An organisation's own address has no first name: "Hello there".
			'{first_name}'   => '' !== $recipient['first_name'] ? $recipient['first_name'] : __( 'there', 'business-equip-crm' ),
			'{name}'         => $recipient['name'],
			'{organisation}' => $organisation,
			'{date}'         => wp_date( 'j F Y' ),
		);
	}

	/**
	 * Totals of the invoices on a statement, by currency.
	 *
	 * @param array<int, array<string, mixed>>                   $invoices Invoices.
	 * @param array<int, array{currency: string, amount: float}> $credits  Unused credit notes.
	 * @return array<string, array{due: float, credit: float, balance: float}>
	 */
	private static function totals( array $invoices, array $credits ): array {
		$totals = array();
		foreach ( $invoices as $invoice ) {
			$totals[ $invoice['currency'] ]       ??= array(
				'due'    => 0.0,
				'credit' => 0.0,
			);
			$totals[ $invoice['currency'] ]['due'] += $invoice['due'];
		}
		foreach ( $credits as $credit ) {
			if ( isset( $totals[ $credit['currency'] ] ) ) {
				$totals[ $credit['currency'] ]['credit'] += $credit['amount'];
			}
		}
		foreach ( $totals as &$total ) {
			$total['balance'] = round( $total['due'] - $total['credit'], 2 );
		}
		unset( $total );

		return $totals;
	}

	/**
	 * The amounts outstanding as text, e.g. £120.00.
	 *
	 * @param array<int, array<string, mixed>>                   $invoices Invoices.
	 * @param array<int, array{currency: string, amount: float}> $credits  Unused credit notes.
	 * @return string
	 */
	public static function outstanding( array $invoices, array $credits ): string {
		$amounts = array();
		foreach ( self::totals( $invoices, $credits ) as $currency => $total ) {
			$amounts[] = Xero_Accounts::money( $total['balance'], $currency );
		}

		return implode( ' + ', $amounts );
	}

	/**
	 * The statement's rows and the lines under it.
	 *
	 * @param array<int, array<string, mixed>>                   $invoices Invoices.
	 * @param array<int, array{currency: string, amount: float}> $credits  Unused credit notes.
	 * @return array{head: string[], rows: array<int, string[]>, sums: array<int, array{0: string, 1: string}>}
	 */
	private static function statement( array $invoices, array $credits ): array {
		$date = static fn( string $value ): string => '' === $value ? '' : (string) mysql2date( 'j M Y', $value );
		$rows = array();
		foreach ( $invoices as $invoice ) {
			$due    = $date( $invoice['due_date'] );
			$rows[] = array(
				(string) $invoice['number'],
				$date( $invoice['date'] ),
				/* translators: %s: date. */
				Xero_Accounts::is_overdue( $invoice ) ? sprintf( __( '%s (overdue)', 'business-equip-crm' ), $due ) : $due,
				Xero_Accounts::money( $invoice['total'], $invoice['currency'] ),
				Xero_Accounts::money( $invoice['due'], $invoice['currency'] ),
			);
		}

		$sums = array();
		foreach ( self::totals( $invoices, $credits ) as $currency => $total ) {
			if ( $total['credit'] > 0 ) {
				$sums[] = array( __( 'Invoices outstanding', 'business-equip-crm' ), Xero_Accounts::money( $total['due'], $currency ) );
				$sums[] = array( __( 'Less credit notes not used yet', 'business-equip-crm' ), Xero_Accounts::money( -$total['credit'], $currency ) );
			}
			$sums[] = array( __( 'Total outstanding', 'business-equip-crm' ), Xero_Accounts::money( $total['balance'], $currency ) );
		}

		return array(
			'head' => array(
				__( 'Invoice', 'business-equip-crm' ),
				__( 'Date', 'business-equip-crm' ),
				__( 'Due date', 'business-equip-crm' ),
				__( 'Total', 'business-equip-crm' ),
				__( 'Outstanding', 'business-equip-crm' ),
			),
			'rows' => $rows,
			'sums' => $sums,
		);
	}

	/**
	 * The statement as an HTML table. Styles are inline because Gmail and Outlook drop others.
	 *
	 * @param array{head: string[], rows: array<int, string[]>, sums: array<int, array{0: string, 1: string}>} $statement Statement.
	 * @return string Escaped HTML.
	 */
	private static function statement_html( array $statement ): string {
		$cell = static function ( string $tag, string $text, bool $is_amount, string $style = '', int $span = 1 ): string {
			return sprintf(
				'<%1$s%2$s style="padding:6px 12px;border-bottom:1px solid #d0d5dd;text-align:%3$s;white-space:nowrap;%4$s">%5$s</%1$s>',
				$tag,
				$span > 1 ? ' colspan="' . $span . '"' : '',
				$is_amount ? 'right' : 'left',
				$style,
				esc_html( $text )
			);
		};

		$html = '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:16px 0;"><thead><tr>';
		foreach ( $statement['head'] as $index => $label ) {
			$html .= $cell( 'th', $label, $index > 2, 'background:#f2f4f7;' );
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $statement['rows'] as $row ) {
			$html .= '<tr>';
			foreach ( $row as $index => $text ) {
				$html .= $cell( 'td', $text, $index > 2 );
			}
			$html .= '</tr>';
		}
		foreach ( $statement['sums'] as $sum ) {
			$html .= '<tr>' . $cell( 'td', $sum[0], true, 'font-weight:bold;', 4 ) . $cell( 'td', $sum[1], true, 'font-weight:bold;' ) . '</tr>';
		}

		return $html . '</tbody></table>';
	}

	/**
	 * The statement for the plain text version of the email.
	 *
	 * @param array{head: string[], rows: array<int, string[]>, sums: array<int, array{0: string, 1: string}>} $statement Statement.
	 * @return string
	 */
	private static function statement_text( array $statement ): string {
		$lines = array( implode( ' | ', $statement['head'] ) );
		foreach ( $statement['rows'] as $row ) {
			$lines[] = implode( ' | ', $row );
		}
		foreach ( $statement['sums'] as $sum ) {
			$lines[] = $sum[0] . ': ' . $sum[1];
		}

		return implode( "\n", $lines );
	}

	/**
	 * Build the email.
	 *
	 * @param array{email: string, name: string, first_name: string}                                                         $recipient    Recipient.
	 * @param string                                                                                                         $organisation Name of the organisation the email is about.
	 * @param string                                                                                                         $subject      Subject, with placeholders.
	 * @param string                                                                                                         $body         Message as plain text, with placeholders.
	 * @param array{invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>} $account      Invoices and credit notes for the statement.
	 * @param array<string, string>                                                                                          $files        PDF files to attach: file name => contents.
	 * @return array{subject: string, text: string, message: string}|\WP_Error Final subject and plain text, and the whole email.
	 */
	public static function build( array $recipient, string $organisation, string $subject, string $body, array $account, array $files ) {
		$values                      = self::placeholders( $recipient, $organisation );
		$values[ self::OUTSTANDING ] = self::outstanding( $account['invoices'], $account['credits'] );

		$subject = strtr( $subject, array( self::STATEMENT => '' ) + $values );
		$text    = array();
		$html    = array();
		foreach ( explode( self::STATEMENT, $body ) as $part ) {
			$part   = strtr( $part, $values );
			$text[] = $part;
			// The table has its own space around it.
			$html[] = '' === trim( $part ) ? '' : '<div>' . nl2br( make_clickable( esc_html( trim( $part, "\n" ) ) ), false ) . '</div>';
		}
		$statement = self::statement( $account['invoices'], $account['credits'] );
		$text      = implode( self::statement_text( $statement ), $text );
		$html      = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;">' . implode( self::statement_html( $statement ), $html ) . '</div>';

		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';

		// Only used to write the email in the right format. It is never told to send.
		$mailer = new \PHPMailer\PHPMailer\PHPMailer( true );
		try {
			// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's names.
			$mailer->CharSet  = 'UTF-8';
			$mailer->Encoding = 'quoted-printable';
			$mailer->XMailer  = ' ';
			$mailer->setFrom( Gmail_Client::settings()['email'], '', false );
			$mailer->addAddress( $recipient['email'], $recipient['name'] );
			$mailer->isHTML( true );
			$mailer->Subject = $subject;
			$mailer->Body    = str_replace( "\n", "\r\n", $html );
			$mailer->AltBody = str_replace( "\n", "\r\n", $text );
			// phpcs:enable
			foreach ( $files as $name => $contents ) {
				$mailer->addStringAttachment( $contents, (string) $name, 'base64', 'application/pdf' );
			}
			$mailer->preSend();
			$message = $mailer->getSentMIMEMessage();
		} catch ( \PHPMailer\PHPMailer\Exception $exception ) {
			return new \WP_Error( 'be_crm_email_build', __( 'Sorry, the email could not be put together. Please check the email address and the message.', 'business-equip-crm' ) );
		}

		// Without a sender, Gmail fills in the mailbox's own name and address.
		list( $headers, $content ) = explode( "\r\n\r\n", $message, 2 );
		$headers                   = (string) preg_replace( '/^From:.*\r\n(?:[ \t].*\r\n)*/mi', '', $headers, 1 );

		return array(
			'subject' => $subject,
			'text'    => $text,
			'message' => $headers . "\r\n\r\n" . $content,
		);
	}
}
