<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Honours an unsubscribe link, whatever is installed.
 *
 * The sign-up form and the chapter emails are Pro features, but the links they
 * put in readers' inboxes outlive Pro. A writer whose licence lapses, or who
 * simply deactivates the add-on, leaves every `fb_unsub` link already sent
 * pointing at a site that no longer has a handler for it, and the reader
 * clicking "unsubscribe" gets a page that quietly does nothing.
 *
 * An unsubscribe is not a paid feature. So this lives in the free plugin,
 * which also owns the `fictbase_subscribers` table, and Pro stands down when
 * it finds this class present.
 *
 * Deliberately unauthenticated. The token in the link is the authorisation,
 * and there is no nonce because the request arrives from a mail client with no
 * session, often as an automated POST from the mail provider itself.
 */
class Fictbase_Unsubscribe {

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_subscribers';
	}

	public function init(): void {
		// Priority 5: ahead of the reader templates, so an unsubscribe never
		// renders a story page first.
		add_action( 'template_redirect', [ $this, 'handle' ], 5 );
	}

	/** The token from the query string, or '' when this is not an unsubscribe. */
	private function token(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['fb_unsub'] ) ) return '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return sanitize_text_field( rawurldecode( wp_unslash( $_GET['fb_unsub'] ) ) );
	}

	/**
	 * Find the row a token belongs to.
	 *
	 * The comparison is in PHP with hash_equals() rather than in the WHERE
	 * clause, so the time the lookup takes does not depend on how much of the
	 * token was guessed right.
	 */
	public static function find_by_token( string $token ): ?object {
		if ( '' === $token ) return null;

		global $wpdb;
		$t = self::table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, story_id, email, token FROM {$t} WHERE token = %s LIMIT 1",
			$token
		) );

		if ( ! $row || ! hash_equals( (string) $row->token, $token ) ) return null;

		return $row;
	}

	/**
	 * Take a token off the list.
	 *
	 * Returns the row that was removed, or null if the token matched nothing.
	 * Split out from the request handling so the decision and the delete can
	 * be tested without a redirect in the way.
	 */
	public static function forget( string $token ): ?object {
		$row = self::find_by_token( $token );
		if ( ! $row ) return null;

		global $wpdb;
		$wpdb->delete( self::table(), [ 'id' => (int) $row->id ], [ '%d' ] );

		/**
		 * A reader has taken themselves off a story's list.
		 *
		 * @param string $email
		 * @param int    $story_id
		 */
		do_action( 'fictbase_subscriber_unsubscribed', (string) $row->email, (int) $row->story_id );

		return $row;
	}

	/**
	 * Where to send the reader afterwards.
	 *
	 * The story page, because that is the only page that renders the "you are
	 * off the list" message. An unknown token still lands there when we can
	 * tell which story it was, and on the home page when we cannot.
	 */
	public static function landing_url( ?object $row ): string {
		$story = $row ? Fictbase_Story::get_by_id( (int) $row->story_id ) : null;
		$url   = $story ? home_url( '/story/' . $story->slug . '/' ) : home_url();

		return add_query_arg( 'fb_unsubbed', '1', $url );
	}

	/** True when this request is a mail provider's one-click POST. */
	private function is_one_click(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';

		return 'POST' === $method;
	}

	public function handle(): void {
		$token = $this->token();
		if ( '' === $token ) return;

		$row = self::forget( $token );

		// RFC 8058 one-click: the mail provider POSTs here with no session and
		// reads only the status code. A redirect would be followed pointlessly
		// and a login screen would look like a failure, so answer and stop.
		if ( $this->is_one_click() ) {
			status_header( 200 );
			exit;
		}

		// An unknown token still lands on a page that says they are off the
		// list. It is true -- the address is not on it -- and the alternative
		// tells someone who clicked an old link twice that something is broken.
		wp_safe_redirect( self::landing_url( $row ) );
		exit;
	}
}
