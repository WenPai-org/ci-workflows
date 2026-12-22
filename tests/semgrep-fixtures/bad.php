<?php
/**
 * Semgrep 负例测试夹具（故意包含 5 类高危安全缺陷，必须全部命中对应规则）。
 *
 * @package WenPai_CI_Fixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 1a. AJAX 闭包缺少 current_user_can 与 check_ajax_referer。
// ruleid: wp-ajax-missing-auth-or-nonce
add_action(
	'wp_ajax_wenpai_demo_save_options',
	function () {
		$val = isset( $_POST['option_val'] ) ? sanitize_text_field( wp_unslash( $_POST['option_val'] ) ) : '';
		update_option( 'wenpai_demo_opt', $val );
		wp_send_json_success();
	}
);

/**
 * 1b. AJAX 控制器方法仅校验 Nonce 但漏掉 current_user_can 能力检查。
 */
class WenPai_Bad_Ajax_Controller {
	// ruleid: wp-ajax-missing-auth-or-nonce
	public function ajax_reset_settings(): void {
		check_ajax_referer( 'wenpai_reset_nonce', 'nonce' );
		delete_option( 'wenpai_demo_opt' );
		wp_send_json_success();
	}
}

// 2. REST 写接口使用 __return_true 且未显式标注公开只读。
add_action(
	'rest_api_init',
	function () {
		// ruleid: wp-rest-permissive-permission-callback
		register_rest_route(
			'wenpai-demo/v1',
			'/settings',
			array(
				'methods'             => 'POST',
				'callback'            => 'wenpai_demo_update_settings',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/**
 * 3. $wpdb 直接拼接与双引号插值用户输入，未使用 $wpdb->prepare()。
 *
 * @param wpdb   $wpdb WordPress 数据库实例.
 * @param string $slug 动态查询标识.
 */
function wenpai_bad_wpdb_queries( $wpdb, string $slug ): void {
	// ruleid: wp-wpdb-direct-interpolation
	$wpdb->get_row( 'SELECT * FROM ' . $wpdb->prefix . "wenpai_items WHERE slug = '" . $slug . "'" );

	// ruleid: wp-wpdb-direct-interpolation
	$wpdb->query( "DELETE FROM {$wpdb->prefix}wenpai_items WHERE slug = '$slug'" );
}

/**
 * 4. 直接输出超全局变量且未经过 esc_html / esc_attr / wp_kses_post。
 */
function wenpai_bad_superglobal_echo(): void {
	// ruleid: wp-unescaped-superglobal-echo
	echo $_GET['tab'];

	$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
	// ruleid: wp-unescaped-superglobal-echo
	echo '<div class="search-term">' . $keyword . '</div>';
}

/**
 * 5. 直接对外部输入调用 unserialize()，存在 PHP 对象注入风险。
 *
 * @param string $raw_body 远端响应体.
 * @return mixed
 */
function wenpai_bad_unserialize( string $raw_body ) {
	if ( isset( $_POST['import_blob'] ) ) {
		// ruleid: wp-unsafe-unserialize
		return unserialize( wp_unslash( $_POST['import_blob'] ) );
	}

	// ruleid: wp-unsafe-unserialize
	return unserialize( $raw_body );
}
