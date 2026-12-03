<?php
/**
 * Settings → PlugYourBlog: connect once (one-click link from PlugYourBlog, or paste an API key);
 * everything else is automatic.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlugYourBlog_Admin {

	const PAGE = 'plugyourblog';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_plugyourblog_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_plugyourblog_claim', array( __CLASS__, 'claim' ) );
		add_action( 'admin_post_plugyourblog_sync', array( __CLASS__, 'sync_now' ) );
		add_action( 'admin_post_plugyourblog_disconnect', array( __CLASS__, 'disconnect' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGYOURBLOG_FILE ), array( __CLASS__, 'links' ) );
		add_action( 'edit_form_top', array( __CLASS__, 'edit_notice' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Settings</a>' );
		return $links;
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	public static function menu() {
		add_options_page( 'PlugYourBlog', 'PlugYourBlog', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function edit_notice( $post ) {
		if ( $post && PLUGYOURBLOG_POST_TYPE === $post->post_type ) {
			echo '<div class="notice notice-info inline"><p>This post comes from PlugYourBlog. Edit it there: changes made here are replaced on the next update.</p></div>';
		}
	}

	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'plugyourblog' ) );
		}
	}

	private static function back( $msg, $type = 'success' ) {
		set_transient( 'plugyourblog_notice_' . get_current_user_id(), array( 'msg' => $msg, 'type' => $type ), 60 );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function connect() {
		self::guard();
		check_admin_referer( 'plugyourblog_connect' );
		$key = isset( $_POST['plugyourblog_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['plugyourblog_key'] ) ) ) : '';
		if ( ! preg_match( '/^pyb_live_[A-Za-z0-9]{32}$/', $key ) ) {
			self::back( 'That doesn\'t look like a PlugYourBlog API key. It starts with pyb_live_ and is 41 characters long.', 'error' );
		}
		self::connect_with( $key );
	}

	/**
	 * One-click connect: PlugYourBlog opened this page with a one-time code (valid 30 minutes, used
	 * once). Swap it for an API key, then connect as usual.
	 */
	public static function claim() {
		self::guard();
		check_admin_referer( 'plugyourblog_claim' );
		$code = isset( $_POST['plugyourblog_code'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['plugyourblog_code'] ) ) ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9]{40}$/', $code ) ) {
			self::back( 'This connect link isn\'t valid. In PlugYourBlog, open Connect and press "Connect automatically" again.', 'error' );
		}
		$r = PlugYourBlog_Api::request( 'POST', '/wordpress/claim', '', array( 'code' => $code ) );
		if ( ! $r['ok'] || empty( $r['data']['api_key'] ) ) {
			self::back( $r['ok'] ? 'PlugYourBlog didn\'t send a key. Please try again.' : $r['error'], 'error' );
		}
		self::connect_with( (string) $r['data']['api_key'] );
	}

	private static function connect_with( $key ) {
		$site = PlugYourBlog_Api::request( 'GET', '/site', $key );
		if ( ! $site['ok'] ) {
			self::back( $site['error'], 'error' );
		}
		// Never cover the owner's own content: stop if the blog address is already used here.
		$want  = isset( $site['data']['blog_path'] ) ? (string) $site['data']['blog_path'] : '/blog';
		$clash = PlugYourBlog_Front::clash( $want );
		if ( '' !== $clash ) {
			self::back(
				sprintf(
					'Not connected: %1$s already uses %2$s on this site, and PlugYourBlog won\'t cover it. In PlugYourBlog, open Settings → Blog address and choose another address (like /articles), then press Connect again. Nothing was changed.',
					$clash,
					'/' . trim( $want, '/' )
				),
				'error'
			);
		}
		$con = PlugYourBlog_Api::request( 'POST', '/wordpress/connect', $key, array( 'webhook_url' => PlugYourBlog_Webhook::url() ) );
		if ( ! $con['ok'] ) {
			self::back( $con['error'], 'error' );
		}
		PlugYourBlog_Settings::update(
			array(
				'api_key'      => $key,
				'secret'       => (string) $con['data']['secret'],
				'site_id'      => (string) $con['data']['site_id'],
				'blog_path'    => (string) $con['data']['blog_path'],
				'blog_url'     => (string) $con['data']['blog_url'],
				'author_id'    => get_current_user_id(),
				'connected_at' => time(),
				'last_error'   => '',
				'flush'        => 1,
			)
		);
		PlugYourBlog_Sync::apply_site( $site['data'] );
		PlugYourBlog_Front::register_post_type();
		flush_rewrite_rules( false );
		PlugYourBlog_Sync::schedule();
		$r = PlugYourBlog_Sync::full_sync();
		$n = wp_count_posts( PLUGYOURBLOG_POST_TYPE );
		self::back(
			true === $r
				? sprintf( 'Connected to %s. %d published posts are on your site. Last step: in PlugYourBlog, open Connect and press "Check connection".', PlugYourBlog_Settings::get( 'site_name' ), (int) $n->publish )
				: 'Connected, but the first sync had a problem: ' . $r,
			true === $r ? 'success' : 'warning'
		);
	}

	public static function sync_now() {
		self::guard();
		check_admin_referer( 'plugyourblog_sync' );
		$r = PlugYourBlog_Sync::full_sync();
		self::back( true === $r ? 'Everything is up to date.' : 'Sync problem: ' . $r, true === $r ? 'success' : 'error' );
	}

	public static function disconnect() {
		self::guard();
		check_admin_referer( 'plugyourblog_disconnect' );
		wp_clear_scheduled_hook( PLUGYOURBLOG_CRON );
		PlugYourBlog_Settings::update( array( 'api_key' => '', 'secret' => '', 'site_id' => '' ) );
		self::back( 'Disconnected. Your posts stay on this site but will no longer update. You can reconnect any time.' );
	}

	private static function when( $ts ) {
		return $ts ? sprintf( '%s ago', human_time_diff( (int) $ts ) ) : 'never';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice = get_transient( 'plugyourblog_notice_' . get_current_user_id() );
		delete_transient( 'plugyourblog_notice_' . get_current_user_id() );
		$o      = PlugYourBlog_Settings::all();
		$slug   = PlugYourBlog_Settings::blog_slug();
		$blog   = home_url( '/' . $slug . '/' );
		$pretty = (bool) get_option( 'permalink_structure' );
		$clash  = get_page_by_path( $slug );
		?>
		<div class="wrap">
			<h1>PlugYourBlog</h1>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['msg'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $pretty ) : ?>
				<div class="notice notice-error"><p>Your blog needs readable web addresses. Go to <a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>">Settings → Permalinks</a>, choose any option except "Plain", and save.</p></div>
			<?php endif; ?>

			<?php
			$code = isset( $_GET['pyb_connect'] ) ? sanitize_text_field( wp_unslash( $_GET['pyb_connect'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shown back in a nonce-protected form
			if ( ! PlugYourBlog_Settings::connected() && preg_match( '/^[A-Za-z0-9]{40}$/', $code ) ) :
				?>
				<div class="card" style="max-width:42em;padding:16px 20px;margin:1em 0;border-left:4px solid #7c3aed">
					<h2 style="margin-top:0">Connect this website to PlugYourBlog</h2>
					<p style="font-size:14px">You came here from PlugYourBlog. Press the button to show your PlugYourBlog posts on <strong><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></strong>. No key to copy.</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="plugyourblog_claim">
						<input type="hidden" name="plugyourblog_code" value="<?php echo esc_attr( $code ); ?>">
						<?php wp_nonce_field( 'plugyourblog_claim' ); ?>
						<?php submit_button( 'Connect to PlugYourBlog', 'primary', 'submit', false ); ?>
					</form>
				</div>
			<?php endif; ?>

			<?php if ( ! PlugYourBlog_Settings::connected() ) : ?>
				<p style="max-width:42em;font-size:14px">Show your PlugYourBlog posts on this website. Paste your site's API key below: your posts appear here straight away, and every post you publish later arrives within seconds.</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="plugyourblog_connect">
					<?php wp_nonce_field( 'plugyourblog_connect' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="plugyourblog_key">API key</label></th>
							<td>
								<input name="plugyourblog_key" id="plugyourblog_key" type="password" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="pyb_live_…" required>
								<p class="description">Easiest: in PlugYourBlog open <strong>Connect</strong> and press <strong>Connect automatically</strong>. Or create a key in PlugYourBlog under <strong>Settings → API &amp; webhooks → Create key</strong> and paste it here.</p>
							</td>
						</tr>
					</table>
					<?php submit_button( 'Connect' ); ?>
				</form>
			<?php else : ?>
				<?php if ( ! empty( $o['last_error'] ) ) : ?>
					<div class="notice notice-warning"><p><strong>Last problem:</strong> <?php echo esc_html( $o['last_error'] ); ?></p></div>
				<?php endif; ?>
				<?php if ( $clash ) : ?>
					<div class="notice notice-warning"><p>You also have a WordPress page at <code>/<?php echo esc_html( $slug ); ?>/</code>, so visitors may see that page instead of your blog list. Rename that page's address, or choose another blog address in PlugYourBlog (Settings → Blog address).</p></div>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Connected to</th><td><strong><?php echo esc_html( (string) PlugYourBlog_Settings::get( 'site_name' ) ); ?></strong></td></tr>
					<tr><th scope="row">Your blog</th><td><a href="<?php echo esc_url( $blog ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $blog ); ?></a></td></tr>
					<tr><th scope="row">Posts on this site</th><td><?php echo (int) wp_count_posts( PLUGYOURBLOG_POST_TYPE )->publish; ?> · <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PLUGYOURBLOG_POST_TYPE ) ); ?>">see them</a></td></tr>
					<tr><th scope="row">Last full check</th><td><?php echo esc_html( self::when( isset( $o['last_sync'] ) ? $o['last_sync'] : 0 ) ); ?> <span class="description">(automatic every 15 minutes)</span></td></tr>
					<tr><th scope="row">Last instant update</th><td><?php echo esc_html( self::when( isset( $o['last_webhook'] ) ? $o['last_webhook'] : 0 ) ); ?><?php echo ! empty( $o['last_event'] ) ? ' (' . esc_html( (string) $o['last_event'] ) . ')' : ''; ?></td></tr>
				</table>
				<div style="display:flex;gap:8px;flex-wrap:wrap;margin:1em 0">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="plugyourblog_sync">
						<?php wp_nonce_field( 'plugyourblog_sync' ); ?>
						<?php submit_button( 'Sync now', 'primary', 'submit', false ); ?>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Disconnect from PlugYourBlog? Your posts stay here but stop updating.');">
						<input type="hidden" name="action" value="plugyourblog_disconnect">
						<?php wp_nonce_field( 'plugyourblog_disconnect' ); ?>
						<?php submit_button( 'Disconnect', 'secondary', 'submit', false ); ?>
					</form>
				</div>
			<?php endif; ?>
			<p class="description">Need help? Email admin@nexrtechnologies.com. Never send anyone your API key.</p>
		</div>
		<?php
	}
}
