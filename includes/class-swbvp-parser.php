<?php
/**
 * Finds Bible references in plain text.
 *
 * Rules (see readme FAQ "Which references are recognised?"):
 * - Book names and common abbreviations, capitalised as written (an option allows any casing).
 * - Numbered books with 1/2/3, 1st/2nd/3rd, I/II/III or First/Second/Third.
 * - Chapter and verse with ":" or ".", or "v."/"vv."; ranges with a hyphen or en dash; lists with ";" and ",".
 * - Every chapter and verse is checked against the chosen translation's versification.
 * - Chapter-only references ("Psalm 23") are optional; for names that are also everyday words
 *   (Job, Acts, Mark, Numbers, Judges, Song) a chapter-only reference must end at punctuation or the end of the text.
 * - Two-letter abbreviations and abbreviations that are also words (Ex, Jn, Col, Dan ...) need a verse.
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reference parser. Works on UTF-8 plain text and returns byte offsets.
 */
class SWBVP_Parser {

	/**
	 * Books without a number. Flags after ":" - v = needs a verse, a = everyday word (strict chapter-only rule).
	 *
	 * @var array
	 */
	private static $plain_books = array(
		'GEN' => array( 'Genesis', 'Gen', 'Gn:v', 'Ge:v' ),
		'EXO' => array( 'Exodus', 'Exod', 'Exo', 'Ex:v' ),
		'LEV' => array( 'Leviticus', 'Lev', 'Lv:v' ),
		'NUM' => array( 'Numbers:a', 'Num', 'Nm:v' ),
		'DEU' => array( 'Deuteronomy', 'Deut', 'Deu', 'Dt:v' ),
		'JOS' => array( 'Joshua', 'Josh', 'Jsh:v' ),
		'JDG' => array( 'Judges:a', 'Judg', 'Jdg', 'Jdgs' ),
		'RUT' => array( 'Ruth', 'Rth:v' ),
		'EZR' => array( 'Ezra', 'Ezr' ),
		'NEH' => array( 'Nehemiah', 'Neh' ),
		'EST' => array( 'Esther', 'Esth', 'Est:v' ),
		'JOB' => array( 'Job:a', 'Jb:v' ),
		'PSA' => array( 'Psalms', 'Psalm', 'Pss', 'Psa', 'Pslm', 'Psm:v', 'Ps' ),
		'PRO' => array( 'Proverbs', 'Prov', 'Prv', 'Pro:v' ),
		'ECC' => array( 'Ecclesiastes', 'Eccles', 'Eccl', 'Ecc', 'Qoh' ),
		'SOL' => array( 'Song of Solomon', 'Song of Songs', 'Song of Sol', 'Song:v', 'Songs:v', 'Canticles', 'Cant:v', 'SoS:v' ),
		'ISA' => array( 'Isaiah', 'Isa' ),
		'JER' => array( 'Jeremiah', 'Jer' ),
		'LAM' => array( 'Lamentations', 'Lam' ),
		'EZE' => array( 'Ezekiel', 'Ezek', 'Eze', 'Ezk' ),
		'DAN' => array( 'Daniel', 'Dan:v', 'Dn:v' ),
		'HOS' => array( 'Hosea', 'Hos' ),
		'JOE' => array( 'Joel', 'Jl:v' ),
		'AMO' => array( 'Amos' ),
		'OBA' => array( 'Obadiah', 'Obad' ),
		'JON' => array( 'Jonah', 'Jon:v', 'Jnh' ),
		'MIC' => array( 'Micah', 'Mic:v' ),
		'NAH' => array( 'Nahum', 'Nah:v' ),
		'HAB' => array( 'Habakkuk', 'Hab' ),
		'ZEP' => array( 'Zephaniah', 'Zeph', 'Zep' ),
		'HAG' => array( 'Haggai', 'Hag' ),
		'ZEC' => array( 'Zechariah', 'Zech', 'Zec' ),
		'MAL' => array( 'Malachi', 'Mal' ),
		'MAT' => array( 'Matthew', 'Matt', 'Mat:v', 'Mt:v' ),
		'MAR' => array( 'Mark:a', 'Mrk', 'Mk:v' ),
		'LUK' => array( 'Luke', 'Luk', 'Lk:v', 'Lu:v' ),
		'JOH' => array( 'John', 'Jhn', 'Joh', 'Jn:v', 'Jno:v' ),
		'ACT' => array( 'Acts:a', 'Ac:v' ),
		'ROM' => array( 'Romans', 'Rom', 'Rm:v', 'Ro:v' ),
		'GAL' => array( 'Galatians', 'Gal' ),
		'EPH' => array( 'Ephesians', 'Ephes', 'Eph' ),
		'PHI' => array( 'Philippians', 'Phil', 'Php' ),
		'COL' => array( 'Colossians', 'Col:v' ),
		'TIT' => array( 'Titus', 'Tit' ),
		'PHM' => array( 'Philemon', 'Philem', 'Phlm', 'Phm' ),
		'HEB' => array( 'Hebrews', 'Heb' ),
		'JAM' => array( 'James', 'Jas', 'Jm:v', 'Jam:v' ),
		'JUD' => array( 'Jude' ),
		'REV' => array( 'Revelation', 'Revelations', 'Rev:v', 'Re:v', 'Apocalypse:v' ),
	);

	/**
	 * Numbered books: names that need 1/2/3 in front, and the code for each number.
	 *
	 * @var array
	 */
	private static $numbered_books = array(
		array(
			'codes' => array( 1 => '1SA', 2 => '2SA' ),
			'names' => array( 'Samuel', 'Sam', 'Sa:v', 'Sm:v' ),
		),
		array(
			'codes' => array( 1 => '1KI', 2 => '2KI' ),
			'names' => array( 'Kings', 'Kgs', 'Kin', 'Ki:v', 'Kg:v' ),
		),
		array(
			'codes' => array( 1 => '1CH', 2 => '2CH' ),
			'names' => array( 'Chronicles', 'Chron', 'Chr', 'Ch:v' ),
		),
		array(
			'codes' => array( 1 => '1CO', 2 => '2CO' ),
			'names' => array( 'Corinthians', 'Cor', 'Co:v' ),
		),
		array(
			'codes' => array( 1 => '1TH', 2 => '2TH' ),
			'names' => array( 'Thessalonians', 'Thess', 'Thes', 'Th:v' ),
		),
		array(
			'codes' => array( 1 => '1TI', 2 => '2TI' ),
			'names' => array( 'Timothy', 'Tim', 'Ti:v', 'Tm:v' ),
		),
		array(
			'codes' => array( 1 => '1PE', 2 => '2PE' ),
			'names' => array( 'Peter', 'Pet', 'Pt:v', 'Pe:v' ),
		),
		array(
			'codes' => array( 1 => '1JO', 2 => '2JO', 3 => '3JO' ),
			'names' => array( 'John', 'Jhn', 'Joh', 'Jn', 'Jo:v' ),
		),
	);

	/**
	 * Translation used for validation.
	 *
	 * @var SWBVP_Bible
	 */
	private $bible;

	/**
	 * Accept any casing.
	 *
	 * @var bool
	 */
	private $caseless;

	/**
	 * Accept chapter-only references.
	 *
	 * @var bool
	 */
	private $chapter_only;

	/**
	 * Compiled ignore-list pattern or ''.
	 *
	 * @var string
	 */
	private $ignore_re = '';

	/**
	 * Compiled ignore-list patterns (chunked) and plain phrases for a stripos() fallback.
	 *
	 * @var array
	 */
	private $ignore_res = array();

	/**
	 * Ignore phrases that could not be compiled (matched with stripos).
	 *
	 * @var string[]
	 */
	private $ignore_plain = array();

	/**
	 * Compiled head pattern.
	 *
	 * @var string
	 */
	private $head_re;

	/**
	 * Lookup: lower-cased name => list of [code-or-group, flags, numbered(bool)].
	 *
	 * @var array
	 */
	private $lookup = array();

	const SP   = '[ \t\x{00A0}\x{202F}\x{2002}-\x{200A}]';
	const DASH = '(?:-|\x{2010}|\x{2011}|\x{2012}|\x{2013}|\x{2212})';

	/**
	 * Full book names (lower case). After a full name a full stop ends a sentence ("Thanks to John. 3 people came"),
	 * so "Name. N" is accepted only with a verse; after an abbreviation ("Gen. 1") the full stop is part of it.
	 *
	 * @var string[]
	 */
	const FULL_NAMES = array( 'genesis', 'exodus', 'leviticus', 'numbers', 'deuteronomy', 'joshua', 'judges', 'ruth', 'samuel', 'kings', 'chronicles', 'ezra', 'nehemiah', 'esther', 'job', 'psalms', 'psalm', 'proverbs', 'ecclesiastes', 'song of solomon', 'song of songs', 'song', 'songs', 'canticles', 'isaiah', 'jeremiah', 'lamentations', 'ezekiel', 'daniel', 'hosea', 'joel', 'amos', 'obadiah', 'jonah', 'micah', 'nahum', 'habakkuk', 'zephaniah', 'haggai', 'zechariah', 'malachi', 'matthew', 'mark', 'luke', 'john', 'acts', 'romans', 'corinthians', 'galatians', 'ephesians', 'philippians', 'colossians', 'thessalonians', 'timothy', 'titus', 'philemon', 'hebrews', 'james', 'peter', 'jude', 'revelation', 'revelations', 'apocalypse' );

	/**
	 * Words that number things in a list ("Week 1 John 3:16" is week one, not First John).
	 *
	 * @var string
	 */
	const NUMBERING_WORDS = '(?:day|week|lesson|session|part|step|unit|module|study|chapter|grade|room|no\.?|number|#|year|level|page|track|episode|sermon|talk|series|class|group|reading|devotion|devotional|advent|lent|easter|epiphany|pentecost|trinity|christmas|proper|sunday|hymn|song|question|note|point|item|p\.|q\.|pp\.|vol\.?|volume|round|table)';

	/**
	 * Anchored copy of the head pattern (for "does a reference start exactly here?").
	 *
	 * @var string
	 */
	private $head_at_re;

	/**
	 * Ordinal + book name with no chapter needed ("2 Samuel and ..."), anchored.
	 *
	 * @var string
	 */
	private $book_at_re;

	/**
	 * Constructor.
	 *
	 * @param SWBVP_Bible $bible Translation used for validation.
	 * @param array       $opts  caseless (bool), chapter_only (bool), ignore (string[]).
	 */
	public function __construct( SWBVP_Bible $bible, array $opts = array() ) {
		$this->bible        = $bible;
		$this->caseless     = ! empty( $opts['caseless'] );
		$this->chapter_only = ! isset( $opts['chapter_only'] ) || ! empty( $opts['chapter_only'] );
		$names              = array();
		foreach ( self::$plain_books as $code => $list ) {
			foreach ( $list as $item ) {
				$parts                         = explode( ':', $item );
				$names[ $parts[0] ]            = true;
				$this->lookup[ $parts[0] ][] = array( $code, isset( $parts[1] ) ? $parts[1] : '', false );
			}
		}
		foreach ( self::$numbered_books as $gi => $group ) {
			foreach ( $group['names'] as $item ) {
				$parts                         = explode( ':', $item );
				$names[ $parts[0] ]            = true;
				$this->lookup[ $parts[0] ][] = array( $gi, isset( $parts[1] ) ? $parts[1] : '', true );
			}
		}
		$names = array_keys( $names );
		usort(
			$names,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$alts = array();
		foreach ( $names as $n ) {
			$alts[] = str_replace( ' ', self::SP . '+', preg_quote( $n, '/' ) );
		}
		if ( $this->caseless ) {
			$lk = array();
			foreach ( $this->lookup as $k => $v ) {
				$lc = strtolower( $k );
				$lk[ $lc ] = isset( $lk[ $lc ] ) ? array_merge( $lk[ $lc ], $v ) : $v;
			}
			$this->lookup = $lk;
		}
		$sp            = self::SP;
		$flags         = 'u' . ( $this->caseless ? 'i' : '' );
		$ords          = '(?:(?P<ord>[123](?:st|nd|rd)?)' . $sp . '*|(?P<ordw>III|II|I|iii|ii|i|First|Second|Third|first|second|third)' . $sp . '+)?';
		$body          = $ords
			. '(?P<book>' . implode( '|', $alts ) . ')'
			. '(?![\p{L}])'
			// Separator: ". " (abbreviation), spaces, a line break, or nothing before "3:16" ("John3:16").
			. '(?P<sep>\.' . $sp . '*|,' . $sp . '*(?=[cC]h)|' . $sp . '*\R' . $sp . '*|' . $sp . '+|(?=\d{1,3}:\d))'
			// Optional "chapter" word ("John chapter 3 verse 16", "John, chapter 3, verse 16").
			. '(?P<chw>(?i:chapter|chap\.?|ch\.)' . $sp . '+)?'
			. '(?=[1-9])';
		$this->head_re    = '/(?<![\p{L}\p{N}_\-\/@#=])' . $body . '/' . $flags;
		$this->head_at_re = '/\G(?<![\p{L}\p{N}_\-\/@#=])' . $body . '/' . $flags;
		$this->book_at_re = '/\G(?:[123](?:st|nd|rd)?' . $sp . '*|(?:III|II|I|First|Second|Third|first|second|third)' . $sp . '+)(?:' . implode( '|', $alts ) . ')(?![\p{L}])/' . $flags;

		if ( ! empty( $opts['ignore'] ) && is_array( $opts['ignore'] ) ) {
			$phrases = array();
			$total   = 0;
			foreach ( $opts['ignore'] as $phrase ) {
				$phrase = trim( (string) $phrase );
				if ( '' !== $phrase && strlen( $phrase ) <= 200 && $total + strlen( $phrase ) <= 20000 ) {
					$phrases[] = $phrase;
					$total    += strlen( $phrase );
				}
			}
			$this->compile_ignore( $phrases );
		}
	}

	/**
	 * Build the ignore-list patterns: chunks of 25 phrases, each compile-checked; a chunk that fails is split,
	 * and a single phrase that still fails is matched with stripos() instead. Nothing here ever emits a warning.
	 *
	 * @param string[] $phrases Phrases.
	 */
	private function compile_ignore( array $phrases ) {
		if ( ! $phrases ) {
			return;
		}
		if ( count( $phrases ) > 25 ) {
			foreach ( array_chunk( $phrases, 25 ) as $chunk ) {
				$this->compile_ignore( $chunk );
			}
			return;
		}
		$parts = array();
		foreach ( $phrases as $phrase ) {
			$parts[] = preg_replace( '/\\\\?\s+/', '[\s\x{00A0}]+', preg_quote( $phrase, '/' ) );
		}
		$re = '/(?<![\p{L}\p{N}])(?:' . implode( '|', $parts ) . ')(?![\p{L}\p{N}])(?![:.]\d)/iu';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a compile check; a bad pattern must never warn on every page.
		if ( false !== @preg_match( $re, '' ) && PREG_NO_ERROR === preg_last_error() ) {
			$this->ignore_res[] = $re;
			return;
		}
		if ( count( $phrases ) > 1 ) {
			$half = (int) ceil( count( $phrases ) / 2 );
			$this->compile_ignore( array_slice( $phrases, 0, $half ) );
			$this->compile_ignore( array_slice( $phrases, $half ) );
			return;
		}
		$this->ignore_plain[] = $phrases[0];
	}

	/**
	 * Byte ranges covered by the ignore list.
	 *
	 * @param string $text Text.
	 * @return array List of [start, end].
	 */
	private function ignore_ranges( $text ) {
		$ranges = array();
		foreach ( $this->ignore_res as $re ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failure here must stay silent; the list then simply does not apply.
			$n = @preg_match_all( $re, $text, $im, PREG_OFFSET_CAPTURE );
			if ( $n ) {
				foreach ( $im[0] as $hit ) {
					$ranges[] = array( $hit[1], $hit[1] + strlen( $hit[0] ) );
				}
			}
		}
		foreach ( $this->ignore_plain as $phrase ) {
			$pos = 0;
			while ( false !== ( $pos = stripos( $text, $phrase, $pos ) ) ) {
				$ranges[] = array( $pos, $pos + strlen( $phrase ) );
				$pos     += strlen( $phrase );
			}
		}
		return $ranges;
	}

	/**
	 * Find all references in a plain-text string.
	 *
	 * @param string $text UTF-8 text.
	 * @return array List of matches: start, end (byte offsets), ref (b, c, v, c2, v2).
	 */
	public function find( $text ) {
		$out = array();
		if ( '' === $text || ! preg_match( '/\d/', $text ) ) {
			return $out;
		}
		$len    = strlen( $text );
		$offset = 0;
		$guard  = 0;
		while ( $offset < $len && $guard++ < 1000000 ) { // The offset always moves forward; the guard is only a safety net.
			if ( ! preg_match( $this->head_re, $text, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
				break;
			}
			$start = $m[0][1];
			$ord   = isset( $m['ord'] ) ? $m['ord'][0] : '';
			// "Week 1 John 3:16", "Lesson 2 Kings": a numbering word makes the digit a list number, not the book's.
			if ( '' !== $ord && $start > 0 && preg_match( '/(?<![\p{L}])' . self::NUMBERING_WORDS . self::SP . '+$/iu', substr( $text, max( 0, $start - 24 ), $start - max( 0, $start - 24 ) ) ) ) {
				$offset = $start + strlen( $ord );
				continue;
			}
			$before = substr( $text, max( 0, $start - 24 ), $start - max( 0, $start - 24 ) );
			if ( '' === $ord && '' === ( isset( $m['ordw'] ) ? $m['ordw'][0] : '' ) && $this->is_numbered_name( $m )
				&& preg_match( '/(?<![\p{N}.,:\-])[04-9]' . self::SP . '+$/u', $before ) ) {
				// "4 John 1", "0 John 3:16": a stray number before a numbered book is not the Gospel of John.
				$offset = $m['book'][1] + strlen( $m['book'][0] );
				continue;
			}
			if ( preg_match( '/(?<![\p{L}])(?:Letter|Additions|Prayer|Rest|Song|Wisdom|Testament)' . self::SP . '+(?:of|to)' . self::SP . '+(?:the' . self::SP . '+)?$/iu', $before ) ) {
				// "Letter of Jeremiah 6:1", "Additions to Daniel 3:25": Apocrypha, not the canonical book.
				$offset = $m['book'][1] + strlen( $m['book'][0] );
				continue;
			}
			$found = $this->parse_at( $text, $m );
			if ( null === $found ) {
				if ( $this->is_numbered_name( $m ) ) {
					// "3 John 15" (ESV numbering) is not a reference in this translation; never fall back to "John 15".
					$offset = $m['book'][1] + strlen( $m['book'][0] );
				} else {
					// Try again one character later ("2 Romans 8:28" -> "Romans 8:28").
					$offset = $start + 1; // Book names and ordinals are ASCII, so this stays on a character boundary.
				}
				continue;
			}
			foreach ( $found as $f ) {
				$out[] = $f;
			}
			$last   = end( $found );
			$offset = $last['end'];
		}
		$ranges = $out && ( $this->ignore_res || $this->ignore_plain ) ? $this->ignore_ranges( $text ) : array();
		if ( $ranges ) {
			$out = array_values(
				array_filter(
					$out,
					function ( $f ) use ( $ranges ) {
						foreach ( $ranges as $r ) {
							if ( $f['start'] < $r[1] && $f['end'] > $r[0] ) {
								return false;
							}
						}
						return true;
					}
				)
			);
		}
		return $out;
	}

	/**
	 * Parse one reference string (shortcode use): lenient casing, chapter-only allowed.
	 *
	 * @param string $s Reference, e.g. "John 3:16-18" or a key "JOH.3.16-3.18".
	 * @return array|null Reference.
	 */
	public static function parse_one( $s, SWBVP_Bible $bible ) {
		$s = trim( (string) $s );
		$k = SWBVP_Links::from_key( $s, $bible );
		if ( $k ) {
			return $k;
		}
		$p = new self(
			$bible,
			array(
				'caseless'     => true,
				'chapter_only' => true,
			)
		);
		$f = $p->find( $s );
		return $f ? $f[0]['ref'] : null;
	}

	/**
	 * Resolve the book and parse the head reference plus any list that follows.
	 *
	 * @param string $text Text.
	 * @param array  $m    Head match (offset capture).
	 * @return array|null
	 */
	private function parse_at( $text, $m ) {
		$book_s = $m['book'][0];
		$key    = $this->caseless ? strtolower( $book_s ) : $book_s;
		$key    = (string) preg_replace( '/[\s\x{00A0}\x{202F}\x{2002}-\x{200A}]+/u', ' ', $key );
		if ( ! isset( $this->lookup[ $key ] ) ) {
			return null;
		}
		$full_stop = isset( $m['sep'] ) && '' !== $m['sep'][0] && '.' === $m['sep'][0][0] && in_array( strtolower( $key ), self::FULL_NAMES, true );
		$num = $this->ordinal( $m );
		if ( false === $num ) {
			return null;
		}
		$code  = null;
		$flags = '';
		foreach ( $this->lookup[ $key ] as $cand ) {
			if ( $num > 0 && $cand[2] && isset( self::$numbered_books[ $cand[0] ]['codes'][ $num ] ) ) {
				$code  = self::$numbered_books[ $cand[0] ]['codes'][ $num ];
				$flags = $cand[1];
				break;
			}
			if ( 0 === $num && ! $cand[2] ) {
				$code  = $cand[0];
				$flags = $cand[1];
				break;
			}
		}
		if ( null === $code || ! $this->bible->has_book( $code ) ) {
			return null;
		}
		$single = ( 1 === $this->bible->chapters( $code ) );
		$pos    = $m[0][1] + strlen( $m[0][0] );
		$head   = $this->spec( $text, $pos, $code, $single, null );
		if ( null === $head ) {
			return null;
		}
		$is_chapter_ref = ( 0 === $head['ref']['v'] );
		// "Thanks to John. 3 volunteers": after a full name, a full stop ends the sentence unless a verse follows.
		if ( $full_stop && ( $is_chapter_ref || $head['bare'] || $single && ! $head['colon'] ) ) {
			return null;
		}
		if ( $is_chapter_ref ) {
			if ( ! $this->chapter_only || false !== strpos( $flags, 'v' ) ) {
				return null;
			}
			if ( false !== strpos( $flags, 'a' ) && ! $this->terminal( $text, $head['end'] ) ) {
				return null;
			}
			if ( $this->unit_follows( $text, $head['end'] ) ) {
				return null;
			}
		}
		if ( $this->time_follows( $text, $head['end'] ) ) {
			return null;
		}
		if ( ( $is_chapter_ref || $head['bare'] ) && $this->thousands_follow( $text, $head['end'] ) ) {
			return null; // "Acts 2,000 years ago".
		}
		$head['start'] = $m[0][1];
		$found         = array( $head );
		// Lists: "; 4:2", ", 5", "; 14:1".
		$prev  = $head['ref'];
		$p     = $head['end'];
		$guard = 0;
		while ( $guard++ < 50 && preg_match( '/\G' . self::SP . '*([;,])' . self::SP . '*(?=\d)/u', $text, $sm, 0, $p ) ) {
			$q = $p + strlen( $sm[0] );
			if ( ',' === $sm[1] && 0 === $prev['v'] && ! $single && 1 === strlen( $sm[0] ) ) {
				break; // "John 3,16" (continental verse style): the chapter stands, the number after the comma is not a list item.
			}
			if ( $this->book_starts_at( $text, $q ) ) {
				break;
			}
			$item = $this->spec( $text, $q, $code, $single, array( $sm[1], $prev ) );
			if ( null === $item ) {
				break;
			}
			if ( 0 === $item['ref']['v'] && ( ! $this->chapter_only || false !== strpos( $flags, 'v' ) ) ) {
				break;
			}
			if ( $item['bare'] && ( $this->unit_follows( $text, $item['end'] ) || $this->thousands_follow( $text, $item['end'] ) ) ) {
				break;
			}
			// "John 3:16, 2 friends told me": a bare number after a comma must end the list or be followed by punctuation,
			// a dash, "and"/"&", "ff" or a translation tag; never by an ordinary word.
			if ( ',' === $sm[1] && ! $item['colon'] && ! $this->list_end( $text, $item['end'] ) ) {
				break;
			}
			if ( $this->time_follows( $text, $item['end'] ) ) {
				break;
			}
			$item['start'] = $q;
			$found[]       = $item;
			$prev          = $item['ref'];
			$p             = $item['end'];
		}
		return $found;
	}

	/**
	 * The book number from the ordinal: 0 = none, 1-3, or false when malformed ("1nd").
	 *
	 * @param array $m Match.
	 * @return int|false
	 */
	private function ordinal( $m ) {
		$o = isset( $m['ord'] ) ? $m['ord'][0] : '';
		$w = isset( $m['ordw'] ) ? $m['ordw'][0] : '';
		if ( '' === $o && '' === $w ) {
			return 0;
		}
		if ( '' !== $o ) {
			$n = (int) $o[0];
			$s = strtolower( substr( $o, 1 ) );
			if ( '' !== $s && $s !== array( 1 => 'st', 2 => 'nd', 3 => 'rd' )[ $n ] ) {
				return false;
			}
			return $n;
		}
		$map = array(
			'i'      => 1,
			'ii'     => 2,
			'iii'    => 3,
			'first'  => 1,
			'second' => 2,
			'third'  => 3,
		);
		$lw  = strtolower( $w );
		if ( ! $this->caseless && ! in_array( $w, array( 'I', 'II', 'III', 'First', 'Second', 'Third', 'first', 'second', 'third' ), true ) ) {
			return false; // "i John 1:9": a lowercase roman numeral is not accepted as an ordinal (and never falls back to the Gospel).
		}
		return isset( $map[ $lw ] ) ? $map[ $lw ] : false;
	}

	/**
	 * Parse chapter/verse at $pos.
	 *
	 * @param string     $text   Text.
	 * @param int        $pos    Byte offset (a digit).
	 * @param string     $code   Book code.
	 * @param bool       $single Single-chapter book.
	 * @param array|null $cont   null for the head, or [separator, previous ref] for a list item.
	 * @return array|null { end, ref, bare }
	 */
	private function spec( $text, $pos, $code, $single, $cont ) {
		$sp   = self::SP;
		$dash = self::DASH;
		$n    = '[1-9]\d{0,2}';
		$vsep = '(?::' . $sp . '*|' . $sp . '+:' . $sp . '*|\.|,?' . $sp . '*(?i:vv|vss|vs|v|verses|verse|ver)\.?' . $sp . '*)';
		// A range: hyphen or en dash (spaces allowed), or an em dash with no spaces ("3:16—18").
		$rdash = '(?:' . $sp . '?' . $dash . $sp . '?|\x{2014})';
		$re    = '/\G(?P<a>' . $n . ')(?:(?P<aff>ff?)(?![\p{L}])|' . $vsep . '(?P<b>' . $n . ')(?P<ab>[ab]|ff?)?)?'
			. '(?P<rng>' . $rdash . '(?P<x>' . $n . ')(?:[:.](?P<y>' . $n . '))?(?P<xab>[ab]|ff?)?)?/u';
		if ( ! preg_match( $re, $text, $m, 0, $pos ) ) {
			return null;
		}
		$a    = (int) $m['a'];
		$b    = isset( $m['b'] ) && '' !== $m['b'] ? (int) $m['b'] : null;
		$x    = isset( $m['x'] ) && '' !== $m['x'] ? (int) $m['x'] : null;
		$y    = isset( $m['y'] ) && '' !== $m['y'] ? (int) $m['y'] : null;
		$rng  = isset( $m['rng'] ) ? strlen( $m['rng'] ) : 0;
		$sep  = $cont ? $cont[0] : '';
		$prev = $cont ? $cont[1] : null;
		// "Call John 21 555 1234": two more groups of digits make a phone number, not a reference ("Romans 8:28 365 days" is fine).
		if ( preg_match( '/\G' . $sp . '+\d{3}' . $sp . '+\d{3,4}(?!\d)/u', $text, $mm, 0, $pos + strlen( $m[0] ) ) ) {
			return null;
		}
		// "Contact John 9:30-10:30": office hours, not a cross-chapter range.
		if ( null !== $b && null !== $y && $a <= 12 && $x <= 12 && $x > $a && in_array( $b, array( 15, 30, 45 ), true ) && in_array( $y, array( 15, 30, 45 ), true ) ) {
			return null;
		}
		// Try with the range first, then without it ("John 3:16 - 3 reasons" keeps "John 3:16").
		$tries = array();
		if ( null !== $x ) {
			$tries[] = array( $x, $y, $pos + strlen( $m[0] ) );
		}
		$tries[] = array( null, null, $pos + strlen( $m[0] ) - $rng );
		foreach ( $tries as $t ) {
			// Boundary: the reference must not run into a word, number or decimal.
			if ( $this->runs_on( $text, $t[2] ) ) {
				continue;
			}
			$ref = $this->shape( $code, $single, $a, $b, $t[0], $t[1], $sep, $prev );
			if ( null === $ref ) {
				continue;
			}
			$ref = $this->fit( $ref );
			if ( null !== $ref ) {
				return array(
					'end'   => $t[2],
					'ref'   => $ref,
					'bare'  => ( null === $b ) && ! $single,
					'colon' => null !== $b,
				);
			}
		}
		return null;
	}

	/**
	 * Make a reference fit this translation: a verse range that runs past the end of its chapter is cut at the
	 * last verse ("John 3:36-38" -> 3:36); in the WEB, Romans 16:25-27 (the closing doxology) is at Romans 14:24-26.
	 * Returns null when the start itself does not exist.
	 *
	 * @param array $r Reference.
	 * @return array|null
	 */
	private function fit( array $r ) {
		if ( 'ROM' === $r['b'] && 16 === $r['c'] && 16 === $r['c2'] && $r['v'] >= 25 && $r['v2'] <= 27
			&& 25 === $this->bible->verses( 'ROM', 16 ) && 26 === $this->bible->verses( 'ROM', 14 ) ) {
			$r['c']  = 14;
			$r['c2'] = 14;
			$r['v']  = $r['v'] - 1;
			$r['v2'] = $r['v2'] - 1;
		}
		if ( SWBVP_Links::valid( $r, $this->bible ) ) {
			return $r;
		}
		if ( $r['v'] > 0 && $r['c'] >= 1 && $r['c'] <= $this->bible->chapters( $r['b'] ) && $r['v'] <= $this->bible->verses( $r['b'], $r['c'] ) ) {
			// The start is real; only the end overshoots.
			if ( $r['c2'] === $r['c'] && $r['v2'] > $r['v'] ) {
				$r['v2'] = $this->bible->verses( $r['b'], $r['c'] );
				return SWBVP_Links::valid( $r, $this->bible ) ? $r : null;
			}
			if ( $r['c2'] > $r['c'] && $r['c2'] <= $this->bible->chapters( $r['b'] ) && $r['v2'] > $this->bible->verses( $r['b'], $r['c2'] ) ) {
				$r['v2'] = $this->bible->verses( $r['b'], $r['c2'] );
				return SWBVP_Links::valid( $r, $this->bible ) ? $r : null;
			}
		}
		return null;
	}

	/**
	 * Turn the numbers of a reference into b, c, v, c2, v2 (null when the shape is not allowed).
	 *
	 * @param string     $code   Book code.
	 * @param bool       $single Single-chapter book.
	 * @param int        $a      First number.
	 * @param int|null   $b      Number after ":" / "." / "v.".
	 * @param int|null   $x      Number after the dash.
	 * @param int|null   $y      Number after the dash and ":".
	 * @param string     $sep    List separator before this item ('' for the head).
	 * @param array|null $prev   Previous item in the list.
	 * @return array|null
	 */
	private function shape( $code, $single, $a, $b, $x, $y, $sep, $prev ) {
		if ( 0 === $b || 0 === $a ) {
			return null;
		}
		if ( null !== $b ) {
			// chapter:verse [- verse | - chapter:verse].
			$c  = $a;
			$v  = $b;
			$c2 = ( null !== $y ) ? $x : $c;
			$v2 = ( null === $x ) ? $v : ( null !== $y ? $y : $x );
		} elseif ( $single ) {
			// "Jude 3", "Jude 3-5", list "Jude 3, 5": verses of chapter 1.
			if ( null !== $y ) {
				return null;
			}
			$c  = 1;
			$v  = $a;
			$c2 = 1;
			$v2 = ( null === $x ) ? $a : $x;
		} elseif ( $prev && ',' === $sep && $prev['v'] > 0 ) {
			// "John 3:16, 18" - a verse in the chapter where the previous item ended.
			$c  = $prev['c2'];
			$v  = $a;
			$c2 = ( null !== $y ) ? $x : $c;
			$v2 = ( null === $x ) ? $v : ( null !== $y ? $y : $x );
		} elseif ( null !== $y ) {
			// "Genesis 1-2:3": from the start of chapter 1 to 2:3.
			if ( null === $x || $x <= $a ) {
				return null;
			}
			$c  = $a;
			$v  = 1;
			$c2 = $x;
			$v2 = $y;
		} else {
			// Chapter only, or a chapter range ("Psalm 23", "Genesis 1-3").
			if ( null !== $x && $x <= $a ) {
				return null;
			}
			$c  = $a;
			$v  = 0;
			$c2 = ( null === $x ) ? $a : $x;
			$v2 = 0;
		}
		return array(
			'b'  => $code,
			'c'  => $c,
			'v'  => $v,
			'c2' => $c2,
			'v2' => $v2,
		);
	}

	/**
	 * Does the text at $pos continue the token (letter, digit, decimal, time, percent)?
	 * A colon at the very end of the text also runs on: the verse is in the next piece of HTML ("John 3:<b>16</b>").
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function runs_on( $text, $pos ) {
		if ( $pos >= strlen( $text ) ) {
			return false;
		}
		return (bool) preg_match( '/\G(?:[\p{L}\p{N}_%\x{00B0}]|[:.]\d|:' . self::SP . '*$|' . self::DASH . '\d|\x{2014}\d)/u', $text, $mm, 0, $pos );
	}

	/**
	 * Is the reference followed by the end of the text or by punctuation?
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function terminal( $text, $pos ) {
		if ( $pos >= strlen( $text ) ) {
			return true;
		}
		return (bool) preg_match( '/\G(?:,(?!\d{3}(?!\d))|[.;:!?)\]}"\'\x{201D}\x{2019}\x{00BB}\x{2026}]|' . self::SP . '*(?:\R|$)|' . self::SP . '+' . self::DASH . self::SP . ')/u', $text, $mm, 0, $pos );
	}

	/**
	 * Is the number followed by a thousands group ("2,000")?
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function thousands_follow( $text, $pos ) {
		return (bool) preg_match( '/\G,\d{3}(?!\d)/', $text, $mm, 0, $pos );
	}

	/**
	 * May a bare list number end here ("John 3:16, 18." yes; "John 3:16, 2 friends" no)?
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function list_end( $text, $pos ) {
		if ( $this->terminal( $text, $pos ) ) {
			return true;
		}
		return (bool) preg_match( '/\G' . self::SP . '*(?:' . self::DASH . '|&|and(?![\p{L}])|ff?(?![\p{L}])|\(?(?:WEB|KJV|NIV|ESV|NKJV|NLT|NASB|NRSV|NRSVue|RSV|CSB|HCSB|ASV|AMP|MSG|BSB|LSB|NET|CEV|GNT|GNB|NIrV|TLB|YLT|DRA)(?![\p{L}]))/u', $text, $mm, 0, $pos );
	}

	/**
	 * Is the number followed by a unit word ("Acts 2 people", "Psalm 23 percent")?
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function unit_follows( $text, $pos ) {
		return (bool) preg_match( '/\G' . self::SP . '+(?:percent|per cent|years?|yrs?|months?|weeks?|days?|hours?|hrs?|minutes?|mins?|seconds?|secs?|times|people|persons|men|women|children|kids|points?|pts|goals?|miles?|km|kg|lbs?|pounds|dollars|rand|euros?|members|copies|pages|chapters|degrees|feet|ft|inches|cm|mm|metres|meters|kilometres|kilometers|million|billion|thousand|hundred|dozen|o\'clock)(?![\p{L}])/iu', $text, $mm, 0, $pos );
	}

	/**
	 * Is the number followed by a clock word ("Mark 6:30 pm", "Mark 7:30 sharp")?
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function time_follows( $text, $pos ) {
		return (bool) preg_match( '/\G' . self::SP . '*(?:a\.m\.|p\.m\.|am|pm|hrs|h|sharp|o\'clock)(?![\p{L}])/iu', $text, $mm, 0, $pos );
	}

	/**
	 * Does a valid book reference, or a numbered book name ("2 Samuel and ..."), start exactly at $pos?
	 *
	 * @param string $text Text.
	 * @param int    $pos  Offset.
	 * @return bool
	 */
	private function book_starts_at( $text, $pos ) {
		if ( preg_match( $this->book_at_re, $text, $bm, 0, $pos ) ) {
			return true;
		}
		if ( ! preg_match( $this->head_at_re, $text, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			return false;
		}
		return null !== $this->parse_at( $text, $m );
	}

	/**
	 * Is the matched name one that belongs to a numbered book group (John, Kings, Peter ...)?
	 * When such a name follows a failed or malformed ordinal ("3 John 15", "1nd John", "i John"), the whole head is
	 * skipped: the plugin never falls back to the plain book.
	 *
	 * @param array $m Head match.
	 * @return bool
	 */
	private function is_numbered_name( $m ) {
		$key = $this->caseless ? strtolower( $m['book'][0] ) : $m['book'][0];
		$key = (string) preg_replace( '/[\s\x{00A0}\x{202F}\x{2002}-\x{200A}]+/u', ' ', $key );
		if ( ! isset( $this->lookup[ $key ] ) ) {
			return false;
		}
		foreach ( $this->lookup[ $key ] as $cand ) {
			if ( $cand[2] ) {
				return true;
			}
		}
		return false;
	}
}
