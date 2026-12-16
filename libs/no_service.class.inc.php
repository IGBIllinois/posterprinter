<?php
/**
* no_service class - stores the printer's "no service" days (holidays,
* maintenance, generic closures) as a small JSON file alongside the uploaded
* posters (POSTER_DIR), so no database change is needed and the data rides the
* same persistent volume into Docker. Each entry is { "date": "YYYY-MM-DD",
* "type": "No Service" | "Holiday" | "Maintenance" }.
*
* Users can still submit orders on any day; these days are excluded from the
* business-day turnaround math and blocked in the scheduled-pickup calendar.
*/
class no_service {

	/** Allowed types; the first is the generic default. */
	const TYPES = array('No Service', 'Holiday', 'Maintenance');

	/** @var array|null cached rows for this request */
	private static $cache = null;

	/** Full path to the JSON store (same writable, persistent dir as uploads). */
	private static function path() {
		// POSTER_DIR is a relative name ("posters"); resolve it against the
		// project root the way the rest of the app does, so the path is correct
		// no matter the caller's working directory (admin pages run from
		// html/admin, the public order flow from html).
		return dirname(__DIR__) . '/' . trim(settings::get_poster_dir(), '/') . '/no_service.json';
	}

	/**
	* All no-service days as array of ['date'=>'Y-m-d','type'=>...], sorted by
	* date ascending. Bad/duplicate rows are dropped; a later duplicate wins.
	*/
	public static function all() {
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
						? $row['type'] : self::TYPES[0];
					$map[$date] = $type;
				}
			}
		}
		ksort($map);
		$out = array();
		foreach ($map as $date => $type) {
			$out[] = array('date' => $date, 'type' => $type);
		}
		self::$cache = $out;
		return $out;
	}

	/** Just the date strings, for is_business_day() and the picker block list. */
	public static function dates() {
		return array_map(function ($r) { return $r['date']; }, self::all());
	}

	/** date => type map, for tooltips and the delay warning. */
	public static function type_map() {
		$m = array();
		foreach (self::all() as $r) {
			$m[$r['date']] = $r['type'];
		}
		return $m;
	}

	/** Add or update a no-service day. Returns true on success. */
	public static function add($date, $type) {
		$date = trim((string) $date);
		if (!self::valid_date($date)) {
			return false;
		}
		if (!in_array($type, self::TYPES, true)) {
			$type = self::TYPES[0];
		}
		$map = self::current_map();
		$map[$date] = $type;
		return self::write($map);
	}

	/** Remove a no-service day. Returns true on success (also if absent). */
	public static function remove($date) {
		$date = trim((string) $date);
		$map = self::current_map();
		unset($map[$date]);
		return self::write($map);
	}

	// ---- internals --------------------------------------------------------

	private static function current_map() {
		$map = array();
		foreach (self::all() as $r) {
			$map[$r['date']] = $r['type'];
		}
		return $map;
	}

	private static function write($map) {
		ksort($map);
		$list = array();
		foreach ($map as $date => $type) {
			$list[] = array('date' => $date, 'type' => $type);
		}
		$ok = file_put_contents(self::path(), json_encode($list, JSON_PRETTY_PRINT), LOCK_EX);
		self::$cache = ($ok === false) ? null : $list;
		return $ok !== false;
	}

	private static function valid_date($date) {
		return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date);
	}
}
