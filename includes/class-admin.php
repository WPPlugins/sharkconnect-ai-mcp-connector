<?php
/**
 * Admin screen: Settings → SharkConnect.
 *
 * @package SharkConnect
 */

namespace SharkConnect;

defined( 'ABSPATH' ) || exit;

/**
 * One settings page: on/off switch, ability list, connect help.
 */
class Admin {

	const SLUG = 'sharkconnect';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SHARKCONNECT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the page under Settings.
	 */
	public static function menu() {
		add_options_page(
			__( 'SharkConnect', 'sharkconnect-ai-mcp-connector' ),
			__( 'SharkConnect', 'sharkconnect-ai-mcp-connector' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'sharkconnect-ai-mcp-connector' ) . '</a>' );
		return $links;
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = Settings::get();
		$abilities = wp_get_abilities();
		$field     = Settings::OPTION;
		$endpoint  = Server::url();
		$profile   = admin_url( 'profile.php#application-passwords-section' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SharkConnect', 'sharkconnect-ai-mcp-connector' ); ?></h1>
			<p><?php esc_html_e( 'Let AI apps use the abilities you choose on this site. Every call runs as the WordPress user who signs in, with that user’s permissions.', 'sharkconnect-ai-mcp-connector' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( Settings::GROUP ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'AI access', 'sharkconnect-ai-mcp-connector' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $field ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?> />
								<?php esc_html_e( 'Turn on the MCP endpoint', 'sharkconnect-ai-mcp-connector' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Abilities AI can use', 'sharkconnect-ai-mcp-connector' ); ?></th>
						<td>
							<?php if ( empty( $abilities ) ) : ?>
								<p><?php esc_html_e( 'No abilities are registered on this site yet.', 'sharkconnect-ai-mcp-connector' ); ?></p>
							<?php else : ?>
								<fieldset>
									<?php
									foreach ( $abilities as $ability ) :
										$name        = $ability->get_name();
										$destructive = Settings::is_destructive( $ability );
										?>
										<label style="display:block;margin-bottom:8px;">
											<input type="checkbox" name="<?php echo esc_attr( $field ); ?>[abilities][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( ! $destructive && Settings::is_exposed( $name ) ); ?> <?php disabled( $destructive ); ?> />
											<strong><?php echo esc_html( $ability->get_label() ); ?></strong>
											<code><?php echo esc_html( $name ); ?></code>
											<?php if ( $destructive ) : ?>
												<em><?php esc_html_e( '(can delete data, not available yet)', 'sharkconnect-ai-mcp-connector' ); ?></em>
											<?php endif; ?>
											<br /><span class="description"><?php echo esc_html( $ability->get_description() ); ?></span>
										</label>
									<?php endforeach; ?>
								</fieldset>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Connect an AI app', 'sharkconnect-ai-mcp-connector' ); ?></h2>
			<ol>
				<li>
					<?php
					printf(
						/* translators: %s: link to the user profile screen. */
						esc_html__( 'Create an Application Password on %s. Keep it out of chats and prompts.', 'sharkconnect-ai-mcp-connector' ),
						'<a href="' . esc_url( $profile ) . '">' . esc_html__( 'your profile', 'sharkconnect-ai-mcp-connector' ) . '</a>'
					);
					?>
				</li>
				<li><?php esc_html_e( 'Add this server URL in your AI app:', 'sharkconnect-ai-mcp-connector' ); ?> <code><?php echo esc_html( $endpoint ); ?></code></li>
				<li><?php esc_html_e( 'Send the header Authorization: Basic base64(username:application-password). For Claude Code:', 'sharkconnect-ai-mcp-connector' ); ?></li>
			</ol>
			<pre style="background:#fff;border:1px solid #c3c4c7;padding:12px;overflow:auto;">claude mcp add --transport http sharkconnect <?php echo esc_html( $endpoint ); ?> --header "Authorization: Basic BASE64_OF_USERNAME:APP_PASSWORD"</pre>
		</div>
		<?php
	}
}
