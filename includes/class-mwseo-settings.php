<?php
defined( 'ABSPATH' ) || exit;
/**
 * Admin settings page.
 *
 * @package MannyWenasSEO
 */

/**
 * Tabbed settings screen driven by a declarative field map.
 */
class MWSEO_Settings {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MWSEO_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'update_option_' . MWSEO_Options::KEY, array( __CLASS__, 'after_save' ) );
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return MWSEO_Admin::sections();
	}

	/**
	 * Short description shown under each section title.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	private static function section_description( $tab ) {
		$map = array(
			'general'  => __( 'Titles, the post types that get SEO controls, and optional indicators.', 'manny-wenas-seo' ),
			'social'   => __( 'How your pages look when shared on social networks.', 'manny-wenas-seo' ),
			'schema'   => __( 'Who your site represents in structured data. All of it is optional for writing.', 'manny-wenas-seo' ),
			'sitemaps' => __( 'Which sitemaps your site offers to search engines.', 'manny-wenas-seo' ),
			'robots'   => __( 'Rules for crawlers and the llms.txt summary for AI agents.', 'manny-wenas-seo' ),
			'gsc'      => __( 'Optional. Connect Google Search Console to see the queries behind your posts.', 'manny-wenas-seo' ),
			'verify'   => __( 'Site verification codes and optional IndexNow notifications.', 'manny-wenas-seo' ),
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : '';
	}

	/**
	 * Fields of the site identity step on the setup screen (stored by the Schema section).
	 *
	 * @return array
	 */
	public static function identity_fields() {
		$keep = array( 'site_represents', 'org_name', 'org_logo', 'person_user' );
		$out  = array();
		foreach ( self::fields()['schema'] as $f ) {
			if ( in_array( $f[0], $keep, true ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	/**
	 * Field map: tab => fields.
	 *
	 * @return array
	 */
	private static function fields() {
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' !== $pt->name ) {
				$post_types[ $pt->name ] = $pt->labels->name;
			}
		}
		$users = array( 0 => __( '— none —', 'manny-wenas-seo' ) );
		foreach ( get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => array( 'ID', 'display_name' ),
			)
		) as $u ) {
			$users[ $u->ID ] = $u->display_name;
		}

		return array(
			'general'  => array(
				array( 'title_template', 'text', __( 'Default title template', 'manny-wenas-seo' ), __( 'Variables: %%title%%, %%sitename%%, %%tagline%%, %%sep%%.', 'manny-wenas-seo' ) ),
				array( 'title_separator', 'text', __( 'Title separator', 'manny-wenas-seo' ), '' ),
				array( 'post_types', 'multicheck', __( 'Post types with SEO controls', 'manny-wenas-seo' ), '', $post_types ),
				array( 'trends_enabled', 'checkbox', __( 'Google Trends indicator', 'manny-wenas-seo' ), __( 'Off by default. When enabled, your focus keyphrase is sent to Google Trends (an external service run by Google) to show a worldwide search-interest score for the last 7 days in the post editor.', 'manny-wenas-seo' ) ),
			),
			'social'   => array(
				array( 'default_image', 'media', __( 'Default social image', 'manny-wenas-seo' ), __( 'Used when a post has no featured image.', 'manny-wenas-seo' ) ),
				array( 'twitter_site', 'text', __( 'X / Twitter handle', 'manny-wenas-seo' ), __( 'For example @yoursite.', 'manny-wenas-seo' ) ),
				array( 'fb_app_id', 'text', __( 'Facebook app ID (optional)', 'manny-wenas-seo' ), '' ),
			),
			'schema'   => array(
				array(
					'site_represents',
					'select',
					__( 'This site represents', 'manny-wenas-seo' ),
					__( 'Choose "both" for a personal site: the publisher becomes a hybrid [Person, Organization] node.', 'manny-wenas-seo' ),
					array(
						'organization' => __( 'An organization', 'manny-wenas-seo' ),
						'person'       => __( 'A person', 'manny-wenas-seo' ),
						'both'         => __( 'Both (personal brand)', 'manny-wenas-seo' ),
					),
				),
				array( 'org_name', 'text', __( 'Organization name', 'manny-wenas-seo' ), '' ),
				array( 'org_logo', 'media', __( 'Logo', 'manny-wenas-seo' ), __( 'Used as the publisher logo in structured data.', 'manny-wenas-seo' ) ),
				array( 'person_user', 'select', __( 'Person (for person / both)', 'manny-wenas-seo' ), '', $users ),
				array( 'social_profiles', 'textarea', __( 'Social profile URLs (one per line)', 'manny-wenas-seo' ), __( 'Output as sameAs.', 'manny-wenas-seo' ) ),
				array(
					'article_type',
					'select',
					__( 'Default article type for posts', 'manny-wenas-seo' ),
					'',
					array(
						'Article'     => 'Article',
						'NewsArticle' => 'NewsArticle',
						'BlogPosting' => 'BlogPosting',
					),
				),
			),
			'sitemaps' => array(
				array( 'sitemap_news', 'checkbox', __( 'News sitemap', 'manny-wenas-seo' ), '' ),
				array( 'news_publication', 'text', __( 'News publication name', 'manny-wenas-seo' ), '' ),
				array( 'sitemap_images', 'checkbox', __( 'Image sitemap', 'manny-wenas-seo' ), '' ),
				array( 'sitemap_videos', 'checkbox', __( 'Video sitemap', 'manny-wenas-seo' ), '' ),
				array( 'sitemap_categories', 'checkbox', __( 'Category sitemap', 'manny-wenas-seo' ), '' ),
				array( 'sitemap_tags', 'checkbox', __( 'Tag sitemap', 'manny-wenas-seo' ), '' ),
				array( 'sitemap_authors', 'checkbox', __( 'Author sitemap', 'manny-wenas-seo' ), '' ),
				array( 'sitemap_html', 'checkbox', __( 'HTML sitemap', 'manny-wenas-seo' ), __( 'Place it on any page with the [mwseo_html_sitemap] shortcode.', 'manny-wenas-seo' ) ),
			),
			'robots'   => array(
				array( 'robots_custom', 'textarea', __( 'Custom robots.txt rules', 'manny-wenas-seo' ), __( 'Appended to WordPress’s virtual robots.txt. A physical robots.txt file overrides this.', 'manny-wenas-seo' ) ),
				array( 'robots_add_sitemap', 'checkbox', __( 'Add sitemap URL to robots.txt', 'manny-wenas-seo' ), '' ),
				array( 'llms_enabled', 'checkbox', __( 'Serve /llms.txt', 'manny-wenas-seo' ), __( 'Built when /llms.txt is requested and kept for up to ten minutes. Hive content is listed first.', 'manny-wenas-seo' ) ),
				array( 'llms_intro', 'textarea', __( 'llms.txt summary', 'manny-wenas-seo' ), __( 'Defaults to the site tagline.', 'manny-wenas-seo' ) ),
			),
			'gsc'      => array(
				array( 'gsc_client_id', 'text', __( 'Google OAuth client ID', 'manny-wenas-seo' ), '' ),
				array( 'gsc_client_secret', 'password', __( 'Google OAuth client secret', 'manny-wenas-seo' ), '' ),
				array( 'gsc_property', 'text', __( 'Search Console property', 'manny-wenas-seo' ), __( 'For example https://example.com/ or sc-domain:example.com. Defaults to the home URL.', 'manny-wenas-seo' ) ),
			),
			'verify'   => array(
				array( 'indexnow_enabled', 'checkbox', __( 'IndexNow notifications', 'manny-wenas-seo' ), __( 'Off by default. When enabled, the URL of every post or page you publish or update, plus your IndexNow key, is sent to IndexNow (api.indexnow.org, an external service run by Microsoft/Bing) so search engines can crawl it sooner.', 'manny-wenas-seo' ) ),
				array( 'gsc_html_filename', 'text', __( 'Google Search Console HTML file', 'manny-wenas-seo' ), MWSEO_Verification::status( MWSEO_Options::get( 'gsc_html_filename' ) ), array(), 'googleXXXXXXXXXXXXXXXX.html' ),
				array( 'bing_verification_key', 'text', __( 'Bing Webmaster Tools verification code', 'manny-wenas-seo' ), MWSEO_Verification::status( MWSEO_Options::get( 'bing_verification_key' ) ), array(), 'Your Bing verification code' ),
			),
		);
	}

	/**
	 * Menu registration.
	 */
	public static function menu() {
		MWSEO_Admin::register_screen( add_menu_page( __( 'Manny Wenas SEO', 'manny-wenas-seo' ), __( 'Manny Wenas SEO', 'manny-wenas-seo' ), 'manage_options', 'mwseo', array( __CLASS__, 'render' ), 'dashicons-search', 80 ) );
	}

	/**
	 * Register the setting.
	 */
	public static function register() {
		register_setting(
			'mwseo_group',
			MWSEO_Options::KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => MWSEO_Options::defaults(),
			)
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=mwseo' ) ) . '">' . esc_html__( 'Settings', 'manny-wenas-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Sanitize a submitted tab and merge it into the stored options.
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = MWSEO_Options::all();
		$input   = is_array( $input ) ? $input : array();

		foreach ( self::fields() as $fields ) {
			foreach ( $fields as $f ) {
				list( $key, $type ) = $f;
				$choices            = isset( $f[4] ) ? $f[4] : array();
				if ( ! array_key_exists( $key, $input ) ) {
					continue;
				}
				$raw = $input[ $key ];
				switch ( $type ) {
					case 'checkbox':
						$current[ $key ] = empty( $raw ) ? 0 : 1;
						break;
					case 'number':
					case 'media':
						$current[ $key ] = absint( $raw );
						break;
					case 'textarea':
						$current[ $key ] = sanitize_textarea_field( $raw );
						break;
					case 'select':
						$raw = is_scalar( $raw ) ? (string) $raw : '';
						if ( array_key_exists( $raw, $choices ) ) {
							$current[ $key ] = ( 'person_user' === $key ) ? (int) $raw : $raw;
						}
						break;
					case 'multicheck':
						$vals            = array_values( array_intersect( array_map( 'sanitize_key', (array) $raw ), array_keys( $choices ) ) );
						$current[ $key ] = $vals ? $vals : array( 'post' );
						break;
					case 'password':
						$val = sanitize_text_field( (string) $raw );
						if ( '' !== $val ) {
							$current[ $key ] = $val;
						}
						break;
					default:
						$current[ $key ] = sanitize_text_field( (string) $raw );
				}
			}
		}
		if ( array_key_exists( 'gsc_html_filename', $input ) ) {
			$current['gsc_html_filename'] = MWSEO_Verification::sanitize_gsc_filename( $input['gsc_html_filename'] );
		}
		if ( array_key_exists( 'bing_verification_key', $input ) ) {
			$current['bing_verification_key'] = MWSEO_Verification::sanitize_bing_key( $input['bing_verification_key'] );
		}
		// Non-UI keys set programmatically (kept when saving a tab).
		if ( isset( $input['indexnow_key'] ) ) {
			$current['indexnow_key'] = sanitize_text_field( $input['indexnow_key'] );
		}
		return $current;
	}

	/**
	 * After settings change: rebuild llms.txt and refresh rewrites.
	 */
	public static function after_save() {
		MWSEO_Options::flush();
		MWSEO_Llms_Txt::regenerate();
		flush_rewrite_rules( false );
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'general';
		$all  = self::fields();
		$opts = MWSEO_Options::all();
		MWSEO_Admin::shell_open( 'settings:' . $tab, $tabs[ $tab ], self::section_description( $tab ) );
		self::messages();
		settings_errors();
		?>
		<div class="mwseo-card mwseo-settings">
			<form method="post" action="options.php">
				<?php settings_fields( 'mwseo_group' ); ?>
				<?php self::tab_intro( $tab ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( $all[ $tab ] as $f ) : ?>
						<?php self::field( $f, $opts ); ?>
					<?php endforeach; ?>
				</table>
				<div class="mwseo-savebar"><?php submit_button( __( 'Save changes', 'manny-wenas-seo' ), 'primary', 'submit', false ); ?></div>
			</form>
			<?php self::indexnow_box( $tab ); ?>
		</div>
		<?php
		MWSEO_Admin::shell_close();
	}

	/**
	 * Read-only IndexNow key with a nonce-protected "renew" button.
	 *
	 * @param string $tab Tab slug.
	 */
	private static function indexnow_box( $tab ) {
		if ( 'verify' !== $tab ) {
			return;
		}
		$key = MWSEO_Indexnow::ensure_key();
		?>
		<h2><?php esc_html_e( 'IndexNow', 'manny-wenas-seo' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mwseo_indexnow_regenerate" />
			<?php wp_nonce_field( 'mwseo_indexnow_regenerate', 'mwseo_indexnow_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mwseo_indexnow_key"><?php esc_html_e( 'IndexNow key', 'manny-wenas-seo' ); ?></label></th>
					<td>
						<input type="text" id="mwseo_indexnow_key" class="regular-text code" value="<?php echo esc_attr( $key ); ?>" readonly="readonly" />
						<button type="submit" class="button"><?php esc_html_e( 'Regenerate key', 'manny-wenas-seo' ); ?></button>
						<p class="description">
							<?php esc_html_e( 'Key file:', 'manny-wenas-seo' ); ?>
							<a href="<?php echo esc_url( home_url( '/' . $key . '.txt' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/' . $key . '.txt' ) ); ?></a>
							<?php esc_html_e( 'Published and updated posts and pages are sent to IndexNow automatically.', 'manny-wenas-seo' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</form>
		<?php
	}

	/**
	 * Flash messages from the OAuth flow.
	 */
	private static function messages() {
		$msg = isset( $_GET['mwseo_msg'] ) ? sanitize_key( wp_unslash( $_GET['mwseo_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map = array(
			'connected'        => array( 'success', __( 'Connected to Google Search Console.', 'manny-wenas-seo' ) ),
			'disconnected'     => array( 'info', __( 'Disconnected from Google Search Console.', 'manny-wenas-seo' ) ),
			'error'            => array( 'error', __( 'Google did not return a refresh token. Check your client ID, secret and redirect URI, then try again.', 'manny-wenas-seo' ) ),
			'indexnow_renewed' => array( 'success', __( 'A new IndexNow key has been generated.', 'manny-wenas-seo' ) ),
			'no_client'        => array( 'error', __( 'Save your OAuth client ID and secret first.', 'manny-wenas-seo' ) ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
	}

	/**
	 * Extra per-tab content above the fields.
	 *
	 * @param string $tab Tab slug.
	 */
	private static function tab_intro( $tab ) {
		if ( 'sitemaps' === $tab ) {
			echo '<p>' . esc_html__( 'Sitemap index:', 'manny-wenas-seo' ) . ' <a href="' . esc_url( MWSEO_Sitemaps::index_url() ) . '" target="_blank" rel="noopener">' . esc_html( MWSEO_Sitemaps::index_url() ) . '</a></p>';
		}
		if ( 'robots' === $tab ) {
			echo '<p><a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">/robots.txt</a> · <a href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" rel="noopener">/llms.txt</a></p>';
		}
		if ( 'gsc' === $tab ) {
			echo '<p>' . esc_html__( 'Create an OAuth client (type: Web application) in Google Cloud Console, enable the Search Console API, and add this authorised redirect URI:', 'manny-wenas-seo' ) . '<br /><code>' . esc_html( MWSEO_Gsc::redirect_uri() ) . '</code></p>';
			if ( MWSEO_Gsc::is_connected() ) {
				$url = wp_nonce_url( admin_url( 'admin.php?page=mwseo&mwseo_gsc_disconnect=1' ), 'mwseo_gsc_disconnect' );
				echo '<p><strong>' . esc_html__( 'Status: connected.', 'manny-wenas-seo' ) . '</strong> <a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Disconnect', 'manny-wenas-seo' ) . '</a></p>';
			} else {
				$url = wp_nonce_url( admin_url( 'admin.php?page=mwseo&mwseo_gsc_connect=1' ), 'mwseo_gsc_connect' );
				echo '<p><strong>' . esc_html__( 'Status: not connected.', 'manny-wenas-seo' ) . '</strong> <a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Connect Search Console', 'manny-wenas-seo' ) . '</a> <span class="description">' . esc_html__( 'Save your client ID and secret first.', 'manny-wenas-seo' ) . '</span></p>';
			}
		}
	}

	/**
	 * Render one field row.
	 *
	 * @param array $f    Field definition.
	 * @param array $opts Current options.
	 */
	public static function field( array $f, array $opts ) {
		list( $key, $type, $label, $desc ) = $f;
		$choices                           = isset( $f[4] ) ? $f[4] : array();
		$name                              = MWSEO_Options::KEY . '[' . $key . ']';
		$id                                = 'mwseo_opt_' . $key;
		$val                               = isset( $opts[ $key ] ) ? $opts[ $key ] : '';
		$placeholder                       = isset( $f[5] ) ? $f[5] : '';
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php
				switch ( $type ) {
					case 'checkbox':
						printf( '<input type="hidden" name="%1$s" value="0" /><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s />', esc_attr( $name ), esc_attr( $id ), checked( ! empty( $val ), true, false ) );
						break;
					case 'textarea':
						printf( '<textarea id="%1$s" name="%2$s" rows="5" class="large-text code">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $val ) );
						break;
					case 'select':
						printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
						foreach ( $choices as $v => $l ) {
							printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $v ), selected( (string) $val, (string) $v, false ), esc_html( $l ) );
						}
						echo '</select>';
						break;
					case 'multicheck':
						printf( '<input type="hidden" name="%s[]" value="" />', esc_attr( $name ) );
						foreach ( $choices as $v => $l ) {
							printf( '<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s /> %4$s</label><br />', esc_attr( $name ), esc_attr( $v ), checked( in_array( $v, (array) $val, true ), true, false ), esc_html( $l ) );
						}
						break;
					case 'number':
						printf( '<input type="number" min="0" id="%1$s" name="%2$s" value="%3$s" class="small-text" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $val ) );
						break;
					case 'media':
						// The numeric attachment ID stays the stored value; admin.js adds the media-library picker.
						$thumb = $val ? wp_get_attachment_image_url( (int) $val, 'thumbnail' ) : '';
						echo '<div class="mwseo-media" data-mwseo-media>';
						printf( '<input type="number" min="0" id="%1$s" name="%2$s" value="%3$s" class="small-text mwseo-media__id" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $val ) );
						printf( '<span class="mwseo-media__preview">%s</span>', $thumb ? '<img src="' . esc_url( $thumb ) . '" alt="" />' : '' );
						echo '</div>';
						break;
					case 'password':
						printf( '<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" placeholder="%3$s" />', esc_attr( $id ), esc_attr( $name ), $val ? esc_attr__( '•••••••• (saved; leave blank to keep)', 'manny-wenas-seo' ) : '' );
						break;
					default:
						printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text" placeholder="%4$s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $val ), esc_attr( $placeholder ) );
				}
				if ( $desc ) {
					echo '<p class="description">' . esc_html( $desc ) . '</p>';
				}
				?>
			</td>
		</tr>
		<?php
	}
}
