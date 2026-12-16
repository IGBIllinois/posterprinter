<?php
/**
* no_service class - stores the printer's "no service" days (holidays,
* maintenance, generic closures) as a small JSON file alongside the uploaded
* posters (POSTER_DIR), so no database change is needed and the data rides the
* same persistent volume into Docker.
*
* Model: one entry per (date, type). type is one of TYPES. A day may carry up
* to one entry per distinct type. "Deleting" a day flips its entry inactive
* (active=false) but keeps the record, so history/stats survive and a range
* that loses a middle day simply splits. Past-dated entries are "retroactive"
* (retro=true), require a comment, and never reach the public calendar.
*
* Entry shape: { date:'YYYY-MM-DD', type, comment, active(bool), retro(bool),
*                by(username), at('YYYY-MM-DD HH:MM') }
*/
class no_service {

	/** Allowed types. */
	const TYPES = array('Holiday', 'Maintenance', 'No Service');
	/** Generic default for the type selector. */
	const DEFAULT_TYPE = 'No Service';
	/** Display/stacking preference: earlier = higher priority (drawn on top). */
	const PRIORITY = array('Holiday', 'Maintenance', 'No Service');

	/** @var array|null cached entries (keyed "date|type") for this request */
	private static $cache = null;

	/** Full path to the JSON store (same writable, persistent dir as uploads). */
	private static function path() {
		// POSTER_DIR is a relative name ("posters"); resolve it against the
		// project root the way the rest of the app does, so the path is correct
		// no matter the caller's working directory (admin pages run from
		// html/admin, the public order flow from html).
		return dirname(__DIR__) . '/' . trim(settings::get_poster_dir(), '/') . '/no_service.json';
	}

	// ---- loading ----------------------------------------------------------

	/** All entries keyed "date|type" (active and inactive). Internal. */
	private static function load() {
		if (self::$cache !== null) {
			return self::$cache;
		}
		$map = array();
		$file = self::path();
		if (is_readable($file)) {
			$data = json_decode((string) file_get_contents($file), true);
			if (is_array($data)) {
				foreach ($data as $row) {
					if (!is_array($row) || !isset($row['date'])) {
						continue;
					}
					$date = trim((string) $row['date']);
					if (!self::valid_date($date)) {
						continue;
					}
					$type = (isset($row['type']) && in_array($row['type'], self::TYPES, true))
						? $row['type'] : self::DEFAULT_TYPE;
					// Legacy rows (date,type only) are treated as active.
					$map[self::k($date, $type)] = array(
						'date'    => $date,
						'type'    => $type,
						'comment' => isset($row['comment']) ? (string) $row['comment'] : '',
						'active'  => array_key_exists('active', $row) ? (bool) $row['active'] : true,
						'retro'   => isset($row['retro']) ? (bool) $row['retro'] : false,
						'by'      => isset($row['by']) ? (string) $row['by'] : '',
						'at'      => isset($row['at']) ? (string) $row['at'] : '',
					);
				}
			}
		}
		self::$cache = $map;
		return $map;
	}

	/** All entries (active and inactive) as a sorted list - for admin/record. */
	public static function records() {
		$list = array_values(self::load());
		usort($list, array('no_service', 'cmp'));
		return $list;
	}

	/** Active entries only, sorted (date asc, then type priority). */
	public static function all() {
		$list = array();
		foreach (self::load() as $e) {
			if ($e['active']) {
				$list[] = $e;
			}
		}
		usort($list, array('no_service', 'cmp'));
		return $list;
	}

	/** Unique active date strings - for is_business_day() and picker block. */
	public static function dates() {
		$seen = array();
		foreach (self::all() as $e) {
			$seen[$e['date']] = true;
		}
		return array_keys($seen);
	}

	/** date => top-priority active type (public shows one label per day). */
	public static function type_map() {
		$m = array();
		foreach (self::all() as $e) {           // all() is priority-sorted
			if (!isset($m[$e['date']])) {
				$m[$e['date']] = $e['type'];
			}
		}
		return $m;
	}

	/** Active types present on a date, priority-ordered. */
	public static function types_on($date) {
		$out = array();
		foreach (self::all() as $e) {
			if ($e['date'] === $date) {
				$out[] = $e['type'];
			}
		}
		return $out;
	}

	// ---- mutations --------------------------------------------------------

	/** Add/activate one (date,type). retro is forced on for past dates. */
	public static function set_one($date, $type, $comment, $by) {
		$date = trim((string) $date);
		if (!self::valid_date($date) || !in_array($type, self::TYPES, true)) {
			return false;
		}
		$map = self::load();
		$map[self::k($date, $type)] = array(
			'date'    => $date,
			'type'    => $type,
			'comment' => trim((string) $comment),
			'active'  => true,
			'retro'   => ($date < self::today()),
			'by'      => (string) $by,
			'at'      => date('Y-m-d H:i'),
		);
		return self::write($map);
	}

	/**
	* Activate no-service of one type across an inclusive date range. Returns
	* the number of days set, or false on a bad range.
	*/
	public static function add_range($start, $end, $type, $comment, $by) {
		$start = trim((string) $start);
		$end   = ($end === null || $end === '') ? $start : trim((string) $end);
		if (!self::valid_date($start) || !self::valid_date($end) || !in_array($type, self::TYPES, true)) {
			return false;
		}
		if ($end < $start) {
			$t = $start; $start = $end; $end = $t;
		}
		$map = self::load();
		$count = 0;
		$cur = $start;
		$guard = 0;
		while ($cur <= $end && $guard < 1000) {
			$map[self::k($cur, $type)] = array(
				'date'    => $cur,
				'type'    => $type,
				'comment' => trim((string) $comment),
				'active'  => true,
				'retro'   => ($cur < self::today()),
				'by'      => (string) $by,
				'at'      => date('Y-m-d H:i'),
			);
			$count++;
			$cur = date('Y-m-d', strtotime($cur . ' +1 day'));
			$guard++;
		}
		return self::write($map) ? $count : false;
	}

	/** Flip one (date,type) inactive, keeping the record. */
	public static function deactivate($date, $type, $by) {
		$map = self::load();
		$key = self::k(trim((string) $date), $type);
		if (isset($map[$key]) && $map[$key]['active']) {
			$map[$key]['active'] = false;
			$map[$key]['by'] = (string) $by;
			$map[$key]['at'] = date('Y-m-d H:i');
			return self::write($map);
		}
		return true;
	}

	/** Flip every active entry within an inclusive date range inactive. */
	public static function deactivate_range($start, $end, $by) {
		$start = trim((string) $start);
		$end   = trim((string) $end);
		if (!self::valid_date($start) || !self::valid_date($end)) {
			return false;
		}
		if ($end < $start) { $t = $start; $start = $end; $end = $t; }
		$map = self::load();
		foreach ($map as $key => $e) {
			if ($e['active'] && $e['date'] >= $start && $e['date'] <= $end) {
				$map[$key]['active'] = false;
				$map[$key]['by'] = (string) $by;
				$map[$key]['at'] = date('Y-m-d H:i');
			}
		}
		return self::write($map);
	}

	/** Change a day's entry from one type to another (edit). */
	public static function change_type($date, $old_type, $new_type, $by) {
		$date = trim((string) $date);
		if (!in_array($new_type, self::TYPES, true)) {
			return false;
		}
		$map = self::load();
		$old = self::k($date, $old_type);
		if (!isset($map[$old])) {
			return false;
		}
		$comment = $map[$old]['comment'];
		$retro   = $map[$old]['retro'];
		$map[$old]['active'] = false;           // keep old as record
		$map[$old]['by'] = (string) $by;
		$map[$old]['at'] = date('Y-m-d H:i');
		$map[self::k($date, $new_type)] = array(
			'date'    => $date,
			'type'    => $new_type,
			'comment' => $comment,
			'active'  => true,
			'retro'   => $retro,
			'by'      => (string) $by,
			'at'      => date('Y-m-d H:i'),
		);
		return self::write($map);
	}

	/** Update the comment on one (date,type). */
	public static function set_comment($date, $type, $comment, $by) {
		$map = self::load();
		$key = self::k(trim((string) $date), $type);
		if (isset($map[$key])) {
			$map[$key]['comment'] = trim((string) $comment);
			$map[$key]['by'] = (string) $by;
			$map[$key]['at'] = date('Y-m-d H:i');
			return self::write($map);
		}
		return false;
	}

	// ---- internals --------------------------------------------------------

	private static function write($map) {
		$list = array_values($map);
		usort($list, array('no_service', 'cmp'));
		$ok = file_put_contents(self::path(), json_encode($list, JSON_PRETTY_PRINT), LOCK_EX);
		self::$cache = ($ok === false) ? null : null;   // force reload next read
		return $ok !== false;
	}

	private static function cmp($a, $b) {
		if ($a['date'] !== $b['date']) {
			return strcmp($a['date'], $b['date']);
		}
		return self::prio($a['type']) <=> self::prio($b['type']);
	}

	private static function prio($type) {
		$i = array_search($type, self::PRIORITY, true);
		return ($i === false) ? count(self::PRIORITY) : $i;
	}

	private static function k($date, $type) {
		return $date . '|' . $type;
	}

	private static function today() {
		return date('Y-m-d');
	}

	private static function valid_date($date) {
		return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date);
	}
}
