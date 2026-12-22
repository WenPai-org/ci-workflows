<?php
/**
 * Semgrep 正例测试夹具（符合文派安全基线的合规写法，期望零误报）。
 *
 * @package WenPai_CI_Fixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 1a. AJAX 闭包同时具备 check_ajax_referer 与 current_user_can。
// ok: wp-ajax-missing-auth-or-nonce
add_action(
	'wp_ajax_wenpai_demo_save_options',
	function () {
		check_ajax_referer( 'wenpai_demo_save', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$val = isset( $_POST['option_val'] ) ? sanitize_text_field( wp_unslash( $_POST['option_val'] ) ) : '';
		update_option( 'wenpai_demo_opt', $val );
		wp_send_json_success();
	}
);

/**
 * 1b. AJAX 控制器方法同时校验 wp_verify_nonce 与 current_user_can。
 */
class WenPai_Good_Ajax_Controller {
	// ok: wp-ajax-missing-auth-or-nonce
	public function ajax_reset_settings(): void {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wenpai_reset_nonce' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'unauthorized' ), 403 );
		}
		delete_option( 'wenpai_demo_opt' );
		wp_send_json_success();
	}
}

// 2. REST 接口：写操作绑定权限回调，公开只读接口显式声明 wenpai_public_readonly。
add_action(
	'rest_api_init',
	function () {
		// ok: wp-rest-permissive-permission-callback
		register_rest_route(
			'wenpai-demo/v1',
			'/settings',
			array(
				'methods'             => 'POST',
				'callback'            => 'wenpai_demo_update_settings',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);

		// ok: wp-rest-permissive-permission-callback
		register_rest_route(
			'wenpai-demo/v1',
			'/health',
			array(
				'methods'                => 'GET',
				'callback'               => 'wenpai_demo_public_health',
				'permission_callback'    => '__return_true',
				'wenpai_public_readonly' => true,
			)
		);
	}
);

/**
 * 3. $wpdb 使用 $wpdb->prepare() 绑定动态参数。
 *
 * @param wpdb   $wpdb WordPress 数据库实例.
 * @param string $slug 动态查询标识.
 * @return object|null
 */
function wenpai_good_wpdb_queries( $wpdb, string $slug ) {
	// ok: wp-wpdb-direct-interpolation
	return $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}wenpai_items WHERE slug = %s",
			$slug
		)
	);
}

/**
 * 4. 超全局变量输出前均经过 esc_html / esc_attr 转义。
 */
function wenpai_good_superglobal_echo(): void {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
	// ok: wp-unescaped-superglobal-echo
	echo '<div data-tab="' . esc_attr( $tab ) . '">' . esc_html( $tab ) . '</div>';
}

/**
 * 5. 反序列化优先使用 json_decode，兼容历史格式时显式禁用对象实例化。
 *
 * @param string $legacy_serialized 历史纯数组序列化字符串.
 * @return array<string, mixed>
 */
function wenpai_good_deserialize( string $legacy_serialized ): array {
	if ( isset( $_POST['import_json'] ) ) {
		// ok: wp-unsafe-unserialize
		$decoded = json_decode( sanitize_textarea_field( wp_unslash( $_POST['import_json'] ) ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	// ok: wp-unsafe-unserialize
	$parsed = unserialize( $legacy_serialized, array( 'allowed_classes' => false ) );
	return is_array( $parsed ) ? $parsed : array();
}
