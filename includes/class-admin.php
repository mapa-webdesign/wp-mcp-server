<?php
/**
 * Settings page under Settings → MCP Server.
 *
 * @package SiteLinkMCP
 */

namespace SiteLinkMCP;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Admin {

	const PAGE = 'sitelink-mcp';

	/**
	 * Tool registry.
	 *
	 * @var Tools
	 */
	private $tools;

	/**
	 * Server.
	 *
	 * @var Server
	 */
	private $server;

	/**
	 * Constructor.
	 *
	 * @param Tools  $tools  Tool registry.
	 * @param Server $server Server.
	 */
	public function __construct( Tools $tools, Server $server ) {
		$this->tools  = $tools;
		$this->server = $server;
	}

	/**
	 * Hook into WordPress.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITELINK_MCP_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Register the option.
	 */
	public function register_setting() {
		register_setting(
			self::PAGE,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Add the menu entry.
	 */
	public function add_page() {
		add_options_page(
			__( 'MCP Server', 'sitelink-mcp' ),
			__( 'MCP Server', 'sitelink-mcp' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'sitelink-mcp' ) . '</a>' );
		return $links;
	}

	/**
	 * Render the page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = Settings::all();
		$endpoint = $this->server->endpoint_url();
		$profile  = admin_url( 'profile.php#application-passwords-section' );
		$name     = Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MCP Server', 'sitelink-mcp' ); ?></h1>

			<h2><?php esc_html_e( 'Connect an AI assistant', 'sitelink-mcp' ); ?></h2>
			<p><?php esc_html_e( 'Endpoint (Streamable HTTP):', 'sitelink-mcp' ); ?></p>
			<p><code><?php echo esc_html( $endpoint ); ?></code></p>
			<ol>
				<li>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: link to the user profile */
							esc_html__( 'Create an Application Password in %s.', 'sitelink-mcp' ),
							'<a href="' . esc_url( $profile ) . '">' . esc_html__( 'your profile', 'sitelink-mcp' ) . '</a>'
						),
						array( 'a' => array( 'href' => array() ) )
					);
					?>
				</li>
				<li><?php esc_html_e( 'Base64-encode "username:application-password" and send it as a Basic Authorization header. Example for Claude Code:', 'sitelink-mcp' ); ?></li>
			</ol>
			<pre style="background:#fff;border:1px solid #c3c4c7;padding:12px;overflow:auto;">claude mcp add --transport http WordPress <?php echo esc_html( $endpoint ); ?> \
	--header "Authorization: Basic $(printf 'USERNAME:APP PASSWORD' | base64)"</pre>
			<p class="description"><?php esc_html_e( 'The assistant acts as that user and can only do what the user is allowed to do. Use a dedicated user with the Editor or Author role where possible.', 'sitelink-mcp' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>

				<h2><?php esc_html_e( 'Settings', 'sitelink-mcp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Server', 'sitelink-mcp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>>
								<?php esc_html_e( 'Enable the MCP endpoint', 'sitelink-mcp' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Read-only mode', 'sitelink-mcp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[read_only]" value="1" <?php checked( $settings['read_only'] ); ?>>
								<?php esc_html_e( 'Hide all tools that create, change or delete content', 'sitelink-mcp' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tools', 'sitelink-mcp' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $this->tools->all() as $tool_name => $tool ) : ?>
									<input type="hidden" name="<?php echo esc_attr( $name ); ?>[all_tools][]" value="<?php echo esc_attr( $tool_name ); ?>">
									<label style="display:block;margin-bottom:6px;">
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled_tools][]" value="<?php echo esc_attr( $tool_name ); ?>" <?php checked( ! in_array( $tool_name, $settings['disabled_tools'], true ) ); ?>>
										<code><?php echo esc_html( $tool_name ); ?></code>
										<?php if ( $tool['write'] ) : ?>
											<em>(<?php esc_html_e( 'write', 'sitelink-mcp' ); ?>)</em>
										<?php endif; ?>
										– <?php echo esc_html( $tool['description'] ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
