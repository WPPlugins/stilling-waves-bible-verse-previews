<?php
/**
 * "Today's readings": the Daily Office Lectionary of the 1979 Book of Common Prayer
 * as a shortcode ([swbvp_readings]), a classic widget and a server-rendered block.
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a day's readings with linked references (and optional full text in <details>, no JavaScript needed).
 */
class SWBVP_Readings {

	/**
	 * Register the shortcode, widget and block.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'init' ) );
		add_action( 'widgets_init', array( __CLASS__, 'widget' ) );
	}

	/**
	 * Shortcodes and block.
	 */
	public static function init() {
		add_shortcode( 'swbvp_readings', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'swbvp_daily_readings', array( __CLASS__, 'shortcode' ) );
		if ( function_exists( 'register_block_type' ) ) {
			register_block_type(
				SWBVP_DIR . 'blocks/daily-readings',
				array(
					'render_callback' => array( __CLASS__, 'render_block' ),
				)
			);
		}
	}

	/**
	 * Classic widget.
	 */
	public static function widget() {
		require_once SWBVP_DIR . 'includes/class-swbvp-readings-widget.php';
		register_widget( 'SWBVP_Readings_Widget' );
	}

	/**
	 * Block render callback (keeps align, class name and anchor from the editor).
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	public static function render_block( $attrs ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		$level = isset( $attrs['headingLevel'] ) ? (int) $attrs['headingLevel'] : 2;
		return self::render(
			array(
				'office'  => isset( $attrs['office'] ) ? (string) $attrs['office'] : 'both',
				'show'    => isset( $attrs['show'] ) ? (string) $attrs['show'] : 'refs',
				'heading' => 'h' . min( 4, max( 2, $level ) ),
			),
			function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'swbvp-readings' ) ) : ''
		);
	}

	/**
	 * [swbvp_readings date="2026-12-01" office="morning|evening|both" show="refs|text" heading="h2|h3|h4|p"]
	 *
	 * @param array|string $atts Attributes.
	 * @param string|null  $content Unused.
	 * @param string       $tag  Shortcode name used.
	 * @return string
	 */
	public static function shortcode( $atts, $content = null, $tag = 'swbvp_readings' ) {
		$atts = shortcode_atts(
			array(
				'date'    => '',
				'office'  => 'both',
				'show'    => 'refs',
				'heading' => 'h2',
			),
			$atts,
			is_string( $tag ) && '' !== $tag ? $tag : 'swbvp_readings'
		);
		return self::render( $atts );
	}

	/**
	 * The date to show: the given Y-m-d (for testing) or today in the site's time zone.
	 *
	 * @param string $ymd Optional date.
	 * @return DateTimeImmutable
	 */
	public static function date( $ymd = '' ) {
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		if ( is_string( $ymd ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return new DateTimeImmutable( $ymd . ' 12:00:00', $tz );
		}
		return new DateTimeImmutable( 'now', $tz );
	}

	/**
	 * Render the readings (cached until local midnight).
	 *
	 * @param array  $atts    date, office, show, heading.
	 * @param string $wrapper Block wrapper attributes ('' outside blocks).
	 * @return string
	 */
	public static function render( array $atts, $wrapper = '' ) {
		$office  = isset( $atts['office'] ) && in_array( $atts['office'], array( 'morning', 'evening', 'both' ), true ) ? $atts['office'] : 'both';
		$show    = isset( $atts['show'] ) && 'text' === $atts['show'] ? 'text' : 'refs';
		$heading = isset( $atts['heading'] ) && in_array( $atts['heading'], array( 'h2', 'h3', 'h4', 'p' ), true ) ? $atts['heading'] : 'h2';
		$date    = self::date( isset( $atts['date'] ) ? $atts['date'] : '' );
		$plugin  = SWBVP_Plugin::instance();
		$s       = $plugin->settings();
		$key     = 'swbvp_r_' . md5( $date->format( 'Y-m-d' ) . '|' . $office . '|' . $show . '|' . $heading . '|' . $wrapper . '|' . SWBVP_Settings::hash( $s ) );
		$hit     = function_exists( 'get_transient' ) ? get_transient( $key ) : false;
		if ( is_string( $hit ) && '' !== $hit ) {
			$plugin->mark_used();
			return wp_kses_post( $hit );
		}
		$html = self::build( $date, $office, $show, $heading, $wrapper );
		if ( '' !== $html && function_exists( 'set_transient' ) ) {
			$midnight = $date->setTime( 0, 0 )->modify( '+1 day' )->getTimestamp();
			set_transient( $key, $html, max( 60, min( DAY_IN_SECONDS, $midnight - time() ) ) );
		}
		return wp_kses_post( $html );
	}

	/**
	 * Build the HTML for one day.
	 *
	 * @param DateTimeImmutable $date    Date.
	 * @param string            $office  morning|evening|both.
	 * @param string            $show    refs|text.
	 * @param string            $heading h2|h3|h4|p.
	 * @param string            $wrapper Block wrapper attributes.
	 * @return string
	 */
	private static function build( DateTimeImmutable $date, $office, $show, $heading, $wrapper ) {
		$day = SWBVP_Lectionary::day( $date );
		if ( ! $day ) {
			return '';
		}
		$plugin = SWBVP_Plugin::instance();
		$s      = $plugin->settings();
		$bible  = $plugin->bible();
		$links  = $plugin->links();
		$a      = $plugin->link_attrs();
		$sub    = array(
			'h2' => 'h3',
			'h3' => 'h4',
			'h4' => 'h5',
			'p'  => 'p',
		)[ $heading ];
		$ts     = $date->setTime( 12, 0 )->getTimestamp();
		$fmt    = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'j F Y' ) : 'j F Y';
		$when   = function_exists( 'wp_date' ) ? wp_date( '' !== $fmt ? $fmt : 'j F Y', $ts, $date->getTimezone() ) : $date->format( 'j F Y' );
		$id     = 'swbvp-day-' . $date->format( 'Ymd' ) . '-' . substr( md5( $office . $show . $heading . $wrapper ), 0, 6 );

		$attrs = '' !== $wrapper ? ' ' . trim( $wrapper ) : ' class="swbvp-readings"';
		$html  = '<section' . $attrs . ' aria-labelledby="' . esc_attr( $id ) . '">';
		$html .= '<' . $heading . ' class="swbvp-readings__day" id="' . esc_attr( $id ) . '">' . esc_html( $day['name'] ) . '</' . $heading . '>';
		$meta  = '<time datetime="' . esc_attr( $date->format( 'Y-m-d' ) ) . '">' . esc_html( $when ) . '</time>';
		if ( ! empty( $day['proper'] ) ) {
			/* translators: %d: number of the Proper (week after Pentecost) in the Book of Common Prayer. */
			$meta .= ' · ' . esc_html( sprintf( __( 'Proper %d', 'stilling-waves-bible-verse-previews' ), (int) $day['proper'] ) );
		}
		$html .= '<p class="swbvp-readings__date">' . $meta . '</p>';
		if ( ! empty( $day['transferred_from'] ) ) {
			$from  = new DateTimeImmutable( $day['transferred_from'] . ' 12:00:00', $date->getTimezone() );
			$fw    = function_exists( 'wp_date' ) ? wp_date( 'j F', $from->getTimestamp(), $date->getTimezone() ) : $from->format( 'j F' );
			/* translators: %s: the date the feast falls on, e.g. "25 March". */
			$html .= '<p class="swbvp-readings__holy">' . esc_html( sprintf( __( 'Transferred from %s.', 'stilling-waves-bible-verse-previews' ), $fw ) ) . '</p>';
		}
		$offices = array(
			'morning' => __( 'Morning Prayer', 'stilling-waves-bible-verse-previews' ),
			'evening' => __( 'Evening Prayer', 'stilling-waves-bible-verse-previews' ),
		);
		foreach ( $offices as $k => $title ) {
			if ( 'both' !== $office && $k !== $office ) {
				continue;
			}
			$o = $day[ $k ];
			if ( empty( $o['psalms'] ) && empty( $o['lessons'] ) ) {
				continue;
			}
			$html .= '<div class="swbvp-readings__office">';
			$html .= '<' . $sub . ' class="swbvp-readings__title">' . esc_html( $title ) . '</' . $sub . '>';
			if ( ! empty( $o['eve'] ) ) {
				$html .= '<p class="swbvp-readings__eve">' . esc_html( $o['eve'] ) . '</p>';
			}
			$html .= '<ul class="swbvp-readings__list">';
			$html .= self::psalms( (array) $o['psalms'], $links, $bible, $show, $a );
			foreach ( (array) $o['lessons'] as $l ) {
				$html .= '<li class="swbvp-readings__lesson">' . self::lesson( $l, $links, $bible, $show, $a ) . '</li>';
			}
			$html .= '</ul></div>';
		}
		foreach ( (array) $day['notes'] as $note ) {
			$html .= '<p class="swbvp-readings__note">' . esc_html( $note ) . '</p>';
		}
		if ( self::has_optional( $day, $office ) ) {
			$html .= '<p class="swbvp-readings__note">' . esc_html__( 'Psalms in brackets are optional.', 'stilling-waves-bible-verse-previews' ) . '</p>';
		}
		$year = 1 === (int) $day['year'] ? __( 'Year One', 'stilling-waves-bible-verse-previews' ) : __( 'Year Two', 'stilling-waves-bible-verse-previews' );
		/* translators: 1: "Year One" or "Year Two", 2: translation abbreviation such as WEB. */
		$html .= '<p class="swbvp-readings__credit">' . esc_html( sprintf( __( 'Daily Office Lectionary, The Book of Common Prayer (1979), %1$s. Scripture: %2$s.', 'stilling-waves-bible-verse-previews' ), $year, $bible->meta( 'abbr' ) ) );
		if ( 'kjv' === $bible->id && 'preview' === $s['kjv_notice'] && 'text' === $show ) {
			$html .= '<br><small class="swbvp-passage__notice">' . esc_html( SWBVP_Plugin::kjv_notice_text() ) . '</small>';
		}
		$html .= '</p></section>';
		$plugin->mark_used();
		return $html;
	}

	/**
	 * Does any shown office appoint an optional (bracketed) psalm?
	 *
	 * @param array  $day    Day.
	 * @param string $office morning|evening|both.
	 * @return bool
	 */
	private static function has_optional( array $day, $office ) {
		foreach ( array( 'morning', 'evening' ) as $k ) {
			if ( 'both' !== $office && $k !== $office ) {
				continue;
			}
			foreach ( (array) $day[ $k ]['psalms'] as $choice ) {
				foreach ( (array) $choice as $p ) {
					if ( ! empty( $p['optional'] ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * The psalms of one office, grouped as the Prayer Book prints them: "45, or 138, 149", "[59, 60] or 33", "[83] or 146, 147".
	 * Reference mode: one line. Text mode: one list item per psalm, each with its folded text.
	 *
	 * @param array       $choices Choices (choice 0 = the appointment; later ones are "or" alternatives).
	 * @param SWBVP_Links $links   Link builder.
	 * @param SWBVP_Bible $bible   Translation.
	 * @param string      $show    refs|text.
	 * @param array       $a       Link attributes.
	 * @return string
	 */
	private static function psalms( array $choices, SWBVP_Links $links, SWBVP_Bible $bible, $show, array $a ) {
		$count = 0;
		foreach ( $choices as $c ) {
			$count += count( (array) $c );
		}
		if ( ! $count ) {
			return '';
		}
		$kind = '<span class="swbvp-readings__kind">' . esc_html( _n( 'Psalm', 'Psalms', $count, 'stilling-waves-bible-verse-previews' ) ) . '</span> ';
		$or   = '<span class="swbvp-readings__or">' . esc_html__( 'or', 'stilling-waves-bible-verse-previews' ) . '</span> ';
		$sep = '<span class="swbvp-readings__sep">, </span>';
		if ( 'text' !== $show ) {
			$html = '';
			foreach ( $choices as $ci => $c ) {
				// Runs of optional psalms are bracketed together: "[59, 60]".
				$parts = array();
				$run   = array();
				foreach ( (array) $c as $p ) {
					$item = self::psalm_item( $p, $links, $bible, $a, false );
					if ( ! empty( $p['optional'] ) ) {
						$run[] = $item;
						continue;
					}
					if ( $run ) {
						$parts[] = '[' . implode( $sep, $run ) . ']';
						$run     = array();
					}
					$parts[] = $item;
				}
				if ( $run ) {
					$parts[] = '[' . implode( $sep, $run ) . ']';
				}
				$group = implode( $sep, $parts );
				if ( $ci > 0 ) {
					// The Prayer Book writes ", or" after a plain psalm and " or" after a bracketed one.
					$html .= ( ']' === substr( $html, -1 ) ? ' ' : $sep ) . $or;
				}
				$html .= $group;
			}
			return '<li class="swbvp-readings__psalms">' . $kind . $html . '</li>';
		}
		$html = '';
		foreach ( $choices as $ci => $c ) {
			foreach ( array_values( (array) $c ) as $pi => $p ) {
				$lead  = ( $ci > 0 && 0 === $pi ) ? $or : '';
				$html .= '<li class="swbvp-readings__psalm">' . $lead . '<span class="swbvp-readings__kind">' . esc_html__( 'Psalm', 'stilling-waves-bible-verse-previews' ) . '</span> ' . self::psalm_item( $p, $links, $bible, $a, true ) . '</li>';
			}
		}
		return $html;
	}

	/**
	 * One psalm: its number as printed (link; the accessible name says "Psalm N"), "(optional)", and the folded text.
	 *
	 * @param array       $p     Psalm item.
	 * @param SWBVP_Links $links Link builder.
	 * @param SWBVP_Bible $bible Translation.
	 * @param array       $a     Link attributes.
	 * @param bool        $text  Add the folded text.
	 * @return string
	 */
	private static function psalm_item( array $p, SWBVP_Links $links, SWBVP_Bible $bible, array $a, $text ) {
		$label   = isset( $p['label'] ) ? (string) $p['label'] : '';
		$display = isset( $p['display'] ) ? (string) $p['display'] : 'Psalm ' . $label;
		$refs    = self::refs( isset( $p['keys'] ) ? (array) $p['keys'] : array(), $bible );
		$opt     = ! empty( $p['optional'] );
		// In the one-line form the brackets are drawn around the group by psalms(); in the list form each item carries its own.
		$shown = ( $opt && $text ) ? '[' . $label . ']' : $label;
		$name  = $display . ( $opt ? ' ' . __( '(optional)', 'stilling-waves-bible-verse-previews' ) : '' ) . ( '' !== $a['label'] ? ' ' . $a['label'] : '' );
		if ( ! $refs ) {
			$out = '<span class="swbvp-readings__ref">' . esc_html( $shown ) . '</span>';
		} else {
			// The accessible name says "Psalm N", "(optional)" once, and the new-tab note when links open in a new tab.
			$out = '<a href="' . esc_url( $links->url( $refs[0] ) ) . '" class="swbvp-ref" data-swbvp="' . esc_attr( SWBVP_Links::key( $refs[0] ) ) . '" aria-label="' . esc_attr( $name ) . '"' . $a['attrs'] . '>' . esc_html( $shown ) . '</a>';
		}
		if ( $text && $refs ) {
			$out .= self::details( $refs, $display, $bible );
		}
		return $out;
	}

	/**
	 * One lesson: the Prayer Book's wording as the link text, notes, alternatives and the folded text.
	 *
	 * @param array       $l     Lesson.
	 * @param SWBVP_Links $links Link builder.
	 * @param SWBVP_Bible $bible Translation.
	 * @param string      $show  refs|text.
	 * @param array       $a     Link attributes.
	 * @return string
	 */
	private static function lesson( array $l, SWBVP_Links $links, SWBVP_Bible $bible, $show, array $a ) {
		$out = self::lesson_one( $l, $links, $bible, $show, $a );
		if ( ! empty( $l['alt'] ) && is_array( $l['alt'] ) ) {
			foreach ( $l['alt'] as $alt ) {
				$out .= ' <span class="swbvp-readings__or">' . esc_html__( 'or', 'stilling-waves-bible-verse-previews' ) . '</span> ' . self::lesson_one( (array) $alt, $links, $bible, $show, $a );
			}
		}
		return $out;
	}

	/**
	 * A single lesson reference.
	 *
	 * @param array       $l     Lesson.
	 * @param SWBVP_Links $links Link builder.
	 * @param SWBVP_Bible $bible Translation.
	 * @param string      $show  refs|text.
	 * @param array       $a     Link attributes.
	 * @return string
	 */
	private static function lesson_one( array $l, SWBVP_Links $links, SWBVP_Bible $bible, $show, array $a ) {
		$display = isset( $l['display'] ) ? (string) $l['display'] : ( isset( $l['label'] ) ? (string) $l['label'] : '' );
		$refs    = self::refs( isset( $l['keys'] ) ? (array) $l['keys'] : array(), $bible );
		if ( ! $refs ) {
			$out = '<span class="swbvp-readings__ref">' . esc_html( $display ) . '</span>';
			if ( ! empty( $l['apocrypha'] ) ) {
				$out .= ' <span class="swbvp-readings__apoc">' . esc_html__( '(Apocrypha)', 'stilling-waves-bible-verse-previews' ) . '</span>';
			}
			return $out;
		}
		$out = '<a href="' . esc_url( $links->url( $refs[0] ) ) . '" class="swbvp-ref" data-swbvp="' . esc_attr( SWBVP_Links::key( $refs[0] ) ) . '"' . $a['attrs'] . '>' . esc_html( $display ) . $a['sr'] . '</a>';
		if ( ! empty( $l['note'] ) && 'web' === $bible->id ) {
			$out .= ' <span class="swbvp-readings__lnote">(' . esc_html( $l['note'] ) . ')</span>';
		}
		if ( 'text' === $show ) {
			$out .= self::details( $refs, $display, $bible );
		}
		return $out;
	}

	/**
	 * The folded text of one or more passages.
	 *
	 * @param array       $refs    References.
	 * @param string      $display The reference as printed (for screen readers).
	 * @param SWBVP_Bible $bible   Translation.
	 * @return string
	 */
	private static function details( array $refs, $display, SWBVP_Bible $bible ) {
		$text = '';
		foreach ( $refs as $r ) {
			$p     = $bible->passage( $r, 200 );
			$lastc = 0;
			foreach ( $p['verses'] as $i => $row ) {
				$num   = ( $row[0] !== $lastc && ( $i > 0 || $r['c'] !== $r['c2'] || '' !== $text ) ) ? $row[0] . ':' . $row[1] : (string) $row[1];
				$lastc = $row[0];
				$text .= ( '' !== $text ? ' ' : '' ) . '<sup class="swbvp-vn">' . esc_html( $num ) . '</sup>' . esc_html( $row[2] );
			}
			if ( $p['more'] ) {
				$text .= ' …';
			}
		}
		return '<details class="swbvp-readings__text"><summary><span class="swbvp-show">' . esc_html__( 'Show the text', 'stilling-waves-bible-verse-previews' ) . '</span><span class="swbvp-hide">' . esc_html__( 'Hide the text', 'stilling-waves-bible-verse-previews' ) . '</span><span class="swbvp-sr"> ' . esc_html( $display ) . '</span></summary><p>' . $text . '</p></details>';
	}

	/**
	 * Keys -> references in this translation (a WEB range read in the KJV is shortened to fit).
	 *
	 * @param array       $keys  Keys.
	 * @param SWBVP_Bible $bible Translation.
	 * @return array
	 */
	private static function refs( array $keys, SWBVP_Bible $bible ) {
		$out = array();
		foreach ( $keys as $key ) {
			$key = (string) $key;
			// The WEB keeps the closing doxology of Romans at 14:24-26; other translations have it at 16:25-27.
			if ( 0 === strpos( $key, 'ROM.14.24' ) && 26 !== $bible->verses( 'ROM', 14 ) ) {
				$key = 'ROM.16.25-16.27';
			}
			$r = SWBVP_Links::from_key( $key, $bible );
			if ( null === $r ) {
				$r = self::clamp( (string) $key, $bible );
			}
			if ( null !== $r ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	/**
	 * A key that does not fit this translation's verse numbers: shorten it to fit.
	 *
	 * @param string      $key   Key.
	 * @param SWBVP_Bible $bible Translation.
	 * @return array|null
	 */
	private static function clamp( $key, SWBVP_Bible $bible ) {
		$r = SWBVP_Links::from_key( $key, SWBVP_Bible::get( 'web' ) );
		if ( null === $r || ! $bible->has_book( $r['b'] ) ) {
			return null;
		}
		if ( $r['v'] > 0 ) {
			$r['v2'] = min( $r['v2'], $bible->verses( $r['b'], $r['c2'] ) );
			if ( $r['c2'] === $r['c'] ) {
				$r['v'] = min( $r['v'], $r['v2'] );
			}
		}
		return SWBVP_Links::valid( $r, $bible ) ? $r : null;
	}
}
