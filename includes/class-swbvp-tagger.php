<?php
/**
 * Wraps Bible references in HTML with links, skipping places where a link does not belong.
 *
 * Never touched: existing links, buttons, form fields, code/pre/kbd/samp, script/style/textarea/template,
 * svg/math, iframes, HTML attributes, HTML comments (including block editor comments), registered
 * shortcodes, anything inside class="no-verse-link" (or "swbvp-skip"), and anything between
 * <!--swbvp:off--> and <!--swbvp:on--> (what the [swbvp_noverselink] shortcode leaves behind).
 *
 * Safety: if any pattern fails (for example on a very large inline SVG), the original HTML is returned unchanged.
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML walker.
 */
class SWBVP_Tagger {

	/**
	 * Elements whose content is never tagged.
	 *
	 * @var string[]
	 */
	const ALWAYS_SKIP = array( 'a', 'button', 'select', 'option', 'optgroup', 'label', 'code', 'pre', 'kbd', 'samp', 'var', 'tt', 'script', 'style', 'textarea', 'template', 'svg', 'math', 'iframe', 'object', 'noscript', 'head', 'title', 'input', 'datalist', 'output' );

	/**
	 * Raw-text elements: their content is masked before the HTML is split (it may contain "<").
	 *
	 * @var string[]
	 */
	const RAW = array( 'script', 'style', 'textarea', 'template', 'svg', 'math', 'pre', 'code', 'xmp', 'noscript', 'iframe', 'title' );

	/**
	 * Optional skip groups (settings) => element names.
	 *
	 * @var array
	 */
	const SKIP_GROUPS = array(
		'headings'   => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ),
		'blockquote' => array( 'blockquote', 'q' ),
		'strong'     => array( 'strong', 'b' ),
		'em'         => array( 'em', 'i' ),
		'li'         => array( 'li', 'dt', 'dd' ),
		'cells'      => array( 'td', 'th' ),
		'cite'       => array( 'cite' ),
		'figcaption' => array( 'figcaption' ),
	);

	/**
	 * Inline elements a reference may be split across ("<strong>Romans 8</strong>:28").
	 *
	 * @var string[]
	 */
	const INLINE = array( 'span', 'strong', 'b', 'em', 'i', 'u', 'mark', 'small', 'font', 's', 'ins', 'del', 'abbr' );

	/**
	 * Void elements (never closed).
	 *
	 * @var string[]
	 */
	const VOID = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/**
	 * Elements a new sibling of the same name closes implicitly.
	 *
	 * @var string[]
	 */
	const SELF_CLOSING_SIBLINGS = array( 'p', 'li', 'dt', 'dd', 'td', 'th', 'tr', 'option' );

	/**
	 * Parser.
	 *
	 * @var SWBVP_Parser
	 */
	private $parser;

	/**
	 * Link builder.
	 *
	 * @var SWBVP_Links
	 */
	private $links;

	/**
	 * Element names to skip (name => true).
	 *
	 * @var array
	 */
	private $skip = array();

	/**
	 * Link options: new_tab, noreferrer, nofollow, icon, newtab_label.
	 *
	 * @var array
	 */
	private $opts;

	/**
	 * References tagged in the last run.
	 *
	 * @var int
	 */
	public $count = 0;

	/**
	 * Open elements by name (so a stray closing tag costs nothing).
	 *
	 * @var array
	 */
	private $open = array();

	/**
	 * Constructor.
	 *
	 * @param SWBVP_Parser $parser Parser.
	 * @param SWBVP_Links  $links  Link builder.
	 * @param array        $opts   skip_groups (string[]), new_tab, noreferrer, nofollow, icon (bool), newtab_label (string).
	 */
	public function __construct( SWBVP_Parser $parser, SWBVP_Links $links, array $opts = array() ) {
		$this->parser = $parser;
		$this->links  = $links;
		$this->opts   = array_merge(
			array(
				'skip_groups'  => array( 'headings' ),
				'new_tab'      => false,
				'noreferrer'   => false,
				'nofollow'     => false,
				'icon'         => false,
				'newtab_label' => '(opens in a new tab)',
			),
			$opts
		);
		foreach ( self::ALWAYS_SKIP as $t ) {
			$this->skip[ $t ] = true;
		}
		foreach ( (array) $this->opts['skip_groups'] as $g ) {
			if ( is_string( $g ) && isset( self::SKIP_GROUPS[ $g ] ) ) {
				foreach ( self::SKIP_GROUPS[ $g ] as $t ) {
					$this->skip[ $t ] = true;
				}
			}
		}
	}

	/**
	 * Tag an HTML fragment. Never returns less than it was given: on any failure the input comes back unchanged.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function tag( $html ) {
		$this->count = 0;
		$this->open  = array();
		if ( ! is_string( $html ) || '' === $html || ! preg_match( '/\d/', $html ) || false !== strpos( $html, "\x1A" ) ) {
			return is_string( $html ) ? $html : '';
		}
		$orig   = $html;
		$opaque = array();
		// 1. Opaque regions: off/on markers, raw-text elements, registered shortcodes.
		$html = $this->mask_regions( $html, $opaque );
		if ( null === $html ) {
			return $orig;
		}
		if ( false !== strpos( $html, '[' ) && function_exists( 'get_shortcode_regex' ) ) {
			global $shortcode_tags;
			if ( ! empty( $shortcode_tags ) ) {
				$sc = preg_replace_callback(
					'/' . get_shortcode_regex() . '/',
					function ( $m ) use ( &$opaque ) {
						$opaque[] = $m[0];
						return "\x1A" . ( count( $opaque ) - 1 ) . "\x1A";
					},
					$html
				);
				if ( null === $sc ) {
					return $orig;
				}
				$html = $sc;
			}
		}

		// 2. Tokens: comments, doctype/CDATA, processing instructions, tags; the rest is text.
		$parts = preg_split( '~(<!--.*?-->|<!\[CDATA\[.*?\]\]>|<![^>]*>|<\?.*?\?>|</?[a-zA-Z][^\s/>]*(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $orig;
		}

		// 3. Walk.
		$stack = array();
		$depth = 0; // How many open elements say "skip".
		$n     = count( $parts );
		for ( $i = 0; $i < $n; $i++ ) {
			if ( 1 === $i % 2 ) {
				$this->track( $parts[ $i ], $stack, $depth );
				continue;
			}
			if ( $depth > 0 || '' === $parts[ $i ] || ! preg_match( '/\d/', $parts[ $i ] ) ) {
				continue;
			}
			// Join "1<sup>st</sup> John 3:16" so the ordinal can be part of the reference (any number of times in a run).
			$raw = $parts[ $i ];
			$j   = $i;
			while ( isset( $parts[ $j + 4 ] )
				&& '' !== $raw && false !== strpos( '123', substr( $raw, -1 ) )
				&& preg_match( '~^<sup\b[^>]*>$~i', $parts[ $j + 1 ] )
				&& preg_match( '/^(?:st|nd|rd)$/i', $parts[ $j + 2 ] )
				&& preg_match( '~^</sup\s*>$~i', $parts[ $j + 3 ] ) ) {
				$raw .= $parts[ $j + 1 ] . $parts[ $j + 2 ] . $parts[ $j + 3 ] . $parts[ $j + 4 ];
				for ( $k = $j + 1; $k <= $j + 4; $k++ ) {
					$parts[ $k ] = '';
				}
				$j += 4;
			}
			$tagged = $this->tag_text( $raw, $this->continues( $parts, $j + 1 ) );
			if ( null === $tagged ) {
				return $orig;
			}
			$parts[ $i ] = $tagged;
			$i           = $j;
		}
		$out = $this->unmask( implode( '', $parts ), $opaque );
		return ( null === $out || '' === $out ) ? $orig : $out;
	}

	/**
	 * Mask raw-text elements and <!--swbvp:off-->...<!--swbvp:on--> regions with placeholders.
	 * A linear scan for each closing tag (no lazy regex), so very large or unclosed regions cost nothing extra.
	 * An unclosed region runs to the end of the HTML.
	 *
	 * @param string $html   HTML.
	 * @param array  $opaque Saved regions (by reference).
	 * @return string|null Null when a pattern fails.
	 */
	private function mask_regions( $html, array &$opaque ) {
		$open = '~<!--\s*swbvp:off\s*-->|<!--|<(' . implode( '|', self::RAW ) . ')\b[^>]*>~i';
		if ( false === preg_match_all( $open, $html, $ms, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return null;
		}
		if ( ! $ms ) {
			return $html;
		}
		$out    = '';
		$cursor = 0;
		$len    = strlen( $html );
		foreach ( $ms as $m ) {
			$start = $m[0][1];
			if ( $start < $cursor ) {
				continue; // Inside a region already masked.
			}
			$after = $start + strlen( $m[0][0] );
			if ( isset( $m[1] ) && '' !== $m[1][0] && -1 !== $m[1][1] ) {
				$name = strtolower( $m[1][0] );
				if ( ( 'svg' === $name || 'math' === $name ) && '/>' === substr( $m[0][0], -2 ) ) {
					$end = $after; // A self-closing foreign element is complete.
				} else {
					$close = stripos( $html, '</' . $name, $after );
					if ( false === $close ) {
						$end = $len;
					} else {
						$gt  = strpos( $html, '>', $close );
						$end = ( false === $gt ) ? $len : $gt + 1;
					}
				}
			} elseif ( '<!--' === $m[0][0] ) {
				// A plain comment: opaque until "-->" (an unclosed comment hides the rest of the page in the browser too).
				$gt  = strpos( $html, '-->', $after );
				$end = ( false === $gt ) ? $len : $gt + 3;
			} else {
				if ( false === preg_match( '~<!--\s*swbvp:on\s*-->~i', $html, $on, PREG_OFFSET_CAPTURE, $after ) ) {
					return null;
				}
				$end = $on ? $on[0][1] + strlen( $on[0][0] ) : $len;
			}
			$opaque[] = substr( $html, $start, $end - $start );
			$out     .= substr( $html, $cursor, $start - $cursor ) . "\x1A" . ( count( $opaque ) - 1 ) . "\x1A";
			$cursor   = $end;
		}
		return $out . substr( $html, $cursor );
	}

	/**
	 * Does the text after token $k (past inline tags only) carry on a reference: ":16", "-7", ".16"?
	 *
	 * @param array $parts Tokens.
	 * @param int   $k     Index of the token after the run.
	 * @return bool
	 */
	private function continues( array $parts, $k ) {
		$n = count( $parts );
		for ( ; $k < $n; $k++ ) {
			$t = $parts[ $k ];
			if ( 1 === $k % 2 ) {
				if ( '' === $t ) {
					continue;
				}
				if ( preg_match( '~^</?([a-zA-Z][a-zA-Z0-9]*)~', $t, $m ) && in_array( strtolower( $m[1] ), self::INLINE, true ) ) {
					continue;
				}
				return false;
			}
			if ( '' === $t ) {
				continue;
			}
			return (bool) preg_match( '/^(?::|\.(?=\d)|&#0*58;|&#x0*3a;)\s?\d|^(?:-|\x{2010}|\x{2011}|\x{2012}|\x{2013}|\x{2014}|\x{2212}|&ndash;|&mdash;|&#8211;|&#x2013;)\s?\d|^\d+(?!\s*[\p{L}&])/iu', $t );
		}
		return false;
	}

	/**
	 * Restore opaque regions.
	 *
	 * @param string $html   HTML with placeholders.
	 * @param array  $opaque Saved regions.
	 * @return string|null
	 */
	private function unmask( $html, array $opaque ) {
		if ( ! $opaque ) {
			return $html;
		}
		// Placeholders may nest (a shortcode around a masked <pre>): restore until none are left.
		for ( $pass = 0; $pass < 5 && false !== strpos( $html, "\x1A" ); $pass++ ) {
			$html = preg_replace_callback(
				'/\x1A(\d+)\x1A/',
				function ( $m ) use ( $opaque ) {
					return isset( $opaque[ (int) $m[1] ] ) ? $opaque[ (int) $m[1] ] : '';
				},
				$html
			);
			if ( null === $html ) {
				return null;
			}
		}
		return $html;
	}

	/**
	 * Update the open-element stack for one tag token.
	 *
	 * @param string $tok   Tag token.
	 * @param array  $stack Open elements: [name, skip].
	 * @param int    $depth Skip depth.
	 */
	private function track( $tok, array &$stack, &$depth ) {
		if ( ! preg_match( '~^<(/?)([a-zA-Z][a-zA-Z0-9:-]*)~', $tok, $m ) ) {
			return; // Comment, doctype, CDATA.
		}
		$name = strtolower( $m[2] );
		if ( '/' === $m[1] ) {
			if ( empty( $this->open[ $name ] ) ) {
				return; // A stray closing tag: nothing to pop.
			}
			for ( $k = count( $stack ) - 1; $k >= 0; $k-- ) {
				if ( $stack[ $k ][0] === $name ) {
					while ( count( $stack ) > $k ) {
						$top = array_pop( $stack );
						--$this->open[ $top[0] ];
						if ( $top[1] ) {
							--$depth;
						}
					}
					break;
				}
			}
			return;
		}
		if ( in_array( $name, self::VOID, true ) || ( 'a' !== $name && preg_match( '~(?:^<[a-zA-Z][a-zA-Z0-9:-]*|[\s"\'])/>$~', $tok ) ) ) {
			return;
		}
		if ( in_array( $name, self::SELF_CLOSING_SIBLINGS, true ) && $stack && end( $stack )[0] === $name ) {
			$top = array_pop( $stack );
			--$this->open[ $top[0] ];
			if ( $top[1] ) {
				--$depth;
			}
		}
		$skip = isset( $this->skip[ $name ] )
			|| preg_match( '~\sclass\s*=\s*(?:"[^"]*?|\'[^\']*?|[^\s"\'>]*?)(?<![\w-])(?:no-verse-link|swbvp-skip|swbvp-passage|swbvp-readings|swbvp-ref)(?![\w-])~i', $tok )
			|| preg_match( '~\scontenteditable\b~i', $tok );
		$stack[]             = array( $name, (bool) $skip );
		$this->open[ $name ] = isset( $this->open[ $name ] ) ? $this->open[ $name ] + 1 : 1;
		if ( $skip ) {
			++$depth;
		}
	}

	/**
	 * Tag one text run (may contain entities, placeholders and joined <sup> ordinals).
	 * Built in one forward pass (no repeated string rebuilding).
	 *
	 * @param string $raw      Raw HTML text.
	 * @param bool   $cont_next The next run carries on a reference (":16", "-7"): do not link a match that ends this run.
	 * @return string|null Null on failure.
	 */
	private function tag_text( $raw, $cont_next = false ) {
		// A stray "<" that opens a tag, comment or declaration ("<!", "<?", "</", "<x") with no ">" of its own: browsers
		// hide everything after it up to the next ">", so nothing there is tagged. (Tagging it also made a second pass
		// nest links: the new link's own ">" closed the stray opener. Stress test 9 Nov 2026.)
		if ( false !== strpos( $raw, '<' ) && preg_match( '~<(?!/?sup\b[^>]*>)[!?/a-zA-Z]~i', $raw, $sm, PREG_OFFSET_CAPTURE ) ) {
			$cut  = $sm[0][1];
			$head = 0 === $cut ? '' : $this->tag_text( substr( $raw, 0, $cut ), false );
			return null === $head ? null : $head . substr( $raw, $cut );
		}
		list( $plain, $smap, $emap ) = $this->project( $raw );
		if ( null === $plain ) {
			return null;
		}
		$found = $this->parser->find( $plain );
		if ( ! $found ) {
			return $raw;
		}
		$plen   = strlen( $plain );
		$pieces = array();
		$cursor = 0;
		foreach ( $found as $f ) {
			if ( $cont_next && $f['end'] >= $plen - strspn( strrev( $plain ), " \t" ) ) {
				continue; // "<strong>Romans 8</strong>:28": the reference goes on in the next piece of HTML.
			}
			$rs = null === $smap ? $f['start'] : $smap[ $f['start'] ];
			$re = null === $emap ? $f['end'] : $emap[ $f['end'] - 1 ];
			if ( $rs < $cursor ) {
				continue;
			}
			$in = substr( $raw, $rs, $re - $rs );
			if ( false !== strpos( $in, "\x1A" ) ) {
				continue;
			}
			$pieces[] = substr( $raw, $cursor, $rs - $cursor );
			$pieces[] = $this->link( $f['ref'], $in );
			$cursor   = $re;
			++$this->count;
		}
		$pieces[] = substr( $raw, $cursor );
		return implode( '', $pieces );
	}

	/**
	 * Build the link HTML.
	 *
	 * @param array  $ref   Reference.
	 * @param string $inner Original HTML of the reference text.
	 * @return string
	 */
	public function link( array $ref, $inner ) {
		$a    = SWBVP_Links::attrs( $this->opts['new_tab'], $this->opts['noreferrer'], $this->opts['nofollow'], $this->opts['newtab_label'] );
		$icon = $this->opts['icon']
			? '<svg class="swbvp-icon" aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24"><path fill="currentColor" d="M5 3.5A2.5 2.5 0 0 1 7.5 1H20v18H7.5a1 1 0 0 0 0 2H20v2H7.5A4.5 4.5 0 0 1 3 18.5v-14A1 1 0 0 1 5 3.5Zm2.5-.5a.5.5 0 0 0-.5.5v13.55A4.5 4.5 0 0 1 7.5 17H18V3H7.5Z"/></svg>'
			: '';
		return '<a href="' . self::esc_url( $this->links->url( $ref ) ) . '" class="swbvp-ref" data-swbvp="' . self::esc_attr( SWBVP_Links::key( $ref ) ) . '"' . $a['attrs'] . '>' . $inner . $icon . $a['sr'] . '</a>';
	}

	/**
	 * Plain-text view of a raw run, with byte maps back to the raw string.
	 * Entities are decoded; <sup>/</sup> tags (joined ordinals), soft hyphens, zero-width spaces and BOMs are dropped;
	 * placeholders stay as they are.
	 *
	 * @param string $raw Raw run.
	 * @return array [plain|null, start map|null, end map|null]
	 */
	private function project( $raw ) {
		if ( false === strpos( $raw, '&' ) && false === strpos( $raw, '<' ) && ! preg_match( '/\xC2\xAD|\xE2\x80\x8B|\xEF\xBB\xBF/', $raw ) ) {
			return array( $raw, null, null );
		}
		$plain = '';
		$smap  = array();
		$emap  = array();
		$len   = strlen( $raw );
		$pos   = 0;
		$drop  = array( "\xC2\xAD", "\xE2\x80\x8B", "\xEF\xBB\xBF" );
		while ( $pos < $len ) {
			$r = preg_match( '~\G(?:&(?:#\d{1,7}|#[xX][0-9a-fA-F]{1,6}|[a-zA-Z][a-zA-Z0-9]{1,31});|</?sup\b[^>]*>|\xC2\xAD|\xE2\x80\x8B|\xEF\xBB\xBF)~', $raw, $m, 0, $pos );
			if ( false === $r ) {
				return array( null, null, null );
			}
			if ( $r ) {
				$tok = $m[0];
				if ( '<' === $tok[0] || in_array( $tok, $drop, true ) ) {
					$rep = '';
				} else {
					$rep = html_entity_decode( $tok, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( in_array( $rep, $drop, true ) ) {
						$rep = '';
					}
				}
				$rl = strlen( $rep );
				for ( $q = 0; $q < $rl; $q++ ) {
					$smap[] = $pos;
					$emap[] = $pos + strlen( $tok );
				}
				$plain .= $rep;
				$pos   += strlen( $tok );
				continue;
			}
			$next = strcspn( $raw, "&<\xC2\xE2\xEF", $pos + 1 ) + 1;
			$seg  = substr( $raw, $pos, $next );
			$sl   = strlen( $seg );
			for ( $q = 0; $q < $sl; $q++ ) {
				$smap[] = $pos + $q;
				$emap[] = $pos + $q + 1;
			}
			$plain .= $seg;
			$pos   += $sl;
		}
		return array( $plain, $smap, $emap );
	}

	/**
	 * Escape a URL for an attribute.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function esc_url( $url ) {
		return function_exists( 'esc_url' ) ? esc_url( $url ) : htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Escape an attribute value.
	 *
	 * @param string $s Value.
	 * @return string
	 */
	private static function esc_attr( $s ) {
		return function_exists( 'esc_attr' ) ? esc_attr( $s ) : htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
	}
}
