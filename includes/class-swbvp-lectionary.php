<?php
/**
 * Daily Office Lectionary (The Book of Common Prayer, 1979): data loader and calendar engine.
 *
 * Port of scripts/lectionary_calendar.py (the reference implementation); both must give identical
 * results (scripts/check_lectionary.py compares every date 2026-11-29 .. 2029-12-31).
 *
 * Rules (BCP 1979: Calendar pp. 15-18, p. 161, "Concerning the Daily Office Lectionary" pp. 934-935):
 * - Year One begins on the First Sunday of Advent preceding odd-numbered years; Advent 1 is the fourth
 *   Sunday before December 25. Christmas season by date; dated days after the Epiphany are used only until
 *   the following Saturday. Weekdays after Pentecost / Trinity Sunday use the Proper closest to that Sunday's
 *   date; later weeks the Proper whose "Sunday closest to" date is closest to the week's Sunday.
 * - Holy days: All Saints' Day (a Principal Feast) is kept even on a Sunday; on other Sundays only The
 *   Presentation and The Transfiguration are kept. Other feasts falling on a Sunday, Ash Wednesday or
 *   Ascension Day move to the first open day of that week; feasts in Holy Week or Easter Week move to the week
 *   after the Second Sunday of Easter, in order of occurrence; St Stephen, St John and the Holy Innocents are
 *   postponed one day as necessary after the First Sunday after Christmas (p. 161).
 * - Eves: seasonal eves always replace Evening Prayer of the day before; holy-day eves only when the feast is
 *   kept on its own date the next day and that evening is open (see lectionary_calendar.py).
 * - Saturday rubrics (Dec 29, Jan 3, Jan 4) are applied on Saturdays.
 *
 * day() returns: date, year, key, name, season, holy_day, proper, transferred_from, notes,
 * morning/evening = array( eve, psalms (list of choices, each a list of psalms), psalms_label, lessons ).
 *
 * @package Bible_Verse_Previews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lectionary lookups.
 */
class SWBVP_Lectionary {

	/**
	 * Decoded lectionary.json (cached).
	 *
	 * @var array|null
	 */
	private static $data = null;

	/**
	 * Whether loading was already attempted.
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Holy day observances per civil year (cache).
	 *
	 * @var array
	 */
	private static $obs = array();

	/**
	 * Day names, Sunday first.
	 *
	 * @var string[]
	 */
	private static $dow = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );

	/**
	 * Short day keys, Sunday first.
	 *
	 * @var string[]
	 */
	private static $d3 = array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' );

	/**
	 * Ordinal words.
	 *
	 * @var string[]
	 */
	private static $ord = array(
		'', 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth',
		'Eleventh', 'Twelfth', 'Thirteenth', 'Fourteenth', 'Fifteenth', 'Sixteenth', 'Seventeenth', 'Eighteenth',
		'Nineteenth', 'Twentieth', 'Twenty-First', 'Twenty-Second', 'Twenty-Third', 'Twenty-Fourth',
		'Twenty-Fifth', 'Twenty-Sixth', 'Twenty-Seventh', 'Twenty-Eighth', 'Twenty-Ninth',
	);

	/**
	 * Seasonal keys on which no fixed holy day is observed (besides Sundays, Holy Week and Easter Week).
	 *
	 * @var string[]
	 */
	private static $closed = array( 'ash-wed', 'ascension', 'christmas-day', 'holy-name', 'epiphany' );

	/**
	 * Next day's seasonal key => seasonal eve key.
	 *
	 * @var array
	 */
	private static $seasonal_eves = array(
		'christmas-day'  => 'christmas-eve',
		'holy-name'      => 'eve-holy-name',
		'epiphany'       => 'eve-epiphany',
		'epiphany-1-sun' => 'eve-1-epiphany',
		'ascension'      => 'eve-ascension',
		'pentecost'      => 'eve-pentecost',
		'trinity'        => 'eve-trinity',
	);

	/**
	 * Lesson order when an eve moves the day's evening readings to Morning Prayer.
	 *
	 * @var array
	 */
	private static $kind_rank = array(
		'ot'      => 0,
		'epistle' => 1,
		'lesson'  => 1,
		'gospel'  => 2,
	);

	/**
	 * Path of the data file.
	 *
	 * @return string
	 */
	public static function data_file() : string {
		return SWBVP_DIR . 'data/lectionary.json';
	}

	/**
	 * Decoded lectionary data, or null when the file is missing or invalid.
	 *
	 * @return array|null
	 */
	public static function load() : ?array {
		if ( self::$loaded ) {
			return self::$data;
		}
		self::$loaded = true;
		$file         = self::data_file();
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw ) {
			return null;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['years'], $data['holy_days'], $data['eves'], $data['holy_eves'], $data['meta']['proper_anchors'] ) ) {
			return null;
		}
		self::$data = $data;
		self::$obs  = array();
		return self::$data;
	}

	/**
	 * Readings for today in the site time zone (wp_timezone() when available).
	 *
	 * @return array|null
	 */
	public static function today() : ?array {
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( date_default_timezone_get() );
		return self::day( new DateTimeImmutable( 'now', $tz ) );
	}

	/**
	 * Readings for a calendar date (the date as seen in the given object's own time zone).
	 *
	 * @param DateTimeInterface $date Date.
	 * @return array|null Day array, or null when the data is unavailable.
	 */
	public static function day( DateTimeInterface $date ) : ?array {
		$data = self::load();
		if ( null === $data ) {
			return null;
		}
		$y   = (int) $date->format( 'Y' );
		$m   = (int) $date->format( 'n' );
		$d   = (int) $date->format( 'j' );
		$z   = self::days_from_civil( $y, $m, $d );
		$dow = self::dow_of( $z );

		$lit_year = ( $z >= self::advent1( $y ) ) ? $y + 1 : $y;
		$year     = ( 1 === $lit_year % 2 ) ? 1 : 2;

		list( $key, $name, $season, $proper ) = self::season_day( $z, $data );

		$ob          = self::observed( $z, $data );
		$transferred = '';
		if ( null !== $ob ) {
			$src    = $data['holy_days'][ $ob[0] ];
			$key    = $ob[0];
			$name   = $src['name'];
			$season = 'holyday';
			$holy   = $src['name'];
			$proper = 0;
			if ( $ob[1] !== $z ) {
				$transferred = self::ymd( $ob[1] );
			}
		} else {
			if ( null === $key || ! isset( $data['years'][ (string) $year ][ $key ] ) ) {
				return null;
			}
			$src  = $data['years'][ (string) $year ][ $key ];
			$holy = ( 'holy-name' === $key ) ? 'The Holy Name' : '';
		}
		$morning = self::office( $src['morning'], '' );
		$evening = self::office( $src['evening'], '' );
		$eve     = self::eve_for( $z, $key, $data, $year );
		if ( null !== $eve ) {
			if ( null === $ob && ! empty( $src['evening']['lessons'] ) ) {
				$moved = array();
				foreach ( array_merge( $src['morning']['lessons'], $src['evening']['lessons'] ) as $i => $lesson ) {
					$moved[] = array( self::$kind_rank[ $lesson['kind'] ], $i, $lesson );
				}
				usort(
					$moved,
					function ( $a, $b ) {
						return ( $a[0] === $b[0] ) ? $a[1] - $b[1] : $a[0] - $b[0];
					}
				);
				$morning['lessons'] = array_map(
					function ( $x ) {
						return $x[2];
					},
					$moved
				);
			}
			$evening = self::office( $eve['evening'], $eve['name'] );
		} elseif ( null === $ob && ! empty( $src['evening_is_eve'] ) ) {
			return null;
		} elseif ( null === $ob && 6 === $dow && isset( $src['saturday_evening'] ) ) {
			$evening = array(
				'eve'          => '',
				'psalms'       => $src['saturday_evening']['psalms'],
				'psalms_label' => $src['saturday_evening']['psalms_label'],
				'lessons'      => $src['evening']['lessons'],
			);
		}

		return array(
			'date'             => sprintf( '%04d-%02d-%02d', $y, $m, $d ),
			'year'             => $year,
			'key'              => $key,
			'name'             => $name,
			'season'           => $season,
			'holy_day'         => $holy,
			'proper'           => $proper,
			'transferred_from' => $transferred,
			'notes'            => isset( $src['notes'] ) ? array_values( $src['notes'] ) : array(),
			'morning'          => $morning,
			'evening'          => $evening,
		);
	}

	/**
	 * One office in the day() shape.
	 *
	 * @param array  $o   Stored office.
	 * @param string $eve Eve name or ''.
	 * @return array
	 */
	private static function office( array $o, string $eve ) : array {
		return array(
			'eve'          => $eve,
			'psalms'       => $o['psalms'],
			'psalms_label' => $o['psalms_label'],
			'lessons'      => $o['lessons'],
		);
	}

	/**
	 * Days since 1970-01-01 for a proleptic Gregorian date.
	 *
	 * @param int $y Year.
	 * @param int $m Month.
	 * @param int $d Day.
	 * @return int
	 */
	private static function days_from_civil( int $y, int $m, int $d ) : int {
		$y  -= ( $m <= 2 ) ? 1 : 0;
		$era = intdiv( $y >= 0 ? $y : $y - 399, 400 );
		$yoe = $y - $era * 400;
		$doy = intdiv( 153 * ( $m + ( $m > 2 ? -3 : 9 ) ) + 2, 5 ) + $d - 1;
		$doe = $yoe * 365 + intdiv( $yoe, 4 ) - intdiv( $yoe, 100 ) + $doy;
		return $era * 146097 + $doe - 719468;
	}

	/**
	 * Civil date of a day number.
	 *
	 * @param int $z Day number.
	 * @return int[] array( year, month, day )
	 */
	private static function civil_from_days( int $z ) : array {
		$z  += 719468;
		$era = intdiv( $z >= 0 ? $z : $z - 146096, 146097 );
		$doe = $z - $era * 146097;
		$yoe = intdiv( $doe - intdiv( $doe, 1460 ) + intdiv( $doe, 36524 ) - intdiv( $doe, 146096 ), 365 );
		$y   = $yoe + $era * 400;
		$doy = $doe - ( 365 * $yoe + intdiv( $yoe, 4 ) - intdiv( $yoe, 100 ) );
		$mp  = intdiv( 5 * $doy + 2, 153 );
		$d   = $doy - intdiv( 153 * $mp + 2, 5 ) + 1;
		$m   = $mp < 10 ? $mp + 3 : $mp - 9;
		return array( $m <= 2 ? $y + 1 : $y, $m, $d );
	}

	/**
	 * Y-m-d of a day number.
	 *
	 * @param int $z Day number.
	 * @return string
	 */
	private static function ymd( int $z ) : string {
		list( $y, $m, $d ) = self::civil_from_days( $z );
		return sprintf( '%04d-%02d-%02d', $y, $m, $d );
	}

	/**
	 * Day of week (0 = Sunday) of a day number.
	 *
	 * @param int $z Day number.
	 * @return int
	 */
	private static function dow_of( int $z ) : int {
		return ( ( ( $z + 4 ) % 7 ) + 7 ) % 7;
	}

	/**
	 * Western Easter (anonymous Gregorian algorithm) as a day number.
	 *
	 * @param int $y Year.
	 * @return int
	 */
	private static function easter( int $y ) : int {
		$a     = $y % 19;
		$b     = intdiv( $y, 100 );
		$c     = $y % 100;
		$d     = intdiv( $b, 4 );
		$e     = $b % 4;
		$f     = intdiv( $b + 8, 25 );
		$g     = intdiv( $b - $f + 1, 3 );
		$h     = ( 19 * $a + $b - $d - $g + 15 ) % 30;
		$i     = intdiv( $c, 4 );
		$k     = $c % 4;
		$l     = ( ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7 + 7 ) % 7;
		$mm    = intdiv( $a + 11 * $h + 22 * $l, 451 );
		$month = intdiv( $h + $l - 7 * $mm + 114, 31 );
		$day   = ( $h + $l - 7 * $mm + 114 ) % 31 + 1;
		return self::days_from_civil( $y, $month, $day );
	}

	/**
	 * First Sunday of Advent of a civil year (fourth Sunday before December 25).
	 *
	 * @param int $y Year.
	 * @return int Day number.
	 */
	private static function advent1( int $y ) : int {
		$z   = self::days_from_civil( $y, 12, 25 );
		$dow = self::dow_of( $z );
		return $z - ( 0 !== $dow ? $dow : 7 ) - 21;
	}

	/**
	 * Numbered Proper whose anchor date is closest to a day.
	 *
	 * @param int   $z       Day number.
	 * @param int   $y       Year.
	 * @param array $anchors Proper number => array( month, day ).
	 * @return int
	 */
	private static function proper_for( int $z, int $y, array $anchors ) : int {
		$best   = 1;
		$best_d = null;
		for ( $n = 1; $n <= 29; $n++ ) {
			$a    = $anchors[ (string) $n ];
			$dist = abs( $z - self::days_from_civil( $y, (int) $a[0], (int) $a[1] ) );
			if ( null === $best_d || $dist < $best_d ) {
				$best   = $n;
				$best_d = $dist;
			}
		}
		return $best;
	}

	/**
	 * Christmas season (Dec 25 - Jan 5).
	 *
	 * @param int $m   Month.
	 * @param int $d   Day.
	 * @param int $dow Day of week.
	 * @return array array( key|null, name|null, season, proper )
	 */
	private static function christmas( int $m, int $d, int $dow ) : array {
		if ( 12 === $m && 25 === $d ) {
			return array( 'christmas-day', 'Christmas Day', 'christmas', 0 );
		}
		if ( 12 === $m ) {
			if ( 0 === $dow ) {
				return array( 'christmas-1-sun', 'The First Sunday after Christmas', 'christmas', 0 );
			}
			if ( $d >= 29 ) {
				return array( sprintf( 'dec-%02d', $d ), 'December ' . $d, 'christmas', 0 );
			}
			return array( null, null, 'christmas', 0 );
		}
		if ( 1 === $d ) {
			return array( 'holy-name', 'The Holy Name', 'christmas', 0 );
		}
		if ( 0 === $dow ) {
			return array( 'christmas-2-sun', 'The Second Sunday after Christmas', 'christmas', 0 );
		}
		return array( sprintf( 'jan-%02d', $d ), 'January ' . $d, 'christmas', 0 );
	}

	/**
	 * Seasonal entry for a day number.
	 *
	 * @param int   $z    Day number.
	 * @param array $data Lectionary data.
	 * @return array array( key|null, name|null, season, proper )
	 */
	private static function season_day( int $z, array $data ) : array {
		list( $y, $m, $d ) = self::civil_from_days( $z );

		$dow = self::dow_of( $z );
		$d3  = self::$d3[ $dow ];
		$day = self::$dow[ $dow ];
		$ord = self::$ord;
		$adv = self::advent1( $y );
		if ( $z >= $adv ) {
			if ( 12 === $m && $d >= 25 ) {
				return self::christmas( $m, $d, $dow );
			}
			if ( 12 === $m && 24 === $d && 0 !== $dow ) {
				return array( 'dec-24', 'December 24', 'advent', 0 );
			}
			$n = intdiv( $z - $adv, 7 ) + 1;
			if ( 0 === $dow ) {
				return array( 'advent-' . $n . '-sun', 'The ' . $ord[ $n ] . ' Sunday of Advent', 'advent', 0 );
			}
			return array( 'advent-' . $n . '-' . $d3, $day . ' in the ' . $ord[ $n ] . ' Week of Advent', 'advent', 0 );
		}
		if ( 1 === $m && $d <= 5 ) {
			return self::christmas( $m, $d, $dow );
		}
		if ( 1 === $m && 6 === $d ) {
			return array( 'epiphany', 'The Epiphany', 'epiphany', 0 );
		}
		$ez   = self::easter( $y );
		$ash  = $ez - 46;
		$jan6 = self::days_from_civil( $y, 1, 6 );
		$s1   = $jan6 + ( 7 - self::dow_of( $jan6 ) );
		if ( $z < $s1 ) {
			return array( sprintf( 'jan-%02d', $d ), 'January ' . $d, 'epiphany', 0 );
		}
		if ( $z < $ash - 3 ) {
			$n = intdiv( $z - $s1, 7 ) + 1;
			if ( 0 === $dow ) {
				return array( 'epiphany-' . $n . '-sun', 'The ' . $ord[ $n ] . ' Sunday after the Epiphany', 'epiphany', 0 );
			}
			return array( 'epiphany-' . $n . '-' . $d3, $day . ' in the ' . $ord[ $n ] . ' Week after the Epiphany', 'epiphany', 0 );
		}
		if ( $z < $ash ) {
			if ( 0 === $dow ) {
				return array( 'epiphany-last-sun', 'The Last Sunday after the Epiphany', 'epiphany', 0 );
			}
			return array( 'epiphany-last-' . $d3, $day . ' after the Last Sunday after the Epiphany', 'epiphany', 0 );
		}
		if ( $z === $ash ) {
			return array( 'ash-wed', 'Ash Wednesday', 'lent', 0 );
		}
		if ( $z < $ash + 4 ) {
			return array( 'ash-' . $d3, $day . ' after Ash Wednesday', 'lent', 0 );
		}
		$palm = $ez - 7;
		if ( $z < $palm ) {
			$n = intdiv( $z - ( $ash + 4 ), 7 ) + 1;
			if ( 0 === $dow ) {
				return array( 'lent-' . $n . '-sun', 'The ' . $ord[ $n ] . ' Sunday in Lent', 'lent', 0 );
			}
			return array( 'lent-' . $n . '-' . $d3, $day . ' in the ' . $ord[ $n ] . ' Week of Lent', 'lent', 0 );
		}
		if ( $z < $ez ) {
			$special = array(
				0 => array( 'palm-sunday', 'Palm Sunday' ),
				4 => array( 'maundy-thursday', 'Maundy Thursday' ),
				5 => array( 'good-friday', 'Good Friday' ),
				6 => array( 'holy-saturday', 'Holy Saturday' ),
			);
			if ( isset( $special[ $dow ] ) ) {
				return array( $special[ $dow ][0], $special[ $dow ][1], 'holyweek', 0 );
			}
			return array( 'holyweek-' . $d3, $day . ' in Holy Week', 'holyweek', 0 );
		}
		if ( $z === $ez ) {
			return array( 'easter-day', 'Easter Day', 'easter', 0 );
		}
		if ( $z < $ez + 7 ) {
			return array( 'easter-week-' . $d3, $day . ' in Easter Week', 'easter', 0 );
		}
		$pent = $ez + 49;
		if ( $z < $pent ) {
			if ( $z === $ez + 39 ) {
				return array( 'ascension', 'Ascension Day', 'easter', 0 );
			}
			$n = intdiv( $z - $ez, 7 ) + 1;
			if ( 0 === $dow ) {
				return array( 'easter-' . $n . '-sun', 'The ' . $ord[ $n ] . ' Sunday of Easter', 'easter', 0 );
			}
			return array( 'easter-' . $n . '-' . $d3, $day . ' in the ' . $ord[ $n ] . ' Week of Easter', 'easter', 0 );
		}
		if ( $z === $pent ) {
			return array( 'pentecost', 'The Day of Pentecost', 'easter', 0 );
		}
		$anchors = $data['meta']['proper_anchors'];
		$trin    = $ez + 56;
		if ( $z < $trin ) {
			$p = self::proper_for( $pent, $y, $anchors );
			return array( 'proper-' . $p . '-' . $d3, $day . ' after the Day of Pentecost', 'pentecost', $p );
		}
		if ( $z === $trin ) {
			return array( 'trinity', 'Trinity Sunday', 'pentecost', 0 );
		}
		if ( $z < $trin + 7 ) {
			$p = self::proper_for( $trin, $y, $anchors );
			return array( 'proper-' . $p . '-' . $d3, $day . ' after Trinity Sunday', 'pentecost', $p );
		}
		$sun    = $z - $dow;
		$p      = self::proper_for( $sun, $y, $anchors );
		$k      = intdiv( $sun - $pent, 7 );
		$sunday = ( 29 === $p ) ? 'The Last Sunday after Pentecost' : 'The ' . $ord[ $k ] . ' Sunday after Pentecost';
		if ( 0 === $dow ) {
			return array( 'proper-' . $p . '-sun', $sunday, 'pentecost', $p );
		}
		return array( 'proper-' . $p . '-' . $d3, $day . ' after ' . lcfirst( $sunday ), 'pentecost', $p );
	}

	/**
	 * Whether no fixed holy day can be kept on a day.
	 *
	 * @param int   $z         Day number.
	 * @param array $data      Lectionary data.
	 * @param bool  $sunday_ok The feast takes precedence of a Sunday.
	 * @return bool
	 */
	private static function closed( int $z, array $data, bool $sunday_ok ) : bool {
		list( $y ) = self::civil_from_days( $z );

		$ez = self::easter( $y );
		if ( $z >= $ez - 7 && $z <= $ez + 6 ) {
			return true;
		}
		$sd = self::season_day( $z, $data );
		if ( in_array( $sd[0], self::$closed, true ) ) {
			return true;
		}
		return 0 === self::dow_of( $z ) && ! $sunday_ok;
	}

	/**
	 * Holy day observances of a civil year: day number => array( holy day key, natural day number ).
	 *
	 * @param int   $y    Year.
	 * @param array $data Lectionary data.
	 * @return array
	 */
	private static function observances( int $y, array $data ) : array {
		if ( isset( self::$obs[ $y ] ) ) {
			return self::$obs[ $y ];
		}
		$hds = array();
		foreach ( $data['holy_days'] as $k => $h ) {
			$hds[] = array( (int) $h['month'], (int) $h['day'], (string) $k, $h );
		}
		usort(
			$hds,
			function ( $a, $b ) {
				return ( $a[0] === $b[0] ) ? $a[1] - $b[1] : $a[0] - $b[0];
			}
		);
		$obs     = array();
		$pending = array();
		$ez      = self::easter( $y );
		$xmas    = array( self::days_from_civil( $y, 12, 26 ), self::days_from_civil( $y, 12, 27 ), self::days_from_civil( $y, 12, 28 ) );
		$sun_x   = null;
		foreach ( $xmas as $xz ) {
			if ( null === $sun_x && 0 === self::dow_of( $xz ) ) {
				$sun_x = $xz;
			}
		}
		foreach ( $hds as $row ) {
			list( $hm, $hd, $k, $h ) = $row;

			$nz = self::days_from_civil( $y, $hm, $hd );
			if ( in_array( $nz, $xmas, true ) ) {
				$obs[ ( null !== $sun_x && $nz >= $sun_x ) ? $nz + 1 : $nz ] = array( $k, $nz );
				continue;
			}
			if ( ! self::closed( $nz, $data, ! empty( $h['lord'] ) || ! empty( $h['principal'] ) ) ) {
				$obs[ $nz ] = array( $k, $nz );
			} else {
				$pending[] = array( $k, $nz );
			}
		}
		foreach ( $pending as $p ) {
			list( $k, $nz ) = $p;
			if ( $nz >= $ez - 7 && $nz <= $ez + 6 ) {
				$from = $ez + 8;
				$to   = $ez + 13;
			} else {
				$from = $nz + 1;
				$to   = $nz + ( 6 - self::dow_of( $nz ) );
			}
			for ( $c = $from; $c <= $to; $c++ ) {
				if ( ! isset( $obs[ $c ] ) && ! self::closed( $c, $data, false ) ) {
					$obs[ $c ] = array( $k, $nz );
					break;
				}
			}
		}
		self::$obs[ $y ] = $obs;
		return $obs;
	}

	/**
	 * Holy day observed on a day, or null.
	 *
	 * @param int   $z    Day number.
	 * @param array $data Lectionary data.
	 * @return array|null array( key, natural day number )
	 */
	private static function observed( int $z, array $data ) : ?array {
		list( $y ) = self::civil_from_days( $z );

		$obs = self::observances( $y, $data );
		return isset( $obs[ $z ] ) ? $obs[ $z ] : null;
	}

	/**
	 * Eve whose Evening Prayer replaces that of a day, or null.
	 *
	 * @param int    $z    Day number.
	 * @param string $key  Key of the day (seasonal or holy day).
	 * @param array  $data Lectionary data.
	 * @param int    $year Lectionary year (1 or 2).
	 * @return array|null Eve entry.
	 */
	private static function eve_for( int $z, $key, array $data, int $year ) : ?array {
		$nz   = $z + 1;
		$next = self::season_day( $nz, $data );
		$ek   = isset( self::$seasonal_eves[ (string) $next[0] ] ) ? self::$seasonal_eves[ (string) $next[0] ] : null;
		if ( 'eve-1-epiphany' === $ek && 'epiphany' === $key ) {
			$ek = null;
		}
		if ( null !== $ek ) {
			return $data['eves'][ (string) $year ][ $ek ];
		}
		$ob = self::observed( $nz, $data );
		if ( null !== $ob && $ob[1] === $nz ) {
			$hd = $data['holy_days'][ $ob[0] ];
			if ( '' !== $hd['eve'] && null === self::observed( $z, $data ) && ! self::closed( $z, $data, ! empty( $hd['lord'] ) || ! empty( $hd['principal'] ) ) ) {
				return $data['holy_eves'][ $hd['eve'] ];
			}
		}
		return null;
	}
}
