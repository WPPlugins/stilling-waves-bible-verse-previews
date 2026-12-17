<?php
/**
 * Hooks: content filters, cache, preview endpoint, shortcodes, block, meta box, notices and assets.
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class SWBVP_Plugin {

	const META       = '_swbvp_disable';
	const MAX_VERSES = 6;
	const NOTICE     = 'swbvp_notice_done';

	/**
	 * Singleton.
	 *
	 * @var SWBVP_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings for this request.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Tagger for this request.
	 *
	 * @var SWBVP_Tagger|null
	 */
	private $tagger = null;

	/**
	 * Was the KJV acknowledgement needed on this page?
	 *
	 * @var bool
	 */
	private $kjv_used = false;

	/**
	 * Get the instance.
	 *
	 * @return SWBVP_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * The KJV acknowledgement (Crown's patentee, Cambridge University Press).
	 *
	 * @return string
	 */
	public static function kjv_notice_text() {
		return __( 'Scripture quotations from The Authorized (King James) Version. Rights in the Authorized Version in the United Kingdom are vested in the Crown. Reproduced by permission of the Crown\'s patentee, Cambridge University Press.', 'stilling-waves-bible-verse-previews' );
	}

	/**
	 * The one-line form of the KJV acknowledgement, for the small preview card (the full wording is on passages,
	 * readings and in the footer option).
	 *
	 * @return string
	 */
	public static function kjv_notice_short() {
		return __( 'KJV: rights in the UK vested in the Crown; reproduced by permission of Cambridge University Press.', 'stilling-waves-bible-verse-previews' );
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'rest_api_init', array( $this, 'rest' ) );
		if ( is_admin() ) {
			SWBVP_Settings::admin_hooks();
			add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
			add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
			add_action( 'admin_notices', array( $this, 'activation_notice' ) );
			add_action( 'admin_init', array( $this, 'admin_init' ) );
		}
	}

	/**
	 * Activation: show the "where links go" notice again (each site shows it once, also after network activation).
	 */
	public static function activate() {
		delete_option( self::NOTICE );
	}

	/**
	 * Admin: privacy policy text and the notice dismissal.
	 */
	public function admin_init() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Bible Verse Previews', 'stilling-waves-bible-verse-previews' ),
				'<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text (edit it to suit your site):', 'stilling-waves-bible-verse-previews' ) . '</p>'
				. '<p>' . esc_html__( 'Bible references on this site link to the Stilling Waves Bible at stillingwaves.com. The verse previews shown when you point at or tap a reference come from this website itself; no data is sent to anyone else and no cookies are set for them. If you click a reference you leave this site for stillingwaves.com, whose own privacy policy then applies: https://stillingwaves.com/privacy/', 'stilling-waves-bible-verse-previews' ) . '</p>'
			);
		}
		if ( isset( $_GET['swbvp-dismiss'] ) && current_user_can( 'manage_options' ) && check_admin_referer( 'swbvp_dismiss' ) ) {
			update_option( self::NOTICE, 1, false );
			wp_safe_redirect( remove_query_arg( array( 'swbvp-dismiss', '_wpnonce' ) ) );
			exit;
		}
	}

	/**
	 * One-time notice after activation: where references link to, and how to change it.
	 */
	public function activation_notice() {
		if ( ! current_user_can( 'manage_options' ) || get_option( self::NOTICE ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_' . SWBVP_Settings::PAGE === $screen->id ) {
			update_option( self::NOTICE, 1, false ); // Seen on the settings page itself.
			return;
		}
		$settings = admin_url( 'options-general.php?page=' . SWBVP_Settings::PAGE );
		$dismiss  = wp_nonce_url( add_query_arg( 'swbvp-dismiss', '1' ), 'swbvp_dismiss' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Bible Verse Previews is active.', 'stilling-waves-bible-verse-previews' ) . '</strong> '
			. esc_html__( 'Bible references in your posts and pages now link to the free Stilling Waves Bible (stillingwaves.com/bible/), and show a verse preview that comes from your own site.', 'stilling-waves-bible-verse-previews' ) . '</p><p>'
			. '<a class="button button-primary" href="' . esc_url( $settings ) . '">' . esc_html__( 'Review the settings', 'stilling-waves-bible-verse-previews' ) . '</a> '
			. '<a class="button" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'OK, hide this notice', 'stilling-waves-bible-verse-previews' ) . '</a></p></div>';
	}

	/**
	 * Settings (cached for the request).
	 *
	 * @return array
	 */
	public function settings() {
		if ( null === $this->settings ) {
			$this->settings = SWBVP_Settings::get();
		}
		return $this->settings;
	}

	/**
	 * The site's host name (utm_campaign).
	 *
	 * @return string
	 */
	public static function site_host() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) ? preg_replace( '/^www\./', '', strtolower( $host ) ) : '';
	}

	/**
	 * The chosen translation.
	 *
	 * @return SWBVP_Bible
	 */
	public function bible() {
		$s = $this->settings();
		return SWBVP_Bible::get( $s['translation'] );
	}

	/**
	 * Link builder for the chosen translation.
	 *
	 * @return SWBVP_Links
	 */
	public function links() {
		$s = $this->settings();
		return new SWBVP_Links( $this->bible(), ! empty( $s['utm'] ), self::site_host() );
	}

	/**
	 * Link attributes from the settings (target, rel, screen-reader text).
	 *
	 * @return array See SWBVP_Links::attrs().
	 */
	public function link_attrs() {
		$s = $this->settings();
		return SWBVP_Links::attrs( ! empty( $s['new_tab'] ), ! empty( $s['noreferrer'] ), ! empty( $s['nofollow'] ), __( '(opens in a new tab)', 'stilling-waves-bible-verse-previews' ) );
	}

	/**
	 * Tagger for this request.
	 *
	 * @return SWBVP_Tagger
	 */
	public function tagger() {
		if ( null === $this->tagger ) {
			$s            = $this->settings();
			$parser       = new SWBVP_Parser(
				$this->bible(),
				array(
					'caseless'     => ! empty( $s['caseless'] ),
					'chapter_only' => ! empty( $s['chapter_only'] ),
					'ignore'       => SWBVP_Settings::ignore_list( $s ),
				)
			);
			$this->tagger = new SWBVP_Tagger(
				$parser,
				$this->links(),
				array(
					'skip_groups'  => (array) $s['skip_groups'],
					'new_tab'      => ! empty( $s['new_tab'] ),
					'noreferrer'   => ! empty( $s['noreferrer'] ),
					'nofollow'     => ! empty( $s['nofollow'] ),
					'icon'         => ! empty( $s['icon'] ),
					'newtab_label' => __( '(opens in a new tab)', 'stilling-waves-bible-verse-previews' ),
				)
			);
		}
		return $this->tagger;
	}

	/**
	 * Front-end hooks (after settings and plugins are loaded).
	 */
	public function init() {
		$s = $this->settings();
		add_shortcode( 'swbvp_passage', array( $this, 'shortcode_passage' ) );
		add_shortcode( 'swbvp_noverselink', array( $this, 'shortcode_skip' ) );
		add_shortcode( 'swbvp_skip', array( $this, 'shortcode_skip' ) );
		$this->register_block();
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_footer', array( $this, 'footer' ), 5 );

		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		/**
		 * Filters the priority of the content filter (after shortcodes and blocks have rendered).
		 *
		 * @param int $priority Priority.
		 */
		$prio = (int) apply_filters( 'swbvp_content_priority', 20 );
		if ( ! empty( $s['scope_content'] ) ) {
			add_filter( 'the_content', array( $this, 'filter_content' ), $prio );
		}
		if ( ! empty( $s['scope_excerpt'] ) ) {
			add_filter( 'the_excerpt', array( $this, 'filter_post_text' ), $prio );
		}
		if ( ! empty( $s['scope_widgets'] ) ) {
			add_filter( 'widget_text_content', array( $this, 'filter_text' ), $prio );
			add_filter( 'widget_block_content', array( $this, 'filter_text' ), $prio );
			add_filter( 'widget_custom_html_content', array( $this, 'filter_text' ), $prio );
		}
		if ( ! empty( $s['scope_terms'] ) ) {
			add_filter( 'term_description', array( $this, 'filter_text' ), $prio );
		}
		if ( ! empty( $s['scope_comments'] ) ) {
			add_filter( 'comment_text', array( $this, 'filter_text' ), 30 );
		}
		if ( ! empty( $s['scope_bbpress'] ) && class_exists( 'bbPress' ) ) {
			add_filter( 'bbp_get_topic_content', array( $this, 'filter_text' ), 30 );
			add_filter( 'bbp_get_reply_content', array( $this, 'filter_text' ), 30 );
		}
		if ( ! empty( $s['scope_buddypress'] ) && function_exists( 'buddypress' ) ) {
			add_filter( 'bp_get_activity_content_body', array( $this, 'filter_text' ), 30 );
		}
	}

	/**
	 * Should the current post be processed?
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public function post_allowed( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return true; // Not a post context (e.g. a builder template): allowed.
		}
		$s = $this->settings();
		if ( ! in_array( $post->post_type, (array) $s['post_types'], true ) ) {
			return false;
		}
		if ( in_array( (int) $post->ID, SWBVP_Settings::excluded_ids( $s ), true ) ) {
			return false;
		}
		return ! get_post_meta( $post->ID, self::META, true );
	}

	/**
	 * the_content: tag, and keep ONE cache entry per post (the hash of what it was built from is stored inside it).
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public function filter_content( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		$post = get_post();
		if ( ! $this->post_allowed( $post ) ) {
			return $content;
		}
		$s         = $this->settings();
		$cacheable = ! empty( $s['cache'] ) && $post instanceof WP_Post
			&& ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			// Only the main loop's own rendering is cached, so a post shown in two shapes (teaser and single,
			// builder parts, related-posts widgets) does not rewrite its row on every view.
			&& ( ! function_exists( 'in_the_loop' ) || ( in_the_loop() && is_main_query() ) );
		if ( ! $cacheable ) {
			return $this->process( $content );
		}
		$key  = 'swbvp_p' . (int) $post->ID;
		$hash = md5( $post->post_modified_gmt . '|' . SWBVP_Settings::hash( $s ) . '|' . md5( $content ) );
		$hit  = get_transient( $key );
		if ( is_array( $hit ) && isset( $hit['h'], $hit['out'] ) && $hit['h'] === $hash && is_string( $hit['out'] ) && '' !== $hit['out'] ) {
			$this->note_use( $hit['out'] );
			return $hit['out'];
		}
		$out = $this->process( $content );
		if ( is_string( $out ) && '' !== $out ) {
			set_transient(
				$key,
				array(
					'h'   => $hash,
					'out' => $out,
				),
				WEEK_IN_SECONDS
			);
			return $out;
		}
		return $content;
	}

	/**
	 * Excerpts: same post rules, no persistent cache.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function filter_post_text( $text ) {
		if ( ! $this->post_allowed( get_post() ) ) {
			return $text;
		}
		return $this->filter_text( $text );
	}

	/**
	 * Widgets, terms, comments, forums: tag (object cache only).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function filter_text( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return $text;
		}
		$key = md5( SWBVP_Settings::hash( $this->settings() ) . '|' . $text );
		$hit = wp_cache_get( $key, 'swbvp' );
		if ( is_string( $hit ) && '' !== $hit ) {
			$this->note_use( $hit );
			return $hit;
		}
		$out = $this->process( $text );
		if ( '' !== $out ) {
			wp_cache_set( $key, $out, 'swbvp', HOUR_IN_SECONDS );
		}
		return $out;
	}

	/**
	 * Tag HTML (never returns an empty string for non-empty input).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function process( $html ) {
		$out = $this->tagger()->tag( $html );
		if ( ! is_string( $out ) || ( '' === $out && '' !== $html ) ) {
			return $html;
		}
		$this->note_use( $out );
		return $out;
	}

	/**
	 * Load the assets for output built outside the content filter (readings, widgets).
	 */
	public function mark_used() {
		$this->note_use( 'swbvp-ref' );
	}

	/**
	 * Remember that this page has references (so the script loads).
	 *
	 * @param string $html Output HTML.
	 */
	private function note_use( $html ) {
		if ( false !== strpos( $html, 'swbvp-ref' ) || false !== strpos( $html, 'swbvp-passage' ) ) {
			if ( 'kjv' === $this->bible()->id ) {
				$this->kjv_used = true;
			}
			$this->enqueue();
		}
	}

	/**
	 * Is this an AMP page (plain links only, no script)?
	 *
	 * @return bool
	 */
	private function is_amp() {
		if ( function_exists( 'amp_is_request' ) ) {
			return (bool) amp_is_request();
		}
		return function_exists( 'is_amp_endpoint' ) && did_action( 'parse_query' ) && is_amp_endpoint();
	}

	/**
	 * Register the script and style.
	 */
	public function register_assets() {
		wp_register_style( 'swbvp', SWBVP_URL . 'assets/swbvp.css', array(), SWBVP_VERSION );
		wp_register_script(
			'swbvp',
			SWBVP_URL . 'assets/swbvp.js',
			array(),
			SWBVP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// On a single post or page that the plugin handles, the stylesheet goes in the head, so the first paint
		// already has the link style (the content filter runs after wp_head).
		$s = $this->settings();
		if ( ! empty( $s['scope_content'] ) && function_exists( 'is_singular' ) && is_singular() && $this->post_allowed( get_queried_object() ) ) {
			$this->enqueue_style();
		}
	}

	/**
	 * Inline CSS from the settings (colours, size, link style).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function inline_css( array $s ) {
		$css = array();
		foreach ( array( 'color_link', 'color_text', 'color_bg' ) as $k ) {
			$c       = isset( $s[ $k ] ) && is_string( $s[ $k ] ) ? sanitize_hex_color( $s[ $k ] ) : '';
			$s[ $k ] = $c ? $c : '';
		}
		$s['font_size'] = isset( $s['font_size'] ) ? absint( $s['font_size'] ) : 0;
		if ( 'dotted' === $s['link_style'] ) {
			$css[] = 'a.swbvp-ref{text-decoration-line:underline;text-decoration-style:dotted;text-decoration-thickness:1px;text-underline-offset:.18em}';
		}
		if ( $s['color_link'] ) {
			$css[] = 'a.swbvp-ref{color:' . $s['color_link'] . '}';
		}
		$vars = '';
		if ( $s['color_text'] ) {
			$vars .= '--swbvp-fg:' . $s['color_text'] . ';';
		}
		if ( $s['color_bg'] ) {
			$vars .= '--swbvp-bg:' . $s['color_bg'] . ';';
		}
		$mix = '';
		if ( $s['color_text'] || $s['color_bg'] ) {
			// Custom colours: derive the muted text, the rules and the link colour from them, so contrast holds
			// (plain fallbacks first, for browsers without color-mix()).
			$vars .= '--swbvp-muted:var(--swbvp-fg);--swbvp-line:rgba(128,128,128,.35);--swbvp-accent:var(--swbvp-fg);';
			$mix   = '--swbvp-muted:color-mix(in srgb,var(--swbvp-fg) 78%,var(--swbvp-bg));--swbvp-line:color-mix(in srgb,var(--swbvp-fg) 18%,transparent);';
		}
		if ( $s['font_size'] ) {
			$vars .= '--swbvp-size:' . round( (int) $s['font_size'] / 16, 4 ) . 'rem;';
		}
		if ( $vars ) {
			$css[] = '.swbvp-tip.swbvp-tip.swbvp-tip{' . $vars . '}';
		}
		if ( $mix ) {
			$css[] = '@supports (color:color-mix(in srgb,red,blue)){.swbvp-tip.swbvp-tip.swbvp-tip{' . $mix . '}}';
		}
		return implode( '', $css );
	}

	/**
	 * Enqueue the stylesheet (with the settings' inline CSS) once.
	 */
	private function enqueue_style() {
		if ( ! wp_style_is( 'swbvp', 'registered' ) ) {
			wp_register_style( 'swbvp', SWBVP_URL . 'assets/swbvp.css', array(), SWBVP_VERSION );
		}
		if ( wp_style_is( 'swbvp', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'swbvp' );
		$css = self::inline_css( $this->settings() );
		if ( $css ) {
			wp_add_inline_style( 'swbvp', $css );
		}
	}

	/**
	 * Enqueue assets once a reference has been found.
	 */
	private function enqueue() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! wp_style_is( 'swbvp', 'registered' ) ) {
			$this->register_assets();
		}
		$this->enqueue_style();
		if ( wp_script_is( 'swbvp', 'enqueued' ) ) {
			return;
		}
		$s = $this->settings();
		if ( empty( $s['preview'] ) || $this->is_amp() ) {
			return;
		}
		$bible = $this->bible();
		$a     = $this->link_attrs();
		$cfg   = array(
			'rest'   => esc_url_raw( rest_url( 'swbvp/v1/passage' ) ),
			'tr'     => $bible->id,
			'style'  => $s['tip_style'],
			'newTab' => ! empty( $s['new_tab'] ),
			'rel'    => $a['rel'],
			'notice' => ( 'kjv' === $bible->id && 'preview' === $s['kjv_notice'] ) ? self::kjv_notice_short() : '',
			'l'      => array(
				'read'    => __( 'Read in the Stilling Waves Bible', 'stilling-waves-bible-verse-previews' ),
				'more'    => __( 'Read more in the Stilling Waves Bible', 'stilling-waves-bible-verse-previews' ),
				'close'   => __( 'Close preview', 'stilling-waves-bible-verse-previews' ),
				'loading' => __( 'Loading…', 'stilling-waves-bible-verse-previews' ),
				'error'   => __( 'The preview could not be loaded. The link still opens the passage.', 'stilling-waves-bible-verse-previews' ),
				'empty'   => __( 'There is no text at this verse number in this translation.', 'stilling-waves-bible-verse-previews' ),
				'newTab'  => __( '(opens in a new tab)', 'stilling-waves-bible-verse-previews' ),
				'preview' => __( 'Verse preview', 'stilling-waves-bible-verse-previews' ),
				'verses'  => __( 'Verses (scrollable)', 'stilling-waves-bible-verse-previews' ),
			),
		);
		wp_enqueue_script( 'swbvp' );
		wp_add_inline_script( 'swbvp', 'window.swbvpConfig=' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/**
	 * Footer: the KJV acknowledgement when the owner chose to place it there.
	 */
	public function footer() {
		$s = $this->settings();
		if ( $this->kjv_used && 'kjv' === $this->bible()->id && 'footer' === $s['kjv_notice'] ) {
			echo '<p class="swbvp-kjv-notice">' . esc_html( self::kjv_notice_text() ) . '</p>';
		}
	}

	/**
	 * REST route for previews: GET /wp-json/swbvp/v1/passage?r=JOH.3.16-3.18[&t=web][&n=4]
	 */
	public function rest() {
		register_rest_route(
			'swbvp/v1',
			'/passage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_passage' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'r' => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => function ( $v ) {
							return is_string( $v ) && strlen( $v ) <= 20 && (bool) preg_match( '/^[1-3A-Z]{3}\.\d{1,3}(?:\.\d{1,3})?(?:-\d{1,3}(?:\.\d{1,3})?)?$/', $v );
						},
					),
					't' => array(
						'required' => false,
						'type'     => 'string',
						'enum'     => SWBVP_Bible::available(),
					),
					'n' => array(
						'required' => false,
						'type'     => 'integer',
						'minimum'  => 1,
						'maximum'  => self::MAX_VERSES,
					),
				),
			)
		);
	}

	/**
	 * The preview payload.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_passage( $req ) {
		$s   = $this->settings();
		$tr  = $req->get_param( 't' );
		$tr  = is_string( $tr ) && '' !== $tr ? $tr : $s['translation'];
		$n   = (int) $req->get_param( 'n' );
		$out = $this->passage_data( (string) $req->get_param( 'r' ), $tr, $n );
		if ( null === $out ) {
			return new WP_Error( 'swbvp_not_found', __( 'No such passage.', 'stilling-waves-bible-verse-previews' ), array( 'status' => 404 ) );
		}
		$res = new WP_REST_Response( $out, 200 );
		$res->header( 'Cache-Control', 'public, max-age=86400' );
		$res->header( 'X-Robots-Tag', 'noindex' );
		return $res;
	}

	/**
	 * Preview data for a key (object-cached when a persistent object cache is present).
	 *
	 * @param string $key Reference key.
	 * @param string $tr  Translation id.
	 * @param int    $n   Verses wanted (0 = the default, 6).
	 * @return array|null
	 */
	public function passage_data( $key, $tr, $n = 0 ) {
		$s     = $this->settings();
		$bible = SWBVP_Bible::get( $tr );
		/**
		 * Filters how many verses a preview shows before "Read more".
		 *
		 * @param int $max Verses.
		 */
		$max = max( 1, (int) apply_filters( 'swbvp_preview_verses', self::MAX_VERSES ) );
		if ( $n > 0 ) {
			$max = min( $max, $n );
		}
		$ck  = 'p|' . $bible->id . '|' . $key . '|' . $max . '|' . SWBVP_Settings::hash( $s );
		$hit = wp_cache_get( $ck, 'swbvp' );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$ref = SWBVP_Links::from_key( $key, $bible );
		if ( null === $ref ) {
			return null;
		}
		$links = new SWBVP_Links( $bible, ! empty( $s['utm'] ), self::site_host() );
		$p     = $bible->passage( $ref, $max );
		$vs    = array();
		foreach ( $p['verses'] as $row ) {
			$vs[] = array(
				'c' => $row[0],
				'v' => $row[1],
				't' => $row[2],
			);
		}
		$out = array(
			'ref'    => $links->label( $ref ),
			'tr'     => $bible->meta( 'abbr' ),
			'url'    => $links->url( $ref ),
			'verses' => $vs,
			'more'   => $p['more'],
		);
		wp_cache_set( $ck, $out, 'swbvp', DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * [swbvp_noverselink]...[/swbvp_noverselink]: leave the enclosed text untouched.
	 * The markers stay in the page (they keep a second pass from linking it; see fixes_r1_applied.md B11).
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Enclosed content.
	 * @return string
	 */
	public function shortcode_skip( $atts, $content = null ) {
		return '<!--swbvp:off-->' . wp_kses_post( do_shortcode( (string) $content ) ) . '<!--swbvp:on-->';
	}

	/**
	 * [swbvp_passage ref="John 3:16-18"]: the full passage, with its reference and a link to read it in context.
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Unused.
	 * @param string       $tag     Shortcode name used.
	 * @param string       $wrapper Extra attributes for the <figure> (the block's wrapper attributes).
	 * @return string
	 */
	public function shortcode_passage( $atts, $content = null, $tag = 'swbvp_passage', $wrapper = '' ) {
		$atts  = shortcode_atts(
			array(
				'ref' => '',
			),
			$atts,
			is_string( $tag ) && '' !== $tag ? $tag : 'swbvp_passage'
		);
		$bible = $this->bible();
		$ref   = SWBVP_Parser::parse_one( is_scalar( $atts['ref'] ) ? (string) $atts['ref'] : '', $bible );
		if ( null === $ref ) {
			return '';
		}
		/**
		 * Filters the maximum number of verses [swbvp_passage] prints.
		 *
		 * @param int $max Verses.
		 */
		$max   = max( 1, (int) apply_filters( 'swbvp_passage_max_verses', 60 ) );
		$p     = $bible->passage( $ref, $max );
		$links = $this->links();
		$url   = $links->url( $ref );
		$s     = $this->settings();
		$a     = $this->link_attrs();
		$label = $links->label( $ref );
		$attrs = '' !== $wrapper ? ' ' . trim( $wrapper ) : ' class="swbvp-passage"';
		if ( false === strpos( $attrs, 'swbvp-passage' ) ) {
			$attrs = preg_replace( '/class="/', 'class="swbvp-passage ', $attrs, 1 );
		}
		$html  = '<figure' . $attrs . '><blockquote class="swbvp-passage__text wp-block-quote" cite="' . esc_url( $url ) . '"><p>';
		$lastc = 0;
		foreach ( $p['verses'] as $i => $row ) {
			$num   = ( $row[0] !== $lastc && $i > 0 ) ? $row[0] . ':' . $row[1] : (string) $row[1];
			$lastc = $row[0];
			$html .= ( $i > 0 ? ' ' : '' ) . '<sup class="swbvp-vn">' . esc_html( $num ) . '</sup>' . esc_html( $row[2] );
		}
		if ( $p['more'] ) {
			$html .= ' …';
		}
		$html .= '</p></blockquote><figcaption class="swbvp-passage__ref"><cite>' . esc_html( $label . ' (' . $bible->meta( 'abbr' ) . ')' ) . '</cite> · '
			. '<a href="' . esc_url( $url ) . '"' . $a['attrs'] . '>' . esc_html__( 'Read in context', 'stilling-waves-bible-verse-previews' )
			. '<span class="swbvp-sr"> ' . esc_html( '(' . $label . ')' ) . '</span>' . $a['sr'] . '</a>';
		if ( 'kjv' === $bible->id && 'preview' === $s['kjv_notice'] ) {
			$html .= '<br><small class="swbvp-passage__notice">' . esc_html( self::kjv_notice_text() ) . '</small>';
		}
		$html .= '</figcaption></figure>';
		$this->note_use( $html );
		return wp_kses_post( $html );
	}

	/**
	 * The "Bible passage" block (server-rendered; no build step).
	 */
	private function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			SWBVP_DIR . 'blocks/bible-passage',
			array(
				'render_callback' => array( $this, 'render_passage_block' ),
			)
		);
	}

	/**
	 * Render the passage block with its wrapper attributes (align, class name, anchor).
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	public function render_passage_block( $attrs ) {
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'swbvp-passage' ) ) : '';
		return $this->shortcode_passage( array( 'ref' => isset( $attrs['ref'] ) ? (string) $attrs['ref'] : '' ), null, 'swbvp_passage', $wrapper );
	}

	/**
	 * Per-post "do not link" box.
	 */
	public function meta_box() {
		$s = $this->settings();
		foreach ( (array) $s['post_types'] as $pt ) {
			add_meta_box( 'swbvp-box', __( 'Bible Verse Previews', 'stilling-waves-bible-verse-previews' ), array( $this, 'meta_box_html' ), $pt, 'side', 'low' );
		}
	}

	/**
	 * Meta box HTML.
	 *
	 * @param WP_Post $post Post.
	 */
	public function meta_box_html( $post ) {
		wp_nonce_field( 'swbvp_meta', 'swbvp_meta_nonce' );
		printf(
			'<label><input type="checkbox" name="swbvp_disable" value="1" %1$s> %2$s</label>',
			checked( (bool) get_post_meta( $post->ID, self::META, true ), true, false ),
			esc_html__( 'Do not link Bible references on this page', 'stilling-waves-bible-verse-previews' )
		);
	}

	/**
	 * Save the meta box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['swbvp_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['swbvp_meta_nonce'] ) ), 'swbvp_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['swbvp_disable'] ) ) {
			update_post_meta( $post_id, self::META, 1 );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}
}
