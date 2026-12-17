<?php
/**
 * Reference labels, preview keys and Bible app addresses.
 *
 * App address scheme (studied from the Stilling Waves Bible build):
 *   chapter page  https://stillingwaves.com/bible/<book-slug>/<chapter>/   (trailing slash: served directly, no redirect)
 *   verse anchor  #v<verse>   (every verse of every chapter has id="v<n>" in the static page)
 *   KJV           ?tr=kjv     (the app shows the same chapter page in the KJV for that visit)
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds labels, keys and URLs for parsed references.
 */
class SWBVP_Links {

	/**
	 * Translation used for text, validation and names.
	 *
	 * @var SWBVP_Bible
	 */
	private $bible;

	/**
	 * Add utm_* tags.
	 *
	 * @var bool
	 */
	private $utm;

	/**
	 * utm_campaign value (the site's host name) or ''.
	 *
	 * @var string
	 */
	private $campaign;

	/**
	 * Constructor.
	 *
	 * @param SWBVP_Bible $bible    Translation.
	 * @param bool        $utm      Add campaign tags.
	 * @param string      $campaign Site host for utm_campaign.
	 */
	public function __construct( SWBVP_Bible $bible, $utm = true, $campaign = '' ) {
		$this->bible    = $bible;
		$this->utm      = (bool) $utm;
		$this->campaign = strtolower( preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) $campaign ) );
	}

	/**
	 * Link attributes in one place (used by the tagger, [swbvp_passage], the readings and the preview script).
	 *
	 * @param bool   $new_tab      Open in a new tab.
	 * @param bool   $noreferrer   Add rel="noreferrer".
	 * @param bool   $nofollow     Add rel="nofollow".
	 * @param string $newtab_label Screen-reader text for new-tab links.
	 * @return array { attrs: ' target=".." rel=".."', rel: 'noopener nofollow', sr: '<span class="swbvp-sr"> (opens in a new tab)</span>', label: '(opens in a new tab)' or '' }
	 */
	public static function attrs( $new_tab, $noreferrer, $nofollow, $newtab_label = '(opens in a new tab)' ) {
		$rel = array();
		if ( $new_tab ) {
			$rel[] = 'noopener';
		}
		if ( $noreferrer ) {
			$rel[] = 'noreferrer';
		}
		if ( $nofollow ) {
			$rel[] = 'nofollow';
		}
		$attrs = ( $new_tab ? ' target="_blank"' : '' ) . ( $rel ? ' rel="' . implode( ' ', $rel ) . '"' : '' );
		$label = function_exists( 'esc_html' ) ? esc_html( (string) $newtab_label ) : htmlspecialchars( (string) $newtab_label, ENT_QUOTES, 'UTF-8' );
		$sr    = $new_tab ? '<span class="swbvp-sr"> ' . $label . '</span>' : '';
		return array(
			'attrs' => $attrs,
			'rel'   => implode( ' ', $rel ),
			'sr'    => $sr,
			'label' => $new_tab ? (string) $newtab_label : '',
		);
	}

	/**
	 * Short key for the preview endpoint, e.g. "JOH.3.16-3.18", "PSA.23", "GEN.1-3".
	 *
	 * @param array $r Reference.
	 * @return string
	 */
	public static function key( array $r ) {
		if ( 0 === (int) $r['v'] ) {
			return $r['b'] . '.' . $r['c'] . ( $r['c2'] > $r['c'] ? '-' . $r['c2'] : '' );
		}
		$k = $r['b'] . '.' . $r['c'] . '.' . $r['v'];
		if ( $r['c2'] !== $r['c'] || $r['v2'] !== $r['v'] ) {
			$k .= '-' . $r['c2'] . '.' . $r['v2'];
		}
		return $k;
	}

	/**
	 * Parse a key back into a reference, validated against the translation (null when invalid).
	 *
	 * @param string      $key   Key.
	 * @param SWBVP_Bible $bible Translation.
	 * @return array|null
	 */
	public static function from_key( $key, SWBVP_Bible $bible ) {
		if ( ! is_string( $key ) || ! preg_match( '/^([1-3A-Z]{3})\.(\d{1,3})(?:\.(\d{1,3}))?(?:-(\d{1,3})(?:\.(\d{1,3}))?)?$/', $key, $m ) ) {
			return null;
		}
		$b  = $m[1];
		$c  = (int) $m[2];
		$v  = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;
		$c2 = isset( $m[4] ) && '' !== $m[4] ? (int) $m[4] : $c;
		$v2 = isset( $m[5] ) && '' !== $m[5] ? (int) $m[5] : $v;
		if ( 0 === $v && isset( $m[5] ) && '' !== $m[5] ) {
			return null;
		}
		if ( $v > 0 && isset( $m[4] ) && '' !== $m[4] && ( ! isset( $m[5] ) || '' === $m[5] ) ) {
			return null;
		}
		$r = array(
			'b'  => $b,
			'c'  => $c,
			'v'  => $v,
			'c2' => $c2,
			'v2' => $v2,
		);
		return self::valid( $r, $bible ) ? $r : null;
	}

	/**
	 * Does the reference exist in this translation?
	 *
	 * @param array       $r     Reference.
	 * @param SWBVP_Bible $bible Translation.
	 * @return bool
	 */
	public static function valid( array $r, SWBVP_Bible $bible ) {
		if ( ! $bible->has_book( $r['b'] ) ) {
			return false;
		}
		$nc = $bible->chapters( $r['b'] );
		if ( $r['c'] < 1 || $r['c'] > $nc || $r['c2'] < $r['c'] || $r['c2'] > $nc ) {
			return false;
		}
		if ( 0 === $r['v'] ) {
			return 0 === $r['v2'];
		}
		if ( $r['v'] < 1 || $r['v'] > $bible->verses( $r['b'], $r['c'] ) ) {
			return false;
		}
		if ( $r['v2'] < 1 || $r['v2'] > $bible->verses( $r['b'], $r['c2'] ) ) {
			return false;
		}
		return ! ( $r['c2'] === $r['c'] && $r['v2'] < $r['v'] );
	}

	/**
	 * Human label, e.g. "John 3:16–18", "Psalm 23", "Genesis 1–3", "John 3:16–4:2".
	 *
	 * @param array $r Reference.
	 * @return string
	 */
	public function label( array $r ) {
		$name = $this->bible->book_name( $r['b'] );
		$dash = "\u{2013}";
		if ( 0 === (int) $r['v'] ) {
			if ( 'PSA' === $r['b'] && $r['c2'] === $r['c'] ) {
				$name = 'Psalm';
			}
			return $name . ' ' . $r['c'] . ( $r['c2'] > $r['c'] ? $dash . $r['c2'] : '' );
		}
		if ( 'PSA' === $r['b'] && $r['c2'] === $r['c'] ) {
			$name = 'Psalm';
		}
		$s = $name . ' ' . $r['c'] . ':' . $r['v'];
		if ( $r['c2'] !== $r['c'] ) {
			$s .= $dash . $r['c2'] . ':' . $r['v2'];
		} elseif ( $r['v2'] !== $r['v'] ) {
			$s .= $dash . $r['v2'];
		}
		return $s;
	}

	/**
	 * The Bible app address for a reference.
	 *
	 * @param array $r Reference.
	 * @return string
	 */
	public function url( array $r ) {
		$base = $this->bible->meta( 'app_base' );
		if ( '' === $base ) {
			$base = 'https://stillingwaves.com/bible/';
		}
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the Bible app base address (must end with a slash).
			 *
			 * @param string $base Base address.
			 * @param string $tr   Translation id.
			 */
			$base = (string) apply_filters( 'swbvp_app_base', $base, $this->bible->id );
		}
		$url   = $base . $this->bible->book_slug( $r['b'] ) . '/' . (int) $r['c'] . '/';
		$query = array();
		$lq    = $this->bible->meta( 'link_query' );
		if ( '' !== $lq ) {
			$query[] = $lq;
		}
		if ( $this->utm ) {
			$query[] = 'utm_source=verse-linker';
			$query[] = 'utm_medium=plugin';
			if ( '' !== $this->campaign ) {
				$query[] = 'utm_campaign=' . rawurlencode( $this->campaign );
			}
		}
		if ( $query ) {
			$url .= '?' . implode( '&', $query );
		}
		if ( (int) $r['v'] > 0 ) {
			$url .= '#v' . $this->anchor_verse( $r['b'], (int) $r['c'], (int) $r['v'] );
		}
		return $url;
	}

	/**
	 * The verse anchor to use. The app's static chapter pages carry the WEB verse numbers; the only KJV
	 * verses beyond them (Romans 16:26-27) point at the last anchor the static page has.
	 *
	 * @param string $b Book code.
	 * @param int    $c Chapter.
	 * @param int    $v Verse.
	 * @return int
	 */
	private function anchor_verse( $b, $c, $v ) {
		if ( 'web' === $this->bible->id ) {
			return $v;
		}
		$web = SWBVP_Bible::get( 'web' )->verses( $b, $c );
		return ( $web > 0 && $v > $web ) ? $web : $v;
	}
}
