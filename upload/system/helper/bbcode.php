<?php
// BBCode Converter that converts BBCode written for OpenCart
function oc_bbcode_decode(string $string): string {
	$pattern = [];
	$replace = [];

	// Bold
	$pattern[0] = '/\[b\](.*?)\[\/b\]/is';
	$replace[0] = '<strong>$1</strong>';

	// Italic
	$pattern[1] = '/\[i\](.*?)\[\/i\]/is';
	$replace[1] = '<em>$1</em>';

	// Underlined
	$pattern[2] = '/\[u\](.*?)\[\/u\]/is';
	$replace[2] = '<u>$1</u>';

	// Quote
	$pattern[3] = '/\[quote\](.*?)\[\/quote]/is';
	$replace[3] = '<blockquote>$1</blockquote>';

	// Code
	$pattern[4] = '/\[code\](.*?)\[\/code\]/is';
	$replace[4] = '<code>$1</code>';

	// Strikethrough
	$pattern[16] = '/\[s\](.*?)\[\/s\]/is';
	$replace[16] = '<s>$1</s>';

	// List Item
	$pattern[7] = '/\[\*\]([\w\W]+?)\n?(?=(?:(?:\[\*\])|(?:\[\/list\])))/';
	$replace[7] = '<li>$1</li>';

	// List
	$pattern[5] = '/\[list\](.*?)\[\/list\]/is';
	$replace[5] = '<ul>$1</ul>';

	// Ordered List
	$pattern[6] = '/\[list\=(1|A|a|I|i)\](.*?)\[\/list\]/is';
	$replace[6] = '<ol type="$1">$2</ol>';

	// Font Size
	$pattern[11] = '/\[size\=([\-\+]?\d+)\](.*?)\[\/size\]/is';
	$replace[11] = '<span style="font-size: $1%;">$2</span>';

	// Font Color
	$pattern[12] = '/\[color\=(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z\-]+)\](.*?)\[\/color\]/is';
	$replace[12] = '<span style="color: $1;">$2</span>';

	// YouTube
	$pattern[13] = '/\[youtube\]([a-zA-Z0-9_-]+)\[\/youtube\]/i';
	$replace[13] = '<iframe width="560" height="315" src="https://www.youtube.com/embed/$1" allowfullscreen></iframe>';

	$string = preg_replace($pattern, $replace, $string) ?? $string;

	// Image
	$string = preg_replace_callback('/\[img\](https?:\/\/[^\s"\'<>\[\]\x00-\x1f\x7f]+)\[\/img\]/i', static function(array $matches): string {
		$url = htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

		return '<img src="' . $url . '" alt="" class="img-fluid" />';
	}, $string) ?? $string;

	// URL
	$string = preg_replace_callback('/\[url\]((?:https?:\/\/|mailto:)[^\s"\'<>\[\]\x00-\x1f\x7f]+)\[\/url\]/i', static function(array $matches): string {
		$url = htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

		return '<a href="' . $url . '" rel="nofollow noopener noreferrer" target="_blank">' . $url . '</a>';
	}, $string) ?? $string;

	// URL (named)
	$string = preg_replace_callback('/\[url=((?:https?:\/\/|mailto:)[^\s"\'<>\[\]\x00-\x1f\x7f]+)\](.*?)\[\/url\]/is', static function(array $matches): string {
		$url = htmlspecialchars($matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

		return '<a href="' . $url . '" rel="nofollow noopener noreferrer" target="_blank">' . $matches[2] . '</a>';
	}, $string) ?? $string;

	return $string;
}
