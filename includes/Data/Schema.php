<?php
/**
 * Table definitions.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Declares `dbDelta`-compatible DDL for every table the plugin owns.
 *
 * Conversations are high-write, time-series shaped, and queried by dimensions
 * that are not post fields — actor, tool, date, cost. Putting them in
 * `wp_postmeta` would inflate a table that WooCommerce's own queries depend on
 * and make the admin conversation viewer and analytics impossible to index.
 * WooCommerce made the same move with HPOS.
 *
 * Formatting rules `dbDelta` actually cares about: one field per line, two
 * spaces after `PRIMARY KEY`, named keys, and lower-case types.
 *
 * @since 0.2.0
 */
final class Schema {

	/**
	 * Table name resolver.
	 *
	 * @since 0.2.0
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Table_Names $tables Table name resolver.
	 */
	public function __construct( Table_Names $tables ) {
		$this->tables = $tables;
	}

	/**
	 * Returns every CREATE TABLE statement.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,string> Table name => DDL.
	 */
	public function get_ddl(): array {
		global $wpdb;

		$collate = $wpdb->get_charset_collate();

		return array(
			$this->tables->conversations() => $this->conversations( $collate ),
			$this->tables->messages()      => $this->messages( $collate ),
			$this->tables->tool_calls()    => $this->tool_calls( $collate ),
			$this->tables->intents()       => $this->intents( $collate ),
			$this->tables->idempotency()   => $this->idempotency( $collate ),
			$this->tables->usage()         => $this->usage( $collate ),
			$this->tables->usage_daily()   => $this->usage_daily( $collate ),
			$this->tables->audit()         => $this->audit( $collate ),
			$this->tables->feedback()      => $this->feedback( $collate ),
			$this->tables->analytics()     => $this->analytics( $collate ),
			$this->tables->cart_recovery() => $this->cart_recovery( $collate ),
			$this->tables->stock_alerts()  => $this->stock_alerts( $collate ),
			$this->tables->wishlist()      => $this->wishlist( $collate ),
		);
	}

	/**
	 * Conversation records.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function conversations( string $collate ): string {
		$table = $this->tables->conversations();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			uuid char(36) NOT NULL,
			user_id bigint(20) unsigned NOT NULL default 0,
			guest_hash char(64) default NULL,
			session_key varchar(64) default NULL,
			status varchar(20) NOT NULL default 'active',
			channel varchar(20) NOT NULL default 'widget',
			locale varchar(20) NOT NULL default '',
			currency char(3) NOT NULL default '',
			provider_id varchar(50) NOT NULL default '',
			model varchar(100) NOT NULL default '',
			turn_count int(10) unsigned NOT NULL default 0,
			token_total bigint(20) unsigned NOT NULL default 0,
			cost_micros bigint(20) unsigned NOT NULL default 0,
			meta_json longtext,
			started_at datetime NOT NULL default '0000-00-00 00:00:00',
			last_activity_at datetime NOT NULL default '0000-00-00 00:00:00',
			expires_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY user_activity (user_id,last_activity_at),
			KEY guest_hash (guest_hash),
			KEY status_expiry (status,expires_at),
			KEY last_activity_at (last_activity_at)
		) {$collate};";
	}

	/**
	 * Messages within a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function messages( string $collate ): string {
		$table = $this->tables->messages();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			conversation_id bigint(20) unsigned NOT NULL,
			seq int(10) unsigned NOT NULL default 0,
			role varchar(20) NOT NULL default 'user',
			content longtext,
			content_hash char(64) NOT NULL default '',
			refs_json text,
			prompt_tokens int(10) unsigned NOT NULL default 0,
			completion_tokens int(10) unsigned NOT NULL default 0,
			finish_reason varchar(30) NOT NULL default '',
			trace_id char(36) NOT NULL default '',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY conversation_seq (conversation_id,seq),
			KEY conversation_created (conversation_id,created_at),
			KEY trace_id (trace_id),
			KEY created_at (created_at)
		) {$collate};";
	}

	/**
	 * One row per tool invocation.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function tool_calls( string $collate ): string {
		$table = $this->tables->tool_calls();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			conversation_id bigint(20) unsigned NOT NULL,
			message_id bigint(20) unsigned NOT NULL default 0,
			tool_name varchar(64) NOT NULL default '',
			kind varchar(10) NOT NULL default 'read',
			args_json text,
			result_json longtext,
			status varchar(30) NOT NULL default '',
			duration_ms int(10) unsigned NOT NULL default 0,
			idempotency_key char(64) default NULL,
			trace_id char(36) NOT NULL default '',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY tool_created (tool_name,created_at),
			KEY status (status),
			KEY idempotency_key (idempotency_key),
			KEY created_at (created_at)
		) {$collate};";
	}

	/**
	 * Staged mutating intents awaiting a human confirmation.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function intents( string $collate ): string {
		$table = $this->tables->intents();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			uuid char(36) NOT NULL,
			conversation_id bigint(20) unsigned NOT NULL,
			tool_name varchar(64) NOT NULL default '',
			args_json text,
			args_hash char(64) NOT NULL default '',
			idempotency_key char(64) NOT NULL default '',
			status varchar(20) NOT NULL default 'pending',
			redeemed_at datetime default NULL,
			expires_at datetime NOT NULL default '0000-00-00 00:00:00',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY conversation_status (conversation_id,status),
			KEY status_expiry (status,expires_at)
		) {$collate};";
	}

	/**
	 * Idempotency records making replayed mutations no-ops.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function idempotency( string $collate ): string {
		$table = $this->tables->idempotency();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			idempotency_key char(64) NOT NULL,
			tool_name varchar(64) NOT NULL default '',
			result_json longtext,
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY idempotency_key (idempotency_key),
			KEY created_at (created_at)
		) {$collate};";
	}

	/**
	 * Raw per-call token and cost accounting.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function usage( string $collate ): string {
		$table = $this->tables->usage();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			conversation_id bigint(20) unsigned NOT NULL default 0,
			trace_id char(36) NOT NULL default '',
			provider_id varchar(50) NOT NULL default '',
			model varchar(100) NOT NULL default '',
			prompt_tokens int(10) unsigned NOT NULL default 0,
			completion_tokens int(10) unsigned NOT NULL default 0,
			total_tokens int(10) unsigned NOT NULL default 0,
			cost_micros bigint(20) unsigned NOT NULL default 0,
			latency_ms int(10) unsigned NOT NULL default 0,
			was_fallback tinyint(1) NOT NULL default 0,
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY provider_model_created (provider_id,model,created_at),
			KEY conversation_id (conversation_id)
		) {$collate};";
	}

	/**
	 * Nightly usage rollup so dashboards never scan the raw table.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function usage_daily( string $collate ): string {
		$table = $this->tables->usage_daily();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			stat_date date NOT NULL default '0000-00-00',
			provider_id varchar(50) NOT NULL default '',
			model varchar(100) NOT NULL default '',
			calls int(10) unsigned NOT NULL default 0,
			errors int(10) unsigned NOT NULL default 0,
			prompt_tokens bigint(20) unsigned NOT NULL default 0,
			completion_tokens bigint(20) unsigned NOT NULL default 0,
			total_tokens bigint(20) unsigned NOT NULL default 0,
			cost_micros bigint(20) unsigned NOT NULL default 0,
			p95_latency_ms int(10) unsigned NOT NULL default 0,
			PRIMARY KEY  (id),
			UNIQUE KEY date_provider_model (stat_date,provider_id,model)
		) {$collate};";
	}

	/**
	 * Append-only security and mutation audit trail.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function audit( string $collate ): string {
		$table = $this->tables->audit();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			trace_id char(36) NOT NULL default '',
			actor_type varchar(20) NOT NULL default 'guest',
			actor_id bigint(20) unsigned NOT NULL default 0,
			ip_hash char(64) NOT NULL default '',
			event varchar(64) NOT NULL default '',
			object_type varchar(30) NOT NULL default '',
			object_id bigint(20) unsigned NOT NULL default 0,
			payload_json text,
			outcome varchar(20) NOT NULL default '',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY actor (actor_type,actor_id),
			KEY event_created (event,created_at),
			KEY trace_id (trace_id)
		) {$collate};";
	}

	/**
	 * Customer feedback on assistant answers.
	 *
	 * @since 0.2.0
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function feedback( string $collate ): string {
		$table = $this->tables->feedback();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			conversation_id bigint(20) unsigned NOT NULL default 0,
			message_id bigint(20) unsigned NOT NULL default 0,
			rating tinyint(4) NOT NULL default 0,
			reason varchar(50) NOT NULL default '',
			note text,
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY created_at (created_at)
		) {$collate};";
	}

	/**
	 * Assistant analytics events.
	 *
	 * @since 1.0.10
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function analytics( string $collate ): string {
		$table = $this->tables->analytics();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			conversation_id bigint(20) unsigned NOT NULL default 0,
			user_id bigint(20) unsigned NOT NULL default 0,
			event varchar(32) NOT NULL default '',
			object_id bigint(20) unsigned NOT NULL default 0,
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY event_created (event,created_at),
			KEY user_created (user_id,created_at),
			KEY created_at (created_at)
		) {$collate};";
	}

	/**
	 * Abandoned carts waiting for a recovery email.
	 *
	 * @since 1.0.11
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function cart_recovery( string $collate ): string {
		$table = $this->tables->cart_recovery();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			token char(64) NOT NULL default '',
			session_key varchar(64) NOT NULL default '',
			user_id bigint(20) unsigned NOT NULL default 0,
			email varchar(190) NOT NULL default '',
			cart_json longtext,
			cart_total varchar(32) NOT NULL default '0',
			currency char(3) NOT NULL default '',
			status varchar(20) NOT NULL default 'active',
			consent tinyint(1) NOT NULL default 0,
			emails_sent int(10) unsigned NOT NULL default 0,
			last_activity_at datetime NOT NULL default '0000-00-00 00:00:00',
			emailed_at datetime NOT NULL default '0000-00-00 00:00:00',
			recovered_at datetime NOT NULL default '0000-00-00 00:00:00',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY session_key (session_key),
			KEY email_status (email,status),
			KEY status_activity (status,last_activity_at)
		) {$collate};";
	}

	/**
	 * Shoppers waiting for a product to return to stock.
	 *
	 * @since 1.0.12
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function stock_alerts( string $collate ): string {
		$table = $this->tables->stock_alerts();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			token char(64) NOT NULL default '',
			product_id bigint(20) unsigned NOT NULL default 0,
			variation_id bigint(20) unsigned NOT NULL default 0,
			user_id bigint(20) unsigned NOT NULL default 0,
			email varchar(190) NOT NULL default '',
			status varchar(20) NOT NULL default 'pending',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			notified_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY email_product (email,product_id,variation_id,status),
			KEY product_status (product_id,status),
			KEY status_created (status,created_at)
		) {$collate};";
	}

	/**
	 * Saved products and price-drop watches.
	 *
	 * @since 1.0.23
	 *
	 * @param string $collate Charset and collation clause.
	 * @return string
	 */
	private function wishlist( string $collate ): string {
		$table = $this->tables->wishlist();

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			token char(64) NOT NULL default '',
			session_key varchar(64) NOT NULL default '',
			user_id bigint(20) unsigned NOT NULL default 0,
			product_id bigint(20) unsigned NOT NULL default 0,
			variation_id bigint(20) unsigned NOT NULL default 0,
			email varchar(190) NOT NULL default '',
			watch_price varchar(32) NOT NULL default '0',
			notify_drop tinyint(1) NOT NULL default 0,
			status varchar(20) NOT NULL default 'saved',
			created_at datetime NOT NULL default '0000-00-00 00:00:00',
			notified_at datetime NOT NULL default '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY owner_user (user_id,status),
			KEY owner_session (session_key,status),
			KEY product_watch (product_id,notify_drop,status)
		) {$collate};";
	}
}
