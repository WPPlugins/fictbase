<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The financial record.
 *
 * An order row is never deleted. A refund flips its status and stamps the
 * entitlement instead, so a payment that is later disputed still has a trail
 * on the writer's own site rather than only inside Stripe.
 *
 * Two tables rather than one, for the reason given in section 8 of the plan:
 * entitlements are a permission lookup hit on every chapter render and want to
 * stay small; orders are an append-only ledger and want to keep everything.
 *
 * Lives in the free plugin because the schema does, and because a writer whose
 * Pro licence lapses must not lose the record of money that changed hands.
 * Nothing here talks to Stripe -- Pro is the only writer.
 */
class Fictbase_Orders {

	const STATUS_PENDING  = 'pending';
	const STATUS_PAID     = 'paid';
	const STATUS_FAILED   = 'failed';
	const STATUS_REFUNDED = 'refunded';

	/**
	 * The reader changed their mind.
	 *
	 * Separate from `failed` because they are separate facts and the writer
	 * acts on them differently. A shopper who opened Stripe and closed the tab
	 * is ordinary traffic -- every shop has it, and there is nothing to do
	 * about it. A `failed` row means a call blew up, and may be something the
	 * writer needs to look at. Filed as one status, the first number a sales
	 * screen ever showed would be a pile of "failures" that were nothing of
	 * the kind, which is wrong in the direction that makes a working shop look
	 * broken.
	 */
	const STATUS_ABANDONED = 'abandoned';

	/**
	 * $wpdb, or null outside a booted WordPress.
	 *
	 * Every caller treats null as "no order", which is the fail-safe direction
	 * here too: with no way to look, nothing is paid for.
	 */
	private static function db() {
		global $wpdb;
		return is_object( $wpdb ) ? $wpdb : null;
	}

	private static function table(): string {
		return self::db()->prefix . 'fictbase_orders';
	}

	private static function valid_type( string $type ): string {
		return $type === Fictbase_Entitlements::TYPE_STORY
			? Fictbase_Entitlements::TYPE_STORY
			: Fictbase_Entitlements::TYPE_CHAPTER;
	}

	private static function valid_status( string $status ): string {
		$allowed = [
			self::STATUS_PENDING,
			self::STATUS_PAID,
			self::STATUS_FAILED,
			self::STATUS_REFUNDED,
			self::STATUS_ABANDONED,
		];
		return in_array( $status, $allowed, true ) ? $status : self::STATUS_PENDING;
	}

	/**
	 * Open an order before sending the reader to Stripe.
	 *
	 * Created pending and with no session id, because the session does not
	 * exist yet -- the order id goes into the session as its client reference,
	 * so the row has to come first. If the Stripe call then fails, this row is
	 * marked failed rather than deleted; a ledger with gaps in it is worse than
	 * a ledger with failures in it.
	 *
	 * Returns the new order id, or 0.
	 */
	public static function open( int $user_id, string $object_type, int $object_id, int $amount_cents, string $currency ): int {
		$db = self::db();

		if ( ! $db || $user_id <= 0 || $object_id <= 0 || $amount_cents <= 0 ) {
			return 0;
		}

		$inserted = $db->insert( self::table(), [
			'wp_user_id'   => $user_id,
			'object_type'  => self::valid_type( $object_type ),
			'object_id'    => $object_id,
			'amount_cents' => $amount_cents,
			'currency'     => strtolower( substr( $currency, 0, 3 ) ),
			'status'       => self::STATUS_PENDING,
			'created_at'   => current_time( 'mysql' ),
		], [ '%d', '%s', '%d', '%d', '%s', '%s', '%s' ] );

		return $inserted ? (int) $db->insert_id : 0;
	}

	/** Record the Stripe session an order was sent to. */
	public static function attach_session( int $order_id, string $session_id ): bool {
		$db = self::db();

		if ( ! $db || $order_id <= 0 || $session_id === '' ) {
			return false;
		}

		return (bool) $db->update(
			self::table(),
			[ 'provider_session_id' => $session_id ],
			[ 'id' => $order_id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	public static function get( int $order_id ) {
		$db = self::db();

		if ( ! $db || $order_id <= 0 ) {
			return null;
		}

		return $db->get_row( $db->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $order_id ) );
	}

	public static function find_by_session( string $session_id ) {
		$db = self::db();

		if ( ! $db || $session_id === '' ) {
			return null;
		}

		return $db->get_row( $db->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE provider_session_id = %s',
			$session_id
		) );
	}

	public static function find_by_payment_intent( string $intent_id ) {
		$db = self::db();

		if ( ! $db || $intent_id === '' ) {
			return null;
		}

		return $db->get_row( $db->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE provider_payment_intent = %s',
			$intent_id
		) );
	}

	/**
	 * Mark an order paid.
	 *
	 * Returns false if it was already paid, which is how a replayed webhook is
	 * told apart from a first delivery. Stripe retries, and the caller must be
	 * able to tell "this is the payment" from "this is the fourth copy of it".
	 */
	public static function mark_paid( int $order_id, string $payment_intent = '' ): bool {
		$db    = self::db();
		$order = self::get( $order_id );

		if ( ! $db || ! $order || $order->status === self::STATUS_PAID ) {
			return false;
		}

		$data    = [ 'status' => self::STATUS_PAID, 'paid_at' => current_time( 'mysql' ) ];
		$formats = [ '%s', '%s' ];

		if ( $payment_intent !== '' ) {
			$data['provider_payment_intent'] = $payment_intent;
			$formats[]                       = '%s';
		}

		$db->update( self::table(), $data, [ 'id' => $order_id ], $formats, [ '%d' ] );

		do_action( 'fictbase_order_paid', $order_id, $order );

		return true;
	}

	/** Mark an order refunded. Returns false if it already was. */
	public static function mark_refunded( int $order_id ): bool {
		$db    = self::db();
		$order = self::get( $order_id );

		if ( ! $db || ! $order || $order->status === self::STATUS_REFUNDED ) {
			return false;
		}

		$db->update(
			self::table(),
			[ 'status' => self::STATUS_REFUNDED ],
			[ 'id' => $order_id ],
			[ '%s' ],
			[ '%d' ]
		);

		do_action( 'fictbase_order_refunded', $order_id, $order );

		return true;
	}

	/** Mark an order failed. Used when the Stripe call never got off the ground. */
	public static function mark_failed( int $order_id ): bool {
		return self::retire( $order_id, self::STATUS_FAILED );
	}

	/**
	 * Mark an order abandoned: the session can no longer be paid and never was.
	 *
	 * Used by the reconciliation sweep for a session Stripe reports expired, and
	 * for a row that has outlived any session that could still take money.
	 */
	public static function mark_abandoned( int $order_id ): bool {
		return self::retire( $order_id, self::STATUS_ABANDONED );
	}

	/**
	 * Close out a pending order.
	 *
	 * Pending is in the WHERE, not just in the caller's head. The sweep reads a
	 * batch of stale rows and then writes to them one at a time, so a webhook
	 * arriving in between would otherwise have its `paid` overwritten by a
	 * retirement decided before the money landed -- a reader who paid, locked
	 * out by a cron job. Narrow, but the whole design is that only the webhook
	 * decides what is paid.
	 */
	private static function retire( int $order_id, string $status ): bool {
		$db = self::db();

		if ( ! $db || $order_id <= 0 ) {
			return false;
		}

		return (bool) $db->update(
			self::table(),
			[ 'status' => self::valid_status( $status ) ],
			[ 'id' => $order_id, 'status' => self::STATUS_PENDING ],
			[ '%s' ],
			[ '%d', '%s' ]
		);
	}

	/**
	 * Orders still pending after $minutes.
	 *
	 * The reconciliation cron's input. A webhook that never arrives looks
	 * exactly like this, and so does a reader who opened Stripe and closed the
	 * tab -- which is why reconciliation asks Stripe rather than assuming.
	 */
	public static function stale_pending( int $minutes = 15, int $limit = 50 ): array {
		$db = self::db();

		if ( ! $db ) {
			return [];
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( $minutes * MINUTE_IN_SECONDS ) );

		$rows = $db->get_results( $db->prepare(
			'SELECT * FROM ' . self::table() . '
			 WHERE status = %s AND provider_session_id IS NOT NULL AND created_at <= %s
			 ORDER BY created_at ASC LIMIT %d',
			self::STATUS_PENDING,
			$cutoff,
			$limit
		) );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * A live paid order for this user and object, if there is one.
	 *
	 * Used to stop a second purchase before it starts. The entitlement table is
	 * the authority on access; this answers the different question of whether
	 * the reader has already handed over money for it.
	 */
	public static function paid_order_for( int $user_id, string $object_type, int $object_id ) {
		$db = self::db();

		if ( ! $db || $user_id <= 0 || $object_id <= 0 ) {
			return null;
		}

		return $db->get_row( $db->prepare(
			'SELECT * FROM ' . self::table() . '
			 WHERE wp_user_id = %d AND object_type = %s AND object_id = %d AND status = %s
			 ORDER BY id DESC LIMIT 1',
			$user_id,
			self::valid_type( $object_type ),
			$object_id,
			self::STATUS_PAID
		) );
	}

	/** Whether this site has ever taken an order, of any status. */
	public static function any_exist(): bool {
		$db = self::db();

		return $db ? (bool) $db->get_var( 'SELECT id FROM ' . self::table() . ' LIMIT 1' ) : false;
	}

	/**
	 * The ledger, for the writer's sales screen.
	 *
	 * Every status is included by default, and that is the point. A screen that
	 * showed only successful sales would be a marketing page; this is the place
	 * a writer comes to find the order a reader is asking about, and that order
	 * is usually the one that did not go through.
	 *
	 * @param array $args status: all|pending|paid|failed|refunded|abandoned,
	 *                    search: reader login, email or display name,
	 *                    limit, offset.
	 * @return array<int,object>
	 */
	public static function search( array $args = [] ): array {
		$db = self::db();

		if ( ! $db ) {
			return [];
		}

		$table = self::table();
		$users = $db->users;

		$limit  = max( 1, min( 200, (int) ( $args['limit'] ?? 25 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );

		[ $where, $params ] = self::search_where( $args );

		$params[] = $limit;
		$params[] = $offset;

		$sql = 'SELECT o.*, u.user_login, u.user_email, u.display_name
			 FROM ' . $table . ' o
			 LEFT JOIN ' . $users . ' u ON u.ID = o.wp_user_id
			 ' . $where . '
			 ORDER BY o.created_at DESC, o.id DESC
			 LIMIT %d OFFSET %d';

		return (array) $db->get_results( $db->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** How many rows `search()` would return without the limit. */
	public static function count_search( array $args = [] ): int {
		$db = self::db();

		if ( ! $db ) {
			return 0;
		}

		[ $where, $params ] = self::search_where( $args );

		$sql = 'SELECT COUNT(*)
			 FROM ' . self::table() . ' o
			 LEFT JOIN ' . $db->users . ' u ON u.ID = o.wp_user_id
			 ' . $where;

		if ( ! $params ) {
			return (int) $db->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return (int) $db->get_var( $db->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * The WHERE shared by search() and count_search(), so a filter can never
	 * mean one thing in the list and another in the count above it.
	 *
	 * @return array{0:string,1:array}
	 */
	private static function search_where( array $args ): array {
		$db     = self::db();
		$clause = [];
		$params = [];

		$status = (string) ( $args['status'] ?? 'all' );
		if ( $status !== 'all' && $status === self::valid_status( $status ) ) {
			$clause[] = 'o.status = %s';
			$params[] = $status;
		}

		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( $search !== '' ) {
			$like     = '%' . $db->esc_like( $search ) . '%';
			$clause[] = '( u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return [ $clause ? 'WHERE ' . implode( ' AND ', $clause ) : '', $params ];
	}

	/**
	 * Money and counts, grouped by currency and status.
	 *
	 * Grouped by currency rather than summed into one number: a writer who
	 * changed their Stripe settlement currency has rows in both, and adding yen
	 * to dollars would produce a total that is not money.
	 *
	 * Nothing is netted off here. `paid` and `refunded` are returned as the two
	 * separate facts they are, and the screen decides how to say it.
	 *
	 * @param string $since Optional MySQL datetime; only orders created after.
	 * @return array<string,array<string,array{count:int,cents:int}>>
	 */
	public static function totals( string $since = '' ): array {
		$db = self::db();

		if ( ! $db ) {
			return [];
		}

		$sql    = 'SELECT currency, status, COUNT(*) AS n, SUM(amount_cents) AS cents FROM ' . self::table();
		$params = [];

		if ( $since !== '' ) {
			$sql     .= ' WHERE created_at >= %s';
			$params[] = $since;
		}

		$sql .= ' GROUP BY currency, status';

		$rows = $params
			? $db->get_results( $db->prepare( $sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $db->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$out = [];

		foreach ( (array) $rows as $row ) {
			$currency = strtolower( (string) $row->currency );

			$out[ $currency ][ (string) $row->status ] = [
				'count' => (int) $row->n,
				'cents' => (int) $row->cents,
			];
		}

		return $out;
	}

	/**
	 * What actually sold, best first.
	 *
	 * Paid rows only. A refunded sale is not a sale, and a story that looks
	 * like a bestseller because one reader bought it four times and reversed
	 * each one would send the writer chasing the wrong thing.
	 *
	 * @return array<int,object>
	 */
	public static function best_sellers( int $limit = 5 ): array {
		$db = self::db();

		if ( ! $db ) {
			return [];
		}

		$limit = max( 1, min( 50, $limit ) );

		$rows = $db->get_results( $db->prepare(
			'SELECT object_type, object_id, currency, COUNT(*) AS sales, SUM(amount_cents) AS cents
			 FROM ' . self::table() . '
			 WHERE status = %s
			 GROUP BY object_type, object_id, currency
			 ORDER BY cents DESC, sales DESC
			 LIMIT %d',
			self::STATUS_PAID,
			$limit
		) );

		return is_array( $rows ) ? $rows : [];
	}

	/** Everything this reader has ever been charged for. Newest first. */
	public static function for_user( int $user_id, int $limit = 100 ): array {
		$db = self::db();

		if ( ! $db || $user_id <= 0 ) {
			return [];
		}

		$rows = $db->get_results( $db->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE wp_user_id = %d ORDER BY id DESC LIMIT %d',
			$user_id,
			$limit
		) );

		return is_array( $rows ) ? $rows : [];
	}
}
