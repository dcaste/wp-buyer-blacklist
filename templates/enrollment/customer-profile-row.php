<?php
/**
 * Buyer Blacklist section on a Customer's profile screen.
 *
 * @package WP_Buyer_Blacklist
 *
 * @var string $enrollment_url Enrollment page URL for this Customer.
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Buyer Blacklist', 'wp-buyer-blacklist' ); ?></h2><table class="form-table" role="presentation"><tr><th scope="row"><?php esc_html_e( 'Blacklist entry', 'wp-buyer-blacklist' ); ?></th><td><a href="<?php echo esc_attr( esc_url_raw( $enrollment_url ) ); ?>"><?php esc_html_e( 'Enroll in Blacklist', 'wp-buyer-blacklist' ); ?></a></td></tr></table><?php
