<?php
/**
 * Settings: defaults, sanitising and the Settings > Bible Verse Previews page.
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One option array per site (multisite: each site keeps its own).
 */
class SWBVP_Settings {

	const OPTION = 'swbvp_settings';
	const PAGE   = 'bible-verse-previews';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'translation'      => 'web',
			'kjv_notice'       => 'preview', // preview = in previews and passages; footer = site footer; off.
			'post_types'       => array( 'post', 'page' ),
			'scope_content'    => 1,
			'scope_excerpt'    => 1,
			'scope_widgets'    => 1,
			'scope_terms'      => 0,
			'scope_comments'   => 0,
			'scope_bbpress'    => 0,
			'scope_buddypress' => 0,
			'skip_groups'      => array( 'headings' ),
			'chapter_only'     => 1,
			'caseless'         => 0,
			'exclude_ids'      => '',
			'ignore'           => '',
			'new_tab'          => 0,
			'noreferrer'       => 0,
			'nofollow'         => 1,
			'icon'             => 0,
			'link_style'       => 'dotted',
			'preview'          => 1,
			'tip_style'        => 'auto',
			'color_link'       => '',
			'color_text'       => '',
			'color_bg'         => '',
			'font_size'        => 0,
			'utm'              => 0,
			'cache'            => 1,
			'cache_gen'        => 1,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Hash of everything that changes the output: settings, version, language and site address (cache keys).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	public static function hash( array $s ) {
		static $env = null; // Locale and host do not change within a request.
		if ( null === $env ) {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : '' );
			$env    = SWBVP_VERSION . '|' . $locale . '|' . SWBVP_Plugin::site_host() . '|';
		}
		return md5( $env . wp_json_encode( $s ) );
	}

	/**
	 * Post IDs that are never processed.
	 *
	 * @param array $s Settings.
	 * @return int[]
	 */
	public static function excluded_ids( array $s ) {
		return array_values( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) $s['exclude_ids'] ) ) ) );
	}

	/**
	 * Ignore-list phrases.
	 *
	 * @param array $s Settings.
	 * @return string[]
	 */
	public static function ignore_list( array $s ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $s['ignore'] ) ) ) );
	}

	/**
	 * A string field from the form, or '' when it is missing or not a string.
	 *
	 * @param array  $in  Input.
	 * @param string $key Key.
	 * @return string
	 */
	private static function str( array $in, $key ) {
		return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '';
	}

	/**
	 * Relative luminance of a hex colour (WCAG).
	 *
	 * @param string $hex #rgb or #rrggbb.
	 * @return float
	 */
	private static function luminance( $hex ) {
		$h = ltrim( $hex, '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$out = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$c     = hexdec( substr( $h, $i, 2 ) ) / 255;
			$out[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $out[0] + 0.7152 * $out[1] + 0.0722 * $out[2];
	}

	/**
	 * WCAG contrast ratio of two hex colours.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$l1 = self::luminance( $a );
		$l2 = self::luminance( $b );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/**
	 * Sanitise the submitted form.
	 *
	 * @param mixed $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$old = self::get();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		$tr                 = self::str( $in, 'translation' );
		$out['translation'] = in_array( $tr, SWBVP_Bible::available(), true ) ? $tr : 'web';
		$kn                 = self::str( $in, 'kjv_notice' );
		$out['kjv_notice']  = in_array( $kn, array( 'preview', 'footer', 'off' ), true ) ? $kn : 'preview';

		$types             = get_post_types( array( 'public' => true ) );
		$out['post_types'] = array();
		if ( isset( $in['post_types'] ) && is_array( $in['post_types'] ) ) {
			foreach ( $in['post_types'] as $t ) {
				if ( ! is_string( $t ) ) {
					continue;
				}
				$t = sanitize_key( $t );
				if ( isset( $types[ $t ] ) ) {
					$out['post_types'][] = $t;
				}
			}
		}

		foreach ( array( 'scope_content', 'scope_excerpt', 'scope_widgets', 'scope_terms', 'scope_comments', 'scope_bbpress', 'scope_buddypress', 'chapter_only', 'caseless', 'new_tab', 'noreferrer', 'nofollow', 'icon', 'preview', 'utm', 'cache' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}

		$out['skip_groups'] = array();
		if ( isset( $in['skip_groups'] ) && is_array( $in['skip_groups'] ) ) {
			foreach ( $in['skip_groups'] as $g ) {
				if ( is_string( $g ) && isset( SWBVP_Tagger::SKIP_GROUPS[ $g ] ) ) {
					$out['skip_groups'][] = $g;
				}
			}
		}

		$out['exclude_ids'] = implode( ', ', self::excluded_ids( array( 'exclude_ids' => sanitize_text_field( self::str( $in, 'exclude_ids' ) ) ) ) );
		$out['ignore']      = implode( "\n", array_slice( self::ignore_list( array( 'ignore' => sanitize_textarea_field( self::str( $in, 'ignore' ) ) ) ), 0, 200 ) );

		$ls                = self::str( $in, 'link_style' );
		$out['link_style'] = in_array( $ls, array( 'dotted', 'theme' ), true ) ? $ls : $d['link_style'];
		$ts                = self::str( $in, 'tip_style' );
		$out['tip_style']  = in_array( $ts, array( 'auto', 'light', 'dark', 'theme' ), true ) ? $ts : $d['tip_style'];
		foreach ( array( 'color_link', 'color_text', 'color_bg' ) as $k ) {
			$c         = sanitize_hex_color( trim( self::str( $in, $k ) ) );
			$out[ $k ] = $c ? $c : '';
		}
		$fs               = absint( self::str( $in, 'font_size' ) );
		$out['font_size'] = ( $fs >= 12 && $fs <= 24 ) ? $fs : 0;

		// Warn (but keep) colours that are hard to read. Missing values are compared with the light preview defaults.
		if ( function_exists( 'add_settings_error' ) && ( $out['color_text'] || $out['color_bg'] ) ) {
			$fg = $out['color_text'] ? $out['color_text'] : '#2a2622';
			$bg = $out['color_bg'] ? $out['color_bg'] : '#fffdf9';
			$cr = self::contrast( $fg, $bg );
			if ( $cr < 4.5 ) {
				/* translators: %s: contrast ratio such as 2.8:1 */
				add_settings_error( self::OPTION, 'swbvp-contrast', sprintf( __( 'The preview text and background colours are hard to read (contrast %s; at least 4.5:1 is recommended). Choose a darker text or a lighter background.', 'stilling-waves-bible-verse-previews' ), number_format( $cr, 1 ) . ':1' ), 'warning' );
			}
		}

		// Every save starts a fresh cache.
		$out['cache_gen'] = (int) $old['cache_gen'] + 1;
		return $out;
	}

	/**
	 * Register the setting and the page.
	 */
	public static function admin_hooks() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SWBVP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'swbvp',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Add the page under Settings.
	 */
	public static function menu() {
		add_options_page(
			__( 'Bible Verse Previews', 'stilling-waves-bible-verse-previews' ),
			__( 'Bible Verse Previews', 'stilling-waves-bible-verse-previews' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Colour pickers and the small settings style, on this page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".swbvp-color").each(function(){var l=$.trim($("label[for=\'"+this.id+"\']").text());$(this).wpColorPicker();$(this).closest(".wp-picker-container").find(".wp-color-result").attr("aria-label",l);});var tr=$("#swbvp-tr"),row=$("#swbvp-kjv-row");function kj(){row.toggle(tr.val()==="kjv");}if(tr.length&&row.length){kj();tr.on("change",kj);}});' );
		wp_register_style( 'swbvp-admin', false, array(), SWBVP_VERSION );
		wp_enqueue_style( 'swbvp-admin' );
		wp_add_inline_style( 'swbvp-admin', '.swbvp-howto{background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:4px 16px;margin:16px 0;max-width:62em}.swbvp-howto code{font-size:13px}.swbvp-settings fieldset label{display:inline-block;margin:2px 0}.swbvp-settings .swbvp-row{margin:0 0 10px}.swbvp-settings h2{margin-top:28px;padding-top:12px;border-top:1px solid #dcdcde}.swbvp-settings fieldset .description,.swbvp-settings .swbvp-row .description{display:block;margin:0 0 8px 24px;font-size:13px;color:#50575e}.swbvp-settings fieldset label+.description{margin-top:-2px}' );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'stilling-waves-bible-verse-previews' ) . '</a>' );
		return $links;
	}

	/**
	 * A checkbox inside a fieldset.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param array  $s     Settings.
	 * @param string $help  Help text (tied with aria-describedby).
	 */
	private static function checkbox( $key, $label, $s, $help = '' ) {
		$id = 'swbvp-' . str_replace( '_', '-', $key );
		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s[%3$s]" value="1" %4$s%5$s> %6$s</label>%7$s',
			esc_attr( $id ),
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			checked( ! empty( $s[ $key ] ), true, false ),
			$help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '',
			esc_html( $label ),
			$help ? '<span class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</span>' : '<br>'
		);
	}

	/**
	 * Open a table row with a fieldset and a legend (the row heading doubles as the visible legend text).
	 *
	 * @param string $title Group name.
	 */
	private static function group_open( $title, $id = '' ) {
		echo '<tr' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><th scope="row">' . esc_html( $title ) . '</th><td><fieldset><legend class="screen-reader-text"><span>' . esc_html( $title ) . '</span></legend>';
	}

	/**
	 * Close a fieldset row.
	 */
	private static function group_close() {
		echo '</fieldset></td></tr>';
	}

	/**
	 * Render the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = self::get();
		$o      = self::OPTION;
		$bible  = SWBVP_Bible::get( $s['translation'] );
		$links  = new SWBVP_Links( $bible, ! empty( $s['utm'] ), SWBVP_Plugin::site_host() );
		$sample = $links->url(
			array(
				'b'  => 'JOH',
				'c'  => 3,
				'v'  => 16,
				'c2' => 3,
				'v2' => 16,
			)
		);
		?>
		<div class="wrap swbvp-settings">
			<h1><?php esc_html_e( 'Bible Verse Previews', 'stilling-waves-bible-verse-previews' ); ?></h1>
			<div class="notice notice-info inline">
				<p><strong><?php esc_html_e( 'Where the links go:', 'stilling-waves-bible-verse-previews' ); ?></strong>
				<?php esc_html_e( 'Bible references on your site link to the free Stilling Waves Bible at stillingwaves.com/bible/, run by Stilling Waves Press, who publish this plugin. That is what this plugin is for.', 'stilling-waves-bible-verse-previews' ); ?></p>
				<p><?php esc_html_e( 'The verse previews come from your own site (the Bible text is part of the plugin). Nothing is sent to stillingwaves.com or anywhere else unless a visitor clicks a link. No outside scripts, no cookies, no tracking.', 'stilling-waves-bible-verse-previews' ); ?></p>
				<p><?php esc_html_e( 'For example, John 3:16 links to:', 'stilling-waves-bible-verse-previews' ); ?> <code><?php echo esc_html( $sample ); ?></code></p>
			</div>

			<div class="swbvp-howto">
				<h2 style="margin-top:12px;border:0;padding:0"><?php esc_html_e( 'How to use it', 'stilling-waves-bible-verse-previews' ); ?></h2>
				<ul style="list-style:disc;padding-left:20px">
					<li><?php esc_html_e( 'Nothing to do for links: references in your posts and pages are linked as they are shown. Your posts are never changed.', 'stilling-waves-bible-verse-previews' ); ?></li>
					<li><?php esc_html_e( 'Today\'s readings: in the editor, add the "Today\'s Bible Readings" block, or type', 'stilling-waves-bible-verse-previews' ); ?> <code>[swbvp_readings]</code>. <?php esc_html_e( 'For a sidebar, use the "Today\'s Bible readings" widget.', 'stilling-waves-bible-verse-previews' ); ?></li>
					<li><?php esc_html_e( 'Print a whole passage: add the "Bible Passage" block, or type', 'stilling-waves-bible-verse-previews' ); ?> <code>[swbvp_passage ref="Psalm 23"]</code>.</li>
					<li><?php esc_html_e( 'Leave one passage alone: wrap it in', 'stilling-waves-bible-verse-previews' ); ?> <code>[swbvp_noverselink]…[/swbvp_noverselink]</code>. <?php esc_html_e( 'Leave a whole page alone: tick "Do not link Bible references" in its editor sidebar.', 'stilling-waves-bible-verse-previews' ); ?></li>
				</ul>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'swbvp' ); ?>

				<h2><?php esc_html_e( 'Bible and previews', 'stilling-waves-bible-verse-previews' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php if ( count( SWBVP_Bible::available() ) > 1 ) : ?><label for="swbvp-tr"><?php esc_html_e( 'Translation', 'stilling-waves-bible-verse-previews' ); ?></label><?php else : ?><?php esc_html_e( 'Translation', 'stilling-waves-bible-verse-previews' ); ?><?php endif; ?></th>
						<td>
							<?php $swbvp_trs = SWBVP_Bible::available(); ?>
							<?php if ( count( $swbvp_trs ) > 1 ) : ?>
							<select id="swbvp-tr" name="<?php echo esc_attr( $o ); ?>[translation]" aria-describedby="swbvp-tr-help">
								<?php foreach ( $swbvp_trs as $id ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['translation'], $id ); ?>><?php echo esc_html( SWBVP_Bible::get( $id )->meta( 'name' ) . ' (' . SWBVP_Bible::get( $id )->meta( 'abbr' ) . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php else : /* One translation shipped (1.0: the WEB): show it, no one-option dropdown. */ ?>
							<strong id="swbvp-tr"><?php echo esc_html( SWBVP_Bible::get( $swbvp_trs ? $swbvp_trs[0] : 'web' )->meta( 'name' ) . ' (' . SWBVP_Bible::get( $swbvp_trs ? $swbvp_trs[0] : 'web' )->meta( 'abbr' ) . ')' ); ?></strong>
							<?php endif; ?>
							<p class="description" id="swbvp-tr-help"><?php esc_html_e( 'Previews, passages, readings and the links all use this translation. The World English Bible is a modern English translation, free to use everywhere.', 'stilling-waves-bible-verse-previews' ); ?></p>
						</td>
					</tr>
					<?php
					if ( in_array( 'kjv', SWBVP_Bible::available(), true ) ) {
						self::group_open( __( 'KJV acknowledgement (KJV only)', 'stilling-waves-bible-verse-previews' ), 'swbvp-kjv-row' );
						$kn = array(
							'preview' => __( 'Under previews, passages and readings (recommended)', 'stilling-waves-bible-verse-previews' ),
							'footer'  => __( 'Once, in the site footer', 'stilling-waves-bible-verse-previews' ),
							'off'     => __( 'Do not show', 'stilling-waves-bible-verse-previews' ),
						);
						foreach ( $kn as $val => $label ) {
							printf( '<label><input type="radio" name="%1$s[kjv_notice]" value="%2$s" %3$s aria-describedby="swbvp-kjv-help"> %4$s</label><br>', esc_attr( $o ), esc_attr( $val ), checked( $s['kjv_notice'], $val, false ), esc_html( $label ) );
						}
						echo '<p class="description" id="swbvp-kjv-help">' . esc_html__( 'Only used with the King James Version. The KJV is free to use outside the United Kingdom. In the UK its rights belong to the Crown: Cambridge University Press allows up to 500 verses for liturgical and non-commercial educational use (not a whole book, under 25 per cent of the page) with this acknowledgement, so UK sites should keep it. UK sites that go beyond this, for example commercial sites or pages that are mostly Scripture, must obtain permission from Cambridge University Press (permissions@cambridge.org) or use the World English Bible.', 'stilling-waves-bible-verse-previews' ) . '</p>';
						self::group_close();
					}

					self::group_open( __( 'Previews', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'preview', __( 'Show a verse preview when a visitor points at, tabs to or taps a reference', 'stilling-waves-bible-verse-previews' ), $s );
					?>
					<p class="swbvp-row">
						<label for="swbvp-ts"><?php esc_html_e( 'Preview style', 'stilling-waves-bible-verse-previews' ); ?></label>
						<select id="swbvp-ts" name="<?php echo esc_attr( $o ); ?>[tip_style]" aria-describedby="swbvp-ts-help">
							<option value="auto" <?php selected( $s['tip_style'], 'auto' ); ?>><?php esc_html_e( 'Match my site (light or dark)', 'stilling-waves-bible-verse-previews' ); ?></option>
							<option value="light" <?php selected( $s['tip_style'], 'light' ); ?>><?php esc_html_e( 'Always light', 'stilling-waves-bible-verse-previews' ); ?></option>
							<option value="dark" <?php selected( $s['tip_style'], 'dark' ); ?>><?php esc_html_e( 'Always dark', 'stilling-waves-bible-verse-previews' ); ?></option>
							<option value="theme" <?php selected( $s['tip_style'], 'theme' ); ?>><?php esc_html_e( 'Use my theme\'s fonts and colours', 'stilling-waves-bible-verse-previews' ); ?></option>
						</select>
					</p>
					<p class="description" id="swbvp-ts-help"><?php esc_html_e( '"Use my theme\'s fonts and colours" can look plain in themes that have no accent colour; links are still underlined.', 'stilling-waves-bible-verse-previews' ); ?></p>
					<p class="swbvp-row">
						<label for="swbvp-color-text"><?php esc_html_e( 'Preview text colour', 'stilling-waves-bible-verse-previews' ); ?></label><br>
						<input type="text" class="swbvp-color" id="swbvp-color-text" name="<?php echo esc_attr( $o ); ?>[color_text]" value="<?php echo esc_attr( $s['color_text'] ); ?>" aria-describedby="swbvp-colors-help">
					</p>
					<p class="swbvp-row">
						<label for="swbvp-color-bg"><?php esc_html_e( 'Preview background colour', 'stilling-waves-bible-verse-previews' ); ?></label><br>
						<input type="text" class="swbvp-color" id="swbvp-color-bg" name="<?php echo esc_attr( $o ); ?>[color_bg]" value="<?php echo esc_attr( $s['color_bg'] ); ?>" aria-describedby="swbvp-colors-help">
					</p>
					<p class="description" id="swbvp-colors-help"><?php esc_html_e( 'Leave both empty to use the colours chosen above. If you set them, the plugin works out the other preview colours from them and warns you if the text would be hard to read.', 'stilling-waves-bible-verse-previews' ); ?></p>
					<p class="swbvp-row">
						<label for="swbvp-fs"><?php esc_html_e( 'Preview text size (px)', 'stilling-waves-bible-verse-previews' ); ?></label>
						<input type="number" id="swbvp-fs" min="12" max="24" name="<?php echo esc_attr( $o ); ?>[font_size]" value="<?php echo $s['font_size'] ? esc_attr( $s['font_size'] ) : ''; ?>" style="width:5em" aria-describedby="swbvp-fs-help">
						<span class="description" id="swbvp-fs-help"><?php esc_html_e( 'Leave empty for the visitor\'s normal text size (usually 16 px).', 'stilling-waves-bible-verse-previews' ); ?></span>
					</p>
					<?php self::group_close(); ?>
				</table>

				<h2><?php esc_html_e( 'How links look', 'stilling-waves-bible-verse-previews' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="swbvp-ls"><?php esc_html_e( 'Link style', 'stilling-waves-bible-verse-previews' ); ?></label></th>
						<td>
							<select id="swbvp-ls" name="<?php echo esc_attr( $o ); ?>[link_style]">
								<option value="dotted" <?php selected( $s['link_style'], 'dotted' ); ?>><?php esc_html_e( 'Dotted underline', 'stilling-waves-bible-verse-previews' ); ?></option>
								<option value="theme" <?php selected( $s['link_style'], 'theme' ); ?>><?php esc_html_e( 'Same as other links in my theme', 'stilling-waves-bible-verse-previews' ); ?></option>
							</select>
							<p class="swbvp-row">
								<label for="swbvp-color-link"><?php esc_html_e( 'Link colour (leave empty for your theme\'s link colour)', 'stilling-waves-bible-verse-previews' ); ?></label><br>
								<input type="text" class="swbvp-color" id="swbvp-color-link" name="<?php echo esc_attr( $o ); ?>[color_link]" value="<?php echo esc_attr( $s['color_link'] ); ?>">
							</p>
						</td>
					</tr>
					<?php
					self::group_open( __( 'Opening links', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'new_tab', __( 'Open links in a new tab', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'icon', __( 'Show a small book icon after each reference', 'stilling-waves-bible-verse-previews' ), $s );
					self::group_close();
					?>
				</table>

				<h2><?php esc_html_e( 'Where to add links (advanced)', 'stilling-waves-bible-verse-previews' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::group_open( __( 'Content types', 'stilling-waves-bible-verse-previews' ) );
					foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
						if ( 'attachment' === $pt->name ) {
							continue;
						}
						printf( '<label><input type="checkbox" name="%1$s[post_types][]" value="%2$s" %3$s> %4$s</label><br>', esc_attr( $o ), esc_attr( $pt->name ), checked( in_array( $pt->name, (array) $s['post_types'], true ), true, false ), esc_html( $pt->labels->name ) );
					}
					self::group_close();

					self::group_open( __( 'Where to look', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'scope_content', __( 'Post and page content', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'scope_excerpt', __( 'Excerpts', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'scope_widgets', __( 'Text and block widgets', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'scope_terms', __( 'Category and tag descriptions', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'scope_comments', __( 'Comments', 'stilling-waves-bible-verse-previews' ), $s, __( 'Off by default, because visitors write comments.', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'scope_bbpress', __( 'bbPress topics and replies (if bbPress is active)', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'scope_buddypress', __( 'BuddyPress activity (if BuddyPress is active)', 'stilling-waves-bible-verse-previews' ), $s );
					self::group_close();

					self::group_open( __( 'Do not link inside', 'stilling-waves-bible-verse-previews' ) );
					$groups = array(
						'headings'   => __( 'Headings', 'stilling-waves-bible-verse-previews' ),
						'blockquote' => __( 'Quotes', 'stilling-waves-bible-verse-previews' ),
						'strong'     => __( 'Bold text', 'stilling-waves-bible-verse-previews' ),
						'em'         => __( 'Italic text', 'stilling-waves-bible-verse-previews' ),
						'li'         => __( 'Lists', 'stilling-waves-bible-verse-previews' ),
						'cells'      => __( 'Tables', 'stilling-waves-bible-verse-previews' ),
						'cite'       => __( 'Citations', 'stilling-waves-bible-verse-previews' ),
						'figcaption' => __( 'Image captions', 'stilling-waves-bible-verse-previews' ),
					);
					foreach ( $groups as $g => $label ) {
						printf( '<label><input type="checkbox" name="%1$s[skip_groups][]" value="%2$s" %3$s aria-describedby="swbvp-skip-help"> %4$s</label><br>', esc_attr( $o ), esc_attr( $g ), checked( in_array( $g, (array) $s['skip_groups'], true ), true, false ), esc_html( $label ) );
					}
					echo '<p class="description" id="swbvp-skip-help">' . esc_html__( 'Existing links, buttons, code and forms are always left alone. To leave one passage alone, wrap it in [swbvp_noverselink]...[/swbvp_noverselink] or give it the CSS class no-verse-link.', 'stilling-waves-bible-verse-previews' ) . '</p>';
					self::group_close();

					self::group_open( __( 'Recognising references', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'chapter_only', __( 'Link whole chapters too (Psalm 23, Gen. 1)', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'caseless', __( 'Accept any capital letters (jn 3:16, JOHN 3:16)', 'stilling-waves-bible-verse-previews' ), $s, __( 'May link a few ordinary words.', 'stilling-waves-bible-verse-previews' ) );
					self::group_close();
					?>
					<tr>
						<th scope="row"><label for="swbvp-ignore"><?php esc_html_e( 'Never link these phrases', 'stilling-waves-bible-verse-previews' ); ?></label></th>
						<td>
							<textarea id="swbvp-ignore" name="<?php echo esc_attr( $o ); ?>[ignore]" rows="4" cols="50" class="large-text code" aria-describedby="swbvp-ignore-help"><?php echo esc_textarea( $s['ignore'] ); ?></textarea>
							<p class="description" id="swbvp-ignore-help"><?php esc_html_e( 'One per line, for names that look like references, such as "Acts 2 Church" or "Psalm 23 Ministries".', 'stilling-waves-bible-verse-previews' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="swbvp-ex"><?php esc_html_e( 'Skip these posts or pages', 'stilling-waves-bible-verse-previews' ); ?></label></th>
						<td>
							<input id="swbvp-ex" type="text" class="regular-text" name="<?php echo esc_attr( $o ); ?>[exclude_ids]" value="<?php echo esc_attr( $s['exclude_ids'] ); ?>" aria-describedby="swbvp-ex-help">
							<p class="description" id="swbvp-ex-help"><?php esc_html_e( 'ID numbers separated by commas. The ID is the number in the address when you edit a post (post=123). Each post and page also has a "Do not link Bible references" box.', 'stilling-waves-bible-verse-previews' ); ?></p>
						</td>
					</tr>
					<?php
					self::group_open( __( 'Link details', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'nofollow', __( 'Ask search engines not to follow the links (rel="nofollow", recommended)', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'noreferrer', __( 'Hide which page the visitor came from', 'stilling-waves-bible-verse-previews' ), $s );
					self::checkbox( 'utm', __( 'Tell Stilling Waves which website sent the visitor', 'stilling-waves-bible-verse-previews' ), $s, __( 'Adds your site\'s domain to the link (utm tags). No personal data. Off by default.', 'stilling-waves-bible-verse-previews' ) );
					self::checkbox( 'cache', __( 'Remember linked pages so they load faster (recommended)', 'stilling-waves-bible-verse-previews' ), $s, __( 'Saving this page clears what was remembered.', 'stilling-waves-bible-verse-previews' ) );
					self::group_close();
					?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
