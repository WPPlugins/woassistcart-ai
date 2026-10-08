<?php
/**
 * Plugin bootstrap and service wiring.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

defined( 'ABSPATH' ) || exit;

use WoassistcartAi\Admin\Ajax;
use WoassistcartAi\Admin\Dashboard;
use WoassistcartAi\Admin\Menu;
use WoassistcartAi\Admin\Notices;
use WoassistcartAi\Admin\Settings_Page;
use WoassistcartAi\Admin\System_Status;
use WoassistcartAi\Cache\Cache;
use WoassistcartAi\Cache\Cache_Key_Builder;
use WoassistcartAi\Cache\Object_Cache_Store;
use WoassistcartAi\Cache\Transient_Store;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Cron\Daily_Cleanup_Job;
use WoassistcartAi\Cron\Scheduler;
use WoassistcartAi\Data\Migrator;
use WoassistcartAi\Data\Repository\Audit_Repository;
use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Data\Repository\Idempotency_Repository;
use WoassistcartAi\Data\Repository\Intent_Repository;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Data\Repository\Usage_Repository;
use WoassistcartAi\Data\Schema;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\License\Feature_Gate;
use WoassistcartAi\Logging\Db_Handler;
use WoassistcartAi\Logging\Logger;
use WoassistcartAi\Logging\Wc_Logger_Handler;
use WoassistcartAi\Agent\Agent_Runner;
use WoassistcartAi\Agent\Fragments\Cart_Context_Fragment;
use WoassistcartAi\Agent\Fragments\Grounding_Fragment;
use WoassistcartAi\Agent\Fragments\Identity_Fragment;
use WoassistcartAi\Agent\Fragments\Language_Fragment;
use WoassistcartAi\Agent\Fragments\Policy_Fragment;
use WoassistcartAi\Agent\Fragments\Tool_Usage_Fragment;
use WoassistcartAi\Agent\Grounding_Builder;
use WoassistcartAi\Agent\Guardrail\Guardrail_Chain;
use WoassistcartAi\Agent\Guardrail\Html_Strip_Guardrail;
use WoassistcartAi\Agent\Guardrail\Injection_Guardrail;
use WoassistcartAi\Agent\Guardrail\Input_Guardrail;
use WoassistcartAi\Agent\Guardrail\Price_Claim_Guardrail;
use WoassistcartAi\Agent\Prompt_Composer;
use WoassistcartAi\Agent\Turn_Handler;
use WoassistcartAi\Data\Repository\Tool_Call_Repository;
use WoassistcartAi\Provider\Gemini\Gemini_Provider;
use WoassistcartAi\Provider\Http_Client;
use WoassistcartAi\Provider\OpenAI\Openai_Provider;
use WoassistcartAi\Privacy\Personal_Data_Eraser;
use WoassistcartAi\Privacy\Personal_Data_Exporter;
use WoassistcartAi\Privacy\Privacy_Registrar;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Provider\Provider_Registry;
use WoassistcartAi\Cart\Cart_Guard;
use WoassistcartAi\Comparison\Product_Comparer;
use WoassistcartAi\Frontend\Floating_Launcher;
use WoassistcartAi\Frontend\Quick_Actions;
use WoassistcartAi\Frontend\Shortcode;
use WoassistcartAi\Frontend\Storefront;
use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Frontend\Widget_Renderer;
use WoassistcartAi\REST\Actor_Resolver;
use WoassistcartAi\REST\Cart_Controller;
use WoassistcartAi\REST\Catalog_Search_Controller;
use WoassistcartAi\REST\Config_Controller;
use WoassistcartAi\REST\Confirm_Controller;
use WoassistcartAi\REST\Cookie_Auth_Bootstrap;
use WoassistcartAi\REST\Conversation_Controller;
use WoassistcartAi\REST\Conversation_Token;
use WoassistcartAi\REST\Error_Mapper;
use WoassistcartAi\REST\Message_Controller;
use WoassistcartAi\REST\Permissions;
use WoassistcartAi\REST\Product_Compare_Controller;
use WoassistcartAi\REST\Product_Refresh_Controller;
use WoassistcartAi\REST\Product_Variations_Controller;
use WoassistcartAi\REST\Rate_Limiter;
use WoassistcartAi\REST\Recommendations_Controller;
use WoassistcartAi\REST\Route_Registrar;
use WoassistcartAi\Recommendation\Candidate_Filter;
use WoassistcartAi\Recommendation\Recommendation_Classifier;
use WoassistcartAi\Recommendation\Recommendation_Config;
use WoassistcartAi\Recommendation\Recommendation_Context_Builder;
use WoassistcartAi\Recommendation\Recommendation_Service;
use WoassistcartAi\Recommendation\Recommender;
use WoassistcartAi\Recommendation\Requirement_Scorer;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Security\Confirmation_Broker;
use WoassistcartAi\Security\Credential_Store;
use WoassistcartAi\Security\Encryption;
use WoassistcartAi\Security\Nonce_Manager;
use WoassistcartAi\Security\Redactor;
use WoassistcartAi\Security\Url_Validator;
use WoassistcartAi\Sales\Sales_Playbook;
use WoassistcartAi\Sales\Sales_State_Store;
use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Search\Candidate_Validator;
use WoassistcartAi\Search\Catalog_Search_Turn;
use WoassistcartAi\Search\Result_Ranker;
use WoassistcartAi\Search\Search_Config;
use WoassistcartAi\Search\Search_Example_Generator;
use WoassistcartAi\Search\Search_Router;
use WoassistcartAi\Search\Storefront_Search;
use WoassistcartAi\Search\Taxonomy_Mapper;
use WoassistcartAi\Search\WooCommerce_Search_Provider;
use WoassistcartAi\Session\Guest_Identity;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Content_Sanitizer;
use WoassistcartAi\Tools\Capability_Gate;
use WoassistcartAi\Order\Conversation_Guest_Order_Grant_Store;
use WoassistcartAi\Order\Order_Service;
use WoassistcartAi\Tools\Cart\Add_To_Cart_Tool;
use WoassistcartAi\Tools\Cart\Clear_Cart_Tool;
use WoassistcartAi\Tools\Cart\Get_Cart_Tool;
use WoassistcartAi\Tools\Cart\Remove_From_Cart_Tool;
use WoassistcartAi\Tools\Cart\Update_Quantity_Tool;
use WoassistcartAi\Tools\Catalog\List_Categories_Tool;
use WoassistcartAi\Tools\Catalog\Recommend_Products_Tool;
use WoassistcartAi\Tools\Catalog\Search_Products_Tool;
use WoassistcartAi\Tools\Order\Get_Order_Tool;
use WoassistcartAi\Tools\Order\List_My_Orders_Tool;
use WoassistcartAi\Tools\Order\Verify_Guest_Order_Tool;
use WoassistcartAi\Tools\Product\Answer_From_Product_Content_Tool;
use WoassistcartAi\Tools\Product\Check_Availability_Tool;
use WoassistcartAi\Tools\Product\Compare_Products_Tool;
use WoassistcartAi\Tools\Product\Get_Product_Details_Tool;
use WoassistcartAi\Tools\Product\List_Product_Variations_Tool;
use WoassistcartAi\Tools\Schema_Validator;
use WoassistcartAi\Tools\Tool_Abuse_Guard;
use WoassistcartAi\Tools\Tool_Argument_Guard;
use WoassistcartAi\Tools\Tool_Executor;
use WoassistcartAi\Tools\Tool_Orchestrator;
use WoassistcartAi\Tools\Tool_Registry;
use WoassistcartAi\WooCommerce\Catalog_Query;
use WoassistcartAi\WooCommerce\Catalog_Search_Service;
use WoassistcartAi\WooCommerce\Cart_Service;
use WoassistcartAi\WooCommerce\Cart_Session_Bootstrapper;
use WoassistcartAi\WooCommerce\Cart_Session_Proof;
use WoassistcartAi\WooCommerce\Product_Projector;
use WoassistcartAi\WooCommerce\Product_Service;
use WoassistcartAi\WooCommerce\Related_Product_Source;
use WoassistcartAi\WooCommerce\Session_Bridge;
use WoassistcartAi\WooCommerce\Stock_Service;
use WoassistcartAi\WooCommerce\Variation_Service;
use WoassistcartAi\WooCommerce\Wc_Order_Reader;

/**
 * The plugin's single entry point.
 *
 * Wiring lives here and nowhere else, which is what keeps every other class
 * free of `new` calls on its collaborators and therefore testable in isolation.
 *
 * @since 0.2.0
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @since 0.2.0
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Service container.
	 *
	 * @since 0.2.0
	 * @var Container
	 */
	private Container $container;

	/**
	 * Whether boot() has already run.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 */
	private function __construct() {
		$this->container = new Container();
	}

	/**
	 * Returns the singleton instance.
	 *
	 * @since 0.2.0
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boots the plugin.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		$this->register_services();

		/**
		 * Fires after core services are registered, before anything resolves them.
		 *
		 * The place for an add-on to decorate or replace a core service.
		 *
		 * @since 0.2.0
		 *
		 * @param Container $container Service container.
		 */
		do_action( 'woassistcart_ai_register_services', $this->container );

		/** @var Requirements $requirements */
		$requirements = $this->container->get( 'requirements' );

		if ( ! $requirements->is_satisfied() ) {
			add_action( 'admin_notices', array( $this, 'render_requirements_notice' ) );

			return;
		}

		$this->register_hooks();

		/**
		 * Fires once the plugin has registered its hooks.
		 *
		 * @since 0.2.0
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'woassistcart_ai_init', $this );

		/**
		 * Fires at the very end of the plugin's boot sequence.
		 *
		 * @since 0.2.0
		 */
		do_action( 'woassistcart_ai_loaded' );
	}

	/**
	 * Returns the service container.
	 *
	 * @since 0.2.0
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Returns the plugin version.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function version(): string {
		return defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '0';
	}

	/**
	 * Closes provider registration after integrations have had a chance to add theirs.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function on_init(): void {
		Quick_Actions::maybe_seed();

		/** @var Provider_Registry $registry */
		$registry = $this->container->get( 'provider.registry' );

		/**
		 * Fires so integrations can register AI providers.
		 *
		 * The registry is frozen immediately afterwards, so nothing can add an
		 * outbound destination in the middle of a turn.
		 *
		 * @since 0.2.0
		 *
		 * @param Provider_Registry $registry Provider registry.
		 */
		$this->register_core_providers( $registry );

		/**
		 * Fires so integrations can register AI providers.
		 *
		 * The registry is frozen immediately afterwards, so nothing can add an
		 * outbound destination in the middle of a turn.
		 *
		 * @since 0.2.0
		 *
		 * @param Provider_Registry $registry Provider registry.
		 */
		do_action( 'woassistcart_ai_register_providers', $registry );

		$registry->freeze();

		/** @var Tool_Registry $tools */
		$tools = $this->container->get( 'tools.registry' );

		$this->register_core_tools( $tools );

		/**
		 * Fires so integrations can register additional tools.
		 *
		 * The registry is frozen immediately afterwards.
		 *
		 * @since 0.3.0
		 *
		 * @param Tool_Registry $tools Tool registry.
		 */
		do_action( 'woassistcart_ai_register_tools', $tools );

		$tools->freeze();
	}

	/**
	 * Hides guest-only or logged-in-only order tools from the other audience.
	 *
	 * @since 0.7.0
	 *
	 * @param bool                                      $available Whether the tool is available.
	 * @param \WoassistcartAi\Contracts\Tool_Interface           $tool      Tool.
	 * @param \WoassistcartAi\Contracts\Agent_Context_Interface $context    Context.
	 * @return bool
	 */
	public function filter_order_tool_availability( $available, $tool, $context ): bool {
		if ( ! $available ) {
			return false;
		}

		if ( ! $tool instanceof \WoassistcartAi\Contracts\Tool_Interface || ! $context instanceof \WoassistcartAi\Contracts\Agent_Context_Interface ) {
			return (bool) $available;
		}

		$name = $tool->get_name();

		if ( 'list_my_orders' === $name && ! $context->is_logged_in() ) {
			return false;
		}

		if ( 'verify_guest_order' === $name && $context->is_logged_in() ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether an AI provider is configured for this request.
	 *
	 * @since 0.10.0
	 *
	 * @param mixed $configured Previous value.
	 * @return bool
	 */
	public function filter_ai_configured( $configured ): bool {
		if ( $configured ) {
			return true;
		}

		/** @var Provider_Factory $factory */
		$factory = $this->container->get( 'provider.factory' );

		return $factory->is_configured();
	}

	/**
	 * Applies pending schema migrations.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		/** @var Migrator $migrator */
		$migrator = $this->container->get( 'migrator' );

		if ( ! $migrator->needs_upgrade() ) {
			return;
		}

		if ( get_transient( 'woassistcart_ai_migrating' ) ) {
			return;
		}

		set_transient( 'woassistcart_ai_migrating', 1, MINUTE_IN_SECONDS );

		try {
			$migrator->migrate();
			delete_option( Activator::SCHEMA_ERROR_OPTION );
		} catch ( \Throwable $exception ) {
			update_option( Activator::SCHEMA_ERROR_OPTION, $exception->getMessage(), false );

			$this->logger()->critical(
				'Schema migration failed.',
				array( 'exception' => $exception )
			);
		} finally {
			delete_transient( 'woassistcart_ai_migrating' );
		}
	}

	/**
	 * Installs the schema on a newly created site in a network.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_Site $site New site.
	 * @return void
	 */
	public function on_new_site( \WP_Site $site ): void {
		if ( ! is_multisite() ) {
			return;
		}

		switch_to_blog( (int) $site->blog_id );

		try {
			Activator::install();
		} catch ( \Throwable $exception ) {
			$this->logger()->error(
				'Failed to install plugin tables for a new site.',
				array(
					'blog_id'   => (int) $site->blog_id,
					'exception' => $exception,
				)
			);
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Attaches a guest conversation to the account a visitor just logged into.
	 *
	 * @since 0.2.0
	 *
	 * @param string    $user_login User login name.
	 * @param \WP_User  $user       Logged-in user.
	 * @return void
	 */
	public function on_login( string $user_login, \WP_User $user ): void {
		unset( $user_login );

		try {
			/** @var Session_Manager $sessions */
			$sessions = $this->container->get( 'sessions' );

			$sessions->promote_guest( (int) $user->ID );
		} catch ( \Throwable $exception ) {
			// Login must never fail because of the assistant.
			$this->logger()->warning(
				'Could not attach the guest conversation after login.',
				array( 'exception' => $exception )
			);
		}
	}

	/**
	 * Renders the blocking requirements notice.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function render_requirements_notice(): void {
		/** @var Requirements $requirements */
		$requirements = $this->container->get( 'requirements' );

		/** @var Notices $notices */
		$notices = $this->container->get( 'admin.notices' );

		foreach ( $requirements->get_failures() as $failure ) {
			$notices->add_error( $failure );
		}

		$notices->render();
	}

	/**
	 * Registers WordPress hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		add_action( 'init', array( $this, 'on_init' ), 5 );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 1 );
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_filter( 'woassistcart_ai_tool_is_available', array( $this, 'filter_order_tool_availability' ), 10, 3 );
		add_filter( 'woassistcart_ai_ai_configured', array( $this, 'filter_ai_configured' ) );

		if ( is_multisite() ) {
			add_action( 'wp_initialize_site', array( $this, 'on_new_site' ), 20 );
		}

		/** @var Cookie_Auth_Bootstrap $cookie_bootstrap */
		$cookie_bootstrap = $this->container->get( 'rest.cookie_bootstrap' );
		$cookie_bootstrap->register();

		add_action(
			'rest_api_init',
			function (): void {
				/** @var Route_Registrar $registrar */
				$registrar = $this->container->get( 'rest.registrar' );

				$registrar->register();
			}
		);

		/** @var Audit_Logger $audit */
		$audit = $this->container->get( 'audit' );
		$audit->register();

		/** @var Scheduler $scheduler */
		$scheduler = $this->container->get( 'cron.scheduler' );
		$scheduler->register();

		/** @var Daily_Cleanup_Job $cleanup */
		$cleanup = $this->container->get( 'cron.cleanup' );
		$cleanup->register();

		/** @var Storefront $storefront */
		$storefront = $this->container->get( 'frontend' );
		$storefront->register();

		/** @var Search_Example_Generator $search_examples */
		$search_examples = $this->container->get( 'search.examples' );
		$search_examples->register_invalidation_hooks();

		/** @var Privacy_Registrar $privacy */
		$privacy = $this->container->get( 'privacy.registrar' );
		$privacy->register();

		if ( ! is_admin() ) {
			return;
		}

		/** @var Menu $menu */
		$menu = $this->container->get( 'admin.menu' );
		add_action( 'admin_menu', array( $menu, 'register' ) );

		/** @var Settings_Page $settings_page */
		$settings_page = $this->container->get( 'admin.settings_page' );
		add_action( 'admin_init', array( $settings_page, 'register' ) );

		/** @var Ajax $ajax */
		$ajax = $this->container->get( 'admin.ajax' );
		$ajax->register();

		/** @var Notices $notices */
		$notices = $this->container->get( 'admin.notices' );
		$notices->register();

		/** @var System_Status $status */
		$status = $this->container->get( 'admin.status' );
		$status->register();

		/** @var Assets $assets */
		$assets = $this->container->get( 'assets' );
		$assets->register();
	}

	/**
	 * Returns the logger, resolving it lazily.
	 *
	 * @since 0.2.0
	 *
	 * @return Logger_Interface
	 */
	private function logger(): Logger_Interface {
		/** @var Logger_Interface $logger */
		$logger = $this->container->get( 'logger' );

		return $logger;
	}

	/**
	 * Registers every core service.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	private function register_services(): void {
		$container = $this->container;

		$container->set(
			'settings',
			static fn(): Settings => new Settings()
		);

		$container->set(
			'feature.gate',
			static fn(): Feature_Gate => new Feature_Gate()
		);

		$container->set(
			'language.resolver',
			static fn( Container $c ): Language_Resolver => new Language_Resolver( $c->get( 'settings' ) )
		);

		$container->set(
			'language.fallbacks',
			static fn( Container $c ): Fallback_Messages => new Fallback_Messages( $c->get( 'settings' ) )
		);

		$container->set(
			'requirements',
			static fn(): Requirements => new Requirements(
				defined( 'WOASSISTCART_AI_MIN_PHP' ) ? WOASSISTCART_AI_MIN_PHP : '8.1',
				defined( 'WOASSISTCART_AI_MIN_WP' ) ? WOASSISTCART_AI_MIN_WP : '6.2',
				defined( 'WOASSISTCART_AI_MIN_WC' ) ? WOASSISTCART_AI_MIN_WC : '8.2'
			)
		);

		$container->set(
			'redactor',
			static fn(): Redactor => new Redactor()
		);

		$container->set(
			'logger',
			static function ( Container $c ): Logger_Interface {
				/** @var Settings $settings */
				$settings = $c->get( 'settings' );

				return new Logger(
					array(
						new Wc_Logger_Handler(),
						new Db_Handler( $c->get( 'repo.audit' ) ),
					),
					$c->get( 'redactor' ),
					$settings->get_string( 'log_level', 'warning' )
				);
			}
		);

		$container->set(
			'encryption',
			static fn(): Encryption => new Encryption()
		);

		$container->set(
			'credentials',
			static fn( Container $c ): Credential_Store => new Credential_Store(
				$c->get( 'encryption' ),
				$c->get( 'logger' )
			)
		);

		$container->set(
			'urls',
			static fn(): Url_Validator => new Url_Validator()
		);

		$container->set(
			'nonces',
			static fn(): Nonce_Manager => new Nonce_Manager()
		);

		$container->set(
			'cache.keys',
			static fn(): Cache_Key_Builder => new Cache_Key_Builder()
		);

		$container->set(
			'cache',
			static fn( Container $c ): Cache => new Cache(
				new Object_Cache_Store(),
				new Transient_Store(),
				$c->get( 'cache.keys' ),
				$c->get( 'settings' )
			)
		);

		$container->set(
			'tables',
			static fn(): Table_Names => new Table_Names()
		);

		$container->set(
			'schema',
			static fn( Container $c ): Schema => new Schema( $c->get( 'tables' ) )
		);

		$container->set(
			'migrator',
			static fn( Container $c ): Migrator => new Migrator(
				$c->get( 'schema' ),
				$c->get( 'logger' )
			)
		);

		$container->set(
			'repo.conversations',
			static fn( Container $c ): Conversation_Repository => new Conversation_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'repo.messages',
			static fn( Container $c ): Message_Repository => new Message_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'repo.usage',
			static fn( Container $c ): Usage_Repository => new Usage_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'repo.tool_calls',
			static fn( Container $c ): Tool_Call_Repository => new Tool_Call_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'repo.intents',
			static fn( Container $c ): Intent_Repository => new Intent_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'repo.idempotency',
			static fn( Container $c ): Idempotency_Repository => new Idempotency_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'repo.audit',
			static fn( Container $c ): Audit_Repository => new Audit_Repository( $c->get( 'tables' ) )
		);

		$container->set(
			'audit',
			static fn( Container $c ): Audit_Logger => new Audit_Logger(
				$c->get( 'repo.audit' ),
				$c->get( 'logger' ),
				$c->get( 'redactor' )
			)
		);

		$container->set(
			'session.bridge',
			static fn(): Session_Bridge => new Session_Bridge()
		);

		$container->set(
			'identity',
			static fn( Container $c ): Guest_Identity => new Guest_Identity( $c->get( 'settings' ) )
		);

		$container->set(
			'sessions',
			static fn( Container $c ): Session_Manager => new Session_Manager(
				$c->get( 'repo.conversations' ),
				$c->get( 'session.bridge' ),
				$c->get( 'settings' ),
				$c->get( 'logger' )
			)
		);

		$container->set(
			'provider.registry',
			static fn(): Provider_Registry => new Provider_Registry()
		);

		$container->set(
			'http',
			static fn( Container $c ): Http_Client => new Http_Client(
				$c->get( 'urls' ),
				$c->get( 'logger' )
			)
		);

		$container->set(
			'provider.factory',
			static fn( Container $c ): Provider_Factory => new Provider_Factory(
				$c->get( 'provider.registry' ),
				$c->get( 'settings' ),
				$c->get( 'credentials' ),
				$c->get( 'logger' )
			)
		);

		$this->register_catalog_services( $container );

		$container->set(
			'frontend.ui',
			static fn( Container $c ): Ui_Payload => new Ui_Payload( $c->get( 'sanitizer' ) )
		);

		$container->set(
			'frontend.quick_actions',
			static fn( Container $c ): Quick_Actions => new Quick_Actions( $c->get( 'settings' ) )
		);

		$this->register_rest_services( $container );
		$this->register_admin_services( $container );

		$container->set(
			'cron.scheduler',
			static fn(): Scheduler => new Scheduler()
		);

		$container->set(
			'cron.cleanup',
			static fn( Container $c ): Daily_Cleanup_Job => new Daily_Cleanup_Job(
				$c->get( 'repo.conversations' ),
				$c->get( 'repo.intents' ),
				$c->get( 'repo.idempotency' ),
				$c->get( 'repo.usage' ),
				$c->get( 'repo.audit' ),
				$c->get( 'settings' ),
				$c->get( 'logger' )
			)
		);

		$container->set(
			'assets',
			static fn( Container $c ): Assets => new Assets(
				$c->get( 'admin.settings_page' ),
				$c->get( 'settings' ),
				$c->get( 'nonces' )
			)
		);

		$container->set(
			'frontend.renderer',
			static fn( Container $c ): Widget_Renderer => new Widget_Renderer( $c->get( 'settings' ) )
		);

		$container->set(
			'frontend.shortcode',
			static fn( Container $c ): Shortcode => new Shortcode(
				$c->get( 'frontend.renderer' ),
				$c->get( 'assets' )
			)
		);

		$container->set(
			'frontend.launcher',
			static fn( Container $c ): Floating_Launcher => new Floating_Launcher(
				$c->get( 'settings' ),
				$c->get( 'frontend.renderer' ),
				$c->get( 'assets' )
			)
		);

		$container->set(
			'frontend',
			static fn( Container $c ): Storefront => new Storefront(
				$c->get( 'frontend.shortcode' ),
				$c->get( 'frontend.launcher' ),
				$c->get( 'assets' )
			)
		);
	}
	/**
	 * Registers catalog, search and recommendation services.
	 *
	 * @since 0.3.0
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	private function register_catalog_services( Container $container ): void {
		$container->set(
			'sanitizer',
			static fn(): Content_Sanitizer => new Content_Sanitizer()
		);

		$container->set(
			'search.intent',
			static fn(): Intent_Extractor => new Intent_Extractor()
		);

		$container->set(
			'wc.projector',
			static fn( Container $c ): Product_Projector => new Product_Projector( $c->get( 'sanitizer' ) )
		);

		$container->set(
			'wc.catalog_query',
			static fn(): Catalog_Query => new Catalog_Query()
		);

		$container->set(
			'wc.catalog.native',
			static fn( Container $c ): Catalog_Search_Service => new Catalog_Search_Service(
				$c->get( 'wc.catalog_query' ),
				$c->get( 'cache' ),
				$c->get( 'sanitizer' )
			)
		);

		$container->set(
			'search.woocommerce',
			static fn( Container $c ): WooCommerce_Search_Provider => new WooCommerce_Search_Provider(
				$c->get( 'wc.catalog.native' )
			)
		);

		$container->set(
			'wc.products',
			static fn( Container $c ): Product_Service => new Product_Service( $c->get( 'wc.projector' ) )
		);

		$container->set(
			'wc.variations',
			static fn( Container $c ): Variation_Service => new Variation_Service( $c->get( 'wc.projector' ) )
		);

		$container->set(
			'search.config',
			static fn( Container $c ): Search_Config => new Search_Config(
				$c->get( 'settings' ),
				$c->get( 'feature.gate' )
			)
		);

		$container->set(
			'search.mapper',
			static fn(): Taxonomy_Mapper => new Taxonomy_Mapper()
		);

		$container->set(
			'search.validator',
			static fn( Container $c ): Candidate_Validator => new Candidate_Validator(
				$c->get( 'wc.products' ),
				$c->get( 'wc.variations' )
			)
		);

		$container->set(
			'search.ranker',
			static fn( Container $c ): Result_Ranker => new Result_Ranker( $c->get( 'wc.products' ) )
		);

		$container->set(
			'search.router',
			static fn( Container $c ): Search_Router => new Search_Router(
				$c->get( 'wc.catalog.native' ),
				$c->get( 'search.validator' ),
				$c->get( 'search.ranker' ),
				$c->get( 'search.config' )
			)
		);

		$container->set(
			'wc.catalog',
			static fn( Container $c ): Search_Router => $c->get( 'search.router' )
		);

		$container->set(
			'search.tool',
			static fn( Container $c ): Search_Products_Tool => new Search_Products_Tool(
				$c->get( 'wc.catalog' ),
				$c->get( 'wc.products' ),
				$c->get( 'search.intent' ),
				$c->get( 'search.mapper' ),
				$c->get( 'search.config' )
			)
		);

		$container->set(
			'search.catalog_turn',
			static fn( Container $c ): Catalog_Search_Turn => new Catalog_Search_Turn(
				$c->get( 'search.tool' ),
				$c->get( 'search.intent' ),
				$c->get( 'wc.products' ),
				$c->get( 'tools.executor' ),
				$c->get( 'recommend.service' ),
				$c->get( 'recommend.builder' ),
				$c->get( 'language.fallbacks' )
			)
		);

		$container->set(
			'search.examples',
			static fn( Container $c ): Search_Example_Generator => new Search_Example_Generator(
				$c->get( 'settings' ),
				$c->get( 'cache' ),
				$c->get( 'sanitizer' )
			)
		);

		$container->set(
			'wc.stock',
			static fn( Container $c ): Stock_Service => new Stock_Service( $c->get( 'wc.projector' ) )
		);

		$container->set(
			'cart.bootstrapper',
			static fn(): Cart_Session_Bootstrapper => new Cart_Session_Bootstrapper()
		);

		$container->set(
			'cart.session_proof',
			static fn( Container $c ): Cart_Session_Proof => new Cart_Session_Proof( $c->get( 'cart.bootstrapper' ) )
		);

		$container->set(
			'cart.guard',
			static fn(): Cart_Guard => new Cart_Guard()
		);

		$container->set(
			'wc.cart',
			static fn( Container $c ): Cart_Service => new Cart_Service(
				$c->get( 'cart.bootstrapper' ),
				$c->get( 'wc.projector' ),
				$c->get( 'cart.guard' ),
				$c->get( 'sanitizer' )
			)
		);

		$container->set(
			'confirmations',
			static fn( Container $c ): Confirmation_Broker => new Confirmation_Broker(
				$c->get( 'repo.intents' ),
				$c->get( 'repo.idempotency' ),
				$c->get( 'audit' )
			)
		);

		$container->set(
			'wc.related',
			static fn( Container $c ): Related_Product_Source => new Related_Product_Source( $c->get( 'wc.projector' ) )
		);

		$container->set(
			'recommend.filter',
			static fn(): Candidate_Filter => new Candidate_Filter()
		);

		$container->set(
			'recommend.scorer',
			static fn( Container $c ): Requirement_Scorer => new Requirement_Scorer( $c->get( 'sanitizer' ) )
		);

		$container->set(
			'recommender',
			static fn( Container $c ): Recommender => new Recommender(
				$c->get( 'wc.catalog' ),
				$c->get( 'wc.products' ),
				$c->get( 'wc.related' ),
				$c->get( 'recommend.filter' ),
				$c->get( 'recommend.scorer' )
			)
		);

		$container->set(
			'recommend.config',
			static fn( Container $c ): Recommendation_Config => new Recommendation_Config(
				$c->get( 'settings' ),
				$c->get( 'feature.gate' )
			)
		);

		$container->set(
			'recommend.classifier',
			static fn(): Recommendation_Classifier => new Recommendation_Classifier()
		);

		$container->set(
			'recommend.builder',
			static fn( Container $c ): Recommendation_Context_Builder => new Recommendation_Context_Builder(
				$c->get( 'wc.cart' )
			)
		);

		$container->set(
			'recommend.service',
			static fn( Container $c ): Recommendation_Service => new Recommendation_Service(
				$c->get( 'recommend.config' ),
				$c->get( 'recommender' ),
				$c->get( 'wc.products' ),
				$c->get( 'wc.related' ),
				$c->get( 'recommend.classifier' ),
				$c->get( 'cache' ),
				$c->get( 'logger' )
			)
		);

		$container->set(
			'comparer',
			static fn( Container $c ): Product_Comparer => new Product_Comparer(
				$c->get( 'wc.products' ),
				$c->get( 'sanitizer' )
			)
		);

		$container->set(
			'wc.orders',
			static fn( Container $c ): Wc_Order_Reader => new Wc_Order_Reader( $c->get( 'sanitizer' ) )
		);

		$container->set(
			'order.grants',
			static fn( Container $c ): Conversation_Guest_Order_Grant_Store => new Conversation_Guest_Order_Grant_Store(
				$c->get( 'repo.conversations' )
			)
		);

		$container->set(
			'order.service',
			static fn( Container $c ): Order_Service => new Order_Service(
				$c->get( 'wc.orders' ),
				$c->get( 'order.grants' ),
				static fn( string $value ): string => $c->get( 'identity' )->hash( 'order:' . $value ),
				$c->get( 'rest.limiter' ),
				$c->get( 'audit' )
			)
		);

		$container->set(
			'tools.registry',
			static fn( Container $c ): Tool_Registry => new Tool_Registry( $c->get( 'settings' ) )
		);

		$container->set(
			'tools.validator',
			static fn(): Schema_Validator => new Schema_Validator()
		);

		$container->set(
			'tools.gate',
			static fn( Container $c ): Capability_Gate => new Capability_Gate( $c->get( 'settings' ) )
		);

		$container->set(
			'tools.executor',
			static fn( Container $c ): Tool_Executor => new Tool_Executor(
				$c->get( 'tools.registry' ),
				$c->get( 'tools.validator' ),
				$c->get( 'tools.gate' ),
				$c->get( 'logger' ),
				$c->get( 'repo.tool_calls' ),
				$c->get( 'confirmations' ),
				$c->get( 'redactor' )
			)
		);

		$container->set(
			'privacy.exporter',
			static fn( Container $c ): Personal_Data_Exporter => new Personal_Data_Exporter(
				$c->get( 'repo.conversations' ),
				$c->get( 'repo.messages' ),
				$c->get( 'repo.tool_calls' )
			)
		);

		$container->set(
			'privacy.eraser',
			static fn( Container $c ): Personal_Data_Eraser => new Personal_Data_Eraser(
				$c->get( 'repo.conversations' )
			)
		);

		$container->set(
			'privacy.registrar',
			static fn( Container $c ): Privacy_Registrar => new Privacy_Registrar(
				$c->get( 'privacy.exporter' ),
				$c->get( 'privacy.eraser' )
			)
		);

		$container->set(
			'sales.playbook',
			static fn(): Sales_Playbook => new Sales_Playbook()
		);

		$container->set(
			'sales.state',
			static fn( Container $c ): Sales_State_Store => new Sales_State_Store(
				$c->get( 'repo.conversations' ),
				$c->get( 'search.intent' )
			)
		);

		$container->set(
			'tools.orchestrator',
			static fn( Container $c ): Tool_Orchestrator => new Tool_Orchestrator(
				$c->get( 'tools.executor' ),
				$c->get( 'sales.playbook' ),
				new Tool_Argument_Guard(),
				new Tool_Abuse_Guard()
			)
		);

		$container->set(
			'agent.grounding',
			static fn(): Grounding_Builder => new Grounding_Builder()
		);

		$container->set(
			'agent.prompts',
			static fn( Container $c ): Prompt_Composer => new Prompt_Composer(
				array(
					new Identity_Fragment(),
					new Policy_Fragment(),
					new Language_Fragment(),
					new Tool_Usage_Fragment(),
					new Cart_Context_Fragment( $c->get( 'wc.cart' ) ),
					new Grounding_Fragment( $c->get( 'agent.grounding' ) ),
				)
			)
		);

		$container->set(
			'agent.guardrails',
			static fn( Container $c ): Guardrail_Chain => new Guardrail_Chain(
				array(
					new Input_Guardrail( $c->get( 'settings' ), $c->get( 'sanitizer' ) ),
					new Injection_Guardrail(),
					new Price_Claim_Guardrail(),
					new Html_Strip_Guardrail(),
				)
			)
		);

		$container->set(
			'agent.runner',
			static function ( Container $c ): Agent_Runner {
				$factory = $c->get( 'provider.factory' );

				return new Agent_Runner(
					$factory->create(),
					$c->get( 'tools.registry' ),
					$c->get( 'tools.orchestrator' ),
					$c->get( 'agent.prompts' ),
					$c->get( 'agent.guardrails' ),
					$c->get( 'agent.grounding' ),
					$c->get( 'settings' ),
					$c->get( 'sanitizer' ),
					$c->get( 'logger' ),
					$factory->create_fallback(),
					$c->get( 'repo.usage' )
				);
			}
		);

		$container->set(
			'agent.turns',
			static fn( Container $c ): Turn_Handler => new Turn_Handler(
				$c->get( 'provider.factory' ),
				$c->get( 'tools.registry' ),
				$c->get( 'tools.orchestrator' ),
				$c->get( 'agent.prompts' ),
				$c->get( 'agent.guardrails' ),
				$c->get( 'agent.grounding' ),
				$c->get( 'settings' ),
				$c->get( 'sanitizer' ),
				$c->get( 'logger' ),
				$c->get( 'repo.messages' ),
				$c->get( 'sessions' ),
				$c->get( 'sales.state' ),
				$c->get( 'repo.usage' ),
				$c->get( 'search.catalog_turn' ),
				$c->get( 'language.resolver' ),
				$c->get( 'repo.conversations' )
			)
		);
	}

	/**
	 * Registers the core catalog tools.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Registry $registry Registry.
	 * @return void
	 */
	private function register_core_tools( Tool_Registry $registry ): void {
		$container = $this->container;

		$registry->register( $container->get( 'search.tool' ) );
		$registry->register( new List_Categories_Tool( $container->get( 'wc.catalog' ) ) );
		$registry->register( new Get_Product_Details_Tool( $container->get( 'wc.products' ) ) );
		$registry->register( new List_Product_Variations_Tool( $container->get( 'wc.variations' ) ) );
		$registry->register( new Check_Availability_Tool( $container->get( 'wc.stock' ) ) );
		$registry->register(
			new Recommend_Products_Tool(
				$container->get( 'recommender' ),
				$container->get( 'search.intent' ),
				$container->get( 'recommend.service' ),
				$container->get( 'recommend.builder' )
			)
		);
		$registry->register( new Compare_Products_Tool( $container->get( 'comparer' ) ) );
		$registry->register(
			new Answer_From_Product_Content_Tool(
				$container->get( 'wc.products' ),
				$container->get( 'sanitizer' )
			)
		);
		$registry->register( new Get_Cart_Tool( $container->get( 'wc.cart' ) ) );
		$registry->register( new Add_To_Cart_Tool( $container->get( 'wc.cart' ) ) );
		$registry->register( new Update_Quantity_Tool( $container->get( 'wc.cart' ) ) );
		$registry->register( new Remove_From_Cart_Tool( $container->get( 'wc.cart' ) ) );
		$registry->register( new Clear_Cart_Tool( $container->get( 'wc.cart' ) ) );
		$registry->register( new List_My_Orders_Tool( $container->get( 'order.service' ) ) );
		$registry->register( new Get_Order_Tool( $container->get( 'order.service' ) ) );
		$registry->register( new Verify_Guest_Order_Tool( $container->get( 'order.service' ) ) );
	}

	/**
	 * Registers the shipped AI provider adapters.
	 *
	 * @since 0.6.0
	 *
	 * @param Provider_Registry $registry Registry.
	 * @return void
	 */
	private function register_core_providers( Provider_Registry $registry ): void {
		$container = $this->container;

		$registry->register_lazy(
			Openai_Provider::ID,
			__( 'OpenAI', 'woassistcart-ai' ),
			static fn(): Openai_Provider => new Openai_Provider(
				$container->get( 'http' ),
				$container->get( 'credentials' )->get( Openai_Provider::ID ),
				$container->get( 'settings' )
			)
		);

		$registry->register_lazy(
			Gemini_Provider::ID,
			__( 'Google Gemini', 'woassistcart-ai' ),
			static fn(): Gemini_Provider => new Gemini_Provider(
				$container->get( 'http' ),
				$container->get( 'credentials' )->get( Gemini_Provider::ID ),
				$container->get( 'settings' )
			)
		);
	}

	/**
	 * Registers the transport-layer services.
	 *
	 * @since 0.2.0
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	private function register_rest_services( Container $container ): void {
		$container->set(
			'rest.cookie_bootstrap',
			static fn(): Cookie_Auth_Bootstrap => new Cookie_Auth_Bootstrap()
		);

		$container->set(
			'rest.errors',
			static fn(): Error_Mapper => new Error_Mapper()
		);

		$container->set(
			'rest.limiter',
			static fn( Container $c ): Rate_Limiter => new Rate_Limiter(
				$c->get( 'cache' ),
				$c->get( 'settings' )
			)
		);

		$container->set(
			'rest.tokens',
			static fn( Container $c ): Conversation_Token => new Conversation_Token( $c->get( 'settings' ) )
		);

		$container->set(
			'rest.actors',
			static fn( Container $c ): Actor_Resolver => new Actor_Resolver(
				$c->get( 'identity' ),
				$c->get( 'session.bridge' )
			)
		);

		$container->set(
			'rest.permissions',
			static fn( Container $c ): Permissions => new Permissions(
				$c->get( 'settings' ),
				$c->get( 'nonces' ),
				$c->get( 'rest.limiter' ),
				$c->get( 'rest.actors' ),
				$c->get( 'rest.tokens' ),
				$c->get( 'repo.conversations' ),
				$c->get( 'cart.session_proof' )
			)
		);

		$container->set(
			'rest.registrar',
			static fn( Container $c ): Route_Registrar => new Route_Registrar(
				array(
					new Config_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'settings' ),
						$c->get( 'nonces' ),
						$c->get( 'rest.permissions' ),
						$c->get( 'frontend.quick_actions' ),
						$c->get( 'search.examples' )
					),
					new Conversation_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'sessions' ),
						$c->get( 'rest.permissions' )
					),
					new Message_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'agent.turns' ),
						$c->get( 'sessions' ),
						$c->get( 'frontend.ui' ),
						$c->get( 'rest.permissions' ),
						$c->get( 'frontend.quick_actions' ),
						$c->get( 'provider.factory' ),
						$c->get( 'audit' ),
						$c->get( 'language.fallbacks' ),
						$c->get( 'language.resolver' ),
						$c->get( 'search.examples' )
					),
					new Product_Refresh_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'wc.products' ),
						$c->get( 'wc.stock' ),
						$c->get( 'rest.permissions' )
					),
					new Product_Compare_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'comparer' ),
						$c->get( 'frontend.ui' ),
						$c->get( 'rest.permissions' )
					),
					new Catalog_Search_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'rest.permissions' ),
						$c->get( 'frontend.ui' ),
						new Storefront_Search( $c->get( 'search.tool' ), $c->get( 'settings' ) ),
						$c->get( 'settings' )
					),
					new Recommendations_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'recommend.service' ),
						$c->get( 'recommend.builder' ),
						$c->get( 'recommend.config' ),
						$c->get( 'frontend.ui' ),
						$c->get( 'rest.permissions' )
					),
					new Product_Variations_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'wc.variations' ),
						$c->get( 'sanitizer' ),
						$c->get( 'rest.permissions' )
					),
					new Cart_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'wc.cart' ),
						$c->get( 'tools.registry' ),
						$c->get( 'confirmations' ),
						$c->get( 'sessions' ),
						$c->get( 'settings' ),
						$c->get( 'frontend.ui' ),
						$c->get( 'rest.permissions' )
					),
					new Confirm_Controller(
						$c->get( 'rest.errors' ),
						$c->get( 'confirmations' ),
						$c->get( 'tools.registry' ),
						$c->get( 'sessions' ),
						$c->get( 'frontend.ui' ),
						$c->get( 'rest.permissions' )
					),
				),
				$c->get( 'logger' )
			)
		);
	}

	/**
	 * Registers the admin services.
	 *
	 * @since 0.2.0
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	private function register_admin_services( Container $container ): void {
		$container->set(
			'admin.notices',
			static fn(): Notices => new Notices()
		);

		$container->set(
			'admin.status',
			static fn( Container $c ): System_Status => new System_Status(
				$c->get( 'requirements' ),
				$c->get( 'settings' ),
				$c->get( 'tables' ),
				$c->get( 'migrator' ),
				$c->get( 'provider.factory' )
			)
		);

		$container->set(
			'admin.dashboard',
			static fn( Container $c ): Dashboard => new Dashboard(
				$c->get( 'settings' ),
				$c->get( 'provider.registry' ),
				$c->get( 'tables' ),
				$c->get( 'repo.usage' ),
				$c->get( 'repo.conversations' ),
				$c->get( 'repo.tool_calls' )
			)
		);

		$container->set(
			'admin.ajax',
			static fn( Container $c ): Ajax => new Ajax(
				$c->get( 'credentials' ),
				$c->get( 'provider.factory' ),
				$c->get( 'audit' )
			)
		);

		$container->set(
			'admin.settings_page',
			static fn( Container $c ): Settings_Page => new Settings_Page(
				$c->get( 'settings' ),
				$c->get( 'credentials' ),
				$c->get( 'provider.registry' ),
				$c->get( 'urls' ),
				$c->get( 'audit' ),
				$c->get( 'admin.status' ),
				$c->get( 'admin.dashboard' )
			)
		);

		$container->set(
			'admin.menu',
			static fn( Container $c ): Menu => new Menu( $c->get( 'admin.settings_page' ) )
		);
	}
}
