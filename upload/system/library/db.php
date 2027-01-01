<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* DB class
*/
class DB {
	private $adaptor;

	/**
	 * Constructor
	 *
	 * @param	string	$adaptor
	 * @param	string	$hostname
	 * @param	string	$username
     * @param	string	$password
	 * @param	string	$database
	 * @param	int		$port
	 * @param	array	$ssl		paths of the files for an encrypted connection: ca, cert and key
	 *
 	*/
	public function __construct($adaptor, $hostname, $username, $password, $database, $port = NULL, $ssl = array()) {
		$class = 'DB\\' . $adaptor;

		// Only a CA makes sure that this is the right server
		$ssl = array_filter($ssl);

		if ($ssl && !isset($ssl['ca'])) {
			throw new \Exception('Error: DB_SSL_CERT and DB_SSL_KEY also need DB_SSL_CA!');
		}

		foreach ($ssl as $file) {
			if (!is_readable($file)) {
				throw new \Exception('Error: Could not read ' . $file . ' for the database connection!');
			}
		}

		if (class_exists($class)) {
			// The adaptor of an extension would connect without encryption
			if ($ssl && (new \ReflectionMethod($class, '__construct'))->getNumberOfParameters() < 6) {
				throw new \Exception('Error: The database adaptor ' . $adaptor . ' does not support DB_SSL_CA!');
			}

			$this->adaptor = new $class($hostname, $username, $password, $database, $port, $ssl);
		} else {
			throw new \Exception('Error: Could not load database adaptor ' . $adaptor . '!');
		}
	}

	/**
     * 
     *
     * @param	string	$sql
	 * 
	 * @return	array
     */
	public function query($sql) {
		return $this->adaptor->query($sql);
	}

	/**
     * 
     *
     * @param	string	$value
	 * 
	 * @return	string
     */
	public function escape($value) {
		return $this->adaptor->escape($value);
	}

	/**
     * 
	 * 
	 * @return	int
     */
	public function countAffected() {
		return $this->adaptor->countAffected();
	}

	/**
     * 
	 * 
	 * @return	int
     */
	public function getLastId() {
		return $this->adaptor->getLastId();
	}
	
	/**
     * 
	 * 
	 * @return	bool
     */	
	public function connected() {
		return $this->adaptor->connected();
	}
}