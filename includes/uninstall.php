<?php
defined( 'ABSPATH' ) || exit;

/**
 * Luôn xoá: cài đặt (có API key), tác vụ AI đang chờ và khoá của chúng.
 * Chỉ khi người dùng bật "Xoá toàn bộ dữ liệu" trong Cài đặt: đưa bài Proselay về bài gốc
 * (bản thiết kế còn trong bản sửa đổi của bài) và xoá mọi meta của plugin. Ảnh trong Thư viện giữ nguyên.
 */
function scseo_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'scseo_settings', array() );
	$wipe     = is_array( $settings ) && ! empty( $settings['delete_data'] );

	wp_unschedule_hook( 'scseo_run_job' );
	wp_unschedule_hook( 'scseo_plan_tick' );
	foreach ( array( 'scseo_plan_lock', 'scseo_plan_paused', 'scseo_plan_fails', 'scseo_plan_topics_job' ) as $option ) {
		delete_option( $option );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finds this plugin's own temporary options on uninstall; they are deleted with core functions so caches are cleared too.
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'scseo_job_lock_' ) . '%', $wpdb->esc_like( '_transient_scseo_job_' ) . '%' ) );
	foreach ( $names as $name ) {
		if ( 0 === strpos( $name, '_transient_' ) ) {
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		} else {
			delete_option( $name );
		}
	}
	delete_option( 'scseo_settings' );
	delete_option( 'scseo_usage_totals' );

	if ( ! $wipe ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'any',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_scseo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);
	// Kế hoạch nội dung của bản Pro (loại bài này không được đăng ký khi gỡ plugin nên phải nêu đích danh).
	foreach ( get_posts(
		array(
			'post_type'   => 'scseo_plan',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	) as $plan ) {
		wp_delete_post( $plan, true );
	}
	$sources = array();
	foreach ( $ids as $id ) {
		$sources[ $id ] = get_post_meta( $id, '_scseo_source', true );
	}
	// Xoá meta trước, để bài không còn là bài Proselay khi ghi lại nội dung gốc.
	foreach ( array( '_scseo', '_scseo_source', '_scseo_css', '_scseo_draft_html', '_scseo_draft_css', '_scseo_versions', '_scseo_pub_hash', '_scseo_job', '_scseo_brief', '_scseo_colors', '_scseo_write', '_scseo_usage', '_scseo_checked' ) as $key ) {
		delete_post_meta_by_key( $key );
	}
	foreach ( $sources as $id => $source ) {
		if ( is_string( $source ) && '' !== $source ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => wp_slash( $source ),
				)
			);
		}
	}
}

/** Bản Free hoặc bản Pro còn lại vẫn nằm trên máy chủ: người dùng chỉ đổi bản, không được xoá dữ liệu. */
function scseo_other_edition_installed() {
	foreach ( array( 'proselay-ai-article-designer', 'proselay-ai-article-designer-premium' ) as $dir ) {
		$file = WP_PLUGIN_DIR . '/' . $dir . '/proselay-ai-article-designer.php';
		if ( wp_normalize_path( $file ) !== wp_normalize_path( SCSEO_FILE ) && file_exists( $file ) ) {
			return true;
		}
	}
	return false;
}

/** Freemius gọi khi plugin bị xoá (sau khi đã loại trường hợp bản kia đang bật). */
function scseo_uninstall() {
	if ( scseo_other_edition_installed() ) {
		return;
	}
	if ( ! is_multisite() ) {
		scseo_uninstall_site();
		return;
	}
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $site ) {
		switch_to_blog( $site );
		scseo_uninstall_site();
		restore_current_blog();
	}
}
