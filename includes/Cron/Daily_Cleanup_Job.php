<?php
/**
 * Daily retention job.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Cron;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Data\Repository\Audit_Repository;
use WoassistcartAi\Data\Repository\Idempotency_Repository;
use WoassistcartAi\Data\Repository\Intent_Repository;
use WoassistcartAi\Data\Repository\Usage_Repository;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces every retention window in bounded batches.
 *
 * Each repository is asked for at most `BATCH_SIZE` rows so the whole job stays
 * comfortably inside one cron request even on a store with millions of rows.
 * Whatever is left over is collected by tomorrow's run; a cleanup job that
 * times out halfway through is worse than one that takes a week to catch up.
 *
 * @since 0.2.0
 */
final class Daily_Cleanup_Job {

	/**
	 * Maximum rows removed per table per run.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const BATCH_SIZE = 500;

	/**
	 * How long a resolved intent or idempotency key is kept.
	 *
	 * Short by design: both exist only to make a replayed request safe within
	 * the window a client could plausibly retry in.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const SHORT_LIVED_RETENTION = 7 * DAY_IN_SECONDS;

	/**
	 * Conversation repository.
	 *
	 * @since 0.2.0
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Intent repository.
	 *
	 * @since 0.2.0
	 * @var Intent_Repository
	 */
	private Intent_Repository $intents;

	/**
	 * Idempotency repository.
	 *
	 * @since 0.2.0
	 * @var Idempotency_Repository
	 */
	private Idempotency_Repository $idempotency;

	/**
	 * Usage repository.
	 *
	 * @since 0.2.0
	 * @var Usage_Repository
	 */
	private Usage_Repository $usage;

	/**
	 * Audit repository.
	 *
	 * @since 0.2.0
	 * @var Audit_Repository
	 */
	private Audit_Repository $audit;

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Logger.
	 *
	 * @since 0.2.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Conversation_Repository_Interface $conversations Conversation repository.
	 * @param Intent_Repository                 $intents       Intent repository.
	 * @param Idempotency_Repository            $idempotency   Idempotency repository.
	 * @param Usage_Repository                  $usage         Usage repository.
	 * @param Audit_Repository                  $audit         Audit repository.
	 * @param Settings                          $settings      Settings.
	 * @param Logger_Interface                  $logger        Logger.
	 */
	public function __construct(
		Conversation_Repository_Interface $conversations,
		Intent_Repository $intents,
		Idempotency_Repository $idempotency,
		Usage_Repository $usage,
		Audit_Repository $audit,
		Settings $settings,
		Logger_Interface $logger
	) {
		$this->conversations = $conversations;
		$this->intents       = $intents;
		$this->idempotency   = $idempotency;
		$this->usage         = $usage;
		$this->audit         = $audit;
		$this->settings      = $settings;
		$this->logger        = $logger;
	}

	/**
	 * Hooks this job onto the daily cleanup event.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( Scheduler::EVENT_DAILY_CLEANUP, array( $this, 'run' ) );
	}

	/**
	 * Runs one bounded cleanup pass.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,int> Rows removed per data type.
	 */
	public function run(): array {
		$now = time();

		$removed = array(
			'conversations' => $this->conversations->purge_expired(
				$now - ( $this->settings->retention_days( 'conversations' ) * DAY_IN_SECONDS ),
				self::BATCH_SIZE
			),
			'intents'       => $this->intents->purge_older_than( $now - self::SHORT_LIVED_RETENTION, self::BATCH_SIZE ),
			'idempotency'   => $this->idempotency->purge_older_than( $now - self::SHORT_LIVED_RETENTION, self::BATCH_SIZE ),
			'usage'         => $this->usage->purge_older_than(
				$now - ( $this->settings->retention_days( 'usage' ) * DAY_IN_SECONDS ),
				self::BATCH_SIZE
			),
			'audit'         => $this->audit->purge_older_than(
				$now - ( $this->settings->retention_days( 'audit' ) * DAY_IN_SECONDS ),
				self::BATCH_SIZE
			),
		);

		$this->intents->expire_stale( self::BATCH_SIZE );

		$this->logger->event( 'cron.cleanup_completed', $removed );

		/**
		 * Fires after one retention pass, so add-ons can purge their own data.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string,int> $removed Rows removed per data type.
		 */
		do_action( 'woassistcart_ai_cleanup_completed', $removed );

		return $removed;
	}
}
