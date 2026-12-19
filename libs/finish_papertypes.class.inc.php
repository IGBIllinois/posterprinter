<?php
/**
* finish_papertypes class - stores which paper types each finish option applies
* to, as a small JSON file alongside the uploaded posters (POSTER_DIR), mirroring
* no_service. No database change: the admin sets the list per finish via the
* multi-select, and both the admin pages and the order form read it. A finish
* with no stored entry is treated by callers as "all active paper types".
*
* Shape on disk: { "<finishOptionId>": [<paperTypeId>, ...], ... }
*/
class finish_papertypes {

	private static $cache = null;

	private static function path() {
		return dirname(__DIR__) . '/' . trim(settings::get_poster_dir(), '/') . '/finish_papertypes.json';
	}

	private static function load() {
		if (self::$cache !== null) {
			return self::$cache;
		}
		$map = array();
		$file = self::path();
		if (is_readable($file)) {
			$data = json_decode((string) file_get_contents($file), true);
			if (is_array($data)) {
				foreach ($data as $fid => $ids) {
					if (!is_array($ids)) {
						continue;
					}
					$clean = array();
					foreach ($ids as $pid) {
						$clean[] = (int) $pid;
					}
					$map[(string) (int) $fid] = array_values(array_unique($clean));
				}
			}
		}
		self::$cache = $map;
		return $map;
	}

	/** Paper type ids set for a finish, or null if none set (caller picks the default). */
	public static function get($finishId) {
		$map = self::load();
		$k = (string) (int) $finishId;
		return array_key_exists($k, $map) ? $map[$k] : null;
	}

	/** The whole finishId => [paperTypeId,...] map. */
	public static function get_all() {
		return self::load();
	}

	/** Store the paper type ids for a finish (replaces any existing list). */
	public static function set($finishId, array $paperTypeIds) {
		$map = self::load();
		$clean = array();
		foreach ($paperTypeIds as $pid) {
			$clean[] = (int) $pid;
		}
		$map[(string) (int) $finishId] = array_values(array_unique($clean));
		return self::write($map);
	}

	/** Remove a finish's entry entirely. */
	public static function remove($finishId) {
		$map = self::load();
		unset($map[(string) (int) $finishId]);
		return self::write($map);
	}

	private static function write($map) {
		$ok = file_put_contents(self::path(), json_encode($map, JSON_PRETTY_PRINT), LOCK_EX);
		self::$cache = null;
		return $ok !== false;
	}
}
