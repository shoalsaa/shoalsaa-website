<?php
/**
 * Sends report emails.
 *
 * @package ShoalsAA_Site_Report
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends plain-text report emails with wp_mail (delivered by Post SMTP).
 */
class ShoalsAA_Site_Report_Mailer {

	/**
	 * Option holding the recipient address, if changed from the default.
	 */
	const RECIPIENT_OPTION = 'shoalsaa_site_report_recipient';

	/**
	 * The district webservant mailbox, which moves with the office.
	 */
	const DEFAULT_RECIPIENT = 'webservant@shoalsaa.org';

	/**
	 * The report recipient: the stored address if it is valid, otherwise the
	 * webservant mailbox.
	 *
	 * @return string Email address.
	 */
	public static function recipient() {
		$stored = get_option( self::RECIPIENT_OPTION, '' );

		if ( is_string( $stored ) && is_email( $stored ) ) {
			return $stored;
		}

		return self::DEFAULT_RECIPIENT;
	}

	/**
	 * Sends a plain-text email to the report recipient.
	 *
	 * @param string $subject Subject line.
	 * @param string $body    Plain-text body.
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function send( $subject, $body ) {
		return (bool) wp_mail(
			self::recipient(),
			$subject,
			$body,
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);
	}
}
