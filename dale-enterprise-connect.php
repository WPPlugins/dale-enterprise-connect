<?php
/**
 * Plugin Name: Dale Enterprise Connect for WooCommerce
 * Plugin URI: https://dalesuite.com/connect/woocommerce
 * Description: Conecta tus ventas de WooCommerce con Dale Enterprise (dalesuite.com) para inventario y facturación electrónica. Dale Enterprise es un servicio independiente y no está afiliado a WooCommerce.
 * Version: 0.4.1
 * Requires at least: 6.3
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Dale Enterprise
 * Author URI: https://dalesuite.com
 * Text Domain: dale-enterprise-connect
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

final class Dale_Connect_For_WooCommerce {
	const OPTION_NAME   = 'dale_connect_for_woocommerce';
	const VERSION       = '0.4.1';
	const DELIVERY_HOOK = 'dale_connect_for_woocommerce_deliver_order';
	const ACTION_GROUP  = 'dale-enterprise-connect';
	const PAGE_SLUG     = 'dale-enterprise-connect';
	const MAX_RETRIES   = 3;
	const RETRY_DELAYS  = array( 300, 900, 3600 );

	private static bool $rendered_fiscal_box = false;

	public static function init(): void {
		add_action( 'plugins_loaded', array( __CLASS__, 'bootstrap' ) );
	}

	public static function bootstrap(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_required_notice' ) );
			return;
		}

		// Ajustes de conexión y menú
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_plans_refresh' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ), 58 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_checkout_assets' ) );
		add_action( self::DELIVERY_HOOK, array( __CLASS__, 'deliver_scheduled_order' ), 10, 3 );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'send_new_order' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'send_status_change' ), 20, 4 );

		// Paso Único de Facturación Fiscal en Checkout (Sin duplicaciones)
		add_action( 'woocommerce_before_checkout_billing_form', array( __CLASS__, 'render_fiscal_checkout_box' ), 5 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_fiscal_checkout_fields' ) );

		// AJAX Session Persistence para capturar datos en vivo (Gutenberg Blocks + Classic)
		add_action( 'wc_ajax_dale_save_fiscal_session', array( __CLASS__, 'ajax_save_fiscal_session' ) );
		add_action( 'wp_ajax_dale_save_fiscal_session', array( __CLASS__, 'ajax_save_fiscal_session' ) );
		add_action( 'wp_ajax_nopriv_dale_save_fiscal_session', array( __CLASS__, 'ajax_save_fiscal_session' ) );

		// Guardado universal de metadatos fiscales en todos los flujos de creación de orden
		add_action( 'woocommerce_checkout_update_order_meta', array( __CLASS__, 'save_fiscal_order_meta' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'save_fiscal_order_meta' ), 10, 1 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_fiscal_order_meta' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api_save_fiscal_order_meta' ), 10, 2 );

		// MetaBox Principal Amplio en Gestión de Pedidos (HPOS y Clásico)
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_order_metabox' ), 20, 2 );
		add_action( 'wp_ajax_dale_manual_sync_order_ajax', array( __CLASS__, 'handle_manual_sync_order_ajax' ) );
		add_action( 'admin_post_dale_manual_sync_order', array( __CLASS__, 'handle_manual_sync_order' ) );
		add_action( 'admin_notices', array( __CLASS__, 'display_manual_sync_notice' ) );

		// Visualización para el cliente en Thank You Page y Mi Cuenta
		add_action( 'woocommerce_order_details_after_customer_details', array( __CLASS__, 'display_customer_fiscal_order_data' ), 10, 1 );
	}

	public static function woocommerce_required_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' .
			esc_html__( 'Dale Enterprise Connect for WooCommerce requires WooCommerce to be active.', 'dale-enterprise-connect' ) .
			'</p></div>';
	}

	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'woocommerce_page_' . self::PAGE_SLUG === $hook_suffix ) {
			wp_enqueue_style(
				'dale-enterprise-connect-admin',
				plugins_url( 'assets/admin.css', __FILE__ ),
				array(),
				self::VERSION
			);
			wp_enqueue_script(
				'dale-enterprise-connect-admin',
				plugins_url( 'assets/admin.js', __FILE__ ),
				array(),
				self::VERSION,
				true
			);
		}

		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'dale-enterprise-connect-order',
			plugins_url( 'assets/order.css', __FILE__ ),
			array(),
			self::VERSION
		);
		wp_enqueue_script(
			'dale-enterprise-connect-order',
			plugins_url( 'assets/order.js', __FILE__ ),
			array( 'jquery' ),
			self::VERSION,
			true
		);
		wp_localize_script(
			'dale-enterprise-connect-order',
			'daleEnterpriseConnectOrder',
			array(
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'sending'          => __( 'Enviando a Dale Enterprise...', 'dale-enterprise-connect' ),
				'successFallback'  => __( '¡Pedido sincronizado con éxito!', 'dale-enterprise-connect' ),
				'errorFallback'    => __( 'Error desconocido al sincronizar.', 'dale-enterprise-connect' ),
				'transportError'   => __( 'Error de comunicación con WordPress.', 'dale-enterprise-connect' ),
			)
		);
	}

	public static function enqueue_checkout_assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ( ! is_checkout() && ! is_wc_endpoint_url( 'order-pay' ) ) ) {
			return;
		}

		wp_enqueue_script(
			'dale-enterprise-connect-checkout',
			plugins_url( 'assets/checkout.js', __FILE__ ),
			array( 'jquery' ),
			self::VERSION,
			true
		);
		wp_localize_script(
			'dale-enterprise-connect-checkout',
			'daleEnterpriseConnect',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'dale_enterprise_save_fiscal_session' ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Ajustes y Configuración Avanzada
	// -------------------------------------------------------------------------

	public static function register_settings(): void {
		register_setting(
			'dale_connect_for_woocommerce',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(
					'trigger_statuses' => array( 'processing', 'completed' ),
					'order_mode'       => 'confirm',
					'default_country'  => 'CL',
				),
			)
		);

		add_settings_section(
			'dale_connect_connection',
			__( '1. Conexión con Dale Enterprise', 'dale-enterprise-connect' ),
			function (): void {
				echo '<p>' . esc_html__( 'Copia la dirección segura y la clave de validación provistas en el canal de Dale Connect.', 'dale-enterprise-connect' ) . '</p>';
			},
			'dale-enterprise-connect'
		);

		add_settings_field(
			'endpoint',
			__( 'Dirección de recepción Dale Enterprise', 'dale-enterprise-connect' ),
			array( __CLASS__, 'render_endpoint_field' ),
			'dale-enterprise-connect',
			'dale_connect_connection'
		);
		add_settings_field(
			'webhook_secret',
			__( 'Clave de validación', 'dale-enterprise-connect' ),
			array( __CLASS__, 'render_secret_field' ),
			'dale-enterprise-connect',
			'dale_connect_connection'
		);

		add_settings_section(
			'dale_connect_rules',
			__( '2. Reglas de Emisión y Disparo', 'dale-enterprise-connect' ),
			function (): void {
				echo '<p>' . esc_html__( 'Configura cuándo y cómo se deben emitir los pedidos y documentos tributarios hacia Dale Enterprise.', 'dale-enterprise-connect' ) . '</p>';
			},
			'dale-enterprise-connect'
		);

		add_settings_field(
			'trigger_statuses',
			__( 'Estados de pedido que disparan el envío', 'dale-enterprise-connect' ),
			array( __CLASS__, 'render_trigger_statuses_field' ),
			'dale-enterprise-connect',
			'dale_connect_rules'
		);

		add_settings_field(
			'order_mode',
			__( 'Modo de creación en Dale', 'dale-enterprise-connect' ),
			array( __CLASS__, 'render_order_mode_field' ),
			'dale-enterprise-connect',
			'dale_connect_rules'
		);

		add_settings_field(
			'default_country',
			__( 'País fiscal predeterminado', 'dale-enterprise-connect' ),
			array( __CLASS__, 'render_default_country_field' ),
			'dale-enterprise-connect',
			'dale_connect_rules'
		);
	}

	public static function sanitize_settings( $input ): array {
		$previous = self::settings();
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$endpoint = isset( $input['endpoint'] ) ? esc_url_raw( trim( (string) $input['endpoint'] ) ) : '';
		$secret   = isset( $input['webhook_secret'] ) ? trim( sanitize_text_field( (string) $input['webhook_secret'] ) ) : '';

		if ( '' !== $endpoint && ! self::is_valid_endpoint( $endpoint ) ) {
			add_settings_error(
				self::OPTION_NAME,
				'invalid_endpoint',
				__( 'La dirección de recepción debe usar HTTPS y pertenecer a un canal de Dale Enterprise (https://.../connect/webhooks/woocommerce/...). Las direcciones HTTP o inválidas no se guardan.', 'dale-enterprise-connect' )
			);
			$previous_endpoint = isset( $previous['endpoint'] ) ? (string) $previous['endpoint'] : '';
			$endpoint          = self::is_valid_endpoint( $previous_endpoint ) ? $previous_endpoint : '';
		}

		if ( '' !== $secret && strlen( $secret ) < 8 ) {
			add_settings_error(
				self::OPTION_NAME,
				'invalid_secret',
				__( 'La clave de validación ingresada parece incompleta. Cópiala nuevamente desde Dale Enterprise. El valor anterior se conservó.', 'dale-enterprise-connect' )
			);
			$previous_secret = isset( $previous['webhook_secret'] ) ? (string) $previous['webhook_secret'] : '';
			$secret          = strlen( $previous_secret ) >= 8 ? $previous_secret : '';
		}

		$allowed_statuses = array( 'processing', 'completed', 'on-hold', 'pending' );
		$trigger_statuses = isset( $input['trigger_statuses'] ) && is_array( $input['trigger_statuses'] )
			? array_map( 'sanitize_key', $input['trigger_statuses'] )
			: array( 'processing', 'completed' );
		$trigger_statuses = array_values( array_intersect( $trigger_statuses, $allowed_statuses ) );
		if ( empty( $trigger_statuses ) ) {
			$trigger_statuses = array( 'processing', 'completed' );
		}

		$order_mode = in_array( $input['order_mode'] ?? '', array( 'confirm', 'draft' ), true )
			? $input['order_mode']
			: 'confirm';

		$default_country = in_array( $input['default_country'] ?? '', array( 'CL', 'PE', 'EC', 'PA', 'VE', 'DO', 'CO' ), true )
			? $input['default_country']
			: 'CL';

		return array(
			'endpoint'         => $endpoint,
			'webhook_secret'   => $secret,
			'trigger_statuses' => $trigger_statuses,
			'order_mode'       => $order_mode,
			'default_country'  => $default_country,
		);
	}

	public static function add_settings_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Dale Enterprise', 'dale-enterprise-connect' ),
			__( 'Dale Enterprise', 'dale-enterprise-connect' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<div class="dale-enterprise-wrap">
				<!-- Header Principal con Logo Dale Enterprise -->
				<div class="dale-enterprise-hero">
					<div class="dale-enterprise-hero-content">
						<div style="display: flex; align-items: center; gap: 14px; margin-bottom: 8px;">
							<span class="dale-enterprise-mark" aria-hidden="true">DE</span>
							<div>
								<div style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: #5eead4;">DALE ENTERPRISE</div>
								<h1><?php esc_html_e( 'Dale Enterprise Connect for WooCommerce', 'dale-enterprise-connect' ); ?></h1>
							</div>
							<span style="display: inline-block; font-size: 11px; font-weight: 700; text-transform: uppercase; background: rgba(255,255,255,0.18); padding: 3px 8px; border-radius: 6px; letter-spacing: 0.5px; margin-left: 4px;">v<?php echo esc_html( self::VERSION ); ?></span>
						</div>
						<p><?php esc_html_e( 'Automatiza tu facturación electrónica multipaís (DTE / e-CF / SRI / DIAN / SENIAT), control de inventario en tiempo real y trazabilidad con Dale Enterprise.', 'dale-enterprise-connect' ); ?></p>
					</div>
					<div>
						<a href="https://dalesuite.com/planes" target="_blank" rel="noopener noreferrer" class="dale-enterprise-cta-btn">
							🚀 <?php esc_html_e( 'Ver Planes y Precios', 'dale-enterprise-connect' ); ?>
						</a>
					</div>
				</div>

				<!-- Navegación por Pestañas -->
				<div class="dale-nav-tabs" id="dale-settings-tabs">
					<a class="dale-nav-tab active" data-tab="tab-conexion">⚙️ <?php esc_html_e( 'Conexión y Webhooks', 'dale-enterprise-connect' ); ?></a>
					<a class="dale-nav-tab" data-tab="tab-fiscal">🏢 <?php esc_html_e( 'Facturación Multipaís', 'dale-enterprise-connect' ); ?></a>
					<a class="dale-nav-tab" data-tab="tab-planes">💼 <?php esc_html_e( 'Planes y Membresías', 'dale-enterprise-connect' ); ?></a>
					<a class="dale-nav-tab" data-tab="tab-soporte">❓ <?php esc_html_e( 'Soporte y Diagnóstico', 'dale-enterprise-connect' ); ?></a>
				</div>

				<!-- PESTAÑA 1: CONEXIÓN Y WEBHOOKS -->
				<div class="dale-tab-pane active" id="tab-conexion">
					<div class="dale-enterprise-card">
						<p class="dale-enterprise-status"><?php echo esc_html( self::is_configured() ? __( '● Canal Dale Conectado y Operativo', 'dale-enterprise-connect' ) : __( '○ Pendiente de configuración', 'dale-enterprise-connect' ) ); ?></p>
						
						<form action="options.php" method="post">
							<?php
							settings_errors( self::OPTION_NAME );
							settings_fields( 'dale_connect_for_woocommerce' );
							do_settings_sections( 'dale-enterprise-connect' );
							submit_button( __( 'Guardar configuración de conexión', 'dale-enterprise-connect' ) );
							?>
						</form>
					</div>
				</div>

				<!-- PESTAÑA 2: FACTURACIÓN MULTIPAÍS -->
				<div class="dale-tab-pane" id="tab-fiscal">
					<div class="dale-enterprise-card">
						<h2 style="margin: 0 0 8px; font-size: 18px; color: #0a2e44;">🌎 <?php esc_html_e( 'Soporte Fiscal para 7 Países de Latinoamérica', 'dale-enterprise-connect' ); ?></h2>
						<p style="margin: 0 0 18px; font-size: 13.5px; color: #475569; line-height: 1.6;">
							<?php esc_html_e( 'Dale Connect inyecta automáticamente los campos fiscales en el checkout de WooCommerce (clásico y bloques Gutenberg) según el país del cliente:', 'dale-enterprise-connect' ); ?>
						</p>

						<div style="margin-bottom: 22px;">
							<div class="dale-country-pill">🇨🇱 <strong>Chile:</strong> RUT / RUN con Módulo 11 (Boleta DTE 39 / Factura DTE 33)</div>
							<div class="dale-country-pill">🇵🇪 <strong>Perú:</strong> RUC (11 dígitos) / DNI (8 dígitos) con SUNAT</div>
							<div class="dale-country-pill">🇨🇴 <strong>Colombia:</strong> NIT / Cédula con DIAN</div>
							<div class="dale-country-pill">🇪🇨 <strong>Ecuador:</strong> RUC (13 dígitos) / Cédula con SRI</div>
							<div class="dale-country-pill">🇻🇪 <strong>Venezuela:</strong> RIF (J, G, V, E, P) / C.I. con SENIAT</div>
							<div class="dale-country-pill">🇩🇴 <strong>Rep. Dominicana:</strong> RNC (9 dígitos) / Cédula con e-CF</div>
							<div class="dale-country-pill">🇵🇦 <strong>Panamá:</strong> RUC / Cédula con DGI</div>
						</div>

						<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 18px;">
							<h3 style="margin: 0 0 8px; font-size: 15px; color: #0f172a;">📋 <?php esc_html_e( 'Reglas de Validación y Checkout Activas', 'dale-enterprise-connect' ); ?></h3>
							<ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #334155; line-height: 1.8;">
								<li><strong>Validación en tiempo real:</strong> Formateo automático mientras el cliente escribe su documento de identidad tributario.</li>
								<li><strong>Factura Electrónica:</strong> Solicita obligatoriamente Razón Social y Giro comercial cuando el cliente elige Factura.</li>
								<li><strong>Dirección Fiscal vs Envío:</strong> Permite registrar una dirección tributaria específica diferente a la dirección de entrega de productos físicos.</li>
								<li><strong>Persistencia de Sesión:</strong> Los datos se guardan inmediatamente por AJAX para evitar pérdidas en Store API.</li>
							</ul>
						</div>
					</div>
				</div>

				<!-- PESTAÑA 3: PLANES Y MEMBRESÍAS -->
				<div class="dale-tab-pane" id="tab-planes">
					<div class="dale-enterprise-card">
						<?php
						$plans       = self::fetch_dynamic_plans();
						$refresh_url = wp_nonce_url( add_query_arg( 'dale_refresh_plans', '1' ), 'dale_refresh_plans_action' );
						?>
						<div class="dale-plans-banner">
							<div>
								<strong style="color: #166534; font-size: 14px;">🎁 <?php esc_html_e( 'Comienza a costo $0 con los días de prueba gratis al registrarte.', 'dale-enterprise-connect' ); ?></strong>
								<p style="margin: 4px 0 0; font-size: 13px; color: #15803d;">
									<?php esc_html_e( 'Los días gratis se activan automáticamente al contratar. Si Dale Connect está incluido en tu plan, se sincroniza en tiempo real.', 'dale-enterprise-connect' ); ?>
								</p>
							</div>
							<div style="display: flex; gap: 8px;">
								<a href="<?php echo esc_url( $refresh_url ); ?>" class="button" style="font-weight: 600; color: #15803d; border-color: #86efac; background: #fff;" title="Actualizar catálogo en vivo desde Dale">
									🔄 <?php esc_html_e( 'Sincronizar Planes', 'dale-enterprise-connect' ); ?>
								</a>
								<a href="https://dalesuite.com/registro" target="_blank" rel="noopener noreferrer" class="button" style="font-weight: 600; border-color: #86efac; color: #166534; background: #fff;">
									<?php esc_html_e( 'Crear cuenta gratis →', 'dale-enterprise-connect' ); ?>
								</a>
							</div>
						</div>

						<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 8px;">
							<div>
								<h2 style="margin: 0 0 4px; font-size: 18px; color: #0a2e44;">💼 <?php esc_html_e( 'Planes Oficiales con Dale Connect (Sincronizados en Vivo)', 'dale-enterprise-connect' ); ?></h2>
								<p style="margin: 0; font-size: 13px; color: #64748b;"><?php esc_html_e( 'Información obtenida directamente desde tu plataforma Dale Enterprise vía API.', 'dale-enterprise-connect' ); ?></p>
							</div>
							<span style="font-size: 12px; font-weight: 700; color: #0d9e80; background: #e6fffa; padding: 4px 10px; border-radius: 999px;">● Catálogo Conectado</span>
						</div>

						<?php if ( ! empty( $plans ) ) : ?>
							<div class="dale-plans-grid">
								<?php foreach ( $plans as $plan ) : 
									$is_featured = ( $plan['tier'] ?? '' ) === 'professional' || false !== stripos( $plan['name'] ?? '', 'pro' );
									$trial_days  = intval( $plan['trial_days'] ?? 0 );
									$price       = floatval( $plan['price'] ?? 0 );
									$currency    = esc_html( $plan['currency'] ?? 'USD' );
									$tiers       = is_array( $plan['discount_tiers'] ?? null ) ? $plan['discount_tiers'] : array();
									$modules     = is_array( $plan['modules'] ?? null ) ? $plan['modules'] : array();
									$reg_url     = ! empty( $plan['registration_url'] ) ? $plan['registration_url'] : 'https://dalesuite.com/registro?plan_id=' . intval( $plan['id'] );
								?>
									<div class="dale-plan-card <?php echo esc_attr( $is_featured ? 'featured' : '' ); ?>">
										<?php if ( $is_featured ) : ?>
											<div style="position: absolute; top: -11px; right: 18px; background: #0d9e80; color: #fff; font-size: 10px; font-weight: 800; text-transform: uppercase; padding: 2px 8px; border-radius: 6px; letter-spacing: 0.5px;">RECOMENDADO</div>
										<?php endif; ?>

										<div>
											<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
												<strong style="font-size: 16px; color: <?php echo esc_attr( $is_featured ? '#0d9e80' : '#0f172a' ); ?>;">
													<?php echo esc_html( $plan['name'] ); ?>
												</strong>
												<?php if ( $trial_days > 0 ) : ?>
													<span class="dale-plan-badge" style="background: #dcfce7; color: #15803d;">
														🎁 <?php
														/* translators: %d: number of free trial days */
														echo esc_html( sprintf( __( '%1$d Free Days', 'dale-enterprise-connect' ), $trial_days ) );
														?>
													</span>
												<?php else : ?>
													<span class="dale-plan-badge" style="background: #e0f2fe; color: #0369a1;">
														<?php echo esc_html( ucfirst( $plan['tier'] ?? 'Plan' ) ); ?>
													</span>
												<?php endif; ?>
											</div>

											<div style="margin: 8px 0 12px;">
												<span style="font-size: 24px; font-weight: 800; color: #0f172a;"><?php echo esc_html( $currency . ' $' . number_format( $price, 2 ) ); ?></span>
												<span style="font-size: 12px; color: #64748b;"> / <?php echo esc_html( $plan['billing_cycle'] ?? 'mes' ); ?></span>
												<?php if ( ! empty( $plan['compare_at_price'] ) && floatval( $plan['compare_at_price'] ) > $price ) : ?>
													<span style="font-size: 13px; color: #94a3b8; text-decoration: line-through; margin-left: 6px;">
														<?php echo esc_html( $currency . ' $' . number_format( floatval( $plan['compare_at_price'] ), 2 ) ); ?>
													</span>
												<?php endif; ?>
											</div>

											<?php if ( ! empty( $plan['description'] ) ) : ?>
												<p style="font-size: 12.5px; color: #64748b; margin: 0 0 12px; line-height: 1.4;">
													<?php echo esc_html( $plan['description'] ); ?>
												</p>
											<?php endif; ?>

											<!-- Beneficios por Ciclos y Descuentos -->
											<div style="background: <?php echo esc_attr( $is_featured ? '#e6fffa' : '#f1f5f9' ); ?>; padding: 10px 12px; border-radius: 8px; margin-bottom: 14px; font-size: 12px;">
												<div style="color: <?php echo esc_attr( $is_featured ? '#0d9e80' : '#0f172a' ); ?>; font-weight: 700;">📅 Ciclos de Contratación:</div>
												<div style="color: #475569; margin-top: 3px;">
													• <strong>Monthly:</strong> <?php
													/* translators: %1$d: number of free trial days */
													echo $trial_days > 0 ? esc_html( sprintf( __( '%1$d free days + 1 month', 'dale-enterprise-connect' ), $trial_days ) ) : esc_html__( '1 month', 'dale-enterprise-connect' );
													?>
												</div>
												<?php if ( ! empty( $tiers ) ) : ?>
													<?php foreach ( $tiers as $tier ) : 
														$m = intval( $tier['from_months'] ?? $tier['months'] ?? 0 );
														$pct = floatval( $tier['percent'] ?? $tier['discount_percent'] ?? 0 );
														if ( $m > 0 && $pct > 0 ) :
													?>
														<div style="color: #475569;">
															• <strong><?php
															/* translators: %1$d: number of months */
															echo esc_html( sprintf( __( '%1$d months:', 'dale-enterprise-connect' ), $m ) );
															?></strong>
															<?php
															if ( $trial_days > 0 ) {
																/* translators: 1: free trial days, 2: months, 3: discount percent */
																echo esc_html( sprintf( __( '%1$d free days + %2$d months (%3$d%% OFF)', 'dale-enterprise-connect' ), $trial_days, $m, $pct ) );
															} else {
																/* translators: 1: months, 2: discount percent */
																echo esc_html( sprintf( __( '%1$d months with %2$d%% OFF', 'dale-enterprise-connect' ), $m, $pct ) );
															}
															?>
														</div>
													<?php endif; endforeach; ?>
												<?php endif; ?>
											</div>

											<!-- Módulos Incluidos -->
											<ul style="font-size: 12px; color: #334155; margin: 0 0 16px; padding-left: 18px; line-height: 1.6;">
												<li><strong>Facturación Electrónica:</strong> Boletas y Facturas DTE</li>
												<li><strong>Conector WooCommerce:</strong> Sincronización en tiempo real</li>
												<li><strong>Control de Inventario:</strong> Stock omnicanal</li>
												<?php if ( in_array( 'ar', $modules, true ) || in_array( 'accounting', $modules, true ) ) : ?>
													<li><strong>Finanzas:</strong> Cuentas por cobrar y reportes</li>
												<?php endif; ?>
											</ul>
										</div>

										<a href="<?php echo esc_url( $reg_url ); ?>" target="_blank" rel="noopener noreferrer" class="button <?php echo esc_attr( $is_featured ? 'button-primary' : '' ); ?>" style="text-align: center; font-weight: 700; width: 100%; <?php echo esc_attr( $is_featured ? 'background: #0d9e80; border-color: #0b8269;' : '' ); ?>">
											<?php esc_html_e( 'Elegir Plan en Dale →', 'dale-enterprise-connect' ); ?>
										</a>
									</div>
								<?php endforeach; ?>
							</div>
						<?php else : ?>
							<div style="padding: 30px; text-align: center; background: #f8fafc; border-radius: 12px; border: 1px dashed #cbd5e1; margin-top: 16px;">
								<div style="font-size: 28px; margin-bottom: 8px;">📡</div>
								<h3 style="margin: 0 0 6px; font-size: 16px; color: #0f172a;"><?php esc_html_e( 'Sin Planes con Dale Connect Disponibles', 'dale-enterprise-connect' ); ?></h3>
								<p style="margin: 0 0 14px; font-size: 13px; color: #64748b; max-width: 540px; margin-left: auto; margin-right: auto;">
									<?php esc_html_e( 'Para que un plan aparezca aquí, en Dale Enterprise ve a Suscripciones > Planes > Editar plan comercial > Módulos > Complementos (opcionales) y marca "Dale Connect".', 'dale-enterprise-connect' ); ?>
								</p>
								<a href="<?php echo esc_url( $refresh_url ); ?>" class="button button-primary" style="background: #0d9e80; border-color: #0b8269; font-weight: 700;">
									🔄 <?php esc_html_e( 'Sincronizar Catálogo de Planes', 'dale-enterprise-connect' ); ?>
								</a>
							</div>
						<?php endif; ?>

						<div style="margin-top: 18px; text-align: center; font-size: 12.5px; color: #64748b;">
							¿Tienes dudas sobre los planes? Escríbenos a <a href="mailto:soporte@dalesuite.com" style="color: #0d9e80; font-weight: 600;">soporte@dalesuite.com</a> o por Instagram <a href="https://instagram.com/dale_sireyav" target="_blank" rel="noopener noreferrer" style="color: #0d9e80; font-weight: 600;">@dale_sireyav</a>
						</div>
					</div>
				</div>

				<!-- PESTAÑA 4: SOPORTE Y DIAGNÓSTICO -->
				<div class="dale-tab-pane" id="tab-soporte">
					<div class="dale-enterprise-card">
						<h2 style="margin: 0 0 12px; font-size: 18px; color: #0a2e44;">🛠️ <?php esc_html_e( 'Diagnóstico del Entorno y Canales de Ayuda', 'dale-enterprise-connect' ); ?></h2>
						
						<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px;">
							<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px;">
								<strong style="font-size: 14px; color: #0f172a;">📊 Estado del Sistema</strong>
								<table style="width: 100%; margin-top: 10px; font-size: 12.5px; line-height: 1.8; color: #475569;">
									<tr><td><strong>Versión Plugin:</strong></td><td><?php echo esc_html( self::VERSION ); ?></td></tr>
									<tr><td><strong>Versión PHP:</strong></td><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
									<tr><td><strong>WooCommerce:</strong></td><td><?php echo esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : 'Desconocido' ); ?></td></tr>
									<tr><td><strong>Extensión cURL:</strong></td><td><?php echo function_exists( 'curl_version' ) ? '✅ Activa' : '❌ Inactiva'; ?></td></tr>
									<tr><td><strong>Extensión OpenSSL:</strong></td><td><?php echo extension_loaded( 'openssl' ) ? '✅ Activa' : '❌ Inactiva'; ?></td></tr>
								</table>
							</div>

							<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px;">
								<strong style="font-size: 14px; color: #0f172a;">💬 Contacto y Soporte Oficial</strong>
								<p style="margin: 8px 0 14px; font-size: 13px; color: #475569;">
									¿Necesitas asistencia técnica o asesoría para configurar tu facturación electrónica?
								</p>
								<div style="font-size: 13px; line-height: 1.8;">
									<div>✉️ <strong>Correo:</strong> <a href="mailto:soporte@dalesuite.com" style="color: #0d9e80; font-weight: 600;">soporte@dalesuite.com</a></div>
									<div>📷 <strong>Instagram:</strong> <a href="https://instagram.com/dale_sireyav" target="_blank" rel="noopener noreferrer" style="color: #0d9e80; font-weight: 600;">@dale_sireyav</a></div>
									<div>🌐 <strong>Portal Web:</strong> <a href="https://dalesuite.com" target="_blank" rel="noopener noreferrer" style="color: #0d9e80; font-weight: 600;">dalesuite.com</a></div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	public static function render_endpoint_field(): void {
		$settings = self::settings();
		printf(
			'<input class="regular-text code" type="url" name="%1$s[endpoint]" value="%2$s" placeholder="https://app.dalesuite.com/api/v1/connect/webhooks/woocommerce/channel-id" autocomplete="off" style="width: 100%%; max-width: 580px;" />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $settings['endpoint'] ?? '' )
		);
	}

	public static function render_secret_field(): void {
		$settings = self::settings();
		printf(
			'<input class="regular-text code" type="text" name="%1$s[webhook_secret]" value="%2$s" autocomplete="off" style="width: 100%%; max-width: 580px;" />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $settings['webhook_secret'] ?? '' )
		);
	}

	public static function render_trigger_statuses_field(): void {
		$settings = self::settings();
		$current  = $settings['trigger_statuses'] ?? array( 'processing', 'completed' );
		$current  = is_array( $current ) ? $current : array();

		$statuses = array(
			'processing' => __( 'Procesando (Pago exitoso / Por despachar - Recomendado)', 'dale-enterprise-connect' ),
			'completed'  => __( 'Completado (Venta finalizada)', 'dale-enterprise-connect' ),
			'on-hold'    => __( 'En espera (Aguardando pago/aprobación)', 'dale-enterprise-connect' ),
			'pending'    => __( 'Pendiente de pago (Al crearse el pedido)', 'dale-enterprise-connect' ),
		);

		echo '<div style="margin-top: 4px;">';
		foreach ( $statuses as $key => $label ) {
			$checked = checked( in_array( $key, $current, true ), true, false );
			printf(
				'<div class="dale-status-item"><label><input type="checkbox" name="%1$s[trigger_statuses][]" value="%2$s" %3$s /> <strong>%4$s</strong></label></div><br/>',
				esc_attr( self::OPTION_NAME ),
				esc_attr( $key ),
				esc_attr( $checked ),
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Solo se enviarán automáticamente a Dale Enterprise los pedidos que pasen por estos estados.', 'dale-enterprise-connect' ) . '</p>';
		echo '</div>';
	}

	public static function render_order_mode_field(): void {
		$settings = self::settings();
		$current  = $settings['order_mode'] ?? 'confirm';
		?>
		<select name="<?php echo esc_attr( self::OPTION_NAME ); ?>[order_mode]" style="min-width: 320px;">
			<option value="confirm" <?php selected( $current, 'confirm' ); ?>><?php esc_html_e( 'Confirmado (Genera orden confirmada y emite documento fiscal)', 'dale-enterprise-connect' ); ?></option>
			<option value="draft" <?php selected( $current, 'draft' ); ?>><?php esc_html_e( 'Borrador (Crea la orden en borrador para revisión en Dale)', 'dale-enterprise-connect' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Elige si deseas que los pedidos ingresen confirmados con facturación inmediata o en borrador.', 'dale-enterprise-connect' ); ?></p>
		<?php
	}

	public static function render_default_country_field(): void {
		$settings = self::settings();
		$current  = $settings['default_country'] ?? 'CL';
		$countries = array(
			'CL' => 'Chile (RUT / Boleta vs Factura)',
			'PE' => 'Perú (RUC / DNI / Boleta vs Factura)',
			'EC' => 'Ecuador (RUC / Cédula / SRI)',
			'PA' => 'Panamá (RUC / Cédula / DGI)',
			'VE' => 'Venezuela (RIF / C.I. / SENIAT)',
			'DO' => 'República Dominicana (RNC / Cédula / e-CF)',
			'CO' => 'Colombia (NIT / Cédula / DIAN)',
		);
		?>
		<select name="<?php echo esc_attr( self::OPTION_NAME ); ?>[default_country]" style="min-width: 320px;">
			<?php foreach ( $countries as $code => $name ) : ?>
				<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $current, $code ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	// -------------------------------------------------------------------------
	// Paso Único y Exclusivo de Facturación Fiscal en Checkout
	// -------------------------------------------------------------------------

	public static function render_fiscal_checkout_box( $checkout = null ): void {
		if ( self::$rendered_fiscal_box ) {
			return;
		}
		self::$rendered_fiscal_box = true;

		$checkout       = $checkout instanceof WC_Checkout ? $checkout : WC()->checkout();
		$current_doc    = $checkout ? $checkout->get_value( 'billing_document_type' ) : 'boleta';
		$current_tax    = $checkout ? $checkout->get_value( 'billing_tax_id' ) : '';
		$current_legal  = $checkout ? $checkout->get_value( 'billing_legal_name' ) : '';
		$current_giro   = $checkout ? $checkout->get_value( 'billing_activity_giro' ) : '';
		$same_as_ship   = $checkout ? ( $checkout->get_value( 'billing_same_as_shipping' ) !== 'no' ) : true;
		$fiscal_address = $checkout ? $checkout->get_value( 'billing_fiscal_address' ) : '';
		$fiscal_city    = $checkout ? $checkout->get_value( 'billing_fiscal_city' ) : '';
		$fiscal_state   = $checkout ? $checkout->get_value( 'billing_fiscal_state' ) : '';
		?>
		<div id="dale-fiscal-checkout-card" class="dale-fiscal-checkout-box" style="margin-bottom: 26px; padding: 24px; border: 1.5px solid #dce7e9; border-radius: 14px; background: #ffffff; box-shadow: 0 4px 16px rgba(10, 46, 68, 0.05);">
			<h3 style="margin-top: 0; margin-bottom: 16px; font-size: 18px; color: #0a2e44; display: flex; align-items: center; gap: 8px; font-weight: 700;">
				📄 <?php esc_html_e( 'Datos de Facturación y Comprobante Tributario', 'dale-enterprise-connect' ); ?>
			</h3>
			<div class="dale-fiscal-fields-wrapper">
				<!-- Selector de Documento -->
				<p class="form-row form-row-wide" id="billing_document_type_field" style="margin-bottom: 16px;">
					<label for="billing_document_type" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;"><?php esc_html_e( '¿Qué tipo de comprobante necesitas?', 'dale-enterprise-connect' ); ?> <abbr class="required" title="obligatorio" style="color: #dc2626;">*</abbr></label>
					<span class="woocommerce-input-wrapper">
						<select name="billing_document_type" id="billing_document_type" class="select" style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-size: 15px;">
							<option value="boleta" <?php selected( $current_doc, 'boleta' ); ?>><?php esc_html_e( 'Boleta Electrónica (Consumidor Final)', 'dale-enterprise-connect' ); ?></option>
							<option value="factura" <?php selected( $current_doc, 'factura' ); ?>><?php esc_html_e( 'Factura Electrónica (Empresa)', 'dale-enterprise-connect' ); ?></option>
						</select>
					</span>
				</p>

				<!-- Documento de Identidad / Tax ID (Obligatorio) -->
				<p class="form-row form-row-wide dale-tax-id-field" id="billing_tax_id_field" style="margin-bottom: 16px;">
					<label for="billing_tax_id" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;"><span id="dale-tax-label-text"><?php esc_html_e( 'Identificación Fiscal / RUT', 'dale-enterprise-connect' ); ?></span> <abbr class="required" title="obligatorio" style="color: #dc2626;">*</abbr></label>
					<span class="woocommerce-input-wrapper">
						<input type="text" class="input-text" name="billing_tax_id" id="billing_tax_id" placeholder="Ej: 12.345.678-9" value="<?php echo esc_attr( $current_tax ); ?>" required style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 15px;" />
					</span>
				</p>

				<!-- Campos Exclusivos de Factura -->
				<div class="dale-factura-only" style="display: none; padding-top: 10px; border-top: 1px dashed #cbd5e1; margin-top: 14px;">
					<p class="form-row form-row-wide" id="billing_legal_name_field" style="margin-bottom: 16px;">
						<label for="billing_legal_name" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;"><?php esc_html_e( 'Razón Social de la Empresa', 'dale-enterprise-connect' ); ?> <abbr class="required" title="obligatorio" style="color: #dc2626;">*</abbr></label>
						<span class="woocommerce-input-wrapper">
							<input type="text" class="input-text" name="billing_legal_name" id="billing_legal_name" placeholder="<?php esc_attr_e( 'Nombre legal de la empresa', 'dale-enterprise-connect' ); ?>" value="<?php echo esc_attr( $current_legal ); ?>" style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 15px;" />
						</span>
					</p>

					<p class="form-row form-row-wide" id="billing_activity_giro_field" style="margin-bottom: 16px;">
						<label for="billing_activity_giro" style="display: block; margin-bottom: 6px; font-weight: 600; color: #1e293b;"><?php esc_html_e( 'Giro Comercial / Actividad Económica', 'dale-enterprise-connect' ); ?> <abbr class="required" title="obligatorio" style="color: #dc2626;">*</abbr></label>
						<span class="woocommerce-input-wrapper">
							<input type="text" class="input-text" name="billing_activity_giro" id="billing_activity_giro" placeholder="<?php esc_attr_e( 'Ej: Venta de tecnología / Servicios profesionales', 'dale-enterprise-connect' ); ?>" value="<?php echo esc_attr( $current_giro ); ?>" style="width: 100%; height: 44px; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 15px;" />
						</span>
					</p>

					<!-- Dirección Fiscal de Facturación de la Empresa -->
					<div style="margin: 16px 0; padding: 14px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
						<label style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: #334155; cursor: pointer; margin-bottom: 0;">
							<input type="checkbox" name="billing_same_as_shipping" id="billing_same_as_shipping" value="yes" <?php checked( $same_as_ship, true ); ?> style="width: 18px; height: 18px; margin: 0;" />
							<span><?php esc_html_e( 'La dirección tributaria/fiscal es la misma de contacto o despacho', 'dale-enterprise-connect' ); ?></span>
						</label>

						<div id="dale-custom-fiscal-address" style="<?php echo esc_attr( $same_as_ship ? 'display: none;' : '' ); ?> margin-top: 14px;">
							<p class="form-row form-row-wide" style="margin-bottom: 12px;">
								<label for="billing_fiscal_address" style="display: block; margin-bottom: 4px; font-weight: 600; color: #1e293b; font-size: 13px;"><?php esc_html_e( 'Dirección Fiscal de la Empresa (Calle y Número)', 'dale-enterprise-connect' ); ?> <abbr class="required" style="color: #dc2626;">*</abbr></label>
								<input type="text" class="input-text" name="billing_fiscal_address" id="billing_fiscal_address" placeholder="<?php esc_attr_e( 'Ej: Av. Providencia 1234, Of. 501', 'dale-enterprise-connect' ); ?>" value="<?php echo esc_attr( $fiscal_address ); ?>" style="width: 100%; height: 40px; padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px;" />
							</p>
							<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
								<p class="form-row" style="margin-bottom: 0;">
									<label for="billing_fiscal_city" style="display: block; margin-bottom: 4px; font-weight: 600; color: #1e293b; font-size: 13px;"><?php esc_html_e( 'Comuna / Ciudad Fiscal', 'dale-enterprise-connect' ); ?> <abbr class="required" style="color: #dc2626;">*</abbr></label>
									<input type="text" class="input-text" name="billing_fiscal_city" id="billing_fiscal_city" placeholder="<?php esc_attr_e( 'Ciudad / Comuna', 'dale-enterprise-connect' ); ?>" value="<?php echo esc_attr( $fiscal_city ); ?>" style="width: 100%; height: 40px; padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px;" />
								</p>
								<p class="form-row" style="margin-bottom: 0;">
									<label for="billing_fiscal_state" style="display: block; margin-bottom: 4px; font-weight: 600; color: #1e293b; font-size: 13px;"><?php esc_html_e( 'Región / Provincia Fiscal', 'dale-enterprise-connect' ); ?></label>
									<input type="text" class="input-text" name="billing_fiscal_state" id="billing_fiscal_state" placeholder="<?php esc_attr_e( 'Región', 'dale-enterprise-connect' ); ?>" value="<?php echo esc_attr( $fiscal_state ); ?>" style="width: 100%; height: 40px; padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px;" />
								</p>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	public static function ajax_save_fiscal_session(): void {
		check_ajax_referer( 'dale_enterprise_save_fiscal_session', 'nonce' );

		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			wp_send_json_error( array( 'message' => 'No session' ) );
		}

		$document_type = sanitize_text_field( wp_unslash( $_POST['billing_document_type'] ?? 'boleta' ) );
		if ( ! in_array( $document_type, array( 'boleta', 'factura' ), true ) ) {
			$document_type = 'boleta';
		}

		$data = array(
			'billing_document_type'    => $document_type,
			'billing_tax_id'           => sanitize_text_field( wp_unslash( $_POST['billing_tax_id'] ?? '' ) ),
			'billing_legal_name'       => sanitize_text_field( wp_unslash( $_POST['billing_legal_name'] ?? '' ) ),
			'billing_activity_giro'    => sanitize_text_field( wp_unslash( $_POST['billing_activity_giro'] ?? '' ) ),
			'billing_same_as_shipping' => sanitize_text_field( wp_unslash( $_POST['billing_same_as_shipping'] ?? 'yes' ) ),
			'billing_fiscal_address'   => sanitize_text_field( wp_unslash( $_POST['billing_fiscal_address'] ?? '' ) ),
			'billing_fiscal_city'      => sanitize_text_field( wp_unslash( $_POST['billing_fiscal_city'] ?? '' ) ),
			'billing_fiscal_state'     => sanitize_text_field( wp_unslash( $_POST['billing_fiscal_state'] ?? '' ) ),
		);

		WC()->session->set( 'dale_fiscal_data', $data );
		wp_send_json_success( array( 'saved' => true ) );
	}

	public static function store_api_save_fiscal_order_meta( WC_Order $order, $request = null ): void {
		self::save_fiscal_order_meta( $order );
	}

	public static function validate_fiscal_checkout_fields(): void {
		if (
			! isset( $_POST['woocommerce-process-checkout-nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' )
		) {
			return;
		}

		$session_data = ( WC()->session && is_callable( array( WC()->session, 'get' ) ) )
			? WC()->session->get( 'dale_fiscal_data', array() )
			: array();
		$session_data = is_array( $session_data ) ? $session_data : array();

		$doc_type = sanitize_text_field( wp_unslash( $_POST['billing_document_type'] ?? $session_data['billing_document_type'] ?? 'boleta' ) );
		if ( ! in_array( $doc_type, array( 'boleta', 'factura' ), true ) ) {
			$doc_type = 'boleta';
		}
		$country  = strtoupper( sanitize_text_field( wp_unslash( $_POST['billing_country'] ?? 'CL' ) ) );
		$tax_id   = trim( sanitize_text_field( wp_unslash( $_POST['billing_tax_id'] ?? $session_data['billing_tax_id'] ?? '' ) ) );

		// El documento de identidad es 100% OBLIGATORIO para todos
		if ( empty( $tax_id ) ) {
			wc_add_notice( __( 'Por favor ingresa tu Identificación Fiscal / RUT para emitir tu comprobante de compra.', 'dale-enterprise-connect' ), 'error' );
		} else {
			// Validaciones por país
			switch ( $country ) {
				case 'CL':
					if ( ! self::validate_chilean_rut( $tax_id ) ) {
						wc_add_notice( __( 'El RUT ingresado no es válido. Verifica el número y su dígito verificador.', 'dale-enterprise-connect' ), 'error' );
					}
					break;
				case 'PE':
					$clean_pe = preg_replace( '/\D/', '', $tax_id );
					if ( 'factura' === $doc_type && strlen( $clean_pe ) !== 11 ) {
						wc_add_notice( __( 'Para Factura en Perú debes ingresar un RUC válido de 11 dígitos.', 'dale-enterprise-connect' ), 'error' );
					} elseif ( strlen( $clean_pe ) !== 8 && strlen( $clean_pe ) !== 11 ) {
						wc_add_notice( __( 'Ingresa un DNI (8 dígitos) o RUC (11 dígitos) válido en Perú.', 'dale-enterprise-connect' ), 'error' );
					}
					break;
				case 'EC':
					$clean_ec = preg_replace( '/\D/', '', $tax_id );
					if ( strlen( $clean_ec ) !== 10 && strlen( $clean_ec ) !== 13 ) {
						wc_add_notice( __( 'Ingresa una Cédula (10 dígitos) o RUC (13 dígitos) válido en Ecuador.', 'dale-enterprise-connect' ), 'error' );
					}
					break;
				case 'VE':
					if ( ! preg_match( '/^[VJEGPCvjegpc]-?\d{5,9}-?\d?$/', $tax_id ) ) {
						wc_add_notice( __( 'El RIF en Venezuela debe comenzar con V, J, E, G o P seguido de su número (ej: J-12345678-0).', 'dale-enterprise-connect' ), 'error' );
					}
					break;
				case 'DO':
					$clean_do = preg_replace( '/\D/', '', $tax_id );
					if ( strlen( $clean_do ) !== 9 && strlen( $clean_do ) !== 11 ) {
						wc_add_notice( __( 'Ingresa un RNC o Cédula válido (9 u 11 dígitos) en República Dominicana.', 'dale-enterprise-connect' ), 'error' );
					}
					break;
				case 'CO':
					$clean_co = preg_replace( '/\D/', '', $tax_id );
					if ( strlen( $clean_co ) < 6 ) {
						wc_add_notice( __( 'Ingresa un NIT o Cédula de Ciudadanía válido en Colombia.', 'dale-enterprise-connect' ), 'error' );
					}
					break;
			}
		}

		if ( 'factura' === $doc_type ) {
			$legal_name = trim( sanitize_text_field( wp_unslash( $_POST['billing_legal_name'] ?? $session_data['billing_legal_name'] ?? '' ) ) );
			if ( empty( $legal_name ) ) {
				wc_add_notice( __( 'La Razón Social de la empresa es obligatoria para emitir Factura.', 'dale-enterprise-connect' ), 'error' );
			}

			$giro = trim( sanitize_text_field( wp_unslash( $_POST['billing_activity_giro'] ?? $session_data['billing_activity_giro'] ?? '' ) ) );
			if ( empty( $giro ) ) {
				wc_add_notice( __( 'El Giro Comercial / Actividad Económica es obligatorio para emitir Factura.', 'dale-enterprise-connect' ), 'error' );
			}

			$same_as_ship = ( sanitize_text_field( wp_unslash( $_POST['billing_same_as_shipping'] ?? $session_data['billing_same_as_shipping'] ?? 'yes' ) ) ) === 'yes';
			if ( ! $same_as_ship ) {
				$fiscal_address = trim( sanitize_text_field( wp_unslash( $_POST['billing_fiscal_address'] ?? $session_data['billing_fiscal_address'] ?? '' ) ) );
				if ( empty( $fiscal_address ) ) {
					wc_add_notice( __( 'Por favor ingresa la Dirección Fiscal de la empresa.', 'dale-enterprise-connect' ), 'error' );
				}
				$fiscal_city = trim( sanitize_text_field( wp_unslash( $_POST['billing_fiscal_city'] ?? $session_data['billing_fiscal_city'] ?? '' ) ) );
				if ( empty( $fiscal_city ) ) {
					wc_add_notice( __( 'Por favor ingresa la Comuna o Ciudad Fiscal de la empresa.', 'dale-enterprise-connect' ), 'error' );
				}
			}
		}
	}

	private static function validate_chilean_rut( string $rut ): bool {
		$rut = preg_replace( '/[^0-9kK]/', '', $rut );
		if ( strlen( $rut ) < 8 || strlen( $rut ) > 9 ) {
			return false;
		}
		$body = substr( $rut, 0, -1 );
		$dv   = strtoupper( substr( $rut, -1 ) );
		$s = 1;
		$m = 0;
		for ( $i = strlen( $body ) - 1; $i >= 0; $i-- ) {
			$s = ( $s + (int) $body[ $i ] * ( 9 - ( $m++ % 6 ) ) ) % 11;
		}
		$expected_dv = $s ? (string) ( $s - 1 ) : 'K';
		return $dv === $expected_dv;
	}

	public static function save_fiscal_order_meta( $order_or_id, $data = array() ): void {
		$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( $order_or_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$order_id = $order->get_id();

		$session_data = ( WC()->session && is_callable( array( WC()->session, 'get' ) ) )
			? WC()->session->get( 'dale_fiscal_data', array() )
			: array();
		$session_data = is_array( $session_data ) ? $session_data : array();

		$src    = is_array( $data ) ? $data : array();
		$posted = array();
		$checkout_nonce_ok = isset( $_POST['woocommerce-process-checkout-nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' );
		$sync_nonce_ok = isset( $_POST['nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'dale_enterprise_manual_sync' )
			&& current_user_can( 'manage_woocommerce' );
		if ( $checkout_nonce_ok || $sync_nonce_ok ) {
			$posted = wp_unslash( $_POST );
		}

		$doc_type = sanitize_text_field( $posted['billing_document_type'] ?? $src['billing_document_type'] ?? $session_data['billing_document_type'] ?? '' );
		if ( ! in_array( $doc_type, array( 'boleta', 'factura' ), true ) ) {
			$doc_type = 'boleta';
		}

		$tax_id = sanitize_text_field( $posted['billing_tax_id'] ?? $src['billing_tax_id'] ?? $session_data['billing_tax_id'] ?? '' );
		$legal  = sanitize_text_field( $posted['billing_legal_name'] ?? $src['billing_legal_name'] ?? $session_data['billing_legal_name'] ?? '' );
		$giro   = sanitize_text_field( $posted['billing_activity_giro'] ?? $src['billing_activity_giro'] ?? $session_data['billing_activity_giro'] ?? '' );
		$same   = sanitize_text_field( $posted['billing_same_as_shipping'] ?? $src['billing_same_as_shipping'] ?? $session_data['billing_same_as_shipping'] ?? 'yes' );
		$f_addr = sanitize_text_field( $posted['billing_fiscal_address'] ?? $src['billing_fiscal_address'] ?? $session_data['billing_fiscal_address'] ?? '' );
		$f_city = sanitize_text_field( $posted['billing_fiscal_city'] ?? $src['billing_fiscal_city'] ?? $session_data['billing_fiscal_city'] ?? '' );
		$f_stat = sanitize_text_field( $posted['billing_fiscal_state'] ?? $src['billing_fiscal_state'] ?? $session_data['billing_fiscal_state'] ?? '' );

		update_post_meta( $order_id, '_billing_document_type', $doc_type );
		update_post_meta( $order_id, 'billing_document_type', $doc_type );

		if ( ! empty( $tax_id ) ) {
			update_post_meta( $order_id, '_billing_tax_id', $tax_id );
			update_post_meta( $order_id, 'billing_tax_id', $tax_id );
			update_post_meta( $order_id, '_billing_rut', $tax_id );
			update_post_meta( $order_id, 'billing_rut', $tax_id );
		}

		if ( ! empty( $legal ) ) {
			update_post_meta( $order_id, '_billing_legal_name', $legal );
			update_post_meta( $order_id, 'billing_legal_name', $legal );
		}

		if ( ! empty( $giro ) ) {
			update_post_meta( $order_id, '_billing_activity_giro', $giro );
			update_post_meta( $order_id, 'billing_activity_giro', $giro );
		}

		update_post_meta( $order_id, '_billing_same_as_shipping', $same );
		if ( ! empty( $f_addr ) ) {
			update_post_meta( $order_id, '_billing_fiscal_address', $f_addr );
		}
		if ( ! empty( $f_city ) ) {
			update_post_meta( $order_id, '_billing_fiscal_city', $f_city );
		}
		if ( ! empty( $f_stat ) ) {
			update_post_meta( $order_id, '_billing_fiscal_state', $f_stat );
		}
	}

	// -------------------------------------------------------------------------
	// MetaBox Amplio y Profesional en Gestión de Pedidos (HPOS + Clásico)
	// -------------------------------------------------------------------------

	public static function add_order_metabox(): void {
		$screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' )
			&& wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'dale_connect_order_metabox',
			__( 'Dale Enterprise — Facturación Electrónica & Sincronización', 'dale-enterprise-connect' ),
			array( __CLASS__, 'render_order_metabox' ),
			$screen,
			'normal',
			'high'
		);
	}

	public static function render_order_metabox( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$order_id       = $order->get_id();
		$doc_type       = get_post_meta( $order_id, '_billing_document_type', true ) ?: ( $order->get_meta( '_billing_document_type' ) ?: 'boleta' );
		$tax_id         = get_post_meta( $order_id, '_billing_tax_id', true )
			?: get_post_meta( $order_id, 'billing_tax_id', true )
			?: get_post_meta( $order_id, '_billing_rut', true )
			?: get_post_meta( $order_id, 'billing_rut', true )
			?: $order->get_meta( '_billing_tax_id' )
			?: $order->get_meta( 'billing_tax_id' )
			?: $order->get_meta( '_billing_rut' )
			?: $order->get_meta( 'billing_rut' )
			?: __( 'No informado', 'dale-enterprise-connect' );
		$legal          = get_post_meta( $order_id, '_billing_legal_name', true ) ?: ( $order->get_meta( '_billing_legal_name' ) ?: $order->get_billing_company() );
		$giro           = get_post_meta( $order_id, '_billing_activity_giro', true ) ?: $order->get_meta( '_billing_activity_giro' );
		$same_as_ship   = get_post_meta( $order_id, '_billing_same_as_shipping', true ) !== 'no';
		$fiscal_address = get_post_meta( $order_id, '_billing_fiscal_address', true ) ?: $order->get_meta( '_billing_fiscal_address' );
		$fiscal_city    = get_post_meta( $order_id, '_billing_fiscal_city', true ) ?: $order->get_meta( '_billing_fiscal_city' );
		$last_status    = get_post_meta( $order_id, '_dale_last_sync_status', true ) ?: 'pending';
		$last_time      = get_post_meta( $order_id, '_dale_last_sync_time', true );
		$last_msg       = get_post_meta( $order_id, '_dale_last_sync_message', true );

		$sync_badge_color = '#d97706'; // pending
		$sync_badge_text  = __( 'Pendiente de Sincronización', 'dale-enterprise-connect' );
		if ( 'success' === $last_status || 'http_200' === $last_status ) {
			$sync_badge_color = '#059669';
			$sync_badge_text  = __( 'Sincronizado con Dale Enterprise', 'dale-enterprise-connect' );
		} elseif ( str_starts_with( $last_status, 'error' ) || str_starts_with( $last_status, 'http_4' ) || str_starts_with( $last_status, 'http_5' ) ) {
			$sync_badge_color = '#dc2626';
			$sync_badge_text  = __( 'Error de Envío', 'dale-enterprise-connect' );
		}
		?>
		<div class="dale-metabox-container" style="padding: 16px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
			<!-- Header del Metabox -->
			<div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 14px;">
				<div>
					<span style="display: inline-block; padding: 4px 10px; border-radius: 6px; background: <?php echo esc_attr( 'factura' === $doc_type ? '#e0f2fe' : '#f0fdf4' ); ?>; color: <?php echo esc_attr( 'factura' === $doc_type ? '#0369a1' : '#15803d' ); ?>; font-weight: 700; font-size: 13px;">
						<?php echo esc_html( 'factura' === $doc_type ? '🏢 FACTURA ELECTRÓNICA (DTE 33)' : '🧾 BOLETA ELECTRÓNICA (DTE 39)' ); ?>
					</span>
					<span style="display: inline-block; margin-left: 8px; padding: 4px 10px; border-radius: 6px; background: <?php echo esc_attr( $sync_badge_color . '1a' ); ?>; color: <?php echo esc_attr( $sync_badge_color ); ?>; font-weight: 700; font-size: 13px;">
						● <?php echo esc_html( $sync_badge_text ); ?>
					</span>
				</div>
				<div>
					<button type="button" class="button button-primary dale-manual-sync-btn" style="background: #087c66; border-color: #065e4e; display: flex; align-items: center; gap: 6px; font-weight: 600;" data-order-id="<?php echo esc_attr( (string) $order_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'dale_enterprise_manual_sync' ) ); ?>">
						⚡ <?php esc_html_e( 'Enviar / Sincronizar con Dale Enterprise', 'dale-enterprise-connect' ); ?>
					</button>
				</div>
			</div>

			<!-- Grid de Datos Fiscales -->
			<div class="dale-meta-grid">
				<div class="dale-meta-card">
					<div class="dale-meta-title"><?php esc_html_e( 'Identificación Fiscal / RUT', 'dale-enterprise-connect' ); ?></div>
					<div class="dale-meta-val" style="color: #087c66; font-size: 16px;"><?php echo esc_html( $tax_id ?: '-' ); ?></div>
				</div>
				<?php if ( 'factura' === $doc_type || $legal ) : ?>
					<div class="dale-meta-card">
						<div class="dale-meta-title"><?php esc_html_e( 'Razón Social de la Empresa', 'dale-enterprise-connect' ); ?></div>
						<div class="dale-meta-val"><?php echo esc_html( $legal ?: '-' ); ?></div>
					</div>
				<?php endif; ?>
				<?php if ( 'factura' === $doc_type || $giro ) : ?>
					<div class="dale-meta-card">
						<div class="dale-meta-title"><?php esc_html_e( 'Giro Comercial / Actividad', 'dale-enterprise-connect' ); ?></div>
						<div class="dale-meta-val"><?php echo esc_html( $giro ?: '-' ); ?></div>
					</div>
				<?php endif; ?>
				<div class="dale-meta-card">
					<div class="dale-meta-title"><?php esc_html_e( 'Receptor / Contacto', 'dale-enterprise-connect' ); ?></div>
					<div class="dale-meta-val"><?php echo esc_html( $order->get_formatted_billing_full_name() ?: '-' ); ?></div>
				</div>
				<div class="dale-meta-card">
					<div class="dale-meta-title"><?php esc_html_e( 'Dirección de Facturación Legal', 'dale-enterprise-connect' ); ?></div>
					<div class="dale-meta-val">
						<?php
						if ( ! $same_as_ship && $fiscal_address ) {
							echo esc_html( $fiscal_address . ( $fiscal_city ? ', ' . $fiscal_city : '' ) );
						} else {
							echo esc_html( ( $order->get_billing_address_1() ?: 'Misma de despacho' ) . ' (' . ( $order->get_billing_city() ?: '-' ) . ')' );
						}
						?>
					</div>
				</div>
				<div class="dale-meta-card">
					<div class="dale-meta-title"><?php esc_html_e( 'Total Pedido', 'dale-enterprise-connect' ); ?></div>
					<div class="dale-meta-val"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></div>
				</div>
			</div>

			<!-- Log de Sincronización -->
			<div style="background: #f1f5f9; border-radius: 8px; padding: 10px 14px; font-size: 12px; color: #475569; display: flex; justify-content: space-between; align-items: center;">
				<div>
					<strong><?php esc_html_e( 'Último intento:', 'dale-enterprise-connect' ); ?></strong>
					<?php echo esc_html( $last_time ? date_i18n( 'd/m/Y H:i:s', (int) $last_time ) : __( 'Sin envíos registrados todavía', 'dale-enterprise-connect' ) ); ?>
				</div>
				<?php if ( $last_msg ) : ?>
					<div style="color: #64748b; font-style: italic;">
						<?php echo esc_html( $last_msg ); ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function handle_manual_sync_order_ajax(): void {
		check_ajax_referer( 'dale_enterprise_manual_sync', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permisos para realizar esta acción.', 'dale-enterprise-connect' ) ) );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wp_send_json_error( array( 'message' => __( 'Pedido no encontrado o inválido.', 'dale-enterprise-connect' ) ) );
		}

		self::save_fiscal_order_meta( $order );

		$result = self::send_order_direct( $order, 'order.manual_sync' );
		if ( $result['success'] ) {
			update_post_meta( $order_id, '_dale_last_sync_status', 'success' );
			update_post_meta( $order_id, '_dale_last_sync_time', time() );
			update_post_meta( $order_id, '_dale_last_sync_message', __( 'Enviado con éxito a Dale Enterprise (HTTP 200).', 'dale-enterprise-connect' ) );
			wp_send_json_success( array( 'message' => __( '¡El pedido fue enviado y sincronizado exitosamente con Dale Enterprise!', 'dale-enterprise-connect' ) ) );
		} else {
			update_post_meta( $order_id, '_dale_last_sync_status', 'error' );
			update_post_meta( $order_id, '_dale_last_sync_time', time() );
			update_post_meta( $order_id, '_dale_last_sync_message', $result['message'] );
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	public static function handle_manual_sync_order(): void {
		check_admin_referer( 'dale_enterprise_manual_sync' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permisos para realizar esta acción.', 'dale-enterprise-connect' ) );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'Pedido inválido.', 'dale-enterprise-connect' ) );
		}

		self::save_fiscal_order_meta( $order );

		$result = self::send_order_direct( $order, 'order.manual_sync' );
		if ( $result['success'] ) {
			update_post_meta( $order_id, '_dale_last_sync_status', 'success' );
			update_post_meta( $order_id, '_dale_last_sync_time', time() );
			update_post_meta( $order_id, '_dale_last_sync_message', __( 'Enviado manualmente con éxito a Dale Enterprise (HTTP 200).', 'dale-enterprise-connect' ) );
			set_transient( 'dale_sync_notice_' . $order_id, array( 'type' => 'success', 'msg' => __( '¡El pedido fue enviado y sincronizado exitosamente con Dale Enterprise!', 'dale-enterprise-connect' ) ), 60 );
		} else {
			update_post_meta( $order_id, '_dale_last_sync_status', 'error' );
			update_post_meta( $order_id, '_dale_last_sync_time', time() );
			update_post_meta( $order_id, '_dale_last_sync_message', $result['message'] );
			/* translators: %s: error message returned by Dale Enterprise */
			set_transient( 'dale_sync_notice_' . $order_id, array( 'type' => 'error', 'msg' => sprintf( __( 'Error sending to Dale Enterprise: %s', 'dale-enterprise-connect' ), $result['message'] ) ), 60 );
		}

		$redirect_url = $order->get_edit_order_url();
		wp_safe_redirect( $redirect_url );
		exit;
	}

	public static function display_manual_sync_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		// Reading $_GET only to identify the order for display; no data modification occurs.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : ( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
		if ( ! $order_id ) {
			return;
		}

		$notice = get_transient( 'dale_sync_notice_' . $order_id );
		if ( $notice && is_array( $notice ) ) {
			delete_transient( 'dale_sync_notice_' . $order_id );
			printf(
				'<div class="notice notice-%1$s is-dismissible" style="margin: 15px 0;"><p><strong>[Dale Enterprise]</strong> %2$s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['msg'] )
			);
		}
	}

	public static function display_customer_fiscal_order_data( WC_Order $order ): void {
		$order_id       = $order->get_id();
		$doc_type       = get_post_meta( $order_id, '_billing_document_type', true ) ?: 'boleta';
		$tax_id         = get_post_meta( $order_id, '_billing_tax_id', true );
		$legal          = get_post_meta( $order_id, '_billing_legal_name', true );
		$fiscal_address = get_post_meta( $order_id, '_billing_fiscal_address', true );
		?>
		<section class="woocommerce-customer-details" style="margin-top: 20px;">
			<h2 class="woocommerce-column__title"><?php esc_html_e( 'Documento Tributario', 'dale-enterprise-connect' ); ?></h2>
			<ul style="list-style: none; padding: 0;">
				<li><strong><?php esc_html_e( 'Tipo de Comprobante:', 'dale-enterprise-connect' ); ?></strong> <?php echo esc_html( 'factura' === $doc_type ? __( 'Factura Electrónica', 'dale-enterprise-connect' ) : __( 'Boleta Electrónica', 'dale-enterprise-connect' ) ); ?></li>
				<?php if ( $tax_id ) : ?>
					<li><strong><?php esc_html_e( 'Identificación Fiscal / RUT:', 'dale-enterprise-connect' ); ?></strong> <?php echo esc_html( $tax_id ); ?></li>
				<?php endif; ?>
				<?php if ( $legal ) : ?>
					<li><strong><?php esc_html_e( 'Razón Social:', 'dale-enterprise-connect' ); ?></strong> <?php echo esc_html( $legal ); ?></li>
				<?php endif; ?>
				<?php if ( $fiscal_address ) : ?>
					<li><strong><?php esc_html_e( 'Dirección Fiscal:', 'dale-enterprise-connect' ); ?></strong> <?php echo esc_html( $fiscal_address ); ?></li>
				<?php endif; ?>
			</ul>
		</section>
		<?php
	}

	// -------------------------------------------------------------------------
	// Despacho de Pedidos hacia Dale Connect (Filtrado por Reglas de Estado)
	// -------------------------------------------------------------------------

	public static function send_new_order( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( self::should_dispatch_status( $order->get_status() ) ) {
			self::queue_order_delivery( absint( $order_id ), 'order.created' );
		}
	}

	public static function send_status_change( $order_id, string $from, string $to, $order ): void {
		if ( self::should_dispatch_status( $to ) ) {
			$event = in_array( $to, array( 'processing', 'completed' ), true ) ? 'order.paid' : 'order.updated';
			self::queue_order_delivery( absint( $order_id ), $event );
		}
	}

	private static function should_dispatch_status( string $status ): bool {
		$settings = self::settings();
		$allowed  = $settings['trigger_statuses'] ?? array( 'processing', 'completed' );
		$allowed  = is_array( $allowed ) ? $allowed : array();
		if ( empty( $allowed ) ) {
			return true;
		}
		return in_array( $status, $allowed, true );
	}

	public static function deliver_scheduled_order( $order_id, $event = 'order.updated', $attempt = 0 ): void {
		$event   = in_array( $event, array( 'order.created', 'order.updated', 'order.paid', 'order.manual_sync' ), true ) ? $event : 'order.updated';
		$attempt = max( 0, min( self::MAX_RETRIES, absint( $attempt ) ) );
		self::send_order( absint( $order_id ), $event, $attempt );
	}

	private static function queue_order_delivery( $order_id, string $event ): void {
		if ( ! self::is_configured() || ! absint( $order_id ) ) {
			return;
		}

		self::schedule_delivery( absint( $order_id ), $event, 0, time() );
	}

	public static function send_order_direct( WC_Order $order, string $event ): array {
		$settings = self::settings();
		if ( empty( $settings['webhook_secret'] ) || empty( $settings['endpoint'] ) || ! self::is_valid_endpoint( $settings['endpoint'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'La conexión de Dale Enterprise no está configurada correctamente en Ajustes.', 'dale-enterprise-connect' ),
			);
		}

		$body = wp_json_encode( self::order_payload( $order ) );
		if ( false === $body ) {
			return array(
				'success' => false,
				'message' => __( 'Error al codificar los datos del pedido en JSON.', 'dale-enterprise-connect' ),
			);
		}

		$signature = base64_encode( hash_hmac( 'sha256', $body, $settings['webhook_secret'], true ) );
		$response  = wp_remote_post(
			$settings['endpoint'],
			array(
				'timeout'            => 25,
				'headers'            => array(
					'Content-Type'           => 'application/json',
					'X-WC-Webhook-Topic'     => $event,
					'X-WC-Webhook-Signature' => $signature,
					'User-Agent' => 'Dale-Enterprise-Connect-for-WooCommerce/' . self::VERSION,
				),
				'body'               => $body,
				'redirection' => 2,
				'sslverify'   => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$json_res = json_decode( $raw_body, true );

		if ( $code < 200 || $code >= 300 ) {
			$detail = '';
			if ( is_array( $json_res ) ) {
				$detail = $json_res['detail']['message'] ?? $json_res['detail'] ?? $json_res['message'] ?? '';
				if ( is_array( $detail ) ) {
					$detail = implode( ' | ', array_map( 'strval', $detail ) );
				}
			}
			if ( empty( $detail ) ) {
				$detail = substr( wp_strip_all_tags( $raw_body ), 0, 300 );
			}

			if ( false !== stripos( $detail, 'suscripción' ) || false !== stripos( $detail, 'MEMBERSHIP' ) ) {
				$detail .= ' (Adquiere o activa tu plan en: https://dalesuite.com/complementos)';
			}

			return array(
				'success' => false,
				/* translators: 1: HTTP status code, 2: error detail message */
				'message' => sprintf( __( 'Dale Enterprise responded (HTTP %1$d): %2$s', 'dale-enterprise-connect' ), $code, $detail ),
			);
		}

		$success_msg = is_array( $json_res ) && ! empty( $json_res['message'] ) ? $json_res['message'] : __( 'Sincronización completada exitosamente.', 'dale-enterprise-connect' );

		return array(
			'success' => true,
			'message' => $success_msg,
		);
	}

	private static function send_order( int $order_id, string $event, int $attempt ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$result = self::send_order_direct( $order, $event );
		if ( $result['success'] ) {
			update_post_meta( $order_id, '_dale_last_sync_status', 'success' );
			update_post_meta( $order_id, '_dale_last_sync_time', time() );
			update_post_meta( $order_id, '_dale_last_sync_message', __( 'Sincronizado automáticamente con Dale Enterprise.', 'dale-enterprise-connect' ) );
		} else {
			update_post_meta( $order_id, '_dale_last_sync_status', 'error' );
			update_post_meta( $order_id, '_dale_last_sync_time', time() );
			update_post_meta( $order_id, '_dale_last_sync_message', $result['message'] );
			self::handle_delivery_failure( $order_id, $event, $attempt, $result['message'] );
		}
	}

	private static function handle_delivery_failure( int $order_id, string $event, int $attempt, string $reason ): void {
		$retry_scheduled = false;
		if ( $attempt < self::MAX_RETRIES ) {
			$retry_scheduled = self::schedule_delivery(
				$order_id,
				$event,
				$attempt + 1,
				time() + self::RETRY_DELAYS[ $attempt ]
			);
		}

		wc_get_logger()->log(
			$retry_scheduled ? 'warning' : 'error',
			$retry_scheduled ? 'Dale Enterprise order delivery failed; a retry was scheduled.' : 'Dale Enterprise order delivery failed after the allowed retries.',
			array(
				'source'   => self::ACTION_GROUP,
				'order_id' => $order_id,
				'attempt'  => $attempt,
				'reason'   => $reason,
			)
		);
	}

	private static function schedule_delivery( int $order_id, string $event, int $attempt, int $timestamp ): bool {
		$args = array( $order_id, $event, $attempt );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			$action_id = as_schedule_single_action( $timestamp, self::DELIVERY_HOOK, $args, self::ACTION_GROUP, true );
			if ( ! empty( $action_id ) ) {
				return true;
			}
		}

		return false !== wp_schedule_single_event( $timestamp, self::DELIVERY_HOOK, $args );
	}

	private static function order_payload( WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product = $item->get_product();
			$items[] = array(
				'product_id'   => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'sku'          => $product ? $product->get_sku() : '',
				'name'         => $item->get_name(),
				'quantity'     => (float) $item->get_quantity(),
				'price'        => (float) $order->get_item_subtotal( $item, false, false ) / max( 1, $item->get_quantity() ),
				'subtotal'     => $item->get_subtotal(),
				'total'        => $item->get_total(),
				'taxes'        => array(),
			);
		}

		$order_id = $order->get_id();
		$doc_type = get_post_meta( $order_id, '_billing_document_type', true )
			?: get_post_meta( $order_id, 'billing_document_type', true )
			?: $order->get_meta( '_billing_document_type' )
			?: $order->get_meta( 'billing_document_type' )
			?: 'boleta';

		$tax_id = get_post_meta( $order_id, '_billing_tax_id', true )
			?: get_post_meta( $order_id, 'billing_tax_id', true )
			?: $order->get_meta( '_billing_tax_id' )
			?: $order->get_meta( 'billing_tax_id' )
			?: '';

		$legal = get_post_meta( $order_id, '_billing_legal_name', true )
			?: get_post_meta( $order_id, 'billing_legal_name', true )
			?: $order->get_meta( '_billing_legal_name' )
			?: $order->get_meta( 'billing_legal_name' )
			?: '';

		$giro = get_post_meta( $order_id, '_billing_activity_giro', true )
			?: get_post_meta( $order_id, 'billing_activity_giro', true )
			?: $order->get_meta( '_billing_activity_giro' )
			?: $order->get_meta( 'billing_activity_giro' )
			?: '';

		$same_as_ship = get_post_meta( $order_id, '_billing_same_as_shipping', true ) !== 'no';
		$fiscal_addr  = get_post_meta( $order_id, '_billing_fiscal_address', true ) ?: '';
		$fiscal_city  = get_post_meta( $order_id, '_billing_fiscal_city', true ) ?: '';
		$fiscal_state = get_post_meta( $order_id, '_billing_fiscal_state', true ) ?: '';

		$settings   = self::settings();
		$order_mode = $settings['order_mode'] ?? 'confirm';

		$billing_address_1 = ( ! $same_as_ship && $fiscal_addr ) ? $fiscal_addr : $order->get_billing_address_1();
		$billing_city      = ( ! $same_as_ship && $fiscal_city ) ? $fiscal_city : $order->get_billing_city();
		$billing_state     = ( ! $same_as_ship && $fiscal_state ) ? $fiscal_state : $order->get_billing_state();

		return array(
			'id'                    => $order_id,
			'number'                => $order->get_order_number(),
			'status'                => $order->get_status(),
			'currency'              => $order->get_currency(),
			'line_items'            => $items,
			'discount_total'        => $order->get_discount_total(),
			'shipping_total'        => $order->get_shipping_total(),
			'total_tax'             => $order->get_total_tax(),
			'total'                 => $order->get_total(),
			'date_paid'             => $order->get_date_paid() ? $order->get_date_paid()->date( DATE_ATOM ) : null,
			'payment_method'        => $order->get_payment_method(),
			'payment_method_title'  => $order->get_payment_method_title(),
			'transaction_id'        => $order->get_transaction_id(),
			'customer_note'         => $order->get_customer_note(),
			'billing_document_type' => $doc_type,
			'billing_tax_id'        => $tax_id,
			'billing_legal_name'    => $legal,
			'billing_activity_giro' => $giro,
			'order_mode'            => $order_mode,
			'billing'               => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $legal ?: $order->get_billing_company(),
				'rut'        => $tax_id,
				'tax_id'     => $tax_id,
				'email'      => $order->get_billing_email(),
				'phone'      => $order->get_billing_phone(),
				'address_1'  => $billing_address_1,
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $billing_city,
				'state'      => $billing_state,
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
			),
			'shipping'              => array(
				'address_1' => $order->get_shipping_address_1(),
				'address_2' => $order->get_shipping_address_2(),
				'city'      => $order->get_shipping_city(),
				'state'     => $order->get_shipping_state(),
				'postcode'  => $order->get_shipping_postcode(),
			),
			'meta_data'             => array(
				array( 'key' => '_billing_document_type', 'value' => $doc_type ),
				array( 'key' => '_billing_tax_id', 'value' => $tax_id ),
				array( 'key' => '_billing_legal_name', 'value' => $legal ),
				array( 'key' => '_billing_activity_giro', 'value' => $giro ),
				array( 'key' => '_billing_same_as_shipping', 'value' => $same_as_ship ? 'yes' : 'no' ),
				array( 'key' => '_billing_fiscal_address', 'value' => $fiscal_addr ),
				array( 'key' => '_billing_fiscal_city', 'value' => $fiscal_city ),
				array( 'key' => '_billing_fiscal_state', 'value' => $fiscal_state ),
				array( 'key' => '_order_mode', 'value' => $order_mode ),
			),
		);
	}

	private static function is_valid_endpoint( string $endpoint ): bool {
		$parts = wp_parse_url( trim( $endpoint ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return false;
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';

		if ( 'https' !== $scheme || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		return false !== strpos( $path, '/connect/webhooks/woocommerce/' )
			|| 1 === preg_match( '#/webhooks/woocommerce/[A-Za-z0-9_-]+#', $path );
	}

	public static function handle_plans_refresh(): void {
		if ( ! isset( $_GET['dale_refresh_plans'] ) ) {
			return;
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'dale_refresh_plans_action' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		delete_transient( 'dale_connect_plans_cache' );
		self::fetch_dynamic_plans( true );
		wp_safe_redirect( remove_query_arg( array( 'dale_refresh_plans', '_wpnonce' ) ) );
		exit;
	}

	public static function fetch_dynamic_plans( bool $force_refresh = false ): array {
		if ( ! $force_refresh ) {
			$cached = get_transient( 'dale_connect_plans_cache' );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}

		$settings = self::settings();
		$api_url  = 'https://dalesuite.com/api/v1/connect/public/plans';

		if ( ! empty( $settings['endpoint'] ) && self::is_valid_endpoint( (string) $settings['endpoint'] ) ) {
			$parsed = wp_parse_url( $settings['endpoint'] );
			if ( ! empty( $parsed['host'] ) && 'https' === ( $parsed['scheme'] ?? '' ) ) {
				$port    = ! empty( $parsed['port'] ) ? ':' . $parsed['port'] : '';
				$api_url = sprintf( 'https://%s%s/api/v1/connect/public/plans', $parsed['host'], $port );
			}
		}

		$response = wp_remote_get(
			$api_url,
			array(
				'timeout'   => 8,
				'headers'   => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'Dale-Enterprise-Connect-for-WooCommerce/' . self::VERSION,
				),
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code !== 200 ) {
			return array();
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( is_array( $data ) && ! empty( $data ) ) {
			set_transient( 'dale_connect_plans_cache', $data, 1800 ); // Cache 30 mins
			return $data;
		}

		return array();
	}

	private static function settings(): array {
		$settings = get_option( self::OPTION_NAME, array() );
		return is_array( $settings ) ? $settings : array();
	}

	private static function is_configured(): bool {
		$settings = self::settings();
		return ! empty( $settings['webhook_secret'] )
			&& ! empty( $settings['endpoint'] )
			&& self::is_valid_endpoint( $settings['endpoint'] );
	}
}

Dale_Connect_For_WooCommerce::init();

