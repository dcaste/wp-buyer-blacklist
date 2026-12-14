<?php
/**
 * Settings tab of the admin page.
 *
 * @package WP_Buyer_Blacklist
 */

namespace WP_Buyer_Blacklist\Settings;

use WP_Buyer_Blacklist\Enforcement\BlockedAttemptRetention;

/**
 * Renders the settings form and its message preview script.
 */
final class SettingsTab {

	/**
	 * Buyer block message.
	 *
	 * @var BuyerBlockMessage
	 */
	private BuyerBlockMessage $buyer_block_message;

	/**
	 * Creates the Settings tab.
	 *
	 * @param BuyerBlockMessage $buyer_block_message Buyer block message.
	 */
	public function __construct( BuyerBlockMessage $buyer_block_message ) {
		$this->buyer_block_message = $buyer_block_message;
	}

	/**
	 * Attaches the message preview script to the admin script.
	 *
	 * Called while admin scripts are enqueued, so it works wherever the admin
	 * script is printed. The script does nothing on tabs without the form.
	 * Blank or whitespace-only input previews the default message, as saving
	 * it would.
	 *
	 * @return void
	 */
	public function add_preview_script(): void {
		wp_add_inline_script(
			'wp-buyer-blacklist-admin',
			"(function () { var message = document.getElementById('wp-buyer-blacklist-buyer-message'); var preview = document.getElementById('wp-buyer-blacklist-message-preview'); if (!message || !preview) { return; } message.addEventListener('input', function () { preview.textContent = this.value.trim() ? this.value : " . wp_json_encode( $this->buyer_block_message->default(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '; }); })();'
		);
	}

	/**
	 * Renders the settings form.
	 *
	 * @return void
	 */
	public function render(): void {
		// The template runs in a static closure so it sees only these values, not $this.
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- The required template reads every parameter.
		( static function ( mixed $buyer_message, mixed $allow_woocommerce_managers, mixed $delete_data_on_uninstall, int $blocked_attempt_retention_days ): void {
			require WP_BUYER_BLACKLIST_DIR . 'templates/settings/page.php';
		} )(
			$this->buyer_block_message->current(),
			get_option( 'wp_buyer_blacklist_allow_woocommerce_managers', true ),
			get_option( 'wp_buyer_blacklist_delete_data_on_uninstall', false ),
			BlockedAttemptRetention::sanitize_days( get_option( BlockedAttemptRetention::OPTION, 0 ) )
		);
	}
}
