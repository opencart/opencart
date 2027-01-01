<?php
/**
 * Safe archive extraction, XML loading, and filesystem path-boundary helpers.
 */
class Archive {
	const DEFAULT_MAX_ENTRIES = 5000;
	const DEFAULT_MAX_FILE_BYTES = 52428800; // 50 MiB
	const DEFAULT_MAX_TOTAL_BYTES = 104857600; // 100 MiB
	const DEFAULT_MAX_XML_BYTES = 5242880; // 5 MiB

	/**
	 * Safely extracts a ZIP archive into $target_dir, rejecting Zip Slip traversal,
	 * backslashes, absolute paths, duplicate entries, symlinks, and archive size bombs.
	 *
	 * @param	string	$zip_path
	 * @param	string	$target_dir
	 * @param	array	$options
	 *
	 * @return	bool
	 */
	public static function extractZip($zip_path, $target_dir, $options = array()) {
		$max_entries = isset($options['max_entries']) ? (int)$options['max_entries'] : self::DEFAULT_MAX_ENTRIES;
		$max_file_bytes = isset($options['max_file_bytes']) ? (int)$options['max_file_bytes'] : self::DEFAULT_MAX_FILE_BYTES;
		$max_total_bytes = isset($options['max_total_bytes']) ? (int)$options['max_total_bytes'] : self::DEFAULT_MAX_TOTAL_BYTES;

		if (!is_string($zip_path) || $zip_path === '' || is_link($zip_path) || !is_file($zip_path)) {
			return false;
		}

		if (!is_string($target_dir)) {
			return false;
		}

		$target_dir = rtrim($target_dir, '/\\');

		if ($target_dir === '' || is_link($target_dir)) {
			return false;
		}

		$zip = new \ZipArchive();

		if ($zip->open($zip_path) !== true) {
			return false;
		}

		$created_root = false;
		$created_files = array();
		$created_dirs = array();

		try {
			$num_files = $zip->numFiles;

			if ($num_files < 0 || $num_files > $max_entries) {
				return false;
			}

			$declared_total = 0;
			$validated_entries = array();
			$seen_paths = array();

			// Validate every entry before writing anything to disk
			for ($i = 0; $i < $num_files; $i++) {
				$stat = $zip->statIndex($i);

				if ($stat === false || !isset($stat['name'])) {
					return false;
				}

				$entry_name = $stat['name'];

				if (!self::isSafeRelativePath($entry_name, true)) {
					return false;
				}

				$normalized_key = rtrim($entry_name, '/');

				if (isset($seen_paths[$normalized_key])) {
					return false;
				}

				$seen_paths[$normalized_key] = true;

				if (self::isZipEntrySymlink($zip, $i)) {
					return false;
				}

				$size = isset($stat['size']) ? (int)$stat['size'] : 0;

				if ($size < 0 || $size > $max_file_bytes) {
					return false;
				}

				$declared_total += $size;

				if ($declared_total > $max_total_bytes) {
					return false;
				}

				$validated_entries[$i] = $entry_name;
			}

			if (!is_dir($target_dir)) {
				if (!mkdir($target_dir, 0755, true)) {
					return false;
				}

				$created_root = true;
			}

			if (is_link($target_dir)) {
				self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

				return false;
			}

			$base_real = realpath($target_dir);

			if ($base_real === false) {
				self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

				return false;
			}

			$written_total = 0;

			foreach ($validated_entries as $i => $name) {
				$is_dir = substr($name, -1) === '/';
				$clean = rtrim($name, '/');

				if ($clean === '') {
					continue;
				}

				$dest = $base_real . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);

				if ($is_dir) {
					if (!self::ensureDirectoryWithin($dest, $base_real, $created_dirs)) {
						self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

						return false;
					}

					continue;
				}

				$parent = dirname($dest);

				if (!self::ensureDirectoryWithin($parent, $base_real, $created_dirs)) {
					self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

					return false;
				}

				if (is_link($dest) || file_exists($dest)) {
					self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

					return false;
				}

				$in = method_exists($zip, 'getStreamIndex') ? $zip->getStreamIndex($i) : $zip->getStream($name);

				if ($in === false) {
					self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

					return false;
				}

				// 'xb' uses O_CREAT | O_EXCL so existing files or race-created symlinks are never followed
				$out = @fopen($dest, 'xb');

				if ($out === false) {
					fclose($in);
					self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

					return false;
				}

				$created_files[] = $dest;

				$file_bytes = 0;
				$ok = true;

				while (!feof($in)) {
					$chunk = fread($in, 8192);

					if ($chunk === false) {
						$ok = false;
						break;
					}

					$chunk_len = strlen($chunk);
					$file_bytes += $chunk_len;
					$written_total += $chunk_len;

					if ($file_bytes > $max_file_bytes || $written_total > $max_total_bytes) {
						$ok = false;
						break;
					}

					if ($chunk_len > 0 && fwrite($out, $chunk) !== $chunk_len) {
						$ok = false;
						break;
					}
				}

				fclose($in);
				fclose($out);

				if (!$ok) {
					self::cleanupExtraction($target_dir, $created_root, $created_files, $created_dirs);

					return false;
				}
			}

			return true;
		} finally {
			$zip->close();
		}
	}

	/**
	 * Loads an XML string safely, rejecting DOCTYPE/ENTITY declarations (across all encodings
	 * while allowing literal text inside CDATA sections and comments) and blocking network access.
	 *
	 * @param	string	$xml
	 * @param	bool	$preserve_whitespace
	 * @param	int		$max_bytes
	 *
	 * @return	\DOMDocument
	 */
	public static function loadSafeXml($xml, $preserve_whitespace = true, $max_bytes = self::DEFAULT_MAX_XML_BYTES) {
		if (!is_string($xml) || trim($xml) === '') {
			throw new \RuntimeException('XML content is empty.');
		}

		if (strlen($xml) > $max_bytes) {
			throw new \RuntimeException('XML content exceeds maximum allowed size.');
		}

		$prev = libxml_use_internal_errors(true);
		libxml_clear_errors();

		try {
			// Stream-inspect with XMLReader first: decodes UTF-8/UTF-16/UTF-32 transparently,
			// ignores <!DOCTYPE> inside CDATA/comments, and catches DTD/ENTITY nodes before DOM parsing.
			$reader = new \XMLReader();

			if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
				throw new \RuntimeException('Invalid XML document.');
			}

			try {
				while ($reader->read()) {
					if ($reader->nodeType === \XMLReader::DOC_TYPE || $reader->nodeType === \XMLReader::ENTITY || $reader->nodeType === \XMLReader::ENTITY_REF) {
						throw new \RuntimeException('XML DOCTYPE and ENTITY declarations are not allowed.');
					}
				}

				$reader_errors = libxml_get_errors();

				if ($reader_errors) {
					throw new \RuntimeException(trim($reader_errors[0]->message));
				}
			} finally {
				$reader->close();
			}

			libxml_clear_errors();

			$dom = new \DOMDocument('1.0', 'UTF-8');
			$dom->preserveWhiteSpace = (bool)$preserve_whitespace;
			$dom->resolveExternals = false;
			$dom->substituteEntities = false;
			$dom->validateOnParse = false;

			$loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);

			if (!$loaded) {
				$errors = libxml_get_errors();
				$message = isset($errors[0]) ? trim($errors[0]->message) : 'Invalid XML document.';

				throw new \RuntimeException($message);
			}

			if ($dom->doctype !== null) {
				throw new \RuntimeException('XML DOCTYPE and ENTITY declarations are not allowed.');
			}

			return $dom;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($prev);
		}
	}

	/**
	 * Checks whether a relative path is safe (no control chars, backslashes, colons/drive prefixes,
	 * leading slashes, trailing dots/spaces on segments, or '.' / '..' traversal segments).
	 *
	 * @param	string	$path
	 * @param	bool	$allow_trailing_slash
	 *
	 * @return	bool
	 */
	public static function isSafeRelativePath($path, $allow_trailing_slash = false) {
		if (!is_string($path) || $path === '' || preg_match('/[\x00-\x1F]/', $path)) {
			return false;
		}

		if (strpos($path, '\\') !== false || strpos($path, ':') !== false || $path[0] === '/') {
			return false;
		}

		$trimmed = $allow_trailing_slash ? rtrim($path, '/') : $path;

		if ($trimmed === '') {
			return false;
		}

		foreach (explode('/', $trimmed) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..' || rtrim($segment, '. ') !== $segment) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validates an installer destination path against an allowlist of directory prefixes.
	 * Directories may match exact ancestor directories of an allowed prefix or paths inside one;
	 * files must sit strictly inside one of the allowed directory prefixes.
	 *
	 * @param	string	$relative_path
	 * @param	bool	$is_dir
	 * @param	array	$allowed_prefixes
	 *
	 * @return	bool
	 */
	public static function isAllowedInstallPath($relative_path, $is_dir, array $allowed_prefixes) {
		if (!self::isSafeRelativePath($relative_path, false)) {
			return false;
		}

		foreach ($allowed_prefixes as $prefix) {
			$normalized_prefix = rtrim($prefix, '/') . '/';

			if (strpos($relative_path, $normalized_prefix) === 0) {
				return true;
			}

			if ($is_dir) {
				$dir_with_slash = $relative_path . '/';

				if ($dir_with_slash === $normalized_prefix || strpos($normalized_prefix, $dir_with_slash) === 0) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Verifies that $path has no symlink at the leaf or along any intermediate segment below
	 * $base_dir and resolves strictly inside $base_dir.
	 *
	 * @param	string	$path
	 * @param	string	$base_dir
	 *
	 * @return	bool
	 */
	public static function isPathWithin($path, $base_dir) {
		if (!is_string($path) || !is_string($base_dir) || $path === '' || strpos($path, "\0") !== false) {
			return false;
		}

		$base_clean = rtrim($base_dir, '/\\');

		if ($base_clean === '' || is_link($base_clean)) {
			return false;
		}

		$base_real = realpath($base_clean);

		if ($base_real === false) {
			return false;
		}

		$path_clean = rtrim($path, '/\\');

		if ($path_clean === '' || is_link($path_clean)) {
			return false;
		}

		$normalized = str_replace('\\', '/', $path_clean);

		foreach (explode('/', $normalized) as $segment) {
			if ($segment === '..') {
				return false;
			}
		}

		// Check if $path_clean already starts with $base_clean or $base_real and walk every segment below base for symlinks
		$base_prefixes = array(
			str_replace('\\', '/', $base_real),
			str_replace('\\', '/', $base_clean)
		);

		$relative = null;

		foreach ($base_prefixes as $prefix) {
			if ($normalized === $prefix) {
				$relative = '';
				break;
			}

			if (strpos($normalized, $prefix . '/') === 0) {
				$relative = substr($normalized, strlen($prefix) + 1);
				break;
			}
		}

		if ($relative !== null) {
			$cursor = $base_real;

			if ($relative !== '') {
				foreach (explode('/', $relative) as $segment) {
					if ($segment === '' || $segment === '.') {
						continue;
					}

					$cursor .= DIRECTORY_SEPARATOR . $segment;

					if (is_link($cursor)) {
						return false;
					}
				}
			}

			if (file_exists($cursor)) {
				$real = realpath($cursor);

				return $real !== false && ($real === $base_real || strpos($real, $base_real . DIRECTORY_SEPARATOR) === 0);
			}

			return true;
		}

		// Fallback for paths expressed via another equivalent mount/relative form
		$real = realpath($path_clean);

		if ($real !== false) {
			return $real === $base_real || strpos($real, $base_real . DIRECTORY_SEPARATOR) === 0;
		}

		$current = $path_clean;

		while (!file_exists($current) && !is_link($current)) {
			$parent = dirname($current);

			if ($parent === $current) {
				return false;
			}

			$current = $parent;
		}

		if (is_link($current)) {
			return false;
		}

		$ancestor_real = realpath($current);

		if ($ancestor_real === false) {
			return false;
		}

		return $ancestor_real === $base_real || strpos($ancestor_real, $base_real . DIRECTORY_SEPARATOR) === 0;
	}

	/**
	 * Recursively deletes a directory tree (or its contents when $remove_root is false)
	 * without ever following symbolic links (including trailing-slash symlink paths).
	 *
	 * @param	string	$directory
	 * @param	array	$keep_files
	 * @param	bool	$remove_root
	 *
	 * @return	void
	 */
	public static function removeDirectory($directory, $keep_files = array(), $remove_root = true) {
		if (!is_string($directory)) {
			return;
		}

		// Strip trailing slashes before is_link() so POSIX lstat does not dereference a symlinked directory
		$directory = rtrim($directory, '/\\');

		if ($directory === '' || is_link($directory) || !is_dir($directory)) {
			return;
		}

		$keep_map = array();

		foreach ($keep_files as $keep) {
			$keep_clean = rtrim($keep, '/\\');
			$keep_real = is_link($keep_clean) ? false : realpath($keep_clean);

			if ($keep_real !== false) {
				$keep_map[$keep_real] = true;
			}

			$keep_map[$keep_clean] = true;
		}

		$entries = scandir($directory);

		if ($entries === false) {
			return;
		}

		foreach ($entries as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$full = $directory . DIRECTORY_SEPARATOR . $entry;
			$full_real = is_link($full) ? false : realpath($full);

			if (isset($keep_map[$full]) || ($full_real !== false && isset($keep_map[$full_real]))) {
				continue;
			}

			if (is_link($full) || is_file($full)) {
				unlink($full);
			} elseif (is_dir($full)) {
				self::removeDirectory($full, $keep_files, true);
			}
		}

		if ($remove_root) {
			$remaining = scandir($directory);

			if ($remaining !== false && count(array_diff($remaining, array('.', '..'))) === 0) {
				rmdir($directory);
			}
		}
	}

	private static function isZipEntrySymlink(\ZipArchive $zip, $index) {
		$opsys = 0;
		$attr = 0;

		if (!$zip->getExternalAttributesIndex($index, $opsys, $attr)) {
			return false;
		}

		if ($opsys === \ZipArchive::OPSYS_UNIX) {
			$mode = ($attr >> 16) & 0170000;

			if ($mode === 0120000) {
				return true;
			}
		}

		return false;
	}

	private static function ensureDirectoryWithin($dir, $base_real, array &$created_dirs) {
		$dir = rtrim($dir, '/\\');

		if (is_link($dir) || !self::isPathWithin($dir, $base_real)) {
			return false;
		}

		if (!is_dir($dir)) {
			$to_create = array();
			$cursor = $dir;

			while ($cursor !== $base_real && !is_dir($cursor)) {
				if (is_link($cursor) || file_exists($cursor)) {
					return false;
				}

				$to_create[] = $cursor;
				$parent = dirname($cursor);

				if ($parent === $cursor) {
					return false;
				}

				$cursor = $parent;
			}

			foreach (array_reverse($to_create) as $sub) {
				if (!mkdir($sub, 0755) && !is_dir($sub)) {
					return false;
				}

				$created_dirs[] = $sub;
			}
		}

		$real = realpath($dir);

		return $real !== false && ($real === $base_real || strpos($real, $base_real . DIRECTORY_SEPARATOR) === 0);
	}

	private static function cleanupExtraction($target_dir, $created_root, array $created_files, array $created_dirs) {
		if ($created_root) {
			self::removeDirectory($target_dir, array(), true);

			return;
		}

		foreach (array_reverse($created_files) as $file) {
			if (is_file($file) && !is_link($file)) {
				@unlink($file);
			}
		}

		foreach (array_reverse($created_dirs) as $dir) {
			if (is_dir($dir) && !is_link($dir)) {
				@rmdir($dir);
			}
		}
	}
}
