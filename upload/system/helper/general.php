<?php
function token($length = 32) {
	// Create random token
	$string = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	
	$max = strlen($string) - 1;
	
	$token = '';
	
	for ($i = 0; $i < $length; $i++) {
		$token .= $string[random_int(0, $max)];
	}	
	
	return $token;
}

/**
 * The value to store for a token that is sent in a link. Someone who can read the database can not make the link from it.
 * It has 40 characters, because the code columns are not longer. An empty token stays empty.
 */
function token_hash($token) {
	return $token ? substr(hash('sha256', $token), 0, 40) : '';
}

/**
 * Makes a token for a link that only works for some time. The first 8 characters are the time when it was made. The
 * stored hash is the one of the whole token, so it does not fit anymore if somebody changes the time.
 */
function token_time($length = 40) {
	return sprintf('%08x', time()) . token($length);
}

/**
 * The form of a token from token_time() for a column with 40 characters: its time and a part of its hash.
 */
function token_time_hash($token) {
	return $token ? substr($token, 0, 8) . substr(hash('sha256', $token), 0, 32) : '';
}

/**
 * Checks if a token from token_time() is not older than the given number of seconds.
 */
function token_time_valid($token, $seconds = 3600) {
	if (!is_string($token) || !preg_match('/^[0-9a-f]{8}/', $token)) {
		return false;
	}

	$age = time() - hexdec(substr($token, 0, 8));

	return $age >= 0 && $age <= $seconds;
}

/**
 * Backwards support for timing safe hash string comparisons
 * 
 * http://php.net/manual/en/function.hash-equals.php
 */

if(!function_exists('hash_equals')) {
	function hash_equals($known_string, $user_string) {
		$known_string = (string)$known_string;
		$user_string = (string)$user_string;

		if(strlen($known_string) != strlen($user_string)) {
			return false;
		} else {
			$res = $known_string ^ $user_string;
			$ret = 0;

			for($i = strlen($res) - 1; $i >= 0; $i--) $ret |= ord($res[$i]);

			return !$ret;
		}
	}
}

/**
 * A cross-platform wrapper for glob() that simulates GLOB_BRACE 
 * on systems that do not support it natively.
 */
if (!defined('GLOB_BRACE')) {
    define('GLOB_BRACE', 0);
}
function safe_glob(string $pattern, int $flags = 0): array|false {
    // 1. If GLOB_BRACE is supported and provided, use native glob
    if ((GLOB_BRACE !== 0) && ($flags & GLOB_BRACE)) {
        return glob($pattern, $flags);
    }

    // 2. Fallback: Manually parse {a,b,c} patterns
    if (preg_match('/\{([^}]+)\}/', $pattern, $matches)) {
        $files = [];
        $parts = explode(',', $matches[1]);
        
        foreach ($parts as $part) {
            // Replace the braced section with the current variation
            $subPattern = str_replace($matches[0], trim($part), $pattern);
            
            // Recursively call to handle multiple sets of braces
            $result = safe_glob($subPattern, $flags);
            
            if (is_array($result)) {
                $files = array_merge($files, $result);
            }
        }
        
        // Remove duplicates and sort if GLOB_NOSORT isn't set
        $files = array_unique($files);
        if (!($flags & GLOB_NOSORT)) {
            sort($files);
        }
        
        return $files;
    }

    // 3. Normal glob behavior for non-braced patterns
    return glob($pattern, $flags);
}